<?php

/**
 * The report "Extensions and versions": every product and extension in the ramblers.tools catalogue, whether it
 * is installed here, whether it is enabled, and its local and latest versions. Below it, any other Ramblers
 * extensions installed on this site that the catalogue doesn't list.
 *
 * Used by System Reports (ReportsController::showExtensions) and the site menu item "Show software versions".
 * Replaces ToolsHelper::showExtensions, which used a fixed list of extensions.
 *
 * 16/12/26 CB Created
 * 17/12/26 Claude one table: products in alphabetical order, each followed by its extensions in alphabetical order,
 *          then the other Ramblers extensions on this site as the last group
 */

namespace Ramblers\Component\Ra_tools\Site\Helpers;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

final class ExtensionsReport {

    private const STATUS_TEXT = [
        CatalogueHelper::CURRENT => ['Up to date', 'success'],
        CatalogueHelper::BEHIND => ['Update available', 'warning'],
        CatalogueHelper::AHEAD => ['Newer than the latest release', 'info'],
        CatalogueHelper::UNKNOWN => ['', 'secondary'],
        CatalogueHelper::MISSING => ['Not installed', 'light'],
    ];

    /** Elements of other Ramblers extensions, listed when they are installed but not in the catalogue. */
    private const OTHER_PATTERNS = ['com\_ra\_%', 'mod\_ra\_%', 'pkg\_ra\_%', 'lib\_ra\_%', 'ra\_%', '%ramblers%'];
    private const OTHER_ELEMENTS = ['com_hy_schema', 'mod_rafooter', 'mod_raheader'];

    private DatabaseInterface $db;

    public function __construct(?DatabaseInterface $db = null) {
        $this->db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
    }

    /**
     * The whole report, as HTML.
     *
     * @param   bool    $refresh     Read the catalogue from ramblers.tools again, rather than the copy from the last day
     * @param   string  $refreshUrl  Where the "Read it again" link goes; no link if ''
     */
    public function render(bool $refresh = false, string $refreshUrl = ''): string {
        $html = '';
        $catalogueIds = [];
        $rows = [];
        try {
            $catalogue = CatalogueHelper::load($refresh);
            $wanted = CatalogueHelper::wanted($catalogue);
            $catalogueIds = array_keys($wanted);
            $rows = CatalogueHelper::rows($catalogue, InventoryHelper::lookup($this->db, $wanted), $this->schemas($wanted));
            $html .= $this->renderSource($catalogue, $refreshUrl);
            foreach ($catalogue['problems'] as $problem) {
                $html .= '<div class="alert alert-warning">Left out of the catalogue: ' . self::esc($problem) . '</div>';
            }
        } catch (RuntimeException $e) {
            $html .= '<div class="alert alert-danger">' . self::esc($e->getMessage()) . '</div>';
            if ($refreshUrl !== '') {
                $html .= '<p><a class="btn btn-secondary btn-sm" href="' . self::esc($refreshUrl) . '">Try again</a></p>';
            }
        }

        $others = $this->others($catalogueIds);
        if (count($rows) > 0 || count($others) > 0) {
            $html .= $this->renderTable($rows, $others, count($catalogueIds) > 0);
        }

        return $html;
    }

    private function renderSource(array $catalogue, string $refreshUrl): string {
        $generated = (string) ($catalogue['meta']['generated'] ?? '');
        $html = '<p class="text-muted">Catalogue from ' . self::esc($catalogue['url'])
                . ($generated !== '' ? ', generated ' . self::esc($generated) : '')
                . ', read ' . self::esc($catalogue['fetched']) . '.';
        if ($refreshUrl !== '') {
            $html .= ' <a href="' . self::esc($refreshUrl) . '">Read it again</a>';
        }

        return $html . '</p>';
    }

    /**
     * One table: each product, in alphabetical order, as a heading row followed by its extensions in alphabetical
     * order; then the installed Ramblers extensions that the catalogue doesn't list.
     */
    private function renderTable(array $rows, array $others, bool $haveCatalogue): string {
        $html = '';
        if (count($rows) > 0) {
            $installed = count(array_filter($rows, fn($row) => $row['installed']));
            $html .= '<p>' . count($rows) . ' products, ' . $installed . ' installed on this site.</p>';
        }
        usort($rows, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        $html .= '<table class="table table-sm table-bordered w-auto"><thead><tr>'
                . '<th>Product / extension</th><th>Type</th><th>Installed</th><th>Enabled</th>'
                . '<th>Version here</th><th>Latest release</th><th>DB schema</th><th>Status</th>'
                . '</tr></thead><tbody>';
        foreach ($rows as $row) {
            [$text, $colour] = self::STATUS_TEXT[$row['status']];
            $name = self::esc($row['name']);
            if ($row['url'] !== '') {
                $name = '<a href="' . self::esc($row['url']) . '" target="_blank" rel="noopener">' . $name . '</a>';
            }
            $latest = self::esc($row['latest_version'] !== '' ? $row['latest_version'] : 'not known');
            if ($row['latest_published'] !== '') {
                $latest .= ' <span class="text-muted small">(' . self::esc($row['latest_published']) . ')</span>';
            }
            $status = self::badge('Not installed', 'light');
            if ($row['installed']) {
                $status = self::badge($text !== '' ? $text : 'Installed', $colour);
                if ($row['without_package']) {
                    $status .= ' ' . self::badge('Installed without its package', 'secondary');
                }
            }
            $html .= '<tr class="table-active"><th colspan="5">' . $name . '</th><td>' . $latest . '</td><td></td>'
                    . '<td>' . $status . '</td></tr>';
            $extensions = $row['extensions'];
            uksort($extensions, fn($a, $b) => strnatcasecmp($extensions[$a]['name'], $extensions[$b]['name']) ?: strcmp($a, $b));
            foreach ($extensions as $id => $extension) {
                [$text, $colour] = self::STATUS_TEXT[$extension['status']];
                $html .= '<tr' . ($extension['installed'] ? '' : ' class="text-muted"') . '>'
                        . '<td class="ps-4">' . self::esc($extension['name'])
                        . ($extension['main'] ? ' <span class="badge bg-primary">main</span>' : '')
                        . '<br><code class="small">' . self::esc($id) . '</code></td>'
                        . '<td>' . self::esc(ucfirst($extension['type'])) . '</td>'
                        . '<td>' . ($extension['installed'] ? 'Yes' : 'No') . '</td>'
                        . '<td>' . self::enabled($extension) . '</td>'
                        . '<td>' . self::esc($extension['version']) . '</td>'
                        . '<td></td>'
                        . '<td>' . self::esc($extension['schema']) . '</td>'
                        . '<td>' . ($extension['installed'] && $text !== '' ? self::badge($text, $colour) : '') . '</td>'
                        . '</tr>';
            }
        }

        if (count($others) > 0) {
            uksort($others, fn($a, $b) => strnatcasecmp($others[$a]['name'], $others[$b]['name']) ?: strcmp($a, $b));
            $heading = $haveCatalogue ? 'Other Ramblers extensions on this site' : 'Ramblers extensions on this site';
            $note = $haveCatalogue ? '<br><span class="small fw-normal">Installed here but not in the catalogue: they may be private, retired or not yet catalogued</span>' : '';
            $html .= '<tr class="table-active"><th colspan="8">' . $heading . $note . '</th></tr>';
            foreach ($others as $id => $other) {
                $html .= '<tr><td class="ps-4">' . self::esc($other['name']) . '<br><code class="small">' . self::esc($id) . '</code></td>'
                        . '<td>' . self::esc(ucfirst($other['type'])) . '</td>'
                        . '<td>Yes</td>'
                        . '<td>' . self::enabled($other) . '</td>'
                        . '<td>' . self::esc($other['version']) . '</td>'
                        . '<td></td>'
                        . '<td>' . self::esc($other['schema']) . '</td>'
                        . '<td></td></tr>';
            }
        }

        return $html . '</tbody></table>';
    }

    /**
     * Database schema versions of the installed extensions asked for, keyed by id.
     */
    private function schemas(array $wanted): array {
        if (count($wanted) === 0) {
            return [];
        }
        $db = $this->db;
        $query = $db->getQuery(true)
                ->select($db->quoteName(['e.type', 'e.folder', 'e.element', 's.version_id']))
                ->from($db->quoteName('#__extensions', 'e'))
                ->join('INNER', $db->quoteName('#__schemas', 's'), $db->quoteName('s.extension_id') . ' = ' . $db->quoteName('e.extension_id'))
                ->whereIn($db->quoteName('e.element'), array_values(array_unique(array_column($wanted, 'element'))), ParameterType::STRING);
        $schemas = [];
        foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
            $id = InventoryHelper::id(strtolower($row->type), $row->type === 'plugin' ? strtolower($row->folder) : '', strtolower($row->element));
            if (isset($wanted[$id])) {
                $schemas[$id] = (string) $row->version_id;
            }
        }

        return $schemas;
    }

    /**
     * Installed Ramblers extensions that aren't in the catalogue.
     */
    private function others(array $catalogueIds): array {
        $db = $this->db;
        $conditions = [];
        foreach (self::OTHER_PATTERNS as $pattern) {
            $conditions[] = $db->quoteName('e.element') . ' LIKE ' . $db->quote($pattern);
        }
        $conditions[] = $db->quoteName('e.element') . ' IN (' . implode(',', array_map([$db, 'quote'], self::OTHER_ELEMENTS)) . ')';
        $query = $db->getQuery(true)
                ->select($db->quoteName(['e.name', 'e.type', 'e.folder', 'e.element', 'e.enabled', 'e.client_id', 'e.manifest_cache', 's.version_id']))
                ->from($db->quoteName('#__extensions', 'e'))
                ->join('LEFT', $db->quoteName('#__schemas', 's'), $db->quoteName('s.extension_id') . ' = ' . $db->quoteName('e.extension_id'))
                ->where('(' . implode(' OR ', $conditions) . ')')
                ->order($db->quoteName(['e.type', 'e.element', 'e.client_id']));

        $exclude = array_flip($catalogueIds);
        $others = [];
        foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
            $type = strtolower($row->type);
            $id = InventoryHelper::id($type, $type === 'plugin' ? strtolower($row->folder) : '', strtolower($row->element));
            if (isset($exclude[$id])) {
                continue;
            }
            if (isset($others[$id])) {
                // Same element installed for both site and administrator
                $id .= ' (' . ((int) $row->client_id === 1 ? 'administrator' : 'site') . ')';
            }
            $manifest = json_decode((string) $row->manifest_cache, true);
            $others[$id] = [
                'name' => (string) $row->name,
                'type' => $type,
                'enabled' => (int) $row->enabled,
                'installed' => true,
                'version' => is_array($manifest) ? (string) ($manifest['version'] ?? '') : '',
                'schema' => (string) $row->version_id,
            ];
        }

        return $others;
    }

    private static function enabled(array $extension): string {
        if (empty($extension['installed']) || $extension['type'] === 'package') {
            return '';
        }

        return (int) $extension['enabled'] === 1 ? 'Yes' : '<span class="text-danger">No</span>';
    }

    private static function badge(string $text, string $colour): string {
        return '<span class="badge bg-' . $colour . ($colour === 'light' ? ' text-dark' : '') . '">' . self::esc($text) . '</span>';
    }

    private static function esc($value): string {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
