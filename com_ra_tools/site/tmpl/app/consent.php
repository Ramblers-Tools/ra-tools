<?php
/**
 * Ramblers Tools app sign-in: Allow or Cancel. Always shown, even if allowed before. 14/11/26 RH
 * 18/11/26 RH Also footpath inspection records (token scope "footpaths", AppSignIn::SCOPES).
 * 20/11/26 RH Also sending routes the member records on group walks (scope "walkroutes.write").
 * 17/12/26 RH Also logging the member in to the website to book an event (scope "weblogin").
 * 17/12/26 RH 4.7.1 Says that login can't change account details.
 * 17/12/26 RH 4.7.2 Says the app can open the website logged in as the member (after Continue), and that
 *             login can't use the administrator; no longer says the app can't change anything else.
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;

$e = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="ra-app-signin" style="max-width: 32rem; margin: 1.5rem auto; padding: 0 1rem;">
    <h1 style="font-size: 1.5rem;">Allow the Ramblers Tools app to see your bookings, log you in to the website when you book an event, send routes you record on group walks and, if you're a footpath inspector, see the footpath inspection records?</h1>
    <p>You're logged in as <strong><?php echo $e($this->name); ?></strong>.
        <a href="<?php echo $e($this->logoutUrl); ?>">Not you?</a></p>
    <p>The app will be able to see your name, your email address, your event bookings and, if you're a footpath
        inspector, the footpath inspection records. It can send a walk route you choose to record. The app can also
        open this website logged in as you, for booking: you tap Continue on this website first, and then book as
        usual. That login can't change your account details (email, password or two-factor login) or use the
        administrator: for those, log in with your password. The app never sees your password.</p>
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
