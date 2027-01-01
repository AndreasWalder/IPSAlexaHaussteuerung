<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/VoiceRuleLiteralReader.php';
require_once __DIR__.'/LightingPriority.php';

/** Read current PROD or explicitly selected EDIT, never execute a catalog script. */
final class IAHLightingCatalog
{
    /** A property can be temporarily unavailable while the configurator reloads.
     * Scope warning conversion to this single property call; no large configuration export. */
    public static function configuratorProperty(int $instance,string $name): ?int
    {
        if(!in_array($name,['RoomsCatalogScriptID','RoomsCatalogEditScriptID'],true))return null;
        set_error_handler(static function($level,$message){throw new RuntimeException($message);},E_WARNING|E_USER_WARNING);
        try{
            if(!IPS_InstanceExists($instance))return null;
            $value=IPS_GetProperty($instance,$name);
            return is_int($value)&&$value>=0?$value:null;
        }catch(Throwable $e){return null;}finally{restore_error_handler();}
    }

    public static function resolve(int $id): int
    {
        if ($id > 0) return IPS_ScriptExists($id) ? $id : 0;
        $ids = [];
        foreach (IPS_GetInstanceListByModuleID('{0AD6D448-0E89-4F15-AC66-2B6698E5AA60}') as $instance) {
            $candidate=self::configuratorProperty($instance,'RoomsCatalogScriptID');
            if($candidate===null)return 0;
            if($candidate>0){if(!IPS_ScriptExists($candidate))return 0;$ids[$candidate]=$candidate;}
        }
        return count($ids) === 1 ? (int)reset($ids) : 0;
    }

    public static function read(int $id): array
    {
        if ($id <= 0 || !IPS_ScriptExists($id)) throw new RuntimeException('RoomsCatalog nicht eindeutig konfiguriert.');
        $source = (string)IPS_GetScriptContent($id);
        $catalog = IAHVoiceRuleLiteralReader::read($source);
        if (!is_array($catalog)) throw new RuntimeException('RoomsCatalog ist kein statischer PHP-Array-Katalog.');
        return [$catalog, hash('sha256', $source)];
    }

    public static function rows(array $catalog): array
    {
        $base = isset($catalog['rooms']) ? ['rooms'] : [];
        $rooms = $base ? $catalog['rooms'] : $catalog;
        $result = [];
        foreach ($rooms as $room => $r) {
            if (!is_array($r) || !is_array($r['domains'] ?? null)) continue;
            foreach ($r['domains'] as $domain => $groups) {
                if (!is_array($groups)) continue;
                foreach ($groups as $group => $devices) {
                    if (!is_array($devices)) continue;
                    foreach ($devices as $key => $device) {
                        if (!is_array($device)) continue;
                        $ai = (array)($device['ai'] ?? []);
                        $type = strtolower((string)($ai['type'] ?? $device['type'] ?? ''));
                        $light = $domain === 'licht' && in_array($group, ['switches','dimmers'], true);
                        $motion = in_array($type, ['motion','motion_sensor','presence','presence_sensor'], true) || in_array($group, ['bewegung','motion','praesenz'], true);
                        $lux = in_array($type, ['illuminance','lux'], true) || in_array($group, ['helligkeit','lux','illuminance'], true);
                        if (!$light && !$motion && !$lux) continue;
                        $path = array_merge($base, [$room,'domains',$domain,$group,$key]);
                        $v = (array)($ai['variables'] ?? []);
                        $pick = static function (...$values): int {
                            foreach ($values as $value) if ((is_int($value) || (is_string($value) && ctype_digit($value))) && (int)$value > 0) return (int)$value;
                            return 0;
                        };
                        $rule = (array)($device['lighting'] ?? []);
                        $ids = [
                            'status'=>$pick($v['status'] ?? 0,$v['power'] ?? 0,$device['state'] ?? 0,$group==='dimmers'?($device['value']??0):0),
                            'command'=>$pick($v['control'] ?? 0,$device['toggle'] ?? 0,$device['set'] ?? 0),
                            'brightness'=>$pick($v['brightness'] ?? 0,$device['value'] ?? 0),
                            'motion'=>$pick($v['motion'] ?? 0,$v['status'] ?? 0,$device['state'] ?? 0,$device['id'] ?? 0),
                            'lux'=>$pick($v['illuminance'] ?? 0,$device['value'] ?? 0,$device['id'] ?? 0),
                            'color'=>$pick($rule['colorFeedbackId'] ?? 0,$v['color'] ?? 0),
                            'online'=>$pick($rule['onlineFeedbackId'] ?? 0,$v['online'] ?? 0),
                            'colorTemperature'=>$pick($rule['temperatureFeedbackId']??0,$v['colorTemperature']??0),
                            'effect'=>$pick($rule['effectFeedbackId']??0,$v['effect']??0),
                            'preset'=>$pick($rule['presetFeedbackId']??0,$v['preset']??0),
                            'scene'=>$pick($rule['sceneFeedbackId']??0,$v['scene']??0)
                        ];
                        if ($motion && !$light) $ids = ['motion'=>$ids['motion']];
                        elseif ($lux && !$light) $ids = ['lux'=>$ids['lux']];
                        else {
                            $ids = array_intersect_key($ids, array_flip(['status','command','brightness','color','online','colorTemperature','effect','preset','scene']));
                            $legacy=$ids['status'];
                            if ($pick($rule['statusFeedbackId']??0)>0) {
                                $ids['status']=$pick($rule['statusFeedbackId']);
                                if($ids['status']!==$legacy && $legacy>0) $ids['legacyStatus']=$legacy;
                            }
                            if ($pick($rule['brightnessFeedbackId']??0)>0) $ids['brightness']=$pick($rule['brightnessFeedbackId']);
                        }
                        $ref = hash('sha256', json_encode($path));
                        $result[$ref] = ['ref'=>$ref,'entity'=>(string)(($device['entityId'] ?? '') ?: $ref),'path'=>$path,
                            'room'=>(string)$room,'roomLabel'=>(string)($r['display']??$room),'floor'=>(string)($r['floor']??''),'title'=>(string)($device['title'] ?? $device['name'] ?? $key),
                            'kind'=>$light?'light':($motion?'motion':'lux'),'group'=>$group,'ids'=>$ids,'rule'=>$rule,
                            'stateMapping'=>($pick($rule['statusFeedbackId']??0)>0&&$light)?[]:(array)($ai['stateMapping']??[]),
                            'effective'=>array_replace((array)($catalog['global']['lighting'] ?? []),(array)($r['lighting'] ?? []),$rule)];
                    }
                }
            }
        }
        return $result;
    }

    /** Group only explicitly linked same-room light entries. Reject stale or chained links. */
    public static function groupTarget(array $rows,string $ref): ?string
    {
        $row=$rows[$ref]??[];
        $target=(string)($row['rule']['groupRef']??'');
        if($target===''||$target===$ref||($row['kind']??'')!=='light') return null;
        $primary=$rows[$target]??[];
        if(($primary['kind']??'')!=='light'||($primary['room']??null)!==($row['room']??null)||!empty($primary['rule']['groupRef'])) return null;
        return $target;
    }

    public const STATUS_FIELDS=['statusMode'=>'direct','statusSources'=>'','statusThreshold'=>0,'statusSharedValue'=>false,'statusCommandReliable'=>true,'statusOutputId'=>0,'statusPublishGA'=>'','statusOnly'=>false];

    /** Source IDs are device-local. A missing/invalid configuration must not silently fall back. */
    public static function statusSourceIds(array $rule): array
    {
        $mode=(string)($rule['statusMode']??'direct');
        $raw=trim((string)($rule['statusSources']??''));
        if($mode==='direct') {
            if($raw!=='') throw new RuntimeException('Statusquellen ohne Statusmodus.');
            return [];
        }
        if(!in_array($mode,['all_on','last_command','brightness'],true)||strlen($raw)>250||!preg_match('/^[1-9][0-9]*(?:\s*,\s*[1-9][0-9]*)*$/D',$raw))
            throw new RuntimeException('Ungültiger Statusmodus oder Quellenliste.');
        $ids=array_map('intval',explode(',',$raw));
        if(in_array(0,$ids,true)||count($ids)!==count(array_unique($ids))||count($ids)>16||($mode==='brightness'&&count($ids)!==1)||($mode==='all_on'&&count($ids)<2))
            throw new RuntimeException('Unpassende oder doppelte Statusquellen.');
        return $ids;
    }

    /** Validate configuration without touching device actions. */
    public static function validateStatusRule(array $row,array $rule): void
    {
        $ids=self::statusSourceIds($rule);
        $threshold=$rule['statusThreshold']??0;$shared=$rule['statusSharedValue']??false;
        $output=$rule['statusOutputId']??0;$ga=$rule['statusPublishGA']??'';
        if(!is_int($threshold)||$threshold<0||$threshold>99||!is_bool($shared)||!is_bool($rule['statusCommandReliable']??true)||!is_bool($rule['statusOnly']??false)||!is_int($output)||$output<0||!is_string($ga))
            throw new RuntimeException('Ungültige Statusparameter.');
        if(($ga!==''&&($shared||!$output||!preg_match('/^1\/4\/(?:0|[1-9][0-9]{0,2})$/D',$ga)||(int)substr($ga,4)>255))||
            ($output&&(!in_array($rule['statusMode']??'direct',['all_on','brightness'],true)||$output!==($row['ids']['status']??0)||in_array($output,$ids,true)||!IPS_VariableExists($output)||(IPS_GetVariable($output)['VariableType']??-1)!==0)))
            throw new RuntimeException('Statusausgabe muss eine separate bestätigte Boolean-Statusvariable sein; KNX nur Licht-Status-GA 1/4/x.');
        if(($threshold!==0||$shared)&&($rule['statusMode']??'direct')!=='brightness') throw new RuntimeException('Schwelle und gemeinsamer Wert gelten nur für Helligkeitsstatus.');
        if(!$ids) return;
        if(!empty($rule['hueConsumers'])) throw new RuntimeException('KNX-gespeiste Hue nutzt die eigene Stromversorgungstopologie.');
        $mode=$rule['statusMode'];
        $command=(int)($row['ids']['command']??0);
        if($mode==='last_command'&&!in_array($command,$ids,true))
            throw new RuntimeException('Der eigene Schaltbefehl muss in der Quellenliste enthalten sein.');
        if($mode!=='last_command'&&in_array($command,$ids,true)&&!($mode==='brightness'&&$shared))
            throw new RuntimeException('Schaltbefehl ist keine separate Rückmeldung.');
        foreach($ids as $id) {
            if(!IPS_VariableExists($id)) throw new RuntimeException('Statusquelle nicht vorhanden: #'.$id);
            $type=(int)(IPS_GetVariable($id)['VariableType']??-1);
            if($mode==='brightness'?!in_array($type,[1,2],true):$type!==0)
                throw new RuntimeException('Unpassender Variablentyp für Statusquelle #'.$id);
        }
    }

    /** Only cached Symcon values: no reads of KNX/Hue hardware and no device writes. */
    public static function status(array $row, callable $read): array
    {
        $rule=$row['rule']??[];
        $mode=(string)($rule['statusMode']??'direct');
        $unknown=['available'=>false,'quality'=>'unknown','mode'=>$mode,'reason'=>'Statusquellen nicht vollständig initialisiert'];
        try {$ids=self::statusSourceIds($rule);} catch(Throwable $e) {return array_replace($unknown,['reason'=>$e->getMessage()]);}
        if(!$ids) {
            $id=(int)($row['ids']['status']??0);
            if(($rule['statusCommandReliable']??true)===false&&$id>0&&$id===($row['ids']['command']??0))
                return array_replace($unknown,['reason'=>'Schaltwert ist keine bestätigte Rückmeldung; Gruppenmitgliedschaft prüfen']);
            return IAHLightingPriority::status($id,$read)??$read($id);
        }
        $command=(int)($row['ids']['command']??0);
        $shared=($rule['statusSharedValue']??false)===true;
        $threshold=$rule['statusThreshold']??0;
        if(!is_int($threshold)||$threshold<0||$threshold>99||(($threshold!==0||$shared)&&$mode!=='brightness'))
            return array_replace($unknown,['reason'=>'Ungültige Helligkeitsschwelle','sourceIds'=>$ids]);
        if(($mode==='last_command'&&!in_array($command,$ids,true))||($mode!=='last_command'&&in_array($command,$ids,true)&&!($mode==='brightness'&&$shared)))
            return array_replace($unknown,['reason'=>'Schaltquelle und Statusmodus passen nicht','sourceIds'=>$ids]);
        $values=[];
        foreach($ids as $id) {
            $v=$read($id);
            if(!self::initialized($v)||empty($v['updated'])) return $unknown+['sourceIds'=>$ids];
            $value=$v['value']??null;
            if($mode==='brightness' ? (!is_int($value)&&!is_float($value)||$value<0||$value>100) : !is_bool($value))
                return array_replace($unknown,['reason'=>'Statusquellentyp passt nicht','sourceIds'=>$ids]);
            $values[]=$v;
        }
        $times=array_column($values,'updated');
        $base=['available'=>true,'mode'=>$mode,'sourceIds'=>$ids,'updated'=>min($times)];
        if($mode==='last_command') {
            $latest=max($times);$selected=[];
            foreach($values as $v) if((int)$v['updated']===$latest) $selected[]=$v['value'];
            if(count(array_unique($selected,SORT_REGULAR))!==1) return array_replace($unknown,['reason'=>'Widersprüchliche gleichzeitige Schaltwerte','sourceIds'=>$ids]);
            return array_replace($base,['value'=>$selected[0],'updated'=>$latest,'quality'=>'command_estimate','reason'=>'Letzter lokaler Schaltwert; keine Aktorbestätigung']);
        }
        if($mode==='brightness') return $base+['value'=>$values[0]['value']>$threshold,'brightness'=>$values[0]['value'],'threshold'=>$threshold,
            'quality'=>$shared?'value_estimate':'derived_feedback','reason'=>$shared?'Aus bestätigtem lokalem Dimmwert abgeleitet; keine unabhängige Aktormeldung':'Aus prozentualer Rückmeldevariable abgeleitet'];
        $on=count(array_filter(array_column($values,'value'),static fn($v)=>$v===true));
        return $base+['value'=>$on===count($ids),'quality'=>'derived_feedback','partial'=>$on>0&&$on<count($ids),
            'onCount'=>$on,'sourceCount'=>count($ids),'reason'=>'Alle Teilrückmeldungen müssen EIN sein'];
    }

    public static function initialized(array $value): bool
    {
        return ($value['available']??false) && (!array_key_exists('updated',$value)||(int)$value['updated']>0);
    }

    public static function setRule(array $catalog, array $path, array $rule, bool $replace=false): array
    {
        $node = &$catalog;
        foreach ($path as $part) {
            if (!isset($node[$part]) || !is_array($node[$part])) throw new RuntimeException('Katalogeintrag nicht mehr vorhanden.');
            $node = &$node[$part];
        }
        $node['lighting'] = $replace?$rule:array_replace((array)($node['lighting'] ?? []),$rule);
        return $catalog;
    }

    public static function encode(array $catalog): string
    {
        // Existing catalog representation; compare round-trip before any write.
        $source = "<?php\nreturn ".var_export($catalog,true).";\n";
        if (IAHVoiceRuleLiteralReader::read($source) !== $catalog) throw new RuntimeException('Katalog-Rundlauf fehlgeschlagen.');
        return $source;
    }

    /** Narrow allowlist for official Hue Zigbee connectivity strings, no arbitrary text gets into reports. */
    public static function hueConnectivityValue(mixed $value): ?bool
    {
        return match($value) {
            'connected'=>true,
            'disconnected','connectivity_issue','unidirectional_incoming'=>false,
            default=>null
        };
    }

    public static function isHueConnectivityVariable(int $id,array $meta): bool
    {
        if(($meta['VariableType']??-1)!==3||!IPS_VariableExists($id)) return false;
        $parent=IPS_GetParent($id);
        return IPS_InstanceExists($parent)&&strcasecmp((string)(IPS_GetInstance($parent)['ModuleInfo']['ModuleName']??''),'HUE Zigbee Connectivity')===0
            &&strcasecmp((string)(IPS_GetObject($id)['ObjectIdent']??''),'State')===0;
    }

    public static function value(int $id): array
    {
        if ($id <= 0 || !IPS_VariableExists($id)) return ['available'=>false];
        $meta = IPS_GetVariable($id);
        $value = GetValue($id);
        $extra=[];
        if(is_string($value)&&self::isHueConnectivityVariable($id,$meta)) {
            $normalized=self::hueConnectivityValue($value);
            if($normalized===null) return ['available'=>false,'reason'=>'unknown_hue_connectivity'];
            $extra=['connectivityState'=>$value];$value=$normalized;
        }
        if (!is_bool($value) && !is_int($value) && !is_float($value)) return ['available'=>false,'reason'=>'not_numeric'];
        return ['available'=>true,'value'=>$value,'updated'=>(int)($meta['VariableUpdated'] ?? 0),'changed'=>(int)($meta['VariableChanged'] ?? 0)]+$extra;
    }

    public static function json(array $data): string
    {
        return json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    }
}

