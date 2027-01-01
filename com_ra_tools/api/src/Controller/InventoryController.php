<?php

/**
 * The extension inventory for the product scan: GET /api/index.php/v1/ra_tools/inventory
 *
 * Called by ramblers.tools (RA Develop, ra_develop:productscan) with the Joomla API token of this
 * site's scan user, and the list of extensions it wants to know about in filter[extensions].
 * Replies with the version and enabled flag of each one that is installed, and this site's identity.
 * Read only; no personal data. See product-scan-plan.md, sections 3.2 and 5.
 *
 * The route is not public, so Joomla has already refused a request without a valid token (401).
 * The user must also have the RA Tools permission "Report installed extensions" (ra_tools.inventory),
 * which super users always have.
 *
 * 16/12/26 CB Created
 * 20/12/26 Claude meta includes app_users, the number of members using the Ramblers Tools app (a count only);
 *          filter[discover]=ra adds every Ramblers extension installed, marked discovered (product-scan-plan.md, 3.8.3)
 * 01/01/27 Claude filter[tasks]=ra_tools,ra_delivery adds meta.tasks, the scheduled tasks with those routine prefixes,
 *          and meta.lazy_scheduler (product-scan-plan.md, 3.8.5)
 * 01/01/27 Claude meta.sso: how far RA SSO is set up, as yes or no answers only
 */

namespace Ramblers\Component\Ra_tools\Api\Controller;

defined('_JEXEC') or die;

use InvalidArgumentException;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Ramblers\Component\Ra_tools\Site\Helpers\InventoryHelper;

class InventoryController extends BaseController {

    /** The ACL action the scan user's group is given (administrator/access.xml). */
    public const ACTION = 'ra_tools.inventory';

    public function report() {
        $user = $this->app->getIdentity();
        if (!$user || $user->guest) {
            $this->send(401, InventoryHelper::error(401, 'Authentication required'));
        }
        if (!$user->authorise(self::ACTION, 'com_ra_tools')) {
            $this->send(403, InventoryHelper::error(403, 'Not permitted to report installed extensions'));
        }

        $filter = $this->input->get('filter', [], 'array');
        try {
            $wanted = InventoryHelper::parseFilter((string) ($filter['extensions'] ?? ''));
        } catch (InvalidArgumentException $e) {
            $this->send(400, InventoryHelper::error(400, $e->getMessage()));
        }
        $discover = strtolower(trim((string) ($filter['discover'] ?? '')));
        if ($discover !== '' && $discover !== InventoryHelper::DISCOVER_RA) {
            $this->send(400, InventoryHelper::error(400, 'filter[discover] may only be ' . InventoryHelper::DISCOVER_RA));
        }
        $taskPrefixes = null;
        if (trim((string) ($filter['tasks'] ?? '')) !== '') {
            try {
                $taskPrefixes = InventoryHelper::parseTaskPrefixes((string) $filter['tasks']);
            } catch (InvalidArgumentException $e) {
                $this->send(400, InventoryHelper::error(400, $e->getMessage()));
            }
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        try {
            $found = InventoryHelper::lookup($db, $wanted);
            $discovered = $discover !== '' ? InventoryHelper::discover($db, $found) : null;
            $raTools = InventoryHelper::installedVersion($db, 'package', 'pkg_ra_tools');
            if ($raTools === '') {
                $raTools = InventoryHelper::installedVersion($db, 'component', 'com_ra_tools');
            }
        } catch (\Throwable $e) {
            // Never pass on the database message
            $this->send(500, InventoryHelper::error(500, 'Unable to read the installed extensions'));
        }

        $params = ComponentHelper::getParams('com_ra_tools');
        $website = rtrim(trim((string) $params->get('website', '')), '/');
        $meta = [
            'organisation_code' => strtoupper(trim((string) $params->get('default_group', ''))),
            'website' => $website !== '' ? $website : rtrim(Uri::root(), '/'),
            'joomla_version' => JVERSION,
            'php_version' => PHP_VERSION,
            'ra_tools_version' => $raTools,
            'app_users' => InventoryHelper::appUsers($db),
            'sso' => InventoryHelper::readSso($db),
            'requested' => count($wanted),
            'generated' => gmdate('Y-m-d\TH:i:sP'),
        ];

        if ($discovered !== null) {
            $meta['discovered'] = count($discovered['found']);
            $meta['discover_truncated'] = $discovered['truncated'];
            $found += $discovered['found'];
        }

        if ($taskPrefixes !== null) {
            // null if the tasks can't be read; the master then reports them as unknown, not missing
            $tasks = InventoryHelper::readTasks($db, $taskPrefixes);
            $meta['tasks'] = $tasks['tasks'] ?? null;
            $meta['tasks_truncated'] = $tasks['truncated'] ?? false;
            $meta['lazy_scheduler'] = (bool) ComponentHelper::getParams('com_scheduler')->get('lazy_scheduler.enabled', 1);
        }

        $this->send(200, InventoryHelper::document($found, $meta));
    }

    private function send(int $status, array $body) {
        $this->app->setHeader('Status', (string) $status, true);
        $this->app->setHeader('Content-Type', 'application/vnd.api+json; charset=utf-8', true);
        $this->app->setHeader('Cache-Control', 'no-store', true);
        $this->app->sendHeaders();
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->app->close();
    }
}
