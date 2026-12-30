<?php
/**
 * Experimental, standalone metadata comparison; not wired into uploads.
 *
 * The caller supplies a metadata callable, the exact temporary attempt key, and
 * independently trusted size and SHA-256. A match proves neither ownership nor
 * provenance, content integrity, or stability after the metadata response.
 * No state is changed and no retry or deletion is authorized by either result.
 */
final class WPvivid_Yandex_Object_Verifier
{
    private $metadata;

    public function __construct(callable $metadata)
    {
        $this->metadata = $metadata;
    }

    /** Returns only 'verified' or 'unverified'; never returns input or API errors. */
    public function verify($temporary_key, $expected_size, $expected_sha256)
    {
        if (!is_string($temporary_key) || !preg_match('/\A\.wpvivid-upload-[a-f0-9]{32}-[a-f0-9]{32}\z/', $temporary_key)
            || !is_int($expected_size) || $expected_size < 0
            || !is_string($expected_sha256) || !preg_match('/\A[0-9a-fA-F]{64}\z/', $expected_sha256)) {
            return 'unverified';
        }

        set_error_handler(function () { throw new RuntimeException(); });
        try {
            $metadata = call_user_func($this->metadata, $temporary_key);
            if (!is_array($metadata) || !isset($metadata['type'], $metadata['size'], $metadata['sha256'])
                || $metadata['type'] !== 'file' || !is_int($metadata['size']) || $metadata['size'] < 0
                || !is_string($metadata['sha256']) || !preg_match('/\A[0-9a-fA-F]{64}\z/', $metadata['sha256'])
                || $metadata['size'] !== $expected_size
                || !hash_equals(strtolower($expected_sha256), strtolower($metadata['sha256']))) {
                return 'unverified';
            }
            return 'verified';
        } catch (Throwable $e) {
            return 'unverified';
        } finally {
            restore_error_handler();
        }
    }
}
