<?php

if (!defined('WPVIVID_PLUGIN_DIR'))
{
    die;
}

/**
 * Collects every image name and attachment ID mentioned in the database and in the active theme.
 *
 * An image may be reported as unused only when the whole collection has been completed without errors
 * and neither its name nor its media library ID was found. Any doubt means "in use".
 */
class WPvivid_Image_Usage
{
    const STATE_OPTION='wpvivid_uc_usage_state';
    const MAX_AGE=86400;
    const REF_POST=-1;
    const EXTENSIONS='jpe?g|png|gif|webp|avif|svg|bmp|ico|tiff?|heic';

    private $attachments=null;
    private $by_key=array();
    private $own_key=array();
    private $names=null;
    private $ids=null;
    private $pending=array();

    public static function reset()
    {
        update_option(self::STATE_OPTION,array('status'=>'running','step'=>0,'last'=>0,'time'=>time()),'no');
    }

    public static function is_ready()
    {
        $state=get_option(self::STATE_OPTION,array());
        return is_array($state) && isset($state['status'],$state['time']) && $state['status']==='finished'
            && (time()-(int)$state['time'])<self::MAX_AGE;
    }

    /**
     * Companions made by image converters: photo.jpg.avif, photo.jpg.webp.
     */
    public static function is_companion_name($file)
    {
        return preg_match('/\.(?:jpe?g|png|gif)\.(?:avif|webp)$/i',(string)$file)===1;
    }

    /**
     * Name shared by an original and all its sizes: photo-300x200.jpg.webp => photo.
     */
    public static function name_key($name)
    {
        $name=basename(str_replace('\\','/',(string)$name));
        $name=preg_replace('/\.(?:avif|webp)$/i','',$name);
        $name=preg_replace('/\.(?:'.self::EXTENSIONS.')$/i','',$name);
        do
        {
            $before=$name;
            $name=preg_replace('/(?:@\dx|-\d+x\d+|-scaled|-rotated|-e\d{10,13})$/i','',$name);
        }
        while($name!==$before && $name!=='');

        if($name==='')
        {
            $name=$before;
        }
        return function_exists('mb_strtolower')?mb_strtolower($name,'UTF-8'):strtolower($name);
    }

    private static function path_key($path)
    {
        $path=ltrim(str_replace('\\','/',(string)$path),'/');
        $dir=dirname($path);
        return ($dir==='.'?'':$dir.'/').self::name_key($path);
    }

    /**
     * Returns true when the file is used or when that cannot be ruled out.
     */
    public function is_used($file)
    {
        if(!self::is_ready() || !$this->load())
        {
            return true;
        }

        $name=basename(str_replace('\\','/',(string)$file));
        // Names with unusual characters cannot be reliably cut out of a text.
        if(preg_match('/^[\p{L}\p{M}\p{N}._~@+\-]+$/u',$name)!==1)
        {
            return true;
        }

        if(isset($this->names[self::name_key($name)]))
        {
            return true;
        }

        $key=self::path_key($file);
        if(isset($this->by_key[$key]))
        {
            foreach ($this->by_key[$key] as $id)
            {
                if(isset($this->ids[$id]))
                {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Continues the collection. Returns array(result, finished, error).
     */
    public function build_step($seconds=10)
    {
        $state=get_option(self::STATE_OPTION,array());
        if(!is_array($state) || !isset($state['status'],$state['step'],$state['last']) || $state['status']==='failed')
        {
            return $this->fail();
        }
        if($state['status']==='finished')
        {
            if(!self::is_ready())
            {
                return $this->fail();
            }
            return array('result'=>'success','finished'=>true);
        }

        $started=microtime(true);
        if(!$this->load())
        {
            return $this->fail();
        }

        $sources=$this->get_sources();
        if(!isset($state['tables']))
        {
            $state['tables']=$this->get_other_tables();
            if($state['tables']===false)
            {
                return $this->fail();
            }
        }
        do
        {
            if($state['step']>=count($sources)+count($state['tables']))
            {
                if(!$this->collect_theme_files() || !$this->flush())
                {
                    return $this->fail();
                }
                $state['status']='finished';
                $state['time']=time();
                update_option(self::STATE_OPTION,$state,'no');
                return array('result'=>'success','finished'=>true);
            }

            if($state['step']<count($sources))
            {
                $last=$this->collect_rows($sources[$state['step']],(int)$state['last']);
            }
            else
            {
                $last=$this->collect_table($state['tables'][$state['step']-count($sources)],$state);
            }
            if($last===false || !$this->flush())
            {
                return $this->fail();
            }

            if($last===null)
            {
                $state['step']++;
                $state['last']=0;
            }
            else
            {
                $state['last']=$last;
            }
            update_option(self::STATE_OPTION,$state,'no');
        }
        while(microtime(true)-$started<$seconds);

        return array('result'=>'success','finished'=>false);
    }

    private function fail()
    {
        update_option(self::STATE_OPTION,array('status'=>'failed','step'=>0,'last'=>0,'time'=>time()),'no');
        return array(
            'result'=>'failed',
            'finished'=>false,
            'error'=>__('The check of where images are used could not be completed, so no image is reported as unused. Please try again.', 'wpvivid-backuprestore')
        );
    }

    private function get_sources()
    {
        global $wpdb;

        $skip_meta="'_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes','_edit_lock','_edit_last','_wp_trash_meta_time','_wp_old_date'";

        // Core settings that hold only counters, sizes and versions: their numbers are never attachment IDs.
        $skip_options="'scan_unused_files_task','unused_uploads_task','init_isolate_task','rewrite_rules','cron','db_version','initial_db_version',"
            ."'posts_per_page','posts_per_rss','thumbnail_size_w','thumbnail_size_h','medium_size_w','medium_size_h','medium_large_size_w','medium_large_size_h',"
            ."'large_size_w','large_size_h','mailserver_port','start_of_week','close_comments_days_old','thread_comments_depth','comments_per_page',"
            ."'comment_max_links','blog_public','wp_page_for_privacy_policy','page_on_front','page_for_posts','default_category','default_email_category',"
            ."'default_link_category','_site_transient_update_core','_site_transient_update_plugins','_site_transient_update_themes','{$wpdb->prefix}user_roles'";

        return array(
            array(
                'from'=>"{$wpdb->posts} t",
                'where'=>"t.post_type<>'revision'",
                'pk'=>'t.ID',
                'value'=>"CONCAT_WS('\n',t.post_content,t.post_excerpt,t.post_content_filtered)",
                'length'=>'COALESCE(LENGTH(t.post_content),0)+COALESCE(LENGTH(t.post_excerpt),0)+COALESCE(LENGTH(t.post_content_filtered),0)',
                'owner'=>"IF(t.post_type='attachment',t.ID,0)",
                'post'=>'t.ID'
            ),
            array(
                'from'=>"{$wpdb->postmeta} t LEFT JOIN {$wpdb->posts} p ON p.ID=t.post_id",
                'where'=>"(p.post_type IS NULL OR p.post_type<>'revision') AND (t.meta_key IS NULL OR t.meta_key NOT IN ($skip_meta))",
                'pk'=>'t.meta_id',
                'value'=>'t.meta_value',
                'length'=>'COALESCE(LENGTH(t.meta_value),0)',
                'owner'=>"IF(p.post_type='attachment',p.ID,0)",
                'post'=>'t.post_id'
            ),
            array(
                'from'=>"{$wpdb->options} t",
                'where'=>"t.option_name NOT LIKE 'wpvivid%' AND t.option_name NOT LIKE '%\\_transient\\_timeout\\_%' AND t.option_name NOT IN ($skip_options)",
                'pk'=>'t.option_id',
                'value'=>'t.option_value',
                'length'=>'COALESCE(LENGTH(t.option_value),0)',
                'owner'=>'0',
                'post'=>'0'
            ),
            array(
                'from'=>"{$wpdb->termmeta} t",
                'where'=>'1=1',
                'pk'=>'t.meta_id',
                'value'=>'t.meta_value',
                'length'=>'COALESCE(LENGTH(t.meta_value),0)',
                'owner'=>'0',
                'post'=>'0'
            ),
            array(
                'from'=>"{$wpdb->term_taxonomy} t",
                'where'=>'1=1',
                'pk'=>'t.term_taxonomy_id',
                'value'=>'t.description',
                'length'=>'COALESCE(LENGTH(t.description),0)',
                'owner'=>'0',
                'post'=>'0'
            ),
            array(
                'from'=>"{$wpdb->usermeta} t",
                'where'=>"t.meta_key<>'session_tokens'",
                'pk'=>'t.umeta_id',
                'value'=>'t.meta_value',
                'length'=>'COALESCE(LENGTH(t.meta_value),0)',
                'owner'=>'0',
                'post'=>'0'
            )
        );
    }

    /**
     * Tables of sliders, page builders, forms and other plugins.
     *
     * @return array|false
     */
    private function get_other_tables($network=null)
    {
        global $wpdb;
        if($network===null)
        {
            $network=is_multisite();
        }

        $rows=$this->select($wpdb->prepare("SHOW FULL TABLES LIKE %s",$wpdb->esc_like($wpdb->prefix).'%'));
        if($rows===false)
        {
            return false;
        }

        $known=array($wpdb->posts,$wpdb->postmeta,$wpdb->options,$wpdb->termmeta,$wpdb->term_taxonomy,$wpdb->usermeta);
        // Logs, sessions and registers listing every file of the site: a mention there is not a use.
        $service='/^(?:wpvivid_|actionscheduler_|woocommerce_sessions$|woocommerce_log$|wf[a-z]+$|itsec_|ewwwio_|shortpixel_|imagify_|smush_|litespeed_|yoast_)/i';

        $tables=array();
        foreach ($rows as $row)
        {
            $row=array_values($row);
            $name=$row[0];
            $type=isset($row[1])?$row[1]:'BASE TABLE';
            $suffix=substr($name,strlen($wpdb->prefix));
            if(strcasecmp($type,'VIEW')===0 || in_array($name,$known,true) || preg_match($service,$suffix)===1)
            {
                continue;
            }
            // On the main site of a network wp_ is also the beginning of wp_2_.
            if($network && $wpdb->prefix===$wpdb->base_prefix && preg_match('/^\d+_/',$suffix)===1)
            {
                continue;
            }
            $tables[]=$name;
        }
        return $tables;
    }

    private function quote($name)
    {
        return '`'.str_replace('`','``',$name).'`';
    }

    /**
     * Reads one portion of a plugin table. Without a single numeric key the table is read by offset
     * and is read again when the number of its rows has changed in the meantime.
     *
     * @return int|null|false Position to continue from, null at the end, false on error.
     */
    private function collect_table($table,&$state)
    {
        $columns=$this->select('SHOW COLUMNS FROM '.$this->quote($table));
        if($columns===false)
        {
            return false;
        }

        $texts=array();
        $numbers=array();
        $primary=array();
        $integer_key=false;
        foreach ($columns as $column)
        {
            $name=$this->quote($column['Field']);
            $is_integer=preg_match('/^(?:tiny|small|medium|big)?int/i',$column['Type'])===1;
            if($column['Key']==='PRI')
            {
                $primary[]=$name;
                $integer_key=$is_integer;
            }
            if(preg_match('/^(?:(?:var)?char|(?:tiny|medium|long)?(?:text|blob)|json|varbinary)/i',$column['Type'])===1)
            {
                $texts[]=$name;
            }
            else if($is_integer && preg_match('/image|img|thumb|attach|media|photo|picture|logo|icon|avatar|cover|banner|background/i',$column['Field'])===1)
            {
                $numbers[]=$name;
            }
        }
        $fields=array_merge($texts,$numbers);
        if(empty($fields))
        {
            return null;
        }

        $by_key=count($primary)===1 && $integer_key;
        $from=' FROM '.$this->quote($table);
        $order=empty($primary)?'':' ORDER BY '.implode(',',$primary);
        $last=(int)$state['last'];

        if(!$by_key)
        {
            $count=$this->select('SELECT COUNT(*) AS n'.$from);
            if($count===false)
            {
                return false;
            }
            if($last===0)
            {
                $state['rows']=(int)$count[0]['n'];
            }
        }

        $size=empty($texts)?'0':'COALESCE(LENGTH('.implode('),0)+COALESCE(LENGTH(',$texts).'),0)';
        if($by_key)
        {
            $key=$primary[0];
            // The very first portion has no lower limit: the key may be zero or negative.
            $where=isset($state['begun'])&&$state['begun']===$state['step']?' WHERE '.$key.'>'.$last:'';
            $rows=$this->select('SELECT '.$key.' AS pk, '.$size.' AS size'.$from.$where.$order.' LIMIT 500');
        }
        else
        {
            $rows=$this->select('SELECT '.$size.' AS size'.$from.$order.' LIMIT 500 OFFSET '.$last);
        }
        if($rows===false)
        {
            return false;
        }

        if(empty($rows))
        {
            if(!$by_key && ((int)$count[0]['n']!==$state['rows'] || $last!==$state['rows']))
            {
                $state['tries']=isset($state['tries'])?$state['tries']+1:1;
                return $state['tries']>3?false:0;
            }
            $state['tries']=0;
            return null;
        }

        $total=0;
        $portion=0;
        $keys=array();
        foreach ($rows as $row)
        {
            if($portion>0 && $total+(int)$row['size']>4194304)
            {
                break;
            }
            if($by_key)
            {
                if((string)(int)$row['pk']!==(string)$row['pk'])
                {
                    return false;
                }
                $keys[]=(int)$row['pk'];
            }
            $total+=(int)$row['size'];
            $portion++;
        }

        $sql='SELECT '.implode(',',$fields).$from;
        $sql.=$by_key?' WHERE '.$primary[0].' IN ('.implode(',',$keys).')':$order.' LIMIT '.$portion.' OFFSET '.$last;
        $values=$this->select($sql);
        if($values===false)
        {
            return false;
        }

        $number_fields=array();
        foreach ($numbers as $name)
        {
            $number_fields[str_replace('``','`',substr($name,1,-1))]=1;
        }
        foreach ($values as $row)
        {
            foreach ($row as $field=>$value)
            {
                if(isset($number_fields[$field]))
                {
                    $this->add('id',(int)$value);
                    continue;
                }
                foreach ($this->extract($value) as $ref)
                {
                    if($ref[0]!=='gallery')
                    {
                        $this->add($ref[0],$ref[1]);
                    }
                }
            }
        }

        $state['begun']=$state['step'];
        return $by_key?end($keys):$last+count($values);
    }

    /**
     * Returns the last processed key, null at the end of the table, false on error.
     */
    private function collect_rows($source,$last)
    {
        global $wpdb;

        $rows=$this->select(
            "SELECT {$source['pk']} AS pk, {$source['length']} AS size FROM {$source['from']} WHERE {$source['pk']}>".(int)$last." AND {$source['where']} ORDER BY {$source['pk']} LIMIT 500"
        );
        if($rows===false)
        {
            return false;
        }
        if(empty($rows))
        {
            return null;
        }

        // Large page builder values are read in small portions to stay within the memory limit.
        $keys=array();
        $sizes=array();
        $size=0;
        foreach ($rows as $row)
        {
            if(!empty($keys) && $size+(int)$row['size']>4194304)
            {
                break;
            }
            $keys[]=(int)$row['pk'];
            $sizes[$row['pk']]=(int)$row['size'];
            $size+=(int)$row['size'];
        }

        $values=$this->select(
            "SELECT {$source['pk']} AS pk, {$source['value']} AS value, {$source['owner']} AS owner, {$source['post']} AS post FROM {$source['from']} WHERE {$source['pk']} IN (".implode(',',$keys).") AND {$source['where']}"
        );
        if($values===false)
        {
            return false;
        }

        foreach ($values as $row)
        {
            if($row['value']===null && isset($sizes[$row['pk']]) && $sizes[$row['pk']]>0)
            {
                // The server could not return such a large value.
                return false;
            }
            if($row['value']===null || $row['value']==='')
            {
                continue;
            }
            $owner=(int)$row['owner'];
            foreach ($this->extract($row['value']) as $ref)
            {
                if($ref[0]==='gallery')
                {
                    $children=$this->select("SELECT ID AS pk FROM {$wpdb->posts} WHERE post_type='attachment' AND post_parent=".(int)$row['post']);
                    if($children===false)
                    {
                        return false;
                    }
                    foreach ($children as $child)
                    {
                        $this->add('id',(int)$child['pk']);
                    }
                    continue;
                }
                // An attachment mentioning itself is not a use.
                if($owner>0 && (($ref[0]==='id' && $ref[1]===$owner) || ($ref[0]==='name' && isset($this->own_key[$owner]) && $this->own_key[$owner]===$ref[1])))
                {
                    continue;
                }
                $this->add($ref[0],$ref[1]);
            }
        }

        return end($keys);
    }

    private function select($sql)
    {
        global $wpdb;
        $wpdb->last_error='';
        $rows=$wpdb->get_results($sql,ARRAY_A);
        if(!is_array($rows) || $wpdb->last_error!=='')
        {
            return false;
        }
        return $rows;
    }

    private function load()
    {
        if($this->attachments!==null)
        {
            return true;
        }

        global $wpdb;

        $rows=$this->select("SELECT p.ID AS pk, m.meta_value AS path FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_wp_attached_file' WHERE p.post_type='attachment'");
        if($rows===false)
        {
            return false;
        }
        $attachments=array();
        foreach ($rows as $row)
        {
            $id=(int)$row['pk'];
            $attachments[$id]=1;
            if(!empty($row['path']))
            {
                $this->by_key[self::path_key($row['path'])][]=$id;
                $this->own_key[$id]=self::name_key($row['path']);
            }
        }

        $rows=$this->select("SELECT path FROM {$wpdb->prefix}wpvivid_scan_result WHERE from_post=".self::REF_POST);
        if($rows===false)
        {
            return false;
        }
        $this->names=array();
        $this->ids=array();
        foreach ($rows as $row)
        {
            if(strpos($row['path'],'name:')===0)
            {
                $this->names[substr($row['path'],5)]=1;
            }
            else if(strpos($row['path'],'id:')===0)
            {
                $this->ids[(int)substr($row['path'],3)]=1;
            }
        }
        $this->attachments=$attachments;
        return true;
    }

    private function add($type,$value)
    {
        if($type==='id')
        {
            if(!isset($this->attachments[$value]) || isset($this->ids[$value]))
            {
                return;
            }
            $this->ids[$value]=1;
        }
        else
        {
            if($value==='' || isset($this->names[$value]))
            {
                return;
            }
            $this->names[$value]=1;
        }
        $this->pending[]=$type.':'.$value;
    }

    private function flush()
    {
        global $wpdb;
        foreach (array_chunk($this->pending,200) as $part)
        {
            $sql=$wpdb->prepare(
                "INSERT INTO {$wpdb->prefix}wpvivid_scan_result (path,from_post) VALUES ".implode(',',array_fill(0,count($part),'(%s,'.self::REF_POST.')')),
                $part
            );
            if($wpdb->query($sql)===false)
            {
                return false;
            }
        }
        $this->pending=array();
        return true;
    }

    /**
     * Finds image names and stand-alone numbers in a database value.
     *
     * @return array List of array(type, value), type is name, id or gallery.
     */
    public function extract($value)
    {
        $refs=array();
        $this->walk($value,$refs,0);
        return array_values($refs);
    }

    private function walk($value,&$refs,$depth)
    {
        if(is_int($value))
        {
            if($value>0)
            {
                $refs['id:'.$value]=array('id',$value);
            }
            return;
        }

        if(is_object($value))
        {
            $value=(array)$value;
        }
        if(is_array($value))
        {
            $is_list=array_keys($value)===range(0,count($value)-1);
            foreach ($value as $key=>$item)
            {
                if(!$is_list)
                {
                    $this->walk($key,$refs,$depth+1);
                }
                $this->walk($item,$refs,$depth+1);
            }
            return;
        }

        if(!is_string($value) || $value==='')
        {
            return;
        }

        if($depth<40)
        {
            $trimmed=trim($value);
            if(preg_match('/^[aOs]:\d+:/',$trimmed)===1)
            {
                try
                {
                    $data=@unserialize($trimmed,array('allowed_classes'=>false));
                }
                catch (Throwable $error)
                {
                    $data=false;
                }
                if($data!==false)
                {
                    $this->walk($data,$refs,$depth+1);
                    return;
                }
                // Damaged data: lengths are not IDs.
                $value=preg_replace('/\b[aOsC]:\d+:/','',$value);
            }
            else if($trimmed!=='' && ($trimmed[0]==='{' || $trimmed[0]==='['))
            {
                $data=json_decode($trimmed,true);
                if(is_array($data))
                {
                    $this->walk($data,$refs,$depth+1);
                    return;
                }
            }
        }

        $this->extract_text((string)$value,$refs);
    }

    private function extract_text($text,&$refs)
    {
        foreach ($this->extract_names($text) as $name)
        {
            $refs['name:'.$name]=array('name',$name);
        }

        if(preg_match_all('/(?<![A-Za-z0-9.#\/\\\\])[0-9]{1,19}(?![A-Za-z0-9%]|\.[0-9])/',$text,$matches))
        {
            foreach ($matches[0] as $number)
            {
                $number=(int)$number;
                if($number>0)
                {
                    $refs['id:'.$number]=array('id',$number);
                }
            }
        }

        if(stripos($text,'[gallery')!==false && preg_match('/\[gallery(?![^\]]*\bids\s*=)[^\]]*\]/i',$text)===1)
        {
            $refs['gallery']=array('gallery',0);
        }
    }

    /**
     * @return array Name keys of all images mentioned in a text.
     */
    public function extract_names($text)
    {
        $keys=array();
        if(strpos($text,'\\u')!==false)
        {
            $text=preg_replace_callback('/(?:\\\\u[0-9a-fA-F]{4})+/',function($match)
            {
                $decoded=json_decode('"'.$match[0].'"');
                return is_string($decoded)?$decoded:$match[0];
            },$text);
        }

        if(!preg_match_all('/\.(?:'.self::EXTENSIONS.')(?![A-Za-z0-9])/i',$text,$matches,PREG_OFFSET_CAPTURE))
        {
            return $keys;
        }

        foreach ($matches[0] as $match)
        {
            $from=max(0,$match[1]-1024);
            $before=substr($text,$from,$match[1]-$from);
            // Do not start in the middle of a multibyte character.
            $before=preg_replace('/^[\x80-\xBF]+/','',$before);
            if(preg_match('/[\p{L}\p{M}\p{N}._~@+%\-]+$/u',$before,$tail)!==1)
            {
                // Not UTF-8: take plain characters only.
                if(preg_match('/[A-Za-z0-9._~@+%\-]+$/',$before,$tail)!==1)
                {
                    continue;
                }
            }
            $name=$tail[0].$match[0];
            $keys[self::name_key($name)]=1;
            if(strpos($name,'%')!==false)
            {
                $keys[self::name_key(rawurldecode($name))]=1;
            }
        }
        return array_map('strval',array_keys($keys));
    }

    private function collect_theme_files()
    {
        foreach (array_unique(array(get_stylesheet_directory(),get_template_directory())) as $root)
        {
            if(!is_dir($root))
            {
                continue;
            }
            try
            {
                $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
                foreach ($files as $file)
                {
                    $path=str_replace('\\','/',$file->getPathname());
                    if(strpos($path,'/node_modules/')!==false || preg_match('/\.(?:css|scss|less|php|json|html?|js|twig|svg)$/i',$path)!==1)
                    {
                        continue;
                    }
                    $text=@file_get_contents($file->getPathname());
                    if($text===false)
                    {
                        return false;
                    }
                    foreach ($this->extract_names($text) as $name)
                    {
                        $this->add('name',$name);
                    }
                }
            }
            catch (Exception $error)
            {
                return false;
            }
        }
        return true;
    }
}
