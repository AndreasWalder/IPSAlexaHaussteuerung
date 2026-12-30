<?php
declare(strict_types=1);
require __DIR__.'/../IPSAlexaHaussteuerung/src/VoiceRuleEngine.php';
require __DIR__.'/../IPSAlexaHaussteuerung/src/WidgetManager.php';
require __DIR__.'/../IPSAlexaHaussteuerung/src/WidgetDataStore.php';
function IPS_ScriptExists(int $id): bool { return in_array($id,[601,19010,19011,19012,19110],true); }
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
widgetCheck($rows[1]['action1']===true&&$rows[1]['hash1']===$r['hash']&&$rows[1]['action0']===false&&$rows[1]['action2']===false,'explicit slot only');
$shadeCfg=['WidgetRule_blinds_EG_2'=>'eg_close'];
$shadeRows=IAHWidgetManager::rows('blinds',$ids,$shadeCfg,$rules,true,$read);
widgetCheck($shadeRows[1]['action2']&&$shadeRows[1]['hash2']===$r['hash']&&!$shadeRows[1]['action1'],'separate shade slot only');
widgetCheck(!isset(IAHWidgetManager::slots()['WidgetRule_lights_EG_2'],IAHWidgetManager::slots()['WidgetRule_blinds_MODE_2']),'no shading slot for lights or house mode');
widgetCheck(IAHWidgetManager::rows('blinds',$ids,$cfg,$rules,false,$read)[1]['action1']===false,'global disable');
$rule['scriptParams']=['Richtung'=>'Auf'];
$changed=IAHVoiceRuleEngine::change($rules,'eg_close',$rule);
widgetCheck(IAHWidgetManager::rule($changed,'eg_close')['hash']!==$r['hash'],'stale button hash invalidated');
$unconfirmed=$rules;
$unconfirmed['voiceRules']['items']['eg_close']['confirmed']=false;
widgetCheck(IAHWidgetManager::rule($unconfirmed,'eg_close')===null,'unconfirmed rule denied');
// The mode reuses two existing, independently approved rules and a typed live status.
$modeRule=['title'=>'Haus Tag','aliases'=>['Haus Tag'],'kind'=>'script','scriptId'=>601,
    'scriptParams'=>['Mode'=>'Tag'],'answer'=>'','enabled'=>true,'confirmed'=>true,'steps'=>[]];
$modeRules=IAHVoiceRuleEngine::change($rules,'day_mode',$modeRule);
$modeRule['title']='Haus Nacht';$modeRule['aliases']=['Haus Nacht'];$modeRule['scriptParams']=['Mode'=>'Nacht'];
$modeRules=IAHVoiceRuleEngine::change($modeRules,'night_mode',$modeRule);
$modeConfig=['WidgetRule_blinds_MODE_0'=>'day_mode','WidgetRule_blinds_MODE_1'=>'night_mode'];
widgetCheck(IAHWidgetManager::modeStatus(true,'true','false')==='day','boolean day status');
widgetCheck(IAHWidgetManager::modeStatus(false,'true','false')==='night','boolean night status');
widgetCheck(IAHWidgetManager::modeStatus(0,'0','1')==='day','inverted integer mode');
widgetCheck(IAHWidgetManager::modeStatus('Nacht','"Tag"','"Nacht"')==='night','string status');
widgetCheck(IAHWidgetManager::modeStatus(1,'true','false')==='unknown','do not coerce numeric mode to bool');
widgetCheck(IAHWidgetManager::modeStatus(true,'true','true')==='unknown','ambiguous configured mode');
widgetCheck(IAHWidgetManager::modeStatus(null,'true','false')==='unknown','missing actual mode');
$mode=IAHWidgetManager::mode($modeConfig,$modeRules,true,true,'true','false');
widgetCheck($mode['status']==='day'&&$mode['action0']&&$mode['action1']&&$mode['hash0']!==$mode['hash1'],'both independent mode commands');
widgetCheck(!IAHWidgetManager::mode($modeConfig,$modeRules,false,true,'true','false')['action1'],'global block applies to mode');
widgetCheck(!isset(IAHWidgetManager::slots()['WidgetRule_lights_MODE_0']),'mode limited to blinds package');
widgetCheck(IAHWidgetManager::effectiveMode($modeConfig,$modeRules,true,['known'=>true,'mode'=>'night'],true,'true','false')['status']==='night','central mode wins');
widgetCheck(IAHWidgetManager::effectiveMode($modeConfig,$modeRules,true,['known'=>false,'mode'=>'unknown'],true,'true','false')['status']==='unknown','unknown central does not fall back');
widgetCheck(IAHWidgetManager::effectiveMode($modeConfig,$modeRules,true,null,true,'true','false')['status']==='day','legacy read only without central');

$now=time();
$controller=['schema'=>1,'mode'=>'analysis_only','at'=>$now,'catalogId'=>12,'catalogHash'=>'prod','houseMode'=>'night',
    'items'=>[['floor'=>'EG','ids'=>['positionFeedback'=>201],'position'=>33,'reviewed'=>true,'issues'=>[]],
        ['floor'=>'EG','ids'=>['positionFeedback'=>202],'position'=>99,'reviewed'=>false,'issues'=>['position_feedback_unverified']],
        ['floor'=>'OG','ids'=>['positionFeedback'=>203],'position'=>42,'reviewed'=>false,'issues'=>[]]]];
$selected=IAHWidgetManager::controllerReport(json_encode($controller),12,'prod',$now);
widgetCheck($selected===$controller,'current matching controller selected');
widgetCheck(IAHWidgetManager::controllerSummary($selected,'EG')==='33 % Ø Position · 1 unbekannt','actual direct position only');
widgetCheck(IAHWidgetManager::controllerSummary($selected,'OG')==='42 % Ø Position (ungeprüft)','unreviewed candidate labeled');
widgetCheck(IAHWidgetManager::controllerReport(json_encode($controller),12,'different',$now)===[],'catalog revision must match');
widgetCheck(IAHWidgetManager::controllerReport(json_encode($controller),12,'prod',$now+181)===[],'stale controller rejected');
widgetCheck(IAHWidgetManager::controllerSummary([],'EG')==='Status nicht aktuell','no silent old-catalog fallback');
// Navigation projects only real PROD blind rooms, even with no controller or no action permission.
$detailsCatalog=['rooms'=>[
    'wohnzimmer'=>['floor'=>'EG','label'=>'Wohnzimmer','domains'=>['jalousie'=>[
        'ost'=>['title'=>'Ost 1','lesen'=>201,'wert'=>202],
        'west'=>['title'=>'West','lesen'=>203,'wert'=>204]]]],
    'bad'=>['floor'=>'OG','domains'=>['jalousie'=>['fenster'=>['lesen'=>205,'wert'=>206]]]],
    'keller'=>['floor'=>'KG','domains'=>['jalousie'=>['test'=>['lesen'=>207,'wert'=>208]]]],
    'leer'=>['floor'=>'EG','domains'=>['licht'=>[]]]
]];
$detailLive=IAHJalousieCore::catalogRows($detailsCatalog);
$detailRead=static fn(int $id)=>[201=>67,203=>20,205=>0,207=>100][$id]??null;
$tree=IAHWidgetManager::blindDetails($detailsCatalog,[],false,$detailRead);
widgetCheck(count($tree['pages']['EG']['rows'])===1&&count($tree['pages']['OG']['rows'])===1&&!isset($tree['pages']['KG']),'only EG/OG real blind rooms');
$roomPage=$tree['pages']['EG']['rows'][0]['next'];
widgetCheck($tree['pages'][$roomPage]['parent']==='EG'&&count($tree['pages'][$roomPage]['rows'])===2,'stable room page with all blinds');
widgetCheck($tree['pages'][$roomPage]['rows'][0]['status']==='67 % Position'&&$tree['commands']===[],'explicit feedback, no legacy writes');
$stale=IAHWidgetManager::blindDetails($detailsCatalog,[],true,$detailRead);
widgetCheck($stale['pages'][$roomPage]['rows'][0]['status']==='Status nicht aktuell','stale native feedback never replaced with old position');
$hidden=IAHWidgetManager::rows('blinds',$ids,['WidgetRule_blinds_KG_1'=>'eg_close'],$rules,true,$read);
widgetCheck($hidden[2]['id']==='KG'&&!$hidden[2]['action1']&&$hidden[3]['id']==='ALL','old wire indices cannot actuate hidden cellar');
widgetCheck(IAHWidgetManager::rows('lights',$ids,[],[],true,$read)[2]['id']==='KG','cellar lighting unaffected');

$detailMappings=[];$detailItems=[];
foreach($detailLive as $ref=>$entry){
    $detailMappings[]=$entry+['openPosition'=>0,'closedPosition'=>100,'shadePosition'=>75,'shadePolicy'=>'shade','shadeTilt'=>-1,'stop'=>702];
    $detailItems[]=['ref'=>$ref,'floor'=>$entry['floor'],'room'=>$entry['room'],'imported'=>true,'reviewed'=>true,'activationBlockers'=>[],
        'ids'=>['positionFeedback'=>$entry['catalogPosition']],'position'=>33,'issues'=>[]];
}
$detailCfg=['Active'=>true,'ControlEnabled'=>true,'OwnershipConfirmed'=>true,'Mappings'=>json_encode($detailMappings)];
$detailReport=['mode'=>'manual','items'=>$detailItems];
$doorCatalog=['wintergarten'=>['floor'=>'EG','domains'=>['jalousie'=>[
    'door'=>['title'=>'Tür','wert'=>20090,'lesen'=>16071],
    'west'=>['title'=>'West','wert'=>17521,'lesen'=>201]]]]];
$doorMappings=$doorItems=[];
foreach(IAHJalousieCore::catalogRows($doorCatalog) as $key=>$entry){
    $doorMappings[]=$entry+['openPosition'=>0,'closedPosition'=>100,'shadePosition'=>75,'shadePolicy'=>'shade','shadeTilt'=>-1,'stop'=>702];
    $doorItems[]=$entry+['imported'=>true,'reviewed'=>true,'activationBlockers'=>[],'ids'=>['positionFeedback'=>$entry['catalogPosition']],'position'=>33,'issues'=>[]];
}
$doorTree=static fn($items)=>IAHWidgetManager::blindDetails($doorCatalog,['mode'=>'manual','items'=>$items],true,$detailRead,800,
    json_encode(['Mappings'=>json_encode($doorMappings)]+$detailCfg),'catalog',true);
$dt=$doorTree($doorItems);
$winterRoom=$dt['pages']['EG']['rows'][0];
widgetCheck($winterRoom['action1']&&$dt['pages'][$winterRoom['next']]['rows'][0]['action1'],'individual and remaining room command');
$doorItems[0]['activationBlockers']=['door_open_or_unknown'];
$dt=$doorTree($doorItems);
widgetCheck($dt['pages']['EG']['rows'][0]['action1']&&!$dt['pages'][$winterRoom['next']]['rows'][0]['action1'],'blocked door only disables direct door action');
$officeCatalog=['buero'=>['floor'=>'EG','domains'=>['jalousie'=>['fenster'=>['title'=>'Büro','wert'=>28160,'ai'=>['variables'=>['action'=>28160,'position'=>38429]]]]]]];
$officeRef=array_key_first(IAHJalousieCore::catalogRows($officeCatalog));
$officeConfig=['Active'=>true,'OfficeManualWidget'=>true,'OfficeOnly'=>true,'Mappings'=>json_encode([['ref'=>$officeRef,'legacyAction'=>28160]])];
$officeReport=['mode'=>'analysis_only','items'=>[['ref'=>$officeRef,'officeKey'=>'bereit','activationBlockers'=>['activation_missing']]]];
$officeTree=IAHWidgetManager::blindDetails($officeCatalog,$officeReport,true,$detailRead,800,json_encode($officeConfig),'catalog',true);
widgetCheck(array_column($officeTree['commands'],'scene')===['open','close','middle','stop'],'only four office keys');
foreach($officeTree['commands'] as $officeCmd)widgetCheck(!empty($officeCmd['officeKey'])&&$officeCmd['group']==='DEVICE:'.$officeRef,'single office device only');
$officeReport['items'][0]['views']=['state'=>'linked','office'=>true];
$withVent=IAHWidgetManager::blindDetails($officeCatalog,$officeReport,true,$detailRead,800,json_encode($officeConfig),'catalog',true);
widgetCheck(array_column($withVent['commands'],'scene')===['open','close','middle','vent','stop'],'vent after office takeover');
$officeConfig['OfficeOnly']=false;
widgetCheck(!IAHWidgetManager::blindDetails($officeCatalog,$officeReport,true,$detailRead,800,json_encode($officeConfig),'catalog',true)['commands'],'office test disabled');
$nativeTree=IAHWidgetManager::blindDetails($detailsCatalog,$detailReport,true,$detailRead,800,json_encode($detailCfg),'catalog');
$roomHash=$nativeTree['pages']['EG']['rows'][0]['hash1'];
$deviceHash=$nativeTree['pages'][$roomPage]['rows'][0]['hash1'];
widgetCheck($roomHash!==''&&$deviceHash!==''&&$roomHash!==$deviceHash,'room and individual tokens distinct');
widgetCheck($nativeTree['commands'][$roomHash]['group']==='ROOM:wohnzimmer'&&$nativeTree['commands'][$roomHash]['scene']==='close','exact room scope');
widgetCheck(str_starts_with($nativeTree['commands'][$deviceHash]['group'],'DEVICE:'),'exact single device scope');
widgetCheck(!$nativeTree['pages'][$roomPage]['rows'][0]['action3'],'old gateway keeps additional actions locked');
$extendedTree=IAHWidgetManager::blindDetails($detailsCatalog,$detailReport,true,$detailRead,800,json_encode($detailCfg),'catalog',true);
foreach([3=>'middle',4=>'vent',5=>'stop'] as $index=>$scene){
    $token=$extendedTree['pages'][$roomPage]['rows'][0]['hash'.$index];
    widgetCheck($token!==''&&$extendedTree['commands'][$token]['scene']===$scene,'detail extended scene '.$scene);
}
$noStop=$detailCfg;$missingStop=$detailMappings;$missingStop[0]['stop']=0;$noStop['Mappings']=json_encode($missingStop);
widgetCheck(!IAHWidgetManager::blindDetails($detailsCatalog,$detailReport,true,$detailRead,800,json_encode($noStop),'catalog',true)['pages']['EG']['rows'][0]['action5'],'no invented stop mapping');
widgetCheck(IAHWidgetManager::layout('large')==='large'&&IAHWidgetManager::layout('invalid')==='auto','safe layout normalization');
widgetCheck($nativeTree['pages'][$roomPage]['rows'][0]['status']==='33 % Position','native feedback authoritative');
widgetCheck(!isset(IAHWidgetManager::blindDetails($detailsCatalog,$detailReport,true,$detailRead,800,json_encode($detailCfg),'newcatalog')['commands'][$deviceHash]),'catalog change invalidates token');
$moving=$detailReport;
$moving['progress']['devices'][substr($nativeTree['commands'][$deviceHash]['group'],7)]=['at'=>time(),'label'=>'Fahrt angefordert'];
$movingTree=IAHWidgetManager::blindDetails($detailsCatalog,$moving,true,$detailRead,800,json_encode($detailCfg),'catalog',true);
widgetCheck(str_contains($movingTree['pages'][$roomPage]['rows'][0]['status'],'Fahrt angefordert'),'widget shows motion with feedback');
foreach([[0,'Lamellen offen'],[100,'Vollständig geschlossen'],[null,'Position erreicht']] as [$angle,$expected]){
    $closed=$detailReport;
    foreach($closed['items'] as &$item){
        $item['position']=99;$item['closedPosition']=100;$item['closedTilt']=100;$item['ids']['tiltSet']=777;
        $item['tilt']=$angle;$item['states']=['positionFeedback'=>['updated'=>time()],'tiltFeedback'=>['updated'=>time()]];
    }
    unset($item);
    $view=IAHWidgetManager::blindDetails($detailsCatalog,$closed,true,$detailRead,800,json_encode($detailCfg),'catalog',true);
    widgetCheck(str_contains(IAHWidgetManager::controllerSummary($closed,'ALL'),$expected),'house status distinguishes height and tilt '.$expected);
    widgetCheck(str_contains($view['pages'][$roomPage]['rows'][0]['status'],$expected),'differentiate height and tilt '.$expected);
}
foreach($closed['items'] as &$item){
    $item['tilt']=100;$item['states']['positionFeedback']['updated']=time()-3600;
}
unset($item);
widgetCheck(str_starts_with(IAHWidgetManager::controllerSummary($closed,'ALL'),'Stand alt'),'stale height is not fully closed');
$blocked=$detailReport;$blocked['items'][0]['activationBlockers']=['door_open_or_unknown'];
$blockedTree=IAHWidgetManager::blindDetails($detailsCatalog,$blocked,true,$detailRead,800,json_encode($detailCfg),'catalog');
widgetCheck(!$blockedTree['pages']['EG']['rows'][0]['action1']&&!$blockedTree['pages'][$roomPage]['rows'][0]['action1']&&$blockedTree['pages'][$roomPage]['rows'][1]['action1'],'block room and unsafe individual but not other confirmed individual');
$detailCfg['ControlEnabled']=false;
widgetCheck(IAHWidgetManager::blindDetails($detailsCatalog,$detailReport,true,$detailRead,800,json_encode($detailCfg),'catalog')['commands']===[],'native disarm revokes every detail token');
$detailCfg['ControlEnabled']=true;
echo "PASS widget navigation, exact scopes, status and cellar exclusion\n";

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
    $commands=[];$walk=function($node)use(&$walk,&$commands){if(!is_array($node))return;if(($node['type']??'')==='SendEvent')$commands[]=$node;foreach($node as $child)if(is_array($child))$walk($child);};$walk($doc);
    if($kind==='general'){
        widgetCheck(count($commands)===4,'general command count');
        foreach(['home','webfront','tile','refresh'] as $index=>$target){
            widgetCheck($commands[$index]['arguments']===['iahWidgetV1','general',$target],'general target '.$target);
            widgetCheck($commands[$index]['flags']['interactionMode']===($target==='refresh'?'INLINE':'STANDARD'),'general mode '.$target);
        }
        continue;
    }
    widgetCheck(count(array_filter($commands,static fn($c)=>($c['arguments']??null)===['iahWidgetV1',$kind,'pair']&&($c['flags']['interactionMode']??null)==='STANDARD'))===1,'refresh starts real standard interaction');
    if($kind==='blinds'){
        $serialized=json_encode($doc);
        $home=$doc['mainTemplate']['items'][0]['item']['items'][1]['items'];
        widgetCheck(array_column(array_slice($home,0,4),'accessibilityLabel')===['Erdgeschoss','Obergeschoss','Ganzes Haus','Szene'],'home menu order');
        foreach(['EG','OG','ALL','SCENES'] as $i=>$target){
            widgetCheck($home[$i]['onPress']['commands'][1]['value']===$target&&!str_contains(json_encode($home[$i]),'SendEvent'),'navigation only');
        }
        $nav=$doc['mainTemplate']['items'][0]['item'];
        $timer=$nav['handleTick'][0];
        widgetCheck(str_contains($timer['when'],'state.homeSeconds > 0')&&str_contains($timer['when'],'elapsedTime - LastTouch >= state.homeSeconds * 1000'),'timeout disabled at zero and based on last touch');
        widgetCheck(array_column($timer['commands'],'value','property')===['PageKey'=>'home','Offset'=>0,'FloorOffset'=>0]&&!str_contains(json_encode($timer),'SendEvent'),'only reset navigation');
        $roomButtons=0;$backButtons=0;
        $checkNavigation=function($node)use(&$checkNavigation,&$roomButtons,&$backButtons){
            if(!is_array($node))return;
            $steps=$node['onPress']['commands']??[];
            if(($node['type']??'')==='TouchWrapper'){
                widgetCheck((array_column($steps,'value','property')['LastTouch']??null)==='${elapsedTime}','every button restarts idle period');
            }
            foreach($steps as $idx=>$step){
                if(($step['property']??'')!=='PageKey')continue;
                $target=(string)$step['value'];
                if(str_contains($target,'.next')){
                    ++$roomButtons;
                    widgetCheck(array_column($steps,'property')===['FloorOffset','PageKey','Offset','LastTouch']
                        &&$steps[0]['value']==='${Offset}'&&$steps[2]['value']===0
                        &&str_contains($target,'rows[Offset + '),'resolve selected room before resetting the page');
                }elseif(str_contains($target,'.parent')){
                    ++$backButtons;
                    widgetCheck(($steps[$idx+1]['value']??'')==='${FloorOffset}','restore room list page on back');
                }
            }
            foreach($node as $child)if(is_array($child))$checkNavigation($child);
        };
        $checkNavigation($doc);
        widgetCheck($roomButtons===6&&$backButtons===1,'all room labels, arrows and back covered');
        widgetCheck($manifest['manifest']['version']==='1.10.0'&&!str_contains($serialized,'Keller')&&!str_contains($serialized,'"KG"'),'new widget removes cellar');
        widgetCheck(str_contains($serialized,'PageKey')&&str_contains($serialized,'Offset')&&str_contains($serialized,'SetValue'),'local navigation and pagination');
        widgetCheck(count(array_filter($commands,static fn($c)=>str_contains((string)($c['arguments'][3]??''),'state.details[PageKey]')))===18,'three dynamic detail rows with six actions');
    }
}
echo "PASS Alexa widgets: feedback, rule approval/hash, device identity, stale request, isolated Data Store, package bindings\n";

// Exercise the actual module trait in a fake Symcon runtime; no network or device writes.
require __DIR__.'/../IPSAlexaHaussteuerung/src/VoiceRuleLiteralReader.php';
require __DIR__.'/../IPSAlexaHaussteuerung/src/WidgetTrait.php';
function IPS_SemaphoreEnter(string $name,int $wait): bool { return true; }
function IPS_SemaphoreLeave(string $name): bool { $GLOBALS['widgetReleased'][]=$name;return true; }
function IPS_LogMessage(string $name,string $message): void {}
function IPS_VariableExists(int $id): bool { return isset($GLOBALS['widgetValues'][$id]); }
function GetValue(int $id): mixed { return $GLOBALS['widgetValues'][$id]??null; }
function IPS_GetInstanceListByModuleID(string $id): array{if($id==='mock-echo')return [987];if($id==='{F528D4D0-5729-4315-AE88-9BBABDBD0392}')return $GLOBALS['widgetGatewayOwners']??[];return $id===IAHHouseMode::MODULE?($GLOBALS['widgetCentralInstances']??[]):($id==='{441A16EE-8215-43C5-B11A-6BAE0FCB1635}'?($GLOBALS['widgetBlindInstances']??[]):[]);}
function IPS_GetConfiguration(int $id): string{return json_encode($id===800?($GLOBALS['widgetBlindConfig']??[]):($GLOBALS['widgetCentralConfig']??[]));}
const KR_READY=10103;
function IPS_GetKernelRunlevel():int{return $GLOBALS['widgetRunlevel']??KR_READY;}
function IPS_InstanceExists(int $id): bool{return $id===800||($id===123&&!empty($GLOBALS['widgetRunning']));}
function IPS_GetInstance(int $id): array{return ['InstanceStatus'=>$GLOBALS['widgetControllerStatus']??102,'ModuleInfo'=>['ModuleID'=>'{441A16EE-8215-43C5-B11A-6BAE0FCB1635}']];}
function IPS_GetChildrenIDs(int $id): array{return $id===800?[801]:[];}
function IPS_GetObject(int $id): array{return ['ObjectIdent'=>'Report'];}
function IPS_SetProperty(int $id,string $name,mixed $value): void{$GLOBALS['preparedWidget']->props[$name]=$value;}
function IPS_ApplyChanges(int $id): void{}
function ACSWebHook_GetWidgetActionContractVersion(int $id): int{return 2;}
function IJS_ExecuteScene(int $id,string $group,string $scene): string{$GLOBALS['nativeWidgetCalls'][]=[$id,$group,$scene];return '1 Aufträge vorgemerkt (noch nicht bestätigt).';}
function IHM_SetMode(int $id,string $scene): bool{$GLOBALS['nativeWidgetCalls'][]=[$id,$scene];return true;}
function IPS_GetObjectIDByIdent(string $ident,int $id){
    if($ident==='iahRenderers')return [19000=>19020,19100=>19120][$id]??false;
    if($ident==='iahActionEntry')return [19020=>19010,19120=>19110][$id]??false;
    return $id===744&&$ident==='Report'?745:false;
}
function IPS_GetVariable(int $id): array{return ['VariableType'=>0,'VariableUpdated'=>time(),'VariableChanged'=>time()];}

function IPS_RunScriptEx(int $id,array $args): bool {
    $GLOBALS['widgetScriptCalls'][]=[$id,$args];
    return true;
}
// Mirror the generated Symcon wrapper. PHP rejects the class declaration
// itself if the parent gains a return type the runtime does not declare.
class WidgetHookOwnerForTest
{
    use IAHWidgetTrait;
}
final class WidgetHookInstanceForTest extends WidgetHookOwnerForTest
{
    public function ProcessHookData()
    {
        parent::ProcessHookData();
    }
}
widgetCheck(class_exists(WidgetHookInstanceForTest::class),'Symcon hook wrapper is compatible');

function ECHOREMOTE_TextCommand(int $remote,string $command): bool {
    $GLOBALS['widgetHomeCalls'][]=[$remote,$command];return true;
}
final class FakeWidgets
{
    private const ECHO_REMOTE_DEVICE_MODULE='mock-echo';
    private function echoRemoteTarget(int $id): array{return ['ready'=>$id===987,'allDevices'=>false];}
    use IAHWidgetTrait;
    public int $InstanceID=123;
    public array $props=[],$attr=[],$buffers=[],$scripts=[];
    public function __construct(array $catalog,array $rules) {
        $this->props=['WidgetEnabled'=>true,'WidgetBlinds'=>true,'WidgetLights'=>true,
            'WidgetMusic'=>true,'WidgetAllowActions'=>true,'WidgetSkillId'=>'amzn1.ask.skill.test',
            'WidgetRule_blinds_EG_1'=>'eg_close'];
        $this->scripts=[501=>'<?php return '.var_export($catalog,true).';',502=>'<?php return '.var_export($rules,true).';'];
    }
    private function ReadPropertyBoolean(string $n): bool{return (bool)($this->props[$n]??false);}
    private function ReadPropertyString(string $n): string{return (string)($this->props[$n]??'');}
    private function ReadPropertyInteger(string $n): int{return (int)($this->props[$n]??0);}
    public string $fault='';
    public array $timerChanges=[];
    private function GetBuffer(string $n):string{return $this->buffers[$n]??'';}
    private function ReadAttributeString(string $n): string{
        if($this->fault==='throw')throw new RuntimeException('InstanceInterface is not available');
        return $this->attr[$n]??'{}';
    }
    private function WriteAttributeString(string $n,string $v):void{$this->attr[$n]=$v;}
    private function SetTimerInterval(string $n,int $v):void{
        if($this->fault==='warn')trigger_error('InstanceInterface is not available',E_USER_WARNING);
        if($this->fault==='other')trigger_error('unrelated warning',E_USER_WARNING);
        $this->timerChanges[]=$v;
    }
    private function SetBuffer(string $n,string $v):void{$this->buffers[$n]=$v;}
    private function UpdateFormField(string $n,string $field,mixed $v):void{}
    private function getObjectIDByIdentOrName(int $parent,string $ident,string $name):int{return $ident==='roomsCatalog'?501:500;}
    private function systemConfigurationScriptIds(int $id):array{return ['prod'=>502,'edit'=>503,'backup'=>504];}
    private function getScriptContent(int $id):?string{return $this->scripts[$id]??null;}
    private function voiceRuleForbiddenScripts(array $ids,int $catalog):array{return array_merge(array_values($ids),[$catalog]);}
}
$probe=new FakeWidgets($catalog,$rules);
$probe->buffers['WidgetDirty']='1';
$probe->RefreshWidgets();
widgetCheck(!$probe->timerChanges,'no timer access on missing instance');
$GLOBALS['widgetRunning']=true;
$GLOBALS['widgetRunlevel']=0;
$probe->RefreshWidgets();
widgetCheck(!$probe->timerChanges,'no timer access during shutdown');
unset($GLOBALS['widgetRunlevel']);
$warnings=[];
set_error_handler(static function($level,$message)use(&$warnings){$warnings[]=$message;return true;});
try{
    $probe->fault='warn';
    $probe->RefreshWidgets();
    widgetCheck(!$warnings&&!$probe->timerChanges,'detach warning interrupts timer reset');
    $probe->fault='throw';
    $GLOBALS['widgetReleased']=[];
    $probe->RefreshWidgets();
    widgetCheck($GLOBALS['widgetReleased']===['IAH.Widget.Sync.123']&&!$probe->attr,'detached refresh releases lock without diagnostic retry');
    $probe->fault='other';
    $probe->buffers['WidgetDirty']='1';
    $probe->RefreshWidgets();
    $probe->RefreshWidgets();
    trigger_error('handler restored',E_USER_WARNING);
    widgetCheck($warnings===['unrelated warning','handler restored']&&$probe->timerChanges===[15000],'forward unrelated warnings and leave periodic timer unchanged');
}finally{restore_error_handler();unset($GLOBALS['widgetRunning']);}
$fake=new FakeWidgets($catalog,$rules);
$GLOBALS['widgetScriptCalls']=[];
$env['context']['System']['user']['userId']='amzn1.ask.account.user';
$req=static function(array $args,string $rid)use($env):string {
    return json_encode($env+['request'=>['type'=>'Alexa.Presentation.APL.UserEvent','arguments'=>$args,
        'requestId'=>$rid,'timestamp'=>gmdate('c')]],JSON_THROW_ON_ERROR);
};
foreach(['home','webfront','tile'] as $target){
    $general=new FakeWidgets($catalog,$rules);
    $general->props['WidgetGeneral']=true;
    $general->props['TileTestEnabled']=true;
    $general->HandleWidgetEvent($req(['iahWidgetV1','general','refresh'],'register-'.$target));
    $open=json_decode($req(['iahWidgetV1','general',$target],'open-'.$target),true);
    $open['session']=['sessionId'=>'amzn1.echo-api.session.test'];
    $input=json_encode($open,JSON_THROW_ON_ERROR);
    widgetCheck($general->HandleWidgetEvent($input)==='{}','pending general denied');
    $general->SetWidgetDevice($id['key'],'Echo Test',true);
    widgetCheck(json_decode($general->HandleWidgetEvent($input),true)===['navigation'=>$target],'general navigation '.$target);
    widgetCheck($general->HandleWidgetEvent($input)==='{}','general replay denied');
}
(static function()use($catalog,$rules,$req,$id):void{
$origin='http://192.168.10.20:3777';
foreach(['http://example.org','http://127.0.0.1','http://192.168.1.1:65536','http://192.168.0.1@evil.test','http://10.1.2.3/?x','http://172.32.0.1'] as $bad)
    widgetCheck(IAHWidgetBrowser::url($bad,'tile',12345)===null,'unsafe browser origin');
widgetCheck(IAHWidgetBrowser::url($origin,'tile',12345)===$origin.'/tile/#/12345','tile path');
foreach(['webfront','tile'] as $target)foreach(['auto','local'] as $mode)foreach(['allowed','blocked'] as $cap){
    $client=new FakeWidgets($catalog,$rules);
    $client->props+=['WidgetGeneral'=>true,'TileTestEnabled'=>true,'GeneralBrowserMode'=>$mode,'GeneralBrowserBase'=>$origin,
        'GeneralBrowserWebId'=>12345,'GeneralBrowserTileId'=>23456];
    $client->HandleWidgetEvent($req(['iahWidgetV1','general','refresh'],'register-local'));
    $client->SetWidgetDevice($id['key'],'Test',true);
    $send=static function(string $state='',string $token='')use($client,$target,$req){
        $args=['iahWidgetV1','general',$target];if($state!=='')$args[]=$state;
        $event=json_decode($req($args,uniqid('open',true)),true);
        $event['request']['token']=$token;
        $event['session']=['sessionId'=>'amzn1.echo-api.session.test'];
        return json_decode($client->HandleWidgetEvent(json_encode($event)),true);
    };
    $probe=$send()['browser'];
    widgetCheck($probe['type']==='Alexa.Presentation.APL.RenderDocument'&&count($probe['document']['onMount'])===2,'browser probe');
    $token=$probe['token'];
    widgetCheck($send('allowed','other')===[]&&$send('failed',$token)===[],'unknown token or premature failure');
    $result=$send($cap,$token);
    if($cap==='allowed'){
        $open=$result['browser']['commands'][1];
        widgetCheck($open['type']==='OpenURL'&&$open['source']===$origin.($target==='tile'?'/tile/#/23456':'/#12345'),'local path');
        $result=$send('failed',$token);
    }
    if($mode==='local'){
        widgetCheck(count($result['browser']['commands'])===1,'local keeps manual option');
        $result=$send('manual',$token);
    }
    widgetCheck($result===['navigation'=>$target]&&$send('manual',$token)===[],'fallback once');
    $client->props['GeneralHideAlexa']=true;
    $client->props['GeneralFastStart']=true;
    $client->props['GeneralBrowserFullscreen']=true;
    $resetTime=static function()use($client,$id){
        $list=json_decode($client->attr['WidgetDevices'],true);
        $list[$id['key']]['lastAction']=0;
        $client->attr['WidgetDevices']=json_encode($list);
    };
    $resetTime();
    $first=$send()['browser'];
    widgetCheck(!str_contains(json_encode($first),'manual'),'hide Alexa button');
    widgetCheck($send('manual',$first['token'])===[],'manual denied while hidden');
    $cmd=$send('allowed',$first['token'])['browser']['commands'][1];
    widgetCheck(str_starts_with($cmd['source'],$origin.'/hook/iah-visu-123?v=82#'),'hook target');
    $ticket=explode('#',$cmd['source'])[1];
    $redeem=new ReflectionMethod($client,'widgetRedeemScreen');
    widgetCheck($redeem->invoke($client,$ticket)===['target'=>$target,'id'=>$target==='tile'?23456:12345],'screen path');
    widgetCheck($redeem->invoke($client,$ticket)===null,'one use');
    $resetTime();
    $client->SetWidgetHomeEcho($id['key'],987);
    $fast=$send()['browser'];
    $start=$fast['document']['onMount'][0];
    widgetCheck($start['type']==='OpenURL'&&$start['source']!==$cmd['source'],'fast fresh open');
    $homeScreen=$redeem->invoke($client,explode('#',$start['source'])[1]);
    $returnHome=new ReflectionMethod($client,'widgetReturnHome');
    $GLOBALS['widgetHomeCalls']=[];
    widgetCheck($returnHome->invoke($client,$homeScreen['home'])===['status'=>'sent'],'home command');
    widgetCheck($returnHome->invoke($client,$homeScreen['home'])===['status'=>'expired'],'home replay');
    widgetCheck($GLOBALS['widgetHomeCalls']===[[987,'öffne Haussteuerung']],'only paired echo receives fixed command');
    $resetTime();
    $next=$send()['browser']['document']['onMount'][0];
    $another=$redeem->invoke($client,explode('#',$next['source'])[1]);
    $resetTime();
    $start=$send()['browser']['document']['onMount'][0];
    $client->SetWidgetDevice($id['key'],'Test',false);
    widgetCheck($returnHome->invoke($client,$another['home'])===['status'=>'expired'],'home revoked');
    widgetCheck($redeem->invoke($client,explode('#',$start['source'])[1])===null,'revoked screen');

}
})();
$tap=['iahWidgetV1','blinds','rule','EG',1,$r['hash']];
$fake->HandleWidgetEvent($req($tap,'before-refresh'));
widgetCheck($GLOBALS['widgetScriptCalls']===[],'unknown device denied');
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','refresh'],'refresh'));
$registered=json_decode($fake->attr['WidgetDevices'],true);
widgetCheck(count($registered)===1&&empty($registered[$id['key']]['approved']),'explicit pending registration');
$fake->HandleWidgetEvent($req($tap,'before-approval'));
widgetCheck($GLOBALS['widgetScriptCalls']===[],'pending device denied');
$fake->SetWidgetDevice($id['key'],'Echo Show 15 Wand',true);
$fake->HandleWidgetEvent($req($tap,'actual'));
widgetCheck($GLOBALS['widgetScriptCalls']===[[601,['Richtung'=>'Zu']]],'approved verified rule dispatched exactly once');
$devices=json_decode($fake->attr['WidgetDevices'],true);$devices[$id['key']]['lastAction']=0;
$fake->attr['WidgetDevices']=json_encode($devices,JSON_THROW_ON_ERROR);
$fake->HandleWidgetEvent($req($tap,'actual'));
widgetCheck(count($GLOBALS['widgetScriptCalls'])===1,'duplicate request cannot repeat script action');
$fake->props['WidgetAllowActions']=false;
$fake->HandleWidgetEvent($req($tap,'globally-disabled'));
widgetCheck(count($GLOBALS['widgetScriptCalls'])===1,'master switch blocks all device actions');
$fake->SetWidgetDevice($id['key'],'',false);
widgetCheck(empty(json_decode($fake->attr['WidgetDevices'],true)[$id['key']]['approved']),'device revocation');
echo "PASS Alexa widgets: runtime registration, admin approval, action dispatch, replay and revoke\n";

// Real UserEvent route: mode commands require their own current configured hash.
$fake=new FakeWidgets($catalog,$modeRules);
$fake->props+=$modeConfig+['WidgetModeStatusId'=>333,'WidgetModeDayValue'=>'true','WidgetModeNightValue'=>'false'];
$GLOBALS['widgetValues']=[333=>true];
$snapshot=new ReflectionMethod($fake,'widgetSnapshot');
$ctx=['catalog'=>$catalog,'rules'=>$modeRules];
foreach([0=>0,37=>37,-1=>0,3601=>3600] as $input=>$seconds){
    $fake->props['WidgetBlindHomeSeconds']=$input;
    widgetCheck($snapshot->invoke($fake,'blinds',$ctx,[])['homeSeconds']===$seconds,'central idle setting bounded');
}
unset($fake->props['WidgetBlindHomeSeconds']);
widgetCheck($snapshot->invoke($fake,'blinds',$ctx,[])['mode']['status']==='day','snapshot reads actual live day value');
$GLOBALS['widgetValues'][333]=false;
widgetCheck($snapshot->invoke($fake,'blinds',$ctx,[])['mode']['status']==='night','snapshot observes changed actual mode');
$GLOBALS['widgetValues'][333]=true; // old status is day
$GLOBALS['widgetCentralInstances']=[744];
$GLOBALS['widgetCentralConfig']=['Active'=>true,'NightVariableID'=>746,'DayVariableID'=>747];
$GLOBALS['widgetValues'][746]=true;$GLOBALS['widgetValues'][747]=false;
$GLOBALS['widgetValues'][745]=json_encode(['known'=>true,'mode'=>'night','ids'=>[746,747],'at'=>time()]);
widgetCheck($snapshot->invoke($fake,'blinds',$ctx,[])['mode']['status']==='night','widget reads exact live central mode');
$GLOBALS['widgetValues'][745]=json_encode(['known'=>true,'mode'=>'day','ids'=>[746,747],'at'=>time()]);
widgetCheck($snapshot->invoke($fake,'blinds',$ctx,[])['mode']['status']==='unknown','widget rejects inconsistent central report');
$GLOBALS['widgetValues'][745]=json_encode(['known'=>true,'mode'=>'night','ids'=>[746,747],'at'=>time()-31]);
widgetCheck($snapshot->invoke($fake,'blinds',$ctx,[])['mode']['status']==='unknown','widget rejects stale central report rather than legacy day');
$GLOBALS['widgetCentralInstances']=[];

$GLOBALS['widgetScriptCalls']=[];
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','refresh'],'mode-refresh'));
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','MODE',1,$mode['hash1']],'mode-pending'));
widgetCheck($GLOBALS['widgetScriptCalls']===[],'pending device cannot change mode');
$fake->SetWidgetDevice($id['key'],'Show 15',true);
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','MODE',0,$mode['hash0']],'mode-day'));
widgetCheck($GLOBALS['widgetScriptCalls']===[[601,['Mode'=>'Tag']]],'mode day runs existing script rule');
$devices=json_decode($fake->attr['WidgetDevices'],true);$devices[$id['key']]['lastAction']=0;
$fake->attr['WidgetDevices']=json_encode($devices,JSON_THROW_ON_ERROR);
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','MODE',1,$mode['hash0']],'mode-wrong-hash'));
widgetCheck(count($GLOBALS['widgetScriptCalls'])===1,'wrong mode hash rejected');
$devices=json_decode($fake->attr['WidgetDevices'],true);$devices[$id['key']]['lastAction']=0;
$fake->attr['WidgetDevices']=json_encode($devices,JSON_THROW_ON_ERROR);
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','MODE',1,$mode['hash1']],'mode-night'));
widgetCheck($GLOBALS['widgetScriptCalls'][1]===[601,['Mode'=>'Nacht']],'mode night runs separate existing script rule');
echo "PASS Alexa widgets: typed day/night state, independent existing PROD rules and device authorization\n";

$fake->props['WidgetRule_blinds_EG_2']='eg_close';
$devices=json_decode($fake->attr['WidgetDevices'],true);$devices[$id['key']]['lastAction']=0;
$fake->attr['WidgetDevices']=json_encode($devices,JSON_THROW_ON_ERROR);
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','EG',2,$r['hash']],'third-shade'));
widgetCheck($GLOBALS['widgetScriptCalls'][2]===[601,['Richtung'=>'Zu']],'third shade button dispatches its own explicitly assigned PROD rule');
echo "PASS Alexa widgets: separate shading slot and dispatch\n";

// STANDARD pairing is a separate, non-actuating registration path. Session is never invented.
$fake=new FakeWidgets($catalog,$rules);$GLOBALS['widgetScriptCalls']=[];
$pairEnv=json_decode($req(['iahWidgetV1','blinds','pair'],'pair-standard'),true);$pairEnv['session']=['sessionId'=>'amzn1.echo-api.session.PRIVATE_TEST'];
widgetCheck(json_decode($fake->HandleWidgetEvent(json_encode($pairEnv)),true)['pair']==='pending','standard pair registers pending echo with real session');
widgetCheck($GLOBALS['widgetScriptCalls']===[],'registration cannot actuate');
$pairNoSession=json_decode($req(['iahWidgetV1','blinds','pair'],'pair-no-session'),true);
widgetCheck($fake->HandleWidgetEvent(json_encode($pairNoSession))==='{}','no speech or invented session for sessionless callback');
$bad=$pairEnv;$bad['context']['System']['application']['applicationId']='amzn1.ask.skill.other';
$fake->HandleWidgetEvent(json_encode($bad));$fake->props['WidgetClientSecret']='PRIVATE_SECRET';
$diag=$fake->GetWidgetDiagnostics();$events=json_decode($diag,true)['events'];$codes=array_column($events,'code');
widgetCheck(in_array('request_received',$codes,true)&&in_array('registered_pending',$codes,true)&&in_array('skill_id_mismatch',$codes,true),'observable ingress and exact reject cause');
widgetCheck(!str_contains($diag,'PRIVATE_TEST')&&!str_contains($diag,'PRIVATE_SECRET')&&!str_contains($diag,'amzn1.ask.device.test')&&!str_contains($diag,'amzn1.ask.account.user'),'diagnostics do not include sensitive raw identity or credentials');
for($i=0;$i<110;$i++)$fake->HandleWidgetEvent(json_encode($bad));
widgetCheck(count(json_decode($fake->GetWidgetDiagnostics(),true)['events'])<=200,'bounded history');

// Native preparation only fills empty slots; direct command always requires current module gates, exact hash and approved device.
$fake=new FakeWidgets($catalog,$rules);$GLOBALS['preparedWidget']=$fake;$GLOBALS['widgetBlindInstances']=[800];$GLOBALS['widgetBlindConfig']=['Active'=>true,'ControlEnabled'=>false,'OwnershipConfirmed'=>false];
$GLOBALS['widgetCentralInstances']=[744];$GLOBALS['widgetCentralConfig']=['Active'=>true,'NightVariableID'=>746,'DayVariableID'=>747,'PublishKNX'=>false,'LegacyReviewed'=>false];$GLOBALS['nativeWidgetCalls']=[];
$fake->props['WidgetAllowActions']=false;
$fake->PrepareWidgetBindings();
widgetCheck($fake->props['WidgetBlindControllerID']===800&&$fake->props['WidgetRule_blinds_OG_0']==='@controller'&&$fake->props['WidgetRule_blinds_MODE_0']==='@controller','dedicated controller slots prepared');
widgetCheck($fake->props['WidgetRule_blinds_EG_1']==='eg_close'&&!$fake->props['WidgetAllowActions']&&$GLOBALS['nativeWidgetCalls']===[],'existing assignment stays unchanged; setup never actuates');
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','refresh'],'native-pair'));$fake->SetWidgetDevice($id['key'],'Show 15',true);$fake->props['WidgetAllowActions']=true;
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','OG',0,'fake'],'native-disabled'));
widgetCheck($GLOBALS['nativeWidgetCalls']===[]&&in_array('blind_control_not_released',array_column(json_decode($fake->GetWidgetDiagnostics(),true)['events'],'code'),true),'disabled controller blocked and logged');
$GLOBALS['widgetBlindConfig']['ControlEnabled']=true;$GLOBALS['widgetBlindConfig']['OwnershipConfirmed']=true;
$actualCtx=(new ReflectionMethod($fake,'widgetContext'))->invoke($fake);
$GLOBALS['widgetValues'][801]=json_encode(['schema'=>1,'mode'=>'manual','at'=>time(),'catalogId'=>$actualCtx['catalogId'],'catalogHash'=>$actualCtx['catalogHash'],'items'=>[['floor'=>'OG','imported'=>true,'activationBlockers'=>[],'ids'=>['positionFeedback'=>201],'position'=>33,'reviewed'=>true,'issues'=>[]]]]);
$binding=(new ReflectionMethod($fake,'widgetNativeBinding'))->invoke($fake,'WidgetRule_blinds_OG_0',$actualCtx);
widgetCheck(is_array($binding)&&$binding['instance']===800,'verified direct route only for ready controller');
$centralProbe=clone $fake;$centralProbe->props['WidgetCentralBlinds']=true;
$centralProbe->props['WidgetRule_blinds_ALL_1']='eg_close';
$centralBinding=(new ReflectionMethod($centralProbe,'widgetNativeBinding'))->invoke($centralProbe,'WidgetRule_blinds_ALL_1',$actualCtx);
widgetCheck($centralBinding['group']==='ALL'&&$centralBinding['scene']==='close','central close overrides saved voice rule');
$centralDevices=json_decode($centralProbe->attr['WidgetDevices'],true);
$centralDevices[$id['key']]['lastAction']=0;$centralProbe->attr['WidgetDevices']=json_encode($centralDevices);
$centralProbe->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','ALL',1,$centralBinding['hash']],'central-house-close'));
$traceRows=json_decode($centralProbe->GetWidgetDiagnostics(),true)['events'];$traceRow=end($traceRows);
widgetCheck($GLOBALS['nativeWidgetCalls']===[[800,'ALL','close']]&&$traceRow['route']==='controller'&&$traceRow['button']==='Ganzes Haus · Zu'&&$traceRow['command']==='close','central group single dispatch and route trace');
$GLOBALS['nativeWidgetCalls']=[];
$GLOBALS['widgetControllerStatus']=101;
widgetCheck((new ReflectionMethod($fake,'widgetNativeBinding'))->invoke($fake,'WidgetRule_blinds_OG_0',$actualCtx)===null,'creating controller cannot expose a native command');
$GLOBALS['widgetControllerStatus']=102;
$devices=json_decode($fake->attr['WidgetDevices'],true);$devices[$id['key']]['lastAction']=0;$fake->attr['WidgetDevices']=json_encode($devices);
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','OG',0,$binding['hash']],'native-command'));
widgetCheck($GLOBALS['nativeWidgetCalls']===[[800,'OG','open']],'native controller called once after approval and hash verification');
$GLOBALS['widgetBlindConfig']['ControlEnabled']=false;$devices=json_decode($fake->attr['WidgetDevices'],true);$devices[$id['key']]['lastAction']=0;$fake->attr['WidgetDevices']=json_encode($devices);
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','OG',0,$binding['hash']],'native-disabled-after-cache'));
widgetCheck(count($GLOBALS['nativeWidgetCalls'])===1,'old widget command blocked after module disarm');
// Detail calls reuse the signed floor/index/hash protocol; an arbitrary hash, wrong floor,
 // revoked permission, changed configuration or cellar can never widen a command.
$fake=new FakeWidgets($detailsCatalog,$rules);$fake->props['WidgetBlindControllerID']=800;
$fake->props['WidgetBlindDetailActions']=true;
$GLOBALS['widgetBlindConfig']=$detailCfg;$GLOBALS['nativeWidgetCalls']=[];
$ctx=(new ReflectionMethod($fake,'widgetContext'))->invoke($fake);
$GLOBALS['widgetValues'][801]=json_encode($detailReport+['schema'=>1,'at'=>time(),'catalogId'=>$ctx['catalogId'],'catalogHash'=>$ctx['catalogHash']]);
$getTree=(new ReflectionMethod($fake,'widgetBlindDetails'))->invoke($fake,$ctx,static fn(int $id)=>GetValue($id));
$token=$getTree['pages'][$roomPage]['rows'][0]['hash1'];
widgetCheck($token!=='','ready detail action available');
$panelProbe=clone $fake;
$panelProbe->props['WidgetClientId']='sample';
$panelProbe->props['WidgetClientSecret']='sample';
$probeEcho=['approved'=>true,'packages'=>['blinds'],'skill'=>'amzn1.ask.skill.test'];
$probePanel=static function($echo)use($panelProbe,$ctx){
    $cache=[];
    return (new ReflectionMethod($panelProbe,'widgetEchoCapabilities'))->invokeArgs($panelProbe,[$echo,$ctx,&$cache]);
};
$columns=$probePanel($probeEcho);
widgetCheck(str_contains($columns['can_blinds'],'Einzel Auf/Zu')&&$columns['can_lights']==='nicht angemeldet','per-Echo actions '.json_encode($columns));
widgetCheck($probePanel(['approved'=>false]+$probeEcho)['can_blinds']==='gesperrt','approval independent of delivery');
$savedReport=$GLOBALS['widgetValues'][801];
$windTest=json_decode($savedReport,true);
foreach($windTest['items'] as &$windItem)$windItem['activationBlockers']=['house_wind_hold'];
unset($windItem);
$windTest['officeWind']=['at'=>time(),'remainingSeconds'=>450];
$GLOBALS['widgetValues'][801]=json_encode($windTest);
widgetCheck(str_contains($probePanel($probeEcho)['can_blinds'],'Windsperre'),'wind hold visible');
$GLOBALS['widgetValues'][801]=$savedReport;
foreach(['blocked','ready','warning','stop','invalid','door','ambiguous','named','central','expired','preview','program'] as $case){
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/test_blind_renderer.php').' '.$case,$exitCode);
    widgetCheck($exitCode===0,'blind renderer '.$case);
}
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','refresh'],'detail-pair'));
$fake->SetWidgetDevice($id['key'],'Show 15',true);
$clearRate=static function()use($fake,$id){$devices=json_decode($fake->attr['WidgetDevices'],true);$devices[$id['key']]['lastAction']=0;$fake->attr['WidgetDevices']=json_encode($devices);};
$namedConfig=$detailCfg;
$namedConfig['NamedScenes']=json_encode([
    ['name'=>'Abend','member'=>IJSNamedScenes::option($detailMappings[0])],
    ['name'=>'Abend','member'=>IJSNamedScenes::option($detailMappings[2])]
]);
$GLOBALS['widgetBlindConfig']=$namedConfig;
$sceneSnapshot=(new ReflectionMethod($fake,'widgetSnapshot'))->invoke($fake,'blinds',$ctx,[]);
$sceneRow=$sceneSnapshot['details']['SCENES']['rows'][0];
widgetCheck($sceneRow['title']==='Abend'&&$sceneRow['action1']&&$sceneRow['floor']==='ALL','EG and OG in scene');
widgetCheck($sceneSnapshot['details']['ALL']['rows'][0]['floor']==='ALL','whole house menu');
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','ALL',1,$sceneRow['hash1']],'central-do'));
widgetCheck(count($GLOBALS['nativeWidgetCalls'])===1&&str_starts_with($GLOBALS['nativeWidgetCalls'][0][1],'NAMED:')&&$GLOBALS['nativeWidgetCalls'][0][2]==='close','named group dispatched once');
$GLOBALS['nativeWidgetCalls']=[];$GLOBALS['widgetBlindConfig']=$detailCfg;$clearRate();
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','ALL',1,$sceneRow['hash1']],'central-expired'));
widgetCheck($GLOBALS['nativeWidgetCalls']===[],'removed scene cannot run');
$clearRate();
$customCfg=$detailCfg;
$customCfg['ScenePrograms']=json_encode([['name'=>'Morgen','members'=>[
    ['member'=>IJSNamedScenes::option($detailMappings[0]),'mode'=>'custom','position'=>32,'tilt'=>-1],
    ['member'=>IJSNamedScenes::option($detailMappings[2]),'mode'=>'close']]]]);
$GLOBALS['widgetBlindConfig']=$customCfg;
set_error_handler(static function($level,$message,$file,$line){
    throw new ErrorException($message,0,$level,$file,$line);
},E_WARNING|E_NOTICE);
try{
    $programRow=(new ReflectionMethod($fake,'widgetSnapshot'))->invoke($fake,'blinds',$ctx,[])['details']['SCENES']['rows'][0];
    widgetCheck(!str_contains($programRow['status'],'gesperrt')&&!isset($programRow['action0'])&&!isset($programRow['action1']),'program refresh needs no numbered open/close keys');
}finally{restore_error_handler();}
widgetCheck($programRow['program']&&$programRow['actionRun']&&!isset($programRow['hash0']),'explicit run button only');
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','ALL',0,$programRow['hashRun']],'program-run'));
$programLog=json_decode($fake->GetWidgetDiagnostics(),true)['events'];
widgetCheck(end($programLog)['button']==='Morgen · Ausführen'&&end($programLog)['command']==='run','program action not misreported as all open');
widgetCheck(count($GLOBALS['nativeWidgetCalls'])===1&&$GLOBALS['nativeWidgetCalls'][0][2]==='run','widget executes diverse positions');
$GLOBALS['nativeWidgetCalls']=[];$GLOBALS['widgetBlindConfig']=$detailCfg;$clearRate();
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','OG',1,$token],'wrong-detail-floor'));
widgetCheck($GLOBALS['nativeWidgetCalls']===[],'wrong floor rejected');
$clearRate();
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','EG',1,$token],'detail-do'));
widgetCheck($GLOBALS['nativeWidgetCalls']===[[800,$getTree['commands'][$token]['group'],'close']],'exact single scope dispatched once');
$clearRate();$fake->props['WidgetBlindDetailActions']=false;
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','EG',1,$token],'detail-revoked'));
widgetCheck(count($GLOBALS['nativeWidgetCalls'])===1,'detail opt-out blocks cached token');
$clearRate();$fake->props['WidgetRule_blinds_KG_1']='eg_close';$scriptCount=count($GLOBALS['widgetScriptCalls']);
$fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','KG',1,$r['hash']],'old-cellar'));
widgetCheck(count($GLOBALS['nativeWidgetCalls'])===1&&count($GLOBALS['widgetScriptCalls'])===$scriptCount,'legacy cellar button denied');
$fake->props['WidgetBlindDetailActions']=true;
$fake->SetWidgetDeviceLayout($id['key'],'large');
$d=json_decode($fake->attr['WidgetDevices'],true)[$id['key']];
widgetCheck($d['blindLayout']==='large'&&$d['approved'],'per-Echo display preference preserves approval');
$fake->SetWidgetDeviceLayout($id['key'],'invalid');
widgetCheck(json_decode($fake->attr['WidgetDevices'],true)[$id['key']]['blindLayout']==='large','invalid display rejected');
$snapshot=(new ReflectionMethod($fake,'widgetSnapshot'))->invoke($fake,'blinds',$ctx,$d);
widgetCheck($snapshot['layout']==='large','per-Echo snapshot contains selected layout');
$fake->SetWidgetDeviceLayout($id['key'],'inherit');
widgetCheck(!isset(json_decode($fake->attr['WidgetDevices'],true)[$id['key']]['blindLayout']),'inherit removes override');
$clearRate();
foreach([3=>'middle',4=>'vent',5=>'stop'] as $idx=>$scene){
    $hash=$getTree['pages'][$roomPage]['rows'][0]['hash'.$idx];
    widgetCheck($hash!=='','extended event token');
    if($idx!==5)$clearRate(); // Stop follows the vent action immediately.
    $fake->HandleWidgetEvent($req(['iahWidgetV1','blinds','rule','EG',$idx,$hash],'extended-'.$scene));
    widgetCheck(end($GLOBALS['nativeWidgetCalls'])[2]===$scene,'extended scene exact dispatch '.$scene);
}
echo "PASS detailed widget event handoff and permission gates\n";

$GLOBALS['widgetCentralInstances']=[];$GLOBALS['widgetBlindInstances']=[];
echo "PASS Alexa widgets: pairing, safe diagnostics, native module preparation and disarm\n";

 
// Evaluate the actual deployed Action block, not a duplicate implementation.
const IAH_MODULE_GUID='{F528D4D0-5729-4315-AE88-9BBABDBD0392}';
function iah_resolve_instance_from_object(int $objectId): int {
    return [19010=>19000,19011=>19000,19012=>19999,19110=>19100][$objectId]??0;
}
function IAH_HandleWidgetEvent(int $id,string $json):string {
    $GLOBALS['gatewayWidgetCalls'][]=[$id,json_decode($json,true)];return '{}';
}
class TestVerifiedWidgetRequest {
    public function __construct(private int $id){}
    public function GetWidgetActionScriptId():int{return $this->id;}
}
$actionSource=file_get_contents(__DIR__.'/../IPSAlexaHaussteuerung/resources/action_entry.php');
$begin='// IAH_WIDGET_V1_BEGIN';$end='// IAH_WIDGET_V1_END';
$start=strpos($actionSource,$begin);$finish=strpos($actionSource,$end);
widgetCheck($start!==false&&$finish>$start,'deployed widget block located');
$block=substr($actionSource,$start,$finish-$start);
$ingress=static function($request,$rawData,$instanceId)use($block){return eval($block);};
$GLOBALS['widgetGatewayOwners']=[19000,19100];$GLOBALS['gatewayWidgetCalls']=[];
$pairEnvelope=['request'=>['type'=>'Alexa.Presentation.APL.UserEvent','arguments'=>['iahWidgetV1','blinds','pair']]];
$installEnvelope=['request'=>['type'=>'Alexa.DataStore.PackageManager.UsagesInstalled']];
$ingress(new stdClass(),$pairEnvelope,19000);
$ingress(new TestVerifiedWidgetRequest(0),$pairEnvelope,19000);
$ingress(new TestVerifiedWidgetRequest(19011),$pairEnvelope,19000);
$ingress(new TestVerifiedWidgetRequest(19012),$pairEnvelope,19000);
widgetCheck($GLOBALS['gatewayWidgetCalls']===[],'missing provenance, unrelated local script and foreign owner denied');
$ingress(new TestVerifiedWidgetRequest(19010),$installEnvelope,0);
$ingress(new TestVerifiedWidgetRequest(19110),$pairEnvelope,19000);
widgetCheck($GLOBALS['gatewayWidgetCalls']===[[19000,$installEnvelope],[19100,$pairEnvelope]],'sessionless install/pair routed to exact verified owner even with two instances');
widgetCheck(str_contains(file_get_contents(__DIR__.'/../IPSAlexaHaussteuerung/module.php'),'2099c1d81722b7fe133864bf51eda17667a08cdd825d46f4cad61bafe202a2ba'),'Build 52/53 block allowed for managed migration');
echo "PASS Patami verified action routing: sessionless callbacks, exact module owner, offline denial\n";
