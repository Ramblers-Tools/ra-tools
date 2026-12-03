<?php

/**
 * @package     com_ra_tools
 *
 * @copyright   Copyright (C) 2005 - 2019 Open Source Matters, Inc. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * 10/08/26 CB Created
 */

namespace Ramblers\Component\Ra_tools\Site\Controller;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Filesystem\Folder;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsTable;
use Ramblers\Component\Ra_tools\Site\Helpers\Walk;
use Ramblers\Component\Ra_tools\Site\Helpers\Walkbase;

class NotifierController extends FormController {

    protected $criteria_sql;
    protected $db;
    protected $objApp;
    protected $toolsHelper;
    protected $prefix;
    protected $query;
    protected $scope;

    public function __construct() {
        parent::__construct();
        $this->db = Factory::getContainer()->get('DatabaseDriver');
        $this->toolsHelper = new ToolsHelper;
        $this->objApp = Factory::getApplication();
        $this->prefix = 'Reports: ';
// Import CSS
        $wa = Factory::getApplication()->getDocument()->getWebAssetManager();
        $wa->registerAndUseStyle('ramblers', 'com_ra_tools/ramblers.css');
    }
    public function save(){
echo __file__ . ' save called<br>';
$data = $this->input->post->get('jform', [], 'array');

$data['days'] = json_encode(
    array_values($data['days'] ?? []),
    JSON_THROW_ON_ERROR
);
$data['postcode'] = strtoupper(
    preg_replace('/\s+/', ' ', trim($data['postcode']))
);
//            parent::save();
    }
}