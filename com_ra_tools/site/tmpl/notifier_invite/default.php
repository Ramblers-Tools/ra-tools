<?php
/**
 * 19/12/26 CB created: invite a member to set up their Walks notifier preferences
 */
// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;

$itemId = Factory::getApplication()->getInput()->getInt('Itemid', 0);
$intro = (string) $this->params->get('page_intro', '');

echo '<h2>' . $this->escape((string) $this->params->get('page_title', 'Invite a member to the Walks notifier')) . '</h2>';
if ($intro !== '') {
    echo $intro;
}

if ($this->groupCode === '') {
    echo '<p class="text-danger">Members cannot be selected: this menu item does not give a group, '
    . 'and you do not have a home group.</p>';
    return;
}
?>
<p>The member you select will be emailed a link to the Walks notifier, where they can choose the
    walks they would like to be told about each week. They will not need to log in.</p>
<?php if ($this->groupCode !== '*') : ?>
    <p>Members of group <?php echo $this->escape($this->groupCode); ?> can be selected.</p>
<?php endif; ?>

<form action="<?php echo Route::_('index.php?option=com_ra_tools&view=notifier_invite' . ($itemId > 0 ? '&Itemid=' . $itemId : '')); ?>"
      method="post" id="walk-notifier-invite-form" class="form-validate mt-3">

    <?php echo $this->form->renderFieldset('invite'); ?>

    <button type="submit" class="btn btn-primary">Send invitation</button>
    <input type="hidden" name="task" value="notifier_invite.send">
    <input type="hidden" name="Itemid" value="<?php echo $itemId; ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
