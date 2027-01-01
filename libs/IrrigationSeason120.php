<?php
declare(strict_types=1);

final class IAHIrrigationSeason120
{
    public const CONTROLLER='{DEADBEAF-0000-0000-0000-000000000001}';
    public const FIELDS=['winterFromMonth'=>10,'winterFromDay'=>15,'winterUntilMonth'=>4,'winterUntilDay'=>30];
    public static function target(array $s):bool
    {
        return ($s['provider']??'')==='ObjectTreeIrrigation'
            && (int)($s['sourceRootId']??0)===52811 && in_array(52811,array_map('intval',(array)($s['controllers']??[])),true);
    }
    public static function migrate(array $catalog):array
    {
        foreach($catalog['dataSources']??[] as $key=>$s)
            if(is_array($s)&&self::target($s))$catalog['dataSources'][$key]=array_replace($s,self::FIELDS);
        return $catalog;
    }
    public static function mode(array $s,DateTimeImmutable $now):array
    {
        $now=$now->setTimezone(new DateTimeZone('Europe/Vienna'));
        if(self::target($s))$s=array_replace($s,self::FIELDS);
        $from=max(1,min(12,(int)($s['winterFromMonth']??10)));
        $until=max(1,min(12,(int)($s['winterUntilMonth']??4)));
        $day=max(1,min(31,(int)($s['winterFromDay']??1)));
        $lastDay=max(1,min(31,(int)($s['winterUntilDay']??31)));
        $date=static function(int $y,int $m,int $d)use($now):DateTimeImmutable{
            $first=$now->setDate($y,$m,1)->setTime(0,0);
            return $first->setDate($y,$m,min($d,(int)$first->format('t')));
        };
        $year=(int)$now->format('Y');$start=$date($year,$from,$day);
        if($start>$now)$start=$date(--$year,$from,$day);
        $end=$date($year+((100*$from+$day>100*$until+$lastDay)?1:0),$until,$lastDay)->modify('+1 day');
        return ['winter'=>$now<$end,'calendar'=>$now<$end,'source'=>'calendar','from'=>$start,'end'=>$end,'until'=>$until];
    }
    public static function locked(int $id):?bool
    {
        if(!function_exists('IPS_InstanceExists')||!IPS_InstanceExists($id))return null;
        try{
            $instance=IPS_GetInstance($id);
            if(strcasecmp((string)($instance['ModuleInfo']['ModuleID']??''),self::CONTROLLER)!==0||(int)($instance['InstanceStatus']??0)!==102)return null;
            $config=json_decode(IPS_GetConfiguration($id),true);
            if(!is_array($config)||!isset($config['SeasonMode']))return null;
            return $config['SeasonMode']==='locked';
        }catch(Throwable $e){return null;}
    }
}
