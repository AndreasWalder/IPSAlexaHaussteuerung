<?php
declare(strict_types=1);
require_once __DIR__.'/LegacyLightingPatch108.php';
require_once __DIR__.'/LightingReview108.php';

/** Explicit source replacement; stable IDs and original cyclic event remain intact. */
final class IAHLegacyLight112
{
    private const SCRIPT=33*1000+564;
    private const ROOT=57*1000+87;
    private const ANY=12*1000+398;
    private const LIST=43*1000+150;
    private const LEGACY='1e96b74a18b52426b6482d4e1c7d88e618c4a86056911d6744b5f460103d518b';

    private static function replacement():string
    {
        return <<<'SOURCE'
<?php
declare(strict_types=1);
// IAH Build 112: read-only compatibility bridge. No recursive scan or device action.
$ids=IPS_GetInstanceListByModuleID('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}');
if(count($ids)!==1||!function_exists('ILS_OverviewPresentation112'))return;
$root=57*1000+87;
$targets=[12*1000+398=>[0,'light_any_on'],43*1000+150=>[3,'light_on_list']];
foreach($targets as $id=>[$type,$ident]){
    if(!IPS_VariableExists($id)||IPS_GetParent($id)!==$root||(IPS_GetObject($id)['ObjectIdent']??'')!==$ident)return;
    $m=IPS_GetVariable($id);
    if(($m['VariableType']??-1)!==$type||($m['VariableAction']??-1)!==0||!in_array((int)($m['VariableCustomAction']??-1),[0,1],true))return;
}
foreach(IPS_GetEventList() as $id){
    $e=IPS_GetEvent($id);
    if(!empty($e['EventActive'])&&(isset($targets[IPS_GetParent($id)])||isset($targets[(int)($e['TriggerVariableID']??0)])))return;
}
$overview=json_decode(ILS_OverviewPresentation112($ids[0],''),true);
$all=$overview['floors']['ALL']??[];
if(!$all||empty($all['total']))return;
$confirmedOn=false;
foreach($overview['items']??[] as $item)if(($item['value']??null)===true&&($item['quality']??'')!=='cached_feedback')$confirmedOn=true;
$complete=empty($all['unknown'])&&empty($all['openGroups'])&&empty($all['estimated']);
$any=12*1000+398;$list=43*1000+150;
if($confirmedOn||$complete){
    $v=$confirmedOn;
    if(GetValue($any)!==$v)SetValueBoolean($any,$v);
}
$text=implode(', ',$all['onList']??[]);
if(!$complete)$text=($text!==''?$text.' · ':'').'Status teilweise unbestätigt ('.$all['text'].')';
elseif($text==='')$text='kein Licht eingeschaltet';
if(GetValue($list)!==$text)SetValueString($list,$text);
SOURCE;
    }
    public static function status():string
    {
        if(!IPS_ScriptExists(self::SCRIPT))return 'fehlt – unverändert';
        $hash=IAHLegacyLightingPatch108::fingerprint((string)IPS_GetScriptContent(self::SCRIPT));
        return $hash===self::LEGACY?'bereit':($hash===IAHLegacyLightingPatch108::fingerprint(self::replacement())?'Kompatibilitätsbrücke installiert':'Quellstand geändert – gesperrt');
    }

    private static function targetsSafe():bool
    {
        foreach([self::ANY=>[0,'light_any_on'],self::LIST=>[3,'light_on_list']] as $id=>[$type,$ident]){
            if(!IPS_VariableExists($id)||IPS_GetParent($id)!==self::ROOT||(IPS_GetObject($id)['ObjectIdent']??'')!==$ident)return false;
            $m=IPS_GetVariable($id);
            if(($m['VariableType']??-1)!==$type||($m['VariableAction']??-1)!==0||!in_array((int)($m['VariableCustomAction']??-1),[0,1],true))return false;
        }
        foreach(IPS_GetEventList() as $id){
            $e=IPS_GetEvent($id);
            if(!empty($e['EventActive'])&&array_intersect([self::ANY,self::LIST],[IPS_GetParent($id),(int)($e['TriggerVariableID']??0)]))return false;
        }
        return true;
    }

    public static function install(string $json):string
    {
        $lock='IAHLegacyLight112';
        if(!IPS_SemaphoreEnter($lock,0))return 'Migration läuft bereits.';
        try{
            if(self::status()!=='bereit')return self::status();
            $r=json_decode($json,true)?:[];
            if(empty($r['floors']['ALL']['total']))return 'Zentraler Lichtstatus nicht aktuell. Erst Status aktualisieren.';
            if(!self::targetsSafe()||IPS_GetParent(self::SCRIPT)!==self::ROOT)return 'Zielvariablen oder aktive Ereignisse abweichend: unverändert.';
            // Preserve all old IDs; nevertheless block any direct script references or action consumers.
            foreach(IAHLightingReview108::legacyDependencies() as $x)if(in_array($x['id'],[self::SCRIPT,self::ANY,self::LIST],true)&&(!empty($x['scriptRefs'])||!empty($x['links'])))return 'Externe Referenzen erkannt. Alte Sammlung unverändert.';
            foreach(IPS_GetVariableList() as $id){
                $m=IPS_GetVariable($id);
                if(in_array(self::SCRIPT,[(int)($m['VariableAction']??0),(int)($m['VariableCustomAction']??0)],true))return 'Skript ist eine Variablenaktion. Unverändert.';
            }
            $raw=(string)IPS_GetScriptContent(self::SCRIPT);
            if(IAHLegacyLightingPatch108::fingerprint($raw)!==self::LEGACY)return 'Quellstand geändert.';
            $dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'IAHLegacyBackups';
            if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Sicherung nicht verfügbar.');
            $file=$dir.DIRECTORY_SEPARATOR.self::SCRIPT.'-'.self::LEGACY.'.php.bak';
            if(!is_file($file)&&file_put_contents($file,$raw,LOCK_EX)!==strlen($raw))throw new RuntimeException('Sicherung fehlgeschlagen.');
            if(IAHLegacyLightingPatch108::fingerprint((string)file_get_contents($file))!==self::LEGACY||IPS_GetScriptContent(self::SCRIPT)!==$raw||!self::targetsSafe())throw new RuntimeException('Bestand geändert. Keine Änderung.');
            $next=IAHSymconScriptSource::normalize(self::replacement());
            // Source uses only small integer literals; normalization must leave the fingerprint unchanged.
            if(IAHLegacyLightingPatch108::fingerprint($next)!==IAHLegacyLightingPatch108::fingerprint(self::replacement()))throw new RuntimeException('Normalisierung abweichend.');
            if(IPS_SetScriptContent(self::SCRIPT,$next)===false||self::status()!=='Kompatibilitätsbrücke installiert')throw new RuntimeException('Schreibprüfung fehlgeschlagen; Sicherung erhalten.');
            return 'Alte rekursive Sammlung ersetzt. Original gesichert; IDs und Zeitereignis erhalten. Keine Skriptausführung.';
        }catch(Throwable $e){return $e->getMessage();}finally{IPS_SemaphoreLeave($lock);}
    }
}
