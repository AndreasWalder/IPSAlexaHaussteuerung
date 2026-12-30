<?php
declare(strict_types=1);

/** Bounded KNX evidence for the Sillian installation. No device or bus access. */
final class IJSBlindTelegramWindow
{
    public static function addresses():array
    {
        $addresses=[];
        foreach([1,2,4,5,6,7] as $group){
            $last=match($group){4=>53,1,2=>28,default=>26};
            for($i=0;$i<=$last;$i++)$addresses[]="2/$group/$i";
        }
        return $addresses;
    }

    public static function collect(array $cache,array $rows,int $now,bool $gap):array
    {
        $known=array_fill_keys(self::addresses(),true);
        $recent=[];
        foreach(array_merge($cache['rows']??[],$rows) as $row){
            if(isset($known[$row['ga']??''])&&$row['time']>=$now-3600&&$row['time']<=$now+2)$recent[]=$row;
        }
        return ['rows'=>array_slice($recent,-2000),'lastGap'=>$gap?$now:($cache['lastGap']??null),
            'lastTrim'=>count($recent)>2000?$now:($cache['lastTrim']??null),'readAt'=>$now];
    }

    public static function evidence(array $cache,array $commands,int $now):array
    {
        $windows=[];
        foreach($commands as $cmd){
            $n=$cmd['channel']??null;
            if(!is_int($n)||$n<0||$n>26||$n===18||($cmd['result']??'')!=='command_sent'
                ||$cmd['at']<$now-3600)continue;
            $key=$cmd['batch'].'/'.$n;
            $windows[$key]??=['channel'=>$n,'title'=>$cmd['title'],'batch'=>$cmd['batch'],
                'from'=>$cmd['at']-3,'until'=>$cmd['at']+320,'drive'=>$cmd['drive']];
            $windows[$key]['until']=max($windows[$key]['until'],$cmd['at']+20);
        }
        foreach($commands as $cmd){
            if(!isset($cmd['batch'],$cmd['positionSent'])||$cmd['result']==='command_sent')continue;
            foreach($windows as &$window){
                if($cmd['batch']===$window['batch']&&$cmd['title']===$window['title']&&$window['from']===$cmd['positionSent']-3)
                    $window['until']=max($cmd['at'],$cmd['lateAt']??0)+20;
            }
            unset($window);
        }
        $events=[];
        foreach($cache['rows']??[] as $row){
            foreach($windows as $window){
                if($row['time']<$window['from']||$row['time']>$window['until'])continue;
                $n=$window['channel'];$ga=$row['ga'];
                if(in_array($ga,["2/1/$n","2/2/$n","2/4/$n","2/5/$n","2/7/$n",
                    '2/4/'.($n+27),'2/6/'.($n>=19?$n-1:$n),'2/1/27','2/1/28','2/2/27','2/2/28'],true)
                    ||(in_array($n,[13,15],true)&&in_array($ga,['2/1/18','2/2/18','2/5/18','2/7/18'],true))){
                    $events[]=$row;
                    break;
                }
            }
        }
        return ['windows'=>array_values($windows),'events'=>$events,'lastRead'=>$cache['readAt']??null,
            'lastGap'=>$cache['lastGap']??null,'lastTrim'=>$cache['lastTrim']??null,'scope'=>'filtered_last_hour_max_2000'];
    }
}
