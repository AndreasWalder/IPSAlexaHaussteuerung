<?php
declare(strict_types=1);
require_once __DIR__.'/HuePowerTopology.php';
require_once __DIR__.'/LightingBindings.php';

/** Logical light output, separate from a power relay and from the native device's read-only cache. */
final class IAHSmartLightingStatus
{
    public const FIELDS=['wledInstance'=>0,'wledPowerMode'=>'native','wledFreshSeconds'=>300,'smartStatusMode'=>'all_on','smartStatusOutputId'=>0,'smartStatusPublishGA'=>''];

    public static function wledTopology(array $rows,array $inventory): array
    {
        $devices=[];$owners=[];$out=[];
        foreach($inventory as $device)if(strcasecmp($device['module']??'','WLED')===0)$devices[$device['instance']]=$device;
        foreach($rows as $ref=>$row) {
            $r=$row['rule']??[];$id=(int)($r['wledInstance']??0);
            if(($row['kind']??'')!=='light'||!$id)continue;
            $owners[$id][]=$ref;$device=$devices[$id]??[];$ids=[];
            foreach($device['properties']??[] as $role=>$matches)if(count($matches)===1)$ids[$role]=(int)$matches[0]['id'];
            $mode=$r['wledPowerMode']??'native';$max=$r['wledFreshSeconds']??300;
            $valid=isset($ids['status'])&&empty($r['groupRef'])&&empty($r['hueConsumers'])&&
                in_array($mode,['native','knx'],true)&&is_int($max)&&$max>=30&&$max<=3600&&
                ($mode!=='knx'||IAHHuePowerTopology::knxPair($row));
            $out[$ref]=['valid'=>$valid,'instance'=>$id,'name'=>$device['name']??('WLED #'.$id),'ids'=>$ids,'mode'=>$mode,
                'maxAge'=>$max,'commandId'=>$row['ids']['command']??0,'statusId'=>$row['ids']['status']??0,
                'error'=>$valid?'':'WLED-Zuordnung, native Statusvariable oder separate KNX-Stromversorgung prüfen'];
        }
        foreach($out as $ref=>&$topology)if($topology['valid'])foreach($rows as $other=>$row){
            if($ref===$other||($row['kind']??'')!=='light'||IAHLightingCatalog::groupTarget($rows,$other)===$ref)continue;
            if(array_intersect(array_filter($row['ids']),$topology['ids'])){
                $topology['valid']=false;$topology['error']='Native WLED-Variable bereits in anderem eigenständigen Licht-Katalogeintrag; Verknüpfung prüfen.';
            }
        }
        unset($topology);
        foreach($owners as $refs)if(count($refs)>1)foreach($refs as $ref){$out[$ref]['valid']=false;$out[$ref]['error']='WLED mehrfach als eigenständige Lichtregel zugeordnet';}
        return $out;
    }

    private static function known(array $s,int $now,int $since=0): bool
    {
        return IAHLightingCatalog::initialized($s)&&is_bool($s['value']??null)&&($s['updated']??0)>0&&
            (int)$s['updated']>=$since&&(int)$s['updated']<=$now;
    }

    private static function group(array $devices,string $mode,?bool $supply,string $quality,string $reason): array
    {
        $known=0;$on=0;
        foreach($devices as $v)if(is_bool($v['value']??null)){$known++;if($v['value'])$on++;}
        $total=count($devices);$value=$total>0&&$known===$total?($mode==='any_on'?$on>0:$on===$total):null;
        return ['available'=>is_bool($value),'value'=>$value,'quality'=>is_bool($value)?$quality:'unknown',
            'mode'=>$mode,'supply'=>$supply,'devices'=>$devices,'onCount'=>$on,'knownCount'=>$known,
            'sourceCount'=>$total,'partial'=>$known===$total&&$on>0&&$on<$total,'reason'=>$reason];
    }

    /** Hue power-off overrides even a stale ON cached by the bridge. A new power cycle
     * needs both reachability and a status observed after that cycle. */
    public static function hue(array $topology,callable $read,int $now,string $mode): array
    {
        if(empty($topology['valid'])||!empty($topology['legacyMappings']))return self::group([],$mode,null,'unknown','Hue-Zuordnung prüfen');
        $s=IAHHuePowerTopology::observe($topology,$read,$now);
        $since=(int)($s['supplyStatus']['changed']??0);$values=[];$estimated=false;
        foreach($s['devices'] as $d){
            $status=$d['states']['status']??[];
            $value=$s['power']===false?false:($d['state']==='online'&&self::known($status,$now,$since)?$status['value']:null);
            // A fresh native report after startup is useful locally, but never proves connectivity.
            if($s['power']===true&&$d['state']==='unknown_online'&&$since>0&&
                $now-$since>=($topology['startupSeconds']??45)&&self::known($status,$now,$since+1)&&
                $now-(int)$status['updated']<=300&&($d['states']['online']['value']??null)!==false){
                $value=$status['value'];$estimated=true;
            }
            $values[]=['instance'=>$d['instance'],'name'=>$d['name'],'statusId'=>$d['ids']['status'],'value'=>$value,'onlineState'=>$d['state'],'updated'=>$status['updated']??0,'reportedValue'=>self::known($status,$now,$since)?$status['value']:null,'onlineUpdated'=>$d['states']['online']['updated']??0,'onlineReported'=>$d['states']['online']['value']??null];
        }
        $result=self::group($values,$mode,$s['power'],$estimated?'cached_feedback':'derived_feedback',$s['power']===false?'KNX AUS: alle Verbraucher stromlos':($estimated?'Aktueller Hue-Lichtwert nach Einschalten; Erreichbarkeit nicht separat bestätigt (nur lokal)':'KNX-Versorgung und aktuelle Hue-Rückmeldungen seit Einschalten'));
        if($s['power']===true&&!$result['available']){
            $reported=array_column($values,'reportedValue');
            $result['candidateValue']=$reported&&count(array_filter($reported,'is_bool'))===count($values)?($mode==='any_on'?in_array(true,$reported,true):!in_array(false,$reported,true)):null;
            $result['candidateQuality']='unconfirmed_native_report';
            $result['reason']='Hue meldet Status, Erreichbarkeit seit KNX-Einschalten nicht vollständig bestätigt. Kandidat nicht als Status publizieren.';
        }
        return $result;
    }

    public static function wled(array $topology,callable $read,int $now): array
    {
        if(empty($topology['valid']))return self::group([],'all_on',null,'unknown',$topology['error']??'WLED-Zuordnung ungültig');
        $status=$read($topology['ids']['status']);$supply=null;$since=0;$online=null;$value=null;$quality='unknown';
        if($topology['mode']==='knx'){
            $power=$read($topology['statusId']);
            if(self::known($power,$now)){$supply=$power['value'];$since=(int)($power['changed']??0);}
        }
        if(isset($topology['ids']['online'])){
            $v=$read($topology['ids']['online']);if(self::known($v,$now,$since))$online=$v['value'];
        }
        if($topology['mode']==='knx'&&$supply===false){$value=false;$quality='derived_feedback';}
        elseif(($topology['mode']==='native'||($supply===true&&$since>0))&&self::known($status,$now,$since)&&$online!==false){
            if($online===true){$value=$status['value'];$quality='derived_feedback';}
            elseif(!isset($topology['ids']['online'])&&$now-(int)$status['updated']<=$topology['maxAge']){
                // A native WLED cache without a reachability channel is a local estimate only.
                $value=$status['value'];$quality='cached_feedback';
            }
        }
        $reason=$supply===false?'KNX AUS: WLED stromlos':($quality==='cached_feedback'?'Aktueller nativer WLED-Status; Erreichbarkeit nicht separat belegt':($quality==='derived_feedback'?'WLED-Status und Erreichbarkeit':'WLED-Status unklar, veraltet oder ohne bestätigte Versorgung'));
        return self::group([['instance'=>$topology['instance'],'name'=>$topology['name'],'statusId'=>$topology['ids']['status'],'value'=>$value,
            'onlineState'=>$online===true?'online':($online===false?'offline':'unknown'),'updated'=>$status['updated']??0]],'all_on',$supply,$quality,$reason);
    }

    /** Timer path: inspect only explicitly selected WLED instances, not the whole object tree. */
    public static function selectedWled(array $rows): array
    {
        $devices=[];
        foreach($rows as $row){
            $id=(int)($row['rule']['wledInstance']??0);
            if(!$id||isset($devices[$id])||!IPS_InstanceExists($id))continue;
            $module=(string)(IPS_GetInstance($id)['ModuleInfo']['ModuleName']??'');
            if(strcasecmp($module,'WLED')!==0)continue;
            $props=[];
            foreach(IPS_GetChildrenIDs($id) as $v)if(IPS_VariableExists($v)){
                $role=IAHLightingBindings::role(IPS_GetName($v),(string)(IPS_GetObject($v)['ObjectIdent']??''),(int)(IPS_GetVariable($v)['VariableType']??-1));
                if($role!==null)$props[$role][]=['id'=>$v];
            }
            $devices[$id]=['instance'=>$id,'name'=>IPS_GetName($id),'module'=>$module,'properties'=>$props];
        }
        return array_values($devices);
    }

    public static function evaluate(array $rows,callable $read,int $now,?array $inventory=null): array
    {
        $inventory??=self::selectedWled($rows);$result=[];$assigned=[];
        $hue=IAHHuePowerTopology::describe($rows);$wled=self::wledTopology($rows,$inventory);
        foreach($hue as $ref=>$topology){
            $mode=($rows[$ref]['rule']['smartStatusMode']??'all_on')==='any_on'?'any_on':'all_on';
            $result[$ref]=self::hue($topology,$read,$now,$mode)+['protocol'=>'Hue'];
            foreach($topology['devices']??[] as $d)$assigned[$d['instance']]=true;
        }
        foreach($wled as $ref=>$topology){
            if(isset($result[$ref])){$result[$ref]=self::group([],'all_on',null,'unknown','Hue und WLED nicht gemeinsam derselben Regel zuordnen')+['protocol'=>'conflict'];continue;}
            $result[$ref]=self::wled($topology,$read,$now)+['protocol'=>'WLED'];$assigned[$topology['instance']]=true;
        }
        $unassigned=[];
        foreach($inventory as $d)if(in_array(strtolower($d['module']??''),['hue light','hue grouped light','wled'],true)&&!isset($assigned[$d['instance']])) {
            // Existing linked dimmer is a group alias, not a second power consumer.
            $mapped=false;
            foreach($rows as $row)if(!empty($row['rule']['groupRef']))foreach($d['properties']??[] as $matches)foreach($matches as $v)if(in_array($v['id'],$row['ids'],true))$mapped=true;
            if(!$mapped)$unassigned[]=['instance'=>$d['instance'],'name'=>$d['name'],'module'=>$d['module'],'properties'=>$d['properties']];
        }
        return ['items'=>$result,'unassigned'=>$unassigned,'deviceActions'=>0];
    }
}
