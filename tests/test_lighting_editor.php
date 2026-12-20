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
function IPS_VariableExists(int $id):bool {return in_array($id,[3,4],true);}
class EditorHost {
    use RCCLightingEditorTrait;
    public array $backups=[];
    public function ReadPropertyInteger(string $key):int{return $key==='RoomsCatalogEditScriptID'?2:1;}
    private function catalogBackupCurrentEdit(int $id,string $source,string $reason):int {$this->backups[]=$source;return 5;}
    private function reloadAllFromCatalog():void {}
    private function RefreshVisibleLists():void {}
    public function UpdateFormField(string $name,string $field,mixed $value):void {}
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
echo "Lighting catalog EDIT inheritance, backup, permissions and stale form checks passed.\n";
