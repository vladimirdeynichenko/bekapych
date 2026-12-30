<?php
/**
 * Standalone, read-only inventory of the minimum core tables for one network.
 *
 * Load explicitly; this class is not wired into backup or preflight. run()
 * requires Multisite, a working wpdb connection and a positive site limit.
 * It reads every blog row in the current network, including non-public, deleted,
 * archived and spam sites. Exceeding the limit or a query failure throws rather
 * than returning a partial inventory. No site context is switched.
 *
 * The result is only a minimum set of expected core table names, not a complete
 * backup manifest or a test of existence, readability or restorability. Optional
 * core tables (including links, blogmeta, signups and registration_log), plugin
 * tables, files and other networks are outside this contract. Global tables may
 * be shared with other networks. The caller must account for concurrent changes,
 * table mapping/drop-ins and its own authorization before using the result.
 */
class WPvivid_Network_Table_Inventory
{
    /**
     * Check a dumper's table names against the minimum inventory. This does not
     * establish that the selection is complete, isolated or restorable.
     */
    public static function verify_selection($max_sites, $selected_tables)
    {
        if (!is_array($selected_tables)) {
            throw new InvalidArgumentException('A table selection is required');
        }
        $selected = array();
        foreach ($selected_tables as $table) {
            if (!is_string($table) || $table === '' || isset($selected[$table])) {
                throw new InvalidArgumentException('Invalid or duplicate selected table');
            }
            $selected[$table] = true;
        }
        $inventory = self::run($max_sites);
        $required = $inventory['global_tables'];
        foreach ($inventory['site_tables'] as $tables) {
            $required = array_merge($required, $tables);
        }
        foreach ($required as $table) {
            if (!isset($selected[$table])) {
                throw new RuntimeException('A required network table is missing from the selection');
            }
        }
        return $inventory;
    }

    public static function run($max_sites)
    {
        global $wpdb;
        if (!is_int($max_sites) || $max_sites < 1 || $max_sites === PHP_INT_MAX) {
            throw new InvalidArgumentException('A positive bounded site limit is required');
        }
        if (!is_multisite() || !is_object($wpdb)) {
            throw new RuntimeException('A Multisite database is required');
        }
        $network_id = get_current_network_id();
        if (!is_numeric($network_id) || (int) $network_id < 1) {
            throw new RuntimeException('Invalid current network ID');
        }
        foreach (array('blogs', 'site', 'sitemeta', 'users', 'usermeta') as $name) {
            if (!isset($wpdb->$name) || !is_string($wpdb->$name) || $wpdb->$name === '') {
                throw new RuntimeException('Missing WordPress table mapping: ' . $name);
            }
        }
        // Escape the identifier separately: prepare() placeholders are for values.
        $blogs = '`' . str_replace('`', '``', $wpdb->blogs) . '`';
        $sql = $wpdb->prepare("SELECT blog_id FROM $blogs WHERE site_id = %d ORDER BY blog_id LIMIT %d", (int) $network_id, $max_sites + 1);
        $ids = $wpdb->get_col($sql);
        if (!empty($wpdb->last_error) || !is_array($ids) || !$ids || count($ids) > $max_sites) {
            throw new RuntimeException('Unable to enumerate all sites in the current network');
        }
        $global = array($wpdb->users, $wpdb->usermeta, $wpdb->site, $wpdb->sitemeta, $wpdb->blogs);
        $seen = array();
        foreach ($global as $table) {
            if (isset($seen[$table])) {
                throw new RuntimeException('Ambiguous WordPress table mapping');
            }
            $seen[$table] = true;
        }
        $site_tables = array();
        $suffixes = array('posts', 'postmeta', 'comments', 'commentmeta', 'terms', 'term_taxonomy', 'term_relationships', 'termmeta', 'options');
        foreach ($ids as $id) {
            if ((!is_int($id) && (!is_string($id) || !ctype_digit($id))) || (int) $id < 1 || (string) (int) $id !== (string) $id) {
                throw new RuntimeException('Invalid site ID in network');
            }
            $id = (int) $id;
            if (isset($site_tables[$id])) {
                throw new RuntimeException('Duplicate site ID in network');
            }
            $prefix = $wpdb->get_blog_prefix($id);
            if (!is_string($prefix) || $prefix === '') {
                throw new RuntimeException('Invalid site table prefix');
            }
            $site_tables[$id] = array();
            foreach ($suffixes as $suffix) {
                $table = $prefix . $suffix;
                if (isset($seen[$table])) {
                    throw new RuntimeException('Ambiguous WordPress table mapping');
                }
                $seen[$table] = true;
                $site_tables[$id][] = $table;
            }
        }
        return array('network_id' => (int) $network_id, 'global_tables' => $global, 'site_tables' => $site_tables);
    }
}
