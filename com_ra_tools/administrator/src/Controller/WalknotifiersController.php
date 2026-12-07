<?php

/**
 * 07/12/26 CB created: users registered for the walk notifier service
 */

namespace Ramblers\Component\Ra_tools\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\AdminController;

class WalknotifiersController extends AdminController {

    public function cancel() {
        $this->setRedirect('index.php?option=com_ra_tools&view=dashboard');
    }

}
