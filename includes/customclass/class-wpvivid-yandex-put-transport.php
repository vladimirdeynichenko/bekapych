<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

require_once __DIR__ . '/class-wpvivid-yandex-transfer-url.php';

/**
 * Experimental standalone single PUT. Not wired into the plugin.
 * DNS resolution is synchronous and its timeout is not guaranteed. The URL
 * validator's domain whitelist has not been verified against the real API.
 * A successful HTTP response is not proof that the remote object is verified.
 */
final class WPvivid_Yandex_Put_Transport
{
    private $resolver;
    private $executor;
    private $curl;

    public function __construct($resolver = null, $executor = null, $curl = null)
    {
        $this->resolver = $resolver ?: function ($host) { return @gethostbynamel($host); };
        $this->executor = $executor ?: array($this, 'execute');
        $this->curl = $curl ?: new WPvivid_Yandex_Put_Curl();
    }

    /** The caller owns the readable stream, positioned at the start of the $size-byte payload. */
    public function put($url, $stream, $size, $max_size)
    {
        $unknown = array('status' => 'unknown');
        try {
            $host = WPvivid_Yandex_Transfer_URL::validate($url);
            if (!is_resource($stream) || get_resource_type($stream) !== 'stream' ||
                !is_int($size) || !is_int($max_size) || $size < 0 || $max_size < 0 || $size > $max_size) {
                return $unknown;
            }
            $metadata = stream_get_meta_data($stream);
            if (empty($metadata['mode']) || !preg_match('/[r+]/', $metadata['mode'])) {
                return $unknown;
            }
            $addresses = call_user_func($this->resolver, $host);
            if (!is_array($addresses) || !$addresses) return $unknown;
            foreach ($addresses as $address) {
                if (!self::public_ipv4($address)) return $unknown;
            }
            $result = call_user_func($this->executor, $url, $host, $addresses[0], $stream, $size);
            return $result === true ? array('status' => 'uploaded_unverified') : $unknown;
        } catch (Throwable $e) {
            return $unknown;
        }
    }

    public static function public_ipv4($ip)
    {
        if (!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) return false;
        $value = inet_pton($ip);
        // Additional special-purpose ranges, including documentation and multicast.
        foreach (array(
            array('0.0.0.0', 8), array('100.64.0.0', 10), array('192.0.0.0', 24),
            array('192.0.2.0', 24), array('192.88.99.0', 24), array('198.18.0.0', 15),
            array('198.51.100.0', 24), array('203.0.113.0', 24), array('224.0.0.0', 4),
            array('240.0.0.0', 4)
        ) as $range) {
            $network = inet_pton($range[0]);
            $bytes = intdiv($range[1], 8);
            $bits = $range[1] % 8;
            if (substr($value, 0, $bytes) === substr($network, 0, $bytes) &&
                (!$bits || (ord($value[$bytes]) >> (8 - $bits)) === (ord($network[$bytes]) >> (8 - $bits)))) return false;
        }
        return true;
    }

    private function execute($url, $host, $ip, $stream, $size)
    {
        if (!$this->curl->available() || !defined('CURLOPT_RESOLVE') || !defined('CURLOPT_PROTOCOLS') || !defined('CURLPROTO_HTTPS')) return false;
        $curl = $this->curl->init();
        if ($curl === false) return false;
        $remaining = $size;
        $failed = false;
        $headers = 0;
        $body = 0;
        try {
            $options = array(
                CURLOPT_URL => $url,
                CURLOPT_UPLOAD => true,
                CURLOPT_INFILESIZE => $size,
                CURLOPT_HTTPHEADER => array('Expect:'),
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_MAXREDIRS => 0,
                CURLOPT_PROXY => '',
                CURLOPT_NOPROXY => '*',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_RESOLVE => array($host . ':443:' . $ip),
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_NOSIGNAL => true,
                CURLOPT_HEADERFUNCTION => function ($handle, $data) use (&$headers, &$failed) {
                    $length = strlen($data);
                    if ($length > 32768 - $headers) { $failed = true; return 0; }
                    $headers += $length;
                    return $length;
                },
                CURLOPT_WRITEFUNCTION => function ($handle, $data) use (&$body, &$failed) {
                    $length = strlen($data);
                    if ($length > 65536 - $body) { $failed = true; return 0; }
                    $body += $length;
                    return $length;
                },
                CURLOPT_READFUNCTION => function ($handle, $input, $length) use ($stream, &$remaining, &$failed) {
                    $wanted = min($length, $remaining);
                    $data = '';
                    while (strlen($data) < $wanted) {
                        $chunk = @fread($stream, $wanted - strlen($data));
                        if ($chunk === false || $chunk === '') { $failed = true; return ''; }
                        $data .= $chunk;
                    }
                    $remaining -= strlen($data);
                    return $data;
                },
            );
            if (!$this->curl->set_options($curl, $options)) return false;
            $ok = $this->curl->run($curl);
            $code = $this->curl->http_code($curl);
            return $ok === true && !$failed && $remaining === 0 && $code >= 200 && $code < 300;
        } finally {
            $this->curl->close($curl);
        }
    }
}

/** Native cURL adapter; injectable so offline tests never replace global APIs. */
final class WPvivid_Yandex_Put_Curl
{
    public function available() { return function_exists('curl_init'); }
    public function init() { return curl_init(); }
    public function set_options($handle, $options) { return @curl_setopt_array($handle, $options); }
    public function run($handle) { return @curl_exec($handle); }
    public function http_code($handle) { return curl_getinfo($handle, CURLINFO_HTTP_CODE); }
    public function close($handle) { if (PHP_VERSION_ID < 80000) curl_close($handle); }
}
