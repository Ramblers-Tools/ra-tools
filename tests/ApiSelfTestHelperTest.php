<?php

// Checks how the API self-test reads the inventory endpoint's reply. Run with: php tests/ApiSelfTestHelperTest.php

define('_JEXEC', 1);
// Stand-ins for the two Joomla database names the helpers use, so they load without Joomla
if (!interface_exists('Joomla\Database\DatabaseInterface')) {
    eval('namespace Joomla\Database; interface DatabaseInterface {} class ParameterType { const STRING = "string"; const INTEGER = "int"; }');
}
require dirname(__DIR__) . '/com_ra_tools/site/src/Helpers/InventoryHelper.php';
require dirname(__DIR__) . '/com_ra_tools/administrator/src/Helpers/ScanUserHelper.php';
require dirname(__DIR__) . '/com_ra_tools/administrator/src/Helpers/ApiSelfTestHelper.php';

use Ramblers\Component\Ra_tools\Administrator\Helpers\ApiSelfTestHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\InventoryHelper;

function check($condition, string $what): void {
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $what);
    }
    echo "ok  $what\n";
}

$local = [
    'package:pkg_ra_tools' => ['element' => 'pkg_ra_tools', 'type' => 'package', 'folder' => null, 'version' => '4.6.3', 'enabled' => 1],
    'plugin.webservices:ra_tools' => ['element' => 'ra_tools', 'type' => 'plugin', 'folder' => 'webservices', 'version' => '4.0.18', 'enabled' => 1],
];
$meta = ['organisation_code' => 'NS03', 'website' => 'https://example.org', 'ra_tools_version' => '4.6.3'];
$good = json_encode(InventoryHelper::document($local, $meta));

$result = ApiSelfTestHelper::interpret(200, '', $good, $local);
check($result['ok'] && str_contains($result['summary'], '2 installed extensions'), 'a reply matching the database passes');
check(in_array('Reports itself as: NS03', $result['details'], true), 'the organisation code is shown');

$noCode = ApiSelfTestHelper::interpret(200, '', json_encode(InventoryHelper::document($local, ['organisation_code' => ''])), $local);
check($noCode['ok'] && str_contains(implode(' ', $noCode['details']), 'Default Group code'), 'a missing organisation code is pointed out');

$changed = $local;
$changed['plugin.webservices:ra_tools']['enabled'] = 0;
$mismatch = ApiSelfTestHelper::interpret(200, '', $good, $changed);
check(!$mismatch['ok'] && str_contains($mismatch['details'][0], 'enabled 1') && str_contains($mismatch['details'][0], 'enabled 0'),
        'a different enabled flag fails and shows both');

$missing = ApiSelfTestHelper::interpret(200, '', json_encode(InventoryHelper::document(array_slice($local, 0, 1), $meta)), $local);
check(!$missing['ok'] && str_contains($missing['details'][0], 'did not report'), 'an extension left out of the reply fails');

$extra = ApiSelfTestHelper::interpret(200, '', $good, array_slice($local, 0, 1));
check(!$extra['ok'] && str_contains($extra['details'][0], 'not installed'), 'an extension reported but not installed fails');

$none = ApiSelfTestHelper::interpret(200, '', json_encode(InventoryHelper::document([], $meta)), []);
check($none['ok'] && str_contains($none['summary'], '0 installed extensions'), 'nothing installed and nothing reported passes');

$unreachable = ApiSelfTestHelper::interpret(0, 'Could not resolve host', '', $local);
check(!$unreachable['ok'] && str_contains($unreachable['summary'], 'Could not resolve host')
        && str_contains($unreachable['details'][0], 'call itself'), 'no connection explains that the host may block calls to itself');

$error401 = ApiSelfTestHelper::interpret(401, '', json_encode(InventoryHelper::error(401, 'Forbidden')), $local);
check(!$error401['ok'] && $error401['details'][0] === 'The API replied: Forbidden', "the API's own error title comes first");
check(str_contains(implode(' ', $error401['details']), 'allowed user groups'), 'a refused token points to the allowed groups');

$details403 = implode(' ', ApiSelfTestHelper::interpret(403, '', '', $local)['details']);
check(str_contains($details403, 'Report installed extensions') && str_contains($details403, 'Access Web Services'),
        'a 403 points to both RA Tools permissions');
check(str_contains(implode(' ', ApiSelfTestHelper::interpret(404, '', '<html>', $local)['details']), 'Web Services - RA Tools'),
        'a 404 points to the web services plugin');
check(ApiSelfTestHelper::interpret(500, '', '', $local)['summary'] === 'The API replied with HTTP 500', 'any other status is given');

$notJson = ApiSelfTestHelper::interpret(200, '', "Warning: something\n" . $good, $local);
check(!$notJson['ok'] && str_contains($notJson['summary'], 'not with a JSON:API document'), 'a reply with something added in front fails');

echo "All API self-test checks passed\n";
