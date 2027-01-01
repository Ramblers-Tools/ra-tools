<?php
/**
 * 02/02/26 CB add Clusters
 * 04/02/26 CB Add RA Develop section
 * 11/02/26 CB Restructure with grid layout and permission-based blocks - removed duplicates
 * 04/05/26 CB add block for Members
 * 07/06/26 CB show email deliveries
 * 06/07/26 CB add link to Standard Articles
 * 20/07/26 add RA SSO block
 * 20/07/26 add RA Delivery block, move List Email exceptions out of System Tools
 * 17/08/26 CB add RA Setup block
 * 18/08/26 CB add Setup / Reports; sub_systems to Products
 * 19/08/26 CB RA Develop - change reference to ProductUsage
 * 24/08/26 CB RA members: invoke dataload from com_ra_members
 * 02/11/26 CB tools / access permissions: add link to update access permissions
 * 09/11/26 CB escape output when displaying it
 * 05/12/26 CB show Member_roles
 * 07/12/26 CB Events: List of Profiles, if RA MailMan not active (access decided by RA Events)
 * 07/12/26 CB System Tools: link to Walk Notifiers
 * 19/12/26 Claude RA Development: Builds removed (retired in RA Develop 2.0.5); its reports are under Reports
 * 21/12/26 Claude RA Development: Product scans (moved from RA Develop's Reports, as it runs scans rather than reporting)
 */
// No direct access
\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ContentHelper;
use Ramblers\Component\Ra_events\Site\Helpers\EventsHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\JsonHelper;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;

$jsonHelper = new JsonHelper;
$toolsHelper = new ToolsHelper;

$wa = $this->document->getWebAssetManager();
$wa->registerAndUseStyle('ramblers', 'com_ra_tools/ramblers.css');
$wa->registerAndUseStyle('dashboard', 'com_ra_tools/dashboard.css');

$component = ComponentHelper::getComponent('com_ra_tools');
$canDo = ContentHelper::getActions('com_ra_tools');

// Build blocks array - permission checks at construction time
$blocks = [];

// ============= SYSTEM TOOLS BLOCK  =============
$sysToolsItems = [];
if ($toolsHelper->isSuperuser()) { // (SUPERUSER ONLY)
    $sysToolsItems[] = ['label' => 'Standard Articles', 'url' => 'index.php?option=com_ra_tools&view=standardarticles'];
    $sysToolsItems[] = ['label' => 'API sites', 'url' => 'index.php?option=com_ra_tools&view=apisites'];
    $sysToolsItems[] = ['label' => 'Product scan token', 'url' => 'index.php?option=com_ra_tools&view=scantoken'];
    $sysToolsItems[] = ['label' => 'Update Access permissions', 'url' => 'index.php?option=com_ra_tools&view=access_permissions'];
    $sysToolsItems[] = ['label' => 'Access Configuration Wizard', 'url' => 'index.php?option=com_ra_tools&task=system.AccessWizard'];
    if ((ComponentHelper::isEnabled('com_ra_events', true)) 
        || (ComponentHelper::isEnabled('com_ra_mailman', true))) {
        $sysToolsItems[] = ['label' => 'List Users', 'url' => 'index.php?option=com_ra_tools&view=users'];
    }
    if ((ComponentHelper::isEnabled('com_ra_mailman', true))) {
        $sysToolsItems[] = ['label' => 'Process MailMan Renewals', 'url' => 'index.php?option=com_ra_mailman&task=system.checkRenewals'];    
    }
    if (ComponentHelper::isEnabled('com_ra_members', true)) {
        $sysToolsItems[] = [
            'label' => 'Attach shared-email Member profiles',
            'url' => 'index.php?option=com_ra_members&task=system.attachSharedProfile'
        ];
    }
}
$sysToolsItems[] =  ['label' => 'Show your access permissions', 'url' => 'index.php?option=com_ra_tools&task=system.showAccess'];
$sysToolsItems[] = ['label' => 'System Reports', 'url' => 'index.php?option=com_ra_tools&view=reports'];
$sysToolsItems[] = ['label' => 'Walk Notifiers', 'url' => 'index.php?option=com_ra_tools&view=walknotifiers'];

if ($canDo->get('core.admin')) {
    $versions = $toolsHelper->getVersions('com_ra_tools');
    $sysToolsItems[] = ['label' => 'Configure com_ra_tools (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_tools'];
    $sysToolsItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
}

$blocks[] = [
    'title' => 'System Tools',
    'items' => $sysToolsItems
];


// ========== MAIL MANAGER BLOCK ==========
if (ComponentHelper::isEnabled('com_ra_mailman', true)) {
    $mailmanCanDo = ContentHelper::getActions('com_ra_mailman');

    $mailmanItems = [
        ['label' => 'Mailing lists', 'url' => 'index.php?option=com_ra_mailman&view=mail_lsts'],
        ['label' => 'Mailshots', 'url' => 'index.php?option=com_ra_mailman&view=mailshots'],
    ];

    if ($mailmanCanDo->get('core.create')) {
        $mailmanItems[] = ['label' => 'Subscriptions', 'url' => 'index.php?option=com_ra_mailman&view=subscriptions'];
        $mailmanItems[] = ['label' => 'Recipients', 'url' => 'index.php?option=com_ra_mailman&view=recipients'];
        $mailmanItems[] = ['label' => 'MailMan Users', 'url' => 'index.php?option=com_ra_mailman&view=profiles'];
        $mailmanItems[] = ['label' => 'Import list of members', 'url' => 'index.php?option=com_ra_mailman&view=dataload'];
        $mailmanItems[] = ['label' => 'Import Reports', 'url' => 'index.php?option=com_ra_mailman&view=import_reports'];
        $mailmanItems[] = ['label' => 'Mailman Reports', 'url' => 'index.php?option=com_ra_mailman&view=reports'];
    }

    if ($mailmanCanDo->get('core.admin')) {
        $versions = $toolsHelper->getVersions('com_ra_mailman');
        $mailmanItems[] = ['label' => 'Configure com_ra_mailman (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_mailman'];
        $mailmanItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
    }

    $blocks[] = [
        'title' => 'Mail Manager',
        'items' => $mailmanItems
    ];
}
// ========== MEMBERS BLOCK ==========

if (ComponentHelper::isEnabled('com_ra_members', true)) {
    $membersCanDo = ContentHelper::getActions('com_ra_members');
    $membersItems = [
        ['label' => 'Members', 'url' => 'index.php?option=com_ra_members&view=members'],
        ['label' => 'Areas and Groups', 'url' => 'index.php?option=com_ra_members&view=organisations'],
        ['label' => 'Roles', 'url' => 'index.php?option=com_ra_members&view=roles'],
        ['label' => 'Member Roles', 'url' => 'index.php?option=com_ra_members&view=member_roles'],
    ];

    if ($membersCanDo->get('core.create')) {
        $membersItems[] = ['label' => 'Membership Reports', 'url' => 'index.php?option=com_ra_members&view=reports'];
//        $membersItems[] = ['label' => 'Recipients', 'url' => 'index.php?option=com_ra_mailman&view=recipients'];
        $membersItems[] = ['label' => 'Import list of members', 'url' => 'index.php?option=com_ra_members&view=dataload'];
        $membersItems[] = ['label' => 'Import Reports', 'url' => 'index.php?option=com_ra_mailman&view=import_reports'];
    }

    if ($membersCanDo->get('core.admin')) {
        $versions = $toolsHelper->getVersions('com_ra_members');
        $membersItems[] = ['label' => 'Configure com_ra_members (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_members'];
        $membersItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
    }

    $blocks[] = [
        'title' => 'Members',
        'items' => $membersItems
    ];
}

// ========== EVENTS BLOCK ==========
if (ComponentHelper::isEnabled('com_ra_events', true)) {
    $versions = $toolsHelper->getVersions('com_ra_events');

    // For newer versions, use EventsHelper
    if (version_compare($versions->component, '2.1.1', 'ge')) {
        $eventsCanDo = ContentHelper::getActions('com_ra_events');

        $eventsItems = [
            ['label' => 'List of Events', 'url' => 'index.php?option=com_ra_events&view=events'],
        ];

        if ($eventsCanDo->get('core.create')) {
            $eventsItems[] = ['label' => 'List of Bookings', 'url' => 'index.php?option=com_ra_events&view=bookings'];
            $eventsItems[] = ['label' => 'Reports', 'url' => 'index.php?option=com_ra_events&view=reports'];
            $eventsItems[] = ['label' => 'Import list of bookings', 'url' => 'index.php?option=com_ra_events&view=dataload'];
            $eventsItems[] = ['label' => 'API Sites', 'url' => 'index.php?option=com_ra_tools&view=apisites'];
        }

        // Profiles are maintained here only if RA MailMan is not active, and only by
        // Super Users and members of the com_ra_members user group (decided by RA Events)
        $profileAccess = '\\Ramblers\\Component\\Ra_events\\Administrator\\Helper\\ProfileAccessHelper';
        if (class_exists($profileAccess) && $profileAccess::showProfilesLink()) {
            $eventsItems[] = ['label' => 'List of Profiles', 'url' => 'index.php?option=com_ra_events&view=profiles'];
        }

        if ($toolsHelper->isSuperuser()) {
            $eventsItems[] = ['label' => 'Event Types', 'url' => 'index.php?option=com_ra_events&view=eventtypes'];
        }

        if ($eventsCanDo->get('core.admin')) {
            $versions = $toolsHelper->getVersions('com_ra_events');
            $eventsItems[] = ['label' => 'Configure com_ra_events (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_events'];
            $eventsItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
        }

        $blocks[] = [
            'title' => 'Events & Bookings',
            'items' => $eventsItems
        ];
    } else {
        // Fallback for older versions
        $eventsCanDo = ContentHelper::getActions('com_ra_events');

        $eventsItems = [
            ['label' => 'List of Events', 'url' => 'index.php?option=com_ra_events&view=events'],
        ];

        if ($eventsCanDo->get('core.create')) {
            $eventsItems[] = ['label' => 'List of Bookings', 'url' => 'index.php?option=com_ra_events&view=bookings'];
            $eventsItems[] = ['label' => 'Event Reports', 'url' => 'index.php?option=com_ra_events&view=reports'];
            $eventsItems[] = ['label' => 'Import list of bookings', 'url' => 'index.php?option=com_ra_events&view=dataload'];
            $eventsItems[] = ['label' => 'API Sites', 'url' => 'index.php?option=com_ra_tools&view=apisites'];
        }

        if ($toolsHelper->isSuperuser()) {
            $eventsItems[] = ['label' => 'Event Types', 'url' => 'index.php?option=com_ra_events&view=eventtypes'];
        }

        if ($eventsCanDo->get('core.admin')) {
            $versions = $toolsHelper->getVersions('com_ra_events');
            $eventsItems[] = ['label' => 'Configure com_ra_events (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_events'];
            $eventsItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
        }

        $blocks[] = [
            'title' => 'Events',
            'items' => $eventsItems
        ];
    }
}
// ========== RA Treasurers BLOCK ==========
if (ComponentHelper::isEnabled('com_ra_treasurer', true)) {
    $setupCanDo = ContentHelper::getActions('com_ra_treasurer');

    $setupItems = [
        ['label' => 'Payments', 'url' => 'index.php?option=com_ra_treasurer&view=payments'],
        ['label' => 'Reports', 'url' => 'index.php?option=com_ra_treasurer&view=reports'],
    ];

    if ($setupCanDo->get('core.admin')) {
        $versions = $toolsHelper->getVersions('com_ra_treasurer');
        $setupItems[] = ['label' => 'Configure com_ra_treasurer (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_treasurer'];
        $setupItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
    }

    $blocks[] = [
        'title' => 'RA Treasurer',
        'items' => $setupItems
    ];
}
// ========== RA SSO BLOCK ==========
if (ComponentHelper::isEnabled('com_ra_sso', true)) {
    $ssoItems = [
        ['label' => 'SSO Account Setup', 'url' => 'index.php?option=com_ra_sso'],
    ];

    $blocks[] = [
        'title' => 'RA SSO',
        'items' => $ssoItems
    ];
}
// ========== RA DELIVERY BLOCK ==========
if (ComponentHelper::isEnabled('com_ra_delivery', true)) {
    $deliveryCanDo = ContentHelper::getActions('com_ra_delivery');

    $deliveryItems = [
        ['label' => 'List Email exceptions', 'url' => 'index.php?option=com_ra_delivery'],
    ];

    if ($deliveryCanDo->get('core.admin')) {
        $versions = $toolsHelper->getVersions('com_ra_delivery');
        $deliveryItems[] = ['label' => 'Configure com_ra_delivery (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_delivery'];
        $deliveryItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
    }

    $blocks[] = [
        'title' => 'RA Delivery',
        'items' => $deliveryItems
    ];
}
// ========== RA Setup BLOCK ==========
if (ComponentHelper::isEnabled('com_ra_setup', true)) {
    $setupCanDo = ContentHelper::getActions('com_ra_setup');

    $setupItems = [
        ['label' => 'Wizard', 'url' => 'index.php?option=com_ra_setup&view=wizard'],
        ['label' => 'Reports', 'url' => 'index.php?option=com_ra_setup&view=reports'],
    ];

    if ($setupCanDo->get('core.admin')) {
        $versions = $toolsHelper->getVersions('com_ra_setup');
        $setupItems[] = ['label' => 'Configure com_ra_setup (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_setup'];
        $setupItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
    }

    $blocks[] = [
        'title' => 'RA Setup',
        'items' => $setupItems
    ];
}
// ========== ORGANISATION BLOCK ==========
$orgItems = [
    ['label' => 'List of Clusters', 'url' => 'index.php?option=com_ra_tools&view=clusters'],
    ['label' => 'List of Areas', 'url' => 'index.php?option=com_ra_tools&view=area_list'],
    ['label' => 'List of Groups', 'url' => 'index.php?option=com_ra_tools&view=group_list'],
];

if ($toolsHelper->isSuperuser()) {
    $target = $jsonHelper->setUrl('organisation', '');
    $orgItems[] = ['label' => 'Show Organisation feed', 'url' => $target, 'target' => '_blank'];
    $orgItems[] = ['label' => 'Refresh details of Areas', 'url' => 'index.php?option=com_ra_tools&task=area_list.refreshAreas'];
    $orgItems[] = ['label' => 'Refresh details of Groups', 'url' => 'index.php?option=com_ra_tools&task=group_list.refreshGroups'];
}

$blocks[] = [
    'title' => 'Organisation',
    'items' => $orgItems
];
// ========== RA DEVELOPMENT BLOCK ==========
if (ComponentHelper::isEnabled('com_ra_develop', true)) {
    $developCanDo = ContentHelper::getActions('com_ra_develop');

    $developItems = [
        ['label' => 'Products', 'url' => 'index.php?option=com_ra_develop&view=products'],
        ['label' => 'Extension Types', 'url' => 'index.php?option=com_ra_develop&view=extension_types'],
        ['label' => 'Extensions', 'url' => 'index.php?option=com_ra_develop&view=extensions'],
        ['label' => 'Product scans', 'url' => 'index.php?option=com_ra_develop&view=scans'],
        ['label' => 'Reports', 'url' => 'index.php?option=com_ra_develop&view=reports'],
    ];

    if ($developCanDo->get('core.admin')) {
        $versions = $toolsHelper->getVersions('com_ra_develop');
        $developItems[] = ['label' => 'Configure com_ra_develop (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_develop'];
        $developItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
    }

    $blocks[] = [
        'title' => 'RA Development',
        'items' => $developItems
    ];
}


// ========== SELF GUIDED WALKS BLOCK ==========
if (ComponentHelper::isEnabled('com_ra_sg', true)) {
    $sgCanDo = ContentHelper::getActions('com_ra_sg');

    $sgItems = [
        ['label' => 'Self Guided walks', 'url' => 'index.php?option=com_ra_tools&view=sg_list'],
        ['label' => 'Categories', 'url' => 'index.php?option=com_categories&extension=com_ra_tools'],
    ];

    if ($sgCanDo->get('core.admin')) {
        $versions = $toolsHelper->getVersions('com_ra_sg');
        $sgItems[] = ['label' => 'Configure com_ra_sg (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_sg'];
        $sgItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
    }

    $blocks[] = [
        'title' => 'Self Guided Walks',
        'items' => $sgItems
    ];
}
// ========== WALKS BLOCK ==========
if (ComponentHelper::isEnabled('com_ra_walks', true)) {
    $walksCanDo = ContentHelper::getActions('com_ra_walks');

    $walksItems = [
        ['label' => 'List of Walks', 'url' => 'index.php?option=com_ra_walks&view=walks'],
        ['label' => 'Walk Reports', 'url' => 'index.php?option=com_ra_walks&view=reports'],
    ];

    // Check if walks refresh is available
    if (ComponentHelper::isEnabled('com_ra_wf', true)) {
        if (ContentHelper::getActions('com_ra_wf')->get('core.create')) {
            $walksItems[] = ['label' => 'Refresh details of Walks', 'url' => 'index.php?option=com_ra_wf&task=walks.refresh'];
        }
    } else {
        if ($walksCanDo->get('core.create')) {
            $walksItems[] = ['label' => 'Refresh details of Walks', 'url' => 'index.php?option=com_ra_walks&task=walks.refresh'];
        }
    }

    if ($walksCanDo->get('core.admin')) {
        $versions = $toolsHelper->getVersions('com_ra_walks');
        $walksItems[] = ['label' => 'Configure com_ra_walks (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_walks'];
        $walksItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
    }

    $blocks[] = [
        'title' => 'Walks',
        'items' => $walksItems
    ];
}
// ========== WALKS FOLLOW BLOCK ==========
if (ComponentHelper::isEnabled('com_ra_wf', true)) {
    $wfCanDo = ContentHelper::getActions('com_ra_wf');

    $wfItems = [
        ['label' => 'List of Walks to Follow', 'url' => 'index.php?option=com_ra_wf&view=walks'],
        ['label' => 'Walks Follow profiles', 'url' => 'index.php?option=com_ra_wf&view=profiles'],
        ['label' => 'Walks Follow Reports', 'url' => 'index.php?option=com_ra_wf&view=reports'],
    ];

    if ($wfCanDo->get('core.admin')) {
        $versions = $toolsHelper->getVersions('com_ra_wf');
        $wfItems[] = ['label' => 'Configure com_ra_wf (v' . $versions->component . ')', 'url' => 'index.php?option=com_config&view=component&component=com_ra_wf'];
        $wfItems[] = ['label' => 'DB version: ' . $versions->db_version, 'url' => '#', 'disabled' => true];
    }

    $blocks[] = [
        'title' => 'Walks Follow',
        'items' => $wfItems
    ];
}

?>

<!-- Grid-based Dashboard Layout -->
<div class="dashboard-grid">
    <?php foreach ($blocks as $block): ?>
        <div class="dashboard-block">
            <div class="block-header">
                <h3><?php echo $this->escape($block['title']); ?></h3>
            </div>
            <div class="block-content">
                <ul>
                    <?php foreach ($block['items'] as $item): ?>
                        <li>
                            <?php if (isset($item['disabled']) && $item['disabled']): ?>
                                <span class="item-text"><?php echo $this->escape($item['label']); ?></span>
                            <?php else: ?>
                                <a href="<?php echo $this->escape($item['url']); ?>" target="<?php echo $this->escape($item['target'] ?? '_self'); ?>">
                                    <?php echo $this->escape($item['label']); ?>
                                </a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endforeach; ?>
</div>

