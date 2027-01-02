<?php
declare(strict_types=1);

/** Passive observation; no device actions or process control. */
final class IAHStability131
{
    static function ready():bool
    {
        return !function_exists('IPS_GetKernelRunlevel') || IPS_GetKernelRunlevel()===(defined('KR_READY')?KR_READY:101*100+3);
    }
    static function lost(Throwable $e):bool
    {
        return $e instanceof ILSInterfaceUnavailable || str_contains($e->getMessage(),'InstanceInterface is not available');
    }
    static function guard(string $lock,callable $work,$fallback=null)
    {
        if(!self::ready()||!IPS_SemaphoreEnter($lock,0))return $fallback;
        $previous=null;
        $previous=set_error_handler(static function($level,$message,$file,$line)use(&$previous){
            if(in_array($level,[E_WARNING,E_USER_WARNING],true)&&str_contains($message,'InstanceInterface is not available'))
                throw new ErrorException($message,0,$level,$file,$line);
            return $previous?$previous($level,$message,$file,$line):false;
        });
        try{return $work();}
        catch(Throwable $e){if(!self::lost($e))throw $e;return $fallback;}
        finally{restore_error_handler();IPS_SemaphoreLeave($lock);}
    }
    static function threads(array $rows,int $now):array
    {
        $busy=[];$groups=[];$long=[];
        foreach($rows as $id=>$row){
            if(!is_array($row))continue;
            $start=(float)($row['StartTime']??0);
            if($start<=0||$start>$now+1)continue;
            $sender=(string)($row['Sender']??'');
            $owner=(int)($row['SenderID']??0);
            $file=(string)($row['FilePath']??'');
            // FilePath may contain actual PHP. Never export arbitrary script content.
            $fn=preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,100}$/D',$file)?$file:'';
            $item=['thread'=>(int)($row['ThreadID']??$id),'sender'=>$sender,'owner'=>$owner,'function'=>$fn,
                'seconds'=>max(0,round($now-$start,1)),'executionMaxMs'=>$row['ExecutionMax']??null];
            $busy[]=$item;
            if($item['seconds']>=10)$long[]=$item;
            if($owner>0&&$sender!=='')$groups[$sender.':'.$owner.':'.$fn][]=$item['thread'];
        }
        usort($long,static fn($a,$b)=>$b['seconds']<=>$a['seconds']);
        return ['sampled'=>count($rows),'busy'=>count($busy),'long'=>array_slice($long,0,25),'possibleOverlap'=>array_filter($groups,static fn($g)=>count($g)>1)];
    }
    static function sampleThreads(int $now):array
    {
        if(!function_exists('IPS_GetScriptThreadList')||!function_exists('IPS_GetScriptThread'))return ['state'=>'unsupported'];
        $ids=IPS_GetScriptThreadList();$rows=[];
        foreach(array_slice($ids,0,256) as $id)$rows[$id]=IPS_GetScriptThread($id);
        return ['state'=>'sample','total'=>count($ids)]+self::threads($rows,$now);
    }
    static function process(array $raw,int $now):array
    {
        if(($raw['schema']??'')!=='symcon-process131'||!is_numeric($raw['at']??null))return ['state'=>'not_installed'];
        $out=array_intersect_key($raw,array_flip(['at','pid','privateBytes','workingSetBytes','cpuPct','state']));
        if($raw['at']>$now+10||$now-$raw['at']>180)$out['state']='stale';
        return $out;
    }
    static function readProcess(int $now):array
    {
        if(!function_exists('IPS_GetLogDir'))return ['state'=>'unsupported'];
        $path=rtrim(IPS_GetLogDir(),'/\\').DIRECTORY_SEPARATOR.'ips-process-health131.json';
        if(!is_readable($path)||filesize($path)>16*1024)return ['state'=>'not_installed'];
        $raw=json_decode((string)@file_get_contents($path,false,null,0,16*1024),true);
        return self::process(is_array($raw)?$raw:[],$now);
    }
    static function observe(array $old,int $boot,int $now,array $threads,array $process):array
    {
        $history=$old['restarts']??[];$previous=(int)($old['boot']??0);
        $restart=$boot>0&&$previous>0&&$boot!==$previous;
        if($restart)array_unshift($history,['at'=>$boot,'detected'=>$now,'previousBoot'=>$previous,'previousSeen'=>$old['at']??0,'reason'=>'Neustart erkannt; Ursache unbekannt']);
        return ['at'=>$now,'boot'=>$boot,'restartDetected'=>$restart,'restarts'=>array_slice($history,0,30),'threads'=>$threads,'process'=>$process];
    }
    static function summary(array $r):string
    {
        if(empty($r['at']))return 'Noch keine Stabilitätsstichprobe.';
        return 'Symcon-Start: '.(!empty($r['boot'])?date('d.m.Y H:i:s',$r['boot']):'unbekannt')
            .' · Neustarts seit Beginn: '.count($r['restarts']??[]).' (max. 30 gespeichert)'
            .' · Threads ≥10 s: '.count($r['threads']['long']??[]).' · mögliche Überschneidungen: '.count($r['threads']['possibleOverlap']??[])
            .' · Windows-Prozess: '.($r['process']['state']??'unbekannt');
    }
}
