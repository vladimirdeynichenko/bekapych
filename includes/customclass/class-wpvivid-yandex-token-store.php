<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

/** Stores Yandex credentials separately from WPvivid's backup metadata. */
final class WPvivid_Yandex_Token_Store
{
    const PREFIX = 'wpvivid_yandex_token_';

    private static function key()
    {
        if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt') || !function_exists('wp_salt')) {
            throw new RuntimeException('Yandex credential encryption is unavailable.');
        }
        $salt = wp_salt('auth');
        if (!is_string($salt) || strlen($salt) < 32) {
            throw new RuntimeException('Yandex credential encryption key is unavailable.');
        }
        return hash_hmac('sha256', 'wpvivid-yandex-token-v1', $salt, true);
    }

    private static function option_name($id)
    {
        if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/D', $id)) {
            throw new InvalidArgumentException('Invalid Yandex credential identifier.');
        }
        return self::PREFIX . $id;
    }

    /** Create a fresh identifier; no token or ciphertext belongs in remote options. */
    public static function create($token)
    {
        if (!is_string($token) || !preg_match('/\A[\x21-\x7e]{1,4096}\z/D', $token)) {
            throw new InvalidArgumentException('Invalid Yandex token.');
        }
        $key = self::key();
        $id = bin2hex(random_bytes(16));
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($token, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $id, 16);
        if (!is_string($ciphertext) || strlen($tag) !== 16) {
            throw new RuntimeException('Yandex credential encryption failed.');
        }
        $record = array('version' => 1, 'nonce' => base64_encode($nonce), 'tag' => base64_encode($tag), 'ciphertext' => base64_encode($ciphertext));
        if (!add_option(self::option_name($id), $record, '', 'no')) {
            throw new RuntimeException('Yandex credential could not be stored.');
        }
        if (get_option(self::option_name($id), false) !== $record) {
            throw new RuntimeException('Yandex credential storage could not be confirmed.');
        }
        return $id;
    }

    public static function get($id)
    {
        $record = get_option(self::option_name($id), false);
        if (!is_array($record) || !isset($record['version'], $record['nonce'], $record['tag'], $record['ciphertext']) || $record['version'] !== 1 || !is_string($record['nonce']) || !is_string($record['tag']) || !is_string($record['ciphertext'])) {
            throw new RuntimeException('Yandex credential is missing or invalid.');
        }
        $nonce = base64_decode($record['nonce'], true);
        $tag = base64_decode($record['tag'], true);
        $ciphertext = base64_decode($record['ciphertext'], true);
        if (!is_string($nonce) || strlen($nonce) !== 12 || !is_string($tag) || strlen($tag) !== 16 || !is_string($ciphertext) || strlen($ciphertext) < 1 || strlen($ciphertext) > 4096) {
            throw new RuntimeException('Yandex credential is missing or invalid.');
        }
        $token = openssl_decrypt($ciphertext, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $nonce, $tag, $id);
        if (!is_string($token) || !preg_match('/\A[\x21-\x7e]{1,4096}\z/D', $token)) {
            throw new RuntimeException('Yandex credential cannot be decrypted.');
        }
        return $token;
    }

    public static function delete($id)
    {
        return delete_option(self::option_name($id));
    }
}
