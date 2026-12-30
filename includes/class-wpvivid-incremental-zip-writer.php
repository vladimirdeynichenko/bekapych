<?php
/**
 * Experimental standalone payload-only ZIP writer, not a WPvivid archive.
 *
 * write($manifest, $entries, $directory, $filename) accepts a previously
 * validated manifest and an iterable of arrays with path, type=file and stream.
 * Streams are trusted, readable from their current positions, and owned by the
 * caller. The caller must bound manifest sizes/counts and secure the existing
 * local private directory, sources and staged files against modification for
 * the entire operation. This class does not authenticate the manifest, enforce
 * quotas, protect against directory replacement, or provide crash durability.
 *
 * Publication requires hard links supported by the filesystem: link() creates
 * the destination only if absent; no rename/check-then-overwrite fallback is
 * used. This relies on the filesystem's link semantics, not a general claim of
 * race safety. A crash can leave temporary files. On success the return value is
 * array('path' => published path, 'cleanup' => leftover temporary paths). The
 * caller must remove any cleanup paths; failure to remove the last temporary
 * link after publication cannot be reported as a failed publication.
 */
class WPvivid_Incremental_Zip_Writer
{
    private static function temporary($directory)
    {
        $path = $directory . DIRECTORY_SEPARATOR . 'wpvivid-write-' . bin2hex(random_bytes(16));
        $stream = @fopen($path, 'x+b');
        if ($stream === false) {
            throw new RuntimeException('Cannot create exclusive temporary file');
        }
        return array($path, $stream);
    }

    public static function write($manifest, $entries, $directory, $filename)
    {
        if (!class_exists('ZipArchive') || !method_exists('ZipArchive', 'setExternalAttributesIndex') ||
            !method_exists('ZipArchive', 'setCompressionIndex') || !defined('ZipArchive::OPSYS_UNIX')) {
            throw new RuntimeException('Required ZIP APIs are unavailable');
        }
        if (!is_array($manifest) || !isset($manifest['files']) || !is_array($manifest['files']) ||
            (!is_array($entries) && !($entries instanceof Traversable)) ||
            !is_string($directory) || $directory === '' || strpos($directory, "\0") !== false ||
            strpos($directory, '://') !== false || !is_dir($directory) || !is_writable($directory) ||
            !is_string($filename) || $filename === '' || $filename === '.' || $filename === '..' ||
            strpbrk($filename, "/\\\0") !== false) {
            throw new InvalidArgumentException('Invalid manifest, entries or output location');
        }
        $directory = realpath($directory);
        if ($directory === false) {
            throw new InvalidArgumentException('Cannot resolve output directory');
        }
        foreach ($manifest['files'] as $name => $expected) {
            $name = (string) $name;
            if ($name === '' || strpos($name, "\0") !== false || substr($name, -1) === '/' ||
                !is_array($expected) || !isset($expected['size'], $expected['sha256']) ||
                !is_int($expected['size']) || $expected['size'] < 0 ||
                !is_string($expected['sha256']) || !preg_match('/\A[0-9a-f]{64}\z/D', $expected['sha256'])) {
                throw new InvalidArgumentException('Invalid manifest file');
            }
        }
        $created = array();
        $zip = null;

        try {
            list($archive, $handle) = self::temporary($directory);
            $created[$archive] = true;
            if (!fclose($handle)) {
                throw new RuntimeException('Cannot close temporary archive');
            }
            if ($manifest['files']) {
                $zip = new ZipArchive();
                if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    $zip = null;
                    throw new RuntimeException('Cannot create ZIP');
                }
            }
            $seen = array();
            foreach ($entries as $entry) {
                if (!is_array($entry) || !isset($entry['path'], $entry['type'], $entry['stream']) ||
                    !is_string($entry['path']) || $entry['type'] !== 'file' ||
                    !is_resource($entry['stream']) || get_resource_type($entry['stream']) !== 'stream') {
                    throw new InvalidArgumentException('Invalid source entry');
                }
                $name = $entry['path'];
                if (isset($seen[':' . $name]) || !array_key_exists($name, $manifest['files'])) {
                    throw new InvalidArgumentException('Duplicate or unexpected source entry');
                }
                $seen[':' . $name] = true;
                list($staged, $output) = self::temporary($directory);
                $created[$staged] = true;
                try {
                    $expected = $manifest['files'][$name];
                    $hash = hash_init('sha256');
                    $size = 0;
                    while (!feof($entry['stream'])) {
                        $chunk = @fread($entry['stream'], 65536);
                        if ($chunk === false || ($chunk === '' && !feof($entry['stream']))) {
                            throw new RuntimeException('Source read failed');
                        }
                        $length = strlen($chunk);
                        if ($length > $expected['size'] - $size) {
                            throw new RuntimeException('Source size mismatch');
                        }
                        $size += $length;
                        hash_update($hash, $chunk);
                        for ($offset = 0; $offset < $length; $offset += $written) {
                            $written = @fwrite($output, substr($chunk, $offset));
                            if ($written === false || $written === 0) {
                                throw new RuntimeException('Staging write failed');
                            }
                        }
                    }
                    if ($size !== $expected['size'] || !hash_equals($expected['sha256'], hash_final($hash))) {
                        throw new RuntimeException('Source integrity mismatch');
                    }
                    if (!fflush($output)) {
                        throw new RuntimeException('Staging flush failed');
                    }
                } finally {
                    if (!fclose($output)) {
                        throw new RuntimeException('Staging close failed');
                    }
                }
                if (!$zip->addFile($staged, $name)) {
                    throw new RuntimeException('Cannot add ZIP entry');
                }
                $index = $zip->numFiles - 1;
                if (!$zip->setExternalAttributesIndex($index, ZipArchive::OPSYS_UNIX, 0100600 << 16) ||
                    !$zip->setCompressionIndex($index, ZipArchive::CM_STORE)) {
                    throw new RuntimeException('Cannot set ZIP entry metadata');
                }
            }
            if (count($seen) !== count($manifest['files'])) {
                throw new InvalidArgumentException('Missing source entry');
            }
            if ($zip !== null) {
                if (!$zip->close()) {
                    $zip = null;
                    throw new RuntimeException('Cannot finish ZIP');
                }
                $zip = null;
            }
            // An empty ZIP contains only the end-of-central-directory record.
            if (!$seen) {
                $handle = @fopen($archive, 'wb');
                if ($handle === false) {
                    throw new RuntimeException('Cannot create empty ZIP');
                }
                $ok = fwrite($handle, "PK\x05\x06" . str_repeat("\0", 18)) === 22 && fflush($handle);
                $closed = fclose($handle);
                if (!$ok || !$closed) {
                    throw new RuntimeException('Cannot finish empty ZIP');
                }
            }
            foreach (array_keys($created) as $path) {
                if ($path !== $archive) {
                    if (!@unlink($path)) {
                        throw new RuntimeException('Cannot remove staging file: ' . $path);
                    }
                    unset($created[$path]);
                }
            }
            $destination = $directory . DIRECTORY_SEPARATOR . $filename;
            if (!@link($archive, $destination)) {
                throw new RuntimeException('Cannot publish ZIP without overwriting');
            }

            if (@unlink($archive)) {
                unset($created[$archive]);
            }
            return array('path' => $destination, 'cleanup' => array_keys($created));
        } catch (Throwable $error) {
            if ($zip !== null) {
                $zip->close();
            }
            $failed = array();
            foreach (array_keys($created) as $path) {
                if (file_exists($path) && !@unlink($path)) {
                    $failed[] = $path;
                }
            }
            if ($failed) {
                throw new RuntimeException('Temporary cleanup failed for: ' . implode(', ', $failed), 0, $error);
            }
            throw $error;
        }
    }
}
