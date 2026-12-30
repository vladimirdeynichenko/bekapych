<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

require_once __DIR__ . '/class-wpvivid-yandex-put-transport.php';

/**
 * Experimental standalone signed URL GET, not connected to WPvivid downloader.
 * The URL whitelist is unverified and synchronous DNS has no guaranteed timeout.
 * The caller owns the writable stream and must discard its contents on unknown;
 * even downloaded_unverified is not proof of completeness or integrity.
 */
final class WPvivid_Yandex_Get_Transport
{
    private $resolver;
    private $curl;
    private $writer;

    public function __construct($resolver = null, $curl = null, $writer = null)
    {
        $this->resolver = $resolver ?: function ($host) { return @gethostbynamel($host); };
        $this->curl = $curl ?: new WPvivid_Yandex_Put_Curl();
        $this->writer = $writer ?: function ($stream, $data) { return @fwrite($stream, $data); };
    }

    /** Write at the caller's current position, never close, rewind, flush or truncate. */
    public function get($url, $stream, $max_size)
    {
        $unknown = array('status' => 'unknown');
        try {
            $host = WPvivid_Yandex_Transfer_URL::validate($url);
            if (!is_resource($stream) || get_resource_type($stream) !== 'stream' ||
                !is_int($max_size) || $max_size < 0) return $unknown;
            $metadata = stream_get_meta_data($stream);
            if (empty($metadata['mode']) || !preg_match('/[waxc+]/', $metadata['mode'])) return $unknown;
            $addresses = call_user_func($this->resolver, $host);
            if (!is_array($addresses) || !$addresses) return $unknown;
            foreach ($addresses as $address) {
                if (!WPvivid_Yandex_Put_Transport::public_ipv4($address)) return $unknown;
            }
            return $this->execute($url, $host, $addresses[0], $stream, $max_size)
                ? array('status' => 'downloaded_unverified') : $unknown;
        } catch (Throwable $e) {
            return $unknown;
        }
    }

    private function execute($url, $host, $ip, $stream, $max_size)
    {
        if (!$this->curl->available() || !defined('CURLOPT_RESOLVE') || !defined('CURLOPT_PROTOCOLS') || !defined('CURLPROTO_HTTPS')) return false;
        $curl = $this->curl->init();
        if ($curl === false) return false;
        $headers = 0;
        $body = 0;
        $failed = false;
        try {
            $options = array(
                CURLOPT_URL => $url,
                CURLOPT_HTTPGET => true,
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
                CURLOPT_WRITEFUNCTION => function ($handle, $data) use ($stream, $max_size, &$body, &$failed) {
                    $length = strlen($data);
                    if ($failed || $length > $max_size - $body) { $failed = true; return 0; }
                    $offset = 0;
                    while ($offset < $length) {
                        $written = call_user_func($this->writer, $stream, substr($data, $offset));
                        if (!is_int($written) || $written <= 0 || $written > $length - $offset) {
                            $failed = true;
                            return 0;
                        }
                        $offset += $written;
                        $body += $written;
                    }
                    return $length;
                },
            );
            if (!$this->curl->set_options($curl, $options)) return false;
            $ok = $this->curl->run($curl);
            return $ok === true && !$failed && $this->curl->http_code($curl) === 200;
        } finally {
            $this->curl->close($curl);
        }
    }
}
