<?php

/**
 * Various common functions used to access Json feeds
 *
 * 16/06/23 CB Created
 * 21/04/25 CB get API from configuration settings, added support for Organisation feed
 * 18/08/25 CB get API key from ra_api_sites
 * 11/03/26 CB added displayFields and fetchApiData
 *  25/03/25 CB correct getRemoteData
 * 09/11/26 CB moved lookupApikey from ToolsHelper
 * 14/11/26 RH removed unused getUrl, which would have printed the API key
 * 15/12/26 CB connect timeout of 15 seconds; getJson stops if there is no API key, error no longer refers to $url,
 *          and reports a reply that is not valid JSON or lacks summary / data
 * 16/12/26 CB getRemoteData: timeout and whole-document options for the product scan, site id bound as an integer
 */

namespace Ramblers\Component\Ra_tools\Site\Helpers;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Object\CMSObject;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsTable;

class JsonHelper {

    private static $messages = [];
    //   private $api_key;
    private $url = 'https://walks-manager.ramblers.org.uk/api/volunteers/';
    public $feedType = 'walksevents';          // This can be over-written
    // Seconds allowed to connect to a remote server: a working one answers in a second or two,
    // so this only stops a page waiting for minutes on a server that is down
    private const CONNECT_TIMEOUT = 15;

    public static function getMessages() {
        return self::$messages;
    }

    /**
     * Display all fields from the first record in the response
     * @param array $response Decoded API response
     * @return array List of field names and values
     */
    public static function displayFields($response) {
        if (!isset($response['data'][0])) {
            return ['error' => 'No records found'];
        }
        return $response['data'][0]['attributes'] ?? $response['data'][0];
    }

    public function getCountEvents($code) {
        // https://walks-manager.ramblers.org.uk/api/volunteers/walksevents?types=walkevents&types=group-event&api-key=<from api sites>&groups=CF
        return $this->getJson('group-event', 'groups=' . $code, 'Y');
    }

    public function getCountOrganisations($code) {
        return $this->getJson('organisation', 'groups=' . $code, 'Y');
    }

    public function getCountWalks($code) {
//        $count = $this->getJson('group-walk', 'groups=' . $code, 'Y');
//        if (($count ==0)|| $count == ''){
//            return '-';
//        }
        return $this->getJson('group-walk', 'groups=' . $code, 'Y');
    }

    public function getJson($type, $criteria, $count = 'N') {

        /*
         * Documention is on https://app.swaggerhub.com/apis-docs/abateman/Ramblers-third-parties/1.0.0#/default/get_api_volunteers_walksevents
         * $type can be: walkevents, group-event or organisation
         */

//        if ($type == 'organisation') {
//            $url = $this->url . 'groups';
//        } else {
//            $url = $this->url . 'walksevents?types=';
//            $url .= $type;
//        }
//
//        $api_key = $this->lookupApiKey();
//        if ($api_key == '') {
//            $message = $message = 'Ramblers Walks Manager API key not found - in RA Tools > API sites, create a record with URL https://ramblers.org.uk and the Walks Manager API key as its token';
//            Factory::getApplication()->enqueueMessage($message, 'error');
//            return false;
//        }
//
//        $url .= '&api-key=' . $api_key . '&' . $criteria;
        $feedurl = $this->setUrl($type, $criteria);
        if ($feedurl === false) {
            // setUrl has already reported the missing API key
            return;
        }
//        if (JDEBUG) {
//        echo 'getJson:' . $feedurl . '<br>';
//        }
//        $url .= '&limit=3';
//        $url .= '&dow=7';
//      set up maximum time of 10 minutes
        $max = 10 * 60;
        set_time_limit($max);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $feedurl);
        curl_setopt($ch, CURLOPT_HEADER, false);         // do not include header in output
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false); // do not follow redirects
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);  // do not output result
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT);
        curl_setopt($ch, CURLOPT_TIMEOUT, $max);         // allow xx seconds for the whole transfer
//      curl_setopt($ch, CURLOPT_REFERER, "com_ra_tools"); // say who wants the feed

        $data = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            // The feed URL is not shown: it contains the API key
            $message = 'Error: ' . $httpCode;
            if ($error !== '') {
                $message .= ', ' . $error;
            }
            $message .= ' (Walks Manager feed ' . $type . ')';

            Factory::getApplication()->enqueueMessage($message, 'error');
            return;
        }

        $temp = json_decode($data);
        $expected = ($count == 'Y') ? 'summary' : 'data';
        if (!is_object($temp) || !isset($temp->$expected)) {
            $message = 'Walks Manager feed ' . $type . ' returned an invalid response';
            if (json_last_error() !== JSON_ERROR_NONE) {
                $message .= ' (' . json_last_error_msg() . ')';
            } else {
                $message .= ' (no ' . $expected . ')';
            }
            Factory::getApplication()->enqueueMessage($message, 'error');
            return;
        }
//        echo '<br><b>Summary</b><br>';
//        var_dump($temp->summary);
//        echo '<br><b>Data</b><br>';
//        var_dump($temp->data);

        if ($count == 'Y') {
            return $temp->summary->count;
        } else {
            return$temp->data;
        }
    }

    /**
     * Execute a curl command to fetch API data
     * @param int $site_id ID of the record in api_sites
     * @param string $endpoint The required endpoint URL
     * @param int $timeout Seconds allowed for the whole request (the connection itself is allowed at most CONNECT_TIMEOUT)
     * @param bool $fullDocument True to return the whole decoded JSON document, including meta,
     *             instead of just the item or items in data
     * @return mixed Decoded response, or false on failure (the reasons are in getMessages)
     */
    public static function getRemoteData($site_id, $endpoint, int $timeout = 300, bool $fullDocument = false) {
        self::$messages = [];
        /*
          $site_id is the id of the record in api_sites
          $endpoint is the project_code/view_name (e.g. /api/index.php/v1/ra_events/events)
          Derived from EventsHelper/getRemoteEvents, but generalised
         */
        $site_id = (int) $site_id;
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__ra_api_sites'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $site_id, ParameterType::INTEGER);
        $site = $db->setQuery($query)->loadObject();
        if (!$site) {
            self::$messages[] = 'API site ' . $site_id . ' not found';
            return false;
        }
        $token = trim((string) $site->token);

        $url = $site->url . $endpoint;
        if (JDEBUG) {
            $message = 'Site id ' . $site_id . ', ';
            $message .= 'Seeking data from ' . $url;
            Factory::getApplication()->enqueueMessage($message, 'notice');
            self::$messages[] = $message;
            self::$messages[] = 'Authentication token is configured';
        }
        $max = max(1, $timeout);
        set_time_limit($max + 30);

// HTTP request headers
        $headers = [
            'Accept: application/vnd.api+json',
            'Content-Type: application/json',
//            'Authorization: Bearer ' . $token,
            sprintf('X-Joomla-Token: %s', $token),
        ];

        $curl = curl_init();
        curl_setopt_array(
                $curl,
                [
                    CURLOPT_URL => $url,
                    CURLOPT_HEADER => false, // do not include header in output
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_ENCODING => 'utf-8',
                    CURLOPT_MAXREDIRS => 10,
                    CURLOPT_CONNECTTIMEOUT => min(self::CONNECT_TIMEOUT, $max),
                    CURLOPT_TIMEOUT => $max,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2TLS,
                    CURLOPT_CUSTOMREQUEST => 'GET',
//            CURLOPT_REFERER => "com_ra_tools", // say who wants the feed
                    CURLOPT_HTTPHEADER => $headers,
//        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false); // do not follow redirects
//        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);  // do not output result
                ]
        );

        $responseData = curl_exec($curl);
        $error = curl_error($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($responseData === false) {
            self::$messages[] = 'Request failed: ' . $error;
            self::$messages[] = 'Endpoint: ' . $url;
            return false;
        }

        if ($httpCode !== 200) {
            $message = 'HTTP error: ' . $httpCode;
            if ($httpCode == 401) {
                $message .= ': Authorization Required (Token missing or invalid)';
            } elseif ($error !== '') {
                $message .= $error;
            }
            self::$messages[] = $message;
            self::$messages[] = 'Endpoint: ' . $url;
            if ($responseData !== '') {
                self::$messages[] = 'Response body: ' . substr($responseData, 0, 500);
            }
            return false;
        }

        $details = json_decode($responseData, true);
        if ($details === null && json_last_error() !== JSON_ERROR_NONE) {
            self::$messages[] = 'JSON decode error: ' . json_last_error_msg();
            self::$messages[] = 'Endpoint: ' . $url;
            self::$messages[] = 'Response body starts with: ' . substr($responseData, 0, 200);
            return false;
        }

        if (isset($details['errors'])) {
            foreach ($details['errors'] as $error) {
                self::$messages[] = 'API Error: ' . $error['title'] . ' (Code: ' . $error['code'] . ')';
            }
            // You might want to log these messages or display them to the user
            // For now, just returning false as the operation failed.
            return false;
        }

        if ($fullDocument) {
            return $details;
        }

        if (isset($details['data']['attributes'])) {
            // Single item response
            $item = (object) $details['data']['attributes'];
            return $item;
        } elseif (isset($details['data']) && is_array($details['data'])) {
            // Collection response
            $items = [];
            foreach ($details['data'] as $itemData) {
                if (isset($itemData['attributes'])) {
                    $item = (object) $itemData['attributes'];
                    $item->id = $itemData['id'];
                    $items[] = $item;
                }
            }
            return $items;
        }


        return $details;
    }


    public function lookupApiKey($url = 'https://ramblers.org.uk') {
        $toolsHelper = new Toolshelper;
        $sql = 'SELECT token FROM #__ra_api_sites ';
        $sql .= 'WHERE url="' . $url . '"';
        return $toolsHelper->getValue($sql);
    }

    private function setKey() {
        $toolsHelper = new Toolshelper;
        $api_key = $this->lookupApiKey();
        if ($api_key == '') {
            $message = 'Ramblers Walks Manager API key not found - in RA Tools > API sites, create a record with URL https://ramblers.org.uk and the Walks Manager API key as its token';
            Factory::getApplication()->enqueueMessage($message, 'error');
            return false;
        }

        $this->api_key = '&api-key=' . $api_key;
    }

    public function setUrl($type, $criteria) {
        // $type can be: walkevents, group-event or organisation
        if ($type == 'organisation') {
            $url = $this->url . 'groups?';
        } else {
            $url = $this->url . 'walksevents?types=';
            $url .= $type . '&';
        }
        $api_key = $this->lookupApiKey();
        if ($api_key == '') {
            $message = 'Ramblers Walks Manager API key not found - in RA Tools > API sites, create a record with URL https://ramblers.org.uk and the Walks Manager API key as its token';
            Factory::getApplication()->enqueueMessage($message, 'error');
            return false;
        }

        $url .= 'api-key=' . $api_key;
        if (trim($criteria) !== '') {
            $url .= '&' . $criteria;
        }
//        if (JDEBUG) {
//        echo 'setUrl: ' . $url . '<br>';
//        }
        return $url;
    }

    public function showEventButton($id) {
        // Parameter may be a comma delimited array of ids
        // Returns a button with a link to show the JSON feed for the given event
        $this->setKey();
        $target = $this->setUrl('group-event', 'ids=' . (INT) $id);
        $toolsHelper = new ToolsHelper;

        return$toolsHelper->imageButton('I', $target, true);
    }

    public function showEventsButton($code) {
        // Returns a button with a link to show the JSON feed for the Area/Group

        $target = $this->setUrl('group-event', 'groups=' . $code);
        $toolsHelper = new ToolsHelper;

        return$toolsHelper->imageButton('I', $target, true);
    }

    public function showFirst($api_site_id, $events) {
        $sql = 'SELECT * FROM #__ra_api_sites WHERE id=' . $api_site_id;
        $toolsHelper = new ToolsHelper;
        $site = $toolsHelper->getItem($sql);
        if (is_null($site)) {
            echo 'API site ' . (int) $api_site_id . ' not found';
            return;
        }
        echo '<h2>First record on feed from ';
        echo htmlspecialchars((string) $site->title, ENT_QUOTES, 'UTF-8');
        echo '</h2>';
        // Accept either the raw JSON payload (with a data key) or the data array directly.
        $payload = $events;
        if (isset($events['data']) && is_array($events['data'])) {
            $payload = $events['data'];
        }

        $count = is_array($payload) ? count($payload) : 0;
        echo $count . ' records returned<br>';

        if ($count === 0) {
            echo 'No records to display<br>';
        } else {
            $event = $payload[0];

            echo 'Record ID: ' . htmlspecialchars((string) ($event['id'] ?? ''), ENT_QUOTES, 'UTF-8');
            if (isset($event['type'])) {
                echo ', type: ' . htmlspecialchars((string) $event['type'], ENT_QUOTES, 'UTF-8');
            }
            echo '<br>';

            $attributes = isset($event['attributes']) && is_array($event['attributes']) ? $event['attributes'] : array();

            echo '<table class="table">';
            echo '<tr><th>Field</th><th>Value</th></tr>';
            $fieldCount = 0;
            foreach ($attributes as $key => $val) {
                $fieldCount++;
                if (is_array($val) || is_object($val)) {
                    $val = json_encode($val);
                }
                echo '<tr>';
                echo '<td>' . htmlspecialchars((string) $key, ENT_QUOTES, 'UTF-8') . '</td>';
                echo '<td>' . htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8') . '</td>';
                echo '</tr>';
            }
            echo '</table>';
            echo $fieldCount . ' fields<br>';
        }
    }

    public function showWalkButton($id) {
        // Parameter may be a comma delimited array of ids
        // Returns a button with a link to show the JSON feed for the given walk

        $target = $this->setUrl('group-walk', 'groups=' . $code);
        $toolsHelper = new ToolsHelper;

        return$toolsHelper->imageButton('I', $target, true);
    }

    public function showWalksButton($code) {
        // Parameter may be a comma delimited array of ids
        // Returns a button with a link to show the JSON feed for the given walk
        // 'group-walk', 'groups=' . $code
        $target = $this->setUrl('group-walk', 'groups=' . $code);
        $toolsHelper = new ToolsHelper;

        return$toolsHelper->imageButton('I', $target, true);
    }

    public function groupFeed($group_code) {
        // Returns link to enable display of all walks for given Group
        return $this->url . 'group-walk&groups=' . $group_code . $this->key;
    }

}
