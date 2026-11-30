<?php

/**
 * 27/11/26 CB new record: code upper case, area_id derived from the first two characters of code
 * 30/11/26 CB getDatabase() is not a Table method: use the container database
 */

namespace Ramblers\Component\Ra_tools\Administrator\Table;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;

class GroupTable extends Table {

    public function __construct(DatabaseDriver $db) {
        $this->typeAlias = 'com_ra_tools.group';

        parent::__construct('#__ra_groups', 'id', $db);
    }

    public function generateAlias() {
        if (empty($this->alias)) {
            $this->alias = $this->name;
        }

        $this->alias = ApplicationHelper::stringURLSafe($this->alias, $this->language);

        if (trim(str_replace('-', '', $this->alias)) == '') {
            $this->alias = Factory::getDate()->format('Y-m-d-H-i-s');
        }

        return $this->alias;
    }

    /**
     * For a new record, the code is forced to upper case and area_id is
     * looked up from the Area code (the first two characters of the Group code)
     *
     * @return bool
     * @throws \UnexpectedValueException if no Area has that code
     */
    public function check() {
        if (empty($this->id)) {
            $this->code = strtoupper(trim((string) $this->code));

            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $areaCode = substr($this->code, 0, 2);
            $sql = 'SELECT id FROM #__ra_areas WHERE code = ' . $db->quote($areaCode);
            $areaId = (int) $db->setQuery($sql)->loadResult();

            if ($areaId === 0) {
                throw new \UnexpectedValueException('No Area found with code ' . $areaCode
                                . ' (from Group code ' . $this->code . ')');
            }
            $this->area_id = $areaId;
        }

        return parent::check();
    }

}
