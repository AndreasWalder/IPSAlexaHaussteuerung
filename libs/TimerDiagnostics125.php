<?php
declare(strict_types=1);

/** Passive, bounded observations. Timer IDs are runtime IDs, not IPS object IDs. */
final class IAHTimerDiagnostics125
{
    const LIMIT=4000;
    const HISTORY=400;
    const RETENTION=7*24*60*60;

    public static function sample(): array
    {
        $at=time();
        $s=['at'=>$at,'boot'=>0,'total'=>0,'complete'=>false,'rows'=>[],'failed'=>0,'state'=>'unavailable'];
        if(!function_exists('IPS_GetTimerList')||!function_exists('IPS_GetTimer'))return $s;
        try{
            if(function_exists('IPS_GetKernelStartTime'))$s['boot']=(int)IPS_GetKernelStartTime();
            $ids=array_values(array_unique(array_map('intval',IPS_GetTimerList())));
            sort($ids,SORT_NUMERIC);$s['total']=count($ids);$owners=[];
            foreach(array_slice($ids,0,self::LIMIT) as $id){
                try{
                    // Timers can disappear between list and detail calls.
                    $raw=@IPS_GetTimer($id);
                    if(!is_array($raw)||!isset($raw['TimerID'],$raw['InstanceID'],$raw['Name'],$raw['Interval'],$raw['LastRun'],$raw['NextRun'],$raw['Running'],$raw['RunOnce'])||(int)$raw['TimerID']!==$id){
                        $s['failed']++;continue;
                    }
                    $owner=(int)$raw['InstanceID'];
                    if(!isset($owners[$owner])){
                        $info=['instance'=>$owner,'owner'=>$owner===1?'Symcon-Kernel':'#'.$owner,'module'=>'','moduleId'=>''];
                        if($owner!==1)try{
                            if(function_exists('IPS_InstanceExists')&&IPS_InstanceExists($owner)){
                                $info['owner']=mb_substr((string)@IPS_GetName($owner),0,100);
                                $instance=@IPS_GetInstance($owner);
                                $info['module']=mb_substr((string)($instance['ModuleInfo']['ModuleName']??''),0,100);
                                $info['moduleId']=(string)($instance['ModuleInfo']['ModuleID']??'');
                            }
                        }catch(Throwable $e){}
                        $owners[$owner]=$info;
                    }
                    $s['rows'][$id]=['id'=>$id,'name'=>mb_substr((string)$raw['Name'],0,100),
                        'interval'=>max(0,(int)$raw['Interval']),'lastRun'=>(int)$raw['LastRun'],'nextRun'=>(int)$raw['NextRun'],
                        'running'=>(bool)$raw['Running'],'once'=>(bool)$raw['RunOnce']]+$owners[$owner];
                }catch(Throwable $e){$s['failed']++;}
            }
            $s['complete']=$s['failed']===0&&count($s['rows'])===$s['total'];
            $s['state']=$s['complete']?'observed':'partial';
        }catch(Throwable $e){$s['state']='unavailable';}
        return $s;
    }
    private static function identity(array $row): string
    {
        return hash('sha256',json_encode([$row['instance'],$row['name'],$row['moduleId']??''],JSON_INVALID_UTF8_SUBSTITUTE));
    }
    private static function event(string $kind,array $row,int $at,array $extra=[]):array
    {
        return ['kind'=>$kind,'at'=>$at,'id'=>$row['id'],'instance'=>$row['instance'],'name'=>$row['name'],
            'owner'=>$row['owner'],'module'=>$row['module'],'identity'=>self::identity($row),
            'firstSeen'=>$row['firstSeen']??$at,'lastSeen'=>$row['lastSeen']??$at,
            'boot'=>$row['boot']??0,'interval'=>$row['interval']]+$extra;
    }

    /** Read only bounded tails, keeping only timestamp/id and category, never raw log text. */
    public static function logs(string $dir,int $now):array
    {
        $result=['state'=>'not_available','events'=>[]];
        if($dir===''||!is_dir($dir))return $result;
        $files=array_merge(glob(rtrim($dir,'/\\').DIRECTORY_SEPARATOR.'*.log')?:[],glob(rtrim($dir,'/\\').DIRECTORY_SEPARATOR.'*.txt')?:[]);
        usort($files,static fn($a,$b)=>(int)@filemtime($b)<=>(int)@filemtime($a));
        foreach(array_reverse(array_slice($files,0,3)) as $path){
            if(!is_file($path)||!is_readable($path))continue;
            $h=@fopen($path,'rb');if(!$h)continue;
            try{
                $offset=max(0,(int)@filesize($path)-512*1024);
                if(fseek($h,$offset)!==0)continue;
                if($offset)fgets($h);
                $result['state']='bounded_local_log';
                while(($line=fgets($h,8*1024))!==false){
                    if(!preg_match('/^(\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}:\d{2})\s*\|\s*\d+\s*\|\s*(\w+)\s*\|\s*TimerPool\s*\|\s*(.*)$/iu',$line,$m))continue;
                    if(!preg_match('/(?:Timer\s*#?\s*)(\d+)/iu',$m[3],$id))continue;
                    if(!preg_match('/abgest[uü]rzt|crash|existiert nicht|does not exist|not found|fehlgeschlagen|failed/i',$m[3])&&!in_array(strtoupper($m[2]),['WARNING','ERROR','FATAL'],true))continue;
                    $at=strtotime($m[1]);if($at===false||$at<$now-self::RETENTION||$at>$now+60)continue;
                    $kind=preg_match('/existiert nicht|does not exist|not found/i',$m[3])?'log_missing':'log_failure';
                    $key=hash('sha256',$at.'|'.$id[1].'|'.$kind);
                    $result['events'][$key]=['kind'=>$kind,'at'=>$at,'id'=>(int)$id[1],'key'=>$key];
                    if(count($result['events'])>self::HISTORY)array_shift($result['events']);
                }
            }finally{fclose($h);}
        }
        return $result;
    }
    private static function correlate(array $log,array $current,array $events,int $boot):array
    {
        $id=$log['id'];$at=$log['at'];$candidates=[];
        $rows=array_merge(array_values($current),$events);
        foreach($rows as $r){
            if(($r['id']??null)!==$id||!isset($r['firstSeen'],$r['lastSeen'],$r['instance'],$r['identity']))continue;
            if($boot&&($r['boot']??0)===$boot&&$at<$boot)continue;
            if(($r['kind']??'')==='previous_boot'&&$boot&&($r['boot']??0)!==$boot&&$at>=$boot)continue;
            // Do not assign pre-baseline errors or a later reuse to an unobserved timer.
            $end=max((int)$r['lastSeen'],(int)($r['at']??0));
            if($at<(int)$r['firstSeen']||$at>$end+180)continue;
            $candidates[$r['identity'].'|'.($r['boot']??0).'|'.$r['firstSeen']]=$r;
        }
        if(count($candidates)!==1)return $log+['association'=>count($candidates)?'ambiguous':'unknown'];
        $r=reset($candidates);
        return $log+['association'=>'historical_candidate','instance'=>$r['instance'],'owner'=>$r['owner'],'name'=>$r['name'],'module'=>$r['module']];
    }
    public static function analyze(array $previous,array $sample,array $logs=[]):array
    {
        $at=(int)$sample['at'];$boot=(int)$sample['boot'];$old=$previous['current']??[];$current=$old;
        $retired=array_filter($previous['retired']??[],static fn($r)=>($r['at']??0)>=$at-self::RETENTION);
        $history=array_values(array_filter($previous['history']??[],static fn($e)=>($e['at']??0)>=$at-self::RETENTION));
        $complete=$sample['complete']===true;$reboot=$boot>0&&!empty($previous['boot'])&&$boot!==$previous['boot'];
        if($reboot){
            $history[]=['kind'=>'kernel_restart','at'=>$at,'id'=>0,'boot'=>$boot];
            // Old owners remain in history, but are never treated as missing after a reboot.
            foreach($old as $row){$e=self::event('previous_boot',$row,$at);$retired[$e['id'].'|'.$e['identity'].'|'.$e['firstSeen'].'|'.$e['boot']]=$e;}
            $old=[];$current=[];
        }
        $oldByIdentity=[];$newByIdentity=[];
        foreach($old as $id=>$row)$oldByIdentity[self::identity($row)][]=$id;
        foreach($sample['rows'] as $id=>$row)$newByIdentity[self::identity($row)][]=$id;
        foreach($sample['rows'] as $id=>$row){
            $before=$old[$id]??null;
            if($before&&self::identity($before)!==self::identity($row)){
                $e=self::event('id_reused',$before,$at);$history[]=$e;$retired[$e['id'].'|'.$e['identity'].'|'.$e['firstSeen'].'|'.$e['boot']]=$e;$before=null;
            }
            $row+=['identity'=>self::identity($row),'boot'=>$boot,'firstSeen'=>$before['firstSeen']??$at,'lastSeen'=>$at];
            $row['overdueCount']=0;$row['runningSince']=0;$row['status']='scheduled';
            $grace=max(60,min(300,(int)ceil($row['interval']/1000)));
            if($row['running']){
                $row['runningSince']=($before['running']??false)?($before['runningSince']?:$at):$at;
                $row['status']=$at-$row['runningSince']>=max(180,$grace*2)?'running_long_observed':'running';
            }elseif($row['interval']===0&&!$row['once'])$row['status']='inactive';
            elseif($row['once']&&$row['nextRun']===0)$row['status']='once_waiting_or_done';
            elseif($row['nextRun']>0&&$row['nextRun']<$at-$grace){
                $row['overdueCount']=in_array($before['status']??'',['overdue_single','overdue_observed'],true)?($before['overdueCount']??0)+1:1;
                $row['status']=$row['overdueCount']>=2?'overdue_observed':'overdue_single';
            }elseif($row['nextRun']===0&&$row['interval']>0&&!$row['once']){
                $row['overdueCount']=($before['status']??'')==='no_schedule_single'||($before['status']??'')==='no_schedule_observed'?($before['overdueCount']??0)+1:1;
                $row['status']=$row['overdueCount']>=2?'no_schedule_observed':'no_schedule_single';
            }
            // Only independent complete consecutive samples justify persistent observations.
            if(!$complete||($previous['complete']??false)!==true||($before&&($at-(int)$before['lastSeen']>11*60||$at-(int)$before['lastSeen']<30))){
                $row['overdueCount']=min(1,$row['overdueCount']);
                $row['runningSince']=$row['running']?$at:0;
                $row['status']=match($row['status']){'overdue_observed'=>'overdue_single','no_schedule_observed'=>'no_schedule_single','running_long_observed'=>'running',default=>$row['status']};
            }
            if($before&&$row['status']!==$before['status']){
                if(self::isIssue($row['status']))$history[]=self::event($row['status'],$row,$at);
                elseif(self::isIssue($before['status']))$history[]=self::event('observation_cleared',$row,$at);
            }
            $current[$id]=$row;
        }
        if($complete){
            foreach($old as $id=>$r){
                if(isset($sample['rows'][$id]))continue;
                $ident=self::identity($r);$matches=$newByIdentity[$ident]??[];
                if(count($matches)===1&&count($oldByIdentity[$ident]??[])===1){
                    $kind='replaced';$extra=['newId'=>$matches[0]];
                }else{
                    $kind=$r['once']?'one_shot_removed':($r['interval']===0?'inactive_removed':'active_removed');$extra=[];
                }
                $e=self::event($kind,$r,$at,$extra);$history[]=$e;$retired[$e['id'].'|'.$e['identity'].'|'.$e['firstSeen'].'|'.$e['boot']]=$e;unset($current[$id]);
            }
        }
        // Keep last known rows across incomplete reads; they are visibly stale, never current findings.
        if(count($current)>self::LIMIT){
            uasort($current,static fn($a,$b)=>$b['lastSeen']<=>$a['lastSeen']);$current=array_slice($current,0,self::LIMIT,true);
        }
        $retired=array_slice($retired,-self::LIMIT,null,true);
        $seen=[];foreach($history as $e)if(isset($e['key']))$seen[$e['key']]=true;
        foreach($logs['events']??[] as $key=>$log){
            if(!isset($seen[$key])){$history[]=self::correlate($log,$current,$retired,$boot);$seen[$key]=true;}
        }
        // Re-evaluate only unresolved associations with later observed removal/replacement records.
        foreach($history as $i=>$event)if(($event['association']??'')==='unknown'){
            $resolved=self::correlate(array_intersect_key($event,array_flip(['kind','at','id','key'])),$current,$retired,$boot);
            $history[$i]=$resolved;
        }
        usort($history,static fn($a,$b)=>$a['at']<=>$b['at']);
        // Reserve capacity for actual log errors even during a large batch of timer replacements.
        $logEvents=[];$changes=[];
        foreach($history as $event){
            if(isset($event['key']))$logEvents[]=$event;else $changes[]=$event;
        }
        $logEvents=array_slice($logEvents,-200);
        $history=array_merge(array_slice($changes,-(self::HISTORY-count($logEvents))),$logEvents);
        usort($history,static fn($a,$b)=>$a['at']<=>$b['at']);
        return ['at'=>$at,'boot'=>$boot?:($previous['boot']??0),'total'=>$sample['total'],'complete'=>$complete,
            'failed'=>$sample['failed'],'state'=>$sample['state'],'sampled'=>count($sample['rows']),'current'=>$current,
            'retired'=>$retired,'history'=>array_slice($history,-self::HISTORY),'logState'=>$logs['state']??'not_available'];
    }
    private static function isIssue(string $status):bool
    {
        return in_array($status,['overdue_observed','no_schedule_observed','running_long_observed'],true);
    }
    public static function report(array $state,bool $full=false):array
    {
        $at=$state['at']??0;$counts=['active'=>0,'inactive'=>0,'once'=>0,'fast'=>0,'running'=>0,'issues'=>0,'stale'=>0,'logErrors'=>0,'removedActive'=>0,'replaced'=>0];
        $issues=[];$fast=[];$owners=[];$inventory=[];
        foreach($state['current']??[] as $r){
            $fresh=$r['lastSeen']===$at;
            if(!$fresh){$counts['stale']++;if($full)$inventory[]=$r+['fresh'=>false];continue;}
            if($r['interval']>0)$counts['active']++;else $counts['inactive']++;
            if($r['once'])$counts['once']++;
            if($r['running'])$counts['running']++;
            if($r['interval']>0&&$r['interval']<=10*1000){$counts['fast']++;$fast[]=$r;}
            if(self::isIssue($r['status'])){$counts['issues']++;$issues[]=$r;}
            $key=$r['instance'];$owners[$key]??=['instance'=>$key,'owner'=>$r['owner'],'module'=>$r['module'],'total'=>0,'active'=>0,'fast'=>0,'issues'=>0];
            $owners[$key]['total']++;
            if($r['interval']>0)$owners[$key]['active']++;
            if($r['interval']>0&&$r['interval']<=10*1000)$owners[$key]['fast']++;
            if(self::isIssue($r['status']))$owners[$key]['issues']++;
            if($full)$inventory[]=$r+['fresh'=>true];
        }
        foreach($state['history']??[] as $e){
            if(in_array($e['kind'],['log_missing','log_failure'],true))$counts['logErrors']++;
            if($e['kind']==='active_removed')$counts['removedActive']++;
            if($e['kind']==='replaced')$counts['replaced']++;
        }
        usort($owners,static fn($a,$b)=>[$b['issues'],$b['fast'],$b['total']]<=>[$a['issues'],$a['fast'],$a['total']]);
        usort($fast,static fn($a,$b)=>$a['interval']<=>$b['interval']);
        $r=['mode'=>'passive','deviceActions'=>0,'timerActions'=>0,'at'=>$at,'boot'=>$state['boot']??0,
            'state'=>$state['state']??'not_observed','complete'=>$state['complete']??false,'total'=>$state['total']??0,
            'sampled'=>$state['sampled']??0,'failed'=>$state['failed']??0,'counts'=>$counts,'issues'=>array_slice($issues,0,100),
            'fast'=>array_slice($fast,0,100),'owners'=>array_slice($owners,0,100),'history'=>array_reverse(array_slice($state['history']??[],-100)),
            'logState'=>$state['logState']??'not_available','logEvents'=>array_reverse(array_slice(array_values(array_filter($state['history']??[],static fn($e)=>isset($e['key']))),-100)),
            'note'=>'Stichproben; LastRun belegt keinen erfolgreichen Abschluss. Laufzeit nur ab erster beobachteter Running-Meldung. TimerPool-Zuordnung ist ein historischer Kandidat, kein Ursachenbeweis. Historie maximal 7 Tage/400 Ereignisse (bis 200 TimerPool-Meldungen), historische ID-Zuordnungen bis 4000. Logtails: 3 jüngste Dateien, je 512 KiB.'];
        if($full){$r['retired']=array_values($state['retired']??[]);$r['inventory']=$inventory;$r['owners']=$owners;$r['history']=array_reverse($state['history']??[]);$r['logEvents']=array_values(array_filter($r['history'],static fn($e)=>isset($e['key'])));$r['issues']=$issues;$r['fast']=$fast;}
        return $r;
    }
    public static function summary(array $r):string
    {
        $c=$r['counts'];
        if($r['state']==='disabled')return 'Timerüberwachung deaktiviert – Historie bleibt erhalten.';
        if(!$r['at'])return 'Timerüberwachung: noch keine Stichprobe.';
        return 'Stand '.date('d.m. H:i:s',$r['at']).' | '.$r['sampled'].'/'.$r['total'].' Timer erfasst ('.$r['state'].') | '
            .$c['active'].' aktiv, '.$c['inactive'].' deaktiviert, '.$c['fast'].' ≤10 s | '.$c['issues'].' aktuelle Prüfhinweise | '
            .$c['logErrors'].' TimerPool-Meldungen, '.$c['removedActive'].' aktive Abgänge, '.$c['replaced'].' ID-Wechsel (begrenzt, 7 Tage).';
    }
    public static function label(string $kind):string
    {
        return match($kind){
            'scheduled'=>'Geplant','inactive'=>'Inaktiv','running'=>'Läuft','running_long_observed'=>'Läuft wiederholt lange',
            'overdue_observed'=>'Wiederholt überfällig','overdue_single'=>'Einmal überfällig','no_schedule_observed'=>'Wiederholt ohne Folgetermin',
            'no_schedule_single'=>'Einmal ohne Folgetermin','once_waiting_or_done'=>'Einmaltimer ohne Folgetermin',
            'replaced'=>'Neue Timer-ID','active_removed'=>'Aktiver Timer verschwunden','inactive_removed'=>'Inaktiver Timer entfernt',
            'one_shot_removed'=>'Einmaltimer entfernt','id_reused'=>'ID neu belegt','previous_boot'=>'Vorheriger Kernelstart',
            'kernel_restart'=>'Kernel-Neustart','observation_cleared'=>'Hinweis nicht mehr beobachtet',
            'log_missing'=>'TimerPool: Timer existiert nicht','log_failure'=>'TimerPool: Fehlermeldung',default=>$kind};
    }
}
