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
            if(($other['rule']['smartStatusOutputId']??0)===$id)throw new RuntimeException('Statusausgabe bereits für Smart-Licht belegt.');
            if(($other['ids']['command']??0)===$id) throw new RuntimeException('Statusausgabe ist eine Befehlsvariable.');
            if(($other['ref']??'')!==($row['ref']??'')&&($other['rule']['statusOutputId']??0)===$id)
                throw new RuntimeException('Mehrfach belegte Statusausgabe.');
            if(in_array($id,IAHLightingCatalog::statusSourceIds($other['rule']??[]),true))
                throw new RuntimeException('Statusausgabe ist gleichzeitig Berechnungsquelle.');
        }
        return self::output($id,(string)($rule['statusPublishGA']??''));
    }

    /** Smart feedback must use a separate target, never the existing KNX relay feedback
     * or any Hue/WLED native variable. An ETS-confirmed status GA is opt-in. */
    public static function smartTarget(array $row,array $rows,array $activeTriggers,array $smart): array
    {
        $rule=$row['rule']??[];$id=(int)($rule['smartStatusOutputId']??0);$ga=(string)($rule['smartStatusPublishGA']??'');
        if($id<=0||!IPS_VariableExists($id)||(IPS_GetVariable($id)['VariableType']??-1)!==0||isset($activeTriggers[$id]))
            throw new RuntimeException('Separate aktionslose Statusausgabe fehlt oder hat aktives Ereignis.');
        if($ga!==''&&(!preg_match('/^1\/4\/(?:0|[1-9][0-9]{0,2})$/D',$ga)||(int)substr($ga,4)>255))
            throw new RuntimeException('Nur separate Licht-Status-GA 1/4/x nach ETS-Bestätigung.');
        foreach($rows as $other){
            if(in_array($id,$other['ids'],true)||($other['rule']['statusOutputId']??0)===$id||
                (($other['ref']??'')!==($row['ref']??'')&&($other['rule']['smartStatusOutputId']??0)===$id)||
                in_array($id,IAHLightingCatalog::statusSourceIds($other['rule']??[]),true))
                throw new RuntimeException('Statusausgabe ist bereits Quelle, Gerätevariable oder anderweitige Ausgabe.');
        }
        foreach($smart as $item)foreach($item['devices']??[] as $device)if(($device['statusId']??0)===$id)
            throw new RuntimeException('Native Hue/WLED-Rückmeldung nicht beschreiben.');
        $parent=IPS_GetParent($id);
        if(IPS_InstanceExists($parent)&&preg_match($ga===''?'/^(HUE|WLED|KNX)\b/i':'/^(HUE|WLED)\b/i',(string)(IPS_GetInstance($parent)['ModuleInfo']['ModuleName']??'')))
            throw new RuntimeException('Keine native Hue/WLED-Variable als Statusausgabe verwenden.');
        $target=self::output($id,$ga);
        if($ga!==''&&function_exists('IPS_GetInstanceListByModuleID'))foreach(IPS_GetInstanceListByModuleID(self::DPT1) as $instance){
            if($instance===$target['instance'])continue;
            $config=json_decode((string)IPS_GetConfiguration($instance),true)?:[];
            if(isset($config['Address1'],$config['Address2'],$config['Address3'])&&implode('/',[$config['Address1'],$config['Address2'],$config['Address3']])===$ga)
                throw new RuntimeException('Status-GA ist in einer weiteren DPT-1-Instanz belegt.');
            $mapping=$config['Mapping']??[];$mapping=is_array($mapping)?$mapping:(json_decode((string)$mapping,true)?:[]);
            foreach($mapping as $m)if(is_array($m)&&isset($m['Address1'],$m['Address2'],$m['Address3'])&&implode('/',[$m['Address1'],$m['Address2'],$m['Address3']])===$ga)
                throw new RuntimeException('Status-GA ist in einer weiteren KNX-Zuordnung belegt.');
        }
        return $target;
    }

    private static function output(int $id,string $ga): array
    {
        $meta=IPS_GetVariable($id);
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
        if(($last['ga']??null)!==$target['ga']||($last['id']??null)!==$target['id'])return true;
        if(($last['value']??null)===$value&&!empty($last['ok']))return false;
        // Don't spam retries or rapid changes on the bus.
        $failures=max(1,min(4,(int)($last['failures']??1)));
        return $now-(int)($last['at']??0)>=(!empty($last['ok'])?2:30*(2**($failures-1)));
    }
    /** Convert synchronous bus warnings to an item result, keeping the outer reload handler intact. */
    public static function send(array $target,bool $value,?callable $action=null): void
    {
        $prior=null;
        $prior=set_error_handler(static function(int $level,string $message,string $file,int $line)use(&$prior):bool{
            if(str_contains($message,'InstanceInterface is not available')){
                if(class_exists('ILSInterfaceUnavailable',false))throw new ILSInterfaceUnavailable();
                if($prior!==null)$prior($level,$message,$file,$line);
                throw new RuntimeException($message);
            }
            throw new RuntimeException('KNX-Statusübertragung: '.$message);
        },E_WARNING|E_USER_WARNING);
        try{
            $action??=static fn(int $instance,bool $v)=>IPS_RequestAction($instance,'Value',$v);
            if(!$action((int)$target['instance'],$value))throw new RuntimeException('KNX-Statusübertragung nicht akzeptiert.');
        }finally{restore_error_handler();}
    }

    public static function started(array $target,bool $value,array $last,int $now): array
    {
        $same=($last['ga']??null)===$target['ga']&&($last['id']??null)===$target['id']&&empty($last['ok']);
        return ['id'=>$target['id'],'ga'=>$target['ga'],'value'=>$value,'at'=>$now,'ok'=>false,'failures'=>$same?min(4,(int)($last['failures']??1)+1):1];
    }

}

