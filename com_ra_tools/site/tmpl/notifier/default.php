<?php
/**
 * 07/12/26 CB created from Misc / notifier
 * 14/12/26 CB show whose preferences they are, for a guest who arrived from an email link
 */
// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;
use Ramblers\Component\Ra_tools\Site\Helpers\NotifierHelper;

$itemId = Factory::getApplication()->getInput()->getInt('Itemid', 0);
$intro = (string) $this->params->get('page_intro', '');

echo '<h2>' . $this->escape((string) $this->params->get('page_title', 'Walks notifier')) . '</h2>';
if ($intro !== '') {
    echo $intro;
}
if ($this->tokenUserName !== '') {
    echo '<p>Walk notification preferences for <b>' . $this->escape($this->tokenUserName) . '</b></p>';
}

if ($this->item) {
    echo '<p><b>Your current preferences:</b> ' . NotifierHelper::describe($this->item);
    echo ((int) $this->item->state === 1) ? '' : ' <span class="text-danger">(notifications are switched off)</span>';
    echo '</p>';
    $resultsUrl = 'index.php?option=com_ra_tools&view=misc&layout=notifier' . ($itemId > 0 ? '&Itemid=' . $itemId : '');
    echo $this->toolsHelper->buildButton(Route::_($resultsUrl), 'Show matching walks', false, 'mintcake');
}
?>

<form action="<?php echo Route::_($this->selfUrl()); ?>" method="post" id="walk-notifier-form" class="form-validate mt-3">

    <p>I would like to be sent a weekly email with details of nearby walks I may be interested in.</p>

    <?php echo $this->form->renderFieldset('notifier'); ?>

    <button type="submit" class="btn btn-primary">Save notification preferences</button>
    <input type="hidden" name="task" value="notifier.save">
    <input type="hidden" name="Itemid" value="<?php echo $itemId; ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>

<?php
if ($this->item) {
    echo $this->toolsHelper->buildTaskButton('com_ra_tools', 'notifier.delete', 'Delete my preferences',
            ['Itemid' => $itemId], 'red');
}
