<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/LightingReview108.php';
require_once __DIR__.'/../libs/LegacyLightingPatch108.php';
require_once __DIR__.'/../libs/UnifiedHouseDiagnostics.php';
function check108(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}

$read=static fn(int $id)=>['available'=>true,'value'=>$id===1,'updated'=>100,'changed'=>100];
check108(IAHLightingReview108::groupState([1,2],$read)['state']==='Teilweise EIN','partial group');
check108(IAHLightingReview108::groupState([1,1],$read)['state']==='Unbekannt','duplicate sources');
check108(IAHLightingReview108::groupState([1,2],static fn($id)=>$id===1?$read($id):[])['state']==='Unbekannt','no incomplete group claim');
check108(IAHLightingReview108::groupState([2,3],$read)['state']==='AUS','all off');
$top=['valid'=>true,'mode'=>'knx','instance'=>100,'name'=>'Test WLED','ids'=>['status'=>1],'statusId'=>2,'maxAge'=>300];
$r=IAHSmartLightingStatus::wled($top,$read,120);
check108($r['value']===false&&$r['quality']==='derived_feedback','supply off overrides stale WLED on');
$stale=static fn(int $id)=>['available'=>true,'value'=>true,'updated'=>$id===1?100:110,'changed'=>$id===1?100:110];
check108(IAHSmartLightingStatus::wled($top,$stale,120)['value']===null,'power cycle requires new native feedback');
try{IAHLegacyLightingPatch108::patch(IAHLegacyLightingPatch108::BAD,'<?php echo 1;');throw new LogicException('changed script accepted');}catch(RuntimeException $e){}
try{IAHLegacyLightingPatch108::patch(IAHLegacyLightingPatch108::HEATING,'<?php echo 2;');throw new LogicException('changed heating accepted');}catch(RuntimeException $e){}
$now=time();$lib='house';$base=$now-100;
$mk=static fn($t)=>['at'=>$t,'id'=>1,'source'=>'Timer','message'=>'Example','origin'=>['libraryId'=>'house']];
$log=IAHUnifiedHouseDiagnostics::classify(['incidents'=>[$mk(date('d.m.Y H:i:s',$base-1)),$mk(date('d.m.Y H:i:s',$base+1)),$mk('unknown')]],[$lib=>['firstObservedAt'=>$base,'build'=>108]],$base-20,$now,$lib);
$g=$log['buildComparison108']['groups'][0];
check108($g['beforeObservedBuild']===1&&$g['sinceObservedBuild']===1&&$g['undatedOrUnknown']===1,'build-separated incidents');
$controller=file_get_contents(__DIR__.'/../IPSJalousieSteuerung/module.php');
check108(!str_contains($controller,"GetBuffer('Results')")&&!str_contains($controller,"SetBuffer('Results',\$json)"),'no duplicate oversized history');
echo "Build108 group, power, build log and patch guards passed.\n";
