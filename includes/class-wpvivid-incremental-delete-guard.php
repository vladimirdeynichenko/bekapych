<?php
/**
 * Experimental standalone classifier, not a production deletion guard.
 *
 * classify() accepts a complete sequential list of exactly ['id', 'parent']
 * records, a completeness assertion strictly equal to true, a candidate ID,
 * and a required non-negative integer maximum record count. IDs are nonempty
 * strings; parent is null or another ID. Returns allowed, blocked, or unknown.
 * The limit bounds record count, not ID length or memory consumption.
 *
 * Completeness is asserted by the caller, not established by this class. An
 * allowed result only describes dependencies in the supplied snapshot; it does
 * not account for active, pinned, or otherwise protected backups. Production
 * use requires independent protection checks, synchronization against concurrent
 * changes, and revalidation of the complete inventory through deletion. This
 * classifier performs no storage access or deletion.
 */
class WPvivid_Incremental_Delete_Guard
{
    public static function classify($inventory, $complete, $candidate, $max_records)
    {
        try {
            return self::classify_inventory($inventory, $complete, $candidate, $max_records);
        } catch (Throwable $error) {
            return 'unknown';
        }
    }

    private static function classify_inventory($inventory, $complete, $candidate, $max_records)
    {
        if ($complete !== true || !is_int($max_records) || $max_records < 0 ||
            !is_array($inventory) || count($inventory) > $max_records ||
            !is_string($candidate) || $candidate === '') {
            return 'unknown';
        }

        $parents = array();
        $children = array();
        $index = 0;
        foreach ($inventory as $key => $record) {
            if ($key !== $index++ || !is_array($record) || count($record) !== 2 ||
                !array_key_exists('id', $record) || !array_key_exists('parent', $record) ||
                !is_string($record['id']) || $record['id'] === '' ||
                ($record['parent'] !== null && (!is_string($record['parent']) || $record['parent'] === ''))) {
                return 'unknown';
            }
            // Prefix keys to prevent PHP from coercing numeric string IDs to integers.
            $id = ':' . $record['id'];
            if (array_key_exists($id, $parents)) {
                return 'unknown';
            }
            $parents[$id] = $record['parent'] === null ? null : ':' . $record['parent'];
            if ($record['parent'] !== null) {
                $children[':' . $record['parent']] = true;
            }
        }

        // Walk parent pointers iteratively, marking finished paths to keep O(n).
        $finished = array();
        foreach ($parents as $id => $unused) {
            $path = array();
            $current = $id;
            while ($current !== null && !isset($finished[$current])) {
                if (!array_key_exists($current, $parents) || isset($path[$current])) {
                    return 'unknown';
                }
                $path[$current] = true;
                $current = $parents[$current];
            }
            foreach ($path as $visited => $unused_path) {
                $finished[$visited] = true;
            }
        }

        $candidate_key = ':' . $candidate;
        if (!array_key_exists($candidate_key, $parents)) {
            return 'unknown';
        }
        return isset($children[$candidate_key]) ? 'blocked' : 'allowed';
    }
}
