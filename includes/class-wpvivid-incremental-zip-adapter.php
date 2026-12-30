<?php
/**
 * Experimental payload-only ZIP adapter; not the format of WPvivid archives.
 *
 * Pass a trusted manifest id => local ZIP path map and per-archive non-negative
 * integer limits to the constructor; use array($adapter, 'entries') with the
 * standalone preflight or staging code. The caller must authenticate the chain,
 * secure the source directory and keep each ZIP unchanged throughout use.
 * This adapter does not lock files or authenticate payloads; the consumer must
 * verify their hashes and enforce uncompressed size limits while reading.
 *
 * Policy: every entry must explicitly declare UNIX origin and S_IFREG in its
 * external attributes. DOS-origin, unspecified types, directories, symlinks
 * and all other types are rejected, regardless of their names or permissions.
 * Names are compared as raw ZIP bytes to manifest path bytes, without decoding
 * or normalization. Only unencrypted STORE and DEFLATE entries are accepted.
 *
 * Requires ext-zip with getStreamIndex, getExternalAttributesIndex, raw-name
 * flags and encryption metadata. Missing APIs or metadata fail closed; PHP 7.4
 * syntax compatibility does not imply that its ext-zip has these capabilities.
 * Streams live only until iteration advances or the generator is destroyed.
 * A consumer retaining a suspended generator must release it on failure.
 */
class WPvivid_Incremental_Zip_Adapter
{
    private $paths;
    private $max_archive_size;
    private $max_entries;

    public function __construct($paths, $max_archive_size, $max_entries)
    {
        if (!is_array($paths) || !is_int($max_archive_size) || $max_archive_size < 0 ||
            !is_int($max_entries) || $max_entries < 0) {
            throw new InvalidArgumentException('Invalid ZIP mapping or limits');
        }
        foreach ($paths as $path) {
            if (!is_string($path) || $path === '' || strpos($path, "\0") !== false || strpos($path, '://') !== false) {
                throw new InvalidArgumentException('ZIP paths must be local paths');
            }
        }
        $this->paths = $paths;
        $this->max_archive_size = $max_archive_size;
        $this->max_entries = $max_entries;
    }

    public function entries($manifest)
    {
        if (!class_exists('ZipArchive') || !method_exists('ZipArchive', 'getStreamIndex') ||
            !method_exists('ZipArchive', 'getExternalAttributesIndex') ||
            !defined('ZipArchive::FL_ENC_RAW') || !defined('ZipArchive::EM_NONE') ||
            !defined('ZipArchive::OPSYS_UNIX')) {
            throw new RuntimeException('Required ZIP APIs are unavailable');
        }
        if (!is_array($manifest) || !isset($manifest['id'], $manifest['files']) ||
            !is_string($manifest['id']) || !is_array($manifest['files']) ||
            !array_key_exists($manifest['id'], $this->paths)) {
            throw new InvalidArgumentException('Manifest has no trusted ZIP mapping');
        }
        $path = $this->paths[$manifest['id']];
        clearstatcache(true, $path);
        $size = @filesize($path);
        if (!is_file($path) || !is_int($size) || $size < 0 || $size > $this->max_archive_size) {
            throw new InvalidArgumentException('Invalid ZIP file or archive size limit exceeded');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Cannot open ZIP');
        }
        try {
            if ($zip->numFiles > $this->max_entries || $zip->numFiles !== count($manifest['files'])) {
                throw new InvalidArgumentException('ZIP entry count mismatch or limit exceeded');
            }
            $seen = array();
            $names = array();
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $stat = $zip->statIndex($i, ZipArchive::FL_ENC_RAW);
                $name = $zip->getNameIndex($i, ZipArchive::FL_ENC_RAW);
                $opsys = 0;
                $attributes = 0;
                if (!is_array($stat) || !is_string($name) || $name === '' ||
                    !isset($stat['size'], $stat['comp_method'], $stat['encryption_method']) ||
                    !is_int($stat['size']) || $stat['size'] < 0 ||
                    !in_array($stat['comp_method'], array(ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE), true) ||
                    $stat['encryption_method'] !== ZipArchive::EM_NONE ||
                    !$zip->getExternalAttributesIndex($i, $opsys, $attributes) ||
                    $opsys !== ZipArchive::OPSYS_UNIX || (($attributes >> 16) & 0170000) !== 0100000 ||
                    substr($name, -1) === '/' || strpos($name, "\0") !== false) {
                    throw new InvalidArgumentException('Unsupported or invalid ZIP entry');
                }
                $key = ':' . $name;
                if (isset($seen[$key]) || !array_key_exists($name, $manifest['files']) ||
                    !is_array($manifest['files'][$name]) || !isset($manifest['files'][$name]['size']) ||
                    !is_int($manifest['files'][$name]['size']) || $stat['size'] !== $manifest['files'][$name]['size']) {
                    throw new InvalidArgumentException('Duplicate, unexpected or incorrectly sized ZIP entry');
                }
                $seen[$key] = true;
                $names[] = $name;
            }
            foreach ($names as $i => $name) {
                $stream = $zip->getStreamIndex($i);
                if (!is_resource($stream)) {
                    throw new RuntimeException('Cannot open ZIP entry stream');
                }
                try {
                    yield array('path' => $name, 'type' => 'file', 'stream' => $stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            }
        } finally {
            $zip->close();
        }
    }
}
