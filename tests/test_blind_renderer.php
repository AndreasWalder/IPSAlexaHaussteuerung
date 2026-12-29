<?php
declare(strict_types=1);
// Run each case in a fresh process, like IPS_RunScriptWaitEx.
$scenario=$argv[1];
$calls=[];
function IPS_GetScriptFile($id){return $GLOBALS['fixture'];}
function IPS_GetInstanceListByModuleID($id){return [40];}
function IJS_VisualRoutes($id,$catalog){
    return json_encode([20090=>['control'=>43,'feedback'=>23,'office'=>false],21=>['control'=>42,'feedback'=>22,'office'=>false,
        'windHold'=>in_array($GLOBALS['scenario'],['blocked','stop'],true)?'Die Windwartezeit läuft noch.':'']]);
}
function IJS_NamedSceneRoutes($id,$catalog){return json_encode([['program'=>in_array($GLOBALS['scenario'],['program','preview'],true),'title'=>'Abend','group'=>'NAMED:'.str_repeat('a',64)]]);}
function IJS_ExecuteScene($id,$group,$scene){
    $GLOBALS['calls'][]=[$id,$group,$scene];
    return '2 Aufträge vorgemerkt (noch nicht bestätigt).';
}
function IPS_VariableExists($id){return true;}
function IPS_GetParent($id){return 40;}
function IPS_LogMessage($tag,$message){}
function IPS_GetKernelDir(){return sys_get_temp_dir().'/';}
function GetValue($id){return $id===1?true:35;}
function RequestAction($id,$v){
    $GLOBALS['calls'][]=[$id,$v];
    if($GLOBALS['scenario']==='warning')trigger_error('controller rejected',E_USER_WARNING);
    return true;
}
function IPS_RunScriptWaitEx($id,$params){
    $GLOBALS['calls'][]=$id;
    return 'Warning: broken output';
}
if($scenario==='invalid'){
    $_IPS=['payload'=>json_encode(['route'=>'jalousie','S'=>['RENDER_JALOUSIE'=>99]])];
    ob_start();
    require __DIR__.'/../IPSAlexaHaussteuerung/resources/renderers/Route_allRenderer.php';
    $response=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
    if(empty($response['ok'])||!str_contains($response['data']['speech'],'Rückmeldung')||$calls!==[99])
        throw new RuntimeException('invalid response must not trigger a retry');
    return;
}
$fixture=tempnam(sys_get_temp_dir(),'blind');
file_put_contents($fixture,'<?php return '.var_export(['wintergarten'=>['floor'=>'EG','domains'=>['jalousie'=>[
    'door'=>['title'=>'Wintergarten Tür','wert'=>20090,'lesen'=>23]]]],'kueche'=>['floor'=>'EG','domains'=>['jalousie'=>[
    'fenster'=>['title'=>'Küche Fenster','wert'=>21,'lesen'=>22]]]]],true).';');
$_IPS=['payload'=>json_encode(['CFG'=>['actions_vars'=>['jalousie_steuern'=>1],'script'=>['ROOMS_CATALOG'=>2]],
    'action'=>'mit automatisch','args1'=>$scenario==='stop'?'stop':'schließen',
    'args2'=>'jalousie.kueche.fenster','aplSupported'=>true])];
if(in_array($scenario,['door','ambiguous','named'],true)){
    $request=json_decode($_IPS['payload'],true);
    if($scenario==='door')$request['args2']='jalousie.wintergarten.door';
    else{
        unset($request['args1'],$request['args2']);
        $request['action']='schließen';$request['room']='Wintergarten';
        if($scenario==='named')$request['object']='Tür';
    }
    $_IPS['payload']=json_encode($request);
}
if(in_array($scenario,['central','expired','program','preview'],true)){
    $request=json_decode($_IPS['payload'],true);
    if($scenario==='program')$request['args1']='jalousie.run';
    $namedId='szene.ijs_'.hash('sha256','40|NAMED:'.str_repeat('a',64));
    $request['args2']=$namedId.($scenario==='expired'?'x':'');
    $_IPS['payload']=json_encode($request);
}
ob_start();
try{require __DIR__.'/../IPSAlexaHaussteuerung/resources/renderers/RenderJalousie.php';}
finally{unlink($fixture);}
$result=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
if(in_array($scenario,['door','ambiguous','named'],true)){
    if($calls!==($scenario==='ambiguous'?[]:[[43,100]]))throw new RuntimeException('winter door selection '.$scenario);
    return;
}
if(isset($namedId)){
    if(in_array($scenario,['program','preview'],true)){
        if($result['apl']['doc']['type']!=='APL'||$calls!==($scenario==='preview'?[]:[[40,'NAMED:'.str_repeat('a',64),'run']]))throw new RuntimeException('preview and execute');
        return;
    }
    $listed=$result['apl']['ds']['imageListData']['scenes'];
    if($listed[0]['title']!=='Abend'||$listed[0]['id']!==$namedId||$calls!==($scenario==='expired'?[]:[[40,'NAMED:'.str_repeat('a',64),'close']]))
        throw new RuntimeException('Alexa named scenes');
    return;
}
$expected=match($scenario){'blocked'=>'Windwartezeit','ready'=>'schließt','warning'=>'nicht bestätigt','stop'=>'stop'};
if(!str_contains($result['speech'],$expected)||empty($result['apl']['ds']['imageListData']['rows'])
    ||$calls!==($scenario==='blocked'?[]:[[42,$scenario==='stop'?999:100]]))
    throw new RuntimeException(json_encode([$scenario,$calls,$result['speech']]));
