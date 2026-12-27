<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';

/** Active, explicitly selected status outputs only. Never called by the passive analyzers. */
final class IAHLightingStatusPublisher
{
    public const DPT1='{F3058AB2-AFDC-4479-A053-5F4599DF6F5B}';

    /** Reject command variables, feedback cycles, active events and invalid KNX destinations. */
    public static function target(array $row,array $rows,array $activeTriggers): array
    {
        $rule=$row['rule']??[];
        IAHLightingCatalog::validateStatusRule($row,$rule);
        $id=(int)($rule['statusOutputId']??0);
        if($id<=0) throw new RuntimeException('Statusausgabe fehlt.');
        if(isset($activeTriggers[$id])) throw new RuntimeException('Aktives Ereignis an Statusausgabe; Ausgabe gesperrt.');
        foreach($rows as $other) {
            if(($other['ids']['command']??0)===$id) throw new RuntimeException('Statusausgabe ist eine Befehlsvariable.');
            if(($other['ref']??'')!==($row['ref']??'')&&($other['rule']['statusOutputId']??0)===$id)
                throw new RuntimeException('Mehrfach belegte Statusausgabe.');
            if(in_array($id,IAHLightingCatalog::statusSourceIds($other['rule']??[]),true))
                throw new RuntimeException('Statusausgabe ist gleichzeitig Berechnungsquelle.');
        }
        $ga=(string)($rule['statusPublishGA']??'');$meta=IPS_GetVariable($id);
        if($ga==='') {
            if((int)($meta['VariableAction']??-1)!==0||!in_array((int)($meta['VariableCustomAction']??-1),[0,1],true))
                throw new RuntimeException('Lokale Statusausgabe muss eine aktionslose Boolean-Variable sein.');
            return ['id'=>$id,'ga'=>'','instance'=>0];
        }
        $instance=IPS_GetParent($id);
        if(!IPS_InstanceExists($instance)||strcasecmp((string)(IPS_GetInstance($instance)['ModuleInfo']['ModuleID']??''),self::DPT1)!==0||
            (IPS_GetObject($id)['ObjectIdent']??'')!=='Value')
            throw new RuntimeException('KNX-Statusausgabe muss die Value-Variable einer DPT-1-Instanz sein.');
        $cfg=json_decode((string)IPS_GetConfiguration($instance),true);
        if(!is_array($cfg)||!isset($cfg['Address1'],$cfg['Address2'],$cfg['Address3'])||
            implode('/',[$cfg['Address1'],$cfg['Address2'],$cfg['Address3']])!==$ga||
            (int)($cfg['Dimension']??-1)!==11||($cfg['CapabilityWrite']??false)!==true||!in_array($cfg['Mapping']??'[]',['[]',[], ''],true))
            throw new RuntimeException('KNX-Status-GA, DPT 1.011, Schreiben oder Mapping nicht passend.');
        return ['id'=>$id,'ga'=>$ga,'instance'=>$instance];
    }

    /** No actions for an unknown/unconfirmed command estimate. Shared *brightness* is explicitly approved. */
    public static function value(array $state): ?bool
    {
        if(!IAHLightingCatalog::initialized($state)||!in_array($state['quality']??'',['derived_feedback','value_estimate'],true))return null;
        return is_bool($state['value']??null)?$state['value']:null;
    }

    /** KNX status variables belong to their module and must never be written with SetValue.
     * A disabled bus publisher is a read-only preview for these targets.
     */
    public static function updateLocal(array $target,bool $value): bool
    {
        if(($target['ga']??null)!==''||($target['instance']??null)!==0)return false;
        $id=(int)$target['id'];
        $old=IAHLightingCatalog::value($id);
        if(IAHLightingCatalog::initialized($old)&&($old['value']??null)===$value)return false;
        // A standalone output may also be read-only or locked on the live system.
        // Convert the write warning into a visible per-target diagnostic, not a repeating PHP warning.
        set_error_handler(static function(int $severity,string $message): bool {
            throw new RuntimeException('Lokale Statusausgabe nicht beschreibbar: '.$message);
        },E_WARNING|E_USER_WARNING);
        try {
            if(!SetValueBoolean($id,$value))throw new RuntimeException('Lokale Statusausgabe konnte nicht geschrieben werden.');
        } finally {restore_error_handler();}
        return true;
    }

    public static function shouldSend(array $target,bool $value,array $last,int $now,bool $enabled): bool
    {
        if(!$enabled||$target['ga']==='')return false;
        if(($last['ga']??null)===$target['ga']&&($last['id']??null)===$target['id']&&($last['value']??null)===$value&&!empty($last['ok']))return false;
        // Don't spam retries or rapid changes on the bus.
        return $now-(int)($last['at']??0)>=(!empty($last['ok'])?2:30);
    }
}
