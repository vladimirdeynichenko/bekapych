<?php
/**

 * @since             0.9.1
 * @package           wpvivid
 *
 * @wordpress-plugin
 * Plugin Name:       Бэкапыч
 * Description:       Резервное копирование, восстановление и перенос сайтов WordPress, расписание копий и отправка в удалённые хранилища.
 * Version:           1.1.5
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Network:           true
 * Update URI:        https://github.com/vladimirdeynichenko/bekapych

 * License:           GPL-3.0+
 * License URI:       http://www.gnu.org/copyleft/gpl.html
 * Text Domain:       wpvivid-backuprestore
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
    die;
}

// Both plugins declare the same global functions, so their declarations must
// remain conditional even when this file is included in the same request.

$bcs_wpvivid_active = (array) get_option('active_plugins', array());
$bcs_wpvivid_network_active = is_multisite() ? (array) get_site_option('active_sitewide_plugins', array()) : array();
$bcs_wpvivid_action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
$bcs_wpvivid_action2 = isset($_REQUEST['action2']) && is_string($_REQUEST['action2']) ? $_REQUEST['action2'] : '';
$bcs_wpvivid_requested = isset($_REQUEST['plugin']) && is_string($_REQUEST['plugin']) ? array($_REQUEST['plugin']) : array();
if (isset($_REQUEST['checked']) && is_array($_REQUEST['checked']))
{
    $bcs_wpvivid_requested = array_merge($bcs_wpvivid_requested, $_REQUEST['checked']);
}
$bcs_wpvivid_self = plugin_basename(__FILE__);
$bcs_wpvivid_is_peer = function ($plugin) use ($bcs_wpvivid_self) {
    return is_string($plugin) && $plugin !== $bcs_wpvivid_self && basename($plugin) === 'wpvivid-backuprestore.php';
};
$bcs_wpvivid_is_activation = in_array($bcs_wpvivid_action, array('activate', 'activate-selected'), true) || in_array($bcs_wpvivid_action2, array('activate', 'activate-selected'), true);
$bcs_wpvivid_activating_original = $bcs_wpvivid_is_activation && (bool) array_filter($bcs_wpvivid_requested, $bcs_wpvivid_is_peer);
$bcs_wpvivid_conflict = (bool) array_filter($bcs_wpvivid_active, $bcs_wpvivid_is_peer) || (bool) array_filter(array_keys($bcs_wpvivid_network_active), $bcs_wpvivid_is_peer) || defined('WPVIVID_PLUGIN_VERSION') || function_exists('wpvivid_plugin_activate') || class_exists('WPvivid', false) || $bcs_wpvivid_activating_original;

if ($bcs_wpvivid_conflict)
{
    if (!$bcs_wpvivid_activating_original && (in_array($bcs_wpvivid_action, array('activate', 'activate-selected'), true) || in_array($bcs_wpvivid_action2, array('activate', 'activate-selected'), true)) && in_array(plugin_basename(__FILE__), $bcs_wpvivid_requested, true))
    {
        wp_die('Бэкапыч нельзя активировать одновременно с WPvivid или другой копией форка. Сначала деактивируйте конфликтующий плагин; удалять его и общие данные не требуется.');
    }
    $bcs_wpvivid_notice = function () {
        echo '<div class="notice notice-error"><p>Бэкапыч не запущен из-за конфликта с WPvivid или другой копией форка. Деактивируйте конфликтующий плагин; общие данные удалять не нужно.</p></div>';
    };
    add_action('admin_notices', $bcs_wpvivid_notice);
    add_action('network_admin_notices', $bcs_wpvivid_notice);
}
else
{

add_filter('wpvivid_get_main_admin_menus', function ($menu) {
    if (strpos(determine_locale(), 'ru_') === 0 || determine_locale() === 'ru') {
        $menu['page_title'] = 'Бэкапыч';
    }
    return $menu;
}, 100);

add_filter('wpvivid_get_admin_menus', function ($menus) {
    if (strpos(determine_locale(), 'ru_') === 0 || determine_locale() === 'ru') {
        foreach ($menus as &$menu) {
            if (in_array($menu['page_title'], array('Backup Cloud Scheduler', 'WPvivid Backup'), true)) {
                $menu['page_title'] = 'Бэкапыч';
            }
        }
        unset($menu);
    }
    return $menus;
}, 100);

// Номер берётся из заголовка файла: при выпуске он меняется в одном месте
define( 'BCS_WPVIVID_FORK_VERSION', get_file_data(__FILE__, array('version' => 'Version'))['version'] );
// Номер копии или журнала, он же часть имени файла. Угадать нельзя: папка с копиями на nginx бывает открыта.
// Вид прежний, 13 знаков 0-9a-f, поэтому старые копии и новые разбираются одинаково
function bekapych_new_id()
{
    return 'wpvivid-' . substr(bin2hex(random_bytes(7)), 0, 13);
}
define( 'WPVIVID_PLUGIN_VERSION', '0.9.139' );
//
define('WPVIVID_RESTORE_INIT','init');
define('WPVIVID_RESTORE_READY','ready');
define('WPVIVID_RESTORE_COMPLETED','completed');
define('WPVIVID_RESTORE_RUNNING','running');
define('WPVIVID_RESTORE_ERROR','error');
define('WPVIVID_RESTORE_WAIT','wait');
define('WPVIVID_RESTORE_TIMEOUT',180);

define('WPVIVID_PLUGIN_SLUG','WPvivid');
define('WPVIVID_PLUGIN_NAME',plugin_basename(__FILE__));
define('WPVIVID_PLUGIN_URL',plugins_url('',__FILE__));
define('WPVIVID_PLUGIN_DIR',dirname(__FILE__));
require_once WPVIVID_PLUGIN_DIR . '/includes/bekapych-update.php';
if (is_admin()) {
    require_once WPVIVID_PLUGIN_DIR . '/includes/customclass/class-wpvivid-yandex-diagnostic.php';
    add_action('wp_ajax_wpvivid_yandex_diagnostic', array('WPvivid_Yandex_Diagnostic', 'handle'));
    require_once WPVIVID_PLUGIN_DIR . '/includes/customclass/class-wpvivid-yandex-cas-admin.php';
    add_action('wp_ajax_wpvivid_yandex_cas', array('WPvivid_Yandex_CAS_Admin', 'handle'));
}
define('WPVIVID_PLUGIN_DIR_URL',plugin_dir_url(__FILE__).'admin/');
define('WPVIVID_PLUGIN_IMAGES_URL',WPVIVID_PLUGIN_URL.'/admin/partials/images/');
//We set a long enough default execution time (10 min) to ensure that the backup process can be completed.
define('WPVIVID_MAX_EXECUTION_TIME',300);
define('WPVIVID_RESTORE_MAX_EXECUTION_TIME', 300);
define('WPVIVID_MEMORY_LIMIT','512M');
define('WPVIVID_RESTORE_MEMORY_LIMIT','512M');
define('WPVIVID_MIGRATE_SIZE', '2048');
//If the server uses fastcgi then default execution time should be set to 2 min for more efficient.
define('WPVIVID_MAX_EXECUTION_TIME_FCGI',180);
//Default number of reserved backups
define('WPVIVID_MAX_BACKUP_COUNT',7);
define('WPVIVID_DEFAULT_BACKUP_COUNT',3);
define('WPVIVID_DEFAULT_COMPRESS_TYPE','zip');
//Max zip file size.
define('WPVIVID_DEFAULT_MAX_FILE_SIZE',200);
//Instruct PclZip to use all the time temporary files to create the zip archive or not.The default value is 1.
define('WPVIVID_DEFAULT_USE_TEMP',1);
//Instruct PclZip to use temporary files for files with size greater than.The default value is 16M.
define('WPVIVID_DEFAULT_USE_TEMP_SIZE',16);
//Exclude the files which is larger than.The default value is 0 means unlimited.
define('WPVIVID_DEFAULT_EXCLUDE_FILE_SIZE',0);
//Add a file in an archive without compressing the file.The default value is 200.
define('WPVIVID_DEFAULT_NO_COMPRESS',true);
//Backup save folder under WP_CONTENT_DIR
define('WPVIVID_DEFAULT_BACKUP_DIR','rubackups');
//Log save folder under WP_CONTENT_DIR
define('WPVIVID_DEFAULT_LOG_DIR',WPVIVID_DEFAULT_BACKUP_DIR.DIRECTORY_SEPARATOR.'wpvivid_log');
//Old files folder under WPVIVID_DEFAULT_BACKUP_DIR
define('WPVIVID_DEFAULT_ROLLBACK_DIR','wpvivid-old-files');
//
define('WPVIVID_DEFAULT_ADMIN_BAR', true);
define('WPVIVID_DEFAULT_TAB_MENU', true);
define('WPVIVID_DEFAULT_DOMAIN_INCLUDE', true);
//
define('WPVIVID_DEFAULT_ESTIMATE_BACKUP', true);
//Specify the folder and database to be backed up
define('WPVIVID_DEFAULT_SUBPACKAGE_PLUGIN_UPLOAD', false);

//define schedule hooks
define('WPVIVID_MAIN_SCHEDULE_EVENT','wpvivid_main_schedule_event');
define('WPVIVID_RESUME_SCHEDULE_EVENT','wpvivid_resume_schedule_event');
define('WPVIVID_CLEAN_BACKING_UP_DATA_EVENT','wpvivid_clean_backing_up_data_event');
define('WPVIVID_TASK_MONITOR_EVENT','wpvivid_task_monitor_event');
define('WPVIVID_CLEAN_BACKUP_RECORD_EVENT','wpvivid_clean_backup_record_event');
//backup resume retry times
define('WPVIVID_RESUME_RETRY_TIMES',6);
define('WPVIVID_RESUME_INTERVAL',60);

define('WPVIVID_REMOTE_CONNECT_RETRY_TIMES','3');
define('WPVIVID_REMOTE_CONNECT_RETRY_INTERVAL','3');

define('WPVIVID_PACK_SIZE',1 << 20);

define('WPVIVID_SUCCESS','success');
define('WPVIVID_FAILED','failed');

if (!defined('WPVIVID_FREE_PHPSECLIB_MAJOR'))
{
    define('WPVIVID_FREE_PHPSECLIB_MAJOR', 3);
}

if (!defined('WPVIVID_FREE_PHPSECLIB_VERSION'))
{
    define('WPVIVID_FREE_PHPSECLIB_VERSION', '3.0.57');
}

define('WPVIVID_PHPSECLIB3_MIN_PRO_VERSION', '2.2.53');

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
//when active plugin redirect plugin page.


function wpvivid_plugin_activate()
{
    require_once WPVIVID_PLUGIN_DIR . '/includes/class-wpvivid-option.php';
    WPvivid_Option::maybe_upgrade(true);

    $dir=get_option('wpvivid_local_setting');

    if(!isset($dir['path']))
    {
        $backup_dir=WPVIVID_DEFAULT_BACKUP_DIR;
        $backup_log_dir=WPVIVID_DEFAULT_LOG_DIR;
    }
    else
    {
        $backup_dir=$dir['path'];
        $backup_log_dir=$dir['path'].DIRECTORY_SEPARATOR.'wpvivid_log';
    }

    // Validate every stored-path destination before activation writes any files.
    require_once WPVIVID_PLUGIN_DIR . '/includes/class-wpvivid-setting.php';
    WPvivid_Setting::validate_child_directory(WP_CONTENT_DIR, $backup_dir);
    WPvivid_Setting::validate_content_directory($backup_log_dir . DIRECTORY_SEPARATOR . 'error');

    if(!is_dir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_dir))
    {
        @mkdir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_dir,0777,true);
        @fopen(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_dir.DIRECTORY_SEPARATOR.'index.html', 'x');
        $tempfile=@fopen(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_dir.DIRECTORY_SEPARATOR.'.htaccess', 'x');
        if($tempfile)
        {
            $text=WPvivid_Setting::DENY_RULES;
            fwrite($tempfile,$text );
            fclose($tempfile);
        }
    }
    if(!is_dir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_log_dir))
    {
        @mkdir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_log_dir,0777,true);
        @fopen(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_log_dir.DIRECTORY_SEPARATOR.'index.html', 'x');
        $tempfile=@fopen(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_log_dir.DIRECTORY_SEPARATOR.'.htaccess', 'x');
        if($tempfile)
        {
            $text=WPvivid_Setting::DENY_RULES;
            fwrite($tempfile,$text );
            fclose($tempfile);
        }
    }
    if(!is_dir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_log_dir.DIRECTORY_SEPARATOR.'error'))
    {
        @mkdir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_log_dir.DIRECTORY_SEPARATOR.'error',0777,true);
        @fopen(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_log_dir.DIRECTORY_SEPARATOR.'error'.DIRECTORY_SEPARATOR.'index.html', 'x');
        $tempfile=@fopen(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.$backup_log_dir.DIRECTORY_SEPARATOR.'error'.DIRECTORY_SEPARATOR.'.htaccess', 'x');
        if($tempfile)
        {
            $text=WPvivid_Setting::DENY_RULES;
            fwrite($tempfile,$text );
            fclose($tempfile);
        }
    }

    //A flag to determine whether plugin had been initialized
    $init=get_option('wpvivid_init', 'not init');
    if($init=='not init')
    {
        include_once WPVIVID_PLUGIN_DIR . '/includes/class-wpvivid-setting.php';
        //Initialization settings
        WPvivid_Setting::init_option();
        update_option('wpvivid_init','init','no');
    }

    $wpvivid_remote_init=get_option('wpvivid_remote_init', 'not init');
    if($wpvivid_remote_init=='not init')
    {
        include_once WPVIVID_PLUGIN_DIR . '/includes/class-wpvivid-setting.php';
        wpvivid_init_remote_option();
        update_option('wpvivid_remote_init','init','no');
    }

    add_option('wpvivid_do_activation_redirect', true);
}

function wpvivid_init_plugin_redirect()
{
    if (get_option('wpvivid_do_activation_redirect', false))
    {
        delete_option('wpvivid_do_activation_redirect');

        $active_plugins = get_option('active_plugins');
        if(!function_exists('get_plugins'))
            require_once(ABSPATH . 'wp-admin/includes/plugin.php');
        $plugins=get_plugins();
        $pro_wpvivid_slug='wpvivid-backup-pro/wpvivid-backup-pro.php';
        $b_redirect_pro=false;
        if(!empty($plugins))
        {
            if(isset($plugins[$pro_wpvivid_slug]))
            {
                if(in_array($pro_wpvivid_slug, $active_plugins))
                {
                    $b_redirect_pro=true;
                }
            }
        }

        if($b_redirect_pro)
        {
            $url=apply_filters('wpvivid_backup_activate_redirect_url','admin.php?page=wpvivid-dashboard');
            if (is_multisite())
            {
                wp_redirect(network_admin_url().$url);
            }
            else
            {
                wp_redirect(admin_url().$url);
            }
        }
        else
        {
            $url=apply_filters('wpvivid_backup_activate_redirect_url','admin.php?page=WPvivid');
            if (is_multisite())
            {
                wp_redirect(network_admin_url().$url);
            }
            else
            {
                wp_redirect(admin_url().$url);
            }
        }
    }
}

function wpvivid_init_remote_option()
{
    $remoteslist=WPvivid_Setting::get_all_remote_options();
    foreach ($remoteslist as $key=>$value)
    {
        if(!array_key_exists('options',$value))
        {
            continue;
        }
        $remote = array();
        if($value['type'] === 'ftp')
        {
            $remote['host']=$value['options']['host'];
            $remote['username']=$value['options']['username'];
            $remote['password']=$value['options']['password'];
            $remote['path']=$value['options']['path'];
            $remote['name']=$value['options']['name'];
            $remote['passive']=$value['options']['passive'];
            $value['type'] = strtolower($value['type']);
            $remote['type']=$value['type'];
            $remoteslist[$key]=$remote;
        }
        elseif ($value['type'] === 'sftp')
        {
            $remote['host']=$value['options']['host'];
            $remote['username']=$value['options']['username'];
            $remote['password']=$value['options']['password'];
            $remote['path']=$value['options']['path'];
            $remote['name']=$value['options']['name'];
            $remote['port']=$value['options']['port'];
            $value['type'] = strtolower($value['type']);
            $remote['type']=$value['type'];
            $remoteslist[$key]=$remote;
        }
        elseif ($value['type'] === 'amazonS3')
        {
            $remote['classMode']='0';
            $remote['sse']='0';
            $remote['name']=$value['options']['name'];
            $remote['access']=$value['options']['access'];
            $remote['secret']=$value['options']['secret'];
            $remote['s3Path']=$value['options']['s3Path'];
            $value['type'] = strtolower($value['type']);
            $remote['type']=$value['type'];
            $remoteslist[$key]=$remote;
        }
    }
    WPvivid_Setting::update_option('wpvivid_upload_setting',$remoteslist);

    include_once WPVIVID_PLUGIN_DIR . '/includes/class-wpvivid-backuplist.php';

    $backuplist=WPvivid_Backuplist::get_backuplist();
    foreach ($backuplist as $key=>$value)
    {
        if(is_array($value['remote']))
        {
            foreach ($value['remote'] as $remote_key=>$storage_type)
            {
                if(!array_key_exists('options',$storage_type))
                {
                    continue;
                }
                $remote = array();
                if($storage_type['type'] === 'ftp')
                {
                    $remote['host']=$storage_type['options']['host'];
                    $remote['username']=$storage_type['options']['username'];
                    $remote['password']=$storage_type['options']['password'];
                    $remote['path']=$storage_type['options']['path'];
                    $remote['name']=$storage_type['options']['name'];
                    $remote['passive']=$storage_type['options']['passive'];
                    $storage_type['type'] = strtolower($storage_type['type']);
                    $remote['type']=$storage_type['type'];
                }
                elseif ($storage_type['type'] === 'sftp')
                {
                    $remote['host']=$storage_type['options']['host'];
                    $remote['username']=$storage_type['options']['username'];
                    $remote['password']=$storage_type['options']['password'];
                    $remote['path']=$storage_type['options']['path'];
                    $remote['name']=$storage_type['options']['name'];
                    $remote['port']=$storage_type['options']['port'];
                    $storage_type['type'] = strtolower($storage_type['type']);
                    $remote['type']=$storage_type['type'];
                }
                elseif ($storage_type['type'] === 'amazonS3')
                {
                    $remote['classMode']='0';
                    $remote['sse']='0';
                    $remote['name']=$storage_type['options']['name'];
                    $remote['access']=$storage_type['options']['access'];
                    $remote['secret']=$storage_type['options']['secret'];
                    $remote['s3Path']=$storage_type['options']['s3Path'];
                    $storage_type['type'] = strtolower($storage_type['type']);
                    $remote['type']=$storage_type['type'];
                }
                $backuplist[$key]['remote'][$remote_key]=$remote;
            }
        }
    }
    WPvivid_Setting::update_option('wpvivid_backup_list',$backuplist);
}

register_activation_hook(__FILE__, 'wpvivid_plugin_activate');
register_deactivation_hook(__FILE__, 'wpvivid_plugin_deactivate');

/**
 * События отключённого плагина не нужны. Настройка расписания остаётся и вернётся при включении.
 */
function wpvivid_plugin_deactivate()
{
    foreach (array(WPVIVID_MAIN_SCHEDULE_EVENT, WPVIVID_RESUME_SCHEDULE_EVENT, WPVIVID_TASK_MONITOR_EVENT, 'wpvivid_backup_2_schedule_event', 'wpvivid_task_monitor_event_2') as $event)
    {
        wp_unschedule_hook($event);
    }
}
add_action('admin_init', 'wpvivid_init_plugin_redirect');

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    0.9.1
 */
if(isset($wpvivid_plugin)&&is_a($wpvivid_plugin,'WPvivid'))
{
    return ;
}

require plugin_dir_path( __FILE__ ) . 'includes/class-wpvivid.php';

function run_wpvivid()
{
    $wpvivid_plugin = new WPvivid();
    $GLOBALS['wpvivid_plugin'] = $wpvivid_plugin;
}
run_wpvivid();
}
