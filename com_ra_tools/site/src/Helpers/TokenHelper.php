<?php

/**
 * Encrypted tokens that carry a user id, function code, reference id and extra id,
 * for use in links sent to users (e.g. event bookings).
 *
 * The secret key is held in #__ra_control (record_type = 1).
 *
 * 26/11/26 CB Created: encodeToken, decodeToken and their dependencies moved from ToolsHelper
 * 26/11/26 CB loadTokenKey: never generate a key after a failed read, never overwrite an existing key
 * 26/11/26 CB stdClass instead of CMSObject, createQuery instead of getQuery(true) (J7)
 */

namespace Ramblers\Component\Ra_tools\Site\Helpers;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Ramblers\Component\Ra_tools\Site\Helpers\ToolsHelper;

class TokenHelper {

    public $error;
    protected $toolsHelper;

    public function __construct() {
        $this->toolsHelper = new ToolsHelper;
    }

    private function base64UrlDecode($value) {
        $value = strtr($value, '-_', '+/');
        $padding = strlen($value) % 4;

        if ($padding > 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        return base64_decode($value, true);
    }

    private function base64UrlEncode($value) {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function buildCompactTokenPayload($functionCode, $userId, $referenceId, $extraId, $issuedAt) {
        $segments = array(
            $this->encodeTokenSegment($userId),
            $this->encodeTokenSegment($referenceId),
            $this->encodeTokenSegment($extraId),
            $this->encodeTokenSegment($issuedAt),
        );

        foreach ($segments as $segment) {
            if ($segment === false) {
                $this->error = 'Unable to encode token payload';
                return false;
            }
        }

        return (string) $functionCode . implode('', $segments);
    }

    public function decodeToken($token) {
        /*
          This takes as input an string of ASCII characters that has been created
          by function encode.

          It returns a standard Joomla object with five constituents:
          user_id
          function_code
          reference_id
          extra_id
          num_days - integer for the number of days that have elapsed since the
          token was generated

          If for any reason it cannot decrypt the token, it will return false
         */

        if (!is_string($token) || trim($token) === '') {
            return false;
        }

        $binary = $this->base64UrlDecode($token);

        if ($binary === false || strlen($binary) < 2) {
            return false;
        }

        $key = $this->loadTokenKey(false);

        if ($key === false) {
            return false;
        }

        $method = substr($binary, 0, 1);
        $payload = substr($binary, 1);
        $plaintext = false;

        if ($method === 'S' && function_exists('sodium_crypto_secretbox_open')) {
            if (strlen($payload) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
                return false;
            }

            $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $ciphertext = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $key);
        } elseif ($method === 'O' && function_exists('openssl_decrypt')) {
            if (strlen($payload) <= 28) {
                return false;
            }

            $nonce = substr($payload, 0, 12);
            $tag = substr($payload, 12, 16);
            $ciphertext = substr($payload, 28);
            $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        }

        if ($plaintext === false) {
            return false;
        }

        $details = $this->parseCompactTokenPayload($plaintext);

        if ($details === false) {
            return false;
        }

        $result = new \stdClass;
        $result->user_id = (int) $details->user_id;
        $result->function_code = (string) $details->function_code;
        $result->reference_id = (int) $details->reference_id;
        $result->extra_id = (int) $details->extra_id;
        $result->num_days = max(0, (int) floor((time() - (int) $details->issued_at) / 86400));

        return $result;
    }

    /*
      This function takes four parameters:
      $user_id refers to the id of the record in #_users for a particular User
      $function_code is a two digit code
      $reference_id refers to the id of a project-specific table
      $extra_id is included for future proofing

      It returns a securely encrypted string of ASCII characters that encapsulate the four input
      values, plus the date of encryption

      If the value supplied for user_id is zero, the function uses the value of the current user
     */

    private function decodeTokenSegment($payload, &$pointer) {
        if ($pointer >= strlen($payload)) {
            return false;
        }

        $lengthToken = strtoupper(substr($payload, $pointer, 1));

        if (!ctype_digit($lengthToken) && ($lengthToken < 'A' || $lengthToken > 'Z')) {
            return false;
        }

        $length = (int) base_convert($lengthToken, 36, 10);
        $pointer++;

        if ($length < 1 || ($pointer + $length) > strlen($payload)) {
            return false;
        }

        $value = substr($payload, $pointer, $length);

        if (!ctype_digit($value)) {
            return false;
        }

        $pointer += $length;
        return $value;
    }

    public function encodeToken($user_id, $function_code, $reference_id, $extra_id = 0) {
        $userId = (int) $user_id;

        if ($userId === 0) {
            $userId = (int) Factory::getApplication()->getIdentity()->id;
        }

        $plaintext = $this->buildCompactTokenPayload(
                str_pad((string) $function_code, 2, '0', STR_PAD_LEFT),
                $userId,
                (int) $reference_id,
                (int) $extra_id,
                time()
        );

        if ($plaintext === false) {
            return false;
        }

        $key = $this->loadTokenKey();

        if ($key === false) {
            return false;
        }

        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $key);
            return $this->base64UrlEncode('S' . $nonce . $ciphertext);
        }

        if (function_exists('openssl_encrypt')) {
            $nonce = random_bytes(12);
            $tag = '';
            $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

            if ($ciphertext === false) {
                $this->error = 'Unable to encrypt token payload';
                return false;
            }

            return $this->base64UrlEncode('O' . $nonce . $tag . $ciphertext);
        }

        $this->error = 'No supported encryption extension available';
        return false;
    }

    private function encodeTokenSegment($value) {
        $digits = (string) (int) $value;
        $length = strlen($digits);

        if ($length > 35) {
            $this->error = 'Token value exceeds supported length';
            return false;
        }

        return strtoupper(base_convert((string) $length, 10, 36)) . $digits;
    }

    /*
      Returns the binary secret key, or false (with $this->error set).

      A new key is generated only when the key has been read successfully and
      found to be missing. If the read itself fails (e.g. a database hiccup) no
      key is generated, so an existing key can never be replaced and tokens
      already issued remain valid.
     */
    public function loadTokenKey($generateIfMissing = true) {
        $configuredKey = $this->readTokenKey();

        if ($configuredKey === false) {
            if (!$this->tokenTableMissing()) {
                $error = 'Unable to read token key from #__ra_control: ' . $this->error;
                $this->toolsHelper->createLog('RA tools', '27', '0', $error);
                $this->error = $error;
                return false;
            }
            // Table does not exist (install SQL did not run), so there is genuinely no key
            $configuredKey = '';
        }

        if ($configuredKey !== '') {
            return $this->normaliseTokenKey($configuredKey);
        }

        if (!$generateIfMissing) {
            $error = 'Token secret key is not configured';
            $this->toolsHelper->createLog('RA tools', '27', '0', $error);
            $this->error = $error;
            return false;
        }

        $inserted = $this->persistTokenKey(base64_encode(random_bytes(32)));

        if ($inserted === false) {
            $error = 'Unable to store token key in #__ra_control';
            $this->toolsHelper->createLog('RA tools', '27', '0', $error);
            $this->error = $error;
            return false;
        }

        // Read back whatever is stored: if another request saved a key first,
        // the insert was ignored and both requests use that key
        $storedKey = $this->readTokenKey();

        if ($storedKey === false || $storedKey === '') {
            $error = 'Unable to read back token key from #__ra_control';
            $this->toolsHelper->createLog('RA tools', '27', '0', $error);
            $this->error = $error;
            return false;
        }

        if ($inserted === 1) {
            $this->toolsHelper->createLog('RA tools', '26', '0', 'Generated new token key');
        }

        return $this->normaliseTokenKey($storedKey);
    }

    /*
      Returns the stored key as a string ('' if there is no key),
      or false if the database could not be read
     */
    private function readTokenKey() {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
                ->select($db->quoteName('key_value'))
                ->from($db->quoteName('#__ra_control'))
                ->where($db->quoteName('record_type') . ' = 1');

        try {
            $db->setQuery($query);
            return trim((string) $db->loadResult());
        } catch (\Exception $ex) {
            $this->error = $ex->getCode() . ' ' . $ex->getMessage();
            return false;
        }
    }

    /*
      True only if the database confirms that #__ra_control does not exist.
      If the table list cannot be read, returns false so no key is generated.
     */
    private function tokenTableMissing() {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        try {
            $tables = $db->getTableList();
        } catch (\Exception $ex) {
            return false;
        }

        return !in_array($db->getPrefix() . 'ra_control', $tables, true);
    }

    private function normaliseTokenKey($configuredKey) {
        $binaryKey = base64_decode($configuredKey, true);

        if ($binaryKey !== false && strlen($binaryKey) === 32) {
            return $binaryKey;
        }

        return hash('sha256', $configuredKey, true);
    }

    private function parseCompactTokenPayload($payload) {
        if (!is_string($payload) || strlen($payload) < 6) {
            return false;
        }

        $functionCode = substr($payload, 0, 2);

        if (!ctype_digit($functionCode)) {
            return false;
        }

        $pointer = 2;
        $userId = $this->decodeTokenSegment($payload, $pointer);
        $referenceId = $this->decodeTokenSegment($payload, $pointer);
        $extraId = $this->decodeTokenSegment($payload, $pointer);
        $issuedAt = $this->decodeTokenSegment($payload, $pointer);

        if ($userId === false || $referenceId === false || $extraId === false || $issuedAt === false || $pointer !== strlen($payload)) {
            return false;
        }

        $details = new \stdClass;
        $details->user_id = (int) $userId;
        $details->function_code = $functionCode;
        $details->reference_id = (int) $referenceId;
        $details->extra_id = (int) $extraId;
        $details->issued_at = (int) $issuedAt;

        return $details;
    }

    /*
      Stores the key only if none is present (never overwrites an existing key).
      Returns 1 if this call stored the key, 0 if a key was already present,
      or false on error.
     */
    private function persistTokenKey($generatedKey) {
        $createTable = 'CREATE TABLE IF NOT EXISTS `#__ra_control` ('
                . '`record_type` INT NOT NULL,'
                . '`key_value` VARCHAR(255) NOT NULL,'
                . 'PRIMARY KEY (`record_type`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci';

        if (!$this->toolsHelper->executeCommand($createTable)) {
            return false;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $sql = 'INSERT IGNORE INTO ' . $db->quoteName('#__ra_control')
                . ' (' . $db->quoteName('record_type') . ', ' . $db->quoteName('key_value') . ')'
                . ' VALUES (1, ' . $db->quote($generatedKey) . ')';

        try {
            $db->setQuery($sql);
            $db->execute();
            if ($db->getAffectedRows() > 0) {
                return 1;
            }

            // A row exists: fill it in only if its key is blank
            $sql = 'UPDATE ' . $db->quoteName('#__ra_control')
                    . ' SET ' . $db->quoteName('key_value') . ' = ' . $db->quote($generatedKey)
                    . ' WHERE ' . $db->quoteName('record_type') . ' = 1'
                    . ' AND TRIM(' . $db->quoteName('key_value') . ') = ' . $db->quote('');
            $db->setQuery($sql);
            $db->execute();
            return $db->getAffectedRows() > 0 ? 1 : 0;
        } catch (\Exception $ex) {
            $this->error = $ex->getCode() . ' ' . $ex->getMessage();
            return false;
        }
    }

}
