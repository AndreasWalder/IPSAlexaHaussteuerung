<?php
declare(strict_types=1);
class IPSModule {
    public int $InstanceID=20;
    public array $attrs=[];
    public function Create(){}
    public function ApplyChanges(){}
    public function RegisterPropertyBoolean($n,$v){$this->reg($n,$v);}
    public function RegisterPropertyInteger($n,$v){$this->reg($n,$v);}
    public function RegisterPropertyString($n,$v){$this->reg($n,$v);}
    private function reg($n,$v){$GLOBALS['props'][$this->InstanceID][$n]??=$v;}
    public function ReadPropertyBoolean($n){return $GLOBALS['props'][$this->InstanceID][$n]??false;}
    public function ReadPropertyInteger($n){return $GLOBALS['props'][$this->InstanceID][$n]??0;}
    public function ReadPropertyString($n){return $GLOBALS['props'][$this->InstanceID][$n]??'';}
    public function RegisterAttributeBoolean($n,$v){$this->attrs[$n]??=$v;}
    public function WriteAttributeBoolean($n,$v){$this->attrs[$n]=$v;}
    public function ReadAttributeBoolean($n){return $this->attrs[$n]??false;}
    public function SetVisualizationType($n){return true;}
    public function SetStatus($n){}
    public function RegisterReference($n){}
    public function UpdateFormField($n,$f,$v){$GLOBALS['fields'][$n][$f]=$v;}
}
require_once __DIR__.'/../IPSHausmusik/module.php';
$count=0;
function ck($ok,$msg){global $count;if(!$ok)throw new RuntimeException($msg);++$count;}
function IPS_InstanceExists($id){return in_array($id,[10,20,21,30],true);}
function IPS_GetInstance($id){return ['ModuleInfo'=>['ModuleID'=>$id===10?'{F528D4D0-5729-4315-AE88-9BBABDBD0392}':IAHMusicSettings::MODULE]];}
function IPS_GetInstanceListByModuleID($g){return $g===IAHMusicSettings::MODULE?[20,21]:[];}
function IPS_GetProperty($id,$n){return $GLOBALS['props'][$id][$n]??false;}
function IPS_SetProperty($id,$n,$v){$GLOBALS['staged'][$id][$n]=$v;return true;}
function IPS_HasChanges($id){return !empty($GLOBALS['staged'][$id]);}
function IPS_ResetChanges($id){unset($GLOBALS['staged'][$id]);return true;}
function IPS_ApplyChanges($id){$GLOBALS['props'][$id]=array_replace($GLOBALS['props'][$id],$GLOBALS['staged'][$id]??[]);unset($GLOBALS['staged'][$id]);return true;}
function IPS_ObjectExists($id){return isset($GLOBALS['parents'][$id]);}
function IPS_CategoryExists($id){return $id===30;}
function IPS_GetParent($id){return $GLOBALS['parents'][$id]??0;}
function IPS_GetChildrenIDs($id){return array_keys(array_filter($GLOBALS['parents'],fn($v)=>$v===$id));}
function IPS_LinkExists($id){return isset($GLOBALS['links'][$id]);}
function IPS_GetLink($id){return ['TargetID'=>$GLOBALS['links'][$id]];}
function IPS_CreateLink(){$id=100+count($GLOBALS['links']);$GLOBALS['links'][$id]=0;return $id;}
function IPS_DeleteLink($id){unset($GLOBALS['links'][$id],$GLOBALS['parents'][$id]);return true;}
function IPS_SetParent($id,$p){$GLOBALS['parents'][$id]=$p;return true;}
function IPS_SetName($id,$n){return true;}
function IPS_SetLinkTargetID($id,$t){$GLOBALS['links'][$id]=$t;return true;}
function IPS_SetHidden($id,$v){return true;}
function IAH_HausmusikDiagnosticData($id){return json_encode(['owner'=>IAHMusicSettings::owner($id),'actionCurrent'=>true,'actionId'=>90,'logs'=>[['at'=>'test','message'=>'music_test']]]);}
$props=[10=>array_replace(IAHMusicSettings::DEFAULTS,['OwnAudioEnabled'=>true,'OwnAudioNavPassword'=>'fictional-secret','OwnAudioNavSigningKey'=>str_repeat('a',64),'OwnAudioTestEchoId'=>30]),21=>['HaussteuerungID'=>10,'MusicSettingsOwn'=>false,'MusicSettingsSourceID'=>0]];
$parents=[10=>0,20=>0,21=>0,30=>0];$links=[];
$m=new IPSHausmusik();$m->Create();$props[20]['HaussteuerungID']=10;
ck(IAHMusicSettings::owner(10)===0,'old configuration remains before transfer');
$m->ApplyChanges();ck(count($links)===1&&$links[100]===20&&$parents[100]===10,'automatically link under house');
$m->ApplyChanges();ck(count($links)===1,'link idempotent');
ck($m->ImportLegacyMusicSettings(),'explicit migration staged');
ck(IAHMusicSettings::owner(10)===0,'not active before ApplyChanges');
IPS_ApplyChanges(20);$m->ApplyChanges();
ck(IAHMusicSettings::owner(10)===20,'single configuration owner');
ck($props[20]['OwnAudioNavPassword']==='fictional-secret'&&$props[10]['OwnAudioNavPassword']==='fictional-secret','copied and legacy retained');
ck(!$m->ImportLegacyMusicSettings(),'cannot overwrite migrated values');
IPS_SetProperty(20,'MusicVisualizationCategory',30);IPS_ApplyChanges(20);$m->ApplyChanges();
ck(count($links)===2&&$parents[101]===30,'category tile link');
$cfg=json_decode($m->GetConfigurationForm(),true);
ck(is_array($cfg)&&!str_contains(json_encode($cfg),'fictional-secret'),'form diagnostic contains no password');
$m->RefreshMusicDiagnostics();
ck(!str_contains($fields['MusicDiagExport']['value'],'fictional-secret')&&str_contains($fields['MusicDiagExport']['value'],'music_test'),'redacted copyable diagnosis');
$props[21]['MusicSettingsOwn']=true;$props[21]['MusicSettingsSourceID']=10;
ck(IAHMusicSettings::owner(10)===-1,'more than one owner fails closed');
echo "OK: $count settings/link tests\n";
