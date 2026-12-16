<?php
/**
 * @version    3.5.5
 * @package    com_ra_tools
 * @author     Charlie Bigley <charlie@bigley.me.uk>
 * @copyright  2026 Charlie Bigley
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Ramblers\Plugin\WebServices\Ra_tools\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Event\Application\BeforeApiRouteEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Router\Route;
use Joomla\Event\SubscriberInterface;

/**
 * Web Services adapter for ra_tools Clusters.
 *
 * @since  1.0.0
 */
class Ra_tools extends CMSPlugin implements SubscriberInterface
{
    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return  array
     *
     * @since   1.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onBeforeApiRoute' => 'onBeforeApiRoute',
        ];
    }

    /**
     * Registers com_ra_tools's API routes in the application
     *
     * @param   BeforeApiRouteEvent  $event  The event object
     *
     * @return  void
     *
     * @since   1.0.0
     */
    public function onBeforeApiRoute(BeforeApiRouteEvent $event): void
    {
        $router = $event->getRouter();

        // The walks feed for the Ramblers Tools app. Public: it only shows public walks.
        $router->addRoute(new Route(
            ['GET'],
            'v1/ra_tools/walks',
            'walks.feed',
            [],
            [
                'component' => 'com_ra_tools',
                'public' => true,
                'format' => ['application/json', 'application/vnd.api+json'],
            ]
        ));

        // The extension inventory for the product scan run from ramblers.tools. Not public: it needs the
        // API token of a user with the RA Tools permission "Report installed extensions".
        $router->addRoute(new Route(
            ['GET'],
            'v1/ra_tools/inventory',
            'inventory.report',
            [],
            [
                'component' => 'com_ra_tools',
                'format' => ['application/json', 'application/vnd.api+json'],
            ]
        ));

        // Create CRUD routes for clusters
        $router->createCRUDRoutes(
            'v1/ra_tools/clusters',
            'clusters',
            ['component' => 'com_ra_tools']
        );
    }
}
