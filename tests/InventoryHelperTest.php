<?php

// Checks the extension inventory for the product scan. Run with: php tests/InventoryHelperTest.php

define('_JEXEC', 1);
// Stand-ins for the two Joomla interfaces the helper names, so it loads without Joomla
if (!interface_exists('Joomla\Database\DatabaseInterface')) {
    eval('namespace Joomla\Database; interface DatabaseInterface {} class ParameterType { const STRING = "string"; }');
}
require dirname(__DIR__) . '/com_ra_tools/site/src/Helpers/InventoryHelper.php';

use Ramblers\Component\Ra_tools\Site\Helpers\InventoryHelper;

function check($condition, string $what): void {
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $what);
    }
    echo "ok  $what\n";
}

function refused(string $filter): string {
    try {
        InventoryHelper::parseFilter($filter);
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
    return '';
}

// Reading the filter
$wanted = InventoryHelper::parseFilter('package:pkg_ra_events, component:COM_RA_EVENTS,plugin.webservices:ra_events,,plugin.console:ra_events');
check(array_keys($wanted) === ['package:pkg_ra_events', 'component:com_ra_events', 'plugin.webservices:ra_events', 'plugin.console:ra_events'],
        'entries are read in order, trimmed, lower-cased and empty ones skipped');
check($wanted['plugin.webservices:ra_events'] === ['type' => 'plugin', 'folder' => 'webservices', 'element' => 'ra_events'],
        'a plugin entry keeps its folder');
check(count(InventoryHelper::parseFilter('component:com_ra_tools,component:com_ra_tools')) === 1, 'a repeated entry is counted once');
check(refused('') !== '', 'an empty list is refused');
check(refused(' , ') !== '', 'a list of only commas is refused');
check(refused(implode(',', array_map(fn($i) => 'component:com_x' . $i, range(1, 201)))) !== '', 'more than 200 entries are refused');
check(refused(implode(',', array_map(fn($i) => 'component:com_x' . $i, range(1, 200)))) === '', '200 entries are accepted');
check(refused('plugin:ra_events') !== '', 'a plugin without a folder is refused');
check(refused('component.site:com_ra_tools') !== '', 'a folder on anything but a plugin is refused');
check(refused('widget:com_ra_tools') !== '', 'an unknown type is refused');
check(refused("component:com_ra_tools' OR 1=1") !== '', 'an element with a quote is refused');
check(refused('component:../../etc') !== '', 'an element with a slash is refused');
check(strpos(refused('component:' . str_repeat('x', 300)), '...') !== false, 'a long bad entry is shortened in the message');

// Matching rows of #__extensions
$rows = [
    (object) ['type' => 'package', 'folder' => '', 'element' => 'pkg_ra_events', 'enabled' => 1, 'manifest_cache' => '{"version":"2.20.9"}'],
    (object) ['type' => 'component', 'folder' => '', 'element' => 'com_ra_events', 'enabled' => '1', 'manifest_cache' => '{"name":"x","version":"2.20.9"}'],
    (object) ['type' => 'plugin', 'folder' => 'webservices', 'element' => 'ra_events', 'enabled' => 0, 'manifest_cache' => '{"version":"1.0.2"}'],
    // Same element in another folder, not asked for
    (object) ['type' => 'plugin', 'folder' => 'system', 'element' => 'ra_events', 'enabled' => 1, 'manifest_cache' => '{"version":"9.9.9"}'],
    // Not asked for at all
    (object) ['type' => 'component', 'folder' => '', 'element' => 'com_users', 'enabled' => 1, 'manifest_cache' => '{"version":"5.2.4"}'],
];
$found = InventoryHelper::match($wanted, $rows);
check(array_keys($found) === ['package:pkg_ra_events', 'component:com_ra_events', 'plugin.webservices:ra_events'],
        'only installed extensions that were asked for are reported, in the order asked for');
check(!isset($found['plugin.console:ra_events']), 'an extension that is not installed is left out');
check($found['plugin.webservices:ra_events'] === ['element' => 'ra_events', 'type' => 'plugin', 'folder' => 'webservices', 'version' => '1.0.2', 'enabled' => 0],
        'a plugin is matched on its folder, with version and enabled flag');
check($found['package:pkg_ra_events']['folder'] === null && $found['component:com_ra_events']['enabled'] === 1,
        'folder is null for anything but a plugin, and enabled is an integer');
$noManifest = InventoryHelper::match(InventoryHelper::parseFilter('component:com_ra_tools'),
        [['type' => 'component', 'folder' => '', 'element' => 'com_ra_tools', 'enabled' => 1, 'manifest_cache' => '']]);
check($noManifest['component:com_ra_tools']['version'] === null, 'a missing manifest gives a null version');

// The document
$document = InventoryHelper::document($found, ['organisation_code' => 'NS03', 'requested' => 4]);
check(count($document['data']) === 3 && $document['data'][2]['type'] === 'extensions' && $document['data'][2]['id'] === 'plugin.webservices:ra_events',
        'each extension is a JSON:API resource of type extensions');
check($document['meta'] === ['organisation_code' => 'NS03', 'requested' => 4], 'meta is passed through');
check(InventoryHelper::document([], [])['data'] === [], 'nothing found gives an empty data list');
$error = InventoryHelper::error(403, 'No');
check($error['errors'][0]['status'] === '403' && $error['errors'][0]['code'] === 403 && $error['errors'][0]['title'] === 'No',
        'an error has status, code and title, as JsonHelper::getRemoteData expects');

// Discovery (filter[discover]=ra)
check(InventoryHelper::isRamblers('component', 'com_ra_walks') && !InventoryHelper::isRamblers('component', 'com_content'), 'com_ra_* is Ramblers, com_content is not');
check(InventoryHelper::isRamblers('plugin', 'ramblerswalks') && InventoryHelper::isRamblers('plugin', 'ra_events'), 'plugins ra_* and ramblers* are Ramblers');
check(!InventoryHelper::isRamblers('plugin', 'radical') && !InventoryHelper::isRamblers('library', 'ra_x'), 'radical and libraries are not');
$rows = [
    ['extension_id' => 10, 'package_id' => 0, 'type' => 'package', 'folder' => '', 'element' => 'pkg_ra_events', 'enabled' => 1, 'manifest_cache' => '{"version":"2.3.1"}'],
    ['extension_id' => 11, 'package_id' => 10, 'type' => 'component', 'folder' => '', 'element' => 'com_ra_events', 'enabled' => 1, 'manifest_cache' => '{"version":"2.3.1"}'],
    ['extension_id' => 12, 'package_id' => 10, 'type' => 'plugin', 'folder' => 'webservices', 'element' => 'events', 'enabled' => 0, 'manifest_cache' => '{"version":"1.0"}'],
    ['extension_id' => 13, 'package_id' => 0, 'type' => 'component', 'folder' => '', 'element' => 'com_ra_walks', 'enabled' => 0, 'manifest_cache' => '{"version":"0.9"}'],
    ['extension_id' => 14, 'package_id' => 0, 'type' => 'component', 'folder' => '', 'element' => 'com_ra_walks', 'enabled' => 0, 'manifest_cache' => '{"version":"0.9"}'],
    ['extension_id' => 15, 'package_id' => 20, 'type' => 'plugin', 'folder' => 'system', 'element' => 'jce', 'enabled' => 1, 'manifest_cache' => '{}'],
    ['extension_id' => 16, 'package_id' => 0, 'type' => 'plugin', 'folder' => 'console', 'element' => 'ramblerswalks', 'enabled' => 1, 'manifest_cache' => '{"version":"1.0.5"}'],
];
$alreadyFound = ['package:pkg_ra_events' => ['version' => '2.3.1']];
$disc = InventoryHelper::discovered($rows, $alreadyFound);
check(array_keys($disc['found']) === ['component:com_ra_events', 'component:com_ra_walks', 'plugin.console:ramblerswalks', 'plugin.webservices:events'], 'discovers Ramblers names and package members, once each, not what was found');
check($disc['found']['plugin.webservices:events']['package'] === 'pkg_ra_events' && $disc['found']['plugin.webservices:events']['enabled'] === 0, 'a package member names its package, with its enabled flag');
check($disc['found']['component:com_ra_walks']['package'] === null && $disc['found']['component:com_ra_walks']['version'] === '0.9', 'a lone component has no package');
check($disc['found']['component:com_ra_walks']['discovered'] === true && $disc['truncated'] === false, 'marked discovered, not truncated');
$many = [];
for ($i = 1; $i <= InventoryHelper::MAX_ENTRIES + 5; $i++) {
    $many[] = ['extension_id' => $i, 'package_id' => 0, 'type' => 'module', 'folder' => '', 'element' => 'mod_ra_' . $i, 'enabled' => 1, 'manifest_cache' => ''];
}
$capped = InventoryHelper::discovered($many, []);
check(count($capped['found']) === InventoryHelper::MAX_ENTRIES && $capped['truncated'] === true, 'discovery is capped and says so');

echo "All inventory checks passed\n";
