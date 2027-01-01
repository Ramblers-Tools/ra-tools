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

use Joomla\Console\Command\AbstractCommand;
use Ramblers\Component\Ra_tools\Site\Helpers\WalksNotifierBatch;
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

        try {
            $summary = (new WalksNotifierBatch())->run(
                $dryRun,
                $force,
                $userId,
                function (string $level, string $message) use ($io): void {
                    if ($level === 'warning') {
                        $io->warning($message);
                    } else {
                        $io->text($message);
                    }
                }
            );
        } catch (\Throwable $exception) {
            $io->error($exception->getMessage());
            return 1;
        }

        $io->success(sprintf(
            'Sent %d, no walks %d, failed %d',
            $summary['sent'],
            $summary['empty'],
            $summary['failed']
        ));

        return $summary['failed'] > 0 ? 1 : 0;
    }
}
