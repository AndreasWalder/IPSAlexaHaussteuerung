<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/TimerDiagnostics125.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/HomeDiagnosticsVoice.php';
function ensure(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);}
function row(int $id,int $owner,string $name,int $interval=60000,int $next=10060,bool $once=false,bool $running=false):array{
    return ['id'=>$id,'instance'=>$owner,'owner'=>'Instanz '.$owner,'module'=>'Test','moduleId'=>'test','name'=>$name,
        'interval'=>$interval,'lastRun'=>9999,'nextRun'=>$next,'once'=>$once,'running'=>$running];
}
function sample(int $at,array $rows,int $boot=9000,bool $complete=true):array{
    $map=[];foreach($rows as $r)$map[$r['id']]=$r;
    return ['at'=>$at,'boot'=>$boot,'total'=>count($rows)+($complete?0:1),'complete'=>$complete,'failed'=>$complete?0:1,'state'=>$complete?'observed':'partial','rows'=>$map];
}
function events(array $s,string $kind):array{return array_values(array_filter($s['history'],static fn($e)=>$e['kind']===$kind));}
$a=row(3162,25,'Observe');$b=row(5,26,'Once',0,10060,true);$c=row(6,27,'Inactive',0,0);$d=row(7,28,'Active');
$s=IAHTimerDiagnostics125::analyze([],sample(10000,[$a,$b,$c,$d]));
ensure(count($s['history'])===0,'baseline no alarm');
$r=IAHTimerDiagnostics125::report($s,true);
ensure($r['counts']['active']===2&&$r['counts']['inactive']===2&&count($r['inventory'])===4,'counts');
$new=row(3179,25,'Observe',60000,10120);
$logs=['state'=>'bounded_local_log','events'=>['failure'=>['kind'=>'log_missing','at'=>10030,'id'=>3162,'key'=>'failure'],'old'=>['kind'=>'log_missing','at'=>9900,'id'=>3162,'key'=>'old']]];
$partial=IAHTimerDiagnostics125::analyze($s,sample(10060,[$new],9000,false),$logs);
ensure(count(events($partial,'active_removed'))===0&&count($partial['current'])===5,'partial never marks vanished');
$s=IAHTimerDiagnostics125::analyze($s,sample(10060,[$new]),$logs);
ensure(events($s,'replaced')[0]['newId']===3179,'replacement identified');
ensure(count(events($s,'one_shot_removed'))===1&&count(events($s,'inactive_removed'))===1&&count(events($s,'active_removed'))===1,'distinct disappearance kinds');
$errors=events($s,'log_missing');ensure($errors[0]['association']==='unknown'&&$errors[1]['association']==='historical_candidate'&&$errors[1]['instance']===25,'log correlation with time');
$s=IAHTimerDiagnostics125::analyze($s,sample(10120,[$new]),$logs);
ensure(count(events($s,'log_missing'))===2,'deduplicate log');
$s2=IAHTimerDiagnostics125::analyze($s,sample(10180,[row(3179,80,'Different',60000,10240)]));
ensure(count(events($s2,'id_reused'))===1,'ID reuse');
$boot=IAHTimerDiagnostics125::analyze($s2,sample(10240,[row(3190,90,'Observe',60000,10300)],10200));
ensure(count(events($boot,'kernel_restart'))===1&&count(events($boot,'active_removed'))===1,'restart no new missing events');
ensure(count($boot['retired'])>=4,'bounded historical mapping');
$o=row(10,4,'Late',2000,9800);
$x=IAHTimerDiagnostics125::analyze([],sample(10000,[$o]));
ensure($x['current'][10]['status']==='overdue_single','initial overdue not proven');
$x=IAHTimerDiagnostics125::analyze($x,sample(10060,[$o]));
ensure($x['current'][10]['status']==='overdue_observed'&&count(events($x,'overdue_observed'))===1,'persistent overdue');
$o['nextRun']=10125;$x=IAHTimerDiagnostics125::analyze($x,sample(10120,[$o]));
ensure(count(events($x,'observation_cleared'))===1,'recovery');
$run=row(11,4,'Long',1000,0,false,true);
$x=IAHTimerDiagnostics125::analyze([],sample(11000,[$run]));
for($t=11060;$t<=11180;$t+=60)$x=IAHTimerDiagnostics125::analyze($x,sample($t,[$run]));
ensure($x['current'][11]['status']==='running_long_observed','running observed repeatedly');
$many=[];for($i=1;$i<=1018;$i++)$many[]=row($i,($i%100)+2,'Timer '.$i,$i<=770?($i<=18?2000:60000):0,12000);
$x=IAHTimerDiagnostics125::analyze([],sample(11900,$many));
$r=IAHTimerDiagnostics125::report($x,true);
ensure($r['counts']['active']===770&&$r['counts']['inactive']===248&&$r['counts']['fast']===18,'large sample');
ensure(count($r['inventory'])===1018&&$r['deviceActions']===0&&$r['timerActions']===0,'complete passive inventory');
$dir=sys_get_temp_dir().'/iah-timer-'.uniqid();mkdir($dir);
$now=time();$line=date('d.m.Y H:i:s',$now).' | 0 | ERROR | TimerPool | Timer #3162 ist abgestürzt: Timer #3162 existiert nicht'."\n";
file_put_contents($dir.'/a.log',$line.$line);
file_put_contents($dir.'/b.log',$line);
$l=IAHTimerDiagnostics125::logs($dir,$now);
ensure(count($l['events'])===1&&reset($l['events'])['kind']==='log_missing','dedup log files');
unlink($dir.'/a.log');unlink($dir.'/b.log');rmdir($dir);
ensure(IAHHomeDiagnosticsVoice::kind('Gibt es Timerfehler?')==='timers','voice diagnostic recognition');
ensure(IAHHomeDiagnosticsVoice::kind('Timer starten')===null,'no actions');
echo "Build 125 Timer inventory, history, TimerPool correlation, passive voice routing passed.\n";
