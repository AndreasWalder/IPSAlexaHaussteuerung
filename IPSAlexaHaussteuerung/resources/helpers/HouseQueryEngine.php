<?php
declare(strict_types=1);

/**
 * V3.4.5: Universelles, NUR LESENDES Werkzeug fuer KI-Abfragen.
 *
 * Die KI plant: Geraetefilter, gesuchte Eigenschaft, Vergleich, Gruppierung.
 * PHP liest ausschliesslich bereits freigegebene RoomsCatalog-Variablen und
 * berechnet darauf deterministische Ergebnisse. Kein PHP-Code der KI,
 * keine frei uebergebenen IPS-IDs, kein RequestAction, keine Domain-Sonderlogik.
 *
 * Wird bei der Modulerstellung in das IPS-Skript eingebettet.
 */

/** Kleine, dynamische Faehigkeitsliste als Faktenbasis fuer den KI-Planer. */
function iah_ai_schema(array $devices): array
{
    $types = [];
    $properties = [];
    $rooms = [];
    foreach ($devices as $dev) {
        $type = (string)($dev['type'] ?? '');
        if ($type !== '') $types[$type] = ($types[$type] ?? 0) + 1;
        $roomKey = (string)($dev['roomKey'] ?? '');
        if ($roomKey !== '') $rooms[$roomKey] = (string)($dev['room'] ?? $roomKey);
        foreach (array_keys((array)($dev['reads'] ?? [])) as $property) {
            // 'commandValue' bezeichnet ausdruecklich keine Rueckmeldung.
            if ($property === 'commandValue') continue;
            $properties[$property] = ($properties[$property] ?? 0) + 1;
        }
        if (empty($dev['typed']) && ($dev['group'] ?? '') === 'heizung' && ($dev['read'] ?? 0) > 0)
            $properties['temperature'] = ($properties['temperature'] ?? 0) + 1;
    }
    ksort($types);
    ksort($properties);
    return ['types'=>$types,'properties'=>$properties,'roomCount'=>count($rooms),
        'rooms'=>array_values($rooms)];
}

/** Rueckmelde-Rollen aus dem zentralen Katalog; abgeleitete Aktivitaet ist optional. */
function iah_ai_property_allowed(string $property): bool
{
    return in_array($property,['activity','state','closure'],true)
        || array_key_exists($property, RCCDeviceTypeRegistry::fields());
}

/** Aus sicherer Rueckmeldevariable aktiv/inaktiv erkennen; keine Steuerwerte. */
function iah_ai_binary_feedback(mixed $value, bool $numericStatus = false): ?string
{
    if (is_bool($value)) return $value ? 'an' : 'aus';
    if (is_string($value)) {
        $normalized = iah_rc_norm($value);
        if (in_array($normalized,['an','ein','eingeschaltet','on','true','aktiv'],true)) return 'an';
        if (in_array($normalized,['aus','ausgeschaltet','off','false','inaktiv'],true)) return 'aus';
    }
    // Zahlencodes nur bei sicher als Schaltstatus klassifizierter Rueckmeldung.
    // Positions- und Kommando-Werte duerfen niemals als Ein/Aus gelten.
    if ($numericStatus && is_numeric($value) && !is_bool($value)
        && in_array((float)$value,[0.0,1.0],true))
        return (float)$value===1.0 ? 'an' : 'aus';
    return null;
}

/**
 * V3.4.7: Ein numerischer IP-Symcon-Status kann einen anderen Wertebereich
 * als 0/1 haben. Nur eine tatsaechliche Variablenprofil-Zuordnung
 * "Ein"/"Aus" ist eine verifizierbare Quelle. Keine Annahme 2 = Ein!
 * VariableCustomProfile hat in IPS Vorrang vor VariableProfile.
 */
function iah_ai_profile_feedback(int $variableId, mixed $value): ?string
{
    return match(iah_ai_profile_label($variableId,$value)) {
        'an','ein','eingeschaltet','aktiv','on','true','licht an','licht ein' => 'an',
        'aus','ausgeschaltet','inaktiv','off','false','licht aus' => 'aus',
        default=>null
    };
}

function iah_ai_profile_label(int $variableId,mixed $value): ?string
{
    if ($variableId<=0 || !IPS_VariableExists($variableId)
        || !function_exists('IPS_GetVariableProfile')) return null;
    try {
        $variable=IPS_GetVariable($variableId);
        $profileName=(string)($variable['VariableCustomProfile']??'');
        if ($profileName==='') $profileName=(string)($variable['VariableProfile']??'');
        if ($profileName==='') return null;
        static $profiles=[];
        if (!array_key_exists($profileName,$profiles)) {
            try { $profiles[$profileName]=IPS_GetVariableProfile($profileName); }
            catch (Throwable $ignored) { $profiles[$profileName]=null; }
        }
        $profile=$profiles[$profileName];
        if (!is_array($profile)) return null;
        $labels=[];
        foreach ((array)($profile['Associations']??[]) as $association) {
            if (!is_array($association) || !array_key_exists('Value',$association)) continue;
            $code=$association['Value'];
            $equal=(get_debug_type($code)===get_debug_type($value) && $code===$value)
                || (is_numeric($code) && is_numeric($value)
                    && !is_bool($code) && !is_bool($value)
                    && (float)$code===(float)$value)
                || (is_bool($value) && is_numeric($code) && (float)$code===(float)$value);
            if (!$equal) continue;
            $labels[iah_rc_norm((string)($association['Name']??''))]=true;
        }
        if(count($labels)===1)return (string)array_key_first($labels);
    } catch(Throwable $ignored) {}
    return null;
}

/** Read a label from a numeric custom presentation, such as RoboHub status. */
function iah_ai_presentation_label(int $variableId,mixed $value): ?string
{
    if($variableId<=0||!is_numeric($value)||is_bool($value)
        ||!function_exists('IPS_GetVariablePresentation'))return null;
    try{
        $presentation=IPS_GetVariablePresentation($variableId);
        $intervals=$presentation['INTERVALS']??[];
        if(is_string($intervals))$intervals=json_decode($intervals,true);
        if(!is_array($intervals))return null;
        $number=(float)$value;
        foreach($intervals as $interval){
            if(!is_array($interval))continue;
            $min=$interval['IntervalMinValue']??null;
            $max=$interval['IntervalMaxValue']??null;
            if(!is_numeric($min)||!is_numeric($max)||(float)$min>$number||(float)$max<$number)continue;
            if(empty($interval['ConstantActive']))return null;
            $label=trim((string)($interval['ConstantValue']??''));
            return $label!==''?mb_substr(strip_tags($label),0,80):null;
        }
    }catch(Throwable $ignored){}
    return null;
}

/** Nur explizite Endlagen-/Status-Rueckmeldungen koennen offen/zu bestaetigen. */
function iah_ai_closure_label(string $label): ?string
{
    return match(iah_rc_norm($label)){
        'offen','geoeffnet','open','opened','fenster offen','fenster geoeffnet'=>'offen',
        'geschlossen','zu','closed','fenster geschlossen','fenster zu'=>'geschlossen',
        default=>null
    };
}

function iah_ai_closure_feedback(array $state): ?string
{
    if(!empty($state['closureConflict']))return null;
    $props=(array)($state['properties']??[]);
    $states=[];
    foreach (['open','endPositionStatus','status'] as $role) {
        $value=$props[$role]??null;
        $label=is_string($value)?iah_ai_closure_label($value)
            :($role==='open'&&is_bool($value)?($value?'offen':'geschlossen'):null);
        if($label!==null)$states[$label]=true;
    }
    return count($states)===1?(string)array_key_first($states):null;
}

/** Bei activity nur Geraete mit einer echten Status- oder Helligkeitsrueckmeldung. */
function iah_ai_activity_capable(array $dev): bool
{
    $roles=array_keys((array)($dev['reads']??[]));
    // Legacy-Schalter haben noch keine benannten Rollen.
    if ($roles===[]) return empty($dev['typed']) && (int)($dev['read']??0)>0
        && in_array((string)($dev['group']??''),['switches','dimmers','fans'],true);
    // Closure, appliance and robot state codes are not on/off feedback.
    if(in_array($dev['type']??'',['blind','door','window','robot','smoke','water_leak','alarm','lock','network'],true))return false;
    return array_intersect($roles,['power','brightness','motion'])!==[]
        || (in_array($dev['type']??'',['light','dimmer','switch','fan','irrigation','generic'],true)
            && in_array('status',$roles,true));
}

/** Istwert lesen, niemals einen Befehlswert als bestaetigten Zustand ausgeben. */
function iah_ai_feedback_id(array $dev,array $state,string $property): int
{
    $reads=(array)($dev['reads']??[]);
    $props=(array)($state['properties']??[]);
    if($property==='activity'){
        foreach(['power','status','motion','brightness'] as $role){
            if(!isset($reads[$role])||!array_key_exists($role,$props))continue;
            $single=$state;$single['properties']=[$role=>$props[$role]];
            if(iah_ai_property_value($single,'activity',$dev)!==null)return (int)$reads[$role];
        }
    }
    if(in_array($property,['closure','open'],true)){
        foreach(['open','status'] as $role)
            if(isset($reads[$role])&&is_string($props[$role]??null)&&iah_ai_closure_label($props[$role])!==null)
                return (int)$reads[$role];
        return isset($props['endPositionStatus'])?(int)($reads['position']??0):0;
    }
    if(isset($reads[$property]))return (int)$reads[$property];
    return empty($dev['typed'])?(int)($dev['read']??0):0;
}

function iah_ai_property_value(array $state, string $property, array $dev = []): mixed
{
    $props = (array)($state['properties'] ?? []);
    if ($property === 'state') return $state['state'] ?? null;
    if ($property === 'closure'
        || ($property==='open' && in_array($dev['type']??$state['type']??'',['window','door'],true)))
        return iah_ai_closure_feedback($state);
    if ($property === 'activity') {
        // Bei Schaltern und Leuchten kann ein expliziter Iststatus bool,
        // 0/1, oder ein Profiltext sein. Beleuchtungsstaerke 0..100
        // ist erst die zweite Wahl.
        $switchType=in_array((string)($dev['type']??($state['type']??'')),
            ['light','dimmer','switch','fan','switches','dimmers','fans'],true);
        foreach (['power','status','motion'] as $role) {
            if (!array_key_exists($role,$props)) continue;
            // iah_rc_state() uebersetzt ein explizites stateMapping bereits
            // in 'an'/'aus'. Danach hat das reale IPS-Profil Vorrang vor
            // Standard-Bool und 0/1 (manche Statuswerte sind invertiert).
            $binary=($switchType && in_array($role,['power','status'],true))
                ? iah_ai_profile_feedback((int)($dev['reads'][$role]??0),$props[$role])
                : null;
            if ($binary===null)
                $binary=iah_ai_binary_feedback($props[$role],
                    ($switchType && in_array($role,['power','status'],true)) || $role==='motion');
            if ($binary!==null) return $binary;
        }
        $brightness = $props['brightness'] ?? null;
        if (is_numeric($brightness) && !is_bool($brightness))
            return (float)$brightness > 0 ? 'an' : 'aus';
        // Bei Legacy-Schaltern ist der Lese-Status der einzige echte Istwert;
        // im Rohskript liegt er teilweise als 0/1 statt als Boolean vor.
        if (empty($state['properties']) && $switchType)
            return iah_ai_binary_feedback($state['state']??null,true);
        return null;
    }
    if (!array_key_exists($property,$props)) return null;
    return $props[$property];
}

/** Typisierte Werte aus IP-Symcon-Vorlagen oder expliziten Mapping-Labels. */
function iah_ai_condition_matches(mixed $actual, string $operator, mixed $expected): bool
{
    if ($operator === '') return true;
    $normalized = static function(mixed $value):mixed {
        if (is_bool($value)) return $value ? 'active' : 'inactive';
        if (is_string($value)) {
            $text = iah_rc_norm($value);
            return match ($text) {
                'ein','eingeschaltet','aktiv','true','on','an',
                'offen','geoeffnet','open' => 'active',
                'aus','ausgeschaltet','inaktiv','false','off',
                'geschlossen','zu','closed' => 'inactive',
                default => $text
            };
        }
        return $value;
    };
    if ($operator === 'active') return $normalized($actual)==='active'
        || (is_numeric($actual) && !is_bool($actual) && (float)$actual > 0);
    if ($operator === 'inactive') return $normalized($actual)==='inactive'
        || (is_numeric($actual) && !is_bool($actual) && (float)$actual <= 0);
    if (in_array($operator,['eq','neq'],true)) {
        $a=$normalized($actual);$b=$normalized($expected);
        $equal = $a === $b || (is_numeric($a) && is_numeric($b) && (float)$a === (float)$b);
        return $operator === 'eq' ? $equal : !$equal;
    }
    if (!in_array($operator,['gt','gte','lt','lte'],true)
        || !is_numeric($actual) || !is_numeric($expected)
        || is_bool($actual) || is_bool($expected)) return false;
    $a=(float)$actual;$b=(float)$expected;
    return match($operator) {
        'gt'=>$a>$b, 'gte'=>$a>=$b, 'lt'=>$a<$b, 'lte'=>$a<=$b,
        default=>false
    };
}

/** Vergleiche die gewuenschten Raeume anhand der Room-IDs/-Aliase. */
function iah_ai_selected_room(array $dev, array $requested): bool
{
    if ($requested === []) return true;
    foreach($requested as $needle) {
        $candidate=iah_rc_norm((string)$needle);
        if ($candidate === '') continue;
        foreach(array_merge([(string)($dev['roomKey']??''),(string)($dev['room']??'')],
            (array)($dev['roomAliases']??[])) as $name) {
            if (iah_rc_norm((string)$name)===$candidate) return true;
        }
    }
    return false;
}

/**
 * Property-basiert lesen, filtern, gruppieren, zaehlen, mitteln, summieren,
 * Maximum/Minimum und Ranglisten bilden – fuer ALLE Geraetetypen.
 *
 * @param array $args ausschliesslich deklarative Filter/Operationen
 */
function iah_ai_query_house(array $devices, array $args, string $spoken = ''): array
{
    $property=(string)($args['property'] ?? '');
    $operation=(string)($args['operation'] ?? 'list');
    $groupBy=(string)($args['group_by'] ?? 'device');
    $condition=(string)($args['condition'] ?? '');
    $expected=$args['value'] ?? null;
    $validOps=['list','count','min','max','avg','sum'];
    if (!iah_ai_property_allowed($property))
        return ['ok'=>false,'error'=>'unknown_property','requested'=>$property,
            'availableProperties'=>array_keys(iah_ai_schema($devices)['properties'])];
    if (!in_array($operation,$validOps,true) || !in_array($groupBy,['room','device','none'],true))
        return ['ok'=>false,'error'=>'unsupported_operation','operations'=>$validOps,
            'groupBy'=>['room','device','none']];
    if (!in_array($condition,['','eq','neq','gt','gte','lt','lte','active','inactive'],true))
        return ['ok'=>false,'error'=>'unsupported_condition'];
    $type=(string)($args['type']??'');
    $knownTypes=iah_rc_type_roles();
    if ($type!=='' && !isset($knownTypes[$type]) && !in_array($type,['switches','fans','dimmers'],true))
        return ['ok'=>false,'error'=>'unknown_device_type','requested'=>$type,
            'hint'=>'Bei einer Eigenschaft property statt type verwenden.',
            'availableTypes'=>array_keys(iah_ai_schema($devices)['types'])];
    $filters=[];
    foreach (['room','floor','domain','group','type','name','deviceKey'] as $field)
        if (!empty($args[$field]) && is_scalar($args[$field]))
            $filters[$field]=(string)$args[$field];
    $rooms=array_values(array_filter((array)($args['rooms']??[]), 'is_scalar'));
    $limit=max(1,min(50,(int)($args['limit']??15)));
    $indoorOnly=($args['indoor_only']??false)===true;
    $found=iah_rc_find($devices,$filters);
    $matchedDevices=0;$validDevices=0;$measurements=0;$perGroup=[];$dedup=[];$duplicates=0;
    $closureQuery=$property==='closure'||$property==='open';
    $closure=['devices'=>0,'open'=>0,'closed'=>0,'unknown'=>0,'unknownDevices'=>[]];
    // Diagnose nur Aggregatzahlen, keine geraetebezogenen Rohdaten/IDs.
    // Die KI darf den Unterschied zwischen "alle aus" und
    // "kein verwertbarer Status" nicht mehr verwechseln.
    $coverage=['devices'=>0,'readable'=>0,'on'=>0,'off'=>0,
        'unknown'=>0,'unknownRoles'=>[],'unknownTypes'=>[],
        'unrecognizedNumericStatus'=>[]];
    $includeLastChange=iah_rc_wants_last_change($spoken);
    foreach ($found as $dev) {
        if ($property==='activity' && !iah_ai_activity_capable($dev)) continue;
        if (!iah_ai_selected_room($dev,$rooms)) continue;
        // Nicht von Innenraeumen auf explizite Wetterstationen schliessen.
        if ($indoorOnly && (($dev['type']??'')==='weather'
            || preg_match('/\\b(aussen|aussenbereich|garten|terrasse|balkon|outdoor|draussen)\\b/u',
                iah_rc_norm((string)($dev['room']??'').' '.($dev['roomKey']??''))))) continue;
        $state=iah_rc_state($dev,$includeLastChange);
        $value=iah_ai_property_value($state,$property,$dev);
        $sourceId=iah_ai_feedback_id($dev,$state,$property);
        $dedupGroup=$groupBy==='room'?(string)$dev['roomKey']:'_all';
        if($value!==null && $sourceId>0){
            $signature=$sourceId.':'.json_encode($value);
            if(isset($dedup[$dedupGroup][$signature])){$duplicates++;continue;}
            $dedup[$dedupGroup][$signature]=true;
        }
        $matchedDevices++;
        if($closureQuery){
            $closure['devices']++;
            if($value==='offen')$closure['open']++;
            elseif($value==='geschlossen')$closure['closed']++;
            else{
                $closure['unknown']++;
                if(count($closure['unknownDevices'])<50)
                    $closure['unknownDevices'][]=['deviceKey'=>$dev['id'],'name'=>$dev['name'],'room'=>$dev['room'],
                        'feedbackRoles'=>array_keys($dev['reads']??[]),
                        'reason'=>$state['closureConflict']??(empty($state['properties'])?'missing_feedback':'unrecognized_or_conflicting_feedback')];
            }
        }
        if ($property==='activity') {
            $coverage['devices']++;
            if ($value!==null) {
                $coverage['readable']++;
                if ($value==='an') $coverage['on']++;
                elseif ($value==='aus') $coverage['off']++;
            } else {
                $coverage['unknown']++;
                $roles=array_keys((array)($dev['reads']??[]));
                $roleKey=$roles===[]?'no_feedback_role':implode('+',$roles);
                $coverage['unknownRoles'][$roleKey]=($coverage['unknownRoles'][$roleKey]??0)+1;
                foreach (['status','power'] as $role) {
                    if (!array_key_exists($role,(array)($state['properties']??[]))) continue;
                    $raw=$state['properties'][$role];
                    $kind=get_debug_type($raw);
                    $coverage['unknownTypes'][$role.':'.$kind]
                        =($coverage['unknownTypes'][$role.':'.$kind]??0)+1;
                    if ((is_int($raw)||is_float($raw)) && is_finite((float)$raw)
                        && abs((float)$raw)<(10 * 1000) && count($coverage['unrecognizedNumericStatus'])<8) {
                        $code=(string)$raw;
                        $coverage['unrecognizedNumericStatus'][$code]
                            =($coverage['unrecognizedNumericStatus'][$code]??0)+1;
                    }
                }
            }
        }
        if ($value===null) continue; // fehlend ≠ aus / 0
        $validDevices++;
        if (!iah_ai_condition_matches($value,$condition,$expected)) continue;
        $groupKey=$groupBy==='room' ? (string)$dev['roomKey']
            : ($groupBy==='device' ? (string)$dev['id'] : '_all');
        $label=$groupBy==='room' ? (string)$dev['room'] :
            ($groupBy==='device' ? (string)$dev['name'] : 'Gesamt');
        // Duplicate feedback already excluded before the coverage counters.
        if (!isset($perGroup[$groupKey])) $perGroup[$groupKey]=[
            'key'=>$groupKey,'name'=>$label,'count'=>0,'values'=>[],
            'devices'=>[]];
        $perGroup[$groupKey]['count']++;
        $perGroup[$groupKey]['values'][]=$value;
        $entry=['deviceKey'=>$dev['id'],'name'=>$dev['name'],'room'=>$dev['room'],
            'value'=>$value];
        if ($includeLastChange && isset($state['lastChangedAt'])) {
            $entry['lastChangedAt']=$state['lastChangedAt'];
            $entry['lastChangedProperty']=$state['lastChangedProperty']??'';
        }
        $perGroup[$groupKey]['devices'][]=$entry;
        $measurements++;
    }
    $rows=[];
    foreach($perGroup as $group) {
        $row=['key'=>$group['key'],'name'=>$group['name'],'count'=>$group['count']];
        if ($operation==='list' || $operation==='count') {
            if ($groupBy==='device') $row['value']=$group['values'][0]??null;
            if ($operation==='list') {
                $row['devices']=array_slice($group['devices'],0,4);
                if (count($group['devices'])>4) $row['moreDevices']=count($group['devices'])-4;
            }
        } else {
            $numeric=array_values(array_filter($group['values'],
                static fn($v):bool=>is_numeric($v)&&!is_bool($v)&&is_finite((float)$v)));
            if (count($numeric)!==count($group['values'])) continue;
            $nums=array_map('floatval',$numeric);
            // Fuer einen Raumvergleich den Mittelwert aller unabhaengigen
            // Sensoren des Raumes bewerten, nicht die Extremwerte einzelner
            // Sensoren. Fuer Geräte/gesamt dagegen normale min/max-Semantik.
            $row['value']=($groupBy==='room' && in_array($operation,['min','max'],true))
                ? array_sum($nums)/count($nums)
                : match($operation) {
                    'min'=>min($nums), 'max'=>max($nums),
                    'sum'=>array_sum($nums), 'avg'=>array_sum($nums)/count($nums),
                    default=>null
                };
            $row['value']=round((float)$row['value'],3);
        }
        $rows[]=$row;
    }
    if (in_array($operation,['min','max','avg','sum'],true)) {
        usort($rows,static function(array $a,array $b) use($operation):int {
            $cmp=(float)($a['value']??0) <=>(float)($b['value']??0);
            if ($operation==='max') $cmp=-$cmp;
            return $cmp!==0 ? $cmp : strcmp((string)$a['key'],(string)$b['key']);
        });
    } elseif ($operation==='count') {
        usort($rows,static fn(array $a,array $b):int=>$b['count']<=>$a['count']);
    }
    $totalCount=array_sum(array_column($rows,'count'));
    if ($groupBy==='none') {
        // Alle Messungen gruppiert und als Gesamtmetrik; bei max/min/... ist
        // operation das Aggregat ueber ALLE Sensoren statt einzelner Raeume.
        $primary=$rows[0]??null;
    } else $primary=$rows[0]??null;
    $visible=iah_rc_bounded_rows(array_slice($rows,0,$limit));
    $truncated=count($rows)>count($visible);
    $filtersUsed=$filters;
    if ($rooms!==[]) $filtersUsed['rooms']=$rooms;
    if ($indoorOnly) $filtersUsed['indoor_only']=true;
    if ($condition!=='') {
        $filtersUsed['condition']=$condition;
        if ($expected!==null) $filtersUsed['value']=$expected;
    }
    $result=['ok'=>true,'operation'=>$operation,'property'=>$property,
        'groupBy'=>$groupBy,'filtersUsed'=>$filtersUsed,
        'matchedDevices'=>$matchedDevices,'withProperty'=>$validDevices,'duplicateFeedbackSkipped'=>$duplicates,
        'matchedReadings'=>$measurements,'groups'=>count($rows),
        'totalCount'=>$totalCount,'truncated'=>$truncated,
        'roomSensorAggregation'=>$groupBy==='room' ? 'mean_of_distinct_measurements' : 'none',
        'rows'=>$visible];
    if ($primary!==null && in_array($operation,['max','min','avg','sum'],true)) {
        $result['best']=$primary;
        // Bei gleicher Anzeige-Rundung alle gleichrangigen Gewinner nennen.
        $same=array_values(array_filter($rows,static fn(array $row):bool=>
            round((float)$row['value'],1)===round((float)$primary['value'],1)));
        $result['ties']=array_slice($same,0,10);
    }
    if ($property==='activity') {
        $result['statusCoverage']=$coverage;
        if ($coverage['unknown']>0 && $coverage['readable']===0)
            $result['warning']='Keine eindeutig lesbare Ein/Aus-Rueckmeldung: '.
                $coverage['unknown'].' Geraete ohne interpretierbaren Status. '.
                'Bei Zahlencodes Status-Variablenprofil oder ai.stateMapping on/off pruefen.';
    }
    if($closureQuery)$result['closureCoverage']=$closure;
    if ($validDevices===0 && !isset($result['warning']))
        $result['warning']='Keine gueltigen Istwerte fuer diese Eigenschaft gefunden. Nicht als Null interpretieren.';
    elseif ($groupBy!=='none' && $truncated) $result['warning']='Ergebnisliste gekuerzt; Aggregat wurde aus allen Treffern berechnet.';
    return $result;
}

/**
 * Nur fuer den Fall, dass nach erfolgreicher Datenabfrage kein
 * KI-Antwortaufruf mehr innerhalb der Alexa-Frist moeglich ist.
 * Keine freie Interpretation und niemals ein Schaltbefehl.
 */
function iah_ai_safe_voice_answer(array $result, int $maxWords = 20): ?string
{
    if (empty($result['ok'])) return null;
    $found=(int)($result['matchedReadings']??0);
    $withProperty=(int)($result['withProperty']??0);
    $property=(string)($result['property']??'');
    $labels=RCCDeviceTypeRegistry::propertyCaptions();
    $label=(string)($labels[$property]??($property==='activity'?'Schaltstatus':
        ($property==='closure'?'Offen-/Geschlossenstatus':'Istwert')));
    $operation=(string)($result['operation']??'list');
    $filters=(array)($result['filtersUsed']??[]);
    $coverage=(array)($result['closureCoverage']??$result['statusCoverage']??[]);
    if ($operation==='count' && ($result['groupBy']??'device')==='device'
        && in_array($property,['closure','open','activity'],true) && $coverage!==[]) {
        $unknown=(int)($coverage['unknown']??0);
        $total=(int)($coverage['devices']??$result['matchedDevices']??0);
        $state=(string)($filters['value']??'');
        if($property==='activity')$state=match($filters['condition']??''){
            'active'=>'eingeschaltet','inactive'=>'ausgeschaltet',default=>match($state){'an'=>'eingeschaltet','aus'=>'ausgeschaltet',default=>''}};
        $noun=match($filters['type']??''){
            'blind'=>'Jalousien','window'=>'Fenster','door'=>'Türen','light','dimmer'=>'Lichter',
            'switch'=>'Schalter','fan'=>'Lüfter',default=>'Geräte'};
        if(($filters['domain']??'')==='licht'&&$noun==='Geräte')$noun='Lichter';
        if($total===0)return 'Ich finde dazu keine freigegebenen Geräte.';
        if($withProperty===0)return 'Für die '.$total.' passenden '.$noun.' fehlt eine lesbare Statusrückmeldung.';
        if(in_array($state,['offen','geschlossen','eingeschaltet','ausgeschaltet'],true)
            && in_array($filters['condition']??'',['eq','active','inactive'],true)){
            $answer=$found.' von '.$total.' '.$noun.' sind '.$state.'.';
            if($unknown>0)$answer.=' Bei '.$unknown.' ist der Zustand unbekannt.';
            return $answer;
        }
    }
    if ($found===0) {
        return $withProperty===0
            ? 'Ich finde dazu im RoomsCatalog derzeit keine lesbaren Istwerte.'
            : 'Ich finde mit diesen Bedingungen keinen passenden bestätigten Istzustand.';
    }
    $value=(float)($result['best']['value']??0.0);
    $valueText=rtrim(rtrim(number_format($value,2,',',''),'0'),',');
    $unit=match($property) {
        'temperature','targetTemperature'=>' Grad Celsius',
        'humidity','brightness','position','batteryLevel'=>' Prozent',
        'illuminance'=>' Lux','powerWatts','feedIn','selfConsumption','chargePower','dischargePower'=>' Watt',
        'energy'=>' Kilowattstunden','soilMoisture'=>' Prozent','windSpeed'=>' Meter pro Sekunde',default=>''
    };
    if (in_array($operation,['max','min','avg','sum'],true) && isset($result['best']['value'])) {
        $prefix=match($operation) {
            'max'=>'Der höchste ', 'min'=>'Der niedrigste ',
            'avg'=>'Der durchschnittliche ', 'sum'=>'Der Gesamtwert für ',
            default=>'Der '
        };
        $groupName=trim((string)($result['best']['name']??''));
        return $prefix.$label.($groupName!==''&&$groupName!=='Gesamt'?' bei '.$groupName:'')
            .' beträgt '.$valueText.$unit.'.';
    }
    if ($operation==='count')
        return 'Ich habe '.$found.' passende bestätigte Rückmeldungen gefunden.';
    // A numeric reading is the answer, not the number of matching devices.
    if($operation==='list'&&$found===1){
        $row=$result['rows'][0]??[];
        $value=$row['value']??$row['devices'][0]['value']??null;
        $name=(string)($row['devices'][0]['name']??$row['name']??'');
        if(is_numeric($value)&&!is_bool($value)&&$unit!==''){
            $number=rtrim(rtrim(number_format((float)$value,2,',',''),'0'),',');
            return $label.($name!==''?' bei '.$name:'').': '.$number.$unit.'.';
        }
    }
    // Keine Namen aus gekuerzten Geraetezeilen frei erfinden.
    $names=[];
    foreach((array)($result['rows']??[]) as $row){
        $name=trim((string)($row['name']??''));
        if($name!=='')$names[$name]=true;
        if(count($names)>=3)break;
    }
    $count=(int)($result['totalCount']??$found);
    return $count.' passende Istwerte gefunden'
        .($names!==[]?': '.implode(', ',array_keys($names)):'.');
}

/**
 * V3.4.8: Kopierbare, stueckweise Diagnose der bei einem KI-Lesewerkzeug
 * tatsaechlich beruecksichtigten Geraete und Variablen. Rein lokal:
 * diese Daten gelangen NICHT in die OpenAI-Tool-Antwort. Nur konfigurierte
 * KI-Rueckmelderollen, keine Token-/Passwortvariablen, kein freies IPS-Scanning.
 */
function iah_ai_diagnostic_scalar(mixed $value): mixed
{
    if (is_bool($value) || is_int($value) || is_float($value) || $value===null) return $value;
    if (!is_string($value)) return '[nicht skalar]';
    // Freitext/URLs/JSON/Token in Diagnosemeldungen niemals ausgeben.
    if (mb_strlen($value,'UTF-8')>72 || preg_match('~[/:\\\\@{}]|https?~iu',$value))
        return '[Text ausgeblendet]';
    return $value;
}

/**
 * Die Berichte sind in max. sieben Geraete pro Meldung geteilt, so dass
 * IP-Symcon-Meldungen und die bestehenden letzten 500 Logs kopierbar sind.
 */
function iah_ai_log_device_diagnostics(
    array $devices, string $tool, array $args, array $result,int $detailLimit=180
): void {
    if (!function_exists('IPS_LogMessage')) return;
    $filters=[];
    foreach(['room','floor','domain','group','type','name','deviceKey'] as $field)
        if (isset($args[$field]) && is_scalar($args[$field]) && (string)$args[$field]!=='')
            $filters[$field]=(string)$args[$field];
    $found=iah_rc_find($devices,$filters);
    $selected=[];
    $rooms=array_values(array_filter((array)($args['rooms']??[]),'is_scalar'));
    $indoorOnly=($args['indoor_only']??false)===true;
    $property=(string)($args['property']??'state');
    $condition=(string)($args['condition']??'');
    foreach ($found as $dev) {
        if ($property==='activity' && !iah_ai_activity_capable($dev)) continue;
        if (!iah_ai_selected_room($dev,$rooms)) continue;
        if ($indoorOnly && (($dev['type']??'')==='weather'
            || preg_match('/\\b(aussen|aussenbereich|garten|terrasse|balkon|outdoor|draussen)\\b/u',
                iah_rc_norm((string)($dev['room']??'').' '.($dev['roomKey']??''))))) continue;
        $selected[]=$dev;
    }
    $candidateTotal=count($selected);
    if($candidateTotal>$detailLimit){
        $unknown=[];$known=[];
        foreach($selected as $dev){
            try{$value=iah_ai_property_value(iah_rc_state($dev),$property,$dev);}
            catch(Throwable $e){$value=null;}
            if($value===null)$unknown[]=$dev;else $known[]=$dev;
        }
        $selected=array_slice(array_merge($unknown,$known),0,$detailLimit);
    }
    $total=count($selected);$parts=max(1,$total);
    $queryInfo=[
        'tool'=>$tool,'property'=>$property,'operation'=>$args['operation']??'list',
        'condition'=>$condition,'expected'=>iah_ai_diagnostic_scalar($args['value']??null),
        'filters'=>$filters,'candidateCount'=>count($found),'selectedCount'=>$total,
        'matchedReadings'=>(int)($result['matchedReadings']??-1),
        'withProperty'=>(int)($result['withProperty']??-1),
        'truncatedDiagnostic'=>$candidateTotal>$total,'eligibleCount'=>$candidateTotal,
        'duplicateFeedbackSkipped'=>(int)($result['duplicateFeedbackSkipped']??0)
    ];
    iah_rc_log('diagnostics.query',$queryInfo);
    foreach(array_chunk($selected,1) as $chunkIndex=>$chunk) {
        $entries=[];
        foreach($chunk as $dev) {
            $feedback=[];
            $roles=(array)($dev['reads']??[]);
            if ($roles===[] && (int)($dev['read']??0)>0)
                $roles=['legacyState'=>(int)$dev['read']];
            foreach($roles as $role=>$id) {
                $id=(int)$id;
                $item=['role'=>(string)$role,'id'=>$id];
                if ($id<=0 || !IPS_VariableExists($id)) {
                    $item['problem']='Variable nicht vorhanden';
                    $feedback[]=$item;
                    continue;
                }
                try {
                    $var=IPS_GetVariable($id);
                    $raw=GetValue($id);
                    $item['raw']=iah_ai_diagnostic_scalar($raw);
                    $item['variableType']=(int)($var['VariableType']??-1);
                    $item['profile']=(string)(($var['VariableCustomProfile']??'')
                        ?:($var['VariableProfile']??''));
                    if (function_exists('GetValueFormatted')) {
                        try { $item['display']=iah_ai_diagnostic_scalar(GetValueFormatted($id)); }
                        catch(Throwable $ignored) {}
                    }
                    if ($item['profile']!=='' && function_exists('IPS_GetVariableProfile')) {
                        try {
                            $profile=IPS_GetVariableProfile($item['profile']);
                            foreach((array)($profile['Associations']??[]) as $association) {
                                $code=$association['Value']??null;
                                if ($code!==null && (
                                    ($code===$raw) || (is_numeric($code)&&is_numeric($raw)
                                      && !is_bool($code)&&!is_bool($raw)
                                      && (float)$code===(float)$raw))) {
                                    $item['profileMeaning']=iah_ai_diagnostic_scalar(
                                        (string)($association['Name']??''));
                                    break;
                                }
                            }
                        } catch(Throwable $ignored) {}
                    }
                    if (function_exists('IPS_GetObject')) {
                        try {
                            $obj=IPS_GetObject($id);
                            $item['objectName']=iah_ai_diagnostic_scalar(
                                (string)($obj['ObjectName']??''));
                            $item['parentId']=(int)($obj['ParentID']??$obj['ObjectParentID']??0);
                        } catch(Throwable $ignored) {}
                    }
                    if (isset($var['VariableChanged']))
                        $item['changedAt']=(int)$var['VariableChanged'];
                    if (isset($var['VariableUpdated']))
                        $item['updatedAt']=(int)$var['VariableUpdated'];
                } catch(Throwable $error) {
                    $item['problem']='Variable konnte nicht gelesen werden';
                }
                $feedback[]=$item;
            }
            try {
                $state=iah_rc_state($dev);
                $value=iah_ai_property_value($state,$property,$dev);
                $meaning=$value===null?'unknown':
                    ($property==='activity'?($value==='an'?'on':($value==='aus'?'off':'unknown')):'available');
                $matches=$value!==null && iah_ai_condition_matches(
                    $value,$condition,$args['value']??null);
            } catch(Throwable $e) {
                $value=null;$meaning='read_error';$matches=false;
            }
            $entries[]=[
                'room'=>(string)($dev['room']??''),
                'device'=>(string)($dev['name']??''),
                'key'=>(string)($dev['id']??''),
                'type'=>(string)($dev['type']??''),
                'domain'=>(string)($dev['domain']??''),
                'group'=>(string)($dev['group']??''),
                'isTyped'=>(bool)($dev['typed']??false),
                'mapping'=>(array)($dev['stateMapping']??[]),
                'interpreted'=>iah_ai_diagnostic_scalar($value),
                'meaning'=>$meaning,
                'matchesCondition'=>$matches,
                'variables'=>$feedback
            ];
        }
        // One variable per line avoids IP-Symcon's log-length truncation.
        foreach($entries as &$entry){
            $variables=$entry['variables'];unset($entry['variables']);
            $entry['variableCount']=count($variables);
            $unique=[];
            foreach($variables as $variable){
                $key=(string)$variable['id'];
                if(isset($unique[$key])){$unique[$key]['roles'][]=$variable['role'];continue;}
                $variable['roles']=[$variable['role']];$unique[$key]=$variable;
            }
            $variables=array_values($unique);
            foreach($variables as $index=>$variable)iah_rc_log('diagnostics.variable',[
                'key'=>$entry['key'],'part'=>$index+1,'parts'=>count($variables),'variable'=>$variable]);
        }
        unset($entry);
        iah_rc_log('diagnostics.devices',[
            'part'=>$chunkIndex+1,'parts'=>$parts,'count'=>count($entries),'devices'=>$entries
        ]);
    }
}
