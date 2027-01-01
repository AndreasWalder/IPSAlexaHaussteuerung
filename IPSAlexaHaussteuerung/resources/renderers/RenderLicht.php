<?php
/**
 * ============================================================
 * LICHT RENDERER — RoomsCatalog-only (Aktionen + Visual-Logik)
 * ============================================================
 * - Eindeutige Zielauflösung pro Raum (nur wenn genau 1 Ziel)
 * - Aktionen (Switch/Dim) -> kurzer Delay -> Re-Read -> Render
 * - Visual-Regeln:
 *     • Schalten: nur gewählte Zeile setzen
 *     • Dimmen:   nur gewählten Dimmer setzen; zugehöriger Switch EIN, wenn Wert > 1 %
 *     • Danach sanfte Gesamtsynchronisierung (ohne Dimmer auf 100 % zu ziehen)
 *
 * Änderungsverlauf
 * 2025-10-29: Aktionen reaktiviert + Re-Read vor Render
 * 2025-10-29: Dimmen setzt Switch nicht mehr auf 100 %
 * 2025-10-29: Zielgerichtetes Visual-Update
 * 2025-10-29: **Fix Referenz-Bug** in Apply-Funktionen (kein „erster Eintrag flippt“ mehr)
 * 2025-10-29: **Override-Fix** in der Sync-Schleife (priorisiert lastSw/lastDim gegenüber Re-Read)
 * 2025-10-29: **Map-basierte Visual-Updates** (kein Scan/Fallback auf ersten Eintrag mehr)
 * 2025-10-29: **Action-Guards** wie Jalousie (ActionsEnabled + fehlende Variable → harte Abbrüche)
 * 2025-10-29: **Scenes-Guards** ergänzt (args2/device = szene.* oder Titel)
 */

const RENDER_DELAY_MS = 50;

$in = json_decode($_IPS['payload'] ?? '{}', true) ?: [];

/* =========================
   CFG / ACTION FLAGS
   ========================= */
$CFG = is_array($in['CFG'] ?? null) ? $in['CFG'] : [];
// IAH_RENDERER_ACTION_DIAGNOSTICS_INSERT
if (!function_exists('iah_renderer_action_dispatch')) {
    require_once __DIR__ . '/../helpers/RendererActionDiagnostics.php';
}
$iahDispatch = iah_renderer_action_dispatch((int)($CFG['diagnosticsInstanceId'] ?? 0), 'Licht');

$VAR = [];
if (is_array($CFG['actions_vars'] ?? null)) {
    $VAR = $CFG['actions_vars'];
} elseif (is_array($CFG['var']['ActionsEnabled'] ?? null)) {
    $VAR = $CFG['var']['ActionsEnabled'];
}

$readBool = static function($varId, bool $default=false): bool {
    if (!is_int($varId) || $varId <= 0) return $default;
    return (bool)@GetValue($varId);
};

$ACTIONS_ENABLED = [
    'licht' => [
        'switches' => $readBool((int)($VAR['licht_switches'] ?? 0), false),
        'dimmers'  => $readBool((int)($VAR['licht_dimmers']  ?? 0), false),
    ],
];

$CAN_SWITCH = (bool)($ACTIONS_ENABLED['licht']['switches'] ?? false);
$CAN_DIM    = (bool)($ACTIONS_ENABLED['licht']['dimmers']  ?? false);

/* =========================
   Logging
   ========================= */
$LOG_BASIC   = isset($in['logBasic'])   ? (bool)$in['logBasic']   : (isset($CFG['flags']['log_basic'])   ? (bool)$CFG['flags']['log_basic']   : true);
$LOG_VERBOSE = isset($in['logVerbose']) ? (bool)$in['logVerbose'] : (isset($CFG['flags']['log_verbose']) ? (bool)$CFG['flags']['log_verbose'] : true);
$LOG_TAG     = 'Alexa';
$logB = static function(string $msg) use ($LOG_BASIC, $LOG_TAG) { if ($LOG_BASIC)  IPS_LogMessage($LOG_TAG, $msg); };
$logV = static function(string $msg) use ($LOG_VERBOSE, $LOG_TAG){ if ($LOG_VERBOSE) IPS_LogMessage($LOG_TAG, $msg); };
$J   = JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES;

/* =========================
   Inputs
   ========================= */
$aplSupported = !empty($in['aplSupported']);
$action       = (string)($in['action'] ?? '');
$device       = (string)($in['device'] ?? '');
$roomSpoken   = (string)($in['room']   ?? '');
$object       = (string)($in['object'] ?? '');
$alles        = (string)($in['alles']  ?? '');
$number       = $in['number'] ?? null;
$args2        = $in['args2'] ?? null;
$args1        = $in['args1'] ?? null;

$powerStr = is_string($in['power'] ?? null) ? trim((string)$in['power']) : '';
if ($powerStr !== 'on' && $powerStr !== 'off') $powerStr = '';

$arg1Num = null;
if (is_string($args1) && is_numeric($args1))       $arg1Num = (float)$args1;
elseif (is_numeric($args1))                         $arg1Num = (float)$args1;
if ($number === null && $arg1Num !== null) { $number = $arg1Num; $powerStr = ''; }

$RID    = strtoupper(substr(hash('crc32b', microtime(true) . mt_rand()), 0, 8));
$JFLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
$logV("[$RID] LichtRenderer ENTER");
$logV("[$RID] INPUT ".json_encode([
    'aplSupported'=>(bool)$aplSupported,'action'=>$action,'device'=>$device,'room'=>$roomSpoken,
    'object'=>$object,'alles'=>$alles,'number'=>$number,'args1'=>$args1,'args2'=>$args2,'power'=>$powerStr
], $JFLAGS));

/* =========================
   Catalog & icons
   ========================= */
$CATALOG = is_array($in['roomsCatalog'] ?? null) ? $in['roomsCatalog'] : [];
if (empty($CATALOG)) {
    echo json_encode(['speech'=>'Konfiguration fehlt.','reprompt'=>'','apl'=>null,'endSession'=>false], $JFLAGS);
    return;
}

$V = is_array($CFG['var'] ?? null) ? $CFG['var'] : [];
$readVarValue = static function($entry) {
    if (is_int($entry) && $entry > 0) {
        $s = @GetValueString($entry);
        if (is_string($s) && $s !== '') return trim($s);
        $m = @GetValue($entry);
        return is_scalar($m) ? trim((string)$m) : '';
    }
    if (is_string($entry)) return trim($entry);
    return '';
};
$baseUrl = trim((string)($CFG['baseUrl'] ?? ''));
$token   = trim((string)($CFG['token']   ?? ''));
if ($baseUrl === '' && isset($V['BaseUrl'])) { $baseUrl = $readVarValue($V['BaseUrl']); }
if ($token   === '' && isset($V['Token']))   { $token   = $readVarValue($V['Token']);   }
$iconUrl = static function(string $file, string $baseUrl, string $token): string {
    $path = IPS_GetKernelDir().'user'.DIRECTORY_SEPARATOR.'icons'.DIRECTORY_SEPARATOR.$file;
    $v = @filemtime($path) ?: 1;
    return rtrim($baseUrl,'/').'/hook/icons?f='.rawurlencode($file).'&token='.rawurlencode($token).'&v='.$v;
};
$resolveIcon = static function (?string $raw) use ($baseUrl,$token,$iconUrl): ?string {
    $raw = trim((string)$raw);
    if ($raw === '') return null;
    if (preg_match('#^https?://#i', $raw)) return $raw;
    if ($baseUrl !== '' && $token !== '') return $iconUrl($raw, $baseUrl, $token);
    return null;
};

/* =========================
   Helpers
   ========================= */
function l_norm(string $s): string {
    $t = mb_strtolower(trim($s), 'UTF-8');
    return str_replace(['oe','ae','ue','ss'], ['ö','ä','ü','ß'], $t);
}
function readVal($varId) { if (!is_int($varId) || $varId <= 0) return null; return @GetValue($varId); }
function asBool($v): bool {
    if (is_bool($v)) return $v;
    if (is_numeric($v)) return ((float)$v) != 0.0;
    if (is_string($v)) { $n = l_norm($v); return in_array($n, ['1','true','an','ein','on','ja','yes'], true); }
    return false;
}
function asNumber($v): ?float { return is_numeric($v) ? (float)$v : null; }

/* =========================
   Floors
   ========================= */
$GF = is_array($CATALOG['global']['domains']['floors'] ?? null)
    ? $CATALOG['global']['domains']['floors']
    : (is_array($CATALOG['global']['floors'] ?? null) ? $CATALOG['global']['floors'] : []);
$floorOrder = [];
if (isset($GF['order']) && is_array($GF['order'])) foreach ($GF['order'] as $fk) $floorOrder[] = strtoupper((string)$fk);
$floorLabels = [];
if (isset($GF['labels']) && is_array($GF['labels'])) foreach ($GF['labels'] as $fk=>$lab) $floorLabels[strtoupper((string)$fk)] = (string)$lab;
$floorSectionStyle = ['height'=>'3.4vw','fontSize'=>'1.6vw','bold'=>false,'padY'=>'0.8vw'];
if (isset($GF['section']) && is_array($GF['section'])) $floorSectionStyle = array_merge($floorSectionStyle, $GF['section']);
$unknownFloorKey   = 'Z';
$unknownFloorLabel = (string)($GF['unknownLabel'] ?? 'Weitere');

/* =========================
   Build rows & flat lists (1. Read)
   ========================= */
$switchRowsByFloor = [];
$dimRowsByFloor    = [];
$statusRowsByFloor = [];
$switchFlat = [];
$dimFlat    = [];

foreach ($CATALOG as $roomKey => $def) {
    if ($roomKey === 'global') continue;
    $roomDisplay = (string)($def['display'] ?? ucfirst($roomKey));
    $roomFloor   = strtoupper((string)($def['floor'] ?? ''));
    $L = $def['domains']['licht'] ?? null;
    if (!is_array($L)) continue;

    if (isset($L['switches']) && is_array($L['switches'])) {
        foreach ($L['switches'] as $swKey => $meta) {
            if (!is_array($meta)) continue;
            $stateId  = $meta['state']  ?? null;
            if (!is_int($stateId) || $stateId <= 0) continue;

            $row = [
                'title'      => (string)($meta['title'] ?? $roomDisplay.' '.$swKey),
                'entityId'   => (string)($meta['entityId'] ?? ('light.'.$roomKey.'_'.$swKey)),
                'isOn'       => asBool(readVal($stateId)),
                'iconOn'     => $resolveIcon((string)($meta['iconOn']  ?? '')) ?: '',
                'iconOff'    => $resolveIcon((string)($meta['iconOff'] ?? '')) ?: '',
                'order'      => (int)($meta['order'] ?? 9999),
                'roomKey'    => $roomKey,
                'room'       => $roomDisplay,
                'floorKey'   => strtoupper((string)($meta['floor'] ?? '')) ?: ($roomFloor !== '' ? $roomFloor : $unknownFloorKey),
                'stateVarId' => (int)$stateId,
                'toggleVarId'=> (is_int($meta['toggle'] ?? null) ? (int)$meta['toggle'] : 0),
            ];
            $switchRowsByFloor[$row['floorKey']][] = $row;
            $switchFlat[] = $row;
        }
    }

    if (isset($L['dimmers']) && is_array($L['dimmers'])) {
        foreach ($L['dimmers'] as $dimKey => $meta) {
            if (!is_array($meta)) continue;
            $valueId = $meta['value'] ?? null;
            if (!is_int($valueId) || $valueId <= 0) continue;

            $stateId = (is_int($meta['state'] ?? null) && (int)$meta['state'] > 0) ? (int)$meta['state'] : 0;
            $isOn    = null;
            if ($stateId > 0) {
                $isOn = asBool(readVal($stateId));
            }

            $value = (asNumber(readVal($valueId)) ?? 0);
            if ($isOn === false) {
                $value = 0.0;
            }

            $row = [
                'title'      => (string)($meta['title'] ?? $roomDisplay.' '.$dimKey),
                'entityId'   => (string)($meta['entityId'] ?? ('dim.'.$roomKey.'_'.$dimKey)),
                'value'      => $value,
                'icon'       => $resolveIcon((string)($meta['icon'] ?? '')) ?: '',
                'min'        => isset($meta['min'])  ? (float)$meta['min']  : 0.0,
                'max'        => isset($meta['max'])  ? (float)$meta['max']  : 100.0,
                'step'       => isset($meta['step']) ? (float)$meta['step'] : 1.0,
                'order'      => (int)($meta['order'] ?? 9999),
                'roomKey'    => $roomKey,
                'room'       => $roomDisplay,
                'floorKey'   => strtoupper((string)($meta['floor'] ?? '')) ?: ($roomFloor !== '' ? $roomFloor : $unknownFloorKey),
                'valueVarId' => (int)$valueId,
                'setVarId'   => (is_int($meta['set'] ?? null) ? (int)$meta['set'] : 0),
                'pairedSwitch'=> (string)($meta['pairedSwitch'] ?? ''),
                'stateVarId'  => $stateId,
            ];
            if ($isOn !== null) {
                $row['isOn'] = $isOn;
            }
            if (empty($row['floorKey'])) $row['floorKey'] = 'Z';
            $dimRowsByFloor[$row['floorKey']][] = $row;
            if (array_key_exists('hueGroupInstance',$meta)) {
                $row['hueGroupInstance']=(int)$meta['hueGroupInstance'];
                $row['hueConsumers']='';
                $row['hueStartupSeconds']=45;
                foreach ((array)($L['switches']??[]) as $candidate) {
                    if (($candidate['entityId']??null)===$row['pairedSwitch']&&($candidate['state']??null)===$stateId) {
                        $row['hueConsumers']=(string)($candidate['lighting']['hueConsumers']??'');
                        $row['hueStartupSeconds']=$candidate['lighting']['hueStartupSeconds']??45;
                        break;
                    }
                }
            }
            $dimFlat[] = $row;
        }
    }

    if (isset($L['status']) && is_array($L['status'])) {
        foreach ($L['status'] as $stKey => $meta) {
            if (!is_array($meta)) continue;
            $valueId = $meta['value'] ?? null;
            if (!is_int($valueId) || $valueId <= 0) continue;
            $val   = readVal($valueId);
            $statusRowsByFloor[strtoupper((string)($meta['floor'] ?? '')) ?: ($roomFloor !== '' ? $roomFloor : 'Z')][] = [
                'title'=>(string)($meta['title'] ?? $roomDisplay.' '.$stKey),
                'value'=>$val,'valueText'=>trim((string)$val.' '.(string)($meta['unit'] ?? '')),
                'unit'=>(string)($meta['unit'] ?? ''),'icon'=>$resolveIcon((string)($meta['icon'] ?? '')) ?: '',
                'order'=>(int)($meta['order'] ?? 9999),
                'roomKey'=>$roomKey,'room'=>$roomDisplay
            ];
        }
    }
}

// Read-only WLED aggregate; no entityId, toggle or action is registered.
$hallText110=null;
if(function_exists('ILS_HallPresentation110')){
    try{
        $hallInstances=IPS_GetInstanceListByModuleID('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}');
        if(count($hallInstances)===1)$hallText110=(string)ILS_HallPresentation110($hallInstances[0]);
    }catch(Throwable $e){$hallText110='Unbekannt';}
}
if($hallText110!==null)$statusRowsByFloor['OG'][]=[
    'title'=>'OG Gang WLED – Gesamtstatus','value'=>$hallText110,'valueText'=>$hallText110,
    'unit'=>'','icon'=>'','order'=>9999,'roomKey'=>'og_gang','room'=>'OG Gang'
];

$overviewText112=null;$overview112=[];
if(function_exists('ILS_OverviewPresentation112')){
    try{
        $instances112=IPS_GetInstanceListByModuleID('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}');
        $overview112=count($instances112)===1?json_decode(ILS_OverviewPresentation112($instances112[0],''),true):[];
        $overviewText112=$overview112['floors']['ALL']['text']??'Lichtstatus nicht aktuell';
        foreach(array_merge($overview112['items']??[],$overview112['details']??[]) as $item){
            if(($item['key']??'')==='wled-hall')continue; // existing WLED status row
            $floor=(string)($item['floor']??'');
            $statusRowsByFloor[$floor][]=['title'=>$item['title'],'value'=>$item['state'],'valueText'=>$item['state'],
                'unit'=>'','icon'=>'','order'=>9998,'roomKey'=>'','room'=>$item['room']];
        }
    }catch(Throwable $e){$overviewText112='Lichtstatus nicht aktuell';}
}

/* =========================
   Scenes mapping (global->licht->scenes)
   ========================= */
$sceneItems = $CATALOG['global']['domains']['licht']['scenes'] ?? ($CATALOG['global']['licht']['scenes'] ?? []);
$scene2Var = [];
$sceneTitleMap = [];
if (is_array($sceneItems)) {
    foreach ($sceneItems as $key => $def) {
        $id = 'szene.'.$key;
        if (is_array($def)) {
            $scene2Var[$id] = (int)($def['var'] ?? 0);
            if (isset($def['title'])) $sceneTitleMap[l_norm((string)$def['title'])] = $id;
        } else {
            $scene2Var[$id] = (int)$def;
        }
        // NEU: akzeptiere auch 'scene.' Alias für APL-Buttons
        $scene2Var['scene.'.$key] = $scene2Var[$id];
    }
} else {
    $sceneItems = [];
}

/* Render the same control view for successful and rejected commands. */
$dynamic126=[];
foreach(($CATALOG['global']['dynamicScenes126']??[]) as $key126=>$s126){
    if(empty($s126['enabled'])||empty($s126['alexa'])||!preg_match('/^ds[a-f0-9]{12}$/D',(string)$key126))continue;
    $label126=l_norm($s126['name']);
    if(isset($sceneItems[$key126])||isset($sceneTitleMap[$label126]))continue;
    $sceneItems[$key126]=['title'=>$s126['name'],'entityId'=>'szene.'.$key126];
    $sceneTitleMap[$label126]='szene.'.$key126;
    $dynamic126['szene.'.$key126]=$key126;
}

$compose = static function(array &$byFloor, string $labelSuffix = '') use ($floorOrder,$floorLabels,$floorSectionStyle,$unknownFloorKey,$unknownFloorLabel) {
    foreach ($byFloor as $fk=>&$list) {
        usort($list, static function($a,$b){
            $oa = (int)($a['order'] ?? 9999); $ob = (int)($b['order'] ?? 9999);
            if ($oa !== $ob) return $oa <=> $ob;
            return strcmp((string)($a['title'] ?? ''),(string)($b['title'] ?? ''));
        });
    }
    unset($list);

    $present = array_keys($byFloor);
    $ordered = [];
    foreach ($floorOrder as $fk) if (isset($byFloor[$fk])) $ordered[] = $fk;
    $remain = array_diff($present, $ordered);
    sort($remain, SORT_NATURAL | SORT_FLAG_CASE);
    foreach ($remain as $fk) if ($fk !== $unknownFloorKey) $ordered[] = $fk;
    if (isset($byFloor[$unknownFloorKey])) $ordered[] = $unknownFloorKey;

    $out = [];
    foreach ($ordered as $fk) {
        $label = $floorLabels[$fk] ?? ($fk === $unknownFloorKey ? $unknownFloorLabel : $fk);
        $title = $labelSuffix !== '' ? ($label.' '.$labelSuffix) : $label;
        $out[] = [
            'section'=>$title,'sectionH'=>$floorSectionStyle['height'],'sectionFont'=>$floorSectionStyle['fontSize'],
            'sectionBold'=>(bool)$floorSectionStyle['bold'],'sectionPadY'=>$floorSectionStyle['padY']
        ];
        foreach ($byFloor[$fk] as $row) $out[] = $row;
    }
    return $out;
};
$activeTab = $number !== null ? 'Dimmen' : 'Schalten';
$tabNames = ['schalten'=>'Schalten','dimmen'=>'Dimmen','helligkeit'=>'Helligkeit'];
$isTabNavigation = l_norm($action) === 'tab';
if ($isTabNavigation) {
    foreach ([$args2, $args1, $device, $object] as $tabCandidate) {
        if (!is_string($tabCandidate)) continue;
        $tabKey = l_norm($tabCandidate);
        if (isset($tabNames[$tabKey])) { $activeTab = $tabNames[$tabKey]; break; }
    }
} elseif ($number === null && $powerStr === '') {
    foreach ([$action, $device, $object] as $tabCandidate) {
        $tabKey = l_norm($tabCandidate);
        if (isset($tabNames[$tabKey])) { $activeTab = $tabNames[$tabKey]; break; }
    }
}

$focusEntity = '';
$emitLight = static function(string $speech = '', array $actionStatus = []) use (
    $aplSupported, $JFLAGS, $compose, &$activeTab, &$switchRowsByFloor, &$dimRowsByFloor,
    &$statusRowsByFloor, &$sceneItems, &$focusEntity, $hallText110, $overviewText112, $overview112
): void {
    $ds = ['imageListData'=>[
        'title'=>'LICHT',
        'subtitle'=>(string)($actionStatus['message'] ?? (($overviewText112??'Schalten · Dimmen · Helligkeit').($hallText110!==null?' · WLED Gang: '.$hallText110:''))),
        'activeTab'=>$activeTab,
        'switchItems'=>$compose($switchRowsByFloor),
        'dimItems'=>$compose($dimRowsByFloor),
        'statusItems'=>$compose($statusRowsByFloor),
        'sceneItems'=>$sceneItems,
        'actionStatus'=>$actionStatus
    ]];
    // The control remains a command toggle. Do not present its local value as physical feedback.
    foreach($ds['imageListData']['switchItems'] as &$item122){
        $command122=(int)($item122['toggleVarId']??0);
        $special122=$overview112['special122'][$command122]??null;
        if(!is_array($special122)){
            $living124=$overview112['livingRoom124']??[];
            if(($item122['roomKey']??'')==='wohnzimmer'&&$living124){
                $statusId=(int)($item122['stateVarId']??0);
                if($statusId===16292)$item122['statusText']=$living124['strip']['state'];
                elseif($statusId===23381)$item122['statusText']=$living124['ceiling']['state'];
                elseif(isset($living124['sources'][$statusId])&&$statusId!==55702)$item122['statusText']='Versorgung '.$living124['sources'][$statusId]['state'];
            }
            continue;
        }
        $item122['title'].=match($special122['kind']??''){'tv'=>' · Modus','auto'=>' · Freigabe',default=>' · Schaltbefehl'};
        $item122['statusText']=$special122['state'];
    }unset($item122);
    // Index in the actual APL sequence, including floor headings and dividers.
    $view = &$ds['imageListData'];
    $view['focusIndex'] = -1;
    if ($focusEntity !== '' && in_array($activeTab, ['Schalten', 'Dimmen'], true)) {
        foreach ($view[$activeTab === 'Dimmen' ? 'dimItems' : 'switchItems'] as $index => $item) {
            if (($item['entityId'] ?? null) === $focusEntity) {
                $view['focusIndex'] = $index;
                break;
            }
        }
    }
    unset($view);
    $apl = $aplSupported ? ['doc'=>['type'=>'Link','src'=>'doc://alexa/apl/documents/Licht'],
        'ds'=>$ds,'token'=>'hv-licht'] : null;
    echo json_encode(['speech'=>$speech,'reprompt'=>'','apl'=>$apl,'endSession'=>false], $JFLAGS);
};
$fail = static function(string $message) use ($emitLight): void {
    $emitLight($message, ['state'=>'error','message'=>$message]);
};

// Tab navigation is read-only, even if a stale slider value is present.
if ($isTabNavigation) { $emitLight(); return; }

// Dynamic scenes share the light action permission and require an explicit selection.
$requested126=is_string($args2)?trim($args2):'';
$target126=preg_replace('/^scene\./i','szene.',$requested126);
if(!isset($dynamic126[$target126]))$target126=$sceneTitleMap[l_norm($requested126)]??$device;
if(isset($dynamic126[$target126])){
    $explicit126=preg_match('/^(scene|szene)\.ds[a-f0-9]{12}$/iD',$requested126)
        ||in_array(l_norm($action),['an','ein','einschalten','on','aktivieren','starte','starten','szene'],true)
        ||in_array(l_norm((string)$args1),['an','ein','on','aktivieren'],true);
    $needsDim126=false;
    foreach($CATALOG['global']['dynamicScenes126'][$dynamic126[$target126]]['lamps']??[] as $l126)
        if(!in_array($l126['type']??'',['on','off'],true))$needsDim126=true;
    if(!$CAN_SWITCH||($needsDim126&&!$CAN_DIM)||!$explicit126||in_array(l_norm($action),['aus','off','ausschalten'],true)
        ||in_array(l_norm((string)$args1),['aus','off','ausschalten'],true)||($powerStr??'')==='off'){
        $fail('Szene wurde nicht aktiviert.');return;
    }
    try{
        $owners126=IPS_GetInstanceListByModuleID('{E7FC80FB-7CB6-48C4-AD53-8F5680C072B6}');
        if(count($owners126)!==1||!function_exists('IAL_RunScene126'))throw new RuntimeException('Instanz prüfen');
        $message126=IAL_RunScene126($owners126[0],$dynamic126[$target126],'Alexa');
        $emitLight($message126,['message'=>$message126]);
    }catch(Throwable $e){$fail('Szenensteuerung nicht verfügbar.');}
    return;
}

// NEU: Reiner Scene-Tap? -> nur quittieren, nichts schalten
if (is_string($args2) && preg_match('/^(szene|scene)\.[a-z0-9_]+$/i', $args2)) {
    $sceneId   = preg_replace('/^scene\./i', 'szene.', trim($args2));
    $sceneKey  = substr($sceneId, 6);
    $sceneVar  = (int)($scene2Var[$sceneId] ?? 0);
    $sceneTitle = isset($sceneItems[$sceneKey]['title'])
        ? (string)$sceneItems[$sceneKey]['title']
        : ucwords(str_replace('_',' ', $sceneKey));

    $logV("[$RID] TARGET_RESOLVED ".json_encode([
        'sceneId'=>$sceneId, 'szeneVarId'=>$sceneVar, 'title'=>$sceneTitle
    ], $J));

    if (!$CAN_SWITCH) {
        echo json_encode(['speech'=>'Schalten ist aktuell deaktiviert. Ich habe nichts umgestellt.','reprompt'=>'','apl'=>null,'endSession'=>false], $JFLAGS);
        return;
    }

    echo json_encode([
        'speech'=>'Szene '.$sceneTitle.' gedrückt.',
        'reprompt'=>'',
        'apl'=>null,
        'endSession'=>false
    ], $JFLAGS);
    return;
}

/* =========================
   Pairing Dimmer → Switch
   ========================= */
$getPairedSwitchEntity = static function(?string $dimEntityId, array $switchFlat, ?string $dimTitle=null, ?string $roomKey=null): string {
    if (!is_string($dimEntityId) || $dimEntityId === '' || strpos($dimEntityId, 'dim.') !== 0) return '';
    $base = substr($dimEntityId, 4);
    $base = preg_replace('/(_?(dim(men|mer)?|level|wert|value|brightness|helligkeit|pct|percent)(_[a-z0-9]+)*)$/iu', '', $base);
    $candidate = 'light.' . $base;
    foreach ($switchFlat as $sw)
        if (isset($sw['entityId']) && mb_strtolower($sw['entityId'],'UTF-8') === mb_strtolower($candidate,'UTF-8'))
            return $candidate;
    if ($dimTitle !== null) {
        $needle = mb_strtolower(trim($dimTitle), 'UTF-8');
        foreach ($switchFlat as $sw) {
            $okTitle = isset($sw['title']) && mb_strtolower(trim((string)$sw['title']), 'UTF-8') === $needle;
            $okRoom  = ($roomKey === null) || (isset($sw['roomKey']) && (string)$sw['roomKey'] === (string)$roomKey);
            if ($okTitle && $okRoom) return (string)$sw['entityId'];
        }
    }
    return '';
};
foreach ($dimFlat as $i=>$d) {
    if (($d['pairedSwitch'] ?? '') === '')
        $dimFlat[$i]['pairedSwitch'] = $getPairedSwitchEntity($d['entityId'], $switchFlat, $d['title'] ?? null, $d['roomKey'] ?? null);
}

$parseLightAlias = static function (?string $s): ?array {
    $s = mb_strtolower(trim((string)$s), 'UTF-8');
    if ($s === '') return null;
    if (strpos($s, 'licht.') !== 0 && strpos($s, 'light.') !== 0) return null;
    $s = preg_replace('/^light\./u', 'licht.', $s);            // Alias akzeptieren
    $rest  = substr($s, 6);                                     // nach "licht."
    $parts = array_values(array_filter(explode('.', $rest)));
    if (count($parts) < 2) return null;                         // erwartet: raum.key
    $roomKey = $parts[0];
    $key     = end($parts);
    return [$roomKey, $key, $rest];
};

$endsWithUnderscoreKey = static function (string $entityId, string $key): bool {
    $e = mb_strtolower($entityId, 'UTF-8');
    $k = mb_strtolower($key, 'UTF-8');
    return (bool)preg_match('/(^|_)'.preg_quote($k,'/').'$/u', $e);
};


/* =========================
   Find helpers
   ========================= */
$findSwitchByLabel = static function(string $label) use ($switchFlat): ?array {
    $needle = l_norm($label);
    foreach ($switchFlat as $r) if (l_norm((string)$r['title']) === $needle) return $r;
    return null;
};
$findSwitchByEntity = static function(string $entityOrAlias) use ($switchFlat, $parseLightAlias, $endsWithUnderscoreKey): ?array {
    $s = mb_strtolower(trim($entityOrAlias), 'UTF-8');
    if ($s === '') return null;

    // Alias: licht.<room>.<key> oder light.<room>.<key>
    if ($alias = $parseLightAlias($s)) {
        [$roomKey, $key] = $alias;
        foreach ($switchFlat as $r) {
            $rk = mb_strtolower((string)($r['roomKey'] ?? ''), 'UTF-8');
            if ($rk === $roomKey && $endsWithUnderscoreKey((string)$r['entityId'], $key)) return $r;
        }
        // Fallback: nur Key prüfen (Suffix)
        foreach ($switchFlat as $r) if ($endsWithUnderscoreKey((string)$r['entityId'], $key)) return $r;
    }

    // Exakt vergleichen
    foreach ($switchFlat as $r)
        if (mb_strtolower((string)$r['entityId'],'UTF-8') === $s) return $r;

    // Suffix-Match (z. B. nur „…deckenlicht“ übergeben)
    foreach ($switchFlat as $r)
        if (str_ends_with(mb_strtolower((string)$r['entityId'],'UTF-8'), $s)) return $r;

    return null;
};

$findDimByEntity = static function(string $entityOrAlias) use ($dimFlat, $parseLightAlias, $endsWithUnderscoreKey): ?array {
    $s = mb_strtolower(trim($entityOrAlias), 'UTF-8');
    if ($s === '') return null;

    if ($alias = $parseLightAlias($s)) {
        [$roomKey, $key] = $alias;
        foreach ($dimFlat as $r) {
            $rk = mb_strtolower((string)($r['roomKey'] ?? ''), 'UTF-8');
            if ($rk === $roomKey && $endsWithUnderscoreKey((string)$r['entityId'], $key)) return $r;
        }
        foreach ($dimFlat as $r) if ($endsWithUnderscoreKey((string)$r['entityId'], $key)) return $r;
    }

    foreach ($dimFlat as $r)
        if (mb_strtolower((string)$r['entityId'],'UTF-8') === $s) return $r;
    foreach ($dimFlat as $r)
        if (isset($r['hueGroupInstance'])&&mb_strtolower((string)$r['pairedSwitch'],'UTF-8')===$s) return $r;

    foreach ($dimFlat as $r)
        if (str_ends_with(mb_strtolower((string)$r['entityId'],'UTF-8'), $s)) return $r;

    return null;
};

$findSwitchUniqueByRoom = static function(string $room) use ($switchFlat): ?array {
    $rk = l_norm($room);
    $list = [];
    foreach ($switchFlat as $r) {
        if (l_norm((string)$r['room']) === $rk || l_norm((string)$r['roomKey']) === $rk) $list[] = $r;
    }
    if (count($list) === 1) return $list[0];
    return null;
};

$findDimByLabel = static function(string $label) use ($dimFlat): ?array {
    $needle = l_norm($label);
    foreach ($dimFlat as $r) if (l_norm((string)$r['title']) === $needle) return $r;
    return null;
};
$findDimUniqueByRoom = static function(string $room) use ($dimFlat): ?array {
    $rk = l_norm($room);
    $list = [];
    foreach ($dimFlat as $r) {
        if (l_norm((string)$r['room']) === $rk || l_norm((string)$r['roomKey']) === $rk) $list[] = $r;
    }
    if (count($list) === 1) return $list[0];
    return null;
};

// Manual Hue group dimming only. Keep the independent KNX supply and
// validated device/group topology. Hue connectivity is change-based; an
// unchanged positive report need not be emitted anew after every switch-on.
// This is NOT a proof of reachability and does not change automatic plans.
$hueDimReady=static function(array $target):array {
    $result=static fn(bool $ok,string $reason):array=>['ok'=>$ok,'reason'=>$reason];
    try {
        $now=time();
        $state=(int)$target['stateVarId'];$group=(int)$target['hueGroupInstance'];
        if($state<=0||!IPS_VariableExists($state)) return $result(false,'supply_unknown');
        $status=IPS_GetVariable($state);$cycle=(int)($status['VariableChanged']??0);
        if(($status['VariableType']??-1)!==0||$cycle<=0||$cycle>$now) return $result(false,'supply_unknown');
        if(GetValue($state)!==true) return $result(false,'supply_off');
        $startup=$target['hueStartupSeconds']??45;
        if(!is_int($startup)||$startup<5||$startup>300) return $result(false,'invalid_startup');
        if(!IPS_InstanceExists($group)||!IPS_VariableExists($target['setVarId'])||IPS_GetParent($target['setVarId'])!==$group)
            return $result(false,'invalid_group');
        $g=IPS_GetInstance($group);$bridge=(int)($g['ConnectionID']??0);
        if($bridge<=0||strcasecmp((string)($g['ModuleInfo']['ModuleName']??''),'HUE Grouped Light')!==0)
            return $result(false,'invalid_group');
        $dim=IPS_GetVariable($target['setVarId']);
        if(($dim['VariableAction']??0)!==$group||($dim['VariableCustomAction']??0)!==0||
            !in_array($dim['VariableType']??-1,[1,2],true)||strtolower((string)(IPS_GetObject($target['setVarId'])['ObjectIdent']??''))!=='brightness')
            return $result(false,'invalid_brightness_action');
        $raw=(string)$target['hueConsumers'];
        if($raw===''||strlen($raw)>1024) return $result(false,'invalid_consumers');
        $owners=[];
        foreach(IPS_GetInstanceListByModuleID('{88465699-1C57-429B-924A-CAA56F45762F}') as $id) {
            $i=IPS_GetInstance($id);
            if(($i['ConnectionID']??0)!==$bridge||strcasecmp((string)($i['ModuleInfo']['ModuleName']??''),'HUE Zigbee Connectivity')!==0) continue;
            $c=json_decode((string)IPS_GetConfiguration($id),true);$key=strtolower((string)($c['DeviceID']??''));
            if($key!=='') $owners[$key][]=$id;
        }
        $seen=[];$seenOnline=[];$parts=explode(',',$raw);$cachedAfterStartup=false;$nativeFeedback=false;
        if(count($parts)>24) return $result(false,'invalid_consumers');
        foreach($parts as $entry) {
            if(!preg_match('/^\s*([1-9][0-9]{0,4})(?:\s*:\s*([1-9][0-9]{0,4}))?\s*$/D',$entry,$m))
                return $result(false,'invalid_consumers');
            $id=(int)$m[1];$explicit=(int)($m[2]??0);
            if(isset($seen[$id])||!IPS_InstanceExists($id)) return $result(false,'invalid_consumers');
            $seen[$id]=true;$i=IPS_GetInstance($id);
            if(($i['ConnectionID']??0)!==$bridge||strcasecmp((string)($i['ModuleInfo']['ModuleName']??''),'HUE Light')!==0)
                return $result(false,'invalid_consumer_bridge');
            $c=json_decode((string)IPS_GetConfiguration($id),true);$key=strtolower((string)($c['DeviceID']??''));
            $connect=$owners[$key]??[];$matches=[];$hasFeedback=false;
            foreach(array_merge([$id],count($connect)===1?$connect:[]) as $owner) foreach(IPS_GetChildrenIDs($owner) as $v) {
                if(!IPS_VariableExists($v)) continue;
                $ident=strtolower((string)(IPS_GetObject($v)['ObjectIdent']??''));
                $meta=IPS_GetVariable($v);$type=$meta['VariableType']??-1;
                if(($type===3&&$owner!==$id&&$ident==='state')||
                    ($type===0&&in_array($ident,['online','reachable','connected','erreichbar'],true))) $matches[]=$v;
                // A native property CHANGED since this power cycle is activity
                // from this consumer, not a new connectivity confirmation.
                // Do not use another lamp, group, custom action or an unchanged
                // update to skip the startup delay.
                $changed=(int)($meta['VariableChanged']??0);$update=(int)($meta['VariableUpdated']??0);
                if($owner===$id&&($meta['VariableAction']??0)===$id&&($meta['VariableCustomAction']??0)===0&&
                    (($ident==='on'&&$type===0)||($ident==='brightness'&&in_array($type,[1,2],true))||
                     (in_array($ident,['color','color_temperature'],true)&&$type===1))&&
                    $changed>=$cycle&&$update>=$changed&&$update<=$now) $hasFeedback=true;
            }
            if($explicit>0) $matches=array_values(array_filter($matches,static fn($v)=>$v===$explicit));
            if(count($matches)!==1||isset($seenOnline[$matches[0]])) return $result(false,'connectivity_mapping');
            $v=$matches[0];$seenOnline[$v]=true;
            $updated=(int)(IPS_GetVariable($v)['VariableUpdated']??0);
            $online=GetValue($v);
            if($updated<=0||$updated>$now) return $result(false,'connectivity_unknown');
            if(!in_array($online,[true,'connected'],true)) return $result(false,'not_connected');
            if($updated>=$cycle) continue;
            if($hasFeedback) {$nativeFeedback=true;continue;}
            if($now-$cycle<$startup) return $result(false,'startup_wait');
            // Manual native brightness request only. Cached positive connectivity
            // after the full startup delay is sufficient to attempt it; the
            // bridge may still be unable to apply it. Never upgrade passive status.
            $cachedAfterStartup=true;
        }
        // Recheck the supply after reading metadata in case it changed in parallel.
        if(GetValue($state)!==true||(int)(IPS_GetVariable($state)['VariableChanged']??0)!==$cycle)
            return $result(false,'supply_changed');
        return $result(true,$cachedAfterStartup?'cached_connected_after_startup':
            ($nativeFeedback?'cached_connected_with_light_activity':'current_connectivity'));
    } catch (Throwable $e) {return $result(false,'metadata_error');}
};

/* =========================
   Aktionen ausführen (vor Render)
   ========================= */
$didAction = false;
$actionStatus = [];
$lastSwEntity   = null; $lastSwDesired = null;
$lastDimEntity  = null; $lastDimValue  = null;

/* Scenes (Guards + optional execute) */
$sceneTargetId = null;
if (is_string($args2) && strpos($args2, 'szene.') === 0) $sceneTargetId = $args2;
elseif (strpos((string)$device, 'szene.') === 0) $sceneTargetId = $device;
elseif (is_string($args2) && trim($args2) !== '' && isset($sceneTitleMap[l_norm((string)$args2)])) $sceneTargetId = $sceneTitleMap[l_norm((string)$args2)];

if ($sceneTargetId !== null) {
    $sceneVar = (int)($scene2Var[$sceneTargetId] ?? 0);
    if ($sceneVar <= 0) {
        echo json_encode(['speech'=>'Schaltvorgang nicht möglich. Variable nicht vorhanden.','reprompt'=>'','apl'=>null,'endSession'=>false], $JFLAGS);
        return;
    }
    $ON_WORDS  = ['an','ein','einschalten','on'];
    $OFF_WORDS = ['aus','ausschalten','off'];
    $actNorm = l_norm($action);
    $arg1Str = is_string($args1) ? l_norm($args1) : '';
    $wantOn = true;
    if (in_array($actNorm, $ON_WORDS, true)  || in_array($arg1Str, $ON_WORDS, true)  || $powerStr === 'on')  $wantOn = true;
    if (in_array($actNorm, $OFF_WORDS, true) || in_array($arg1Str, $OFF_WORDS, true) || $powerStr === 'off') $wantOn = false;
    

    $logV("[$RID] TARGET_RESOLVED ".json_encode([
        'title'=>(string)($target['title']??''),
        'entityId'=>(string)($target['entityId']??''),
        'szeneVarId'=>$sceneVar, 'desired'=>$wantOn
    ],$J));

    if (!$CAN_SWITCH) {
        echo json_encode(['speech'=>'Schaltvorgang ist aktuell deaktiviert. Ich habe nichts umgestellt.','reprompt'=>'','apl'=>null,'endSession'=>false], $JFLAGS);
        return;
    }
  
    @$iahDispatch('RequestAction', $sceneVar, $wantOn ? 1 : 0);
    $didAction = true;
}

/* Dimmen */
if ($number !== null) {
    $activeTab = 'Dimmen';
    $target = null;
    if (is_string($args2) && trim($args2) !== '') {
        $target = $findDimByLabel($args2);
        if (!$target && strpos($args2, '.') !== false) $target = $findDimByEntity($args2);
    }
    if (!$target && strpos($device, '.') !== false) $target = $findDimByEntity($device);
    if (!$target && $roomSpoken !== '') {
        $candidate=$findDimUniqueByRoom($roomSpoken);
        if (isset($candidate['hueGroupInstance'])) {
            // Do not turn a failed explicit request for another lamp into a room-wide dim action.
            $named=is_string($args2)&&trim($args2)!==''&&!in_array(l_norm($args2),[l_norm($roomSpoken),l_norm($candidate['room']),l_norm($candidate['roomKey'])],true);
            if($named||strpos($device,'.')!==false) {$fail('Diese Leuchte ist nicht als Dimmer zugeordnet.');return;}
        }
        $target=$candidate;
    }

    if ($target) {
        $focusEntity = (string)$target['entityId'];
        $setVarId = (int)($target['setVarId'] ?? 0);
        if ($setVarId <= 0) {
            $fail('Dimmen nicht möglich. Variable nicht vorhanden.');
            return;
        }

        $min = isset($target['min']) ? (float)$target['min'] : 0.0;
        $max = isset($target['max']) ? (float)$target['max'] : 100.0;
        $valClamped = max($min, min($max, (float)$number));


         $logV("[$RID] TARGET_RESOLVED ".json_encode([
            'title'=>(string)($target['title']??''),
            'entityId'=>(string)($target['entityId']??''),
            'dimVarId'=>$setVarId, 'desired'=>$valClamped
        ],$J));

        if (!$CAN_DIM) {
            $fail('Dimmen ist aktuell deaktiviert. Ich habe nichts umgestellt.');
            return;
        }
    
        if (isset($target['hueGroupInstance'])) {
            $ready=$hueDimReady($target);
            $hueLog=['group'=>(int)$target['hueGroupInstance'],'brightnessId'=>$setVarId,'supplyStatusId'=>(int)$target['stateVarId'],'reason'=>$ready['reason']];
            if (!$ready['ok']) {
                IPS_LogMessage('Alexa','HueDim.error '.json_encode($hueLog,$JFLAGS));
                $fail(match($ready['reason']) {
                    'supply_off'=>'Bitte zuerst die Lichtversorgung einschalten. Es wurde nichts gedimmt.',
                    'supply_unknown','supply_changed'=>'Die KNX-Rückmeldung der Lichtversorgung ist nicht eindeutig. Es wurde nichts gedimmt.',
                    'startup_wait'=>'Die Lichtversorgung ist eingeschaltet. Die Hue-Lampen starten noch. Bitte kurz warten.',
                    'not_connected','connectivity_unknown'=>'Die Lichtversorgung ist eingeschaltet, aber die Hue-Lampen sind noch nicht erreichbar.',
                    default=>'Die Hue-Dimmer-Zuordnung konnte nicht geprüft werden. Es wurde nichts gedimmt.'
                });
                return;
            }
            $hueValue=(IPS_GetVariable($setVarId)['VariableType']??-1)===1?(int)round($valClamped):$valClamped;
            if (@$iahDispatch('RequestAction', $setVarId, $hueValue)!==true) {
                $hueLog['reason']='brightness_dispatch_failed';
                IPS_LogMessage('Alexa','HueDim.error '.json_encode($hueLog,$JFLAGS));
                $fail('Die Hue-Helligkeit konnte nicht übermittelt werden.');
                return;
            }
            IPS_LogMessage('Alexa','HueDim.ready '.json_encode($hueLog,$JFLAGS));
        } elseif (@$iahDispatch('RequestAction', $setVarId, $valClamped) !== true) {
            $fail('Die Helligkeit konnte nicht übermittelt werden.');
            return;
        }
        $actionStatus = ['state'=>'sent','entityId'=>(string)$target['entityId'],'requested'=>$valClamped,
            'title'=>(string)$target['title']];
        $didAction     = true;
        $lastDimEntity = (string)$target['entityId'];
        $lastDimValue  = $valClamped;
    } else {
        $fail('Keine eindeutig zugeordnete dimmbare Leuchte gefunden.');
        return;
    }
}
/* Schalten */
else {
    $actNorm = l_norm($action);
    $devNorm = l_norm($device);
    $arg1Str = is_string($args1) ? l_norm($args1) : '';

    $wantSwitchOp = false;
    $targetState  = null;

    $ON_WORDS  = ['an','ein','einschalten','on'];
    $OFF_WORDS = ['aus','ausschalten','off'];

    if (in_array($actNorm, $ON_WORDS, true)  || in_array($devNorm, $ON_WORDS, true)  || in_array($arg1Str, $ON_WORDS, true))  { $wantSwitchOp = true; $targetState = true; }
    if (in_array($actNorm, $OFF_WORDS, true) || in_array($devNorm, $OFF_WORDS, true) || in_array($arg1Str, $OFF_WORDS, true)) { $wantSwitchOp = true; $targetState = false; }

    if (!$wantSwitchOp && $powerStr !== '') { $wantSwitchOp = true; $targetState = ($powerStr === 'on'); }

    $preselect = null;
    if (!$wantSwitchOp && is_string($args2) && trim($args2) !== '') {
        $preselect = $findSwitchByLabel($args2);
        if (!$preselect && strpos($args2, '.') !== false) $preselect = $findSwitchByEntity($args2);
        if ($preselect) { $wantSwitchOp = true; $targetState = null; }
    }

    if ($wantSwitchOp) {
        $activeTab = 'Schalten';
       
        $target = $preselect;
        if (!$target && is_string($args2) && trim($args2) !== '') {
            $target = $findSwitchByLabel($args2);
            if (!$target && strpos($args2, '.') !== false) $target = $findSwitchByEntity($args2);
        }
        if (!$target && strpos($device, '.') !== false)  $target = $findSwitchByEntity($device);
        if (!$target && $roomSpoken !== '')              $target = $findSwitchUniqueByRoom($roomSpoken);

        

        if ($target) {
            $focusEntity = (string)$target['entityId'];
            $stateVar = (int)($target['stateVarId']  ?? 0);
            $toggleVar= (int)($target['toggleVarId'] ?? 0);

            if ($toggleVar <= 0) {
                $fail('Schaltvorgang nicht möglich. Variable nicht vorhanden.');
                return;
            }
            $now      = asBool(readVal($stateVar));
            $setTo    = ($targetState === null) ? !$now : (bool)$targetState;

            $logV("[$RID] TARGET_RESOLVED ".json_encode([
                'title'=>(string)($target['title']??''),
                'entityId'=>(string)($target['entityId']??''),
                'toggleVarId'=>$toggleVar, 'desired'=>$setTo
            ],$J));

            if (!$CAN_SWITCH) {
                $fail('Schaltvorgang ist aktuell deaktiviert. Ich habe nichts umgestellt.');
                return;
            }

            if (@$iahDispatch('RequestAction', $toggleVar, $setTo ? 1 : 0) !== true) {
                $fail('Der Schaltbefehl konnte nicht übermittelt werden.');
                return;
            }
            $actionStatus = ['state'=>'sent','entityId'=>(string)$target['entityId'],'requested'=>(bool)$setTo,
                'title'=>(string)$target['title']];
            $didAction     = true;
            $lastSwEntity  = (string)$target['entityId'];
            $lastSwDesired = $setTo ? true : false;
        } else {
            $fail('Keine eindeutig zugeordnete schaltbare Leuchte gefunden.');
            return;
        }
    }
}

/* (Optional) Ziel-Logging nach Auflösung */
if ($lastSwEntity !== null)  $logV("[$RID] SWITCH target=".$lastSwEntity." desired=".($lastSwDesired?'true':'false'));
if ($lastDimEntity !== null) $logV("[$RID] DIMMER target=".$lastDimEntity." value=".$lastDimValue);

/* Nach Aktion kurz warten und Werte neu holen */
if ($didAction) {
    IPS_Sleep(RENDER_DELAY_MS);
foreach ($switchFlat as $i=>$sw) { $switchFlat[$i]['isOn'] = asBool(readVal((int)$sw['stateVarId'])); }
foreach ($dimFlat as $i=>$d) {
    $stateVarId = isset($d['stateVarId']) ? (int)$d['stateVarId'] : 0;
    $isOn       = $stateVarId > 0 ? asBool(readVal($stateVarId)) : null;
    $value      = (asNumber(readVal((int)$d['valueVarId'])) ?? 0);
    if ($isOn === false) {
        $value = 0.0;
    }
    $dimFlat[$i]['value'] = $value;
    if ($isOn !== null) {
        $dimFlat[$i]['isOn'] = $isOn;
    }
}
}

/* =========================
   Index-Maps für sichere Visual-Updates
   ========================= */
$swIndexMap  = [];
foreach ($switchRowsByFloor as $fk => $list) {
    foreach ($list as $i => $r) {
        if (!isset($r['section']) && isset($r['entityId']) && $r['entityId'] !== '') {
            $swIndexMap[$r['entityId']] = [$fk, $i];
        }
    }
}
$dimIndexMap = [];
foreach ($dimRowsByFloor as $fk => $list) {
    foreach ($list as $i => $r) {
        if (!isset($r['section']) && isset($r['entityId']) && $r['entityId'] !== '') {
            $dimIndexMap[$r['entityId']] = [$fk, $i];
        }
    }
}

$applySwitchByMap = static function(array &$rowsByFloor, array $indexMap, string $entityId, bool $isOn): void {
    if ($entityId === '' || !isset($indexMap[$entityId])) return;
    [$fk, $idx] = $indexMap[$entityId];
    if (isset($rowsByFloor[$fk][$idx])) $rowsByFloor[$fk][$idx]['isOn'] = $isOn;
};
$applyDimByMap = static function(array &$rowsByFloor, array $indexMap, string $entityId, float $value): void {
    if ($entityId === '' || !isset($indexMap[$entityId])) return;
    [$fk, $idx] = $indexMap[$entityId];
    if (isset($rowsByFloor[$fk][$idx])) $rowsByFloor[$fk][$idx]['value'] = $value;
};

/* =========================
   Gezieltes Visual-Update (per Map)
   ========================= */
if (is_string($lastSwEntity) && $lastSwEntity !== '' && $lastSwDesired !== null) {
    $applySwitchByMap($switchRowsByFloor, $swIndexMap, $lastSwEntity, (bool)$lastSwDesired);
    if ($lastSwDesired === false) {
        foreach ($dimFlat as $d) {
            if (($d['pairedSwitch'] ?? '') === $lastSwEntity) {
                $applyDimByMap($dimRowsByFloor, $dimIndexMap, (string)$d['entityId'], 0.0);
            }
        }
    }
} else {
    $sceneItems = [];
}

if (is_string($lastDimEntity) && $lastDimEntity !== '' && $lastDimValue !== null) {
    $applyDimByMap($dimRowsByFloor, $dimIndexMap, $lastDimEntity, (float)$lastDimValue);
    $pairedSwitch = '';
    foreach ($dimFlat as $d) if ($d['entityId'] === $lastDimEntity) { if(!isset($d['hueGroupInstance'])) $pairedSwitch = (string)($d['pairedSwitch'] ?? ''); break; }
    if ($pairedSwitch !== '') {
        $applySwitchByMap($switchRowsByFloor, $swIndexMap, $pairedSwitch, ($lastDimValue > 1.0));
    }
}

/* =========================
   Sanfte Gesamtsynchronisierung (mit Overrides, map-basiert)
   ========================= */
$dimBySwitch = [];
foreach ($dimFlat as $idx => $d) {
    $paired = (string)($d['pairedSwitch'] ?? '');
    if ($paired !== '') $dimBySwitch[$paired][] = $idx;
}

$overrideSwEntity  = (is_string($lastSwEntity)  && $lastSwEntity  !== '' && $lastSwDesired !== null) ? $lastSwEntity  : null;
$overrideSwState   = $overrideSwEntity ? (bool)$lastSwDesired : null;

$overrideDimEntity = (is_string($lastDimEntity) && $lastDimEntity !== '' && $lastDimValue  !== null) ? $lastDimEntity : null;
$overrideDimValue  = $overrideDimEntity ? (float)$lastDimValue : null;

foreach ($switchFlat as $sw) {
    $entityId   = (string)$sw['entityId'];
    $realState  = (bool)$sw['isOn'];

    $independentSupply=false;
    foreach($dimBySwitch[$entityId]??[] as $idx) if(isset($dimFlat[$idx]['hueGroupInstance'])) {$independentSupply=true;break;}
    if ($overrideSwEntity !== null && $entityId === $overrideSwEntity && !$independentSupply) {
        $realState = (bool)$overrideSwState;
    }

    $anyDimVal = 0.0;
    if (!empty($dimBySwitch[$entityId])) {
        foreach ($dimBySwitch[$entityId] as $didx) {
            if(isset($dimFlat[$didx]['hueGroupInstance'])) continue;
            $val = (float)($dimFlat[$didx]['value'] ?? 0);
            if ($overrideDimEntity !== null && isset($dimFlat[$didx]['entityId']) && $dimFlat[$didx]['entityId'] === $overrideDimEntity) {
                $val = (float)$overrideDimValue;
            }
            if ($val > $anyDimVal) $anyDimVal = $val;
        }
    }

    if ($realState || (!$independentSupply && $anyDimVal > 1.0)) {
        $applySwitchByMap($switchRowsByFloor, $swIndexMap, $entityId, true);
    } else {
        $applySwitchByMap($switchRowsByFloor, $swIndexMap, $entityId, false);
        if (!empty($dimBySwitch[$entityId])) {
            foreach ($dimBySwitch[$entityId] as $didx) {
                $applyDimByMap($dimRowsByFloor, $dimIndexMap, (string)$dimFlat[$didx]['entityId'], 0.0);
            }
        }
    }
}

/* Report the local value independently of the requested slider/switch position.
   A successful dispatch alone is not a physical device confirmation. */
if ($actionStatus !== []) {
    $reported = null;
    $format = static fn($v): string => is_bool($v) ? ($v ? 'Ein' : 'Aus') : (string)round((float)$v, 1).' %';
    if ($lastDimEntity !== null) {
        foreach ($dimFlat as $d) {
            if ($d['entityId'] !== $lastDimEntity) continue;
            $reported = asNumber(readVal((int)$d['valueVarId']));
            if ($reported !== null && ($d['isOn'] ?? null) === false) $reported = 0.0;
            break;
        }
    } elseif ($lastSwEntity !== null) {
        foreach ($switchFlat as $sw) {
            if ($sw['entityId'] !== $lastSwEntity) continue;
            $raw = readVal((int)$sw['stateVarId']);
            $reported = $raw === null ? null : asBool($raw);
            break;
        }
    }
    $requested = $actionStatus['requested'];
    $matches = $reported !== null && (is_bool($requested)
        ? $reported === $requested : abs((float)$reported - (float)$requested) <= 0.5);
    $actionStatus['reported'] = $reported;
    $actionStatus['state'] = $matches ? 'local_value_matches' : 'awaiting_feedback';
    $actionStatus['message'] = $actionStatus['title'].': '.($matches
        ? 'Lokaler Wert '.$format($reported)
        : 'Soll '.$format($requested).' · '.($reported === null ? 'Keine Rückmeldung' : 'Lokaler Wert '.$format($reported).' – Rückmeldung abwarten'));
    if($lastSwEntity!==null)foreach($switchFlat as $sw)if($sw['entityId']===$lastSwEntity&&isset($overview112['special122'][(int)$sw['toggleVarId']])){
        $actionStatus['message']=$actionStatus['title'].': Schaltbefehl '.$format($requested).' übermittelt; Status separat.';break;
    }
}

$emitLight('', $actionStatus);
