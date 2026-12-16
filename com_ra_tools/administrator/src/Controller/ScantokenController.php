<?php

/**
 * Buttons on the Product scan token view: set up the scan user, issue it a new token, or test the API with it.
 * Super users only; POST with the form token.
 *
 * 16/12/26 CB Created
 * 16/12/26 CB test: calls this site's inventory endpoint with the scan token (ApiSelfTestHelper)
 */

namespace Ramblers\Component\Ra_tools\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Ramblers\Component\Ra_tools\Administrator\Helpers\ApiSelfTestHelper;
use Ramblers\Component\Ra_tools\Administrator\Helpers\ScanUserHelper;

class ScantokenController extends BaseController {

    public function setup() {
        $this->run(false);
    }

    public function renew() {
        $this->run(true);
    }

    /**
     * Calls this site's inventory endpoint with the scan user's token; the view shows the result.
     */
    public function test() {
        $this->checkAccess();
        $token = (new ScanUserHelper())->token();
        if ($token === '') {
            $this->app->enqueueMessage('The scan user has no token yet: set it up first', 'warning');
        } else {
            $this->app->setUserState('com_ra_tools.scantoken.test', ApiSelfTestHelper::run($token));
        }
        $this->setRedirect(Route::_('index.php?option=com_ra_tools&view=scantoken', false));
    }

    private function checkAccess(): void {
        $this->checkToken();
        if (!$this->app->getIdentity()->authorise('core.admin')) {
            throw new \Exception('Only super users can manage the product scan user', 403);
        }
    }

    private function run(bool $renew): void {
        $this->checkAccess();

        $helper = new ScanUserHelper();
        try {
            $helper->ensure($renew);
            $messages = $helper->getMessages();
            $warnings = $helper->pluginWarnings();
            $done = array_diff($messages, $warnings);
            $this->app->enqueueMessage(count($done) > 0 ? implode('<br>', array_map('htmlspecialchars', $done)) : 'Already set up: nothing to change');
            foreach ($warnings as $warning) {
                $this->app->enqueueMessage(htmlspecialchars($warning), 'warning');
            }
        } catch (\Throwable $e) {
            $this->app->enqueueMessage('Unable to set up the product scan user: ' . htmlspecialchars($e->getMessage()), 'error');
        }
        $this->setRedirect(Route::_('index.php?option=com_ra_tools&view=scantoken', false));
    }
}
