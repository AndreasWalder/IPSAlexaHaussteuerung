<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/LightingOverview112.php';
function check122(bool $ok,string $description):void{if(!$ok)throw new RuntimeException($description);echo "OK: $description\n";}
$GLOBALS['owners122']=[1];$GLOBALS['configs122']=[1=>100];
function IPS_GetInstanceListByModuleID($id){return $GLOBALS['owners122'];}
function IPS_InstanceExists($id){return in_array($id,$GLOBALS['owners122'],true);}
function IPS_ScriptExists($id){return in_array($id,[100,200],true);}
function IPS_GetProperty($id,$name){if(!isset($GLOBALS['configs122'][$id])){trigger_error('Eigenschaft RoomsCatalogScriptID nicht gefunden',E_USER_WARNING);return false;}return $GLOBALS['configs122'][$id];}
check122(IAHLightingCatalog::resolve(0)===100,'unique PROD resolved');
$GLOBALS['owners122']=[1,2];
check122(IAHLightingCatalog::resolve(0)===0,'missing property is guarded, no fallback');
$GLOBALS['configs122'][2]=200;
check122(IAHLightingCatalog::resolve(0)===0,'conflicting PROD owners fail closed');
$GLOBALS['configs122'][2]=100;
check122(IAHLightingCatalog::resolve(0)===100,'same PROD owner ID deduplicated');
$now=1000;$values=[];
foreach(array_keys(IAHLightPresentation122::HALL) as $id)$values[$id]=['available'=>true,'value'=>false,'updated'=>999,'changed'=>990];
foreach(array_keys(IAHLightPresentation122::DOOR+IAHLightPresentation122::DECO) as $id)$values[$id]=['available'=>true,'value'=>true,'updated'=>999,'changed'=>990];
$rows=[];
foreach(IAHLightPresentation122::ROUTES as $id=>[$ga,$room,$title,$kind]){
    $rows[$kind]=['kind'=>'light','room'=>$room,'roomLabel'=>$room,'floor'=>'EG','title'=>$title,'group'=>'switches','ids'=>['command'=>$id,'status'=>$id],'rule'=>['statusCommandReliable'=>false]];
    $values[$id]=['available'=>true,'value'=>true,'updated'=>999];
}
$read=static function($id)use(&$values){return $values[$id]??[];};
$verify=static fn($id,$p)=>true;$command=static fn($id,$ga)=>true;
$special=IAHLightPresentation122::report($rows,$read,$now,[],$verify,$command);
check122(count($special)===6,'six exact routes');
$by=static function($kind,array $items){foreach($items as $r)if($r['kind']===$kind)return $r;return [];};
$r=$by('hall',$special);
check122($r['knownCount']===5&&$r['onCount']===0&&$r['value']===null&&!$r['available'],'five OFF cannot prove aggregate OFF');
$values[55908]['value']=true;$special=IAHLightPresentation122::report($rows,$read,$now,[],$verify,$command);
check122($by('hall',$special)['onCount']===1&&$by('hall',$special)['value']===null,'partial ON detected, not full ON');
check122($by('door',$special)['knownCount']===1&&!$by('door',$special)['available'],'outside shared relay not full door status');
check122($by('balcony',$special)['estimateValue']===true&&$by('balcony',$special)['value']===null,'Berker command estimate distinct from feedback');
check122(str_contains($by('tv',$special)['state'],'aktiv')&&$by('tv',$special)['type']==='Szene','inverted TV command represented as mode');
check122(str_contains($by('auto',$special)['state'],'freigegeben')&&str_contains($by('auto',$special)['state'],'Steckdose EIN'),'automation enable separate from socket status');
$o=IAHLightingOverview112::build($rows,[],[],[],$read,static fn($id)=>'Status',[],$special);
check122($o['floors']['ALL']['on']===0&&$o['floors']['ALL']['total']===1&&$o['floors']['ALL']['unknown']===1&&$o['floors']['ALL']['unconfirmedEstimates']===1,'only balcony counts as unconfirmed individual circuit; no scenes/groups counted');
$native=['available'=>true,'updated'=>999,'value'=>true,'quality'=>'cached_feedback'];$off=['available'=>true,'value'=>false,'updated'=>999,'changed'=>999];
check122(IAHLightPresentation122::hue($native,$off,$now,false)['value']===true,'subgroup supply OFF cannot override entire Hue group');
check122(IAHLightPresentation122::hue($native,$off,$now,true)['value']===false,'explicit complete supply OFF dominates stale Hue ON');
$on=array_replace($off,['value'=>true,'updated'=>1000,'changed'=>1000]);
check122(!IAHLightPresentation122::hue($native,$on,$now,true)['available'],'power cycle demands newer Hue update');
$bad=IAHLightPresentation122::report($rows,$read,$now,[],$verify,static fn($id,$ga)=>false);
check122($by('hall',$bad)['state']==='Unbekannt','mismatched commands fail closed');
$items=IAHLightPresentation122::diagnosticItems([['title'=>$rows['balcony']['title'],'ids'=>$rows['balcony']['ids'],'states'=>['status'=>['value'=>true]]]],$special);
check122($items[0]['states']['status']['value']===null&&$items[0]['states']['legacyCommandStatus122']['value']===true,'diagnostic retains raw command separately');
$rows['balcony']['ids']['status']=123;
$updated=IAHLightPresentation122::report($rows,$read,$now,[],$verify,$command);
check122(!isset($updated[34229]),'new independent feedback is not overridden');
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/WidgetManager.php';
$widget=['floors'=>['EG'=>['text'=>'0/4 an']],'special122'=>[1=>['kind'=>'hue','value'=>false,'quality'=>'knx_power_off']]];
check122(IAHWidgetManager::summary(['overview112'=>$widget],'lights','EG',static fn($id)=>null)==='0/4 an · Hue: AUS (KNX)','EG light widget uses common Hue status');
$widget['special122'][1]['value']=null;
check122(IAHWidgetManager::summary(['overview112'=>$widget],'lights','EG',static fn($id)=>true)==='0/4 an · Hue: offen','unknown remains unknown in widget');
