<?php

/*
 * WalksnotifyCommand.php
 *
 * Emails each member whose Walks notifier preferences (#__ra_walk_notifiers) are due today
 * with the walks that match them. Intended to be run nightly, e.g.
 *   php cli/joomla.php ra_tools:walksnotify
 * A member is due when notifications are switched on, their account is not blocked,
 * today is their chosen day (run_day) and nothing has been sent to them today.
 * 07/12/26 CB Created (in plg_cli_ra_houskeeping)
 * 15/12/26 CB renamed ra_tools:walksnotify (was ra-tools.walksnotify); plugin renamed plg_ra_housekeeping
 */

namespace Ramblers\Plugin\Console\Ra_housekeeping\Command;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Console\Command\AbstractCommand;
use Ramblers\Component\Ra_tools\Site\Helpers\NotifierHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

final class WalksnotifyCommand extends AbstractCommand
{
    protected static $defaultName = 'ra_tools:walksnotify';

    protected function configure(): void
    {
        $this->setDescription('Email members the walks matching their Walks notifier preferences.');
        $this->setHelp(
            "<info>%command.name%</info> sends the walks notifier emails that are due today.\n"
            . "Usage: <info>php %command.full_name%</info> [--dry-run] [--force] [--user=ID]\n\n"
            . "  --dry-run  list who would be emailed, and how many walks, without sending anything\n"
            . "  --force    ignore the chosen day and whether an email has already been sent today\n"
            . "  --user=ID  process only the Joomla user with this id\n"
        );
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Do not send emails or update the table');
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Ignore run day and last sent date');
        $this->addOption('user', null, InputOption::VALUE_REQUIRED, 'Only process this user id', 0);
    }

    protected function doExecute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $force = (bool) $input->getOption('force');
        $userId = (int) $input->getOption('user');

        if (!ComponentHelper::isEnabled('com_ra_tools')) {
            $io->error('com_ra_tools is not installed or not enabled');
            return 1;
        }
        if (!$this->loadRamblersLibrary()) {
            $io->error('The Ramblers library (libraries/ramblers) is not installed');
            return 1;
        }

        $now = Factory::getDate('now', Factory::getConfig()->get('offset'));
        $today = $now->format('Y-m-d', true);
        $weekday = (int) $now->format('N', true);
        $notifiers = NotifierHelper::getDueNotifiers($today, $weekday, $force, $userId);
        $io->text(sprintf('%s: %d notifier(s) due%s', $today, count($notifiers), $dryRun ? ' (dry run)' : ''));

        $toolsHelper = new ToolsHelper();
        $sent = 0;
        $empty = 0;
        $failed = 0;
        foreach ($notifiers as $prefs) {
            $label = sprintf('%s <%s>', $prefs->preferred_name, $prefs->email);
            try {
                $feed = NotifierHelper::buildFeed($prefs);
                if ($feed === null) {
                    $io->warning($label . ': postcode ' . $prefs->postcode . ' not found');
                    $failed++;
                    continue;
                }
                $rows = NotifierHelper::getWalkRows($feed);
            } catch (\Throwable $e) {
                $io->warning($label . ': unable to read walks: ' . $e->getMessage());
                $failed++;
                continue;
            }

            if (count($rows) === 0) {
                // Nothing worth sending; try again on their next chosen day
                $io->text($label . ': no matching walks, no email sent');
                $empty++;
                continue;
            }
            if ($dryRun) {
                $io->text($label . ': ' . count($rows) . ' walk(s) would be sent');
                continue;
            }

            $subject = 'Walks you may be interested in: ' . count($rows) . ' walk' . (count($rows) === 1 ? '' : 's');
            $result = $toolsHelper->sendEmail($prefs->email, '', $subject, NotifierHelper::buildEmailBody($prefs, $rows));
            if ($result === false) {
                $io->warning($label . ': email failed');
                $failed++;
            } else {
                NotifierHelper::markSent((int) $prefs->id);
                $io->text($label . ': ' . count($rows) . ' walk(s) sent');
                $sent++;
            }
        }

        $io->success(sprintf('Sent %d, no walks %d, failed %d', $sent, $empty, $failed));

        return $failed > 0 ? 1 : 0;
    }

    /**
     * The console application does not run system plugins, so register the Ramblers library
     * (normally done by plg_system_ramblers) and the legacy class names (JFactory, JFile, JURI ...)
     * it still uses (normally done by the Behaviour - Backward Compatibility plugin)
     */
    private function loadRamblersLibrary(): bool
    {
        if (!class_exists('JFactory')) {
            $classmap = JPATH_ROOT . '/plugins/behaviour/compat/src/classmap/classmap.php';
            if (is_file($classmap)) {
                require_once $classmap;
            }
        }
        if (!class_exists('RJsonwalksFeed')) {
            if (!is_dir(JPATH_LIBRARIES . '/ramblers')) {
                return false;
            }
            \JLoader::registerPrefix('R', JPATH_LIBRARIES . '/ramblers');
        }

        return class_exists('RJsonwalksFeed');
    }
}
