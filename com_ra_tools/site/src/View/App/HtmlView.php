<?php

/**
 * The pages for signing in to the Ramblers Tools app (see Controller/AppController.php):
 * login, consent, error, signins and weblogin. The controller sets what each page shows.
 *
 * 14/11/26 RH Created
 * 17/12/26 RH 4.7.2 weblogin: Continue to the website from the app's one-time link.
 */

namespace Ramblers\Component\Ra_tools\Site\View\App;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView {

    public $message = '';
    public $error = null;
    public $username = '';
    public $resetUrl = '';
    public $remindUrl = '';
    public $ssoUrl = null;
    public $params = [];
    public $name = '';
    public $logoutUrl = '';
    public $signIns = [];
    public $code = '';
    public $otherName = '';

    public function display($tpl = null) {
        $document = Factory::getApplication()->getDocument();
        $document->setTitle('Ramblers Tools app');
        // Nothing on these pages belongs in a search engine.
        $document->setMetaData('robots', 'noindex, nofollow');
        return parent::display($tpl);
    }
}
