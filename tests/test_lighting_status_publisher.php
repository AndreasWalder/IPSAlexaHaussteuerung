<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/LightingStatusPublisher.php';
function ensure(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
function reject(callable $fn,string $message):void {try {$fn();} catch(RuntimeException $e){return;} throw new RuntimeException($message);}
$metadata=[3=>['VariableType'=>0,'VariableAction'=>9,'VariableCustomAction'=>1],4=>['VariableType'=>0],5=>['VariableType'=>0],6=>['VariableType'=>0,'VariableAction'=>0,'VariableCustomAction'=>1]];
$config=['Address1'=>1,'Address2'=>4,'Address3'=>32,'Dimension'=>11,'CapabilityWrite'=>true,'Mapping'=>'[]'];
function IPS_VariableExists(int $id):bool{return isset($GLOBALS['metadata'][$id]);}
function IPS_GetVariable(int $id):array{return $GLOBALS['metadata'][$id];}
function IPS_GetParent(int $id):int{return 9;}
function IPS_InstanceExists(int $id):bool{return $id===9;}
function IPS_GetInstance(int $id):array{return ['ModuleInfo'=>['ModuleID'=>IAHLightingStatusPublisher::DPT1]];}
function IPS_GetObject(int $id):array{return ['ObjectIdent'=>'Value'];}
function IPS_GetConfiguration(int $id):string{return json_encode($GLOBALS['config']);}
$row=['ref'=>'group','ids'=>['status'=>3,'command'=>0],'rule'=>['statusMode'=>'all_on','statusSources'=>'4,5','statusOutputId'=>3,'statusPublishGA'=>'1/4/32']];
$target=IAHLightingStatusPublisher::target($row,[$row],[]);
ensure($target===['id'=>3,'ga'=>'1/4/32','instance'=>9],'exact dedicated DPT1 target');
reject(fn()=>IAHLightingStatusPublisher::target($row,[$row],[3=>true]),'active trigger blocked');
$command=['ref'=>'command','ids'=>['command'=>3],'rule'=>[]];
reject(fn()=>IAHLightingStatusPublisher::target($row,[$row,$command],[]),'catalog command blocked');
$cyclic=['ref'=>'other','rule'=>['statusMode'=>'all_on','statusSources'=>'3,5']];
reject(fn()=>IAHLightingStatusPublisher::target($row,[$row,$cyclic],[]),'feedback cycle blocked');
$config['Address2']=6;
reject(fn()=>IAHLightingStatusPublisher::target($row,[$row],[]),'mismatched non-status GA blocked');
$config['Address2']=4;$config['Dimension']=1;
reject(fn()=>IAHLightingStatusPublisher::target($row,[$row],[]),'DPT 1.001 not allowed');
$config['Dimension']=11;
$local=$row;$local['ids']['status']=6;$local['rule']['statusOutputId']=6;$local['rule']['statusPublishGA']='';
ensure(IAHLightingStatusPublisher::target($local,[$local],[])['instance']===0,'local output no action');
$local['rule']['statusOutputId']=3;$local['ids']['status']=3;
reject(fn()=>IAHLightingStatusPublisher::target($local,[$local],[]),'local output with action blocked');
ensure(IAHLightingStatusPublisher::value(['available'=>true,'value'=>false,'quality'=>'derived_feedback','updated'=>2,'partial'=>true])===false,'partial group publishes all-on false');
ensure(IAHLightingStatusPublisher::value(['available'=>true,'value'=>true,'quality'=>'command_estimate','updated'=>2])===null,'never publish command estimate');
ensure(IAHLightingStatusPublisher::value(['available'=>true,'value'=>true,'quality'=>'value_estimate','updated'=>2])===true,'explicit shared dim value allowed locally');
ensure(!IAHLightingStatusPublisher::shouldSend($target,true,[],90,false),'disabled no KNX');
ensure(IAHLightingStatusPublisher::shouldSend($target,true,[],90,true),'initial explicit publication');
ensure(!IAHLightingStatusPublisher::shouldSend($target,true,['id'=>3,'ga'=>'1/4/32','value'=>true,'at'=>40,'ok'=>true],90,true),'unchanged no repeat');
ensure(!IAHLightingStatusPublisher::shouldSend($target,true,['id'=>3,'ga'=>'1/4/32','value'=>true,'at'=>80,'ok'=>false],90,true),'failed send throttled');
$writeCalls=[];
$values=[3=>false,6=>false];
$metadata[3]['VariableUpdated']=0;
$metadata[6]['VariableUpdated']=0;
function GetValue(int $id): bool {return $GLOBALS['values'][$id];}
function SetValueBoolean(int $id,bool $value): bool {
    $GLOBALS['writeCalls'][]=$id;
    if($id===3||!empty($GLOBALS['rejectWrite'])) {
        trigger_error('Variable is marked as read-only and cannot be changed',E_USER_WARNING);
        return false;
    }
    $GLOBALS['values'][$id]=$value;
    $GLOBALS['metadata'][$id]['VariableUpdated']=1;
    return true;
}
ensure(!IAHLightingStatusPublisher::updateLocal($target,true),'KNX preview must not write read-only variable');
ensure(!IAHLightingStatusPublisher::updateLocal($target,false),'KNX cache never written directly even after send');
ensure($writeCalls===[],'no SetValue calls for KNX');
$localTarget=['id'=>6,'ga'=>'','instance'=>0];
ensure(IAHLightingStatusPublisher::updateLocal($localTarget,true),'local status updated');
ensure(!IAHLightingStatusPublisher::updateLocal($localTarget,true),'unchanged local status not updated');
ensure($writeCalls===[6],'only local boolean written');
$rejectWrite=true;
reject(fn()=>IAHLightingStatusPublisher::updateLocal($localTarget,false),'read-only local status diagnosed');
ensure($values[6]===true,'failed write does not update local value');
echo "Lighting status publisher guard tests passed.\n";

class IPSModule
{
    public string $failAt='LastSent';
    public array $writes=[];
    public function ReadPropertyBoolean($key){return true;}
    public function ReadAttributeString($key){return $key===$this->failAt?false:'{}';}
    public function SetValue($key,$value){$this->writes[$key]=$value;}
    public function GetIDForIdent($key){return 0;}
}
function IPS_SemaphoreEnter($name,$timeout){++$GLOBALS['locks'];return true;}
function IPS_SemaphoreLeave($name){--$GLOBALS['locks'];}
function IPS_GetInstanceListByModuleID($id){return [];}
require_once __DIR__.'/../IPSLightingStatus/module.php';
$locks=0;
$timer=new IPSLightingStatus();
$handler=static function(){throw new RuntimeException('unexpected warning');};
set_error_handler($handler);
foreach(['LastSent','SmartVariables'] as $name){
    $timer->failAt=$name;
    $timer->Tick();
    ensure(!$timer->writes&&$locks===0,'detached attribute must preserve report and release lock');
}
ensure(set_error_handler($handler)===$handler,'previous handler restored');
restore_error_handler();
restore_error_handler();
$timer->failAt='';
$timer->Tick();
ensure($locks===0&&str_contains($timer->writes['Summary'],'Genau eine aktive'),'normal validation resumes after reload');
echo "Lighting timer reload tests passed.\n";
