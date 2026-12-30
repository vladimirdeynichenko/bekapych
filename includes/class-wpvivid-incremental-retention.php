<?php
/**
 * Experimental standalone whole-chain retention planner; not connected to the plugin.
 * Load class-wpvivid-incremental-chain.php before calling plan().
 *
 * $chains is a complete list of arrays with exactly 'manifests' (a nonempty,
 * base-first list) and 'head' (an independently trusted SHA-256). $retained_ids
 * is an explicit nonempty list, including every active and pinned point. Every
 * retained id must occur exactly once in the inventory. A chain containing any
 * retained point is kept in its entirety. The result is a list of lists of ids,
 * one per unneeded chain, in input chain order and reverse manifest order.
 *
 * All limits are required non-negative integers: max_chains, max_manifests,
 * max_manifest_entries (files and deletions across the inventory), and
 * max_retained_ids. They bound counts, not bytes or verification runtime.
 *
 * The caller is responsible for establishing inventory completeness, supplying
 * trusted heads, concurrency protection and revalidation through deletion, and
 * deleting the corresponding objects. This planner neither accesses storage nor
 * deletes files or changes heads. Hashes alone do not authenticate inventory.
 */
class WPvivid_Incremental_Retention
{
    private static function is_list($value)
    {
        if (!is_array($value)) {
            return false;
        }
        $index = 0;
        foreach ($value as $key => $unused) {
            if ($key !== $index++) {
                return false;
            }
        }
        return true;
    }

    public static function plan($chains, $retained_ids, $limits)
    {
        $names = array('max_chains', 'max_manifests', 'max_manifest_entries', 'max_retained_ids');
        if (!is_array($limits) || count($limits) !== count($names)) {
            throw new InvalidArgumentException('All retention limits are required');
        }
        foreach ($names as $name) {
            if (!array_key_exists($name, $limits) || !is_int($limits[$name]) || $limits[$name] < 0) {
                throw new InvalidArgumentException('Invalid retention limit: ' . $name);
            }
        }
        if (!self::is_list($chains) || count($chains) > $limits['max_chains'] ||
            !self::is_list($retained_ids) || !$retained_ids || count($retained_ids) > $limits['max_retained_ids']) {
            throw new InvalidArgumentException('Invalid inventory or retained ids, or limit exceeded');
        }
        $ids = array();
        $chain_ids = array();
        $manifest_count = 0;
        $entry_count = 0;
        foreach ($chains as $chain) {
            if (!is_array($chain) || count($chain) !== 2 || !array_key_exists('manifests', $chain) ||
                !array_key_exists('head', $chain) || !self::is_list($chain['manifests']) || !$chain['manifests']) {
                throw new InvalidArgumentException('Invalid chain inventory');
            }
            $count = count($chain['manifests']);
            if ($count > $limits['max_manifests'] - $manifest_count) {
                throw new InvalidArgumentException('Manifest limit exceeded');
            }
            $manifest_count += $count;
            foreach ($chain['manifests'] as $manifest) {
                if (!is_array($manifest) || !isset($manifest['files'], $manifest['deleted']) ||
                    !is_array($manifest['files']) || !is_array($manifest['deleted'])) {
                    throw new InvalidArgumentException('Invalid manifest');
                }
                foreach (array(count($manifest['files']), count($manifest['deleted'])) as $count) {
                    if ($count > $limits['max_manifest_entries'] - $entry_count) {
                        throw new InvalidArgumentException('Manifest entry limit exceeded');
                    }
                    $entry_count += $count;
                }
            }
            WPvivid_Incremental_Chain::restore_plan($chain['manifests'], $chain['head']);
            $current = array();
            foreach ($chain['manifests'] as $manifest) {
                $id = $manifest['id'];
                $key = ':' . $id;
                if (isset($ids[$key])) {
                    throw new InvalidArgumentException('Duplicate inventory id');
                }
                $ids[$key] = count($chain_ids);
                $current[] = $id;
            }
            $chain_ids[] = $current;
        }
        $keep = array();
        $seen = array();
        foreach ($retained_ids as $id) {
            if (!is_string($id) || !isset($ids[':' . $id]) || isset($seen[':' . $id])) {
                throw new InvalidArgumentException('Unknown, invalid or duplicate retained id');
            }
            $seen[':' . $id] = true;
            $keep[$ids[':' . $id]] = true;
        }
        $plan = array();
        foreach ($chain_ids as $index => $current) {
            if (!isset($keep[$index])) {
                $plan[] = array_reverse($current);
            }
        }
        return $plan;
    }
}
