<?php
/**
 * Experimental, standalone planning primitives. Not connected to backup or restore.
 *
 * A manifest contains version, id, parent (null or a manifest SHA-256), files
 * (path => array('sha256' => ..., 'size' => ...)), and deleted (list of paths).
 * Files describe complete replacement objects, not binary deltas. The first
 * manifest is a full base; later manifests contain only changes and tombstones.
 */
class WPvivid_Incremental_Chain
{
    private static function fail($message)
    {
        throw new InvalidArgumentException($message);
    }

    private static function path($path)
    {
        if (!is_string($path) || $path === '' || strlen($path) > 4096 ||
            preg_match('/[\x00-\x1f\x7f\\\\:]/', $path) || $path[0] === '/' ||
            substr($path, -1) === '/') {
            self::fail('Invalid relative path');
        }
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                self::fail('Invalid path component');
            }
        }
    }

    private static function digest($value)
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{64}\z/D', $value) === 1;
    }

    /** Validate and normalize a manifest for deterministic hashing. */
    public static function normalize($manifest)
    {
        if (!is_array($manifest) || count($manifest) !== 5 ||
            !array_key_exists('version', $manifest) || $manifest['version'] !== 1 ||
            !isset($manifest['id']) || !is_string($manifest['id']) ||
            !preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/D', $manifest['id']) ||
            !array_key_exists('parent', $manifest) ||
            ($manifest['parent'] !== null && !self::digest($manifest['parent'])) ||
            !isset($manifest['files'], $manifest['deleted']) ||
            !is_array($manifest['files']) || !is_array($manifest['deleted'])) {
            self::fail('Invalid manifest');
        }
        $files = array();
        foreach ($manifest['files'] as $path => $entry) {
            $path = (string) $path;
            self::path($path);
            if (!is_array($entry) || count($entry) !== 2 || !isset($entry['sha256'], $entry['size']) ||
                !self::digest($entry['sha256']) || !is_int($entry['size']) || $entry['size'] < 0) {
                self::fail('Invalid file entry');
            }
            $files[$path] = array('sha256' => $entry['sha256'], 'size' => $entry['size']);
        }
        ksort($files, SORT_STRING);
        $deleted = array();
        $deleted_seen = array();
        foreach ($manifest['deleted'] as $key => $path) {
            if ($key !== count($deleted)) {
                self::fail('Deleted paths must be a list');
            }
            self::path($path);
            if (isset($files[$path]) || isset($deleted_seen[':' . $path])) {
                self::fail('Conflicting or duplicate path');
            }
            $deleted_seen[':' . $path] = true;
            $deleted[] = $path;
        }
        sort($deleted, SORT_STRING);
        if ($manifest['parent'] === null && $deleted) {
            self::fail('Base cannot contain deletions');
        }
        return array('version' => 1, 'id' => $manifest['id'], 'parent' => $manifest['parent'],
            'files' => $files, 'deleted' => $deleted);
    }

    /** Serialize a normalized manifest in its canonical JSON representation. */
    public static function canonical_json($manifest)
    {
        $normalized = self::normalize($manifest);
        if ($normalized['files']) {
            $normalized['files'] = (object) $normalized['files'];
        }
        $json = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            self::fail('Manifest is not valid UTF-8');
        }
        return $json;
    }

    /** Hash the canonical JSON representation; this is not authentication. */
    public static function manifest_hash($manifest)
    {
        return hash('sha256', self::canonical_json($manifest));
    }

    /**
     * Validate a complete, ordered linear chain and derive a point-in-time file map.
     * Each entry identifies the manifest containing the full file payload.
     * Expected head hash must come from a trusted, independently stored record.
     */
    public static function restore_plan($chain, $expected_head)
    {
        if (!is_array($chain) || !$chain || !self::digest($expected_head)) {
            self::fail('Missing chain or trusted head');
        }
        $previous = null;
        $ids = array();
        $state = array();
        foreach ($chain as $manifest) {
            $manifest = self::normalize($manifest);
            if ($manifest['parent'] !== $previous || isset($ids[$manifest['id']])) {
                self::fail('Broken chain or duplicate id');
            }
            $ids[$manifest['id']] = true;
            foreach ($manifest['deleted'] as $path) {
                if (!isset($state[$path])) {
                    self::fail('Deletion refers to missing file');
                }
                unset($state[$path]);
            }
            foreach ($manifest['files'] as $path => $entry) {
                $state[$path] = array('manifest' => $manifest['id'], 'sha256' => $entry['sha256'], 'size' => $entry['size']);
            }
            // Every point in the chain must represent a valid file tree.
            foreach ($state as $path => $entry) {
                $parts = explode('/', (string) $path);
                array_pop($parts);
                $prefix = '';
                foreach ($parts as $part) {
                    $prefix = $prefix === '' ? $part : $prefix . '/' . $part;
                    if (isset($state[$prefix])) {
                        self::fail('File and directory path conflict');
                    }
                }
            }
            $previous = self::manifest_hash($manifest);
        }
        if (!hash_equals($expected_head, $previous)) {
            self::fail('Head hash mismatch');
        }
        ksort($state, SORT_STRING);
        return $state;
    }

    /**
     * Compare a verified chain with a complete, successfully scanned snapshot.
     * The caller must establish completeness; false or omitted confirmation is
     * rejected because an incomplete scan would otherwise generate deletions.
     */
    public static function build_increment($chain, $expected_head, $id, $snapshot_files, $scan_complete)
    {
        if ($scan_complete !== true) {
            self::fail('A complete successful scan is required');
        }
        $old = self::restore_plan($chain, $expected_head);
        $snapshot = array('version' => 1, 'id' => $id, 'parent' => null,
            'files' => $snapshot_files, 'deleted' => array());
        // Validate paths, entries, UTF-8 and file/directory conflicts in the snapshot.
        $snapshot = self::normalize($snapshot);
        self::restore_plan(array($snapshot), self::manifest_hash($snapshot));
        $changed = array();
        foreach ($snapshot['files'] as $path => $entry) {
            if (!isset($old[$path]) || $old[$path]['sha256'] !== $entry['sha256'] ||
                $old[$path]['size'] !== $entry['size']) {
                $changed[$path] = $entry;
            }
        }
        $deleted = array();
        foreach ($old as $path => $entry) {
            if (!isset($snapshot['files'][$path])) {
                $deleted[] = (string) $path;
            }
        }
        $increment = self::normalize(array('version' => 1, 'id' => $id,
            'parent' => $expected_head, 'files' => $changed, 'deleted' => $deleted));
        $extended = array_values($chain);
        $extended[] = $increment;
        self::restore_plan($extended, self::manifest_hash($increment));
        return $increment;
    }

    /**
     * Verify one archive against an independently trusted manifest hash.
     * Entries are a complete iterable of arrays with path, type and stream.
     * Only regular files are accepted. Streams remain owned by the caller and
     * must be positioned at the start of the uncompressed payload.
     */
    public static function verify_archive($manifest, $expected_hash, $entries)
    {
        if (!self::digest($expected_hash) || !hash_equals($expected_hash, self::manifest_hash($manifest))) {
            self::fail('Archive manifest hash mismatch');
        }
        if (!is_array($entries) && !($entries instanceof Traversable)) {
            self::fail('Archive entries must be iterable');
        }
        $manifest = self::normalize($manifest);
        $seen = array();
        foreach ($entries as $entry) {
            if (!is_array($entry) || !isset($entry['path'], $entry['type'], $entry['stream']) ||
                !is_string($entry['path']) || $entry['type'] !== 'file') {
                self::fail('Invalid archive entry');
            }
            $path = $entry['path'];
            self::path($path);
            if (isset($seen[$path]) || !isset($manifest['files'][$path])) {
                self::fail('Duplicate or unexpected archive entry');
            }
            $seen[$path] = true;
            self::verify_stream($entry['stream'], $manifest['files'][$path]);
        }
        if (count($seen) !== count($manifest['files'])) {
            self::fail('Missing archive entry');
        }
    }

    /** Verify a payload stream before it is made available to a restore executor. */
    public static function verify_stream($stream, $entry)
    {
        if (!is_resource($stream) || !is_array($entry) || !isset($entry['sha256'], $entry['size']) ||
            !self::digest($entry['sha256']) || !is_int($entry['size']) || $entry['size'] < 0) {
            self::fail('Invalid payload or entry');
        }
        $context = hash_init('sha256');
        $size = 0;
        while (!feof($stream)) {
            $chunk = fread($stream, 65536);
            if ($chunk === false || ($chunk === '' && !feof($stream))) {
                throw new RuntimeException('Payload read failed');
            }
            $size += strlen($chunk);
            if ($size > $entry['size']) {
                throw new RuntimeException('Payload size mismatch');
            }
            hash_update($context, $chunk);
        }
        if ($size !== $entry['size'] || !hash_equals($entry['sha256'], hash_final($context))) {
            throw new RuntimeException('Payload integrity mismatch');
        }
    }

    /**
     * Plan deletion of an unneeded suffix only. Retained ids include active or
     * pinned points. Caller must lock storage and revalidate before deletion.
     */
    public static function retention_plan($chain, $expected_head, $retained_ids)
    {
        self::restore_plan($chain, $expected_head);
        if (!is_array($retained_ids) || !$retained_ids) {
            self::fail('At least one retained point is required');
        }
        $positions = array();
        foreach (array_values($chain) as $index => $manifest) {
            $positions[$manifest['id']] = $index;
        }
        $last = -1;
        foreach ($retained_ids as $id) {
            if (!is_string($id) || !isset($positions[$id])) {
                self::fail('Unknown retained point');
            }
            $last = max($last, $positions[$id]);
        }
        $delete = array();
        foreach (array_values($chain) as $index => $manifest) {
            if ($index > $last) {
                $delete[] = $manifest['id'];
            }
        }
        return array_reverse($delete);
    }
}
