<?php

namespace Ramblers\Plugin\Console\Ra_housekeeping\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Ramblers\Plugin\Console\Ra_housekeeping\Command\HousekeepingCommand;
use Ramblers\Plugin\Console\Ra_housekeeping\Command\ScanuserCommand;
use Ramblers\Plugin\Console\Ra_housekeeping\Command\WalksnotifyCommand;

final class Ra_housekeeping extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            \Joomla\Application\ApplicationEvents::BEFORE_EXECUTE => 'registerCommands',
        ];
    }

    public function registerCommands(): void
    {
        $this->getApplication()->addCommand(new HousekeepingCommand());
        $this->getApplication()->addCommand(new WalksnotifyCommand());
        $this->getApplication()->addCommand(new ScanuserCommand());
    }
}
