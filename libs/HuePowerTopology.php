<?php
declare(strict_types=1);
require_once __DIR__.'/LightingBindings.php';

/** Explicit, device-local supply topology. Only reads cached Symcon values and object metadata. */
final class IAHHuePowerTopology
{
    public const DEFAULT_START=45;
    public const FIELDS=['hueConsumers'=>'','hueStartupSeconds'=>self::DEFAULT_START,'hueProfiles'=>''];

    /** Comma-separated Hue light instance IDs; optional explicit bool reachability ID after ':'. */
    public static function parse(string $value): array
    {
        if(trim($value)==='') return [];
        if(strlen($value)>1024) throw new RuntimeException('Hue-Verbraucherliste zu lang.');
        $out=[];
        foreach(explode(',',$value) as $entry) {
            if(!preg_match('/^\s*([1-9][0-9]{0,4})(?:\s*:\s*([1-9][0-9]{0,4}))?\s*$/D',$entry,$m))
                throw new RuntimeException('Hue-Verbraucher: Instanz-ID oder Instanz-ID:Online-ID, kommagetrennt.');
            $id=(int)$m[1];
            if(isset($out[$id])) throw new RuntimeException('Hue-Instanz mehrfach eingetragen.');
            $online=(int)($m[2]??0);
            if($online>0&&in_array($online,array_column($out,'online'),true)) throw new RuntimeException('Online-ID mehrfach eingetragen.');
            $out[$id]=['instance'=>$id,'online'=>$online];
        }
        if(count($out)>24) throw new RuntimeException('Maximal 24 Hue-Verbraucher je Stromkreis.');
        return $out;
    }

    public static function profiles(string $json,array $consumers): array
    {
        if(trim($json)==='') return [];
        if(strlen($json)>4096) throw new RuntimeException('Hue-Einzelprofile zu lang.');
        $data=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($data)||($data&&array_is_list($data))) throw new RuntimeException('Hue-Einzelprofile: JSON-Objekt mit Instanz-IDs erwartet.');
        foreach($data as $id=>$p) {
            if(!isset($consumers[$id])||!is_array($p)) throw new RuntimeException('Einzelprofil ohne zugeordneten Hue-Verbraucher.');
            foreach($p as $key=>$v) {
                if(in_array($key,['dayBrightness','nightBrightness'],true)) {
                    if(!is_int($v)||$v<1||$v>100) throw new RuntimeException('Hue-Einzelhelligkeit muss 1 bis 100 sein.');
                } elseif(in_array($key,['dayColor','nightColor'],true)) {
                    if(!is_string($v)||!preg_match('/^#[a-fA-F0-9]{6}$/D',$v)) throw new RuntimeException('Hue-Einzelfarbe als #RRGGBB eingeben.');
                } else throw new RuntimeException('Unbekannte Hue-Einzelprofil-Eigenschaft.');
            }
        }
        return $data;
    }

    private static function module(int $id): string
    {
        return $id>0&&IPS_InstanceExists($id)?(string)(IPS_GetInstance($id)['ModuleInfo']['ModuleName']??''):'';
    }

    private static function boolVariable(int $id): bool
    {
        return $id>0&&IPS_VariableExists($id)&&(int)(IPS_GetVariable($id)['VariableType']??-1)===0;
    }

    private static function roleOf(int $id): ?string
    {
        if(!IPS_VariableExists($id)) return null;
        return IAHLightingBindings::role(IPS_GetName($id),(string)(IPS_GetObject($id)['ObjectIdent']??''),(int)(IPS_GetVariable($id)['VariableType']??-1));
    }

    public static function knxPair(array $row): bool
    {
        $command=(int)($row['ids']['command']??0);$status=(int)($row['ids']['status']??0);
        if(($row['group']??'')!=='switches'||$command===$status||!self::boolVariable($command)||!self::boolVariable($status)) return false;
        $a=IPS_GetParent($command);$b=IPS_GetParent($status);
        if($a===$b) return false;
        foreach([$a,$b] as $i) if(!preg_match('/^KNX (?:DPT 1|EIS Group)$/i',self::module($i))) return false;
        if(function_exists('IPS_GetConfiguration')) {
            $addresses=static function(int $instance):array {
                $c=json_decode((string)IPS_GetConfiguration($instance),true)?:[];$out=[];
                foreach($c as $key=>$v) {
                    if(preg_match('/^(?:Group)?Address[0-9]*$/i',(string)$key)&&is_string($v)&&preg_match('/^\d{1,2}\/\d\/\d{1,3}$/D',$v)) $out[]=$v;
                    if(!preg_match('/^(.*Address)1$/D',(string)$key,$m)) continue;
                    $parts=[];
                    foreach([1,2,3] as $n) {
                        $x=$c[$m[1].$n]??null;
                        if(!is_int($x)&&!(is_string($x)&&ctype_digit($x))) {$parts=[];break;}
                        $parts[]=(int)$x;
                    }
                    if(count($parts)===3&&$parts!==[0,0,0]) $out[]=implode('/',$parts);
                }
                return $out;
            };
            if(array_intersect($addresses($a),$addresses($b))) return false;
        }
        // Reject an explicitly inverted status: this supply model requires true=powered.
        $mapping=$row['stateMapping']??[];
        return !$mapping||(isset($mapping['on'],$mapping['off'])&&$mapping['on']===true&&$mapping['off']===false);
    }

    /** The Hue bridge's device identity links a Light and its Zigbee Connectivity resource. */
    private static function deviceKey(int $instance): string
    {
        if(!function_exists('IPS_GetConfiguration')) return '';
        $config=json_decode((string)IPS_GetConfiguration($instance),true);
        $device=$config['DeviceID']??'';
        $connection=(int)(IPS_GetInstance($instance)['ConnectionID']??0);
        return is_string($device)&&$device!==''&&$connection>0?$connection.':'.strtolower($device):'';
    }

    private static function connectivityIndex(): array
    {
        $out=[];
        if(!function_exists('IPS_GetInstanceListByModuleID')) return $out;
        foreach(IPS_GetInstanceListByModuleID('{88465699-1C57-429B-924A-CAA56F45762F}') as $instance) {
            if(strcasecmp(self::module($instance),'HUE Zigbee Connectivity')!==0) continue;
            $key=self::deviceKey($instance);
            if($key!=='') $out[$key][]=$instance;
        }
        return $out;
    }

    private static function connectivityVariable(int $var): bool
    {
        return IPS_VariableExists($var)&&(IAHLightingCatalog::isHueConnectivityVariable($var,IPS_GetVariable($var))||
            (self::boolVariable($var)&&self::roleOf($var)==='online'));
    }

    private static function device(array $entry,array $connectivityIndex): array
    {
        $id=$entry['instance'];
        if(strcasecmp(self::module($id),'HUE Light')!==0) throw new RuntimeException('Hue-Verbraucher ist keine HUE Light-Instanz: '.$id);
        $props=[];
        foreach(IPS_GetChildrenIDs($id) as $var) {
            $role=self::roleOf($var);
            if($role!==null&&in_array($role,['status','brightness','color','colorTemperature','online'],true)) $props[$role][]=$var;
        }
        $ids=[];
        foreach($props as $role=>$matches) if(count($matches)===1) $ids[$role]=(int)$matches[0];
        if(!isset($ids['status'])) throw new RuntimeException('Hue-Status nicht eindeutig: '.$id);
        $key=self::deviceKey($id);$connections=$key!==''?($connectivityIndex[$key]??[]):[];
        $connection=count($connections)===1?(int)$connections[0]:null;
        if(!isset($ids['online'])&&$connection!==null) {
            $vars=array_values(array_filter(IPS_GetChildrenIDs($connection),[self::class,'connectivityVariable']));
            if(count($vars)===1) $ids['online']=(int)$vars[0];
        }
        if($entry['online']>0) {
            $online=$entry['online'];
            if(!self::connectivityVariable($online)) throw new RuntimeException('Online-ID ist keine eindeutige Erreichbarkeit: '.$online);
            $owner=IPS_GetParent($online);
            if($owner!==$id&&($key===''||strcasecmp(self::module($owner),'HUE Zigbee Connectivity')!==0||self::deviceKey($owner)!==$key))
                throw new RuntimeException('Online-ID gehört nicht nachweisbar zum selben Hue-Gerät und Bridge.');
            $ids['online']=$online;
        }
        return ['instance'=>$id,'name'=>IPS_GetName($id),'ids'=>$ids,'connectivityInstance'=>$connection];
    }

    /** Validate all explicit assignments, including duplicate supply ownership and legacy mappings. */
    public static function describe(array $rows): array
    {
        $out=[];$owners=[];$onlineOwners=[];$statusOwners=[];$index=null;
        foreach($rows as $ref=>$row) {
            if(($row['kind']??'')!=='light') continue;
            $raw=$row['rule']['hueConsumers']??'';
            if($raw==='') continue;
            $data=['valid'=>false,'devices'=>[],'legacyMappings'=>[],'error'=>''];
            try {
                if(!is_string($raw)) throw new RuntimeException('Hue-Verbraucherliste muss Text sein.');
                $entries=self::parse($raw);
                if(!$entries) continue;
                foreach($entries as $id=>$entry) $owners[$id][$ref]=true;
                if(!empty($row['rule']['groupRef'])||!self::knxPair($row)) throw new RuntimeException('Eigenständiger KNX-Schalteintrag mit getrennten booleschen Befehls- und Rückmeldevariablen erforderlich.');
                $seconds=$row['rule']['hueStartupSeconds']??self::DEFAULT_START;
                if(!is_int($seconds)||$seconds<5||$seconds>300) throw new RuntimeException('Hue-Startzeit muss 5 bis 300 Sekunden sein.');
                $profiles=self::profiles((string)($row['rule']['hueProfiles']??''),$entries);
                $data['startupSeconds']=$seconds;
                $data['commandId']=$row['ids']['command'];$data['statusId']=$row['ids']['status'];
                $index??=self::connectivityIndex();
                foreach($entries as $id=>$entry) {
                    $device=self::device($entry,$index);
                    if(isset($device['ids']['online'])) $onlineOwners[$device['ids']['online']][$ref.':'.$id]=$ref;
                    $device['profile']=$profiles[$id]??[];
                    $data['devices'][]=$device;
                }
                $statusOwners[$data['statusId']][$ref]=true;
                $data['valid']=true;
            } catch(Throwable $e) {$data['error']=$e->getMessage();}
            $out[$ref]=$data;
        }
        foreach($owners as $refs) if(count($refs)>1) foreach(array_keys($refs) as $ref) {
            $out[$ref]['valid']=false;$out[$ref]['error']='Hue-Instanz hat mehrere Stromversorgungen.';
        }
        foreach($onlineOwners as $refs) if(count($refs)>1) foreach(array_unique($refs) as $ref) {
            if($out[$ref]['valid']) {$out[$ref]['valid']=false;$out[$ref]['error']='Online-Rückmeldung mehreren Hue-Verbrauchern zugeordnet.';}
        }
        foreach($statusOwners as $refs) if(count($refs)>1) foreach(array_keys($refs) as $ref) {
            if($out[$ref]['valid']) {$out[$ref]['valid']=false;$out[$ref]['error']='KNX-Stromversorgung mehrfach als Haupteintrag konfiguriert.';}
        }
        foreach($out as $ref=>&$supply) {
            if(!$supply['valid']) continue;
            foreach($supply['devices'] as $device) foreach($rows as $other=>$row) {
                if($other===$ref||($row['kind']??'')!=='light'||IAHLightingCatalog::groupTarget($rows,$other)===$ref) continue;
                $ids=array_values(array_unique(array_intersect(array_filter($row['ids']),$device['ids'])));
                if($ids) $supply['legacyMappings'][]=['ref'=>$other,'room'=>$row['room'],'title'=>$row['title'],'instance'=>$device['instance'],'ids'=>$ids];
            }
        }
        unset($supply);
        return $out;
    }

    /** Classify only explicit reachability since the most recent power-up. A Hue switch status is not online evidence. */
    public static function observe(array $supply,callable $read,int $now): array
    {
        if(!$supply['valid']) return $supply+['power'=>null,'state'=>'invalid','counts'=>[]];
        $status=$read($supply['statusId']);
        $power=IAHLightingCatalog::initialized($status)&&is_bool($status['value']??null)?$status['value']:null;
        $since=(int)($status['changed']??0);
        $knownCycle=$since>0&&$since<=$now;
        $starting=$power===true&&$knownCycle&&$now-$since<$supply['startupSeconds'];
        $counts=[];
        foreach($supply['devices'] as &$device) {
            $states=[];
            foreach($device['ids'] as $role=>$id) $states[$role]=$read($id);
            $online=$states['online']??[];
            $current=IAHLightingCatalog::initialized($online)&&is_bool($online['value']??null)&&$knownCycle&&
                (int)($online['updated']??0)>=$since&&(int)($online['updated']??0)<=$now;
            $state=match(true) {
                $power===false=>'power_off',
                $power===null=>'supply_unknown',
                $current&&$online['value']===true=>'online',
                $starting=>'starting',
                $current&&$online['value']===false=>'offline_powered',
                default=>'unknown_online'
            };
            $device['states']=$states;$device['state']=$state;
            $counts[$state]=($counts[$state]??0)+1;
        }
        unset($device);
        $supply['power']=$power;$supply['supplyStatus']=$status;$supply['counts']=$counts;
        $supply['state']=$power===false?'power_off':($power===null?'supply_unknown':
            (isset($counts['offline_powered'])?'offline_powered':(isset($counts['starting'])?'starting':
                (isset($counts['unknown_online'])?'unknown_online':'online'))));
        return $supply;
    }

    public static function label(string $state): string
    {
        return ['power_off'=>'KNX AUS – erwartungsgemäß ohne Versorgung','supply_unknown'=>'KNX-Status unbekannt','starting'=>'Hue-Startphase',
            'online'=>'Hue-Erreichbarkeit beobachtet','offline_powered'=>'Hue meldet keine vollständige Verbindung bei KNX EIN','unknown_online'=>'Hue-Erreichbarkeit nicht nachgewiesen',
            'invalid'=>'Zuordnung prüfen'][$state]??'Unbekannt';
    }

    /** Ordered hypothetical plan, never calls RequestAction, KNX or Hue. */
    public static function plan(array $supply,string $period,int $brightness,string $color,string $scene,?int $temperature=null): array
    {
        if(!$supply['valid']||!empty($supply['legacyMappings'])||$supply['power']===null) return ['state'=>'blocked_review','steps'=>[]];
        $steps=[];
        if($supply['power']===false) $steps[]=['step'=>'knx_on','commandId'=>$supply['commandId']];
        $steps[]=['step'=>'confirm_knx_on','statusId'=>$supply['statusId']];
        foreach($supply['devices'] as $device) {
            $p=$device['profile'];$b=$p[$period.'Brightness']??$brightness;$c=$p[$period.'Color']??$color;
            $steps[]=['step'=>'wait_for_hue_reachability','instance'=>$device['instance'],'onlineId'=>$device['ids']['online']??null,'timeoutSeconds'=>$supply['startupSeconds']];
            $steps[]=['step'=>'hue_settings_if_reachable','instance'=>$device['instance'],'brightness'=>$b,'color'=>$c,'scene'=>$scene,
                'statusId'=>$device['ids']['status'],'brightnessId'=>$device['ids']['brightness']??null,'colorId'=>$device['ids']['color']??null,'temperatureMired'=>$c===''?$temperature:null,'temperatureId'=>$device['ids']['colorTemperature']??null];
        }
        return ['state'=>'analysis_only','steps'=>$steps,'note'=>'Nur planbar. Bei fehlender Online-Bestätigung keine Einstellung senden. Ausschalten nur nach belegter Automatik-Sitzung.'];
    }
}

