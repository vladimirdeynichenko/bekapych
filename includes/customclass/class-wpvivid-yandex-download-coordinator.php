<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

require_once __DIR__ . '/class-wpvivid-yandex-get-transport.php';
require_once __DIR__ . '/class-wpvivid-yandex-local-stream-verifier.php';

/**
 * Experimental standalone download and integrity check; not connected to WPvivid.
 * The caller must provide a newly created, empty, seekable readable/writable
 * temporary stream, exclusively owned for the duration of this operation, and
 * an independently trusted digest. Emptiness is checked, but newness and exclusive
 * ownership cannot be proven from a stream resource. Never pass an existing copy.
 *
 * The caller owns and cleans up the stream on every result. On verified it is at
 * EOF; on unknown its contents and position are unspecified and must be discarded.
 * Verification does not establish provenance, remote ownership or later stability.
 */
final class WPvivid_Yandex_Download_Coordinator
{
    private $transport;

    public function __construct($transport = null)
    {
        $this->transport = $transport === null ? new WPvivid_Yandex_Get_Transport() : $transport;
    }

    public function download($url, $stream, $expected_size, $expected_sha256)
    {
        $unknown = array('status' => 'unknown');
        set_error_handler(function () { throw new RuntimeException('Stream operation failed.'); });
        try {
            if (!is_resource($stream) || get_resource_type($stream) !== 'stream' ||
                !is_int($expected_size) || $expected_size < 0 ||
                !is_string($expected_sha256) || !preg_match('/\A[0-9a-fA-F]{64}\z/', $expected_sha256)) return $unknown;
            $meta = stream_get_meta_data($stream);
            $stat = fstat($stream);
            if (empty($meta['seekable']) || empty($meta['mode']) ||
                !preg_match('/[r+]/', $meta['mode']) || !preg_match('/[waxc+]/', $meta['mode']) ||
                !is_array($stat) || !isset($stat['size']) || $stat['size'] !== 0 || ftell($stream) !== 0) return $unknown;
            $result = $this->transport->get($url, $stream, $expected_size);
            if ($result !== array('status' => 'downloaded_unverified') || !rewind($stream)) return $unknown;
            if (!BCS_Yandex_Local_Stream_Verifier::verify($stream, $expected_size, $expected_sha256, $expected_size)) return $unknown;
            return array('status' => 'verified');
        } catch (Throwable $e) {
            return $unknown;
        } finally {
            restore_error_handler();
        }
    }
}
