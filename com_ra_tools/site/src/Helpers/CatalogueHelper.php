<?php

/**
 * The catalogue of software that ramblers.tools makes publicly available: each product, its latest release
 * and its extensions. Published by RA Develop on ramblers.tools as a JSON file; read here for the report
 * "Extensions and versions", which shows for every product and extension whether it is installed on this site,
 * whether it is enabled, and its local and latest versions. See product-scan-plan.md, section 3.4.
 *
 * The catalogue lists the same extensions that the product scan asks each site about, and the report looks them
 * up with InventoryHelper, the same code the inventory endpoint uses. So what the report shows is what a scan
 * of this site will record.
 *
 * Format 1:
 *   {"meta": {"format": 1, "generated": "2026-12-16T12:00:00Z", "source": "https://ramblers.tools"},
 *    "data": [{"type": "products", "id": "ra-tools",
 *              "attributes": {"name": "RA Tools", "repository": "ra-tools",
 *                             "url": "https://github.com/Ramblers-Tools/ra-tools",
 *                             "latest_version": "4.6.0", "latest_published": "2026-12-15",
 *                             "extensions": [{"id": "package:pkg_ra_tools", "name": "RA Tools package", "main": true},
 *                                            {"id": "plugin.webservices:ra_tools", "name": "Web Services - RA Tools"}]}}]}
 * Extension ids are those of the inventory endpoint: type[.folder]:element. Each product has one main extension,
 * its package or, if it has none, its component; the product is installed when its main extension is, and the
 * latest version is the main extension's. A site that installed the component on its own, without the package
 * (as older sites did), counts as having the product, at the component's version, and the report says so.
 *
 * Parsing, comparing and building the rows are kept apart from Joomla so that tests/CatalogueHelperTest.php can
 * check them.
 *
 * 16/12/26 CB Created
 */

namespace Ramblers\Component\Ra_tools\Site\Helpers;

\defined('_JEXEC') or die;

use InvalidArgumentException;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use RuntimeException;

final class CatalogueHelper {

    /** Where the catalogue is published, unless the RA Tools option "Software catalogue" says otherwise. */
    public const DEFAULT_URL = 'https://ramblers.tools/media/com_ra_develop/catalogue.json';

    /** The catalogue format this version of RA Tools understands. */
    public const FORMAT = 1;

    /** How long a copy is kept before it is fetched again, in minutes. */
    public const CACHE_MINUTES = 1440;

    /** The largest catalogue accepted, in bytes. */
    private const MAX_BYTES = 524288;

    private const TIMEOUT = 15;
    private const CACHE_GROUP = 'com_ra_tools_catalogue';

    /** Report statuses */
    public const CURRENT = 'current';
    public const BEHIND = 'behind';
    public const AHEAD = 'ahead';
    public const UNKNOWN = 'unknown';
    public const MISSING = 'missing';

    /**
     * Reads a catalogue.
     *
     * A product with a problem is left out and the problem is reported, so that one bad entry doesn't hide the rest.
     *
     * @return  array  ['meta' => [...], 'products' => [id => ['name', 'url', 'latest_version', 'latest_published',
     *                 'extensions' => [ext id => ['name', 'main']]]], 'problems' => string[]]
     *
     * @throws  InvalidArgumentException  When the document as a whole can't be used
     */
    public static function parse(string $json): array {
        $document = json_decode($json, true);
        if (!is_array($document) || !isset($document['data']) || !is_array($document['data'])) {
            throw new InvalidArgumentException('The catalogue is not a JSON document with a data list');
        }
        $meta = is_array($document['meta'] ?? null) ? $document['meta'] : [];
        $format = (int) ($meta['format'] ?? 0);
        if ($format !== self::FORMAT) {
            throw new InvalidArgumentException($format > self::FORMAT
                ? 'The catalogue is in a newer format (' . $format . '): update RA Tools to read it'
                : 'The catalogue does not say which format it is in');
        }

        $products = [];
        $problems = [];
        $count = 0;
        foreach (array_values($document['data']) as $index => $item) {
            $label = 'Product ' . ($index + 1);
            try {
                if (!is_array($item) || !is_string($item['id'] ?? null) || !is_array($item['attributes'] ?? null)) {
                    throw new InvalidArgumentException('has no id or attributes');
                }
                $id = trim($item['id']);
                $attributes = $item['attributes'];
                $label = $id !== '' ? $id : $label;
                if ($id === '' || isset($products[$id])) {
                    throw new InvalidArgumentException($id === '' ? 'has an empty id' : 'appears more than once');
                }
                $name = trim((string) ($attributes['name'] ?? ''));
                if ($name === '') {
                    throw new InvalidArgumentException('has no name');
                }
                $extensions = self::parseExtensions($attributes['extensions'] ?? null);
                $count += count($extensions);
                if ($count > InventoryHelper::MAX_ENTRIES) {
                    throw new InvalidArgumentException('takes the catalogue past ' . InventoryHelper::MAX_ENTRIES . ' extensions');
                }
                $url = (string) ($attributes['url'] ?? '');
                $products[$id] = [
                    'name' => $name,
                    'url' => preg_match('#^https://#i', $url) === 1 ? $url : '',
                    'latest_version' => self::text($attributes['latest_version'] ?? null),
                    'latest_published' => self::text($attributes['latest_published'] ?? null),
                    'extensions' => $extensions,
                ];
            } catch (InvalidArgumentException $e) {
                $problems[] = $label . ' ' . $e->getMessage();
            }
        }

        return ['meta' => $meta, 'products' => $products, 'problems' => $problems];
    }

    /**
     * Every extension in the catalogue, in the form InventoryHelper::lookup wants.
     */
    public static function wanted(array $catalogue): array {
        $ids = [];
        foreach ($catalogue['products'] as $product) {
            $ids = array_merge($ids, array_keys($product['extensions']));
        }

        return count($ids) > 0 ? InventoryHelper::parseFilter(implode(',', array_unique($ids))) : [];
    }

    /**
     * Compares an installed version with the latest release.
     *
     * Leading text such as "v" or "CVS: " is ignored. Returns null when either can't be read as a version number.
     *
     * @return  int|null  -1 behind, 0 the same, 1 newer than the latest release
     */
    public static function compare(string $local, string $latest): ?int {
        $local = self::normalise($local);
        $latest = self::normalise($latest);
        if ($local === null || $latest === null) {
            return null;
        }

        return version_compare($local, $latest);
    }

    /**
     * The rows of the report: one per product, with one per extension.
     *
     * @param   array  $catalogue  From parse
     * @param   array  $found      From InventoryHelper::lookup: id => ['version', 'enabled', ...]
     * @param   array  $schemas    id => database schema version, where there is one
     *
     * @return  array  product id => ['name', 'url', 'latest_version', 'latest_published', 'installed', 'without_package', 'status',
     *                 'extensions' => [ext id => ['name', 'main', 'type', 'installed', 'enabled', 'version',
     *                 'schema', 'status']]]
     */
    public static function rows(array $catalogue, array $found, array $schemas = []): array {
        $rows = [];
        foreach ($catalogue['products'] as $productId => $product) {
            $latest = (string) $product['latest_version'];
            $mainId = (string) array_key_first(array_filter($product['extensions'], fn($e) => $e['main']));
            // Without its package, the product's component stands in for it
            $versionId = $mainId;
            $withoutPackage = false;
            if (!isset($found[$mainId]) && str_starts_with($mainId, 'package:')) {
                foreach (array_keys($product['extensions']) as $id) {
                    if (str_starts_with($id, 'component:') && isset($found[$id])) {
                        $versionId = $id;
                        $withoutPackage = true;
                        break;
                    }
                }
            }

            $extensions = [];
            foreach ($product['extensions'] as $id => $extension) {
                $type = strstr($id, ':', true);
                $type = strstr($type . '.', '.', true);
                $here = $found[$id] ?? null;
                $version = $here !== null ? (string) ($here['version'] ?? '') : '';
                $status = $here === null ? self::MISSING : ($id === $versionId ? self::status($version, $latest) : self::UNKNOWN);
                $extensions[$id] = [
                    'name' => $extension['name'],
                    'main' => $extension['main'],
                    'type' => $type,
                    'installed' => $here !== null,
                    'enabled' => $here !== null ? (int) ($here['enabled'] ?? 0) : null,
                    'version' => $version,
                    'schema' => (string) ($schemas[$id] ?? ''),
                    'status' => $status,
                ];
            }
            $rows[$productId] = [
                'name' => $product['name'],
                'url' => $product['url'],
                'latest_version' => $latest,
                'latest_published' => (string) $product['latest_published'],
                'installed' => isset($found[$versionId]),
                'without_package' => $withoutPackage,
                'status' => $extensions[$versionId]['status'],
                'extensions' => $extensions,
            ];
        }

        return $rows;
    }

    private static function status(string $version, string $latest): string {
        $compared = $latest === '' ? null : self::compare($version, $latest);

        return $compared === null ? self::UNKNOWN : ($compared < 0 ? self::BEHIND : ($compared > 0 ? self::AHEAD : self::CURRENT));
    }

    /**
     * Where the catalogue is read from: the RA Tools option, or the default.
     */
    public static function url(): string {
        $url = trim((string) ComponentHelper::getParams('com_ra_tools')->get('catalogue_url', ''));

        return $url !== '' ? $url : self::DEFAULT_URL;
    }

    /**
     * The catalogue, from the cache if a copy was fetched in the last day.
     *
     * @param   bool  $refresh  Fetch it again even if there is a copy
     *
     * @return  array  As parse, plus 'fetched' (when this copy was read from ramblers.tools) and 'url'
     *
     * @throws  RuntimeException  When it can't be fetched or read; the message says why
     */
    public static function load(bool $refresh = false): array {
        $url = self::url();
        $key = md5($url);
        $cache = null;
        try {
            $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', [
                'defaultgroup' => self::CACHE_GROUP,
                'lifetime' => self::CACHE_MINUTES,
                'caching' => true,
            ]);
        } catch (\Throwable $e) {
            // No cache: read it every time
        }

        $copy = $refresh ? false : self::cache($cache, 'get', $key);
        $fromCache = is_array($copy) && isset($copy['body'], $copy['fetched']);
        if (!$fromCache) {
            $copy = ['body' => self::fetch($url), 'fetched' => gmdate('Y-m-d H:i') . ' UTC'];
        }

        try {
            $catalogue = self::parse($copy['body']);
        } catch (InvalidArgumentException $e) {
            self::cache($cache, 'remove', $key);
            throw new RuntimeException('The catalogue at ' . $url . ' could not be read: ' . $e->getMessage());
        }
        if (!$fromCache) {
            self::cache($cache, 'store', $copy, $key);
        }

        return $catalogue + ['fetched' => $copy['fetched'], 'url' => $url];
    }

    /**
     * Uses the cache, if there is one. A cache that can't be used (for example, a folder that can't be written)
     * only means the catalogue is read from ramblers.tools every time.
     */
    private static function cache($cache, string $method, ...$arguments) {
        if ($cache === null) {
            return false;
        }
        try {
            return $cache->$method(...$arguments);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Reads the catalogue from ramblers.tools.
     *
     * @throws  RuntimeException  Saying why it couldn't be read
     */
    private static function fetch(string $url): string {
        if (preg_match('#^https://[^/\s]+/\S*$#i', $url) !== 1) {
            throw new RuntimeException('The catalogue address must start with https://: ' . $url);
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('This server has no cURL, so the catalogue can\'t be read');
        }

        $body = '';
        $tooBig = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'RA-Tools catalogue reader',
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, &$tooBig) {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    $tooBig = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($tooBig) {
            throw new RuntimeException('The catalogue at ' . $url . ' is larger than ' . (self::MAX_BYTES / 1024) . ' KB');
        }
        if ($error !== '') {
            throw new RuntimeException('The catalogue could not be read from ' . $url . ': ' . $error);
        }
        if ($status !== 200) {
            throw new RuntimeException('The catalogue could not be read from ' . $url . ': HTTP ' . $status
                . ($status === 404 ? ' (it has not been published there)' : ''));
        }

        return $body;
    }

    /**
     * @throws  InvalidArgumentException
     */
    private static function parseExtensions($list): array {
        if (!is_array($list) || count($list) === 0) {
            throw new InvalidArgumentException('has no extensions');
        }
        $extensions = [];
        $mains = 0;
        foreach ($list as $extension) {
            $id = is_array($extension) ? trim((string) ($extension['id'] ?? '')) : '';
            if ($id === '') {
                throw new InvalidArgumentException('has an extension with no id');
            }
            // Checks the id the same way the inventory endpoint will
            $parsed = InventoryHelper::parseFilter($id);
            $id = (string) array_key_first($parsed);
            if (isset($extensions[$id])) {
                throw new InvalidArgumentException('lists ' . $id . ' more than once');
            }
            $main = !empty($extension['main']);
            $mains += $main ? 1 : 0;
            $name = trim((string) ($extension['name'] ?? ''));
            $extensions[$id] = ['name' => $name !== '' ? $name : $parsed[$id]['element'], 'main' => $main];
        }
        if ($mains !== 1) {
            throw new InvalidArgumentException($mains === 0 ? 'has no main extension' : 'has more than one main extension');
        }

        return $extensions;
    }

    private static function normalise(string $version): ?string {
        $version = preg_replace('/^[^0-9]*/', '', trim($version));

        return preg_match('/^\d+(\.\d+)*([-+.]?[0-9A-Za-z.]+)?$/', (string) $version) === 1 ? $version : null;
    }

    private static function text($value): string {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
