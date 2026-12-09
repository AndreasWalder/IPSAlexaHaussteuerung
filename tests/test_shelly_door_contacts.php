<?php
declare(strict_types=1);

require_once __DIR__.'/../RoomsCatalogConfigurator/libs/ShellyDoorContactsTrait.php';
require_once __DIR__.'/../RoomsCatalogConfigurator/libs/GuidedDiscovery.php';
require_once __DIR__.'/../RoomsCatalogConfigurator/libs/DeviceTechnicalAudit.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/VoiceRuleLiteralReader.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/KIHouseController.php';

function doorCheck(bool $ok,string $why): void { if(!$ok)throw new RuntimeException($why); }
$GLOBALS['doorObjects']=[
    47964=>['ObjectType'=>2,'ObjectIdent'=>'Contact','ParentID'=>27933],
    24014=>['ObjectType'=>2,'ObjectIdent'=>'Contact','ParentID'=>25417],
    10096=>['ObjectType'=>2,'ObjectIdent'=>'Value','ParentID'=>900],
];
$GLOBALS['doorScripts']=[];$GLOBALS['doorLogged']=[];$GLOBALS['doorArchiveCalls']=[];
$GLOBALS['doorApplied']=[];$GLOBALS['doorHistory']=[];$GLOBALS['doorProfile']='';
function IPS_InstanceExists(int $id): bool { return in_array($id,[90,27933,25417],true); }
function IPS_GetInstance(int $id): array { return ['ModuleInfo'=>['ModuleID'=>$id===90
    ?'{43192F0B-135B-4CE7-A0A7-1475603F3060}':'{3551089F-4CDF-4440-B7FA-3ACB88CAD23F}']]; }
function IPS_VariableExists(int $id): bool { return isset($GLOBALS['doorObjects'][$id]); }
function IPS_GetVariable(int $id): array { return ['VariableType'=>0,'VariableAction'=>0,
    'VariableCustomAction'=>0,'VariableProfile'=>$GLOBALS['doorProfile'],'VariableCustomProfile'=>'']; }
function IPS_GetVariableProfile(string $profile): array { return ['Associations'=>[]]; }
function IPS_GetObject(int $id): array { return $GLOBALS['doorObjects'][$id]; }
function IPS_ScriptExists(int $id): bool { return isset($GLOBALS['doorScripts'][$id]); }
function IPS_GetScriptContent(int $id): string { return $GLOBALS['doorScripts'][$id]; }
function IPS_SetScriptContent(int $id,string $source): bool { $GLOBALS['doorScripts'][$id]=$source;return true; }
function IPS_ApplyChanges(int $id): void { $GLOBALS['doorApplied'][]=$id; }
function AC_GetLoggingStatus(int $archive,int $id): bool { return !empty($GLOBALS['doorLogged'][$id]); }
function AC_SetLoggingStatus(int $archive,int $id,bool $enabled): bool {
    doorCheck($archive===90,'Only the configured archive is changed');
    $GLOBALS['doorLogged'][$id]=$enabled;return true;
}
function AC_GetAggregationVariables(int $archive,bool $all): array {
    return array_map(static fn($id)=>['VariableID'=>$id,'AggregationActive'=>true],array_keys($GLOBALS['doorHistory']));
}
function AC_GetLoggedValues(int $archive,int $id,int $from,int $to,int $limit): array {
    $GLOBALS['doorArchiveCalls'][]=[$archive,$id];
    $rows=array_values(array_filter($GLOBALS['doorHistory'][$id]??[],static fn($r)=>$r['TimeStamp']>=$from&&$r['TimeStamp']<=$to));
    usort($rows,static fn($a,$b)=>$b['TimeStamp']<=>$a['TimeStamp']);
    return array_slice($rows,0,$limit);
}
function GetValue(int $id): bool { return false; }
function IPS_LogMessage(string $channel,string $message): void { $GLOBALS['doorLogs'][]=$message; }

class DoorImportHarness
{
    use RCCShellyDoorContactsTrait;
    public array $backups=[];
    public function ReadPropertyInteger(string $key): int { return $key==='RoomsCatalogEditScriptID'?41:40; }
    private function roomMap(array $catalog): array { return $catalog['rooms']??$catalog; }
    private function catalogBackupCurrentEdit(int $id,string $source,string $reason): int { $this->backups[]=$source;return 99; }
    private function huaweiEditorArchiveId(): int { return 90; }
    private function reloadAllFromCatalog(): void {}
    private function RefreshVisibleLists(): void {}
}
$oldDoor=['title'=>'EG Wintergarten Tür Flur','kiEnabled'=>true,'kiReadOnly'=>true,
    'ai'=>['version'=>1,'type'=>'door','variables'=>['open'=>10096]]];
$base=[
    'garderobe'=>['display'=>'Garderobe','floor'=>'EG','custom'=>'keep','domains'=>[]],
    'wintergarten'=>['display'=>'Wintergarten','floor'=>'EG','domains'=>['sensoren'=>['tueren'=>['flur'=>$oldDoor]]]],
    'dataSources'=>['private'=>['enabled'=>false]],
];
$encode=static fn(array $c):string=>"<?php\nreturn ".var_export($c,true).";\n";
$GLOBALS['doorScripts']=[40=>$encode($base),41=>$encode($base)];
$h=new DoorImportHarness();
$import=static function()use($h):string{ob_start();$h->ImportShellyDoorContactsToEdit();return ob_get_clean();};
$message=$import();$catalog=IAHVoiceRuleLiteralReader::read($GLOBALS['doorScripts'][41]);
doorCheck(str_contains($message,'2 neue Türkontakte'),$message);
doorCheck($GLOBALS['doorScripts'][40]===$encode($base),'PROD is never written by the importer');
doorCheck($catalog['wintergarten']['domains']['sensoren']['tueren']['flur']===$oldDoor,'Existing Wintergarten door is preserved');
doorCheck($catalog['dataSources']===$base['dataSources']&&$catalog['garderobe']['custom']==='keep','Other catalog fields preserved');
$front=$catalog['garderobe']['domains']['sensoren']['tueren']['haustuer'];
$winter=$catalog['wintergarten']['domains']['sensoren']['tueren']['wintergartentuer'];
doorCheck($front['ai']['variables']===['open'=>47964]&&$winter['ai']['variables']===['open'=>24014],'Exact contact feedback, not gateway or rotation, is bound');
doorCheck($front['kiReadOnly']===true&&$front['ai']['stateMapping']===['open'=>true,'closed'=>false],'Read-only contact semantics');
doorCheck(count($h->backups)===1&&array_keys($GLOBALS['doorLogged'])===[47964,24014]
    && $GLOBALS['doorApplied']===[90],'One backup and only two contact recordings');
doorCheck(str_contains($import(),'0 neue Türkontakte')&&count($h->backups)===1,'Reimport is idempotent and creates no extra backup');
$GLOBALS['doorScripts'][41]=$encode(['rooms'=>$base,'metadata'=>['keep'=>true]]);
doorCheck(str_contains($import(),'2 neue Türkontakte'),'Wrapped catalogs are supported');
$wrapped=IAHVoiceRuleLiteralReader::read($GLOBALS['doorScripts'][41]);
doorCheck($wrapped['metadata']===['keep'=>true]&&isset($wrapped['rooms']['garderobe']['domains']['sensoren']['tueren']['haustuer']),'Wrapper metadata preserved');
$revoked=$catalog;$revoked['garderobe']['domains']['sensoren']['tueren']['haustuer']['kiEnabled']=false;
$GLOBALS['doorScripts'][41]=$encode($revoked);$GLOBALS['doorLogged']=[];
$import();
doorCheck($GLOBALS['doorScripts'][41]===$encode($revoked)&&!isset($GLOBALS['doorLogged'][47964]),'Reimport preserves revoked KI permission and does not enable its logging');
$GLOBALS['doorScripts'][41]=$encode($base);$GLOBALS['doorObjects'][24014]['ParentID']=27933;
$before=count($h->backups);$GLOBALS['doorLogged']=[];
doorCheck(str_contains($import(),'andere Herkunft')&&$GLOBALS['doorScripts'][41]===$encode($base)
    && count($h->backups)===$before&&$GLOBALS['doorLogged']===[],'Wrong parent fails atomically before catalog/archive writes');
$GLOBALS['doorObjects'][24014]['ParentID']=25417;
$missingRoom=$base;unset($missingRoom['wintergarten']);
$GLOBALS['doorScripts'][41]=$encode($missingRoom);
$before=count($h->backups);
doorCheck(str_contains($import(),'Raum EG Wintergarten')&&$GLOBALS['doorScripts'][41]===$encode($missingRoom)
    && count($h->backups)===$before,'Missing second room cannot partially import the first contact');
$GLOBALS['doorScripts'][41]='<?php $GLOBALS["doorUnsafeExecuted"]=true; return [];';
$import();doorCheck(!isset($GLOBALS['doorUnsafeExecuted']),'No dynamic catalog execution');

$now=time();$frontAt=$now-70;$winterAt=$now-100;
$GLOBALS['doorHistory']=[
    47964=>[['TimeStamp'=>$now-20,'Value'=>false],['TimeStamp'=>$frontAt,'Value'=>true],['TimeStamp'=>$now-90,'Value'=>false]],
    24014=>[['TimeStamp'=>$now-30,'Value'=>false],['TimeStamp'=>$winterAt,'Value'=>true]],
    10096=>[['TimeStamp'=>$now-1,'Value'=>true]],
];
$ask=static fn(string $q,array $c):array=>iah_rc_voice($q,['archive_control_id'=>90],$c);
foreach(['Wann war die Haustür offen?','Wann war die Haustuer offen?','Wann wurde die Haustür zuletzt geöffnet?',
    'wann war zum schluss die haus tür auf','wann war zum schluss die haus tür offen',
    'Wann war die Haus Tür zum Schluss offen?','Wann war die Haustür das letzte Mal auf?',
    'Wann war zuletzt die Haustür geöffnet?'] as $question){
    $answer=$ask($question,$catalog);
    doorCheck(($answer['answerSource']??'')==='door_archive'&&$answer['historyDiagnostics']['timestamp']===$frontAt,
        $question.' must use the last actual open record: '.json_encode($answer));
}
$apiCalls=0;
$quota=static function()use(&$apiCalls):never{
    $apiCalls++;throw IAHHouseQueryFailure::fromHttp(429,'{"error":{"code":"insufficient_quota"}}');
};
$apiFallback=iah_rc_voice('wann war zum schluss die haus tür auf',
    ['archive_control_id'=>90,'api_key'=>'mock','api_first'=>true],$catalog,$quota);
doorCheck($apiCalls===1 && $apiFallback['handled'] && $apiFallback['historyDiagnostics']['timestamp']===$frontAt
    && str_contains($apiFallback['answer'],'Guthaben') && str_contains($apiFallback['answer'],'lokale Auswertung')
    && $apiFallback['displayIcon']==='door','Reported door wording tries API first, then announces quota error and reads actual open record');
foreach(['Wann war die Wintergartentür offen?','Wann war die Tür im Wintergarten offen?','Wann war die Wintergarten Tür offen?'] as $question){
    $answer=$ask($question,$catalog);
    doorCheck(($answer['historyDiagnostics']['timestamp']??0)===$winterAt,$question.' must not use the other Wintergarten door');
}
doorCheck(array_unique(array_column($GLOBALS['doorArchiveCalls'],0))===[90],'Only configured archive queried');
doorCheck(!in_array(10096,array_column($GLOBALS['doorArchiveCalls'],1),true),'Other room door is never read for the exact aliases');
$stamp=(new DateTimeImmutable('@'.$winterAt))->setTimezone(new DateTimeZone('Europe/Vienna'));
doorCheck(str_contains($answer['answer'],$stamp->format('H:i:s')),'Archive time is expressed in Europe/Vienna');
$GLOBALS['doorArchiveCalls']=[];$answer=$ask('Wann war die Haustür offen?',$revoked);
doorCheck($GLOBALS['doorArchiveCalls']===[]&&($answer['answerSource']??'')!=='door_archive','Revoked device cannot be queried');
unset($GLOBALS['doorHistory'][47964]);$answer=$ask('Wann war die Haustür offen?',$catalog);
doorCheck(str_contains($answer['answer'],'noch keine Kontaktwerte'),'Missing history is not fabricated from current state or changed time');
$GLOBALS['doorHistory'][47964]=[];
for($i=0;$i<300;$i++)$GLOBALS['doorHistory'][47964][]=['TimeStamp'=>$now-$i,'Value'=>false];
$GLOBALS['doorHistory'][47964][]=['TimeStamp'=>$now-301,'Value'=>true];
$answer=$ask('Wann war die Haustür offen?',$catalog);
doorCheck($answer['historyDiagnostics']['timestamp']===$now-301,'Latest opening is found beyond the first archive page');
$inverted=$catalog;$inverted['garderobe']['domains']['sensoren']['tueren']['haustuer']['ai']['stateMapping']=['open'=>false,'closed'=>true];
$GLOBALS['doorHistory'][47964]=[['TimeStamp'=>$now-20,'Value'=>true],['TimeStamp'=>$frontAt,'Value'=>false]];
doorCheck($ask('Wann war die Haustür offen?',$inverted)['historyDiagnostics']['timestamp']===$frontAt,'Explicit inverted contact mapping is respected');
$GLOBALS['doorHistory'][47964]=[['TimeStamp'=>$now-20,'Value'=>'invalid'],['TimeStamp'=>$frontAt,'Value'=>true]];
doorCheck($ask('Wann war die Haustür offen?',$catalog)['historyDiagnostics']['partial'],'Unknown recent feedback prevents a definite latest claim');
$today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Vienna')))->getTimestamp();$yesterday=$today-1;
$GLOBALS['doorHistory'][47964]=[['TimeStamp'=>$today,'Value'=>true],['TimeStamp'=>$yesterday,'Value'=>true]];
doorCheck($ask('Wann war die Haustür offen gestern?',$catalog)['historyDiagnostics']['timestamp']===$yesterday,
    'Yesterday is constrained to its archive period, never the newer opening today');
$GLOBALS['doorHistory'][47964]=[['TimeStamp'=>$yesterday,'Value'=>true]];
$todayResult=$ask('Wann war die Haustür offen heute?',$catalog);
doorCheck($todayResult['historyDiagnostics']['timestamp']===null && str_contains($todayResult['answer'],'für heute'),
    'Today never reports an older opening');
doorCheck(IAHDoorContactQuery::query($catalog,'Öffne die Haustür',90,microtime(true)+2)===null,'No door control path');
doorCheck(IAHDoorContactQuery::query($catalog,'Wann war die Kühlschranktür offen?',90,microtime(true)+2)===null,'Appliance door questions keep their existing answer path');
echo "PASS: verified door import, static EDIT, idempotency, backup, archive setup, aliases, last-open pagination, privacy and state mapping.\n";
