<?php
declare(strict_types=1);

require_once __DIR__.'/../RoomsCatalogConfigurator/libs/UpsDataSourceTrait.php';
require_once __DIR__.'/../RoomsCatalogConfigurator/libs/DataSourceEditor.php';
require_once __DIR__.'/../RoomsCatalogConfigurator/libs/DeviceTechnicalAudit.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/SymconScriptSource.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/VoiceRuleLiteralReader.php';

function importCheck(bool $ok, string $reason): void { if (!$ok) throw new RuntimeException($reason); }
function IPS_InstanceExists(int $id): bool { return $id===1234; }
function IPS_GetInstance(int $id): array { return ['ModuleInfo'=>['ModuleID'=>IAHUps::MODULE_ID]]; }
function IPS_GetChildrenIDs(int $id): array { return array_keys($GLOBALS['variables']); }
function IPS_VariableExists(int $id): bool { return isset($GLOBALS['variables'][$id]); }
function IPS_GetObject(int $id): array { return $GLOBALS['variables'][$id]['object']; }
function IPS_GetVariable(int $id): array { return ['VariableType'=>$GLOBALS['variables'][$id]['type']]; }
function IPS_ScriptExists(int $id): bool { return isset($GLOBALS['scripts'][$id]); }
function IPS_GetScriptContent(int $id): string { return $GLOBALS['scripts'][$id]; }
function IPS_SetScriptContent(int $id, string $text): void { $GLOBALS['scripts'][$id]=$text; }

class UpsImportHarness
{
    use RCCUpsDataSourceTrait;
    public array $properties=['RoomsCatalogEditScriptID'=>41,'RoomsCatalogScriptID'=>40,'UpsDataSourceInstanceId'=>1234];
    public array $attributes=[], $backups=[];
    public function ReadPropertyInteger(string $key): int { return $this->properties[$key]; }
    public function ReadAttributeString(string $key): string { return $this->attributes[$key] ?? '{}'; }
    public function WriteAttributeString(string $key, string $text): void { $this->attributes[$key]=$text; }
    public function UpdateFormField(...$args): void {}
    private function loadRoomsCatalog(int $id, string $name): array { return eval(substr(IPS_GetScriptContent($id),5)); }
    private function loadConfiguredCatalog(string $property, string $mode): array { return $this->loadRoomsCatalog($this->ReadPropertyInteger($property),$mode); }
    private function catalogBackupCurrentEdit(int $id, string $original, string $reason): int { $this->backups[]=$original; return count($this->backups); }
    private function reloadAllFromCatalog(): void {}
    private function RefreshVisibleLists(): void {}
}
// Match a real UPS installation: object IDs are commonly five digits.
$index=12000;
foreach (IAHUps::schema() as $ident=>$definition) {
    $GLOBALS['variables'][++$index]=['object'=>['ParentID'=>1234,'ObjectIdent'=>$ident], 'type'=>$definition[0]];
}
$original="<?php\nreturn ['existing_room'=>['display'=>'Büro']];\n";
$GLOBALS['scripts']=[40=>$original,41=>$original];
$h=new UpsImportHarness();
$invoke=static function(string $method)use($h):string { ob_start();$h->$method();return ob_get_clean(); };
$invoke('ImportUpsDataSourceToEdit');
importCheck($GLOBALS['scripts'][41]===$original && $h->backups===[], 'Import requires a preview');
$invoke('PreviewUpsDataSource');
importCheck($GLOBALS['scripts'][41]===$original, 'Preview is read-only');
$GLOBALS['scripts'][41]="<?php\nreturn [];\n";
$invoke('ImportUpsDataSourceToEdit');
importCheck($h->backups===[], 'Changed EDIT invalidates preview');
$GLOBALS['scripts'][41]=$original;
$invoke('PreviewUpsDataSource');
$message=$invoke('ImportUpsDataSourceToEdit');
$edit=eval(substr($GLOBALS['scripts'][41],5));
importCheck(RCCDeviceTechnicalAudit::isLiteralArraySource($GLOBALS['scripts'][41])
    && IAHVoiceRuleLiteralReader::read($GLOBALS['scripts'][41])===$edit,
    'USV import must produce the exact safe literal format accepted by EDIT NACH PROD');
importCheck(str_contains($message,'gespeichert') && isset($edit['dataSources']['ups_1234']), 'Actual import writes the UPS source');
importCheck($edit['existing_room']['display']==='Büro' && $GLOBALS['scripts'][40]===$original, 'Existing rooms and PROD preserved');
importCheck($h->backups===[$original], 'Verified import retains original EDIT in backup');
importCheck(!RCCDeviceTechnicalAudit::isLiteralArraySource('<?php echo "side effect"; return [];'), 'Executable catalogs are rejected');
$edit['dataSources']['ups_1234']['metrics']['RuntimeMinutes']['enabled']=false;
$edit['dataSources']['ups_1234']['kiEnabled']=false;
$GLOBALS['scripts'][41]="<?php\nreturn ".var_export($edit,true).";\n";
$invoke('PreviewUpsDataSource');$invoke('ImportUpsDataSourceToEdit');
$updated=eval(substr($GLOBALS['scripts'][41],5));
importCheck(IAHVoiceRuleLiteralReader::read($GLOBALS['scripts'][41])===$updated,
    'Reimport with five-digit variable IDs remains a publishable literal array');
importCheck($updated['dataSources']['ups_1234']['kiEnabled']===false
    && $updated['dataSources']['ups_1234']['metrics']['RuntimeMinutes']['enabled']===false, 'Reimport preserves revoked grants');
importCheck($updated['dataSources']['ups_1234']['allowWrites']===false, 'No write capability can be imported');

$virtual=RCCDataSourceEditor::sourceRows($updated);
$upsRows=array_values(array_filter($virtual,static fn(array $row):bool=>($row['key']??'')==='ups_1234'));
importCheck(count($upsRows)===1 && $upsRows[0]['domain']==='energie'
    && $upsRows[0]['group']==='usv' && $upsRows[0]['roomLabel']==='Haus'
    && $upsRows[0]['kiReadOnly']===true,
    'IPSUSV is visible in the RoomsCatalog device table as a read-only energy source');
$pending=RCCDataSourceEditor::pendingUpsRows($updated,$original===null?[]:eval(substr($original,5)));
importCheck(count($pending)===1 && $pending[0]['changeKind']==='Neu'
    && $pending[0]['key']==='ups_1234',
    'New IPSUSV source is displayed in the EDIT versus PROD pending list');
importCheck(RCCDataSourceEditor::pendingUpsRows($updated,$updated)===[],
    'UPS pending row disappears after full EDIT to PROD publication');
$editForm=json_decode($h->GetUpsDataSourceEditForm('ups_1234'),true,512,JSON_THROW_ON_ERROR);
$list=array_values(array_filter($editForm,static fn(array $x):bool=>($x['name']??'')==='UpsMetrics'));
importCheck(count($list)===1 && count($list[0]['values'])===count(IAHUps::schema()),
    'UPS gear editor exposes all available device metrics');
$invokeUps=static function(string $method,array $args)use($h):string {
    ob_start();$h->$method(...$args);return ob_get_clean();
};
$edited=$invokeUps('SaveUpsDataSourceOverview',['ups_1234','USV Server',true]);
$renamed=eval(substr($GLOBALS['scripts'][41],5));
importCheck(str_contains($edited,'EDIT') && $renamed['dataSources']['ups_1234']['title']==='USV Server'
    && $GLOBALS['scripts'][40]===$original, 'USV name can be changed in EDIT without modifying PROD');
$disabled=$invokeUps('SetUpsMetricEnabled',['ups_1234','LoadPercent',false]);
$changed=eval(substr($GLOBALS['scripts'][41],5));
importCheck(IAHVoiceRuleLiteralReader::read($GLOBALS['scripts'][41])===$changed,
    'Editing USV measurements does not reintroduce dynamic ID arithmetic');
importCheck(str_contains($disabled,'EDIT') && $changed['dataSources']['ups_1234']['metrics']['LoadPercent']['enabled']===false
    && $changed['dataSources']['ups_1234']['allowWrites']===false
    && $changed['dataSources']['ups_1234']['readOnly']===true
    && $GLOBALS['scripts'][40]===$original,
    'UPS metric permissions are editable only for read access and never affect PROD');
importCheck(count(RCCDataSourceEditor::pendingUpsRows($changed,$updated))===1
    && RCCDataSourceEditor::pendingUpsRows($changed,$updated)[0]['changeKind']==='Geaendert',
    'UPS changed title and permissions appear in pending changes');

// Previously, SymconScriptSource::normalize() transformed 5-digit IDs
// into arithmetic expressions. They are executable PHP but not literal data.
$legacy=IAHSymconScriptSource::normalize("<?php\nreturn ".var_export($changed,true).";\n");
importCheck($legacy!==$GLOBALS['scripts'][41]
    && !RCCDeviceTechnicalAudit::isLiteralArraySource($legacy)
    && IAHVoiceRuleLiteralReader::read($legacy)===null,
    'Regression fixture reproduces the old arithmetic-ID catalog defect');
$literalSource=$GLOBALS['scripts'][41];
$GLOBALS['scripts'][41]=$legacy;
$legacyPreview=$invoke('PreviewUpsDataSource');
importCheck(str_contains($legacyPreview,'EDIT ALS STATISCHES ARRAY REPARIEREN')
    && $GLOBALS['scripts'][41]===$legacy,
    'Legacy dynamic EDIT is safely refused and refers to backed-up repair');
$GLOBALS['scripts'][41]=$literalSource;

echo "USV preview, EDIT import, backup and reimport tests passed.\n";
