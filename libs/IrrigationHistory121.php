<?php
declare(strict_types=1);

/** Bounded, read-only archive queries on explicit report/export. */
final class IAHIrrigationHistory121
{
    public const DAYS=366;
    public const LIMIT=256;
    public static function summarize(array $rows,int $start,int $end):array
    {
        $states=[];
        foreach($rows as $r){
            $t=(int)($r['TimeStamp']??0);$v=$r['Value']??null;
            if($t<$start||$t>$end||!in_array($v,[true,false,0,1,0.0,1.0],true))continue;
            $value=(bool)$v;
            if(array_key_exists($t,$states)&&$states[$t]!==$value)$states[$t]=null;
            else $states[$t]=$value;
        }
        ksort($states,SORT_NUMERIC);$previous=null;$on=null;$lastStart=null;$lastStop=null;$lastRun=null;$count=0;$sum=0;
        foreach($states as $t=>$v){
            if($v===null){$previous=null;$on=null;continue;}
            if($previous===false&&$v===true){$on=$lastStart=$t;}
            if($previous===true&&$v===false){
                $lastStop=$t;
                if($on!==null){$duration=$t-$on;$lastRun=['start'=>$on,'end'=>$t,'seconds'=>$duration];$count++;$sum+=$duration;}
                $on=null;
            }
            $previous=$v;
        }
        return ['samples'=>count($states),'lastObservedStart'=>$lastStart,'lastObservedStop'=>$lastStop,'lastCompleteRun'=>$lastRun,
            'observedCompleteRuns'=>$count,'observedCompleteSeconds'=>$sum,'limitReached'=>count($rows)>=self::LIMIT,
            'coverage'=>'bounded_observed_edges_not_physical_feedback'];
    }
    public static function collect(array $catalog,array $rows,int $now):array
    {
        $start=$now-self::DAYS*86400;
        $out=['at'=>$now,'from'=>$start,'days'=>self::DAYS,'limitPerVariable'=>self::LIMIT,'deviceActions'=>0,
            'state'=>'archive_unavailable','rows'=>[],'note'=>'Lokaler Modulstatus; nur vollständig beobachtete AUS–EIN–AUS-Flanken. Keine lückenlose Jahresstatistik.'];
        if(!function_exists('AC_GetAggregationVariables')||!function_exists('AC_GetLoggedValues'))return $out;
        try{
            $archives=IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
            if(count($archives)!==1){$out['state']='archive_missing_or_ambiguous';return $out;}
            $archive=(int)reset($archives);
            if(!IPS_InstanceExists($archive)||(int)(IPS_GetInstance($archive)['InstanceStatus']??0)!==102)return $out;
            $out['archive']=$archive;
            set_error_handler(static function($severity,$message){throw new RuntimeException($message);},E_WARNING);
            try{$inventory=AC_GetAggregationVariables($archive,false);}finally{restore_error_handler();}
            if(!is_array($inventory))return $out;
            $indexed=array_column($inventory,null,'VariableID');
            $valid=array_fill_keys(IAHIrrigationDiagnostics120::ids($catalog),true);
            $deadline=microtime(true)+2.0;$out['state']='read';$seen=[];
            foreach($rows as $row){
                $id=(int)($row['id']??0);
                if(!$id||isset($seen[$id])||!in_array($row['role']??'',['zoneStatus','pumpStatus'],true))continue;
                $seen[$id]=true;
                $r=['id'=>$id,'device'=>$row['device']??'','role'=>$row['role'],'state'=>'not_archived'];
                if(!isset($valid[$id]))$r['state']='mapping_changed';
                elseif(isset($indexed[$id])){
                    $r['loggingActive']=(bool)($indexed[$id]['AggregationActive']??false);
                    if(microtime(true)>$deadline||count($out['rows'])>=24)$r['state']='budget_deferred';
                    else try{
                        set_error_handler(static function($severity,$message){throw new RuntimeException($message);},E_WARNING);
                        try{$data=AC_GetLoggedValues($archive,$id,$start,$now,self::LIMIT);}finally{restore_error_handler();}
                        if(!is_array($data))$r['state']='read_failed';
                        else $r=array_merge($r,['state'=>$data?'observed':'no_samples'],self::summarize($data,$start,$now));
                    }catch(Throwable $e){$r['state']='read_failed';}
                }
                $out['rows'][]=$r;
                if(count($out['rows'])>=48)break;
            }
        }catch(Throwable $e){$out['state']='archive_unavailable';}
        return $out;
    }
}
