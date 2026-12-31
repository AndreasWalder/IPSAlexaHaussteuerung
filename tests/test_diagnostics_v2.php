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
function IPS_InstanceExists(int $id):bool{return $id===29042;}
function IPS_GetInstance(int $id):array{return $GLOBALS['healthMocks'][$id]??['ModuleInfo'=>['ModuleID'=>'mock-utils']];}
function IPS_GetInstanceList():array{return array_keys($GLOBALS['healthMocks']??[]);}
function IPS_GetProperty(int $id,string $key):mixed{return $key==='Poller'?5000:true;}
function IPS_GetChildrenIDs(int $id):array{return $id===33?[11]:[];}
function IPS_GetModule(string $id):array{return ['ModuleName'=>'Utils','LibraryID'=>'mock-library'];}
function IPS_GetLibraryList():array{return ['mock-library'];}
function IPS_GetLibrary(string $id):array{return ['Name'=>'Test library'];}
function IPS_GetName(int $id):string{return 'Test instance';}
function IPS_SemaphoreEnter(string $name,int $timeout):bool{return true;}
function IPS_SemaphoreLeave(string $name):void{}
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

// Regression: identical names on different storeys plus a mismatched Hue device.
$floorRows=[
    'eg'=>['kind'=>'light','room'=>'eg_wc','roomLabel'=>'EG WC','title'=>'WC Spiegel','floor'=>'EG','ids'=>['status'=>21,'command'=>22],'rule'=>[],'group'=>'switches'],
    'og'=>['kind'=>'light','room'=>'og_wc','roomLabel'=>'OG WC','title'=>'WC Spiegel','floor'=>'Obergeschoss','ids'=>['status'=>23,'command'=>24],'rule'=>[],'group'=>'switches'],
    'other'=>['kind'=>'light','room'=>'kueche','roomLabel'=>'Küche','title'=>'Küche Anrichte','ids'=>['brightness'=>25,'status'=>26],'rule'=>[],'group'=>'dimmers']
];
$counter=['counter'=>['kind'=>'light','room'=>'kueche','title'=>'Küche Licht Theke dimmen','ids'=>['status'=>45361,'brightness'=>59137]]];
$hue=['instance'=>41087,'kind'=>'group','module'=>'HUE Grouped Light','name'=>'Küche Grouped_light','properties'=>['status'=>[['id'=>45361]],'brightness'=>[['id'=>59137]]]];
ensure(IAHLightingBindings::reviewBindings($counter,[$hue])===['proposals'=>[],'conflicts'=>[]],'confirmed group only');
$hue['instance']++;
ensure(count(IAHLightingBindings::reviewBindings($counter,[$hue])['conflicts'])===1,'changed group still reviewed');
$floorInventory=[
    ['kind'=>'knx_status','module'=>'KNX DPT 1','instance'=>15,'name'=>'EG WC Spiegel Status','properties'=>['status'=>[['id'=>21]]]],
    ['kind'=>'knx_status','module'=>'KNX DPT 1','instance'=>16,'name'=>'OG WC Spiegel Status','properties'=>['status'=>[['id'=>23]]]],
    ['kind'=>'light','module'=>'HUE Light','instance'=>17,'name'=>'Küche Theke vorne Light','properties'=>['brightness'=>[['id'=>25]],'color'=>[['id'=>27]],'status'=>[['id'=>28]]]]
];
$binding=IAHLightingBindings::reviewBindings($floorRows,$floorInventory);
ensure($binding['proposals']===[],'cross-floor and mismatched native device must not be selectable');
ensure(count($binding['conflicts'])===1&&$binding['conflicts'][0]['ref']==='other','mismatched Hue reported separately');
$floorRows['eg']['ids']['status']=29;
$binding=IAHLightingBindings::reviewBindings($floorRows,$floorInventory);
ensure($binding['proposals']===[],'selected distinct status cannot be reverted to a name-only candidate');
$floorRows['eg']['ids']['status']=22;
$binding=IAHLightingBindings::reviewBindings($floorRows,$floorInventory);
ensure(count($binding['proposals'])===1&&$binding['proposals'][0]['ref']==='eg'&&$binding['proposals'][0]['variableId']===21,'same floor correct status remains candidate');

$dir=sys_get_temp_dir().'/iah-test-'.bin2hex(random_bytes(6));
$j=new IAHDiagnosticJournal(8);
try {
    $live=[['kind'=>'variable','id'=>12,'time'=>$now-1,'value'=>true],['kind'=>'knx','time'=>$now-2,'ga'=>'1/2/3','payload'=>'81']];
    $j->append($live);
    $history=[];
    for($i=0;$i<700;$i++) $history[]=['kind'=>'trace','time'=>$now-5*24*3600-$i,'observedAt'=>$now,'traceId'=>$i];
    $j->append($history);
    $samples=$j->recentByKind(['knx'=>20,'variable'=>20,'trace'=>20],null,true);
    ensure(count($samples['knx'])===1&&count($samples['variable'])===1,'historic traces do not displace live sources');
    ensure($j->recent(1,null,true)[0]['kind']==='variable','latest event time not latest append');
    $fresh=$j->recentByKind(['knx'=>20,'variable'=>20,'trace'=>20],static fn($e)=>$e['time']>=$now-3600,true);
    ensure($fresh['trace']===[],'historical trace excluded from live sample');
    $state=$j->aggregate([],$now);
    ensure(!isset(IAHDiagnosticJournal::statistics($state,$now)['totals']['trace']),'historic traces excluded from 24h event time counts');
    $series=IAHHomeDiagnosticsCore::recurringTelegrams(array_merge($knx,[['kind'=>'knx','time'=>$now-600,'ga'=>'1/2/3','pa'=>'1.1.4','apci'=>'GroupValueWrite','payload'=>'00']]));
    ensure($series[0]['count']===3&&$series[0]['intervalSeconds']===20.0,'regular subsequence survives unrelated historic gap');
} finally {
    if(is_dir($dir)) {
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($dir);
    }
}
echo "Build 8 floor isolation, native name conflicts, trace flood isolation, event-time statistics and cyclic run tests passed.\n";

// Build 9: runtime subscription state can differ from persisted intended IDs after a module update.
$plan=IAHHomeDiagnosticsCore::subscriptionPlan([11,12],[11=>[10603],13=>[10603],14=>[10505]],10603);
ensure($plan['add']===[12]&&$plan['remove']===[13]&&$plan['active']===[11,13],'reconcile actual message registrations only');
$metadata=[['ref'=>$a,'ids'=>['status'=>1,'command'=>2],'states'=>[
    'status'=>['available'=>true,'value'=>false,'updated'=>$now-10],
    'command'=>['available'=>true,'value'=>false,'updated'=>$now-5]]]];
$stale=[['kind'=>'variable','time'=>$now-600,'id'=>2,'value'=>false,'changed'=>false]];
$health=IAHHomeDiagnosticsCore::variableCoverage($metadata,$stale,$now,20,['missing'=>0],[]);
ensure($health['state']==='metadata_ahead_of_observations'&&$health['metadataAheadCount']===2,'known live metadata newer than stalled journal');
$health=IAHHomeDiagnosticsCore::variableCoverage($metadata,$stale,$now,20,['missing'=>1],[]);
ensure($health['state']==='registrations_missing','missing runtime message registration detected');
$health=IAHHomeDiagnosticsCore::variableCoverage($metadata,$stale,$now,20,['missing'=>0],['lastReceivedAt'=>$now-1,'lastWrittenAt'=>$now-600,'errors'=>1]);
ensure($health['state']==='callback_without_journal','arriving callback but no journal entry distinguished');
$health=IAHHomeDiagnosticsCore::variableCoverage($metadata,[['kind'=>'variable','time'=>$now-10]],$now,20,['missing'=>0]);
ensure($health['state']==='recent_observation','new variable observation healthy');
ensure(IAHHomeDiagnosticsCore::correlations($rows,$stale,$now,$metadata)===[],'outdated command sample with newer metadata not reported as missing feedback');
$latest=[['kind'=>'variable','time'=>$now-15,'id'=>2,'value'=>false,'changed'=>false]];
$metadata[0]['states']['command']['updated']=$now-15;
ensure(IAHHomeDiagnosticsCore::correlations($rows,$latest,$now,$metadata)===[],'later matching initialized metadata does not produce false missing-feedback finding');
echo "Build 9 subscription reconciliation, collection coverage, stale command and later matching metadata checks passed.\n";

// Exercise the actual module subscriber and callback with an SDK contract stub.
if(!defined('VM_UPDATE')) define('VM_UPDATE',10603);
function IPS_VariableExists(int $id):bool{return in_array($id,[11,12],true);}
function IPS_GetVariable(int $id):array{return ['VariableUpdated'=>time(),'VariableChanged'=>time()];}
function GetValue(int $id):bool{return true;}
class IPSModule {
    public int $InstanceID=9;
    public array $messages=[],$attributes=['Subscribed'=>'[11,12]'],$buffers=[];
    public int $registered=0;
    public function GetMessageList():array|false{return !empty($this->properties["noInterface"])?false:$this->messages;}
    public function RegisterMessage(int $id,int $message):void{$this->messages[$id][]=$message;$this->registered++;}
    public function UnregisterMessage(int $id,int $message):void{$this->messages[$id]=array_values(array_diff($this->messages[$id]??[],[$message]));}
    public function ReadAttributeString(string $name):string{return $this->attributes[$name]??'';}
    public function WriteAttributeString(string $name,string $value):void{$this->attributes[$name]=$value;}
    public array $properties=[],$values=[];
    public function ReadPropertyBoolean(string $name):bool{return (bool)($this->properties[$name]??true);}
    public function ReadPropertyString(string $name):string{return (string)($this->properties[$name]??'');}
    public function ReadPropertyInteger(string $name):int{return (int)($this->properties[$name]??20);}
    public function GetValue(string $name):mixed{return $this->values[$name]??'';}
    public function SetValue(string $name,mixed $value):void{$this->values[$name]=$value;}
    public function SetBuffer(string $name,string $value):void{$this->buffers[$name]=$value;}
    public function GetBuffer(string $name):string{return $this->buffers[$name]??'';}
    public function SendDebug(string $message,string $data,int $format):void{}
}
require_once __DIR__.'/../IPSHomeDiagnostics/module.php';
$dir=sys_get_temp_dir().'/iah-test-'.bin2hex(random_bytes(6));
try {
    $module=new IPSHomeDiagnostics();
    $method=new ReflectionMethod(IPSHomeDiagnostics::class,'subscribe');
    $module->properties['noInterface']=true;
    ensure(!$method->invoke($module,[11,12])['available']&&$module->registered===0,'missing interface does not reset subscriptions');
    $module->properties['noInterface']=false;
    $status=$method->invoke($module,[11,12]);
    ensure($status['active']===2&&$status['repaired']===2,'stored sender filter does not mask missing kernel registrations');
    $method->invoke($module,[11,12]);
    ensure($module->registered===2,'existing VM_UPDATE registration not duplicated');
    $module->MessageSink(1,11,VM_UPDATE,[false,true]);
    $journal=new IAHDiagnosticJournal(9);
    $last=$journal->recent(1,null,true);
    ensure(count($last)===1&&$last[0]['id']===11&&$last[0]['value']===false&&$last[0]['changed']===true,'actual callback records payload');
    ensure((int)$module->GetBuffer('VmReceived')===1&&(int)$module->GetBuffer('VmLastWritten')>0,'callback health counters');
    $status=$method->invoke($module,[]);
    ensure($status['active']===0&&$module->messages[11]===[]&&$module->messages[12]===[],'deactivation unregisters actual subscriptions');
} finally {
    if(is_dir($dir)) {
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($dir);
    }
}
echo "Build 9 actual module subscription and callback contract test passed.\n";

// Build 10: matching callbacks can arrive slightly out of order in one bus cycle.
$events=[['kind'=>'variable','time'=>$now-10.008,'id'=>1,'value'=>false,'changed'=>true],
    ['kind'=>'variable','time'=>$now-10,'id'=>2,'value'=>false,'changed'=>true]];
$near=[['ref'=>$a,'states'=>['status'=>['available'=>true,'value'=>false,'updated'=>$now-11],
    'command'=>['available'=>true,'value'=>false,'updated'=>$now-10]]]];
ensure(IAHHomeDiagnosticsCore::correlations($rows,$events,$now,$near)===[],'matching previous callback within 8 ms is compatible');
$events[0]['time']=$now-11;
ensure(count(IAHHomeDiagnosticsCore::correlations($rows,$events,$now,$near))===1,'much earlier matching status is not acknowledgment of changed command');
$events[0]['time']=$now-10.008;$events[0]['value']=true;
ensure(count(IAHHomeDiagnosticsCore::correlations($rows,$events,$now,$near))===1,'opposite prior status not compatible');
// Separate raw reader, filtered result and journal sample freshness.
$knxProtocols=[['id'=>1,'module'=>'KNX DPT 1']];
$meta=[['ids'=>['status'=>1],'states'=>['status'=>['available'=>true,'updated'=>$now-5,'value'=>false]]]];
$oldKnx=[['kind'=>'knx','time'=>$now-800,'ga'=>'1/2/3']];
$data=['coverage'=>'filtered','loggerActive'=>true,'observation'=>['fileMtime'=>$now-800,'lastRawAt'=>$now-800,'lastAcceptedAt'=>$now-800,'pendingBytes'=>0]];
$health=IAHHomeDiagnosticsCore::knxCoverage($meta,$knxProtocols,$oldKnx,$data,$now,20);
ensure($health['state']==='logger_file_not_recent'&&$health['metadataAhead'],'stale logger file versus current KNX metadata');
$data['observation']['fileMtime']=$now;$data['observation']['lastRawAt']=$now;$data['observation']['lastAcceptedAt']=$now;
ensure(IAHHomeDiagnosticsCore::knxCoverage($meta,$knxProtocols,$oldKnx,$data,$now,20)['state']==='journal_sample_lagging','sample stale despite accepted current row');
$dir=sys_get_temp_dir().'/iah-test-'.bin2hex(random_bytes(6));mkdir($dir);
try {
    $file=$dir.'/20261220-120000_KNXTrafficLog.jsonl';
    $raw=IAHLightingCatalog::json(['ga'=>'1/2/3','unix'=>$now,'payload'=>'81']);
    file_put_contents($file,$raw."\n".str_repeat('X',9000)."\n".substr($raw,0,-1));
    $result=IAHDiagnosticJournal::readKnx($dir,[],['1/2/3']);
    ensure(count($result['rows'])===1&&$result['gap']&&$result['observation']['invalidRows']===1,'oversized line detected and bypassed');
    ensure($result['observation']['incompleteTail']&&$result['observation']['pendingBytes']>0,'partial line left for retry');
    file_put_contents($file,"}\n",FILE_APPEND);
    $next=IAHDiagnosticJournal::readKnx($dir,$result['cursor'],['1/2/3']);
    ensure(count($next['rows'])===1&&!$next['observation']['incompleteTail']&&$next['observation']['pendingBytes']===0,'partial row recovered without resetting cursor');
    ensure($next['observation']['lastAcceptedAt']===$now*1.0,'source event time preserved');
} finally {if(is_file($file)) unlink($file);rmdir($dir);}
echo "Build 10 callback-order tolerance, KNX source freshness, oversized and partial row checks passed.\n";

// Build 11: inspect why valid JSON logger rows do not pass the scoped filter.
ensure(IAHHomeDiagnosticsCore::canonicalGA(' 01/4/042 ')=== '1/4/42','canonicalize unambiguous three-level address');
ensure(IAHHomeDiagnosticsCore::canonicalGA('1/42')===null&&IAHHomeDiagnosticsCore::canonicalGA('32/4/42')===null,'do not guess alternate or invalid address format');
$dir=sys_get_temp_dir().'/iah-test-'.bin2hex(random_bytes(6));mkdir($dir);
try {
    $file=$dir.'/20261220-120000_KNXTrafficLog.jsonl';
    $raw=[
        ['ga'=>' 01/4/042 ','unix'=>$now,'payload'=>'81'],
        ['ga'=>'2/0/1','unix'=>$now,'payload'=>'secret'],
        ['ga'=>42,'unix'=>$now],['ga'=>'1/42','unix'=>$now],['unix'=>$now],
        ['ga'=>'1/4/42','unix'=>'invalid']
    ];
    file_put_contents($file,implode("\n",array_map([IAHLightingCatalog::class,'json'],$raw))."\n");
    $result=IAHDiagnosticJournal::readKnx($dir,[],['1/4/42']);
    $filter=$result['observation']['lastFilterRead'];
    ensure(count($result['rows'])===1&&$result['rows'][0]['ga']==='1/4/42','normalization preserves scoped event');
    ensure($filter['normalizedAddresses']===1&&$filter['rawRowsRead']===6&&$filter['acceptedRows']===1,'source counters');
    foreach(['ga_outside_scope','ga_not_string','ga_invalid_format','ga_missing','timestamp_missing_or_invalid'] as $reason)
        ensure($filter['rejectedReasons'][$reason]===1,'rejection statistic: '.$reason);
    ensure($filter['outsideScopeTop']===['2/0/1'=>1]&&!str_contains(IAHLightingCatalog::json($filter),'secret'),'filtered addresses only, no unrelated values exported');
    $empty=IAHDiagnosticJournal::readKnx($dir,$result['cursor'],['1/4/42']);
    ensure($empty['observation']['lastFilterRead']===$filter,'retain last meaningful filter result on idle tick');
} finally {if(is_file($file)) unlink($file);rmdir($dir);}
echo "Build 11 protected separate feedback and KNX filter rejection classification passed.\n";

// Build 12: real TrafficLogger system records after its configured line cap.
$dir=sys_get_temp_dir().'/iah-test-'.bin2hex(random_bytes(6));mkdir($dir);
try {
    $file=$dir.'/20261220-120000_KNXTrafficLog.jsonl';
    $stop=['type'=>'system','event'=>'max_lines_reached','lines'=>100*1000,'unix'=>$now];
    $unknown=['type'=>'system','event'=>'private arbitrary message','unix'=>$now];
    file_put_contents($file,IAHLightingCatalog::json($stop)."\n".IAHLightingCatalog::json($unknown)."\n");
    $result=IAHDiagnosticJournal::readKnx($dir,[],['1/4/42']);
    $filter=$result['observation']['lastFilterRead'];
    ensure($result['gap']&&$result['rows']===[]&&$filter['systemRows']===2&&$filter['rejectedReasons']===[],'system rows are not bus events or missing GAs');
    ensure($filter['systemEventCounts']===['max_lines_reached'=>1,'other_system'=>1]&&!str_contains(IAHLightingCatalog::json($filter),'private arbitrary'),'bounded system event types only');
    ensure($result['observation']['activeLineLimit']['lines']===100*1000,'source reported max lines');
    $health=IAHHomeDiagnosticsCore::knxCoverage($meta,$knxProtocols,$oldKnx,$result+['loggerActive'=>true],$now,20);
    ensure($health['state']==='logger_max_lines_reached','detected explicit logger stop even with fresh file updates');
    $empty=IAHDiagnosticJournal::readKnx($dir,$result['cursor'],['1/4/42']);
    ensure($empty['observation']['activeLineLimit']===$result['observation']['activeLineLimit'],'retain confirmed stopped state while idle');
    file_put_contents($file,IAHLightingCatalog::json(['ga'=>'2/0/1','unix'=>$now+1])."\n",FILE_APPEND);
    $resumed=IAHDiagnosticJournal::readKnx($dir,$empty['cursor'],['1/4/42']);
    ensure($resumed['rows']===[]&&$resumed['observation']['activeLineLimit']===null&&$resumed['observation']['lastTelegramAt']===($now+1)*1.0,'valid out-of-scope telegram confirms logger resumed');
    file_put_contents($file,IAHLightingCatalog::json($stop)."\n",FILE_APPEND);
    $stopped=IAHDiagnosticJournal::readKnx($dir,$resumed['cursor'],['1/4/42']);
    $new=$dir.'/20261220-130000_KNXTrafficLog.jsonl';file_put_contents($new,'');
    $rotated=IAHDiagnosticJournal::readKnx($dir,$stopped['cursor'],['1/4/42']);
    ensure($rotated['observation']['activeLineLimit']===null&&$rotated['observation']['lastFilterRead']===[],'rotation clears old file stop evidence');
} finally {foreach(glob($dir.'/*')?:[] as $f) unlink($f);rmdir($dir);}
echo "Build 12 Traffic Logger system entries, max-line stop and recovery passed.\n";

// Build 14: enrich only status proposals; no bus reads and no implied confirmation.
$candidates=[
    ['role'=>'status','variableId'=>21,'instance'=>9,'ref'=>'a'],
    ['role'=>'brightness','variableId'=>22,'instance'=>9,'ref'=>'a'],
    ['role'=>'status','variableId'=>23,'instance'=>8,'ref'=>'b']
];
$protocols=[['id'=>21,'instance'=>9,'ga'=>['1/4/33']],['id'=>23,'instance'=>99,'ga'=>['1/4/34']]];
$events=[
    ['kind'=>'knx','time'=>100,'ga'=>'1/4/33','apci'=>'write','pa'=>'1.1.56','payload'=>'81'],
    ['kind'=>'knx','time'=>105,'ga'=>'1/4/33','apci'=>'read','pa'=>'1.1.251','payload'=>'00'],
    ['kind'=>'knx','time'=>109,'ga'=>'1/4/34','apci'=>'response','pa'=>'1.1.1','payload'=>'81']
];
$evidence=IAHHomeDiagnosticsCore::bindingEvidence($candidates,$protocols,$events,['1/4/33','1/4/34'],static fn($id,$parent)=>$id===21?['available'=>true,'value'=>true,'updated'=>100]:['available'=>false]);
ensure($evidence[0]['observation']['initialized']===true&&$evidence[0]['observation']['lastValueTelegram']['time']===100,'read is not feedback and latest write is retained');
ensure($evidence[0]['observation']['filteredGA']===['1/4/33']&&$evidence[0]['observation']['state']['value']===true,'candidate state and actual GA evidence');
ensure(!isset($evidence[1]['observation'])&&$evidence[2]['observation']['ga']===[]&&$evidence[2]['observation']['initialized']===false,'no nonstatus read or mismatched instance GA association');
$excluded=IAHHomeDiagnosticsCore::bindingEvidence($candidates,$protocols,$events,[],static fn()=>['available'=>true,'value'=>false,'updated'=>0]);
ensure($excluded[0]['observation']['lastValueTelegram']===null&&!$excluded[0]['observation']['initialized'],'no out-of-scope evidence or initialized default');
echo "Build 14 passive status proposal evidence passed.\n";

// Build 17: saved room selection and additional name-associated KNX evidence.
$items=[
    ['room'=>'bad','roomLabel'=>'Bad','title'=>'Bad Deckenlicht','ref'=>'bath','ids'=>['status'=>11,'command'=>12]],
    ['room'=>'office','roomLabel'=>'Büro','title'=>'Büro Licht','ref'=>'off','ids'=>['status'=>13]],
    ['room'=>'guest','roomLabel'=>'Bad Gäste','title'=>'Bad Gäste Licht','ref'=>'guest','ids'=>['status'=>14]]
];
$protocols=[['id'=>11,'ga'=>['1/4/43']],['id'=>13,'ga'=>['1/4/44']]];
$inventory=[
    'addresses'=>['1/6/20','1/6/21','1/6/22','1/6/23','1/4/44','1/7/8'],
    'ets'=>['addresses'=>['1/6/20','1/6/21','1/6/22','1/6/23','1/4/44'],
        'names'=>['1/6/20'=>'Bad Deckenlicht schalten alle','1/6/21'=>'EG Büro Licht','1/6/22'=>'Bad Gäste Licht','1/6/23'=>'Badezimmer Licht','1/4/44'=>'Bad Licht','1/6/99'=>'Bad außer Scope']],
    'candidates'=>[['name'=>'OG Bad Deckenlicht BWM sperren','ga'=>['1/7/8']],['name'=>'OG Büro Licht','ga'=>['1/6/21']]]
];
$extra=IAHHomeDiagnosticsCore::roomKnxCandidates('bad',$items,$inventory,$protocols);
ensure(array_column($extra,'ga')===['1/6/20','1/7/8'],'room prefix, floor, scope, mapped room exclusion and longest room match');
$ambiguous=$items;$ambiguous[]=['room'=>'bad2','roomLabel'=>'EG Bad','ids'=>[]];
ensure(IAHHomeDiagnosticsCore::roomKnxCandidates('bad',$ambiguous,$inventory,$protocols)===[],'ambiguous room name is not used to infer GAs');
$conflict=$inventory;$conflict['candidates'][]=['name'=>'Büro Licht','ga'=>['1/6/20']];
ensure(array_column(IAHHomeDiagnosticsCore::roomKnxCandidates('bad',$items,$conflict,$protocols),'ga')===['1/7/8'],'conflicting named owners excluded');

$dir=sys_get_temp_dir().'/iah-test-'.bin2hex(random_bytes(6));
try {
    $module=new IPSHomeDiagnostics();
    ensure(str_contains($module->ExportSelectedRoom(),'Raum auswählen'),'missing selection handled without calling typed export');
    $module->properties['ReportRoom']='bad';
    $module->properties['Active']=false;
    ensure(str_contains($module->ExportSelectedRoom(),'deaktiviert'),'disabled diagnosis is not reported as export success');
    $module->properties['Active']=true;
    ensure(str_contains($module->ExportSelectedRoom(),'Diagnose aktualisieren'),'stale report handled');
    $now=time();
    $report=['items'=>$items,'protocols'=>['instances'=>$protocols],'discovery'=>$inventory,'catalogId'=>1,'catalogHash'=>'fixture','at'=>$now];
    $module->values['Report']=IAHLightingCatalog::json($report);
    $journal=new IAHDiagnosticJournal($module->InstanceID);
    $journal->append([
        ['kind'=>'knx','time'=>$now-5,'ga'=>'1/4/43','payload'=>'80'],
        ['kind'=>'knx','time'=>$now-4,'ga'=>'1/7/8','payload'=>'80'],
        ['kind'=>'knx','time'=>$now-3,'ga'=>'1/6/20','payload'=>'80'],
        ['kind'=>'knx','time'=>$now-2,'ga'=>'1/6/21','payload'=>'80'],
        ['kind'=>'variable','time'=>$now-1,'id'=>11,'value'=>false]
    ]);
    ensure($module->ExportSelectedRoom()==='Raumdiagnose JSON Export aktualisiert.','saved selection exports room');
    $export=json_decode($module->values['RoomReport'],true,512,JSON_THROW_ON_ERROR);
    ensure($export['room']==='bad'&&$export['deviceActions']===0&&count($export['items'])===1,'selected catalog room exported passively');
    ensure(array_column($export['supplementaryKnxAddresses'],'ga')===['1/6/20','1/7/8'],'supplementary addresses disclosed separately');
    $knx=array_values(array_filter($export['events'],static fn($e)=>$e['kind']==='knx'));
    ensure(array_column($knx,'ga')===['1/4/43','1/7/8','1/6/20'],'export includes additional already retained control events, excludes unrelated GAs');
    $form=json_decode($module->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR);
    $buttons=array_column($form['actions'],'onClick','caption');
    ensure($buttons['JSON für ausgewählten Raum erzeugen']==='echo IHD_ExportSelectedRoom($id);','form action has no undefined property variable');
    $snap=['state'=>'current','report'=>['items'=>[['ref'=>'a','ids'=>['legacyAction'=>123]]],'variables'=>[123],'counts'=>[],'findings'=>[],'houseTransfer'=>'manual','deviceActions'=>3]];
    $expected=['a'=>['legacyAction'=>123]];
    ensure(IAHUnifiedHouseDiagnostics::blindInventory($snap,$expected)['deviceActions']===0,'passive controller inventory');
    $snap['state']='stale';
    ensure(IAHUnifiedHouseDiagnostics::blindInventory($snap,$expected)===null,'no stale controller inventory');
    $q=IAHUnifiedHouseDiagnostics::queueWarning('29.12.2026 21:12:24 | WARNING | Instanz #29042 (Utils) verarbeitet ihre Nachrichten nicht: 10000 Nachrichten warten in ihrer Warteschlange.');
    ensure($q['instance']===29042&&$q['queuedAtWarning']===10000,'queue log evidence');
    $sample='29.12.2026 21:12:24 | WARNING | Instanz #29042 (Utils) verarbeitet ihre Nachrichten nicht: 10000 Nachrichten warten in ihrer Warteschlange.';
    mkdir($dir.'/overlap',0700,true);
    foreach(['a.log','b.txt'] as $name)file_put_contents($dir.'/overlap/'.$name,$sample."\n".str_replace('21:12:24','21:39:30',$sample)."\n");
    $logs=IAHUnifiedHouseDiagnostics::systemWarnings($dir.'/overlap');
    ensure(count($logs['messages'])===2&&count($logs['queueWarnings'])===2&&isset($logs['queueWarnings'][0]['origin']),'distinct queue times and origin');
    $origin=$logs['queueWarnings'][0]['origin'];
    ensure($origin['resolved']&&$origin['moduleName']==='Utils'&&$origin['libraryName']==='Test library','resolve module and library from metadata');
    ensure(IAHHouseHealth::freshness(800,5000,1000)['state']==='stale','old cached Modbus reading');
    ensure(IAHHouseHealth::freshness(999,0,1000)['state']==='not_polled','manual address');
    ensure(IAHHouseHealth::classification(104,true)==='expected_off'&&IAHHouseHealth::classification(218,true)==='error','expected off never masks fault');
    $overview=IAHHouseHealth::overview('<style>hidden</style><tr><td>Fehler</td><td>1</td></tr><span>Modul 123 fehlt</span><br>token=private');
    ensure(in_array('Modul 123 fehlt',$overview,true)&&!str_contains(implode(' ',$overview),'private'),'integrity plain text details');
    file_put_contents($dir.'/overlap/c.log',"29.12.2026 21:12:06 | 00000 | MESSAGE | DataServer | Registriere Funktion... Patami_IsErrorHandlerEnabled\n29.12.2026 21:12:24 | 29042 | WARNING | InstanceManager | 10000 Nachrichten in Warteschlange\n29.12.2026 21:12:25 | 16021 | ERROR | TimerPool | RefreshSelectedProgram1\nWarning: Request cannot be performed in the current operation state\n");
    $events=IAHUnifiedHouseDiagnostics::systemWarnings($dir.'/overlap')['incidents'];
    ensure($events[0]['registrationSecondsAgo']===18&&$events[0]['origin']['moduleName']==='Utils'&&$events[1]['stateRejected'],'registration correlation and multiline errors');
    $healthMocks=[];
    foreach([[31,'{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}',0,202],[32,'{A5F663AB-C400-4FE5-B207-4D67CC030564}',31,102],
        [33,'{CB197E50-273D-4535-8C91-BB35273E3CA5}',32,102],[34,'{538F6461-5410-4F4C-91D3-B39122152D56}',0,104]] as [$instance,$guid,$parent,$status])
        $healthMocks[$instance]=['InstanceStatus'=>$status,'ConnectionID'=>$parent,'ModuleInfo'=>['ModuleID'=>$guid,'ModuleName'=>'Mock']];
    $scan=IAHHouseHealth::scan(['houseTransfer'=>'manual','legacyControllers'=>['items'=>[['instance'=>34,'matches'=>true,'enabled'=>false]]]],time()+300);
    ensure($scan['counts']['expected_off']===1&&$scan['counts']['error']===1&&!$scan['unreadable'],'controller expected off, socket error');
    ensure($scan['modbus'][32]['io']['id']===31&&$scan['modbus'][32]['connectionState']==='check_connection'
        &&$scan['modbus'][32]['addresses'][33]['values'][11]['state']==='stale','route stale meters to exact socket');
    unset($healthMocks);
    $detached=new class extends IPSHomeDiagnostics {
        public function ReadPropertyInteger(string $name):int{
            if($name==='Interval')throw new RuntimeException('InstanceInterface is not available');
            return parent::ReadPropertyInteger($name);
        }
    };
    $detached->values['Report']='last valid';
    $detached->Tick();
    ensure($detached->values===['Report'=>'last valid']&&$detached->attributes['Subscribed']==='[11,12]','reload preserves diagnostics');
    $other=new class extends IPSHomeDiagnostics {
        public function ReadPropertyBoolean(string $name):bool{throw new RuntimeException('different error');}
    };
    try{$other->Tick();ensure(false,'unexpected error swallowed');}
    catch(RuntimeException $e){ensure($e->getMessage()==='different error','unrelated exceptions propagate');}
    $module->properties['ReportRoom']='unknown';
    ensure(str_contains($module->ExportSelectedRoom(),'nicht im aktuellen Diagnosebericht'),'invalid room handled');
} finally {
    if(is_dir($dir)) {
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($dir);
    }
}
echo "Build 17 saved room export and scoped supplemental KNX evidence passed.\n";

require_once __DIR__.'/../libs/BlindTelegramWindow.php';
$rows=[];
foreach([[90,'2/1/16'],[99,'2/1/16'],[104,'2/4/16'],[105,'2/4/43'],[107,'2/7/16'],[110,'2/1/17'],[111,'1/1/3'],[135,'2/5/16']] as [$at,$ga])
    $rows[]=['ga'=>$ga,'time'=>$at,'pa'=>'1.1.8','payload'=>'80'];
$cache=IJSBlindTelegramWindow::collect([],$rows,150,false);
$commands=[['channel'=>16,'title'=>'Test','at'=>100,'result'=>'command_sent','batch'=>'x','drive'=>'knx_up'],
    ['batch'=>'x','title'=>'Test','at'=>105,'positionSent'=>100,'result'=>'feedback_target_observed']];
$evidence=IJSBlindTelegramWindow::evidence($cache,$commands,150);
ensure(array_column($evidence['events'],'time')===[99,104,105,107],'capture up, position, tilt feedback and follow-up only on matching channel and window');
ensure(IJSBlindTelegramWindow::collect($cache,[],4000,true)['rows']===[],'expire old bus evidence');
echo "Build 95 blind telegram windows passed.\n";
