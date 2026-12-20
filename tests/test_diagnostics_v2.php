<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/DiagnosticJournal.php';
function ensure(bool $condition,string $message):void {if(!$condition) throw new RuntimeException($message);}
$now=time();
$catalog=['gang'=>['display'=>'Gang','domains'=>['licht'=>[
    'switches'=>['a'=>['title'=>'Gang Lampe','state'=>1,'toggle'=>2]],
    'dimmers'=>['b'=>['title'=>'Gang Lampe','state'=>3,'value'=>4]]]]],
    'bad'=>['display'=>'Bad','domains'=>['licht'=>['switches'=>['c'=>['title'=>'Gang Lampe','state'=>5,'toggle'=>6]]]]]];
$rows=IAHLightingCatalog::rows($catalog);[$a,$b,$c]=array_keys($rows);
$groups=IAHLightingBindings::groups($rows);
ensure(count($groups)===1&&$groups[0]['ref']===$b&&$groups[0]['target']===$a,'same room switch/dimmer only');
$rows[$b]['rule']['groupRef']=$a;
ensure(IAHLightingCatalog::groupTarget($rows,$b)===$a,'explicit join');
$copy=$rows;$copy[$b]['rule']['groupRef']=$c;
ensure(IAHLightingCatalog::groupTarget($copy,$b)===null,'no cross-room joins');
$read=static fn(int $id)=>['available'=>true,'value'=>false,'updated'=>$id===1?0:$now-20];
$report=IAHHomeDiagnosticsCore::inspect($rows,$read);
ensure(in_array('status_never_updated',array_column($report['findings'],'code'),true),'uninitialized false is not feedback');
ensure(IAHAdaptiveLightingCore::power($rows[$a],$read(1))===null,'initial false is unknown');
$analysis=IAHAdaptiveLightingCore::evaluate($rows,$read,$now,[]);
ensure(in_array('linked',array_column($analysis['items'],'proposal'),true),'linked row does not run separate rule');
$events=[['kind'=>'variable','id'=>2,'time'=>$now-10,'value'=>false,'changed'=>false]];
$known=[['ref'=>$a,'states'=>['status'=>['available'=>true,'value'=>false,'updated'=>$now-30]]]];
ensure(IAHHomeDiagnosticsCore::correlations($rows,$events,$now,$known)===[],'unchanged off already matches');
ensure(count(IAHHomeDiagnosticsCore::correlations($rows,$events,$now,$report['items']))===1,'uninitialized off does not suppress missing feedback');
$events[0]['changed']=true;
ensure(count(IAHHomeDiagnosticsCore::correlations($rows,$events,$now,$known))===1,'changed command not suppressed');
ensure(IAHHomeDiagnosticsCore::triggerRelation(['trigger'=>4,'value'=>true],['trigger'=>4,'value'=>false])==='disjoint','opposite exact trigger');
ensure(IAHHomeDiagnosticsCore::triggerRelation(['trigger'=>4,'value'=>true],['trigger'=>4,'value'=>true])==='overlap','equal exact trigger');
ensure(IAHHomeDiagnosticsCore::triggerRelation(['trigger'=>2,'value'=>true],['trigger'=>4,'value'=>false])==='unknown','different trigger unknown');
$knx=[];
foreach([60,40,20] as $age) $knx[]=['kind'=>'knx','time'=>$now-$age,'ga'=>'1/2/3','pa'=>'1.1.4','apci'=>'GroupValueWrite','payload'=>'00'];
ensure(IAHHomeDiagnosticsCore::recurringTelegrams($knx)[0]['intervalSeconds']===20.0,'periodic telegrams');
$protocols=[['id'=>1,'ga'=>['1/2/3'],'emulated'=>false],['id'=>2,'ga'=>['1/2/4'],'emulated'=>true]];
$feedback=IAHHomeDiagnosticsCore::feedback($report['items'],$protocols,$knx);
ensure($feedback['byRef'][$a]['classification']==='separate_ga_observed','separate observed GA evidence');
ensure($feedback['byRef'][$a]['initialized']===false,'GA observation is not initialized variable');
ensure($feedback['findings'][0]['kind']==='info','command emulation not error');
$inventory=[['instance'=>7,'name'=>'Gang Lampe','module'=>'HUE Light','kind'=>'light','properties'=>[
    'status'=>[['id'=>1]],'color'=>[['id'=>8]],'brightness'=>[['id'=>9]]]],
    ['instance'=>8,'name'=>'Unrelated','module'=>'HUE Light','kind'=>'light','properties'=>['status'=>[['id'=>10]]]],
    ['instance'=>9,'name'=>'Gang Lampe','module'=>'HUE Scene','kind'=>'scene','properties'=>['status'=>[['id'=>11]]]]];
$suggestions=IAHLightingBindings::proposals($rows,$inventory);
ensure(in_array(8,array_column($suggestions,'variableId'),true),'color binding proposed');
ensure(!in_array(10,array_column($suggestions,'variableId'),true)&&!in_array(11,array_column($suggestions,'variableId'),true),'unrelated/scene not proposed');
ensure(IAHLightingBindings::role('Farbe','Color',1)==='color','native color role');
ensure(IAHLightingBindings::role('Preset aktivieren','Preset',1)===null,'preset command not assumed status');
$catalog=IAHLightingCatalog::setRule($catalog,$rows[$a]['path'],['statusFeedbackId'=>12,'colorFeedbackId'=>8]);
$changed=IAHLightingCatalog::rows($catalog);
ensure($changed[$a]['ids']['status']===12&&$changed[$a]['ids']['legacyStatus']===1&&$changed[$a]['ids']['command']===2,'feedback override does not change command');
$dir=sys_get_temp_dir().'/iah-test-'.bin2hex(random_bytes(6));
function IPS_GetKernelDir():string{return $GLOBALS['dir'];}
$j=new IAHDiagnosticJournal(7);
try {
    $j->append(array_merge($knx,$events,[['kind'=>'variable','id'=>42,'time'=>$now-2,'value'=>true]]));
    $state=$j->aggregate([],$now);
    $stats=IAHDiagnosticJournal::statistics($state,$now);
    ensure($stats['totals']['knx']===3&&$stats['totals']['variable']===2,'aggregate first read');
    $state=$j->aggregate($state,$now);
    ensure(IAHDiagnosticJournal::statistics($state,$now)['totals']===$stats['totals'],'cursor prevents repeats');
    $scoped=IAHDiagnosticJournal::statistics($state,$now,['knx:1/2/3'=>true,'variable:2'=>true]);
    ensure($scoped['totals']['knx']===3&&$scoped['totals']['variable']===1,'room stats scoped');
    $room=$j->recent(1,static fn($e)=>($e['id']??0)===2,true);
    ensure(count($room)===1&&$room[0]['id']===2,'filtered before limit');
    ensure(IAHDiagnosticJournal::statistics($state,$now+26*3600)['totals']===[],'old hours excluded');
} finally {
    if(is_dir($dir)) {
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($dir);
    }
}
echo "Diagnostics v2 feedback, triggers, groups, bindings, correlation, periodic traffic and rolling stats passed.\n";
