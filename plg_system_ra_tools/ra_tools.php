<?php
defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Ramblers\Component\Ra_tools\Site\Helpers\AppSignIn;
use Ramblers\Component\Ra_tools\Site\Helpers\AppSignInStore;

/**
 * Removes component-owned records after Joomla removes a user, and keeps a website session started
 * from the Ramblers Tools app (com_ra_tools app.weblogin) out of Joomla's account pages.
 *
 * 17/12/26 RH 1.1.0 App login guard: a session started from the app's one-time link can book and see
 *             pages, but not change the member's profile, email, password or two-factor login. A
 *             normal login with the password lifts it. com_ra_tools only gives the app links while
 *             this plugin is enabled.
 * 17/12/26 RH 1.2.0 (RA Tools 4.7.2) Such a session ends when the app sign-in it came from is removed
 *             (or stops working, or the member is blocked); and it can't use the administrator, if
 *             the site shares sessions between the site and the administrator.
 */
class PlgSystemRaTools extends CMSPlugin
{
    /** The session flag com_ra_tools sets (AppSignIn::WEBLOGIN_SESSION_KEY). */
    private const APP_LOGIN = 'ra_tools.app_weblogin';

    /**
     * Keeps an app-started session out of the account pages and the administrator, and ends it
     * once the app sign-in it came from has been removed.
     */
    public function onAfterRoute(): void
    {
        $app = Factory::getApplication();
        $admin = $app->isClient('administrator');
        if (!$admin && !$app->isClient('site')) {
            return;
        }
        $session = $app->getSession();
        $mark = $session->get(self::APP_LOGIN);
        if (!$mark) {
            return;
        }
        $user = $app->getIdentity();
        if (!$user || $user->guest) {
            $session->remove(self::APP_LOGIN);
            return;
        }
        // Since 4.7.2 the mark is the app sign-in's id (sessions from 4.7.1 have true: they keep
        // the other limits until they end).
        if (is_int($mark) || (is_string($mark) && ctype_digit($mark))) {
            $problem = class_exists(AppSignInStore::class)
                ? (new AppSignInStore())->webLoginSessionProblem((int) $mark, (int) $user->id)
                : 'gone';
            if ($problem !== null) {
                // Only this session: not the member's others, as Joomla's logout would.
                $session->clear();
                $session->fork(true);
                $app->enqueueMessage('You were logged out because the app\'s sign-in was removed.', 'warning');
                $app->redirect(Uri::root(), 303);
            }
        }
        if ($admin) {
            // Only possible when the site shares sessions with the administrator. Send them back
            // to the site, still logged in there.
            $app->enqueueMessage('You were logged in from the Ramblers Tools app. To use the administrator, log out, then log in with your password.', 'warning');
            $app->redirect(Uri::root(), 303);
        }
        $input = $app->getInput();
        $option = (string) $input->getCmd('option', '');
        $task = (string) $input->getCmd('task', '');
        $view = (string) $input->getCmd('view', '');
        $allowed = class_exists(AppSignIn::class)
            ? AppSignIn::appLoginMayUse($option, $task, $view)
            : strtolower($option) !== 'com_users' || in_array(strtolower($task), ['user.logout', 'user.menulogout'], true);
        if ($allowed) {
            return;
        }
        $app->enqueueMessage('You were logged in from the Ramblers Tools app. To change your account details, log out, then log in with your password.', 'warning');
        $app->redirect(Uri::root(), 303);
    }

    /** A normal login (with the password, or a passkey) lifts the app-login limits. */
    public function onUserAfterLogin($options = []): void
    {
        if (is_object($options) && method_exists($options, 'getArgument')) {
            $options = (array) $options->getArgument('options', []);
        }
        if ((string) ($options['responseType'] ?? '') === 'RaToolsApp') {
            return;
        }
        Factory::getApplication()->getSession()->remove(self::APP_LOGIN);
    }

    /** @param mixed $event Joomla 5/6 AfterDeleteEvent, or legacy user array. */
    public function onUserAfterDelete($event): void
    {
        if (is_object($event) && method_exists($event, 'getDeletingResult')) {
            if (!$event->getDeletingResult()) {
                return;
            }
            $properties = $event->getUser();
        } elseif (is_array($event)) {
            $properties = $event;
        } else {
            return;
        }

        $userId = (int) ($properties['id'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        $db = Factory::getContainer()->get('Joomla\\Database\\DatabaseInterface');
        $tables = ['#__ra_profiles'];
        if (ComponentHelper::isEnabled('com_ra_events', true)) {
            $tables[] = '#__ra_bookings';
        }
        if (ComponentHelper::isEnabled('com_ra_mailman', true)) {
            $tables[] = '#__ra_mail_recipients';
            try {
                $subscriptionIds = $db->setQuery(
                    $db->getQuery(true)->select('id')->from($db->quoteName('#__ra_mail_subscriptions'))
                        ->where($db->quoteName('user_id') . ' = ' . $userId)
                )->loadColumn();
                if ($subscriptionIds) {
                    $db->setQuery(
                        $db->getQuery(true)->delete($db->quoteName('#__ra_mail_subscriptions_audit'))
                            ->where($db->quoteName('object_id') . ' IN (' . implode(',', array_map('intval', $subscriptionIds)) . ')')
                    )->execute();
                }
            } catch (Throwable $exception) {
                Log::add('RA Tools could not remove subscription audit records for deleted user ' . $userId . ': ' . $exception->getMessage(), Log::WARNING, 'com_ra_tools');
            }
            $tables[] = '#__ra_mail_subscriptions';
        }

        foreach ($tables as $table) {
            try {
                $column = $table === '#__ra_profiles' ? 'id' : 'user_id';
                $query = $db->getQuery(true)
                    ->delete($db->quoteName($table))
                    ->where($db->quoteName($column) . ' = ' . $userId);
                $db->setQuery($query)->execute();
            } catch (Throwable $exception) {
                Log::add(
                    'RA Tools could not remove dependent records for deleted user ' . $userId
                    . ' from ' . $table . ': ' . $exception->getMessage(),
                    Log::WARNING,
                    'com_ra_tools'
                );
            }
        }
    }
}
