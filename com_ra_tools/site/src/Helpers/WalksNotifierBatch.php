<?php

/*
 * 31/12/26 CB Created by ChatGpt to support the cli command
 *             - when that command is retired, this helper should be renamed
 */

namespace Ramblers\Component\Ra_tools\Site\Helpers;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;

final class WalksNotifierBatch {

    /**
     * Process due notifier preferences and report progress through the supplied callback.
     *
     * @return array{sent: int, empty: int, failed: int}
     */
    public function run(bool $dryRun, bool $force, int $userId, callable $report): array {
        if (!ComponentHelper::isEnabled('com_ra_tools')) {
            throw new \RuntimeException('com_ra_tools is not installed or not enabled');
        }

        if (!$this->loadRamblersLibrary()) {
            throw new \RuntimeException('The Ramblers library (libraries/ramblers) is not installed');
        }

        $now = Factory::getDate('now', Factory::getConfig()->get('offset'));
        $today = $now->format('Y-m-d', true);
        $weekday = (int) $now->format('N', true);
        $notifiers = NotifierHelper::getDueNotifiers($today, $weekday, $force, $userId);
        $report('info', sprintf('%s: %d notifier(s) due%s', $today, count($notifiers), $dryRun ? ' (dry run)' : ''));

        $toolsHelper = new ToolsHelper();
        $sent = 0;
        $empty = 0;
        $failed = 0;

        foreach ($notifiers as $prefs) {
            $label = sprintf('%s <%s>', $prefs->preferred_name, $prefs->email);

            try {
                $feed = NotifierHelper::buildFeed($prefs);

                if ($feed === null) {
                    $report('warning', $label . ': postcode ' . $prefs->postcode . ' not found');
                    $failed++;
                    continue;
                }

                $rows = NotifierHelper::getWalkRows($feed);
            } catch (\Throwable $exception) {
                $report('warning', $label . ': unable to read walks: ' . $exception->getMessage());
                $failed++;
                continue;
            }

            if (count($rows) === 0) {
                $report('info', $label . ': no matching walks, no email sent');
                $empty++;
                continue;
            }

            if ($dryRun) {
                $report('info', $label . ': ' . count($rows) . ' walk(s) would be sent');
                continue;
            }

            $subject = 'Walks you may be interested in: ' . count($rows) . ' walk' . (count($rows) === 1 ? '' : 's');
            $result = $toolsHelper->sendEmail(
                    $prefs->email,
                    '',
                    $subject,
                    NotifierHelper::buildEmailBody($prefs, $rows)
            );

            if ($result === false) {
                $report('warning', $label . ': email failed');
                $failed++;
                continue;
            }

            NotifierHelper::markSent((int) $prefs->id);
            $report('info', $label . ': ' . count($rows) . ' walk(s) sent');
            $sent++;
        }

        return ['sent' => $sent, 'empty' => $empty, 'failed' => $failed];
    }

    private function loadRamblersLibrary(): bool {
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
