<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Ramblers\Plugin\Task\Ra_housekeeping\Extension\Ra_housekeeping;

return new class () implements ServiceProviderInterface {

    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            function () {
                $plugin = new Ra_housekeeping((array) PluginHelper::getPlugin('task', 'ra_housekeeping'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
