<?php
declare(strict_types=1);

/** Bounded local archive checks; never infer a problem from an unverified state. */
final class IAHHouseMemoryArchive
{
    /** Count distinct documented inactive-to-active transitions, not duplicate samples. */
    public static function countEvents(mixed $initial,array $rows,int $from,int $until,bool $invert=false): ?int
    {
        $state=static function(mixed $v)use($invert):?bool{
            if(!is_bool($v)&&(!(is_int($v)||is_float($v))||!in_array((float)$v,[0.0,1.0],true)))return null;
            return $invert?!((bool)$v):(bool)$v;
        };
        $previous=$state($initial);
        if($previous===null||count($rows)>=500)return null;
        $samples=[];
        foreach($rows as $row){
            if(!is_array($row))return null;
            $at=(int)($row['TimeStamp']??0);$value=$state($row['Value']??null);
            if($at<$from||$at>$until||$value===null)return null;
            if(array_key_exists($at,$samples)&&$samples[$at]!==$value)return null;
            $samples[$at]=$value;
        }
        ksort($samples,SORT_NUMERIC);$count=0;
        foreach($samples as $active){
            if($active&&!$previous)$count++;
            $previous=$active;
        }
        return $count;
    }

    /** At most six sources per pass; no API, no command, no full-history download. */
    public static function scan(array $devices,int $archive,array $insights,int $cursor,int $now): array
    {
        if(!iah_archive_valid($archive)||!function_exists('AC_GetLoggedValues'))
            return ['insights'=>[],'cursor'=>0];
        $inventory=iah_archive_inventory($archive);
        $candidates=[];$seen=[];
        ksort($devices);
        foreach($devices as $key=>$device){
            // Only confirmed, directly mapped Boolean feedback. Ambiguous inversion excluded.
            if(empty($device['typed'])||!empty($device['stateMapping']))continue;
            foreach(['alarm','waterLeak','error','online'] as $role){
                $id=(int)($device['reads'][$role]??0);
                if($id<=0||isset($seen[$id])||empty($inventory[$id]['AggregationActive'])
                    ||!IPS_VariableExists($id)||(IPS_GetVariable($id)['VariableType']??-1)!==0)continue;
                $seen[$id]=true;
                $candidate=hash('sha256',$key.'|'.$role.'|'.$id);
                $candidates[$candidate]=['deviceKey'=>(string)$key,'name'=>(string)$device['name'],
                    'room'=>(string)$device['room'],'role'=>$role==='online'?'offline':$role,'variableId'=>$id];
            }
        }
        $insights=array_intersect_key($insights,$candidates);
        $keys=array_keys($candidates);$n=count($keys);
        if($n===0)return ['insights'=>[],'cursor'=>0];
        $cursor=max(0,$cursor)%$n;$deadline=microtime(true)+2.0;$from=$now-7*86400;
        for($i=0;$i<min($n,6)&&microtime(true)<$deadline;$i++){
            $key=$keys[$cursor];$cursor=($cursor+1)%$n;$candidate=$candidates[$key];
            // Replace old evidence; missing or incomplete archive is not an observation.
            unset($insights[$key]);
            try{
                $initial=AC_GetLoggedValues($archive,$candidate['variableId'],0,$from-1,1);
                if(!is_array($initial)||!isset($initial[0]['Value']))continue;
                $rows=AC_GetLoggedValues($archive,$candidate['variableId'],$from,$now,500);
                if(!is_array($rows))continue;
                $count=self::countEvents($initial[0]['Value'],$rows,$from,$now,$candidate['role']==='offline');
                if($count===null||$count<2)continue;
                unset($candidate['variableId']);
                $insights[$key]=$candidate+['count'=>$count,'from'=>$from,'until'=>$now,'expires'=>$now+7200];
            }catch(Throwable $ignored){}
        }
        return ['insights'=>array_slice($insights,-100,null,true),'cursor'=>$cursor];
    }
}
