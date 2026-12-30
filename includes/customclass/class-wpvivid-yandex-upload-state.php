<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

/**
 * Immutable local upload bookkeeping, not proof of remote ownership.
 * The caller must persist each returned snapshot before acting on it, serialize
 * concurrent writers, and supply non-secret task and storage identifiers.
 */
final class WPvivid_Yandex_Upload_State
{
    private $snapshot;

    private function __construct($snapshot)
    {
        $this->snapshot = $snapshot;
    }

    private static function identifier($id)
    {
        if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/D', $id)) {
            throw new InvalidArgumentException('Invalid upload state identifier.');
        }
    }

    private static function fields($value, $expected)
    {
        if (!is_array($value) || count($value) !== count($expected)) {
            return false;
        }
        foreach ($expected as $key) {
            if (!array_key_exists($key, $value)) {
                return false;
            }
        }
        return true;
    }

    /** Load the already persisted attempt; filenames are deliberately not copied. */
    public static function create($task_id, $storage_id, $attempt_id)
    {
        self::identifier($task_id);
        self::identifier($storage_id);
        $attempt = WPvivid_Yandex_Attempt::get($attempt_id);
        $files = array();
        foreach ($attempt['files'] as $key) {
            $files[$key] = 'planned';
        }
        return new self(array(
            'version' => 1,
            'task_id' => $task_id,
            'storage_id' => $storage_id,
            'attempt_id' => $attempt_id,
            'files' => $files,
        ));
    }

    /** Restore only an exact snapshot matching the still-persisted attempt. */
    public static function restore($snapshot)
    {
        if (!self::fields($snapshot, array('version', 'task_id', 'storage_id', 'attempt_id', 'files')) || $snapshot['version'] !== 1) {
            throw new InvalidArgumentException('Invalid upload state snapshot.');
        }
        self::identifier($snapshot['task_id']);
        self::identifier($snapshot['storage_id']);
        $attempt = WPvivid_Yandex_Attempt::get($snapshot['attempt_id']);
        if (!is_array($snapshot['files']) || count($snapshot['files']) !== count($attempt['files'])) {
            throw new InvalidArgumentException('Invalid upload state files.');
        }
        $files = array();
        foreach ($attempt['files'] as $key) {
            if (!array_key_exists($key, $snapshot['files']) || !in_array($snapshot['files'][$key], array('planned', 'sending', 'verified'), true)) {
                throw new InvalidArgumentException('Invalid upload state files.');
            }
        }
        foreach ($snapshot['files'] as $key => $stage) {
            $files[$key] = $stage;
        }
        return new self(array(
            'version' => $snapshot['version'],
            'task_id' => $snapshot['task_id'],
            'storage_id' => $snapshot['storage_id'],
            'attempt_id' => $snapshot['attempt_id'],
            'files' => $files,
        ));
    }

    public function snapshot()
    {
        return $this->snapshot;
    }

    private function transition($key, $from, $to)
    {
        if (!is_string($key) || !array_key_exists($key, $this->snapshot['files']) || $this->snapshot['files'][$key] !== $from) {
            throw new LogicException('Invalid upload state transition.');
        }
        $snapshot = $this->snapshot;
        $snapshot['files'][$key] = $to;
        return new self($snapshot);
    }

    /** Persist the returned sending state before issuing a network request. */
    public function start_sending($key)
    {
        return $this->transition($key, 'planned', 'sending');
    }

    /** Call only after external confirmation for this exact key and attempt. */
    public function confirm_verified($key)
    {
        return $this->transition($key, 'sending', 'verified');
    }
}
