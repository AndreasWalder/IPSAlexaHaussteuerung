<?php
declare(strict_types=1);
require __DIR__.'/../IPSAlexaHaussteuerung/src/VoiceRuleEngine.php';
require __DIR__.'/../IPSAlexaHaussteuerung/src/WidgetManager.php';
require __DIR__.'/../IPSAlexaHaussteuerung/src/WidgetDataStore.php';
function IPS_ScriptExists(int $id): bool { return $id===601; }
function widgetCheck(bool $ok,string $label): void {
    if(!$ok)throw new RuntimeException($label);
}
$catalog=['rooms'=>[
    'buero'=>['floor'=>'EG','domains'=>[
        'licht'=>['switches'=>[
            'knx'=>['state'=>101,'toggle'=>102],
            'hue'=>['state'=>101,'toggle'=>103],
            'unknown'=>['state'=>104,'toggle'=>105],
            'commandOnly'=>['state'=>106,'toggle'=>106]
        ]],
        'jalousie'=>['sued'=>['lesen'=>201,'wert'=>202],'noFeedback'=>['wert'=>203]]
    ]],
    'bad'=>['floor'=>'OG','domains'=>['licht'=>['switches'=>['a'=>['state'=>111,'toggle'=>112]]]]],
    'global'=>['domains'=>['licht'=>['switches'=>['ignore'=>['state'=>301]]]]]
]];
$ids=IAHWidgetManager::statusIds($catalog);
widgetCheck($ids===['blinds'=>[201=>'EG'],'lights'=>[101=>'EG',104=>'EG',111=>'OG']],'explicit feedback only, grouped refs deduplicated');
$read=static fn(int $id)=>[101=>true,104=>null,111=>false,201=>67][$id]??null;
widgetCheck(IAHWidgetManager::summary($ids,'lights','EG',$read)==='1/1 an · 1 unbekannt','unknown is not off');
widgetCheck(IAHWidgetManager::summary($ids,'blinds','EG',$read)==='67 % Ø Position','no position inference');
widgetCheck(IAHWidgetManager::summary($ids,'blinds','OG',$read)==='Keine Rückmeldung','empty scope');
$rule=['title'=>'EG Jalousien zu','aliases'=>['EG Jalousien schliessen'],'kind'=>'script','scriptId'=>601,
    'scriptParams'=>['Richtung'=>'Zu'],'answer'=>'','enabled'=>true,'confirmed'=>true,'steps'=>[]];
$rules=IAHVoiceRuleEngine::change([],'eg_close',$rule);
$r=IAHWidgetManager::rule($rules,'eg_close');
widgetCheck($r!==null,'approved rule selectable');
$cfg=['WidgetRule_blinds_EG_1'=>'eg_close'];
$rows=IAHWidgetManager::rows('blinds',$ids,$cfg,$rules,true,$read);
widgetCheck($rows[1]['action1']===true&&$rows[1]['hash1']===$r['hash']&&$rows[1]['action0']===false,'explicit slot only');
widgetCheck(IAHWidgetManager::rows('blinds',$ids,$cfg,$rules,false,$read)[1]['action1']===false,'global disable');
$rule['scriptParams']=['Richtung'=>'Auf'];
$changed=IAHVoiceRuleEngine::change($rules,'eg_close',$rule);
widgetCheck(IAHWidgetManager::rule($changed,'eg_close')['hash']!==$r['hash'],'stale button hash invalidated');
$unconfirmed=$rules;
$unconfirmed['voiceRules']['items']['eg_close']['confirmed']=false;
widgetCheck(IAHWidgetManager::rule($unconfirmed,'eg_close')===null,'unconfirmed rule denied');
$skill='amzn1.ask.skill.test';
$env=['context'=>['System'=>['application'=>['applicationId'=>$skill],'user'=>['userId'=>'amzn1.ask.account.user'],
    'device'=>['deviceId'=>'amzn1.ask.device.test']]]];
$id=IAHWidgetManager::identity($env,$skill);
widgetCheck($id!==null&&$id['musicKey']===hash('sha256','amzn1.ask.device.test'),'device scope');
widgetCheck(IAHWidgetManager::identity($env,'amzn1.ask.skill.other')===null,'wrong skill');
$env['context']['System']['user']['userId']='amzn1.ask.account.other';
widgetCheck(IAHWidgetManager::identity($env,$skill)['key']!==$id['key'],'other account requires explicit approval');
widgetCheck(IAHWidgetManager::requestFresh(['requestId'=>'test','timestamp'=>gmdate('c')],time()),'valid request time');
widgetCheck(!IAHWidgetManager::requestFresh(['requestId'=>'test','timestamp'=>gmdate('c',time()-999)],time()),'expired request');
widgetCheck(!IAHWidgetManager::isEvent(['type'=>'Alexa.Presentation.APL.UserEvent','arguments'=>['GetHaus','licht']]),'existing APL untouched');
widgetCheck(IAHWidgetManager::isEvent(['type'=>'Alexa.Presentation.APL.UserEvent','arguments'=>['iahWidgetV1','lights','refresh']]),'widget event isolated');
$calls=[];
$http=static function(string $url,string $body,array $headers)use(&$calls):array {
    $calls[]=[$url,$body,$headers];
    if(str_contains($url,'/auth/'))return ['status'=>200,'body'=>['access_token'=>'mock','expires_in'=>3600]];
    return ['status'=>200,'body'=>['results'=>[['deviceId'=>'amzn1.ask.device.test','type'=>'DEVICE_UNAVAILABLE']]]];
};
$auth=IAHWidgetDataStore::token('id','secret',$http);
widgetCheck($auth['token']==='mock'&&str_contains($calls[0][1],'alexa%3A%3Adatastore'),'LWA scope');
$result=IAHWidgetDataStore::push($auth['token'],$id['device'],[IAHWidgetManager::command('lights',['rows'=>[]])],$http);
$body=json_decode($calls[1][1],true,32,JSON_THROW_ON_ERROR);
widgetCheck($body['target']===['type'=>'DEVICES','items'=>[$id['device']]]&&!isset($body['attemptDeliveryUntil']),'device only, no stale offline queue');
widgetCheck(!IAHWidgetManager::delivered($result['body'],$id['device']),'HTTP 200 is not delivery');
widgetCheck(IAHWidgetManager::delivered(['results'=>[['deviceId'=>$id['device'],'type'=>'SUCCESS']]],$id['device']),'actual successful delivery');
$root=dirname(__DIR__);
foreach(IAHWidgetManager::PACKAGES as $package=>$kind) {
    $base=$root.'/integrations/alexa-widgets/skill-package/dataStorePackages/'.$package;
    $manifest=json_decode(file_get_contents($base.'/manifest.json'),true,32,JSON_THROW_ON_ERROR);
    $doc=json_decode(file_get_contents($base.'/documents/document.json'),true,64,JSON_THROW_ON_ERROR);
    widgetCheck($manifest['manifest']['id']===$package&&$manifest['manifest']['installStateChanges']==='INFORM','manifest');
    widgetCheck($doc['settings']['DataStore']['dataBindings'][0]['key']===$kind,'document binds exact server key');
}
echo "PASS Alexa widgets: feedback, rule approval/hash, device identity, stale request, isolated Data Store, package bindings\n";
