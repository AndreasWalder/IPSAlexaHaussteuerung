<?php
declare(strict_types=1);
class IPSModule {
    public int $InstanceID=71;
    public array $p=[],$a=[],$v=[];
    public function Create(){}
    public function ApplyChanges(){}
    public function RegisterPropertyBoolean($k,$v){$this->p[$k]=$v;}
    public function RegisterPropertyInteger($k,$v){$this->p[$k]=$v;}
    public function RegisterPropertyString($k,$v){$this->p[$k]=$v;}
    public function RegisterAttributeString($k,$v){$this->a[$k]=$v;}
    public function RegisterVariableString($k,$n,$p,$o){$this->v[$k]='';}
    public function RegisterVariableBoolean($k,$n,$p,$o){$this->v[$k]=false;}
    public function RegisterTimer(...$a){}
    public function SetTimerInterval(...$a){}
    public function EnableAction(...$a){}
    public function DisableAction(...$a){}
    public function ReadPropertyBoolean($k){return $this->p[$k];}
    public function ReadPropertyInteger($k){return $this->p[$k];}
    public function ReadPropertyString($k){return $this->p[$k];}
    public function WriteAttributeString($k,$v){$this->a[$k]=$v;}
    public function ReadAttributeString($k){return $this->a[$k];}
    public function SetValue($k,$v){$this->v[$k]=$v;}
    public function GetValue($k){return $this->v[$k];}
}
require_once __DIR__.'/../IPSHouseMode/module.php';
require_once __DIR__.'/../libs/AdaptiveLightingCore.php';
require_once __DIR__.'/../libs/UnifiedHouseDiagnostics.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/HomeDiagnosticsVoice.php';
function ok(bool $b,string $label): void {if(!$b)throw new RuntimeException($label);}
$n=IAHHouseMode::NIGHT_ID;$d=IAHHouseMode::DAY_ID;
$module=new IPSHouseMode();$module->Create();
$values=[$n=>true,$d=>false];$commands=[];$failId=0;
$kernelRunlevel=10103;$instanceStatus=102;$configReads=0;$configWarning=false;
function IPS_GetKernelRunlevel(){return $GLOBALS['kernelRunlevel'];}
function IPS_GetInstanceListByModuleID($id){return $id===IAHHouseMode::MODULE?[71]:[];}
function IPS_InstanceExists($id){return in_array($id,[41815,38400,71],true);}
function IPS_VariableExists($id){global $values;return isset($values[$id])||$id===72;}
function IPS_GetParent($id){return $id===IAHHouseMode::NIGHT_ID?41815:($id===IAHHouseMode::DAY_ID?38400:71);}
function IPS_GetInstance($id){return ['InstanceStatus'=>$id===71?$GLOBALS['instanceStatus']:102,'ModuleInfo'=>['ModuleName'=>$id===41815?'KNX DPT 1':'KNX EIS Gruppe']];}
function IPS_GetConfiguration($id){global $module,$configReads,$configWarning;if($id===71){++$configReads;if($configWarning){trigger_error('InstanceInterface is not available',E_USER_WARNING);return false;}}return json_encode($id===71?$module->p:($id===41815?['Address1'=>5,'Address2'=>0,'Address3'=>3,'CapabilityWrite'=>true]:['GroupAddress'=>'5/0/2']));}
function IPS_GetVariable($id){return ['VariableType'=>0,'VariableAction'=>IPS_GetParent($id),'VariableCustomAction'=>0,'VariableUpdated'=>time(),'VariableChanged'=>time()-1];}
function HasAction($id){return true;}
function IPS_GetObjectIDByIdent($ident,$id){return $ident==='Report'&&$id===71?72:0;}
function IPS_GetChildrenIDs($id){return [];}
function IPS_GetVariableEventList($id){return [];}
function IPS_GetName($id){return 'test';}
function IPS_ScriptExists($id){return false;}
function IPS_SemaphoreEnter(...$a){return true;}
function IPS_SemaphoreLeave(...$a){return true;}
function GetValue($id){global $module,$values;return $id===72?$module->v['Report']:$values[$id];}
function RequestAction($id,$v){global $values,$commands,$failId;$commands[]=[$id,$v];if($id===$failId)return false;$values[$id]=$v;return true;}
$state=static fn(bool $x)=>['available'=>true,'value'=>$x,'updated'=>time()];
ok(IAHHouseMode::observe($state(true),$state(false))['mode']==='night','inverted KNX flags night');
ok(IAHHouseMode::observe($state(false),$state(true))['mode']==='day','inverted KNX flags day');
ok(!IAHHouseMode::observe($state(false),$state(false))['known'],'both zero unknown');
ok(!IAHHouseMode::observe($state(true),$state(true))['known'],'both one unknown');
ok(!IAHHouseMode::observe(['available'=>true,'value'=>true,'updated'=>0],$state(false))['known'],'uninitialized unknown');
try{$module->SetMode('day');throw new LogicException('unsafe');}catch(RuntimeException $e){}
ok($commands===[],'blocked default');
$module->Tick();$module->Tick();ok(IAHHouseMode::current()['mode']==='night','two stable observations, no writes');
$reads=$configReads;
$kernelRunlevel=10102;
ok(IAHHouseMode::current()['mode']==='unknown'&&$configReads===$reads,'kernel initialization must not read an instance configuration or fall back');
$kernelRunlevel=10103;
foreach([101,103,104,105,106,200] as $status){$instanceStatus=$status;ok(IAHHouseMode::current()['mode']==='unknown'&&$configReads===$reads,'non-active instance must not read configuration');}
$instanceStatus=102;$configWarning=true;
$externalWarnings=0;
set_error_handler(static function()use(&$externalWarnings){++$externalWarnings;return true;});
ok(IAHHouseMode::current()['mode']==='unknown','interface race is unknown, not an exception or legacy fallback');
ok($externalWarnings===0&&$configReads===$reads+1,'interface warning handled locally');
trigger_error('handler restoration check',E_USER_WARNING);
ok($externalWarnings===1,'outer error handler restored');restore_error_handler();
$configWarning=false;ok(IAHHouseMode::current()['mode']==='night'&&$commands===[],'automatic recovery without device writes');
$module->p['PublishKNX']=true;$module->p['LegacyReviewed']=true;
$module->SetMode('day');ok($commands===[[$n,false],[$d,true]],'old flag clear then new set');
$module->Tick();ok(IAHHouseMode::current()['mode']==='unknown','settling blocks automation');
$module->Tick();ok(IAHHouseMode::current()['mode']==='day','confirmed new mode');
$module->a['LastCommand']='{}';$module->SetMode('day');ok(count($commands)===2,'idempotent no extra telegrams');
$module->a['LastCommand']='{}';$failId=$n;
try{$module->SetMode('night');throw new LogicException('failure not reported');}catch(RuntimeException $e){}
ok($values[$n]===false&&$values[$d]===false,'partial failure not hidden or blindly rolled back');
ok(IAHHouseMode::current()['mode']==='unknown','inconsistent feedback blocks');
ok(IAHHouseMode::transition('',IAHHouseMode::observe($state(true),$state(false)))===null,'no rule on startup');
ok(IAHHouseMode::transition('day',IAHHouseMode::observe($state(true),$state(false)))==='night','explicit transition');
ok(IAHHouseMode::typedValue('true',0)===true,'typed boolean');
try{IAHHouseMode::typedValue('"true"',0);throw new LogicException('untyped');}catch(RuntimeException $e){}
date_default_timezone_set('Europe/Vienna');
$catalog=['gang'=>['domains'=>['licht'=>['switches'=>['a'=>['title'=>'Lampe','state'=>1,'toggle'=>2]]],'sensoren'=>['bewegung'=>['m'=>['title'=>'Bewegung','ai'=>['type'=>'motion','variables'=>['motion'=>3]]]]]]]];
$rows=IAHLightingCatalog::rows($catalog);[$light,$motion]=array_keys($rows);
$catalog=IAHLightingCatalog::setRule($catalog,$rows[$light]['path'],['enabled'=>true,'dayAllowed'=>true,'nightAllowed'=>true,'motionRef'=>$motion,'nightBrightness'=>12,'manualHoldSeconds'=>900]);
$rows=IAHLightingCatalog::rows($catalog);$on=false;
$read=static function($id)use(&$on){return ['available'=>true,'value'=>$id===3?true:$on];};
$now=strtotime('2026-12-28 14:00:00');$mode=['known'=>true,'mode'=>'night'];
$r=IAHAdaptiveLightingCore::evaluate($rows,$read,$now,[],$mode);
ok($r['items'][0]['period']==='night'&&$r['items'][0]['brightness']===12,'night overrides daytime clock');
$r=IAHAdaptiveLightingCore::evaluate($rows,$read,$now,[],['known'=>false,'mode'=>'unknown']);
ok($r['items'][0]['proposal']==='unknown','unknown central does not fall back to clock');
$on=true;$r=IAHAdaptiveLightingCore::evaluate($rows,$read,$now,[],$mode);$on=false;
$r=IAHAdaptiveLightingCore::evaluate($rows,$read,$now+5,$r['memory'],$mode);
ok($r['items'][0]['proposal']==='blocked','observed OFF during occupancy blocks retrigger');
$h=IAHUnifiedHouseDiagnostics::trafficHotspots(['topKeys'=>['knx:1/4/53'=>12049]],[],$now);
ok($h[0]['state']==='historical_only','historical traffic distinguished');
$w=IAHUnifiedHouseDiagnostics::warningSummary(['28.12.2026 12:00:00 | error','undated Warning'],strtotime('2026-12-28 11:00:00'),$now);
ok($w['groups'][0]['sincePreviousExport']===1&&$w['groups'][1]['undatedRows']===1,'dated vs undated warnings');
ok(IAHHomeDiagnosticsVoice::kind('Ist Tag oder Nacht?')==='houseMode'&&IAHHomeDiagnosticsVoice::kind('Schalte Nacht ein')===null,'Alexa read-only route, commands remain approved voice rules');
echo "House mode, guarded KNX actions, scene precedence, override and diagnostics passed.\n";
