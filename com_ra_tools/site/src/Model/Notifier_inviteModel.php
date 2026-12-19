<?php

/**
 * 19/12/26 CB created: invite a member to set up their Walks notifier preferences
 */

namespace Ramblers\Component\Ra_tools\Site\Model;

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\FormModel;
use Joomla\Registry\Registry;
use Ramblers\Component\Ra_tools\Site\Helpers\NotifierHelper;

class Notifier_inviteModel extends FormModel {

    /**
     * The members who may be invited: '*' for all groups, else a group code.
     * Empty if there is none (the menu item gives none and the inviter has no home group).
     */
    public function getGroupCode(?Registry $params = null): string {
        $params = $params ?? Factory::getApplication()->getParams('com_ra_tools');

        return NotifierHelper::inviteGroupCode($params, (int) Factory::getApplication()->getIdentity()->id);
    }

    public function getForm($data = [], $loadData = true) {
        $form = $this->loadForm('com_ra_tools.notifier_invite', 'notifier_invite',
                ['control' => 'jform', 'load_data' => $loadData]);
        if (!$form) {
            return false;
        }

        $groupCode = $this->getGroupCode();
        if ($groupCode === '*') {
            $form->setFieldAttribute('user_id', 'all_groups', 'true');
        } else {
            $form->setFieldAttribute('user_id', 'group_code', $groupCode);
        }

        return $form;
    }

    protected function loadFormData() {
        // The picker always starts empty
        return [];
    }

}
