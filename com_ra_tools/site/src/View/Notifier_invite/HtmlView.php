<?php

/**
 * 19/12/26 CB created: invite a member to set up their Walks notifier preferences
 */

namespace Ramblers\Component\Ra_tools\Site\View\Notifier_invite;

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

class HtmlView extends BaseHtmlView {

    protected $form;
    protected $groupCode;
    protected $params;

    public function display($tpl = null) {
        $app = Factory::getApplication();

        // Who may send invitations is decided by the access level of the menu item;
        // the user picker needs somebody logged in
        if ($app->getIdentity()->guest) {
            $return = base64_encode(Uri::getInstance()->toString());
            $app->enqueueMessage('Please log in to invite members to the Walks notifier', 'notice');
            $app->redirect(Route::_('index.php?option=com_users&view=login&return=' . $return, false));
            return;
        }

        $this->params = $app->getParams('com_ra_tools');
        $this->groupCode = $this->getModel()->getGroupCode($this->params);
        $this->form = $this->get('Form');

        $wa = $this->document->getWebAssetManager();
        $wa->useScript('keepalive')->useScript('form.validate');
        $wa->registerAndUseStyle('ramblers', 'com_ra_tools/ramblers.css');

        parent::display($tpl);
    }

}
