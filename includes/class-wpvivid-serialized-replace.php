<?php
if (!defined('WPVIVID_PLUGIN_DIR'))
{
    die;
}

/**
 * Замена текста внутри сериализованных данных.
 *
 * Разбирает запись как текст и пересчитывает длины строк, поэтому не создаёт
 * экземпляров классов, сохраняет имена классов, закрытые свойства и ссылки.
 */
class WPvivid_Serialized_Replace
{
    private $callback;
    private $data;
    private $length;
    private $pos;

    /**
     * @param string   $data     Исходное значение: обычный текст или сериализованная запись.
     * @param callable $callback Замена в обычном тексте.
     * @return string
     */
    public static function replace($data,$callback)
    {
        if(!is_string($data)||$data==='')
        {
            return $data;
        }
        $plain=call_user_func($callback,$data);
        if($plain===$data||!self::looks_serialized($data))
        {
            return $plain;
        }

        $parser=new self();
        $parser->callback=$callback;
        $parser->data=$data;
        $parser->length=strlen($data);
        $parser->pos=0;
        $result=$parser->value(0);
        if($result===false||trim(substr($data,$parser->pos))!=='')
        {
            return $plain;
        }
        return $result.substr($data,$parser->pos);
    }

    private static function looks_serialized($data)
    {
        return preg_match('/^(?:s:\d+:"|a:\d+:\{|O:\d+:"|C:\d+:")/',$data)===1;
    }

    private function value($depth)
    {
        if($depth>1000||$this->pos>=$this->length)
        {
            return false;
        }

        switch ($this->data[$this->pos])
        {
            case 'N':
            case 'b':
            case 'i':
            case 'd':
            case 'r':
            case 'R':
                return $this->match('/\G(?:N|[bidrR]:[^;:{}"]+);/');
            case 'E':
                $head=$this->match('/\GE:\d+:/');
                $name=$head===false?false:$this->quoted((int)substr($head,2));
                $end=$name===false?false:$this->match('/\G;/');
                return $end===false?false:$head.'"'.$name.'"'.$end;
            case 's':
                $text=$this->string();
                if($text===false)
                {
                    return false;
                }
                $text=self::replace($text,$this->callback);
                return 's:'.strlen($text).':"'.$text.'";';
            case 'a':
                $head=$this->match('/\Ga:\d+:\{/');
                return $head===false?false:$this->pairs($head,(int)substr($head,2),$depth);
            case 'O':
                $head=$this->match('/\GO:\d+:/');
                $name=$head===false?false:$this->quoted((int)substr($head,2));
                $count=$name===false?false:$this->match('/\G:\d+:\{/');
                return $count===false?false:$this->pairs($head.'"'.$name.'"'.$count,(int)substr($count,1),$depth);
            case 'C':
                $head=$this->match('/\GC:\d+:/');
                $name=$head===false?false:$this->quoted((int)substr($head,2));
                $size=$name===false?false:$this->match('/\G:\d+:\{/');
                if($size===false)
                {
                    return false;
                }
                $length=(int)substr($size,1);
                $body=substr($this->data,$this->pos,$length);
                $this->pos+=$length;
                // Формат содержимого знает только сам класс, поэтому оно остаётся как было.
                return strlen($body)===$length&&$this->match('/\G\}/')!==false?$head.'"'.$name.'"'.$size.$body.'}':false;
        }
        return false;
    }

    private function pairs($head,$count,$depth)
    {
        $parts=array($head);
        for($i=0;$i<$count;$i++)
        {
            if($this->pos<$this->length&&$this->data[$this->pos]==='s')
            {
                $key=$this->string();
                if($key!==false)
                {
                    $key='s:'.strlen($key).':"'.$key.'";';
                }
            }
            else
            {
                $key=$this->match('/\Gi:-?\d+;/');
            }
            $value=$key===false?false:$this->value($depth+1);
            if($value===false)
            {
                return false;
            }
            $parts[]=$key;
            $parts[]=$value;
        }
        if($this->match('/\G\}/')===false)
        {
            return false;
        }
        $parts[]='}';
        return implode('',$parts);
    }

    private function string()
    {
        $head=$this->match('/\Gs:\d+:/');
        if($head===false)
        {
            return false;
        }
        $text=$this->quoted((int)substr($head,2));
        return $text===false||$this->match('/\G;/')===false?false:$text;
    }

    private function quoted($length)
    {
        $start=$this->pos+1;
        $end=$start+$length;
        if($end>=$this->length||$this->data[$this->pos]!=='"'||$this->data[$end]!=='"')
        {
            return false;
        }
        $this->pos=$end+1;
        return (string)substr($this->data,$start,$length);
    }

    private function match($pattern)
    {
        if(preg_match($pattern,$this->data,$matches,0,$this->pos)!==1)
        {
            return false;
        }
        $this->pos+=strlen($matches[0]);
        return $matches[0];
    }
}
