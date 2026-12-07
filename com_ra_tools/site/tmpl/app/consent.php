<?php
/**
 * Ramblers Tools app sign-in: Allow or Cancel. Always shown, even if allowed before. 14/11/26 RH
 * 18/11/26 RH Also footpath inspection records (token scope "footpaths", AppSignIn::SCOPES).
 * 20/11/26 RH Also sending routes the member records on group walks (scope "walkroutes.write").
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;

$e = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="ra-app-signin" style="max-width: 32rem; margin: 1.5rem auto; padding: 0 1rem;">
    <h1 style="font-size: 1.5rem;">Allow the Ramblers Tools app to see your bookings, send routes you record on group walks and, if you're a footpath inspector, see the footpath inspection records?</h1>
    <p>You're logged in as <strong><?php echo $e($this->name); ?></strong>.
        <a href="<?php echo $e($this->logoutUrl); ?>">Not you?</a></p>
    <p>The app will be able to see your name, your email address, your event bookings and, if you're a footpath
        inspector, the footpath inspection records. The only thing it can add is a walk route you choose to record and
        send. It can't change anything else, and it never sees your password.</p>
    <form method="post" action="<?php echo Route::_('index.php?option=com_ra_tools&task=app.allow'); ?>">
        <?php foreach ($this->params as $field => $value) : ?>
            <input type="hidden" name="<?php echo $e($field); ?>" value="<?php echo $e($value); ?>">
        <?php endforeach; ?>
        <?php echo HTMLHelper::_('form.token'); ?>
        <p><button type="submit" name="decision" value="allow" class="btn btn-primary w-100">Allow</button></p>
        <p><button type="submit" name="decision" value="cancel" class="btn btn-secondary w-100">Cancel</button></p>
    </form>
    <p class="text-muted">You can sign the app out at any time from
        <a href="<?php echo Route::_('index.php?option=com_ra_tools&task=app.signins'); ?>">your app sign-ins</a>.</p>
</div>
