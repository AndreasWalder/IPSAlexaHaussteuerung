<?php
declare(strict_types=1);
require_once __DIR__.'/LightingOverview112.php';

/** Explicit native OFF only. Never write a KNX value or fake a native feedback.
 * All members of a shared supply must be confirmed OFF before reconciliation. */
final class IAHSmartOff117
{
    private const BAD_GUARDS=[
        55*1000+710=>false,31*1000+422=>false,49*1000+434=>false,18*1000+916=>'Aus',
        48*1000+160=>false,44*1000+270=>false,10*1000+987=>false,
        44*1000+470=>'Aus',36*1000+975=>'Aus',32*1000+252=>''
    ];
    private const BAD_EVENTS=[51*1000+658=>52*1000+877,33*1000+558=>49*1000+8,51*1000+432=>44*1000+701];
    private const MOTION=36*1000+449;
    private const GROUP_RESOURCES=[
        41*1000+87=>['76842ff7-ec46-4f76-88fa-a3fbdf272081','3875b0a4-ec88-444b-a219-6dd43c3a88d4'],
        10*1000+993=>['fe2b426f-8b53-4c1e-8904-92e8ee6449c7','bb963ac3-c2ed-45ee-8ef2-b39dcd76237c'],
        33*1000+341=>['b21baee1-0432-4876-ad16-0698a6e30289','4e035fa3-04c1-449d-afdf-b32eba0687d0'],
        21*1000+948=>['4b9ff419-2588-43a1-a50e-1963a321bfd5','b244b6e2-c168-4e4f-8db9-2f53d6c990a2']
    ];

    public static function nativeValid(array $r):bool
    {
        $id=$r['native'];$instance=$r['instance'];
        if(!IPS_InstanceExists($instance)||IPS_GetName($instance)!==$r['name']||
            strcasecmp((string)(IPS_GetInstance($instance)['ModuleInfo']['ModuleName']??''),$r['module'])!==0||
            !IPS_VariableExists($id)||IPS_GetParent($id)!==$instance||
            (IPS_GetObject($id)['ObjectIdent']??'')!==$r['ident'])return false;
        if(isset(self::GROUP_RESOURCES[$instance])){
            $c=json_decode((string)IPS_GetConfiguration($instance),true)?:[];
            if([$c['ResourceID']??'', $c['RoomZoneID']??'']!==self::GROUP_RESOURCES[$instance])return false;
        }
        $v=IPS_GetVariable($id);
        return ($v['VariableType']??-1)===0&&($v['VariableAction']??0)===$instance&&($v['VariableCustomAction']??-1)===0;
    }

    private static function rule(int $instance,int $native,string $name,string $module,array $sources,array $commands=[],bool $bad=false):array
    {
        return compact('instance','native','name','module','sources','commands','bad')+['ident'=>$module==='WLED'?'Wled_State':'on'];
    }

    /** Source ownership is explicit: PROD topology, existing confirmed pairs,
     * or the verified house-specific legacy Hue room association. */
    public static function rules(array $rows,array $confirmed):array
    {
        $result=[];$catalogSources=[];
        foreach($rows as $row)if(($row['kind']??'')==='light'&&($id=(int)($row['ids']['status']??0))>0)$catalogSources[$id]=true;
        $add=static function(array $r)use(&$result,$catalogSources):void{
            foreach($r['sources'] as $id=>$ga){
                if(!isset($catalogSources[$id]))return;
                $s=IAHLightingReview108::supply($id);
                if(!$s||$s['ga']!==$ga)return;
            }
            if(self::nativeValid($r))$result[$r['native']]=$r;
        };
        // One Hue group with exactly the two owner-confirmed kitchen lights.
        foreach(IAHHuePowerTopology::describe($rows) as $top){
            if(empty($top['valid'])||!empty($top['legacyMappings']))continue;
            $s=IAHLightingReview108::supply((int)$top['statusId']);if(!$s)continue;
            $cmd=(int)$top['commandId'];$sources=[$s['id']=>$s['ga']];
            $devices=array_column($top['devices'],'instance');sort($devices);
            $commands=[];
            if($s['id']===16*1000+252&&$cmd===48*1000+901&&$devices===[31*1000+672,42*1000+353]){
                $commands=[$cmd=>['1/1/35',array_keys($sources)]];
                // Group is confirmed by the owner; switch the group before its common relay.
                $group=self::rule(41*1000+87,45*1000+361,'Küche Grouped_light','HUE Grouped Light',$sources,$commands);
                if(self::nativeValid($group))$add($group);
            }
            // Other explicitly selected Hue consumers, never guessed room names.
            foreach($top['devices'] as $d){
                $r=self::rule($d['instance'],$d['ids']['status'],$d['name'],'HUE Light',$sources);
                if(isset($result[45*1000+361])&&$s['id']===16*1000+252)$r['groupNative']=45*1000+361;
                $add($r);
            }
        }
        $map=[
            'ConfirmKitchenWled112'=>[53*1000+419,'1/1/49'],
            'ConfirmShowerWled112'=>[56*1000+705,'1/1/62'],
            'ConfirmWhirlpoolWled112'=>[16*1000+998,'1/1/63'],
            'ConfirmLivingHue112'=>[22*1000+660,'1/1/80'],
        ];
        foreach(IAHLightingOverview112::PAIRS as $key=>$p){
            if(empty($confirmed[$key])||!IAHLightingOverview112::pairVerified($p))continue;
            [$cmd,$ga]=$map[$key];$sources=[$p[2]=>$p[3]];
            $add(self::rule($p[0],$p[1],$p[4],$p[6],$sources,[$cmd=>[$ga,array_keys($sources)]],
                in_array($key,['ConfirmShowerWled112','ConfirmWhirlpoolWled112'],true))+['preOff136'=>$key==='ConfirmShowerWled112']);
        }
        if(IAHLightingReview108::bedroomVerified()){
            $sources=[59*1000+968=>'1/4/54'];
            $add(self::rule(28*1000+100,25*1000+415,'WLed Elternzimmer','WLED',$sources,
                [56*1000+533=>['1/1/70',array_keys($sources)]])+['preOff136'=>true]);
        }
        if(IAHLightingReview109::verified()){
            $sources=[];foreach(IAHLightingReview109::RELAYS as $id=>$p)$sources[$id]=$p[0];
            $commands=[];foreach(IAHLightingReview109::COMMANDS as $id=>$p)$commands[$id]=[$p[0],array_keys($sources)];
            $add(self::rule(IAHLightingReview109::INSTANCE,IAHLightingReview109::NATIVE,'WLed Gang','WLED',$sources,$commands));
        }
        // Esszimmer is physically Wintergarten, evidenced by old scripts
        // #27842/#39619 and the two independently reported circuits.
        if(IAHLightingMigration103::checkSource(38*1000+603,'1/4/65','Wintergarten Deckenlicht Kreis vorne Status')&&
           IAHLightingMigration103::checkSource(32*1000+245,'1/4/66','Wintergarten Deckenlicht Kreis hinten Status')){
            $sources=[38*1000+603=>'1/4/65',32*1000+245=>'1/4/66'];
            $add(self::rule(33*1000+341,22*1000+466,'Esszimmer Grouped_light','HUE Grouped Light',$sources,
                [56*1000+807=>['1/1/22',[38*1000+603]],34*1000+411=>['1/1/23',[32*1000+245]]]));
        }
        // Bad: existing central script explicitly maps all three physical zones.
        // Never use a group command for one zone; special modes and presence block.
        $sources=[48*1000+12=>'1/4/43',49*1000+863=>'1/4/44',55*1000+110=>'1/4/45'];
        if(IAHLightingMigration103::checkSource(48*1000+12,'1/4/43','OG Bad Duche Deckenlicht Status')&&
           IAHLightingMigration103::checkSource(49*1000+863,'1/4/44','OG Bad Whirlpool Deckenlicht Status')&&
           IAHLightingMigration103::checkSource(55*1000+110,'1/4/45','OG Bad Waschbecken Deckenlicht Status'))
        $add(self::rule(21*1000+948,51*1000+658,'Bad Grouped_light','HUE Grouped Light',$sources,
            [22*1000+33=>['1/1/58',[48*1000+12]],33*1000+392=>['1/1/59',[49*1000+863]],59*1000+572=>['1/1/60',[55*1000+110]]],true));
        foreach(IAHSmartLightingStatus::wledTopology($rows,IAHSmartLightingStatus::selectedWled($rows)) as $top){
            if(empty($top['valid'])||$top['mode']!=='knx'||isset($result[$top['ids']['status']]))continue;
            $s=IAHLightingReview108::supply((int)$top['statusId']);if(!$s)continue;
            // Do not bypass the existing confirmation and bathroom safeguards.
            if(in_array($top['instance'],[13*1000+726,48*1000+819,12*1000+35,28*1000+100,57*1000+965],true))continue;
            $add(self::rule($top['instance'],$top['ids']['status'],$top['name'],'WLED',[$s['id']=>$s['ga']]));
        }
        // Owner-confirmed: stairway Hue group follows the independently received side-light status.
        // Never actuate a KNX relay from the Hue reconciliation.
        if(IAHLightingMigration103::checkSource(46*1000+538,'1/4/22','OG Stiegenhaus Seitenlicht Status'))
            $add(self::rule(21*1000+248,26*1000+798,'Treppenhaus Grouped Light','HUE Grouped Light',[46*1000+538=>'1/4/22']));
        // No mapping for separate Elternzimmer Hue or incomplete Wohnzimmer groups.
        return $result;
    }

    public static function independentGroups():array
    {
        return [
            ['Elternzimmer Hue',35*1000+947,56*1000+164,'Elternzimmer Grouped Light','Separate Lampen – keine KNX-Kopplung'],
            ['Wohnzimmer Hue gesamt',57*1000+815,55*1000+957,'Wohnzimmer Grouped_light','Mitgliedschaft / Versorgung unvollständig'],
            ['Treppenhaus Hue',21*1000+248,26*1000+798,'Treppenhaus Grouped Light','Bestätigt: GA 1/4/22; Zuordnung in PROD oder native Aktion fehlt']
        ];
    }

    public static function known(array $v,int $now):bool
    {
        return IAHLightingCatalog::initialized($v)&&is_bool($v['value']??null)&&($v['updated']??0)>0&&$v['updated']<=$now;
    }

    /** Treat only explicit command-covered sources as prospective OFF in a direct user action. */
    public static function allOff(array $sources,callable $read,int $now,array $covered=[]):bool
    {
        if(!$sources)return false;
        foreach($sources as $id=>$ga){
            $v=$read($id);
            if(!self::known($v,$now)||($v['value']!==false&&!in_array($id,$covered,true)))return false;
        }
        return true;
    }

    public static function guardRead(int $id):array
    {
        if(!IPS_VariableExists($id))return [];
        if($id===self::MOTION&&!IAHLightingMigration103::checkSource($id,'6/1/15','OG Bad Bewegung'))return [];
        $v=IPS_GetVariable($id);
        return ['available'=>true,'value'=>GetValue($id),'updated'=>(int)($v['VariableUpdated']??0),'changed'=>(int)($v['VariableChanged']??0)];
    }

    public static function badReady(callable $read,int $now):bool
    {
        foreach(self::BAD_GUARDS as $id=>$wanted){
            $v=$read($id);
            if(!IAHLightingCatalog::initialized($v)||($v['value']??null)!==$wanted)return false;
        }
        $motion=$read(self::MOTION);
        return self::known($motion,$now)&&$motion['value']===false&&($motion['changed']??0)>0&&$now-$motion['changed']>=20*60;
    }

    public static function eventSafe(array $r):bool
    {
        foreach(IPS_GetEventList() as $id){
            $e=IPS_GetEvent($id);
            if(empty($e['EventActive'])||((int)($e['TriggerVariableID']??0)!==$r['native']&&IPS_GetParent($id)!==$r['native']))continue;
            // Only the existing Bad central status calculation, not other custom actions.
            if(empty($r['bad'])||($id!==(self::BAD_EVENTS[$r['native']]??0))||IPS_GetParent($id)!==17*1000+919)return false;
        }
        return true;
    }

    public static function commandSafe(int $id,string $ga):bool
    {
        if(!IAHLightingMigration106::checkBoolean($id,$ga,true))return false;
        $v=IPS_GetVariable($id);
        return ($v['VariableAction']??0)===IPS_GetParent($id)&&($v['VariableCustomAction']??-1)===0;
    }

    public static function cycle(array $r,callable $read):string
    {
        $out=[];foreach($r['sources'] as $id=>$ga){$v=$read($id);$out[]=[(int)$id,$v['value']??null,$v['changed']??0];}
        return hash('sha256',json_encode($out,JSON_THROW_ON_ERROR));
    }

    public static function eligible(array $last,string $cycle,int $now):bool
    {
        // Attempts are bounded per power cycle, including failures/unreachable devices.
        // Do not repeatedly send the same OFF to a physically disconnected device.
        if(($last['cycle']??'')!==$cycle)return $now-(int)($last['at']??0)>=3;
        $count=(int)($last['attempts']??0);
        return $count<2&&$now-(int)($last['at']??0)>=60;
    }

    public static function send(array $r,?callable $action=null):void
    {
        if(!self::nativeValid($r)||!self::eventSafe($r))throw new RuntimeException('Native Aktion oder Ereignisse abweichend');
        set_error_handler(static function(int $level,string $message) {
            throw new RuntimeException($message);
        },E_WARNING|E_USER_WARNING);
        try{
            $action??=static fn(int $id)=>RequestAction($id,false);
            if($action($r['native'])!==true)throw new RuntimeException('AUS-Befehl nicht angenommen');
        }finally{restore_error_handler();}
    }
}
