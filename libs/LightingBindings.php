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
                'status','on','onoff','power','ein aus','einaus','switch'=>'status',
                'brightness','helligkeit','hauphelligkeit','haupthelligkeit','bri'=>'brightness',
                'color','colour','farbe','primarycolor','hexcolor'=>'color',
                'colortemperature','farbtemperatur','temperaturecolor','ct'=>'colorTemperature',
                'reachable','online','connected','erreichbar'=>'online',
                'effect','effekt'=>'effect',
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

    /** Existing mapped property of the same instance is strong evidence; exact name without it remains review only. */
    public static function proposals(array $rows,array $inventory): array
    {
        $result=[];
        foreach($rows as $ref=>$row) {
            if(($row['kind']??'')!=='light') continue;
            $ids=array_filter($row['ids']);
            $name=self::norm($row['title']);
            foreach($inventory as $device) {
                if(!in_array($device['kind']??'',['light','group','knx_status'],true)) continue;
                $known=[];
                foreach($device['properties']??[] as $props) foreach($props as $prop) $known[]=$prop['id'];
                $same=(bool)array_intersect($ids,$known);
                // No fuzzy cross-room names. Exact normalized name or explicit same-instance property only.
                $sourceName=trim(preg_replace('/ (grouped light|light)$/','',self::norm($device['name']))??'');
                $sourceName=trim(preg_replace('/^wled /','',$sourceName)??'');
                $exact=$name!==''&&($name===$sourceName||$name===self::norm(($row['roomLabel']??$row['room']).' '.$sourceName));
                if(($device['kind']??'')==='knx_status') {
                    $clean=static fn(string $n)=>trim(preg_replace('/ (status|rueckmeldung)$/','',preg_replace('/^(eg|og|kg|dg) /','',$n))??'');
                    $exact=$clean($name)===$clean($sourceName)&&$clean($name)!=='';
                }
                if(!$same&&!$exact) continue;
                foreach(self::FIELDS as $field=>$role) {
                    $options=$device['properties'][$role]??[];
                    if(count($options)!==1) continue;
                    $v=$options[0];
                    if((int)($row['rule'][$field]??0)>0 || (int)($row['ids'][$role]??0)===(int)$v['id']) continue;
                    // Do not suggest replacing a distinct mapped status or brightness automatically.
                    $existing=(int)($row['ids'][$role]??0);
                    $result[]=['ref'=>$ref,'room'=>$row['room'],'roomLabel'=>$row['roomLabel']??$row['room'],'title'=>$row['title'],
                        'field'=>$field,'role'=>$role,'variableId'=>$v['id'],'instance'=>$device['instance'],'source'=>$device['name'],
                        'sourceKind'=>$device['kind'],'module'=>$device['module'],'existingId'=>$existing,
                        'confidence'=>$same?'same_instance_check_name':'exact_name_review',
                        'note'=>$same?'Vorhandene Zuordnung zur Instanz; physischen Bezug trotzdem pruefen.':'Namensvorschlag; physische Zuordnung pruefen.'];
                }
            }
        }
        return array_slice($result,0,600);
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
