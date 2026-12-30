<?php
/**
 * Experimental, standalone, read-only incremental chain preflight.
 *
 * Load class-wpvivid-incremental-chain.php before calling run(). The caller
 * supplies an independently trusted head hash and all five non-negative integer
 * limits: max_manifests, max_manifest_entries (files and deletions across the
 * chain), max_archive_entries, max_file_size and max_total_size (payload bytes
 * across all manifests, including overwritten files).
 *
 * The adapter is a callable receiving each validated manifest and returning a
 * complete iterable of verify_archive entries. It owns every stream, including
 * on failure, and must close them itself; streams must start at the beginning
 * of their uncompressed payload. Adapter exceptions propagate to the caller.
 * Neither this class nor the chain verifier closes streams or writes data.
 * The adapter must provide a stable view: this check does not lock storage or
 * protect a subsequent restore from changes after verification.
 */
class WPvivid_Incremental_Preflight
{
    public static function run($chain, $expected_head, $adapter, $limits)
    {
        $names = array('max_manifests', 'max_manifest_entries', 'max_archive_entries', 'max_file_size', 'max_total_size');
        if (!is_array($limits) || count($limits) !== count($names)) {
            throw new InvalidArgumentException('All preflight limits are required');
        }
        foreach ($names as $name) {
            if (!array_key_exists($name, $limits) || !is_int($limits[$name]) || $limits[$name] < 0) {
                throw new InvalidArgumentException('Invalid preflight limit: ' . $name);
            }
        }
        if (!is_array($chain) || count($chain) > $limits['max_manifests'] || !is_callable($adapter)) {
            throw new InvalidArgumentException('Invalid chain, manifest limit exceeded, or invalid adapter');
        }
        $manifest_entries = 0;
        $files = 0;
        $total_size = 0;
        foreach ($chain as $manifest) {
            if (!is_array($manifest) || !isset($manifest['files'], $manifest['deleted']) ||
                !is_array($manifest['files']) || !is_array($manifest['deleted'])) {
                throw new InvalidArgumentException('Invalid manifest');
            }
            foreach (array(count($manifest['files']), count($manifest['deleted'])) as $count) {
                if ($count > $limits['max_manifest_entries'] - $manifest_entries) {
                    throw new InvalidArgumentException('Manifest entry limit exceeded');
                }
                $manifest_entries += $count;
            }
            $count = count($manifest['files']);
            if ($count > $limits['max_archive_entries'] - $files) {
                throw new InvalidArgumentException('Archive entry limit exceeded');
            }
            $files += $count;
            foreach ($manifest['files'] as $entry) {
                if (!is_array($entry) || !isset($entry['size']) || !is_int($entry['size']) || $entry['size'] < 0 ||
                    $entry['size'] > $limits['max_file_size'] || $entry['size'] > $limits['max_total_size'] - $total_size) {
                    throw new InvalidArgumentException('Invalid payload size or size limit exceeded');
                }
                $total_size += $entry['size'];
            }
        }
        $plan = WPvivid_Incremental_Chain::restore_plan($chain, $expected_head);
        $archive_entries = 0;
        foreach ($chain as $manifest) {
            $entries = call_user_func($adapter, $manifest);
            if (!is_array($entries) && !($entries instanceof Traversable)) {
                throw new InvalidArgumentException('Archive entries must be iterable');
            }
            $bounded = (function () use ($entries, &$archive_entries, $limits) {
                foreach ($entries as $entry) {
                    if ($archive_entries >= $limits['max_archive_entries']) {
                        throw new InvalidArgumentException('Archive entry limit exceeded');
                    }
                    ++$archive_entries;
                    yield $entry;
                }
            })();
            WPvivid_Incremental_Chain::verify_archive($manifest, WPvivid_Incremental_Chain::manifest_hash($manifest), $bounded);
        }
        return $plan;
    }
}
