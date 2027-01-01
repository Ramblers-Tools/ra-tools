<?php

/**
 * Tests the inventory endpoint from start to finish: calls this site's own
 * GET /api/index.php/v1/ra_tools/inventory with the scan user's token, exactly as ramblers.tools will, and
 * checks the reply against what the database says. That proves the route, the plugins, the token and the
 * permission before the token is given to ramblers.tools.
 *
 * The extensions asked about are those in the ramblers.tools catalogue, or RA Tools' own if the catalogue
 * can't be read.
 *
 * Some hosts don't let a site call itself over HTTP. Then the test fails to connect even though ramblers.tools
 * may well be able to reach the site; interpret() says so.
 *
 * interpret() is kept apart from Joomla so that tests/ApiSelfTestHelperTest.php can check it.
 *
 * 16/12/26 CB Created
 * 17/12/26 CB a 403 also points to "Access Web Services", which Joomla 5.4.11 and later require
 */

namespace Ramblers\Component\Ra_tools\Administrator\Helpers;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Ramblers\Component\Ra_tools\Site\Helpers\CatalogueHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\InventoryHelper;

final class ApiSelfTestHelper {

    public const ENDPOINT = 'api/index.php/v1/ra_tools/inventory';

    /** Asked about when the catalogue can't be read */
    public const FALLBACK_IDS = ['package:pkg_ra_tools', 'component:com_ra_tools', 'plugin.webservices:ra_tools'];

    private const TIMEOUT = 30;

    /**
     * Runs the test.
     *
     * @return  array  As interpret, plus 'url', 'seconds' and 'source' (where the list of extensions came from)
     */
    public static function run(string $token, ?DatabaseInterface $db = null): array {
        $db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
        $source = 'the ramblers.tools catalogue';
        try {
            $wanted = CatalogueHelper::wanted(CatalogueHelper::load());
        } catch (\Throwable $e) {
            $wanted = [];
        }
        if (count($wanted) === 0) {
            $wanted = InventoryHelper::parseFilter(implode(',', self::FALLBACK_IDS));
            $source = 'RA Tools itself (the catalogue could not be read)';
        }

        $url = rtrim(Uri::root(), '/') . '/' . self::ENDPOINT . '?filter[extensions]=' . rawurlencode(implode(',', array_keys($wanted)));
        $started = microtime(true);
        $body = '';
        $error = 'This server has no cURL';
        $status = 0;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => self::TIMEOUT,
                CURLOPT_HTTPHEADER => ['Accept: application/vnd.api+json', 'X-Joomla-Token: ' . $token],
                CURLOPT_USERAGENT => 'RA-Tools API self-test',
            ]);
            $body = (string) curl_exec($ch);
            $error = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        }
        $seconds = round(microtime(true) - $started, 2);

        $result = self::interpret($status, $error, $body, InventoryHelper::lookup($db, $wanted));

        return $result + ['url' => $url, 'seconds' => $seconds, 'source' => $source, 'requested' => count($wanted)];
    }

    /**
     * Works out what the reply means.
     *
     * @param   int     $status  HTTP status, 0 if there was no reply
     * @param   string  $error   cURL's error, '' if none
     * @param   string  $body    The reply
     * @param   array   $local   InventoryHelper::lookup for the same extensions, read directly from the database
     *
     * @return  array  ['ok' => bool, 'status' => int, 'summary' => string, 'details' => string[]]
     */
    public static function interpret(int $status, string $error, string $body, array $local): array {
        $document = json_decode($body, true);
        $title = is_array($document) ? (string) ($document['errors'][0]['title'] ?? '') : '';
        $fail = function (string $summary, array $details = []) use ($status, $title) {
            if ($title !== '') {
                array_unshift($details, 'The API replied: ' . $title);
            }
            return ['ok' => false, 'status' => $status, 'summary' => $summary, 'details' => $details];
        };

        if ($status === 0) {
            return $fail('This site could not reach its own API' . ($error !== '' ? ': ' . $error : ''), [
                'Some hosts don\'t let a site call itself. If so, ramblers.tools may still be able to reach it: ask the master to scan this site to be sure.',
                'Otherwise check the address is right, and that the site has a valid HTTPS certificate.',
            ]);
        }
        if ($status === 404) {
            return $fail('The inventory route was not found (HTTP 404)', [
                'Check that the plugin "Web Services - RA Tools" is enabled, and is version 4.0.18 or later.',
                'Check that the Joomla API is reachable at /api/index.php: some hosts or .htaccess rules block it.',
            ]);
        }
        if ($status === 401) {
            return $fail('The token was not accepted (HTTP 401)', [
                'Check that the plugins "API Authentication - Token" and "User - Joomla API Token" are enabled.',
                'Check that the group "' . ScanUserHelper::GROUP_TITLE . '" is in the allowed user groups of "User - Joomla API Token".',
                'Use "Set up the scan user" to put the user, group and token right.',
            ]);
        }
        if ($status === 403) {
            return $fail('The scan user is not allowed to use the endpoint (HTTP 403)', [
                'Check that the group "' . ScanUserHelper::GROUP_TITLE . '" has "Access Web Services" and "Report installed extensions" in the RA Tools permissions, and API login in the Global Configuration permissions.',
                'Joomla 5.4.11 and later refuse an API route that needs a token unless the user has "Access Web Services" on that component.',
                'Use "Set up the scan user" to put them right.',
            ]);
        }
        if ($status !== 200) {
            return $fail('The API replied with HTTP ' . $status);
        }
        if (!is_array($document) || !isset($document['data']) || !is_array($document['data'])) {
            return $fail('The API replied, but not with a JSON:API document', [
                'Something on the site, such as a plugin or a PHP warning, may be adding to the reply.',
            ]);
        }

        // Compare what the API says with the database
        $reported = [];
        foreach ($document['data'] as $item) {
            if (is_array($item) && isset($item['id'])) {
                $reported[(string) $item['id']] = (array) ($item['attributes'] ?? []);
            }
        }
        $details = [];
        foreach ($local as $id => $here) {
            if (!isset($reported[$id])) {
                $details[] = $id . ' is installed but the API did not report it';
            } elseif ((string) ($reported[$id]['version'] ?? '') !== (string) ($here['version'] ?? '')
                    || (int) ($reported[$id]['enabled'] ?? -1) !== (int) ($here['enabled'] ?? 0)) {
                $details[] = $id . ': the API says version ' . ($reported[$id]['version'] ?? '?') . ', enabled ' . ($reported[$id]['enabled'] ?? '?')
                        . '; the database says version ' . ($here['version'] ?? '?') . ', enabled ' . ($here['enabled'] ?? '?');
            }
        }
        foreach (array_diff_key($reported, $local) as $id => $attributes) {
            $details[] = $id . ' was reported by the API but is not installed';
        }
        if (count($details) > 0) {
            return ['ok' => false, 'status' => $status, 'summary' => 'The API replied, but its answer does not match the database', 'details' => $details];
        }

        $meta = (array) ($document['meta'] ?? []);
        $summary = 'The API works: it reported ' . count($reported) . ' installed extension' . (count($reported) === 1 ? '' : 's')
                . ', matching the database';
        $details = [];
        foreach (['organisation_code' => 'Reports itself as', 'website' => 'Website', 'ra_tools_version' => 'RA Tools version'] as $key => $label) {
            if (isset($meta[$key]) && $meta[$key] !== '') {
                $details[] = $label . ': ' . $meta[$key];
            }
        }
        if (($meta['organisation_code'] ?? '') === '') {
            $details[] = 'The site reports no organisation code: set the Default Group code in the RA Tools options.';
        }

        return ['ok' => true, 'status' => $status, 'summary' => $summary, 'details' => $details];
    }
}
