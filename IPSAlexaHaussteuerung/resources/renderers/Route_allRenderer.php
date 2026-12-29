<?php
/**
 * ============================================================
 * ROUTE_ALL — Zentrale Routenbehandlung (Main, Heizung, Licht, …)
 * ============================================================
 * Änderungsverlauf
 * 2025-11-10: Erste Version: Vereinigt Main-Launch, Heizung, Jalousie, Licht,
 *        Lüftung, Geräte, Bewässerung, Einstellungen in einem Skript. (+ Logging)
 * 2025-11-10: Log-Maskierung entfernt: Payload/Result werden komplett geloggt (keine Token-Ersetzung, kein substr()).
 * 2025-11-10: Robust-Decode: inneres payload (String/Array) wird ausgepackt; rooms/ROOMS/ACTIONS_ENABLED/aplArgs
 *              werden aus JSON-Strings automatisch zu Arrays normalisiert. Ist-Temperatur als formatierter Wert.
 * 2025-11-10: External: externalKey top-level akzeptiert; kontextabhängige Page-ID aus SystemConfiguration
 *              (pageMappings inkl. Energie/Kamera-Fallback) mit dynamischem PageSwitch über Modul-Funktion
 *              und Übergabe ['page'=>$pageId,'wfc'=>$wfcId].
 *
 * Aufruf:
 *   $res = json_decode(IPS_RunScriptWaitEx($S['ROUTE_ALL'], ['payload'=>json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]), true);
 *
 * Erwartetes payload (Auszug):
 *   route: 'main_launch'|'heizung'|'jalousie'|'licht'|'lueftung'|'geraete'|'bewaesserung'|'settings'|'external'
 *   S: ['RENDER_MAIN'=>id,'RENDER_HEIZUNG'=>id,'RENDER_JALOUSIE'=>id,'RENDER_LICHT'=>id,'RENDER_LUEFTUNG'=>id,'RENDER_GERAETE'=>id,'RENDER_BEWAESSERUNG'=>id,'RENDER_SETTINGS'=>id]
 *   V: Variablen-IDs (AUSSEN_TEMP, INFORMATION, MELDUNGEN, DOMAIN_FLAG, SKILL_ACTIVE, StartPage, WfcId,
 *                     pageMappings, EnergiePageId, KameraPageId, ...)
 *   rooms, ROOMS, ACTIONS_ENABLED
 *   args1v,args2v,args3v,args4v, aplSupported, action, device, room, object, alles, number, prozent, power,
 *   aplArgs, skillActive, alexaKey, alexa, baseUrl, source, token, room_raw, szene, externalKey
 *
 * Rückgabe:
 *   JSON: ['ok'=>true, 'route'=>'..', 'data'=>{rendererResult}, 'flags'=>{ setDomainFlag:'', resetDomainFlag:bool, setSkillActive:true|false }, 'aplToken'=>'...']
 */

declare(strict_types=1);

if (!function_exists('iah_external_page_list')) {
    function iah_external_page_list(array $values, string $fallback): array
    {
        $set = [];
        foreach ($values as $value) {
            $val = strtolower(trim((string) $value));
            if ($val === '') {
                continue;
            }
            $set[$val] = true;
        }
        if ($fallback !== '') {
            $key = strtolower($fallback);
            if (!isset($set[$key])) {
                $set[$key] = true;
            }
        }

        return array_keys($set);
    }
}

if (!function_exists('iah_merge_global_room_domains')) {
    /**
     * Ergänzt alle Räume automatisch mit Domains aus dem global-Block des RoomsCatalog.
     * Dadurch lassen sich globale Tabs (z. B. Sicherheit) einmalig pflegen und
     * trotzdem in jedem Raum nutzen, ohne Kopien anlegen zu müssen.
     */
    function iah_merge_global_room_domains(array $rooms): array
    {
        $globalDomains = isset($rooms['global']['domains']) && is_array($rooms['global']['domains'])
            ? $rooms['global']['domains']
            : [];

        if ($globalDomains === []) {
            return $rooms;
        }

        foreach ($rooms as $roomKey => $roomCfg) {
            if ($roomKey === 'global' || !is_array($roomCfg)) {
                continue;
            }

            $domains = isset($roomCfg['domains']) && is_array($roomCfg['domains'])
                ? $roomCfg['domains']
                : [];

            foreach ($globalDomains as $domainKey => $domainCfg) {
                if (!isset($domains[$domainKey])) {
                    $domains[$domainKey] = $domainCfg;
                }
            }

            $rooms[$roomKey]['domains'] = $domains;
        }

        return $rooms;
    }
}

if (!function_exists('iah_build_external_page_catalog')) {
    function iah_build_external_page_catalog(array $rooms, array $pageMappings, array $launchCatalog): array
    {
        $catalog = [];
        $base = [];
        $globalDomains = isset($rooms['global']['domains']) && is_array($rooms['global']['domains'])
            ? $rooms['global']['domains']
            : [];

        if (isset($globalDomains['external_pages']) && is_array($globalDomains['external_pages'])) {
            $base = $globalDomains['external_pages'];
        }
        foreach ($base as $key => $cfg) {
            if (!is_array($cfg)) {
                continue;
            }
            $normKey = strtolower((string) $key);
            if ($normKey === '') {
                continue;
            }
            $catalog[$normKey] = [
                'title'     => (string) ($cfg['title'] ?? ''),
                'logo'      => (string) ($cfg['logo'] ?? ''),
                'pageKey'   => strtolower((string) ($cfg['pageKey'] ?? $normKey)),
                'pageIdVar' => trim((string) ($cfg['pageIdVar'] ?? '')),
                'actions'   => iah_external_page_list((array) ($cfg['actions'] ?? []), $normKey),
                'navs'      => iah_external_page_list((array) ($cfg['navs'] ?? []), $normKey),
            ];
        }

        $tiles = is_array($launchCatalog['tiles'] ?? null) ? $launchCatalog['tiles'] : [];
        $tileMap = [];
        foreach ($tiles as $tile) {
            if (!is_array($tile)) {
                continue;
            }
            $tileId = strtolower((string) ($tile['id'] ?? ''));
            if ($tileId === '') {
                continue;
            }
            $tileMap[$tileId] = $tile;
        }

        foreach ($pageMappings as $key => $entry) {
            $normKey = strtolower((string) $key);
            if ($normKey === '') {
                continue;
            }
            $tile = $tileMap[$normKey] ?? null;
            if (!isset($catalog[$normKey])) {
                $title = (string) ($tile['title'] ?? ($entry['label'] ?? ''));
                if ($title === '') {
                    $title = ucfirst($normKey);
                }
                $logo = (string) ($tile['icon'] ?? '');
                $catalog[$normKey] = [
                    'title'     => $title,
                    'logo'      => $logo,
                    'pageKey'   => $normKey,
                    'pageIdVar' => '',
                    'actions'   => [$normKey],
                    'navs'      => [$normKey],
                ];
            } else {
                if (($catalog[$normKey]['title'] ?? '') === '') {
                    $catalog[$normKey]['title'] = (string) ($tile['title'] ?? ($entry['label'] ?? ucfirst($normKey)));
                }
                if (($catalog[$normKey]['logo'] ?? '') === '' && ($tile['icon'] ?? '') !== '') {
                    $catalog[$normKey]['logo'] = (string) $tile['icon'];
                }
                if (($catalog[$normKey]['pageKey'] ?? '') === '') {
                    $catalog[$normKey]['pageKey'] = $normKey;
                }
                if (!in_array($normKey, $catalog[$normKey]['actions'], true)) {
                    $catalog[$normKey]['actions'][] = $normKey;
                }
                if (!in_array($normKey, $catalog[$normKey]['navs'], true)) {
                    $catalog[$normKey]['navs'][] = $normKey;
                }
            }
        }

        return $catalog;
    }
}

$JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

try {
    // ---- Eingabe lesen ----
    $raw = (string)($_IPS['payload'] ?? '');
    $payload = json_decode($raw, true);

    // Falls doppelt verpackt: { payload: "{...}" } oder { payload: { ... } }
    if (is_array($payload) && array_key_exists('payload', $payload)) {
        $inner = $payload['payload'];
        if (is_string($inner)) {
            $tmp = json_decode($inner, true);
            if (is_array($tmp)) { $payload = $tmp; }
        } elseif (is_array($inner)) {
            $payload = $inner;
        }
    }

    if (!is_array($payload)) {
        IPS_LogMessage('Alexa', 'ROUTE_ALL payload invalid or empty');
        echo json_encode(['ok'=>false,'err'=>'invalid payload'], $JSON);
        return;
    }

    // ---- Primitive Felder ----
    $route          = (string)($payload['route'] ?? '');
    $S              = (array)($payload['S'] ?? []);
    $V              = (array)($payload['V'] ?? []);
    $CFG            = is_array($payload['CFG'] ?? null) ? $payload['CFG'] : [];

    // ---- Collections robust normalisieren (String->JSON->Array) ----
    $norm = static function($v) {
        if (is_string($v)) { $d = json_decode($v, true); return is_array($d) ? $d : []; }
        return is_array($v) ? $v : [];
    };
    $rooms           = iah_merge_global_room_domains($norm($payload['rooms'] ?? []));
    $ROOMS           = iah_merge_global_room_domains($norm($payload['ROOMS'] ?? []));
    $ACTIONS_ENABLED = $norm($payload['ACTIONS_ENABLED'] ?? []);
    $aplArgs         = $norm($payload['aplArgs'] ?? []);
    $roomMap         = (static function (array $ROOMS): array {
        $m = [];
        foreach ($ROOMS as $k => $v) {
            $m[$k] = [(array)($v['synonyms'] ?? []), (string)($v['display'] ?? $k)];
        }
        return $m;
    })($ROOMS);

    $rendererDomainEntries = [];
    if (isset($payload['rendererDomains']) && is_array($payload['rendererDomains'])) {
        $rendererDomainEntries = $payload['rendererDomains'];
    } elseif (is_array($CFG['rendererDomains'] ?? null)) {
        $rendererDomainEntries = $CFG['rendererDomains'];
    }
    $rendererDomainMap = [];
    foreach ($rendererDomainEntries as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $routeKey = strtolower((string)($entry['route'] ?? ''));
        if ($routeKey === '') {
            continue;
        }
        $rendererDomainMap[$routeKey] = $entry;
    }
    $knownStaticRoutes = ['main_launch','heizung','jalousie','licht','lueftung','geraete','bewaesserung','bundesliga','settings','external'];
    $pageMappings = is_array($V['pageMappings'] ?? null) ? $V['pageMappings'] : [];
    $launchCatalog = is_array($CFG['launchCatalog'] ?? null) ? $CFG['launchCatalog'] : [];
    $externalPagesPayload = $payload['externalPages'] ?? null;
    if (is_array($externalPagesPayload)) {
        $externalPages = [];
        foreach ($externalPagesPayload as $key => $cfg) {
            if (!is_array($cfg)) {
                continue;
            }
            $normKey = '';
            if (is_string($key)) {
                $normKey = strtolower($key);
            }
            if ($normKey === '' && isset($cfg['key'])) {
                $normKey = strtolower((string) $cfg['key']);
            }
            if ($normKey === '') {
                continue;
            }
            $externalPages[$normKey] = $cfg;
        }
    } else {
        $externalPages = iah_build_external_page_catalog($ROOMS, $pageMappings, $launchCatalog);
    }

    // Compatible with old/customised Action scripts: bare, configured external
    // routes must reach the same external handler as explicit externalKey.
    $externalRouteKey = strtolower(trim($route));
    if ($externalRouteKey !== '' && !in_array($externalRouteKey, array_merge(
        $knownStaticRoutes, ['main','main_home','einstellungen','test','kacheltest']
    ), true) && !isset($rendererDomainMap[$externalRouteKey])
        && is_array($externalPages[$externalRouteKey] ?? null)) {
        $route = 'external';
        $payload['externalKey'] = $externalRouteKey;
    }

    $args1v         = $payload['args1v'] ?? null;
    $args2v         = $payload['args2v'] ?? null;
    $args3v         = $payload['args3v'] ?? null;

    $aplSupported   = (bool)($payload['aplSupported'] ?? false);
    $action         = (string)($payload['action'] ?? '');
    $device         = (string)($payload['device'] ?? '');
    $room           = (string)($payload['room'] ?? '');
    $object         = (string)($payload['object'] ?? '');
    $alles          = (string)($payload['alles'] ?? '');
    $number         = $payload['number'] ?? null;
    $prozent        = $payload['prozent'] ?? null;
    $power          = $payload['power'] ?? null;
    $skillActive    = (bool)($payload['skillActive'] ?? false);

    $alexaKey       = (string)($payload['alexaKey'] ?? '');
    $alexa          = (string)($payload['alexa'] ?? '');
    $baseUrl        = (string)($payload['baseUrl'] ?? '');
    $source         = (string)($payload['source'] ?? '');
    $token          = (string)($payload['token'] ?? '');
    $room_raw       = (string)($payload['room_raw'] ?? '');
    $szene          = (string)($payload['szene'] ?? '');
    $CFG['diagnosticsInstanceId'] = (int)($V['InstanceID'] ?? 0);

    $mkCid = static function(): string { return substr(hash('crc32b', microtime(true) . mt_rand()), 0, 8); };
    $j = static function(array $a) use($JSON){ return json_encode($a, $JSON); };

    $cid = $mkCid();
    // Niemals Zugangsdaten, Hostnamen oder frei formulierte Nutzereingaben protokollieren.
    IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] entered route='.preg_replace('/[^a-z0-9_-]/i', '', $route)
        .' baseUrlConfigured='.($baseUrl !== '' ? 'yes' : 'no')
        .' tokenConfigured='.($token !== '' ? 'yes' : 'no'));

    $flags = ['setDomainFlag'=>null,'resetDomainFlag'=>false,'setSkillActive'=>null];

    // =============================
    // BUNDESLIGA STATUS (cached module data, read-only)
    // =============================
    if ($route === 'bundesliga') {
        $flags['setDomainFlag'] = 'bundesliga';
        $instanceIds = function_exists('IPS_GetInstanceListByModuleID')
            ? @IPS_GetInstanceListByModuleID('{E4E41370-F6BC-4896-A281-5836F893F7D2}') : [];
        $payloadTable = null;
        $chosen = 0;
        foreach ((array)$instanceIds as $footballId) {
            if ((string)@IPS_GetProperty((int)$footballId, 'LigaSelection') !== 'Liga1') continue;
            $jsonId = @IPS_GetObjectIDByIdent('StandingsJson', (int)$footballId);
            if ($jsonId) {
                $candidate = json_decode((string)GetValueString((int)$jsonId), true);
                if (is_array($candidate) && is_array($candidate['teams'] ?? null)) { $payloadTable = $candidate; $chosen = (int)$footballId; break; }
            }
        }
        $teams = is_array($payloadTable['teams'] ?? null) ? $payloadTable['teams'] : [];
        $updated = strtotime((string)($payloadTable['updatedAt'] ?? ''));
        $fresh = $updated !== false && time() - $updated <= (72 * 60 * 60);
        $rows = [];
        if ($fresh) foreach ($teams as $team) {
            $name = (string)($team['team'] ?? '');
            if ($name === '') continue;
            $bayern = stripos($name, 'Bayern') !== false;
            $rows[] = [
                'type'=>'Container','direction'=>'row','width'=>'100%','paddingLeft'=>'12dp','paddingRight'=>'12dp',
                'paddingTop'=>'8dp','paddingBottom'=>'8dp','alignItems'=>'center','spacing'=>'8dp',
                'backgroundColor'=>$bayern ? '#B20E2B' : '#14253D',
                'items'=>[
                    ['type'=>'Text','text'=>((int)($team['rank'] ?? 0)).'.  '.($bayern ? '★ ' : '').$name,
                        'width'=>'0dp','grow'=>1,'shrink'=>1,'fontSize'=>'20dp','fontWeight'=>$bayern?'bold':'normal','color'=>'#FFFFFF'],
                    ['type'=>'Text','text'=>(int)($team['points'] ?? 0).' Pkt. · '.(int)($team['played'] ?? 0).' Sp. · '
                        .(int)($team['won'] ?? 0).'-'.(int)($team['draw'] ?? 0).'-'.(int)($team['lost'] ?? 0).' · '
                        .(int)($team['goalsFor'] ?? 0).':'.(int)($team['goalsAgainst'] ?? 0).' ('
                        .((int)($team['goalDiff'] ?? 0) > 0 ? '+' : '').(int)($team['goalDiff'] ?? 0).')',
                        'width'=>'50%','textAlign'=>'right','fontSize'=>'16dp','fontWeight'=>'bold','color'=>'#FFFFFF']
                ]
            ];
        }
        if ($fresh && $rows !== []) {
            $rows[] = ['type'=>'Text','text'=>'ALLGEMEINE INFOS · '.count($teams).' Vereine · Saison '
                .(string)($payloadTable['season'] ?? ''),'fontSize'=>'21dp','fontWeight'=>'bold',
                'color'=>'#FFFFFF','paddingTop'=>'16dp','paddingBottom'=>'6dp'];
            foreach ($teams as $team) {
                if (stripos((string)($team['team'] ?? ''), 'Bayern') === false) continue;
                $rows[] = ['type'=>'Text','text'=>'FC Bayern München · Platz '.(int)($team['rank'] ?? 0)
                    .' · '.(int)($team['points'] ?? 0).' Punkte · '.(int)($team['won'] ?? 0).' Siege, '
                    .(int)($team['draw'] ?? 0).' Remis, '.(int)($team['lost'] ?? 0).' Niederlagen',
                    'fontSize'=>'19dp','fontWeight'=>'bold','color'=>'#FFDCE2','paddingTop'=>'7dp','paddingBottom'=>'7dp'];
                break;
            }
            $newsId = $chosen > 0 ? @IPS_GetObjectIDByIdent('BayernNewsJson', $chosen) : false;
            $news = $newsId ? json_decode((string)GetValueString((int)$newsId), true) : [];
            if (is_array($news) && $news !== []) {
                $rows[] = ['type'=>'Text','text'=>'BAYERN · AKTUELLE MELDUNGEN','fontSize'=>'21dp',
                    'fontWeight'=>'bold','color'=>'#FFFFFF','paddingTop'=>'12dp','paddingBottom'=>'4dp'];
                foreach (array_slice($news, 0, 3) as $item) {
                    $title = trim((string)($item['title'] ?? ''));
                    if ($title === '') continue;
                    $rows[] = ['type'=>'Text','text'=>'• '.$title,'fontSize'=>'18dp','color'=>'#F5B8C3',
                        'paddingTop'=>'4dp','paddingBottom'=>'4dp'];
                }
            }
        }
        if (!$fresh || $rows === []) {
            $rows[]=['type'=>'Text','text'=>'Noch keine aktuelle Tabelle verfügbar. Bitte die BundesligaTabelle-Instanz in Symcon aktualisieren.',
                'fontSize'=>'20dp','color'=>'#FFFFFF','padding'=>'16dp'];
        }
        IPS_LogMessage('Alexa', 'BUNDESLIGA.route matched=yes moduleInstances='.count((array)$instanceIds)
            .' tableFound='.($payloadTable !== null ? 'yes' : 'no')
            .' fresh='.($fresh ? 'yes' : 'no')
            .' teams='.count($teams).' aplRows='.count($rows));
        $season = htmlspecialchars((string)($payloadTable['season'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $headline = $season !== '' ? 'Saison '.$season.' · FC Bayern München' : 'FC Bayern München';
        $doc = [
            'type'=>'APL','version'=>'1.4','background'=>'#08172B',
            'mainTemplate'=>['parameters'=>['summary'],'items'=>[[
                'type'=>'Container','width'=>'100vw','height'=>'100vh','paddingLeft'=>'24dp','paddingRight'=>'24dp',
                'paddingTop'=>'18dp','paddingBottom'=>'14dp','items'=>[
                    ['type'=>'Text','text'=>'BUNDESLIGA · FC BAYERN','fontSize'=>'18dp','color'=>'#F5B8C3','letterSpacing'=>'2dp'],
                    ['type'=>'Text','text'=>$headline,'fontSize'=>'34dp','fontWeight'=>'bold','color'=>'#FFFFFF','paddingTop'=>'4dp','paddingBottom'=>'10dp'],
                    ['type'=>'ScrollView','width'=>'100%','height'=>'0dp','grow'=>1,'items'=>[
                        ['type'=>'Container','spacing'=>'5dp','items'=>$rows],
                        ['type'=>'Text','text'=>$fresh?'Tabelle: OpenLigaDB · Stand '.date('d.m.Y H:i',$updated).' Uhr':'Tabelle wird nach dem Modulupdate geladen.',
                            'fontSize'=>'13dp','color'=>'#AFC0D5','paddingTop'=>'10dp']
                    ]]
                ]
            ]]]
        ];
        $dataArr = ['speech'=>'Bundesliga-Tabelle angezeigt.', 'reprompt'=>'Was möchtest du als Nächstes wissen?', 'apl'=>['doc'=>$doc,'ds'=>['summary'=>['title'=>$headline,'text'=>'Aktuelle Tabelle, Punkte und Tore.']]]];
        echo json_encode(['ok'=>true,'route'=>$route,'data'=>$dataArr,'flags'=>$flags,'aplToken'=>'hv-bundesliga'],$JSON);
        return;
    }

    // =============================
    // MAIN LAUNCH
    // =============================
    if ($route === 'main_launch') {
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] → main_launch');
        // heizung-Zweig pro alexaKey robust ermitteln
        $alexaHeizung = [];
        if (isset($rooms[$alexaKey]['heizung']) && is_array($rooms[$alexaKey]['heizung'])) {
            $alexaHeizung = $rooms[$alexaKey]['heizung'];
        }
        $alexaCircuits = array_keys($alexaHeizung);
        $primaryCid    = $alexaCircuits[0] ?? null;
        $alexaIstVarId = null;

        IPS_LogMessage('Alexa', 'primaryCid: ' . $primaryCid);

        if ($primaryCid !== null) {
            $alexaIstVarId = $alexaHeizung[$primaryCid]['ist'] ?? null;
        }

        $data = IPS_RunScriptWaitEx((int)$S['RENDER_MAIN'], [
            'payload' => json_encode([
                'aplSupported'        => $aplSupported,
                'action'              => $action,
                'kuecheIstTemperatur' => $alexaIstVarId,
                'meldungen'           => GetValueString((int)$V['MELDUNGEN']),
                'aussenTemperatur'    => GetValueFormatted((int)$V['AUSSEN_TEMP']),
                'information'         => GetValueString((int)$V['INFORMATION']),
                'args1'               => $args1v,
                'alexa'               => $alexa,
                'baseUrl'             => $baseUrl,
                'source'              => $source,
                'token'               => $token,
                'launchCatalog'       => is_array($CFG['launchCatalog'] ?? null) ? $CFG['launchCatalog'] : [],
            ], $JSON),
        ]);
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] return script='.(int)$S['RENDER_MAIN'].' responseBytes='.(is_string($data) ? strlen($data) : 0));
        if (!$data) {
            IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] render_main failed');
            echo json_encode(['ok'=>false,'route'=>$route,'err'=>'render_main failed'], $JSON);
            return;
        }

        SetValueString((int)$V['DOMAIN_FLAG'], '');
        $flags['setSkillActive'] = true;

        $reprompt = ($skillActive === true || $action === 'zurück' || $args1v === 'zurück')
            ? 'Was noch?'
            : 'Wähle einen Eintrag oder sage einen Befehl!';

        $dataArr = json_decode((string)$data, true);
        if (!is_array($dataArr)) { $dataArr = []; }
        $dataArr['reprompt'] = $dataArr['reprompt'] ?? $reprompt;
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] ok main_launch reprompt='.($dataArr['reprompt'] ?? ''));
        echo json_encode(['ok'=>true,'route'=>$route,'data'=>$dataArr,'flags'=>$flags,'aplToken'=>'hv-main'], $JSON);
        return;
    }

    // =============================
    // HEIZUNG
    // =============================
    if ($route === 'heizung') {
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] → heizung');
        $flags['setDomainFlag'] = 'heizung';
        $data = IPS_RunScriptWaitEx((int)$S['RENDER_HEIZUNG'], [
            'payload' => json_encode([
                'aplSupported'    => $aplSupported,
                'action'          => $action,
                'device'          => $device,
                'room'            => $room,
                'object'          => $object,
                'alles'           => $alles,
                'number'          => $number,
                'args2'           => $args2v,
                'args1'           => $args1v,
                'rooms'           => $rooms,
                'roomMap'         => $roomMap,
                'roomsCatalog'    => $ROOMS,
                'CFG'             => $CFG,
                'ACTIONS_ENABLED' => $ACTIONS_ENABLED,
            ], $JSON),
        ]);
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] heizung result='.($data ? 'ok' : 'null'));
        $dataArr = is_string($data) ? (json_decode($data, true) ?: null) : $data;
        echo json_encode(['ok'=> (bool)$dataArr,'route'=>$route,'data'=>$dataArr,'flags'=>$flags,'aplToken'=>'hv-heizung'], $JSON);
        return;
    }

    // =============================
    // JALOUSIE
    // =============================
    if ($route === 'jalousie') {
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] → jalousie');
        $flags['setDomainFlag'] = 'jalousie';
        $failure='';
        try {
            if(empty($S['RENDER_JALOUSIE']))throw new RuntimeException('missing renderer');
            $data = IPS_RunScriptWaitEx((int)$S['RENDER_JALOUSIE'], [
            'payload' => json_encode([
                'aplSupported'    => $aplSupported,
                'action'          => $action,
                'szene'           => $szene,
                'device'          => $device,
                'room'            => $room,
                'object'          => $object,
                'number'          => $prozent !== null ? null : $number,
                'prozent'         => $prozent,
                'alles'           => $alles,
                'alexa'           => $alexa,
                'roomsCatalog'    => $ROOMS,
                'CFG'             => $CFG,
                'args1'           => $args1v,
                'args2'           => $args2v,
                'ACTIONS_ENABLED' => $ACTIONS_ENABLED,
            ], $JSON),
        ]);
        } catch(Throwable $e) {
            $data=null;
            $failure=empty($S['RENDER_JALOUSIE'])?'missing_renderer':'script_exception';
        }
        $dataArr=is_string($data)?json_decode($data,true):$data;
        if(!is_array($dataArr)||!isset($dataArr['speech'])){
            if($failure==='')$failure=empty($data)?'empty_result':(is_array($dataArr)?'invalid_shape':'invalid_json');
            IPS_LogMessage('Alexa','Render.error '.json_encode(['route'=>'jalousie','reason'=>$failure,
                'script'=>(int)($S['RENDER_JALOUSIE']??0),'bytes'=>is_string($data)?strlen($data):0],$JSON));
            // No retry: a command may already have reached the controller.
            $dataArr=['speech'=>'Die Rückmeldung der Jalousiesteuerung fehlt. Bitte prüfe die Position.',
                'reprompt'=>'','apl'=>null,'endSession'=>false];
        }
        if(!empty($dataArr['resetDomainFlag']))$flags['setDomainFlag']='';
        echo json_encode(['ok'=> (bool)$dataArr,'route'=>$route,'data'=>$dataArr,'flags'=>$flags,'aplToken'=>'hv-jalousie'], $JSON);
        return;
    }

    // =============================
    // LICHT
    // =============================
    if ($route === 'licht') {
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] → licht');
        $flags['setDomainFlag'] = 'licht';
        $data = IPS_RunScriptWaitEx((int)$S['RENDER_LICHT'], [
            'payload' => json_encode([
                'aplSupported'    => $aplSupported,
                'action'          => $action,
                'device'          => $device,
                'room'            => $room,
                'object'          => $object,
                'alles'           => $alles,
                'number'          => ($power ? null : $number),
                'args2'           => $args2v,
                'args1'           => $args1v,
                'rooms'           => $rooms,
                'roomMap'         => $roomMap,
                'roomsCatalog'    => $ROOMS,
                'CFG'             => $CFG,
                'ACTIONS_ENABLED' => $ACTIONS_ENABLED,
                'power'           => $power,
            ], $JSON),
        ]);
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] licht result='.($data ? 'ok' : 'null'));
        $dataArr = is_string($data) ? (json_decode($data, true) ?: null) : $data;
        echo json_encode(['ok'=> (bool)$dataArr,'route'=>$route,'data'=>$dataArr,'flags'=>$flags,'aplToken'=>'hv-licht'], $JSON);
        return;
    }

    // =============================
    // LUEFTUNG
    // =============================
    if ($route === 'lueftung') {
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] → lueftung');
        $flags['setDomainFlag'] = 'lueftung';
        $data = IPS_RunScriptWaitEx((int)$S['RENDER_LUEFTUNG'], [
            'payload' => json_encode([
                'aplSupported'    => $aplSupported,
                'action'          => $action,
                'device'          => $device,
                'room'            => $room,
                'object'          => $object,
                'alles'           => $alles,
                'number'          => ($power ? null : $number),
                'args2'           => $args2v,
                'args1'           => $args1v,
                'rooms'           => $rooms,
                'roomMap'         => $roomMap,
                'roomsCatalog'    => $ROOMS,
                'CFG'             => $CFG,
                'ACTIONS_ENABLED' => $ACTIONS_ENABLED,
                'power'           => $power,
                'aplArgs'         => array_values($aplArgs),
            ], $JSON),
        ]);
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] lueftung result='.($data ? 'ok' : 'null'));
        $dataArr = is_string($data) ? (json_decode($data, true) ?: null) : $data;
        echo json_encode(['ok'=> (bool)$dataArr,'route'=>$route,'data'=>$dataArr,'flags'=>$flags,'aplToken'=>'hv-lueftung'], $JSON);
        return;
    }

    // =============================
    // GERAETE
    // =============================
    if ($route === 'geraete') {
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] → geraete');
        $flags['setDomainFlag'] = 'geraete';
        $data = IPS_RunScriptWaitEx((int)$S['RENDER_GERAETE'], [
            'payload' => json_encode([
                'route'          => $route,
                'aplSupported'    => $aplSupported,
                'action'          => $action,
                'szene'           => $szene,
                'device'          => $device,
                'room'            => $room,
                'object'          => $object,
                'alles'           => $alles,
                'number'          => ($power ? null : $number),
                'args2'           => $args2v,
                'args1'           => $args1v,
                'rooms'           => $rooms,
                'roomMap'         => $roomMap,
                'roomsCatalog'    => $ROOMS,
                'CFG'             => $CFG,
                'ACTIONS_ENABLED' => $ACTIONS_ENABLED,
                'power'           => $power,
            ], $JSON),
        ]);
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] geraete result='.($data ? 'ok' : 'null'));
        $dataArr = is_string($data) ? (json_decode($data, true) ?: null) : $data;
        echo json_encode(['ok'=> (bool)$dataArr,'route'=>$route,'data'=>$dataArr,'flags'=>$flags,'aplToken'=>'hv-geraete'], $JSON);
        return;
    }

    // =============================
    // BEWAESSERUNG
    // =============================
    if ($route === 'bewaesserung') {
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] → bewaesserung');
        $flags['setDomainFlag'] = 'bewaesserung';
        $data = IPS_RunScriptWaitEx((int)$S['RENDER_BEWAESSERUNG'], [
            'payload' => json_encode([
                'route'          => $route,
                'aplSupported'    => $aplSupported,
                'action'          => $action,
                'szene'           => $szene,
                'device'          => $device,
                'room'            => $room,
                'object'          => $object,
                'alles'           => $alles,
                'number'          => ($power ? null : $number),
                'args2'           => $args2v,
                'args1'           => $args1v,
                'rooms'           => $rooms,
                'roomMap'         => $roomMap,
                'roomsCatalog'    => $ROOMS,
                'CFG'             => $CFG,
                'ACTIONS_ENABLED' => $ACTIONS_ENABLED,
                'power'           => $power,
            ], $JSON),
        ]);
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] bewaesserung result='.($data ? 'ok' : 'null'));
        $dataArr = is_string($data) ? (json_decode($data, true) ?: null) : $data;
        echo json_encode(['ok'=> (bool)$dataArr,'route'=>$route,'data'=>$dataArr,'flags'=>$flags,'aplToken'=>'hv-bewaesserung'], $JSON);
        return;
    }

    // =============================
    // SETTINGS
    // =============================
    if ($route === 'settings') {
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] → settings');
        $flags['setDomainFlag'] = 'einstellungen';
        $data = IPS_RunScriptWaitEx((int)$S['RENDER_SETTINGS'], [
            'payload' => json_encode([
                'aplSupported'    => $aplSupported,
                'action'          => $action,
                'device'          => $device,
                'room'            => $room,
                'object'          => $object,
                'alles'           => $alles,
                'number'          => $number,
                'args2'           => $args2v,
                'alexa'           => $alexa,
                'CFG'             => $CFG,
                'ACTIONS_ENABLED' => $ACTIONS_ENABLED,
            ], $JSON),
        ]);
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] settings result='.($data ? 'ok' : 'null'));
        $dataArr = is_string($data) ? (json_decode($data, true) ?: null) : $data;
        echo json_encode(['ok'=> (bool)$dataArr,'route'=>$route,'data'=>$dataArr,'flags'=>$flags,'aplToken'=>'hv-einstellungen'], $JSON);
        return;
    }

    // =============================
    // TESTKANAL – frei fuer kuenftige Funktionen, NICHT die Visu
    // =============================
    if ($route === 'test') {
        IPS_LogMessage('Alexa', 'Test.route reserved');
        echo json_encode([
            'ok' => true,
            'route' => 'test',
            'data' => [
                'speech' => 'Der Testkanal ist bereit. Die Visualisierung öffnest du mit Visu.',
                'reprompt' => '',
                'directives' => []
            ],
            'flags' => $flags,
            'aplToken' => 'hv-test'
        ], $JSON);
        return;
    }

    // =============================
    // =============================
    // KACHELTEST (getrennt von Kamera/Energie/WebFront)
    // =============================
    if ($route === 'kacheltest') {
        // Die Bestandsinstallation laedt die Alexa-Konfiguration teils aus
        // einem benutzerdefinierten SystemConfiguration-Skript. Dieses kann
        // neue Modul-Properties noch NICHT im V-Payload enthalten.
        // Daher direkt von der tatsaechlichen Modulinstanz lesen.
        $tileTestInstanceId = (int)($V['InstanceID'] ?? 0);
        $tileTestEnabled = (bool)($V['TileTestEnabled'] ?? false);
        $tileVisId = max(0, (int)($V['TileTestVisualizationId'] ?? 0));
        $tileStorageCompat = false;
        $tileBootstrapMode = 'url';
        $tileAutoLoginEnabled = false;
        $tileFastStart = true;
        $tileTiming = false;
        $visuDebug = false;
        $tileAutoLoginPassword = '';
        $tileSettingsSource = 'payload';
        if ($tileTestInstanceId > 0 && function_exists('IPS_GetProperty') && IPS_InstanceExists($tileTestInstanceId)) {
            try {
                $tileTestEnabled = (bool)IPS_GetProperty($tileTestInstanceId, 'TileTestEnabled');
                $tileVisId = max(0, (int)IPS_GetProperty($tileTestInstanceId, 'TileTestVisualizationId'));
                $tileStorageCompat = (bool)IPS_GetProperty($tileTestInstanceId, 'TileTestStorageCompat');
                $configuredMode = (string)IPS_GetProperty($tileTestInstanceId, 'TileTestBootstrapMode');
                $tileBootstrapMode = in_array($configuredMode, ['url', 'srcdoc'], true)
                    ? $configuredMode : 'url';
                $tileAutoLoginEnabled = (bool)IPS_GetProperty($tileTestInstanceId, 'TileAutoLoginEnabled');
                $tileFastStart = (bool)IPS_GetProperty($tileTestInstanceId, 'TileFastBootstrapEnabled');
                $visuDebug = (bool)IPS_GetProperty($tileTestInstanceId, 'VisuDebugEnabled');
                $tileTiming = $visuDebug;
                $tileAutoLoginPassword = (string)IPS_GetProperty($tileTestInstanceId, 'TileAutoLoginPassword');
                $tileSettingsSource = 'instance';
            } catch (Throwable $e) {
                IPS_LogMessage('Alexa', 'TileTest.settingsError ' . get_class($e));
            }
        }
        IPS_LogMessage('Alexa', 'TileTest.settings ' . $j([
            'source' => $tileSettingsSource,
            'enabled' => $tileTestEnabled,
            'visualizationSelected' => $tileVisId > 0,
            'storageCompatibilityTest' => $tileStorageCompat,
            'bootstrapMode' => $tileStorageCompat ? $tileBootstrapMode : 'off',
            'fastStart' => $tileFastStart, 'timing' => $tileTiming,
            'visuDebug' => $visuDebug,
            'autoLoginReady' => $tileAutoLoginEnabled && $tileAutoLoginPassword !== ''
                && $tileStorageCompat && $tileBootstrapMode === 'url' && $tileVisId > 0
        ]));
        if (!$tileTestEnabled) {
            IPS_LogMessage('Alexa', 'TileTest.disabled');
            echo json_encode([
                'ok' => true, 'route' => 'kacheltest',
                'data' => ['speech' => 'Der Kachelvisualisierung-Testmodus ist deaktiviert.',
                    'reprompt' => 'Welche Ansicht möchtest du öffnen?'],
                'flags' => $flags, 'aplToken' => 'hv-tile-test'
            ], $JSON);
            return;
        }
        // IP-Symcon 7+ Kachelvisualisierung liegt beim alten
        // WebFront-Standard unter /tile/. 0 = Visualisierungsauswahl.
        $tileTestUrl = rtrim($baseUrl, '/') . '/tile/';
        if ($tileVisId > 0) {
            $tileTestUrl .= '#' . $tileVisId;
        }
        // Ausschliesslich testweise aufrufen. Keine alte WebFront-Seite
        // umschalten, keinen gespeicherten Passwort-Parameter anhaengen.
        $externalPages['kacheltest'] = [
            'title' => 'IP-Symcon Visu',
            'logo' => '', 'actions' => [], 'navs' => []
        ];
        $pageMappings['kacheltest'] = [
            'type' => 'external_url',
            'value' => $tileTestUrl
        ];
        $payload['externalKey'] = 'kacheltest';
        $payload['tileStorageCompat'] = $tileStorageCompat;
        $payload['tileBootstrapMode'] = $tileBootstrapMode;
        $payload['tileFastStart'] = $tileFastStart;
        $payload['tileTiming'] = $tileTiming;
        $payload['visuDebug'] = $visuDebug;
        // Kurzlebiges, signiertes Startticket. Passwort niemals an URL,
        // externe Payloads oder den Alexa-Logbuffer uebergeben.
        $payload['tileAutoLoginTicket'] = '';
        $payload['tileAutoLoginVisId'] = 0;
        if ($tileAutoLoginEnabled && $tileAutoLoginPassword !== ''
            && $tileStorageCompat && $tileBootstrapMode === 'url'
            && $tileVisId > 0 && $tileTestInstanceId > 0 && $token !== '') {
            $expires = time() + 120;
            $nonce = bin2hex(random_bytes(16));
            $key = hash('sha256', $tileAutoLoginPassword . "\0" . $token, true);
            $sig = hash_hmac('sha256',
                $tileTestInstanceId . '|' . $tileVisId . '|' . $expires . '|' . $nonce,
                $key);
            $payload['tileAutoLoginTicket'] = $expires . '.' . $nonce . '.' . $sig;
            $payload['tileAutoLoginVisId'] = $tileVisId;
        }
        unset($tileAutoLoginPassword);
        IPS_LogMessage('Alexa', 'TileTest.start ' . $j([
            'target' => 'tile_visualization',
            'tilePath' => '/tile/',
            'selectedInstance' => $tileVisId > 0,
            'targetHttps' => strtolower((string)parse_url($tileTestUrl, PHP_URL_SCHEME)) === 'https'
        ]));
        $route = 'external';
    }

    // =============================
    // EXTERNAL
    // =============================
    if ($route === 'external') {
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] → external');

        // externalKey robust lesen (top-level ODER aus V)
        $externalKey = (string)($payload['externalKey'] ?? ($V['externalKey'] ?? ''));
        $cfg         = is_array($externalPages[$externalKey] ?? null) ? $externalPages[$externalKey] : [];

        $passwort    = (string)($V['Passwort'] ?? '');
        $startPage   = (string)($V['StartPage'] ?? '');
        $wfcId       = (int)   ($V['WfcId'] ?? 0);
        $instanceId  = (int)   ($V['InstanceID'] ?? 0);
        $pageEntry = is_array($pageMappings[$externalKey] ?? null) ? $pageMappings[$externalKey] : null;
        $pageKeyOverride = strtolower((string)($cfg['pageKey'] ?? ''));
        if ($pageEntry === null && $pageKeyOverride !== '') {
            $pageEntry = is_array($pageMappings[$pageKeyOverride] ?? null) ? $pageMappings[$pageKeyOverride] : null;
        }
        $legacyVar = trim((string)($cfg['pageIdVar'] ?? ''));
        if ($pageEntry === null && $legacyVar !== '') {
            $legacyValue = trim((string)($V[$legacyVar] ?? ''));
            if ($legacyValue !== '') {
                $pageEntry = ['type' => 'wfc_item', 'value' => $legacyValue];
            }
        }
        if ($pageEntry === null && in_array($externalKey, ['energie', 'kamera'], true)) {
            $legacyKey = $externalKey === 'energie' ? 'EnergiePageId' : 'KameraPageId';
            $legacyValue = trim((string)($V[$legacyKey] ?? ''));
            if ($legacyValue !== '') {
                $pageEntry = ['type' => 'wfc_item', 'value' => $legacyValue];
            }
        }

        $pageType  = (string)($pageEntry['type'] ?? '');
        $pageValue = trim((string)($pageEntry['value'] ?? ''));
        if ($pageType === '') {
            $pageType = 'wfc_item';
        }
        $isExternalUrl = $pageType === 'external_url';
        if ($pageValue === '') {
            $pageEntry = null;
        }
        $pageId = $isExternalUrl ? '' : (string) $pageValue;

        // Debug-Logging
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] external.debug ' . $j([
            'externalKey'=>$externalKey,
            'cfg.keys'=>array_keys($cfg),
            'wfcId'=>$wfcId,
            'instanceId'=>$instanceId,
            'pageType'=>$pageType,
            'pageValueConfigured'=>$pageValue !== '',
            'baseUrl'=>$baseUrl !== '' ? '(set)' : '(empty)',
            'token'=>$token !== '' ? '(set)' : '(empty)'
        ]));

        if ($externalKey === '' || $cfg === []) {
            IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] external.error missing config for key');
            echo json_encode(['ok'=>false,'route'=>$route,'err'=>'missing external config'], $JSON);
            return;
        }
        if ($pageEntry === null) {
            IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] external.error missing page mapping');
            echo json_encode(['ok'=>false,'route'=>$route,'err'=>'missing page mapping'], $JSON);
            return;
        }

        $tileBase = $isExternalUrl
            ? $pageValue
            : rtrim($baseUrl, '/').'/?password='.$passwort.$startPage;
        $logoFile = (string)($cfg['logo'] ?? '');
        $titleTxt = (string)($cfg['title'] ?? $externalKey);
        $logoUrl  = $logoFile !== '' ? (rtrim($baseUrl,'/').'/hook/icons?'.http_build_query([
            'f'=>$logoFile,'token'=>$token,'v'=>time()
        ], '', '&', PHP_QUERY_RFC3986)) : null;

        // Kamera/Energie verwenden eine eigenstaendige Diagnose-Shell mit
        // Browser-Rueckmeldung. Andere externe Seiten bleiben unveraendert.
        $shellFile = in_array($externalKey, ['kamera', 'energie', 'kacheltest'], true)
            ? 'alexa-diagnostic-shell.html' : 'alexa-shell.html';
        $shellUrl = rtrim($baseUrl,'/').'/hook/iah-alexa-shell?'.http_build_query([
            'f'     => $shellFile,
            'i'     => $instanceId,
            'route' => $externalKey,
            'token' => $token,
            'title' => $titleTxt,
            'src'   => $tileBase,
            'compat' => ($externalKey === 'kacheltest' && !empty($payload['tileStorageCompat'])) ? '1' : '0',
            'boot' => ($externalKey === 'kacheltest' && !empty($payload['tileStorageCompat'])
                && ($payload['tileBootstrapMode'] ?? 'url') === 'url') ? 'url' : 'srcdoc',
            'logo'  => $logoUrl,
            'authTicket' => $externalKey === 'kacheltest'
                ? (string)($payload['tileAutoLoginTicket'] ?? '') : '',
            'authVis' => $externalKey === 'kacheltest'
                ? (int)($payload['tileAutoLoginVisId'] ?? 0) : 0,
            'deviceKey' => ($externalKey === 'kacheltest'
                && preg_match('/^[a-f0-9]{32}$/D', (string)($payload['htmlDeviceKey'] ?? '')))
                ? (string)$payload['htmlDeviceKey'] : '',
            'perf' => ($externalKey === 'kacheltest' && !empty($payload['tileTiming'])) ? '1' : '0',
            'debug' => ($externalKey === 'kacheltest' && !empty($payload['visuDebug'])) ? '1' : '0',
        ], '', '&', PHP_QUERY_RFC3986);

        // URLs enthalten ggf. WFC-Passwort oder Hook-Token als Query-Parameter.
        // Nur Existenz anzeigen, niemals vollständige URLs protokollieren.
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] external.urls ' . $j([
            'tileBaseConfigured'=>$tileBase !== '',
            'logoConfigured'=>$logoUrl !== null,
            'shellConfigured'=>$shellUrl !== ''
        ]));

        // Delayed PageSwitch direkt über Modul-Instanz anstoßen
        if (!$isExternalUrl && $instanceId > 0 && $pageId !== '' && $wfcId > 0) {
            IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] external.delay dispatch ' . $j([
                'instanceId'=>$instanceId,
                'args'=>['page'=>$pageId,'wfc'=>$wfcId]
            ]));
            if (function_exists('IAH_TriggerPageSwitch')) {
                try {
                    IAH_TriggerPageSwitch($instanceId, (string)$pageId, (int)$wfcId);
                    IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] external.delay dispatched ok=true');
                } catch (Throwable $e) {
                    IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] external.delay error type='.get_class($e));
                }
            } else {
                IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] external.delay missing module function IAH_TriggerPageSwitch');
            }
        } else {
            IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] external.delay skipped (missing params)');
        }

        // HTML/SSL/iframe-Diagnose ASYNCHRON starten (Alexa-Antwort nicht blockieren).
        // Ausschliesslich konfigurierten HTTPS-Endpunkt pruefen.
        $probeId=0;
        if ($instanceId>0 && function_exists('IPS_GetObjectIDByIdent')) {
            $helperParent=(int)@IPS_GetObjectIDByIdent('iahHelper',$instanceId);
            if($helperParent>0)$probeId=(int)@IPS_GetObjectIDByIdent('externalHtmlProbeScript',$helperParent);
        }
        IPS_LogMessage('Alexa','ExternalHTML.prepare '.$j([
            'routeKey'=>$externalKey,'pageType'=>$pageType,
            'mappingAvailable'=>$pageEntry!==null,
            'shellConfigured'=>$shellUrl!=='',
            'shellHttps'=>strtolower((string)parse_url($shellUrl,PHP_URL_SCHEME))==='https',
            'targetHttps'=>strtolower((string)parse_url($tileBase,PHP_URL_SCHEME))==='https',
            'diagnosticScriptFound'=>$probeId>0,
            'htmlSupported'=>$payload['htmlSupported']??null,
            'aplSupported'=>$aplSupported
        ]));
        // Bisher startete bei jedem Tile-Test gleichzeitig eine zusaetzliche
        // externe HTTPS-Probe mit 2 HTTP-Requests. Die echten Browser-
        // Diagnoseevents bleiben aktiv; die Probe nur im Fast-Mode weglassen.
        $skipTileProbe = $externalKey === 'kacheltest' &&
            !empty($payload['tileFastStart']);
        if($probeId>0 && function_exists('IPS_RunScriptEx') && !$skipTileProbe) {
            $probePayload=[
                'instanceId'=>$instanceId,'externalKey'=>$externalKey,'pageType'=>$pageType,
                'baseUrl'=>$baseUrl,'shellUrl'=>(string)$shellUrl,'targetUrl'=>$tileBase,
                'localShell'=>IPS_GetKernelDir().'user'.DIRECTORY_SEPARATOR.'icons'.DIRECTORY_SEPARATOR.$shellFile,
                'htmlSupported'=>$payload['htmlSupported']??null,
                'aplSupported'=>$aplSupported
            ];
            try{
                $started=IPS_RunScriptEx($probeId,[
                    'iahHtmlDiagRequest'=>json_encode($probePayload,JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_SLASHES)
                ]);
                IPS_LogMessage('Alexa','ExternalHTML.probeQueued '.($started?'yes':'no'));
            }catch(Throwable $e){
                IPS_LogMessage('Alexa','ExternalHTML.probeDispatchError '.get_class($e));
            }
        }elseif($skipTileProbe){
            IPS_LogMessage('Alexa','ExternalHTML.probeSkipped tile_fast_mode');
        }else{
            IPS_LogMessage('Alexa','ExternalHTML.probeNotInstalled – Modulinstanz nach Update uebernehmen');
        }
        IPS_LogMessage('Alexa','ExternalHTML.directive '.$j([
            'type'=>'Alexa.Presentation.HTML.Start',
            'uriScheme'=>strtolower((string)parse_url($shellUrl,PHP_URL_SCHEME)),
            'timeoutSeconds'=>300,'responseSpeechEmpty'=>true
        ]));

        // HTML.Start zurückgeben
        $directives = [[
            'type'          => 'Alexa.Presentation.HTML.Start',
            'request'       => ['uri'=>$shellUrl, 'method'=>'GET'],
            'configuration' => ['timeoutInSeconds'=>300]
        ]];

        $flags['setSkillActive'] = true;

        echo json_encode([
            'ok'       => true,
            'route'    => $route,
            'data'     => ['speech'=>'', 'reprompt'=>'', 'directives'=>$directives],
            'flags'    => $flags,
            'aplToken' => 'hv-external'
        ], $JSON);
        return;
    }

    $routeKey = strtolower($route);
    if ($routeKey !== '' && isset($rendererDomainMap[$routeKey]) && !in_array($routeKey, $knownStaticRoutes, true)) {
        $entry = $rendererDomainMap[$routeKey];
        $roomDomain = strtolower((string)($entry['roomDomain'] ?? 'devices'));
        $rendererKey = ($roomDomain === 'sprinkler') ? 'RENDER_BEWAESSERUNG' : 'RENDER_GERAETE';
        $rendererId = (int)($S[$rendererKey] ?? 0);
        if ($rendererId > 0) {
            IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] → dynamic route '.$routeKey.' via '.$rendererKey);
            $flags['setDomainFlag'] = $routeKey;
            $rendererPayload = [
                'route'          => $route,
                'aplSupported'   => $aplSupported,
                'action'         => $action,
                'szene'          => $szene,
                'device'         => $device,
                'room'           => $room,
                'object'         => $object,
                'alles'          => $alles,
                'number'         => ($power ? null : $number),
                'args2'          => $args2v,
                'args1'          => $args1v,
                'rooms'          => $rooms,
                'roomMap'        => $roomMap,
                'roomsCatalog'   => $ROOMS,
                'CFG'            => $CFG,
                'ACTIONS_ENABLED'=> $ACTIONS_ENABLED,
                'power'          => $power,
            ];
            $data = IPS_RunScriptWaitEx($rendererId, [
                'payload' => json_encode($rendererPayload, $JSON),
            ]);
            IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] dynamic '.$routeKey.' result='.($data ? 'ok' : 'null'));
            $dataArr = is_string($data) ? (json_decode($data, true) ?: null) : $data;
            $aplToken = (string)($entry['aplToken'] ?? '');
            if ($aplToken === '') {
                $slug = preg_replace('/[^a-z0-9]+/i', '', $routeKey);
                $aplToken = $slug !== '' ? ('hv-' . strtolower($slug)) : 'hv-main';
            }
            echo json_encode(['ok'=>(bool)$dataArr,'route'=>$route,'data'=>$dataArr,'flags'=>$flags,'aplToken'=>$aplToken], $JSON);
            return;
        }
        IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] dynamic route '.$routeKey.' missing renderer script');
    }

    // Unbekannte Route
    $safeRoute = preg_match('/^[a-z0-9_-]{1,64}$/D', $route) ? $route : 'unknown';
    IPS_LogMessage('Alexa', 'ROUTE_ALL['.$cid.'] unknown route: '.$safeRoute);
    echo json_encode(['ok'=>false,'err'=>'unknown route: '.$safeRoute], $JSON);
} catch (Throwable $e) {
    IPS_LogMessage('Alexa', 'ROUTE_ALL error type='.get_class($e));
    echo json_encode(['ok'=>false,'err'=>'internal renderer error'], $JSON);
}
