<?php
/*
 * HousekeepingCommand.php
 *
 * This command handles routine housekeeping tasks for RA Tools, such as
 * removing expired log and booking guest records.
 * 09/11/26 CB Created
 * 21/12/26 Claude also deletes RA Develop product scans older than 90 days, where RA Develop is installed
*/
namespace Ramblers\Plugin\Console\Ra_housekeeping\Command;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Console\Command\AbstractCommand;
use Joomla\Database\DatabaseInterface;
use \Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

final class HousekeepingCommand extends AbstractCommand
{
    protected static $defaultName = 'ra_tools:housekeeping';
    protected $toolsHelper;

    protected function configure(): void
    {
        $this->setDescription('Remove expired RA Tools log and booking guest records, and old RA Develop product scans.');
        $this->setHelp('Runs routine housekeeping for RA Tools data.');
    }

    protected function doExecute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $this->toolsHelper = new ToolsHelper();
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
        $deletedLogs = $db->getAffectedRows();
        $this->sendMessage(sprintf('Deleted %d log record(s) older than 90 days.', $deletedLogs), $io);
        $io->text(sprintf('Deleted %d log record(s) older than 90 days.', $deletedLogs));

        $this->deleteOldScans($db, $io);

        if (!$this->isEventsComponentInstalled($db)) {
            $io->text('com_ra_events is not installed; booking guest cleanup skipped.');

            return 0;
        }

        $bookingGuestsTable = $db->replacePrefix('#__ra_booking_guests');
        $existingTables = array_map('strtolower', $db->getTableList());
        if (!in_array(strtolower($bookingGuestsTable), $existingTables, true)) {
            $io->text('The booking guests table is missing; cleanup skipped.');

            return 0;
        }

        $guestQuery = $db->getQuery(true)
            ->delete($db->quoteName('#__ra_booking_guests'))
            ->where($db->quoteName('expiry_date') . ' <= ' . $db->quote($today));
        $db->setQuery($guestQuery)->execute();
        $deletedGuests = $db->getAffectedRows();
        $this->sendMessage(sprintf('Deleted %d expired booking guest record(s).', $deletedGuests), $io);

        return 0;
    }

    /**
     * RA Develop (only on the central site) keeps a row for every product scan of every site, and a scheduled
     * scan adds them quickly: delete those older than 90 days. ra_product_usage holds what each site has
     * installed and does not depend on these rows. started is stored in UTC, so the cutoff is too
     */
    private function deleteOldScans(DatabaseInterface $db, SymfonyStyle $io): void
    {
        $scansTable = strtolower($db->replacePrefix('#__ra_product_scans'));
        if (!in_array($scansTable, array_map('strtolower', $db->getTableList()), true)) {
            $io->text('RA Develop is not installed; product scan cleanup skipped.');

            return;
        }

        $cutoffSql = Factory::getDate('now')->modify('-90 days')->toSql();
        $scanQuery = $db->getQuery(true)
            ->delete($db->quoteName('#__ra_product_scans'))
            ->where($db->quoteName('started') . ' < ' . $db->quote($cutoffSql));
        $db->setQuery($scanQuery)->execute();
        $this->sendMessage(sprintf('Deleted %d product scan record(s) older than 90 days.', $db->getAffectedRows()), $io);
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

    private function sendMessage(string $message, SymfonyStyle $io){
        $log_target = 'RA Tools';
        $io->text($message);
        $this->toolsHelper->createLog('RA Tools', '20', '20', $message);
    }
}
