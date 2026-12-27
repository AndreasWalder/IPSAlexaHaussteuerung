<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/AdaptiveLightingCore.php';
require_once __DIR__.'/../libs/HomeDiagnosticsCore.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/HomeDiagnosticsVoice.php';
function check(bool $ok,string $label): void {if(!$ok) throw new RuntimeException($label);}
date_default_timezone_set('Europe/Vienna');
$catalog=['global'=>['lighting'=>['dayStart'=>'05:00','nightStart'=>'22:00']],
    'gang'=>['display'=>'Gang','domains'=>[
        'licht'=>['switches'=>['a'=>['title'=>'Lampe','state'=>1,'toggle'=>2,'kiReadOnly'=>true,'unknown'=>['keep'=>true]]]],
        'sensoren'=>['bewegung'=>['m'=>['title'=>'Bewegung','ai'=>['type'=>'motion','variables'=>['motion'=>3]]]],
            'lux'=>['l'=>['title'=>'Lux','ai'=>['type'=>'illuminance','variables'=>['illuminance'=>4]]]]]
    ]]];
$rows=IAHLightingCatalog::rows($catalog);
check(count($rows)===3,'catalog entries');
$refs=array_keys($rows);[$light,$motion,$lux]=$refs;
$catalog=IAHLightingCatalog::setRule($catalog,$rows[$light]['path'],['enabled'=>true,'dayAllowed'=>true,'nightAllowed'=>true,
    'motionRef'=>$motion,'luxRef'=>$lux,'luxLimit'=>100,'nightBrightness'=>12,'nightColor'=>'#AABBCC','dayScenes'=>'A,B']);
check($catalog['gang']['domains']['licht']['switches']['a']['unknown']['keep']===true,'unknown metadata preserved');
check($catalog['gang']['domains']['licht']['switches']['a']['kiReadOnly']===true,'permissions preserved');
check(IAHVoiceRuleLiteralReader::read(IAHLightingCatalog::encode($catalog))===$catalog,'source roundtrip');
$rows=IAHLightingCatalog::rows($catalog);
$values=[1=>false,2=>false,3=>true,4=>20];
$read=static function(int $id)use(&$values):array{return array_key_exists($id,$values)?['available'=>true,'value'=>$values[$id]]:['available'=>false];};
$night=strtotime('2026-12-20 23:00:00');
$r=IAHAdaptiveLightingCore::evaluate($rows,$read,$night,[]);
check($r['items'][0]['proposal']==='would_on'&&$r['items'][0]['brightness']===12,'night proposal');
check($r['items'][0]['color']==='#AABBCC'&&$r['deviceActions']===0,'color is proposal only');
$values[3]=false;
$r2=IAHAdaptiveLightingCore::evaluate($rows,$read,$night+30,$r['memory']);
check($r2['items'][0]['proposal']==='would_on','hold');
$r3=IAHAdaptiveLightingCore::evaluate($rows,$read,$night+200,$r2['memory']);
check($r3['items'][0]['proposal']==='observe','no auto off without ownership');
$values[3]=true;$values[4]=200;
check(IAHAdaptiveLightingCore::evaluate($rows,$read,$night,[])['items'][0]['proposal']==='blocked','lux');
unset($values[3]);
check(IAHAdaptiveLightingCore::evaluate($rows,$read,$night,[])['items'][0]['proposal']==='unknown','missing motion');
check(IAHHomeDiagnosticsCore::inspect($rows,$read)['findings'][0]['code']==='variable_unavailable','unavailable sensor');
check(IAHHomeDiagnosticsCore::telegram(['ga'=>'2/0/1','unix'=>2,'payload'=>'01'],['1/0/1'])===null,'unmapped GA excluded');
check(IAHHomeDiagnosticsCore::telegram(['ga'=>'1/0/1','unix'=>2,'payload'=>'01','secret'=>'x'],['1/0/1'])===['kind'=>'knx','time'=>2.0,'ga'=>'1/0/1','precision'=>'seconds','payload'=>'01'],'allowlisted telegram');
check(IAHHomeDiagnosticsVoice::kind('Gibt es Probleme mit der Lichtsteuerung?')==='diagnostics','voice query');
check(IAHHomeDiagnosticsVoice::kind('Schalte das Licht ein')===null,'do not intercept switch');
$inverted=$rows[$light];$inverted['stateMapping']=['on'=>false,'off'=>true];
check(IAHAdaptiveLightingCore::power($inverted,['available'=>true,'value'=>false])===true,'explicit inverted mapping');
check(IAHAdaptiveLightingCore::power($rows[$light],['available'=>true,'value'=>42])===null,'unknown numeric switch cannot be guessed');
$events=[['kind'=>'variable','time'=>$night-10,'id'=>2,'value'=>true]];
check(IAHHomeDiagnosticsCore::correlations($rows,$events,$night)[0]['code']==='no_observed_status_update','bounded status correlation');
$events[]=['kind'=>'variable','time'=>$night-9,'id'=>1,'value'=>true];
check(IAHHomeDiagnosticsCore::correlations($rows,$events,$night)===[],'observed feedback not reported missing');

function IPS_GetInstanceListByModuleID(string $id):array {return [7];}
function IHD_GetVoiceSummary(int $instance,int $catalog):string {
    if($catalog===4) return json_encode(['at'=>time(),'findings'=>0,'count'=>2,'coverage'=>['knx'=>'filtered','knxGap'=>false],
        'rooms'=>[['name'=>'Stiegenhaus','count'=>1,'findings'=>0],['name'=>'Keller Stiegenhaus','count'=>1,'findings'=>0,
            'statusQuality'=>['command_estimate'=>1],'statusDetails'=>[['title'=>'Deckenlicht','quality'=>'command_estimate','value'=>true]]]]]);
    if($catalog===3) return json_encode(['at'=>time(),'findings'=>2,'count'=>3,'coverage'=>['knx'=>'filtered','knxGap'=>false,'knxObservation'=>'logger_max_lines_reached']]);
    return $catalog===1?json_encode(['at'=>time(),'findings'=>2,'count'=>3,'coverage'=>['knx'=>'filtered','knxGap'=>false],
        'lighting'=>['would_on'=>1,'disabled'=>2]]):'{}';
}
check(IAHHomeDiagnosticsVoice::answer('Gibt es Probleme mit der Lichtsteuerung?',1)['dataStatus']==='observed','read-only summary available');
check(IAHHomeDiagnosticsVoice::answer('Was meldet die Lichtautomatik?',2)['dataStatus']==='partial','no cross-catalog summary');
check(IAHHomeDiagnosticsVoice::answer('Schalte das Licht ein',1)===null,'no command route');
$stoppedAnswer=IAHHomeDiagnosticsVoice::answer('Gibt es Probleme mit der Lichtsteuerung?',3);
check($stoppedAnswer['dataStatus']==='partial'&&str_contains($stoppedAnswer['answer'],'Zeilenlimit'),'voice reports source stop despite filtered coverage');
// Derived status is deliberately distinct from an independently observed actuator state.
$derived=$rows[$light];$derived['rule']=['statusMode'=>'last_command','statusSources'=>'2,5'];
$derived['effective']['enabled']=true;
$cache=[1=>['available'=>true,'value'=>false,'updated'=>0],
    2=>['available'=>true,'value'=>true,'updated'=>$night-30],
    5=>['available'=>true,'value'=>false,'updated'=>$night-10]];
$cached=static function(int $id)use(&$cache):array {return $cache[$id]??['available'=>false];};
$estimate=IAHLightingCatalog::status($derived,$cached);
check($estimate['value']===false&&$estimate['quality']==='command_estimate'&&$estimate['updated']===$night-10,'most recent alias command is estimate only');
check(IAHAdaptiveLightingCore::power($derived,$estimate)===null,'command estimate is never confirmed power');
$cache[3]=['available'=>true,'value'=>true,'updated'=>$night-5];
$cache[4]=['available'=>true,'value'=>20,'updated'=>$night-5];
$plan=IAHAdaptiveLightingCore::evaluate(array_replace($rows,[$light=>$derived]),$cached,$night,[]);
check($plan['items'][0]['proposal']==='unknown'&&$plan['deviceActions']===0,'no automatic proposal based on command estimate');
$diag=IAHHomeDiagnosticsCore::inspect([$light=>$derived],$cached);
check(!isset($diag['items'][0]['ids']['status'])&&$diag['items'][0]['ids']['legacyPhysicalStatus']===1,'computed value not attached to legacy physical GA');
check(in_array(5,$diag['variables'],true)&&$diag['items'][0]['states']['statusSource2']['value']===false,'both command aliases observed');
check(!in_array('status_never_updated',array_column($diag['findings'],'code'),true),'legacy phantom feedback not required');
$feedback=IAHHomeDiagnosticsCore::feedback($diag['items'],[['id'=>1,'ga'=>['1/4/2']],['id'=>2,'ga'=>['1/1/2']],['id'=>5,'ga'=>['1/1/30']]],[]);
check($feedback['byRef'][$light]['classification']==='command_estimate'&&$feedback['byRef'][$light]['sourceGA']===['1/1/2','1/1/30'],'report estimates from both sources without physical GA');
check(IAHHomeDiagnosticsCore::correlations([$light=>$derived],[['kind'=>'variable','time'=>$night-10,'id'=>2,'value'=>true]],$night)===[],'no misleading missing-feedback correlation');
$cache[5]['updated']=$cache[2]['updated'];
check(!IAHLightingCatalog::status($derived,$cached)['available'],'tie with conflicting commands unknown');
$cache[5]['updated']=0;
check(!IAHLightingCatalog::status($derived,$cached)['available'],'uninitialized alias unknown');
$derived['rule']=['statusMode'=>'all_on','statusSources'=>'5,6,7'];
$cache[5]=['available'=>true,'value'=>false,'updated'=>$night-10];$cache[6]=['available'=>true,'value'=>true,'updated'=>$night-9];$cache[7]=$cache[6];
$group=IAHLightingCatalog::status($derived,$cached);
check($group['available']&&$group['value']===false&&$group['partial']&&IAHAdaptiveLightingCore::power($derived,$group)===null,'partial group cannot start a group action');
$cache[5]['value']=true;$group=IAHLightingCatalog::status($derived,$cached);
check($group['value']===true&&IAHAdaptiveLightingCore::power($derived,$group)===true,'all three feedback values are on');
$derived['rule']=['statusMode'=>'brightness','statusSources'=>'5'];
$cache[5]['value']=42;
check(IAHLightingCatalog::status($derived,$cached)['value']===true,'numeric brightness feedback');
$cache[5]['value']=101;
check(!IAHLightingCatalog::status($derived,$cached)['available'],'invalid percentage not treated as status');
$derived['rule']=['statusMode'=>'all_on','statusSources'=>'2,5'];
check(!IAHLightingCatalog::status($derived,$cached)['available'],'command cannot be a confirmed part status');
$spoken=IAHHomeDiagnosticsVoice::answer('Gibt es Probleme mit der Lichtsteuerung im Keller Stiegenhaus?',4);
check(str_contains($spoken['answer'],'letzter Schaltwert ein')&&str_contains($spoken['answer'],'tatsächlicher Zustand unbekannt'),'room-specific Alexa diagnosis clearly labels estimate');
$derived['rule']=['statusMode'=>'brightness','statusSources'=>'2','statusThreshold'=>3,'statusSharedValue'=>true];
foreach([0=>false,3=>false,4=>true,43=>true] as $percent=>$on) {
    $cache[2]=['available'=>true,'value'=>$percent,'updated'=>$night-10];
    $state=IAHLightingCatalog::status($derived,$cached);
    check($state['value']===$on&&$state['quality']==='value_estimate'&&IAHAdaptiveLightingCore::power($derived,$state)===null,'shared dim value threshold, no independent action state');
}
$direct=$rows[$light];$direct['rule']['statusCommandReliable']=false;
$events=[['kind'=>'variable','time'=>$night-10,'id'=>2,'value'=>false,'changed'=>true]];
$snapshot=[['ref'=>$light,'states'=>['status'=>['available'=>true,'value'=>true,'updated'=>$night-20]]]];
$f=IAHHomeDiagnosticsCore::correlations([$light=>$direct],$events,$night,$snapshot);
check($f[0]['kind']==='info'&&$f[0]['code']==='status_authoritative','known unreliable command mismatch informational only');
$snapshot[0]['states']['status']['updated']=0;
$f=IAHHomeDiagnosticsCore::correlations([$light=>$direct],$events,$night,$snapshot);
check($f[0]['kind']==='review','uninitialized authoritative status not silently accepted');
// Two periods, occupancy-cycle rotation, no actions and unique sensor proposals.
$unassigned=$rows;$unassigned[$light]['effective']['motionRef']='';$unassigned[$light]['effective']['luxRef']='';
check(count(IAHAdaptiveLightingCore::sensorSuggestions($unassigned))===2,'same room unique sensors, suggestions only');
$unassigned['m2']=$rows[$motion];$unassigned['m2']['ref']='m2';
check(count(IAHAdaptiveLightingCore::sensorSuggestions($unassigned))===1,'ambiguous motion not suggested');
$rot=$rows;$rot[$light]['effective']=array_replace($rot[$light]['effective'],['sceneRotation'=>'activation','nightScenes'=>'A,B','nightColors'=>'#112233,#445566','luxLimit'=>0]);
$values=[1=>false,2=>false,3=>true,4=>20];
$a=IAHAdaptiveLightingCore::evaluate($rot,$read,$night,[]);
check($a['items'][0]['scene']==='A'&&$a['items'][0]['color']==='#112233','first session profile');
$b=IAHAdaptiveLightingCore::evaluate($rot,$read,$night+900,$a['memory']);
check($b['items'][0]['scene']==='A','active session holds scene');
$values[3]=false;$c=IAHAdaptiveLightingCore::evaluate($rot,$read,$night+1200,$b['memory']);
$values[3]=true;$d=IAHAdaptiveLightingCore::evaluate($rot,$read,$night+1205,$c['memory']);
check($d['items'][0]['scene']==='B'&&$d['items'][0]['color']==='#445566'&&$d['deviceActions']===0,'new session rotates scene and palette, analysis only');
check($d['items'][0]['profiles']['day']['allowed']&&$d['items'][0]['profiles']['night']['allowed'],'both day/night profiles exported');
echo "Adaptive lighting and diagnostics tests passed.\n";


