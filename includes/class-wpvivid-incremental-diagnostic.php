<?php
/**
 * Experimental standalone, read-only incremental diagnostic.
 *
 * JSON limits: max_manifests, max_manifest_bytes, max_total_json_bytes.
 * ZIP limits (per archive): max_archive_size, max_entries. Preflight limits
 * are those required by WPvivid_Incremental_Preflight. All are mandatory
 * non-negative integers. The caller must bound input while reading it, supply
 * an independently trusted head and keep local ZIP files stable throughout.
 * This does not lock storage or guarantee a later operation sees the same data.
 */
require_once __DIR__ . '/class-wpvivid-incremental-chain.php';
require_once __DIR__ . '/class-wpvivid-incremental-manifest-reader.php';
require_once __DIR__ . '/class-wpvivid-incremental-zip-adapter.php';
require_once __DIR__ . '/class-wpvivid-incremental-preflight.php';

class WPvivid_Incremental_Diagnostic
{
    public static function run($json_manifests, $zip_paths, $expected_head, $json_limits, $preflight_limits, $zip_limits)
    {
        self::validate_limits($json_limits, array('max_manifests', 'max_manifest_bytes', 'max_total_json_bytes'));
        self::validate_limits($zip_limits, array('max_archive_size', 'max_entries'));
        if (!is_array($json_manifests) || count($json_manifests) > $json_limits['max_manifests']) {
            throw new InvalidArgumentException('Invalid JSON manifests or manifest count limit exceeded');
        }
        $json_bytes = 0;
        foreach ($json_manifests as $json) {
            if (!is_string($json)) {
                throw new InvalidArgumentException('Manifest JSON must be a string');
            }
            $size = strlen($json);
            if ($size > $json_limits['max_manifest_bytes'] || $size > $json_limits['max_total_json_bytes'] - $json_bytes) {
                throw new InvalidArgumentException('Manifest JSON byte limit exceeded');
            }
            $json_bytes += $size;
        }
        $chain = array();
        foreach ($json_manifests as $json) {
            $chain[] = WPvivid_Incremental_Manifest_Reader::decode($json, $json_limits['max_manifest_bytes']);
        }
        $adapter = new WPvivid_Incremental_Zip_Adapter($zip_paths, $zip_limits['max_archive_size'], $zip_limits['max_entries']);
        $plan = WPvivid_Incremental_Preflight::run($chain, $expected_head, array($adapter, 'entries'), $preflight_limits);
        $files = 0;
        $deletions = 0;
        $payload_bytes = 0;
        foreach ($chain as $manifest) {
            $files += count($manifest['files']);
            $deletions += count($manifest['deleted']);
            foreach ($manifest['files'] as $entry) {
                $payload_bytes += $entry['size'];
            }
        }
        return array('manifests' => count($chain), 'json_bytes' => $json_bytes,
            'file_entries' => $files, 'deletions' => $deletions,
            'payload_bytes' => $payload_bytes, 'current_files' => count($plan));
    }

    private static function validate_limits($limits, $names)
    {
        if (!is_array($limits) || count($limits) !== count($names)) {
            throw new InvalidArgumentException('All diagnostic limits are required');
        }
        foreach ($names as $name) {
            if (!array_key_exists($name, $limits) || !is_int($limits[$name]) || $limits[$name] < 0) {
                throw new InvalidArgumentException('Invalid diagnostic limit: ' . $name);
            }
        }
    }
}
