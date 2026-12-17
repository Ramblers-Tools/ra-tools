<?php

/**
 * Keeps the Ramblers Tools app's sign-in codes and tokens in the database. Only SHA-256 hashes
 * of codes and tokens are stored, never the values themselves. See AppSignIn for the rules.
 *
 * Tables: #__ra_app_codes, #__ra_app_tokens and #__ra_app_attempts (install.mysql.utf8.sql).
 *
 * 14/11/26 RH Created
 * 18/11/26 RH Tokens carry a scope; tokenFor() returns it for AppToken.
 * 17/12/26 RH One-time website login codes (createWebLoginCode), kept with the sign-in codes and
 *             told apart by AppSignIn::WEBLOGIN_MARKER. tokenFor() also returns the client_id.
 * 17/12/26 RH 4.7.2 Website login codes keep the app sign-in (token_id) they came from, and revoking
 *             a sign-in deletes its unused ones; peekCode(); webLoginSessionProblem() for the system
 *             plugin; allowTry() takes any key (an IP address, or 'tok:<id>'); tokenFor() returns the id.
 */

namespace Ramblers\Component\Ra_tools\Site\Helpers;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

class AppSignInStore {

    private $db;

    public function __construct(?DatabaseInterface $db = null) {
        $this->db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
    }

    private static function now(): string {
        return gmdate('Y-m-d H:i:s');
    }

    /** Makes a one-time code for a member who has allowed the app. Returns the code. */
    public function createCode(int $userId, string $clientId, string $challenge): string {
        $this->removeOldCodes();
        $code = AppSignIn::newSecret();
        $row = (object) [
                    'code_hash' => AppSignIn::hash($code),
                    'user_id' => $userId,
                    'code_challenge' => $challenge,
                    'redirect_uri' => AppSignIn::REDIRECT_URI,
                    'client_id' => $clientId,
                    'created' => self::now(),
                    'expires' => gmdate('Y-m-d H:i:s', time() + AppSignIn::CODE_SECONDS),
        ];
        $this->db->insertObject('#__ra_app_codes', $row);
        return $code;
    }

    /**
     * Makes a one-time code that logs the member in to this website and then opens $returnUrl
     * (already checked with AppSignIn::webLoginReturn). $tokenId is the app sign-in that asked for
     * it: revoking that sign-in deletes the code, and ends the website session it starts.
     * Returns the code.
     */
    public function createWebLoginCode(int $userId, string $clientId, string $returnUrl, int $tokenId): string {
        $this->removeOldCodes();
        $code = AppSignIn::newSecret();
        $row = (object) [
                    'code_hash' => AppSignIn::hash($code),
                    'user_id' => $userId,
                    'code_challenge' => AppSignIn::WEBLOGIN_MARKER,
                    'redirect_uri' => $returnUrl,
                    'client_id' => $clientId,
                    'created' => self::now(),
                    'expires' => gmdate('Y-m-d H:i:s', time() + AppSignIn::CODE_SECONDS),
                    'token_id' => $tokenId,
        ];
        $this->db->insertObject('#__ra_app_codes', $row);
        return $code;
    }

    /** Finds a code without using it up (the website login's confirm page). Null if there's none. */
    public function peekCode(string $code): ?array {
        $hash = AppSignIn::hash($code);
        $query = $this->db->getQuery(true)
                ->select('*')
                ->from($this->db->quoteName('#__ra_app_codes'))
                ->where($this->db->quoteName('code_hash') . ' = :hash')
                ->bind(':hash', $hash);
        $row = $this->db->setQuery($query)->loadAssoc();
        return $row ?: null;
    }

    /** Finds a code and deletes it, so it can only be used once. Null if there's no such code. */
    public function takeCode(string $code): ?array {
        $hash = AppSignIn::hash($code);
        $query = $this->db->getQuery(true)
                ->select('*')
                ->from($this->db->quoteName('#__ra_app_codes'))
                ->where($this->db->quoteName('code_hash') . ' = :hash')
                ->bind(':hash', $hash);
        $row = $this->db->setQuery($query)->loadAssoc();
        if (!$row) {
            return null;
        }
        $delete = $this->db->getQuery(true)
                ->delete($this->db->quoteName('#__ra_app_codes'))
                ->where($this->db->quoteName('code_hash') . ' = :hash')
                ->bind(':hash', $hash);
        $this->db->setQuery($delete)->execute();
        // If another request took it at the same moment, only one of them deleted it.
        return $this->db->getAffectedRows() === 1 ? $row : null;
    }

    private function removeOldCodes(): void {
        $now = self::now();
        $query = $this->db->getQuery(true)
                ->delete($this->db->quoteName('#__ra_app_codes'))
                ->where($this->db->quoteName('expires') . ' < :now')
                ->bind(':now', $now);
        $this->db->setQuery($query)->execute();
    }

    /** Makes a token for a member. Returns the token. */
    public function createToken(int $userId, string $clientId, string $userAgent): string {
        $token = AppSignIn::newSecret();
        $row = (object) [
                    'token_hash' => AppSignIn::hash($token),
                    'user_id' => $userId,
                    'client_id' => $clientId,
                    'scope' => AppSignIn::SCOPES,
                    'user_agent' => mb_substr($userAgent, 0, 255),
                    'created' => self::now(),
                    'last_used' => self::now(),
        ];
        $this->db->insertObject('#__ra_app_tokens', $row);
        return $token;
    }

    /**
     * The member a token belongs to, if the token still works and the member isn't blocked.
     * Notes when it was last used.
     */
    public function userForToken(string $token): ?int {
        $row = $this->tokenFor($token);
        return $row === null ? null : $row['user_id'];
    }

    /**
     * A working token's id, member, scopes and app: ['id' => int, 'user_id' => int, 'scope' => string,
     * 'client_id' => string], or null when the
     * token is unknown, expired or revoked, or the member is blocked. Notes when it was last used.
     */
    public function tokenFor(string $token): ?array {
        if ($token === '') {
            return null;
        }
        $hash = AppSignIn::hash($token);
        $query = $this->db->getQuery(true)
                ->select(['t.id', 't.user_id', 't.scope', 't.client_id', 't.created', 't.last_used', 't.revoked', 'u.block'])
                ->from($this->db->quoteName('#__ra_app_tokens', 't'))
                ->join('INNER', $this->db->quoteName('#__users', 'u'), 'u.id = t.user_id')
                ->where('t.token_hash = :hash')
                ->bind(':hash', $hash);
        $row = $this->db->setQuery($query)->loadAssoc();
        if (!$row || (int) $row['block'] !== 0 || !AppSignIn::tokenUsable($row, new \DateTimeImmutable('now', new \DateTimeZone('UTC')))) {
            return null;
        }
        $now = self::now();
        $id = (int) $row['id'];
        $update = $this->db->getQuery(true)
                ->update($this->db->quoteName('#__ra_app_tokens'))
                ->set($this->db->quoteName('last_used') . ' = :now')
                ->where($this->db->quoteName('id') . ' = :id')
                ->bind(':now', $now)
                ->bind(':id', $id, ParameterType::INTEGER);
        $this->db->setQuery($update)->execute();
        return ['id' => $id, 'user_id' => (int) $row['user_id'], 'scope' => (string) $row['scope'], 'client_id' => (string) $row['client_id']];
    }

    /** Revokes one token, by its value (the app signing out). Returns the member, if any. */
    public function revokeToken(string $token): ?int {
        $hash = AppSignIn::hash($token);
        $query = $this->db->getQuery(true)
                ->select(['id', 'user_id'])
                ->from($this->db->quoteName('#__ra_app_tokens'))
                ->where($this->db->quoteName('token_hash') . ' = :hash')
                ->where($this->db->quoteName('revoked') . ' IS NULL')
                ->bind(':hash', $hash);
        $row = $this->db->setQuery($query)->loadAssoc();
        if (!$row) {
            return null;
        }
        $this->revoke((int) $row['user_id'], (int) $row['id']);
        return (int) $row['user_id'];
    }

    /** Revokes one of a member's sign-ins, or all of them when $id is null. */
    public function revoke(int $userId, ?int $id = null): int {
        if ($id === null) {
            // Signing out everywhere (or a password change) also cancels any sign-in that is
            // part way through, so a code issued just before can't still be swapped for a token.
            $codes = $this->db->getQuery(true)
                    ->delete($this->db->quoteName('#__ra_app_codes'))
                    ->where($this->db->quoteName('user_id') . ' = :user')
                    ->bind(':user', $userId, ParameterType::INTEGER);
            $this->db->setQuery($codes)->execute();
        } else {
            // Unused website login links from that sign-in go with it.
            $marker = AppSignIn::WEBLOGIN_MARKER;
            $codes = $this->db->getQuery(true)
                    ->delete($this->db->quoteName('#__ra_app_codes'))
                    ->where($this->db->quoteName('user_id') . ' = :user')
                    ->where($this->db->quoteName('code_challenge') . ' = :marker')
                    ->where($this->db->quoteName('token_id') . ' = :id')
                    ->bind(':user', $userId, ParameterType::INTEGER)
                    ->bind(':marker', $marker)
                    ->bind(':id', $id, ParameterType::INTEGER);
            $this->db->setQuery($codes)->execute();
        }
        $now = self::now();
        $query = $this->db->getQuery(true)
                ->update($this->db->quoteName('#__ra_app_tokens'))
                ->set($this->db->quoteName('revoked') . ' = :now')
                ->where($this->db->quoteName('user_id') . ' = :user')
                ->where($this->db->quoteName('revoked') . ' IS NULL')
                ->bind(':now', $now)
                ->bind(':user', $userId, ParameterType::INTEGER);
        if ($id !== null) {
            $query->where($this->db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);
        }
        $this->db->setQuery($query)->execute();
        return $this->db->getAffectedRows();
    }

    /** A member's sign-ins that still work, newest first, for their list on the site. */
    public function signIns(int $userId): array {
        $query = $this->db->getQuery(true)
                ->select(['id', 'client_id', 'user_agent', 'created', 'last_used', 'revoked'])
                ->from($this->db->quoteName('#__ra_app_tokens'))
                ->where($this->db->quoteName('user_id') . ' = :user')
                ->where($this->db->quoteName('revoked') . ' IS NULL')
                ->order($this->db->quoteName('created') . ' DESC')
                ->bind(':user', $userId, ParameterType::INTEGER);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return array_values(array_filter(
                        $this->db->setQuery($query)->loadAssocList(),
                        fn($row) => AppSignIn::tokenUsable($row, $now)
        ));
    }

    /**
     * Why a website session started from the app may not carry on (AppSignIn::webLoginSessionProblem),
     * or null if it may: the app sign-in it came from has to still work, for the same member, who
     * isn't blocked. Doesn't count as using the sign-in.
     */
    public function webLoginSessionProblem(int $tokenId, int $userId): ?string {
        $query = $this->db->getQuery(true)
                ->select(['t.user_id', 't.created', 't.last_used', 't.revoked', 'u.block'])
                ->from($this->db->quoteName('#__ra_app_tokens', 't'))
                ->join('INNER', $this->db->quoteName('#__users', 'u'), 'u.id = t.user_id')
                ->where('t.id = :id')
                ->bind(':id', $tokenId, ParameterType::INTEGER);
        $row = $this->db->setQuery($query)->loadAssoc();
        return AppSignIn::webLoginSessionProblem($row ?: null, $userId, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }

    /**
     * Counts a try from this address (or other key, such as 'tok:<id>' for one app sign-in).
     * Returns false once there have been too many in the last minute. The key is stored hashed.
     */
    public function allowTry(string $ip): bool {
        $hash = AppSignIn::hash('ra-app|' . $ip);
        $since = gmdate('Y-m-d H:i:s', time() - 60);
        $old = gmdate('Y-m-d H:i:s', time() - 3600);
        $cleanup = $this->db->getQuery(true)
                ->delete($this->db->quoteName('#__ra_app_attempts'))
                ->where($this->db->quoteName('created') . ' < :old')
                ->bind(':old', $old);
        $this->db->setQuery($cleanup)->execute();

        $query = $this->db->getQuery(true)
                ->select('COUNT(*)')
                ->from($this->db->quoteName('#__ra_app_attempts'))
                ->where($this->db->quoteName('ip_hash') . ' = :hash')
                ->where($this->db->quoteName('created') . ' >= :since')
                ->bind(':hash', $hash)
                ->bind(':since', $since);
        if ((int) $this->db->setQuery($query)->loadResult() >= AppSignIn::TRIES_PER_MINUTE) {
            return false;
        }
        // insertObject takes the row by reference, so it has to be a variable.
        $row = (object) ['ip_hash' => $hash, 'created' => self::now()];
        $this->db->insertObject('#__ra_app_attempts', $row);
        return true;
    }

    /** Notes a sign-in or sign-out in #__ra_logfile. Never with a code or token. */
    public function log(string $what, int $userId, string $message): void {
        try {
            $row = (object) [
                        'sub_system' => 'RA App',
                        'record_type' => mb_substr($what, 0, 2),
                        'ref' => (string) $userId,
                        'message' => mb_substr($message, 0, 250),
            ];
            $this->db->insertObject('#__ra_logfile', $row);
        } catch (\Throwable $e) {
            // Logging must never stop a sign-in.
        }
    }
}
