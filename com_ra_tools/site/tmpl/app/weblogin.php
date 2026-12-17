<?php
/**
 * Ramblers Tools app: the one-time link that logs the member in to the website (app.weblogin).
 * Asks them to continue, and only the form (app.webcontinue, with the form token) logs in, so a
 * link can't log anyone in by just being opened. If someone else is logged in in this browser,
 * says so instead: it never swaps one person for another.
 * 17/12/26 RH 4.7.2 Created
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;

$e = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$site = Factory::getApplication()->get('sitename');
?>
<div class="ra-app-signin" style="max-width: 32rem; margin: 1.5rem auto; padding: 0 1rem;">
    <?php if ($this->otherName !== '') : ?>
        <h1 style="font-size: 1.5rem;">Someone else is logged in</h1>
        <p>You're logged in to this website as <strong><?php echo $e($this->otherName); ?></strong>.
            Log out first, then try again from the app.</p>
        <p><a class="btn btn-secondary w-100" href="<?php echo $e($this->logoutUrl); ?>">Log out</a></p>
    <?php else : ?>
        <h1 style="font-size: 1.5rem;">Continue to the website as <?php echo $e($this->name); ?>?</h1>
        <p>The Ramblers Tools app will log you in to <?php echo $e($site); ?>, so you can book there.</p>
        <form method="post" action="<?php echo Route::_('index.php?option=com_ra_tools&task=app.webcontinue'); ?>">
            <input type="hidden" name="code" value="<?php echo $e($this->code); ?>">
            <?php echo HTMLHelper::_('form.token'); ?>
            <p><button type="submit" class="btn btn-primary w-100">Continue</button></p>
        </form>
        <p class="text-muted">Not you? Close this page.</p>
    <?php endif; ?>
</div>
