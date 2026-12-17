<?php

// Checks signing in to the Ramblers Tools app. Run with: php tests/AppSignInTest.php

define('_JEXEC', 1);
require dirname(__DIR__) . '/com_ra_tools/site/src/Helpers/AppSignIn.php';
require dirname(__DIR__) . '/com_ra_tools/site/src/Helpers/AppBookings.php';

use Ramblers\Component\Ra_tools\Site\Helpers\AppBookings;
use Ramblers\Component\Ra_tools\Site\Helpers\AppSignIn;

function check($condition, string $what): void {
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $what);
    }
    echo "ok  $what\n";
}

$utc = new DateTimeZone('UTC');
$now = new DateTimeImmutable('2026-11-14 12:00:00', $utc);

// RFC 7636 appendix B.
$verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
$challenge = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';
check(AppSignIn::verifierMatches($verifier, $challenge), 'the RFC 7636 example verifier matches');
check(!AppSignIn::verifierMatches($verifier . 'x', $challenge), 'a different verifier does not');
check(!AppSignIn::verifierMatches('short', $challenge), 'a too-short verifier is refused');

$good = [
    'response_type' => 'code', 'client_id' => 'ramblers-tools-ios', 'redirect_uri' => 'ramblerstools://signin',
    'state' => 'abcDEF123_-xyz', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
];
check(AppSignIn::authorizeProblem($good) === null, 'a request from the iPhone app is accepted');
check(AppSignIn::authorizeProblem(['client_id' => 'ramblers-tools-android'] + $good) === null, 'and from the Android app');
foreach ([
    'client_id' => 'someone-else', 'redirect_uri' => 'https://evil.example/', 'response_type' => 'token',
    'code_challenge_method' => 'plain', 'code_challenge' => 'too-short', 'state' => '',
] as $field => $bad) {
    check(AppSignIn::authorizeProblem([$field => $bad] + $good) !== null, "a bad $field is refused");
}

check(AppSignIn::callback('s1', 'c+d') === 'ramblerstools://signin?code=c%2Bd&state=s1', 'the callback carries the code and state');
check(AppSignIn::callback('s1', null) === 'ramblerstools://signin?error=access_denied&state=s1', 'Cancel sends access_denied');

$secret = AppSignIn::newSecret();
check(strlen($secret) === 43 && preg_match('/^[A-Za-z0-9_-]+$/', $secret), 'secrets are 256-bit base64url');
check(AppSignIn::newSecret() !== $secret, 'and different every time');
check(strlen(AppSignIn::hash($secret)) === 64, 'hashes are SHA-256 hex');

$code = ['expires' => '2026-11-14 12:00:30', 'client_id' => 'ramblers-tools-ios', 'redirect_uri' => 'ramblerstools://signin', 'code_challenge' => $challenge];
$form = ['client_id' => 'ramblers-tools-ios', 'redirect_uri' => 'ramblerstools://signin', 'code_verifier' => $verifier];
check(AppSignIn::codeProblem($code, $form, $now) === null, 'a fresh code with the right verifier is swapped');
check(AppSignIn::codeProblem($code, $form, $now->modify('+31 seconds')) === 'expired', 'an expired code is not');
check(AppSignIn::codeProblem($code, ['client_id' => 'ramblers-tools-android'] + $form, $now) === 'client', 'nor one for a different app');
check(AppSignIn::codeProblem($code, ['code_verifier' => str_repeat('a', 43)] + $form, $now) === 'verifier', 'nor one with the wrong verifier');

$token = ['created' => '2026-01-01 00:00:00', 'last_used' => '2026-11-01 00:00:00', 'revoked' => null];
check(AppSignIn::tokenUsable($token, $now), 'a token in use works');
check(!AppSignIn::tokenUsable(['revoked' => '2026-11-02 00:00:00'] + $token, $now), 'a revoked token does not');
check(!AppSignIn::tokenUsable(['last_used' => '2026-05-01 00:00:00'] + $token, $now), 'nor one unused for over 180 days');
check(!AppSignIn::tokenUsable(['created' => '2025-11-01 00:00:00'] + $token, $now), 'nor one over a year old');

$t = str_repeat('A', 43);
check(AppSignIn::bearer(['HTTP_AUTHORIZATION' => "Bearer $t"]) === $t, 'the token is read from Authorization');
check(AppSignIn::bearer(['REDIRECT_HTTP_AUTHORIZATION' => "Bearer $t"]) === $t, 'or where Apache moved it');
check(AppSignIn::bearer(['HTTP_X_RAMBLERS_TOKEN' => $t]) === $t, 'or from X-Ramblers-Token');
check(AppSignIn::bearer(['HTTP_AUTHORIZATION' => "Basic $t"]) === '', 'but not from Basic auth');
check(AppSignIn::bearer([]) === '', 'and nothing means no token');

check(AppSignIn::deviceName('RamblersTools/1 CFNetwork/1 Darwin/25') === 'iPhone or iPad', 'iOS requests are named');
check(AppSignIn::deviceName('Dalvik/2.1.0 (Linux; U; Android 15)') === 'Android phone', 'Android requests are named');

// Bookings
$row = fn(array $changes = []) => $changes + [
    'id' => '7', 'event_id' => '42', 'num_places' => '2', 'partner' => '', 'state' => '1', 'amount_paid' => null,
    'title' => 'Christmas &amp; dinner', 'event_date' => '2026-12-04', 'event_date_end' => null, 'event_time' => '19:00',
    'location' => '<p>The Inn</p>', 'requires_payment' => '1', 'event_state' => '1',
];
$b = AppBookings::booking($row(), ['Sam'], 'https://example.org/');
check($b['event_title'] === 'Christmas & dinner' && $b['location'] === 'The Inn', 'titles and locations are plain text');
check($b['start'] === '2026-12-04T19:00:00+00:00', 'the start is UK time');
check($b['status'] === 'confirmed' && $b['places'] === 2 && $b['guests'] === ['Sam'], 'status, places and guests come through');
check($b['requires_payment'] === true && $b['is_paid'] === false, 'payment is shown');
check(AppBookings::booking($row(['amount_paid' => '60.00']), [], '')['is_paid'] === true, 'an amount recorded by the treasurer means paid');
check(AppBookings::booking($row(['amount_paid' => '0.00']), [], '')['is_paid'] === false, 'but nothing paid is not');
check($b['url'] === 'https://example.org/index.php?option=com_ra_events&view=event&id=42', 'the event page is linked');
foreach (['0' => 'requested', '-1' => 'waiting_list', '-2' => 'cancelled', '9' => 'requested'] as $state => $status) {
    check(AppBookings::booking($row(['state' => $state]), [], '')['status'] === $status, "state $state is $status");
}
check(AppBookings::booking($row(['event_state' => '-2']), [], '')['status'] === 'cancelled', 'a cancelled event cancels the booking');
check(AppBookings::booking($row(['partner' => 'Pat']), [], '')['guests'] === ['Pat'], 'an older booking\'s partner is a guest');
check(!array_key_exists('is_paid', AppBookings::booking($row(['requires_payment' => '0']), [], '')), 'no payment, no paid flag');
$info = AppBookings::booking($row(['booking_info' => '<p>Pay by bank transfer:</p><p>Sort code 00&#8209;00&#8209;00<br>Ref: XMAS</p>']), [], '');
check($info['booking_info'] === "Pay by bank transfer:\n\nSort code 00\u{2011}00\u{2011}00\nRef: XMAS", 'a live booking gets the booking information as plain text');
check(!array_key_exists('booking_info', AppBookings::booking($row(['booking_info' => '<p>Pay ECR</p>', 'state' => '-2']), [], '')), 'a cancelled booking doesn\'t');
check(!array_key_exists('booking_info', AppBookings::booking($row(['booking_info' => '<p>Pay ECR</p>', 'state' => '-1']), [], '')), 'nor one on the waiting list');
check(!array_key_exists('booking_info', AppBookings::booking($row(['booking_info' => '<p>Pay ECR</p>', 'event_state' => '-2']), [], '')), 'nor one for a cancelled event');
check(!array_key_exists('booking_info', AppBookings::booking($row(['booking_info' => '<p>&nbsp;</p>']), [], '')), 'and empty information is left out');
$list = AppBookings::bookings([$row(['id' => '1', 'state' => '-2']), $row(['id' => '2', 'state' => '0']), $row(['id' => '3', 'event_id' => '43', 'state' => '-2'])], [], '');
check(array_column($list, 'id') === ['2', '3'], 'a cancelled booking is hidden when the event was booked again');


// Token scopes (4.4.0).
check(AppSignIn::hasScope(AppSignIn::SCOPES, 'bookings'), 'a new token can read bookings');
check(AppSignIn::hasScope(AppSignIn::SCOPES, 'footpaths'), 'a new token can read footpath records');
check(AppSignIn::hasScope('bookings', 'bookings'), 'an old token can still read bookings');
check(!AppSignIn::hasScope('bookings', 'footpaths'), 'an old token cannot read footpath records');
check(!AppSignIn::hasScope('bookings footpaths', 'footpaths.write'), 'reading footpaths does not allow writing them');
check(!AppSignIn::hasScope('bookings footpaths', 'foot'), 'part of a scope name does not count');
check(!AppSignIn::hasScope('', 'bookings'), 'no scopes allows nothing');

// Sending recorded walk routes (4.5.0).
check(AppSignIn::hasScope(AppSignIn::SCOPES, 'walkroutes.write'), 'a new token can send a recorded walk route');
check(!AppSignIn::hasScope('bookings footpaths', 'walkroutes.write'), 'a 4.4.0 token cannot send routes');
check(!AppSignIn::hasScope(AppSignIn::SCOPES, 'walkroutes'), 'the write scope is not a read scope');
check(!AppSignIn::hasScope(AppSignIn::SCOPES, 'footpaths.write'), 'new tokens still cannot write footpath records');
check(!AppSignIn::hasScope('bookings', ''), 'an empty scope is never granted');
// Website login links for booking from the app (4.7.0).
check(AppSignIn::hasScope(AppSignIn::SCOPES, 'weblogin'), 'a new token can ask for a website login link');
check(!AppSignIn::hasScope('bookings footpaths walkroutes.write', 'weblogin'), 'a 4.5.0 token cannot');
check(!AppSignIn::hasScope(AppSignIn::SCOPES, 'web'), 'part of the weblogin scope does not count');

$root = 'https://example.org/';
$event = 'https://example.org/index.php?option=com_ra_events&view=event&id=42';
check(AppSignIn::webLoginReturn($event, $root) === $event, 'an event page on the site is allowed');
check(AppSignIn::webLoginReturn('https://example.org/events/christmas-dinner.html#book', $root) !== null, 'so is a friendly address with a fragment');
check(AppSignIn::webLoginReturn('https://EXAMPLE.org/', $root) !== null, 'and the home page, whatever the case of the host');
check(AppSignIn::webLoginReturn('https://example.org:443/x', $root) !== null, 'the default port is the same site');
foreach ([
    'another site' => 'https://evil.example/index.php',
    'a look-alike host' => 'https://example.org.evil.example/',
    'a host ending the same' => 'https://notexample.org/',
    'plain http on an https site' => 'http://example.org/',
    'another port' => 'https://example.org:8443/',
    'the app scheme' => 'ramblerstools://signin',
    'javascript' => 'javascript:alert(1)',
    'a relative address' => '/index.php?option=com_ra_events',
    'a protocol-relative address' => '//evil.example/',
    'a user name' => 'https://evil@example.org/',
    'the administrator' => 'https://example.org/administrator/index.php',
    'the administrator in capitals' => 'https://example.org/Administrator/',
    'the administrator encoded' => 'https://example.org/%61dministrator/',
    'the API' => 'https://example.org/api/index.php/v1/users',
    'dot segments' => 'https://example.org/events/../administrator/',
    'a backslash' => 'https://example.org\\@evil.example/',
    'a space' => 'https://example.org/a b',
    'a new line' => "https://example.org/\nSet-Cookie:x",
    'nothing' => '',
    'too long' => 'https://example.org/' . str_repeat('a', 240),
] as $what => $bad) {
    check(AppSignIn::webLoginReturn($bad, $root) === null, "a login link may not lead to $what");
}
$sub = 'https://example.org/joomla/';
check(AppSignIn::webLoginReturn('https://example.org/joomla/index.php?option=com_ra_events', $sub) !== null, 'a site in a folder allows its own pages');
check(AppSignIn::webLoginReturn('https://example.org/joomla', $sub) !== null, 'and its folder without the slash');
check(AppSignIn::webLoginReturn('https://example.org/other/', $sub) === null, 'but not the rest of the host');
check(AppSignIn::webLoginReturn('https://example.org/joomla/administrator/', $sub) === null, 'nor its administrator');

$web = ['code_challenge' => AppSignIn::WEBLOGIN_MARKER, 'redirect_uri' => $event, 'client_id' => 'ramblers-tools-ios',
    'expires' => '2026-11-14 12:01:00'];
check(AppSignIn::webLoginCodeProblem($web, $now) === null, 'a fresh website login code works');
check(AppSignIn::webLoginCodeProblem($web, $now->modify('+61 seconds')) === 'expired', 'but not after 60 seconds');
check(AppSignIn::codeProblem($web, ['client_id' => 'ramblers-tools-ios', 'redirect_uri' => $event, 'code_verifier' => $verifier], $now) === 'kind',
        'a website login code can never be swapped for a token');
check(AppSignIn::webLoginCodeProblem(['code_challenge' => $challenge] + $web, $now) === 'kind', 'and a sign-in code never logs anyone in to the website');
// 4.7.1: a website session started from the app stays out of the account pages.
check(AppSignIn::appLoginMayUse('com_ra_events', 'booking.save', ''), 'an app login can book an event');
check(AppSignIn::appLoginMayUse('com_content', '', 'article'), 'and see pages');
check(AppSignIn::appLoginMayUse('com_users', 'user.logout', ''), 'and log out');
check(AppSignIn::appLoginMayUse('com_users', 'User.Login', ''), 'and log in properly, whatever the case');
check(AppSignIn::appLoginMayUse('com_users', 'captive.validate', ''), 'and answer the two-factor prompt');
check(AppSignIn::appLoginMayUse('com_users', '', 'captive'), 'and see it');
check(AppSignIn::appLoginMayUse('com_users', '', 'login'), 'and see the login page');
foreach ([
    'the profile form' => ['', 'profile'], 'saving the profile (email, password)' => ['profile.save', ''],
    'two-factor methods' => ['', 'methods'], 'adding a two-factor method' => ['method.save', ''],
    'turning two-factor off' => ['methods.disable', ''], 'password reset' => ['reset.confirm', ''],
    'a made-up task' => ['user.anything', ''],
] as $what => [$task, $view]) {
    check(!AppSignIn::appLoginMayUse('com_users', $task, $view), "an app login can't use $what");
}
check(!AppSignIn::appLoginMayUse(' COM_USERS ', '', 'profile'), 'whatever the case of the component');
// 4.7.2: the administrator and API however the path is written, and printable ASCII only.
foreach ([
    'the administrator after two slashes' => 'https://example.org//administrator/',
    'the administrator after three slashes' => 'https://example.org///administrator/index.php',
    'the administrator after an encoded slash' => 'https://example.org/%2fadministrator/',
    'the API after two slashes' => 'https://example.org//api/index.php/v1/users',
    'the administrator with an encoded backslash' => 'https://example.org/administrator%5c',
    'the administrator after an encoded backslash' => 'https://example.org/%5cadministrator/',
    'dot segments with an encoded backslash' => 'https://example.org/events/..%5cadministrator/',
    'an encoded new line' => 'https://example.org/a%0ab',
    'a line separator (U+2028)' => "https://example.org/a\u{2028}b",
    'a no-break space' => "https://example.org/a\u{00A0}b",
    'a user name that looks like the host' => 'https://example.org@evil.example/',
    'a tab' => "https://example.org/a\tb",
] as $what => $bad) {
    check(AppSignIn::webLoginReturn($bad, $root) === null, "a login link may not lead to $what");
}
check(AppSignIn::webLoginReturn('https://example.org/joomla//administrator/', $sub) === null, 'nor a folder site\'s administrator after two slashes');
check(AppSignIn::webLoginReturn('https://example.org/joomla/%2Fapi/', $sub) === null, 'nor its API after an encoded slash');
$long = 'https://example.org/' . str_repeat('a', AppSignIn::WEBLOGIN_RETURN_MAX - 20);
check(strlen($long) === 255 && AppSignIn::webLoginReturn($long, $root) === $long, 'an address of 255 characters is allowed');
check(AppSignIn::webLoginReturn($long . 'a', $root) === null, 'but not 256');
check(AppSignIn::webLoginReturn('HTTPS://example.org/events/', $root) !== null, 'the scheme may be in capitals');
check(AppSignIn::webLoginReturn('https://example.org/administrators-guide.html', $root) !== null, 'a page whose name starts with "administrator" is fine');
check(AppSignIn::webLoginReturn('https://example.org/events//christmas.html', $root) !== null, 'and so are repeated slashes elsewhere');

check(AppSignIn::requestString('abc') === 'abc', 'a single value is taken');
check(AppSignIn::requestString(null) === '', 'a missing value is empty');
check(AppSignIn::requestString(['abc']) === null, 'a list (code[]=...) is refused');
check(AppSignIn::requestString(42) === null, 'and so is anything else that is not a string');

check(AppSignIn::webLoginMemberProblem(0, '', '2026-11-01 10:00:00') === null, 'a member may be logged in from the app');
check(AppSignIn::webLoginMemberProblem(0, 'a1b2c3', '2026-11-01 10:00:00') === null, 'even with a password reset in progress');
check(AppSignIn::webLoginMemberProblem(1, '', '2026-11-01 10:00:00') === 'blocked', 'but not when blocked');
check(AppSignIn::webLoginMemberProblem(0, 'a1b2c3', null) === 'not_activated', 'nor an account never activated');
check(AppSignIn::webLoginMemberProblem(0, 'a1b2c3', '0000-00-00 00:00:00') === 'not_activated', 'with a zero last visit either');
check(AppSignIn::webLoginMemberProblem(0, '', null) === null, 'an activated account that has never visited is fine');

check(AppSignIn::webLinkAccountProblem(false, false) === null, 'a member may have a website login link');
check(AppSignIn::webLinkAccountProblem(true, false) === 'admin', 'an administrator account may not');
check(AppSignIn::webLinkAccountProblem(false, true) === 'reset', 'nor one that must set a new password');
check(AppSignIn::webLinkAccountProblem(true, true) === 'admin', 'administrator comes first');

check(AppSignIn::webLoginSituation(0, true, 7) === 'guest', 'nobody logged in: the member can continue');
check(AppSignIn::webLoginSituation(7, false, 7) === 'same', 'the member already logged in');
check(AppSignIn::webLoginSituation(8, false, 7) === 'other', 'someone else logged in is never swapped');
check(AppSignIn::webLoginSituation(8, true, 7) === 'guest', 'a guest with a stale id is a guest');

$signIn = ['user_id' => 7, 'created' => '2026-11-01 12:00:00', 'last_used' => '2026-11-14 11:00:00', 'revoked' => null, 'block' => 0];
check(AppSignIn::webLoginSessionProblem($signIn, 7, $now) === null, 'a website session from a working app sign-in carries on');
check(AppSignIn::webLoginSessionProblem(null, 7, $now) === 'gone', 'it ends when the sign-in is gone');
check(AppSignIn::webLoginSessionProblem(['revoked' => '2026-11-14 11:30:00'] + $signIn, 7, $now) === 'revoked', 'or removed');
check(AppSignIn::webLoginSessionProblem(['last_used' => '2026-05-01 12:00:00', 'created' => '2026-05-01 12:00:00'] + $signIn, 7, $now) === 'expired', 'or no longer works');
check(AppSignIn::webLoginSessionProblem(['block' => 1] + $signIn, 7, $now) === 'blocked', 'or the member is blocked');
check(AppSignIn::webLoginSessionProblem($signIn, 8, $now) === 'user', 'or the sign-in is someone else\'s');
echo "All passed\n";
