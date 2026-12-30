<?php

if (!defined('WPVIVID_PLUGIN_DIR')){
    die;
}

class WPvivid_Schedule
{
    private static $pending_custom_interval = null;

    private static function valid_custom_interval($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[1-9][0-9]*$/D', (string)$value)
            && strlen((string)$value) <= 6 && (int)$value <= 525600;
    }

    protected $schedule_type = array(
        'wpvivid_12hours'       =>  '12Hours',
        'twicedaily'             =>  '12Hours',
        'wpvivid_daily'         =>   'Daily',
        'daily'                  =>   'Daily',
        'onceday'                =>   'Daily',
        'wpvivid_weekly'        =>   'Weekly',
        'weekly'                 =>   'Weekly',
        'wpvivid_fortnightly'  =>   'Fortnightly',
        'fortnightly'           =>   'Fortnightly',
        'wpvivid_monthly'      =>   'Monthly',
        'monthly'               =>    'Monthly',
        'montly'                =>    'Monthly'
    );

    public function __construct()
    {
        add_action('wpvivid_reset_schedule', array($this, 'wpvivid_reset_schedule'), 10);
        add_action('admin_init', array(__CLASS__, 'return_schedule'));
    }

    public function wpvivid_cron_schedules($schedules)
    {
        if(!isset($schedules["wpvivid_12hours"])){
            $schedules["wpvivid_12hours"] = array(
                'interval' => 3600*12,
                'display' => __('12 Hours', 'wpvivid-backuprestore'));
        }

        if(!isset($schedules["wpvivid_daily"])){
            $schedules["wpvivid_daily"] = array(
                'interval' => 86400 ,
                'display' => __('Daily', 'wpvivid-backuprestore'));
        }

        if(!isset($schedules["wpvivid_weekly"])){
            $schedules["wpvivid_weekly"] = array(
                'interval' => 604800 ,
                'display' => __('Weekly', 'wpvivid-backuprestore'));
        }

        if(!isset($schedules["wpvivid_fortnightly"])){
            $schedules["wpvivid_fortnightly"] = array(
                'interval' => 604800*2 ,
                'display' => __('Fortnightly', 'wpvivid-backuprestore'));
        }

        if(!isset($schedules["wpvivid_monthly"])){
            $schedules["wpvivid_monthly"] = array(
                'interval' => 2592000 ,
                'display' => __('Monthly', 'wpvivid-backuprestore'));
        }

        $saved = WPvivid_Setting::get_option('wpvivid_schedule_setting');
        $interval = self::$pending_custom_interval !== null ? self::$pending_custom_interval : (isset($saved['custom_interval']) ? $saved['custom_interval'] : null);
        if(self::valid_custom_interval($interval))
        {
            $schedules['wpvivid_custom'] = array('interval' => (int)$interval * 60, 'display' => __('Custom', 'wpvivid-backuprestore'));
        }

        return $schedules;
    }

    public function check_schedule_type($display){
        $schedules = wp_get_schedules();
        $check_res = false;
        $ret = array();
        foreach ($this->schedule_type as $key => $value){
            if($value == $display){
                if(isset($schedules[$key])){
                    $check_res = true;
                    $ret['type']=$key;
                    break;
                }
            }
        }
        $ret['result']=$check_res;
        return $ret;
    }

    public function output($html)
    {
        $html='';

        $display_array = array("12Hours", "Daily", "Weekly", "Fortnightly", "Monthly");
        foreach($display_array as $display){
            $schedule_check = $this->check_schedule_type($display);
            if($schedule_check['result']){
                $html.=' <label><input type="radio" option="schedule" name="recurrence" value="'.$schedule_check['type'].'" />';
                if($display === '12Hours'){
                    $html.='<span>'.__('12Hours', 'wpvivid-backuprestore').'</span></label><br>';
                }
                if($display === 'Daily'){
                    $html.='<span>'.__('Daily', 'wpvivid-backuprestore').'</span></label><br>';
                }
                if($display === 'Weekly'){
                    $html.='<span>'.__('Weekly', 'wpvivid-backuprestore').'</span></label><br>';
                }
                if($display === 'Fortnightly'){
                    $html.='<span>'.__('Fortnightly', 'wpvivid-backuprestore').'</span></label><br>';
                }
                if($display === 'Monthly'){
                    $html.='<span>'.__('Monthly', 'wpvivid-backuprestore').'</span></label><br>';
                }
            }
            else{
                $html.='<p>Warning: Unable to set '.$display.' backup schedule</p>';
            }
        }
        $saved = self::get_schedule();
        $interval = isset($saved['custom_interval']) ? $saved['custom_interval'] : 60;
        $html.='<label><input type="radio" option="schedule" name="recurrence" value="wpvivid_custom" />'.esc_html__('Custom', 'wpvivid-backuprestore').'</label> ';
        $html.='<label><input type="text" option="schedule" name="custom_interval" inputmode="numeric" pattern="[0-9]+" size="6" value="'.esc_attr($interval).'" /> '.esc_html__('minutes (1–525600)', 'wpvivid-backuprestore').'</label><br>';
        return $html;
    }

    public static function get_start_time($time)
    {
        if(!is_array( $time ) || !isset($time['type']))
        {
            return false;
        }

        $zone=wp_timezone();
        $now=new DateTimeImmutable('@'.(isset($time['now'])?(int)$time['now']:time()));
        $now=$now->setTimezone($zone);
        list($hour,$minute)=array_map('intval',explode(':',$time['start_time']['current_day']));
        $today=$now->setTime($hour,$minute);

        switch ($time['type'])
        {
            case 'wpvivid_12hours':
            case 'twicedaily':
                $start=$today->modify('-12 hours');
                while ($start<=$now)
                {
                    $start=$start->modify('+12 hours');
                }
                break;
            case 'wpvivid_daily':
            case 'daily':
            case 'onceday':
                $start=$today>$now?$today:$today->modify('+1 day')->setTime($hour,$minute);
                break;
            case 'wpvivid_weekly':
            case 'weekly':
            case 'wpvivid_fortnightly':
            case 'fortnightly':
                $start=$today->modify($time['start_time']['week'].' this week')->setTime($hour,$minute);
                if($start<=$now)
                {
                    $start=$start->modify('+1 week')->setTime($hour,$minute);
                }
                break;
            case 'wpvivid_monthly':
            case 'monthly':
            case 'montly':
                $start=$today->setDate((int)$now->format('Y'),(int)$now->format('n'),(int)$time['start_time']['day'])->setTime($hour,$minute);
                if($start<=$now)
                {
                    $start=$start->modify('+1 month')->setTime($hour,$minute);
                }
                break;
            default:
                return false;
        }

        return $start->getTimestamp();
    }

    /**
     * Время запуска для формы: у действующего расписания — его настоящее время в поясе сайта.
     */
    public static function get_start_at($schedule)
    {
        if(!empty($schedule['enable'])&&!empty($schedule['next_start']))
        {
            return wp_date('H:i',$schedule['next_start']);
        }
        return isset($schedule['start_at'])&&self::valid_start_at($schedule['start_at'])?$schedule['start_at']:'03:00';
    }

    private static function valid_start_at($value)
    {
        return is_string($value)&&preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$value)===1;
    }

    public static function get_schedule($schedule_id = '')
    {
        add_filter('wpvivid_get_schedule', array('WPvivid_Schedule', 'get_schedule_ex'),10,2);
        $schedule=array();
        $schedule=apply_filters('wpvivid_get_schedule',$schedule,$schedule_id);
        return $schedule;
    }

    public static function get_schedule_ex($schedule,$schedule_id)
    {
        $schedule=WPvivid_Setting::get_option('wpvivid_schedule_setting');

        if(empty($schedule['backup']))
        {
            $schedule['backup']['backup_files']='files+db';
            $schedule['backup']['local']=1;
            $schedule['backup']['remote']=0;
            $schedule['backup']['ismerge']=1;
            $schedule['backup']['lock']=0;
        }

        $recurrence = wp_get_schedule(WPVIVID_MAIN_SCHEDULE_EVENT);

        if(!wp_get_schedule(WPVIVID_MAIN_SCHEDULE_EVENT))
        {
            $schedule['enable']=false;
            return $schedule;
        }

        $schedule['enable']=true;
        $schedule['recurrence']=$recurrence;
        $timestamp=wp_next_scheduled(WPVIVID_MAIN_SCHEDULE_EVENT);

        $schedule['next_start']=$timestamp;
        return $schedule;
    }

    public static function set_schedule($schedule_data,$schedule)
    {
        if(!is_array($schedule) || !isset($schedule['enable']) || !in_array($schedule['enable'], array(0, 1, '0', '1', false, true), true))
        {
            return false;
        }
        if($schedule['enable']==1)
        {
            if(!isset($schedule['recurrence'], $schedule['backup_type'], $schedule['save_local_remote'], $schedule['lock']) ||
                !is_string($schedule['recurrence']) ||
                !in_array($schedule['save_local_remote'], array('local', 'remote'), true) ||
                !in_array($schedule['lock'], array(0, 1, '0', '1'), true))
            {
                return false;
            }
            $backup_options=array('backup_files'=>$schedule['backup_type']);
            if(array_key_exists('backup_components', $schedule)) $backup_options['backup_components']=$schedule['backup_components'];
            $validation=WPvivid_Backup_Task_2::validate_backup_type($backup_options);
            if($validation['result'] !== 'success') return false;
            if($schedule['recurrence'] === 'wpvivid_custom')
            {
                if(!isset($schedule['custom_interval']) || !self::valid_custom_interval($schedule['custom_interval'])) return false;
                $schedule_data['custom_interval'] = (int)$schedule['custom_interval'];
            }
            else
            {
                $allowed = array('wpvivid_12hours', 'twicedaily', 'wpvivid_daily', 'daily', 'onceday', 'wpvivid_weekly', 'weekly', 'wpvivid_fortnightly', 'fortnightly', 'wpvivid_monthly', 'monthly', 'montly');
                $schedules = wp_get_schedules();
                if(!in_array($schedule['recurrence'], $allowed, true) || !isset($schedules[$schedule['recurrence']])) return false;
            }
            $schedule_data['enable']=$schedule['enable'];

            $schedule_data['type']=$schedule['recurrence'];
            $schedule_data['event']=WPVIVID_MAIN_SCHEDULE_EVENT;
            $time['type']=$schedule['recurrence'];
            $time['start_time']['week']='mon';
            $time['start_time']['day']='01';
            $start_at=isset($schedule['start_at'])?$schedule['start_at']:self::get_start_at(self::get_schedule());
            if(is_string($start_at)&&preg_match('/^[0-9]:[0-5][0-9]$/D',$start_at))
            {
                $start_at='0'.$start_at;
            }
            if(!self::valid_start_at($start_at))
            {
                return false;
            }
            $schedule_data['start_at']=$start_at;
            $time['start_time']['current_day']=$start_at;
            $timestamp=$schedule['recurrence'] === 'wpvivid_custom' ? time() + (int)$schedule['custom_interval'] * 60 : WPvivid_Schedule::get_start_time($time);
            // Сохранение других настроек не сбивает действующее расписание.
            $next=wp_next_scheduled(WPVIVID_MAIN_SCHEDULE_EVENT);
            $saved=WPvivid_Setting::get_option('wpvivid_schedule_setting');
            $same_interval=$schedule['recurrence']!=='wpvivid_custom'||(isset($saved['custom_interval'])&&(int)$saved['custom_interval']===(int)$schedule['custom_interval']);
            if($next>time()&&wp_get_schedule(WPVIVID_MAIN_SCHEDULE_EVENT)===$schedule['recurrence']&&$same_interval&&($schedule['recurrence']==='wpvivid_custom'||wp_date('H:i',$next)===$start_at))
            {
                $timestamp=$next;
            }
            $schedule_data['start_time']=$timestamp;

            $previous=WPvivid_Setting::get_option('wpvivid_schedule_setting');
            if(isset($previous['backup_components_selection'])) $schedule_data['backup_components_selection']=$previous['backup_components_selection'];
            elseif(isset($previous['backup']['backup_components'])) $schedule_data['backup_components_selection']=$previous['backup']['backup_components'];
            $schedule_data['backup']['backup_files']=$schedule['backup_type'];
            if($schedule['backup_type'] === 'custom')
            {
                $schedule_data['backup']['backup_components']=$schedule['backup_components'];
                $schedule_data['backup_components_selection']=$schedule['backup_components'];
            }
            if($schedule['save_local_remote']=='remote')
            {
                $schedule_data['backup']['local']=0;
                $schedule_data['backup']['remote']=1;
            }
            else
            {
                $schedule_data['backup']['local']=1;
                $schedule_data['backup']['remote']=0;
            }
            $schedule_data['backup']['ismerge']=1;
            $schedule_data['backup']['lock']=$schedule['lock'];
        }
        else
        {
            $previous=WPvivid_Setting::get_option('wpvivid_schedule_setting');
            if(is_array($previous)) $schedule_data=$previous;
            $schedule_data['enable']=$schedule['enable'];
        }

        return $schedule_data;
    }

    public static function set_schedule_ex($schedule)
    {
        add_filter('wpvivid_set_schedule', array('WPvivid_Schedule', 'set_schedule'),10,2);
        $schedule_data=array();
        $schedule_data= apply_filters('wpvivid_set_schedule',$schedule_data, $schedule);
        if($schedule_data===false)
        {
            $ret['result']='failed';
            $ret['error']=__('Creating scheduled tasks failed. Please try again later.', 'wpvivid-backuprestore');
            return $ret;
        }

        if($schedule_data['enable']==1)
        {
            $previous_type = wp_get_schedule($schedule_data['event']);
            $timestamp = $previous_type ? wp_next_scheduled($schedule_data['event']) : false;
            if($timestamp !== false && !wp_unschedule_event($timestamp,$schedule_data['event']))
            {
                return array('result'=>'failed', 'error'=>__('Creating scheduled tasks failed. Please try again later.', 'wpvivid-backuprestore'));
            }
            self::$pending_custom_interval = isset($schedule_data['custom_interval']) ? $schedule_data['custom_interval'] : null;
            if(wp_schedule_event($schedule_data['start_time'], $schedule_data['type'], $schedule_data['event'])===false)
            {
                self::$pending_custom_interval = null;
                if($timestamp !== false) wp_schedule_event($timestamp, $previous_type, $schedule_data['event']);
                $ret['result']='failed';
                $ret['error']=__('Creating scheduled tasks failed. Please try again later.', 'wpvivid-backuprestore');
                $ret['data']=$schedule_data;
                return $ret;
            }
            else
            {
                WPvivid_Setting::update_option('wpvivid_schedule_setting',$schedule_data);
                self::$pending_custom_interval = null;
                $ret['result']='success';
                $ret['data']=$schedule_data;
                return $ret;
            }
        }
        else
        {
            if(wp_get_schedule(WPVIVID_MAIN_SCHEDULE_EVENT))
            {
                if(wp_clear_scheduled_hook(WPVIVID_MAIN_SCHEDULE_EVENT) === false)
                {
                    return array('result'=>'failed', 'error'=>__('Creating scheduled tasks failed. Please try again later.', 'wpvivid-backuprestore'));
                }
            }
            WPvivid_Setting::update_option('wpvivid_schedule_setting',$schedule_data);
            $ret['result']='success';
            $ret['data']=$schedule_data;
            return $ret;
        }

    }

    public function wpvivid_reset_schedule()
    {
        self::reset_schedule();
        return true;
    }

    /**
     * После отключения и включения плагина событие пропадает, а настройка остаётся: возвращаем его.
     */
    public static function return_schedule()
    {
        $schedule=WPvivid_Setting::get_option('wpvivid_schedule_setting');
        if(!empty($schedule['enable'])&&isset($schedule['type'],$schedule['backup'])&&!wp_next_scheduled(WPVIVID_MAIN_SCHEDULE_EVENT))
        {
            self::reset_schedule();
        }
    }

    public static function reset_schedule()
    {
        $schedule=WPvivid_Setting::get_option('wpvivid_schedule_setting');
        if(!empty($schedule))
        {
            if($schedule['enable'])
            {
                if(isset($schedule['type'], $schedule['backup']))
                {
                    $input = array(
                        'enable' => 1,
                        'recurrence' => $schedule['type'],
                        'backup_type' => $schedule['backup']['backup_files'],
                        'save_local_remote' => !empty($schedule['backup']['remote']) ? 'remote' : 'local',
                        'lock' => $schedule['backup']['lock'],
                    );
                    if(isset($schedule['start_at'])) $input['start_at'] = $schedule['start_at'];
                    if(isset($schedule['custom_interval'])) $input['custom_interval'] = $schedule['custom_interval'];
                    if(isset($schedule['backup']['backup_components'])) $input['backup_components'] = $schedule['backup']['backup_components'];
                    self::set_schedule_ex($input);
                }
            }
            else
            {
                self::disable_schedule();
            }
        }
        else
        {
            self::disable_schedule();
        }

        return true;
    }

    public static function disable_schedule()
    {
        $schedule=WPvivid_Setting::get_option('wpvivid_schedule_setting');
        $schedule['enable']=false;
        WPvivid_Setting::update_option('wpvivid_schedule_setting',$schedule);
        if(wp_get_schedule(WPVIVID_MAIN_SCHEDULE_EVENT))
        {
            wp_clear_scheduled_hook(WPVIVID_MAIN_SCHEDULE_EVENT);
            $timestamp = wp_next_scheduled(WPVIVID_MAIN_SCHEDULE_EVENT);
            wp_unschedule_event($timestamp,WPVIVID_MAIN_SCHEDULE_EVENT);
        }
    }

    public static function clear_monitor_schedule($id)
    {
        $timestamp =wp_next_scheduled(WPVIVID_TASK_MONITOR_EVENT,array($id));
        if($timestamp!==false)
        {
            wp_unschedule_event($timestamp,WPVIVID_TASK_MONITOR_EVENT,array($id));
        }
    }

    public static function get_next_resume_time($id)
    {
        $timestamp=wp_next_scheduled(WPVIVID_RESUME_SCHEDULE_EVENT,array($id));
        if($timestamp!==false)
        {
            return $timestamp-time();
        }
        else
        {
            return false;
        }
    }
}
