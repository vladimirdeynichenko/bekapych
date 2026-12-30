<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

/** A metadata request returned HTTP 404; this does not authorize a retry or deletion. */
final class WPvivid_Yandex_Metadata_Not_Found extends RuntimeException {}

/** Standalone, read-only Yandex Disk API client. */
final class WPvivid_Yandex_API
{
    const ENDPOINT = 'https://cloud-api.yandex.net/v1/disk/';
    private $token;
    private $resolver;
    private $curl;

    public function __construct($token, $resolver = null, $curl = null)
    {
        if (!is_string($token) || $token === '' || strlen($token) > 4096 || preg_match('/[^\x21-\x7e]/', $token)) {
            throw new InvalidArgumentException('Invalid Yandex access token.');
        }
        $this->token = $token;
        $this->resolver = $resolver;
        $this->curl = $curl;
    }

    /** Confirm that the account endpoint returns a JSON object. */
    public function test_connection()
    {
        $this->get('');
        return true;
    }

    /** Read selected metadata for a path relative to the application folder. */
    public function metadata($path)
    {
        self::validate_path($path);
        $query = http_build_query(array('path' => 'app:/' . $path, 'fields' => 'type,size,sha256,md5'), '', '&', PHP_QUERY_RFC3986);
        $data = $this->get('resources?' . $query, true);
        if (!isset($data->type) || !is_string($data->type) || !in_array($data->type, array('file', 'dir'), true)) {
            throw new RuntimeException('Invalid Yandex metadata response.');
        }
        $result = array('type' => $data->type);
        if (property_exists($data, 'size')) {
            if (!is_int($data->size) || $data->size < 0) {
                throw new RuntimeException('Invalid Yandex metadata response.');
            }
            $result['size'] = $data->size;
        }
        foreach (array('sha256' => 64, 'md5' => 32) as $field => $length) {
            if (property_exists($data, $field)) {
                if (!is_string($data->$field) || !preg_match('/\A[a-fA-F0-9]{' . $length . '}\z/D', $data->$field)) {
                    throw new RuntimeException('Invalid Yandex metadata response.');
                }
                $result[$field] = $data->$field;
            }
        }
        return $result;
    }

    /** Obtain a validated upload URL without uploading or storing it. API compatibility is unverified. */
    public function upload_url($path)
    {
        self::validate_path($path);
        $query = http_build_query(array('path' => 'app:/' . $path, 'overwrite' => 'false'), '', '&', PHP_QUERY_RFC3986);
        $data = $this->get('resources/upload?' . $query);
        if (!isset($data->href) || !is_string($data->href) || (property_exists($data, 'method') && $data->method !== 'PUT')) {
            throw new RuntimeException('Invalid Yandex upload response.');
        }
        require_once __DIR__ . '/class-wpvivid-yandex-transfer-url.php';
        try {
            WPvivid_Yandex_Transfer_URL::validate($data->href);
        } catch (Throwable $e) {
            throw new RuntimeException('Invalid Yandex upload response.');
        }
        return $data->href;
    }

    /** Obtain a validated download URL without downloading or storing it. API compatibility is unverified. */
    public function download_url($path)
    {
        self::validate_path($path);
        $query = http_build_query(array('path' => 'app:/' . $path), '', '&', PHP_QUERY_RFC3986);
        $data = $this->get('resources/download?' . $query);
        if (!isset($data->href) || !is_string($data->href) || (property_exists($data, 'method') && $data->method !== 'GET')) {
            throw new RuntimeException('Invalid Yandex download response.');
        }
        require_once __DIR__ . '/class-wpvivid-yandex-transfer-url.php';
        try {
            WPvivid_Yandex_Transfer_URL::validate($data->href);
        } catch (Throwable $e) {
            throw new RuntimeException('Invalid Yandex download response.');
        }
        return $data->href;
    }

    private static function validate_path($path)
    {
        if (!is_string($path) || $path === '' || strlen($path) > 4096 || !preg_match('//u', $path) || preg_match('/[\x00-\x1f\x7f\\\\:]/', $path)) {
            throw new InvalidArgumentException('Invalid Yandex relative path.');
        }
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new InvalidArgumentException('Invalid Yandex relative path.');
            }
        }
    }

    private static function public_ipv4($ip)
    {
        if (!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        $packed = inet_pton($ip);
        if ($packed === false) return false;
        // Exclude special-purpose ranges even on PHP versions with incomplete filter lists.
        foreach (array('0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4') as $cidr) {
            list($network, $bits) = explode('/', $cidr);
            $base = inet_pton($network);
            $whole = intdiv((int) $bits, 8);
            $remaining = (int) $bits % 8;
            if (substr($packed, 0, $whole) === substr($base, 0, $whole) &&
                ($remaining === 0 || (ord($packed[$whole]) >> (8 - $remaining)) === (ord($base[$whole]) >> (8 - $remaining)))) return false;
        }
        return true;
    }

    private function get($route, $metadata = false)
    {
        $handle = null;
        $failure = false;
        $data = null;
        set_error_handler(function ($severity, $message, $file, $line) {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }, E_WARNING | E_USER_WARNING);
        try {
            $resolver = $this->resolver ?: 'gethostbynamel';
            $addresses = $resolver('cloud-api.yandex.net');
            $ip = null;
            if (is_array($addresses)) {
                foreach ($addresses as $candidate) {
                    if (self::public_ipv4($candidate)) { $ip = $candidate; break; }
                }
            }
            if ($ip === null) throw new RuntimeException();
            $curl = $this->curl ?: array(
                'init' => 'curl_init', 'setopt' => 'curl_setopt_array',
                'exec' => 'curl_exec', 'info' => 'curl_getinfo', 'close' => 'curl_close',
            );
            $handle = $curl['init']();
            if ($handle === false) throw new RuntimeException();
            $body = '';
            $overflow = false;
            $header_bytes = 0;
            $header_lines = 0;
            $header_overflow = false;
            $options = array(
                CURLOPT_URL => self::ENDPOINT . $route,
                CURLOPT_HTTPGET => true,
                CURLOPT_HTTPHEADER => array('Authorization: OAuth ' . $this->token, 'Accept: application/json'),
                CURLOPT_TIMEOUT => 15,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_MAXREDIRS => 0,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROXY => '',
                CURLOPT_NOPROXY => '*',
                CURLOPT_RESOLVE => array('cloud-api.yandex.net:443:' . $ip),
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                // Count all header blocks, including status lines and intermediate responses.
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$header_bytes, &$header_lines, &$header_overflow) {
                    $length = strlen($line);
                    if ($header_overflow || $header_lines >= 256 || $length > 65536 - $header_bytes) {
                        $header_overflow = true;
                        return 0;
                    }
                    $header_bytes += $length;
                    ++$header_lines;
                    return $length;
                },
                CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, &$overflow) {
                    $length = strlen($chunk);
                    if ($length > 1048576 - strlen($body)) { $overflow = true; return 0; }
                    $body .= $chunk;
                    return $length;
                },
            );
            if (!$curl['setopt']($handle, $options) || $curl['exec']($handle) === false || $overflow || $header_overflow) {
                throw new RuntimeException();
            }
            $status = $curl['info']($handle, CURLINFO_HTTP_CODE);
            if ($status === 200) {
                $data = json_decode($body);
                if (!is_object($data) || json_last_error() !== JSON_ERROR_NONE) throw new RuntimeException();
            } elseif (!$metadata || $status !== 404) {
                throw new RuntimeException();
            }
        } catch (Throwable $e) {
            $failure = true;
        } finally {
            try {
                if ($handle !== null && $handle !== false) $curl['close']($handle);
            } catch (Throwable $e) {
                $failure = true;
            } finally {
                restore_error_handler();
            }
        }
        if ($failure) throw new RuntimeException('Yandex request failed.');
        if ($status === 200) return $data;
        throw new WPvivid_Yandex_Metadata_Not_Found('Yandex request failed.');
    }
}
