<?php

/**
 * 07/12/26 CB created: users registered for the walk notifier service (#__ra_walk_notifiers)
 */

namespace Ramblers\Component\Ra_tools\Administrator\Model;

// No direct access.
defined('_JEXEC') or die;

use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\DatabaseInterface;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;

class WalknotifiersModel extends ListModel {

    protected $search_fields = ['p.preferred_name', 'u.name', 'u.email', 'a.postcode'];

    public function __construct($config = []) {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'a.id',
                'state', 'a.state',
                'run_day', 'a.run_day',
                'postcode', 'a.postcode',
                'created', 'a.created',
                'preferred_name',
            ];
        }

        parent::__construct($config);
    }

    protected function populateState($ordering = 'preferred_name', $direction = 'ASC') {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '') {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.state');
        $id .= ':' . $this->getState('filter.run_day');

        return parent::getStoreId($id);
    }

    protected function getListQuery() {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select('a.*')
                ->select('COALESCE(NULLIF(TRIM(p.preferred_name), ' . $db->quote('') . '), u.name) AS preferred_name')
                ->select('u.email, u.block')
                ->from($db->quoteName('#__ra_walk_notifiers', 'a'))
                ->join('LEFT', $db->quoteName('#__ra_profiles', 'p') . ' ON p.id = a.user_id')
                ->join('LEFT', $db->quoteName('#__users', 'u') . ' ON u.id = a.user_id');

        $state = $this->getState('filter.state');
        if (is_numeric($state)) {
            $query->where('a.state = ' . (int) $state);
        }

        $runDay = $this->getState('filter.run_day');
        if (is_numeric($runDay)) {
            $query->where('a.run_day = ' . (int) $runDay);
        }

        $search = trim((string) $this->getState('filter.search'));
        if ($search !== '') {
            // buildSearchQuery also handles id:n
            $query = ToolsHelper::buildSearchQuery($search, $this->search_fields, $query);
        }

        $orderCol = $this->state->get('list.ordering', 'preferred_name');
        $orderDirn = $this->state->get('list.direction', 'ASC');
        $query->order($db->escape($orderCol . ' ' . $orderDirn));

        return $query;
    }

}
