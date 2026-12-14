<?php

/**
 * 07/12/26 CB created: walk notifier preferences, one record per user
 */

namespace Ramblers\Component\Ra_tools\Administrator\Table;

// No direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseDriver;

/**
 * Walk notifier table (#__ra_walk_notifiers)
 */
class Walk_notifierTable extends Table {

    protected $_supportNullValue = true;

    public function __construct(DatabaseDriver $db) {
        $this->typeAlias = 'com_ra_tools.walk_notifier';
        parent::__construct('#__ra_walk_notifiers', 'id', $db);
        $this->setColumnAlias('published', 'state');
    }

    public function bind($array, $ignore = '') {
        // Days of the week are held as a JSON array of day numbers (1 = Monday)
        if (isset($array['days']) && is_array($array['days'])) {
            $days = array_values(array_unique(array_filter(array_map('intval', $array['days']),
                                    fn($day) => $day >= 1 && $day <= 7)));
            sort($days);
            $array['days'] = json_encode($days);
        }
        if (isset($array['postcode'])) {
            $array['postcode'] = strtoupper(preg_replace('/\s+/', ' ', trim((string) $array['postcode'])));
        }

        return parent::bind($array, $ignore);
    }

    public function check() {
        if ((int) $this->user_id <= 0) {
            $this->setError('A user must be specified');
            return false;
        }
        if ((int) $this->run_day < 1 || (int) $this->run_day > 7) {
            $this->setError('Please select the day on which to be notified');
            return false;
        }
        if (json_decode((string) $this->days, true) === [] || json_decode((string) $this->days, true) === null) {
            $this->setError('Please select at least one day on which the walk may take place');
            return false;
        }
        if ((int) $this->min > (int) $this->max) {
            $this->setError('The minimum distance must not be more than the maximum distance');
            return false;
        }
        if (trim((string) $this->postcode) === '') {
            $this->setError('Please enter a postcode');
            return false;
        }

        return parent::check();
    }

    public function store($updateNulls = true) {
        $now = Factory::getDate()->toSql();
        if ((int) $this->id > 0) {
            $this->modified = $now;
        } else {
            $this->created = $now;
        }

        return parent::store($updateNulls);
    }

}
