<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/VoiceRuleLiteralReader.php';

/** Read current PROD or explicitly selected EDIT, never execute a catalog script. */
final class IAHLightingCatalog
{
    public static function resolve(int $id): int
    {
        if ($id > 0) return IPS_ScriptExists($id) ? $id : 0;
        $ids = [];
        foreach (IPS_GetInstanceListByModuleID('{0AD6D448-0E89-4F15-AC66-2B6698E5AA60}') as $instance) {
            $candidate = (int)IPS_GetProperty($instance, 'RoomsCatalogScriptID');
            if ($candidate > 0 && IPS_ScriptExists($candidate)) $ids[$candidate] = $candidate;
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
                            'color'=>$pick($v['color'] ?? 0,$rule['colorFeedbackId'] ?? 0),
                            'online'=>$pick($v['online'] ?? 0,$rule['onlineFeedbackId'] ?? 0)
                        ];
                        if ($motion && !$light) $ids = ['motion'=>$ids['motion']];
                        elseif ($lux && !$light) $ids = ['lux'=>$ids['lux']];
                        else $ids = array_intersect_key($ids, array_flip(['status','command','brightness','color','online']));
                        $ref = hash('sha256', json_encode($path));
                        $result[$ref] = ['ref'=>$ref,'entity'=>(string)(($device['entityId'] ?? '') ?: $ref),'path'=>$path,
                            'room'=>(string)$room,'roomLabel'=>(string)($r['display']??$room),'title'=>(string)($device['title'] ?? $device['name'] ?? $key),
                            'kind'=>$light?'light':($motion?'motion':'lux'),'group'=>$group,'ids'=>$ids,'rule'=>$rule,
                            'stateMapping'=>(array)($ai['stateMapping']??[]),
                            'effective'=>array_replace((array)($catalog['global']['lighting'] ?? []),(array)($r['lighting'] ?? []),$rule)];
                    }
                }
            }
        }
        return $result;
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

    public static function value(int $id): array
    {
        if ($id <= 0 || !IPS_VariableExists($id)) return ['available'=>false];
        $meta = IPS_GetVariable($id);
        $value = GetValue($id);
        if (!is_bool($value) && !is_int($value) && !is_float($value)) return ['available'=>false,'reason'=>'not_numeric'];
        return ['available'=>true,'value'=>$value,'updated'=>(int)($meta['VariableUpdated'] ?? 0),'changed'=>(int)($meta['VariableChanged'] ?? 0)];
    }

    public static function json(array $data): string
    {
        return json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    }
}
