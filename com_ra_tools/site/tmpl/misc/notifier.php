<?php

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;

echo '<h2>Walks notifier</h2>';
// Create the Joomla form from notifier.xml.
$form = Form::getInstance(
    'com_walks.notifier',
    JPATH_COMPONENT . '/forms/notifier.xml',
    ['control' => 'jform']
);

// Optional: bind existing values when editing a notification.
if (!empty($this->item)) {
    $data = (array) $this->item;

    // The database contains days as JSON.
    if (isset($data['days']) && is_string($data['days'])) {
        $data['days'] = json_decode($data['days'], true) ?: [];
    }

    $form->bind($data);
}

// CSRF protection.
HTMLHelper::_('form.token');

?>

<form
    action="<?php echo htmlspecialchars(Uri::getInstance()->toString(), ENT_QUOTES, 'UTF-8'); ?>"
    method="post"
    id="walk-notifier-form"
    class="form-validate">

    <p>
        I would like to be sent a weekly email with details about
        nearby walks I may be interested in.
    </p>

    <?php echo $form->renderFieldset('notifier'); ?>

    <button type="submit" class="btn btn-primary">
        Save notification preferences
    </button>
    <?php echo $this->toolsHelper->backButton('index.php'); ?>
    <input type="hidden" name="task" value="notifier.save">
    <?php echo HTMLHelper::_('form.token'); ?>

</form>

