<?php

/**
 * 19/12/26 CB Created: email a member a link to set up their Walks notifier preferences
 */

namespace Ramblers\Component\Ra_tools\Site\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Ramblers\Component\Ra_tools\Site\Helpers\NotifierHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\TokenHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;

/**
 * Walk notifier invitation. The link in the email is the same as in the notification email
 * (task system.processEmail, TokenHelper function code NotifierHelper::TOKEN_FUNCTION), with
 * reference id 0 as there are no preferences yet, and the id of the inviter as the extra id.
 */
class Notifier_inviteController extends BaseController {

    public function send() {
        $this->checkToken();
        $inviter = $this->app->getIdentity();
        if ($inviter->guest) {
            $this->setRedirect(Route::_('index.php?option=com_users&view=login', false), 'Please log in', 'warning');
            return;
        }

        // The menu item gives the access level and which members may be invited
        $menuItem = $this->app->getMenu()->getItem($this->input->getInt('Itemid', 0));
        if (!$menuItem || $menuItem->component !== 'com_ra_tools'
                || ($menuItem->query['view'] ?? '') !== 'notifier_invite'
                || !in_array((int) $menuItem->access, $inviter->getAuthorisedViewLevels())) {
            $this->setRedirect(Route::_('index.php', false), 'Sorry, you cannot send invitations from here', 'error');
            return;
        }
        $groupCode = NotifierHelper::inviteGroupCode($menuItem->getParams(), (int) $inviter->id);

        $data = $this->input->post->get('jform', [], 'array');
        $invitee = NotifierHelper::inviteeDetails((int) ($data['user_id'] ?? 0), $groupCode);
        if (is_null($invitee)) {
            $this->setRedirect($this->inviteUrl(), 'Please select a member', 'warning');
            return;
        }

        $tokenHelper = new TokenHelper();
        $token = $tokenHelper->encodeToken((int) $invitee->id, NotifierHelper::TOKEN_FUNCTION, 0, (int) $inviter->id);
        if ($token === false) {
            $this->setRedirect($this->inviteUrl(), 'Unable to create the link: ' . $tokenHelper->error, 'error');
            return;
        }
        $url = rtrim(Uri::root(), '/') . '/index.php?option=com_ra_tools&task=system.processEmail&token='
                . rawurlencode($token);
        $siteName = (string) Factory::getConfig()->get('sitename', 'our website');
        $inviterName = NotifierHelper::userName((int) $inviter->id) ?: (string) $inviter->name;
        $body = NotifierHelper::buildInviteBody((string) $invitee->name, $inviterName, $siteName, $url);

        $toolsHelper = new ToolsHelper();
        $result = $toolsHelper->sendEmail($invitee->email, $inviter->email, 'Invitation to the Walks notifier', $body);
        $name = htmlspecialchars((string) $invitee->name, ENT_QUOTES, 'UTF-8');
        if ($result === false) {
            $this->setRedirect($this->inviteUrl(), 'Sorry, the invitation to ' . $name . ' could not be sent', 'error');
            return;
        }

        $message = 'An invitation to the Walks notifier has been emailed to ' . $name;
        if (!is_null(NotifierHelper::getPreferences((int) $invitee->id))) {
            $message .= ' (who already has walk notification preferences: the link lets them change them)';
        }
        $this->setRedirect($this->inviteUrl(), $message);
    }

    private function inviteUrl(): string {
        $url = 'index.php?option=com_ra_tools&view=notifier_invite';
        $itemId = $this->input->getInt('Itemid', 0);
        if ($itemId > 0) {
            $url .= '&Itemid=' . $itemId;
        }

        return Route::_($url, false);
    }

}
