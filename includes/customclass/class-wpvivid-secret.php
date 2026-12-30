<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

final class WPvivid_Secret
{
    private static function key()
    {
        if (!function_exists('wp_salt') || !function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
            throw new RuntimeException('Credential encryption is unavailable.');
        }
        if (!defined('AUTH_KEY') || !defined('AUTH_SALT') || !is_string(AUTH_KEY) || !is_string(AUTH_SALT) || strlen(AUTH_KEY) < 32 || strlen(AUTH_SALT) < 32 || AUTH_KEY === 'put your unique phrase here' || AUTH_SALT === 'put your unique phrase here') {
            throw new RuntimeException('Credential encryption requires secure AUTH_KEY and AUTH_SALT in wp-config.php.');
        }
        $salt = wp_salt('auth');
        if (!is_string($salt) || strlen($salt) < 32) {
            throw new RuntimeException('Credential encryption key is unavailable.');
        }
        return hash_hmac('sha256', 'wpvivid-remote-secret-v1', $salt, true);
    }

    public static function encrypt($secret, $context)
    {
        $nonce = random_bytes(12);
        $tag = '';
        $encrypted = openssl_encrypt($secret, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $nonce, $tag, $context, 16);
        if (!is_string($encrypted) || strlen($tag) !== 16) {
            throw new RuntimeException('Credential encryption failed.');
        }
        return base64_encode($nonce . $tag . $encrypted);
    }

    public static function read($options, $field, $context)
    {
        $value = isset($options[$field]) ? $options[$field] : null;
        if (!is_string($value)) {
            throw new RuntimeException('Remote credential is missing. Please re-enter it in the storage settings.');
        }
        $version = isset($options['is_encrypt']) ? (string) $options['is_encrypt'] : '0';
        if ($version === '0' || $version === '') {
            return $value;
        }
        if ($version === '1') {
            $decoded = base64_decode($value);
            if ($decoded !== false) return $decoded;
        } elseif ($version === '2') {
            $key = self::key();
            $data = base64_decode($value, true);
            if (is_string($data) && strlen($data) >= 28) {
                $plain = openssl_decrypt(substr($data, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16), $context);
                if (is_string($plain)) return $plain;
            }
        }
        throw new RuntimeException('Remote credential cannot be decrypted. The site salts may have changed or the credential may be damaged. Please re-enter it in the storage settings.');
    }
}
