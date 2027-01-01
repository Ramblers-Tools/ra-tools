<?php

namespace Ramblers\Plugin\Task\Ra_tools\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Event\SubscriberInterface;
use Ramblers\Component\Ra_tools\Site\Helpers\WalksNotifierBatch;

final class Ra_tools extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;

    private const TASKS_MAP = [
        'ra_tools.walksnotify' => [
            'langConstPrefix' => 'PLG_TASK_RA_TOOLS_WALKSNOTIFY',
            'method' => 'walksNotify',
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

    private function walksNotify(ExecuteTaskEvent $event): int
    {
        try {
            $summary = (new WalksNotifierBatch())->run(
                false,
                false,
                0,
                function (string $level, string $message): void {
                    $this->logTask($message, $level);
                }
            );
        } catch (\Throwable $exception) {
            $this->logTask('Walks notifier failed: ' . $exception->getMessage(), 'error');

            return Status::KNOCKOUT;
        }

        $this->logTask(sprintf(
            'Walks notifier complete: sent %d, no walks %d, failed %d',
            $summary['sent'],
            $summary['empty'],
            $summary['failed']
        ), $summary['failed'] > 0 ? 'warning' : 'info');

        return $summary['failed'] > 0 ? Status::KNOCKOUT : Status::OK;
    }
}
