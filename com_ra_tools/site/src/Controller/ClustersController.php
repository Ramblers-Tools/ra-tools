<?php

/**
 * @version     5.1.1
 * @package     com_ra_tools
 *
 * @copyright   Copyright (C) 2005 - 2019 Open Source Matters, Inc. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * 16/10/23 CB Created
 * 18/10/23 CB include Richard Sharpe
 * 23/11/23 CB correct use of AssetManager
 * 29/09/24 CB replace JPATH_SITE by JPATH_ROOT
 * 18/12/24 CB set up Nations
 * 14/03/26 CB get Clusters usingJsonHelper
 * 28/11/26 CB removed public tasks update, init, checkSchema (and helpers checkColumn, checkTable):
 *          no access checks; replaced by install SQL, admin clusters.updateClusters and the admin Cluster form
 * 28/11/26 CB debug tasks email and showRemote restricted to Super Users, docs_duff deleted
 * 15/12/26 CB showRemote reports why a fetch failed, and lists the clusters as a table
 */

namespace Ramblers\Component\Ra_tools\Site\Controller;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Uri\Uri;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsTable;
use Ramblers\Component\Ra_tools\Site\Helpers\JsonHelper;

class ClustersController extends FormController {

    protected $objApp;
    protected $objHelper;

    public function __construct() {
        parent::__construct();
        $this->objHelper = new ToolsHelper;
        $this->objApp = Factory::getApplication();
        // Import CSS
        $wa = Factory::getApplication()->getDocument()->getWebAssetManager();
        $wa->registerAndUseStyle('ramblers', 'com_ra_tools/ramblers.css');
    }

    /**
     * Debug tasks are only for Super Users
     *
     * @throws \RuntimeException 403 for anyone else
     */
    private function requireSuperuser(): void {
        if (!$this->objHelper->isSuperuser()) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    public function docs() {
        echo '<h2>Cluster packs</h2>';
        $objHelper = new ToolsHelper;
        $folder = '/images/com_ra_tools/packs';
        $fileTypes = array(".pdf", ".doc", ".docx", ".odt", ".zip", "png");
        $this->names = array();
        if (!file_exists(JPATH_ROOT . $folder)) {
            $text = "Folder does not exist: " . JPATH_ROOT . $folder . ". Unable to list contents";

            // Add a message to the message queue
            Factory::getApplication()->enqueueMessage($text, 'error');
            echo "<b>Not able to list contents of folder<b>";
            return;
        }

        if ($handle = opendir(JPATH_ROOT . $folder)) {
            while (false !== ($entry = readdir($handle))) {
                if ($entry != "." && $entry != "..") {
                    if (is_dir($entry)) {

                    } else {
                        $names[] = $entry;
                    }
                }
            }
            closedir($handle);
        }

        if ($names) {
//            echo count($names) . ' files in ' . $folder . '<br>';
            // Remove trailing slash
            $base = substr(uri::base(), 0, -1) . $folder;
//            echo 'Base = ' . $base . '<br>';
        } else {
            echo 'No files in ' . $folder;
            return 0;
        }
//        var_dump($names);
        natcasesort($names);

        //       if ($sort == self::DESC) {
        //           $this->names = array_reverse($this->names);
        //       }
        echo "<ul>";
        foreach ($names as $value) {
//            echo 'value ' . $value . '<br>';
//            echo 'file ' . $base . '/' . $value . '<br>';
            echo '<li>' . $objHelper->buildLink($base . '/' . $value, $value, true) . "</li>\n";
        }
        echo "</ul>";
    }

    public function email($email = 'charlie@bigley.me.uk') {
        $this->requireSuperuser();
        $url = 'https://dns.google/resolve?type=MX&name=';
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url . $email);
        curl_setopt($ch, CURLOPT_HEADER, false); // do not include header in output
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false); // do not follow redirects
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); // do not output result
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 20);  // allow xx seconds for timeout
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);  // allow xx seconds for timeout
//            curl_setopt($ch, CURLOPT_REFERER, JURI::base()); // say who wants the feed

        curl_setopt($ch, CURLOPT_REFERER, "com_ra_wf"); // say who wants the feed

        $data = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            print('Error code: ' . $error . "\n");
            print('Http return: ' . $httpCode . "\n");
            echo 'Access failed';

            return;
        }

        $temp = json_decode($data);
        var_dump($temp);
        $summary = $temp->summary;
    }

    public function show() {
        $menu_id = Factory::getApplication()->input->getInt('menu_id', '0');
        echo '<h2>Clusters</h2>';
        $objHelper = new ToolsHelper;
        /*
          $details2 = 'INSERT INTO  `#__ra_clusters` (code,name) values ';
          //$details2 .= "('ME','Midlande and East')";
          $details2 .= "('N','North and North West'),";
          $details2 .= "('SE','South East'),";
          $details2 .= "('SW','South and South West')";
          $objHelper->executeCmd($details2);
         */
        $sql = 'SELECT c.code, c.name as `Cluster`, c.contact_id, con.name ';
        $sql .= 'from #__ra_clusters AS c ';
        $sql .= 'LEFT JOIN #__contact_details AS con ON con.id = c.contact_id ';
        $sql .= 'ORDER BY code ';
        $target_contact = 'index.php?option=com_contact&view=contact&id=';
        $tot_count = 0;

        $objTable = new ToolsTable();
        $header = 'Code,Name,Areas,';
        $objTable->add_header("Code,Area,Contact,Areas,");
        $target = 'index.php?option=com_ra_tools&task=clusters.showAreas&Itemid=' . $menu_id . '&code=';
        $print = '&layout=print&tmpl=component&Itemid=' . $menu_id;

        $rows = $objHelper->getRows($sql);

        foreach ($rows as $row) {
            $objTable->add_item($row->code);
            $objTable->add_item($row->Cluster);
            //           $objTable->add_item($row->contact_id);
            if ($row->contact_id == '') {
                $objTable->add_item('');
            } else {
                $objTable->add_item($row->name . ' ' . $objHelper->imageButton('E', $target_contact . $row->contact_id, true));
            }
            $area_count = $objHelper->getValue('SELECT COUNT(id) FROM #__ra_areas WHERE cluster ="' . $row->code . '"');
            $objTable->add_item($objHelper->buildLink($target . $row->code, $area_count));
            $objTable->add_item($objHelper->buildLink($target . $row->code . $print, 'Print'));
            $objTable->generate_line();
            $tot_count = $tot_count + $area_count;
        }

        $sql = 'SELECT COUNT(id) FROM `#__ra_areas` WHERE cluster =""';
        $nk = $objHelper->getValue($sql);
        if ($nk > 0) {
            $objTable->add_item('NK');
            $objTable->add_item('Not known');
            $objTable->add_item('');
            $objTable->add_item($objHelper->buildLink($target . 'nk', 'List Areas'));
            $objTable->add_item($objHelper->buildLink($target . 'nk' . $print, 'Print'));
            $objTable->generate_line();
        }

        $objTable->generate_table();
        echo $tot_count . ' Areas found<br> ';

        $sql = 'SELECT id,name FROM `#__contact_details` WHERE con_position ="Scotland"';
        $item = $objHelper->getItem($sql);
        if ($item->id > 0) {
            echo 'Contact for Scotland ( ' . $item->name . ') ';
            echo $objHelper->imageButton('E', $target_contact . $id, true) . '<br>';
        }

        $sql = 'SELECT id,name FROM `#__contact_details` WHERE con_position ="Wales"';
        $item = $objHelper->getItem($sql);
        if ($item->id > 0) {
            echo 'Contact for Wales ( ' . $item->name . ') ';
            echo $objHelper->imageButton('E', $target_contact . $id, true) . '<br>';
        }

        $sql = 'SELECT id FROM `#__contact_details` WHERE name ="Richard Sharp"';
        $id = $objHelper->getValue($sql);
        if ($id > 0) {
            echo 'Manager of Regional Engagement Team (Richard Sharp) ';
            echo $objHelper->imageButton('E', $target_contact . $id, true) . '<br>';
        }
    }

    public function showAreas() {
        $code = Factory::getApplication()->input->getCmd('code', '');
        $menu_id = Factory::getApplication()->input->getInt('menu_id', '0');
        $sql = 'SELECT name from #__ra_clusters ';
        $sql .= 'WHERE code ="' . $code . '"';
        $cluster = $this->objHelper->getValue($sql);

        echo '<h2>Areas in cluster ' . $cluster . '</h2>';
        $sql = 'SELECT * from #__ra_areas ';
        $sql .= 'WHERE cluster ="' . $code . '"';
        $sql .= 'ORDER BY name ';

        $objTable = new ToolsTable;
        $objTable->add_header("Code,Name,Website,CO link,Location");
        $rows = $this->objHelper->getRows($sql);
        foreach ($rows as $row) {
            $objTable->add_item($row->code);
            $objTable->add_item($row->name);
            if ($row->website == '') {
                $objTable->add_item('');
            } else {
                $objTable->add_item($this->objHelper->buildLink($row->website, $row->website, true));
            }
            if ($row->co_url == '') {
                $objTable->add_item('');
            } else {
                $objTable->add_item($this->objHelper->buildLink($row->co_url, $row->co_url, true));
            }
            $map_pin = $this->objHelper->showLocation($row->latitude, $row->longitude, 'O');
            $objTable->add_item($map_pin);
            $objTable->generate_line();
        }
        $objTable->generate_table();
        $back = 'index.php?option=com_ra_tools&task=clusters.show&Itemid=' . $menu_id;
        echo $this->objHelper->backButton($back);
    }

    public function showRemote($site_id=2){
        $this->requireSuperuser();

//         if (JDEBUG) {
//            $message = 'Site id ' . $site_id . ', ';
//            $message .= 'Seeking clusters from site id ' . $site_id;
//            $this->messages[] = $message;
//        }
        $site_id = $this->input->getInt('site_id', (int) $site_id);
        $endpoint = '/api/index.php/v1/ra_tools/clusters';
        $esc = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

        echo '<h2>Clusters from API site ' . $site_id . '</h2>';
        $data = JsonHelper::getRemoteData($site_id, $endpoint);
        if ($data === false) {
            echo '<div class="alert alert-danger"><p>Unable to fetch ' . $esc($endpoint) . '</p><ul>';
            foreach (JsonHelper::getMessages() as $message) {
                echo '<li>' . $esc($message) . '</li>';
            }
            echo '</ul></div>';
            return;
        }

        $rows = is_array($data) ? $data : [$data];
        if (count($rows) === 0) {
            echo '<p>No clusters returned</p>';
            return;
        }

        // Columns are the fields of the first record
        $columns = array_keys((array) $rows[0]);
        echo '<p>' . count($rows) . ' records</p>';
        echo '<table class="table table-striped table-sm"><thead><tr>';
        foreach ($columns as $column) {
            echo '<th>' . $esc($column) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $row = (array) $row;
            echo '<tr>';
            foreach ($columns as $column) {
                $value = $row[$column] ?? '';
                if (is_array($value) || is_object($value)) {
                    $value = json_encode($value);
                }
                echo '<td>' . $esc($value) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

}
