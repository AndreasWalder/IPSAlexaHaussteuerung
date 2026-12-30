<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/UnifiedHouseDiagnostics.php';
function ensure(bool $ok,string $m):void {if(!$ok)throw new RuntimeException($m);}
$report=['at'=>100,'catalogId'=>2,'catalogHash'=>'hash','deviceActions'=>0];
$c=[['instance'=>7,'active'=>true,'report'=>$report]];
ensure(IAHUnifiedHouseDiagnostics::snapshot($c,2,'hash',120,90)['state']==='current','matching snapshot');
ensure(IAHUnifiedHouseDiagnostics::snapshot($c,2,'other',120,90)['state']==='catalog_mismatch','old catalog blocked');
ensure(IAHUnifiedHouseDiagnostics::snapshot($c,2,'hash',200,90)['state']==='stale','old snapshot labeled');
ensure(IAHUnifiedHouseDiagnostics::snapshot(array_merge($c,$c),2,'hash',120,90)['state']==='ambiguous','multiple active blocked');
$f=['kind'=>'review','code'=>'mapping','id'=>2,'ga'=>'1/6/15','note'=>'A'];
$s=IAHUnifiedHouseDiagnostics::observe([],[$f],10,'h');
ensure(IAHUnifiedHouseDiagnostics::changes($s)['newSinceLastExport']===[],'first export baseline');
$s=IAHUnifiedHouseDiagnostics::exported($s);
$g=$f;$g['id']=3;
$s=IAHUnifiedHouseDiagnostics::observe($s,[$f,$g],20,'h');
$s=IAHUnifiedHouseDiagnostics::observe($s,[$f],30,'h');
$d=IAHUnifiedHouseDiagnostics::changes($s);
ensure(count($d['newSinceLastExport'])===1&&!$d['newSinceLastExport'][0]['observedNow'],'transient review retained between exports');
$s=IAHUnifiedHouseDiagnostics::exported($s);
ensure(IAHUnifiedHouseDiagnostics::changes($s)['newSinceLastExport']===[],'export commits baseline');
$conflicts=IAHUnifiedHouseDiagnostics::dptConflicts([
 ['id'=>1,'name'=>'relative','dpt'=>'3.007','receive'=>true,'addresses'=>[['ga'=>'1/6/14','role'=>'primary'],['ga'=>'1/6/15','role'=>'mapping']]],
 ['id'=>2,'name'=>'absolute','dpt'=>'5.001','receive'=>true,'addresses'=>[['ga'=>'1/6/15','role'=>'primary']]]
]);
ensure(count($conflicts)===1&&$conflicts[0]['ga']==='1/6/15'&&$conflicts[0]['role']==='mapping','DPT mapping conflict');
$r=IAHUnifiedHouseDiagnostics::redact(['password'=>'HIDDEN','nested'=>['APIKey'=>'HIDDEN2'],'url'=>'http://example.test/secret','title'=>'Licht']);
ensure(!str_contains(json_encode($r),'HIDDEN')&&!str_contains(json_encode($r),'example.test')&&$r['title']==='Licht','credential and endpoint redaction');
ensure(IAHUnifiedHouseDiagnostics::recentLogs("KNX Warning: failed\nAuthorization: Bearer invisible",2)[1]==='[vertrauliche Meldung ausgeblendet]','log redaction');
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'iah-log-test-'.bin2hex(random_bytes(6));
mkdir($dir);
try {
    file_put_contents($dir.'/older.log',str_repeat("Warning: old log\n",120));
    touch($dir.'/older.log',time()-60);
    file_put_contents($dir.'/latest.log',"TimerPool | Adaptive Heizungsanalyse (AnalysisTimer):\nFatal error: Allowed memory size exhausted in AFDArchive.php\n");
    $logs=IAHUnifiedHouseDiagnostics::systemWarnings($dir);
    ensure(count($logs['messages'])===100,'log excerpt remains bounded');
    ensure(str_contains(implode("\n",$logs['messages']),'Fatal error: Allowed memory size exhausted'),'latest fatal error retained despite old warnings');
    ensure(str_contains(implode("\n",$logs['messages']),'TimerPool | Adaptive Heizungsanalyse'),'timer context retained');
} finally {unlink($dir.'/older.log');unlink($dir.'/latest.log');rmdir($dir);}
function IPS_GetLibraryList(){return ['demo'];}
function IPS_GetLibrary($id){return ['Name'=>'Test','Version'=>'1.0','Build'=>$GLOBALS['demoBuild']];}
$GLOBALS['demoBuild']=91;
$versions=IAHUnifiedHouseDiagnostics::builds([],10);
ensure(IAHUnifiedHouseDiagnostics::builds($versions,15)===$versions,'unchanged build keeps original observation');
$GLOBALS['demoBuild']=92;
$newBuild=IAHUnifiedHouseDiagnostics::builds($versions,20);
ensure($newBuild['demo']['previousBuild']===91&&$newBuild['demo']['firstObservedAt']===20,'new build starts its own window');
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'iah-cases-'.bin2hex(random_bytes(6));
mkdir($dir);
try{
    $now=time();
    $when=static fn(int $ago)=>date('d.m.Y H:i:s',$now-$ago);
    file_put_contents($dir.'/events.log',$when(120)." | 00041 | WARNING | ScriptEngine | Frühere Warnung\n".
        $when(15)." | 00042 | ERROR | TimerPool | WidgetRefresh\nWarning: action0 in C:\\Symcon\\scripts\\42.ips.php\nStack trace:\n#0 Modul\nAuthorization: Bearer invisible\n".
        $when(8)." | 00042 | MESSAGE | TimerPool | harmless\n");
    file_put_contents($dir.'/events.log',$when(15)." | 00042 | ERROR | TimerPool | WidgetRefresh\nWarning: action1\n{\"detail\":\"trace\"}\n",FILE_APPEND);
    $cases=IAHUnifiedHouseDiagnostics::classify(IAHUnifiedHouseDiagnostics::systemWarnings($dir),['lib'=>['firstObservedAt'=>$now-60]],$now-30,$now,'lib');
    $last=$cases['incidents'][1];
    ensure(str_contains($cases['incidents'][2]['message'],'action1')&&str_contains($cases['incidents'][2]['message'],'trace'),'identical headers keep separate details');
    ensure($last['id']===42&&$last['scriptId']===42&&str_contains($last['message'],'#0 Modul')&&!str_contains($last['message'],'harmless'),'full stack with ID and event boundaries');
    ensure(!str_contains(json_encode($cases),'invisible'),'redact continuation');
    ensure($cases['timeline']['sinceHouseBuildIncidentIndexes']===[1,2]&&$cases['incidents'][0]['period']==='earlier'&&$last['period']==='since_export','separate historical incidents and update window');
}finally{unlink($dir.'/events.log');rmdir($dir);}
$lamp=['items'=>[['ref'=>'light','title'=>'Hobbyraum Tür Deckenlicht','kind'=>'light','ids'=>['command'=>31,'status'=>31]]],
    'findings'=>[['kind'=>'review','code'=>'knx_emulated_status','refs'=>['light'],'id'=>31,'ga'=>['1/1/7']]],
    'discovery'=>['ets'=>['names'=>['1/1/7'=>'Keller Hobbyraum Tür Deckenlicht schalten','1/4/7'=>'Keller Hobbyraum Tür Deckenlicht Status']],
        'candidates'=>[['module'=>'KNX DPT 1','ga'=>['1/4/7'],'unmappedVariables'=>[['id'=>32]]]]]];
$review=IAHUnifiedHouseDiagnostics::lightReview($lamp);
ensure($review['checked']===1&&$review['items'][0]['state']==='check_feedback'&&$review['items'][0]['knx'][0]['sources'][0]['variable']===32,'separate KNX feedback candidate');
$lamp['discovery']['candidates'][0]['module']='KNX DPT 2';
ensure(IAHUnifiedHouseDiagnostics::lightReview($lamp)['items'][0]['state']==='check_dpt','DPT 2 is not a switch confirmation');
echo "Unified diagnostic snapshot, review history, DPT conflict and redaction tests passed.\n";

$cleanupFixture=['incidents'=>[
    ['id'=>17521,'source'=>'Blind Controller','message'=>'Objekt #17521 existiert nicht in BlindController'],
    ['id'=>17522,'source'=>'Blind Controller','message'=>'Objekt #17522 existiert nicht in BlindController'],
    ['id'=>17521,'source'=>'TimerPool','message'=>'Objekt #17521 existiert nicht in BlindController']
]];
$cleanupResult=IAHUnifiedHouseDiagnostics::blindCleanupContext($cleanupFixture,['cleanup'=>['state'=>'done','removedControllerIds'=>[17521]]]);
if($cleanupResult['blindCleanupCallbacks']!==1||count($cleanupResult['incidents'])!==3||!isset($cleanupResult['incidents'][0]['migrationContext']))throw new RuntimeException('Cleanup callbacks classification');
