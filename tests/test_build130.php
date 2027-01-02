<?php
declare(strict_types=1);
require __DIR__.'/../libs/DynamicScenes126.php';
require __DIR__.'/../RoomsCatalogConfigurator/libs/SceneForm128.php';
function ok(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);echo "OK $why\n";}
function reject(callable $fn,string $why):void{try{$fn();}catch(RuntimeException $e){ok(true,$why);return;}throw new RuntimeException($why);}
$instances=[100=>['module'=>'{6324AC4A-330C-4CB2-9281-12EECB450024}','name'=>'Treppenhaus Grouped Light'],
    200=>['module'=>'{53C7BFDF-C0CE-4837-82E3-654FAF7126FB}','name'=>'Treppenhaus Miami Scene'],
    300=>['module'=>'{00000000-0000-0000-0000-000000000001}','name'=>'Fremdmodul']];
$vars=[101=>[100,'on',0,'~Switch'],102=>[100,'brightness',1,'~Intensity.100'],103=>[100,'color',1,'~HexColor'],
    104=>[100,'color_temperature',1,'PhilipsHUE.ColorTemperature'],105=>[100,'transition',1,'PhilipsHUE.Transition'],
    106=>[100,'unrelated',1,'~Intensity.100'],201=>[200,'scene',3,'PhilipsHUE.Scene']];
function IPS_InstanceExists($id){return isset($GLOBALS['instances'][$id]);}
function IPS_GetInstance($id){return ['ModuleInfo'=>['ModuleID'=>$GLOBALS['instances'][$id]['module']],'ConnectionID'=>400];}
function IPS_VariableExists($id){return isset($GLOBALS['vars'][$id]);}
function IPS_GetParent($id){return $GLOBALS['vars'][$id][0]??0;}
function IPS_GetName($id){return $GLOBALS['instances'][$id]['name']??'Variable';}
function IPS_GetObject($id){return ['ObjectIdent'=>$GLOBALS['vars'][$id][1]];}
function IPS_GetVariable($id){$v=$GLOBALS['vars'][$id];return ['VariableType'=>$v[2],'VariableAction'=>$v[0],'VariableCustomAction'=>0,'VariableProfile'=>$v[3],'VariableCustomProfile'=>''];}
function IPS_GetChildrenIDs($id){return array_keys(array_filter($GLOBALS['vars'],static fn($v)=>$v[0]===$id));}
function IPS_GetConfiguration($id){return '{"ResourceID":"resource-test"}';}
function IPS_VariableProfileExists($p){return $p==='PhilipsHUE.Scene';}
function IPS_GetVariableProfile($p){return ['Associations'=>[['Value'=>'activate','Name'=>'Aktivieren']]];}
$cls=IAHSceneInstance130::class;
$t=$cls::inspect(100);
ok(array_keys($t['ids'])===['power','dim','rgb','ct']&&$t['transition']===105,'Hue group detected by native ident, type and profile');
ok(array_keys($cls::capabilities($t))===['on','off','dim','rgb','ct'],'only supported actions');
reject(fn()=>$cls::inspect(300),'arbitrary profile cannot grant foreign module actions');
reject(fn()=>$cls::target(100,'',false,[],[]),'explicit confirmation before new direct binding');
[$key,$target]=$cls::target(100,'',true,[],[]);
ok($key==='i100:external'&&$target['feeds']===[],'external supply is not switched');
[$known,$preferred]=$cls::target(100,'',false,[],['n100'=>$target]);
ok($known==='n100','existing verified catalog target takes precedence');
$form=[['uid'=>'','instancePick'=>100,'instanceConfirmed'=>true,'supplyRef'=>'','type'=>'rgb','percent'=>45,'color'=>0xff4400,'transitionMs'=>500]];
$lamps=RCCSceneForm128::saveLamps($form,[],[],[]);
$l=reset($lamps);
ok($l['target']===$key&&$l['instancePick']===100&&$l['signature']===$target['signature'],'selected instance is persisted in EDIT scene');
$s=['name'=>'Gang','lamps'=>$lamps]+IAHDynamicScenes126::DEFAULTS;
$plan=IAHDynamicScenes126::plan($s,[$key=>$target],true);
ok($plan['writes']===[105=>500,101=>true,102=>45,103=>0xff4400],'profile-specific RGB, brightness and transition plan');
$bad=$s;$bad['lamps'][array_key_first($lamps)]['offAfter']=20;
reject(fn()=>IAHDynamicScenes126::plan($bad,[$key=>$target],true),'new unknown group cannot receive delayed OFF');
[$key,$target]=$cls::target(200,'',true,[],[]);
$s=['name'=>'Miami','lamps'=>[['target'=>$key,'signature'=>$target['signature'],'type'=>'hueScene','percent'=>0]]]+IAHDynamicScenes126::DEFAULTS;
ok(IAHDynamicScenes126::plan($s,[$key=>$target],true)['writes']===[201=>'activate'],'Hue scene uses documented activation association');
$target['protect']=true;reject(fn()=>IAHDynamicScenes126::plan($s,[$key=>$target],true),'protected Hue scene auto blocked');
