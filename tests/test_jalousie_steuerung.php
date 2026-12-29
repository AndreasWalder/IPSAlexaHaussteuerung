<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/JalousieRuntime.php';
require_once __DIR__.'/../libs/JalousieMigration.php';
require_once __DIR__.'/../libs/UnifiedHouseDiagnostics.php';

$count=0;
function check(bool $ok,string $label): void{
    global $count;++$count;
    if(!$ok)throw new RuntimeException('FAIL: '.$label);
}
$code= <<<'OLD'
<?php
$Position_schreiben = 201;
$SchrittStop = 202;
$Position_lesen = 203;
$Lamelle_schreiben = 204;
// $Position_lesen = 999;
if ($_IPS['VALUE'] == 999) {
    RequestAction($SchrittStop, true);
    $Position_lesen = GetValueInteger($Position_lesen);
    return;
}elseif ($_IPS['VALUE'] == 0) {
    RequestAction($Position_schreiben, 0);
    return;
}elseif ($_IPS['VALUE'] == 888) {
    RequestAction($Position_schreiben, 100);
    RequestAction($Lamelle_schreiben, 45);
    return;
}elseif ($_IPS['VALUE'] == 100) {
    RequestAction($Position_schreiben, 100);
    RequestAction($Lamelle_schreiben, 100);
    return;
}
OLD;
$scene= <<<'OLD'
<?php
if ($_IPS['VALUE'] == 1) {
    RequestAction(1001,888);
    RequestAction(1002,0);
    // RequestAction(1003,888);
    return;
}
if ($_IPS['VALUE'] == 2) {
    RequestAction(1001,100);
    RequestAction(1002,100);
    RequestAction(1003,100);
}
OLD;
$c=['buero'=>['display'=>'Büro','floor'=>'EG','domains'=>['jalousie'=>['fenster'=>['title'=>'Fenster','wert'=>1001,'ai'=>['variables'=>['action'=>1001,'position'=>205]]]]]],
    'gang'=>['display'=>'Gang','floor'=>'OG','domains'=>['jalousie'=>['fenster'=>['title'=>'Treppe','wert'=>1002]]]]];
$rows=IAHJalousieCore::catalogRows($c);check(count($rows)===2,'current flat catalog');
$rows=array_values($rows);
$roles=IAHJalousieCore::legacyRoles($code);check(($roles['positionFeedback']??0)===203,'static initial assignment');
check($roles['shadePosition']===100&&$roles['shadeTilt']===45,'legacy 888 setpoints');
check($roles['openPosition']===0&&$roles['closedPosition']===100&&$roles['closedTilt']===100,'legacy positions');
$members=IAHJalousieCore::legacyShade($scene);check($members===[1001=>'shade',1002=>'open'],'legacy group exact, comments ignored');
$m=IAHJalousieCore::defaults($rows[0],$roles,$members,500);
$roller=IAHJalousieCore::defaults($rows[1],['openPosition'=>0,'closedPosition'=>100],$members,501);
check($m['reviewed']===false&&$m['legacyRetired']===false&&$m['safetyVerified']===false,'import never approves');
check(IAHJalousieCore::target($m,'ALL','shade')===['position'=>100,'tilt'=>45],'shade target');
check(IAHJalousieCore::target($roller,'ALL','shade')===null,'roller not moved by normal shade');
check(IAHJalousieCore::target($roller,'LEGACY_SHADE','shade')===['position'=>0,'tilt'=>null],'legacy staircase explicitly opens');
check(IAHJalousieCore::target($roller,'LEGACY_SHADE','close')===['position'=>100,'tilt'=>null],'legacy close subset');
check(IAHJalousieCore::target($m,'OG','open')===null,'floor scope');
check(IAHJalousieCore::mode(true,false)==='day'&&IAHJalousieCore::mode(false,true)==='night','central complementary modes');
check(IAHJalousieCore::mode(true,true)==='unknown'&&IAHJalousieCore::mode(false,false)==='unknown'&&IAHJalousieCore::mode(null,true)==='unknown','conflict fails closed');
$meta=static function(int $id):array{
    if(!in_array($id,[201,202,203,204,205,206],true))return [];
    $bool=$id===202;
    return ['parent'=>$id+1000,'module'=>$bool?IAHJalousieCore::DPT1:IAHJalousieCore::DPT5,'type'=>$bool?0:1,'dimension'=>$bool?7:1,
        'ga'=>'2/'.($id-200).'/1','receive'=>true,'write'=>true,'action'=>$id+1000,'customAction'=>0];
};
$read=static fn(int $id):array=>['available'=>true,'value'=>match($id){203=>100,205=>0,701=>3.0,702=>4.0,703=>false,704=>true,default=>45},'updated'=>time()-1];
check(!IAHJalousieCore::mappingIssues($m,$meta),'direct separate KNX metadata');
$bad=$m;$bad['positionSet']=203;check(in_array('feedback_command_same',IAHJalousieCore::mappingIssues($bad,$meta),true),'same feedback and command rejected');
$bad=$m;$bad['positionSet']=0;check(in_array('position_command_unverified',IAHJalousieCore::mappingIssues($bad,$meta),true),'missing command rejected');
$md=static function(int $id)use($meta):array{$v=$meta($id);if($id===201)$v['customAction']=800;return $v;};
check(in_array('position_command_unverified',IAHJalousieCore::mappingIssues($m,$md),true),'custom actions forbidden');
$report=IAHJalousieCore::report([$m],$meta,$read);
check(in_array('jalousie_position_value_mismatch',array_column($report['findings'],'code'),true),'stored position discrepancy visible');
check(in_array('jalousie_tilt_feedback_missing',array_column($report['findings'],'code'),true),'tilt not fake confirmed');
$context=['control'=>true,'ownership'=>true,'windId'=>701,'gustId'=>702,'windMax'=>15.0,'gustMax'=>20.0,'weatherAge'=>180];
check(IAHJalousieCore::safety($m,$context,$read,time())===['activation_missing'],'unreviewed blocked');
$m['reviewed']=$m['legacyRetired']=$m['safetyVerified']=true;
$m['doorPolicy']='contact';$m['door']=703;$m['doorClosed']=false;$m['lockPolicy']='feedback';$m['lock']=704;$m['lockClear']=true;
check(!IAHJalousieCore::safety($m,$context,$read,time()),'safe reviewed context');
$bad=$m;$bad['doorClosed']=true;check(in_array('door_open_or_unknown',IAHJalousieCore::safety($bad,$context,$read,time()),true),'open door blocks');
$bad=$context;$bad['windMax']=2;check(in_array('wind_unsafe_or_unknown',IAHJalousieCore::safety($m,$bad,$read,time()),true),'wind blocks');
$bad=$context;$bad['control']=false;check(IAHJalousieCore::safety($m,$bad,$read,time(),true)===['activation_missing'],'step/stop cannot bypass activation');
$stale=static fn(int $id):array=>['available'=>true,'value'=>4.0,'updated'=>time()-1000];
check(in_array('gust_unsafe_or_unknown',IAHJalousieCore::safety($m,$context,$stale,time()),true),'stale weather blocks');
check(IAHJalousieCore::seal($m,$meta)!==IAHJalousieCore::seal($m,$md),'metadata changes revoke seal');
$bad=$m;$bad['floor']='OG';check(IAHJalousieCore::seal($m,$meta)!==IAHJalousieCore::seal($bad,$meta),'scope change revokes seal');
$duplicate=$m;$duplicate['ref']=$roller['ref'];check(count(IAHJalousieRuntime::duplicates([$m,$duplicate],$meta))===2,'duplicate actuator binding');
$merged=IAHJalousieCore::merge([$m],[$m['ref']=>array_replace($m,['reviewed'=>false]),$roller['ref']=>$roller]);
check(count($merged)===2&&$merged[0]['reviewed']===true,'import preserves existing mapping');
check(IAHJalousieCore::solar($m,['auto'=>true,'mode'=>'unknown'],$read,time())==='hold','no central day no solar proposal');
$now=time();$snapshot=[['instance'=>500,'active'=>true,'report'=>['at'=>$now,'catalogId'=>2,'catalogHash'=>'hash','mode'=>'manual','deviceActions'=>2]]];
check(IAHUnifiedHouseDiagnostics::snapshot($snapshot,2,'hash',$now,90)['state']==='unexpected_actions','passive snapshot normal rule unchanged');
check(IAHUnifiedHouseDiagnostics::snapshot($snapshot,2,'hash',$now,90,true)['state']==='current','controller cached data explicit');
// Two complete swapped shutter feedback bundles and an unresolved chain.
$cat=['room'=>['domains'=>['jalousie'=>[]]]];
foreach(['a'=>[501,601,602,603],'b'=>[502,611,612,613],'c'=>[503,621,622,623]] as $key=>$v){
    $cat['room']['domains']['jalousie'][$key]=['title'=>$key,'wert'=>$v[0],'ai'=>['variables'=>['action'=>$v[0],'position'=>$v[1],'tilt'=>$v[2],'status'=>$v[3]]]];
}
$jr=IAHJalousieCore::catalogRows($cat);$jmeta=[];
foreach([601=>[90,'2/5/2'],611=>[91,'2/5/1'],621=>[92,'2/5/4']] as $id=>$x){
    foreach([$id,$id+1,$id+2] as $v)$jmeta[$v]=['parent'=>$x[0],'addresses'=>[$x[1]],'ga'=>''];
}
foreach($jr as &$row){$n=['a'=>1,'b'=>2,'c'=>3][$row['title']];$row['positionSet']=700+$n;$row['positionFeedback']=710+$n;$jmeta[700+$n]=['ga'=>'2/5/'.$n];$jmeta[710+$n]=['ga'=>'2/4/'.$n];}unset($row);
$getMeta=static fn(int $id):array=>$jmeta[$id]??[];
$plan=IAHJalousieMigration::preview($cat,$jr,$getMeta);
check(count($plan['changes'])===2,'only complete swap proposed; unresolved third device excluded');
check(count($plan['items'])===3&&$plan['deviceActions']===0,'migration read only');
$changed=IAHJalousieMigration::apply($cat,$plan['changes']);
check($changed['room']['domains']['jalousie']['a']['ai']['variables']===['action'=>501,'position'=>611,'tilt'=>612,'status'=>613],'whole feedback bundle swapped without action change');
check($changed['room']['domains']['jalousie']['c']===$cat['room']['domains']['jalousie']['c'],'unresolved row untouched');
$stale=$cat;$stale['room']['domains']['jalousie']['a']['ai']['variables']['position']=999;
try{IAHJalousieMigration::apply($stale,$plan['changes']);check(false,'stale proposal denied');}catch(RuntimeException $e){check(true,'stale proposal denied');}
$cp=array_values($jr)[0];$cp['catalogPosition']=$cp['positionFeedback'];
check(IAHJalousieCore::channelAudit($cp,$getMeta)['state']==='same_variable','same direct variable');
$cp['catalogPosition']=611;check(IAHJalousieCore::channelAudit($cp,$getMeta)['state']==='same_channel','different ID but same channel');
$cp['catalogPosition']=601;check(IAHJalousieCore::channelAudit($cp,$getMeta)['state']==='channel_mismatch','different command channel');
check(!empty(IAHJalousieCore::channelAudit($cp,$getMeta)['stop']['reasons']),'stop reason reported');
$preset=array_replace($m,['openPosition'=>0,'closedPosition'=>100]);
check(IAHJalousieCore::target($preset,'ALL','middle')===['position'=>50,'tilt'=>null],'middle uses confirmed ends');
check(IAHJalousieCore::target($preset,'ALL','vent')===['position'=>20,'tilt'=>null],'vent uses confirmed ends');
$inverted=array_replace($preset,['openPosition'=>100,'closedPosition'=>0]);
check(IAHJalousieCore::target($inverted,'ALL','vent')['position']===80,'inverse direction preserved');
check(IAHJalousieCore::target(array_replace($preset,['ventPosition'=>30]),'ALL','vent')['position']===30,'per device override');
check(IAHJalousieCore::target(array_replace($preset,['ventPosition'=>'bad']),'ALL','vent')===null,'invalid preset not silently substituted');
check(IAHJalousieCore::target(array_replace($preset,['ventPosition'=>null]),'ALL','vent')===null,'null preset not substituted');
check(IAHJalousieCore::target(array_replace($preset,['openPosition'=>100]),'ALL','middle')===null,'equal endpoints denied');
check(IAHJalousieCore::target($preset,'LEGACY_SHADE','middle')===null,'legacy subset not widened');
check(IAHJalousieCore::target($preset,'ALL','stop')===['stop'=>true],'stop unchanged');
$without=$preset;unset($without['middlePosition'],$without['ventPosition']);
check(IAHJalousieCore::seal($without,$meta)===IAHJalousieCore::seal(array_replace($without,['middlePosition'=>-1,'ventPosition'=>-1]),$meta),'default preset keeps approval seal');
check(IAHJalousieCore::seal($without,$meta)!==IAHJalousieCore::seal(array_replace($without,['ventPosition'=>30]),$meta),'override revokes old seal');
require_once __DIR__.'/../libs/BlindPreparation.php';
$probe=static fn(int $id):array=>[
    52763=>['module'=>'Froggit','ident'=>'windspeedmph','profile'=>'~WindSpeed.kmh'],
    31520=>['module'=>'Froggit','ident'=>'windgustmph','profile'=>'mph'],
    28944=>['module'=>'KNX DPT 9','parent'=>'EG Büro Isttemperatur']
][$id]??[];
$inspect=static fn(array $m):array=>[];
$baseRow=['room'=>'buero','legacyAction'=>42,'temperature'=>0,'doorPolicy'=>'unknown','lock'=>0,'safetyVerified'=>false];
$rows=[['ref'=>'a']+$baseRow,['ref'=>'b','reviewed'=>true]+$baseRow,['ref'=>'c','temperature'=>71]+$baseRow,['ref'=>'gone']+$baseRow];
$live=array_fill_keys(['a','b','c'],$baseRow);
$plan=IAHBlindPreparation::plan([],$rows,$live,$probe,$inspect);
check($plan['changes']===['WindID'=>52763],'weather requires matching profile and source');
$rows[0]['temperature']=28944;
check($plan['added']===1&&$plan['rows']===$rows,'only fill unreviewed valid room without changing protections');
$again=IAHBlindPreparation::plan(['WindID'=>17],$rows,$live,$probe,$inspect);
check(!$again['changes']&&!$again['added'],'preserve overrides and repeated preparation');
$office=['room'=>'buero','legacyAction'=>28160,'positionFeedback'=>38429,'positionSet'=>21163,'stop'=>10698];
$hardware=[];
foreach([[38429,27789,'2/4/0'],[21163,35707,'2/5/0'],[10698,14588,'2/2/0']] as [$id,$parent,$ga])
    $hardware[$id]=['parent'=>$parent,'ga'=>$ga,'type'=>$id===10698?0:1,'module'=>$id===10698?IAHJalousieCore::DPT1:IAHJalousieCore::DPT5,'dimension'=>1,'action'=>$parent,'receive'=>true,'write'=>true];
$probe=static function(int $id)use(&$hardware):array{return $hardware[$id]??[];};
check(!in_array('stop_unverified',IAHJalousieCore::mappingIssues($office,$probe),true),'ETS dedicated stop');
$hardware[10698]['ga']='2/2/1';
check(in_array('stop_unverified',IAHJalousieCore::mappingIssues($office,$probe),true),'no generic switch stop');
$garden=[];$draft=[];
foreach([13=>[45231,16],14=>[51640,15],15=>[35759,18],16=>[58722,14]] as $n=>[$action,$old]){
    $hardware[$n]=['ga'=>'2/5/'.$n];$hardware[100+$n]=['ga'=>'2/4/'.$n];
    $garden['g'.$n]=['title'=>'West','room'=>'wintergarten','path'=>[$n],'legacyAction'=>$action,'positionSet'=>$n,'positionFeedback'=>100+$n,
        'catalogPosition'=>200+$old,'catalogTilt'=>300+$old,'catalogStatus'=>400+$old];
    $draft[$n]['ai']['variables']=['position'=>200+$old,'tilt'=>300+$old,'status'=>400+$old];
    foreach($draft[$n]['ai']['variables'] as $id)$hardware[$id]=['parent'=>$old,'addresses'=>["2/1/$old","2/2/$old","2/5/$old","2/7/$old"]];
}
foreach([41121,24280,37722] as $id)$hardware[$id]=['parent'=>56330,'addresses'=>['2/1/13','2/2/13','2/5/13','2/7/13']];
$change=IAHJalousieMigration::preview($draft,$garden,$probe)['changes'];
check(count($change)===4&&$change['g13']['new']['position']===41121,'complete garden replacement');
unset($hardware[37722]);
check(!IAHJalousieMigration::preview($draft,$garden,$probe)['changes'],'missing garden status blocks replacement');
require_once __DIR__.'/../libs/OfficeWind.php';
$windTest=static function(array $last,int $now,float $gust=4,int $age=0):array{
    $input=['available'=>true,'value'=>2,'updated'=>$now-$age];
    return IAHOfficeWind::evaluate($last,$input,['value'=>$gust]+$input,10,15,180,$now);
};
$state=$windTest([],2000);
check($state['alarm'],'startup hold');
for($i=2010;$i<=2600;$i+=10)$state=$windTest($state,$i);
check(!$state['alarm'],'release after continuous calm');
check($windTest($state,2610,15)['alarm'],'gust threshold inclusive');
check($windTest($state,2610,4,181)['alarm'],'stale station');
check($windTest($state,2650)['alarm'],'timer gap');
check($windTest($state,2610,4,-1)['alarm'],'future observation');
$alarmTarget=['ga'=>'2/0/9','module'=>IAHJalousieCore::DPT1,'dimension'=>5,'write'=>true,'type'=>0,'action'=>8,'parent'=>8,'customAction'=>0];
check(IAHOfficeWind::validTarget($alarmTarget)&&!IAHOfficeWind::validTarget(['ga'=>'2/6/0']+$alarmTarget),'wind alarm cannot use lock');
$links=IAHOfficeWind::bindings('2/5/0',static fn($id)=>$id===52839?['ga'=>'2/6/0','module'=>IAHJalousieCore::DPT1,'type'=>0,'dimension'=>3]:['addresses'=>['6/2/16'],'type'=>0],static fn($id)=>[]);
check($links['lockCommand']['id']===52839&&$links['contactCandidates'][0]['id']===24765&&!$links['verified'],'office command and contact are not safety proofs');
echo "Jalousiesteuerung: $count Prüfungen erfolgreich.\n";
