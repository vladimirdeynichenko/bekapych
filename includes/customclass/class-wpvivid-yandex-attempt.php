<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

/** Immutable, locally persisted names reserved for one upload attempt. */
final class WPvivid_Yandex_Attempt
{
    const PREFIX = 'wpvivid_yandex_attempt_';

    private static function identifier($id)
    {
        if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/D', $id)) {
            throw new InvalidArgumentException('Invalid Yandex attempt identifier.');
        }
        return $id;
    }

    private static function filename($name)
    {
        if (!is_string($name) || $name === '' || strlen($name) > 200 || !preg_match('//u', $name) || $name === '.' || $name === '..' || preg_match('/[\x00-\x1f\x7f\\\\\/:]/', $name)) {
            throw new InvalidArgumentException('Invalid Yandex backup filename.');
        }
        $key = array($name => true);
        if (!is_string(key($key))) {
            throw new InvalidArgumentException('Invalid Yandex backup filename.');
        }
        return $name;
    }

    /** Reserve names before sending any bytes; each attempt must use a new ID. */
    public static function create($names)
    {
        if (!is_array($names) || !$names || count($names) > 10000) {
            throw new InvalidArgumentException('Invalid Yandex backup file list.');
        }
        $id = bin2hex(random_bytes(16));
        $files = array();
        foreach ($names as $name) {
            self::filename($name);
            if (isset($files[$name])) {
                throw new InvalidArgumentException('Duplicate Yandex backup filename.');
            }
            // Temporary names do not include user-controlled path components.
            $files[$name] = '.wpvivid-upload-' . $id . '-' . bin2hex(random_bytes(16));
        }
        $record = array('version' => 1, 'id' => $id, 'files' => $files);
        if (!add_option(self::PREFIX . $id, $record, '', 'no')) {
            throw new RuntimeException('Yandex attempt could not be stored.');
        }
        if (get_option(self::PREFIX . $id, false) !== $record) {
            throw new RuntimeException('Yandex attempt could not be confirmed.');
        }
        return $record;
    }

    public static function get($id)
    {
        self::identifier($id);
        $record = get_option(self::PREFIX . $id, false);
        if (!is_array($record) || !isset($record['version'], $record['id'], $record['files']) || $record['version'] !== 1 || $record['id'] !== $id || !is_array($record['files']) || !$record['files'] || count($record['files']) > 10000) {
            throw new RuntimeException('Yandex attempt is missing or invalid.');
        }
        $seen = array();
        foreach ($record['files'] as $name => $temporary) {
            self::filename($name);
            if (!is_string($temporary) || !preg_match('/\A\.wpvivid-upload-' . $id . '-[a-f0-9]{32}\z/D', $temporary) || isset($seen[$temporary])) {
                throw new RuntimeException('Yandex attempt is missing or invalid.');
            }
            $seen[$temporary] = true;
        }
        return $record;
    }

    /** Forget only after all remote operations and their outcomes are resolved. */
    public static function forget($id)
    {
        self::identifier($id);
        return delete_option(self::PREFIX . $id);
    }
}
