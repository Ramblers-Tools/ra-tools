<?php

/**
 * 07/12/26 CB created: shared by view Notifier, Misc / notifier_results and the email batch (stage 3)
 * 07/12/26 CB getDueNotifiers, getWalkRows, buildEmailBody and markSent for command ra-tools.walksnotify
 */

namespace Ramblers\Component\Ra_tools\Site\Helpers;

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * Walk notifier: preferences held in #__ra_walk_notifiers, and the walks feed they select
 */
class NotifierHelper {

    public const KM_PER_MILE = 1.609344;
    public const DAY_NAMES = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
        5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /**
     * The preferences of a user, or null if none have been saved
     */
    public static function getPreferences(int $userId): ?object {
        if ($userId <= 0) {
            return null;
        }
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__ra_walk_notifiers'))
                ->where($db->quoteName('user_id') . ' = ' . $userId);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * Day names for the days held as JSON in the preferences, e.g. ["Saturday","Sunday"]
     */
    public static function dayNames(string $daysJson): array {
        $names = [];
        foreach ((array) json_decode($daysJson, true) as $day) {
            if (isset(self::DAY_NAMES[(int) $day])) {
                $names[] = self::DAY_NAMES[(int) $day];
            }
        }

        return $names;
    }

    /**
     * Readable summary of the preferences
     */
    public static function describe(object $prefs): string {
        $text = 'Walks of ' . (int) $prefs->min . ' to ' . (int) $prefs->max . ' miles';
        $text .= ' on ' . implode(', ', self::dayNames((string) $prefs->days));
        $text .= ', starting within ' . (int) $prefs->radius . ' miles of ' . $prefs->postcode;
        $text .= ', in the next ' . (int) $prefs->lookahead_weeks . ' weeks';

        return $text;
    }

    /**
     * Latitude and longitude of a UK postcode, from postcodes.io; null if not found
     */
    public static function postcodeToLatLng(string $postcode): ?array {
        $postcode = strtoupper(preg_replace('/\s+/', '', trim($postcode)));
        if ($postcode === '') {
            return null;
        }

        $ch = curl_init('https://api.postcodes.io/postcodes/' . rawurlencode($postcode));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'RamblersLibrary/1.0',
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            return null;
        }
        $data = json_decode($response, true);
        if (($data['status'] ?? 0) !== 200 || empty($data['result'])) {
            return null;
        }

        return ['latitude' => (float) $data['result']['latitude'], 'longitude' => (float) $data['result']['longitude']];
    }

    /**
     * Build the walks feed selected by the preferences: walks of the groups near the postcode,
     * then filtered by start point, date, day of the week and length. Cancelled walks are excluded.
     *
     * @return \RJsonwalksFeed|null  null if the postcode has no position
     */
    public static function buildFeed(object $prefs) {
        $latitude = $prefs->latitude;
        $longitude = $prefs->longitude;
        if ($latitude === null || $longitude === null) {
            $coords = self::postcodeToLatLng((string) $prefs->postcode);
            if ($coords === null) {
                return null;
            }
            $latitude = $coords['latitude'];
            $longitude = $coords['longitude'];
        }
        $radiusKm = (int) $prefs->radius * self::KM_PER_MILE;

        // The feed reads its walks when it is created, so the source must be set first
        $options = new \RJsonwalksFeedoptions();
        $options->addWalksManagerGroupsInArea((float) $latitude, (float) $longitude, $radiusKm);
        $feed = new \RJsonwalksFeed($options);

        $dateFrom = new \DateTime();
        $dateTo = new \DateTime();
        $dateTo->add(new \DateInterval('P' . max(1, (int) $prefs->lookahead_weeks) . 'W'));
        $feed->filterDateRange($dateFrom, $dateTo);
        $feed->filterDistanceFromLatLong((float) $latitude, (float) $longitude, $radiusKm);
        $feed->filterDayofweek(self::dayNames((string) $prefs->days));
        $feed->filterWalksDistance((int) $prefs->min, (int) $prefs->max);
        $feed->filterCancelled();

        return $feed;
    }

    /**
     * Notifiers due to be sent: notifications switched on, user not blocked, today is their
     * chosen day and nothing has been sent today. With $force, run_day and last_sent are ignored.
     *
     * @param string $today    Y-m-d in the site time zone
     * @param int    $weekday  ISO day of the week of $today, 1 = Monday
     */
    public static function getDueNotifiers(string $today, int $weekday, bool $force = false, int $userId = 0): array {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
                ->select('a.*, u.email, u.name AS user_name')
                ->select('COALESCE(NULLIF(TRIM(p.preferred_name), ' . $db->quote('') . '), u.name) AS preferred_name')
                ->from($db->quoteName('#__ra_walk_notifiers', 'a'))
                ->join('INNER', $db->quoteName('#__users', 'u') . ' ON u.id = a.user_id')
                ->join('LEFT', $db->quoteName('#__ra_profiles', 'p') . ' ON p.id = a.user_id')
                ->where('a.state = 1')
                ->where('u.block = 0')
                ->order('a.id');
        if ($userId > 0) {
            $query->where('a.user_id = ' . $userId);
        }
        if (!$force) {
            $query->where('a.run_day = ' . $weekday)
                    ->where('(a.last_sent IS NULL OR DATE(a.last_sent) < ' . $db->quote($today) . ')');
        }

        return $db->setQuery($query)->loadObjectList();
    }

    /**
     * Plain values for each walk in the feed, for use in an email (the standard displays need
     * JavaScript, so cannot be used). Values come from the walk objects, not from the raw feed.
     */
    public static function getWalkRows($feed): array {
        $rows = [];
        foreach ($feed->getWalks()->allWalks() as $walk) {
            $text = fn(string $option) => trim(preg_replace('/\s+/u', ' ',
                                    html_entity_decode(strip_tags((string) $walk->getWalkValue($option)), ENT_QUOTES, 'UTF-8')));
            // The start place is the description entered by the walk leader; add the postcode if it is not already there
            $startPlace = $text('{startPlace}');
            $startPostcode = $text('{startPC}');
            if ($startPostcode !== '' && stripos($startPlace, $startPostcode) !== false) {
                $startPostcode = '';
            }
            $rows[] = (object) [
                'date' => $text('{dowddmm}'),
                'time' => $text('{startTime}'),
                'group' => $text('{group}'),
                'title' => $text('{title}'),
                'distance' => $text('{distance}'),
                'grade' => $text('{nationalGrade}'),
                'start' => trim($startPlace . ($startPostcode !== '' ? ' (' . $startPostcode . ')' : '')),
                'url' => (string) $walk->getIntValue('admin', 'nationalUrl'),
            ];
        }

        return $rows;
    }

    /**
     * HTML body (without the preamble added by ToolsHelper::sendEmail) listing the walks
     */
    public static function buildEmailBody(object $prefs, array $rows): string {
        $e = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $cell = 'style="border:1px solid #ccc;padding:4px;vertical-align:top;"';

        $body = '<p>Dear ' . $e($prefs->preferred_name) . ',</p>';
        $body .= '<p>Here are ' . count($rows) . ' walk' . (count($rows) === 1 ? '' : 's')
                . ' matching your preferences: ' . $e(self::describe($prefs)) . '.</p>';
        $body .= '<table style="border-collapse:collapse;">';
        $body .= '<tr><th ' . $cell . '>Date</th><th ' . $cell . '>Start</th><th ' . $cell . '>Walk</th>'
                . '<th ' . $cell . '>Distance</th><th ' . $cell . '>Group</th></tr>';
        foreach ($rows as $row) {
            $title = $e($row->title);
            if (str_starts_with($row->url, 'http')) {
                $title = '<a href="' . $e($row->url) . '">' . $title . '</a>';
            }
            $body .= '<tr>';
            $body .= '<td ' . $cell . '>' . $e($row->date) . ($row->time !== '' ? '<br>' . $e($row->time) : '') . '</td>';
            $body .= '<td ' . $cell . '>' . $e($row->start) . '</td>';
            $body .= '<td ' . $cell . '>' . $title . ($row->grade !== '' ? '<br>' . $e($row->grade) : '') . '</td>';
            $body .= '<td ' . $cell . '>' . $e($row->distance) . '</td>';
            $body .= '<td ' . $cell . '>' . $e($row->group) . '</td>';
            $body .= '</tr>';
        }
        $body .= '</table>';

        $site = rtrim((string) ComponentHelper::getParams('com_ra_tools')->get('website', ''), '/');
        $body .= '<p>To change your preferences or stop these emails, log in to ';
        if (str_starts_with($site, 'http')) {
            $url = $site . '/index.php?option=com_ra_tools&view=notifier';
            $body .= '<a href="' . $e($url) . '">' . $e($site) . '</a>';
        } else {
            $body .= 'the website';
        }
        $body .= ' and open the Walks notifier.</p>';

        return $body;
    }

    /**
     * Record that the notification has been sent
     */
    public static function markSent(int $id): void {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
                ->update($db->quoteName('#__ra_walk_notifiers'))
                ->set($db->quoteName('last_sent') . ' = ' . $db->quote(Factory::getDate()->toSql()))
                ->where($db->quoteName('id') . ' = ' . $id);
        $db->setQuery($query)->execute();
    }

}
