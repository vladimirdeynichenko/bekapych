<?php
/**
 * Standalone experiment; load class-wpvivid-incremental-chain.php first.
 *
 * run() requires a trusted head, the five preflight limits and an existing,
 * private, trusted local directory controlled by the caller. The adapter is
 * called once per manifest and returns complete entries (path, type, stream),
 * with uncompressed streams at their start; it owns and closes the streams.
 * All historical payloads are verified, but only final versions are staged.
 * The result maps logical paths to manifest, sha256, size and staging path.
 * Call cleanup() explicitly with the unmodified, trusted result when finished;
 * cleanup accepts paths from that result and must never receive untrusted data.
 *
 * This does not authenticate the head, lock sources or protect against local
 * untrusted processes, directory replacement, symlink races or later staging
 * file modification. The caller must secure the directory throughout use,
 * provide a consistent archive view, and handle cleanup failures. This is not
 * a restore executor and does not validate platform-specific destination paths.
 */
class WPvivid_Incremental_Staging
{
    public static function run($chain, $expected_head, $adapter, $limits, $directory)
    {
        $names = array('max_manifests', 'max_manifest_entries', 'max_archive_entries', 'max_file_size', 'max_total_size');
        if (!is_array($limits) || count($limits) !== count($names)) {
            throw new InvalidArgumentException('All staging limits are required');
        }
        foreach ($names as $name) {
            if (!array_key_exists($name, $limits) || !is_int($limits[$name]) || $limits[$name] < 0) {
                throw new InvalidArgumentException('Invalid staging limit: ' . $name);
            }
        }
        if (!is_array($chain) || count($chain) > $limits['max_manifests'] || !is_callable($adapter) ||
            !is_string($directory) || $directory === '' || !is_dir($directory) || !is_writable($directory) ||
            strpos($directory, "\0") !== false || strpos($directory, '://') !== false) {
            throw new InvalidArgumentException('Invalid chain, adapter or staging directory');
        }
        $directory = realpath($directory);
        if ($directory === false) {
            throw new InvalidArgumentException('Cannot resolve staging directory');
        }
        $manifest_count = 0;
        $file_count = 0;
        $total = 0;
        foreach ($chain as $manifest) {
            if (!is_array($manifest) || !isset($manifest['files'], $manifest['deleted']) ||
                !is_array($manifest['files']) || !is_array($manifest['deleted'])) {
                throw new InvalidArgumentException('Invalid manifest');
            }
            foreach (array(count($manifest['files']), count($manifest['deleted'])) as $count) {
                if ($count > $limits['max_manifest_entries'] - $manifest_count) {
                    throw new InvalidArgumentException('Manifest entry limit exceeded');
                }
                $manifest_count += $count;
            }
            $count = count($manifest['files']);
            if ($count > $limits['max_archive_entries'] - $file_count) {
                throw new InvalidArgumentException('Archive entry limit exceeded');
            }
            $file_count += $count;
            foreach ($manifest['files'] as $entry) {
                if (!is_array($entry) || !isset($entry['size']) || !is_int($entry['size']) || $entry['size'] < 0 ||
                    $entry['size'] > $limits['max_file_size'] || $entry['size'] > $limits['max_total_size'] - $total) {
                    throw new InvalidArgumentException('Invalid payload size or size limit exceeded');
                }
                $total += $entry['size'];
            }
        }
        $plan = WPvivid_Incremental_Chain::restore_plan($chain, $expected_head);
        $created = array();
        $result = array();
        $archive_count = 0;
        try {
            foreach ($chain as $manifest) {
                $manifest = WPvivid_Incremental_Chain::normalize($manifest);
                $entries = call_user_func($adapter, $manifest);
                if (!is_array($entries) && !($entries instanceof Traversable)) {
                    throw new InvalidArgumentException('Archive entries must be iterable');
                }
                $seen = array();
                foreach ($entries as $entry) {
                    if ($archive_count >= $limits['max_archive_entries']) {
                        throw new InvalidArgumentException('Archive entry limit exceeded');
                    }
                    ++$archive_count;
                    if (!is_array($entry) || !isset($entry['path'], $entry['type'], $entry['stream']) ||
                        !is_string($entry['path']) || $entry['type'] !== 'file' || !is_resource($entry['stream']) ||
                        get_resource_type($entry['stream']) !== 'stream') {
                        throw new InvalidArgumentException('Invalid archive entry');
                    }
                    $path = $entry['path'];
                    if (isset($seen[$path]) || !isset($manifest['files'][$path])) {
                        throw new InvalidArgumentException('Duplicate or unexpected archive entry');
                    }
                    $seen[$path] = true;
                    $final = isset($plan[$path]) && $plan[$path]['manifest'] === $manifest['id'];
                    $output = null;
                    if ($final) {
                        $name = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . 'wpvivid-' . bin2hex(random_bytes(16));
                        $output = @fopen($name, 'x+b');
                        if ($output === false) {
                            throw new RuntimeException('Cannot create staging file');
                        }
                        $created[] = $name;
                    }
                    try {
                        $expected = $manifest['files'][$path];
                        $hash = hash_init('sha256');
                        $size = 0;
                        while (!feof($entry['stream'])) {
                            $chunk = fread($entry['stream'], 65536);
                            if ($chunk === false || ($chunk === '' && !feof($entry['stream']))) {
                                throw new RuntimeException('Payload read failed');
                            }
                            $length = strlen($chunk);
                            if ($length > $expected['size'] - $size) {
                                throw new RuntimeException('Payload size mismatch');
                            }
                            $size += $length;
                            hash_update($hash, $chunk);
                            if ($output !== null) {
                                $offset = 0;
                                while ($offset < $length) {
                                    $written = fwrite($output, substr($chunk, $offset));
                                    if ($written === false || $written === 0) {
                                        throw new RuntimeException('Staging write failed');
                                    }
                                    $offset += $written;
                                }
                            }
                        }
                        if ($size !== $expected['size'] || !hash_equals($expected['sha256'], hash_final($hash))) {
                            throw new RuntimeException('Payload integrity mismatch');
                        }
                        if ($output !== null && !fflush($output)) {
                            throw new RuntimeException('Staging flush failed');
                        }
                    } finally {
                        if ($output !== null && !fclose($output)) {
                            throw new RuntimeException('Staging close failed');
                        }
                    }
                    if ($final) {
                        $result[$path] = $plan[$path];
                        $result[$path]['path'] = $name;
                    }
                }
                if (count($seen) !== count($manifest['files'])) {
                    throw new InvalidArgumentException('Missing archive entry');
                }
            }
            ksort($result, SORT_STRING);
            return $result;
        } catch (Throwable $error) {
            $failed = array();
            foreach ($created as $name) {
                if (!@unlink($name)) {
                    $failed[] = $name;
                }
            }
            if ($failed) {
                throw new RuntimeException('Staging cleanup failed for: ' . implode(', ', $failed), 0, $error);
            }
            throw $error;
        }
    }

    /** Remove staging files returned by run(); retry is possible after failure. */
    public static function cleanup($result)
    {
        if (!is_array($result)) {
            throw new InvalidArgumentException('Invalid staging result');
        }
        $failed = array();
        foreach ($result as $entry) {
            if (!is_array($entry) || !isset($entry['path']) || !is_string($entry['path'])) {
                throw new InvalidArgumentException('Invalid staging result entry');
            }
        }
        foreach ($result as $entry) {
            if (file_exists($entry['path']) && !@unlink($entry['path'])) {
                $failed[] = $entry['path'];
            }
        }
        if ($failed) {
            throw new RuntimeException('Staging cleanup failed for: ' . implode(', ', $failed));
        }
    }
}
