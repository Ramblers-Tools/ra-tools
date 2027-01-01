<?php

// Checks ScanUserHelper against a development Joomla site's database. Everything runs inside a transaction
// that is always rolled back, so the site is left as it was.
// Run with: php tests/ScanUserHelperSiteTest.php [/path/to/joomla]   (default /html)

const _JEXEC = 1;
define('JPATH_BASE', rtrim($argv[1] ?? '/html', '/'));
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\ConsoleApplication::class);
Factory::$application = $app;
require dirname(__DIR__) . '/com_ra_tools/administrator/src/Helpers/ScanUserHelper.php';
use Ramblers\Component\Ra_tools\Administrator\Helpers\ScanUserHelper;

$db = $container->get(DatabaseInterface::class);
function ok($c, $w) { echo ($c ? 'ok  ' : 'FAIL ') . $w . "\n"; if (!$c) $GLOBALS['fail'] = true; }

$db->transactionStart();
try {
    $before = (new ScanUserHelper($db))->userId();
    ok($before === 0, 'no scan user before');
    $h = new ScanUserHelper($db);
    $id = $h->ensure();
    echo "  messages: " . implode(' | ', $h->getMessages()) . "\n";
    ok($id > 0, 'user created');
    $groups = $db->setQuery("SELECT g.title FROM #__user_usergroup_map m JOIN #__usergroups g ON g.id=m.group_id WHERE m.user_id=$id")->loadColumn();
    ok($groups === ['RA API scan'], 'only in RA API scan');
    $gid = (int) $db->setQuery("SELECT id FROM #__usergroups WHERE title='RA API scan'")->loadResult();
    $grp = $db->setQuery("SELECT parent_id,lft,rgt FROM #__usergroups WHERE id=$gid")->loadObject();
    ok((int) $grp->parent_id === 1 && $grp->rgt == $grp->lft + 1, 'group under Public with a valid nested set position');
    $root = json_decode($db->setQuery("SELECT rules FROM #__assets WHERE name='root.1'")->loadResult(), true);
    ok(($root['core.login.api'][$gid] ?? 0) == 1, 'core.login.api given at root');
    $comp = json_decode($db->setQuery("SELECT rules FROM #__assets WHERE name='com_ra_tools'")->loadResult(), true);
    ok(($comp['ra_tools.inventory'][$gid] ?? 0) == 1, 'ra_tools.inventory given on com_ra_tools');
    ok(($comp['core.api'][$gid] ?? 0) == 1, 'core.api given on com_ra_tools (Joomla 5.4.11 checks it for token routes)');
    ok(!isset($root['core.api'][$gid]), 'core.api not given site-wide');
    $params = json_decode($db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='user' AND element='token'")->loadResult(), true);
    ok(in_array((string) $gid, array_map('strval', (array) ($params['allowedUserGroups'] ?? [])), true), 'group allowed tokens by plg_user_token');

    // Permissions as Joomla works them out
    \Joomla\CMS\Access\Access::clearStatics();
    $user = new \Joomla\CMS\User\User($id);
    ok($user->authorise('core.login.api'), 'user may log in to the API');
    ok(!$user->authorise('core.login.site'), 'user may not log in to the site');
    ok(!$user->authorise('core.login.admin'), 'user may not log in to the administrator');
    ok($user->authorise('ra_tools.inventory', 'com_ra_tools'), 'user has ra_tools.inventory');
    ok($user->authorise('core.api', 'com_ra_tools'), 'user may use the RA Tools API');
    ok(!$user->authorise('core.api', 'com_users') && !$user->authorise('core.api', 'com_content'), 'user may not use the users or content APIs');
    ok(!$user->authorise('core.manage', 'com_ra_tools'), 'user cannot manage RA Tools');

    // Token, checked the way plg_api-authentication_token checks it
    $token = $h->token();
    [$algo, $uid, $hmac] = explode(':', base64_decode($token));
    $seed = $db->setQuery("SELECT profile_value FROM #__user_profiles WHERE user_id=$id AND profile_key='joomlatoken.token'")->loadResult();
    $enabled = $db->setQuery("SELECT profile_value FROM #__user_profiles WHERE user_id=$id AND profile_key='joomlatoken.enabled'")->loadResult();
    ok($algo === 'sha256' && (int) $uid === $id && hash_equals(hash_hmac('sha256', base64_decode($seed), $app->get('secret')), $hmac), 'token verifies as the API plugin checks it');
    ok($enabled === '1', 'token enabled');

    // Again: nothing to do, same token
    $h2 = new ScanUserHelper($db);
    ok($h2->ensure() === $id && array_diff($h2->getMessages(), $h2->pluginWarnings()) === [], 'running again changes nothing');
    ok($h2->token() === $token, 'token unchanged');
    $h3 = new ScanUserHelper($db);
    $h3->ensure(true);
    ok($h3->token() !== $token && $h3->token() !== '', 'renew gives a new token');
    echo "  warnings: " . implode(' | ', $h->pluginWarnings()) . "\n";
} finally {
    $db->transactionRollback();
}
ok((new ScanUserHelper($db))->userId() === 0, 'rolled back: no scan user left');
exit(!empty($fail) ? 1 : 0);
