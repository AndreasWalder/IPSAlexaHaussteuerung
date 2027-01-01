<?php
declare(strict_types=1);
require __DIR__.'/test_build126.php';

$s=['name'=>'Gang Nacht','period'=>'night','trigger'=>'power','lamps'=>[['target'=>'w']]]+IAHDynamicScenes126::DEFAULTS;
$t=['w'=>['feeds'=>[5=>0,7=>0],'ids'=>['power'=>1],'instance'=>900]];
$values=[5=>['available'=>true,'value'=>false,'updated'=>1000,'changed'=>0],
    7=>['available'=>true,'value'=>false,'updated'=>1000,'changed'=>0]];
$read=static function($id)use(&$values){return $values[$id]??['available'=>false];};
$input=static function()use(&$s,&$t,$read){return IAHDynamicScenes126::powerInputs127($s,$t,$read);};
ok126($input()['powerToken']===0,'known off at baseline');
$values[5]['value']=true;$values[5]['changed']=1001;
ok126($input()['powerToken']===0,'only one shared supply on is not a valid trigger');
$values[7]['value']=true;$values[7]['changed']=1002;
$inputs=$input();
ok126($inputs['powerToken']===1002&&count($inputs['powerSources'])===2,'both shared supplies ready');
ok126($cls::trigger($s,$inputs+['mode'=>'night'],1003)===[1002,true],'power at night');
ok126($cls::trigger($s,$inputs+['mode'=>'day'],1003)===[1002,false],'power at day blocked');
$s['period']='day';
ok126($cls::trigger($s,$inputs+['mode'=>'day'],1003)===[1002,true],'same trigger with day profile');
$s['period']='any';
ok126($cls::trigger($s,$inputs+['mode'=>'day','motion'=>false],1003)===[1002,false],'optional presence remains additional requirement');
ok126($cls::powerEdge127(null,1002,true)===[false,1002],'no startup activation');
ok126($cls::powerEdge127(0,1002,true)===[true,1002],'rising edge');
ok126($cls::powerEdge127(1002,0,false)===[false,1002],'falling edge');
ok126($cls::powerEdge127(1002,1002,true)===[false,1002],'no repeat if mode changes or telegram repeated');
ok126($cls::powerEdge127(1002,1004,false)===[false,1004],'wrong period consumes event');
ok126($cls::powerEdge127(1004,1005,true)===[true,1005],'next rising edge triggers');
$s['powerTrigger']=5;
ok126($input()['powerToken']===1001&&count($input()['powerSources'])===1,'manual feedback source overrides auto detection');
$values[5]=['available'=>false];
reject126($input,'unknown trigger source blocked');

function IPS_SemaphoreEnter($n,$ms){return true;}
function IPS_SemaphoreLeave($n){}
function IPS_ScriptExists($id){return in_array($id,[100,101]);}
function IPS_InstanceExists($id){return $id===900;}
function IPS_GetInstanceListByModuleID($id){return $id==='{0AD6D448-0E89-4F15-AC66-2B6698E5AA60}'?[900]:[];}
function IPS_GetProperty($id,$name){return $name==='RoomsCatalogScriptID'?100:101;}
function IPS_GetScriptContent($id){return IAHLightingCatalog::encode(['global'=>[]]);}
class EditMock127 {
    use IAHSceneRuntime126;
    public int $InstanceID=333;
    public bool $enabled=true;
    public function ReadPropertyBoolean($n){return $this->enabled;}
    public function ReadPropertyInteger($n){return 100;}
    public function ReadAttributeString($n){return '{}';}
    public function WriteAttributeString($n,$v){throw new RuntimeException('Unexpected write');}
}
$editMock=new EditMock127;
$calls=[];
ok126(str_contains($editMock->TestEditScene127(900,'a','stale'),'EDIT geändert')&&!$calls,'stale EDIT hash rejects test without device action');
ok126(str_contains($editMock->TestEditScene127(901,'a','stale'),'Konfigurator nicht gefunden')&&!$calls,'unknown editor rejected');
$editMock->enabled=false;
ok126(str_contains($editMock->TestEditScene127(900,'a','stale'),'zuerst freigeben')&&!$calls,'central permission required');
