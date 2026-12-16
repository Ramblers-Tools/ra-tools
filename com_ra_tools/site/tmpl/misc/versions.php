<?php

/**
 *  @version    3.3.12
 * @package     com_ra_tools
 * @copyright   Copyleft (C) 2021
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @author      Charlie <webmaster@bigley.me.uk> - https://www.stokeandnewcastleramblers.org.uk

 * 06/03/24 CB Created
 * 19/03/24 CB added ra_faults and com_ra_paths
 * 29/04/24 CB added mod_ra_paths, removed com_ra_faults
 * 18/08/26 CB added plg_ra_events and plg_ra_mailman
 * 21/08/26 CB added plg_ra_eventscli and plg_ramblerwalks
 * 01/09/25 CB correct names for plugins
 * 03/09/25 CB use ToolsHelper
 * 16/12/26 CB use the ramblers.tools catalogue (ExtensionsReport)
 */
// No direct access
\defined('_JEXEC') or die;

use Ramblers\Component\Ra_tools\Site\Helpers\ExtensionsReport;

echo '<h2>' . htmlspecialchars((string) $this->params->get('page_title'), ENT_QUOTES, 'UTF-8') . '</h2>';
$report = new ExtensionsReport();
echo $report->render();
