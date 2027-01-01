<?php
declare(strict_types=1);
require_once __DIR__.'/LegacyLightingPatch108.php';
/** Group command remains a KNX action; derived display is a local module variable. */
final class IAHOfficeDim113
{
    public const COMMAND=47*1000+227;
    public const SCRIPT=44*1000+677;
    public const LINK=41*1000+405;
    public const EVENTS=[14*1000+172=>13*1000+73,21*1000+261=>29*1000+962,51*1000+46=>33*1000+326];
    private const SOURCE='65f5390ee91124a73750de601681c76d3e5a1e3ad1e53c1e19ed5d13d79abfed';

    public static function valid(int $id,int $instance,string $ga,bool $write=false):bool
    {
        if(!IPS_VariableExists($id)||IPS_GetParent($id)!==$instance||!IPS_InstanceExists($instance)||
            (IPS_GetObject($id)['ObjectIdent']??'')!=='Value'||(IPS_GetVariable($id)['VariableType']??-1)!==1||
            strcasecmp((string)(IPS_GetInstance($instance)['ModuleInfo']['ModuleID']??''),'{EBD0EE8D-DFA5-449F-BBE4-49CFC5F0EEB4}')!==0)return false;
        $cfg=json_decode(IPS_GetConfiguration($instance),true)?:[];
        return implode('/',[$cfg['Address1']??0,$cfg['Address2']??0,$cfg['Address3']??0])===$ga&&
            !empty($cfg['CapabilityReceive'])&&(!$write||!empty($cfg['CapabilityWrite']));
    }

    public static function calculate(array $values):?int
    {
        if(count($values)!==3)return null;
        foreach($values as $v)if(!is_int($v)||$v<0||$v>100)return null;
        return in_array(0,$values,true)?0:$values[1];
    }

    public static function read():?int
    {
        $values=[];
        foreach([[13*1000+73,19*1000+101,'1/3/6'],[29*1000+962,11*1000+777,'1/3/7'],[33*1000+326,43*1000+108,'1/3/8']] as [$id,$inst,$ga]){
            if(!self::valid($id,$inst,$ga)||empty(IPS_GetVariable($id)['VariableUpdated']))return null;
            $values[]=GetValue($id);
        }
        return self::calculate($values);
    }

    public static function commandValid():bool
    {
        return self::valid(self::COMMAND,58*1000+799,'1/3/5',true)&&
            (IPS_GetVariable(self::COMMAND)['VariableAction']??0)===58*1000+799&&
            (IPS_GetVariable(self::COMMAND)['VariableCustomAction']??-1)===0;
    }

    public static function retired():bool
    {
        if(!IPS_ScriptExists(self::SCRIPT)||IPS_GetParent(self::SCRIPT)!==self::COMMAND||
            IAHLegacyLightingPatch108::fingerprint(IPS_GetScriptContent(self::SCRIPT))!==self::SOURCE)return false;
        foreach(self::EVENTS as $event=>$id){
            if(!IPS_EventExists($event)||IPS_GetParent($event)!==self::SCRIPT)return false;
            $e=IPS_GetEvent($event);
            if(!empty($e['EventActive'])||($e['EventType']??-1)!==0||($e['TriggerVariableID']??0)!==$id)return false;
        }
        return true;
    }

    public static function install(int $mirror):string
    {
        if(self::read()===null||!self::commandValid()||!IPS_VariableExists($mirror)||!IPS_LinkExists(self::LINK)||
            (IPS_GetLink(self::LINK)['TargetID']??0)!==self::COMMAND||IPS_GetParent(self::LINK)!==20*1000+525||!IPS_ScriptExists(self::SCRIPT)||
            IPS_GetParent(self::SCRIPT)!==self::COMMAND||IAHLegacyLightingPatch108::fingerprint(IPS_GetScriptContent(self::SCRIPT))!==self::SOURCE||
            array_diff(IPS_GetChildrenIDs(self::SCRIPT),array_keys(self::EVENTS)))return 'Büro: Identität, Werte oder Alt-Quelltext abweichend. Unverändert.';
        $backup=['script'=>IPS_GetScriptContent(self::SCRIPT),'link'=>IPS_GetLink(self::LINK),'events'=>[]];
        foreach(self::EVENTS as $event=>$id){
            if(!IPS_EventExists($event)||IPS_GetParent($event)!==self::SCRIPT)return 'Zeit-/Änderungsereignisse abweichend.';
            $e=IPS_GetEvent($event);
            if(($e['EventType']??-1)!==0||($e['TriggerVariableID']??0)!==$id||($e['TriggerType']??-1)!==1||
                strcasecmp((string)($e['EventActionID']??''),'{7938A5A2-0981-5FE0-BE6C-8AA610D654EB}')!==0||!empty($e['EventActionParameters']))return 'Büro-Ereignis abweichend.';
            $backup['events'][$event]=$e;
        }
        $dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'IAHLegacyBackups';
        if(!is_dir($dir)&&!mkdir($dir,0700,true))return 'Sicherungsverzeichnis fehlt.';
        $file=$dir.DIRECTORY_SEPARATOR.'office-dim-'.date('Ymd-His').'-'.bin2hex(random_bytes(5)).'.json';
        $json=json_encode($backup,JSON_THROW_ON_ERROR);
        if(file_put_contents($file,$json,LOCK_EX)!==strlen($json)||file_get_contents($file)!==$json)return 'Sicherung fehlgeschlagen.';
        try{
            foreach(array_keys(self::EVENTS) as $event)if(!IPS_SetEventActive($event,false))throw new RuntimeException('Ereignis nicht deaktiviert #'.$event);
            if(!self::retired()||!IPS_SetLinkTargetID(self::LINK,$mirror))throw new RuntimeException('Umstellung nicht bestätigt.');
            return 'Büro-Dimmer ersetzt. Bestehender Visualisierungslink zeigt lokale Berechnung; manuelles Dimmen bleibt möglich. 3 Alt-Ereignisse deaktiviert. Sicherung: '.$file;
        }catch(Throwable $e){
            IPS_SetLinkTargetID(self::LINK,self::COMMAND);
            foreach($backup['events'] as $event=>$ev)IPS_SetEventActive($event,(bool)$ev['EventActive']);
            return 'Büro-Umstellung fehlgeschlagen; Rücksetzung versucht. '.$e->getMessage().' Sicherung: '.$file;
        }
    }
}
