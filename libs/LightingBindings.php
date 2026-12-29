<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';

/** Read-only, conservative discovery, no automatic actuator reassignment. */
final class IAHLightingBindings
{
    public const FIELDS=['statusFeedbackId'=>'status','brightnessFeedbackId'=>'brightness','colorFeedbackId'=>'color','onlineFeedbackId'=>'online',
        'temperatureFeedbackId'=>'colorTemperature','effectFeedbackId'=>'effect','presetFeedbackId'=>'preset','sceneFeedbackId'=>'scene'];

    public static function norm(string $s): string
    {
        $s=str_replace(['ä','ö','ü','ß','Ä','Ö','Ü'],['ae','oe','ue','ss','ae','oe','ue'],$s);
        return trim(preg_replace('/[^a-z0-9]+/',' ',strtolower($s))??'');
    }

    /** Classify exact device-variable properties; avoid presets speichern/aktivieren, scene commands etc. */
    public static function role(string $name,string $ident,int $type): ?string
    {
        foreach ([$ident,$name] as $input) {
            $s=str_replace(' ','',self::norm($input));
            $role=match($s) {
                'status','wledstate','on','onoff','power','ein aus','einaus','switch'=>'status',
                'brightness','masterbrightness','helligkeit','hauphelligkeit','haupthelligkeit','bri'=>'brightness',
                'color','colour','farbe','primarycolor','hexcolor'=>'color',
                'colortemperature','farbtemperatur','temperaturecolor','ct'=>'colorTemperature',
                'reachable','online','connected','erreichbar'=>'online',
                'effect','effectindex','effekt'=>'effect',
                'presetnow','currentpreset','presetcurrent'=>'preset',
                'scene','szene','currentscene'=>'scene',
                default=>null
            };
            if($role!==null&&self::validType($role,$type)) return $role;
        }
        return null;
    }

    public static function validType(string $role,int $type): bool
    {
        // Strings may contain arbitrary text: currently only scalar numeric/boolean values are collected.
        return in_array($role,['status','online'],true)?$type===0:
            (in_array($role,['brightness','colorTemperature'],true)?in_array($type,[1,2],true):$type===1);
    }

    public static function inventory(): array
    {
        if(!function_exists('IPS_GetInstanceList')) return [];
        $out=[];$knx=[];
        foreach(IPS_GetInstanceList() as $instance) {
            $module=(string)(IPS_GetInstance($instance)['ModuleInfo']['ModuleName']??'');
            if(!preg_match('/^(?:HUE (?:Light|Grouped Light|Scene|Zigbee Connectivity)|WLED)$/i',$module)) {
                if(!preg_match('/^KNX (?:DPT 1|EIS Group)$/i',$module)||!preg_match('/status|rückmeldung|rueckmeldung/i',IPS_GetName($instance))) continue;
                $props=[];
                foreach(IPS_GetChildrenIDs($instance) as $child) if(IPS_VariableExists($child)&&(int)(IPS_GetVariable($child)['VariableType']??-1)===0)
                    $props[]=['id'=>$child,'name'=>IPS_GetName($child),'type'=>0];
                if(count($props)===1) $knx[]=['instance'=>$instance,'name'=>IPS_GetName($instance),'module'=>$module,'kind'=>'knx_status','properties'=>['status'=>$props]];
                continue;
            }
            $kind=preg_match('/scene/i',$module)?'scene':(preg_match('/grouped/i',$module)?'group':(preg_match('/connectivity/i',$module)?'connectivity':'light'));
            $properties=[];
            foreach(IPS_GetChildrenIDs($instance) as $child) {
                if(!IPS_VariableExists($child)) continue;
                $name=IPS_GetName($child);$ident=(string)(IPS_GetObject($child)['ObjectIdent']??'');
                $type=(int)(IPS_GetVariable($child)['VariableType']??-1);
                $role=self::role($name,$ident,$type);
                if($role!==null) $properties[$role][]=['id'=>$child,'name'=>$name,'ident'=>$ident,'type'=>$type];
            }
            $out[]=['instance'=>$instance,'name'=>IPS_GetName($instance),'module'=>$module,'kind'=>$kind,'properties'=>$properties];
        }
        return array_merge(array_slice($out,0,300),array_slice($knx,0,500));
    }

    /** Recognize explicit floor labels only; never infer a floor from a generic room name. */
    public static function floor(string $s): string
    {
        $s=self::norm($s);
        if(preg_match('/^(eg|erdgeschoss|erdgescho(ss|s))(?: |$)/',$s)) return 'eg';
        if(preg_match('/^(og|obergeschoss|obergescho(ss|s))(?: |$)/',$s)) return 'og';
        if(preg_match('/^(kg|ug|keller|kellergeschoss|untergeschoss)(?: |$)/',$s)) return 'kg';
        if(preg_match('/^(dg|dachgeschoss|dachgescho(ss|s)|dachboden)(?: |$)/',$s)) return 'dg';
        return '';
    }

    private static function cleanName(string $name,bool $knx=false): string
    {
        $s=self::norm($name);
        if($knx) {
            $s=trim(preg_replace('/^(eg|og|kg|ug|dg|erdgeschoss|obergeschoss|kellergeschoss|dachgeschoss) /','',$s)??'');
            return trim(preg_replace('/ (status|rueckmeldung)$/','',$s)??'');
        }
        $s=trim(preg_replace('/ (grouped light|light)$/','',$s)??'');
        return trim(preg_replace('/^wled /','',$s)??'');
    }

    /** Name + floor + ownership must agree. Name conflicts are not selectable proposals. */
    public static function reviewBindings(array $rows,array $inventory): array
    {
        $result=[];$conflicts=[];$owners=[];$roomsByName=[];$sourcesByName=[];
        foreach($rows as $ref=>$row) {
            if(($row['kind']??'')!=='light') continue;
            foreach(array_filter($row['ids']) as $id) $owners[$id][$row['room']]=true;
            $name=self::cleanName($row['title'],true);
            if($name!=='') $roomsByName[$name][$row['room']]=true;
        }
        foreach($inventory as $device) if(($device['kind']??'')==='knx_status') {
            $name=self::cleanName($device['name'],true);
            if($name!=='') $sourcesByName[$name][$device['instance']]=true;
        }
        foreach($rows as $ref=>$row) {
            if(($row['kind']??'')!=='light') continue;
            $ids=array_filter($row['ids']);
            $name=self::norm($row['title']);
            $floor=self::floor((string)($row['floor']??''))?:self::floor($row['roomLabel']??'')?:self::floor($row['room'])?:self::floor($row['title']);
            foreach($inventory as $device) {
                if(!in_array($device['kind']??'',['light','group','knx_status'],true)) continue;
                $known=[];
                foreach($device['properties']??[] as $props) foreach($props as $prop) $known[]=$prop['id'];
                $shared=array_values(array_intersect($ids,$known));$same=(bool)$shared;
                $sourceName=self::cleanName($device['name']);
                $exact=$name!==''&&($name===$sourceName||$name===self::norm(($row['roomLabel']??$row['room']).' '.$sourceName));
                if(($device['kind']??'')==='knx_status') {
                    $clean=self::cleanName($row['title'],true);$candidate=self::cleanName($device['name'],true);
                    $sourceFloor=self::floor($device['name']);
                    $exact=$clean!==''&&$clean===$candidate;
                    if($floor!==''&&$sourceFloor!==''&&$floor!==$sourceFloor) $exact=false;
                    // If one floor is unknown, only a globally unambiguous exact name can be suggested.
                    if(($floor===''||$sourceFloor==='')&&
                        (count($roomsByName[$clean]??[])!==1||count($sourcesByName[$candidate]??[])!==1)) $exact=false;
                }
                // Use existing device-level ownership, not only the proposed property's owner.
                $sourceRooms=[];
                foreach($known as $id) foreach($owners[$id]??[] as $key=>$unused) $sourceRooms[$key]=true;
                if(!$same&&$sourceRooms&&!isset($sourceRooms[$row['room']])) $exact=false;
                if(!$same&&($device['kind']??'')!=='knx_status'&&count($roomsByName[self::cleanName($row['title'],true)]??[])>1&&!isset($sourceRooms[$row['room']])) $exact=false;
                if(!$exact) {
                    // Confirmed kitchen counter group. Suppress only the name mismatch.
                    // Do not propose any additional properties through this exception.
                    if($row['room']==='kueche'&&$row['title']==='Küche Licht Theke dimmen'
                        &&$device['instance']===41*1000+87&&$device['kind']==='group'
                        &&strcasecmp($device['module']??'','HUE Grouped Light')===0
                        &&$device['name']==='Küche Grouped_light'
                        &&($ids['brightness']??0)===59*1000+137&&($ids['status']??0)===45*1000+361
                        &&array_column($device['properties']['brightness']??[],'id')===[$ids['brightness']]
                        &&array_column($device['properties']['status']??[],'id')===[$ids['status']]
                        &&count($sourceRooms)===1)continue;
                    if($same&&($device['kind']??'')!=='knx_status') $conflicts[]=['ref'=>$ref,'room'=>$row['room'],'roomLabel'=>$row['roomLabel']??$row['room'],
                        'title'=>$row['title'],'source'=>$device['name'],'sourceKind'=>$device['kind'],'instance'=>$device['instance'],
                        'mappedIds'=>$shared,'note'=>'Vorhandene Instanzzuordnung, aber abweichender Gerätename. Erst physisch prüfen; Zusatzvariablen nicht automatisch vorschlagen.'];
                    continue;
                }
                // Explicit power supply uses a separate KNX status; never replace it with a single Hue endpoint.
                if(!empty($row['rule']['hueConsumers'])&&($device['kind']??'')!=='knx_status') continue;
                foreach(self::FIELDS as $field=>$role) {
                    $options=$device['properties'][$role]??[];
                    if(count($options)!==1) continue;
                    $v=$options[0];
                    if((int)($row['rule'][$field]??0)>0 || (int)($row['ids'][$role]??0)===(int)$v['id']) continue;
                    // Another room already owns this variable: never offer it as a new association.
                    $other=array_diff(array_keys($owners[$v['id']]??[]),[$row['room']]);
                    if($other) continue;
                    $existing=(int)($row['ids'][$role]??0);
                    // A distinct, already selected feedback ID must not be superseded by a name-only
                    // suggestion (e.g. an old proxy with the same name). Manual selection remains possible.
                    if($role==='status'&&$existing>0&&$existing!==(int)($row['ids']['command']??0)
                        &&$existing!==(int)($row['ids']['brightness']??0)) continue;
                    $result[]=['ref'=>$ref,'room'=>$row['room'],'roomLabel'=>$row['roomLabel']??$row['room'],'title'=>$row['title'],
                        'field'=>$field,'role'=>$role,'variableId'=>$v['id'],'instance'=>$device['instance'],'source'=>$device['name'],
                        'sourceKind'=>$device['kind'],'module'=>$device['module'],'existingId'=>$existing,
                        'confidence'=>$same?'same_instance_check_name':'exact_name_review',
                        'note'=>$same?'Vorhandene Zuordnung zur Instanz; physischen Bezug trotzdem prüfen.':'Eindeutiger Namensvorschlag; physische Zuordnung prüfen.'];
                }
            }
        }
        return ['proposals'=>array_slice($result,0,600),'conflicts'=>array_slice($conflicts,0,200)];
    }

    public static function proposals(array $rows,array $inventory): array
    {
        return self::reviewBindings($rows,$inventory)['proposals'];
    }

    public static function groups(array $rows): array
    {
        $buckets=[];$result=[];
        foreach($rows as $ref=>$row) if(($row['kind']??'')==='light') $buckets[$row['room'].'|'.self::norm($row['title'])][]=$ref;
        foreach($buckets as $refs) {
            if(count($refs)<2) continue;
            foreach($refs as $ref) {
                $row=$rows[$ref];
                if($row['group']!=='dimmers'||!empty($row['rule']['groupRef'])) continue;
                $primary=array_values(array_filter($refs,static fn($r)=>$rows[$r]['group']==='switches'&&empty($rows[$r]['rule']['groupRef'])));
                if(count($primary)!==1) continue;
                $result[]=['ref'=>$ref,'target'=>$primary[0],'room'=>$row['room'],'title'=>$row['title'],
                    'note'=>'Gleicher Raum und Name; Schalt-/Dimmeintrag. Nur nach physischer Pruefung verknuepfen.'];
            }
        }
        return $result;
    }
}

