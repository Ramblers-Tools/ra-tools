<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Ramblers\Plugin\Task\Ra_tools\Extension\Ra_tools;

return new class () implements ServiceProviderInterface {

    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            function () {
                $plugin = new Ra_tools((array) PluginHelper::getPlugin('task', 'ra_tools'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
