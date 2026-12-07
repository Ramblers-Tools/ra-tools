<?php

/**
 * 07/12/26 CB created from Misc / notifier: walk notifier preferences of the logged in user
 */

namespace Ramblers\Component\Ra_tools\Site\View\Notifier;

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;

class HtmlView extends BaseHtmlView {

    protected $form;
    protected $item;
    protected $params;
    protected $toolsHelper;

    public function display($tpl = null) {
        $app = Factory::getApplication();

        // Only available to logged in users: others are sent to the login page and returned here
        if ($app->getIdentity()->guest) {
            $return = base64_encode(Uri::getInstance()->toString());
            $app->enqueueMessage('Please log in to set up walk notifications', 'notice');
            $app->redirect(Route::_('index.php?option=com_users&view=login&return=' . $return, false));
            return;
        }

        $this->form = $this->get('Form');
        $this->item = $this->get('Item');
        $this->params = $app->getParams('com_ra_tools');
        $this->toolsHelper = new ToolsHelper;
        $app->setUserState('com_ra_tools.notifier.data', null);

        $wa = $this->document->getWebAssetManager();
        $wa->useScript('keepalive')->useScript('form.validate');
        $wa->registerAndUseStyle('ramblers', 'com_ra_tools/ramblers.css');

        parent::display($tpl);
    }

    /**
     * URL of a view of this component, keeping the menu item
     */
    public function selfUrl(string $append = ''): string {
        $url = 'index.php?option=com_ra_tools&view=notifier' . $append;
        $itemId = Factory::getApplication()->getInput()->getInt('Itemid', 0);
        if ($itemId > 0) {
            $url .= '&Itemid=' . $itemId;
        }

        return $url;
    }

}
