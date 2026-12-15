<?php

/**
 * 06/12/26 CB created
 * 07/12/26 CB create the feed after its source is set, apply date, day and distance filters
 * 07/12/26 CB use the preferences of the logged in user, as saved by view Notifier
 * 14/12/26 CB or of the addressee, for a guest who arrived from the link in a notification email
 * 15/12/26 CB walks as a simple list or a map, with Show as map / Show as list (issue #110)
 */
// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Ramblers\Component\Ra_tools\Site\Helpers\NotifierHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;

$app = Factory::getApplication();
$itemId = $app->getInput()->getInt('Itemid', 0);
$notifierUrl = Route::_('index.php?option=com_ra_tools&view=notifier' . ($itemId > 0 ? '&Itemid=' . $itemId : ''));

echo '<h2>Walks matching your preferences</h2>';

$userId = NotifierHelper::userId();
if ($userId <= 0) {
    echo '<p>Please log in to see walks matching your preferences</p>';
    return;
}

$prefs = NotifierHelper::getPreferences($userId);
if ($prefs === null) {
    echo '<p>You have not yet set up your walk notification preferences</p>';
    echo $this->toolsHelper->buildButton($notifierUrl, 'Set up preferences');
    return;
}

echo '<p>' . NotifierHelper::describe($prefs) . '</p>';

$objFeed = NotifierHelper::buildFeed($prefs);
if ($objFeed === null) {
    echo '<p>The position of postcode ' . htmlspecialchars((string) $prefs->postcode, ENT_QUOTES, 'UTF-8')
    . ' could not be found</p>';
} else {
    $displayType = ToolsHelper::displayTypeOverride('simple');
    $display = ($displayType === 'map') ? new RJsonwalksLeafletMapmarker() : new RJsonwalksStdFulldetails();
    $display->displayGradesIcon = false;
    $display->emailDisplayFormat = 2;      // don't show actual email addresses
    $objFeed->Display($display);           // display walks information
    echo $this->toolsHelper->displayTypeButton($displayType);
}

echo $this->toolsHelper->buildButton($notifierUrl, 'Change preferences');
