<?php

// Checks the ramblers.tools catalogue and the rows of the report Extensions and versions.
// Run with: php tests/CatalogueHelperTest.php

define('_JEXEC', 1);
// Stand-ins for the two Joomla database names the helpers use, so they load without Joomla
if (!interface_exists('Joomla\Database\DatabaseInterface')) {
    eval('namespace Joomla\Database; interface DatabaseInterface {} class ParameterType { const STRING = "string"; }');
}
require dirname(__DIR__) . '/com_ra_tools/site/src/Helpers/InventoryHelper.php';
require dirname(__DIR__) . '/com_ra_tools/site/src/Helpers/CatalogueHelper.php';

use Ramblers\Component\Ra_tools\Site\Helpers\CatalogueHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\InventoryHelper;

function check($condition, string $what): void {
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $what);
    }
    echo "ok  $what\n";
}

function refused(string $json): string {
    try {
        CatalogueHelper::parse($json);
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
    return '';
}

function catalogue(array $products): string {
    return json_encode(['meta' => ['format' => 1], 'data' => $products]);
}

function product(string $id, array $extensions, array $extra = []): array {
    return ['type' => 'products', 'id' => $id, 'attributes' => $extra + ['name' => strtoupper($id), 'extensions' => $extensions]];
}

// The copy shipped in docs, for uploading to ramblers.tools
$shipped = CatalogueHelper::parse(file_get_contents(dirname(__DIR__) . '/docs/catalogue.json'));
check($shipped['problems'] === [], 'docs/catalogue.json has no problems');
check(count($shipped['products']) === 8, 'docs/catalogue.json lists 8 products');
foreach ($shipped['products'] as $id => $product) {
    check(count(array_filter($product['extensions'], fn($e) => $e['main'])) === 1, "$id has one main extension");
}
check(count(CatalogueHelper::wanted($shipped)) === 35, 'docs/catalogue.json asks about 35 extensions');
check($shipped['products']['ra-tools']['extensions']['package:pkg_ra_tools']['main'] === true, 'RA Tools is reported by its package');

// The document as a whole
check(refused('not json') !== '', 'something that is not JSON is refused');
check(refused('{"meta":{"format":1}}') !== '', 'a document with no data list is refused');
check(refused('{"data":[]}') !== '', 'a document that does not give its format is refused');
check(str_contains(refused('{"meta":{"format":2},"data":[]}'), 'update RA Tools'), 'a newer format asks for RA Tools to be updated');
check(CatalogueHelper::parse(catalogue([]))['products'] === [], 'an empty catalogue gives no products');

// One bad product doesn't hide the others
$mixed = CatalogueHelper::parse(catalogue([
    product('good', [['id' => 'component:com_good', 'main' => true]]),
    product('nomain', [['id' => 'component:com_nomain']]),
    product('twomain', [['id' => 'component:com_a', 'main' => true], ['id' => 'module:mod_a', 'main' => true]]),
    product('badid', [['id' => 'plugin:ra_x', 'main' => true]]),
    product('noext', []),
    product('good', [['id' => 'component:com_again', 'main' => true]]),
    ['type' => 'products', 'id' => 'noattr'],
    product('repeat', [['id' => 'component:com_r', 'main' => true], ['id' => 'COMPONENT:com_r']]),
]));
check(array_keys($mixed['products']) === ['good'], 'only the good product is kept');
check(count($mixed['problems']) === 7, 'each bad product is reported');
check(str_contains($mixed['problems'][0], 'nomain') && str_contains($mixed['problems'][0], 'no main'), 'a product with no main extension is named');
check(str_contains($mixed['problems'][1], 'more than one main'), 'a product with two main extensions is reported');
check(str_contains($mixed['problems'][2], 'folder'), 'an extension id the endpoint would refuse is reported');
check(str_contains($mixed['problems'][4], 'more than once'), 'a product listed twice is reported');
check(str_contains($mixed['problems'][6], 'com_r more than once'), 'an extension listed twice in a product is reported');
$big = array_map(fn($i) => product('p' . $i, array_map(fn($j) => ['id' => "component:com_{$i}_{$j}", 'main' => $j === 0], range(0, 49))), range(1, 5));
check(count(CatalogueHelper::parse(catalogue($big))['products']) === 4, 'products past 200 extensions in all are left out');

// Odd values are made safe
$odd = CatalogueHelper::parse(catalogue([product('x', [['id' => 'component:com_x', 'main' => 1, 'name' => '']],
        ['url' => 'javascript:alert(1)', 'latest_version' => ['4'], 'latest_published' => 20261216])]))['products']['x'];
check($odd['url'] === '', 'a url that is not https is dropped');
check($odd['latest_version'] === '' && $odd['latest_published'] === '20261216', 'versions and dates are kept only as text');
check($odd['extensions']['component:com_x']['name'] === 'com_x', 'an extension with no name is shown by its element');

// Comparing versions
check(CatalogueHelper::compare('4.6.0', 'v4.6.0') === 0, 'a leading v on the release tag is ignored');
check(CatalogueHelper::compare('4.5.9', '4.6.0') === -1, 'an older version is behind');
check(CatalogueHelper::compare('4.6.2', '4.6.0') === 1, 'a beta newer than the latest release is ahead');
check(CatalogueHelper::compare('4.6.10', '4.6.9') === 1, 'versions compare by number, not as text');
check(CatalogueHelper::compare('4.6.0-dev', '4.6.0') === -1, 'a dev build is behind its release');
check(CatalogueHelper::compare('CVS: 1.0.2', '1.0.2') === 0, 'leading text such as "CVS: " is ignored');
check(CatalogueHelper::compare('', '1.0') === null && CatalogueHelper::compare('1.0', 'latest') === null, 'something that is not a version gives null');

// The rows of the report
$catalogue = CatalogueHelper::parse(catalogue([
    product('tools', [['id' => 'package:pkg_ra_tools', 'main' => true], ['id' => 'component:com_ra_tools'], ['id' => 'plugin.webservices:ra_tools']],
            ['latest_version' => 'v4.6.0', 'url' => 'https://github.com/Ramblers-Tools/ra-tools']),
    product('events', [['id' => 'package:pkg_ra_events', 'main' => true], ['id' => 'component:com_ra_events']], ['latest_version' => '2.20.9']),
    product('setup', [['id' => 'component:com_ra_setup', 'main' => true]]),
    product('mailman', [['id' => 'package:pkg_ra_mailman', 'main' => true]], ['latest_version' => '5.2.0']),
]));
$rows_in = [
    ['type' => 'package', 'folder' => '', 'element' => 'pkg_ra_tools', 'enabled' => 1, 'manifest_cache' => '{"version":"4.5.0"}'],
    ['type' => 'component', 'folder' => '', 'element' => 'com_ra_tools', 'enabled' => 1, 'manifest_cache' => '{"version":"4.5.0"}'],
    ['type' => 'plugin', 'folder' => 'webservices', 'element' => 'ra_tools', 'enabled' => 0, 'manifest_cache' => '{"version":"4.0.18"}'],
    ['type' => 'component', 'folder' => '', 'element' => 'com_ra_events', 'enabled' => 1, 'manifest_cache' => '{"version":"2.20.9"}'],
    ['type' => 'component', 'folder' => '', 'element' => 'com_ra_setup', 'enabled' => 1, 'manifest_cache' => '{"version":"0.2.8"}'],
    ['type' => 'package', 'folder' => '', 'element' => 'pkg_ra_mailman', 'enabled' => 1, 'manifest_cache' => '{"version":"5.2.1"}'],
];
$found = InventoryHelper::match(CatalogueHelper::wanted($catalogue), $rows_in);
$rows = CatalogueHelper::rows($catalogue, $found, ['component:com_ra_tools' => '4.5.0-2026-12-01']);

check($rows['tools']['installed'] && $rows['tools']['status'] === CatalogueHelper::BEHIND, 'a product behind its latest release says so');
check($rows['tools']['extensions']['component:com_ra_tools']['status'] === CatalogueHelper::UNKNOWN, 'only the main extension is compared with the release');
check($rows['tools']['extensions']['plugin.webservices:ra_tools']['enabled'] === 0, 'a disabled plugin shows as not enabled');
check($rows['tools']['extensions']['plugin.webservices:ra_tools']['type'] === 'plugin', 'the type leaves out the folder');
check($rows['tools']['extensions']['component:com_ra_tools']['schema'] === '4.5.0-2026-12-01', 'the schema version is shown');
check($rows['events']['installed'] && $rows['events']['without_package'] && $rows['events']['status'] === CatalogueHelper::CURRENT,
        'a component installed without its package counts as the product, at the component\'s version');
check($rows['events']['extensions']['component:com_ra_events']['status'] === CatalogueHelper::CURRENT
        && $rows['events']['extensions']['package:pkg_ra_events']['status'] === CatalogueHelper::MISSING, '...and the component row carries the status');
check(!$rows['tools']['without_package'], 'a product installed by its package is not flagged');
$pluginOnly = CatalogueHelper::rows($catalogue, ['plugin.webservices:ra_tools' => $found['plugin.webservices:ra_tools']]);
check(!$pluginOnly['tools']['installed'] && $pluginOnly['tools']['status'] === CatalogueHelper::MISSING,
        'a product with only a plugin installed is not installed');
check($pluginOnly['tools']['extensions']['plugin.webservices:ra_tools']['installed'], '...but the plugin still shows as installed');
check($rows['setup']['installed'] && $rows['setup']['status'] === CatalogueHelper::UNKNOWN, 'a product with no known release has no status');
check($rows['mailman']['status'] === CatalogueHelper::AHEAD, 'a version newer than the release is ahead');
check($rows['events']['extensions']['package:pkg_ra_events']['enabled'] === null, 'something not installed has no enabled flag');
check(array_keys($rows) === ['tools', 'events', 'setup', 'mailman'], 'products keep the catalogue order');

echo "All catalogue checks passed\n";
