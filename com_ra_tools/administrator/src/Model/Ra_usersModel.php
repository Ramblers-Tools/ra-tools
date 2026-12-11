<?php
/*
* 25/10/26 CB created
* 11/12/26 CB group code * (signed) selects from all groups; blocked users excluded
* 11/12/26 CB search and page remembered in the user state for each picker (field id),
*             back to page 1 when the search changes
*/
namespace Ramblers\Component\Ra_tools\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\MVC\Model\ListModel;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

class Ra_usersModel extends ListModel
{
    protected $validGroupSelection = false;

    protected function populateState($ordering = null, $direction = null)
    {
        $input = Factory::getApplication()->input;
        $groupCode = strtoupper(trim($input->getString('group_code', '')));
        $fieldId = $input->getString('field', '');
        $signature = $input->getString('signature', '');

        // As other Joomla lists: the search and page are kept in the user state, so the
        // picker opens with the last search. Each picker (field id) has its own.
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $fieldId) === 1) {
            $this->context .= '.' . $fieldId;
        }
        // Read before the list state: a changed search resets limitstart to page 1
        $search = trim((string) $this->getUserStateFromRequest($this->context . '.filter.search', 'filter_search', '', 'string'));

        parent::populateState('p.preferred_name', 'ASC');

        $this->setState('filter.group_code', $groupCode);
        $this->setState('filter.field', $fieldId);
        $this->setState('filter.signature', $signature);
        $this->setState('filter.search', $search);

        $secret = (string) Factory::getConfig()->get('secret', '');
        $allGroups = $groupCode === '*';
        if ($secret === ''
                || (!$allGroups && preg_match('/^[A-Z0-9]{2,4}$/', $groupCode) !== 1)
                || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $fieldId) !== 1
                || preg_match('/^[a-f0-9]{64}$/i', $signature) !== 1) {
            return;
        }

        $userId = (int) Factory::getApplication()->getIdentity()->id;
        if ($userId === 0) {
            return;
        }
        $expected = hash_hmac('sha256', $groupCode . '|' . $fieldId . '|' . $userId, $secret);
        if (!hash_equals($expected, $signature)) {
            return;
        }

        if ($allGroups) {
            $this->validGroupSelection = true;
            return;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__ra_groups'))
                ->where($db->quoteName('code') . ' = ' . $db->quote($groupCode));
        $db->setQuery($query);
        $this->validGroupSelection = (int) $db->loadResult() === 1;
    }

    public function hasValidGroupSelection(): bool
    {
        return $this->validGroupSelection;
    }

    protected function getListQuery()
    {
        $db = $this->getDatabase();

        $query = $db->getQuery(true)
            ->select([
                'DISTINCT u.id',
                'u.name',
                'p.preferred_name',
                'p.home_group',
                'p.membershipNo'
            ])
            ->from($db->quoteName('#__users', 'u'))
            ->innerJoin(
                $db->quoteName('#__ra_profiles', 'p')
                . ' ON p.id = u.id'
            )
            ->where($db->quoteName('u.block') . ' = 0')
            ->order($db->quoteName('p.preferred_name') . ' ASC');

        if (!$this->validGroupSelection) {
            return $query->where('1 = 0');
        }

        if ($this->getState('filter.group_code') !== '*') {
            $query->where(
                    $db->quoteName('p.home_group') . ' = ' . $db->quote($this->getState('filter.group_code'))
            );
        }

        $search = trim(
            (string) $this->getState('filter.search', '')
        );

        if ($search !== '') {
            $pattern = '%' . $db->escape($search, true) . '%';

            $query->where(
                '('
                . 'u.name LIKE ' . $db->quote($pattern, false)
                . ' OR p.preferred_name LIKE ' . $db->quote($pattern, false)
                . ' OR u.email LIKE ' . $db->quote($pattern, false)
                . ')'
            );
        }

        return $query;
    }
}


