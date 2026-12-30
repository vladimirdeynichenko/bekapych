<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

class WPvivid_Yandex_CAS_Environment_Exception extends RuntimeException {}
class WPvivid_Yandex_CAS_Unreadable_Exception extends RuntimeException {}

/** Standalone single-record store. Do not mix with the legacy token store. */
final class WPvivid_Yandex_CAS_Token_Store
{
    const OPTION = 'wpvivid_yandex_cas_token';
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    private function key()
    {
        if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt') || !function_exists('wp_salt') || !defined('OPENSSL_RAW_DATA')) {
            throw new WPvivid_Yandex_CAS_Environment_Exception('Credential encryption unavailable.');
        }
        $salt = wp_salt('auth');
        if (!is_string($salt) || strlen($salt) < 32) {
            throw new WPvivid_Yandex_CAS_Environment_Exception('Credential key unavailable.');
        }
        $key = hash_hmac('sha256', 'wpvivid-yandex-cas-token-v1', $salt, true);
        $tag = '';
        $nonce = str_repeat("\0", 12);
        $probe_key = hash_hmac('sha256', 'environment-probe', $key, true);
        $probe = @openssl_encrypt('probe', 'aes-256-gcm', $probe_key, OPENSSL_RAW_DATA, $nonce, $tag, 'probe', 16);
        if (!is_string($probe) || strlen($tag) !== 16 || @openssl_decrypt($probe, 'aes-256-gcm', $probe_key, OPENSSL_RAW_DATA, $nonce, $tag, 'probe') !== 'probe') {
            throw new WPvivid_Yandex_CAS_Environment_Exception('Credential encryption unavailable.');
        }
        return $key;
    }

    public function check_environment()
    {
        $this->key();
    }

    private function decode($raw)
    {
        $record = json_decode($raw, true);
        if (!is_array($record) || !isset($record['version'], $record['revision'], $record['state']) || $record['version'] !== 1 || !is_int($record['revision']) || $record['revision'] < 1 || !in_array($record['state'], array('active', 'disabled'), true)) {
            throw new WPvivid_Yandex_CAS_Unreadable_Exception('Invalid credential record.');
        }
        if ($record['state'] === 'disabled') {
            if (count($record) !== 3) {
                throw new WPvivid_Yandex_CAS_Unreadable_Exception('Invalid credential record.');
            }
            return $record;
        }
        if (count($record) !== 6 || !isset($record['nonce'], $record['tag'], $record['ciphertext']) || !is_string($record['nonce']) || !is_string($record['tag']) || !is_string($record['ciphertext'])) {
            throw new WPvivid_Yandex_CAS_Unreadable_Exception('Invalid credential record.');
        }
        $nonce = base64_decode($record['nonce'], true);
        $tag = base64_decode($record['tag'], true);
        $ciphertext = base64_decode($record['ciphertext'], true);
        if (!is_string($nonce) || strlen($nonce) !== 12 || !is_string($tag) || strlen($tag) !== 16 || !is_string($ciphertext) || strlen($ciphertext) < 1 || strlen($ciphertext) > 4096) {
            throw new WPvivid_Yandex_CAS_Unreadable_Exception('Invalid credential record.');
        }
        $key = $this->key();
        $token = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, self::OPTION . ':' . $record['revision']);
        if (!is_string($token) || !preg_match('/\A[\x21-\x7e]{1,4096}\z/D', $token)) {
            throw new WPvivid_Yandex_CAS_Unreadable_Exception('Credential decryption failed.');
        }
        $record['token'] = $token;
        return $record;
    }

    /** Returns exact stored bytes for explicit recovery, or null if absent. Never uses the options cache. */
    public function read_raw()
    {
        try {
            $sql = $this->db->prepare("SELECT option_value FROM {$this->db->options} WHERE option_name = %s", self::OPTION);
            if (!is_string($sql)) {
                throw new RuntimeException();
            }
            $raw = $this->db->get_var($sql);
            if (!empty($this->db->last_error) || ($raw !== null && !is_string($raw))) {
                throw new RuntimeException();
            }
        } catch (Throwable $e) {
            throw new RuntimeException('Credential read failed.');
        }
        return $raw === null ? null : array('raw' => $raw);
    }

    /** Returns an opaque snapshot, or null if absent. Never uses the options cache. */
    public function read()
    {
        $snapshot = $this->read_raw();
        if ($snapshot === null) {
            return null;
        }
        return $this->decode_snapshot($snapshot);
    }

    /** Decode the exact snapshot already read, without another database query. */
    public function decode_snapshot($snapshot)
    {
        if (!is_array($snapshot) || !isset($snapshot['raw']) || !is_string($snapshot['raw'])) {
            throw new InvalidArgumentException('Invalid credential snapshot.');
        }
        $raw = $snapshot['raw'];
        $record = $this->decode($raw);
        return array('raw' => $raw, 'revision' => $record['revision'], 'state' => $record['state'], 'token' => isset($record['token']) ? $record['token'] : null);
    }

    /** Null snapshot means create-only; otherwise pass the exact snapshot returned by read(). */
    public function write($snapshot, $token)
    {
        if ($snapshot !== null && (!is_array($snapshot) || !isset($snapshot['raw']) || !is_string($snapshot['raw']))) {
            throw new InvalidArgumentException('Invalid credential snapshot.');
        }
        if ($token !== null && (!is_string($token) || !preg_match('/\A[\x21-\x7e]{1,4096}\z/D', $token))) {
            throw new InvalidArgumentException('Invalid credential token.');
        }
        if ($snapshot === null && $token === null) {
            throw new InvalidArgumentException('Cannot create a disabled credential.');
        }
        $this->check_environment();
        $revision = 1;
        if ($snapshot !== null) {
            $old = $this->decode($snapshot['raw']);
            if ($old['revision'] === PHP_INT_MAX) {
                throw new RuntimeException('Credential revision exhausted.');
            }
            $revision = $old['revision'] + 1;
        }
        return $this->write_record($snapshot, $token, $revision);
    }

    /** Explicitly replace or disable an unreadable snapshot, conditional on its exact bytes. */
    public function recover($snapshot, $token)
    {
        if (!is_array($snapshot) || !isset($snapshot['raw']) || !is_string($snapshot['raw'])) {
            throw new InvalidArgumentException('Invalid credential snapshot.');
        }
        if ($token !== null && (!is_string($token) || !preg_match('/\A[\x21-\x7e]{1,4096}\z/D', $token))) {
            throw new InvalidArgumentException('Invalid credential token.');
        }
        $this->check_environment();
        try {
            $this->decode($snapshot['raw']);
        } catch (WPvivid_Yandex_CAS_Unreadable_Exception $e) {
            // Corrupt metadata cannot provide a trustworthy revision; use a fresh one.
            return $this->write_record($snapshot, $token, random_int(1, PHP_INT_MAX - 1));
        }
        throw new InvalidArgumentException('Credential snapshot is readable.');
    }

    private function write_record($snapshot, $token, $revision)
    {
        $record = array('version' => 1, 'revision' => $revision, 'state' => $token === null ? 'disabled' : 'active');
        if ($token !== null) {
            $nonce = random_bytes(12);
            $tag = '';
            $key = $this->key();
            $ciphertext = openssl_encrypt($token, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, self::OPTION . ':' . $revision, 16);
            if (!is_string($ciphertext) || strlen($tag) !== 16) {
                throw new RuntimeException('Credential encryption failed.');
            }
            $record['nonce'] = base64_encode($nonce);
            $record['tag'] = base64_encode($tag);
            $record['ciphertext'] = base64_encode($ciphertext);
        }
        $raw = json_encode($record);
        if (!is_string($raw)) {
            throw new RuntimeException('Credential encoding failed.');
        }
        try {
            if ($snapshot === null) {
                // The unique option_name index resolves simultaneous create attempts.
                $sql = $this->db->prepare("INSERT INTO {$this->db->options} (option_name, option_value, autoload) SELECT %s, %s, 'no' WHERE NOT EXISTS (SELECT 1 FROM {$this->db->options} WHERE option_name = %s)", self::OPTION, $raw, self::OPTION);
            } else {
                $sql = $this->db->prepare("UPDATE {$this->db->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s", $raw, self::OPTION, $snapshot['raw']);
            }
            if (!is_string($sql)) {
                return 'unknown';
            }
            $result = $this->db->query($sql);
            if (!empty($this->db->last_error)) {
                return 'unknown';
            }
            if ($result === 0) {
                return 'conflict';
            }
            return $result === 1 ? 'success' : 'unknown';
        } catch (Throwable $e) {
            return 'unknown';
        }
    }
}
