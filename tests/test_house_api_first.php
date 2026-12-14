<?php
declare(strict_types=1);
require __DIR__.'/test_ai_house_query_v345.php';

$cfg=['api_key'=>'mock','api_first'=>true,'prefer_ai'=>true,'timeout_seconds'=>6];
$calls=0;
$tool=static fn(string $name,array $args=[]):array=>['choices'=>[['message'=>['tool_calls'=>[
    ['id'=>'read','function'=>['name'=>$name,'arguments'=>json_encode($args,JSON_THROW_ON_ERROR)]]
]]]]];
$success=static function(array $request)use(&$calls,$tool):array{
    if(++$calls===1){
        ck345($request['tool_choice']==='required','API chooses the appropriate read tool before a local response is selected');
        return $tool('read_house_answer',['readOnly'=>true]);
    }
    $result=json_decode(end($request['messages'])['content'],true,512,JSON_THROW_ON_ERROR);
    ck345($result['handled'] && str_contains($result['answer'],'2 Lichter'),'API receives real approved feedback');
    return ['choices'=>[['message'=>['content'=>'{"answer":"2 Lichter sind eingeschaltet.","title":"Lichter","icon":"light","status":"info"}']]]];
};
$r=iah_rc_voice('wie viel lichter sind eingeschaltet',$cfg,$catalog,$success);
ck345($calls===2 && $r['answer']==='2 Lichter sind eingeschaltet.' && $r['answerSource']==='ai'
    && $r['displayIcon']==='light' && !isset($r['apiFailure']),'API answer wins and includes category visualization');

$calls=0;$GLOBALS['v345Values'][501]=false;
$quota=static function()use(&$calls):never{
    $calls++;$GLOBALS['v345Values'][501]=true;
    throw IAHHouseQueryFailure::fromHttp(429,'{"error":{"code":"insufficient_quota"}}');
};
$r=iah_rc_voice('wie viel lichter sind eingeschaltet',$cfg,$catalog,$quota);
ck345($calls===1 && $r['handled'] && $r['answerSource']==='local_fallback'
    && str_contains($r['answer'],'Guthaben') && str_contains($r['answer'],'lokale Auswertung')
    && str_contains($r['answer'],'2 Lichter') && $r['apiFailure']['errorKind']==='api_quota'
    && $r['displayIcon']==='light' && $r['displayRows'][0]['label']==='API',
    'API is attempted once before fallback reads current feedback and speaks why');

$calls=0;
$afterRead=static function()use(&$calls,$tool):array{
    if(++$calls===1)return $tool('read_house_answer',['readOnly'=>true]);
    throw IAHHouseQueryFailure::fromHttp(429,'{"error":{"code":"slow_down"}}');
};
$r=iah_rc_voice('wie viel lichter sind eingeschaltet',$cfg,$catalog,$afterRead);
ck345($calls===2 && $r['handled'] && str_contains($r['answer'],'zu vieler Anfragen')
    && str_contains($r['answer'],'2 Lichter'),'Failure after a read preserves facts and announces API rate limit');

$calls=0;
$r=iah_rc_voice('Warum mag ich Musik?',$cfg,$catalog,$quota);
ck345(!$r['handled'] && $calls===1 && str_contains($r['failureAnswer'],'Guthaben')
    && str_contains($r['failureAnswer'],'keine lokale Auswertung') && $r['displayRows']!==[],
    'No fabricated offline answer for questions without a local reader');
$r=iah_rc_voice('wie viel lichter sind eingeschaltet',array_replace($cfg,['api_key'=>'']),$catalog);
ck345($r['handled'] && str_contains($r['answer'],'KI-Konfiguration') && str_contains($r['answer'],'2 Lichter'),
    'Missing key is announced while local answer remains available');
ck345($GLOBALS['v345Writes']===[],'API-first house questions and fallbacks never write');
echo "PASS: API first, verified read tool, API success, quota/rate fallback with spoken cause, fresh feedback, visualization and no writes.\n";

$probe=iah_rc_api_diagnostic($cfg,static function(array $request,string $key):array{
    ck345($key==='mock' && $request['model']==='gpt-6-luna' && !isset($request['tools']),
        'API diagnostic uses saved model and key without loading house data');
    return ['choices'=>[['message'=>['content'=>'OK']]],'usage'=>['prompt_tokens'=>10,'completion_tokens'=>1]];
});
ck345($probe['ok'] && $probe['httpStatus']===200 && isset($probe['usage']),
    'Successful API probe provides usage for cost accounting');
$probe=iah_rc_api_diagnostic($cfg,$quota);
ck345(!$probe['ok'] && $probe['apiErrorCode']==='insufficient_quota'
    && !str_contains(json_encode($probe),'mock') && !str_contains(json_encode($probe),'Authorization'),
    'Live diagnostic classifies the actual response while never exposing the key');
echo "PASS: configured API diagnostic, safe error details and accountable probe usage.\n";

$calls=0;
$changedFacts=static function()use(&$calls,$tool):array{
    if(++$calls===1)return $tool('read_house_answer',['readOnly'=>true]);
    return ['choices'=>[['message'=>['content'=>'{"answer":"99 Lichter sind eingeschaltet.","title":"Lichter","icon":"light","status":"info"}']]]];
};
$r=iah_rc_voice('wie viel lichter sind eingeschaltet',$cfg,$catalog,$changedFacts);
ck345($r['handled'] && !str_contains($r['answer'],'99') && str_contains($r['answer'],'2 Lichter')
    && $r['apiFailure']['errorKind']==='api_invalid_answer','Changed model facts cannot replace actual sensor readings');
echo "PASS: API wording that changes verified facts is rejected with a spoken explanation and true local values.\n";

// Exercise the real production path (not a preview) with the same static catalog.
$prodCatalog=tempnam(sys_get_temp_dir(),'iah_api_first_');
$GLOBALS['v345CatalogFile']=$prodCatalog;
file_put_contents($prodCatalog,'<?php return '.var_export($catalog,true).';');
try{
    $calls=0;
    $live=iah_rc_voice('wie viel lichter sind eingeschaltet',$cfg+['catalog_script_id'=>345],null,$success);
    ck345($live['handled'] && $calls===2 && $live['answerSource']==='ai',
        'Production snapshot reads preserve runtime mode and use API first');
}finally{unlink($prodCatalog);}

$round=0;
$planner=static function(array $request)use(&$round,$tool):array{
    $round++;
    if($round===1)return $tool('read_house_answer',['readOnly'=>true]);
    if($round===2){
        $local=json_decode(end($request['messages'])['content'],true);
        ck345(!$local['ok'],'No canned local answer for the arbitrary property query');
        return $tool('query_house',['property'=>'temperature','operation'=>'max','group_by'=>'room','indoor_only'=>true]);
    }
    $facts=json_decode(end($request['messages'])['content'],true);
    ck345($facts['ok'] && $facts['best']['name']==='Schlafzimmer','Generic API tool can still plan unsupported local phrases');
    return ['choices'=>[['message'=>['content'=>'{"answer":"Im Schlafzimmer ist es am wärmsten.","title":"Temperatur","icon":"temperature","status":"info"}']]]];
};
$r=iah_rc_voice('Welcher Raum ist am wärmsten?',$cfg,$catalog,$planner);
ck345($r['handled'] && $round===3 && !isset($r['apiFailure']),
    'API planning stays available for open-ended questions beyond local rules: '.json_encode([$round,$r]));
echo "PASS: production snapshot mode and generic API query planning beyond local wording.\n";

$count=iah_ai_safe_voice_answer(['ok'=>true,'operation'=>'count','property'=>'closure','groupBy'=>'device',
    'matchedReadings'=>19,'matchedDevices'=>26,'withProperty'=>25,
    'filtersUsed'=>['type'=>'blind','condition'=>'eq','value'=>'offen'],
    'closureCoverage'=>['devices'=>26,'open'=>19,'closed'=>6,'unknown'=>1]]);
ck345($count==='19 von 26 Jalousien sind offen. Bei 1 ist der Zustand unbekannt.','Count uses confirmed feedback, denominator and unknown state');
$archive=iah_archive_safe_latest_answer(['ok'=>true,'operation'=>'last_active','partial'=>true,
    'mostRecent'=>['name'=>'Testkontakt','timestamp'=>1700*1000*1000]]);
ck345($archive['dataStatus']==='partial' && str_contains($archive['answer'],'unvollständig'),'Partial archive is never presented as complete');
$report=['handled'=>true,'answerSource'=>'ups','answer'=>'Netzbetrieb. Akku 100 Prozent.',
    'displayRows'=>[['label'=>'Akku','value'=>'100 %']],'dataStatus'=>'read_completed'];
$silent=iah_rc_api_fallback($report,['errorKind'=>'api_timeout','failureAnswer'=>'Die KI-Abfrage hat zu lange gedauert.']);
ck345($silent['answer']===$report['answer'] && $silent['displayRows']===$report['displayRows']
    && $silent['apiFailure']['errorKind']==='api_timeout','Completed reports keep technical diagnostics out of speech and visual facts');
$houseCalls=0;
$houseReport=iah_rc_voice('Wie geht es meinem Haus?',$cfg,$catalog,static function()use(&$houseCalls,$tool):array{
    $houseCalls++;return $tool('read_house_answer',['readOnly'=>true]);
});
ck345($houseCalls===1 && $houseReport['answerSource']==='house_overview' && !empty($houseReport['displayRows'])
    && !str_contains($houseReport['answer'],'API'),'House overview uses typed independent categories in one planning call');
$historyCount=iah_archive_safe_answer(['ok'=>true,'operation'=>'count_active','period'=>'yesterday','partial'=>true,
    'devices'=>[['name'=>'Test A','count'=>3],['name'=>'Test B','countLowerBound'=>2,'incomplete'=>true]]]);
ck345(str_contains($historyCount['answer'],'mindestens 5') && $historyCount['dataStatus']==='partial','Partial history counts never imply complete coverage');
ck345(iah_archive_activity_state(false,['stateMapping'=>['on'=>false,'off'=>true]],'power')===true,'Archive honors inverted boolean mappings');
ck345(IAHHouseQuestionContext::timeFollowUp('Und gestern?','Wie warm ist es im Büro?')==='Wie warm war es im Büro gestern','Time follow-up preserves topic');
$single=iah_ai_safe_voice_answer(['ok'=>true,'operation'=>'list','property'=>'temperature',
    'matchedReadings'=>1,'withProperty'=>1,'rows'=>[['name'=>'Wohnzimmer','value'=>21.3]]]);
ck345(str_contains($single,'21,3 Grad Celsius'),'Single temperature answer includes actual value');
ck345(IAHUps::topic('Wann war der letzte Stromausfall?')==='history','Implicit UPS outage history');
ck345(iah_ai_closure_feedback(['closureConflict'=>'position_status_conflict','properties'=>['status'=>'offen']])===null,
    'Conflicting blind feedback is unknown');
$missing=iah_archive_safe_answer(['ok'=>true,'operation'=>'last_active','queriedVariables'=>0,'partial'=>true]);
ck345($missing['dataStatus']==='no_data','Missing archive does not invent an event');
echo "PASS: verified count wording, typed house overview, partial archive counts and silent complete reports.\n";


// Actual API-first routing: cheap planner, a single tool-free analytical answer,
// no escalation for ordinary questions and a cheap fallback after an analysis failure.
$adaptiveCfg=array_replace($cfg,['model'=>'gpt-6-luna','adaptive_analysis'=>true,'timeout_seconds'=>7]);
$analysisQuestion='Vergleiche die Temperatur in allen Räumen';
$requests=[];
$analysisMock=static function(array $request)use(&$requests,$tool):array{
    $requests[]=$request;
    if(count($requests)===1)return $tool('query_house',['property'=>'temperature','operation'=>'max','group_by'=>'room','indoor_only'=>true]);
    return ['choices'=>[['message'=>['content'=>'{"answer":"Die Temperaturmesswerte unterscheiden sich.","title":"Temperaturvergleich","icon":"temperature","status":"info"}']]]];
};
$r=iah_rc_voice($analysisQuestion,$adaptiveCfg,$catalog,$analysisMock);
ck345($r['handled'] && count($requests)===2 && $requests[0]['reasoning_effort']==='none'
    && $requests[1]['reasoning_effort']==='low' && !isset($requests[1]['tools'])
    && $requests[1]['model']==='gpt-6-luna','adaptive read-only route uses one bounded synthesis');
$requests=[];
$analysisFallback=static function(array $request)use(&$requests,$tool):array{
    $requests[]=$request;
    if(count($requests)===1)return $tool('query_house',['property'=>'temperature','operation'=>'max','group_by'=>'room','indoor_only'=>true]);
    if(count($requests)===2)throw IAHHouseQueryFailure::fromHttp(400,'{"error":{"code":"unsupported_value"}}');
    return ['choices'=>[['message'=>['content'=>'{"answer":"Die Temperaturmesswerte unterscheiden sich.","title":"Temperaturvergleich","icon":"temperature","status":"info"}']]]];
};
$r=iah_rc_voice($analysisQuestion,$adaptiveCfg,$catalog,$analysisFallback);
ck345($r['handled'] && count($requests)===3 && $requests[2]['model']==='gpt-6-luna'
    && $requests[2]['reasoning_effort']==='none','failed analysis falls back to cheap planner without retrying escalation');
ck345($GLOBALS['v345Writes']===[],'adaptive analysis must not write');
echo "PASS: adaptive analysis and cheap fallback through actual API-first pipeline.\n";


// The real read-only production route learns a recipe twice, then sends it
// as an optional planning hint in the same API call. Fresh measured values win.
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/HouseMemory.php';
$GLOBALS['testMemoryStore']=IAHHouseMemory::empty();
function IAH_GetHouseMemoryHint(int $instance,int $id,string $sig,string $key):string {
    $GLOBALS['testMemoryStore']=IAHHouseMemory::reconcile($GLOBALS['testMemoryStore'],$id,$sig,time());
    return json_encode(IAHHouseMemory::hint($GLOBALS['testMemoryStore'],$key)??[]);
}
function IAH_RecordHouseMemoryObservation(int $instance,int $id,string $sig,string $key,string $recipe):void {
    $GLOBALS['testMemoryStore']=IAHHouseMemory::observe($GLOBALS['testMemoryStore'],$key,json_decode($recipe,true),time());
}
$memoryFile=tempnam(sys_get_temp_dir(),'iah_memory_');
$GLOBALS['v345CatalogFile']=$memoryFile;
file_put_contents($memoryFile,'<?php return '.var_export($catalog,true).';');
try{
    $memoryCfg=array_replace($cfg,['model'=>'gpt-6-luna','house_memory'=>true,'catalog_script_id'=>345,'ki_cost_instance_id'=>999]);
    $memoryRequests=[];
    $memoryHttp=static function(array $request)use(&$memoryRequests,$tool):array{
        $memoryRequests[]=$request;
        return $tool('query_house',['property'=>'temperature','operation'=>'list','room'=>'Schlafzimmer']);
    };
    $question='Wie hoch ist die Temperatur im Schlafzimmer?';
    for($i=0;$i<2;$i++){
        $r=iah_rc_voice($question,$memoryCfg,null,$memoryHttp);
        ck345($r['handled'] && $r['answerSource']==='ai_verified_data','learn only verified single value path: '.json_encode($r));
    }
    ck345(count($memoryRequests)===2 && !str_contains($memoryRequests[1]['messages'][0]['content'],'früher mehrfach erfolgreich'),'two observations before use');
    $GLOBALS['v345Values'][103]=26.75;
    $r=iah_rc_voice($question,$memoryCfg,null,$memoryHttp);
    ck345(count($memoryRequests)===3 && str_contains($memoryRequests[2]['messages'][0]['content'],'früher mehrfach erfolgreich'),
        'third request includes hint without another call');
    ck345(str_contains($r['answer'],'26,75')||str_contains($r['answer'],'26,8'),'new measured value replaces old, no stale answer');
    // Changing the physical binding invalidates the signature immediately.
    $oldSignature=$GLOBALS['testMemoryStore']['signature'];
    $updatedCatalog=$catalog;
    $updatedCatalog['rooms']['schlafzimmer']['domains']['sensoren']['temperatur']['fuehler']['ai']['variables']['temperature']=104;
    file_put_contents($memoryFile,'<?php return '.var_export($updatedCatalog,true).';');
    $r=iah_rc_voice($question,$memoryCfg,null,$memoryHttp);
    ck345($GLOBALS['testMemoryStore']['signature']!==$oldSignature
        && !str_contains($memoryRequests[3]['messages'][0]['content'],'früher mehrfach erfolgreich'),'changed device binding invalidates hint before API');
    ck345($GLOBALS['v345Writes']===[],'memory never writes');
}finally{unlink($memoryFile);}
echo "PASS: production memory learns only verified read recipes, revalidates the catalog, and reads fresh values without extra API calls.\n";
