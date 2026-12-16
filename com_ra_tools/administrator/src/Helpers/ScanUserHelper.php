<?php

/**
 * Sets up the API user that ramblers.tools uses for the product scan (product-scan-plan.md, section 3.3).
 *
 * ensure() makes sure that, on this site:
 *   - the user group "RA API scan" exists, under Public, so its members can't log in to the site or the administrator
 *   - the group has API login (core.login.api), and on RA Tools "Access Web Services" (core.api, which Joomla
 *     5.4.11 and later require for any API route that needs a token) and "Report installed extensions"
 *     (ra_tools.inventory), and nothing else
 *   - the group is allowed API tokens by the "User - Joomla API Token" plugin (which by default only allows Super Users)
 *   - the user "ramblers.tools scan" exists, is only in that group, and has an enabled API token
 * Running it again changes nothing that is already right, so it is safe for both the install script and the
 * console command ra_tools:scanuser. With $renew = true it issues a new token, so the old one stops working.
 *
 * The user is written directly to the database rather than through User::save, so that no user plugin
 * (profiles, emails, the token plugin itself) acts on it. The token is stored the way the token plugin stores it:
 * #__user_profiles joomlatoken.token (a random seed) and joomlatoken.enabled.
 *
 * Used by com_ra_tools/script.php, plg_ra_housekeeping ScanuserCommand and the admin view Scantoken.
 *
 * 16/12/26 CB Created
 * 17/12/26 CB also give core.api on RA Tools: Joomla 5.4.11 refuses token routes without it (HTTP 403 Access Denied)
 */

namespace Ramblers\Component\Ra_tools\Administrator\Helpers;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Crypt\Crypt;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Usergroup;
use Joomla\CMS\User\UserHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

final class ScanUserHelper {

    public const GROUP_TITLE = 'RA API scan';
    public const USERNAME = 'ramblers-tools-scan';
    public const NAME = 'ramblers.tools scan';
    // .invalid is reserved (RFC 2606), so nothing is ever sent to it
    public const EMAIL = 'product-scan@ramblers-tools.invalid';
    public const ACTION = 'ra_tools.inventory';

    private const PUBLIC_GROUP = 1;
    private const TOKEN_PREFIX = 'joomlatoken';
    // The same length as the token plugin's own seeds
    private const SEED_BYTES = 32;

    /** @var DatabaseInterface */
    private $db;

    /** @var string[] What was done or found, for the caller to show */
    private $messages = [];

    public function __construct(?DatabaseInterface $db = null) {
        $this->db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
    }

    public function getMessages(): array {
        return $this->messages;
    }

    /**
     * Sets up whatever is missing.
     *
     * @param   bool  $renew  Issue a new token even if there is one already
     *
     * @return  int  The scan user's id
     */
    public function ensure(bool $renew = false): int {
        $this->messages = [];
        $groupId = $this->ensureGroup();
        $this->ensureRule('root.1', 'core.login.api', $groupId);
        $this->ensureRule('com_ra_tools', 'core.api', $groupId);
        $this->ensureRule('com_ra_tools', self::ACTION, $groupId);
        $this->ensureTokenGroupAllowed($groupId);
        $userId = $this->ensureUser($groupId);
        $this->ensureToken($userId, $renew);
        foreach ($this->pluginWarnings() as $warning) {
            $this->messages[] = $warning;
        }

        return $userId;
    }

    /** The scan user's id, or 0 if it has not been set up. */
    public function userId(): int {
        $username = self::USERNAME;
        $query = $this->db->getQuery(true)
                ->select($this->db->quoteName('id'))
                ->from($this->db->quoteName('#__users'))
                ->where($this->db->quoteName('username') . ' = :username')
                ->bind(':username', $username);

        return (int) $this->db->setQuery($query)->loadResult();
    }

    /**
     * The token to paste into the master's ra_api_sites record, worked out as the token plugin does:
     * base64("sha256:userId:" . HMAC-SHA256(seed, site secret)). '' if there is no user, token or site secret.
     */
    public function token(): string {
        $userId = $this->userId();
        if ($userId === 0) {
            return '';
        }
        $seed = $this->profileValue($userId, self::TOKEN_PREFIX . '.token');
        $secret = (string) Factory::getApplication()->get('secret');
        if ($seed === '' || $secret === '') {
            return '';
        }

        return base64_encode('sha256:' . $userId . ':' . hash_hmac('sha256', base64_decode($seed), $secret));
    }

    /**
     * Anything that would stop the token working, even when the user is set up correctly.
     *
     * @return  string[]
     */
    public function pluginWarnings(): array {
        $warnings = [];
        $needed = [
            ['user', 'token', 'User - Joomla API Token'],
            ['api-authentication', 'token', 'API Authentication - Token'],
            ['webservices', 'ra_tools', 'Web Services - RA Tools'],
        ];
        foreach ($needed as [$folder, $element, $title]) {
            $query = $this->db->getQuery(true)
                    ->select($this->db->quoteName('enabled'))
                    ->from($this->db->quoteName('#__extensions'))
                    ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('plugin'))
                    ->where($this->db->quoteName('folder') . ' = :folder')
                    ->where($this->db->quoteName('element') . ' = :element')
                    ->bind(':folder', $folder)
                    ->bind(':element', $element);
            $enabled = $this->db->setQuery($query)->loadResult();
            if ($enabled === null) {
                $warnings[] = 'Plugin "' . $title . '" is not installed: the product scan will not work';
            } elseif ((int) $enabled !== 1) {
                $warnings[] = 'Plugin "' . $title . '" is disabled: enable it under System > Plugins for the product scan to work';
            }
        }

        return $warnings;
    }

    private function ensureGroup(): int {
        $title = self::GROUP_TITLE;
        $query = $this->db->getQuery(true)
                ->select($this->db->quoteName('id'))
                ->from($this->db->quoteName('#__usergroups'))
                ->where($this->db->quoteName('title') . ' = :title')
                ->bind(':title', $title);
        $groupId = (int) $this->db->setQuery($query)->loadResult();
        if ($groupId > 0) {
            return $groupId;
        }

        // Usergroup::store rebuilds the tree, so lft and rgt come out right
        $table = new Usergroup($this->db);
        if (!$table->bind(['title' => self::GROUP_TITLE, 'parent_id' => self::PUBLIC_GROUP]) || !$table->check() || !$table->store()) {
            throw new \RuntimeException('Unable to create the user group ' . self::GROUP_TITLE . ': ' . $table->getError());
        }
        $this->messages[] = 'User group "' . self::GROUP_TITLE . '" created';

        return (int) $table->id;
    }

    /** Allows $action for $groupId in the rules of the asset called $assetName. */
    private function ensureRule(string $assetName, string $action, int $groupId): void {
        $query = $this->db->getQuery(true)
                ->select($this->db->quoteName(['id', 'rules']))
                ->from($this->db->quoteName('#__assets'))
                ->where($this->db->quoteName('name') . ' = :name')
                ->bind(':name', $assetName);
        $asset = $this->db->setQuery($query)->loadObject();
        if (!$asset) {
            throw new \RuntimeException('Asset ' . $assetName . ' not found, so permission ' . $action . ' could not be given');
        }

        $rules = json_decode((string) $asset->rules, true);
        if (!is_array($rules)) {
            $rules = [];
        }
        if (isset($rules[$action][$groupId]) && (int) $rules[$action][$groupId] === 1) {
            return;
        }
        // json_encode would turn a list keyed 0.. into an array; Joomla expects objects
        $rules[$action] = (object) array_replace((array) ($rules[$action] ?? []), [(string) $groupId => 1]);
        $json = json_encode((object) $rules);
        $id = (int) $asset->id;

        $update = $this->db->getQuery(true)
                ->update($this->db->quoteName('#__assets'))
                ->set($this->db->quoteName('rules') . ' = :rules')
                ->where($this->db->quoteName('id') . ' = :id')
                ->bind(':rules', $json)
                ->bind(':id', $id, ParameterType::INTEGER);
        $this->db->setQuery($update)->execute();
        Access::clearStatics();
        $this->messages[] = 'Permission ' . $action . ' given to "' . self::GROUP_TITLE . '"';
    }

    /** Adds the group to the token plugin's allowed groups, keeping the ones already there. */
    private function ensureTokenGroupAllowed(int $groupId): void {
        $query = $this->db->getQuery(true)
                ->select($this->db->quoteName(['extension_id', 'params']))
                ->from($this->db->quoteName('#__extensions'))
                ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('plugin'))
                ->where($this->db->quoteName('folder') . ' = ' . $this->db->quote('user'))
                ->where($this->db->quoteName('element') . ' = ' . $this->db->quote('token'));
        $plugin = $this->db->setQuery($query)->loadObject();
        if (!$plugin) {
            // Reported by pluginWarnings
            return;
        }

        $params = new Registry($plugin->params);
        $allowed = $params->get('allowedUserGroups', null);
        if ($allowed === null) {
            // Not saved yet: the plugin's default is Super Users only
            $allowed = [8];
        }
        $allowed = array_map('intval', (array) $allowed);
        if (count($allowed) === 0) {
            // An empty list means every group is allowed
            return;
        }
        if (in_array($groupId, $allowed, true)) {
            return;
        }

        $allowed[] = $groupId;
        $params->set('allowedUserGroups', array_values(array_map('strval', $allowed)));
        $json = $params->toString();
        $id = (int) $plugin->extension_id;
        $update = $this->db->getQuery(true)
                ->update($this->db->quoteName('#__extensions'))
                ->set($this->db->quoteName('params') . ' = :params')
                ->where($this->db->quoteName('extension_id') . ' = :id')
                ->bind(':params', $json)
                ->bind(':id', $id, ParameterType::INTEGER);
        $this->db->setQuery($update)->execute();
        $this->messages[] = '"' . self::GROUP_TITLE . '" added to the groups allowed API tokens (plugin User - Joomla API Token)';
    }

    private function ensureUser(int $groupId): int {
        $userId = $this->userId();
        if ($userId === 0) {
            $user = (object) [
                'name' => self::NAME,
                'username' => self::USERNAME,
                'email' => self::EMAIL,
                // Nobody knows this password: the user only ever signs in with its API token
                'password' => UserHelper::hashPassword(bin2hex(Crypt::genRandomBytes(32))),
                'block' => 0,
                'sendEmail' => 0,
                'registerDate' => Factory::getDate()->toSql(),
                'activation' => '',
                'params' => '{}',
                'requireReset' => 0,
            ];
            $this->db->insertObject('#__users', $user, 'id');
            $userId = (int) $user->id;
            $this->messages[] = 'User "' . self::NAME . '" created (id ' . $userId . ')';
        } else {
            // The API refuses a blocked user, one awaiting activation or one that must reset its password
            $query = $this->db->getQuery(true)
                    ->update($this->db->quoteName('#__users'))
                    ->set($this->db->quoteName('block') . ' = 0')
                    ->set($this->db->quoteName('activation') . ' = ' . $this->db->quote(''))
                    ->set($this->db->quoteName('requireReset') . ' = 0')
                    ->where($this->db->quoteName('id') . ' = :id')
                    ->where('(' . $this->db->quoteName('block') . ' <> 0 OR ' . $this->db->quoteName('activation') . ' <> ' . $this->db->quote('')
                            . ' OR ' . $this->db->quoteName('requireReset') . ' <> 0)')
                    ->bind(':id', $userId, ParameterType::INTEGER);
            $this->db->setQuery($query)->execute();
            if ($this->db->getAffectedRows() > 0) {
                $this->messages[] = 'User "' . self::NAME . '" unblocked';
            }
        }

        // Only in the scan group, so it has no other permissions
        $query = $this->db->getQuery(true)
                ->select($this->db->quoteName('group_id'))
                ->from($this->db->quoteName('#__user_usergroup_map'))
                ->where($this->db->quoteName('user_id') . ' = :id')
                ->bind(':id', $userId, ParameterType::INTEGER);
        $groups = array_map('intval', (array) $this->db->setQuery($query)->loadColumn());
        if ($groups !== [$groupId]) {
            $delete = $this->db->getQuery(true)
                    ->delete($this->db->quoteName('#__user_usergroup_map'))
                    ->where($this->db->quoteName('user_id') . ' = :id')
                    ->bind(':id', $userId, ParameterType::INTEGER);
            $this->db->setQuery($delete)->execute();
            $map = (object) ['user_id' => $userId, 'group_id' => $groupId];
            $this->db->insertObject('#__user_usergroup_map', $map);
            if (count($groups) > 0) {
                $this->messages[] = 'User "' . self::NAME . '" now only in group "' . self::GROUP_TITLE . '"';
            }
        }

        return $userId;
    }

    private function ensureToken(int $userId, bool $renew): void {
        $seed = $this->profileValue($userId, self::TOKEN_PREFIX . '.token');
        $enabled = $this->profileValue($userId, self::TOKEN_PREFIX . '.enabled');
        if ($seed !== '' && $enabled === '1' && !$renew) {
            return;
        }

        if ($seed === '' || $renew) {
            $seed = base64_encode(Crypt::genRandomBytes(self::SEED_BYTES));
        }
        $key = self::TOKEN_PREFIX . '.%';
        $delete = $this->db->getQuery(true)
                ->delete($this->db->quoteName('#__user_profiles'))
                ->where($this->db->quoteName('user_id') . ' = :id')
                ->where($this->db->quoteName('profile_key') . ' LIKE :key')
                ->bind(':id', $userId, ParameterType::INTEGER)
                ->bind(':key', $key);
        $this->db->setQuery($delete)->execute();
        $order = 1;
        foreach (['token' => $seed, 'enabled' => '1'] as $name => $value) {
            $row = (object) [
                'user_id' => $userId,
                'profile_key' => self::TOKEN_PREFIX . '.' . $name,
                'profile_value' => $value,
                'ordering' => $order++,
            ];
            $this->db->insertObject('#__user_profiles', $row);
        }
        $this->messages[] = $renew ? 'New API token issued: the old one no longer works' : 'API token enabled';
    }

    private function profileValue(int $userId, string $key): string {
        $query = $this->db->getQuery(true)
                ->select($this->db->quoteName('profile_value'))
                ->from($this->db->quoteName('#__user_profiles'))
                ->where($this->db->quoteName('user_id') . ' = :id')
                ->where($this->db->quoteName('profile_key') . ' = :key')
                ->bind(':id', $userId, ParameterType::INTEGER)
                ->bind(':key', $key);

        return (string) $this->db->setQuery($query)->loadResult();
    }
}
