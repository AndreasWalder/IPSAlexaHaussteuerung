<?php
declare(strict_types=1);
// RenderLicht declares functions; each scenario runs in an isolated PHP process.
if(!isset($argv[1])) {
    foreach(['off','starting','offline','ready','zero','unknown_target','display','dim_disabled',
        'cached','feedback','feedback_one','feedback_wrong_action','feedback_unchanged','startup_config',
        'unknown_online','wrong_action','invalid_startup','dispatch_failure'] as $case) {
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($case),$code);
        if($code!==0) exit($code);
    }
    echo "Hue group renderer: all scenarios passed.\n";
    exit;
}
$case=$argv[1];$now=time();
$values=[11=>$case!=='off'&&$case!=='display',12=>false,22=>90,23=>true,31=>'connected',32=>$case==='offline'?'disconnected':($case==='unknown_online'?'unknown':'connected'),
    41=>true,42=>60,81=>true,82=>$case!=='dim_disabled'];
$objects=[11=>[101,0,'Value'],12=>[102,0,'Value'],22=>[203,1,'brightness'],23=>[203,0,'on'],
    31=>[301,3,'State'],32=>[302,3,'State'],41=>[201,0,'on'],42=>[202,1,'brightness'],
    81=>[1,0,'flag'],82=>[1,0,'flag']];
$modules=[101=>'KNX DPT 1',102=>'KNX DPT 1',201=>'HUE Light',202=>'HUE Light',203=>'HUE Grouped Light',301=>'HUE Zigbee Connectivity',302=>'HUE Zigbee Connectivity'];
$writes=[];
function checkRender(bool $ok,string $label):void {if(!$ok) throw new RuntimeException($label);}
function IPS_VariableExists(int $id):bool{return isset($GLOBALS['objects'][$id]);}
function IPS_InstanceExists(int $id):bool{return isset($GLOBALS['modules'][$id]);}
function IPS_GetParent(int $id):int{return $GLOBALS['objects'][$id][0];}
function IPS_GetVariable(int $id):array{
    $case=$GLOBALS['case'];$now=$GLOBALS['now'];
    $short=in_array($case,['starting','feedback','feedback_one','feedback_wrong_action','feedback_unchanged'],true);
    $cycle=$now-($short?10:60);
    $old=in_array($case,['starting','cached','feedback','feedback_one','feedback_wrong_action','feedback_unchanged','startup_config'],true);
    $changed=$cycle-30;$updated=$now-5;$action=$id===22?203:0;$custom=0;
    if($id===11) {$changed=$cycle;$updated=$now-1;}
    if(in_array($id,[31,32],true)) {
        $updated=$old&&($case!=='starting'||$id===32)?$cycle-30:$now-5;
        $changed=$updated;
    }
    if(in_array($id,[41,42],true)) {
        $action=$id===41?201:202;
        $changed=$cycle-30;$updated=$cycle-30;
        if(in_array($case,['feedback','feedback_one','feedback_wrong_action','feedback_unchanged'],true)&&
            ($case!=='feedback_one'||$id===41)) {
            $updated=$now-3;
            if($case!=='feedback_unchanged') $changed=$updated;
        }
        if($case==='feedback_wrong_action'&&$id===42)$custom=7;
    }
    if($case==='wrong_action'&&$id===22)$action=0;
    return ['VariableType'=>$GLOBALS['objects'][$id][1],'VariableChanged'=>$changed,
        'VariableUpdated'=>$updated,'VariableAction'=>$action,'VariableCustomAction'=>$custom];
}
function IPS_GetObject(int $id):array{return ['ObjectIdent'=>$GLOBALS['objects'][$id][2]];}
function IPS_GetInstance(int $id):array{return ['ModuleInfo'=>['ModuleName'=>$GLOBALS['modules'][$id]],'ConnectionID'=>401];}
function IPS_GetInstanceListByModuleID(string $id):array{return [301,302];}
function IPS_GetConfiguration(int $id):string{return json_encode(['DeviceID'=>in_array($id,[201,301],true)?'one':'two']);}
function IPS_GetChildrenIDs(int $id):array{return array_keys(array_filter($GLOBALS['objects'],static fn($v)=>$v[0]===$id));}
function GetValue(int $id):mixed{return $GLOBALS['values'][$id]??null;}
function IPS_LogMessage(string $tag,string $text):void{$GLOBALS['logs'][]=$text;}
function IPS_Sleep(int $ms):void{}
function iah_renderer_action_dispatch(int $id,string $source):Closure {
    return static function(string $op,int $id,mixed $value):bool {
        $GLOBALS['writes'][]=[$op,$id,$value];
        if($GLOBALS['case']==='dispatch_failure')return false;
        $GLOBALS['values'][$id]=$value;return true;
    };
}
$catalog=['kueche'=>['display'=>'Küche','floor'=>'EG','domains'=>['licht'=>[
    'switches'=>['theke'=>['title'=>'Theke','entityId'=>'light.theke','state'=>11,'toggle'=>12,'lighting'=>['hueConsumers'=>'201,202',
        'hueStartupSeconds'=>$case==='startup_config'?90:($case==='invalid_startup'?0:45)]]],
    'dimmers'=>['theke_hue_dimmen'=>['title'=>'Theke dimmen','entityId'=>'dim.theke','pairedSwitch'=>'light.theke','value'=>22,'set'=>22,'state'=>11,'hueGroupInstance'=>203]]
]]]];
$in=['roomsCatalog'=>$catalog,'CFG'=>['actions_vars'=>['licht_switches'=>81,'licht_dimmers'=>82]],'aplSupported'=>true,'logBasic'=>false,'logVerbose'=>false];
if($case!=='display') {
    $in['number']=$case==='zero'?0:40;$in['device']=$case==='unknown_target'?'dim.anrichte':'dim.theke';$in['room']='Küche';
}
$_IPS=['payload'=>json_encode($in)];
ob_start();include __DIR__.'/../IPSAlexaHaussteuerung/resources/renderers/RenderLicht.php';$out=ob_get_clean();
$r=json_decode($out,true,512,JSON_THROW_ON_ERROR);
$blocked=['off'=>'supply_off','starting'=>'startup_wait','offline'=>'not_connected',
    'feedback_one'=>'startup_wait','feedback_wrong_action'=>'startup_wait','feedback_unchanged'=>'startup_wait',
    'startup_config'=>'startup_wait','unknown_online'=>'not_connected','wrong_action'=>'invalid_brightness_action',
    'invalid_startup'=>'invalid_startup','unknown_target'=>'','dim_disabled'=>''];
if(array_key_exists($case,$blocked)) {
    checkRender($writes===[]&&$r['speech']!=='',$case.': blocked dim request');
    if($blocked[$case]!=='') {
        $log=implode("\n",$GLOBALS['logs']??[]);
        checkRender(str_contains($log,'HueDim.error')&&str_contains($log,'"reason":"'.$blocked[$case].'"'),
            'Specific refusal reason captured');
        if($case!=='off')checkRender(!str_contains($r['speech'],'zuerst die Lichtversorgung einschalten'),
            'Do not falsely tell user to turn on confirmed KNX supply');
    }
} elseif($case==='display') {
    $ds=$r['apl']['ds']['imageListData'];
    checkRender($writes===[]&&$ds['switchItems'][1]['isOn']===false&&$ds['dimItems'][1]['value']==0,'unpowered group ignores cached brightness');
} elseif($case==='dispatch_failure') {
    checkRender($writes===[['RequestAction',22,40]]&&$r['speech']!=='','One attempted native brightness action, no retry');
    checkRender(str_contains(implode("\n",$GLOBALS['logs']??[]),'brightness_dispatch_failed'),'Dispatch failure captured');
} else {
    $ds=$r['apl']['ds']['imageListData'];
    checkRender($writes===[['RequestAction',22,$case==='zero'?0:40]],'only one native group brightness action');
    checkRender($ds['switchItems'][1]['isOn']===true,'KNX supply remains on, even with zero brightness');
    $expected=match($case){'cached'=>'cached_connected_after_startup','feedback'=>'cached_connected_with_light_activity',default=>'current_connectivity'};
    $log=implode("\n",$GLOBALS['logs']??[]);
    checkRender(str_contains($log,'HueDim.ready')&&str_contains($log,'"reason":"'.$expected.'"'),'Manual readiness reason captured');
}
echo $case." OK\n";
