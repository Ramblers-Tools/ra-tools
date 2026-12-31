<?php

namespace Ramblers\Plugin\Task\Ra_housekeeping\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;

final class Ra_housekeeping extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;

    // The routine id starts with ra_tools., like every RA Tools routine, so that the product scan can tell
    // which tasks belong to RA Tools (product-scan-plan.md, section 3.8.5). It was ra_housekeeping.housekeeping
    // until 31/12/26; the package installer moves tasks made with that id across.
    private const TASKS_MAP = [
        'ra_tools.housekeeping' => [
            'langConstPrefix' => 'PLG_TASK_RA_HOUSEKEEPING_HOUSEKEEPING',
            'method' => 'housekeeping',
        ],
    ];

    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return [
            'onTaskOptionsList' => 'advertiseRoutines',
            'onExecuteTask' => 'standardRoutineHandler',
            'onContentPrepareForm' => 'enhanceTaskItemForm',
        ];
    }

    private function housekeeping(ExecuteTaskEvent $event): int
    {
        if (!ComponentHelper::isEnabled('com_ra_tools')) {
            $this->logTask('com_ra_tools is not installed or not enabled', 'error');

            return Status::KNOCKOUT;
        }

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $toolsHelper = new ToolsHelper();
            $offset = Factory::getConfig()->get('offset');
            $now = Factory::getDate('now', $offset);
            $logCutoff = clone $now;
            $logCutoff->modify('-90 days');
            $logCutoffSql = $logCutoff->toSql(true);
            $today = $now->format('Y-m-d');

            $logQuery = $db->getQuery(true)
                ->delete($db->quoteName('#__ra_logfile'))
                ->where($db->quoteName('log_date') . ' < ' . $db->quote($logCutoffSql));
            $db->setQuery($logQuery)->execute();
            $this->recordCleanup('Deleted ' . $db->getAffectedRows() . ' log record(s) older than 90 days.', $toolsHelper);

            $this->deleteOldScans($db, $toolsHelper);

            if (!$this->isEventsComponentInstalled($db)) {
                $this->logTask('com_ra_events is not installed; booking guest cleanup skipped.');

                return Status::OK;
            }

            $bookingGuestsTable = strtolower($db->replacePrefix('#__ra_booking_guests'));
            $existingTables = array_map('strtolower', $db->getTableList());

            if (!in_array($bookingGuestsTable, $existingTables, true)) {
                $this->logTask('The booking guests table is missing; cleanup skipped.');

                return Status::OK;
            }

            $guestQuery = $db->getQuery(true)
                ->delete($db->quoteName('#__ra_booking_guests'))
                ->where($db->quoteName('expiry_date') . ' <= ' . $db->quote($today));
            $db->setQuery($guestQuery)->execute();
            $this->recordCleanup(
                'Deleted ' . $db->getAffectedRows() . ' expired booking guest record(s).',
                $toolsHelper
            );

            return Status::OK;
        } catch (\Throwable $exception) {
            $this->logTask('RA Tools housekeeping failed: ' . $exception->getMessage(), 'error');

            return Status::KNOCKOUT;
        }
    }

    private function deleteOldScans(DatabaseInterface $db, ToolsHelper $toolsHelper): void
    {
        $scansTable = strtolower($db->replacePrefix('#__ra_product_scans'));

        if (!in_array($scansTable, array_map('strtolower', $db->getTableList()), true)) {
            $this->logTask('RA Develop is not installed; product scan cleanup skipped.');

            return;
        }

        $cutoffSql = Factory::getDate('now')->modify('-90 days')->toSql();
        $scanQuery = $db->getQuery(true)
            ->delete($db->quoteName('#__ra_product_scans'))
            ->where($db->quoteName('started') . ' < ' . $db->quote($cutoffSql));
        $db->setQuery($scanQuery)->execute();
        $this->recordCleanup(
            'Deleted ' . $db->getAffectedRows() . ' product scan record(s) older than 90 days.',
            $toolsHelper
        );
    }

    private function isEventsComponentInstalled(DatabaseInterface $db): bool
    {
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_ra_events'));

        return (int) $db->setQuery($query)->loadResult() > 0;
    }

    private function recordCleanup(string $message, ToolsHelper $toolsHelper): void
    {
        $toolsHelper->createLog('RA Tools', '20', '20', $message);
        $this->logTask($message);
    }
}
