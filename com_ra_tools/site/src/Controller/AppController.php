<?php

/**
 * Signing in to the Ramblers Tools app (iPhone and Android) with a group website account.
 *
 *   index.php?option=com_ra_tools&task=app.authorize    the page the app opens: log in, then Allow
 *   index.php?option=com_ra_tools&task=app.login        (POST) the login form on the sign-in page
 *   index.php?option=com_ra_tools&task=app.allow        (POST) the Allow / Cancel form
 *   index.php?option=com_ra_tools&task=app.token&format=json     (POST) a one-time code for a token
 *   index.php?option=com_ra_tools&task=app.bookings&format=json  the member's bookings (bearer token)
 *   index.php?option=com_ra_tools&task=app.weblink&format=json   (POST) a one-time link that logs the
 *                                                                member in to the website (bearer token)
 *   index.php?option=com_ra_tools&task=app.weblogin      the link itself: logs in, then opens the page
 *   index.php?option=com_ra_tools&task=app.signout&format=json   (POST) revokes the token
 *   index.php?option=com_ra_tools&task=app.signins       the member's app sign-ins, to remove any
 *   index.php?option=com_ra_tools&task=app.revoke        (POST) removes one of them
 *
 * The contract the apps follow is the app repo's docs/sign-in.md. The JSON endpoints take the
 * bearer token only: they ignore the Joomla session, send no CORS headers and never redirect.
 *
 * 14/11/26 RH Created
 * 18/11/26 RH Bookings checked through AppToken (scope "bookings"), shared with com_ra_footpaths.
 * 15/11/26 RH Log in on the sign-in page itself. Joomla's own login form sends a wrong password
 *             back to the full site's login page, which strands the member in the app's popup.
 * 17/12/26 RH 4.7.1 The website session from weblogin is marked, so plg_system_ra_tools keeps it out of
 *             the account pages; weblink only gives links while that plugin is enabled.
 * 17/12/26 RH 4.7.0 weblink / weblogin: booking an event from the app. The app asks for a one-time
 *             link (token scope "weblogin"), opens it in the phone's browser, and the member is
 *             logged in to the site and taken to the event's page to book there (including card
 *             payment). The link works once, for 60 seconds, and only leads to a page on this site.
 */

namespace Ramblers\Component\Ra_tools\Site\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Authentication\Authentication;
use Joomla\CMS\Authentication\AuthenticationResponse;
use Joomla\CMS\Event\User\AfterLoginEvent;
use Joomla\CMS\Event\User\LoginEvent;
use Joomla\CMS\Event\User\LoginFailureEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Ramblers\Component\Ra_tools\Site\Helpers\AppBookings;
use Ramblers\Component\Ra_tools\Site\Helpers\AppSignIn;
use Ramblers\Component\Ra_tools\Site\Helpers\AppSignInStore;
use Ramblers\Component\Ra_tools\Site\Helpers\AppToken;

class AppController extends BaseController {

    /** The fields of the app's sign-in request, carried from the authorise page to the form. */
    const REQUEST_FIELDS = ['response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method'];

    /** GET: the page the app opens in its in-app browser. */
    public function authorize() {
        $params = $this->requestFields('get');
        $problem = AppSignIn::authorizeProblem($params);
        if ($problem !== null) {
            return $this->page('error', ['message' => $problem]);
        }
        $user = $this->app->getIdentity();
        if (!$user || $user->guest) {
            return $this->loginPage($params);
        }
        return $this->page('consent', [
                    'params' => $params,
                    'name' => $user->name,
                    'logoutUrl' => Route::_('index.php?option=com_users&task=user.logout&' . Session::getFormToken() . '=1&return=' . base64_encode($this->authorizeUrl($params)), false),
        ]);
    }

    /**
     * POST: the login form on the sign-in page. Logs in as Joomla's own form does (the site's
     * authentication plugins, then any multi-factor check), but a wrong password comes back to
     * this page rather than to the full site's login page.
     */
    public function login() {
        $params = $this->requestFields('post');
        $problem = AppSignIn::authorizeProblem($params);
        if ($problem !== null) {
            return $this->page('error', ['message' => $problem]);
        }
        if (!Session::checkToken('post')) {
            return $this->loginPage($params, 'This page had expired, so you weren\'t logged in. Please try again.');
        }
        $username = trim($this->input->post->getUsername('username', ''));
        $password = $this->input->post->get('password', '', 'RAW');
        if ($username === '' || $password === '') {
            return $this->loginPage($params, 'Enter your username and password.', $username);
        }
        // Silent: the message below replaces Joomla's own, which would show above the form too.
        $loggedIn = $this->app->login(['username' => $username, 'password' => $password], ['remember' => false, 'silent' => true]);
        if ($loggedIn !== true) {
            return $this->loginPage($params, 'We couldn\'t log you in with that username and password. Please check them and try again.', $username);
        }
        // On to Allow, by way of the site's multi-factor check if the member has one.
        $this->app->redirect($this->authorizeUrl($params));
    }

    /** The sign-in page for a member who isn't logged in yet. */
    private function loginPage(array $params, ?string $error = null, string $username = '') {
        return $this->page('login', [
                    'params' => $params,
                    'error' => $error,
                    'username' => $username,
                    'ssoUrl' => $this->ssoUrl(),
                    'resetUrl' => Route::_('index.php?option=com_users&view=reset', false),
                    'remindUrl' => Route::_('index.php?option=com_users&view=remind', false),
        ]);
    }

    /** POST: Allow or Cancel. */
    public function allow() {
        if (!Session::checkToken('post')) {
            return $this->page('error', ['message' => 'This page has expired. Please go back to the app and sign in again.']);
        }
        $params = $this->requestFields('post');
        $problem = AppSignIn::authorizeProblem($params);
        if ($problem !== null) {
            return $this->page('error', ['message' => $problem]);
        }
        $user = $this->app->getIdentity();
        if (!$user || $user->guest) {
            $this->app->redirect($this->authorizeUrl($params));
        }
        if ($this->input->post->getCmd('decision') !== 'allow') {
            return $this->toApp(AppSignIn::callback($params['state'], null, 'access_denied'));
        }
        $code = (new AppSignInStore)->createCode((int) $user->id, $params['client_id'], $params['code_challenge']);
        return $this->toApp(AppSignIn::callback($params['state'], $code));
    }

    /** POST: swaps a one-time code for a token. */
    public function token() {
        $store = new AppSignInStore;
        if ($this->input->getMethod() !== 'POST') {
            return $this->json(405, ['error' => 'invalid_request']);
        }
        if (!$store->allowTry((string) ($_SERVER['REMOTE_ADDR'] ?? ''))) {
            return $this->json(429, ['error' => 'slow_down']);
        }
        $post = $this->input->post;
        $form = [
            'grant_type' => $post->getString('grant_type'),
            'code' => $post->getString('code'),
            'code_verifier' => $post->getString('code_verifier'),
            'redirect_uri' => $post->getString('redirect_uri'),
            'client_id' => $post->getString('client_id'),
        ];
        if ($form['grant_type'] !== 'authorization_code' || $form['code'] === '') {
            return $this->json(400, ['error' => 'invalid_grant']);
        }
        $row = $store->takeCode($form['code']);
        if ($row === null || AppSignIn::codeProblem($row, $form, new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) !== null) {
            return $this->json(400, ['error' => 'invalid_grant']);
        }
        $user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById((int) $row['user_id']);
        if (!$user || !$user->id || $user->block) {
            return $this->json(400, ['error' => 'invalid_grant']);
        }
        $agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $token = $store->createToken((int) $user->id, $row['client_id'], $agent);
        $store->log('AS', (int) $user->id, 'App sign-in: ' . $user->name . ', ' . AppSignIn::deviceName($agent));
        return $this->json(200, [
                    'access_token' => $token,
                    'token_type' => 'Bearer',
                    'member' => self::member($user),
        ]);
    }

    /** GET: the signed-in member's bookings. */
    public function bookings() {
        $user = AppToken::user('bookings', $error);
        if ($user === null) {
            return $this->json($error === 'insufficient_scope' ? 403 : 401, ['error' => $error]);
        }
        $userId = (int) $user->id;
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        return $this->json(200, [
                    'member' => self::member($user),
                    'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
                    'bookings' => (new AppBookings($db))->forUser($userId, Uri::root()),
        ]);
    }

    /**
     * POST: a one-time link that logs the member in to this website and opens `return` (a page on
     * this site, such as an event to book). Answers {"url": ..., "expires_in": 60}.
     */
    public function weblink() {
        if ($this->input->getMethod() !== 'POST') {
            return $this->json(405, ['error' => 'invalid_request']);
        }
        $store = new AppSignInStore;
        if (!$store->allowTry((string) ($_SERVER['REMOTE_ADDR'] ?? ''))) {
            return $this->json(429, ['error' => 'slow_down']);
        }
        $user = AppToken::user('weblogin', $error, $token);
        if ($user === null) {
            return $this->json($error === 'insufficient_scope' ? 403 : 401, ['error' => $error]);
        }
        // The guard that keeps an app-started session out of the account pages lives in
        // plg_system_ra_tools. Without it, give no links: the app then opens the page as it is.
        if (!PluginHelper::isEnabled('system', 'ra_tools')) {
            return $this->json(501, ['error' => 'not_enabled']);
        }
        $return = AppSignIn::webLoginReturn(trim($this->input->post->getString('return', '')), Uri::root());
        if ($return === null) {
            return $this->json(400, ['error' => 'invalid_request']);
        }
        $code = $store->createWebLoginCode((int) $user->id, (string) $token['client_id'], $return);
        return $this->json(200, [
                    'url' => Uri::root() . 'index.php?option=com_ra_tools&task=app.weblogin&code=' . rawurlencode($code),
                    'expires_in' => AppSignIn::CODE_SECONDS,
        ]);
    }

    /**
     * GET: the one-time link from weblink. Logs the member in, as Joomla's own passkey login does
     * (the site's user plugins run, and two-factor login still applies), then opens the page the
     * app asked for. A used, expired or unknown link goes to the home page with a message.
     */
    public function weblogin() {
        $this->app->setHeader('Referrer-Policy', 'no-referrer', true);
        $this->app->setHeader('Cache-Control', 'no-store', true);
        $store = new AppSignInStore;
        $code = $this->input->get->getString('code', '');
        $row = $code === '' ? null : $store->takeCode($code);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $member = null;
        if ($row !== null && AppSignIn::webLoginCodeProblem($row, $now) === null
                && AppSignIn::webLoginReturn((string) $row['redirect_uri'], Uri::root()) !== null) {
            $member = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById((int) $row['user_id']);
        }
        if (!$member || !$member->id || $member->block || !empty($member->activation)) {
            $this->app->enqueueMessage('That link from the app has expired. Please try again from the app.', 'warning');
            $this->app->redirect(Uri::root(), 303);
        }
        $current = $this->app->getIdentity();
        $loggedInAlready = $current && !$current->guest && (int) $current->id === (int) $member->id;
        if (!$loggedInAlready) {
            if ($current && !$current->guest) {
                // Someone else is logged in in this browser: drop their session data here (not
                // their other sessions), so nothing of theirs carries over to the member.
                $this->app->getSession()->clear();
            }
            if (!PluginHelper::isEnabled('system', 'ra_tools') || !$this->logInWithoutPassword($member)) {
                $this->app->enqueueMessage('We couldn\'t log you in to the website. Please log in here, or try again from the app.', 'warning');
                $this->app->redirect(Uri::root(), 303);
            }
            // Mark the (new) session: it may book, but not change the account.
            $this->app->getSession()->set(AppSignIn::WEBLOGIN_SESSION_KEY, true);
            $store->log('AW', (int) $member->id, 'App website login: ' . $member->name . ', '
                    . AppSignIn::deviceName((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')));
        }
        $this->app->redirect((string) $row['redirect_uri'], 303);
    }

    /**
     * Logs a member in to the site without a password, the way Joomla's own passkey (WebAuthn)
     * login does: a successful authentication response, then the user plugins' onUserLogin (which
     * forks the session, stores the user and resets the two-factor check, so a member with
     * two-factor login set up is asked for their code next), then onUserAfterLogin. Not
     * "remember me". Returns false if a user plugin refused the login. The response type is
     * "RaToolsApp": a site that wants no two-factor step here can add "ratoolsapp" to Users >
     * Options > Multi-factor Authentication > Silent login response types.
     */
    private function logInWithoutPassword($member): bool {
        class_exists(Authentication::class, true);
        $response = new AuthenticationResponse();
        $response->status = Authentication::STATUS_SUCCESS;
        $response->type = 'RaToolsApp';
        $response->username = $member->username;
        $response->email = $member->email;
        $response->fullname = $member->name;
        $response->error_message = '';
        $response->language = $member->getParam('language');
        $options = ['remember' => false, 'action' => 'core.login.site', 'silent' => true];

        $dispatcher = $this->app->getDispatcher();
        PluginHelper::importPlugin('user', null, true, $dispatcher);
        $event = new LoginEvent('onUserLogin', ['subject' => (array) $response, 'options' => $options]);
        $dispatcher->dispatch('onUserLogin', $event);
        $results = $event['result'] ?? [];
        if (\in_array(false, \is_array($results) ? $results : [], true)) {
            $dispatcher->dispatch('onUserLoginFailure', new LoginFailureEvent('onUserLoginFailure', [
                'subject' => (array) $response, 'options' => $options,
            ]));
            return false;
        }
        $user = $this->app->getIdentity();
        if (!$user || $user->guest || (int) $user->id !== (int) $member->id) {
            return false;
        }
        $options['user'] = $user;
        $options['responseType'] = $response->type;
        $dispatcher->dispatch('onUserAfterLogin', new AfterLoginEvent('onUserAfterLogin', [
            'options' => $options, 'subject' => (array) $response,
        ]));
        return true;
    }

    /** POST: the app signing out. Answers 200 even if the token was already gone. */
    public function signout() {
        if ($this->input->getMethod() !== 'POST') {
            return $this->json(405, ['error' => 'invalid_request']);
        }
        $store = new AppSignInStore;
        $userId = $store->revokeToken(AppSignIn::bearer($_SERVER));
        if ($userId !== null) {
            $store->log('AO', $userId, 'App sign-out');
        }
        return $this->json(200, new \stdClass);
    }

    /** GET: the member's app sign-ins, each with a Remove button. */
    public function signins() {
        $user = $this->app->getIdentity();
        if (!$user || $user->guest) {
            $return = base64_encode(Uri::root() . 'index.php?option=com_ra_tools&task=app.signins');
            $this->app->redirect(Route::_('index.php?option=com_users&view=login&return=' . $return, false));
        }
        $rows = (new AppSignInStore)->signIns((int) $user->id);
        foreach ($rows as &$row) {
            $row['device'] = AppSignIn::deviceName((string) $row['user_agent']);
        }
        return $this->page('signins', ['signIns' => $rows], false);
    }

    /** POST: removes one of the member's app sign-ins, or all of them. */
    public function revoke() {
        $user = $this->app->getIdentity();
        if (!Session::checkToken('post') || !$user || $user->guest) {
            $this->app->redirect(Route::_('index.php?option=com_ra_tools&task=app.signins', false));
        }
        $id = $this->input->post->getInt('id', 0);
        $store = new AppSignInStore;
        $count = $store->revoke((int) $user->id, $id > 0 ? $id : null);
        if ($count > 0) {
            $store->log('AR', (int) $user->id, 'App sign-in removed on the website (' . $count . ')');
            $this->app->enqueueMessage($count === 1 ? 'The app has been signed out on that device.' : 'The app has been signed out on all your devices.');
        }
        $this->app->redirect(Route::_('index.php?option=com_ra_tools&task=app.signins', false));
    }

    // ---------------------------------------------------------------------------------------

    /** What the app is told about the member: their name, and their email for the feedback form. */
    private static function member($user): array {
        $member = ['name' => (string) $user->name];
        if (is_string($user->email) && $user->email !== '') {
            $member['email'] = $user->email;
        }
        return $member;
    }

    private function requestFields(string $method): array {
        $source = $method === 'post' ? $this->input->post : $this->input->get;
        $fields = [];
        foreach (self::REQUEST_FIELDS as $name) {
            $fields[$name] = $source->getString($name, '');
        }
        return $fields;
    }

    /** The authorise page for this request, on this site only. */
    private function authorizeUrl(array $params): string {
        return Uri::root() . 'index.php?option=com_ra_tools&task=app.authorize&'
                . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * The RA SSO login link, when RA SSO is set up on this site. Started from this page, RA SSO
     * brings the member back here afterwards (it returns to the page the link was on).
     */
    private function ssoUrl(): ?string {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $prefix = $db->getPrefix();
            if (!in_array($prefix . 'ra_sso_config', $db->getTableList(), true)) {
                return null;
            }
            $query = $db->getQuery(true)
                    ->select(['appname', 'sso_enable', 'client_id', 'app_scope'])
                    ->from($db->quoteName('#__ra_sso_config'))
                    ->where($db->quoteName('id') . ' = 1');
            $config = $db->setQuery($query)->loadAssoc();
        } catch (\Throwable $e) {
            return null;
        }
        if (!$config || (int) $config['sso_enable'] !== 1 || empty($config['client_id']) || empty($config['app_scope'])) {
            return null;
        }
        return Uri::root() . 'api/index.php/v1/ra-sso-login?rarequest=oauthredirect&app_name=' . rawurlencode((string) $config['appname']);
    }

    /**
     * Shows one of the sign-in pages, which may never be shown inside another site's frame.
     * Without the site's menus and modules: on a phone the template puts them all above the
     * page, and the member would have to scroll past them to find the sign-in.
     */
    private function page(string $layout, array $data, bool $bare = true) {
        if ($bare) {
            $this->app->getInput()->set('tmpl', 'component');
        }
        $this->app->setHeader('X-Frame-Options', 'DENY', true);
        $this->app->setHeader('Content-Security-Policy', "frame-ancestors 'none'", true);
        $this->app->setHeader('Cache-Control', 'no-store', true);
        $this->app->setHeader('Referrer-Policy', 'same-origin', true);
        $view = $this->getView('App', 'html', 'Site');
        $view->setLayout($layout);
        foreach ($data as $key => $value) {
            $view->$key = $value;
        }
        $view->display();
        return $this;
    }

    /** Sends the browser back to the app. Only ever to ramblerstools://signin. */
    private function toApp(string $url) {
        if (strpos($url, AppSignIn::REDIRECT_URI . '?') !== 0) {
            return $this->page('error', ['message' => 'Something went wrong. Please try again from the app.']);
        }
        $this->app->setHeader('Status', '303', true);
        $this->app->setHeader('Location', $url, true);
        $this->app->setHeader('Cache-Control', 'no-store', true);
        $this->app->sendHeaders();
        $this->app->close();
    }

    private function json(int $status, $body) {
        $this->app->setHeader('Status', (string) $status, true);
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->setHeader('Cache-Control', 'no-store', true);
        $this->app->setHeader('Pragma', 'no-cache', true);
        $this->app->sendHeaders();
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->app->close();
    }
}
