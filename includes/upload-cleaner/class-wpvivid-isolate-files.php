<?php

if (!defined('WPVIVID_PLUGIN_DIR'))
{
    die;
}

class WPvivid_Isolate_Files
{
    public function __construct()
    {

    }

    private function normalize_relative_path($path)
    {
        if(!is_string($path) || $path==='' || strpos($path, "\0")!==false)
        {
            return false;
        }

        $path=str_replace('\\','/',$path);
        if($path==='' || $path[0]==='/' || preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*:#',$path))
        {
            return false;
        }

        $parts=explode('/',$path);
        foreach($parts as $part)
        {
            if($part==='' || $part==='.' || $part==='..')
            {
                return false;
            }
        }

        return implode(DIRECTORY_SEPARATOR,$parts);
    }

    private function is_path_inside($path,$root)
    {
        $path=wp_normalize_path($path);
        $root=trailingslashit(wp_normalize_path($root));

        if(DIRECTORY_SEPARATOR==='\\')
        {
            $path=strtolower($path);
            $root=strtolower($root);
        }

        return strpos($path,$root)===0;
    }

    private function get_existing_path($root,$relative_path)
    {
        $relative_path=$this->normalize_relative_path($relative_path);
        $real_root=realpath($root);
        if($relative_path===false || $real_root===false)
        {
            return false;
        }

        $candidate=$real_root.DIRECTORY_SEPARATOR.$relative_path;
        $real_candidate=realpath($candidate);
        if($real_candidate===false || !$this->is_path_inside($real_candidate,$real_root))
        {
            return false;
        }

        return $candidate;
    }

    private function get_safe_destination($root,$relative_path)
    {
        $relative_path=$this->normalize_relative_path($relative_path);
        $real_root=realpath($root);
        if($relative_path===false || $real_root===false)
        {
            return false;
        }

        $parts=explode(DIRECTORY_SEPARATOR,$relative_path);
        array_pop($parts);
        $current=$real_root;

        foreach($parts as $part)
        {
            $current.=DIRECTORY_SEPARATOR.$part;
            if(file_exists($current) || is_link($current))
            {
                $real_current=realpath($current);
                if($real_current===false || !is_dir($real_current) || !$this->is_path_inside($real_current,$real_root))
                {
                    return false;
                }
                $current=$real_current;
            }
            else if(!@mkdir($current,0777) && !is_dir($current))
            {
                return false;
            }
        }

        $candidate=$real_root.DIRECTORY_SEPARATOR.$relative_path;
        if(file_exists($candidate) || is_link($candidate))
        {
            $real_candidate=realpath($candidate);
            if($real_candidate===false || !$this->is_path_inside($real_candidate,$real_root))
            {
                return false;
            }
        }

        return $candidate;
    }

    public function check_folder()
    {
        if(!is_dir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.WPVIVID_UPLOADS_ISO_DIR))
        {
            @mkdir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.WPVIVID_UPLOADS_ISO_DIR,0777,true);
        }
    }

    /**
     * Moves an image together with its AVIF/WebP companions.
     * Nothing is overwritten; on any error everything already moved is returned to its place.
     *
     * @return bool|null True when moved, null when the source no longer exists, false on error.
     */
    private function move_with_companions($from_root,$to_root,$file)
    {
        $from=$this->get_existing_path($from_root,$file);
        if($from===false || !is_file($from))
        {
            return null;
        }

        $moves=array();
        foreach ($this->with_companions($file) as $item)
        {
            $source=$this->get_existing_path($from_root,$item);
            if($source===false || !is_file($source))
            {
                continue;
            }
            $target=$this->get_safe_destination($to_root,$item);
            if($target===false || file_exists($target) || is_link($target))
            {
                return false;
            }
            $moves[$source]=$target;
        }

        $done=array();
        foreach ($moves as $source=>$target)
        {
            if(!@rename($source,$target))
            {
                foreach ($done as $old_source=>$old_target)
                {
                    @rename($old_target,$old_source);
                }
                return false;
            }
            $done[$source]=$target;
        }
        return true;
    }

    private function with_companions($file)
    {
        $files=array($file);
        if(!WPvivid_Image_Usage::is_companion_name($file))
        {
            $files[]=$file.'.avif';
            $files[]=$file.'.webp';
        }
        return $files;
    }

    /**
     * A companion is listed separately only when its original is not in isolation.
     */
    private function is_hidden_companion($path)
    {
        return WPvivid_Image_Usage::is_companion_name($path) && is_file(preg_replace('/\.(?:avif|webp)$/i','',$path));
    }

    public function isolate_files($files)
    {
        $upload_dir=wp_upload_dir();
        $root_path=$upload_dir['basedir'].DIRECTORY_SEPARATOR;

        if(!is_dir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.WPVIVID_UPLOADS_ISO_DIR))
        {
            @mkdir(WP_CONTENT_DIR.DIRECTORY_SEPARATOR.WPVIVID_UPLOADS_ISO_DIR,0777,true);
        }

        $iso_dir=WP_CONTENT_DIR.DIRECTORY_SEPARATOR.WPVIVID_UPLOADS_ISO_DIR.DIRECTORY_SEPARATOR;

        $ret=array('result'=>'success','done'=>array(),'failed'=>array());

        // The site may have changed since the scan, and lists made by earlier versions are not reliable.
        if(!WPvivid_Image_Usage::is_ready())
        {
            $ret['result']='failed';
            $ret['failed']=array_values($files);
            $ret['error']=__('The scan results are out of date. Please scan the website again before isolating images.', 'wpvivid-backuprestore');
            return $ret;
        }

        $usage=new WPvivid_Image_Usage();
        foreach ($files as $file)
        {
            if($usage->is_used($file))
            {
                // Removed from the list, the file itself stays where it is.
                $ret['done'][]=$file;
                continue;
            }
            if($this->move_with_companions($root_path,$iso_dir,$file)===false)
            {
                $ret['failed'][]=$file;
            }
            else
            {
                $ret['done'][]=$file;
            }
        }

        if(!empty($ret['failed']))
        {
            $ret['error']=sprintf(
                /* translators: %d: number of files */
                __('Files that could not be moved to isolation: %d. They were left in place. Check the folder permissions and whether files with the same names are already isolated.', 'wpvivid-backuprestore'),
                count($ret['failed'])
            );
            if(empty($ret['done']))
            {
                $ret['result']='failed';
            }
        }
        return $ret;
    }

    public function init_isolate_task()
    {
        $task['start_time']=time();
        $task['running_time']=time();
        $task['status']='running';
        $task['progress']=0;
        $task['offset']=0;

        update_option('init_isolate_task',$task,'no');
    }

    public function get_isolate_task_offset()
    {
        $task=get_option('scan_unused_files_task',array());
        if(empty($task))
        {
            return false;
        }

        if($task['status']=='finished')
        {
            return false;
        }

        return $task['offset'];
    }

    public function update_isolate_task($offset,$status='running',$progress=0)
    {
        $task=get_option('scan_unused_files_task',array());

        $task['running_time']=time();
        $task['status']=$status;
        $task['progress']=$progress;
        $task['offset']=$offset;

        update_option('scan_unused_files_task',$task,'no');
    }

    public function get_isolate_folder()
    {
        $root=WP_CONTENT_DIR.DIRECTORY_SEPARATOR.WPVIVID_UPLOADS_ISO_DIR;
        $ret=$this->get_folder_list($root);
        return $ret;
    }

    public function get_isolate_files($search='',$folder_ex='',$count=0)
    {
        $root=WP_CONTENT_DIR.DIRECTORY_SEPARATOR.WPVIVID_UPLOADS_ISO_DIR;
        $ret=$this->get_folder_list($root,$search);

        if(empty($folder_ex))
        {
            $result=$ret['files'];
            foreach ($ret['folders'] as $folder)
            {
                $files=array();
                $this->scan_list_uploaded_files($files,$root.DIRECTORY_SEPARATOR.$folder,$root,$folder,$search);
                $result=array_merge($result,$files);
            }
        }
        else if($folder_ex=='.')
        {
            $result=$ret['files'];

            if($count>0&&sizeof($result)>$count)
            {
                $result=array_slice($result, 0, $count);
            }
            return $result;
        }
        else
        {
            $safe_folder=$this->normalize_relative_path($folder_ex);
            if($safe_folder===false)
            {
                return array();
            }
            $files=array();
            $this->scan_list_uploaded_files($files,$root.DIRECTORY_SEPARATOR.$safe_folder,$root,$safe_folder,$search);
            $result=$files;
        }

        if($count>0&&sizeof($result)>$count)
        {
            $result=array_slice($result, 0, $count);
        }

        return $result;
    }

    private function get_folder_list($root_path,$search='')
    {
        $result['folders']=array();
        $result['folders'][]='root';
        $result['files']=array();
        if(!file_exists($root_path)){
            @mkdir($root_path, 0755, true);
        }
        $handler = opendir($root_path);
        if($handler!==false)
        {
            while (($filename = readdir($handler)) !== false)
            {
                if ($filename != "." && $filename != "..")
                {
                    if (is_dir($root_path . DIRECTORY_SEPARATOR . $filename))
                    {
                        if(preg_match('#^\d{4}$#',$filename))
                        {
                            $result['folders']=array_merge( $result['folders'],$this->get_sub_folder($root_path . DIRECTORY_SEPARATOR . $filename,$filename));
                        }
                        else
                        {
                            $ret=scandir($root_path . DIRECTORY_SEPARATOR . $filename);
                            if($ret!==false&&count($ret)!=2)
                            {
                                $result['folders'][]=$filename;
                            }

                        }

                    } else {

                        if($filename=='.htaccess'||$filename=='index.php')
                        {
                            continue;
                        }

                        if($this->is_hidden_companion($root_path . DIRECTORY_SEPARATOR . $filename))
                        {
                            continue;
                        }

                        if(empty($search))
                        {
                            $file['path']=$filename;
                            $file['folder']='.';
                            $result['files'][] = $file;
                        }
                        else if(preg_match('#'.preg_quote($search,'#').'#',$filename))
                        {
                            $file['path']=$filename;
                            $file['folder']='.';
                            $result['files'][] = $file;
                        }
                    }
                }
            }
            if($handler)
                @closedir($handler);
        }

        return $result;
    }

    private function get_sub_folder($path,$root)
    {
        $folders=array();
        $handler = opendir($path);
        if($handler!==false)
        {
            while (($filename = readdir($handler)) !== false)
            {
                if ($filename != "." && $filename != "..")
                {
                    if (is_dir($path . DIRECTORY_SEPARATOR . $filename))
                    {
                        $ret=scandir($path . DIRECTORY_SEPARATOR . $filename);
                        if($ret!==false&&count($ret)!=2)
                        {
                            $folders[]=$root.DIRECTORY_SEPARATOR.$filename;
                        }
                    }
                }
            }
            if($handler)
                @closedir($handler);
        }
        return $folders;
    }

    private function scan_list_uploaded_files( &$files,$path,$root,$folder,$search='')
    {
        $count = 0;
        if(is_dir($path))
        {
            $handler = opendir($path);
            if($handler!==false)
            {
                while (($filename = readdir($handler)) !== false)
                {
                    if ($filename != "." && $filename != "..")
                    {
                        $count++;

                        if (is_dir($path . DIRECTORY_SEPARATOR . $filename))
                        {
                            $this->scan_list_uploaded_files($files, $path . DIRECTORY_SEPARATOR . $filename,$root,$folder,$search);
                        } else {
                            if($this->is_hidden_companion($path . DIRECTORY_SEPARATOR . $filename))
                            {
                                continue;
                            }
                            if(empty($search))
                            {
                                $file['path']=str_replace($root . DIRECTORY_SEPARATOR,'',$path . DIRECTORY_SEPARATOR . $filename);
                                $file['folder']=$folder;
                                $files[] = $file;
                            }
                            else if(preg_match('#'.preg_quote($search,'#').'#',$filename))
                            {
                                $file['path']=str_replace($root . DIRECTORY_SEPARATOR,'',$path . DIRECTORY_SEPARATOR . $filename);
                                $file['folder']=$folder;
                                $files[] = $file;
                            }
                        }
                    }
                }
                if($handler)
                    @closedir($handler);
            }
        }

        return $files;
    }

    public function delete_files($files)
    {
        $root=WP_CONTENT_DIR.DIRECTORY_SEPARATOR.WPVIVID_UPLOADS_ISO_DIR;
        $delete_media_when_delete_file=get_option('wpvivid_uc_delete_media_when_delete_file',false);
        foreach ($files as $file)
        {
            $path=$this->get_existing_path($root,$file);
            if($path===false || !is_file($path))
            {
                continue;
            }

            foreach ($this->with_companions($file) as $item)
            {
                $item_path=$this->get_existing_path($root,$item);
                if($item_path!==false && is_file($item_path))
                {
                    @wp_delete_file($item_path);
                }
            }

            if($delete_media_when_delete_file && !file_exists($path))
            {
                foreach ($this->find_media_ids_by_original($file) as $attachment_id)
                {
                    wp_delete_attachment( $attachment_id, true );
                }
            }
        }
    }

    public function delete_files_ex($files)
    {
        $paths=array();
        foreach ($files as $file)
        {
            if(isset($file['path']))
            {
                $paths[]=$file['path'];
            }
        }
        $this->delete_files($paths);
    }

    /**
     * Media library items whose original is exactly this file. Thumbnails and namesakes do not match.
     */
    public function find_media_ids_by_original($file)
    {
        global $wpdb;

        $file=$this->normalize_relative_path($file);
        if($file===false)
        {
            return array();
        }
        $file=str_replace('\\','/',$file);

        $upload_dir=wp_upload_dir();
        if(file_exists($upload_dir['basedir'].'/'.$file))
        {
            return array();
        }

        $rows=$wpdb->get_results( $wpdb->prepare(
            "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
            '_wp_attached_file',
            $file
        ), ARRAY_A );

        $ids=array();
        foreach ((array)$rows as $row)
        {
            // The database comparison ignores letter case and accents.
            if($row['meta_value']===$file)
            {
                $ids[]=(int)$row['post_id'];
            }
        }
        return $ids;
    }

    public function restore_files($files)
    {
        $upload_dir=wp_upload_dir();

        $root_path=WP_CONTENT_DIR.DIRECTORY_SEPARATOR.WPVIVID_UPLOADS_ISO_DIR.DIRECTORY_SEPARATOR;
        $upload_path=$upload_dir['basedir'].DIRECTORY_SEPARATOR;

        $ret=array('result'=>'success','done'=>array(),'failed'=>array());
        foreach ($files as $file)
        {
            if($this->move_with_companions($root_path,$upload_path,$file)===true)
            {
                $ret['done'][]=$file;
            }
            else
            {
                $ret['failed'][]=$file;
            }
        }

        if(!empty($ret['failed']))
        {
            $ret['error']=sprintf(
                /* translators: %d: number of files */
                __('Files that could not be restored: %d. They remain in isolation. Most often a new file with the same name already exists in the uploads folder.', 'wpvivid-backuprestore'),
                count($ret['failed'])
            );
        }
        return $ret;
    }

    /**
     * @param int $limit Stop after this many restored files, 0 for no limit.
     */
    public function restore_files_ex($files,$limit=0)
    {
        $ret=array('result'=>'success','done'=>array(),'failed'=>array());
        foreach ($files as $file)
        {
            if(!isset($file['path']))
            {
                continue;
            }
            $item=$this->restore_files(array($file['path']));
            $ret['done']=array_merge($ret['done'],$item['done']);
            $ret['failed']=array_merge($ret['failed'],$item['failed']);
            if(isset($item['error']))
            {
                $ret['error']=$item['error'];
            }
            if($limit>0 && count($ret['done'])>=$limit)
            {
                break;
            }
        }
        if(count($ret['failed'])>1)
        {
            $ret['error']=sprintf(
                /* translators: %d: number of files */
                __('Files that could not be restored: %d. They remain in isolation. Most often a new file with the same name already exists in the uploads folder.', 'wpvivid-backuprestore'),
                count($ret['failed'])
            );
        }
        return $ret;
    }
}
