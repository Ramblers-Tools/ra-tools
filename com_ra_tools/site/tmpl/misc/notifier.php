<?php

/**
 * 06/12/26 CB created
 * 07/12/26 CB create the feed after its source is set, apply date, day and distance filters
 * 07/12/26 CB use the preferences of the logged in user, as saved by view Notifier
 */
// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Ramblers\Component\Ra_tools\Site\Helpers\NotifierHelper;

$app = Factory::getApplication();
$user = $app->getIdentity();
$itemId = $app->getInput()->getInt('Itemid', 0);
$notifierUrl = Route::_('index.php?option=com_ra_tools&view=notifier' . ($itemId > 0 ? '&Itemid=' . $itemId : ''));

echo '<h2>Walks matching your preferences</h2>';

if ($user->guest) {
    echo '<p>Please log in to see walks matching your preferences</p>';
    return;
}

$prefs = NotifierHelper::getPreferences((int) $user->id);
if ($prefs === null) {
    echo '<p>You have not yet set up your walk notification preferences</p>';
    echo $this->toolsHelper->buildButton($notifierUrl, 'Set up preferences');
    return;
}

echo '<p>' . htmlspecialchars(NotifierHelper::describe($prefs), ENT_QUOTES, 'UTF-8') . '</p>';

$objFeed = NotifierHelper::buildFeed($prefs);
if ($objFeed === null) {
    echo '<p>The position of postcode ' . htmlspecialchars((string) $prefs->postcode, ENT_QUOTES, 'UTF-8')
    . ' could not be found</p>';
} else {
    $display = new RJsonwalksStdFulldetails();
    $display->displayGradesIcon = false;
    $display->emailDisplayFormat = 2;      // don't show actual email addresses
    $objFeed->Display($display);           // display walks information
}

echo $this->toolsHelper->buildButton($notifierUrl, 'Change preferences');
