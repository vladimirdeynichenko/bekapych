<?php

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The original may be inactive, but its settings, backups and cron are shared.
$bcs_wpvivid_self = realpath(__DIR__ . '/wpvivid-backuprestore.php');
foreach ((array) glob(WP_PLUGIN_DIR . '/*/wpvivid-backuprestore.php') as $bcs_wpvivid_file) {
    if (realpath($bcs_wpvivid_file) !== $bcs_wpvivid_self) {
        return;
    }
}
if (defined('WPVIVID_PLUGIN_VERSION') || function_exists('wpvivid_plugin_activate') || class_exists('WPvivid', false)) {
    return;
}

function bcs_wpvivid_clear_free_dir($directory){
    if(file_exists($directory)){
        if($dir_handle=@opendir($directory)){
            while($filename=readdir($dir_handle)){
                if($filename!='.' && $filename!='..'){
                    $subFile=$directory."/".$filename;
                    if(is_dir($subFile)){
                        bcs_wpvivid_clear_free_dir($subFile);
                    }
                    if(is_file($subFile)){
                        wp_delete_file($subFile);
                    }
                }
            }
            closedir($dir_handle);
            rmdir($directory);
        }
    }
}

$wpvivid_common_setting = get_option('wpvivid_common_setting', array());
if(!empty($wpvivid_common_setting))
{
    if(isset($wpvivid_common_setting['uninstall_clear_folder']) && $wpvivid_common_setting['uninstall_clear_folder'])
    {
        $wpvivid_local_setting = get_option('wpvivid_local_setting', array());
        if(isset($wpvivid_local_setting['path']))
        {

            $wpvivid_local_setting['path']=basename($wpvivid_local_setting['path']);
            $source_array=array('.', '..', 'plugins', 'themes', 'uploads', 'mu-plugins', 'languages', 'upgrade', 'cache');
            if(!empty($wpvivid_local_setting['path']) && !in_array($wpvivid_local_setting['path'], $source_array))
            {
                if(is_dir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$wpvivid_local_setting['path']))
                {
                    bcs_wpvivid_clear_free_dir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$wpvivid_local_setting['path']);
                }
            }
        }
        else
        {
            bcs_wpvivid_clear_free_dir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.'rubackups');
        }
    }
}

// Архивы остаются на диске — остаются и сведения о них: после новой установки копии снова будут в списке.
$bcs_wpvivid_local = get_option('wpvivid_local_setting', array());
$bcs_wpvivid_dir = isset($bcs_wpvivid_local['path']) ? $bcs_wpvivid_local['path'] : 'rubackups';
$bcs_wpvivid_kept = array();
foreach ((array) get_option('wpvivid_backup_list', array()) as $bcs_wpvivid_id => $bcs_wpvivid_backup)
{
    $bcs_wpvivid_files = isset($bcs_wpvivid_backup['backup']['files']) ? (array) $bcs_wpvivid_backup['backup']['files'] : array();
    foreach ($bcs_wpvivid_files as $bcs_wpvivid_file)
    {
        if (isset($bcs_wpvivid_file['file_name']) && is_file(WP_CONTENT_DIR . '/' . $bcs_wpvivid_dir . '/' . basename($bcs_wpvivid_file['file_name'])))
        {
            // Доступы к облаку вместе со списком не сохраняются.
            $bcs_wpvivid_backup['remote'] = array();
            $bcs_wpvivid_kept[$bcs_wpvivid_id] = $bcs_wpvivid_backup;
            break;
        }
    }
}

delete_option('wpvivid_schedule_setting');
delete_option('wpvivid_email_setting');
delete_option('wpvivid_compress_setting');
if (empty($bcs_wpvivid_kept))
{
    delete_option('wpvivid_local_setting');
}
delete_option('wpvivid_upload_setting');
delete_option('wpvivid_common_setting');
if (empty($bcs_wpvivid_kept))
{
    delete_option('wpvivid_backup_list');
}
else
{
    update_option('wpvivid_backup_list', $bcs_wpvivid_kept, 'no');
}
delete_option('wpvivid_backup_skipped_files');
delete_option('wpvivid_schedule_error');
delete_option('wpvivid_check_htaccess_rule_free');
delete_transient('wpvivid_backup_dir_state');
delete_option('wpvivid_task_list');
delete_option('wpvivid_init');
delete_option('wpvivid_remote_init');
delete_option('wpvivid_last_msg');
delete_option('wpvivid_download_cache');
delete_option('wpvivid_download_task');
delete_option('wpvivid_user_history');
delete_option('wpvivid_saved_api_token');
delete_option('wpvivid_import_list_cache');
delete_option('wpvivid_importer_task_list');
delete_option('wpvivid_list_cache');
delete_option('wpvivid_exporter_task_list');
delete_option('wpvivid_need_review');
delete_option('wpvivid_review_msg');
delete_option('wpvivid_review_time');
delete_option('wpvivid_review_type');
delete_option('wpvivid_migrate_status');
delete_option('clean_task');
delete_option('cron_backup_count');
delete_option('wpvivid_backup_success_count');
delete_option('wpvivid_backup_error_array');
delete_option('wpvivid_amazons3_notice');
delete_option('wpvivid_hide_mwp_tab_page_v1');
delete_option('wpvivid_hide_wp_cron_notice');
delete_option('wpvivid_transfer_error_array');
delete_option('wpvivid_transfer_success_count');
delete_option('wpvivid_api_token');
delete_option('wpvivid_download_task_v2');
delete_option('wpvivid_export_list');
delete_option('wpvivid_backup_report');
delete_option('wpvivid_backup_reports');
delete_option('wpvivid_options_db_version');

$options=get_option('wpvivid_staging_options',array());
$staging_keep_setting=isset($options['staging_keep_setting']) ? $options['staging_keep_setting'] : true;
if($staging_keep_setting)
{

}
else
{
    delete_option('wpvivid_staging_task_list');
    delete_option('wpvivid_staging_task_cancel');
    delete_option('wpvivid_staging_options');
    delete_option('wpvivid_staging_history');
    delete_option('wpvivid_staging_list');
}

if (!defined('WPVIVID_MAIN_SCHEDULE_EVENT')) {
    define('WPVIVID_MAIN_SCHEDULE_EVENT','wpvivid_main_schedule_event');
}

foreach (array(WPVIVID_MAIN_SCHEDULE_EVENT, 'wpvivid_resume_schedule_event', 'wpvivid_task_monitor_event', 'wpvivid_task_monitor_event_2', 'wpvivid_backup_2_schedule_event', 'wpvivid_clean_backing_up_data_event', 'wpvivid_clean_backup_record_event', 'wpvivid_clean_backup_2_data_event') as $bcs_wpvivid_event)
{
    wp_unschedule_hook($bcs_wpvivid_event);
}
