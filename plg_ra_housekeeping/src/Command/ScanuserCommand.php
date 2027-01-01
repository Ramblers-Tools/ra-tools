<?php

/*
 * ScanuserCommand.php
 *
 * Sets up the API user that ramblers.tools uses for the product scan (product-scan-plan.md, section 3.3).
 * New installations of RA Tools get it automatically; on an existing site run once:
 *   php cli/joomla.php ra_tools:scanuser
 * Running it again is safe: it only sets up what is missing. --renew issues a new token.
 * The token is then copied to the master from RA Tools > Product scan token (or printed with --show-token).
 *
 * 16/12/26 CB Created
 * 17/12/26 CB clearer instruction for where the token goes, naming the site's group code
 */

namespace Ramblers\Plugin\Console\Ra_housekeeping\Command;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\Console\Command\AbstractCommand;
use Ramblers\Component\Ra_tools\Administrator\Helpers\ScanUserHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

final class ScanuserCommand extends AbstractCommand
{
    protected static $defaultName = 'ra_tools:scanuser';

    protected function configure(): void
    {
        $this->setDescription('Set up the API user that ramblers.tools uses for the product scan.');
        $this->setHelp(
            "<info>%command.name%</info> creates the user group \"" . ScanUserHelper::GROUP_TITLE . "\" and the user \""
            . ScanUserHelper::NAME . "\" with an API token, if they are missing.\n"
            . "Usage: <info>php %command.full_name%</info> [--renew] [--show-token]\n\n"
            . "  --renew       issue a new token; the old one stops working, so update ramblers.tools too\n"
            . "  --show-token  print the token (otherwise copy it from RA Tools > Product scan token)\n"
        );
        $this->addOption('renew', null, InputOption::VALUE_NONE, 'Issue a new token');
        $this->addOption('show-token', null, InputOption::VALUE_NONE, 'Print the token');
    }

    protected function doExecute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!ComponentHelper::isEnabled('com_ra_tools')) {
            $io->error('com_ra_tools is not installed or not enabled');
            return 1;
        }
        if (!class_exists(ScanUserHelper::class)) {
            $io->error('RA Tools is too old for the product scan: update it to 4.6.3 or later');
            return 1;
        }

        $helper = new ScanUserHelper();
        try {
            $userId = $helper->ensure((bool) $input->getOption('renew'));
        } catch (\Throwable $e) {
            $io->error($e->getMessage());
            return 1;
        }

        $messages = $helper->getMessages();
        $warnings = $helper->pluginWarnings();
        $done = array_diff($messages, $warnings);
        if (count($done) === 0) {
            $io->text('Already set up: nothing to change');
        }
        foreach ($done as $message) {
            $io->text($message);
        }
        foreach ($warnings as $warning) {
            $io->warning($warning);
        }

        $io->text('Scan user "' . ScanUserHelper::NAME . '" is user id ' . $userId);
        $code = strtoupper(trim((string) ComponentHelper::getParams('com_ra_tools')->get('default_group', '')));
        $io->text('This site reports itself as ' . ($code !== '' ? $code : '(no Default Group code set)')
                . ': check that is right in the RA Tools options');

        if ($input->getOption('show-token')) {
            $token = $helper->token();
            if ($token === '') {
                $io->error('No token could be worked out (is the site secret set in configuration.php?)');
                return 1;
            }
            $io->text('Token: ' . $token);
        } else {
            $io->text('Copy the token from RA Tools > Product scan token; on ramblers.tools/administrator, paste this into the API Sites record for '
                    . ($code !== '' ? $code : 'this site'));
        }

        return count($warnings) > 0 ? 2 : 0;
    }
}
