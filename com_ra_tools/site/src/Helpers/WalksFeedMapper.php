<?php

/**
 * Turns a Walks Manager walksevents response into the walks feed the Ramblers Tools app reads.
 * The feed format is described in the app's docs/walks-feed.md (version 1).
 *
 * Plain PHP with no Joomla calls, so it can be tested from the command line.
 *
 * 14/11/26 RH Created
 * 14/11/26 RH Walk types (Stroller to Long, and Evening) from the ra_tweaks settings
 * 14/11/26 RH Changed-walk marker from the ra_tweaks settings
 * 15/11/26 RH The leader's link (Walks Manager's link to a site or file, often a GPX route)
 * 18/11/26 RH Routes uploaded through ra_tweaks (route) and the GPX / OS Maps / Outdoor Active labels (route_labels)
 * 20/11/26 RH The route walked: a member's recording from the app, shown by ra_tweaks (route_walked), only
 *             when the walk has no planned route
 * 19/12/26 RH Where a linear walk finishes (end_point), from Walks Manager's end location
 */

namespace Ramblers\Component\Ra_tools\Site\Helpers;

defined('_JEXEC') or die;

class WalksFeedMapper {

    /** Walks Manager times have no time zone; they are UK local time. */
    const ZONE = 'Europe/London';

    /**
     * Build the whole feed.
     *
     * @param array  $response   Decoded walksevents response ({summary, data[]})
     * @param string $groupCode  e.g. CH02
     * @param string $groupName  e.g. East Cheshire Ramblers
     * @param string $walkPage   Page on the group site that shows the walks; "#walk=<id>" is added
     *                           to it. Empty to link to the walk on www.ramblers.org.uk instead.
     * @param int    $limit      Most walks to include (0 for no limit). Cancelled walks count.
     * @param int    $weeks      Only walks starting within this many weeks (0 for no limit)
     * @param \DateTimeImmutable|null $now  For tests; defaults to the current time
     * @param \DateTimeImmutable|null $generatedAt  When the walks were fetched
     * @param array  $routes     Routes leaders uploaded: walk id => {gpx_url?, page_url?, walked?: {gpx_url,
     *                           page_url?}}, walked being the recording ra_tweaks shows. Empty when the
     *                           group doesn't use ra_tweaks walk routes.
     */
    public static function feed(array $response, string $groupCode, string $groupName, string $walkPage,
            int $limit = 0, int $weeks = 0, ?\DateTimeImmutable $now = null,
            ?\DateTimeImmutable $generatedAt = null, array $routes = []): array {
        $zone = new \DateTimeZone(self::ZONE);
        $now = ($now ?? new \DateTimeImmutable('now'))->setTimezone($zone);
        // Keep the whole of today, so a walk that has already started still shows.
        $from = $now->setTime(0, 0);
        $to = $weeks > 0 ? $from->modify('+' . $weeks . ' weeks') : null;

        $walks = [];
        foreach ($response['data'] ?? [] as $item) {
            if (!is_array($item) || ($item['item_type'] ?? 'group-walk') !== 'group-walk') {
                continue;
            }
            $walk = self::walk($item, $walkPage, $routes[trim((string) ($item['id'] ?? ''))] ?? null);
            if ($walk === null) {
                continue;
            }
            $start = new \DateTimeImmutable($walk['start']);
            if ($start < $from || ($to !== null && $start >= $to)) {
                continue;
            }
            $walks[] = $walk;
        }
        usort($walks, fn($a, $b) => (new \DateTimeImmutable($a['start'])) <=> (new \DateTimeImmutable($b['start']))
                    ?: strcmp($a['id'], $b['id']));
        if ($limit > 0) {
            $walks = array_slice($walks, 0, $limit);
        }

        return [
            'version' => 1,
            'group' => ['code' => $groupCode !== '' ? $groupCode : null, 'name' => $groupName],
            'generated_at' => ($generatedAt ?? $now)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'walks' => $walks,
        ];
    }

    /** Walks starting at this time or later count as evening walks. */
    const EVENING_FROM = '17:00';

    /**
     * The group's own walk types, from the ra_tweaks plugin's Walk Type Labelling settings, so the
     * app can label and filter walks the way the group's programme page does.
     *
     * Bands are in order; a walk belongs to the first band whose max_miles it doesn't exceed, and
     * the last band (no max_miles) takes the rest. An evening walk is one starting at or after
     * evening.from, or with "Evening walk" in its title.
     *
     * @param array|null $settings  The plugin's settings, or null when ra_tweaks isn't enabled.
     * @return array  {bands: [{name, max_miles?, colour}], evening?: {name, colour, from}}.
     *                No bands means the group doesn't use walk types.
     */
    public static function walkTypes(?array $settings): array {
        if ($settings === null || !(bool) ($settings['walk_type_labels'] ?? 1)) {
            return ['bands' => []];
        }
        // The same defaults as ra_tweaks.
        $stroller = self::miles($settings['stroller_max'] ?? null, 4.0);
        $short = self::miles($settings['short_max'] ?? null, 7.9);
        $medium = self::miles($settings['medium_max'] ?? null, 10.9);
        if (!($stroller < $short && $short < $medium)) {
            // Out of order: the site's labels would be muddled too, so don't pass them on.
            return ['bands' => []];
        }
        return [
            'bands' => [
                ['name' => 'Stroller', 'max_miles' => $stroller, 'colour' => self::colour($settings['stroller_colour'] ?? null, '#4CAF50')],
                ['name' => 'Short', 'max_miles' => $short, 'colour' => self::colour($settings['short_colour'] ?? null, '#2196F3')],
                ['name' => 'Medium', 'max_miles' => $medium, 'colour' => self::colour($settings['medium_colour'] ?? null, '#FF9800')],
                ['name' => 'Long', 'colour' => self::colour($settings['long_colour'] ?? null, '#E53935')],
            ],
            'evening' => ['name' => 'Evening', 'colour' => self::colour($settings['evening_colour'] ?? null, '#5E35B1'), 'from' => self::EVENING_FROM],
        ];
    }

    /**
     * How the group marks a changed walk, from the ra_tweaks plugin's Changed Walk Highlighting
     * settings: leaders put the marker (e.g. ***) in the walk's title. The app takes it out of the
     * title and shows the walk as changed, in the colour, unless the walk is cancelled.
     *
     * @param array|null $settings  The plugin's settings, or null when ra_tweaks isn't enabled.
     * @return array  {marker, colour}. An empty marker means the group doesn't mark changed walks.
     */
    public static function changedWalks(?array $settings): array {
        if ($settings === null) {
            return ['marker' => ''];
        }
        // ra_tweaks uses *** unless the setting has been saved empty, which turns it off.
        $marker = array_key_exists('marker', $settings) ? trim((string) $settings['marker']) : '***';
        if ($marker === '') {
            return ['marker' => ''];
        }
        return ['marker' => $marker, 'colour' => self::colour($settings['colour'] ?? null, '#F08050')];
    }

    private static function miles($value, float $default): float {
        $value = trim((string) ($value ?? ''));
        return is_numeric($value) && (float) $value > 0 ? (float) $value : $default;
    }

    /** A colour as #rrggbb, or the default. */
    private static function colour($value, string $default): string {
        $value = trim((string) ($value ?? ''));
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $value, $m)) {
            $value = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }
        return strtolower(preg_match('/^#[0-9a-f]{6}$/i', $value) ? $value : $default);
    }

    /**
     * One walk, or null if it has no id, title or start time.
     *
     * @param array|null $route  The route a leader uploaded for this walk ({gpx_url, page_url?}), if any,
     *                          and the route walked ({walked: {gpx_url, page_url?}}) when a member recorded it
     */
    public static function walk(array $w, string $walkPage = '', ?array $route = null): ?array {
        $id = trim((string) ($w['id'] ?? ''));
        $title = self::text($w['title'] ?? null);
        $start = self::time($w['start_date_time'] ?? null);
        if ($id === '' || $title === null || $start === null) {
            return null;
        }

        $cancelled = strtolower((string) ($w['status'] ?? '')) === 'cancelled';
        // Walks Manager's meeting time, e.g. 09:20 at the station for a 10:00 start after a train.
        // Left out when it's the same as the start.
        $meeting = self::time($w['meeting_date_time'] ?? null);
        $walk = [
            'id' => $id,
            'title' => $title,
            'description' => self::plainText($w['description'] ?? null),
            'before_you_go' => self::plainText($w['additional_details'] ?? null),
            'start' => $start,
            'end' => self::time($w['end_date_time'] ?? null),
            'meeting_time' => $meeting !== $start ? $meeting : null,
            'distance_km' => self::number($w['distance_km'] ?? null),
            'distance_miles' => self::number($w['distance_miles'] ?? null),
            'ascent_metres' => isset($w['ascent_metres']) && is_numeric($w['ascent_metres']) ? (int) round($w['ascent_metres']) : null,
            'difficulty' => self::text(is_array($w['difficulty'] ?? null) ? ($w['difficulty']['description'] ?? null) : ($w['difficulty'] ?? null)),
            'shape' => self::text($w['shape'] ?? null),
            'status' => $cancelled ? 'cancelled' : 'confirmed',
            'cancellation_reason' => $cancelled ? self::plainText($w['cancellation_reason'] ?? null) : null,
            'meeting_point' => self::location($w['meeting_location'] ?? null),
            'start_point' => self::location($w['start_location'] ?? null),
            // Where a linear walk finishes (on a car shuffle, where everyone drives to first).
            'end_point' => self::location($w['end_location'] ?? null),
            'leader' => self::leader($w['walk_leader'] ?? null),
            'url' => self::walkUrl($id, $walkPage, $w['url'] ?? null),
            'link' => self::link($w['external_url'] ?? null),
            'route' => self::route($route),
            // The planned route always wins: a recording is only sent for a walk without one.
            'route_walked' => self::route($route) === null ? self::route($route['walked'] ?? null) : null,
            'route_labels' => self::routeLabels($w, self::route($route) !== null || self::route($route['walked'] ?? null) !== null),
        ];
        return array_filter($walk, fn($v) => $v !== null);
    }

    /** A UK local time from Walks Manager as ISO 8601 with its offset, e.g. 2026-06-14T10:00:00+01:00. */
    public static function time($value): ?string {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }
        try {
            // A time that already says its zone keeps it; otherwise it's UK time.
            $date = new \DateTimeImmutable($value, new \DateTimeZone(self::ZONE));
        } catch (\Exception $e) {
            return null;
        }
        return $date->format(DATE_ATOM);
    }

    /** HTML from Walks Manager as plain text, keeping paragraph and line breaks. */
    public static function plainText($html): ?string {
        $text = (string) ($html ?? '');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Line breaks and the ends of paragraphs, list items and headings become new lines.
        $text = preg_replace('#<br\s*/?>#i', "\n", $text);
        $text = preg_replace('#<li[^>]*>#i', '• ', $text);
        $text = preg_replace('#</(p|div|li|h[1-6]|tr|ul|ol)>#i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        // Tidy spaces within lines, then allow at most one blank line in a row.
        $lines = array_map(fn($line) => trim(preg_replace('/[ \t]+/', ' ', $line)), explode("\n", $text));
        $text = preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines));
        $text = trim($text);
        return $text === '' ? null : $text;
    }

    private static function text($value): ?string {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        $value = trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return $value === '' ? null : $value;
    }

    private static function number($value): ?float {
        return is_numeric($value) ? round((float) $value, 1) : null;
    }

    private static function location($loc): ?array {
        if (!is_array($loc)) {
            return null;
        }
        $lat = $loc['latitude'] ?? null;
        $lon = $loc['longitude'] ?? null;
        $hasPlace = is_numeric($lat) && is_numeric($lon) && !((float) $lat == 0.0 && (float) $lon == 0.0);
        $location = array_filter([
            'description' => self::plainText($loc['description'] ?? null),
            'postcode' => self::text($loc['postcode'] ?? null),
            'grid_ref' => self::text($loc['grid_reference_8'] ?? $loc['grid_reference_6'] ?? null),
            'latitude' => $hasPlace ? (float) $lat : null,
            'longitude' => $hasPlace ? (float) $lon : null,
        ], fn($v) => $v !== null);
        return $location ?: null;
    }

    /** The leader's name and phone (only what they chose to publish), and the central office contact form. */
    private static function leader($leader): ?array {
        if (!is_array($leader)) {
            return null;
        }
        $form = (string) ($leader['email_form'] ?? '');
        $contact = !empty($leader['has_email']) && self::isRamblersPage($form) ? $form : null;
        // The app needs a name to show a leader at all.
        $name = self::text($leader['name'] ?? null);
        if ($name === null) {
            return null;
        }
        return array_filter([
            'name' => $name,
            'phone' => self::text($leader['telephone'] ?? null),
            'contact_url' => $contact,
        ], fn($v) => $v !== null);
    }

    /**
     * The link the leader added in Walks Manager (a site or a file), often the route as a GPX
     * file. Web links only. Links to just a site's home page are left out: some groups put
     * their own home page on every walk, which tells the member nothing.
     */
    public static function link($url): ?array {
        $url = trim((string) ($url ?? ''));
        $parts = parse_url($url);
        if ($parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $path = $parts['path'] ?? '';
        if (in_array(strtolower(rtrim($path, '/')), ['', '/index.php', '/index.html', '/home'], true)
                && empty($parts['query'])) {
            return null;
        }
        return [
            'url' => $url,
            'kind' => preg_match('/\.gpx$/i', rawurldecode($path)) ? 'gpx' : 'page',
        ];
    }

    /**
     * The route a leader uploaded through ra_tweaks: the stored GPX file and, when the group has set
     * one, the website's route page for the walk. Web addresses only; null when there is no usable file.
     */
    public static function route(?array $route): ?array {
        $gpx = self::webUrl($route['gpx_url'] ?? null);
        if ($gpx === null) {
            return null;
        }
        return array_filter(['gpx_url' => $gpx, 'page_url' => self::webUrl($route['page_url'] ?? null)], fn($v) => $v !== null);
    }

    /**
     * The pills the group's programme page shows after the grade: gpx, os_maps, outdoor_active, in
     * that order, only those that apply. The same rules as ecrWalkRouteLabels() in the East Cheshire
     * template (helpers.php), so the app and the website can't disagree:
     *  - gpx: the walk has an uploaded route, or a link in its description, additional notes or Walks
     *    Manager external URL ends in .gpx;
     *  - os_maps: such a link is on osmaps.com or os.uk (or a subdomain);
     *  - outdoor_active: such a link is on outdooractive.com (or a subdomain).
     * Null when none apply.
     */
    public static function routeLabels(array $w, bool $hasRoute): ?array {
        $found = [];
        if ($hasRoute) {
            $found['gpx'] = true;
        }
        $text = html_entity_decode(
                (string) ($w['description'] ?? '') . ' ' . (string) ($w['additional_details'] ?? '') . ' ' . (string) ($w['external_url'] ?? ''),
                ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match_all('#https?://[^\s"\'<>]+#i', $text, $links)) {
            foreach ($links[0] as $link) {
                $host = strtolower((string) parse_url($link, PHP_URL_HOST));
                $path = strtolower(rawurldecode((string) parse_url($link, PHP_URL_PATH)));
                if (substr($path, -4) === '.gpx') {
                    $found['gpx'] = true;
                } elseif (self::onSite($host, 'osmaps.com') || self::onSite($host, 'os.uk')) {
                    $found['os_maps'] = true;
                } elseif (self::onSite($host, 'outdooractive.com')) {
                    $found['outdoor_active'] = true;
                }
            }
        }
        $labels = array_values(array_filter(['gpx', 'os_maps', 'outdoor_active'], fn($label) => isset($found[$label])));
        return $labels ?: null;
    }

    private static function onSite(string $host, string $site): bool {
        return $host === $site || substr($host, -strlen($site) - 1) === '.' . $site;
    }

    /** An http or https address with no embedded password, or null. */
    private static function webUrl($url): ?string {
        $url = trim((string) ($url ?? ''));
        $parts = parse_url($url);
        if ($parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        return $url;
    }

    private static function walkUrl(string $id, string $walkPage, $centralUrl): ?string {
        if ($walkPage !== '') {
            return $walkPage . '#walk=' . rawurlencode($id);
        }
        $centralUrl = (string) ($centralUrl ?? '');
        return self::isRamblersPage($centralUrl) ? $centralUrl : null;
    }

    /** Only pass on links to the central Ramblers site, which the app trusts for these. */
    private static function isRamblersPage(string $url): bool {
        $parts = parse_url($url);
        return ($parts['scheme'] ?? '') === 'https' && strtolower($parts['host'] ?? '') === 'www.ramblers.org.uk';
    }
}
