<?php

/**
 * 10/08/26 CB Created
 * 03/12/CB CB tidied
 * 07/12/26 CB save and delete the preferences of the logged in user
 * 14/12/26 CB or of the addressee, for a guest who arrived from the link in a notification email
 */

namespace Ramblers\Component\Ra_tools\Site\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Ramblers\Component\Ra_tools\Site\Helpers\NotifierHelper;

/**
 * Walk notifier: both tasks are invoked by POST with a form token, and act only
 * on the preferences of NotifierHelper::userId(): the logged in user or, for a guest
 * who arrived from the link in a notification email, its addressee
 */
class NotifierController extends BaseController {

    public function save() {
        $this->checkToken();
        if (NotifierHelper::userId() <= 0) {
            $this->setRedirect(Route::_('index.php?option=com_users&view=login', false), 'Please log in', 'warning');
            return;
        }

        $model = $this->getModel('Notifier', 'Site');
        $form = $model->getForm([], false);
        $data = $this->input->post->get('jform', [], 'array');
        $validData = $model->validate($form, $data);

        if ($validData === false) {
            foreach ($model->getErrors() as $error) {
                $this->app->enqueueMessage($error instanceof \Exception ? $error->getMessage() : $error, 'warning');
            }
            $this->app->setUserState('com_ra_tools.notifier.data', $data);
            $this->setRedirect($this->notifierUrl());
            return;
        }

        if (!$model->save($validData)) {
            $this->app->setUserState('com_ra_tools.notifier.data', $data);
            $this->setRedirect($this->notifierUrl(), $model->getError(), 'error');
            return;
        }

        $this->app->setUserState('com_ra_tools.notifier.data', null);
        $this->setRedirect($this->notifierUrl(), 'Your walk notification preferences have been saved');
    }

    public function delete() {
        $this->checkToken();
        if (NotifierHelper::userId() <= 0) {
            $this->setRedirect(Route::_('index.php?option=com_users&view=login', false), 'Please log in', 'warning');
            return;
        }

        $model = $this->getModel('Notifier', 'Site');
        if ($model->delete()) {
            $this->setRedirect($this->notifierUrl(), 'Your walk notification preferences have been deleted');
        } else {
            $this->setRedirect($this->notifierUrl(), $model->getError(), 'error');
        }
    }

    private function notifierUrl(): string {
        $url = 'index.php?option=com_ra_tools&view=notifier';
        $itemId = $this->input->getInt('Itemid', 0);
        if ($itemId > 0) {
            $url .= '&Itemid=' . $itemId;
        }

        return Route::_($url, false);
    }

}
