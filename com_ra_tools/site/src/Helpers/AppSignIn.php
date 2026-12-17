<?php

/**
 * Signing in to the Ramblers Tools app: the rules, kept apart from Joomla so they can be tested
 * on their own (tests/AppSignInTest.php). The database side is AppSignInStore, and the pages and
 * endpoints are in Controller/AppController.php.
 *
 * The contract the apps follow is in the app repo's docs/sign-in.md: OAuth 2.0 authorisation code
 * flow with PKCE (S256), a fixed redirect to ramblerstools://signin, one-time codes that last 60
 * seconds, and bearer tokens stored here only as a SHA-256 hash.
 *
 * 14/11/26 RH Created
 * 18/11/26 RH Token scopes: new tokens get SCOPES ("bookings footpaths"); tokens from before 4.4.0
 *             have "bookings" only, so the app has to sign in again to see footpath records.
 * 20/11/26 RH 4.5.0 "walkroutes.write": the app may send a route the member recorded on a group walk
 *             (RA Tweaks walk routes). Tokens from before 4.5.0 lack it, so the app signs in again.
 * 17/12/26 RH 4.7.0 "weblogin": the app may ask for a one-time link that logs the member in to this
 *             website (to book an event on the site's own booking page). Tokens from before 4.7.0
 *             lack it, so the app signs in again. webLoginReturn() and webLoginCodeProblem().
 * 17/12/26 RH 4.7.1 A website session started from the app is marked (WEBLOGIN_SESSION_KEY), and
 *             plg_system_ra_tools keeps it out of Joomla's account pages (appLoginMayUse), so an app
 *             token can't be turned into changing the member's email, password or two-factor login.
 * 17/12/26 RH 4.7.2 After a security review: webLoginReturn() maps backslashes, collapses repeated
 *             slashes and takes printable ASCII only; new webLoginMemberProblem(), webLinkAccountProblem(),
 *             webLoginSituation(), webLoginSessionProblem() and requestString().
 */

namespace Ramblers\Component\Ra_tools\Site\Helpers;

defined('_JEXEC') or die;

class AppSignIn {

    /** The apps that may sign in. */
    const CLIENT_IDS = ['ramblers-tools-ios', 'ramblers-tools-android'];

    /** The only address a code is ever sent to. */
    const REDIRECT_URI = 'ramblerstools://signin';

    const CODE_SECONDS = 60;

    /** A token not used for this long stops working. */
    const IDLE_DAYS = 180;

    /** And every token stops working this long after it was made. */
    const MAX_DAYS = 365;

    /** Token endpoint tries per IP address per minute. */
    const TRIES_PER_MINUTE = 10;

    /**
     * What a new token may do, space separated. The Allow page says the same in words, so change
     * both together. "footpaths" also needs the member to be a footpath inspector (com_ra_footpaths).
     * "walkroutes.write" lets the app send a recorded walk route; the site that takes it (RA Tweaks)
     * decides who may record. "weblogin" lets the app get a one-time link that logs the member in to
     * this website (AppController::weblink), so they can book an event on the site's own page.
     */
    const SCOPES = 'bookings footpaths walkroutes.write weblogin';

    /**
     * Marks a one-time website login code in #__ra_app_codes (in place of a PKCE challenge, which
     * is always 43 characters). Such a code can never be swapped for a token, and a sign-in code
     * can never log anyone in to the website.
     */
    const WEBLOGIN_MARKER = 'weblogin';

    /** The longest address a website login link may lead to (the column is VARCHAR(255)). */
    const WEBLOGIN_RETURN_MAX = 255;

    /**
     * Session flag for a website session started from the app's one-time link. Such a session can
     * book and see pages, but not change the account (see appLoginMayUse); a normal login with the
     * password clears it.
     */
    const WEBLOGIN_SESSION_KEY = 'ra_tools.app_weblogin';

    /** Whether a token's scopes (space separated) include the one an endpoint needs. */
    public static function hasScope(string $scopes, string $need): bool {
        return $need !== '' && in_array($need, preg_split('/\s+/', trim($scopes)) ?: [], true);
    }

    /**
     * Checks the request to the authorise page. Returns null if it's fine, or a message for an
     * error page. Never redirect on a bad request: the redirect address is what's in doubt.
     */
    public static function authorizeProblem(array $params): ?string {
        if (!in_array($params['client_id'] ?? '', self::CLIENT_IDS, true)) {
            return 'This sign-in link is not from the Ramblers Tools app.';
        }
        if (($params['redirect_uri'] ?? '') !== self::REDIRECT_URI) {
            return 'This sign-in link is not from the Ramblers Tools app.';
        }
        if (($params['response_type'] ?? '') !== 'code') {
            return 'This sign-in link is not complete. Please try again from the app.';
        }
        if (($params['code_challenge_method'] ?? '') !== 'S256') {
            return 'This sign-in link is not complete. Please try again from the app.';
        }
        // base64url of a SHA-256 hash: 43 characters.
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $params['code_challenge'] ?? '')) {
            return 'This sign-in link is not complete. Please try again from the app.';
        }
        if (!preg_match('/^[A-Za-z0-9._~-]{8,128}$/', $params['state'] ?? '')) {
            return 'This sign-in link is not complete. Please try again from the app.';
        }
        return null;
    }

    /** The address the browser is sent back to the app with. */
    public static function callback(string $state, ?string $code, ?string $error = null): string {
        $query = $code !== null ? ['code' => $code, 'state' => $state] : ['error' => $error ?? 'access_denied', 'state' => $state];
        return self::REDIRECT_URI . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** RFC 7636: base64url(SHA-256(verifier)) must equal the challenge. */
    public static function verifierMatches(string $verifier, string $challenge): bool {
        if (!preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)) {
            return false;
        }
        return hash_equals($challenge, self::base64url(hash('sha256', $verifier, true)));
    }

    /** A random secret: 32 bytes (256 bits) as base64url. */
    public static function newSecret(int $bytes = 32): string {
        return self::base64url(random_bytes($bytes));
    }

    /** What's stored in place of a code or token. */
    public static function hash(string $secret): string {
        return hash('sha256', $secret);
    }

    public static function base64url(string $bytes): string {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** Whether a stored code may still be swapped for a token. */
    public static function codeProblem(array $row, array $form, \DateTimeImmutable $now): ?string {
        if (($row['code_challenge'] ?? '') === self::WEBLOGIN_MARKER) {
            return 'kind';
        }
        if (new \DateTimeImmutable($row['expires'], new \DateTimeZone('UTC')) < $now) {
            return 'expired';
        }
        if (!hash_equals($row['client_id'], (string) ($form['client_id'] ?? ''))) {
            return 'client';
        }
        if (!hash_equals($row['redirect_uri'], (string) ($form['redirect_uri'] ?? ''))) {
            return 'redirect';
        }
        if (!self::verifierMatches((string) ($form['code_verifier'] ?? ''), $row['code_challenge'])) {
            return 'verifier';
        }
        return null;
    }

    /**
     * The address a website login link may lead to: $url itself if it's an absolute http(s)
     * address on this site ($root is Uri::root(), with its trailing slash), else null. Not the
     * administrator or the API (however the path is written), no user name or password in it,
     * printable ASCII only, nothing odd in the path.
     */
    public static function webLoginReturn(string $url, string $root): ?string {
        if ($url === '' || strlen($url) > self::WEBLOGIN_RETURN_MAX || !preg_match('/^[\x21-\x7e]+$/', $url) || strpos($url, '\\') !== false) {
            return null;
        }
        $to = parse_url($url);
        $site = parse_url($root);
        if (!is_array($to) || !is_array($site) || isset($to['user']) || isset($to['pass'])) {
            return null;
        }
        $scheme = strtolower($to['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $scheme !== strtolower($site['scheme'] ?? '')) {
            return null;
        }
        if (strcasecmp($to['host'] ?? '', $site['host'] ?? '') !== 0 || ($to['host'] ?? '') === '') {
            return null;
        }
        $defaultPort = $scheme === 'https' ? 443 : 80;
        if ((int) ($to['port'] ?? $defaultPort) !== (int) ($site['port'] ?? $defaultPort)) {
            return null;
        }
        $base = rtrim($site['path'] ?? '', '/') . '/';
        $path = $to['path'] ?? '/';
        if ($path === rtrim($base, '/')) {
            $path = $base;
        }
        if (strpos($path, $base) !== 0) {
            return null;
        }
        // What the web server may make of the rest of the path: decoded, backslashes as slashes,
        // and repeated slashes as one (so //administrator/ and /%2fadministrator/ are caught).
        $rest = strtolower(rawurldecode(substr($path, strlen($base))));
        if (preg_match('/[\x00-\x1f\x7f]/', $rest)) {
            return null;
        }
        $rest = ltrim(preg_replace('#/+#', '/', str_replace('\\', '/', $rest)), '/');
        if (preg_match('#(^|/)\.\.?(/|$)#', $rest) || preg_match('#^(administrator|api)(/|$)#', $rest)) {
            return null;
        }
        return $url;
    }

    /**
     * Whether a website session started from the app may use this request. Everything is allowed
     * except Joomla's own account pages (com_users), where only logging in, logging out and the
     * two-factor prompt are allowed: no profile, email, password or two-factor changes. The values
     * are the request's option, task and view, as the router set them.
     */
    public static function appLoginMayUse(string $option, string $task, string $view): bool {
        if (strtolower(trim($option)) !== 'com_users') {
            return true;
        }
        $task = strtolower(trim($task));
        if ($task !== '') {
            return in_array($task, ['user.login', 'user.logout', 'user.menulogout'], true)
                    || str_starts_with($task, 'captive.');
        }
        return in_array(strtolower(trim($view)), ['', 'login', 'captive'], true);
    }

    /** Whether a stored code may still log its member in to the website. */
    public static function webLoginCodeProblem(array $row, \DateTimeImmutable $now): ?string {
        if (($row['code_challenge'] ?? '') !== self::WEBLOGIN_MARKER) {
            return 'kind';
        }
        if (new \DateTimeImmutable($row['expires'], new \DateTimeZone('UTC')) < $now) {
            return 'expired';
        }
        return null;
    }

    /**
     * A request value that must be a single string: the value, or null when it's anything else
     * (an array from code[]=..., say). A missing value is ''.
     */
    public static function requestString($value): ?string {
        if ($value === null) {
            return '';
        }
        return is_string($value) ? $value : null;
    }

    /**
     * Whether a member may be logged in to the website from the app: null, or 'blocked', or
     * 'not_activated' (an account that was never activated: an activation code and no visit yet).
     * An activation code on an account that has been used is a password reset in progress, which
     * doesn't stop them.
     */
    public static function webLoginMemberProblem(int $block, ?string $activation, ?string $lastVisit): ?string {
        if ($block !== 0) {
            return 'blocked';
        }
        $visited = $lastVisit !== null && trim($lastVisit) !== '' && strpos($lastVisit, '0000-00-00') !== 0;
        if (trim((string) $activation) !== '' && !$visited) {
            return 'not_activated';
        }
        return null;
    }

    /**
     * Whether the app may have a website login link for this account: null, or 'admin' (it may use
     * the administrator, or is a Super User) or 'reset' (Joomla wants a new password first, which
     * an app login can't set). weblink answers 409 not_allowed: the app then opens the page as it is.
     */
    public static function webLinkAccountProblem(bool $mayUseAdmin, bool $requireReset): ?string {
        if ($mayUseAdmin) {
            return 'admin';
        }
        return $requireReset ? 'reset' : null;
    }

    /**
     * Who is logged in in the browser that opened a website login link: 'guest', 'same' (the
     * member already) or 'other' (someone else, who has to log out first: never swapped).
     */
    public static function webLoginSituation(int $currentId, bool $guest, int $memberId): string {
        if ($guest || $currentId <= 0) {
            return 'guest';
        }
        return $currentId === $memberId ? 'same' : 'other';
    }

    /**
     * Whether a website session started from the app may carry on: null, or why not ('gone',
     * 'revoked', 'expired', 'blocked', 'user'). $row is the app sign-in (token) it came from, with
     * the member's block, or null if there's no such sign-in; $userId is who the session is for.
     */
    public static function webLoginSessionProblem(?array $row, int $userId, \DateTimeImmutable $now): ?string {
        if ($row === null) {
            return 'gone';
        }
        if ((int) ($row['user_id'] ?? 0) !== $userId) {
            return 'user';
        }
        if (!empty($row['revoked'])) {
            return 'revoked';
        }
        if (!self::tokenUsable($row, $now)) {
            return 'expired';
        }
        return (int) ($row['block'] ?? 0) !== 0 ? 'blocked' : null;
    }

    /** Whether a stored token still works. Dates are UTC 'Y-m-d H:i:s'. */
    public static function tokenUsable(array $row, \DateTimeImmutable $now): bool {
        if (!empty($row['revoked'])) {
            return false;
        }
        $utc = new \DateTimeZone('UTC');
        $created = new \DateTimeImmutable($row['created'], $utc);
        if ($created->modify('+' . self::MAX_DAYS . ' days') < $now) {
            return false;
        }
        $lastUsed = !empty($row['last_used']) ? new \DateTimeImmutable($row['last_used'], $utc) : $created;
        return $lastUsed->modify('+' . self::IDLE_DAYS . ' days') >= $now;
    }

    /** The bearer token from the request headers, or ''. Never from the query string. */
    public static function bearer(array $server): string {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $name) {
            if (!empty($server[$name]) && preg_match('/^Bearer\s+([A-Za-z0-9_-]{20,200})$/i', trim($server[$name]), $m)) {
                return $m[1];
            }
        }
        // For hosts that strip the Authorization header before PHP sees it.
        $alt = trim((string) ($server['HTTP_X_RAMBLERS_TOKEN'] ?? ''));
        return preg_match('/^[A-Za-z0-9_-]{20,200}$/', $alt) ? $alt : '';
    }

    /** A short description of the device, from its user agent, for the member's list of sign-ins. */
    public static function deviceName(string $userAgent): string {
        if (stripos($userAgent, 'iPad') !== false) {
            return 'iPad';
        }
        if (stripos($userAgent, 'iPhone') !== false || stripos($userAgent, 'Darwin') !== false || stripos($userAgent, 'CFNetwork') !== false) {
            return 'iPhone or iPad';
        }
        if (stripos($userAgent, 'Android') !== false || stripos($userAgent, 'Dalvik') !== false) {
            return 'Android phone';
        }
        return 'Phone';
    }
}
