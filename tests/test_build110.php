<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/SmartLightingStatus.php';
require_once __DIR__.'/../libs/LegacyMaintenance110.php';
function check110(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$state=static fn(bool $on,int $updated,int $changed)=>['available'=>true,'value'=>$on,'updated'=>$updated,'changed'=>$changed];
$top=['valid'=>true,'statusId'=>1,'startupSeconds'=>45,'devices'=>[
    ['instance'=>2,'name'=>'A','ids'=>['status'=>3,'online'=>4]],
    ['instance'=>5,'name'=>'B','ids'=>['status'=>6,'online'=>7]]
]];
$v=[1=>$state(true,100,100),3=>$state(true,155,155),4=>$state(true,90,90),6=>$state(true,155,155),7=>$state(true,90,90)];
$run=static fn($v,$t)=>IAHSmartLightingStatus::hue($top,static fn($id)=>$v[$id]??[],$t,'all_on');
check110($run($v,160)['quality']==='cached_feedback'&&$run($v,160)['value']===true,'fresh local estimate');
check110($run($v,130)['value']===null,'startup or future feedback blocked');
check110($run($v,500)['value']===null,'stale local estimate blocked');
$v[4]=$state(false,155,155);check110($run($v,160)['value']===null,'offline cannot be overridden');
$v[4]=$state(true,155,155);$v[7]=$state(true,155,155);
check110($run($v,160)['quality']==='derived_feedback','both online confirmed');
$v[1]=$state(false,160,160);check110($run($v,160)['value']===false,'power off wins');
$g=IAHLegacyMaintenance110::gateway([['id'=>21549,'message'=>'Zeitüberschreitung beim Warten auf Antwort'],['id'=>36344,'message'=>'EIB Gateway (KeepAlive)']]);
check110($g['routes'][0]['count']===1&&$g['routes'][3]['count']===1,'group log routing');
check110(count(IAHLegacyMaintenance110::actor158())===12,'ETS output evidence');
try{IAHLegacyMaintenance110::patch(19447,'<?php echo 1;');throw new LogicException('changed source accepted');}catch(RuntimeException $e){}
echo "Build110 Hue local quality, KNX diagnostic and exact-source guards passed.\n";
