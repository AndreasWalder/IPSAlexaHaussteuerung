<?php
declare(strict_types=1);
require_once __DIR__.'/LegacyLightingPatch108.php';

/** Preserve the existing cyclic event and all four time/date destinations. */
final class IAHTimeSync116
{
    private const SCRIPT=21*1000+549;
    private const EVENT=54*1000+855;
    private const ROOT=47*1000+73;
    private const OLD='840088b787d2e75ed0d12c8ce1ed73dad8d74c95655f83a5e59c851f3e0aeab5';

    public static function replacement():string
    {
        return <<<'SOURCE'
<?php
declare(strict_types=1);
// IAH Build 116. Same destinations; no repeated weekday/date telegrams every minute.
$now=time();
$minute=(int)date('i',$now);
// Legacy bus time remains every minute.
EIB_Time(47*1000+73,date('His',$now));
// Netzteil: time every five minutes; weekday hourly, date on a separate slot.
if($minute%5===0){
    RequestAction(51*1000+497,$now);
}
// Time and weekday share one DPT10 instance; do not infer weekday sync from VariableUpdated.
if($minute===1)RequestAction(23*1000+948,(int)date('N',$now));
$id=50*1000+390;
if($minute%5===2&&IPS_VariableExists($id)){
    $updated=(int)(IPS_GetVariable($id)['VariableUpdated']??0);
    if($updated<IPS_GetKernelStartTime()||date('Y-m-d',$updated)!==date('Y-m-d',$now)||
        date('Y-m-d',(int)GetValue($id))!==date('Y-m-d',$now))RequestAction($id,$now);
}
SOURCE;
    }

    public static function status():string
    {
        if(!IPS_ScriptExists(self::SCRIPT))return 'Zeit-Skript nicht vorhanden';
        $hash=IAHLegacyLightingPatch108::fingerprint((string)IPS_GetScriptContent(self::SCRIPT));
        if($hash==='d59f9715bf2b4995e9ca28605c9579f19bf83fa0611649c3762d85f55280f564')return 'Build 121 optimiert';
        return $hash===self::OLD?'Optimierung verfügbar':($hash===IAHLegacyLightingPatch108::fingerprint(self::replacement())?'Optimiert':'Abweichender Quelltext – unverändert');
    }

    public static function valid():bool
    {
        if(!IPS_ScriptExists(self::SCRIPT)||IPS_GetParent(self::SCRIPT)!==self::ROOT||!IPS_InstanceExists(self::ROOT)||
            !IPS_EventExists(self::EVENT)||IPS_GetParent(self::EVENT)!==self::SCRIPT)return false;
        $event=IPS_GetEvent(self::EVENT);
        if(($event['EventType']??-1)!==1||empty($event['EventActive'])||($event['CyclicTimeType']??-1)!==1||($event['CyclicTimeValue']??-1)!==60||strcasecmp((string)($event['EventActionID']??''),'{7938A5A2-0981-5FE0-BE6C-8AA610D654EB}')!==0||!empty($event['EventActionParameters']))return false;
        $c=json_decode(IPS_GetConfiguration(self::ROOT),true)?:[];
        if(strcasecmp((string)(IPS_GetInstance(self::ROOT)['ModuleInfo']['ModuleID']??''),'{D62B95D3-0C5E-406E-B1D9-8D102E50F64B}')!==0||
            ($c['GroupFunction']??'')!=='Time'||($c['GroupInterpretation']??'')!=='TimeOnly'||empty($c['GroupCapabilityWrite'])||
            implode('/',[$c['GroupAddress1']??0,$c['GroupAddress2']??0,$c['GroupAddress3']??0])!=='5/0/1')return false;
        foreach([20*1000+289=>['{2D26EF69-C3BC-4738-879D-FB493DD166BF}','5/6/0'],56*1000+803=>['{4A5AE804-59E2-41EA-ABCE-3BC80F33543C}','5/6/1']] as $parent=>[$module,$ga]){
            if(!IPS_InstanceExists($parent)||strcasecmp((string)(IPS_GetInstance($parent)['ModuleInfo']['ModuleID']??''),$module)!==0)return false;
            $c=json_decode(IPS_GetConfiguration($parent),true)?:[];
            if(empty($c['CapabilityWrite'])||implode('/',[$c['Address1']??0,$c['Address2']??0,$c['Address3']??0])!==$ga)return false;
        }
        foreach([51*1000+497=>[20*1000+289,'Value1'],23*1000+948=>[20*1000+289,'Value0'],50*1000+390=>[56*1000+803,'Value']] as $id=>[$parent,$ident]){
            if(!IPS_VariableExists($id)||IPS_GetParent($id)!==$parent||(IPS_GetObject($id)['ObjectIdent']??'')!==$ident)return false;
            $v=IPS_GetVariable($id);
            if(($v['VariableType']??-1)!==1||($v['VariableAction']??0)!==$parent||!empty($v['VariableCustomAction']))return false;
        }
        return true;
    }

    public static function install():string
    {
        if(!IPS_SemaphoreEnter('IAHLegacyLight112',0))return 'Wartung läuft bereits.';
        try{
            if(self::status()!=='Optimierung verfügbar')return self::status();
            if(!self::valid())return 'Zeit-Skript, Ereignis oder Ziele abweichend – unverändert.';
            $raw=IPS_GetScriptContent(self::SCRIPT);
            if(IAHLegacyLightingPatch108::fingerprint($raw)!==self::OLD)return 'Quellstand geändert.';
            $dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'IAHLegacyBackups';
            if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Sicherung nicht verfügbar.');
            $file=$dir.DIRECTORY_SEPARATOR.self::SCRIPT.'-'.self::OLD.'.php.bak';
            if(!is_file($file)&&file_put_contents($file,$raw,LOCK_EX)!==strlen($raw))throw new RuntimeException('Sicherung fehlgeschlagen.');
            if(IAHLegacyLightingPatch108::fingerprint((string)file_get_contents($file))!==self::OLD||
                IPS_GetScriptContent(self::SCRIPT)!==$raw||!self::valid())throw new RuntimeException('Bestand geändert. Keine Änderung.');
            $next=IAHSymconScriptSource::normalize(self::replacement());
            if(IAHLegacyLightingPatch108::fingerprint($next)!==IAHLegacyLightingPatch108::fingerprint(self::replacement()))throw new RuntimeException('Normalisierung abweichend.');
            if(IPS_SetScriptContent(self::SCRIPT,$next)===false||self::status()!=='Optimiert')throw new RuntimeException('Schreibprüfung fehlgeschlagen.');
            return 'Zeit-Skript optimiert und gesichert. Zeitereignis, IDs und Ziele bleiben erhalten. Keine Skriptausführung.';
        }catch(Throwable $e){return $e->getMessage();}
        finally{IPS_SemaphoreLeave('IAHLegacyLight112');}
    }
}
