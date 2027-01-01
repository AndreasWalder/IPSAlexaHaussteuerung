<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/KnxTraffic121.php';
require_once __DIR__.'/../libs/IrrigationHistory121.php';
require_once __DIR__.'/../libs/KnxMaintenance121.php';
function check(bool $ok,string $description):void{if(!$ok)throw new RuntimeException($description);echo "OK: $description\n";}
function IPS_ScriptExists($id){return $id===21549;}
function IPS_GetScriptContent($id){return IAHKnxMaintenance121::timeSource();}
$r=IAHIrrigationHistory121::summarize([['TimeStamp'=>31,'Value'=>false],['TimeStamp'=>10,'Value'=>false],['TimeStamp'=>11,'Value'=>true],['TimeStamp'=>12,'Value'=>true]],0,100);
check($r['observedCompleteRuns']===1&&$r['observedCompleteSeconds']===20,'complete ordered edges');
$r=IAHIrrigationHistory121::summarize([['TimeStamp'=>1,'Value'=>true],['TimeStamp'=>2,'Value'=>false]],0,100);
check($r['observedCompleteRuns']===0,'no guessed start at archive boundary');
$r=IAHIrrigationHistory121::summarize([['TimeStamp'=>1,'Value'=>false],['TimeStamp'=>2,'Value'=>true],['TimeStamp'=>2,'Value'=>false],['TimeStamp'=>2,'Value'=>true],['TimeStamp'=>3,'Value'=>false]],0,100);
check($r['observedCompleteRuns']===0,'conflicting time samples do not invent duration');
check(IAHIrrigationHistory121::summarize([],0,100)['samples']===0,'empty archive');
check(IAHIrrigationHistory121::collect([],[],100)['state']==='archive_unavailable','unavailable archive handled');
$p=['ga'=>'7/1/11','pa'=>'1.1.88','apci'=>'write','intervalSeconds'=>10,'count'=>8,'payload'=>'00'];
$rows=IAHKnxTraffic121::irrigation(['rows'=>[['ga'=>'7/1/11','id'=>321]],'traffic'=>['recentPatterns'=>[$p,array_replace($p,['count'=>3]),array_replace($p,['apci'=>'read'])],'topKeys'=>['knx:7/1/11'=>2783]]]);
check(count($rows)===1&&$rows[0]['perDayProjection']===8640&&$rows[0]['retainedRows']===2783,'10-second repetitive status detected; projection separate');
$rows=IAHKnxTraffic121::timeouts([['id'=>41184,'message'=>'Zeitüberschreitung'],['id'=>21549,'message'=>'Zeitüberschreitung'],['id'=>0,'message'=>'Skript #21549 GA 5/6/1: Timeout'],['id'=>21549,'message'=>'other error']]);
check(count($rows)===3&&$rows[0]['ga']==='5/1/5'&&$rows[2]['ga']==='5/6/1','timeout route markers and protected wind');
check(IAHTimeSync116::status()==='Build 121 optimiert','prior maintenance recognizes new source');
foreach([IAHKnxMaintenance121::temperatureSource(),IAHKnxMaintenance121::timeSource()] as $source)
    check(IAHLegacyLightingPatch108::fingerprint($source)===IAHLegacyLightingPatch108::fingerprint(IAHSymconScriptSource::normalize($source)),'normalized source fingerprint stable');
check(!str_contains(IAHKnxMaintenance121::temperatureSource(),'41184')&&!str_contains(IAHKnxMaintenance121::timeSource(),'41184'),'wind script excluded');
