<?php

/**
 * Product scan token: shows the API token of the user that ramblers.tools uses for the product scan,
 * to copy into this site's record in API sites on ramblers.tools. Super users only.
 *
 * 16/12/26 CB Created
 * 16/12/26 CB shows the result of the API self-test
 */

namespace Ramblers\Component\Ra_tools\Administrator\View\Scantoken;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ramblers\Component\Ra_tools\Administrator\Helpers\ScanUserHelper;

class HtmlView extends BaseHtmlView {

    /** @var int The scan user's id, 0 if not set up */
    protected $userId = 0;

    /** @var string The token, '' if none */
    protected $token = '';

    /** @var string[] Anything that would stop the scan working */
    protected $warnings = [];

    /** @var string The code this site reports itself as */
    protected $organisationCode = '';

    /** @var string This site's address */
    protected $website = '';

    /** @var array|null The result of "Test the API", once, after it has run (ApiSelfTestHelper::run) */
    protected $test = null;

    public function display($tpl = null) {
        if (!Factory::getApplication()->getIdentity()->authorise('core.admin')) {
            throw new \Exception('Only super users can see the product scan token', 403);
        }

        $helper = new ScanUserHelper();
        $this->userId = $helper->userId();
        $this->token = $this->userId > 0 ? $helper->token() : '';
        $this->warnings = $helper->pluginWarnings();
        $params = ComponentHelper::getParams('com_ra_tools');
        $this->organisationCode = strtoupper(trim((string) $params->get('default_group', '')));
        $website = rtrim(trim((string) $params->get('website', '')), '/');
        $this->website = $website !== '' ? $website : rtrim(\Joomla\CMS\Uri\Uri::root(), '/');

        $app = Factory::getApplication();
        $test = $app->getUserState('com_ra_tools.scantoken.test');
        if (is_array($test)) {
            $this->test = $test;
            $app->setUserState('com_ra_tools.scantoken.test', null);
        }

        ToolbarHelper::title('Product scan token');
        ToolbarHelper::back('Return to dashboard', 'index.php?option=com_ra_tools&view=dashboard');

        parent::display($tpl);
    }
}
