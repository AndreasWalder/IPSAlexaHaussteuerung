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
    if($catalog===3) return json_encode(['at'=>time(),'findings'=>2,'count'=>3,'coverage'=>['knx'=>'filtered','knxGap'=>false,'knxObservation'=>'logger_max_lines_reached']]);
    return $catalog===1?json_encode(['at'=>time(),'findings'=>2,'count'=>3,'coverage'=>['knx'=>'filtered','knxGap'=>false],
        'lighting'=>['would_on'=>1,'disabled'=>2]]):'{}';
}
check(IAHHomeDiagnosticsVoice::answer('Gibt es Probleme mit der Lichtsteuerung?',1)['dataStatus']==='observed','read-only summary available');
check(IAHHomeDiagnosticsVoice::answer('Was meldet die Lichtautomatik?',2)['dataStatus']==='partial','no cross-catalog summary');
check(IAHHomeDiagnosticsVoice::answer('Schalte das Licht ein',1)===null,'no command route');
$stoppedAnswer=IAHHomeDiagnosticsVoice::answer('Gibt es Probleme mit der Lichtsteuerung?',3);
check($stoppedAnswer['dataStatus']==='partial'&&str_contains($stoppedAnswer['answer'],'Zeilenlimit'),'voice reports source stop despite filtered coverage');
echo "Adaptive lighting and diagnostics tests passed.\n";
