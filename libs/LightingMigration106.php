<?php
declare(strict_types=1);
require_once __DIR__.'/LightingMigration105.php';

/** Read-only verification of the KNX connection; old EIS Switch is not DPT 1 metadata. */
final class IAHLightingMigration106
{
    private const EIS='{D62B95D3-0C5E-406E-B1D9-8D102E50F64B}';
    public static function checkBoolean(int $id,string $ga,bool $write=false): bool
    {
        if(!IPS_VariableExists($id)||(IPS_GetVariable($id)['VariableType']??-1)!==0||(IPS_GetObject($id)['ObjectIdent']??'')!=='Value')return false;
        $p=IPS_GetParent($id);
        if(!IPS_InstanceExists($p))return false;
        $module=(string)(IPS_GetInstance($p)['ModuleInfo']['ModuleID']??'');
        $c=json_decode((string)IPS_GetConfiguration($p),true)?:[];
        return self::checkConfiguration($module,$c,$ga,$write);
    }
    public static function checkConfiguration(string $module,array $c,string $ga,bool $write): bool
    {
        $prefix='';
        if(strcasecmp($module,self::EIS)===0){
            if(($c['GroupFunction']??'')!=='Switch'||($c['GroupInterpretation']??'')!=='Standard')return false;
            $prefix='Group';
        }elseif(strcasecmp($module,'{F3058AB2-AFDC-4479-A053-5F4599DF6F5B}')!==0)return false;
        $address=[];foreach([1,2,3] as $i){$value=$c[$prefix.'Address'.$i]??null;if(!is_int($value))return false;$address[]=$value;}
        return implode('/',$address)===$ga&&($c[$prefix.'CapabilityReceive']??false)===true&&(!$write||($c[$prefix.'CapabilityWrite']??false)===true);
    }
    public static function valid(int $id,string $ga): bool
    {
        // Preserve the exact name/ID validation for the previously verified 21 sources.
        return IAHLightingMigration104::valid($id,$ga);
    }
    public static function command(int $id,string $ga): bool
    {
        return str_starts_with($ga,'1/1/')&&self::checkBoolean($id,$ga,true);
    }
    /** The archived dimmer percentage is a display/command mirror of the actual DPT2 switch status.
     * Live event proofs are mandatory; no binding is inferred from the room name alone. */
    public static function dimmerPair(): bool
    {
        $id=29*1000+328;$status=10*1000+517;
        if(!IAHLightingPriority::valid($status,16*1000+254,'1/4/56')||!IPS_VariableExists($id)||IPS_GetParent($id)!==54*1000+399
            ||(IPS_GetVariable($id)['VariableType']??-1)!==1||!IPS_InstanceExists(54*1000+399))return false;
        $parent=54*1000+399;$conf=json_decode((string)IPS_GetConfiguration($parent),true)?:[];
        if((IPS_GetInstance($parent)['ModuleInfo']['ModuleName']??'')!=='KNX DPT 5'||implode('/',[$conf['Address1']??-1,$conf['Address2']??-1,$conf['Address3']??-1])!=='1/3/1')return false;
        foreach([22*1000+945=>true,38*1000+134=>false] as $event=>$value){
            if(!IPS_EventExists($event)||IPS_GetParent($event)!==$id)return false;
            $e=IPS_GetEvent($event);
            if(empty($e['EventActive'])||($e['TriggerVariableID']??0)!==$status||($e['TriggerType']??-1)!==4||($e['TriggerValue']??null)!==$value)return false;
        }
        return true;
    }
    public static function plan(array $catalog,callable $valid,callable $command,callable $local,callable $pair): array
    {
        $p=IAHLightingMigration105::plan($catalog,$valid,$command,$local);
        $root=&$p['catalog'];if(isset($root['rooms']))$root=&$root['rooms'];
        $id=29*1000+328;$status=10*1000+517;
        if(isset($root['kinder_klein']['domains']['licht']['dimmers']['deckenlicht_dimmen_wert'])){
            $node=&$root['kinder_klein']['domains']['licht']['dimmers']['deckenlicht_dimmen_wert'];
            $v=$node['ai']['variables']??[];
            if(($v['control']??0)===$id&&($v['brightness']??0)===$id&&in_array($v['power']??0,[$id,$status],true)
                &&in_array($v['status']??0,[0,$id,$status],true)&&empty($node['lighting']['statusSources'])
                &&in_array($node['lighting']['statusFeedbackId']??0,[0,$status],true)&&$pair()){
                $before=$node;$node['ai']['variables']['power']=$node['ai']['variables']['status']=$status;
                $node['lighting']['statusFeedbackId']=$status;$node['lighting']['statusCommandReliable']=false;
                if($before!==$node)$p['changes'][]=$node['title'];
            }else $p['notes'][]='Kinderzimmer klein Prozentwert: DPT2-Kopplung/Ereignisse prüfen; unverändert.';
            unset($node);
        }
        unset($root);
        return $p;
    }
}
