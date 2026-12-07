<?php
declare(strict_types=1);

require __DIR__.'/test_ai_house_query_v345.php';

$calls=0;
$noApi=static function()use(&$calls):never{$calls++;throw new RuntimeException('Unexpected API request');};
foreach (['wie viel lichter sind eingeschaltet','Wie viele Lichter sind eingeschaltet?',
    'Wieviel Lampen sind an?','Wieviele Leuchten sind ein?'] as $question) {
    $r=iah_rc_voice($question,['api_key'=>'mock','prefer_ai'=>false],$catalog,$noApi);
    ck345($r['handled'] && str_contains($r['answer'],'2 Lichter sind eingeschaltet') && $calls===0,
        'Logged light-count wording uses measured switch/dimmer states without API: '.$question);
}
$off=iah_rc_voice('wie viel lichter sind ausgeschaltet',['api_key'=>'mock','prefer_ai'=>false],$catalog,$noApi);
ck345($off['handled'] && str_contains($off['answer'],'Ein Licht ist ausgeschaltet') && $calls===0,'Off counts retain polarity');
$scoped=iah_rc_voice('wie viel lichter sind im Schlafzimmer eingeschaltet',
    ['api_key'=>'mock','prefer_ai'=>false],$catalog,$noApi);
ck345($scoped['handled'] && str_contains($scoped['answer'],'Keines der Lichter') && $calls===0,'Room-scoped count does not leak other room states');

$quotaCodes=['insufficient_quota','credit_balance_exhausted','organization_usage_limit_exceeded',
    'organization_spend_limit_exceeded','project_spend_limit_exceeded','api_key_spend_limit_exceeded'];
$cases=[];
foreach($quotaCodes as $code)$cases[]=[429,['code'=>$code,'type'=>'insufficient_quota'],'api_quota','Guthaben'];
$cases=array_merge($cases,[
    [429,['code'=>'slow_down','type'=>'rate_limit_error'],'api_rate_limit','zu vieler Anfragen'],
    [429,['code'=>'rate_limit_exceeded'],'api_rate_limit','zu vieler Anfragen'],
    [429,[],'api_rate_or_quota','API-Limit'],
    [401,['code'=>'invalid_api_key'],'api_auth','API-Schlüssel'],
    [404,['code'=>'model_not_found'],'api_model','Modell'],
    [503,['code'=>'server_is_overloaded'],'api_unavailable','nicht verfügbar'],
]);
$secret='private-secret-never-log';
foreach($cases as [$status,$error,$kind,$word]){
    $error['message']='Server message containing '.$secret;
    $calls=0;
    $provider=static function()use(&$calls,$status,$error):never{
        $calls++;throw IAHHouseQueryFailure::fromHttp($status,json_encode(['error'=>$error],JSON_THROW_ON_ERROR));
    };
    $r=iah_rc_voice('Welcher Raum ist am wärmsten?',
        ['api_key'=>'mock','timeout_seconds'=>6],$catalog,$provider);
    ck345(!$r['handled'] && $r['errorKind']===$kind && $r['httpStatus']===$status
        && str_contains($r['failureAnswer'],$word) && !str_contains(json_encode($r),$secret),
        'HTTP '.$status.' '.($error['code']??'unknown').' is actionable and contains no raw response');
    ck345($calls===($status===503?2:1),'No immediate retry of quota, rate or authentication errors');
}
foreach(['not json','null','[]','"text"','{"error":{"code":"'.$secret.'","type":"'.$secret.'"}}'] as $body){
    $r=IAHHouseQueryFailure::result(IAHHouseQueryFailure::fromHttp(429,$body));
    ck345($r['errorKind']==='api_rate_or_quota' && !str_contains(json_encode($r),$secret),
        'Malformed/unknown error body cannot misclassify quota or leak data');
}
$missing=iah_rc_voice('Welcher Raum ist am wärmsten?',[],$catalog,$noApi);
ck345($missing['errorKind']==='api_configuration','Missing API configuration is explicit');

// After a successful sensor read, API failure must preserve the measured answer.
$round=0;
$readThenQuota=static function()use(&$round):array{
    if(++$round>1)throw IAHHouseQueryFailure::fromHttp(429,'{"error":{"code":"insufficient_quota"}}');
    return ['choices'=>[['message'=>['tool_calls'=>[['id'=>'reading','function'=>[
        'name'=>'query_house','arguments'=>'{"property":"temperature","operation":"max","group_by":"room","indoor_only":true}',
    ]]]]]]];
};
$r=iah_rc_voice('Welcher Raum ist am wärmsten?',['api_key'=>'mock'],$catalog,$readThenQuota);
ck345($r['handled'] && str_contains($r['answer'],'Grad Celsius') && $round===2,'Verified data survives later API quota failure');
ck345($GLOBALS['v345Writes']===[],'Failure handling and count questions never write actuators');

// Run the actual Action branch, including backend JSON decoding and spoken fallback.
function iah_get_child_object(int $parent,string $ident,string $name):int{return 1;}
function IAH_QueryAlexaHouseReadOnly(int $instance,string $text,int $catalog,string $scope,string $domain):string{
    return json_encode($GLOBALS['failureBackend'],JSON_THROW_ON_ERROR);
}
$action=file_get_contents(__DIR__.'/../IPSAlexaHaussteuerung/resources/action_entry.php');
$from=strpos($action,"        if ((bool)\$iahKiGate['allowed']) {");
$to=strpos($action,'        // Alexa/GetHaus kann einen IntentRequest', $from);
ck345($from!==false&&$to!==false,'Production Action query branch is present');
$branch=substr($action,$from,$to-$from);
$speak=static function(array $backend)use($branch):array{
    $GLOBALS['failureBackend']=$backend;
    $iahKiGate=['allowed'=>true];$iahVoiceCategory='query';$homeAgentDedicatedIntent=true;$homeAgentEnabled=true;
    $intentName='HausWannIntent';$iahVoiceSpoken=$rawUserText='Wann war die Haustür offen?';
    $iahPendingHouseLocation=false;$iahVoiceDecision=['category'=>'query'];$propsEarly=[];
    $instanceId=1;$S=['ROOMS_CATALOG'=>345];$iahHouseSessionId='';$iahVoiceDeviceId='test';$iahVoiceHasScreen=false;
    $iahLastInteraction=[];$log=static function():void{};$iahVoiceRouter=static function():void{};
    $kiAlexaKeepOpen=static function(string $answer,string $status='')use(&$iahLastInteraction):array{
        return ['answer'=>$answer,'status'=>$status,'diagnostics'=>$iahLastInteraction];
    };
    return eval($branch);
};
foreach(['insufficient_quota'=>'api_quota','slow_down'=>'api_rate_limit'] as $code=>$kind){
    $failure=IAHHouseQueryFailure::result(IAHHouseQueryFailure::fromHttp(429,json_encode(['error'=>['code'=>$code]])));
    $spoken=$speak($failure);
    ck345($spoken['status']==='Fehler' && $spoken['answer']===$failure['failureAnswer']
        && $spoken['diagnostics']['detail']===$kind,'Actual Alexa branch speaks API cause and records precise failure');
}
$spoken=$speak(['handled'=>false,'error'=>$secret]);
ck345(!str_contains($spoken['answer'],$secret) && !str_contains($spoken['answer'],'anders formulieren'),
    'Unknown backend failure uses a technical explanation, never raw internal text');
echo "PASS: logged light phrasing, local counts, API quota/rate/auth diagnostics, private payloads, fallback data and spoken Action failures.\n";
