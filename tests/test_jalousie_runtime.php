<?php
declare(strict_types=1);
// Minimal Symcon API mock. No actual devices and no network.
class IPSModule
{
    public int $InstanceID=800;
    public array $props=[],$attrs=[],$values=[],$buffers=[],$timers=[];
    public function Create(){}
    public function ApplyChanges(){}
    public function RegisterPropertyBoolean($n,$v){$this->props[$n]=$v;}
    public function RegisterPropertyInteger($n,$v){$this->props[$n]=$v;}
    public function RegisterPropertyFloat($n,$v){$this->props[$n]=$v;}
    public function RegisterPropertyString($n,$v){$this->props[$n]=$v;}
    public function RegisterAttributeString($n,$v){$this->attrs[$n]=$v;}
    public function ReadPropertyBoolean($n){return $this->props[$n];}
    public function ReadPropertyInteger($n){return $this->props[$n];}
    public function ReadPropertyFloat($n){return $this->props[$n];}
    public function ReadPropertyString($n){return $this->props[$n];}
    public function WriteAttributeString($n,$v){$this->attrs[$n]=$v;}
    public function ReadAttributeString($n){return $this->attrs[$n];}
    public function RegisterVariableString($n,...$rest){$this->values[$n]='';}
    public function RegisterVariableBoolean($n,...$rest){$this->values[$n]=false;}
    public function GetIDForIdent($n){if(!empty($GLOBALS['batchTest']))return $GLOBALS['controls'][$n]??=110000+count($GLOBALS['controls']);return 9002;}
    public function RegisterVariableInteger($n,...$rest){$this->values[$n]=0;return 9002;}
    public function EnableAction($n){}
    public function RegisterTimer($n,$v,$script){$this->timers[$n]=$v;}
    public function SetTimerInterval($n,$v){$this->timers[$n]=$v;}
    public function SetValue($n,$v){$this->values[$n]=$v;}
    public function GetValue($n){return $this->values[$n];}
    public function SetBuffer($n,$v){$this->buffers[$n]=$v;}
    public function GetBuffer($n){return $this->buffers[$n]??'';}
    public function ReloadForm(){return true;}
}
require_once __DIR__.'/../IPSJalousieSteuerung/module.php';

$now=time();$boot=123;$calls=[];$module=new IPSJalousieSteuerung();
$catalog= <<<'SRC'
<?php
return ['raum'=>['display'=>'Test','domains'=>['jalousie'=>['fenster'=>['title'=>'Fenster','wert'=>101,'ai'=>['variables'=>['action'=>101,'position'=>203]]]]]]];
SRC;
$script= <<<'SRC'
<?php
$Position_schreiben=201;
$Position_lesen=203;
$SchrittStop=202;
$Lamelle_schreiben=204;
if($_IPS['VALUE']==999){RequestAction($SchrittStop,true);return;}
elseif($_IPS['VALUE']==0){RequestAction($Position_schreiben,0);return;}
elseif($_IPS['VALUE']==888){RequestAction($Position_schreiben,100);RequestAction($Lamelle_schreiben,45);return;}
elseif($_IPS['VALUE']==100){RequestAction($Position_schreiben,100);return;}
SRC;
$shade= <<<'SRC'
<?php
if($_IPS['VALUE']==1){RequestAction(101,888);return;}
if($_IPS['VALUE']==2){RequestAction(101,100);return;}
SRC;
$vals=[101=>0,102=>0,201=>0,202=>false,203=>0,204=>0,701=>3.0,702=>4.0,703=>false,704=>true,705=>true,706=>false];
$updated=array_fill_keys(array_keys($vals),$now-1);
function IPS_VariableProfileExists($n){return true;}
function IPS_SetVariableProfileValues(...$args){}
function IPS_SetVariableProfileAssociation(...$args){}
function KNX_RequestStatus($instance){$GLOBALS['blindReads'][]=$instance;return true;}
function IPS_GetKernelStartTime(){return $GLOBALS['boot'];}
function IPS_GetInstanceListByModuleID($id){if($id===IAHJalousieCore::DPT5&&isset($GLOBALS['slatInstances']))return $GLOBALS['slatInstances'];return $id===IAHJalousieCore::MODULE?[800]:($id===IAHHouseMode::MODULE?($GLOBALS['centralInstances']??[]):[]);}
function IPS_ScriptExists($id){if(isset($GLOBALS['digests'][$id]))return true;return in_array($id,[500,501,502,17062,49140,26758,44513,53510,28628],true)||isset($GLOBALS["bridgeScripts"][$id]);}
function IPS_GetScriptContent($id){if(isset($GLOBALS['digests'][$id]))return '<?php';if(isset($GLOBALS['bridgeScripts'][$id]))return $GLOBALS['bridgeScripts'][$id];return match($id){500=>$GLOBALS['catalog'],501=>$GLOBALS['script'],17062=>'<?php $Position_lesen=19738; $Position_schreiben=15201; $SchrittStop=28776; $Lamelle_schreiben=14262;',502=>$GLOBALS['shade']};}
function IPS_VariableExists($id){return array_key_exists($id,$GLOBALS['vals']);}
function IPS_GetVariableList(){return array_keys($GLOBALS['vals']);}
function IPS_GetVariable($id){return ['VariableProfile'=>in_array($id,[52763,31520],true)?'~WindSpeed.kmh':'','VariableType'=>is_bool(GetValue($id))?0:(is_int(GetValue($id))?1:2),'VariableAction'=>isset($GLOBALS['fixtureObjects'],$GLOBALS['actions'][$id])?0:IPS_GetParent($id),'VariableCustomAction'=>$GLOBALS['actions'][$id]??match($id){101=>501,102=>502,46924,28160=>$GLOBALS["inputAction"]??0,default=>0},'VariableUpdated'=>$GLOBALS['updated'][$id],'VariableChanged'=>$GLOBALS['updated'][$id]];}
function IPS_HasChanges($id){return false;}
function IPS_GetParent($id){if(isset($GLOBALS['officeParents'][$id]))return $GLOBALS['officeParents'][$id];return $id<1000?$id+1000:0;}
function IPS_InstanceExists($id){if(isset($GLOBALS['fixtureObjects'],$GLOBALS['oldState'][$id]))return IPS_ObjectExists($id);return $id>=1000;}
function IPS_GetObject($id){return ['ObjectType'=>$GLOBALS['fixtureObjects'][$id][0]??0,'ObjectIdent'=>$GLOBALS['oldIdent'][$id]??''];}
function IPS_RequestAction($id,$key,$value){
    runtimeCheck($key==='ACTIVATED'&&$value===false,'only deactivate');
    $GLOBALS['vals'][$GLOBALS['oldAuto'][$id]]=false;
    $GLOBALS['oldState'][$id]=104;return true;
}
function IPS_GetInstance($id){if($id===49084)return ['InstanceStatus'=>102,'ModuleInfo'=>['ModuleName'=>'Froggit']];if(isset($GLOBALS['oldState'][$id]))return ['InstanceStatus'=>$GLOBALS['oldState'][$id],'ModuleInfo'=>['ModuleID'=>$GLOBALS['constants']['OLD_BLIND_MODULE']]];if(isset($GLOBALS['types'][$id]))return ['ConnectionID'=>321,'InstanceStatus'=>102,'ModuleInfo'=>['ModuleID'=>$GLOBALS['types'][$id]]];return ['InstanceStatus'=>102,'ModuleInfo'=>['ModuleID'=>in_array($id,[25297,1202,14588,15153],true)?IAHJalousieCore::DPT1:IAHJalousieCore::DPT5]];}
function IPS_GetConfiguration($id){if(isset($GLOBALS['cfgs'][$id]))return json_encode($GLOBALS['cfgs'][$id]);if(isset($GLOBALS['kga'][$id]))return json_encode(['Address1'=>2,'Address2'=>$GLOBALS['kga'][$id],'Address3'=>19,'Dimension'=>$id===25297?7:1,'CapabilityReceive'=>true,'CapabilityWrite'=>true]);if(isset($GLOBALS['officeGa'][$id]))return json_encode(['Address1'=>2,'Address2'=>$GLOBALS['officeGa'][$id],'Address3'=>0,'Dimension'=>$id===15153?3:1,'CapabilityReceive'=>true,'CapabilityWrite'=>true]);if($id===900)return json_encode($GLOBALS['centralCfg']);return json_encode(['Address1'=>2,'Address2'=>($id-1200)%8,'Address3'=>($id-1000)%256,'Dimension'=>$id===1202?7:1,'CapabilityReceive'=>true,'CapabilityWrite'=>true]);}
function IPS_GetName($id){return match($id){102=>'Beschattung',1201=>'EG Test Jalousie Position schreiben',default=>'Test'};}
function GetValue($id){return $GLOBALS['vals'][$id];}
function IPS_GetObjectIDByIdent($ident,$id){return $id===900&&$ident==='Report'?910:false;}
function IPS_SetProperty($id,$key,$value){if(isset($GLOBALS['oldState'][$id])){
    runtimeCheck($key==='SlatsLevelID','only optional slat binding');$GLOBALS['cfgs'][$id][$key]=$value;return;
}$GLOBALS['module']->props[$key]=$value;}
function IPS_GetProperty($id,$key){return $GLOBALS['module']->props[$key];}
function IPS_ApplyChanges($id){if(isset($GLOBALS['oldState'][$id])){
    $GLOBALS['oldState'][$id]=$GLOBALS['cfgs'][$id]['SlatsLevelID']?218:($id===($GLOBALS['failOld']??0)?203:104);return;
}$GLOBALS['module']->ApplyChanges();}
function IPS_SemaphoreEnter($name,$time){return true;}
function IPS_SemaphoreLeave($name){}
function RequestAction($id,$value){$GLOBALS['calls'][]=[$id,$value];return true;}
$count=0;
function runtimeCheck($ok,$label){global $count;++$count;if(!$ok)throw new RuntimeException('FAIL: '.$label);}
$module->Create();
runtimeCheck(!$module->props['ControlEnabled']&&!$module->props['Active'],'default inactive');
$module->props['CatalogScriptID']=500;
$module->props['Active']=true;
$module->props['DayStatusID']=705;$module->props['NightStatusID']=706;
$module->ApplyChanges();
runtimeCheck($module->timers['WindWatch']===10000,'wind monitor scheduled on activation');
$module->WindWatch();
runtimeCheck(str_contains($module->values['WindStatus'],'Vorschau')&&str_contains($module->values['WindStatus'],'Alarm'),'missing station holds without write');
runtimeCheck($calls===[],'active observation never writes');
runtimeCheck(count(json_decode($module->attrs['WindHistory'],true))===1,'same alarm logged only once');
$calm=['available'=>true,'value'=>0,'updated'=>2000];
$wait=IAHOfficeWind::evaluate([],$calm,$calm,50,40,180,2000);
runtimeCheck($wait['cause']==='startup'&&IAHOfficeWind::label($wait,2010)==='Windwartezeit 09:50','startup countdown');
$proof=$wait+['boot'=>123,'config'=>'same','output'=>'Vorschau'];
runtimeCheck(IAHOfficeWind::resume($proof,123,'same',$calm,$calm,2010)===$proof,'same samples preserve calm period');
foreach([[124,'same',$calm,2010],[123,'changed',$calm,2010],[123,'same',$calm,2030],[123,'same',['updated'=>1999]+$calm,2010],[123,'same',['value'=>55]+$calm,2010]] as [$b,$cfg,$sample,$at])
    runtimeCheck(IAHOfficeWind::resume($proof,$b,$cfg,$sample,$calm,$at)===[],'reset if continuity uncertain');
$fresh=['updated'=>2005,'value'=>2.88]+$calm;
$clear=['alarm'=>false,'reason'=>[],'since'=>0,'cause'=>'clear','remainingSeconds'=>null]+$proof;
foreach([$clear,$proof] as $previous){
    $restored=IAHOfficeWind::resume($previous,123,'same',$fresh,$calm,2010);
    runtimeCheck($restored===$previous,'new calm reading preserves prior monitor state');
    $next=IAHOfficeWind::evaluate($restored,$fresh,$calm,50,40,180,2010);
    runtimeCheck($next['alarm']===$previous['alarm']&&$next['since']===$previous['since'],'reload does not renew countdown');
    foreach([['value'=>40]+$fresh,['available'=>false]+$fresh,['updated'=>2011]+$fresh,['value'=>NAN]+$fresh] as $badGust)
        runtimeCheck(!IAHOfficeWind::resume($previous,123,'same',$fresh,$badGust,2010),'gust alarm or invalid data cannot restore');
}
$gap=IAHOfficeWind::evaluate($wait,$calm,$calm,50,40,180,2030);
runtimeCheck($gap['cause']==='monitor_gap'&&$gap['remainingSeconds']===600,'gap restarts wait');
$high=IAHOfficeWind::evaluate($gap,$calm,['value'=>42]+$calm,50,40,180,2040);
runtimeCheck($high['remainingSeconds']===null&&$high['reason']===['gust_alarm'],'no countdown during gust alarm');
$report=json_decode($module->GetReport(),true);
runtimeCheck($report['houseMode']==='day'&&$report['deviceActions']===0&&count($report['items'])===1,'passive report and central mode');
// Simulate an update both with and without Symcon's transient instance buffer.
$reload=clone $module;
$reload->props['WindMax']=50.0;$reload->props['GustMax']=40.0;
foreach([52763=>'windspeedmph',31520=>'windgustmph'] as $sensor=>$ident){
    $officeParents[$sensor]=49084;$oldIdent[$sensor]=$ident;$vals[$sensor]=2.0;$updated[$sensor]=time();
}
$reload->ApplyChanges();
$prior=json_decode($reload->GetBuffer('WindState'),true);
runtimeCheck($prior['cause']==='startup','cold start still waits');
$prior['since']=time()-601;
$reload->SetBuffer('WindState',json_encode($prior));
$reload->WindWatch();$reload->Tick();
foreach([false,true] as $loseBuffer){
    if($loseBuffer)unset($reload->buffers['WindState']);
    $reload->ApplyChanges();
    runtimeCheck(json_decode($reload->GetReport(),true)['officeWind']['cause']==='clear','quiet update remains released');
}
$vals[31520]=40.0;
$reload->WindWatch();
unset($reload->buffers['WindState']);
$vals[31520]=2.0;
$reload->ApplyChanges();
runtimeCheck(json_decode($reload->GetReport(),true)['officeWind']['alarm']&&$calls===[],'new gust overrides older calm report without sending');
foreach([52763,31520] as $sensor)unset($officeParents[$sensor],$oldIdent[$sensor],$vals[$sensor],$updated[$sensor]);
$module->ImportLegacy();
$rows=json_decode($module->props['Mappings'],true);
runtimeCheck(count($rows)===1&&$rows[0]['floor']==='EG'&&$rows[0]['shadeTilt']===45,'import source and floor');
runtimeCheck($rows[0]['legacyShadePolicy']==='shade'&&$module->props['LegacyShadeVariableID']===102,'legacy subset');
runtimeCheck(!$module->props['ControlEnabled']&&$calls===[],'import disarms');
try{$module->RequestAction('SceneEG',2);runtimeCheck(false,'denied action must throw');}catch(RuntimeException $e){runtimeCheck($calls===[],'denied action no write');}
$rows[0]['reviewed']=$rows[0]['legacyRetired']=$rows[0]['safetyVerified']=true;
$rows[0]['doorPolicy']='contact';$rows[0]['door']=703;$rows[0]['doorClosed']=false;
$rows[0]['lockPolicy']='feedback';$rows[0]['lock']=704;$rows[0]['lockClear']=true;
$module->props['Mappings']=json_encode($rows);
$module->props['WindID']=701;$module->props['GustID']=702;$module->props['WindMax']=15.0;$module->props['GustMax']=20.0;
$module->props['OwnershipConfirmed']=true;$module->props['ControlEnabled']=true;
$module->ApplyChanges();
$check=json_decode($module->SingleBlind($rows[0]['ref'],'check'),true);
runtimeCheck(($check['deviceActions']??1)===0,'individual preview no action');
runtimeCheck(str_contains($module->SingleBlind('unknown','approve'),'auswählen'),'reject unknown reference');
$savedCatalog=$catalog;
runtimeCheck(str_contains($module->SingleBlind($rows[0]['ref'],'approve'),'source_mismatch'),'missing floor route blocks approval');
$catalog=str_replace("'display'=>'Test'","'display'=>'Test','floor'=>'EG'",$catalog);
$officeParents=[59828=>14818,17756=>59828];$linkTarget=101;
$singleRef=$rows[0]['ref'];
$result=$module->SingleBlind($singleRef,'approve');
runtimeCheck(isset(json_decode($module->attrs['Approvals'],true)[$singleRef])&&!$calls,'single approval without movement '.$result);
$module->SingleBlind($singleRef,'revoke');
runtimeCheck(!json_decode($module->attrs['Approvals'],true)&&!$calls,'revoke single without movement');
$officeParents=[];$catalog=$savedCatalog;
$module->ReviewMappings();
$plan=json_decode($module->PlanScene('EG','close'),true);
runtimeCheck($plan['plan'][0]['blockers']===[],'valid reviewed manual preflight');
$module->RequestAction('SceneEG',2);
runtimeCheck($calls===[],'manual request deferred');
$vals[703]=true;$module->Dispatch();
runtimeCheck($calls===[],'door change after queue cancels');
$vals[703]=false;$module->RequestAction('SceneEG',2);
$module->Dispatch();
runtimeCheck($calls===[[201,100]],'one direct position command only');
$module->Dispatch();runtimeCheck(count($calls)===1,'not retried while waiting feedback');
$history=json_decode($module->attrs['CommandHistory'],true);
runtimeCheck(end($history)['result']==='command_sent','sent history');
$duplicate=clone $module;
$originalMove=json_decode($duplicate->GetBuffer('Queue'),true)[$singleRef];
$duplicate->ExecuteScene('DEVICE:'.$singleRef,'close');
$kept=json_decode($duplicate->GetBuffer('Queue'),true)[$singleRef];
runtimeCheck($kept['merged']===1&&$kept['batch']===$originalMove['batch']&&$kept['sentAt']===$originalMove['sentAt'],'same device goal keeps active floor deadline');
$duplicate->Dispatch();
runtimeCheck(count($calls)===1,'duplicate close does not cause a second write');
$delayed=clone $module;
$q=json_decode($delayed->GetBuffer('Queue'),true);
runtimeCheck($q[$singleRef]['waitSeconds']===120,'existing timeout raised while learning');
$q[$singleRef]['sentAt']=$q[$singleRef]['positionSent']=time()-125;
$q[$singleRef]['queued']=time()-126;
$delayed->SetBuffer('Queue',json_encode($q));
$delayed->Dispatch();
runtimeCheck(!json_decode($delayed->GetBuffer('Queue'),true)&&!empty(json_decode($delayed->GetBuffer('LateWatch'),true)),'timeout starts passive observation');
$replaced=clone $delayed;
$replaced->RequestAction('SceneEG',1);
runtimeCheck(!json_decode($replaced->GetBuffer('LateWatch'),true),'replacement cancels late attribution');
$vals[203]=100;$updated[203]=time();
$delayed->Tick();
$lateReport=json_decode($delayed->GetReport(),true);
runtimeCheck($lateReport['progress']['devices'][$singleRef]['state']==='feedback_late'&&count($calls)===1,'passive late confirmation without dispatch');
$updated[203]=time()+1;$module->Dispatch();
$history=json_decode($module->attrs['CommandHistory'],true);
runtimeCheck(end($history)['observed']['position']['value']===100,'observed feedback logged');
$module->Tick();
runtimeCheck(json_decode($module->GetReport(),true)['testOverview']['observed']===1,'fresh matching feedback counted');
$module->RequestAction('SceneEG',1);$boot++;
$module->Dispatch();runtimeCheck(count($calls)===1,'no stale queue replay after kernel restart');
$module->props['ControlEnabled']=false;$module->ApplyChanges();$module->Tick();
runtimeCheck(json_decode($module->GetReport(),true)['recentCommands']===$history,'history survives ApplyChanges');
runtimeCheck(count($calls)===1&&json_decode($module->GetReport(),true)['mode']==='analysis_only','new analysis stays passive');
$vals[706]=true;$module->Tick();
runtimeCheck(json_decode($module->GetReport(),true)['houseMode']==='unknown','conflicting external mode');
// Simulate actual Build 47 central instance, with intentionally contradictory old pair.
$vals[706]=false; // legacy is day
$centralInstances=[900];$centralCfg=['Active'=>true,'NightVariableID'=>708,'DayVariableID'=>707];
$vals[707]=false;$vals[708]=true;$updated[707]=$updated[708]=time();
$vals[910]=json_encode(['mode'=>'night','known'=>true,'ids'=>[708,707],'at'=>time()]);
$module->Tick();$centralReport=json_decode($module->GetReport(),true);
runtimeCheck($centralReport['houseMode']==='night'&&$centralReport['houseModeInputs']['source']==='central_knx'&&$centralReport['houseModeInputs']['instance']===900,'central night overrides old day');
$vals[910]=json_encode(['mode'=>'day','known'=>true,'ids'=>[708,707],'at'=>time()]);
$module->Tick();
runtimeCheck(json_decode($module->GetReport(),true)['houseMode']==='unknown','central report conflict never falls back to legacy');
$vals[910]=json_encode(['mode'=>'night','known'=>true,'ids'=>[708,707],'at'=>time()-31]);
$module->Tick();
runtimeCheck(json_decode($module->GetReport(),true)['houseMode']==='unknown','stale central report blocks mode');
$centralCfg['Active']=false;$module->Tick();
runtimeCheck(json_decode($module->GetReport(),true)['houseMode']==='unknown','disabled central instance blocks legacy fallback');
$centralCfg['Active']=true;$centralInstances=[900,901];$module->Tick();
runtimeCheck(json_decode($module->GetReport(),true)['houseMode']==='unknown','two central instances unknown');
$centralInstances=[];$module->Tick();
runtimeCheck(json_decode($module->GetReport(),true)['houseMode']==='day','explicit readonly legacy pair only without central module');
runtimeCheck(count($calls)===1,'all central mode observation is free of writes');
runtimeCheck(is_array(json_decode($module->GetConfigurationForm(),true)),'form JSON');
$form=json_decode($module->GetConfigurationForm(),true);
$nested=0;
$visit=function($node)use(&$visit,&$nested){
    if(!is_array($node))return;
    if(($node['type']??'')==='List'&&!empty($node['add'])){
        foreach($node['columns'] as $col)runtimeCheck(array_key_exists('add',$col),'missing add value '.$col['name']);
        ++$nested;
    }
    foreach($node as $child)if(is_array($child))$visit($child);
};
runtimeCheck(($form['elements'][1]['name']??'')==='IAHRefreshForm','refresh button is directly after version');
foreach($form['elements'] as $element)if(($element['caption']??'')==='Zentrale Jalousien-Szenen')$visit($element);
runtimeCheck($nested===3,'profile, scene and device editor');
$scenePanel=array_values(array_filter($form['elements'],static fn($e)=>($e['caption']??'')==='Zentrale Jalousien-Szenen'))[0]['items'];
$programForm=array_values(array_filter($scenePanel,static fn($e)=>($e['name']??'')==='ScenePrograms'))[0];
$membersForm=$programForm['columns'][1]['edit'];
runtimeCheck($programForm['changeOrder']&&$membersForm['changeOrder']&&$membersForm['rowCount']>=15,'both scene and member list support drag and drop, expanded');
runtimeCheck(str_contains(json_encode($scenePanel),'IJS_CloneSceneProgram'),'scene clone action available');

$module->props['ControlEnabled']=true;$module->ApplyChanges();
$module->RequestAction('SceneEG',5);$module->Dispatch();
runtimeCheck(end($calls)===[201,50],'middle sends only position');
$module->RequestAction('SceneEG',6);$module->Dispatch();
runtimeCheck(end($calls)===[201,20],'vent sends only position');
$module->RequestAction('SceneEG',4);$module->Dispatch();
runtimeCheck(end($calls)===[202,true],'stop replaces pending travel with verified stop telegram');
$beforeCalls=$calls;
runtimeCheck(str_contains($module->OfficeWidgetTest(false),'Büro beschränken'),'office preview requires restricted scope');
$module->props['OfficeOnly']=true;
runtimeCheck(str_contains($module->OfficeWidgetTest(false),'nicht eindeutig')&&$calls===$beforeCalls,'unrelated channel cannot qualify');
$officeParents=[10698=>14588,21163=>35707,38429=>27789];
$officeGa=[14588=>2,35707=>5,27789=>4];
foreach([10698=>false,21163=>100,38429=>100,52763=>1.8,31520=>3.6] as $oid=>$v){$vals[$oid]=$v;$updated[$oid]=time();}
$catalog=str_replace(["'raum'=>[",'101','203'],["'buero'=>['floor'=>'EG',",'28160','38429'],$catalog);
$module->props['ControlEnabled']=false;
$module->props['WindID']=52763;$module->props['GustID']=31520;
$ref=hash('sha256',json_encode(['buero','domains','jalousie','fenster']));
$module->props['Mappings']=json_encode([array_replace($rows[0],['ref'=>$ref,'room'=>'buero','floor'=>'EG',
    'legacyAction'=>28160,'positionSet'=>21163,'positionFeedback'=>38429,'stop'=>10698,'tiltSet'=>0,'tiltFeedback'=>0,
    'catalogPosition'=>38429,'catalogTilt'=>0,'catalogStatus'=>0,'doorPolicy'=>'not_door','lockPolicy'=>'hardware_verified',
    'door'=>0,'lock'=>0,'exterior'=>true,'shadePolicy'=>'none','shadeTilt'=>-1,'closedTilt'=>-1])]);
$module->SetBuffer('WindState','{}');
runtimeCheck(str_contains($module->OfficeWidgetTest(true),'office_wind_hold')&&!$module->props['ControlEnabled'],'no activation without station history');
$module->SetBuffer('WindState',json_encode(['at'=>time(),'alarm'=>false]));
$result=$module->OfficeWidgetTest(true);
runtimeCheck($module->props['ControlEnabled']&&$calls===$beforeCalls&&array_keys(json_decode($module->attrs['Approvals'],true))===[$ref],'restricted approval without movement: '.$result);
class TestOfficeTransfer extends IPSJalousieSteuerung
{
    protected function officeHash(int $id):string{
        return match($id){17062=>'Ry8vKjcXgLcvJa5XtA1EWBpB6mZxSEH7Yc0k/KUYQnA=',49140=>'WDHxLHbIgIPePChC5oElR35Zyh8ZrMlSE6WCadWeKVE=',26758=>'p39Od/GuV7UIDnYH5CFKgiA73AV2569MaIm668+m9OM=',44513=>'71XnD3bNiNfO3g8jWmz/k+DM1v73SwimWlIdJqbbl34=',28628=>'RK6XEoIMkdWYCyw66lV+bX7rarRFGYDzT4EhlmyUn6k=',53510=>'SlfNxIqiztenrDJlBGE9kerpUCoXmQ8FC6Mg6IpsoaI='};
    }
}
function IPS_EventExists($id){return isset($GLOBALS['eventStates'][$id]);}
function IPS_GetEvent($id){if(isset($GLOBALS['triggers'][$id]))return ['EventType'=>0,'EventActive'=>$GLOBALS['eventStates'][$id],'TriggerVariableID'=>$GLOBALS['triggers'][$id]];return ['EventType'=>0,'EventActive'=>$GLOBALS['eventStates'][$id],'TriggerVariableID'=>match($id){42536=>13326,50547=>28776,21235=>10698,default=>35491}];}
function IPS_SetEventActive($id,$flag){$GLOBALS['eventStates'][$id]=$flag;}
function IPS_CreateScript($type){return 9001;}
function IPS_SetParent($id,$parent){$GLOBALS['officeParents'][$id]=$parent;return true;}
function IPS_SetName($id,$name){}
function IPS_GetChildrenIDs($id){if(isset($GLOBALS['fixtureObjects']))return array_keys(array_filter($GLOBALS['fixtureObjects'],static fn($k)=>IPS_GetParent($k)===$id,ARRAY_FILTER_USE_KEY));if(isset($GLOBALS['children'][$id]))return $GLOBALS['children'][$id];return $id===59828?[17756]:[];}
function IPS_LinkExists($id){if(isset($GLOBALS['targets'][$id]))return true;return $id===17756;}
function IPS_GetLink($id){if(isset($GLOBALS['targets'][$id]))return ['TargetID'=>$GLOBALS['targets'][$id]];return ['TargetID'=>$GLOBALS['linkTarget']];}
function IPS_SetLinkTargetID($id,$target){if(isset($GLOBALS['targets'][$id])){$GLOBALS['targets'][$id]=$target;return;}$GLOBALS['linkTarget']=$target;}
function IPS_SetScriptContent($id,$contents){$GLOBALS['bridgeScripts'][$id]=$contents;}
function IPS_SetVariableCustomAction($id,$action){if(isset($GLOBALS['actions'][$id])){if(($GLOBALS['failure']??0)!==$id)$GLOBALS['actions'][$id]=$action;return;}if(empty($GLOBALS['rejectAction']))$GLOBALS['inputAction']=$action;}
$test=new TestOfficeTransfer();
$test->Create();
$test->props=array_replace($module->props,['OfficeManualWidget'=>true,'OwnershipConfirmed'=>false,'ControlEnabled'=>false]);
$one=json_decode($test->props['Mappings'],true)[0];
$one['legacyRetired']=false;
$test->props['Mappings']=json_encode([$one]);
$linkTarget=28160;
$officeParents+=[59828=>14818,17756=>59828,24205=>40042,28160=>40042,44986=>28628,21235=>53510,52839=>15153];
$officeGa[15153]=6;
$vals+=[24205=>false,28160=>100,52839=>false];
$updated+=[24205=>time(),28160=>time(),52839=>time()];
$eventStates=[44986=>true,21235=>false];$inputAction=44513;$prev=$calls;
$preview=$test->OfficeTransfer('check');
runtimeCheck(str_contains($preview,'bereit')&&$inputAction===44513&&$eventStates[44986],'passive check '.$preview);
$rejectAction=true;
$test->OfficeTransfer('apply');
runtimeCheck($eventStates===[44986=>true,21235=>false]&&$inputAction===44513&&$test->attrs['OfficeBackup']==='[]','partial failure restores events');
$rejectAction=false;
$result=$test->OfficeTransfer('apply');
runtimeCheck($inputAction===9001&&!$eventStates[44986]&&$calls===$prev,'transfer does not move: '.$result);
$test->Tick();
$visualReport=json_decode($test->GetReport(),true);
runtimeCheck($linkTarget===9002&&$calls===$prev,'shared link updated without movement '.json_encode($visualReport['items'][0]['views']??$test->values['Summary']));
runtimeCheck((json_decode($test->VisualRoutes(500),true)[28160]['feedback']??0)===38429,'Alexa route reads feedback');
$test->RequestAction('Blind'.substr($ref,0,20),70);
runtimeCheck(end($calls)===[21163,70],'vent from shared link');
runtimeCheck($test->OfficeInput(50)&&end($calls)===[21163,44],'preserve original middle position');
runtimeCheck($test->OfficeWidgetKey('DEVICE:'.$ref,'close')&&end($calls)===[21163,100],'widget after transfer');
$vals[52839]=true;
runtimeCheck(!$test->OfficeInput(0),'lock command blocks');
$vals[52839]=false;
$test->props['OfficeGuardWind']=true;
runtimeCheck(!$test->OfficeInput(100)&&$test->OfficeInput(999)&&end($calls)===[10698,true],'weather holds travel but allows stop');
$test->props['OfficeGuardWind']=false;$test->props['OfficeGuardWindow']=true;
runtimeCheck(!$test->OfficeInput(70),'unknown contact holds travel');
$prev=$calls;
$test->OfficeTransfer('restore');
runtimeCheck($linkTarget===28160&&$inputAction===44513&&$eventStates===[44986=>true,21235=>false]&&$prev===$calls&&!$test->OfficeInput(100),'rollback preserves original event states and retires bridge');
foreach([[1,10412,51366,43006,58504,45441,24808,59062],[2,32291,13472,14875,22353,42253,53020,28173],[3,45259,33056,13394,36836,11940,52428,50101],[4,43222,30907,32826,28030,38282,59422,37190]] as [$n,$input,$stop,$sp,$set,$wp,$feedback,$fp]){
    $roller=['legacyAction'=>$input,'stop'=>$stop,'positionFeedback'=>$feedback,'positionSet'=>$set];
    $metadata=static fn($id)=>match($id){
        $stop=>['module'=>IAHJalousieCore::DPT1,'parent'=>$sp,'type'=>0,'ga'=>"2/2/$n",'dimension'=>1,'write'=>true,'action'=>$sp,'customAction'=>0],
        $set=>['parent'=>$wp,'ga'=>"2/5/$n"],$feedback=>['parent'=>$fp,'ga'=>"2/4/$n"],default=>[]};
    runtimeCheck(empty(IAHJalousieCore::channelAudit($roller,$metadata)['stop']['reasons']),'specific ETS stop accepted');
    $roller['legacyAction']++;
    runtimeCheck(!empty(IAHJalousieCore::channelAudit($roller,$metadata)['stop']['reasons']),'no generic switch as stop');
}
$winter=['legacyAction'=>58722,'positionFeedback'=>42100,'positionSet'=>13524,'tiltSet'=>59520,'stop'=>45488];
$winterMeta=static fn($id)=>match($id){
    45488=>['parent'=>54930,'ga'=>'2/2/16','module'=>IAHJalousieCore::DPT1,'type'=>0,'dimension'=>8,'action'=>54930,'customAction'=>0,'write'=>true],
    42100=>['parent'=>59816,'ga'=>'2/4/16'],13524=>['parent'=>41104,'ga'=>'2/5/16'],59520=>['parent'=>19328,'ga'=>'2/7/16'],default=>[]};
runtimeCheck(!IAHJalousieCore::channelAudit($winter,$winterMeta)['stop']['reasons'],'confirmed winter stop');
$winter['tiltSet']=0;
runtimeCheck(!empty(IAHJalousieCore::channelAudit($winter,$winterMeta)['stop']['reasons']),'reject other DPT8 channels');
foreach([5,6,7,8,9,10,11,12,13,14,15,16,17,19,20,21,22,23,24,25,26] as $channel){
    $ga='2/4/'.($channel+27);
    $bind=IAHJalousieCore::slatPlan("2/5/$channel","2/7/$channel",[['id'=>601,'ga'=>$ga]]);
    runtimeCheck($bind['plannedFeedback']===$ga&&$bind['source']===601,'MDT feedback '.$ga);
}
foreach([0,1,2,3,4,18] as $channel)runtimeCheck(!IAHJalousieCore::slatPlan("2/5/$channel","2/7/$channel",[]),'exclude roller or group');
foreach(['2/7/119','2/4/45','2/7/19'] as $bad)runtimeCheck(!IAHJalousieCore::slatPlan('2/5/19','2/7/19',[['id'=>602,'ga'=>$bad]])['source'],'ignore unrelated address');
$src=['id'=>601,'ga'=>'2/4/46'];
runtimeCheck(!IAHJalousieCore::slatPlan('2/5/19','2/7/19',[$src+['eligible'=>false]])['source'],'ignore invalid instance');
runtimeCheck(IAHJalousieCore::slatPlan('2/5/19','2/7/19',[$src])['source']===601,'separate feedback');
runtimeCheck(!IAHJalousieCore::slatPlan('2/5/19','2/7/19',[$src,$src])['source'],'ambiguous feedback');
runtimeCheck(!IAHJalousieCore::slatPlan('2/5/19','2/7/20',[$src]),'different channel');
runtimeCheck(!$test->KitchenInput(100)&&!$test->KitchenInput(999),'kitchen without takeover blocked');
$catalog=str_replace(['buero','28160','38429'],['kueche','46924','19738'],$catalog);
$kref=hash('sha256',json_encode(['kueche','domains','jalousie','fenster']));
$kga=[48998=>4,22980=>5,57654=>7,25297=>2];
$officeParents+=[46924=>20255,15343=>20255,19738=>48998,15201=>22980,14262=>57654,28776=>25297,42536=>49140,50547=>26758];
$vals+=[46924=>100,15343=>false,19738=>100,15201=>100,14262=>45,28776=>false];
$updated+=array_fill_keys(array_keys($vals),time());
$eventStates=[42536=>true,50547=>false];$inputAction=17062;$linkTarget=46924;$prev=$calls;
$test->props=array_replace($test->props,['OfficeOnly'=>false,'OfficeManualWidget'=>false,'OwnershipConfirmed'=>true,'ControlEnabled'=>true,
'Mappings'=>json_encode([array_replace($one,['ref'=>$kref,'room'=>'kueche','legacyAction'=>46924,'positionSet'=>15201,'positionFeedback'=>19738,
    'tiltSet'=>14262,'stop'=>28776,'catalogPosition'=>19738,'legacyRetired'=>true,'exterior'=>false,'safetyVerified'=>true])])]);
$test->ReviewMappings();$test->Tick();
$result=$test->KitchenTransfer('apply');
runtimeCheck($inputAction===9001&&!$eventStates[42536]&&$calls===$prev,'kitchen transfer '.$result.' '.$test->KitchenTransfer('check'));
$test->KitchenTransfer('restore');
runtimeCheck($inputAction===17062&&$eventStates===[42536=>true,50547=>false]&&$linkTarget===46924&&$calls===$prev,'kitchen restore');
foreach([32=>49913,33=>29203,34=>16460,35=>10817,36=>16181,37=>27733,38=>22186,39=>25845] as $n=>$id){
    $v=['module'=>IAHJalousieCore::DPT20,'parent'=>$id,'ga'=>"2/4/$n",'type'=>1,'receive'=>true,'write'=>true,'emulated'=>true];
    runtimeCheck(IAHJalousieCore::slatEncoding($v)==='byte','byte receiver '.$n);
    $v['parent']++;
    runtimeCheck(IAHJalousieCore::slatEncoding($v)==='','wrong byte receiver');
}
foreach([0=>0,64=>25,100=>39,128=>50,255=>100,256=>null,-1=>null] as $raw=>$expected)
    runtimeCheck(IAHJalousieCore::slatValue(['available'=>true,'value'=>$raw],'byte')['value']===$expected,'scale byte '.$raw);
runtimeCheck(IAHJalousieCore::slatValue(['available'=>true,'value'=>100],'percent')['value']===100,'no second scaling');
$noticeSample=static function($t,$g,$last=[]){
    $w=['available'=>true,'value'=>0,'updated'=>$t];
    return IAHOfficeWind::notice($last,['at'=>$t,'wind'=>$w,'gust'=>['value'=>$g]+$w,'maxAge'=>180],20,25);
};
$sample=['available'=>true,'updated'=>100,'value'=>49.9];
$state=['at'=>100,'wind'=>$sample,'gust'=>$sample,'maxAge'=>180];
runtimeCheck(!IAHOfficeWind::notice([],$state,50,50)['active'],'below preview');
$state['gust']['value']=50;
runtimeCheck(IAHOfficeWind::notice([],$state,50,50)['active'],'gust reaches preview');
$state['at']=300;
runtimeCheck(!IAHOfficeWind::notice([],$state,50,50)['valid'],'expired preview');
$n=$noticeSample(1,25);
runtimeCheck($n['active'],'gust notice');
for($i=11;$i<611;$i+=10)$n=$noticeSample($i,14,$n);
runtimeCheck($n['active']&&!$noticeSample(611,14,$n)['active'],'continuous calm releases warning');
// Full-house transition and failure recovery with no bus actions.
$batchTest=true;$controls=[];$eventStates=[];$targets=[];$actions=[];$children=[];$officeParents=[59828=>14818,54819=>14818];
$module=new class extends IPSJalousieSteuerung {
    protected function officeHash(int $id):string{return $GLOBALS['digests'][$id];}
};
$module->Create();
$constants=(new ReflectionClass(IPSJalousieSteuerung::class))->getConstants();
$cat=[];$all=[];$slatInstances=[];
foreach($constants['HOUSE_CHANNELS'] as $input=>[$n,$parent,$auto,$action,$digest,$set,$feedback,$tilt,$stop,$link]){
    $room=$n===0?'buero':'room'.$n;$floor=$n<12&&$n?'OG':'EG';$folder=$floor==='OG'?54819:59828;
    $cat[$room]=['floor'=>$floor,'domains'=>['jalousie'=>['single'=>['title'=>$room,'wert'=>$input,'lesen'=>$feedback]]]];
    $ref=hash('sha256',json_encode([$room,'domains','jalousie','single']));
    $all[]=array_replace($one,['ref'=>$ref,'room'=>$room,'title'=>$room,'floor'=>$floor,'legacyAction'=>$input,'legacyScript'=>$action,
        'closedTilt'=>$tilt?100:-1,'positionFeedback'=>$feedback,'catalogPosition'=>$feedback,'positionSet'=>$set,'tiltSet'=>$tilt,'stop'=>$stop,
        'doorPolicy'=>'unknown','lockPolicy'=>'unknown','reviewed'=>false,'safetyVerified'=>false]);
    $actions[$input]=$action;$digests[$action]=$digest;$vals[$input]=100;$vals[$auto]=false;
    $officeParents[$input]=$officeParents[$auto]=$parent;$officeParents[$link]=$folder;$children[$folder][]=$link;$targets[$link]=$input;
    foreach([[$set,5],[$feedback,4],[$stop,2],[$tilt,7],[$tilt?120000+$n:0,9]] as [$id,$g]){
        if(!$id)continue;
        $p=([21163=>35707,38429=>27789,10698=>14588,51366=>43006,58504=>45441,24808=>59062,13472=>14875,22353=>42253,53020=>28173,
            33056=>13394,36836=>11940,52428=>50101,30907=>32826,28030=>38282,59422=>37190,45488=>54930,13524=>41104,42100=>59816,59520=>19328][$id]??200000+$id);
        $officeParents[$id]=$p;$types[$p]=$g===2?IAHJalousieCore::DPT1:IAHJalousieCore::DPT5;
        $vals[$id]=$g===2?false:100;$cfgs[$p]=['Address1'=>2,'Address2'=>$g===9?4:$g,'Address3'=>$g===9?$n+27:$n,'Dimension'=>$g===2&&$tilt?($n===16?8:7):1,'CapabilityReceive'=>true,'CapabilityWrite'=>true];
        if($g===9){$slatInstances[]=$p;$children[$p]=[$id];}
    }
}
foreach($constants['HOUSE_LOCKS'] as $suffix=>$id){
    $vals[$id]=false;$officeParents[$id]=400000+$id;$cfgs[400000+$id]=['Address1'=>2,'Address2'=>6,'Address3'=>$suffix];
}
foreach($constants['HOUSE_DOORS'] as $contacts)foreach($contacts as $id=>$sub){
    $vals[$id]=false;$officeParents[$id]=300000+$id;$cfgs[300000+$id]=['GroupAddress1'=>6,'GroupAddress2'=>2,'GroupAddress3'=>$sub];
}
foreach($constants['HOUSE_EVENTS'] as $id=>[$scriptId,$trigger,$digest]){
    $eventStates[$id]=$id%2===0;$officeParents[$id]=$scriptId;$triggers[$id]=$trigger;$digests[$scriptId]=$digest;
}
$updated=array_fill_keys(array_keys($vals),time());
$catalog='<?php return '.var_export($cat,true).';';
$module->props=array_replace($module->props,['Active'=>true,'CatalogScriptID'=>500,'Mappings'=>json_encode($all),'OfficeOnly'=>true,'OfficeManualWidget'=>true,
    'WindID'=>52763,'GustID'=>31520,'WindMax'=>50.0,'GustMax'=>40.0]);
$original=[$actions,$targets,$eventStates,$module->props,$calls];
$check=$module->HouseTransfer('check');
runtimeCheck(str_contains($check,'26 Kanäle')&&count($targets)===26,'house check '.$check);
$vals[21423]=true;
runtimeCheck(str_contains($module->HouseTransfer('confirmedManual'),'Sperrbefehl'),'actual ETS kitchen lock blocks');
$vals[21423]=false;
$vals[12464]=true;
runtimeCheck(str_contains($module->HouseTransfer('confirmedManual'),'Tür offen'),'open door blocks');
$vals[12464]=false;$failure=25136;
$failed=$module->HouseTransfer('confirmedManual');
runtimeCheck(str_contains($failed,'Zurückgesetzt')&&$original===[$actions,$targets,$eventStates,$module->props,$calls],'atomic recovery '.$failed);
$failure=0;$ok=$module->HouseTransfer('confirmedManual');
runtimeCheck(count(array_unique($targets))===26&&!array_filter($eventStates)&&count(array_unique($actions))===1&&$original[4]===$calls,'house transfer '.$ok);
$module->SetBuffer('WindState',json_encode(['at'=>time(),'alarm'=>false]));
$vals[52763]=2.0;$vals[31520]=3.0;$updated[52763]=$updated[31520]=time();
$auditMethod=new ReflectionMethod(IPSJalousieSteuerung::class,'auditHandover');
$auditMethod->setAccessible(true);
$audit=$auditMethod->invoke($module);
runtimeCheck($audit['state']==='ok'&&$audit['actions']===26&&$audit['paused']===58&&$audit['links']===26,'audit '.json_encode($audit));
$eventStates[21235]=true;
runtimeCheck($auditMethod->invoke($module)['paused']===57&&$eventStates[21235],'detect reactivated event without changing it');
$eventStates[21235]=false;
foreach($constants['HOUSE_CHANNELS'] as $input=>[$n,$parent,$auto,$action,$digest,$set,$feedback,$tilt]){
    $oldIdent[$auto]='ACTIVATED';$oldAuto[$parent]=$auto;
    $oldState[$parent]=$tilt?218:104;
    $cfgs[$parent]=['BlindLevelID'=>$set,'SlatsLevelID'=>$tilt];
}
$module->Tick();
$legacy=json_decode($module->GetReport(),true)['legacyControllers'];
runtimeCheck($legacy['inactive']===5&&$legacy['error']===21,'read all controllers before retirement');
$beforeOld=$cfgs;
$oldIdent[15343]='foreign';
runtimeCheck(str_contains($module->HouseTransfer('retireOld'),'abweichend')&&$beforeOld===$cfgs,'reject foreign identity before writes');
$oldIdent[15343]='ACTIVATED';
$failOld=20255;
runtimeCheck(str_contains($module->HouseTransfer('retireOld'),'zurückgenommen')&&$beforeOld===$cfgs,'revert failed optional detach');
$failOld=0;
$oldState[20255]=203;
runtimeCheck(str_contains($module->HouseTransfer('retireOld'),'25/26')&&$cfgs[20255]['SlatsLevelID']===14262,'unrelated errors stay visible');
$oldState[20255]=218;
$oldState[40042]=102;$vals[$oldAuto[40042]]=true;
runtimeCheck(str_contains($module->HouseTransfer('retireOld'),'26/26')&&!$vals[$oldAuto[40042]],'retire remaining and disarm');
runtimeCheck(str_contains($module->HouseTransfer('retireOld'),'26/26')&&count(json_decode($module->attrs['LegacySlats'],true))===21,'idempotent backup');
$module->HouseTransfer('restoreOld');
runtimeCheck($beforeOld===$cfgs,'standalone restore');
$module->HouseTransfer('retireOld');
$voiceCalls=$calls;$voiceQueue=$module->GetBuffer('Queue');
$voice=json_decode($module->VoiceCommand(500,'Jalousien schließen',false,false),true);
runtimeCheck(!empty($voice['handled'])&&str_contains($voice['answer'],'nicht freigegeben')&&$voiceCalls===$calls&&$voiceQueue===$module->GetBuffer('Queue'),'voice permission enforced');
$voice=json_decode($module->VoiceCommand(500,'Welche Jalousien sind geschlossen',true,true),true);
runtimeCheck(!empty($voice['handled'])&&$voice['status']==='Rückmeldung'&&count($voice['rows'])===26&&$voiceCalls===$calls&&$voiceQueue===$module->GetBuffer('Queue'),'voice status read only including door');
$voiceModule=clone $module;
$voice=json_decode($voiceModule->VoiceCommand(500,'Jalousien auf 30 Prozent',true,false),true);
$voicePending=json_decode($voiceModule->GetBuffer('Queue'),true)?:[];
runtimeCheck(!empty($voice['handled'])&&count($voicePending)===25&&$voiceCalls===$calls,'voice central percent queue, direct-only door excluded '.json_encode($voice));
$groupPlan=json_decode($module->PlanScene('ALL','open'),true)['plan'];
$savedBus=[$officeParents,$types,$vals,$updated,$cfgs];
foreach($constants['UP_CHANNELS'] as $n=>[$instance,$var]){
    $officeParents[$var]=$instance;$types[$instance]=IAHJalousieCore::DPT1;
    $vals[$var]=false;$updated[$var]=time()-100;
    $cfgs[$instance]=['Address1'=>2,'Address2'=>1,'Address3'=>$n,'Dimension'=>8,'CapabilityWrite'=>true];
}
$upCheck=clone $module;
$beforeUp=$calls;
$upCheck->ExecuteScene('ALL','open');
for($i=0;$i<25;$i++)$upCheck->Dispatch();
$sentUp=array_slice($calls,count($beforeUp));
$expectedUp=array_values(array_map(static fn($pair)=>[$pair[1],false],array_diff_key($constants['UP_CHANNELS'],[17=>true])));
sort($sentUp);sort($expectedUp);
runtimeCheck($sentUp===$expectedUp&&count($sentUp)===25,'only individual verified up telegrams, no group or door');
$calls=$beforeUp;
$singleUp=clone $module;
$singleUp->ExecuteScene('ROOM:room16','open');
$cfgs[32890]['Dimension']=7;
$invalidUp=clone $singleUp;$invalidUp->Dispatch();
runtimeCheck($calls===$beforeUp&&str_contains($invalidUp->ReadAttributeString('CommandHistory'),'up_channel_unverified'),'invalid move DPT blocked');
$cfgs[32890]['Dimension']=8;
$oldPos=[$vals[42100],$updated[42100]];$vals[42100]=1;
$singleUp->Dispatch();
runtimeCheck(end($calls)===[38033,false],'one percent is not fully raised');
$q=json_decode($singleUp->GetBuffer('Queue'),true);$ref16=array_key_first($q);
$q[$ref16]['positionSent']=$q[$ref16]['sentAt']=time()-106;
$singleUp->SetBuffer('Queue',json_encode($q));
$vals[42100]=0;$updated[42100]=time()-6;
$singleUp->Dispatch();
$beforeObserve=$calls;$vals[42100]=1;$updated[42100]=time()-4;
$singleUp->Dispatch();
$check=json_decode($singleUp->GetBuffer('EndChecks'),true);
runtimeCheck(($check[$ref16]['delay']??0)===15,'second observation still pending');
$check[$ref16]['at']=time()-16;
$singleUp->SetBuffer('EndChecks',json_encode($check));
$singleUp->Dispatch();
$obs=json_decode($singleUp->GetBuffer('EndHistory'),true);
runtimeCheck(array_column($obs,'delay')===[5,15]&&array_column($obs,'status')===['deviation','deviation']&&$beforeObserve===$calls,'drift recorded without correction');
[$vals[42100],$updated[42100]]=$oldPos;$calls=$beforeUp;
$downCheck=clone $module;
foreach($all as $row)$vals[$row['positionFeedback']]=0;
$downCheck->ExecuteScene('ALL','close');
for($i=0;$i<25;$i++)$downCheck->Dispatch();
$sentDown=array_slice($calls,count($beforeUp));
$expectedDown=array_map(static fn($v)=>[$v[0],true],$expectedUp);
sort($sentDown);sort($expectedDown);
runtimeCheck($sentDown===$expectedDown,'25 verified down writes, door and group excluded');
$downCalls=$calls;
$moving=json_decode($downCheck->GetBuffer('Queue'),true);
$angles=0;
foreach($moving as &$move){
    $move['positionSent']=$move['sentAt']=time()-105;
    $vals[$move['positionSource']]=100;$updated[$move['positionSource']]=time()-6;
    if($move['tiltSource']){
        $angles++;
        $vals[$move['tiltSource']]=100;$updated[$move['tiltSource']]=time()-6;
    }
}
unset($move);
runtimeCheck($angles===20,'twenty slat feedback sources');
$downCheck->SetBuffer('Queue',json_encode($moving));
$downCheck->Dispatch();
$vals[120016]=0;$updated[120016]=time()-4;
$downCheck->ExecuteScene('ROOM:room16','close');
$downCheck->Dispatch();
$watchDown=json_decode($downCheck->GetBuffer('EndChecks'),true);
runtimeCheck(count($watchDown)===25&&$watchDown[$ref16]['delay']===15,'duplicate close preserves pending checks');
foreach($watchDown as &$checkDown)$checkDown['at']=time()-16;
unset($checkDown);
$downCheck->SetBuffer('EndChecks',json_encode($watchDown));
$updated[120013]=time()-150;
$downCheck->Dispatch();
$downObs=json_decode($downCheck->GetBuffer('EndHistory'),true);
$downResults=json_decode($downCheck->ReadAttributeString('CommandHistory'),true);
$ownResults=array_filter($downResults,fn($e)=>($e['batch']??'')===$moving[$ref16]['batch']&&$e['result']!=='command_sent');
$endCounts=array_count_values(array_column($ownResults,'result'));
runtimeCheck(count($downObs)===50&&count(array_column($downObs,'tiltStatus'))===40,'two height and slat observations per applicable device');
runtimeCheck(($endCounts['feedback_target_observed']??0)===23&&($endCounts['end_deviation']??0)===1&&($endCounts['end_unconfirmed']??0)===1,'separate stale, deviating and matching slats '.json_encode($endCounts));
runtimeCheck($calls===$downCalls&&!json_decode($downCheck->GetBuffer('Queue'),true),'no correction after down');
$downCheck->ExecuteScene('ROOM:room16','close');$downCheck->Dispatch();
runtimeCheck($calls===$downCalls,'no slat write for cached height');
$vals[42100]=0;$cfgs[32890]['Dimension']=7;
$downCheck->ExecuteScene('ROOM:room16','close');$downCheck->Dispatch();
runtimeCheck($calls===$downCalls&&str_contains($downCheck->ReadAttributeString('CommandHistory'),'down_channel_unverified'),'invalid down channel blocked');
$calls=$beforeUp;
$cfgs[32890]['Dimension']=8;
require __DIR__.'/blind_cleanup_fixture.php';
[$officeParents,$types,$vals,$updated,$cfgs]=$savedBus;
$bad=array_filter(array_column($groupPlan,'blockers'));
$doorRef=hash('sha256',json_encode(['room17','domains','jalousie','single']));
runtimeCheck(count($groupPlan)===25&&!in_array($doorRef,array_column($groupPlan,'ref'),true)&&!$bad,'all except door in plan '.json_encode(array_slice($bad,0,2)));
foreach(['ALL','EG','ROOM:room17','LEGACY_SHADE'] as $scope)foreach(array_keys(IAHJalousieCore::SCENES) as $cmd){
    $preview=json_decode($module->PlanScene($scope,$cmd),true);
    runtimeCheck(isset($preview['plan'])&&!in_array($doorRef,array_column($preview['plan'],'ref'),true),'door excluded '.$scope.' '.$cmd);
}
$module->SetBuffer('Queue','[]');
runtimeCheck($module->HouseInput(20090,100)&&!json_decode($module->GetBuffer('Queue'),true),'legacy fan-out skips door');
$module->RequestAction('Blind'.substr($doorRef,0,20),100);
runtimeCheck(array_keys(json_decode($module->GetBuffer('Queue'),true))===[$doorRef],'direct visual control still allowed');
$module->SetBuffer('Queue','[]');
$vals[12464]=true;
runtimeCheck(str_starts_with($module->ExecuteScene('ALL','close'),'25 Aufträge'),'open door cannot block remaining blinds');
runtimeCheck(!isset(json_decode($module->GetBuffer('Queue'),true)[$doorRef]),'door not in queue');
$module->SetBuffer('Queue','[]');
runtimeCheck(!empty(json_decode($module->PlanScene('DEVICE:'.$doorRef,'close'),true)['plan'][0]['blockers']),'direct door contact still enforced');
$vals[12464]=false;
// Named scenes use explicit members, including opt-in for channel 17 only.
$pilot=clone $module;
$upper=array_values(array_filter($all,static fn($m)=>$m['floor']==='OG'))[0];
$members=[['name'=>'Abend','member'=>$doorRef.':20090'],['name'=>'Abend','member'=>IJSNamedScenes::option($upper)]];
$pilot->props['NamedScenes']=json_encode($members);
(new ReflectionMethod($pilot,'syncNamedControls'))->invoke($pilot);
$routes=json_decode($pilot->NamedSceneRoutes(500),true);
runtimeCheck(count($routes)===1&&$routes[0]['title']==='Abend'&&$pilot->NamedSceneRoutes(501)==='[]','central scenes only for matching catalog');
$group=$routes[0]['group'];
$plan=json_decode($pilot->PlanScene($group,'close'),true)['plan'];
runtimeCheck(count($plan)===2&&in_array($doorRef,array_column($plan,'ref'),true),'explicit door included');
runtimeCheck(count(json_decode($pilot->PlanScene('ALL','open'),true)['plan'])===25,'house still excludes door');
$vals[12464]=true;
runtimeCheck(str_starts_with($pilot->ExecuteScene($group,'close'),'Kein Auftrag')&&!json_decode($pilot->GetBuffer('Queue'),true),'one blocked member stops scene preflight');
$vals[12464]=false;
$pilot->RequestAction(array_key_first(json_decode($pilot->attrs['SceneControls'],true)),2);
runtimeCheck(count(json_decode($pilot->GetBuffer('Queue'),true))===2,'WebFront submits exact named scene');
$dispatchProbe=clone $pilot;
foreach($constants['UP_CHANNELS'] as $n=>[$instance,$var]){
    $officeParents[$var]=$instance;$types[$instance]=IAHJalousieCore::DPT1;
    $vals[$var]=false;$updated[$var]=time()-100;
    $cfgs[$instance]=['Address1'=>2,'Address2'=>1,'Address3'=>$n,'Dimension'=>8,'CapabilityWrite'=>true];
}
$oldCalls=$calls;
// Require actual travel for this rate-limit check. Closed feedback can now skip the write.
$beforeDoor=$vals[16071];$beforeUpper=$vals[$upper['positionFeedback']];
$vals[16071]=$vals[$upper['positionFeedback']]=0;
$dispatchProbe->Dispatch();
$vals[16071]=$beforeDoor;$vals[$upper['positionFeedback']]=$beforeUpper;
runtimeCheck(count($calls)===count($oldCalls)+1&&in_array(end($calls),[[12285,true],[29009,true]],true),'one named device per tick');
$calls=$oldCalls;
$pilot->props['NamedScenes']=json_encode([$members[1]]);
$beforeCalls=$calls;$pilot->Dispatch();
runtimeCheck($calls===$beforeCalls&&!json_decode($pilot->GetBuffer('Queue'),true),'stale scene revoked before dispatch');
runtimeCheck(!str_contains($pilot->ExecuteScene($group,'close'),'vorgemerkt'),'old Alexa selection rejected');
$pilot->props['NamedScenes']=json_encode([$members[0],$members[0]]);
runtimeCheck($pilot->NamedSceneRoutes(500)==='[]','no partial duplicate scene');
$mixed=clone $module;
$programs=[
    ['name'=>'Abend','members'=>[
        ['member'=>$doorRef.':20090','mode'=>'custom','position'=>32,'tilt'=>0],
        ['member'=>IJSNamedScenes::option($upper),'mode'=>'close']]],
    ['name'=>'Morgen','members'=>[['member'=>$doorRef.':20090','mode'=>'open']]],
    ['name'=>'Entwurf','members'=>[]]
];
$mixed->props['ScenePrograms']=json_encode($programs);
(new ReflectionMethod($mixed,'syncNamedControls'))->invoke($mixed);
$routes=json_decode($mixed->NamedSceneRoutes(500),true);
runtimeCheck(count($routes)===2&&$routes[0]['program'],'draft has no controls');
$evening=$routes[0]['group'];$morning=$routes[1]['group'];
$orderedPlan=json_decode($mixed->PlanScene($evening,'run'),true)['plan'];
runtimeCheck(array_column($orderedPlan,'ref')===[$doorRef,$upper['ref']],'visible member order is plan order');
$reversed=clone $mixed;
$reversedPrograms=$programs;$reversedPrograms[0]['members']=array_reverse($programs[0]['members']);
$reversed->props['ScenePrograms']=json_encode($reversedPrograms);
$reverseGroup=json_decode($reversed->NamedSceneRoutes(500),true)[0]['group'];
runtimeCheck($reverseGroup!==$evening,'order change invalidates previous route');
runtimeCheck(array_column(json_decode($reversed->PlanScene($reverseGroup,'run'),true)['plan'],'ref')===[$upper['ref'],$doorRef],'moving bottom member to top reverses plan');
$clonePrograms=IJSNamedScenes::cloneProgram(json_encode($programs),'[]','Abend','Abend Gäste');
runtimeCheck($clonePrograms[3]['members']===$programs[0]['members']&&$clonePrograms[3]['name']==='Abend Gäste','copy preserves exact order, targets, and all fields');
try{IJSNamedScenes::cloneProgram(json_encode($programs),'[]','Abend','morgen');runtimeCheck(false,'duplicate name accepted');}catch(InvalidArgumentException $expected){}
$beforeClone=$calls;$savedModule=$module;$module=clone $mixed;
$module->SetBuffer('Queue','[]');$module->SetBuffer('EndChecks','[]');$module->SetBuffer('LateWatch','[]');
$result=$module->CloneSceneProgram('Abend','Abend Gäste');
runtimeCheck(str_contains($result,'geklont')&&json_decode($module->props['ScenePrograms'],true)[3]['members']===$programs[0]['members']&&$beforeClone===$calls,'clone persists with no drive');
$module=$savedModule;

$programTargets=static fn($g)=>array_column(json_decode($mixed->PlanScene($g,'run'),true)['plan'],'target','ref');
runtimeCheck($programTargets($evening)[$doorRef]===['position'=>32,'tilt'=>0]&&$programTargets($evening)[$upper['ref']]['position']===100,'different targets in one scene');
runtimeCheck($programTargets($morning)[$doorRef]===['position'=>0,'tilt'=>null],'same device morning independent');
runtimeCheck(!str_contains($mixed->ExecuteScene($evening,'close'),'vorgemerkt'),'no uniform fallback');
$vals[12464]=true;
runtimeCheck(str_starts_with($mixed->ExecuteScene($evening,'run'),'Kein Auftrag'),'mixed scene respects door guard');
$vals[12464]=false;
$mixed->RequestAction(array_key_first(json_decode($mixed->attrs['SceneControls'],true)),1);
$queued=json_decode($mixed->GetBuffer('Queue'),true);
runtimeCheck(count($queued)===2&&$queued[$doorRef]['target']['tilt']===0,'run from WebFront');
runtimeCheck(array_keys($queued)===[$doorRef,$upper['ref']],'queue retains scene ordering');
$reverseRun=clone $reversed;$reverseRun->SetBuffer('Queue','[]');
$reverseRun->ExecuteScene($reverseGroup,'run');
$reverseQueue=json_decode($reverseRun->GetBuffer('Queue'),true);
runtimeCheck(array_keys($reverseQueue)===[$upper['ref'],$doorRef],'reverse queue ordering');
$waiting=clone $reverseRun;
$waitingQueue=$reverseQueue;
$waitingQueue[$upper['ref']]['readAt']=time();
$waitingQueue[$upper['ref']]['positionRead']='requested';
$waiting->SetBuffer('Queue',json_encode($waitingQueue));
$previousUpperUpdate=$updated[$upper['positionFeedback']];$beforeWait=$calls;
$updated[$upper['positionFeedback']]=time()-10;
$previousUpperValue=$vals[$upper['positionFeedback']];$vals[$upper['positionFeedback']]=0;
$waiting->Dispatch();
runtimeCheck($calls===$beforeWait,'second member does not overtake first member waiting for position feedback');
$updated[$upper['positionFeedback']]=$previousUpperUpdate;$vals[$upper['positionFeedback']]=$previousUpperValue;

$savedCalls=$calls;$oldUpper=$vals[$upper['positionFeedback']];$oldDoor=$vals[16071];
$vals[$upper['positionFeedback']]=0;$vals[16071]=100;
$reverseRun->Dispatch();
runtimeCheck(count($calls)===count($savedCalls)+1&&end($calls)===[29009,true],'top member receives first actual drive telegram');
$reverseRun->Dispatch();
runtimeCheck(count($calls)===count($savedCalls)+2&&end($calls)===[20659,32],'second member receives next drive telegram without awaiting first end position');
$vals[$upper['positionFeedback']]=$oldUpper;$vals[16071]=$oldDoor;$calls=$savedCalls;

$probeScene=clone $mixed;
$vals[$upper['positionFeedback']]=0;
$probeScene->SetBuffer('Queue',json_encode([$upper['ref']=>$queued[$upper['ref']]]));
$probeScene->Dispatch();
runtimeCheck(end($calls)===[29009,true],'individual closed program target sends down');
$probeScene->SetBuffer('Queue','[]');
$vals[16071]=100;
$probeScene->ExecuteScene($morning,'run');
$probeScene->Dispatch();
runtimeCheck(end($calls)===[12285,false],'explicit open program target sends up');
$calls=$oldCalls;
[$officeParents,$types,$vals,$updated,$cfgs]=$savedBus;
$oldCalls=$calls;$oldPosition=$vals[16071];$oldUpdated=$updated[16071];
$mixed->SetBuffer('Queue',json_encode([$doorRef=>$queued[$doorRef]]));
$fast=clone $mixed;
$vals[16071]=32;$updated[16071]=time();
$fast->Dispatch();$fast->Dispatch();
runtimeCheck(count($calls)===count($oldCalls)+1&&end($calls)===[40778,0],'fresh position skips height write and permits zero tilt');
$calls=$oldCalls;
$stale=clone $mixed;$updated[16071]=time()-3600;
$GLOBALS['blindReads']=[];
$stale->Dispatch();
runtimeCheck(!$GLOBALS['blindReads']&&end($calls)===[20659,32],'reading disabled, stale height cannot authorize tilt');
$calls=$oldCalls;
$readProbe=clone $mixed;$parent=IPS_GetParent(16071);
$cfgs[$parent]['CapabilityRead']=true;
$readProbe->Dispatch();$readProbe->Dispatch();
runtimeCheck($GLOBALS['blindReads']===[$parent]&&$calls===$oldCalls,'one targeted read and no immediate write');
$updated[16071]=time();
$readProbe->Dispatch();$readProbe->Dispatch();
runtimeCheck(count($calls)===count($oldCalls)+1&&end($calls)===[40778,0],'fresh read response enables direct tilt');
unset($cfgs[$parent]['CapabilityRead']);
$calls=$oldCalls;$vals[16071]=$oldPosition;$updated[16071]=$oldUpdated;
$mixed->Dispatch();
runtimeCheck(end($calls)===[20659,32],'position sent before tilt');
$sent=json_decode($mixed->GetBuffer('Queue'),true)[$doorRef]['sentAt'];
$vals[16071]=32;$updated[16071]=$sent+1;
$mixed->Dispatch();$mixed->Dispatch();
runtimeCheck(end($calls)===[20659,32],'no immediate slat adjustment');
$settled=json_decode($mixed->GetBuffer('Queue'),true);
$settled[$doorRef]['positionConfirmedAt']=$updated[16071]=time()-3;
$settled[$doorRef]['positionSent']=$settled[$doorRef]['sentAt']=time()-50;
$mixed->SetBuffer('Queue',json_encode($settled));
$matching=clone $mixed;
$prevAngle=[$vals[120017],$updated[120017],$updated[40778]];$updated[40778]=time()-60;
$vals[120017]=1;$updated[120017]=time()-4;
$matching->Dispatch();
runtimeCheck(end($calls)===[20659,32]&&!json_decode($matching->GetBuffer('Queue'),true),'slats within tolerance just before height need no command');
[$vals[120017],$updated[120017],$updated[40778]]=$prevAngle;
$mixed->Dispatch();
runtimeCheck(end($calls)===[40778,0],'zero slat angle sent after fresh feedback');
$calls=$oldCalls;$vals[16071]=$oldPosition;$updated[16071]=$oldUpdated;
$map=array_column($all,null,'ref');
$map[$doorRef]['shadePolicy']='shade';$map[$doorRef]['shadePosition']=95;$map[$doorRef]['shadeTilt']=45;
$programs[0]['members'][0]['mode']='shade';
$defs=array_values(IJSNamedScenes::read('[]',$map,json_encode($programs)));
runtimeCheck($defs[0]['targets'][$doorRef]===['position'=>95,'tilt'=>45],'shade uses individual preset');
$programs[0]['members'][0]['mode']='profile:'.hash('sha256','Sichtschutz');
$profiles=[['name'=>'Sichtschutz','position'=>32,'tilt'=>0]];
$defs=IJSNamedScenes::read('[]',$map,json_encode($programs),json_encode($profiles));
runtimeCheck(reset($defs)['targets'][$doorRef]===['position'=>32,'tilt'=>0],'profile supplies both values');
$profiles[0]['position']=42;
runtimeCheck(!isset(IJSNamedScenes::read('[]',$map,json_encode($programs),json_encode($profiles))[array_key_first($defs)]),'old program revoked');
foreach(['[]','[{"name":"Sichtschutz","position":101,"tilt":0}]'] as $bad){
    try{IJSNamedScenes::read('[]',$map,json_encode($programs),$bad);runtimeCheck(false,'invalid profile rejected');}
    catch(InvalidArgumentException $expected){}
}
[$officeParents,$types,$vals,$updated,$cfgs]=$savedBus;
$vals[22582]=true;
runtimeCheck(!$module->HouseInput(12353,100),'second living room door blocks transfer input');
$vals[22582]=false;
runtimeCheck($module->HouseInput(46924,50),'kitchen via old input');
$module->SetBuffer('Queue','[]');
$restore=$module->HouseTransfer('restore');
runtimeCheck($beforeOld===$cfgs,'restore legacy bindings with house');
runtimeCheck($original===[$actions,$targets,$eventStates,$module->props,$calls],'whole house restore '.$restore);
$testEvent=['ref'=>'x','mappingSeal'=>'a','result'=>'feedback_timeout','at'=>221,'queued'=>99,'positionSent'=>100,
    'startPosition'=>0,'group'=>'NAMED:one','batch'=>'batch1','title'=>'Test','scene'=>'run','target'=>['position'=>100,'tilt'=>0]];
$initial=IJSBlindProgress::timing([],'x','a',30);
runtimeCheck($initial['waitSeconds']===120,'protect 77 second stroke');
$late=IJSBlindProgress::late($testEvent,['value'=>99,'updated'=>236],['value'=>0,'updated'=>90],240);
runtimeCheck($late['result']==='feedback_timeout'&&$late['positionOK']&&!$late['tiltOK'],'late position does not confirm stale tilt');
$late=IJSBlindProgress::late($late,['value'=>99,'updated'=>236],['value'=>0,'updated'=>242],243);
runtimeCheck($late['result']==='feedback_late'&&$late['travelSeconds']===136,'late target recorded');
runtimeCheck(IJSBlindProgress::timing([$late],'x','a',30)['waitSeconds']===166&&IJSBlindProgress::timing([$late],'x','b',30)['samples']===0,'learn per approved mapping');
$down=array_replace($late,['travelSeconds'=>77,'positionSent'=>300]);
$up=array_replace($late,['startPosition'=>100,'target'=>['position'=>0],'travelSeconds'=>71]);
runtimeCheck(IJSBlindProgress::timing([$down,$up,['positionSent'=>500]+$down,['positionSent'=>700]+$up],'x','a',30)['waitSeconds']===107,'adapt after four full strokes');
$learned=IJSBlindProgress::learn([],[$down,$up,$down,['startPosition'=>50]+$down,['positionReused'=>true]+$up],['x'=>'a']);
$stats=IJSBlindProgress::timing([],'x','a',30,$learned);
runtimeCheck($stats['samples']===2&&$stats['up']['seconds']===71&&$stats['down']['seconds']===77,'independent full strokes survive journal rotation');
runtimeCheck(IJSBlindProgress::timing([],'x','new',30,$learned)['samples']===0,'changed channel resets learned values');
$short=IJSBlindProgress::timing([['positionSent'=>900,'travelSeconds'=>25]+$down],'x','a',30,$learned);
runtimeCheck($short['down']['excluded']===1&&$short['down']['seconds']===77&&$short['down']['waitSeconds']===120,'short stroke cannot shorten waiting time');
$progress=IJSBlindProgress::summary([$late],[],['x'=>'a']);
runtimeCheck($progress['scenes']['NAMED:one']['members']['x']['tiltOK']&&str_contains($progress['scenes']['NAMED:one']['label'],'1/1'),'scene status in report');
echo "Jalousiesteuerung Runtime-Mock: $count Prüfungen erfolgreich.\n";


require __DIR__.'/test_blind_voice.php';
