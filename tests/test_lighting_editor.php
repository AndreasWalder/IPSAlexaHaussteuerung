<?php
declare(strict_types=1);
require_once __DIR__.'/../RoomsCatalogConfigurator/libs/LightingEditorTrait.php';
function verify(bool $condition,string $message):void {if(!$condition) throw new RuntimeException($message);}
$source=['global'=>['lighting'=>['dayAllowed'=>true,'dayBrightness'=>80]],'gang'=>['domains'=>['licht'=>['switches'=>[
    'a'=>['title'=>'Lampe','state'=>3,'toggle'=>4,'kiReadOnly'=>true,'custom'=>['keep'=>true]]
]]]]];
$scripts=[1=>IAHLightingCatalog::encode($source),2=>IAHLightingCatalog::encode($source)];
function IPS_ScriptExists(int $id):bool {return isset($GLOBALS['scripts'][$id]);}
function IPS_GetScriptContent(int $id):string {return $GLOBALS['scripts'][$id];}
function IPS_SetScriptContent(int $id,string $source):void {$GLOBALS['scripts'][$id]=$source;}
function IPS_VariableExists(int $id):bool {return in_array($id,[3,4,6,21428,24925,33000,7],true);}
function IPS_GetVariable(int $id):array {return ['VariableType'=>0];}
class EditorHost {
    use RCCLightingEditorTrait;
    public array $backups=[];
    public function ReadPropertyInteger(string $key):int{return $key==='RoomsCatalogEditScriptID'?2:1;}
    private function catalogBackupCurrentEdit(int $id,string $source,string $reason):int {$this->backups[]=$source;return 5;}
    private function reloadAllFromCatalog():void {}
    private function RefreshVisibleLists():void {}
    public array $updates=[];
    public function UpdateFormField(string $name,string $field,mixed $value):void {$this->updates[$name][$field]=$value;}
    public function formData():array {return $this->lightingFormData();}
    public function panel():array {return $this->lightingPanel();}
}
$editor=new EditorHost();
[$rows]=$editor->formData();
verify(count($rows)===1&&$rows[0]['dayBrightness']===80,'global values inherited');
verify($editor->panel()['expanded']===false,'collapsed panel');
$row=$rows[0];$row['nightAllowed']=true;
$originalProd=$scripts[1];$originalEdit=$scripts[2];
ob_start();$editor->SaveLightingSettings(json_encode($row),false);$notice=ob_get_clean();
verify(str_contains($notice,'EDIT gespeichert'),'edit save: '.$notice);
$catalog=IAHVoiceRuleLiteralReader::read($scripts[2]);
$lamp=$catalog['gang']['domains']['licht']['switches']['a'];
verify($lamp['lighting']===['nightAllowed'=>true],'only changed field explicitly stored');
verify($lamp['kiReadOnly']===true&&$lamp['custom']['keep']===true,'permissions and metadata untouched');
verify($scripts[1]===$originalProd&&$editor->backups===[$originalEdit],'prod and backup');
ob_start();$editor->SaveLightingSettings(json_encode($row),false);$stale=ob_get_clean();
verify(str_contains($stale,'veraltet')&&count($editor->backups)===1,'stale form blocked before backup');
[$rows]=$editor->formData();$row=$rows[0];$row['inheritAll']=true;
ob_start();$editor->SaveLightingSettings(json_encode($row),false);ob_end_clean();
$catalog=IAHVoiceRuleLiteralReader::read($scripts[2]);
verify($catalog['gang']['domains']['licht']['switches']['a']['lighting']===[],'reset inherits');
$before=$scripts[2];$backupCount=count($editor->backups);
ob_start();$editor->ConfigureLightingStatus(4,3,'last_command','4,6');$preview=ob_get_clean();
verify(str_contains($preview,'Vorschau')&&$scripts[2]===$before&&count($editor->backups)===$backupCount,'preview only');
ob_start();$editor->ConfigureLightingStatus(4,3,'last_command','6',true);$bad=ob_get_clean();
verify(str_contains($bad,'eigene Schaltbefehl')&&$scripts[2]===$before,'missing own command blocked');
ob_start();$editor->ConfigureLightingStatus(4,3,'last_command','4,99',true);$bad=ob_get_clean();
verify(str_contains($bad,'nicht vorhanden')&&$scripts[2]===$before,'missing alias blocked');
ob_start();$editor->ConfigureLightingStatus(4,3,'last_command','4,6',true);$saved=ob_get_clean();
verify(str_contains($saved,'EDIT gespeichert')&&count($editor->backups)===$backupCount+1&&$scripts[1]===$originalProd,'status configuration EDIT only with one backup');
$lamp=IAHVoiceRuleLiteralReader::read($scripts[2])['gang']['domains']['licht']['switches']['a'];
verify($lamp['lighting']===['statusMode'=>'last_command','statusSources'=>'4,6']&&$lamp['state']===3&&$lamp['toggle']===4,'legacy control and status remain untouched');
ob_start();$editor->ConfigureLightingStatus(4,3,'last_command','4,6',true);$again=ob_get_clean();
verify(str_contains($again,'Bereits konfiguriert')&&count($editor->backups)===$backupCount+1,'repeat idempotent');
[$rows]=$editor->formData();
$row=$rows[0];$row['inheritAll']=true;
ob_start();$editor->SaveLightingSettings(json_encode($row),false);ob_end_clean();
verify(IAHVoiceRuleLiteralReader::read($scripts[2])['gang']['domains']['licht']['switches']['a']['lighting']===$lamp['lighting'],'reset leaves explicit status wiring');
$n=count($editor->backups);
$batch=[['commandId'=>4,'expectedStatusId'=>3,'rule'=>['statusMode'=>'direct','statusSources'=>'','statusCommandReliable'=>false]]];
ob_start();$editor->ConfigureLightingStatusBatch(json_encode($batch),false);$preview=ob_get_clean();
verify(str_contains($preview,'Vorschau')&&count($editor->backups)===$n,'batch preview no write');
ob_start();$editor->ConfigureLightingStatusBatch(json_encode($batch),true);$note=ob_get_clean();
verify(str_contains($note,'EDIT gespeichert')&&count($editor->backups)===$n+1&&$scripts[1]===$originalProd,'batch backup and prod guard');
$entry=IAHVoiceRuleLiteralReader::read($scripts[2])['gang']['domains']['licht']['switches']['a'];
verify($entry['lighting']['statusCommandReliable']===false&&$entry['toggle']===4&&$entry['kiReadOnly']===true,'command authority without permission change');
echo "Lighting catalog EDIT inheritance, backup, permissions and stale form checks passed.\n";


function IPS_SemaphoreEnter($name,$timeout){return true;}
function IPS_SemaphoreLeave($name){}
function IPS_GetParent($id){return 9;}
function IPS_GetObjectIDByIdent($ident,$parent){return $GLOBALS['cabinetId']??false;}
function IPS_CreateVariable($type){verify($type===0,'Boolean output');return 7;}
function IPS_SetIdent($id,$ident){$GLOBALS['cabinetId']=$id;}
function IPS_SetParent($id,$parent){}
function IPS_SetName($id,$name){}
$fixture=['wintergarten'=>['domains'=>['licht'=>['switches'=>[
    'spot_glasschrank_oben'=>['state'=>21428],
    'spot_glasschrank_unten'=>['state'=>24925],
    'spot_glasschrank_oben_und_unten'=>['entityId'=>'light.eg_wintergarten_spot_glasschrank_oben_und_unten',
        'toggle'=>33000,'state'=>21428,'ai'=>['variables'=>['power'=>21428,'status'=>21428,'control'=>33000]]]
]]]]];
$scripts[1]=$scripts[2]=$base=IAHLightingCatalog::encode($fixture);
$n=count($editor->backups);
$editor->updates=[];
ob_start();$editor->PrepareGlassCabinetStatus();$msg=ob_get_clean();
verify(str_contains($msg,'EDIT gespeichert')&&$scripts[1]===$base,'EDIT only: '.$msg);
$sw=IAHLightingCatalog::read(2)[0]['wintergarten']['domains']['licht']['switches'];
$g=$sw['spot_glasschrank_oben_und_unten'];
verify($g['state']===7&&$g['ai']['variables']['status']===7&&$g['toggle']===33000&&$sw['spot_glasschrank_oben']['state']===21428,'separate mirror');
verify($g['lighting']===['statusMode'=>'all_on','statusSources'=>'21428,24925','statusOutputId'=>7,'statusPublishGA'=>''],'local all on');
ob_start();$editor->PrepareGlassCabinetStatus();ob_end_clean();
verify(count($editor->backups)===$n+1,'idempotent');
echo "Glass cabinet migration OK\n";

verify(isset($editor->updates['LightingRows']['values'])&&str_contains($editor->updates['LightingRows']['values'],'21428,24925'),'Visible lighting sources refreshed');
verify($editor->updates['LightingProposals']['values']==='[]','No stale proposals');
$beforeReload=$scripts;
$editor->updates=[];
ob_start();$editor->ReloadLightingEditView();ob_end_clean();
verify($beforeReload===$scripts&&$editor->updates['LightingRows']['values']===IAHLightingCatalog::json($editor->formData()[0]),'Reload current EDIT without writing');
echo "Lighting EDIT refresh OK\n";
