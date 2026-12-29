<?php
declare(strict_types=1);

final class IAHOfficeWind
{
    public static function station(int $id,string $ident):array
    {
        try{
            if(!IPS_VariableExists($id)||IPS_GetParent($id)!==49*1000+84)return [];
            $sensor=IAHBlindPreparation::sensor($id);
            if(($sensor['module']??'')!=='Froggit'||$sensor['ident']!==$ident||$sensor['profile']!=='~WindSpeed.kmh')return [];
            return IAHJalousieRuntime::read($id);
        }catch(Throwable $e){return [];}
    }

    public static function notice(array $before,array $state,float $windLimit,float $gustLimit):array
    {
        $now=$state['at'];$old=!empty($before['active']);$high=false;$valid=true;$low=true;
        foreach(['wind'=>$windLimit,'gust'=>$gustLimit] as $key=>$limit){
            if($limit<=0)continue;
            $sample=$state[$key]??[];$v=$sample['value']??null;$age=$now-($sample['updated']??0);
            if(empty($sample['available'])||(!is_int($v)&&!is_float($v))||!is_finite($v)||$v<0||$age<0||$age>$state['maxAge']){
                $valid=false;continue;
            }
            if($v>=$limit)$high=true;
            if($v>max(0,$limit-5))$low=false;
        }
        $since=0;$active=$old||$high;
        if($windLimit<=0&&$gustLimit<=0)$active=false;
        elseif($old&&$valid&&$low&&!$high){
            $gap=$now-($before['at']??0);
            $since=$gap>=0&&$gap<=25&&($before['since']??0)>0?$before['since']:$now;
            if($now-$since>=600)$active=false;
        }
        return ['active'=>$active,'at'=>$now,'since'=>$active?$since:0,'valid'=>$valid,'windLimit'=>$windLimit,'gustLimit'=>$gustLimit];
    }

    public static function label(array $state,int $now):string
    {
        $age=$now-($state['at']??0);
        if($age<0||$age>25)return 'Windprüfung ausstehend';
        if(empty($state['alarm']))return 'Wind ruhig';
        if(isset($state['remainingSeconds'])){
            $left=max(0,$state['remainingSeconds']-$age);
            return $left?sprintf('Windwartezeit %02d:%02d',intdiv($left,60),$left%60):'Windprüfung ausstehend';
        }
        $labels=['wind_invalid'=>'Windwert fehlt oder veraltet','gust_invalid'=>'Böenwert fehlt oder veraltet',
            'wind_alarm'=>'Windgrenze erreicht','gust_alarm'=>'Böengrenze erreicht',
            'wind_limit_missing'=>'Windgrenze fehlt','gust_limit_missing'=>'Böengrenze fehlt'];
        return implode(', ',array_map(static fn($r)=>$labels[$r]??$r,$state['reason']??['Messung fehlt']));
    }

    /** Continue the same live monitor across ApplyChanges. A refresh is not a new alarm. */
    public static function resume(array $last,int $boot,string $config,array $wind,array $gust,int $now):array
    {
        $at=$last['at']??null;
        if(!is_int($at)||$boot<=0||$at<$boot||($last['boot']??0)!==$boot||($last['config']??null)!==$config
            ||$at>$now||$now-$at>25||($last['output']??'')!=='Vorschau')return [];

        $clear=($last['alarm']??null)===false&&($last['reason']??null)===[]
            &&($last['cause']??null)==='clear'&&($last['since']??null)===0;
        $waiting=($last['alarm']??null)===true&&($last['reason']??null)===['calm_wait']
            &&is_int($last['since']??null)&&$last['since']>=$boot&&$last['since']<=$at;
        if(!$clear&&!$waiting)return [];

        $age=min(180,(int)($last['maxAge']??0));
        foreach(['wind'=>$wind,'gust'=>$gust] as $key=>$sample){
            $old=$last[$key]??[];
            $limit=$last[$key.'Max']??0;
            if(!is_numeric($limit)||!is_finite((float)$limit)||$limit<=0||$age<5)return [];
            foreach([[$old,$at],[$sample,$now]] as [$reading,$when]){
                $v=$reading['value']??null;
                $updated=$reading['updated']??null;
                if(empty($reading['available'])||!is_int($updated)||$updated<=0||$updated>$when||$when-$updated>$age
                    ||(!is_float($v)&&!is_int($v))||!is_finite($v)||$v<0||$v>=$limit)return [];
            }
            if($sample['updated']<$old['updated']||($sample['updated']===$old['updated']
                &&(float)$sample['value']!==(float)$old['value']))return [];
        }
        // WindWatch immediately re-evaluates both current readings before publishing the report.
        return $last;
    }

    public static function evaluate(array $before,array $wind,array $gust,float $w,float $g,int $age,int $now):array
    {
        $reason=[];
        $age=max(5,min(180,$age));
        foreach(['wind'=>[$wind,$w],'gust'=>[$gust,$g]] as $key=>[$state,$limit]){
            $v=$state['value']??null;$dt=$now-($state['updated']??0);
            if(!is_finite($limit)||$limit<=0)$reason[]=$key.'_limit_missing';
            if(empty($state['available'])||(!is_int($v)&&!is_float($v))||!is_finite($v)||$v<0||$dt<0||$dt>$age)$reason[]=$key.'_invalid';
            elseif($limit>0&&$v>=$limit)$reason[]=$key.'_alarm';
        }
        $gap=$now-($before['at']??0);
        $held=!empty($before['alarm'])||$gap<0||$gap>25;
        $since=0;
        if(!$reason&&$held){
            $since=$gap>=0&&$gap<=25&&($before['since']??0)>0?$before['since']:$now;
            if($now-$since<600)$reason[]='calm_wait';
        }
        $remaining=in_array('calm_wait',$reason,true)?max(0,600-($now-$since)):null;
        $cause=match(true){
            !$reason=>'clear',
            $remaining===null=>'weather',
            !$before=>'startup',
            $gap<0||$gap>25=>'monitor_gap',
            default=>'recovery'
        };
        if($cause==='recovery'&&$since!==$now)$cause=$before['cause']??'recovery';
        return ['remainingSeconds'=>$remaining,'cause'=>$cause,'at'=>$now,'alarm'=>(bool)$reason,'reason'=>$reason,'since'=>$reason?$since:0,
            'wind'=>$wind,'gust'=>$gust,'windMax'=>$w,'gustMax'=>$g,'maxAge'=>$age];
    }

    public static function validTarget(array $v):bool
    {
        return ($v['module']??'')===IAHJalousieCore::DPT1&&($v['dimension']??0)===5&&($v['type']??-1)===0
            &&($v['ga']??'')==='2/0/9'&&($v['write']??false)===true&&($v['parent']??0)>0
            &&($v['action']??0)===$v['parent']&&($v['customAction']??-1)===0;
    }

    public const LOCKS=[52*1000+839,55*1000+395,36*1000+458,12*1000+650,10*1000+229,28*1000+84,53*1000+430,38*1000+404,29*1000+757,18*1000+572,59*1000+825,22*1000+527,40*1000+513,36*1000+439,54*1000+763,32*1000+201,20*1000+399,33*1000+973,21*1000+423,51*1000+508,46*1000+921,16*1000+502,39*1000+74,43*1000+330,20*1000+650,44*1000+260];
    private const CONTACTS=[17*1000+300,41*1000+414,42*1000+478,19*1000+450,10*1000+562,15*1000+331,14*1000+601,23*1000+83,14*1000+98,33*1000+979,37*1000+678,39*1000+436,50*1000+603,27*1000+264,26*1000+917,29*1000+118,24*1000+765,31*1000+148,33*1000+207,20*1000+423,12*1000+464,45*1000+198,14*1000+777,14*1000+738,36*1000+107,22*1000+582];
    // Multiple contacts are candidates only. Never infer closed polarity from an old value.
    private const LINKS=[[16],[8],[10],[11],[9],[7],[0],[3,4],[6],[5],[2],[1],[12],[18,19],[18,19],[18,19],[18,19],[20],[21,22],[25],[23],[23],[],[24],[21,22],[21,22]];

    public static function bindings(string $ga,callable $meta,callable $read):array
    {
        if(!preg_match('~^2/5/([0-9]{1,2})$~D',$ga,$match))return [];
        $n=(int)$match[1];if($n===18)return [];
        if($n>=19)$n--;
        if(!isset(self::LOCKS[$n]))return [];
        $id=self::LOCKS[$n];$v=$meta($id);
        $lock=null;
        if(($v['ga']??'')==='2/6/'.$n&&($v['module']??'')===IAHJalousieCore::DPT1&&in_array($v['dimension']??0,[1,3,8],true)&&($v['type']??-1)===0)
            $lock=['id'=>$id,'ga'=>$v['ga'],'state'=>$read($id),'feedback'=>false];
        $contacts=[];
        foreach(in_array($n,[19,22,23],true)?[24,25]:self::LINKS[$n] as $i){
            $id=self::CONTACTS[$i];$v=$meta($id);
            if(($v['type']??-1)===0&&in_array('6/2/'.$i,$v['addresses']??[],true))
                $contacts[]=['id'=>$id,'ga'=>'6/2/'.$i,'state'=>$read($id)];
        }
        return ['lockCommand'=>$lock,'contactCandidates'=>$contacts,'verified'=>false];
    }

    public static function output():int
    {
        $found=[];
        foreach(IPS_GetInstanceListByModuleID(IAHJalousieCore::DPT1) as $inst){
            $cfg=json_decode(IPS_GetConfiguration($inst),true)?:[];
            if(($cfg['Address1']??null)!==2||($cfg['Address2']??null)!==0||($cfg['Address3']??null)!==9)continue;
            if(IPS_GetInstance($inst)['InstanceStatus']!==102||IPS_GetName($inst)!=='EG Büro Windalarm'||($cfg['Mapping']??'[]')!=='[]')return 0;
            foreach(IPS_GetChildrenIDs($inst) as $id)if(self::validTarget(IAHJalousieRuntime::metadata($id)))$found[]=$id;
        }
        return count($found)===1?$found[0]:0;
    }
}
