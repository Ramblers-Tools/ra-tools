<?php

/**
 * 07/12/26 CB created: walk notifier preferences of the current user
 * 14/12/26 CB current user from NotifierHelper::userId (logged in, or addressee of an email link)
 * 19/12/26 CB save: agreed_conditions must be set
 */

namespace Ramblers\Component\Ra_tools\Site\Model;

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\FormModel;
use Ramblers\Component\Ra_tools\Site\Helpers\NotifierHelper;

class NotifierModel extends FormModel {

    /**
     * The preferences of the current user, or null if none have been saved
     */
    public function getItem(): ?object {
        return NotifierHelper::getPreferences(NotifierHelper::userId());
    }

    public function getForm($data = [], $loadData = true) {
        $form = $this->loadForm('com_ra_tools.notifier', 'notifier', ['control' => 'jform', 'load_data' => $loadData]);

        return $form ?: false;
    }

    protected function loadFormData() {
        // Data entered before a failed save takes priority
        $data = Factory::getApplication()->getUserState('com_ra_tools.notifier.data', []);
        if (empty($data)) {
            $item = $this->getItem();
            if ($item) {
                $data = (array) $item;
                $data['days'] = json_decode((string) $item->days, true) ?: [];
            }
        }

        return $data;
    }

    /**
     * Save the preferences of the current user, looking up the position of the postcode
     *
     * @return bool
     */
    public function save(array $data): bool {
        $userId = NotifierHelper::userId();
        if ($userId <= 0) {
            $this->setError('Please log in');
            return false;
        }
        if ((int) ($data['agreed_conditions'] ?? 0) !== 1) {
            $this->setError('Please agree to the Terms and Conditions');
            return false;
        }
        $coords = NotifierHelper::postcodeToLatLng((string) ($data['postcode'] ?? ''));
        if ($coords === null) {
            $this->setError('Postcode ' . ($data['postcode'] ?? '') . ' was not found');
            return false;
        }

        $table = $this->getTable('Walk_notifier', 'Administrator');
        $existing = $this->getItem();
        if ($existing) {
            $table->load((int) $existing->id);
        }
        $data['id'] = $existing ? (int) $existing->id : 0;
        $data['user_id'] = $userId;
        $data['latitude'] = $coords['latitude'];
        $data['longitude'] = $coords['longitude'];

        if (!$table->bind($data) || !$table->check() || !$table->store()) {
            $this->setError($table->getError());
            return false;
        }

        return true;
    }

    /**
     * Delete the preferences of the current user
     */
    public function delete(): bool {
        $existing = $this->getItem();
        if (!$existing) {
            return true;
        }
        $table = $this->getTable('Walk_notifier', 'Administrator');
        if (!$table->delete((int) $existing->id)) {
            $this->setError($table->getError());
            return false;
        }

        return true;
    }

}
