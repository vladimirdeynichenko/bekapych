<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

/**
 * Offline validation only. The domain whitelist must be verified against the real API.
 * Transport must resolve and pin a public IP, disable proxies, verify TLS and the
 * hostname, and disable redirects or validate and pin every redirect separately.
 */
final class WPvivid_Yandex_Transfer_URL
{
    /** Return the lowercase hostname, never the signed URL. */
    public static function validate($url)
    {
        if (!is_string($url) || $url === '' ||
            !preg_match('~\Ahttps://([^/?#]+)([^#]*)\z~iD', $url, $parts)) {
            throw new InvalidArgumentException('Invalid Yandex transfer URL.');
        }

        // Authority is deliberately ASCII-only: no userinfo, escapes, IP literals,
        // trailing dot, or alternative port representations are accepted.
        if (!preg_match('/\A([a-z0-9.-]+)(?::443)?\z/iD', $parts[1], $authority)) {
            throw new InvalidArgumentException('Invalid Yandex transfer URL.');
        }
        $host = strtolower($authority[1]);
        if (strlen($host) > 253 || !preg_match('/(?:\A|\.)yandex\.(?:ru|net)\z/D', $host)) {
            throw new InvalidArgumentException('Invalid Yandex transfer URL.');
        }
        foreach (explode('.', $host) as $label) {
            if (!preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/D', $label)) {
                throw new InvalidArgumentException('Invalid Yandex transfer URL.');
            }
        }

        // Permit RFC 3986 path/query characters and complete percent escapes only.
        // Encoded percent is rejected to prevent double-decoding ambiguity.
        if (!preg_match("~\\A(?:[a-zA-Z0-9._\\~!\\$&'()*+,;=:@/?-]|%[a-fA-F0-9]{2})*\\z~D", $parts[2]) ||
            preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f|5c|25)/i', $parts[2])) {
            throw new InvalidArgumentException('Invalid Yandex transfer URL.');
        }
        return $host;
    }
}
