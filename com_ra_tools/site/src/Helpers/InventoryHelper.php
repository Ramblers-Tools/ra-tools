<?php

/**
 * The extension inventory reported to ramblers.tools for the product scan:
 * GET /api/index.php/v1/ra_tools/inventory?filter[extensions]=package:pkg_ra_events,plugin.webservices:ra_events
 *
 * The master says which extensions it wants to know about. Only those are looked up, and only the ones
 * installed are reported, with their version and enabled flag. Nothing else about the site is revealed
 * apart from the identity in meta. See product-scan-plan.md, section 3.2.
 *
 * The parsing and formatting are kept apart from the database so that tests/InventoryHelperTest.php can
 * check them without Joomla.
 *
 * 16/12/26 CB Created
 * 20/12/26 Claude appUsers: how many members use the Ramblers Tools app on this site (a count only)
 * 20/12/26 Claude discovery (filter[discover]=ra): also reports every Ramblers extension installed, whether asked
 *          for or not, so the master sees components and plugins missing from its catalogue (section 3.8.3)
 * 01/01/27 Claude scheduled tasks (filter[tasks]=ra_tools,ra_delivery): the state and run history of each task whose
 *          routine starts with one of the prefixes given; never its parameters or note (section 3.8.5)
 * 01/01/27 Claude sso: how far RA SSO is set up, as yes or no answers only (section 3.2)
 */

namespace Ramblers\Component\Ra_tools\Site\Helpers;

\defined('_JEXEC') or die;

use InvalidArgumentException;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class InventoryHelper {

    /** The most extensions one request may ask about. */
    public const MAX_ENTRIES = 200;

    /** The Joomla extension types that may be asked about. A plugin must name its folder. */
    public const TYPES = ['package', 'component', 'module', 'plugin', 'template', 'library', 'file'];

    /** The one discovery option: every Ramblers extension */
    public const DISCOVER_RA = 'ra';

    /** The most routine prefixes one request may give in filter[tasks] */
    public const MAX_TASK_PREFIXES = 20;

    /** An app sign-in counts as active if it was used (or made) within this many days. */
    public const APP_ACTIVE_DAYS = 90;

    /**
     * Turns the filter into a list of wanted extensions, keyed by their id (type[.folder]:element).
     *
     * @param   string  $filter  For example "package:pkg_ra_events,plugin.webservices:ra_events"
     *
     * @return  array  id => ['type' => ..., 'folder' => ..., 'element' => ...]
     *
     * @throws  InvalidArgumentException  When the list is empty, too long or has an entry that can't be read
     */
    public static function parseFilter(string $filter): array {
        $entries = array_values(array_filter(array_map('trim', explode(',', $filter)), 'strlen'));
        if (count($entries) === 0) {
            throw new InvalidArgumentException('filter[extensions] must list at least one extension');
        }
        if (count($entries) > self::MAX_ENTRIES) {
            throw new InvalidArgumentException('filter[extensions] may list at most ' . self::MAX_ENTRIES . ' extensions');
        }

        $wanted = [];
        foreach ($entries as $entry) {
            if (preg_match('/^([a-z]+)(?:\.([a-z0-9_-]{1,50}))?:([a-z0-9_.-]{1,100})$/i', $entry, $m) !== 1) {
                throw new InvalidArgumentException('Unrecognised entry in filter[extensions]: ' . self::clip($entry));
            }
            $type = strtolower($m[1]);
            $folder = strtolower($m[2] ?? '');
            $element = strtolower($m[3]);
            if (!in_array($type, self::TYPES, true)) {
                throw new InvalidArgumentException('Unknown extension type in filter[extensions]: ' . $type);
            }
            if (($type === 'plugin') !== ($folder !== '')) {
                throw new InvalidArgumentException('A plugin, and only a plugin, must give its folder: ' . self::clip($entry));
            }
            $wanted[self::id($type, $folder, $element)] = ['type' => $type, 'folder' => $folder, 'element' => $element];
        }

        return $wanted;
    }

    /** The id used in the request and the response, for example plugin.webservices:ra_events */
    public static function id(string $type, string $folder, string $element): string {
        return $type . ($folder !== '' ? '.' . $folder : '') . ':' . $element;
    }

    /**
     * Picks out the rows of #__extensions that were asked for, exactly matching type, folder and element.
     *
     * @param   array  $wanted  From parseFilter
     * @param   array  $rows    Objects or arrays with type, folder, element, enabled and manifest_cache
     *
     * @return  array  id => ['element', 'type', 'folder', 'version', 'enabled'], in the order asked for
     */
    public static function match(array $wanted, array $rows): array {
        $found = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $type = strtolower((string) ($row['type'] ?? ''));
            $folder = $type === 'plugin' ? strtolower((string) ($row['folder'] ?? '')) : '';
            $id = self::id($type, $folder, strtolower((string) ($row['element'] ?? '')));
            if (!isset($wanted[$id]) || isset($found[$id])) {
                continue;
            }
            $manifest = json_decode((string) ($row['manifest_cache'] ?? ''), true);
            $found[$id] = [
                'element' => $wanted[$id]['element'],
                'type' => $type,
                'folder' => $folder !== '' ? $folder : null,
                'version' => is_array($manifest) && isset($manifest['version']) ? (string) $manifest['version'] : null,
                'enabled' => (int) ($row['enabled'] ?? 0),
            ];
        }

        // Same order as the request, so the reply is easy to compare
        return array_intersect_key(array_replace($wanted, $found), $found);
    }

    /**
     * The JSON:API document returned to the master.
     *
     * @param   array  $found  From match
     * @param   array  $meta   The site's identity: organisation_code, website, joomla_version, ...
     */
    public static function document(array $found, array $meta): array {
        $data = [];
        foreach ($found as $id => $attributes) {
            $data[] = ['type' => 'extensions', 'id' => $id, 'attributes' => $attributes];
        }

        return ['data' => $data, 'meta' => $meta];
    }

    /** A JSON:API error document. */
    public static function error(int $status, string $title): array {
        return ['errors' => [['status' => (string) $status, 'code' => $status, 'title' => $title]]];
    }

    /**
     * Reads the installed extensions that were asked for.
     *
     * @param   array  $wanted  From parseFilter
     */
    public static function lookup(DatabaseInterface $db, array $wanted): array {
        $elements = array_values(array_unique(array_column($wanted, 'element')));
        $query = $db->getQuery(true)
                ->select($db->quoteName(['type', 'folder', 'element', 'enabled', 'manifest_cache']))
                ->from($db->quoteName('#__extensions'))
                ->whereIn($db->quoteName('element'), $elements, ParameterType::STRING);

        return self::match($wanted, (array) $db->setQuery($query)->loadObjectList());
    }

    /**
     * Whether an extension's name marks it as a Ramblers extension: a component com_ra_*, package pkg_ra_*,
     * module mod_ra_*, or plugin ra_* or ramblers* (such as ramblerswalks).
     */
    public static function isRamblers(string $type, string $element): bool {
        $element = strtolower($element);
        switch (strtolower($type)) {
            case 'component':
                return strpos($element, 'com_ra_') === 0;
            case 'package':
                return strpos($element, 'pkg_ra_') === 0;
            case 'module':
                return strpos($element, 'mod_ra_') === 0;
            case 'plugin':
                return strpos($element, 'ra_') === 0 || strpos($element, 'ramblers') === 0;
        }

        return false;
    }

    /**
     * The Ramblers extensions installed that weren't already found: those whose name marks them (isRamblers),
     * and every extension installed as part of a Ramblers package.
     *
     * @param   array  $rows   Objects or arrays: extension_id, package_id, type, folder, element, enabled, manifest_cache
     * @param   array  $found  From match: these are not repeated
     *
     * @return  array  ['found' => id => ['element', 'type', 'folder', 'version', 'enabled', 'package', 'discovered'],
     *                  'truncated' => bool] with at most MAX_ENTRIES entries
     */
    public static function discovered(array $rows, array $found): array {
        $rows = array_map(static fn($row) => (array) $row, $rows);
        $packages = [];
        foreach ($rows as $row) {
            if (strtolower((string) ($row['type'] ?? '')) === 'package' && self::isRamblers('package', (string) ($row['element'] ?? ''))) {
                $packages[(int) $row['extension_id']] = strtolower((string) $row['element']);
            }
        }

        $discovered = [];
        $truncated = false;
        foreach ($rows as $row) {
            $type = strtolower((string) ($row['type'] ?? ''));
            $element = strtolower((string) ($row['element'] ?? ''));
            $folder = $type === 'plugin' ? strtolower((string) ($row['folder'] ?? '')) : '';
            $package = $packages[(int) ($row['package_id'] ?? 0)] ?? null;
            if (!in_array($type, self::TYPES, true) || $element === '' || ($package === null && !self::isRamblers($type, $element))) {
                continue;
            }
            $id = self::id($type, $folder, $element);
            if (isset($found[$id]) || isset($discovered[$id])) {
                continue;
            }
            if (count($discovered) >= self::MAX_ENTRIES) {
                $truncated = true;
                break;
            }
            $manifest = json_decode((string) ($row['manifest_cache'] ?? ''), true);
            $discovered[$id] = [
                'element' => $element,
                'type' => $type,
                'folder' => $folder !== '' ? $folder : null,
                'version' => is_array($manifest) && isset($manifest['version']) ? (string) $manifest['version'] : null,
                'enabled' => (int) ($row['enabled'] ?? 0),
                'package' => $package,
                'discovered' => true,
            ];
        }
        ksort($discovered);

        return ['found' => $discovered, 'truncated' => $truncated];
    }

    /** Reads the Ramblers extensions installed, for discovered */
    public static function discover(DatabaseInterface $db, array $found): array {
        $packages = $db->getQuery(true)
                ->select($db->quoteName('p.extension_id'))
                ->from($db->quoteName('#__extensions', 'p'))
                ->where($db->quoteName('p.type') . " = 'package'")
                ->where($db->quoteName('p.element') . " LIKE 'pkg\\_ra\\_%'");
        $query = $db->getQuery(true)
                ->select($db->quoteName(['extension_id', 'package_id', 'type', 'folder', 'element', 'enabled', 'manifest_cache']))
                ->from($db->quoteName('#__extensions'))
                ->where('(' . implode(' OR ', [
                            '(' . $db->quoteName('type') . " = 'component' AND " . $db->quoteName('element') . " LIKE 'com\\_ra\\_%')",
                            '(' . $db->quoteName('type') . " = 'package' AND " . $db->quoteName('element') . " LIKE 'pkg\\_ra\\_%')",
                            '(' . $db->quoteName('type') . " = 'module' AND " . $db->quoteName('element') . " LIKE 'mod\\_ra\\_%')",
                            '(' . $db->quoteName('type') . " = 'plugin' AND (" . $db->quoteName('element') . " LIKE 'ra\\_%' OR "
                            . $db->quoteName('element') . " LIKE 'ramblers%'))",
                            $db->quoteName('package_id') . ' IN (' . $packages . ')',
                        ]) . ')')
                ->order($db->quoteName('extension_id'));

        return self::discovered((array) $db->setQuery($query)->loadObjectList(), $found);
    }

    /** The version of an installed extension, from its manifest_cache, or '' if it isn't installed. */
    public static function installedVersion(DatabaseInterface $db, string $type, string $element): string {
        $query = $db->getQuery(true)
                ->select($db->quoteName('manifest_cache'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = :type')
                ->where($db->quoteName('element') . ' = :element')
                ->bind(':type', $type)
                ->bind(':element', $element);
        $manifest = json_decode((string) $db->setQuery($query)->loadResult(), true);

        return is_array($manifest) && isset($manifest['version']) ? (string) $manifest['version'] : '';
    }

    /**
     * How many members are signed in to the Ramblers Tools app and have used it in the last APP_ACTIVE_DAYS days:
     * distinct, unblocked users with a sign-in that isn't revoked. A count only, never who they are.
     * Null if it can't be read (for example, the app tables are missing).
     */
    public static function appUsers(DatabaseInterface $db): ?int {
        try {
            $since = gmdate('Y-m-d H:i:s', time() - self::APP_ACTIVE_DAYS * 86400);
            $query = $db->getQuery(true)
                    ->select('COUNT(DISTINCT ' . $db->quoteName('t.user_id') . ')')
                    ->from($db->quoteName('#__ra_app_tokens', 't'))
                    ->join('INNER', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('t.user_id'))
                    ->where($db->quoteName('t.revoked') . ' IS NULL')
                    ->where($db->quoteName('u.block') . ' = 0')
                    ->where('COALESCE(' . $db->quoteName('t.last_used') . ', ' . $db->quoteName('t.created') . ') >= :since')
                    ->bind(':since', $since);

            return (int) $db->setQuery($query)->loadResult();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Turns filter[tasks] into a list of routine prefixes, for example "ra_tools,ra_delivery".
     * A task belongs to a prefix when its routine id starts with the prefix and a dot (ra_tools.housekeeping).
     *
     * @return  string[]  The prefixes, lower-cased, each once
     *
     * @throws  InvalidArgumentException  When the list is empty, too long or has a prefix that can't be read
     */
    public static function parseTaskPrefixes(string $filter): array {
        $entries = array_values(array_filter(array_map('trim', explode(',', $filter)), 'strlen'));
        if (count($entries) === 0) {
            throw new InvalidArgumentException('filter[tasks] must list at least one routine prefix');
        }
        if (count($entries) > self::MAX_TASK_PREFIXES) {
            throw new InvalidArgumentException('filter[tasks] may list at most ' . self::MAX_TASK_PREFIXES . ' prefixes');
        }
        $prefixes = [];
        foreach ($entries as $entry) {
            if (preg_match('/^[a-z][a-z0-9_]{1,49}$/i', $entry) !== 1) {
                throw new InvalidArgumentException('Unrecognised prefix in filter[tasks]: ' . self::clip($entry));
            }
            $prefixes[strtolower($entry)] = true;
        }

        return array_keys($prefixes);
    }

    /**
     * Formats rows of #__scheduler_tasks for meta.tasks: only those whose routine starts with one of the prefixes,
     * at most MAX_ENTRIES, in id order. Times are given in UTC (ISO 8601), or null if never.
     * Parameters and notes are never reported.
     *
     * @return  array  ['tasks' => list, 'truncated' => bool]
     */
    public static function tasks(array $rows, array $prefixes): array {
        $tasks = [];
        $truncated = false;
        foreach ($rows as $row) {
            $row = (object) $row;
            $routine = strtolower((string) ($row->type ?? ''));
            $belongs = false;
            foreach ($prefixes as $prefix) {
                if (strncmp($routine, $prefix . '.', strlen($prefix) + 1) === 0) {
                    $belongs = true;
                    break;
                }
            }
            if (!$belongs) {
                continue;
            }
            if (count($tasks) >= self::MAX_ENTRIES) {
                $truncated = true;
                break;
            }
            $tasks[(int) $row->id] = [
                'id' => (int) $row->id,
                'routine' => $routine,
                'title' => (string) ($row->title ?? ''),
                'state' => (int) ($row->state ?? 0),
                'last_execution' => self::utc($row->last_execution ?? null),
                'next_execution' => self::utc($row->next_execution ?? null),
                'last_exit_code' => isset($row->last_exit_code) && $row->last_exit_code !== '' ? (int) $row->last_exit_code : null,
                'times_executed' => (int) ($row->times_executed ?? 0),
                'times_failed' => (int) ($row->times_failed ?? 0),
                'locked' => self::utc($row->locked ?? null),
            ];
        }
        ksort($tasks);

        return ['tasks' => array_values($tasks), 'truncated' => $truncated];
    }

    /**
     * Reads the scheduled tasks for the prefixes (see tasks()). Null if they can't be read,
     * for example on a site without the scheduler.
     */
    public static function readTasks(DatabaseInterface $db, array $prefixes): ?array {
        if ($prefixes === []) {
            return ['tasks' => [], 'truncated' => false];
        }
        try {
            $query = $db->getQuery(true)
                    ->select($db->quoteName(['id', 'type', 'title', 'state', 'last_execution', 'next_execution',
                                'last_exit_code', 'times_executed', 'times_failed', 'locked']))
                    ->from($db->quoteName('#__scheduler_tasks'))
                    ->order($db->quoteName('id'));
            // _ is a LIKE wildcard, so escape it; tasks() checks the prefix exactly anyway
            $patterns = [];
            $likes = [];
            foreach (array_values($prefixes) as $i => $prefix) {
                $patterns[$i] = str_replace('_', '\\_', $prefix) . '.%';
                $likes[] = $db->quoteName('type') . ' LIKE :prefix' . $i;
                $query->bind(':prefix' . $i, $patterns[$i]);
            }
            $query->where('(' . implode(' OR ', $likes) . ')');

            return self::tasks((array) $db->setQuery($query)->loadObjectList(), $prefixes);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** The plugins an RA SSO login needs: system shows the button and finishes the login, webservices takes the callback */
    public const SSO_PLUGINS = ['system', 'webservices'];

    /**
     * How far RA SSO is set up, for meta.sso. Yes or no answers only: never a setting's value.
     * - started: any setting has been filled in;
     * - provider: the client ID, client secret, scope, and authorise and token endpoints are all filled in
     *   (not the user info endpoint, which RA SSO doesn't use when the provider sends an ID token);
     * - mapping: the email and username attributes are both chosen, which needs a successful Test Configuration;
     * - enabled: RA SSO's own Enable SSO switch, which is on from installation;
     * - plugins: both SSO_PLUGINS are enabled.
     *
     * @param   array       $extensions  Rows of #__extensions: type, folder, element, enabled
     * @param   array|null  $config      The row of #__ra_sso_config, or null if there is none
     *
     * @return  array  ['installed' => false], or installed and the five answers above
     */
    public static function sso(array $extensions, ?array $config): array {
        $installed = false;
        $plugins = [];
        foreach ($extensions as $row) {
            $row = (array) $row;
            if ($row['type'] === 'component' && $row['element'] === 'com_ra_sso') {
                $installed = true;
            } elseif ($row['type'] === 'plugin' && $row['element'] === 'ra_sso' && (int) $row['enabled'] === 1) {
                $plugins[] = $row['folder'];
            }
        }
        if (!$installed) {
            return ['installed' => false];
        }

        $filled = static fn(string $column): bool => trim((string) ($config[$column] ?? '')) !== '';
        $provider = array_map($filled, ['client_id', 'client_secret', 'app_scope', 'authorize_endpoint', 'access_token_endpoint']);
        $mapping = array_map($filled, ['email_attr', 'username_attr']);

        return [
            'installed' => true,
            'started' => in_array(true, array_merge($provider, $mapping, [$filled('appname'), $filled('redirecturi')]), true),
            'provider' => !in_array(false, $provider, true),
            'mapping' => !in_array(false, $mapping, true),
            'enabled' => (int) ($config['sso_enable'] ?? 0) === 1,
            'plugins' => array_diff(self::SSO_PLUGINS, $plugins) === [],
        ];
    }

    /** Reads how far RA SSO is set up (see sso()). Null if it can't be read. */
    public static function readSso(DatabaseInterface $db): ?array {
        try {
            $query = $db->getQuery(true)
                    ->select($db->quoteName(['type', 'folder', 'element', 'enabled']))
                    ->from($db->quoteName('#__extensions'))
                    ->whereIn($db->quoteName('element'), ['com_ra_sso', 'ra_sso'], ParameterType::STRING);
            $extensions = (array) $db->setQuery($query)->loadAssocList();
            if (!self::sso($extensions, null)['installed']) {
                return ['installed' => false];
            }
            // RA SSO keeps its settings in the row with id 1
            $query = $db->getQuery(true)
                    ->select($db->quoteName(['appname', 'redirecturi', 'client_id', 'client_secret', 'app_scope', 'authorize_endpoint',
                                'access_token_endpoint', 'email_attr', 'username_attr', 'sso_enable']))
                    ->from($db->quoteName('#__ra_sso_config'))
                    ->where($db->quoteName('id') . ' = 1');

            return self::sso($extensions, $db->setQuery($query)->loadAssoc() ?: null);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** A database datetime (UTC) as ISO 8601, or null for none */
    public static function utc($value): ?string {
        $value = trim((string) $value);
        if ($value === '' || strncmp($value, '0000-00-00', 10) === 0) {
            return null;
        }
        $time = strtotime($value . ' UTC');

        return $time === false ? null : gmdate('Y-m-d\TH:i:sP', $time);
    }

    private static function clip(string $text): string {
        return strlen($text) > 60 ? substr($text, 0, 60) . '...' : $text;
    }
}
