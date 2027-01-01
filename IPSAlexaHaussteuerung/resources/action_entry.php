<?php
/**
 * ============================================================
 * ALEXA ACTION SCRIPT — Routing Heizung / Jalousie / Licht / Lüftung / Geräte
 * ============================================================
 *
 *
 * Änderungsverlauf
 * 2025-12-08: Slot-IDs aus Resolutions bevorzugt (Action/Device/Room/Szene/Object/Alles); "wer bist du" über Action-ID "werbistdu".
 * 2025-11-11: Schlank-Refactor (CoreHelpers)
 * - Slot-Zugriffe über CoreHelpers:getSlot()
 * - APL-Args über CoreHelpers:parseAplArgs()
 * - Raumauflösung über CoreHelpers:room_key_by_spoken()
 * - Domain-Erkennung aus APL-Args über CoreHelpers:domainFromAplArgs()
 * - Tabs-Fallback über CoreHelpers:fallbackTabDomain() + findTabId/buildTabsCache
 * - Nummernextraktion über CoreHelpers:extractNumberOnly()/maybeMergeDecimalFromPercent()
 * - Lokale Helper entfernt, Logging/Routes unverändert
 *
 * 2025-11-10: Router-Refactor
 * - Alles durch ROUTE_ALL geleitet (kein Direkt-Render mehr)
 * - EXTERNAL PAGES Block ersetzt durch Route-Markierung 'external'
 * - HTML.Back-Handler setzt nur $__route='main_launch'
 * - Tabellen-Router statt if/elseif-Kaskade
 * - Doppelte/undefinierte Variablen aufgeräumt (mkCid nur 1x; maskToken/ hitApl/ settingsCall/ nav definiert)
 * - Lazy rooms-Bau nur wenn benötigt
 * - Device-Tabs Matching mit Cache
 * - Logging-Wrapper mit LOG_LEVEL
 *
 * 2025-11-11: Code-Hygiene
 * - Konstanten für 'pendingStage'-Werte (z.B. $STAGE_AWAIT_NAME)
 * - str_starts_with() statt strpos()===0 für Prefix-Prüfungen
 * - @-Fehlerunterdrückung bei RequestAction entfernt
 *
 * 2025-11-11: Refactor
 * - Device-Map-Helfer (dm_...) in 'AlexaHelpers_DeviceMap.php' ausgelagert.
 *
 * 2025-11-11: Anpassung
 * - Lade-Pfad für Helfer-Skript an Config angepasst (liest $V['DeviceMap'] statt $S['DEVICE_MAP_HELPERS'])
 */

const IAH_MODULE_GUID = '{F528D4D0-5729-4315-AE88-9BBABDBD0392}';

function gr_match_who_are_you(string $rawAction, string $rawText): bool
{
    // Alle erlaubten Phrasen
    $phrases = [
        'wer bist du',
        'was bist du',
        'wer seid ihr',
        'wer genau bist du',
        'wer bist du eigentlich',
        'wie heißt du',
        'wie heisst du',
        'sage mir deinen namen',
        'mit wem spreche ich',
        'in welchem raum bin ich',
    ];

    // Alles, was wir prüfen wollen: Slot-Inhalt + evtl. Rohtext
    $candidates = [];

    $actionId = mb_strtolower(trim($rawAction));
    if ($actionId !== '') {
        $candidates[] = $actionId;
    }

    $text = mb_strtolower(trim($rawText));
    if ($text !== '') {
        $candidates[] = $text;
    }

    // 1. ID-Pfad: Slot-ID "werbistdu" (oder Varianten)
    foreach ($candidates as $c) {
        if ($c === 'werbistdu') {
            return true;
        }
    }

    // 2. Fallback: exakte Phrasen („wer bist du“, …)
    foreach ($candidates as $c) {
        if (in_array($c, $phrases, true)) {
            return true;
        }
    }

    return false;
}

function gr_match_who_are_your_creator(string $rawAction, string $rawText): bool
{
    $text = mb_strtolower(trim($rawText !== '' ? $rawText : $rawAction));
    $phrases = [
        'wer ist dein erfinder',
        'wer ist dein programmierer',
        'wer hat dich erfunden',
        'wer hat dich programmiert',
        'wer hat dich erschaffen',
        'wer ist andreas',
        'kennst du andreas',
        'wer andreas',
        'wer dein erfinder',
    ];
    return $text !== '' && in_array($text, $phrases, true);
}

function gr_match_who_are_andrea(string $rawAction, string $rawText): bool
{
    $text = mb_strtolower(trim($rawText !== '' ? $rawText : $rawAction));
    $phrases = [
        'wer ist andrea',
        'kennst du andrea',
        'wer andrea',
        'wer seine frau',
    ];
    return $text !== '' && in_array($text, $phrases, true);
}

function gr_match_maehroboter(string $rawAction, string $rawText): bool
{
    $text = mb_strtolower(trim($rawText !== '' ? $rawText : $rawAction));
    $phrases = [
        'mähroboter',
        'vox',
        'wrox',
    ];
    return $text !== '' && in_array($text, $phrases, true);
}

function gr_norm_text(string $value): string
{
    $text = mb_strtolower(trim($value), 'UTF-8');
    $text = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $text);
    $text = preg_replace('/\s+/u', ' ', $text);
    return trim((string)$text);
}

function gr_is_slot_id(string $value): bool
{
    $value = trim($value);
    return $value !== '' && (
        preg_match('/^[a-f0-9]{32}$/i', $value) === 1 ||
        str_starts_with($value, 'amzn1.')
    );
}

function gr_roborock_triggers(): array
{
    return [
        'roborock',
        'staubsaugen',
        'saugen',
    ];
}

function gr_roborock_room_map(): array
{
    return [
        'obergeschoss' => 'obergeschoss',
        'ober geschoss' => 'obergeschoss',
        'og' => 'obergeschoss',
        'oben' => 'obergeschoss',

        'erdgeschoss' => 'erdgeschoss',
        'erd geschoss' => 'erdgeschoss',
        'eg' => 'erdgeschoss',
        'unten' => 'erdgeschoss',
        'untergeschoss' => 'erdgeschoss',
        'unter geschoss' => 'erdgeschoss',
    ];
}

function gr_text_contains_word(string $text, string $word): bool
{
    $text = gr_norm_text($text);
    $word = gr_norm_text($word);

    if ($text === '' || $word === '') {
        return false;
    }

    return preg_match('/(?<![a-z0-9])' . preg_quote($word, '/') . '(?![a-z0-9])/u', $text) === 1;
}

function gr_extract_roborock_room(array $candidates): string
{
    $roomMap = gr_roborock_room_map();
    uksort($roomMap, static fn($a, $b) => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));

    foreach ($candidates as $candidate) {
        $text = gr_norm_text((string)$candidate);

        if ($text === '' || gr_is_slot_id($text)) {
            continue;
        }

        foreach ($roomMap as $alias => $roomKey) {
            if (gr_text_contains_word($text, $alias)) {
                return $roomKey;
            }
        }
    }

    $removeWords = array_merge(
        gr_roborock_triggers(),
        [
            'bitte',
            'starte',
            'starten',
            'beginne',
            'beginnen',
            'reinigung',
            'reinigen',
            'reinige',
            'putzen',
            'im',
            'in',
            'den',
            'dem',
            'der',
            'die',
            'das',
            'zu',
            'auf',
        ]
    );

    foreach ($candidates as $candidate) {
        $text = gr_norm_text((string)$candidate);

        if ($text === '' || gr_is_slot_id($text)) {
            continue;
        }

        foreach ($removeWords as $word) {
            $text = preg_replace('/(?<![a-z0-9])' . preg_quote(gr_norm_text($word), '/') . '(?![a-z0-9])/u', ' ', $text);
        }

        $text = trim(preg_replace('/\s+/u', ' ', (string)$text));

        if ($text !== '' && !gr_is_slot_id($text)) {
            return $text;
        }
    }

    return '';
}

function gr_parse_roborock(array $rawSlots, array $rawSlotValues, string $rawText, string $room, string $roomRaw): array
{
    $candidates = [
        $rawText,
        $room,
        $roomRaw,
        $rawSlots['a'] ?? '',
        $rawSlots['d'] ?? '',
        $rawSlots['r'] ?? '',
        $rawSlots['o'] ?? '',
        $rawSlots['al'] ?? '',
        $rawSlots['s'] ?? '',
        $rawSlotValues['a'] ?? '',
        $rawSlotValues['d'] ?? '',
        $rawSlotValues['r'] ?? '',
        $rawSlotValues['o'] ?? '',
        $rawSlotValues['al'] ?? '',
        $rawSlotValues['s'] ?? '',
    ];

    $matched = false;

    foreach ($candidates as $candidate) {
        $text = gr_norm_text((string)$candidate);

        if ($text === '' || gr_is_slot_id($text)) {
            continue;
        }

        foreach (gr_roborock_triggers() as $trigger) {
            if (gr_text_contains_word($text, $trigger)) {
                $matched = true;
                break 2;
            }
        }
    }

    if (!$matched) {
        return [
            'matched' => false,
            'room' => '',
        ];
    }

    return [
        'matched' => true,
        'room' => gr_extract_roborock_room($candidates),
    ];
}

function iah_get_instance_id(): int
{
    $self = (int) ($_IPS['SELF'] ?? 0);
    $instanceId = iah_resolve_instance_from_object($self);
    if ($instanceId > 0) {
        return $instanceId;
    }

    $fallback = iah_find_instance_via_config_script();
    if ($fallback > 0) {
        return $fallback;
    }

    return 0;
}

function iah_resolve_instance_from_object(int $objectId): int
{
    while ($objectId > 0) {
        $parent = (int) @IPS_GetParent($objectId);
        if ($parent <= 0) {
            return 0;
        }
        if (IPS_InstanceExists($parent)) {
            return $parent;
        }
        $objectId = $parent;
    }

    return 0;
}

function iah_find_instance_via_config_script(): int
{
    if (!function_exists('IPS_GetInstanceListByModuleID')) {
        return 0;
    }

    $instances = @IPS_GetInstanceListByModuleID(IAH_MODULE_GUID);
    if (!is_array($instances) || $instances === []) {
        return 0;
    }

    foreach ($instances as $instanceId) {
        $props = iah_get_instance_properties((int) $instanceId);
        $configScript = (int) ($props['SystemConfigScriptId'] ?? 0);
        if ($configScript > 0 && IPS_ScriptExists($configScript)) {
            return (int) $instanceId;
        }
    }

    return 0;
}

function iah_get_instance_properties(int $instanceId): array
{
    if ($instanceId <= 0) {
        return [];
    }
    $rawConfig = IPS_GetConfiguration($instanceId);
    $props = json_decode((string) $rawConfig, true);
    return is_array($props) ? $props : [];
}

/**
 * Ergänzt alle Räume automatisch mit Domains aus dem global-Block des RoomsCatalog.
 * So lassen sich global gepflegte Tabs (z. B. Sicherheit/Bienen) ohne Duplikate
 * in jedem Raum nutzen.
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

function iah_renderer_domain_defaults_map(): array
{
    return [
        'geraete' => [
            'logName'     => 'Geraete',
            'roomDomain'  => 'devices',
            'title'       => 'Geräte',
            'speechEmpty' => 'Keine Geräte im RoomsCatalog konfiguriert.',
            'aplDoc'      => 'doc://alexa/apl/documents/Geraete',
            'aplToken'    => 'hv-geraete',
        ],
        'bewaesserung' => [
            'logName'     => 'Bewaesserung',
            'roomDomain'  => 'sprinkler',
            'title'       => 'Bewässerung',
            'speechEmpty' => 'Keine Bewässerung im RoomsCatalog konfiguriert.',
            'aplDoc'      => 'doc://alexa/apl/documents/Bewaesserung',
            'aplToken'    => 'hv-bewaesserung',
        ],
    ];
}

function iah_renderer_domain_base(string $route): array
{
    $normalized = strtolower($route);
    $title = $normalized !== '' ? ucfirst($normalized) : 'Renderer';
    $tokenSlug = preg_replace('/[^a-z0-9]+/i', '', $normalized);
    if ($tokenSlug === '') {
        $tokenSlug = 'renderer';
    }

    return [
        'route'        => $normalized,
        'logName'      => $title,
        'roomDomain'   => 'devices',
        'title'        => $title,
        'subtitle'     => 'Steckdosen & mehr',
        'speechEmpty'  => 'Keine Einträge im RoomsCatalog konfiguriert.',
        'aplDoc'       => 'doc://alexa/apl/documents/' . $title,
        'aplToken'     => 'hv-' . $tokenSlug,
        'toggleVarKey' => $normalized . '_toggle',
    ];
}

function iah_launch_catalog_defaults(): array
{
    static $defaults = null;
    if ($defaults === null) {
        $file = __DIR__ . '/helpers/LaunchCatalogDefaults.php';
        $data = @include $file;
        if (is_array($data)) {
            $defaults = $data;
        } else {
            $defaults = [
                'title' => 'HAUS VISUALISIERUNG',
                'subtitleTemplate' => 'Raumname: {{alexa}}',
                'footerText' => 'Wähle eine Kachel.',
                'logo' => 'Logo.png',
                'homeIcon' => 'HomeIcon.png',
                'headerIcon' => 'Icon.png',
                'tiles' => [],
            ];
        }
    }

    return $defaults;
}

function iah_build_launch_catalog(array $props): array
{
    $defaults = iah_launch_catalog_defaults();
    $raw = json_decode((string) ($props['LaunchCatalog'] ?? '[]'), true);
    $tiles = [];
    if (is_array($raw)) {
        foreach ($raw as $entry) {
            $tile = iah_sanitize_launch_tile($entry);
            if ($tile !== null) {
                $tiles[] = $tile;
            }
        }
    }
    if ($tiles === []) {
        $tiles = (array)($defaults['tiles'] ?? []);
    }

    // Fehlende Kacheln für konfigurierte PageMappings automatisch ergänzen
    $tileIds = [];
    foreach ($tiles as $tileEntry) {
        if (!is_array($tileEntry)) {
            continue;
        }
        $id = strtolower((string) ($tileEntry['id'] ?? ''));
        if ($id === '') {
            continue;
        }
        $tileIds[$id] = true;
    }

    foreach (iah_build_page_mappings($props) as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $key = strtolower((string) ($entry['key'] ?? ''));
        if ($key === '' || isset($tileIds[$key])) {
            continue;
        }

        $label = trim((string) ($entry['label'] ?? ''));
        $tiles[] = [
            'id'    => $key,
            'title' => $label !== '' ? $label : ucfirst($key),
        ];
        $tileIds[$key] = true;
    }

    $read = static function (string $key, string $fallback) use ($props): string {
        $val = trim((string) ($props[$key] ?? ''));
        return $val !== '' ? $val : $fallback;
    };

    return [
        'title' => $read('LaunchTitle', (string) ($defaults['title'] ?? '')),
        'subtitleTemplate' => $read('LaunchSubtitleTemplate', (string) ($defaults['subtitleTemplate'] ?? '')),
        'footerText' => $read('LaunchFooterText', (string) ($defaults['footerText'] ?? '')),
        'logo' => $read('LaunchLogo', (string) ($defaults['logo'] ?? 'Logo.png')),
        'homeIcon' => $read('LaunchHomeIcon', (string) ($defaults['homeIcon'] ?? 'HomeIcon.png')),
        'headerIcon' => $read('LaunchHeaderIcon', (string) ($defaults['headerIcon'] ?? 'Icon.png')),
        'tiles' => $tiles,
    ];
}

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

function iah_page_mapping_defaults(): array
{
    return [
        ['key' => 'energie', 'type' => 'wfc_item', 'value' => 'item2124', 'label' => 'Energie'],
        ['key' => 'kamera', 'type' => 'wfc_item', 'value' => 'item9907', 'label' => 'Kamera'],
    ];
}

function iah_sanitize_page_mapping_entry(array $entry): ?array
{
    $key = strtolower(trim((string) ($entry['key'] ?? '')));
    if ($key === '') {
        return null;
    }

    $type = strtolower(trim((string) ($entry['type'] ?? 'wfc_item')));
    if (!in_array($type, ['wfc_item', 'external_url'], true)) {
        $type = 'wfc_item';
    }

    $value = trim((string) ($entry['value'] ?? ''));
    if ($value === '') {
        return null;
    }
    if ($type === 'external_url' && stripos($value, 'https://') !== 0) {
        return null;
    }

    $normalized = [
        'key'   => $key,
        'type'  => $type,
        'value' => $value,
    ];

    $label = trim((string) ($entry['label'] ?? ''));
    if ($label !== '') {
        $normalized['label'] = $label;
    }
    if ($type === 'wfc_item' && (int)($entry['wfcId'] ?? 0) > 0) {
        $normalized['wfcId'] = (int)$entry['wfcId'];
    }

    return $normalized;
}

function iah_build_page_mappings(array $props): array
{
    $raw = json_decode((string) ($props['PageMappings'] ?? '[]'), true);
    $map = [];
    if (is_array($raw)) {
        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $parsed = iah_sanitize_page_mapping_entry($entry);
            if ($parsed === null) {
                continue;
            }
            $key = $parsed['key'];
            unset($parsed['key']);
            $map[$key] = $parsed;
        }
    }

    if ($map === []) {
        $fallbacks = [
            'energie' => trim((string) ($props['EnergiePageId'] ?? '')),
            'kamera'  => trim((string) ($props['KameraPageId'] ?? '')),
        ];
        foreach ($fallbacks as $key => $value) {
            if ($value === '') {
                continue;
            }
            $map[$key] = [
                'type'  => 'wfc_item',
                'value' => $value,
                'label' => ucfirst($key),
            ];
        }
    }

    if ($map === []) {
        foreach (iah_page_mapping_defaults() as $entry) {
            $parsed = iah_sanitize_page_mapping_entry($entry);
            if ($parsed === null) {
                continue;
            }
            $key = $parsed['key'];
            unset($parsed['key']);
            $map[$key] = $parsed;
        }
    }

    return $map;
}

function iah_legacy_page_id_from_mappings(array $pageMappings, string $key, string $fallback): string
{
    $normKey = strtolower($key);
    if (isset($pageMappings[$normKey]) && ($pageMappings[$normKey]['type'] ?? '') === 'wfc_item') {
        $value = trim((string) ($pageMappings[$normKey]['value'] ?? ''));
        if ($value !== '') {
            return $value;
        }
    }

    return trim($fallback);
}

function iah_derive_start_page(array $props): string
{
    $raw = trim((string) ($props['StartPage'] ?? ''));
    $wfcId = (int) ($props['WfcId'] ?? 0);

    if ($raw !== '' && !preg_match('/^#?\d+$/', $raw)) {
        return $raw;
    }

    if ($wfcId > 0) {
        return '#' . $wfcId;
    }

    return $raw;
}

function iah_sanitize_launch_tile($entry): ?array
{
    if (!is_array($entry)) {
        return null;
    }
    $id = strtolower(trim((string) ($entry['id'] ?? '')));
    $title = trim((string) ($entry['title'] ?? ''));
    if ($id === '' || $title === '') {
        return null;
    }

    $tile = ['id' => $id, 'title' => $title];
    $subtitle = trim((string) ($entry['subtitle'] ?? ''));
    if ($subtitle !== '') {
        $tile['subtitle'] = $subtitle;
    }

    $icon = trim((string) ($entry['icon'] ?? ''));
    if ($icon !== '') {
        $tile['icon'] = $icon;
    }

    $color = trim((string) ($entry['color'] ?? ''));
    if ($color !== '') {
        if ($color[0] !== '#') {
            $color = '#' . $color;
        }
        if (preg_match('/^#[0-9A-F]{3,6}$/i', $color)) {
            $tile['color'] = strtoupper($color);
        }
    }

    // Aktionsbindung gehört zur Kachel, nicht nur zur Konfigurationsoberfläche.
    // Ohne diese Felder kann der APL-Router nur "ausgewählt" zurückgeben.
    $actionType = (string)($entry['actionType'] ?? '');
    $target = trim((string)($entry['target'] ?? ''));
    if (($actionType === '' || $target === '') && $id === 'bundesliga') {
        $actionType = $actionType !== '' ? $actionType : 'route';
        $target = $target !== '' ? $target : 'bundesliga';
    }
    if (in_array($actionType,['route','ai_query'],true) && $target !== ''
        && mb_strlen($target,'UTF-8') <= 240) {
        $tile['actionType']=$actionType;
        $tile['target']=$target;
    }
        foreach ([
            'resultIconMode'=>['ai','tile'],
            'resultStatusMode'=>['auto','off'],
            'resultLayout'=>['auto','text','status']
        ] as $field=>$allowed) {
            $value=(string)($entry[$field]??$allowed[0]);
            $tile[$field]=in_array($value,$allowed,true)?$value:$allowed[0];
        }
        $tile['resultTitle']=mb_substr(trim((string)($entry['resultTitle']??'')),0,90,'UTF-8');
        $tile['speakAnswer']=(bool)($entry['speakAnswer']??true);
        $tile['useArchive']=(bool)($entry['useArchive']??true);
    return $tile;
}

function iah_sanitize_renderer_domain_entry(array $entry): array
{
    $out = [];
    $fields = ['logName', 'roomDomain', 'title', 'subtitle', 'speechEmpty', 'aplDoc', 'aplToken', 'toggleVarKey'];
    foreach ($fields as $field) {
        if (!array_key_exists($field, $entry)) {
            continue;
        }
        $val = trim((string) $entry[$field]);
        if ($val === '') {
            continue;
        }
        $out[$field] = $val;
    }

    return $out;
}

function iah_infer_tab_domain_title(array $tabs, string $route): string
{
    foreach ($tabs as $key => $tab) {
        $title = '';
        if (is_array($tab)) {
            $title = trim((string)($tab['title'] ?? ''));
            if ($title === '') {
                $title = trim((string)$key);
            }
        } else {
            $title = trim((string)$tab);
            if ($title === '') {
                $title = trim((string)$key);
            }
        }

        if ($title !== '') {
            return $title;
        }
    }

    return ucfirst($route);
}

function iah_detect_rooms_catalog_tab_domains(array $ROOMS, ?callable $normalizer = null): array
{
    $norm = $normalizer ?? static function ($value) {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/\s+/u', ' ', $value);
        return mb_strtolower($value, 'UTF-8');
    };

    $routes = [];
    foreach ($ROOMS as $room) {
        if (!is_array($room)) {
            continue;
        }
        $domains = (array)($room['domains'] ?? []);
        foreach ($domains as $domainKey => $domainDef) {
            $route = strtolower((string)$domainKey);
            if ($route === '' || isset($routes[$route])) {
                continue;
            }
            if (in_array($route, ['devices', 'sprinkler'], true)) {
                continue;
            }
            $tabs = (array)($domainDef['tabs'] ?? []);
            if ($tabs === []) {
                continue;
            }
            $title = iah_infer_tab_domain_title($tabs, $route);
            $synonyms = [];
            foreach ($tabs as $tab) {
                if (!is_array($tab)) {
                    continue;
                }
                $tabSynonyms = $tab['synonyms'] ?? [];
                if ($tabSynonyms === [] || $tabSynonyms === null) {
                    continue;
                }
                if (!is_array($tabSynonyms)) {
                    $tabSynonyms = [$tabSynonyms];
                }
                foreach ($tabSynonyms as $synonym) {
                    $normalized = $norm($synonym);
                    if ($normalized === '') {
                        continue;
                    }
                    $synonyms[$normalized] = true;
                }
            }
            $synonyms[$norm($route)] = true;
            $routes[$route] = [
                'route'      => $route,
                'roomDomain' => $route,
                'title'      => $title,
                'logName'    => $title,
            ];
            if ($synonyms !== []) {
                $routes[$route]['synonyms'] = array_keys($synonyms);
            }
        }
    }

    return $routes;
}

function iah_build_renderer_domain_list(array $props): array
{
    $raw = $props['RendererDomains'] ?? '[]';
    if (is_string($raw)) {
        $data = json_decode($raw, true);
    } elseif (is_array($raw)) {
        $data = $raw;
    } else {
        $data = [];
    }
    if (!is_array($data)) {
        $data = [];
    }

    $map = [];
    foreach ($data as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $route = strtolower(trim((string)($entry['route'] ?? '')));
        if ($route === '') {
            continue;
        }
        $base = iah_renderer_domain_base($route);
        $override = iah_renderer_domain_defaults_map()[$route] ?? [];
        $custom = iah_sanitize_renderer_domain_entry($entry);
        $custom['route'] = $route;
        $map[$route] = array_merge($base, $override, $custom);
    }

    foreach (iah_renderer_domain_defaults_map() as $route => $override) {
        if (!isset($map[$route])) {
            $map[$route] = array_merge(iah_renderer_domain_base($route), $override);
        }
    }

    return array_values($map);
}

function iah_build_logger(array $props): callable
{
    $rank = ['off' => 0, 'warn' => 1, 'info' => 2, 'debug' => 3];
    $level = strtolower((string) ($props['LOG_LEVEL'] ?? 'info'));

    return static function (string $lvl, string $msg, array $ctx = []) use ($rank, $level): void {
        $target = $rank[$level] ?? 2;
        $current = $rank[$lvl] ?? 2;
        if ($current > $target) {
            return;
        }

        if (!empty($ctx)) {
            $msg .= ' ' . json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        IPS_LogMessage('Alexa', $msg);
    };
}

function iah_get_child_object(int $parent, string $ident, string $name): int
{
    if ($parent <= 0) {
        return 0;
    }
    if ($ident !== '') {
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        if ($id) {
            return (int) $id;
        }
    }
    if ($name !== '') {
        $id = @IPS_GetObjectIDByName($name, $parent);
        if ($id) {
            return (int) $id;
        }
    }

    return 0;
}

function iah_resolve_configured_var(array $props, string $propKey, int $fallback = 0): int
{
    $configured = (int) ($props[$propKey] ?? 0);
    if ($configured > 0 && IPS_VariableExists($configured)) {
        return $configured;
    }

    return $fallback;
}

function iah_find_script_by_name(int $instanceId, string $name): int
{
    $local = @IPS_GetObjectIDByName($name, $instanceId);
    if ($local) {
        return (int) $local;
    }

    $global = @IPS_GetObjectIDByName($name, 0);
    return (int) $global;
}

function iah_get_config_script_id(array $props, int $instanceId): int
{
    $configured = (int) ($props['SystemConfigScriptId'] ?? 0);
    if ($configured > 0 && IPS_ScriptExists($configured)) {
        return $configured;
    }

    $auto = iah_get_child_object($instanceId, 'iahSystemConfiguration', 'SystemConfiguration');
    if ($auto > 0 && IPS_ScriptExists($auto)) {
        return $auto;
    }

    return 0;
}

function iah_detect_missing_entries(array $var, array $scripts): array
{
    $requiredVars = ['CoreHelpers', 'DeviceMap', 'RoomBuilderHelpers', 'DeviceMapWizard', 'Lexikon', 'DEVICE_MAP', 'PENDING_DEVICE', 'PENDING_STAGE', 'DOMAIN_FLAG', 'SKILL_ACTIVE', 'ACTION_VAR', 'DEVICE_VAR', 'ROOM_VAR', 'ALEXA_VAR'];
    $requiredScripts = ['ROOMS_CATALOG', 'NORMALIZER'];
    $missing = [];

    foreach ($requiredVars as $key) {
        $val = $var[$key] ?? 0;
        if ((int) $val === 0) {
            $missing[] = $key;
        }
    }

    foreach ($requiredScripts as $key) {
        $val = $scripts[$key] ?? 0;
        if ((int) $val === 0) {
            $missing[] = $key;
        }
    }

    return $missing;
}

function iah_build_ki_intent_parser_cfg(array $props): array
{
    return [
        'enabled'       => (bool) ($props['KIIntentEnabled'] ?? true),
        'api_key'        => (string) ($props['KIIntentApiKey'] ?? ''),
        'model'          => (string) ($props['KIModelSelection'] ?? 'gpt-6-luna'),
        'log_channel'    => (string) ($props['KIIntentLogChannel'] ?? 'Alexa'),
        'rate_limit_sec' => (int) ($props['KIIntentRateLimit'] ?? 60),
    ];
}

function iah_extract_raw_user_text($request): string
{
    $pick = static function ($obj, string $prop): ?string {
        if (!is_object($obj)) {
            return null;
        }
        if (isset($obj->$prop) && is_string($obj->$prop)) {
            $val = trim($obj->$prop);
            return $val === '' ? null : $val;
        }
        return null;
    };

    $candidates = [];
    foreach (['text', 'Text', 'rawText', 'RawText', 'utterance', 'Utterance', 'inputTranscript', 'InputTranscript'] as $prop) {
        $val = $pick($request, $prop);
        if ($val !== null) {
            $candidates[] = $val;
        }
    }

    if (is_object($request) && isset($request->request) && is_object($request->request)) {
        foreach (['text', 'Text', 'rawText', 'RawText', 'utterance', 'Utterance', 'inputTranscript', 'InputTranscript'] as $prop) {
            $val = $pick($request->request, $prop);
            if ($val !== null) {
                $candidates[] = $val;
            }
        }
        if (isset($request->request->intent) && is_object($request->request->intent) && isset($request->request->intent->slots) && is_object($request->request->intent->slots)) {
            foreach (['Frage', 'frage', 'Question', 'raw', 'Raw', 'text', 'Text', 'utterance', 'Utterance'] as $slotKey) {
                if (isset($request->request->intent->slots->$slotKey) && is_object($request->request->intent->slots->$slotKey)) {
                    $slot = $request->request->intent->slots->$slotKey;

                    $val = null;
                    if (isset($slot->value) && is_string($slot->value)) {
                        $val = trim($slot->value);
                    }
                    if ($val === null && isset($slot->resolutions) && is_object($slot->resolutions)) {
                        $val = $pick($slot, 'resolutions');
                    }
                    if ($val !== null && $val !== '') {
                        $candidates[] = $val;
                    }
                }
            }
        }
    }

    foreach ($candidates as $candidate) {
        $val = trim((string) $candidate);
        if ($val !== '') {
            return $val;
        }
    }

    return '';
}

function iah_build_system_configuration_internal(int $instanceId, array $props, callable $logCfg): array
{
    $settings = iah_get_child_object($instanceId, 'iahSettings', 'Einstellungen');
    $helper = iah_get_child_object($instanceId, 'iahHelper', 'Alexa new devices helper');
    $diag    = iah_get_child_object($instanceId, 'iahDiag', 'Diagnose');
    if ($diag <= 0) {
        $diag = $instanceId;
    }
    $logCfg('debug', 'CFG.build.internal', [
        'instanceId' => $instanceId,
        'settings' => $settings,
        'helper' => $helper,
    ]);

    $lueftungToggle = iah_get_child_object($settings, 'lueftungToggle', 'lueftung_toggle');
    $pageMappings = iah_build_page_mappings($props);
    $startPage = iah_derive_start_page($props);
    $energieLegacy = iah_legacy_page_id_from_mappings($pageMappings, 'energie', (string) ($props['EnergiePageId'] ?? ''));
    $kameraLegacy = iah_legacy_page_id_from_mappings($pageMappings, 'kamera', (string) ($props['KameraPageId'] ?? ''));

    $var = [
        'BaseUrl'       => (string) ($props['BaseUrl'] ?? ''),
        'TileTestEnabled' => (bool)($props['TileTestEnabled'] ?? true),
        'TileTestVisualizationId' => (int)($props['TileTestVisualizationId'] ?? 0),
        'Source'        => (string) ($props['Source'] ?? ''),
        'Token'         => (string) ($props['Token'] ?? ''),
        'Passwort'      => (string) ($props['Passwort'] ?? ''),
        'StartPage'     => $startPage,
        'LOG_LEVEL'     => (string) ($props['LOG_LEVEL'] ?? 'info'),
        'WfcId'         => (int) ($props['WfcId'] ?? 0),
        'EnergiePageId' => $energieLegacy,
        'KameraPageId'  => $kameraLegacy,
        'pageMappings'  => $pageMappings,
        'KIIntentParser' => iah_build_ki_intent_parser_cfg($props),
        'ActionsEnabled' => [
            'heizung_stellen'   => iah_get_child_object($settings, 'heizungStellen', 'heizung_stellen'),
            'jalousie_steuern'  => iah_get_child_object($settings, 'jalousieSteuern', 'jalousie_steuern'),
            'licht_switches'    => iah_get_child_object($settings, 'lichtSwitches', 'licht_switches'),
            'licht_dimmers'     => iah_get_child_object($settings, 'lichtDimmers', 'licht_dimmers'),
            'lueft_stellen'     => $lueftungToggle,
            'lueftung_toggle'   => $lueftungToggle,
            'geraete_toggle'    => iah_get_child_object($settings, 'geraeteToggle', 'geraete_toggle'),
            'bewaesserung_toggle' => iah_get_child_object($settings, 'bewaesserungToggle', 'bewaesserung_toggle'),
            'szene_toggle'      => iah_get_child_object($settings, 'szeneToggle', 'szene_toggle'),
        ],
        'DEVICE_MAP'     => iah_get_child_object($helper, 'deviceMapJson', 'DeviceMapJson'),
        'PENDING_DEVICE' => iah_get_child_object($helper, 'pendingDeviceId', 'PendingDeviceId'),
        'PENDING_STAGE'  => iah_get_child_object($helper, 'pendingStage', 'PendingStage'),
        'DOMAIN_FLAG'    => iah_get_child_object($instanceId, 'domainFlag', 'domain_flag'),
        'SKILL_ACTIVE'   => iah_get_child_object($instanceId, 'skillActive', 'skillActive'),
        'ACTIVE_TAB_STATE' => iah_get_child_object($instanceId, 'activeTabState', 'activeTabState'),
        'AUSSEN_TEMP'    => iah_resolve_configured_var($props, 'VarAussenTemp'),
        'INFORMATION'    => iah_resolve_configured_var($props, 'VarInformation'),
        'MELDUNGEN'      => iah_resolve_configured_var($props, 'VarMeldungen'),
        'HEIZRAUM_IST'   => iah_resolve_configured_var($props, 'VarHeizraumIst'),
        'OG_GANG_IST'    => iah_resolve_configured_var($props, 'VarOgGangIst'),
        'TECHNIK_IST'    => iah_resolve_configured_var($props, 'VarTechnikIst'),
        'CoreHelpers'        => iah_get_child_object($helper, 'coreHelpersScript', 'CoreHelpers'),
        'DeviceMap'          => iah_get_child_object($helper, 'deviceMapScript', 'DeviceMap'),
        'RoomBuilderHelpers' => iah_get_child_object($helper, 'roomBuilderHelpersScript', 'RoomBuilderHelpers'),
        'DeviceMapWizard'    => iah_get_child_object($helper, 'deviceMapWizardScript', 'DeviceMapWizard'),
        'Lexikon'            => iah_get_child_object($helper, 'lexikonScript', 'Lexikon'),
        'ACTION_VAR'         => iah_get_child_object($diag, 'action', 'action'),
        'DEVICE_VAR'         => iah_get_child_object($diag, 'device', 'device'),
        'ROOM_VAR'           => iah_get_child_object($diag, 'room', 'room'),
        'SZENE_VAR'          => iah_get_child_object($diag, 'szene', 'szene'),
        'OBJECT_VAR'         => iah_get_child_object($diag, 'object', 'object'),
        'NUMBER_VAR'         => iah_get_child_object($diag, 'number', 'number'),
        'PROZENT_VAR'        => iah_get_child_object($diag, 'prozent', 'prozent'),
        'ALLES_VAR'          => iah_get_child_object($diag, 'alles', 'alles'),
        'ALEXA_VAR'          => iah_get_child_object($diag, 'alexa', 'alexa'),
        'KIIntentParserScript' => iah_get_child_object($helper, 'kiIntentParserScript', 'KI_IntentParser'),
    ];

    $scripts = [
        'ROUTE_ALL'           => iah_find_script_by_name($instanceId, 'Route_allRenderer'),
        'RENDER_MAIN'         => iah_find_script_by_name($instanceId, 'LaunchRequest'),
        'RENDER_HEIZUNG'      => iah_find_script_by_name($instanceId, 'HeizungRenderer'),
        'RENDER_JALOUSIE'     => iah_find_script_by_name($instanceId, 'JalousieRenderer'),
        'RENDER_LICHT'        => iah_find_script_by_name($instanceId, 'LichtRenderer'),
        'RENDER_LUEFTUNG'     => iah_find_script_by_name($instanceId, 'LüftungRenderer'),
        'RENDER_GERAETE'      => iah_find_script_by_name($instanceId, 'GeraeteRenderer'),
        'RENDER_BEWAESSERUNG' => iah_find_script_by_name($instanceId, 'BewaesserungRenderer'),
        'RENDER_SETTINGS'     => iah_find_script_by_name($instanceId, 'EinstellungsRender'),
        'ROOMS_CATALOG'       => iah_get_child_object($settings, 'roomsCatalog', 'RoomsCatalog'),
        'NORMALIZER'          => iah_get_child_object($helper, 'normalizerScript', 'Normalizer'),
    ];

    $missing = iah_detect_missing_entries($var, $scripts);

    $rendererDomains = iah_build_renderer_domain_list($props);

    return [
        'var' => $var,
        'script' => $scripts,
        'missing' => $missing,
        'rendererDomains' => $rendererDomains,
        'launchCatalog' => iah_build_launch_catalog($props),
    ];
}

function iah_build_system_configuration(int $instanceId): array
{
    $props = iah_get_instance_properties($instanceId);
    $logCfg = iah_build_logger($props);
    $scriptId = iah_get_config_script_id($props, $instanceId);
    $helper = iah_get_child_object($instanceId, 'iahHelper', 'Alexa new devices helper');

    if ($scriptId > 0) {
        $path = IPS_GetScriptFile($scriptId);
        $data = @require $path;
        if (is_array($data)) {
            $var = is_array($data['var'] ?? null) ? $data['var'] : [];
            $scripts = is_array($data['script'] ?? null) ? $data['script'] : [];
            $missing = is_array($data['missing'] ?? null) ? $data['missing'] : iah_detect_missing_entries($var, $scripts);
            $logCfg('debug', 'CFG.load.script', ['script' => $scriptId]);
            $rendererDomains = is_array($data['rendererDomains'] ?? null)
                ? $data['rendererDomains']
                : iah_build_renderer_domain_list($props);
            // IAH_LAUNCH_LIVE_CONFIG_V1_BEGIN
            // Launch-Kacheln kommen immer aus der aktuellen Instanzkonfiguration.
            $launchCatalog = iah_build_launch_catalog($props);
            $snapshotLaunchCatalog = is_array($data['launchCatalog'] ?? null)
                ? $data['launchCatalog'] : [];
            $launchIds = static function (array $catalog): array {
                $ids = [];
                foreach ((array)($catalog['tiles'] ?? []) as $tile) {
                    if (is_array($tile)) $ids[] = strtolower(trim((string)($tile['id'] ?? '')));
                }
                return array_values(array_filter($ids, static fn(string $id): bool => $id !== ''));
            };
            $liveIds = $launchIds($launchCatalog);
            $snapshotIds = $launchIds($snapshotLaunchCatalog);
            @IPS_LogMessage('Alexa.LaunchTiles',
                'CONFIG_SOURCE=INSTANCE_PROPERTIES'
                .' instance='.$instanceId
                .' liveCount='.count($liveIds)
                .' snapshotCount='.count($snapshotIds)
                .' liveIds='.implode(',', $liveIds)
                .' snapshotIds='.implode(',', $snapshotIds)
                .' onlyLive='.implode(',', array_values(array_diff($liveIds, $snapshotIds)))
                .' onlySnapshot='.implode(',', array_values(array_diff($snapshotIds, $liveIds)))
                .' bundesligaLive='.(in_array('bundesliga', $liveIds, true) ? 'ja' : 'nein')
                .' bundesligaSnapshot='.(in_array('bundesliga', $snapshotIds, true) ? 'ja' : 'nein'));
            // IAH_LAUNCH_LIVE_CONFIG_V1_END
            // Diese zwei Einstellungen bleiben auch bei einer eigenen
            // SystemConfiguration.php an die aktuelle Modulinstanz gebunden.
            $var['TileTestEnabled'] = (bool)($props['TileTestEnabled'] ?? true);
            $var['TileTestVisualizationId'] = max(0, (int)($props['TileTestVisualizationId'] ?? 0));
            // Use the same live page mapping source as the launch catalog when explicitly configured.
            // Keep the published snapshot as fallback, including legacy custom mappings.
            $configuredMappings=json_decode((string)($props['PageMappings']??'[]'),true);
            if(is_array($configuredMappings)&&$configuredMappings!==[]){
                $var['pageMappings']=iah_build_page_mappings($props);
            }elseif(!isset($var['pageMappings'])||!is_array($var['pageMappings'])){
                $var['pageMappings']=iah_build_page_mappings($props);
            }
            $configuredDomains=json_decode((string)($props['RendererDomains']??'[]'),true);
            if(is_array($configuredDomains)&&$configuredDomains!==[])$rendererDomains=iah_build_renderer_domain_list($props);
            $logCfg('debug','CFG.effective_navigation',[
                'launch'=>'instance','pageMappings'=>is_array($configuredMappings)&&$configuredMappings!==[]?'instance':'snapshot_or_default',
                'rendererDomains'=>is_array($configuredDomains)&&$configuredDomains!==[]?'instance':'snapshot_or_default',
                'snapshotLaunchDiff'=>array_values(array_diff($liveIds,$snapshotIds))!==[]||array_values(array_diff($snapshotIds,$liveIds))!==[],
                'snapshotPreserved'=>true]);
            if (!isset($var['KIIntentParser']) || !is_array($var['KIIntentParser'])) {
                $var['KIIntentParser'] = iah_build_ki_intent_parser_cfg($props);
            } elseif (!array_key_exists('enabled', $var['KIIntentParser'])) {
                $var['KIIntentParser']['enabled'] = (bool)($props['KIIntentEnabled'] ?? true);
            }
            if (!isset($var['ACTIVE_TAB_STATE']) || (int)$var['ACTIVE_TAB_STATE'] === 0) {
                $var['ACTIVE_TAB_STATE'] = iah_get_child_object($instanceId, 'activeTabState', 'activeTabState');
            }
            if (empty($var['KIIntentParserScript'])) {
                $var['KIIntentParserScript'] = iah_get_child_object($helper ?? 0, 'kiIntentParserScript', 'KI_IntentParser');
            }
            return [
                'var' => $var,
                'script' => $scripts,
                'missing' => $missing,
                'rendererDomains' => $rendererDomains,
                'launchCatalog' => $launchCatalog,
                // IAH_NAVIGATION_CONFIG_V335: only activated PROD drafts are exposed to Alexa.
                'navigation' => is_array($data['navigation'] ?? null) ? $data['navigation'] : [],
                'roomUi' => is_array($data['roomUi'] ?? null) ? $data['roomUi'] : [],
            ];
        }

        $logCfg('warn', 'CFG.load.script.invalid', ['script' => $scriptId]);
    } else {
        $logCfg('warn', 'CFG.load.script.notfound', []);
    }

    return iah_build_system_configuration_internal($instanceId, $props, $logCfg);
}

// IAH_TILE_QUIET_HELPER_BEGIN
/**
 * Alexa HTML.Start: shouldEndSession must be OMITTED, not false or null.
 * We keep the SDK response object intact as far as its type is concerned:
 * the existing AlexaCustomSkillIntent gateway expects an SDK response.
 * Only supported internal array representations are adapted, with a
 * serialization self-check and automatic rollback on mismatch.
 *
 * If the installed Alexa Gateway uses a different SDK representation,
 * no change is made. We intentionally DO NOT return arbitrary arrays,
 * introduce a response wrapper or change its class.
 */
function iah_tile_response_body(array $data): ?array
{
    if (isset($data['response']) && is_array($data['response'])) {
        return $data['response'];
    }
    return $data;
}

function iah_tile_html_directive(array $body): bool
{
    foreach (($body['directives'] ?? []) as $directive) {
        if (is_array($directive) && in_array(
            (string)($directive['type'] ?? ''),
            ['Alexa.Presentation.HTML.Start', 'Alexa.Presentation.HTML.HandleMessage'],
            true
        )) {
            return true;
        }
    }
    return false;
}

function iah_tile_strip_followup_field(array &$state): bool
{
    if (array_key_exists('shouldEndSession', $state)
        && $state['shouldEndSession'] === false
        && iah_tile_html_directive($state)) {
        unset($state['shouldEndSession']);
        unset($state['reprompt']);
        return true;
    }
    if (isset($state['response']) && is_array($state['response'])) {
        $body = $state['response'];
        if (iah_tile_strip_followup_field($body)) {
            $state['response'] = $body;
            return true;
        }
    }
    return false;
}

function iah_tile_quiet_html_response(object $answer, bool $enabled): object
{
    if (!$enabled) return $answer;

    try {
        $json = json_encode($answer, JSON_THROW_ON_ERROR);
        $original = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($original)) {
            IPS_LogMessage('Alexa', 'TileQuiet.unsupported response_shape');
            return $answer;
        }
        $body = iah_tile_response_body($original);
        if (!is_array($body) || !iah_tile_html_directive($body)) {
            IPS_LogMessage('Alexa', 'TileQuiet.skipped not_html');
            return $answer;
        }
        if (!array_key_exists('shouldEndSession', $body)) {
            IPS_LogMessage('Alexa', 'TileQuiet.ready field_already_omitted');
            return $answer;
        }
        if ($body['shouldEndSession'] !== false) {
            IPS_LogMessage('Alexa', 'TileQuiet.unsupported end_session_not_false');
            return $answer;
        }

        // An existing SDK property that contains the response envelope
        // is the ONLY place we touch. No change to the SDK class/interface.
        $ref = new ReflectionObject($answer);
        do {
            foreach ($ref->getProperties() as $property) {
                if ($property->isStatic() || $property->isReadOnly()) continue;
                $value = null;
                $touched = false;
                try {
                    $property->setAccessible(true);
                    if (!$property->isInitialized($answer)) continue;
                    $value = $property->getValue($answer);
                    if (!is_array($value)) continue;
                    $candidate = $value;
                    if (!iah_tile_strip_followup_field($candidate)) continue;

                    $property->setValue($answer, $candidate);
                    $touched = true;
                    $modified = json_decode(
                        json_encode($answer, JSON_THROW_ON_ERROR),
                        true, 512, JSON_THROW_ON_ERROR
                    );
                    $newBody = is_array($modified)
                        ? iah_tile_response_body($modified) : null;
                    if (is_array($newBody)
                        && iah_tile_html_directive($newBody)
                        && !array_key_exists('shouldEndSession', $newBody)
                        && !array_key_exists('reprompt', $newBody)
                        && ($newBody['directives'] ?? null) === ($body['directives'] ?? null)) {
                        IPS_LogMessage('Alexa', 'TileQuiet.ready field_omitted');
                        return $answer;
                    }
                    // All-or-nothing: restore SDK object on failed validation.
                    $property->setValue($answer, $value);
                } catch (Throwable $ignored) {
                    if ($touched && is_array($value)) {
                        try { $property->setValue($answer, $value); }
                        catch (Throwable $ignoredRestore) {}
                    }
                }
            }
            $ref = $ref->getParentClass();
        } while ($ref !== false);
        IPS_LogMessage('Alexa', 'TileQuiet.unsupported sdk_layout');
    } catch (Throwable $ignored) {
        IPS_LogMessage('Alexa', 'TileQuiet.unsupported sdk_serialization');
    }
    return $answer;
}
// IAH_TILE_QUIET_HELPER_END

function Execute($request = null)
{
    // LOG_LEVEL früh auslesen, damit die Top-Level-Logs gesteuert werden können
    $instanceIdEarly = iah_get_instance_id();
    $propsEarly = iah_get_instance_properties($instanceIdEarly);
    $LOG_LEVEL_EARLY = strtolower((string) ($propsEarly['LOG_LEVEL'] ?? 'info'));
    $GLOBALS['__ALEXA_LOG_LEVEL'] = $LOG_LEVEL_EARLY;
    $rankEarly = ['off' => 0, 'warn' => 1, 'info' => 2, 'debug' => 3];

    $logEarly = static function (string $lvl, string $msg) use ($LOG_LEVEL_EARLY, $rankEarly): void {
        $target = $rankEarly[$LOG_LEVEL_EARLY] ?? 2;
        $current = $rankEarly[$lvl] ?? 2;
        if ($current > $target) {
            return;
        }
        IPS_LogMessage('Alexa', $msg);
    };

    // "Start" nur bei LOG_LEVEL=debug
    $logEarly('debug', 'Start');

    try {
        $rawData = null;

        if (is_object($request)) {
            $ref = new ReflectionClass($request);
            if ($ref->hasProperty('data')) {
                $prop = $ref->getProperty('data');
                $prop->setAccessible(true);
                $rawData = $prop->getValue($request);
            }
        }

        // IAH_SAFE_REQUEST_LOG_BEGIN
        // Auf Info/Debug-Niveau KEINE vollständigen Alexa-Requests, Session-/User-IDs,
        // Zugangstokens oder frei gesprochenen Texte in Symcon-Logs ausgeben.
        if (in_array($LOG_LEVEL_EARLY, ['info', 'debug'], true)) {
            $summary = is_array($rawData) ? $rawData : (is_object($rawData) ? (array)$rawData : []);
            $requestMeta = is_array($summary['request'] ?? null)
                ? $summary['request'] : (is_object($summary['request'] ?? null) ? (array)$summary['request'] : []);
            $kind = (string)($requestMeta['type'] ?? '');
            $intentInfo = is_array($requestMeta['intent'] ?? null)
                ? $requestMeta['intent'] : (is_object($requestMeta['intent'] ?? null) ? (array)$requestMeta['intent'] : []);
            $intentSafe = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($intentInfo['name'] ?? '')) ?? '';
            IPS_LogMessage('Alexa', 'REQUEST_META ' . json_encode([
                'requestType' => preg_replace('/[^a-zA-Z0-9_-]/', '', $kind),
                'intent' => $intentSafe,
                'received' => $request !== null
            ], JSON_UNESCAPED_UNICODE));
            if ($kind === 'Alexa.Presentation.HTML.Message') {
                // Nur fest definierte Diagnosefelder aus Browser-Events,
                // niemals Inhalte, URLs, Tokens, Cookies oder Fehlertexte.
                $htmlMessage = is_array($requestMeta['message'] ?? null)
                    ? $requestMeta['message']
                    : (is_object($requestMeta['message'] ?? null) ? (array)$requestMeta['message'] : []);
                $safeHtmlEvent = [];
                foreach (['type','stage','status','code'] as $field) {
                    if (!is_scalar($htmlMessage[$field] ?? null)) continue;
                    $safeHtmlEvent[$field] = substr(
                        preg_replace('/[^a-zA-Z0-9_.-]/','',(string)$htmlMessage[$field]) ?? '',0,40);
                }
                IPS_LogMessage('Alexa','ExternalHTML.clientEvent ' . json_encode($safeHtmlEvent,JSON_UNESCAPED_UNICODE));
            }
        }
        // IAH_SAFE_REQUEST_LOG_END
    } catch (Throwable $e) {
        // Fehler im REQUEST_RAW-Block nur bei LOG_LEVEL debug loggen
        if ($LOG_LEVEL_EARLY === 'debug') {
            IPS_LogMessage('Alexa', 'REQUEST_META errorType=' . get_class($e));
        }
    }

    // --- Konstanten für Wizard-Status ---
    $STAGE_AWAIT_NAME = 'await_name';
    $STAGE_AWAIT_APL  = 'await_apl';

    try {
        $JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        if ($request === null) {
            if ($LOG_LEVEL_EARLY === 'debug') {
                $logEarly('debug', 'Script manuell ausgeführt – kein Request vorhanden. Beende ohne Fehler.');
            }
            return;
        }

        // --------- Config laden ---------
        $instanceId = $instanceIdEarly > 0 ? $instanceIdEarly : iah_get_instance_id();
        // IAH_WIDGET_V1_BEGIN
        unset($iahGeneralTarget);
        // Widget events are separate from regular voice/APL routing. The Alexa gateway
        // verifies the request before calling Execute; the module additionally checks
        // configured skill ID, freshness, known device, approval and exact action.
        $iahWidgetEnvelope=is_array($rawData)?$rawData:(array)$rawData;
        $iahWidgetRequest=(array)($iahWidgetEnvelope['request']??[]);
        $iahWidgetType=$iahWidgetRequest['type']??'';
        $iahWidgetArgs=$iahWidgetRequest['arguments']??[];
        if ((is_string($iahWidgetType)&&str_starts_with($iahWidgetType,'Alexa.DataStore.'))
            || ($iahWidgetType==='Alexa.Presentation.APL.RuntimeError'&&is_string($iahWidgetRequest['presentationUri']??null)&&$iahWidgetRequest['presentationUri']!=='')
            || ($iahWidgetType==='Alexa.Presentation.APL.UserEvent'&&($iahWidgetArgs[0]??null)==='iahWidgetV1')) {
            $widgetResult=[];
            try {
                // Patami 3.7 supplies the local script ID only during a verified widget callback.
                // SELF and the generic voice instance resolver are not trusted for widget routing.
                $scriptId=is_object($request)&&method_exists($request,'GetWidgetActionScriptId')?$request->GetWidgetActionScriptId():0;
                if(!is_int($scriptId)||$scriptId<=0||!IPS_ScriptExists($scriptId)){
                    IPS_LogMessage('AlexaWidgets','gateway_widget_provenance_missing');return null;
                }
                $owner=iah_resolve_instance_from_object($scriptId);
                $owners=array_map('intval',IPS_GetInstanceListByModuleID(IAH_MODULE_GUID));
                if($owner<=0||!in_array($owner,$owners,true)){
                    IPS_LogMessage('AlexaWidgets','gateway_action_route_missing');return null;
                }
                $renderer=(int)@IPS_GetObjectIDByIdent('iahRenderers',$owner);
                $expected=$renderer>0?(int)@IPS_GetObjectIDByIdent('iahActionEntry',$renderer):0;
                if($expected<=0)$expected=(int)@IPS_GetObjectIDByIdent('iahActionEntry',$owner);
                if($expected!==$scriptId||!function_exists('IAH_HandleWidgetEvent')){
                    IPS_LogMessage('AlexaWidgets','gateway_action_route_missing');return null;
                }
                $instanceId=$owner;
                IPS_LogMessage('AlexaWidgets','gateway_action_owner_verified');
                $sessionData=(array)($iahWidgetEnvelope['session']??[]);
                $hasSession=is_string($sessionData['sessionId']??null)&&$sessionData['sessionId']!=='';
                IPS_LogMessage('AlexaWidgets','gateway_action_ingress session='.($hasSession?'yes':'no'));
                $widgetResult=json_decode(IAH_HandleWidgetEvent($instanceId,json_encode($iahWidgetEnvelope,JSON_THROW_ON_ERROR)),true);
                if($hasSession&&($iahWidgetArgs[2]??null)==='pair'&&isset($widgetResult['pair'])){
                    return TellResponse::CreatePlainText($widgetResult['pair']==='approved'?'Echo ist bereits freigegeben.':'Echo ist angemeldet. Bitte in IP-Symcon freigeben.');
                }
                if($hasSession&&($iahWidgetArgs[1]??null)==='general'&&isset($widgetResult['browser'])){
                    $directive=$widgetResult['browser'];
                    if(!in_array($directive['type']??null,['Alexa.Presentation.APL.RenderDocument','Alexa.Presentation.APL.ExecuteCommands'],true))return null;
                    $response=AskResponse::Create();
                    $response->AddDirective($directive);
                    return $response;
                }
                if($hasSession&&($iahWidgetArgs[1]??null)==='general'
                    &&in_array($widgetResult['navigation']??null,['home','webfront','tile'],true)){
                    $iahGeneralTarget=$widgetResult['navigation'];
                }else{
                $music=$widgetResult['music']??null;
                if(!is_array($music))return null; // No speech/directive for INLINE events or lifecycle callbacks.
                if(is_array($music['apl']??null)) {
                    $apl=$music['apl'];$response=AskResponse::Create();
                    if(method_exists($response,'AddAPLRenderDocument'))$response->AddAPLRenderDocument($apl['doc'],$apl['ds'],$apl['token']);
                    else $response->AddDirective(['type'=>'Alexa.Presentation.APL.RenderDocument','token'=>$apl['token'],'document'=>$apl['doc'],'datasources'=>$apl['ds']]);
                    return $response;
                }
                $directive=$music['directive']??null;
                if(is_array($directive)&&in_array($directive['type']??'',['AudioPlayer.Play','AudioPlayer.Stop'],true)) {
                    $response=TellResponse::CreatePlainText('');
                    $response->AddDirective($directive);
                    return $response;
                }
                return TellResponse::CreatePlainText((string)($music['speech']??'Hausmusik nicht verfügbar.'));
                }
            } catch(Throwable $e) {
                $token=$widgetResult['music']['directive']['audioItem']['stream']['token']??'';
                if(is_string($token)&&$token!==''&&function_exists('IAH_HausmusikRejectDirective'))
                    try{IAH_HausmusikRejectDirective($instanceId,$token);}catch(Throwable $ignored){}
                IPS_LogMessage('AlexaWidgets','gateway_response_error');
                return null;
            }
        }
        // IAH_WIDGET_V1_END
        // IAH_OWN_AUDIO_V1_BEGIN
        // IAH_OWN_AUDIO_SETTINGS_V10
        // Explicit dedicated intents, plus an opt-in exact test phrase in
        // the existing HausBefehlIntent or GetHaus action slot. No generic "Test".
        $iahMusicProps=$propsEarly;
        $iahMusicOwner=0;
        if ($instanceId>0 && function_exists('IAH_HausmusikRuntimeFlags')) {
            try {
                $iahMusicFlags=json_decode(IAH_HausmusikRuntimeFlags($instanceId),true);
                if (is_array($iahMusicFlags)) {
                    $iahMusicProps=array_replace($iahMusicProps,array_intersect_key($iahMusicFlags,
                        array_flip(['OwnAudioEnabled','OwnAudioQueueEnabled','OwnAudioEchoTestEnabled'])));
                    $iahMusicOwner=(int)($iahMusicFlags['configOwner']??0);
                }
            } catch(Throwable $ignored) {
                // A failed new settings resolver must not silently play using stale legacy credentials.
                $iahMusicProps['OwnAudioEnabled']=false;
                $iahMusicOwner=-1;
            }
        }
        $iahMusicLog=static function(string $level,string $message) use($instanceId,$logEarly): void {
            if ($instanceId>0 && function_exists('IAH_HausmusikDiagnostic')) {
                try { IAH_HausmusikDiagnostic($instanceId,$message); return; } catch(Throwable $ignored) {}
            }
            $logEarly($level,$message);
        };
        $iahVoiceAlias='';
        $iahMusicVoiceArgs=null;
        $iahAudioEvent = (array)(((array)$rawData)['request'] ?? []);
        $iahAudioType = (string)($iahAudioEvent['type'] ?? '');
        $iahAudioIntent = (string)(((array)($iahAudioEvent['intent'] ?? []))['name'] ?? '');
        if ($iahAudioType === 'IntentRequest' && in_array($iahAudioIntent, ['HausBefehlIntent', 'GetHaus'], true)
            && ($iahMusicProps['OwnAudioEnabled'] ?? false) === true
            && ($iahMusicProps['OwnAudioEchoTestEnabled'] ?? false) === true) {
            $iahEchoTestSlots = (array)(((array)($iahAudioEvent['intent'] ?? []))['slots'] ?? []);
            $iahEchoTestKeys = $iahAudioIntent === 'GetHaus' ? ['action', 'Action'] : ['Frage', 'frage'];
            $iahEchoTestSlot = (array)($iahEchoTestSlots[$iahEchoTestKeys[0]] ?? $iahEchoTestSlots[$iahEchoTestKeys[1]] ?? []);
            $iahEchoTestOtherValue = false;
            foreach ($iahEchoTestSlots as $iahSlotName => $iahSlotData) {
                if (in_array($iahSlotName, $iahEchoTestKeys, true)) continue;
                $iahSlotData = (array)$iahSlotData;
                $iahSlotValue = $iahSlotData['value'] ?? ((array)($iahSlotData['slotValue'] ?? []))['value'] ?? null;
                if ($iahSlotValue !== null && $iahSlotValue !== '') $iahEchoTestOtherValue = true;
            }
            $iahEchoTestRaw = $iahEchoTestSlot['value'] ?? ((array)($iahEchoTestSlot['slotValue'] ?? []))['value'] ?? '';
            if (is_string($iahEchoTestRaw) && !$iahEchoTestOtherValue) {
                $iahEchoTestText = strtolower(trim(preg_replace('/\s+/u', ' ', $iahEchoTestRaw) ?? ''));
                // Exact aliases only, including the actual Alexa transcription
                // observed in the test. Do not match substrings or house commands.
                if (in_array($iahEchoTestText, ['musikprobe', 'musik probe', 'musiktest', 'musik test',
                    'hausmusik test', 'hausmusiktest', 'haus musik test', 'haus musiktest',
                    'house musiktest', 'house musik test', 'housemusiktest', 'housemusik test'], true)) {
                    $iahAudioIntent = 'HausmusikTestIntent';
                } elseif (($iahMusicProps['OwnAudioQueueEnabled'] ?? true) === true
                    && in_array($iahEchoTestText, ['musikstart','musik start','musicstart','music start'], true)) {
                    $iahAudioIntent = 'HausmusikUiIntent';
                }
            }
        }
        // The general house model can capture a complete utterance instead of the music intent.
        // Match only explicit music verbs with one nonempty text slot; never infer missing content.
        if ($iahAudioType==='IntentRequest' && in_array($iahAudioIntent,['GetHaus','HausBefehlIntent'],true)
            && ($iahMusicProps['OwnAudioEnabled']??false)===true) {
            $iahVoiceSlots=(array)(((array)($iahAudioEvent['intent']??[]))['slots']??[]);
            $iahVoiceValues=[];
            foreach ($iahVoiceSlots as $slotName=>$slotData) {
                $slotData=(array)$slotData;
                $value=$slotData['value']??((array)($slotData['slotValue']??[]))['value']??'';
                if (is_string($value) && trim($value)!=='') $iahVoiceValues[$slotName]=trim($value);
            }
            if (count($iahVoiceValues)===1 && in_array(strtolower((string)array_key_first($iahVoiceValues)),
                ['action','frage','question','questiontext','query','stream','artist'],true)) {
                $utterance=(string)reset($iahVoiceValues);
                $iahMusicPhrase=trim(preg_replace('/\s+/u',' ',$utterance)??'');
                $iahMusicPhrase=function_exists('mb_strtolower')?mb_strtolower($iahMusicPhrase,'UTF-8'):strtolower($iahMusicPhrase);
                $iahMusicOpen=[
                    'öffne hausmusik'=>'artist','öffne die musikauswahl'=>'artist','öffne musikauswahl'=>'artist',
                    'zeige hausmusik'=>'artist','zeige playlists'=>'playlist','öffne playlists'=>'playlist',
                    'zeige wiedergabelisten'=>'playlist','zeige musikfavoriten'=>'favorites',
                    'zeige zuletzt gehörte musik'=>'recent','zeige musikwarteschlange'=>'queue'
                ];
                if (in_array($iahMusicPhrase,['zeige plex-videos','zeige plex videos','öffne plex-videos','öffne plex videos','zurück zu plex-videos','zurück zu plex videos','zeige videos','öffne videos'],true)) {
                    $iahMusicVoiceArgs=['iahHausmusik','videoList'];
                } elseif (isset($iahMusicOpen[$iahMusicPhrase])) {
                    $iahMusicVoiceArgs=['iahHausmusik','browse',$iahMusicOpen[$iahMusicPhrase],'',0];
                } elseif (in_array($iahMusicPhrase,['musik fortsetzen','hausmusik fortsetzen','setze hausmusik fort'],true)) {
                    $iahAudioIntent='HausmusikResumeIntent';
                } elseif (preg_match('/^(?:spiele|starte)\s+(playlist|wiedergabeliste)\s+(.+?)$/iu',$utterance,$m)) {
                    $iahAudioIntent='HausmusikPlayIntent';$iahVoiceAlias=$m[1].' '.trim(preg_replace('/\s+ab$/iu','',$m[2])??$m[2]);
                } elseif (preg_match('/^(?:spiele\s+)?musik\s+von\s+(.+)$/iu',$utterance,$m)) {
                    $iahAudioIntent='HausmusikArtistIntent'; $iahVoiceAlias=trim($m[1]);
                    $iahMusicLog('info','Hausmusik.diagnostic voice_artist');
                } elseif (preg_match('/^spiele\s+(.+?)\s+ab$/iu',$utterance,$m)) {
                    $iahAudioIntent='HausmusikPlayIntent'; $iahVoiceAlias=trim($m[1]);
                    $iahMusicLog('info','Hausmusik.diagnostic voice_play');
                }
            }
        }
        // Optional explicit navigation intents. Existing house-intent samples are not modified.
        if ($iahAudioType==='IntentRequest') {
            if ($iahAudioIntent==='HausmusikBrowseIntent') $iahMusicVoiceArgs=['iahHausmusik','browse','artist','',0];
            elseif ($iahAudioIntent==='HausmusikPlaylistsIntent') $iahMusicVoiceArgs=['iahHausmusik','browse','playlist','',0];
            elseif ($iahAudioIntent==='HausmusikPlaylistIntent') {
                $slot=(array)($iahAudioEvent['intent']['slots']['playlist']??[]);
                $name=$slot['value']??((array)($slot['slotValue']??[]))['value']??'';
                if (!is_string($name)||trim($name)==='') return TellResponse::CreatePlainText('Keine Wiedergabeliste genannt.');
                $iahAudioIntent='HausmusikPlayIntent'; $iahVoiceAlias='Playlist '.trim($name);
            } elseif ($iahAudioIntent==='HausmusikSearchIntent') {
                $slot=(array)($iahAudioEvent['intent']['slots']['query']??[]);
                $name=$slot['value']??((array)($slot['slotValue']??[]))['value']??'';
                if (!is_string($name)||trim($name)==='') return TellResponse::CreatePlainText('Kein Suchbegriff genannt.');
                $iahMusicVoiceArgs=['iahHausmusik','browse','song','',0,trim($name)];
            }
        }
        $iahAudioContext=(array)(((array)$rawData)['context']??[]);
        $iahAudioSystem=(array)($iahAudioContext['System']??[]);
        $iahAudioDevice=(array)($iahAudioSystem['device']??[]);
        $iahAudioDeviceId=(string)($iahAudioDevice['deviceId']??'');
        $iahAudioKey=$iahAudioDeviceId!=='' && strlen($iahAudioDeviceId)<=2048 ? hash('sha256',$iahAudioDeviceId) : '';
        // Scope generic Back/Stop to the actual video document; no house or AudioPlayer interception.
        $iahVideoContextToken=(string)($iahAudioContext['Alexa.Presentation.APL']['token']??'');
        if ($iahAudioType==='IntentRequest' && $iahVideoContextToken==='iah-hausmusik-video'
            && ($iahMusicProps['OwnAudioEnabled']??false)===true
            && in_array($iahAudioIntent,['AMAZON.NavigateBackIntent','AMAZON.StopIntent','AMAZON.CancelIntent'],true)) {
            $iahMusicVoiceArgs=['iahHausmusik','videoBack'];
        }
        // Native Echo Show page: consume only our own APL events or the exact Hausmusik start tile.
        if ($iahAudioType==='Alexa.Presentation.APL.UserEvent' || is_array($iahMusicVoiceArgs)) {
            if (is_array($iahMusicVoiceArgs) && !array_key_exists('Alexa.Presentation.APL',(array)($iahAudioDevice['supportedInterfaces']??[])))
                return TellResponse::CreatePlainText('Die Musikübersicht benötigt ein Echo mit Display.');
            $iahMusicArgs=$iahMusicVoiceArgs??($iahAudioEvent['arguments']??[]);
            if (is_array($iahMusicArgs) && array_is_list($iahMusicArgs)) {
                $iahMusicTile=($iahMusicArgs[0]??null)==='GetHaus'
                    && (($iahMusicArgs[1]??null)==='hausmusik'
                        || (($iahMusicArgs[1]??null)==='home' && ($iahMusicArgs[2]??null)==='hausmusik'));
                if ($iahMusicTile || ($iahMusicArgs[0]??null)==='iahHausmusik') {
                    $iahAplResult=[];
                    $iahAplStage='instance_check';
                    try {
                        $iahMusicInstances=array_map('intval', IPS_GetInstanceListByModuleID(IAH_MODULE_GUID));
                        $iahMusicSelf=(int)($_IPS['SELF']??$GLOBALS['_IPS']['SELF']??0);
                        $iahMusicDirect=iah_resolve_instance_from_object($iahMusicSelf);
                        $iahMusicVerified=in_array($instanceId,$iahMusicInstances,true)
                            && ($iahMusicDirect===$instanceId || (count($iahMusicInstances)===1
                                && !in_array($iahMusicDirect,$iahMusicInstances,true)
                                && (int)($propsEarly['SystemConfigScriptId']??0)>0
                                && IPS_ScriptExists((int)$propsEarly['SystemConfigScriptId'])));
                        if (!$iahMusicVerified || !function_exists('IAH_HausmusikAplEvent'))
                            throw new RuntimeException('apl_unverified');
                        if ($iahMusicTile) $iahMusicArgs=['GetHaus','hausmusik'];
                        if (($iahMusicArgs[0]??null)==='iahHausmusik' && in_array($iahMusicArgs[1]??null,['videoPlay','videoNative'],true)
                            && !array_key_exists('VideoApp',(array)($iahAudioDevice['supportedInterfaces']??[]))) {
                            $iahMusicLog('warn','Hausmusik.video unsupported_device');
                            return TellResponse::CreatePlainText('Dieses Echo unterstützt keine VideoApp-Wiedergabe.');
                        }
                        $iahAplStage='event_dispatch';
                        $iahAplResult=json_decode(IAH_HausmusikAplEvent($instanceId,$iahAudioKey,
                            json_encode($iahMusicArgs,JSON_THROW_ON_ERROR), (is_array($iahMusicVoiceArgs)?(($iahMusicVoiceArgs[1]??'')==='videoBack'?'iah-hausmusik-video':'iah-hausmusik'):(string)($iahAudioEvent['token']??''))),true);
                        if (!is_array($iahAplResult)||empty($iahAplResult['handled'])) throw new RuntimeException('apl_unhandled');
                        $iahMusicLog('info','Hausmusik.apl '.(string)($iahAplResult['code']??'unknown'));
                        $iahAplStage='response_create';
                        if (is_array($iahAplResult['apl']??null)) {
                            $iahApl=$iahAplResult['apl'];
                            $iahMusicResponse=AskResponse::Create();
                            if (method_exists($iahMusicResponse,'AddAPLRenderDocument')) {
                                $iahMusicResponse->AddAPLRenderDocument($iahApl['doc'],$iahApl['ds'],$iahApl['token']);
                            } else {
                                $iahMusicResponse->AddDirective(['type'=>'Alexa.Presentation.APL.RenderDocument',
                                    'token'=>$iahApl['token'],'document'=>$iahApl['doc'],'datasources'=>$iahApl['ds']]);
                            }
                            return $iahMusicResponse;
                        }
                        // VideoApp requires shouldEndSession to be absent,
                        // even after the SDK attaches the request.
                        if (($iahAplResult['directive']['type']??'')==='VideoApp.Launch') {
                            $iahAplStage='video_response';
                            // IAH_VIDEO_RESPONSE_V42: preserve the SDK object, but serialize a video-only response.
                            $iahBuildVideoResponse=static function(array $directive,?array $videoApl=null): object {
                                if (($directive['type']??'')!=='VideoApp.Launch'
                                    || !is_string($directive['videoItem']['source']??null)) {
                                    throw new RuntimeException('invalid_video_directive');
                                }
                                // APL is an optional presentation of the same freshly authorized media.
                                // Native VideoApp remains byte-for-byte unchanged.
                                $isApl=$videoApl!==null;
                                if ($isApl) {
                                    if (($videoApl['token']??'')!=='iah-hausmusik-video'
                                        || ($videoApl['doc']['type']??'')!=='APL'
                                        || ($videoApl['ds']['video']['url']??null)!==$directive['videoItem']['source'])
                                        throw new RuntimeException('invalid_apl_video');
                                    $directive=['type'=>'Alexa.Presentation.APL.RenderDocument','token'=>$videoApl['token'],
                                        'document'=>$videoApl['doc'],'datasources'=>$videoApl['ds']];
                                }
                                // A named SDK subclass is serializable on gateways that buffer responses.
                                // The modern gateway skips its repeat buffer using IsAudioEventResponse();
                                // a signed video capability must never become the repeatable last speech.
                                if (!class_exists('IAHHausmusikVideoResponse',false)) {
                                    class IAHHausmusikVideoResponse extends TellResponse
                                    {
                                        private array $iahVideoDirective;
                                        private bool $iahIsApl;
                                        public function __construct(array $directive,bool $isApl=false)
                                        {
                                            $this->iahVideoDirective=$directive;
                                            $this->iahIsApl=$isApl;
                                            $this->directives=[$directive];
                                        }
                                        public function GetData(): array
                                        {
                                            $response=['directives'=>[$this->iahVideoDirective]];
                                            if ($this->iahIsApl) $response['shouldEndSession']=true;
                                            return ['version'=>'1.0','response'=>$response];
                                        }
                                        public function GetText(): string
                                        {
                                            return json_encode($this->GetData(),JSON_THROW_ON_ERROR);
                                        }
                                        public function jsonSerialize(): array
                                        {
                                            return $this->GetData();
                                        }
                                        public function IsAudioEventResponse(): bool
                                        {
                                            // Patami uses this flag to exclude non-repeatable responses
                                            // from its last-response buffer. GetData is video-specific.
                                            return true;
                                        }
                                    }
                                }
                                $answer=new IAHHausmusikVideoResponse($directive,$isApl);
                                $expected=['version'=>'1.0','response'=>['directives'=>[$directive]]];
                                if ($isApl) $expected['response']['shouldEndSession']=true;
                                if (json_decode($answer->GetText(),true,32,JSON_THROW_ON_ERROR)!==$expected
                                    || json_decode(json_encode($answer,JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR)!==$expected)
                                    throw new RuntimeException('video_response_invalid');
                                return $answer;
                            };
                            $iahAplVideo=null;
                            $iahVideoCodecs=(array)($iahAudioContext['Viewport']['video']['codecs']??[]);
                            if (is_array($iahAplResult['videoApl']??null)
                                && array_key_exists('Alexa.Presentation.APL',(array)($iahAudioDevice['supportedInterfaces']??[]))
                                && array_intersect(['H_264_41','H_264_42'],$iahVideoCodecs)!==[]) {
                                $iahAplVideo=$iahAplResult['videoApl'];
                            } elseif (is_array($iahAplResult['videoApl']??null)) {
                                $iahMusicLog('info','Hausmusik.video apl_unsupported_native_fallback');
                            }
                            $iahMusicResponse=$iahBuildVideoResponse($iahAplResult['directive'],$iahAplVideo);
                            $iahMusicLog('info',$iahAplVideo!==null?'Hausmusik.video apl_response_ready':'Hausmusik.video response_ready');
                            return $iahMusicResponse;
                        }
                        // Native AudioPlayer playback ends the skill session.
                        // Keep its existing SDK response path unchanged.
                        $iahMusicResponse=TellResponse::CreatePlainText((string)($iahAplResult['speech']??''));
                        if (is_array($iahAplResult['directive']??null)) {
                            $iahAplStage='directive_add';
                            $iahMusicResponse->AddDirective($iahAplResult['directive']);
                        }
                        return $iahMusicResponse;
                    } catch(Throwable $ignored) {
                        $iahAplRejected=$iahAplResult['directive']['audioItem']['stream']['token']??'';
                        if (is_string($iahAplRejected) && $iahAplRejected!=='' && function_exists('IAH_HausmusikRejectDirective')) {
                            try { IAH_HausmusikRejectDirective($instanceId,$iahAplRejected); } catch(Throwable $ignored2) {}
                        }
                        $iahMusicLog('warn','Hausmusik.apl response_error stage='.$iahAplStage.' errorType='.get_class($ignored));
                        return TellResponse::CreatePlainText('Hausmusik konnte nicht geöffnet werden.');
                    }
                }
            }
        }
        $iahAudioPlayer=(array)($iahAudioContext['AudioPlayer']??[]);
        $iahAudioToken=(string)($iahAudioEvent['token']??$iahAudioPlayer['token']??'');
        $iahAudioOffset=max(0,(int)($iahAudioEvent['offsetInMilliseconds']??$iahAudioPlayer['offsetInMilliseconds']??0));
        $iahAudioCallback=str_starts_with($iahAudioType,'AudioPlayer.') || str_starts_with($iahAudioType,'PlaybackController.');
        $iahAudioExplicit=in_array($iahAudioIntent,['HausmusikTestIntent','HausmusikPlayIntent','HausmusikArtistIntent','HausmusikStopIntent','HausmusikUiIntent','HausmusikResumeIntent'],true);
        $iahAudioControl=in_array($iahAudioIntent,['AMAZON.PauseIntent','AMAZON.ResumeIntent','AMAZON.NextIntent',
            'AMAZON.PreviousIntent','AMAZON.StopIntent','AMAZON.CancelIntent','AMAZON.ShuffleOnIntent','AMAZON.ShuffleOffIntent',
            'AMAZON.StartOverIntent','AMAZON.RepeatIntent','AMAZON.LoopOnIntent','AMAZON.LoopOffIntent'],true)
            && (str_starts_with($iahAudioToken,'iah-audio-') || $iahAudioIntent==='AMAZON.ResumeIntent');
        $iahAudioSession=(array)(((array)$rawData)['session']??[]);
        if (in_array($iahAudioIntent,['AMAZON.StopIntent','AMAZON.CancelIntent'],true)
            && ($iahAudioSession['new']??null)===false) $iahAudioControl=false;
        // Record callback arrival before the ownership/token gate. No raw device
        // identifiers, tokens or user speech are written to the music diagnostics.
        $iahTapEvent=in_array($iahAudioType,['PlaybackController.NextCommandIssued','PlaybackController.PreviousCommandIssued',
            'PlaybackController.PauseCommandIssued','PlaybackController.PlayCommandIssued'],true);
        $iahMusicRequestKnown=$iahAudioCallback || in_array($iahAudioIntent,['AMAZON.NextIntent','AMAZON.PreviousIntent',
            'AMAZON.PauseIntent','AMAZON.ResumeIntent'],true);
        if ($iahMusicRequestKnown && ($iahMusicProps['OwnAudioEnabled']??false)===true) {
            $iahMusicRequestName=$iahAudioCallback?$iahAudioType:$iahAudioIntent;
            if (preg_match('/^[A-Za-z0-9.]{1,70}$/D',$iahMusicRequestName))
                $iahMusicLog('info','Hausmusik.event_received type='.$iahMusicRequestName.' token='
                    .($iahAudioToken===''?'missing':(str_starts_with($iahAudioToken,'iah-audio-')?'owned':'foreign'))
                    .' device='.($iahAudioKey===''?'missing':'present'));
        }
        // A known PlaybackController tap without a token is resolved only on the
        // verified requesting device by HausmusikDispatch. Foreign tokens still fail closed.
        $iahMusicTokenlessTap=$iahTapEvent && $iahAudioToken==='' && $iahAudioKey!==''
            && function_exists('IAH_HausmusikDispatch');
        if ($iahAudioCallback && !str_starts_with($iahAudioToken,'iah-audio-') && !$iahMusicTokenlessTap) return null;
        if ($iahAudioCallback || ($iahAudioType==='IntentRequest' && ($iahAudioExplicit || $iahAudioControl))) {
            if (($iahMusicProps['OwnAudioEnabled']??false)!==true) {
                if ($iahAudioCallback) return null;
                if ($iahAudioExplicit) return TellResponse::CreatePlainText('Hausmusik ist deaktiviert.');
            } else {
            $iahAudioStage = 'instance_check';
            $iahAudioResult=[];
            $iahAudioFailure = 'instance_unverified';
            try {
                // Patami may call Execute from another script, with no local $_IPS SELF.
                // Trust direct ownership, or a single installed instance with a valid config;
                // never choose between multiple possible instances by guessing.
                $iahAudioInstances = array_map('intval', IPS_GetInstanceListByModuleID(IAH_MODULE_GUID));
                if ($instanceId <= 0 || !in_array($instanceId, $iahAudioInstances, true)) {
                    throw new RuntimeException('instance_unverified');
                }
                $iahAudioSelf = (int)($_IPS['SELF'] ?? $GLOBALS['_IPS']['SELF'] ?? 0);
                $iahAudioOwner = iah_resolve_instance_from_object($iahAudioSelf);
                if ($iahAudioOwner === $instanceId) {
                    $iahMusicLog('info', 'Hausmusik.diagnostic instance=direct');
                } elseif (count($iahAudioInstances) === 1
                    && !in_array($iahAudioOwner, $iahAudioInstances, true)
                    && (int)($propsEarly['SystemConfigScriptId'] ?? 0) > 0
                    && IPS_ScriptExists((int)$propsEarly['SystemConfigScriptId'])) {
                    $iahMusicLog('info', 'Hausmusik.diagnostic instance=unique_config');
                } else {
                    throw new RuntimeException('instance_unverified');
                }
                $iahAudioStage = 'helper_resolve';
                $iahAudioFailure = 'helper_missing';
                // Resolve only the verified module's installed helper; never read an Alexa-supplied URL.
                $iahAudioParent = iah_get_child_object($instanceId, 'iahHelper', 'Alexa new devices helper');
                $iahAudioHelper = iah_get_child_object($iahAudioParent, 'ownAudioScript', 'OwnAudio');
                if ($iahAudioHelper <= 0 || !IPS_ScriptExists($iahAudioHelper)
                    || iah_resolve_instance_from_object($iahAudioHelper) !== $instanceId) {
                    throw new RuntimeException('helper_missing');
                }
                $iahAudioStage = 'helper_load';
                $iahAudioFailure = 'helper_load_error';
                require_once IPS_GetScriptFile($iahAudioHelper);
                if (!class_exists('IAHOwnAudio', false)) throw new RuntimeException('helper_class_missing');
                $iahAudioStage = 'stream_lookup';
                $iahAudioFailure = 'lookup_error';
                $iahAudioSlots = (array)(((array)($iahAudioEvent['intent'] ?? []))['slots'] ?? []);
                $iahAudioSlot = (array)($iahAudioSlots[$iahAudioIntent==='HausmusikArtistIntent'?'artist':'stream'] ?? []);
                $iahAudioAlias = $iahAudioSlot['value'] ?? ((array)($iahAudioSlot['slotValue'] ?? []))['value'] ?? '';
                if (!is_string($iahAudioAlias)) $iahAudioAlias='';
                if ($iahVoiceAlias!=='') $iahAudioAlias=$iahVoiceAlias;
                if (in_array($iahAudioIntent,['HausmusikPlayIntent','HausmusikArtistIntent'],true) && trim($iahAudioAlias)==='') $iahMusicLog('warn','Hausmusik.diagnostic music_intent_empty_slot');
                if ($iahAudioIntent==='HausmusikPlayIntent') $iahAudioAlias=trim(preg_replace('/\s+ab$/iu','',$iahAudioAlias)??$iahAudioAlias);
                // Keep the proven Musikprobe path independent of queue/gateway changes.
                $iahAudioQueueActive=($iahMusicProps['OwnAudioQueueEnabled']??true)===true && function_exists('IAH_HausmusikDispatch');
                if ($iahMusicOwner>0 && function_exists('IAH_HausmusikDispatch')) {
                    $iahAudioResult=json_decode(IAH_HausmusikDispatch($instanceId,$iahAudioKey,$iahAudioType,$iahAudioIntent,
                        $iahAudioAlias,$iahAudioToken,$iahAudioOffset),true);
                    if (!is_array($iahAudioResult)) throw new RuntimeException('queue_response');
                } elseif ($iahMusicOwner>0) {
                    throw new RuntimeException('settings_dispatch_missing');
                } elseif ($iahAudioIntent==='HausmusikTestIntent' && !$iahAudioCallback) {
                    if ($iahAudioIntent==='HausmusikArtistIntent') { $iahAudioIntent='HausmusikPlayIntent'; $iahAudioAlias='musik von '.$iahAudioAlias; }
                    $iahAudioResult=IAHOwnAudio::decide($propsEarly,$iahAudioIntent,$iahAudioAlias)+['handled'=>true];
                } elseif ($iahAudioQueueActive) {
                    $iahAudioResult=json_decode(IAH_HausmusikDispatch($instanceId,$iahAudioKey,$iahAudioType,$iahAudioIntent,
                        $iahAudioAlias,$iahAudioToken,$iahAudioOffset),true);
                    if (!is_array($iahAudioResult)) throw new RuntimeException('queue_response');
                } elseif ($iahAudioExplicit && $iahAudioIntent!=='HausmusikUiIntent') {
                    if ($iahAudioIntent==='HausmusikArtistIntent') { $iahAudioIntent='HausmusikPlayIntent'; $iahAudioAlias='musik von '.$iahAudioAlias; }
                    $iahAudioResult=IAHOwnAudio::decide($propsEarly,$iahAudioIntent,$iahAudioAlias)+['handled'=>true];
                } else {
                    $iahAudioResult=['handled'=>false,'code'=>'queue_unavailable','speech'=>''];
                }
                if ($iahAudioCallback) {
                    $iahMusicLog('info','Hausmusik.event '.$iahAudioType);
                    $iahMusicLog('info','Hausmusik.diagnostic event='.($iahAudioResult['code']??'queue_unknown'));
                }
                if (!empty($iahAudioResult['handled'])) {
                    $iahMusicLog('info', 'Hausmusik.diagnostic lookup=' . $iahAudioResult['code']);
                    if ($iahAudioCallback && !isset($iahAudioResult['directive'])) return null;
                    $iahAudioStage = 'response_create';
                    $iahAudioFailure = 'response_error';
                    $iahAudioResponse = TellResponse::CreatePlainText($iahAudioCallback?'':(string)$iahAudioResult['speech']);
                    if (isset($iahAudioResult['directive'])) {
                        $iahAudioStage = 'directive_add';
                        $iahAudioFailure = 'directive_error';
                        $iahAudioResponse->AddDirective($iahAudioResult['directive']);
                    }
                    if ($iahAudioCallback) {
                        $iahAudioStage='event_response';
                        $iahAudioFailure='event_response_unsupported';
                        $iahAudioResponse=IAHOwnAudio::silentEventResponse($iahAudioResponse,$iahAudioResult['directive']);
                        if ($iahAudioResponse===null) throw new RuntimeException('event_response_unsupported');
                    }
                    $iahMusicLog('info', 'Hausmusik.directive ' . $iahAudioResult['code']);
                    return $iahAudioResponse;
                }
                if ($iahAudioCallback) return null;
                if ($iahAudioExplicit) return TellResponse::CreatePlainText('Die Musikwarteschlange ist nicht verfügbar.');
                // Non-owned standard intents continue through the existing house router.
            } catch (Throwable $iahAudioError) {
                $iahRejectedToken=$iahAudioResult['directive']['audioItem']['stream']['token']??'';
                if (is_string($iahRejectedToken) && $iahRejectedToken!=='' && function_exists('IAH_HausmusikRejectDirective')) {
                    try { IAH_HausmusikRejectDirective($instanceId,$iahRejectedToken); } catch (Throwable $ignored) {}
                }
                $iahMusicLog('warn', 'Hausmusik.diagnostic failed stage=' . $iahAudioStage
                    . ' code=' . $iahAudioFailure . ' errorType=' . get_class($iahAudioError));
                $iahMusicLog('warn', 'Hausmusik.directive sdk_or_helper_error');
                if ($iahAudioCallback) return null;
                if ($iahAudioExplicit || str_starts_with($iahAudioToken,'iah-audio-'))
                    return TellResponse::CreatePlainText('Hausmusik konnte nicht gestartet werden.');
            }
            }
        }
        // IAH_OWN_AUDIO_V1_END
        $CFG = iah_build_system_configuration($instanceId);
        if (!empty($CFG['missing'])) {
            return TellResponse::CreatePlainText('Fehler: Folgende IDs fehlen oder konnten nicht erzeugt werden: ' . implode(', ', $CFG['missing']));
        }

        $V = $CFG['var'];
        $S = $CFG['script'];
        // IAH_LAST_ALEXA_RUNTIME_BEGIN
        $iahRuntimeStarted = hrtime(true);
        $iahRuntimeRequestType = (string)(((array)(((array)$rawData)['request'] ?? []))['type'] ?? $request->type ?? '');
        $iahRecordAplWrite = static function (int $id, int $value, string $source) use ($instanceId): void {
            if (RequestAction($id, $value) === true && $instanceId > 0 && function_exists('IAH_RecordAlexaVariableAction')) {
                try {
                    IAH_RecordAlexaVariableAction($instanceId, $id, $source, 'RequestAction',
                        json_encode($value, JSON_THROW_ON_ERROR));
                } catch (Throwable $ignored) {}
            }
        };
        // IAH_LAST_ALEXA_RUNTIME_END
        $pageMappings = is_array($V['pageMappings'] ?? null) ? $V['pageMappings'] : [];
        $launchCatalog = is_array($CFG['launchCatalog'] ?? null) ? $CFG['launchCatalog'] : [];
        $rendererDomains = is_array($CFG['rendererDomains'] ?? null) ? $CFG['rendererDomains'] : [];
        $rendererDomainMap = [];
        foreach ($rendererDomains as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $routeKey = strtolower((string)($entry['route'] ?? ''));
            if ($routeKey === '') {
                continue;
            }
            $rendererDomainMap[$routeKey] = $entry;
        }
        $rendererRoomDomainKeys = [];
        foreach ($rendererDomainMap as $routeKey => $entry) {
            $roomDomain = strtolower((string)($entry['roomDomain'] ?? ''));
            if ($roomDomain === '') {
                $roomDomain = $routeKey;
            }
            $rendererRoomDomainKeys[$routeKey] = $roomDomain;
        }
        $rendererDomainSynonyms = [];
        foreach ($rendererDomainMap as $routeKey => $entry) {
            foreach ([
                $routeKey,
                strtolower((string)($entry['roomDomain'] ?? '')),
                strtolower((string)($entry['logName'] ?? '')),
                strtolower((string)($entry['title'] ?? '')),
            ] as $syn) {
                $syn = trim((string) $syn);
                if ($syn === '' || in_array($syn, ['devices', 'sprinkler'], true)) {
                    continue;
                }
                $rendererDomainSynonyms[$syn] = $routeKey;
            }
        }
        $claimedRoomDomains = [];
        foreach ($rendererRoomDomainKeys as $roomDomain) {
            if ($roomDomain === '') {
                continue;
            }
            $claimedRoomDomains[$roomDomain] = true;
        }

        $writeRuntimeString = static function ($varId, string $value): void {
            // IAH_LAST_ALEXA_LEGACY_BEGIN
            if (function_exists('IAH_RecordAlexaInteraction')) return;
            // IAH_LAST_ALEXA_LEGACY_END
            $id = (int) $varId;
            if ($id > 0) {
                @SetValueString($id, $value);
            }
        };

        // Legacy alias: expose lueftung_toggle also as lueft_stellen
        if (isset($V['ActionsEnabled']) && is_array($V['ActionsEnabled'])) {
            if (!isset($V['ActionsEnabled']['lueft_stellen']) && isset($V['ActionsEnabled']['lueftung_toggle'])) {
                $V['ActionsEnabled']['lueft_stellen'] = $V['ActionsEnabled']['lueftung_toggle'];
            }
        }
        if (isset($CFG['var']['ActionsEnabled']) && is_array($CFG['var']['ActionsEnabled'])) {
            if (!isset($CFG['var']['ActionsEnabled']['lueft_stellen']) && isset($CFG['var']['ActionsEnabled']['lueftung_toggle'])) {
                $CFG['var']['ActionsEnabled']['lueft_stellen'] = $CFG['var']['ActionsEnabled']['lueftung_toggle'];
            }
        }
        $baseUrl = (string)($V['BaseUrl'] ?? '');
        $token   = (string)($V['Token']   ?? '');
        $source  = (string)($V['Source']  ?? '');

        // --- Core-Helper laden (applyApl/makeCard/matchDomain/…)
        if (!isset($V['CoreHelpers']) || (int)$V['CoreHelpers'] === 0) {
            return TellResponse::CreatePlainText('Fehler: Die ID für "CoreHelpers" (Helfer-Skript) ist nicht in der Konfiguration gesetzt. (var.CoreHelpers)');
        }

        $CORE = require IPS_GetScriptFile((int)$V['CoreHelpers']);
        $applyApl       = $CORE['applyApl'];
        $makeCard       = $CORE['makeCard'];
        $maskToken      = $CORE['maskToken'];
        $matchDomain    = $CORE['matchDomain'];
        $resetState     = $CORE['resetState'];
        $getDomainPref  = $CORE['getDomainPref'];
        $mkCid          = $CORE['mkCid'];
        $logExt         = $CORE['logExt'];
        $getSlotCH      = $CORE['getSlot'];
        $parseAplArgs   = $CORE['parseAplArgs'];
        $roomSpokenCH   = $CORE['room_key_by_spoken'];
        $domainFromAPL  = $CORE['domainFromAplArgs'];
        $buildTabsCache = $CORE['buildTabsCache'];
        $findTabIdCH    = $CORE['findTabId'];
        $fallbackTabCH  = $CORE['fallbackTabDomain'];
        $extractNumber  = $CORE['extractNumberOnly'];
        $mergeDecimal   = $CORE['maybeMergeDecimalFromPercent'];

        // Slot-Helfer: bevorzugt die Slot-ID aus den Resolutions (Canonical-Value)
        $getSlotId = static function ($request, string $slotName) use ($getSlotCH) {
            try {
                $extractIdFromSlot = static function ($slotArr): ?string {
                    if (!is_array($slotArr)) {
                        return null;
                    }
                    $lower = static function ($value) use (&$lower) {
                        if (!is_array($value)) {
                            return $value;
                        }
                        $out = [];
                        foreach ($value as $k => $v) {
                            $out[mb_strtolower((string)$k, 'UTF-8')] = $lower($v);
                        }
                        return $out;
                    };
                    $normalized = $lower($slotArr);
                    $resPA = $normalized['resolutions']['resolutionsperauthority'] ?? null;
                    if (is_array($resPA)) {
                        foreach ($resPA as $entry) {
                            $values = $entry['values'] ?? [];
                            if (!is_array($values)) {
                                continue;
                            }
                            foreach ($values as $valWrap) {
                                $v = $valWrap['value'] ?? null;
                                if (!is_array($v)) {
                                    continue;
                                }
                                if (!empty($v['id'])) {
                                    return (string)$v['id'];
                                }
                                if (!empty($v['name'])) {
                                    return (string)$v['name'];
                                }
                            }
                        }
                    }
                    if (!empty($normalized['id'])) {
                        return (string)$normalized['id'];
                    }
                    if (!empty($normalized['name'])) {
                        return (string)$normalized['name'];
                    }
                    if (!empty($normalized['value'])) {
                        return (string)$normalized['value'];
                    }
                    return null;
                };
                $raw = null;

                if (is_object($request)) {
                    $ref = new ReflectionClass($request);
                    if ($ref->hasProperty('data')) {
                        $prop = $ref->getProperty('data');
                        $prop->setAccessible(true);
                        $raw = $prop->getValue($request);
                    }
                }

                if (is_object($raw)) {
                    $raw = json_decode(json_encode($raw), true);
                }
                if (!is_array($raw)) {
                    $slotObj = $getSlotCH($request, $slotName);
                    if (is_object($slotObj)) {
                        $slotObj = json_decode(json_encode($slotObj), true);
                    }
                    $slotId = $extractIdFromSlot($slotObj);
                    if ($slotId !== null) {
                        return $slotId;
                    }
                    return is_string($slotObj) ? $slotObj : null;
                }

                $lower = static function ($value) use (&$lower) {
                    if (!is_array($value)) {
                        return $value;
                    }
                    $out = [];
                    foreach ($value as $k => $v) {
                        $out[mb_strtolower((string)$k, 'UTF-8')] = $lower($v);
                    }
                    return $out;
                };

                $root   = $lower($raw);
                $sName  = mb_strtolower($slotName, 'UTF-8');
                $slotArr = null;

                if (isset($root['request']['intent']['slots'][$sName])) {
                    $slotArr = $root['request']['intent']['slots'][$sName];
                } elseif (isset($root['request']['intent']['slots']) && is_array($root['request']['intent']['slots'])) {
                    foreach ($root['request']['intent']['slots'] as $entry) {
                        if (!is_array($entry)) {
                            continue;
                        }
                        $name = mb_strtolower((string)($entry['name'] ?? ''), 'UTF-8');
                        if ($name === $sName) {
                            $slotArr = $entry;
                            break;
                        }
                    }
                } elseif (isset($root['session']['attributes']['slots'][$sName])) {
                    $slotArr = $root['session']['attributes']['slots'][$sName];
                } elseif (isset($root['session']['attributes']['slots']) && is_array($root['session']['attributes']['slots'])) {
                    foreach ($root['session']['attributes']['slots'] as $entry) {
                        if (!is_array($entry)) {
                            continue;
                        }
                        $name = mb_strtolower((string)($entry['name'] ?? ''), 'UTF-8');
                        if ($name === $sName) {
                            $slotArr = $entry;
                            break;
                        }
                    }
                }

                if (($GLOBALS['__ALEXA_LOG_LEVEL'] ?? 'info') === 'debug') {
                    IPS_LogMessage(
                        'Alexa',
                        'SLOTSTRUCT_' . $slotName . '=' . json_encode($slotArr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    );
                }

                if (is_array($slotArr)) {
                    $resPA = $slotArr['resolutions']['resolutionsperauthority'] ?? null;
                    if (is_array($resPA)) {
                        foreach ($resPA as $entry) {
                            $values = $entry['values'] ?? [];
                            if (!is_array($values)) {
                                continue;
                            }
                            foreach ($values as $valWrap) {
                                $v = $valWrap['value'] ?? null;
                                if (!is_array($v)) {
                                    continue;
                                }
                                if (!empty($v['id'])) {
                                    return (string)$v['id'];
                                }
                                if (!empty($v['name'])) {
                                    return (string)$v['name'];
                                }
                            }
                        }
                    }

                    if (!empty($slotArr['id'])) {
                        return (string)$slotArr['id'];
                    }
                    if (!empty($slotArr['value'])) {
                        return (string)$slotArr['value'];
                    }
                }
            } catch (Throwable $e) {
                if (($GLOBALS['__ALEXA_LOG_LEVEL'] ?? 'info') === 'debug') {
                    IPS_LogMessage('Alexa', 'getSlotId(' . $slotName . ') error: ' . $e->getMessage());
                }
            }

            return $getSlotCH($request, $slotName);
        };

        // IAH_LAST_ALEXA_CURRENT_SLOTS_BEGIN
        // A complete request envelope is authoritative, including missing
        // slots. An SDK/legacy helper may expose values from another turn.
        $iahCurrentRequest = (array)(((array)$rawData)['request'] ?? []);
        if (strcasecmp((string)($iahCurrentRequest['type'] ?? ''), 'IntentRequest') === 0) {
            $iahRequestIntent = (array)($iahCurrentRequest['intent'] ?? []);
            $iahRequestSlots = [];
            foreach ((array)($iahRequestIntent['slots'] ?? []) as $iahSlotKey => $iahSlot) {
                $iahSlot = (array)$iahSlot;
                $iahSlotName = strtolower((string)($iahSlot['name'] ?? $iahSlotKey));
                $iahSlotValue = $iahSlot['value'] ?? ((array)($iahSlot['slotValue'] ?? []))['value'] ?? null;
                if ((is_string($iahSlotValue) || is_int($iahSlotValue) || is_float($iahSlotValue))
                    && trim((string)$iahSlotValue) !== '') {
                    $iahRequestSlots[$iahSlotName] = $iahSlotValue;
                }
            }
            $getSlotCH = static fn($req, string $name) => $iahRequestSlots[strtolower($name)] ?? null;
            $iahLegacyGetSlotId = $getSlotId;
            $getSlotId = static function ($req, string $name) use ($iahRequestSlots, $iahLegacyGetSlotId) {
                $value = $iahRequestSlots[strtolower($name)] ?? null;
                return $value === null ? null : ($iahLegacyGetSlotId($req, $name) ?? $value);
            };
        }
        // IAH_LAST_ALEXA_CURRENT_SLOTS_END
        // Helfer-Skripte
        $DM_HELPERS = require IPS_GetScriptFile((int)$V['DeviceMap']);
        $RBUILDER = require IPS_GetScriptFile((int)$V['RoomBuilderHelpers']);

        // --------- Lexikon & Normalizer ---------
        $LEX  = require IPS_GetScriptFile($V['Lexikon']);
        $PAT  = $LEX['patterns'];

        $NORM = require IPS_GetScriptFile($S['NORMALIZER']);
        $lc                  = $NORM['lc'];
        $normalizeRoom       = $NORM['room_slug'];
        $token_norm          = $NORM['token_norm'];
        $normalize_action    = $NORM['action'];
        $normalize_decimal_words = static function (string $s) use ($NORM, $PAT) {return $NORM['decimal_words']($s, $PAT['decimal_words']);};

        // --------- Config laden Ende ---------

        // --------- Logging Wrapper ---------
        $LOG_LEVEL = (string)($V['LOG_LEVEL'] ?? 'info');
        $rank = ['off'=>0,'warn'=>1,'info'=>2,'debug'=>3];
        $log = static function(string $lvl, string $msg, $ctx=null) use ($LOG_LEVEL,$rank,$JSON) {
            if (($rank[$lvl]??2) <= ($rank[$LOG_LEVEL]??2)) {
                IPS_LogMessage('Alexa', $msg . ($ctx!==null?(' '.json_encode($ctx,$JSON)):''));
            }
        };

        $log('debug', 'SupportedInterfaces', array_keys((array)($request->context->System->device->supportedInterfaces ?? [])));
        $intentName = method_exists($request,'GetIntentName') ? (string)$request->GetIntentName() : '';
        $log('debug','Intent', $intentName);

        // --------- ActionsEnabled ---------
        $IDS  = (array)($V['ActionsEnabled'] ?? []);
        $read = static function ($id) { return $id ? (bool)GetValue($id) : false; };
        $ACTIONS_ENABLED = [
            'heizung'       => ['stellen_aendern' => $read($IDS['heizung_stellen']      ?? 0)],
            'jalousie'      => ['steuern'         => $read($IDS['jalousie_steuern']     ?? 0)],
            'licht'         => ['switches'        => $read($IDS['licht_switches']       ?? 0), 'dimmers'         => $read($IDS['licht_dimmers']        ?? 0)],
            'lueftung'      => ['toggle'          => $read($IDS['lueft_stellen']        ?? ($IDS['lueftung_toggle'] ?? 0))],
            'geraete'       => ['toggle'          => $read($IDS['geraete_toggle']       ?? 0)],
            'bewaesserung'  => ['toggle'          => $read($IDS['bewaesserung_toggle']  ?? 0)],
        ];
        $lueftEnabled = (bool)($ACTIONS_ENABLED['lueftung']['toggle'] ?? false);
        $ACTIONS_ENABLED['lueft_stellen'] = $lueftEnabled;
        $ACTIONS_ENABLED['lueft'] = ['stellen_aendern' => $lueftEnabled, 'stellen' => $lueftEnabled];
        $log('debug','AE(main)', $ACTIONS_ENABLED);

        // --------- RoomsCatalog ---------
        // IAH_NAVIGATION_OVERLAY_V335_BEGIN: do not modify RoomsCatalog on disk.
        $catalogRooms = (array) require IPS_GetScriptFile($S['ROOMS_CATALOG']);
        // IAH_ROOM_UI_OVERLAY_V3311_BEGIN
        // V3.3.11: Szenen, Standardtasten und zentrale Lueftung stammen
        // nach der Migration ausschliesslich aus SystemConfiguration PROD.
        // Renderer erhalten weiterhin ihre bisherigen RoomsCatalog-Pfade,
        // ohne dass UI-Daten im RoomsCatalog gespeichert werden muessen.
        $globalUi = $CFG['roomUi']['globalDomains'] ?? null;
        if (is_array($globalUi) && $globalUi !== []) {
            if (!is_array($catalogRooms['global'] ?? null)) $catalogRooms['global'] = [];
            if (!is_array($catalogRooms['global']['domains'] ?? null)) {
                $catalogRooms['global']['domains'] = [];
            }
            foreach (['jalousie','licht','lueftung'] as $domainKey) {
                if (isset($globalUi[$domainKey]) && is_array($globalUi[$domainKey])) {
                    $catalogRooms['global']['domains'][$domainKey] = $globalUi[$domainKey];
                }
            }
        }
        // IAH_ROOM_UI_OVERLAY_V3311_END

        if (($CFG['navigation']['mode'] ?? '') === 'active') {
            $helperId = iah_get_child_object($instanceId, 'iahHelper', 'Alexa new devices helper');
            $runtimeId = iah_get_child_object($helperId, 'navigationRuntimeScript', 'NavigationRuntime');
            if ($runtimeId <= 0 || !IPS_ScriptExists($runtimeId)) {
                IPS_LogMessage('Alexa', 'V3.3.5 Navigationshelfer fehlt; bitte Modul aktualisieren.');
                return TellResponse::CreatePlainText('Navigation vorübergehend nicht verfügbar.');
            }
            try {
                $navigationHelper = require IPS_GetScriptFile($runtimeId);
                if (!is_array($navigationHelper) || !is_callable($navigationHelper['project'] ?? null)) {
                    throw new RuntimeException('navigation projection missing');
                }
                $catalogRooms = $navigationHelper['project']($catalogRooms, $CFG['navigation']);
            } catch (Throwable $e) {
                IPS_LogMessage('Alexa', 'V3.3.5 Navigation projektion fehlgeschlagen: '.get_class($e));
                return TellResponse::CreatePlainText('Navigation vorübergehend nicht verfügbar.');
            }
        }
        $ROOMS = iah_merge_global_room_domains($catalogRooms);
        // IAH_NAVIGATION_OVERLAY_V335_END
        $externalPages = iah_build_external_page_catalog($ROOMS, $pageMappings, $launchCatalog);
        if (!is_array($ROOMS) || $ROOMS === []) {
            return TellResponse::CreatePlainText('Fehler: RoomsCatalog leer oder ungültig.');
        }

        $tabDomains = iah_detect_rooms_catalog_tab_domains($ROOMS, $lc);
        $tabDomainSynonyms = [];
        foreach ($tabDomains as $routeKey => $entry) {
            foreach ((array)($entry['synonyms'] ?? []) as $synonym) {
                if ($synonym === '') {
                    continue;
                }
                $tabDomainSynonyms[$synonym] = $routeKey;
            }
        }
        $addedDynamicRoute = false;
        foreach ($tabDomains as $routeKey => $entry) {
            $roomDomain = strtolower((string)($entry['roomDomain'] ?? $routeKey));
            if ($roomDomain === '') {
                $roomDomain = $routeKey;
            }
            if (isset($claimedRoomDomains[$roomDomain])) {
                continue;
            }
            if (!isset($rendererDomainMap[$routeKey])) {
                $rendererDomainMap[$routeKey] = array_merge(iah_renderer_domain_base($routeKey), $entry);
            }
            $rendererRoomDomainKeys[$routeKey] = $roomDomain;
            $claimedRoomDomains[$roomDomain] = true;
            $addedDynamicRoute = true;
        }
        if ($addedDynamicRoute) {
            $rendererDomains = array_values($rendererDomainMap);
            $CFG['rendererDomains'] = $rendererDomains;
        }

        // ---------- Frühe Slots (zweite Runde) ----------
        // 1) IDs (kommen idealerweise aus resolutionsPerAuthority->...->id)
        $action1Id  = (string)($getSlotId($request,'Action')  ?? '');
        $szene1Id   = (string)($getSlotId($request,'Szene')   ?? '');
        $device1Id  = (string)($getSlotId($request,'Device')  ?? '');
        $room1Id    = (string)($getSlotId($request,'Room')    ?? '');
        $object1Id  = (string)($getSlotId($request,'Object')  ?? '');
        $alles1Id   = (string)($getSlotId($request,'Alles')   ?? '');

        // 2) Rohwerte (Slot-Value aus CoreHelpers:getSlot)
        $action1Val  = (string)($getSlotCH($request,'Action')  ?? '');
        $szene1Val   = (string)($getSlotCH($request,'Szene')   ?? '');
        $device1Val  = (string)($getSlotCH($request,'Device')  ?? '');
        $room1Val    = (string)($getSlotCH($request,'Room')    ?? '');
        $object1Val  = (string)($getSlotCH($request,'Object')  ?? '');
        $alles1Val   = (string)($getSlotCH($request,'Alles')   ?? '');
        $number1     = $getSlotCH($request,'Number')   ?? null;
        $prozent1    = $getSlotCH($request,'Prozent')  ?? null;

        // 3) Normalisierte Werte (wie bisher) – werden im weiteren Code benutzt
        $action1  = $lc($action1Id);
        $szene1   = $lc($szene1Id);
        $device1  = $lc($device1Id);
        $room1    = $lc($room1Id);
        $object1  = $lc($object1Id);
        $alles1   = $lc($alles1Id);

        $rawSlots = [
            "a"  => $action1,
            "s"  => $szene1,
            "d"  => $device1,
            "r"  => $room1,
            "o"  => $object1,
            "n"  => $number1,
            "p"  => $prozent1,
            "al" => $alles1,
        ];

        $rawSlotIds = [
            "a"  => $action1Id,
            "s"  => $szene1Id,
            "d"  => $device1Id,
            "r"  => $room1Id,
            "o"  => $object1Id,
            "n"  => $number1,
            "p"  => $prozent1,
            "al" => $alles1Id,
        ];

        $rawSlotValues = [
            "a"  => $action1Val,
            "s"  => $szene1Val,
            "d"  => $device1Val,
            "r"  => $room1Val,
            "o"  => $object1Val,
            "n"  => $number1,
            "p"  => $prozent1,
            "al" => $alles1Val,
        ];

        // Logging:
        // RawSlots     = normalisiert (für KI/Fallback)
        // RawSlotIds   = das, was getSlotId liefert (also z.B. "werbistdu")
        // RawSlotValues= der originale Slot-Value (z.B. "wer bist du")
        $log('debug','RawSlots',      $rawSlots);
        $log('debug','RawSlotIds',    $rawSlotIds);
        $log('debug','RawSlotValues', $rawSlotValues);

        $rawSlotsToText = static function (array $slots): string {
            $orderedKeys = ['a', 's', 'd', 'r', 'o', 'al'];
            $parts = [];

            $maybeAddString = static function ($value) use (&$parts): void {
                if (!is_string($value)) {
                    return;
                }
                $value = trim($value);
                if ($value === '' || $value === '?') {
                    return;
                }
                $parts[] = $value;
            };

            foreach ($orderedKeys as $key) {
                if (array_key_exists($key, $slots)) {
                    $maybeAddString($slots[$key]);
                }
            }

            if (array_key_exists('n', $slots) && $slots['n'] !== null && $slots['n'] !== '' && $slots['n'] !== '?') {
                $parts[] = trim((string) $slots['n']);
            }

            if (array_key_exists('p', $slots) && $slots['p'] !== null && $slots['p'] !== '' && $slots['p'] !== '?') {
                $parts[] = trim((string) $slots['p']) . '%';
            }

            return trim(implode(' ', $parts));
        };

        $kiParserOverride = null;
        $kiParserConfig = is_array($V['KIIntentParser'] ?? null) ? $V['KIIntentParser'] : [];
        // The same published RoomsCatalog used by the primary house-query backend.
        $kiParserConfig['rooms_catalog_script_id']=(int)($S['ROOMS_CATALOG']??0);
        $kiParserScriptId = (int)($V['KIIntentParserScript'] ?? 0);
        $rawUserText = iah_extract_raw_user_text($request);
        $slotsEmpty = (
            $action1 === '' && $device1 === '' && $room1 === '' && $object1 === '' && $alles1 === '' && $szene1 === '' &&
            ($number1 === null || $number1 === '' || $number1 === '?') && ($prozent1 === null || $prozent1 === '' || $prozent1 === '?')
        );

        $kiParserEnabled = (bool)($kiParserConfig['enabled'] ?? true);
        $shouldCallKiParser = $kiParserEnabled && $kiParserScriptId > 0 && function_exists('IPS_RunScriptWaitEx');

        $invokeKiParser = static function (string $text, string $reason) use (&$kiParserOverride, $kiParserScriptId, $kiParserConfig, $instanceId, $log, $lc) {
            if ($text === '') {
                return;
            }

            $log('debug', 'KIIntentParser.trigger.' . $reason, ['chars' => mb_strlen($text, 'UTF-8')]);
            $kiResponseRaw = IPS_RunScriptWaitEx($kiParserScriptId, [
                'text'=>$text,'ki_cost_instance_id'=>$instanceId,
                'cfg'=>['rooms_catalog_script_id'=>(int)($kiParserConfig['rooms_catalog_script_id']??0)]
            ]);
            $kiParsed = json_decode((string) $kiResponseRaw, true);
            if (is_array($kiParsed) && !empty($kiParsed['rate_limited'])) {
                $log('warn', 'KIIntentParser.rate_limited', []);
                return;
            }
            if (is_array($kiParsed)) {
                $kiParserOverride = [
                    'action' => $lc((string) ($kiParsed['action'] ?? '')),
                    'device' => $lc((string) ($kiParsed['device'] ?? '')),
                    'room'   => $lc((string) ($kiParsed['room'] ?? '')),
                    'number' => $kiParsed['number'] ?? null,
                ];
                $log('debug', 'KIIntentParser.ok', $kiParserOverride);
                return;
            }

            $log('warn', 'KIIntentParser.parse_failed', ['raw' => $kiResponseRaw]);
        };

        // ---------- Exit ----------
        $wantsExit = in_array($action1, ['ende','fertig','exit'], true) ||
            ($action1 === 'ende' && $device1 === '' && $room1 === '' && $object1 === '' && $szene1 === '' && $alles1 === '' &&
            ($number1 === null || $number1 === '' || $number1 === '?') && ($prozent1 === null || $prozent1 === '' || $prozent1 === '?'));
        if ($wantsExit) {
            $resetState($V);
            SetValueBoolean($V['SKILL_ACTIVE'], false);
            return TellResponse::CreatePlainText('ok, bis bald!');
        }

        // ---------- Launch/Zurück ----------
        $IS_LAUNCH = $request->IsLaunchRequest();
        $IS_BACK   = ($lc($getSlotId($request,'Action') ?? '') === 'zurück');
        if ($IS_LAUNCH || $IS_BACK) { $resetState($V); }

        // ---------- APL_ARGS zentral ----------
        $APL = $parseAplArgs($request);
        $log('debug','APL_ARGS', $APL['args']);

        // ============================================================
        // HOME_AGENT_VOICE_HOOK_BEGIN
        // Nach jeder Alexa-Anfrage den bestehenden Systemlog in die
        // kopierbare Stringvariable übernehmen. Der 15-s-Timer erfasst
        // zusätzlich verzögert eintreffende Nachrichten.
        if ($instanceId > 0 && function_exists('IAH_RefreshAlexaLogBuffer')) {
            register_shutdown_function(static function () use ($instanceId): void {
                try {
                    IAH_RefreshAlexaLogBuffer($instanceId);
                } catch (Throwable $ignored) {
                    // Diagnose darf die eigentliche Alexa-Antwort nicht stören.
                }
            });
        }

        // AskResponse hält den Alexa-Skill nach einer KI-Antwort für die nächste Frage offen.
        // Ein Reprompt wird nur nach einer Sprechpause ausgegeben; Alexa begrenzt die Sitzungsdauer.
        $iahLastInteraction = null;
        $iahLastOutcome = static function (string $route, string $answer, string $status, string $rule = '') use (&$iahLastInteraction): void {
            if ($iahLastInteraction === null) return;
            $iahLastInteraction['route'] = $route;
            $iahLastInteraction['answer'] = $answer;
            $iahLastInteraction['status'] = $status;
            $iahLastInteraction['ruleKey'] = $rule;
        };
        // IAH_HOUSE_SUMMARY_BEGIN
        $kiAlexaKeepOpen = static function (
            string $text, string $status = 'Hinweis', string $question = '', bool $aplSupported = false,
            string $answerSource = '', array $readings = [], string $displayTitle = '', string $displayIcon = '',
            int $displayDeviceId = 0, string $displayStatus = '', bool $tileResult = false,
            string $tileLayout = 'auto', bool $tileShowStatus = true,
            string $tileFixedIcon = '', bool $tileSpeak = true
        ) use ($iahLastOutcome, $applyApl, $baseUrl, $token, $S, $V, $ROOMS, $CFG, $ACTIONS_ENABLED) {
            $isDialog = $status === 'Rückfrage' || in_array($answerSource, ['clarification', 'archive_clarification'], true);
            $text=trim(preg_replace('/(?:^|(?<=[.!?])\s+)(?:bitte\s+)?(?:sage|sag|antworte|frag|frage)\b[^\r\n]*?(?:zum\s+beispiel|z\.?\s*b\.?).*$/isu','',$text)??$text);
            if ($isDialog) {
                $text=trim(preg_replace('/(?:^|(?<=[.!?])\s+)(?:bitte\s+)?(?:sage|sag|antworte|frag|frage)\b.*$/isu','',$text)??$text);
            }
            if ($text==='') $text=$isDialog?'Was möchtest du auswählen?':'Was möchtest du wissen?';
            $iahLastOutcome('Hausabfrage', $text, $status);
            // APL remains available when the user disables spoken answers.
            // A single-space speech value follows the existing silent Alexa
            // response convention; never use an empty Alexa response object.
            $response = AskResponse::CreatePlainText($tileResult && !$tileSpeak ? ' ' : $text)
                ->SetRepromptPlainText($tileResult && !$tileSpeak ? ' ' : 'Noch eine Frage oder ein Schaltbefehl?');

            // Common display policy for all clarification/selection dialogs.
            // Speech, cards and APL show only the question/options, without response examples.
            $visualText = $text;
            if ($isDialog) {
                foreach ($readings as &$reading) {
                    $reading['label'] = preg_replace('/^Nummer\s+(\d+)\s*$/ui', '$1', (string)$reading['label']) ?? $reading['label'];
                }
                unset($reading);
                $visualText = $readings !== [] ? '' : trim(preg_replace(
                    '/(?:^|(?<=[.!?])\s+)(?:bitte\s+)?(?:sage|sag|antworte)\b.*$/isu', '', $text
                ) ?? $text);
            }
            $cardText = $isDialog && $readings !== []
                ? implode("\n", array_map(static fn(array $row): string => $row['label'] . '  ' . $row['value'], $readings))
                : $visualText;

            $heatingTitle = match ($answerSource) {
                'heating_anlage' => 'Heizungsanlage',
                'heating_fernwaerme' => 'Fernwärme',
                'heating_warmwasser' => 'Warmwasser',
                'heating_solarheizung' => 'Solarheizung',
                'heating_hausheizung' => 'Hausheizung',
                'heating_dachrinnenheizung' => 'Dachrinnenheizung',
                default => '',
            };
            $homeKind = str_starts_with($answerSource, 'home_connect_') ? substr($answerSource, strlen('home_connect_')) : '';
            $houseStatus = in_array($answerSource, ['house_status', 'shelly_status', 'device_status', 'ups'], true)
                || $tileResult || ($displayTitle !== '' && $displayIcon !== '');
            if ($tileResult && !$tileShowStatus) $displayStatus='unknown';
            $hasFactRows=$readings !== [];
            if ($tileResult && $tileShowStatus && $tileLayout !== 'text'
                && ($tileLayout === 'status' || $hasFactRows
                    || in_array($displayStatus,['ok','warning','error'],true))) {
                $statusLabel = match ($displayStatus) {
                    'ok' => 'In Ordnung',
                    'warning' => 'Achtung',
                    'error' => 'Störung',
                    'info' => 'Information',
                    default => 'Nicht bewertet'
                };
                array_unshift($readings, ['label'=>'Status','value'=>$statusLabel]);
            }
            if ($isDialog && $homeKind === '') $homeKind = 'all';
            $title = match (true) {
                $tileResult => ($displayTitle !== '' ? $displayTitle : 'KI-Ergebnis'),
                $isDialog => $displayTitle !== '' ? $displayTitle : ($readings !== [] ? 'Auswahl' : 'Rückfrage'),
                $answerSource === 'robohub' => $displayTitle !== '' ? $displayTitle : 'Roboterstatus',
                $homeKind !== '' => $displayTitle !== '' ? $displayTitle : 'Haushaltsgeräte',
                $houseStatus => $displayTitle !== '' ? $displayTitle : 'Hausstatus',
                $heatingTitle !== '' => $heatingTitle,
                in_array($answerSource, ['energy_overview', 'ai_energy_overview'], true) => 'PV-Anlage',
                preg_match('/\brohr[\s-]*(?:begleit[\s-]*)?heiz\w*|\bheizband\b/ui', $question) === 1
                    => 'Rohrbegleitheizung',
                $answerSource === 'irrigation' || preg_match(
                    '/\b(?:bewässerung|bewaesserung|bewässern|bewaessern|gießen|giessen|bodenfeuchte|pumpendruck|wasser holen)\b/ui',
                    $question
                ) === 1 => 'Bewässerung',
                preg_match(
                    '/\b(?:p\s*v(?:[\s-]*anlage)?|huawei[\s-]*pv|photovoltaik(?:[\s-]*anlage)?|solaranlage|solarenergie|einspeisung)\b/ui',
                    $question
                ) === 1 => 'PV-Anlage',
                default => '',
            };
            if ($title === '') {
                $title=$displayTitle!==''?$displayTitle:($status==='Fehler'?'Abfrage nicht verfügbar':'Hausabfrage');
                $houseStatus=true;
            }
            if ($houseStatus && $displayIcon==='') {
                $q=mb_strtolower($question,'UTF-8');
                $displayIcon=match(true){
                    str_contains($q,'tür')||str_contains($q,'tuer')=>'door',
                    str_contains($q,'fenster')=>'window',
                    str_contains($q,'licht')||str_contains($q,'lampe')=>'light',
                    str_contains($q,'heiz')||str_contains($q,'temperatur')=>'temperature',
                    str_contains($q,'energie')||str_contains($q,'photovoltaik')=>'energy',
                    str_contains($q,'wetter')=>'weather',default=>'device',
                };
            }

            $solar = $title === 'PV-Anlage';
            $houseGraphics = [
                'light'=>'statusLight','window'=>'statusWindow','door'=>'statusDoor','blind'=>'statusBlind',
                'temperature'=>'statusTemperature','motion'=>'statusMotion','weather'=>'statusWeather',
                'alarm'=>'statusAlarm','water'=>'statusWater','energy'=>'statusEnergy','lock'=>'statusLock',
                'smoke'=>'statusSmoke','shield'=>'statusShield','battery'=>'statusBattery',
                'fan'=>'statusFan','camera'=>'statusCamera','media'=>'statusMedia','network'=>'statusNetwork',
                'robot'=>'statusRobot','fridge'=>'statusFridge','device'=>'statusDevice'
            ];
            [$iconFile, $graphicName] = match (true) {
                $answerSource === 'robohub' => ['Geraete.png', 'statusRobot'],
                $homeKind !== '' => ['Geraete.png', 'homeConnectDevice'],
                $houseStatus => [match($displayIcon) {
                    'energy','battery' => 'Energie.png',
                    'fridge' => 'Geraete.png',
                    'temperature' => 'Heizung.png',
                    'water' => 'Bewaesserung.png',
                    'camera' => 'Kamera.png',
                    'light' => 'Licht.png',
                    'blind' => 'Jalousie.png',
                    'shield','alarm','smoke','window','lock','door' => 'Sicherheit.png',
                    default => 'Geraete.png'
                }, $houseGraphics[$displayIcon] ?? 'statusDevice'],
                $heatingTitle !== '' => ['Heizung.png', 'radiator'],
                $solar => ['Energie.png', 'solarPanel'],
                default => ['Bewaesserung.png', 'waterDrop'],
            };
            if ($tileResult && $tileFixedIcon !== ''
                && preg_match('/^[A-Za-z0-9_-]+\\.(?:png|jpe?g|webp)$/iD',$tileFixedIcon)
                && is_file(IPS_GetKernelDir().'user'.DIRECTORY_SEPARATOR.'icons'.DIRECTORY_SEPARATOR.$tileFixedIcon)) {
                $iconFile=$tileFixedIcon;
            }
            $image = rtrim((string)$baseUrl, '/') . '/hook/iah-alexa-icons?f=' . rawurlencode($iconFile) . '&token=' . rawurlencode((string)$token);
            if (preg_match('~^https://[a-z0-9.-]+(?::\d{1,5})?(?:/[^\s]*)?$~iD', $image)) {
                $response->SetStandardCard($title, $cardText, $image, $image);
            }
            if (!$aplSupported) {
                return $response;
            }

            // A robot status question opens the existing device renderer on the
            // matched RoboHub tab, so the Echo Show presents every live value.
            if ($answerSource === 'robohub' && $displayDeviceId > 0
                && (int)($S['RENDER_GERAETE'] ?? 0) > 0 && function_exists('IPS_RunScriptWaitEx')) {
                try {
                    $pageJson=IPS_RunScriptWaitEx((int)$S['RENDER_GERAETE'],[
                        'payload'=>json_encode([
                            'route'=>'geraete','aplSupported'=>true,'roomsCatalog'=>$ROOMS,'roomMap'=>[],
                            'args1'=>'geraete.tab','args2'=>(string)$displayDeviceId,'action'=>'tab',
                            'device'=>'','room'=>'','object'=>'','alles'=>'','number'=>null,'value'=>null,
                            'CFG'=>$CFG,'ACTIONS_ENABLED'=>$ACTIONS_ENABLED,
                        ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)
                    ]);
                    $page=is_string($pageJson)?json_decode($pageJson,true):null;
                    if(is_array($page)&&is_array($page['apl']??null)
                        &&!empty($page['apl']['doc'])&&!empty($page['apl']['ds'])){
                        $applyApl($response,$page['apl'],'hv-geraete');
                        $domainFlag=(int)($V['DOMAIN_FLAG']??0);
                        if($domainFlag>0&&IPS_VariableExists($domainFlag))SetValueString($domainFlag,'geraete');
                        return $response;
                    }
                    IPS_LogMessage('Alexa','RoboHub status page renderer returned no APL document.');
                } catch (Throwable $ignored) {
                    IPS_LogMessage('Alexa','RoboHub status page renderer failed: '.get_class($ignored));
                }
            }

            // APL Text interprets markup, so escape measured or model-supplied text.
            $escape = static fn(string $value): string => htmlspecialchars($value, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $bodyText = [
                'type' => 'Text',
                'fontSize' => '${readingFont}',
                'lineHeight' => '125%',
                'color' => '#E2EDF1',
            ];
            $body = $bodyText + ['text' => '${summary.text}'];
            if ($tileResult && $tileLayout === 'text') $readings=[];
            if ($readings !== []) {
                $rowLabel = $bodyText + ['text' => '${data.label}', 'grow' => 1, 'shrink' => 1];
                $rowValue = $bodyText + ['text' => '${data.value}', 'fontWeight' => 'bold', 'spacing' => '12dp'];
                $row = [
                    'type' => 'Container',
                    'direction' => 'row',
                    'spacing' => '6dp',
                    'items' => [$rowLabel, $rowValue],
                ];
                $row['alignItems'] = 'center';
                $row['width'] = '100%';
                $row['minHeight'] = '${readingHeight - 4}';
                $row['paddingLeft'] = $row['paddingRight'] = '12dp';
                $row['paddingTop'] = $row['paddingBottom'] = '7dp';
                $row['items'][0]['color'] = '#A6C6D1';
                $row['items'][0]['width'] = '0dp';
                $row['items'][1] += ['width' => '48%', 'textAlign' => 'right', 'shrink' => 1];
                $row = ['type' => 'Frame', 'backgroundColor' => '#132C39', 'borderRadius' => '8dp',
                    'width' => '100%', 'height' => 'auto', 'spacing' => '4dp', 'item' => $row];
                $body = [
                    'type' => 'Container',
                    'width' => '100%',
                    'data' => '${summary.readings}',
                    'items' => [$row],
                ];
                // Dynamische KI-Ergebnisse müssen Erklärung UND Status zeigen.
                // Die bisherigen Hausstatus- und Dialogseiten bleiben unverändert.
                if ($tileResult) {
                    $body = [
                        'type'=>'Container','width'=>'100%','spacing'=>'12dp',
                        'items'=>[$bodyText + ['text'=>'${summary.text}'], $body]
                    ];
                }
            }
            // V2: responsive device status dashboard. Data remains the approved
            // read-only status rows; APL is generated on each response, not in the portal.
            // Selection dialogs and legacy irrigation/PV keep their old layouts.
            $deviceCards = !$isDialog && $readings !== [] && (
                in_array($answerSource, ['shelly_status','device_status','house_status','ups'], true)
                || ($homeKind !== '' && $homeKind !== 'all'));
            $deviceRoom = '';
            $deviceBadge = '';
            $deviceBadgeColor = '#80DCC0';
            $deviceMessageText = $visualText;
            if ($deviceCards) {
                if ($title !== '' && preg_match('/^'.preg_quote($title, '/').'\s+(?:im|in der|in den)\s+([^:]{2,60}):/iu', $visualText, $roomMatch))
                    $deviceRoom = trim($roomMatch[1]);
                foreach ($readings as $reading) {
                    $label = mb_strtolower((string)($reading['label']??''), 'UTF-8');
                    $value = mb_strtolower(trim((string)($reading['value']??'')), 'UTF-8');
                    if (preg_match('/fehl|stör|stoer|verbind|erreich|status|online/u', $label)) {
                        if (preg_match('/offline|nicht erreichbar|störung|stoerung|fehler/u', $value)
                            && !preg_match('/kein|keine|ohne/u', $value)) {
                            $deviceBadge = 'Störung'; $deviceBadgeColor = '#FFA79B'; break;
                        }
                        if (preg_match('/online|erreichbar|keine|kein|ohne fehler|in ordnung/u', $value))
                            $deviceBadge = 'In Ordnung';
                    }
                }
                // The header already communicates reachability and fault state.
                // Keep those rows in the datasource for diagnostics, but avoid
                // wasting valuable display space on duplicate status tiles.
                $deviceCardIndices = array_keys($readings);
                if ($deviceBadge !== '') {
                    $deviceCardIndices = array_values(array_filter($deviceCardIndices,
                        static function(int $i) use($readings): bool {
                            $label = mb_strtolower((string)($readings[$i]['label']??''), 'UTF-8');
                            return preg_match('/erreichbarkeit|verbindung|\\bfehler\\b|\\bstörung\\b|\\bstoerung\\b/u', $label)!==1;
                        }));
                }
                // The full voice response remains unchanged. Visually, avoid
                // reading out metrics again in the explanation card.
                if (in_array($answerSource, ['shelly_status','device_status'], true)) {
                    $short = $visualText;
                    if ($deviceRoom !== '') {
                        $short = preg_replace('/^'.preg_quote($title,'/').'\\s+(?:im|in der|in den)\\s+'
                            .preg_quote($deviceRoom,'/').'\\s*:\\s*/iu', '', $short) ?? $short;
                    }
                    $parts = preg_split('/;\\s*/u', $short) ?: [];
                    $facts = array_values(array_filter(array_map('trim',$parts),
                        static fn(string $part):bool => $part!=='' &&
                            preg_match('/(?:leistungsaufnahme|gesamtverbrauch|\\bverbrauch\\b|\\btemperatur\\b|\\bkilowattstunden\\b|\\bwatt\\b)/iu', $part)!==1));
                    if ($facts !== []) {
                        $deviceMessageText = implode('; ', $facts);
                        $deviceMessageText = mb_strtoupper(mb_substr($deviceMessageText,0,1,'UTF-8'),'UTF-8')
                            .mb_substr($deviceMessageText,1,null,'UTF-8');
                        if (!preg_match('/[.!?]$/u',$deviceMessageText)) $deviceMessageText .= '.';
                    }
                }
                // V3: verified metrics drive the visual hierarchy, never invented data.
                $priority = static function(array $row):int {
                    $label=mb_strtolower((string)($row['label']??''),'UTF-8');
                    if(preg_match('/leistung|temperatur|verbrauch|energie|batterie|feuchte|helligkeit|position|laufzeit/u',$label))return 0;
                    if(preg_match('/fehler|stör|stoer|verbind|erreich|online/u',$label))return 2;
                    return 1;
                };
                $indices=$deviceCardIndices;
                usort($indices,static fn(int $a,int $b):int=>
                    $priority($readings[$a])<=>$priority($readings[$b])?:$a<=>$b);
                $heroIndex=array_shift($indices);
                if($heroIndex===null && $readings!==[])$heroIndex=(int)array_key_first($readings);
                $accent=match($displayIcon){
                    'temperature'=>'#F7C98E','water'=>'#7AD7E8',
                    'battery','energy'=>'#88E0D3','shield','smoke','alarm'=>'#91DBB3',
                    'light'=>'#F7D684','blind'=>'#B8B8F4',default=>'#86DDD5'
                };
                // APL 1.4 expressions remain strings; evaluated on the Echo Show.
                $aplExpr=static fn(string $value):string=>'$'.'{'.$value.'}';
                $metric=static function(int $i,bool $hero,bool $singleSide)use($readings,$aplExpr,$accent):array{
                    $value=trim((string)($readings[$i]['value']??''));
                    $alert=preg_match('/offline|nicht erreichbar|störung|stoerung|fehler/ui',$value)
                        && !preg_match('/kein|keine|ohne/ui',$value);
                    $healthy=!$alert && preg_match('/^(?:online|ja|erreichbar|keine|kein|in ordnung)/ui',$value);
                    $color=$alert?'#FFA79B':($healthy?'#8CE8C7':'#F4F7FB');
                    $background=$alert?'#31252E':($hero?'#15323D':'#1B2A35');
                    $minHeight=$hero||$singleSide
                        ?$aplExpr('viewport.height < 600 ? 168 : 210')
                        :$aplExpr('viewport.height < 600 ? 94 : 116');
                    $title=$aplExpr('summary.readings['.$i.'].label');
                    $content=$aplExpr('summary.readings['.$i.'].value');
                    $items=[
                        ['type'=>'Container','direction'=>'row','alignItems'=>'center','spacing'=>'12dp',
                            'items'=>[
                                ['type'=>'Frame','width'=>'9dp','height'=>'9dp','borderRadius'=>'5dp',
                                    'backgroundColor'=>$alert?'#FF978D':$accent],
                                ['type'=>'Text','text'=>$title,
                                    'fontSize'=>$aplExpr('metricLabelFont'),'fontWeight'=>500,
                                    'color'=>'#ADC0CC','maxLines'=>2,'shrink'=>1]
                            ]],
                        ['type'=>'Text','text'=>$content,'paddingTop'=>$hero?'15dp':'10dp',
                            'fontSize'=>$hero?$aplExpr('heroValueFont'):$aplExpr('metricValueFont'),
                            'fontWeight'=>'bold','color'=>$color,'maxLines'=>2,'shrink'=>1]
                    ];
                    if($hero)$items[]=['type'=>'Text','text'=>'MESSWERT','paddingTop'=>'10dp',
                        'fontSize'=>$aplExpr('viewport.width < 600 ? 13 : 15'),
                        'color'=>'#79B8B8','letterSpacing'=>'1.5dp'];
                    return [
                        'type'=>'Frame','width'=>'100%','minHeight'=>$minHeight,
                        'backgroundColor'=>$background,'borderRadius'=>'21dp',
                        'borderWidth'=>'1dp','borderColor'=>$alert?'#6C3D46':($hero?'#326064':'#324451'),
                        'shadowColor'=>'#00000066','shadowRadius'=>'9dp','shadowVerticalOffset'=>'4dp',
                        'item'=>[
                            'type'=>'Container','width'=>'100%','direction'=>'column',
                            'justifyContent'=>'center','spacing'=>$hero?'20dp':'13dp',
                            'paddingLeft'=>$hero?'26dp':'22dp','paddingRight'=>$hero?'26dp':'22dp',
                            'paddingTop'=>$hero?'24dp':'19dp','paddingBottom'=>$hero?'25dp':'20dp',
                            'items'=>$items
                        ]
                    ];
                };
                $hero=$metric($heroIndex,true,false);
                $sideIndices=array_splice($indices,0,count($indices)>1?2:1);
                $topColumns=[
                    ['type'=>'Container','width'=>$sideIndices!==[]
                        ?$aplExpr('viewport.width < 720 ? "100%" : "58%"'):'100%',
                        'items'=>[$hero]]
                ];
                if($sideIndices!==[]){
                    $sideTiles=[];
                    $singleSide=count($sideIndices)===1;
                    foreach($sideIndices as $i){
                        if($sideTiles!==[])$sideTiles[]=['type'=>'Container','height'=>'14dp'];
                        $sideTiles[]=$metric($i,false,$singleSide);
                    }
                    $topColumns[]=['type'=>'Container',
                        'width'=>$aplExpr('viewport.width < 720 ? "100%" : "39%"'),
                        'direction'=>'column','spacing'=>'14dp','items'=>$sideTiles];
                }
                $metricLayout=[
                    'type'=>'Container','width'=>'100%',
                    'direction'=>$aplExpr('viewport.width < 720 ? "column" : "row"'),
                    'justifyContent'=>'spaceBetween','spacing'=>'18dp',
                    'items'=>$topColumns
                ];
                $extraMetrics=[];
                foreach(array_chunk($indices,2) as $pair){
                    $cells=[];
                    foreach($pair as $i)$cells[]=['type'=>'Container',
                        'width'=>$aplExpr('viewport.width < 720 ? "100%" : "48.5%"'),
                        'items'=>[$metric($i,false,false)]];
                    $extraMetrics[]=['type'=>'Container','width'=>'100%',
                        'direction'=>$aplExpr('viewport.width < 720 ? "column" : "row"'),
                        'justifyContent'=>'spaceBetween','spacing'=>'16dp','items'=>$cells];
                }
                $report=[
                    'type'=>'Frame','width'=>'100%','minHeight'=>$aplExpr('viewport.height < 600 ? 106 : 132'),
                    'backgroundColor'=>'#111F2A','borderRadius'=>'20dp',
                    'borderWidth'=>'1dp','borderColor'=>'#2B424D',
                    'item'=>[
                        'type'=>'Container','spacing'=>'15dp','justifyContent'=>'center',
                        'paddingLeft'=>'25dp','paddingRight'=>'25dp',
                        'paddingTop'=>'22dp','paddingBottom'=>'24dp',
                        'items'=>[
                            ['type'=>'Container','direction'=>'row','alignItems'=>'center','spacing'=>'12dp',
                                'items'=>[
                                    ['type'=>'Frame','width'=>'26dp','height'=>'4dp','borderRadius'=>'2dp',
                                        'backgroundColor'=>$accent],
                                    ['type'=>'Text','text'=>'STATUSBERICHT','paddingLeft'=>'12dp',
                                        'fontSize'=>$aplExpr('metricLabelFont'),'fontWeight'=>'bold',
                                        'color'=>'#9FB6C2']
                                ]],
                            ['type'=>'Text','text'=>$aplExpr('summary.message'),'paddingTop'=>'14dp',
                                'fontSize'=>$aplExpr('messageFont'),'lineHeight'=>'140%',
                                'color'=>'#E1EDF2','maxLines'=>5]
                        ]
                    ]
                ];
                // APL 1.4 does not reliably honour spacing on a parent Container.
                // Explicit spacer items guarantee separation on older Echo Show devices.
                $dashboardItems=[$metricLayout];
                foreach($extraMetrics as $row){
                    $dashboardItems[]=['type'=>'Container','height'=>'16dp'];
                    $dashboardItems[]=$row;
                }
                // Explicit extra breathing room between the metric cards and the report.
                // APL 1.4 ignores parent Container spacing, so use a spacer item.
                $dashboardItems[]=['type'=>'Container','height'=>'32dp'];
                $dashboardItems[]=$report;
                $body=['type'=>'Container','width'=>'100%','items'=>$dashboardItems];
            }
            $heading = [
                'type' => 'Text',
                'text' => '${summary.title}',
                'fontSize' => '${headingFont}',
                'fontWeight' => 'bold',
                'color' => '#F2FBFD',
            ];
            $responsive = ['bind' => [
                ['name' => 'readingHeight', 'value' => '${Math.min(76, Math.max(34, (viewport.height - 86) / Math.max(4, summary.rowCount)))}'],
                ['name' => 'readingFont', 'value' => '${Math.max(17, Math.floor(Math.min(34, readingHeight * 0.54, viewport.width * 0.043)))}'],
                ['name' => 'headingFont', 'value' => '${Math.max(25, Math.min(42, viewport.height * 0.083, viewport.width * 0.065))}'],
            ]];
            if ($deviceCards) {
                $responsive['bind'][] = ['name'=>'metricLabelFont',
                    'value'=>'$'.'{viewport.width < 600 ? 18 : (viewport.width < 900 ? 21 : 24)}'];
                $responsive['bind'][] = ['name'=>'metricValueFont',
                    'value'=>'$'.'{viewport.width < 600 ? 25 : (viewport.width < 900 ? 30 : 36)}'];
                $responsive['bind'][] = ['name'=>'heroValueFont',
                    'value'=>'$'.'{viewport.width < 600 ? 37 : (viewport.width < 900 ? 45 : 55)}'];
                $responsive['bind'][] = ['name'=>'messageFont',
                    'value'=>'$'.'{viewport.width < 600 ? 18 : (viewport.width < 900 ? 21 : 25)}'];
            }
            $heading['spacing'] = '10dp';
            $headingIcon = ['type' => 'VectorGraphic', 'source' => $graphicName, 'width' => '${headingFont + 9}',
                'height' => '${headingFont + 9}', 'scale' => 'best-fit'];
            if ($tileResult && $tileFixedIcon !== ''
                && preg_match('/^[A-Za-z0-9_-]+\\.(?:png|jpe?g|webp)$/iD', $tileFixedIcon)) {
                $localIcon=IPS_GetKernelDir().'user'.DIRECTORY_SEPARATOR.'icons'.DIRECTORY_SEPARATOR.$tileFixedIcon;
                $fixedUrl=rtrim((string)$baseUrl, '/').'/hook/iah-alexa-icons?f='
                    .rawurlencode($tileFixedIcon).'&token='.rawurlencode((string)$token);
                if (is_file($localIcon) && str_starts_with($fixedUrl, 'https://')) {
                    $headingIcon=['type'=>'Image','source'=>$fixedUrl,'width'=>'${headingFont + 9}',
                        'height'=>'${headingFont + 9}','scale'=>'best-fit'];
                }
            }
            $heading = ['type' => 'Container', 'direction' => 'row', 'alignItems' => 'center', 'items' => [
                $headingIcon,
                $heading,
            ]];
            $iconPaths = $solar ? [
                ['type' => 'path', 'fill' => '#FFE083', 'pathData' => 'M21,6 A4,4 0 1,1 21,14 A4,4 0 1,1 21,6 Z'],
                ['type' => 'path', 'fill' => '#FFE083', 'pathData' => 'M10,16 H26 L30,27 H6 Z'],
                ['type' => 'path', 'fill' => '#1A4352', 'pathData' => 'M15,16 H16 L15,27 H14 Z M21,16 H22 L24,27 H23 Z M8,21 H28 V22 H8 Z'],
            ] : [
                ['type' => 'path', 'fill' => '#5BE3D2', 'pathData' => 'M18,7 C15,12 10,16 10,21 A8,8 0 1,0 26,21 C26,16 21,12 18,7 Z'],
            ];
            if ($heatingTitle !== '') {
                $iconPaths = [
                    ['type' => 'path', 'fill' => '#FFC196', 'pathData' =>
                        'M8,12 H28 V23 H25 V26 H22 V23 H14 V26 H11 V23 H8 Z'],
                    ['type' => 'path', 'fill' => '#1A4352', 'pathData' =>
                        'M12,14 H14 V21 H12 Z M17,14 H19 V21 H17 Z M22,14 H24 V21 H22 Z'],
                ];
            }
            if ($homeKind !== '') {
                $path = match ($homeKind) {
                    'laundry', 'dishwasher' => 'M8,5 H28 V31 H8 Z',
                    'coffee' => 'M8,12 H24 V23 C24,30 8,30 8,23 Z M24,14 H29 V21 H24 V18 H27 V16 H24 Z M8,30 H28 V32 H8 Z M12,5 H14 V10 H12 Z M18,3 H20 V10 H18 Z',
                    'hob' => 'M5,6 H31 V31 H5 Z',
                    'oven' => 'M6,5 H30 V31 H6 Z',
                    'microwave' => 'M4,8 H32 V29 H4 Z',
                    'fridge', 'freezer' => 'M8,3 H28 V33 H8 Z',
                    default => 'M7,7 H29 V31 H7 Z M11,3 H25 V10 H11 Z M11,15 H25 V18 H11 Z M11,22 H25 V25 H11 Z',
                };
                $iconPaths = [['type'=>'path','fill'=>'#75E4D0','pathData'=>$path]];
                $detail = match ($homeKind) {
                    'laundry' => 'M11,8 H14 V10 H11 Z M22,8 H25 V10 H22 Z M18,14 A7,7 0 1,1 18,28 A7,7 0 1,1 18,14 Z',
                    'dishwasher' => 'M10,11 H26 V13 H10 Z M11,18 H13 V27 H11 Z M17,16 H19 V27 H17 Z M23,18 H25 V27 H23 Z',
                    'hob' => 'M12,10 A4,4 0 1,1 12,18 A4,4 0 1,1 12,10 Z M24,9 A3,3 0 1,1 24,15 A3,3 0 1,1 24,9 Z M22,20 A4,4 0 1,1 22,28 A4,4 0 1,1 22,20 Z',
                    'oven' => 'M10,8 H13 V11 H10 Z M22,8 H25 V11 H22 Z M9,15 H27 V27 H9 Z',
                    'microwave' => 'M7,11 H24 V26 H7 Z M27,12 H29 V15 H27 Z M27,19 H29 V22 H27 Z',
                    'fridge' => 'M10,14 H26 V16 H10 Z M11,7 H13 V11 H11 Z M11,20 H13 V25 H11 Z',
                    'freezer' => 'M17,9 H19 V25 H17 Z M11,16 H25 V18 H11 Z M12,11 L24,23 L23,24 L11,12 Z M23,11 L12,24 L11,23 L22,10 Z',
                    default => '',
                };
                if ($detail !== '') $iconPaths[] = ['type'=>'path','fill'=>'#0B1D28','pathData'=>$detail];
                if ($homeKind === 'microwave') $iconPaths[] = ['type'=>'path','fill'=>'#75E4D0',
                    'pathData'=>'M9,15 L12,13 L16,16 L20,13 L22,15 L18,19 L13,16 L9,18 Z M9,21 L12,19 L16,22 L20,19 L22,21 L18,25 L13,22 L9,24 Z'];
                $heading['items'][1]['grow'] = 1;
                $heading['items'][1]['shrink'] = 1;
                $heading['items'][1]['maxLines'] = 2;
                $heading['items'][0]['width'] = '${headingFont + 25}';
                $heading['items'][0]['height'] = '${headingFont + 25}';
            }
            if ($houseStatus) {
                $iconFill = $tileResult ? match ($displayStatus) {
                    'ok' => '#75E4D0',
                    'warning' => '#FFD166',
                    'error' => '#FF7B7B',
                    'info' => '#76B8FF',
                    default => '#B5C2CC'
                } : '#75E4D0';
                $iconShape = match ($displayIcon) {
                    'light' => 'M18,5 A8,8 0 0,0 13,20 V24 H23 V20 A8,8 0 0,0 18,5 Z M13,27 H23 V29 H13 Z M15,32 H21 V34 H15 Z',
                    'window' => 'M7,6 H29 V30 H7 Z M17,7 H19 V29 H17 Z M8,17 H28 V19 H8 Z',
                    'door' => 'M9,4 H27 V32 H9 Z M23,18 A1.5,1.5 0 1,0 23,21 A1.5,1.5 0 1,0 23,18 Z',
                    'blind' => 'M7,6 H29 V10 H7 Z M8,13 H28 V16 H8 Z M9,19 H27 V22 H9 Z M10,25 H26 V28 H10 Z M17,29 H19 V33 H17 Z',
                    'temperature' => 'M15,5 A3,3 0 0,1 21,5 V20 A8,8 0 1,1 15,20 Z M17,9 H19 V24 H17 Z',
                    'motion' => 'M18,15 A3,3 0 1,0 18,21 A3,3 0 1,0 18,15 Z M11,10 A11,11 0 0,0 11,26 L13,24 A8,8 0 0,1 13,12 Z M25,10 L23,12 A8,8 0 0,1 23,24 L25,26 A11,11 0 0,0 25,10 Z',
                    'weather' => 'M9,21 A6,6 0 0,1 11,9 A8,8 0 0,1 26,12 A5,5 0 1,1 27,22 Z M12,25 L10,30 H12 L14,25 Z M21,25 L19,30 H21 L23,25 Z',
                    'alarm' => 'M18,5 L32,30 H4 Z M17,14 H19 V22 H17 Z M17,25 H19 V27 H17 Z',
                    'shield' => 'M18,3 L31,8 V18 C31,27 24,32 18,35 C12,32 5,27 5,18 V8 Z M12,18 L16,22 L25,12 L27,14 L16,26 L10,20 Z',
                    'smoke' => 'M7,18 H29 V27 L25,31 H11 L7,27 Z M11,22 H25 V25 H11 Z M12,15 C5,11 18,10 12,4 L15,3 C23,11 9,11 15,15 Z M23,15 C18,11 30,10 24,4 L27,3 C35,11 21,11 26,15 Z',
                    'battery' => 'M6,10 H28 V14 H32 V24 H28 V28 H6 Z M9,13 V25 H25 V13 Z M11,15 H15 V23 H11 Z M17,15 H21 V23 H17 Z',
                    'water' => 'M18,5 C14,12 8,17 8,23 A10,10 0 1,0 28,23 C28,17 22,12 18,5 Z',
                    'energy' => 'M20,4 L8,21 H16 L14,33 L28,15 H20 Z',
                    'fridge' => 'M9,3 H27 V33 H9 Z M10,15 H26 V17 H10 Z M12,8 H14 V13 H12 Z M12,20 H14 V26 H12 Z',
                    'lock' => 'M10,16 H26 V31 H10 Z M13,16 V12 A5,5 0 0,1 23,12 V16 H21 V12 A3,3 0 0,0 15,12 V16 Z M17,21 H19 V27 H17 Z',
                    'fan' => 'M18,16 A3,3 0 1,0 18,22 A3,3 0 1,0 18,16 Z M18,15 C11,3 7,12 15,17 Z M21,19 C34,15 28,8 20,16 Z M17,22 C17,36 27,31 20,21 Z',
                    'camera' => 'M6,12 H12 L15,8 H23 L26,12 H30 V29 H6 Z M18,15 A5,5 0 1,0 18,25 A5,5 0 1,0 18,15 Z',
                    'media' => 'M9,6 H27 V31 H9 Z M14,11 H22 V13 H14 Z M18,20 A5,5 0 1,0 18,30 A5,5 0 1,0 18,20 Z',
                    'network' => 'M16,7 H20 V11 H16 Z M7,25 H11 V29 H7 Z M25,25 H29 V29 H25 Z M17,12 H19 V20 H17 Z M9,21 H27 V23 H9 Z M9,21 H11 V25 H9 Z M25,21 H27 V25 H25 Z',
                    'robot' => 'M8,10 H28 V26 H8 Z M12,6 H14 V10 H12 Z M22,6 H24 V10 H22 Z M12,15 A2,2 0 1,0 12,19 A2,2 0 1,0 12,15 Z M22,15 A2,2 0 1,0 22,19 A2,2 0 1,0 22,15 Z M13,22 H23 V24 H13 Z M5,15 H8 V21 H5 Z M28,15 H31 V21 H28 Z',
                    default => 'M7,7 H29 V29 H7 Z M11,11 H25 V13 H11 Z M11,17 H25 V19 H11 Z M11,23 H21 V25 H11 Z',
                };
                $iconPaths = [['type'=>'path','fill'=>$iconFill,'pathData'=>$iconShape]];
                $heading['items'][1]['grow'] = 1;
                $heading['items'][1]['shrink'] = 1;
                $heading['items'][1]['maxLines'] = 2;
                $heading['items'][0]['width'] = '${headingFont + 25}';
                $heading['items'][0]['height'] = '${headingFont + 25}';
            }
            if ($deviceCards) {
                // Icon, device/room and an evidence-based health pill.
                $deviceHeadingIcon=$heading['items'][0];
                $deviceHeadingIcon['width']='55dp';
                $deviceHeadingIcon['height']='55dp';
                $heading['items'][0]=['type'=>'Frame','width'=>'72dp','height'=>'72dp',
                    'borderRadius'=>'20dp','backgroundColor'=>'#1B3541',
                    'borderWidth'=>'1dp','borderColor'=>'#345765',
                    'item'=>$deviceHeadingIcon];
                $heading['items'][0]['width']='72dp';
                $heading['items'][0]['height']='72dp';
                $nameColumn=['type'=>'Container','direction'=>'column','grow'=>1,
                    'spacing'=>'7dp','items'=>[
                        ['type'=>'Text','text'=>'$'.'{summary.title}',
                            'fontSize'=>'$'.'{headingFont}','fontWeight'=>'bold',
                            'color'=>'#F5FBFF','maxLines'=>2],
                    ]];
                if ($deviceRoom !== '') $nameColumn['items'][]=[
                    'type'=>'Text','text'=>'$'.'{summary.subtitle}',
                    'fontSize'=>'$'.'{metricLabelFont}','color'=>'#9FBBCB','maxLines'=>1,
                    'paddingTop'=>'6dp'
                ];
                $nameColumn['paddingLeft']='18dp';
                $heading['items'][1]=$nameColumn;
                if ($deviceBadge !== '') $heading['items'][]=[
                    'type'=>'Frame','borderRadius'=>'20dp',
                    'backgroundColor'=>'#203D48',
                    'item'=>['type'=>'Text','text'=>'$'.'{summary.healthBadge}',
                        'fontSize'=>'$'.'{metricLabelFont}','fontWeight'=>'bold',
                        'color'=>$deviceBadgeColor,
                        'paddingLeft'=>'14dp','paddingRight'=>'14dp',
                        'paddingTop'=>'9dp','paddingBottom'=>'9dp']
                ];
                $heading['spacing']='18dp';
                $heading['width']='100%';
            }
            $graphics = ['graphics' => [$graphicName => [
                'type' => 'AVG', 'version' => '1.1', 'width' => 36, 'height' => 36,
                'items' => [
                    ['type' => 'path', 'fill' => '#1A4352', 'pathData' => 'M18,1 A17,17 0 1,1 18,35 A17,17 0 1,1 18,1 Z'],
                    ...$iconPaths,
                ],
            ]]];
            $applyApl($response, [
                'doc' => [
                    'type' => 'APL',
                    'version' => '1.4',
                    'background' => $deviceCards
                        ? ['type'=>'linear','angle'=>90,'colorRange'=>['#08131D','#122A34']]
                        : '#0B1D28',
                    'mainTemplate' => [
                        'parameters' => ['summary'],
                        'items' => [[
                            'type' => 'Container',
                            'width' => '100vw',
                            'height' => '100vh',
                            'paddingLeft' => $deviceCards ? '${viewport.width < 600 ? 20 : 40}' : '${viewport.width < 600 ? 16 : 28}',
                            'paddingRight' => $deviceCards ? '${viewport.width < 600 ? 20 : 40}' : '${viewport.width < 600 ? 16 : 28}',
                            'paddingTop' => $deviceCards ? '28dp' : '16dp',
                            'paddingBottom' => $deviceCards ? '24dp' : '12dp',
                            'items' => [
                                $heading,
                                [
                                    'type' => 'ScrollView',
                                    'id' => $deviceCards ? 'iah-device-status-scroll' : 'iah-house-status-scroll',
                                    'width' => '100%',
                                    'paddingTop' => $deviceCards ? '22dp' : '0dp',
                                    'height' => '0dp',
                                    'grow' => 1,
                                    'spacing' => $deviceCards ? '25dp' : '8dp',
                                    'paddingBottom' => $deviceCards ? '20dp' : '0dp',
                                    'items' => [$body],
                                ],
                            ],
                        ] + $responsive],
                    ],
                ] + $graphics,
                'ds' => [
                    'summary' => [
                        'title' => $title,
                        'subtitle' => $deviceRoom,
                        'healthBadge' => $deviceBadge,
                        'message' => str_replace(["\r\n", "\r", "\n"], '<br>', $escape($deviceMessageText)),
                        'text' => str_replace(["\r\n", "\r", "\n"], '<br>', $escape($visualText)),
                        'rowCount' => count($readings),
                        'readings' => array_map(static fn(array $row): array => [
                            'label' => $escape($row['label']),
                            'value' => $escape($row['value']),
                        ], $readings),
                    ],
                ],
            ], 'iah-house-summary');
            return $response;
        };
        // IAH_HOUSE_SUMMARY_END
        // Eigener Freitext-Intent hat Vorrang. GetHaus und sämtliche APL-Aktionen bleiben erhalten.
        // --- Lokaler KI-Sprachrouter: Navigation vor OpenAI klassifizieren ---
        // Die Helper-Skript-ID wird wie die bestehenden Voice-Bridges dynamisch
        // aus der lokalen IP-Symcon-Instanz geladen (keine duplizierte NAV_MAP).
        $iahVoiceRouterHelperParent = iah_get_child_object($instanceId, 'iahHelper', 'Alexa new devices helper');
        $iahVoiceRouterScript = iah_get_child_object($iahVoiceRouterHelperParent, 'voiceIntentRouterScript', 'VoiceIntentRouter');
        $iahVoiceRouter = static function (array $event) use ($instanceId, $iahVoiceRouterScript, $log): array {
            if ($iahVoiceRouterScript <= 0 || !function_exists('IPS_RunScriptWaitEx')) return [];
            try {
                $event['instanceId'] = $instanceId;
                $raw = IPS_RunScriptWaitEx($iahVoiceRouterScript, [
                    'voiceIntentRouterJson' => json_encode($event, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)
                ]);
                $result = json_decode((string)$raw, true);
                return is_array($result) ? $result : [];
            } catch (Throwable $err) {
                $log('warn', 'VoiceRouter.unavailable', ['errorType'=>get_class($err)]);
                return [];
            }
        };
        $iahVoiceDeviceId = method_exists($request, 'GetDeviceId') ? (string)$request->GetDeviceId() : '';
        $iahHouseSession = (array)(((array)$rawData)['session'] ?? []);
        $iahHouseSessionId = is_string($iahHouseSession['sessionId'] ?? null)
            ? $iahHouseSession['sessionId'] : '';
        if ($iahHouseSessionId === '' && is_callable([$request, 'GetSessionId'])) {
            try { $iahHouseSessionId = (string)$request->GetSessionId(); }
            catch (Throwable $ignored) {}
        }
        if ($iahHouseSessionId !== '' && ($IS_LAUNCH || $IS_BACK || !empty($iahHouseSession['new']))
            && function_exists('IAH_ResetAlexaHouseQuestion')) {
            try { IAH_ResetAlexaHouseQuestion($instanceId, $iahHouseSessionId, $iahVoiceDeviceId); }
            catch (Throwable $ignored) {}
        }
        // IAH_TILE_VOICE_BRIDGE_BEGIN
        // Nur die aktuell geoeffnete HTML-Seite auf DEMSELBEN Echo
        // bleibt bei Sprachbefehlen erhalten. Andere Geraete behalten APL.
        $iahHtmlDeviceKey = $iahVoiceDeviceId !== '' && $token !== ''
            ? substr(hash_hmac('sha256', $iahVoiceDeviceId, $token), 0, 32) : '';
        $iahHtmlPreserve = false;
        if ($iahHtmlDeviceKey !== '' && $instanceId > 0
            && (bool)($propsEarly['TilePreserveHtmlOnVoice'] ?? true)) {
            $iahDiag = (int)@IPS_GetObjectIDByIdent('iahDiag', $instanceId);
            $iahHtmlDiag = $iahDiag > 0
                ? (int)@IPS_GetObjectIDByIdent('iahExternalHtmlDiag', $iahDiag) : 0;
            $iahHtmlState = $iahHtmlDiag > 0
                ? (int)@IPS_GetObjectIDByIdent('iahTileHtmlSessions', $iahHtmlDiag) : 0;
            if ($iahHtmlState > 0 && IPS_VariableExists($iahHtmlState)) {
                $iahStates = json_decode((string)GetValueString($iahHtmlState), true);
                $iahHtmlPreserve = is_array($iahStates)
                    && (int)($iahStates[$iahHtmlDeviceKey] ?? 0) >= time();
            }
        }
        // IAH_TILE_VOICE_BRIDGE_END
        $iahVoiceRequestType = (string)(((array)(((array)$rawData)['request'] ?? []))['type'] ?? $request->type ?? '');
        $iahVoiceIsAplEvent = $iahVoiceRequestType === 'Alexa.Presentation.APL.UserEvent';
        $rawContext = (array)(((array)$rawData)['context'] ?? []);
        $rawSystem = (array)($rawContext['System'] ?? []);
        $rawDevice = (array)($rawSystem['device'] ?? []);
        $iahHtmlInterfaces = $rawDevice['supportedInterfaces']
            ?? $request->context->System->device->supportedInterfaces ?? null;
        $iahVoiceHasScreen = array_key_exists('Alexa.Presentation.APL', (array)$iahHtmlInterfaces);
        $iahHtmlSupport=$iahHtmlInterfaces === null ? null :
            (is_object($iahHtmlInterfaces)
                ? isset($iahHtmlInterfaces->{'Alexa.Presentation.HTML'})
                : (is_array($iahHtmlInterfaces)
                    ? array_key_exists('Alexa.Presentation.HTML',$iahHtmlInterfaces) : null));
        $iahVoiceViewport = $request->context->Viewport ?? null;
        $iahVoiceViewportMode = (string)($iahVoiceViewport->mode ?? '');
        $iahVoiceViewportShape = (string)($iahVoiceViewport->shape ?? '');
        $iahVoiceAplSource = (string)($request->source->type ?? '');
        // IAH_ALEXA_QUESTION_CAPTURE_BEGIN
        // Alexa liefert bei einem AMAZON.SearchQuery-Slot nur den variablen
        // Text, NICHT das feste Fragewort aus der Sample Utterance.
        // Each intent owns one exact carrier, including multiword prefixes.
        // Keep this list in sync with docs/Alexa_Hausfragen_Intent_Paket.json.
        $iahQuestionPrefixes = [
            'hauswelcheintent'=>'welche',
            'hauswelcherintent'=>'welcher',
            'hauswelchesintent'=>'welches',
            'hauswelchenintent'=>'welchen',
            'hauswelchemintent'=>'welchem',
            'hauswieintent'=>'wie',
            'hauswointent'=>'wo',
            'hauswannintent'=>'wann',
            'hausseitwannintent'=>'seit wann',
            'hauswerintent'=>'wer',
            'hauswarumintent'=>'warum',
            'hauswiesointent'=>'wieso',
            'hauswasintent'=>'was',
            'hausistintent'=>'ist',
            'haussindintent'=>'sind',
            'hauskennstintent'=>'kennst',
            'haushastintent'=>'hast',
            'haushatintent'=>'hat',
            'haushabenintent'=>'haben',
            'hausgibtintent'=>'gibt',
            'hausinwelchemintent'=>'in welchem',
            'hausinwelchenintent'=>'in welchen',
            'hausinwelcherintent'=>'in welcher',
            'hausundintent'=>'und',
        ];
        $iahQuestionPrefix = $iahQuestionPrefixes[strtolower((string)$intentName)] ?? '';
        if (strcasecmp((string)$intentName, 'GetHaus') === 0 && isset($iahRequestSlots)) {
            // A current slot or a transcript carried by the current envelope
            // is stronger evidence than free text exposed by the SDK wrapper.
            $rawUserText = iah_extract_raw_user_text((object)$iahCurrentRequest);
            if ($rawUserText === '') {
                foreach (['frage','question','raw','text','utterance'] as $iahTextSlot) {
                    $rawUserText = trim((string)($iahRequestSlots[$iahTextSlot] ?? ''));
                    if ($rawUserText !== '') break;
                }
            }
        }
        $iahOwnCommandIntent = strcasecmp((string)$intentName, 'HausBefehlIntent') === 0;
        $iahDedicatedSearchIntent = $iahOwnCommandIntent
            || strcasecmp((string)$intentName, 'HomeAgentFrageIntent') === 0
            || $iahQuestionPrefix !== '';
        $iahQuestionSlot = $iahDedicatedSearchIntent
            ? trim((string)($getSlotCH($request, 'Frage') ?? '')) : '';
        $iahVoiceSpoken = $iahDedicatedSearchIntent
            ? $iahQuestionSlot
            : trim((string)($rawUserText !== '' ? $rawUserText : $rawSlotsToText($rawSlotValues)));
        if ($iahQuestionPrefix !== '' && $iahQuestionSlot !== ''
            && preg_match('/^' . preg_quote($iahQuestionPrefix, '/') . '\\b/ui', $iahQuestionSlot) !== 1) {
            $iahVoiceSpoken = $iahQuestionPrefix . ' ' . $iahQuestionSlot;
        }
        $iahVoiceSpoken = trim(preg_replace('/\s+/u',' ',$iahVoiceSpoken) ?? '');
        if ($iahDedicatedSearchIntent) {
            // For question intents use only the actual SearchQuery slot.
            // Do not let old GetHaus slots or SDK text shadow that question.
            $rawUserText = $iahVoiceSpoken;
            $log('info', 'KIVoice.slot_capture', [
                'intent'=>$intentName,
                'slotPresent'=>$iahQuestionSlot !== '',
                'prefix'=>$iahQuestionPrefix,
                'chars'=>mb_strlen($iahVoiceSpoken, 'UTF-8')
            ]);
        }
        // IAH_ALEXA_QUESTION_CAPTURE_END
        // IAH_COOKING_BEGIN
        // IAH_COOKING_DIALOG_V8
        $hasCookingTile = false;
        foreach ((array)($launchCatalog['tiles'] ?? []) as $cookingTileIndex => $cookingTile) {
            if (($cookingTile['id'] ?? '') === 'kochen') {
                $launchCatalog['tiles'][$cookingTileIndex]['color'] = '#24466F';
                $hasCookingTile = true;
            }
        }
        if (!$hasCookingTile) {
            $launchCatalog['tiles'][] = ['id'=>'kochen', 'title'=>'Kochen', 'subtitle'=>'Braten und Backen',
                'icon'=>'Kochen.png', 'color'=>'#24466F', 'actionType'=>'route', 'target'=>'kochen'];
        }
        $CFG['launchCatalog'] = $launchCatalog;
        $cookingArgs = (array)($APL['args'] ?? []);
        $cookingEvent = '';
        $cookingValue = '';
        $cookingBackKeys = ['zurück','zurueck','zuruck','back'];
        if ($iahVoiceIsAplEvent && ($cookingArgs[0] ?? '') === 'iahCooking'
            && in_array($cookingArgs[1] ?? '', ['page','recipe','searchPage','back'], true)) {
            $cookingEvent = $cookingArgs[1];
            $cookingValue = is_scalar($cookingArgs[2] ?? null) ? (string)$cookingArgs[2] : '';
        } elseif ($iahVoiceIsAplEvent && ($cookingArgs[0] ?? '') === 'GetHaus'
            && (($cookingArgs[1] ?? '') === 'kochen'
                || (($cookingArgs[1] ?? '') === 'home' && ($cookingArgs[2] ?? '') === 'kochen'))) {
            $cookingEvent = 'open';
        } elseif ((!$iahVoiceIsAplEvent && ($IS_BACK || in_array(mb_strtolower(trim($iahVoiceSpoken)), $cookingBackKeys, true)))
            || ($iahVoiceIsAplEvent && ($cookingArgs[0] ?? '') === 'GetHaus'
                && in_array(($cookingArgs[1] ?? '') === 'home' ? ($cookingArgs[2] ?? '') : ($cookingArgs[1] ?? ''),
                    $cookingBackKeys, true))) {
            $cookingEvent = 'back';
        } elseif (!$iahVoiceIsAplEvent && $iahVoiceRequestType === 'IntentRequest' && $iahVoiceSpoken === ''
            && !$iahOwnCommandIntent && empty($APL['args'])
            && ($iahDedicatedSearchIntent || strcasecmp((string)$intentName, 'GetHaus') === 0)
            && ($iahDedicatedSearchIntent || trim((string)$rawSlotsToText($rawSlots)) === '')) {
            $cookingEvent = 'emptyQuestion';
        }
        $cookingLeave = $IS_LAUNCH || (!$iahVoiceIsAplEvent && ($wantsExit
            || in_array(mb_strtolower(trim($iahVoiceSpoken)), ['haus','hauptmenü','hauptmenue','hausstartseite'], true)))
            || ($iahVoiceIsAplEvent && ($cookingArgs[0] ?? '') === 'GetHaus'
                && ($cookingArgs[1] ?? '') === 'home' && ($cookingArgs[2] ?? '') === '');
        if (function_exists('IAH_GetCookingResponse')
            && ($cookingLeave || $cookingEvent !== '' || (!$iahVoiceIsAplEvent && $cookingArgs === [] && $iahVoiceSpoken !== ''))) {
            try {
                $cookingDeviceId = $iahVoiceDeviceId !== '' ? $iahVoiceDeviceId
                    : (string)(((array)$rawData)['context']['System']['device']['deviceId'] ?? '');
                $cooking = json_decode(IAH_GetCookingResponse(
                    $instanceId, $iahVoiceSpoken, $cookingLeave ? 'leave' : $cookingEvent, $cookingValue, $iahVoiceHasScreen,
                    $iahHouseSessionId !== '' || $cookingDeviceId !== '' ? $iahHouseSessionId . '|' . $cookingDeviceId : ''
                ), true);
                if (is_array($cooking) && isset($cooking['speech'])) {
                    $speech = (string)$cooking['speech'];
                    $response = $speech === '' ? AskResponse::Create() : AskResponse::CreatePlainText($speech);
                    if (!empty($cooking['reprompt'])) {
                        $response->SetRepromptPlainText((string)$cooking['reprompt']);
                    }
                    // Patami serializes the SDK response before forwarding it to Alexa.
                    $applyApl($response, (array)($cooking['apl'] ?? []), 'iah-cooking');
                    $iahLastOutcome('Kochen', $speech, 'Verarbeitet');
                    return $response;
                }
            } catch (Throwable $error) {
                $log('warn', 'Cooking.response.failed', ['type'=>get_class($error)]);
            }
        }
        // IAH_COOKING_END

        // IAH_VOICE_RULES_V37_BEGIN
        // For older GetHaus models the resolved slot display text may be
        // empty while the action ID still contains the spoken command.
        // Include this already parsed ID only as a matching candidate;
        // no script/variable IDs are ever taken from an Alexa slot.
        if (!$iahVoiceIsAplEvent && !$iahDedicatedSearchIntent && $iahVoiceSpoken==='' && !empty($rawSlots)
            && is_array($rawSlots) && isset($rawSlotsToText)
            && is_callable($rawSlotsToText)) {
            $iahVoiceSpoken=trim((string)$rawSlotsToText($rawSlots));
        }
        if($iahVoiceIsAplEvent || !empty($APL['args'])) {
            $iahVoiceSpoken='';
        }
        if (!$IS_LAUNCH && in_array($iahVoiceRequestType, ['IntentRequest', 'Alexa.Presentation.APL.UserEvent'], true)) {
            $iahLastInteraction = [
                'requestType' => $iahVoiceRequestType,
                'deviceId' => $iahVoiceDeviceId,
                'spoken' => $iahVoiceSpoken,
                'intent' => (string)$intentName,
                'frageslot' => $iahQuestionSlot ?? '',
                'slotPresent' => $iahDedicatedSearchIntent ? ($iahQuestionSlot !== '') : !empty($iahRequestSlots),
                'route' => $iahVoiceIsAplEvent ? 'Bildschirm' : 'Sprachbefehl',
                'status' => 'Empfangen',
                'slots' => []
            ];
            foreach ($iahDedicatedSearchIntent ? [] : ['action'=>'a','device'=>'d','room'=>'r','szene'=>'s',
                'object'=>'o','number'=>'n','prozent'=>'p','alles'=>'al'] as $field=>$slot) {
                $value = (string)($rawSlotValues[$slot] ?? '');
                $iahLastInteraction['slots'][$field] = $value !== '' && $value !== '?'
                    ? $value : (($rawSlots[$slot] ?? '') === '?' ? '' : ($rawSlots[$slot] ?? ''));
            }
        }
        // These built-in intents do not carry house-command text.
        $iahBuiltIn = strtolower((string)$intentName);
        if (!$iahVoiceIsAplEvent && empty($APL['args'])) {
            if (in_array($iahBuiltIn, ['amazon.stopintent', 'amazon.cancelintent'], true)) {
                if (isset($resetState, $V)) $resetState($V);
                $iahSkillId = (int)($V['SKILL_ACTIVE'] ?? 0);
                if ($iahSkillId > 0) SetValueBoolean($iahSkillId, false);
                $iahLastOutcome('Skill beenden', 'Bis bald.', 'Verarbeitet');
                return TellResponse::CreatePlainText('Bis bald.');
            }
            if (in_array($iahBuiltIn, ['amazon.helpintent', 'amazon.fallbackintent'], true)) {
                $iahBuiltInText = $iahBuiltIn === 'amazon.helpintent'
                    ? 'Du kannst Geräte abfragen, Kacheln öffnen und eigene Befehle ausführen.'
                    : 'Das habe ich nicht verstanden.';
                $iahLastOutcome('Skill-Hilfe', $iahBuiltInText, 'Hinweis');
                return AskResponse::CreatePlainText($iahBuiltInText)
                    ->SetRepromptPlainText('Was möchtest du wissen?');
            }
        }
        if (!empty($iahOwnCommandIntent) && $iahHouseSessionId !== ''
            && function_exists('IAH_ResetAlexaHouseQuestion')) {
            try { IAH_ResetAlexaHouseQuestion($instanceId,$iahHouseSessionId,$iahVoiceDeviceId); }
            catch (Throwable $ignored) {}
        }
        $iahPendingHouseLocation = false;
        if (empty($iahOwnCommandIntent) && !$IS_LAUNCH && !$IS_BACK && !$wantsExit && !$iahVoiceIsAplEvent && empty($APL['args'])
            && $iahVoiceRequestType === 'IntentRequest' && $iahHouseSessionId !== ''
            && (bool)($propsEarly['HomeAgentVoiceEnabled']??false)
            && function_exists('IAH_IsAlexaHouseLocationReply')) {
            try {
                $iahPendingHouseLocation = IAH_IsAlexaHouseLocationReply($instanceId,$iahHouseSessionId,
                    $iahVoiceDeviceId,$iahVoiceSpoken,(int)($S['ROOMS_CATALOG']??0));
            } catch (Throwable $ignored) {}
        }
        // IAH_CATALOG_DEVICE_VOICE_123_BEGIN
        // Explicit, local RoomsCatalog capabilities before legacy text-only replies.
        if(!$IS_LAUNCH&&!$IS_BACK&&!$wantsExit&&!$iahVoiceIsAplEvent&&!$iahPendingHouseLocation
            && ($iahCurrentRequest['type']??$iahVoiceRequestType)==='IntentRequest'
            && function_exists('IAH_RoomsCatalogDeviceVoice')){
            $capIntent=strtolower((string)($iahCurrentRequest['intent']['name']??$intentName));
            $capQuestion=($iahQuestionPrefixes[$capIntent]??$iahQuestionPrefix)!=='';
            $capText=trim((string)$iahVoiceSpoken);
            if(in_array($capIntent,['hausbefehlintent','homeagentfrageintent'],true)||$capQuestion){
                $capText=trim((string)($iahRequestSlots['frage']??$capText));
                $prefix=$iahQuestionPrefixes[$capIntent]??$iahQuestionPrefix;
                if($prefix!==''&&!str_starts_with(mb_strtolower($capText,'UTF-8'),mb_strtolower($prefix,'UTF-8')))
                    $capText=$prefix.' '.$capText;
            }elseif($capIntent==='gethaus'){
                $capParts=[];
                foreach(['a','s','d','r','o','al'] as $k){
                    $value=trim((string)($rawSlotValues[$k]??''));
                    if($value!==''&&$value!=='?')$capParts[]=$value;
                }
                if(count($capParts)>1&&($capText===''||in_array($capText,$capParts,true)))
                    $capText=implode(' ',$capParts);
            }
            if($capText!==''){
                try{
                    $capResult=json_decode(IAH_RoomsCatalogDeviceVoice($instanceId,(int)($S['ROOMS_CATALOG']??0),$capText,
                        (bool)($ACTIONS_ENABLED['geraete']['toggle']??false),$capQuestion),true);
                    if(!empty($capResult['handled'])){
                        $log('info','RoomsCatalogDeviceVoice.result',['status'=>$capResult['status']??'']);
                        $iahLastOutcome('RoomsCatalog Gerät',(string)$capResult['answer'],(string)$capResult['status']);
                        return $kiAlexaKeepOpen((string)$capResult['answer'],(string)$capResult['status'],$capText,
                            $iahVoiceHasScreen,'house_status',(array)($capResult['rows']??[]),(string)$capResult['title'],'device');
                    }
                }catch(Throwable $e){$log('warn','RoomsCatalogDeviceVoice.unavailable',['type'=>get_class($e)]);}
            }
        }
        // IAH_CATALOG_DEVICE_VOICE_123_END
        // IAH_CENTRAL_BLIND_VOICE_BEGIN
        // IAH_CENTRAL_BLIND_VOICE_V101
        // Actual request envelope wins over SDK defaults. Never use session
        // state, the KI parser or IDs as substitute for missing spoken intent.
        $iahBlindEnvelopeIntent=(array)($iahCurrentRequest['intent']??[]);
        $iahBlindIntent=(string)($iahBlindEnvelopeIntent['name']??$intentName);
        $iahBlindGetHaus=strcasecmp($iahBlindIntent,'GetHaus')===0;
        $iahBlindIsVoice=($iahCurrentRequest['type']??$iahVoiceRequestType)==='IntentRequest'&&!$iahVoiceIsAplEvent;
        $iahBlindText=$iahVoiceSpoken;
        $iahBlindQuestionPrefix=$iahQuestionPrefixes[strtolower($iahBlindIntent)]??$iahQuestionPrefix;
        $iahBlindSearchCarrier=in_array(strtolower($iahBlindIntent),['hausbefehlintent','homeagentfrageintent'],true)
            || $iahBlindQuestionPrefix!=='';
        if($iahBlindIsVoice&&$iahBlindSearchCarrier&&isset($iahRequestSlots)){
            $iahBlindText=trim((string)($iahRequestSlots['frage']??''));
            if($iahBlindQuestionPrefix!==''&&$iahBlindText!==''&&!preg_match('/^'.preg_quote($iahBlindQuestionPrefix,'/').'\b/ui',$iahBlindText))
                $iahBlindText=$iahBlindQuestionPrefix.' '.$iahBlindText;
        }
        $iahBlindPattern='/\b(?:jalousien?|jalousien?szenen?|raffstores?|rollladen|rolladen|rollläden|rolläden|rollos?|lamellen?|beschattung)\b/ui';
        $iahBlindVerb='/\b(?:öffne|öffnen|oeffne|oeffnen|schließe|schließen|schliesse|schliessen|fahre|fahren|fahr|stelle|stell|setze|stoppe|stopp|aktiviere|starte|auf|zu|rauf|runter|prozent)\b/ui';
        if($iahBlindGetHaus&&$iahBlindIsVoice){
            // Alexa GetHaus can place the verb, device and room in separate
            // slots while the SDK exposes just one word as raw speech.
            $iahBlindParts=[];
            foreach(['a','s','d','r','o','al'] as $key){
                $value=trim((string)($rawSlotValues[$key]??''));
                if($value===''||$value==='?')continue;
                $iahBlindParts[]=$value;
            }
            if(isset($rawSlotValues['p'])&&is_numeric($rawSlotValues['p']))$iahBlindParts[]=$rawSlotValues['p'].' Prozent';
            elseif(isset($rawSlotValues['n'])&&is_numeric($rawSlotValues['n']))$iahBlindParts[]=(string)$rawSlotValues['n'];
            $iahBlindSlotText=implode(' ',$iahBlindParts);
            $iahBlindBare=trim(mb_strtolower($iahBlindText,'UTF-8'));
            $iahBlindSingleSlot=$iahBlindBare===''||in_array($iahBlindBare,array_map(static fn($v)=>mb_strtolower($v,'UTF-8'),$iahBlindParts),true);
            if($iahBlindSingleSlot&&preg_match($iahBlindPattern,$iahBlindSlotText)&&preg_match($iahBlindVerb,$iahBlindSlotText)){
                $iahBlindText=$iahBlindSlotText;
            }
        }
        $iahBlindExplicit=preg_match($iahBlindPattern,$iahBlindText)===1;
        $iahBlindMotion=$iahBlindExplicit&&preg_match($iahBlindVerb,$iahBlindText)===1
            &&!preg_match('/^(?:öffne|oeffne|zeige|zeig) (?:die )?(?:kachel|ansicht|menü|menue)\b/ui',$iahBlindText);
        $iahBlindFreeIntent=$iahBlindSearchCarrier;
        if ((!$iahPendingHouseLocation||$iahBlindMotion) && $iahBlindIsVoice
            && !$IS_LAUNCH && !$IS_BACK && !$wantsExit && $iahBlindText !== ''
            && ($iahBlindGetHaus||$iahBlindFreeIntent)
            && ($iahBlindExplicit||preg_match('/\b(?:szenen?|aktiviere|starte)\b/ui',$iahBlindText))) {
            $iahBlindResponse=null;$iahBlindControllers=[];$iahBlindBridge=function_exists('IJS_VoiceCommand');
            try {
                if (function_exists('IPS_GetInstanceListByModuleID')) {
                    $iahBlindControllers=IPS_GetInstanceListByModuleID('{441A16EE-8215-43C5-B11A-6BAE0FCB1635}');
                    $iahBlindControllers=array_values(array_filter($iahBlindControllers,static fn($id)=>(bool)IPS_GetProperty($id,'Active')));
                    if(count($iahBlindControllers)===1&&$iahBlindBridge) {
                        $iahBlindResponse=json_decode(IJS_VoiceCommand((int)$iahBlindControllers[0],(int)($S['ROOMS_CATALOG']??0),
                            $iahBlindText,(bool)($ACTIONS_ENABLED['jalousie']['steuern']??false),$iahBlindQuestionPrefix!==''),true);
                    }
                }
            } catch(Throwable $e) { $log('warn','JalousieVoice.unavailable',['type'=>get_class($e)]); }
            $log('info','JalousieVoice.routing',['intent'=>$iahBlindIntent,'explicit'=>$iahBlindExplicit,
                'motion'=>$iahBlindMotion,'bridge'=>$iahBlindBridge,'controllers'=>count($iahBlindControllers),
                'handled'=>!empty($iahBlindResponse['handled'])]);
            // A clear blind drive request must never silently become navigation,
            // even if the bridge is not loaded or a target is missing.
            if (empty($iahBlindResponse['handled'])&&$iahBlindMotion) {
                $iahBlindResponse=['handled'=>true,'status'=>'Fehler','answer'=>'Zentrale Jalousiesteuerung konnte den Auftrag nicht eindeutig verarbeiten. Keine Fahrt ausgelöst.','title'=>'Jalousien','rows'=>[]];
            }
            if(is_array($iahBlindResponse)&&!empty($iahBlindResponse['handled'])) {
                $log('info','JalousieVoice.result',['status'=>$iahBlindResponse['status'],'rows'=>count($iahBlindResponse['rows']??[])]);
                $iahBlindReply=$kiAlexaKeepOpen((string)$iahBlindResponse['answer'],(string)$iahBlindResponse['status'],
                    $iahBlindText,$iahVoiceHasScreen,'house_status',(array)($iahBlindResponse['rows']??[]),
                    (string)($iahBlindResponse['title']??'Jalousien'),'blind');
                if(is_array($iahLastInteraction??null))$iahLastInteraction['spoken']=$iahBlindText;
                $iahLastOutcome('Jalousie zentral', (string)$iahBlindResponse['answer'],(string)$iahBlindResponse['status']);
                return $iahBlindReply;
            }
        }
        // IAH_CENTRAL_BLIND_VOICE_END
        // Build safe, exact-match candidates from the spoken transcript
        // and Alexa GetHaus slots. The previous bridge only checked a single
        // reconstructed string; e.g. Action=öffnen Device=Jalousien was
        // reconstructed as "öffnen jalousien" and missed "Jalousien öffnen".
        $iahRuleCandidates=[];
        $iahAddRuleCandidate=static function(string $value) use (&$iahRuleCandidates):void {
            $value=trim(preg_replace('/\\s+/u',' ',$value)??'');
            if($value===''||mb_strlen($value,'UTF-8')>160)return;
            $normalized=mb_strtolower($value,'UTF-8');
            if(!isset($iahRuleCandidates[$normalized])&&count($iahRuleCandidates)<12)
                $iahRuleCandidates[$normalized]=$value;
        };
        $iahAddRuleCandidate($iahVoiceSpoken);
        if (!$iahDedicatedSearchIntent) {
            $iahAddRuleCandidate(trim((string)$rawUserText));
            $iahAddRuleCandidate((string)$rawSlotsToText($rawSlotValues));
            foreach(['a','s','o','al'] as $slotKey)
                $iahAddRuleCandidate((string)($rawSlotValues[$slotKey]??''));
            foreach(['a','s','o'] as $slotKey)
                $iahAddRuleCandidate((string)($rawSlotIds[$slotKey]??''));
            $iahActionSpoken=trim((string)($action1Val!==''?$action1Val:$action1Id));
            $iahDeviceSpoken=trim((string)($device1Val!==''?$device1Val:$device1Id));
            if($iahActionSpoken!=='' && $iahDeviceSpoken!==''){
                $iahAddRuleCandidate($iahDeviceSpoken.' '.$iahActionSpoken);
                $iahAddRuleCandidate($iahActionSpoken.' '.$iahDeviceSpoken);
            }
        }
        $iahRuleCandidates=array_values($iahRuleCandidates);
        $iahVoiceRulesBridgeAvailable=$instanceId>0 && function_exists('IAH_ResolveVoiceRule');
        if (isset($iahLastInteraction)) {
            $iahLastInteraction['candidateCount'] = count($iahRuleCandidates);
            $iahLastInteraction['bridgeAvailable'] = $iahVoiceRulesBridgeAvailable;
            $iahLastInteraction['candidates'] = $iahRuleCandidates;
        }
        $log('info','VoiceRules.bridge_probe',[
            'intent'=>(string)$intentName,
            'candidateCount'=>count($iahRuleCandidates),
            'bridgeAvailable'=>$iahVoiceRulesBridgeAvailable,
            'isApl'=>$iahVoiceIsAplEvent,
            'isLaunch'=>$IS_LAUNCH,
            'isBack'=>$IS_BACK,
            'wantsExit'=>$wantsExit
        ]);
        // Before hard-coded question answers, legacy GetHaus tile routing,
        // Jalousie renderer or OpenAI: only exact, approved PROD phrases.
        // No APL button events, launches, back/exit or arbitrary script IDs.
        if (!$iahPendingHouseLocation && !$iahVoiceIsAplEvent && empty($APL['args'])
            && strcasecmp((string)$intentName, 'HausUndIntent') !== 0
            && !$IS_LAUNCH && !$IS_BACK && !$wantsExit
            && ($iahRuleCandidates!==[] || (!$iahDedicatedSearchIntent && preg_match(
                '/^[A-Za-z][A-Za-z0-9_]{2,55}Intent$/D',(string)$intentName)===1))
            && $iahVoiceRulesBridgeAvailable) {
            try {
                $iahRuleResult=['matched'=>false];
                // A legacy-disabled candidate must not prevent a later
                // *approved* PROD alias from matching. Check all exact
                // transcript/slot variants first, then try a single optional
                // informational AI fallback (never for hardware commands).
                $iahCandidateList=$iahRuleCandidates!==[]?$iahRuleCandidates:[''];
                foreach($iahCandidateList as $iahCandidateIndex=>$iahCandidate) {
                    $iahRuleResult=json_decode((string)IAH_ResolveVoiceRule(
                        $instanceId,json_encode([
                            'text'=>$iahCandidate,'intent'=>$intentName,
                            'aplEvent'=>false,'launch'=>false,'exit'=>false,'back'=>false,
                            'deviceId'=>$iahVoiceDeviceId,
                            'skipLegacyFallback'=>true,
                            'aiFallback'=>false,
                            'candidateIndex'=>$iahCandidateIndex
                        ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)
                    ),true);
                    if(is_array($iahRuleResult) && !empty($iahRuleResult['matched']))break;
                }
                if(empty($iahOwnCommandIntent) && empty($iahRuleResult['matched']) && $iahRuleCandidates!==[]) {
                    $iahRuleResult=json_decode((string)IAH_ResolveVoiceRule(
                        $instanceId,json_encode([
                            'text'=>$iahRuleCandidates[0],'intent'=>$intentName,
                            'aplEvent'=>false,'launch'=>false,'exit'=>false,'back'=>false,
                            'deviceId'=>$iahVoiceDeviceId,
                            'skipLegacyFallback'=>true,
                            'aiFallback'=>true,
                            'candidateIndex'=>count($iahCandidateList)
                        ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)
                    ),true);
                }
                if(empty($iahOwnCommandIntent) && empty($iahRuleResult['matched']) && $iahRuleCandidates!==[]) {
                    // Only after every approved candidate failed: do not
                    // reenable the retired hard-coded control shortcuts.
                    $iahRuleResult=json_decode((string)IAH_ResolveVoiceRule(
                        $instanceId,json_encode([
                            'text'=>$iahRuleCandidates[0],'intent'=>$intentName,
                            'aplEvent'=>false,'launch'=>false,'exit'=>false,'back'=>false,
                            'deviceId'=>$iahVoiceDeviceId,
                            'skipLegacyFallback'=>false,
                            'aiFallback'=>false,
                            'candidateIndex'=>count($iahCandidateList)+1
                        ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)
                    ),true);
                }
                if (isset($iahLastInteraction) && is_array($iahRuleResult)) {
                    foreach (['prodScriptId','prodRuleCount','prodSourceSha256','matchMethod','executed'] as $field)
                        if (isset($iahRuleResult[$field])) $iahLastInteraction[$field]=$iahRuleResult[$field];
                    $iahLastInteraction['reason']=!empty($iahRuleResult['resolverFailed'])
                        ? 'rule_resolver_error' : (!empty($iahRuleResult['matched']) ? 'rule_matched' : 'no_exact_prod_rule');
                    if (isset($iahRuleResult['kind'])) $iahLastInteraction['ruleKind']=$iahRuleResult['kind'];
                }
                if(is_array($iahRuleResult) && !empty($iahRuleResult['matched'])) {
                    if ($iahHouseSessionId !== '' && in_array($iahRuleResult['kind'] ?? '', ['answer','read'], true)
                        && function_exists('IAH_ResetAlexaHouseQuestion')) {
                        try { IAH_ResetAlexaHouseQuestion($instanceId, $iahHouseSessionId, $iahVoiceDeviceId); }
                        catch (Throwable $ignored) {}
                    }
                    $ruleAnswer=trim((string)($iahRuleResult['answer']??''));
                    if($ruleAnswer==='')$ruleAnswer='Der Befehl wurde bearbeitet.';
                    $ruleAnswer=mb_substr($ruleAnswer,0,800,'UTF-8');
                    $ruleResponse=AskResponse::CreatePlainText($ruleAnswer)
                        ->SetRepromptPlainText('Noch eine Frage oder einen Befehl?');
                    // Same generic image delivery for EVERY configured rule.
                    // Either an explicit HTTPS URL or a basename from
                    // user/icons served by the module's token-protected hook.
                    $ruleImage=(string)($iahRuleResult['imageUrl']??'');
                    $iconFile=(string)($iahRuleResult['imageFile']??'');
                    if($ruleImage==='' && $iconFile!==''
                        && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*\.(?:png|jpg|jpeg|gif)$/iD',$iconFile)
                        && !str_contains($iconFile,'..')
                        && preg_match('~^https://[a-z0-9.-]+(?::\d{1,5})?(?:/.*)?$~iD',
                            rtrim((string)$baseUrl,'/'))
                        && $token!=='') {
                        $filePath=IPS_GetKernelDir().'user'.DIRECTORY_SEPARATOR
                            .'icons'.DIRECTORY_SEPARATOR.$iconFile;
                        if(is_file($filePath)){
                            $ruleImage=rtrim((string)$baseUrl,'/')
                                .'/hook/iah-alexa-icons?f='.rawurlencode($iconFile)
                                .'&token='.rawurlencode((string)$token)
                                .'&v='.((int)(@filemtime($filePath)?:1));
                        }else{
                            $log('warning','VoiceRules.image_missing',['file'=>$iconFile]);
                        }
                    }
                    if(!empty($iahRuleResult['ok']) && $ruleImage!==''
                        && preg_match('~^https://[a-z0-9.-]+(?::\d{1,5})?(?:/[^\s]*)?$~iD',$ruleImage)){
                        $ruleTitle=trim((string)($iahRuleResult['cardTitle']??''));
                        $ruleCardText=trim((string)($iahRuleResult['cardText']??''));
                        $ruleResponse->SetStandardCard(
                            $ruleTitle!==''?$ruleTitle:$ruleAnswer,
                            $ruleCardText!==''?$ruleCardText:$ruleAnswer,
                            $ruleImage,$ruleImage);
                    }
                    $log('info','VoiceRules.result',[
                        'key'=>(string)($iahRuleResult['ruleKey']??''),
                        'kind'=>(string)($iahRuleResult['kind']??''),
                        'ok'=>(bool)($iahRuleResult['ok']??false)
                    ]);
                    $iahLastOutcome('Sprachregel', $ruleAnswer, !empty($iahRuleResult['ok']) ? 'Verarbeitet' : 'Nicht ausgeführt',
                        (string)($iahRuleResult['ruleKey'] ?? ''));
                    return $ruleResponse;
                }
                $log('info','VoiceRules.no_match',[
                    'intent'=>(string)$intentName,
                    'candidateCount'=>count($iahRuleCandidates),
                    'reason'=>'no_enabled_exact_prod_rule_or_intent'
                ]);
            }catch(Throwable $ignored) {
                IPS_LogMessage('Alexa','VoiceRules.V371 bridge exception type='.get_class($ignored));
            }
        }
        if (!$iahVoiceIsAplEvent && empty($APL['args']) && !$IS_LAUNCH && !$IS_BACK && !$wantsExit
            && !$iahPendingHouseLocation && function_exists('IAH_HandleAlexaIrrigationCommand')
            && preg_match('/^(?:schalt(?:e)?|start(?:e)?|stopp?e?|aktiviere|deaktiviere|bewässere|bewaessere)\b/ui',$iahVoiceSpoken)) {
            try {
                $irr=json_decode(IAH_HandleAlexaIrrigationCommand(
                    $instanceId,$iahVoiceSpoken,(int)($S['ROOMS_CATALOG']??0)),true,32,JSON_THROW_ON_ERROR);
                if (!empty($irr['handled'])) {
                    if (isset($iahLastInteraction)) {
                        $iahLastInteraction['detail']=$irr['reason']??'irrigation_command';
                        $iahLastInteraction['backend']='irrigation';
                    }
                    $iahLastOutcome('Bewässerungsaktion',(string)$irr['answer'],!empty($irr['ok'])?'Verarbeitet':'Nicht ausgeführt');
                    return AskResponse::CreatePlainText((string)$irr['answer']);
                }
            } catch (Throwable $e) {IPS_LogMessage('Alexa','IAH.Irrigation.bridge_error '.get_class($e));}
        }
        if (!empty($iahOwnCommandIntent)) {
            // No guessed action or legacy fall-through for an unknown rule.
            $iahCommandHint = $iahVoiceSpoken === ''
                ? 'Welchen eigenen Befehl meinst du?'
                : 'Diesen eigenen Befehl kenne ich nicht.';
            $iahLastOutcome('Sprachregel', $iahCommandHint, 'Nicht erkannt');
            return AskResponse::CreatePlainText($iahCommandHint)
                ->SetRepromptPlainText('Welchen eigenen Befehl meinst du?');
        }
        // IAH_VOICE_RULES_V37_END

        // PRIO 1: GetHaus mit genau einem Device-/Action-Slot = UI-Kachel.
        // Alexa meldet bei "Jalousie" typischerweise GetHaus/Device=jalousie,
        // nicht HomeAgentFrageIntent. Das darf auch ohne KI-Helper funktionieren.
        $iahLegacySlots = [
            'Action' => $action1Id !== '' ? $action1Id : $action1Val,
            'Device' => $device1Id !== '' ? $device1Id : $device1Val,
            'Room' => $room1Id !== '' ? $room1Id : $room1Val,
            'Object' => $object1Id !== '' ? $object1Id : $object1Val,
            'Szene' => $szene1Id !== '' ? $szene1Id : $szene1Val,
            'Alles' => $alles1Id !== '' ? $alles1Id : $alles1Val,
            'Number' => $number1,
            'Prozent' => $prozent1,
        ];
        $iahLegacyNavKey = '';
        if (strcasecmp((string)$intentName,'GetHaus')===0 && empty($APL['args'])
            && !$IS_LAUNCH && !$IS_BACK && !$wantsExit) {
            $iahNormalizeTile = static function (string $value): string {
                $value = mb_strtolower(trim($value),'UTF-8');
                $value = str_replace(['ä','ö','ü','ß'],['ae','oe','ue','ss'],$value);
                return trim(preg_replace('/\s+/u',' ',$value)??'');
            };
            $iahFilledSlots=[];
            foreach ($iahLegacySlots as $slotName=>$slotValue) {
                if (!is_scalar($slotValue)) continue;
                $value=$iahNormalizeTile((string)$slotValue);
                if ($value!=='' && $value!=='?') $iahFilledSlots[$slotName]=$value;
            }
            if (count($iahFilledSlots)===1
                && in_array((string)array_key_first($iahFilledSlots),['Action','Device'],true)) {
                $alias=[
                    'licht'=>'licht','lichter'=>'licht','beleuchtung'=>'licht',
                    'jalousie'=>'jalousie','jalousien'=>'jalousie','rollo'=>'jalousie',
                    'rollos'=>'jalousie','rollladen'=>'jalousie',
                    'heizung'=>'heizung','temperatur'=>'heizung',
                    'lueftung'=>'lueftung','luefter'=>'lueftung',
                    'geraete'=>'geraete','bewaesserung'=>'bewaesserung',
                    'einstellungen'=>'einstellungen','sicherheit'=>'sicherheit',
                    'listen'=>'listen','energie'=>'energie','kamera'=>'kamera',
                     'test'=>'test',
                     'visu'=>'kacheltest','wizo'=>'kacheltest','visualisierung'=>'kacheltest',
                     'kacheltest'=>'kacheltest','kachelvisualisierung'=>'kacheltest',
                    'info'=>'info','szene'=>'szene',
                ];
                foreach ($rendererDomainMap as $routeKey=>$routeData) {
                    $alias[$iahNormalizeTile((string)$routeKey)]=(string)$routeKey;
                    foreach ([(string)($routeData['title']??''),(string)($routeData['roomDomain']??'')] as $label) {
                        $label=$iahNormalizeTile($label);
                        if ($label!=='' && !isset($alias[$label])) $alias[$label]=(string)$routeKey;
                    }
                    foreach ((array)($routeData['synonyms']??[]) as $label) {
                        if (!is_scalar($label)) continue;
                        $label=$iahNormalizeTile((string)$label);
                        if ($label!=='' && !isset($alias[$label])) $alias[$label]=(string)$routeKey;
                    }
                }
                $tileWord=(string)reset($iahFilledSlots);
                $rawSpeech=$iahNormalizeTile((string)$rawUserText);
                if (isset($alias[$tileWord]) && ($rawSpeech==='' || $rawSpeech===$tileWord)) {
                    $iahLegacyNavKey=$alias[$tileWord];
                }
            }
        }
        // IAH_VISU_INTENT_BEGIN
        // Alexa hat "Visu" im freien GetHaus.Action-Slot mehrfach als
        // "wieso" transkribiert. Ein dedizierter, SLOTLOSER Intent wird
        // anhand seiner Sample Utterances trainiert und braucht deshalb
        // keine erratene Worterkennung im Action-Slot.
        // Dieser Intent kann nur vom Alexa-Skill-Interaktionsmodell kommen.
        if (strcasecmp((string)$intentName, 'VisuIntent') === 0
            // The Alexa PHP gateway may expose the request type inside
            // $request->data['request']['type'] rather than $request->type.
            // An exact Alexa intent name is sufficient (Launch has none).
            // Do not reject a valid VisuIntent due to an SDK representation.
            && empty($APL['args']) && !$IS_LAUNCH && !$IS_BACK && !$wantsExit) {
            $iahLegacyNavKey = 'kacheltest';
            IPS_LogMessage('Alexa', 'Visu.dedicated_intent selected');
        }
        // IAH_VISU_INTENT_END
        // Bereits sichtbare Visu: keine zweite HTML.Start-Direktive.
        // Die technische Route "kacheltest" bleibt fuer das bewiesene
        // Browser-/AutoLogin-Protokoll erhalten.
        if ($iahHtmlPreserve && $iahLegacyNavKey === 'kacheltest') {
            $resumed = AskResponse::CreatePlainText('')
                ->SetRepromptPlainText('');
            $resumed->AddDirective([
                'type'=>'Alexa.Presentation.HTML.HandleMessage',
                'message'=>['type'=>'iah_tile_resume']
            ]);
            IPS_LogMessage('Alexa', 'TileVoice.preserve test_resume');
            $iahLastOutcome('Visualisierung', '', 'Bereits geöffnet');
            return iah_tile_quiet_html_response($resumed,
                (bool)($propsEarly['TileQuietNoFollowup'] ?? false));
        }
        $iahVoiceDecision = $iahVoiceRouter([
            'op'=>'classify',
            'deviceId'=>$iahVoiceDeviceId,
            'text'=>$iahVoiceSpoken,
            'storeTranscript'=>(bool)($propsEarly['VoiceRouterStoreTranscript']??true),
            'intent'=>$intentName,
            'requestType'=>$iahVoiceRequestType,
            'aplArgs'=>array_values((array)($APL['args']??[])),
            'legacySlots'=>$iahLegacySlots,
            'rawText'=>$rawUserText,
            'routes'=>array_values($rendererDomainMap),
            'screen'=>$iahVoiceHasScreen,
            'viewportMode'=>$iahVoiceViewportMode,
            'viewportShape'=>$iahVoiceViewportShape,
            'aplSource'=>$iahVoiceAplSource,
        ]);
        if (in_array((string)($iahLegacyNavKey??''),['kamera','energie'],true)) {
            $log('info','ExternalHTML.device',[
                'route'=>$iahLegacyNavKey,
                'htmlSupported'=>$iahHtmlSupport,
                'aplSupported'=>$iahVoiceHasScreen,
                'requestType'=>$iahVoiceRequestType
            ]);
        }
        // Die verifizierte GetHaus-Einzelslot-Navigation ist unabhängig vom
        // zusätzlichen Helper: selbst wenn IPS_RunScriptWaitEx ausfällt,
        // können "Licht" und "Jalousie" nie als KI-Frage behandelt werden.
        if ($iahPendingHouseLocation) {
            $iahLegacyNavKey = '';
            $iahVoiceDecision = ['category'=>'query','route'=>'','reason'=>'pending_house_location',
                'contextDomain'=>''];
        } elseif (!$iahVoiceIsAplEvent && empty($APL['args'])
            && strcasecmp((string)$intentName, 'HausUndIntent') === 0
            && ($iahVoiceDecision['category'] ?? '') !== 'query') {
            $iahVoiceDecision = ['category'=>'query','route'=>'','reason'=>'possible_location_followup',
                'contextDomain'=>''];
        } elseif ($iahLegacyNavKey !== '') {
            $iahVoiceDecision = [
                'category'=>'navigation','route'=>$iahLegacyNavKey,
                'reason'=>'legacy_gethaus_single_slot',
                'contextDomain'=>(string)($iahVoiceDecision['contextDomain']??'')
            ];
        }
        $log('info','VoiceRouter.decision',[
            'intent'=>$intentName,
            'category'=>(string)($iahVoiceDecision['category']??'unavailable'),
            'route'=>(string)($iahVoiceDecision['route']??''),
            'reason'=>(string)($iahVoiceDecision['reason']??'helper_unavailable'),
            'helperScriptId'=>$iahVoiceRouterScript,
            'legacySingleTile'=>$iahLegacyNavKey!==''
        ]);
        // Fail-closed beim Ausfall/Timeout des Diagnose-Helpers.
        // Ein Kachelname darf NIE ohne Navigationserkennung in die KI-Schaltlogik gelangen.
        if (!isset($iahVoiceDecision['category'])
            && strcasecmp((string)$intentName,'HomeAgentFrageIntent')===0) {
            $fallbackTiles=[
                'licht'=>'licht','lichter'=>'licht','jalousie'=>'jalousie',
                'jalousien'=>'jalousie','heizung'=>'heizung','temperatur'=>'heizung',
                'lueftung'=>'lueftung','luefter'=>'lueftung',
                'geraete'=>'geraete','bewaesserung'=>'bewaesserung',
                'einstellungen'=>'einstellungen','sicherheit'=>'sicherheit',
                'energie'=>'energie','kamera'=>'kamera','test'=>'test',
                'visu'=>'kacheltest','wizo'=>'kacheltest','visualisierung'=>'kacheltest','info'=>'info',
                'szene'=>'szene','listen'=>'listen',
                'zurueck'=>'main_launch','home'=>'main_launch',
                'hauptmenue'=>'main_launch'
            ];
            $fallbackWord=gr_norm_text($iahVoiceSpoken);
            if (isset($fallbackTiles[$fallbackWord])) {
                $iahVoiceDecision=['category'=>'navigation','route'=>$fallbackTiles[$fallbackWord],
                    'reason'=>'local_router_fallback'];
            } elseif (preg_match('/^(?:und )?(?:in|aus|bei|auf|vor|hinter|neben|unter|ueber|zwischen|seit|mit|nach|an|von|zu) welche[rsnm]?\s+\S+\s+\S+/u',$fallbackWord)) {
                $iahVoiceDecision=['category'=>'query','route'=>'','reason'=>'local_question_fallback'];
            } elseif (!preg_match('/^(?:wer|was|wann|wo|wie|welche|ist|sind|hat|haben|schalte|schalt|mach|stelle|fahre|fahr|oeffne|schliesse|starte|stoppe|dimme|dimme|pruefe)\b/u',$fallbackWord)) {
                $iahVoiceDecision=['category'=>'clarify','route'=>'','reason'=>'router_unavailable_clarify'];
            }
            $log('warn','VoiceRouter.fallback',['category'=>(string)($iahVoiceDecision['category']??'legacy')]);
        }
        if (isset($iahLastInteraction)) {
            $iahLastInteraction['router']=$iahVoiceDecision['category'] ?? 'unavailable';
            $iahLastInteraction['reason']=$iahVoiceDecision['reason'] ?? 'router_unavailable';
        }
        // Navigation wird NACH dem KI-Hook an den vorhandenen ROUTE_ALL-Renderer übergeben.
        $iahVoiceIsNavigation = ($iahVoiceDecision['category']??'') === 'navigation';
        $iahVoiceNavKey = $iahVoiceIsNavigation ? (string)($iahVoiceDecision['route']??'') : '';
        $homeAgentDedicatedIntent = $iahDedicatedSearchIntent;
        // V3.4.6: Keine alternative HomeAgent-/MCP-Route mehr.
        $homeAgentEnabled = (bool) ($propsEarly['HomeAgentVoiceEnabled'] ?? false);

        // IAH_KI_GATE_POLICY_BEGIN
        // Reine Entscheidung ohne Nebenwirkungen: im Regressionstest isoliert
        // aus dem produktiven Action-Template ausgefuehrt.
        // Eine erkannte Freitext-Frage darf nicht durch veraltete APL-/Launch-
        // Flags wieder auf die Startkachel fallen. Navigation und echte APL-
        // Befehle bleiben getrennt und duerfen niemals als Frage schalten.
        $iahKiGatePolicy = static function (array $ctx): array {
            $intent = (string)($ctx['intent'] ?? '');
            $category = (string)($ctx['category'] ?? '');
            $dedicated = strcasecmp($intent, 'HomeAgentFrageIntent') === 0
                || preg_match('/^Haus(?:Welche[rsnm]?|Wie|Wo|Wann|SeitWann|Wer|Warum|Wieso|Was|Ist|Sind|Kennst|Hast|Hat|Haben|Gibt|InWelche[rnm]|Und)Intent$/i', $intent) === 1;
            if (in_array($category, ['navigation', 'apl_navigation', 'apl_action', 'clarify'], true)) {
                return ['allowed'=>false, 'reason'=>'navigation_or_clarification'];
            }
            // Dieser Intent existiert nur als Alexa-IntentRequest mit
            // AMAZON.SearchQuery; die Klassifikation hat die Frage bestaetigt.
            // Insbesondere darf $request->type im PHP-SDK keine Frage sperren.
            if ($dedicated && $category === 'query') {
                return ['allowed'=>true, 'reason'=>'dedicated_question_priority'];
            }
            $apl = (bool)($ctx['aplEvent'] ?? false)
                || (int)($ctx['aplArgsCount'] ?? 0) > 0;
            $legacyNav = (string)($ctx['legacyNav'] ?? '') !== '';
            if ($apl || $legacyNav) {
                return ['allowed'=>false, 'reason'=>$apl ? 'apl_event' : 'legacy_navigation'];
            }
            // Auch GetHaus-Fragen (z. B. "Wie warm ist es im Buero?")
            // erhalten Vorrang vor dem klassischen ROUTE_ALL-Renderer.
            if ($category === 'query') {
                return ['allowed'=>true, 'reason'=>'recognized_question_priority'];
            }
            if (!empty($ctx['launch']) || !empty($ctx['back']) || !empty($ctx['exit'])) {
                return ['allowed'=>false, 'reason'=>'launch_back_or_exit'];
            }
            if ($dedicated || !empty($ctx['kiEnabled'])) {
                return ['allowed'=>true, 'reason'=>'existing_voice_path'];
            }
            return ['allowed'=>false, 'reason'=>'legacy_without_ki'];
        };
        // IAH_KI_GATE_POLICY_END
        $iahVoiceCategory = (string)($iahVoiceDecision['category'] ?? '');
        $iahKiGate = $iahKiGatePolicy([
            'intent'=>$intentName,
            'category'=>$iahVoiceCategory,
            'aplEvent'=>$iahVoiceIsAplEvent,
            'aplArgsCount'=>count((array)($APL['args'] ?? [])),
            'legacyNav'=>$iahLegacyNavKey,
            'launch'=>$IS_LAUNCH,
            'back'=>$IS_BACK,
            'exit'=>$wantsExit,
            'kiEnabled'=>$homeAgentEnabled
        ]);
        if ($homeAgentDedicatedIntent || $iahVoiceCategory === 'query') {
            $log('info', 'KIVoice.route_gate', [
                'category'=>$iahVoiceCategory,
                'intent'=>$intentName,
                'allowed'=>(bool)$iahKiGate['allowed'],
                'reason'=>(string)$iahKiGate['reason'],
                'kiEnabled'=>$homeAgentEnabled,
                'aplEvent'=>$iahVoiceIsAplEvent,
                'aplArgsCount'=>count((array)($APL['args'] ?? [])),
                'launch'=>(bool)$IS_LAUNCH,
                'back'=>(bool)$IS_BACK,
                'legacyNavigation'=>$iahLegacyNavKey !== ''
            ]);
        }
        if ($iahVoiceCategory === 'clarify' && $homeAgentDedicatedIntent) {
            return $kiAlexaKeepOpen('Möchtest du eine Kachel öffnen, Geräte abfragen oder etwas schalten? Bitte sage es genauer.');
        }
        if ((bool)$iahKiGate['allowed']) {
            $homeAgentStarted = microtime(true);
            // AMAZON.SearchQuery liefert die Äußerung im Slot "Frage", nicht im Request-Text.
            $homeAgentSpokenQuestion = $homeAgentDedicatedIntent
                ? $iahVoiceSpoken
                : trim((string) ($rawUserText !== '' ? $rawUserText : $rawSlotsToText($rawSlotValues)));
            $iahDedicatedFollowup = strcasecmp((string)$intentName, 'HausUndIntent') === 0;
            $iahPossibleFollowup = $iahDedicatedFollowup || $iahPendingHouseLocation
                || ($iahVoiceDecision['reason'] ?? '') === 'possible_location_followup';
            if ($iahPossibleFollowup) $homeAgentSpokenQuestion = $iahVoiceSpoken;
            if (isset($iahLastInteraction)) $iahLastInteraction['contextFollowup']=$iahPossibleFollowup;
            if ($homeAgentDedicatedIntent && ($homeAgentSpokenQuestion === '' || $homeAgentSpokenQuestion === '?')) {
                $homeAgentSpokenQuestion = trim((string) $rawUserText);
            }
            $homeAgentSpokenQuestion = trim(preg_replace('/\s+/u', ' ', $homeAgentSpokenQuestion) ?? '');
            $iahVoiceContextDomain = ($iahVoiceDecision['category']??'') === 'query'
                ? (string)($iahVoiceDecision['contextDomain']??'') : '';
            $isHomeAgentQuestion = $homeAgentDedicatedIntent
                || preg_match('/^(?:wer|was|wann|wo|wie|wieviel|wie\s+viel|welche[rsn]?|ist|sind|hat|haben|gibt|kannst\s+du|prüfe|überprüfe|kontrolliere|zeige|sag(?:e)?\s+mir|vergleiche|zähl(?:e)?|warum)\b/ui', $homeAgentSpokenQuestion) === 1
                || str_contains($homeAgentSpokenQuestion, '?');
            $homeAgentSimpleCommand = preg_match('/^(?:schalte|mach|stelle|fahre|öffne|schließe|starte|stoppe|dimme)\b/ui', $homeAgentSpokenQuestion) === 1;
            if (($iahVoiceDecision['reason'] ?? '') === 'home_connect_question'
                && preg_match('/^(?:bitte\s+)?(?:pausiere|beende|setze|wähle|waehle|fortsetzen|schalte|starte|stoppe)\b/ui', $homeAgentSpokenQuestion)) {
                $homeAgentSimpleCommand = true;
            }
            $homeAgentAllowCommands = (bool) ($propsEarly['HomeAgentVoiceRouteCommands'] ?? false);
            $homeAgentHouseholdCommand=false;
            if ($homeAgentAllowCommands&&function_exists('IAH_IsHouseholdCommand')) {
                try { $homeAgentHouseholdCommand=IAH_IsHouseholdCommand($instanceId,$homeAgentSpokenQuestion); }
                catch (Throwable $ignored) {}
                if ($homeAgentHouseholdCommand) $homeAgentSimpleCommand=true;
            }
            // Bestehende GetHaus-Befehle niemals nur wegen des aktivierten
            // "KI-Kommandos"-Schalters an OpenAI senden. Ein Legacy-Intent
            // darf nur mit einer expliziten Frage zur KI gelangen; einfache
            // Schaltbefehle verarbeitet weiterhin die klassische Steuerung.
            $homeAgentShouldRoute = $homeAgentDedicatedIntent || $iahVoiceCategory === 'query'
                || ($homeAgentSpokenQuestion !== '' && $isHomeAgentQuestion) || $homeAgentHouseholdCommand;
            if ($homeAgentShouldRoute) {
                $log('info', 'KIVoice.received', [
                    'intent' => $intentName, 'source' => $homeAgentDedicatedIntent ? 'Frage' : 'legacy',
                    'chars' => mb_strlen($homeAgentSpokenQuestion, 'UTF-8')
                ]);
                $log('debug', 'KIVoice.recognized_text', ['chars' => mb_strlen($homeAgentSpokenQuestion, 'UTF-8')]);
                if (!$homeAgentEnabled) {
                    if (isset($iahLastInteraction)) $iahLastInteraction['detail']='house_queries_disabled';
                    $log('warn', 'KIVoice.disabled');
                    if ($homeAgentDedicatedIntent || $iahVoiceCategory === 'query') {
                        return $kiAlexaKeepOpen('Hausfragen sind deaktiviert.');
                    }
                } elseif (!$iahDedicatedFollowup && ($homeAgentSpokenQuestion === '' || $homeAgentSpokenQuestion === '?')) {
                    if (isset($iahLastInteraction)) $iahLastInteraction['detail']='missing_text';
                    $log('warn', 'KIVoice.missing_text', ['intent' => $intentName]);
                    if ($homeAgentDedicatedIntent || $iahVoiceCategory === 'query') {
                        return $kiAlexaKeepOpen('Ich habe keine Frage verstanden. Bitte versuche es erneut.');
                    }
                } else {
                    $homeAgentHelpers = iah_get_child_object($instanceId, 'iahHelper', 'Alexa new devices helper');
                    $kiVoiceMode = 'RoomsCatalog';
                    $homeAgentBridge = iah_get_child_object(
                        $homeAgentHelpers, 'kiHouseControllerScript', 'KIHouseController'
                    );
                    $iahReadOnlyQuery = $iahPossibleFollowup || !$homeAgentSimpleCommand
                        || !$homeAgentAllowCommands
                        || strcasecmp((string)$intentName, 'HausUndIntent') === 0;
                    // Every read-only domain uses the clean module response, including irrigation.
                    $iahUseModuleQuery = $iahReadOnlyQuery && function_exists('IAH_QueryAlexaHouseReadOnly');
                    if (isset($iahLastInteraction))
                        $iahLastInteraction['backend']=$iahUseModuleQuery ? 'module_read_only' : 'KIHouseController';
                    $log('info', 'KIVoice.backend.selected', [
                        'mode'=>'RoomsCatalog','helper'=>$iahUseModuleQuery
                            ? 'module_read_only' : 'kiHouseControllerScript'
                    ]);
                    $homeAgentFailureAnswer='Die Hausabfrage konnte technisch nicht abgeschlossen werden. Bitte prüfe die Alexa-Diagnose in IP-Symcon.';
                    if ($iahUseModuleQuery || ($homeAgentBridge > 0 && function_exists('IPS_RunScriptWaitEx'))) {
                        try {
                            // Use the actual Alexa session envelope, not a shared
                            // device fallback. A new session cannot reuse an old topic.
                            $housePlan = [];
                            $iahRobotQuestion=mb_strtolower($homeAgentSpokenQuestion,'UTF-8');
                            $iahRobotQuestion=str_replace(['ä','ö','ü','ß'],['ae','oe','ue','ss'],$iahRobotQuestion);
                            $iahRoboHubStatusQuestion=preg_match('/\b(?:rob[o]?rock|mova|v70|vision|roboter|saugroboter|staubsauger|maeherroboter|rasenmaeher)\b/u',$iahRobotQuestion)===1
                                && preg_match('/\b(?:wie geht|wie ist|wie laeuft|wie steht|status|zustand|akku|batterie|fehler|erreichbar|laedt|was macht)\b/u',$iahRobotQuestion)===1;
                            if($iahRoboHubStatusQuestion){
                                // Keep the named robot question intact for the deterministic RoboHub reader.
                                $housePlan=['question'=>$homeAgentSpokenQuestion];
                            } elseif (function_exists('IAH_PrepareAlexaHouseQuestion')) {
                                $housePlan = json_decode(IAH_PrepareAlexaHouseQuestion(
                                    $instanceId, $iahHouseSessionId, $iahVoiceDeviceId, $homeAgentSpokenQuestion,
                                    (int)($S['ROOMS_CATALOG'] ?? 0), $iahDedicatedFollowup, $iahReadOnlyQuery
                                ), true, 512, JSON_THROW_ON_ERROR);
                            }
                            if (!is_array($housePlan)) $housePlan=[];
                            if (isset($housePlan['answer'])) {
                                if (isset($iahLastInteraction)) {
                                    $iahLastInteraction['answerSource'] = $housePlan['answerSource'] ?? 'local';
                                    $iahLastInteraction['detail'] = $housePlan['reason'] ?? 'local_question_plan';
                                }
                                return $kiAlexaKeepOpen((string)$housePlan['answer'],
                                    !empty($housePlan['reason']) ? 'Rückfrage' : 'Hinweis',
                                    $homeAgentSpokenQuestion,
                                    (bool)($iahVoiceHasScreen ?? false),
                                    (string)($housePlan['answerSource'] ?? ''),
                                    (array)($housePlan['displayRows'] ?? []),
                                    (string)($housePlan['displayTitle'] ?? ''),
                                    (string)($housePlan['displayIcon'] ?? ''),
                                    (int)($housePlan['displayDeviceId'] ?? 0));
                            }
                            if ($iahPossibleFollowup && !isset($housePlan['question'])) {
                                if (isset($iahLastInteraction)) {
                                    $iahLastInteraction['answerSource'] = 'local';
                                    $iahLastInteraction['detail'] = 'followup_planner_unavailable';
                                }
                                return $kiAlexaKeepOpen('Welchen Raum oder welche Etage meinst du?', 'Rückfrage');
                            }
                            if (isset($iahLastInteraction) && is_array($housePlan['scope'] ?? null)) {
                                $iahLastInteraction['scopeType']=$housePlan['scope']['type'] ?? '';
                                $iahLastInteraction['scopeName']=$housePlan['scope']['name'] ?? '';
                                $iahLastInteraction['roomsInScope']=count((array)($housePlan['scope']['rooms'] ?? []));
                            }
                            $houseQuestion = (string)($housePlan['question'] ?? $homeAgentSpokenQuestion);
                            if ($iahUseModuleQuery) {
                                $log('info', 'KIVoice.module.start');
                                $homeAgentJson = IAH_QueryAlexaHouseReadOnly(
                                    $instanceId,$houseQuestion,(int)($S['ROOMS_CATALOG']??0),
                                    json_encode($housePlan['scope']??null,JSON_THROW_ON_ERROR),$iahVoiceContextDomain
                                );
                            } else {
                                $log('info', 'KIVoice.bridge.start', ['scriptId' => $homeAgentBridge]);
                                // IPS_RunScriptWaitEx akzeptiert nur skalare Parameterwerte.
                                // Die Konfiguration deshalb als JSON-String übertragen (nicht als Array).
                                $kiCatalogJson = json_encode([
                                    'catalog_script_id' => (int) ($S['ROOMS_CATALOG'] ?? 0),
                                    'archive_control_id' => (int) ($propsEarly['KIArchiveControlId'] ?? 0),
                                    'api_key' => (string) ($propsEarly['KIIntentApiKey'] ?? ''),
                                    'model' => (string) ($propsEarly['KIModelSelection'] ?? 'gpt-6-luna'),
                                    'adaptive_analysis' => (bool) ($propsEarly['KIAdaptiveAnalysisEnabled'] ?? true),
                                    'house_memory' => (bool) ($propsEarly['KIHouseMemoryEnabled'] ?? true),
                                    'max_words' => (int) ($propsEarly['HomeAgentVoiceMaxWords'] ?? 20),
                                    'timeout_seconds' => (int) ($propsEarly['HomeAgentVoiceTimeoutSeconds'] ?? 6),
                                    'device_diagnostics' => (bool) ($propsEarly['KIFullDeviceDiagnosticsEnabled'] ?? false)
                                        && strtolower((string)($propsEarly['LOG_LEVEL'] ?? 'info')) === 'debug',
                                    'api_first' => $iahReadOnlyQuery,
                                    'allow_writes' => !$iahReadOnlyQuery && empty($housePlan['scope']) && !$iahPossibleFollowup
                                        && strcasecmp((string)$intentName, 'HausUndIntent') !== 0
                                        && $homeAgentAllowCommands,
                                    'question_scope' => $housePlan['scope'] ?? null,
                                    'ki_cost_instance_id' => $instanceId,
                                    'ui_context_domain' => $iahVoiceContextDomain,
                                ], JSON_THROW_ON_ERROR);
                                $homeAgentJson = IPS_RunScriptWaitEx($homeAgentBridge, [
                                    'kiCatalogText' => $houseQuestion,
                                    'kiCatalogConfigJson' => $kiCatalogJson,
                                ]);
                            }
                            // IPS_RunScriptWaitEx muss das Skript-ECHO zurueckgeben.
                            // Vorher endete eine intern erfolgreiche KI-Antwort oft als
                            // "Keine verwertbare Antwort", ohne Hinweis auf den Grund.
                            $homeAgentPayload = is_string($homeAgentJson)
                                ? trim((string) $homeAgentJson) : '';
                            $homeAgentPayload = ltrim($homeAgentPayload, chr(239).chr(187).chr(191));
                            $homeAgentData = $homeAgentPayload !== ''
                                ? json_decode($homeAgentPayload, true) : null;
                            if (!is_array($homeAgentData)) {
                                // Nur Diagnose-Metadaten; niemals Text, Token,
                                // Prompt oder eventuell enthaltenes JSON loggen.
                                $log('warn', 'KIVoice.bridge.decode', [
                                    'length'=>strlen($homeAgentPayload),
                                    'resultType'=>get_debug_type($homeAgentJson),
                                    'jsonError'=>$homeAgentPayload!=='' ? json_last_error_msg() : 'empty_reply',
                                    'outputKind'=>preg_match('/\b(?:warning|notice|deprecated|fatal error)\b/i',$homeAgentPayload)
                                        ? 'php_diagnostic' : 'unknown',
                                ]);
                            }
                            $homeAgentElapsed = round(microtime(true) - $homeAgentStarted, 3);
                            if (is_array($homeAgentData) && ($homeAgentData['handled'] ?? false) === true
                                && trim((string) ($homeAgentData['answer'] ?? '')) !== '') {
                                $iahAwaitingLocation = !empty($homeAgentData['awaitingLocation']);
                                $iahAwaitingDevice = !empty($homeAgentData['awaitingDevice']);
                                if ((!empty($homeAgentData['contextEligible']) || $iahAwaitingLocation || $iahAwaitingDevice)
                                    && $iahHouseSessionId !== '' && function_exists('IAH_RememberAlexaHouseQuestion')) {
                                    try {
                                        IAH_RememberAlexaHouseQuestion(
                                            $instanceId, $iahHouseSessionId, $iahVoiceDeviceId, $houseQuestion,
                                            $iahAwaitingLocation,
                                            $iahAwaitingDevice ? json_encode($homeAgentData['deviceChoices']??[],JSON_THROW_ON_ERROR) : '',
                                            json_encode($housePlan['scope']??null,JSON_THROW_ON_ERROR)
                                        );
                                    } catch (Throwable $ignored) {}
                                }
                                $homeAgentAnswer = trim((string) $homeAgentData['answer']);
                                // IAH_LAST_ALEXA_ANSWER_SOURCE_BEGIN
                                if (isset($iahLastInteraction)) {
                                    $iahLastInteraction['answerSource'] = $homeAgentData['answerSource']
                                        ?? (!empty($homeAgentData['localHouseQuery']) ? 'local' : 'ai');
                                }
                                // IAH_LAST_ALEXA_ANSWER_SOURCE_END
                                $log('info', 'KIVoice.answer', ['durationSeconds' => $homeAgentElapsed,
                                    'source' => $homeAgentData['answerSource'] ?? (!empty($homeAgentData['localHouseQuery']) ? 'local' : 'ai'),
                                    'dataStatus'=>$homeAgentData['dataStatus']??'unknown',
                                    'apiFailure'=>$homeAgentData['apiFailure']??null,
                                    'contextEligible'=>!empty($homeAgentData['contextEligible']),
                                    'words' => count(preg_split('/\s+/u', $homeAgentAnswer, -1, PREG_SPLIT_NO_EMPTY) ?: [])]);
                                $iahVoiceRouter(['op'=>'outcome','deviceId'=>$iahVoiceDeviceId,
                                    'backend'=>$kiVoiceMode,'success'=>!in_array($homeAgentData['dataStatus']??'',['unverified','failed','partial','clarification'],true)
                                        && !$iahAwaitingLocation && !$iahAwaitingDevice,
                                    'durationMs'=>(int)round($homeAgentElapsed*1000),
                                    'model'=>(string)($propsEarly['KIModelSelection']??'gpt-6-luna')]);
                                return $kiAlexaKeepOpen($homeAgentAnswer,
                                    $iahAwaitingLocation || $iahAwaitingDevice ? 'Rückfrage' :
                                        (in_array($homeAgentData['dataStatus']??'',['partial','unverified','failed'],true)?'Hinweis':'Beantwortet'),
                                    $houseQuestion,
                                    $iahVoiceHasScreen,
                                    (string)($homeAgentData['answerSource'] ?? ''),
                                    (array)($homeAgentData['displayRows'] ?? $homeAgentData['energyOverview'] ?? []),
                                    (string)($homeAgentData['displayTitle'] ?? ''),
                                    (string)($homeAgentData['displayIcon'] ?? ''),
                                    (int)($homeAgentData['displayDeviceId'] ?? 0));
                            }
                            // IAH_HOUSE_FAILURE_V1: speak the technical cause instead of blaming the wording.
                            $failureKind=is_array($homeAgentData)?(string)($homeAgentData['errorKind']??''):'';
                            $failureAnswer=is_array($homeAgentData)?($homeAgentData['failureAnswer']??null):null;
                            if(in_array($failureKind,['api_quota','api_rate_limit','api_rate_or_quota','api_auth',
                                'api_configuration','api_timeout','api_unavailable','api_model','api_invalid_answer','api_invalid_response','api_transport','backend_error'],true)
                                && is_string($failureAnswer) && trim($failureAnswer)!=='' && mb_strlen($failureAnswer,'UTF-8')<=300)
                                $homeAgentFailureAnswer=trim(strip_tags($failureAnswer));
                            if (isset($iahLastInteraction))
                                $iahLastInteraction['detail']=$failureKind!==''?$failureKind
                                    :(is_array($homeAgentData) ? 'backend_unhandled' : 'invalid_backend_reply');
                            $log('warn', 'KIVoice.fallback', [
                                'durationSeconds' => $homeAgentElapsed,
                                'reason' => (string) ($homeAgentData['error'] ?? 'Keine verwertbare Antwort')
                            ]);
                        } catch (Throwable $homeAgentError) {
                            if (isset($iahLastInteraction)) $iahLastInteraction['detail']='backend_exception:'.get_class($homeAgentError);
                            $log('warn', 'KIVoice.exception', [
                                'durationSeconds' => round(microtime(true) - $homeAgentStarted, 3),
                                'error' => $homeAgentError->getMessage()
                            ]);
                        }
                    } else {
                        if (isset($iahLastInteraction)) $iahLastInteraction['detail']='backend_missing';
                        $log('warn', 'KIVoice.bridge.missing', ['scriptId' => $homeAgentBridge]);
                    }
                    $iahVoiceRouter(['op'=>'outcome','deviceId'=>$iahVoiceDeviceId,
                        'backend'=>$kiVoiceMode,'success'=>false,
                        'durationMs'=>(int)round((microtime(true)-$homeAgentStarted)*1000),
                        'model'=>(string)($propsEarly['KIModelSelection']??'gpt-6-luna')]);
                    if ($homeAgentDedicatedIntent || $iahVoiceCategory === 'query') {
                        // Erkannte Fragen duerfen beim KI-Fehler keine Kachel ausloesen.
                        return $kiAlexaKeepOpen($homeAgentFailureAnswer, 'Fehler',
                            $homeAgentSpokenQuestion, $iahVoiceHasScreen, 'api_error',
                            (array)($homeAgentData['displayRows']??[]),
                            (string)($homeAgentData['displayTitle']??''),(string)($homeAgentData['displayIcon']??''));
                    }
                }
            } elseif ($homeAgentDedicatedIntent || $iahVoiceCategory === 'query') {
                $log('warn', 'KIVoice.not_routed', [
                    'intent'=>$intentName, 'category'=>$iahVoiceCategory,
                    'reason'=>'no_question_text'
                ]);
                return $kiAlexaKeepOpen('Bitte stelle deine Frage noch einmal.');
            }
        } elseif ($iahVoiceCategory === 'query') {
            // Statt still auf main_launch zurueckzufallen den Grund nennen.
            $log('warn', 'KIVoice.query_blocked', ['reason'=>(string)$iahKiGate['reason']]);
            return $kiAlexaKeepOpen('Die Hausabfrage ist für diese Anfrage nicht verfügbar. Bitte prüfe die Alexa-Diagnose in IP-Symcon.', 'Fehler');
        }
        // Alexa/GetHaus kann einen IntentRequest mit komplett leeren Slots
        // liefern. Alexa hat dann keinen Wortlaut uebermittelt: weder die
        // KI noch PHP koennen die eigentliche Frage erraten. Nicht erneut
        // die Hauptkachel rendern, sondern korrekt nach dem Text fragen.
        if (strcasecmp((string)$intentName,'GetHaus') === 0
            && !$IS_LAUNCH && !$IS_BACK && !$wantsExit
            && empty($APL['args']) && !$iahVoiceIsAplEvent
            && $iahLegacyNavKey === ''
            && $iahVoiceCategory === 'passthrough'
            && trim($iahVoiceSpoken) === '') {
            $log('warn', 'KIVoice.empty_gethaus', [
                'reason'=>'alexa_sent_no_slot_values',
                'intent'=>$intentName,
                'category'=>$iahVoiceCategory
            ]);
            return $kiAlexaKeepOpen('Alexa hat keinen Fragetext übermittelt. Was möchtest du wissen?');
        }
        if (strcasecmp((string)$intentName,'GetHaus') === 0
            && !$IS_LAUNCH && !$IS_BACK && !$wantsExit
            && empty($APL['args']) && !$iahVoiceIsAplEvent
            && $iahLegacyNavKey === ''
            && $iahVoiceCategory === 'passthrough'
            && gr_norm_text($iahVoiceSpoken) === 'frage') {
            $log('info', 'KIVoice.prompt_question', ['reason'=>'question_carrier_without_text']);
            return $kiAlexaKeepOpen('Welche Hausfrage möchtest du stellen?');
        }
        // Ambiguous single-word inputs may not silently become actuator commands.
        if (strcasecmp((string)$intentName,'GetHaus')===0 && !$IS_LAUNCH && !$IS_BACK && !$wantsExit
            && empty($APL['args']) && !$iahVoiceIsAplEvent && $iahVoiceCategory==='passthrough'
            && preg_match('/^(?:komplett|zu|auf|an|aus|ein|schliessen|oeffnen|dimmen)$/D',gr_norm_text($iahVoiceSpoken))) {
            $log('warn','KIVoice.ambiguous_single_word',['reason'=>'target_missing']);
            return $kiAlexaKeepOpen('Welches Gerät meinst du?');
        }
        // HOME_AGENT_VOICE_HOOK_END

        // IAH_VOICE_NAVIGATION_BEGIN
        // FRÜHER, HARTER UI-OVERRIDE (Buttons aus der Main-Ansicht)
        // ============================================================
        $navForce = false;
        $forcedDomain = null;
        $forcedDevice = null;
        $iahVoiceForceHome = false;
        // VoiceRouter entscheidet nur das Ziel; die eigentliche Kachel wird
        // weiterhin ausschließlich über die bewährten UI-Renderer geöffnet.
        if ($iahVoiceNavKey === 'main_launch') {
            $iahVoiceForceHome = true;
        } elseif ($iahVoiceNavKey !== '') {
            $forcedDomain = $iahVoiceNavKey;
            $forcedDevice = $iahVoiceNavKey === 'heizung' ? 'temperatur' : $iahVoiceNavKey;
            $navForce = true;
            if ((int)($V['DOMAIN_FLAG']??0)>0) SetValueString((int)$V['DOMAIN_FLAG'], $forcedDomain);
            $log('info','VoiceRouter.navigate',['route'=>$forcedDomain,'reason'=>(string)($iahVoiceDecision['reason']??'')]);
        }

        // IAH_VOICE_NAVIGATION_END
        if (is_array($APL['args']) && count($APL['args']) >= 2 && (string)$APL['args'][0] === 'GetHaus') {
            $navId  = $lc((string)($APL['a1'] ?? ''));
            $navId2 = $lc((string)($APL['a2'] ?? ''));
            if ($navId === 'home' && $navId2 !== '') { $navId = $navId2; }

            $NAV_MAP = [
                'licht'          => ['domain' => 'licht',         'device' => 'licht'],
                'jalousie'       => ['domain' => 'jalousie',      'device' => 'jalousie'],
                'heizung'        => ['domain' => 'heizung',       'device' => 'temperatur'],
                'lueftung'       => ['domain' => 'lueftung',      'device' => 'lueftung'],
                'einstellungen'  => ['domain' => 'einstellungen', 'device' => 'einstellungen'],
                'bewaesserung'   => ['domain' => 'bewaesserung',  'device' => 'bewaesserung'],
                'geraete'        => ['domain' => 'geraete',       'device' => 'geraete'],
                'sicherheit'     => ['domain' => 'sicherheit',    'device' => 'sicherheit'],
                'listen'         => ['domain' => 'listen',        'device' => 'listen'],
                'energie'        => ['domain' => 'energie',       'device' => 'energie'],
                'kamera'         => ['domain' => 'kamera',        'device' => 'kamera'],
                'info'           => ['domain' => 'info',          'device' => 'info'],
                'szene'          => ['domain' => 'szene',         'device' => 'szene'],
            ];

            foreach ($rendererDomainMap as $routeKey => $entry) {
                if (isset($NAV_MAP[$routeKey])) {
                    continue;
                }
                if ($routeKey === '' || in_array($routeKey, ['main_launch', 'external', 'settings'], true)) {
                    continue;
                }
                $roomDomainRaw = strtolower((string)($rendererRoomDomainKeys[$routeKey] ?? ($entry['roomDomain'] ?? '')));
                if ($roomDomainRaw === '') {
                    $roomDomainRaw = $routeKey;
                }
                $domainAlias = $roomDomainRaw;
                if ($domainAlias === '' || in_array($domainAlias, ['devices', 'sprinkler'], true)) {
                    $domainAlias = $routeKey;
                }
                $NAV_MAP[$routeKey] = [
                    'domain' => $domainAlias,
                    'device' => $domainAlias,
                ];
                if ($domainAlias !== $routeKey && !isset($NAV_MAP[$domainAlias])) {
                    $NAV_MAP[$domainAlias] = $NAV_MAP[$routeKey];
                }
            }

            if (isset($NAV_MAP[$navId])) {
                $forcedDomain = $NAV_MAP[$navId]['domain'];
                $forcedDevice = $NAV_MAP[$navId]['device'];
                $navForce     = true;
                SetValueString($V['DOMAIN_FLAG'], $forcedDomain);
                $log('debug', 'UI_FORCE', ['navId' => $navId, 'domain' => $forcedDomain, 'device' => $forcedDevice]);
            }
        }

        // --------- HTML.Message → nur Route setzen ---------
        $__route = $iahVoiceForceHome ? 'main_launch' : null;
        if (($request->type ?? '') === 'Alexa.Presentation.HTML.Message') {
            $msg = (array)($request->message ?? []);
            if (($msg['type'] ?? null) === 'back') {
                $__route = 'main_launch';
            }
        }

        // --------- External Pages → nur Route markieren ---------
        $nav = strtolower((string) ($APL['a1'] ?? ''));
        $selected = null;
        foreach ($externalPages as $key => $cfg) {
            $actions = is_array($cfg['actions'] ?? null) ? $cfg['actions'] : [];
            $navs    = is_array($cfg['navs'] ?? null) ? $cfg['navs'] : [];
            $hit = in_array($action1, $actions, true)
                || in_array($nav, $navs, true)
                || ($navForce && strtolower((string) $forcedDomain) === $key);
            if ($hit) { $selected = $key; break; }
        }
        if ($selected !== null) { $__route = 'external'; }

        // --------- Hauptslots (zweite Runde) ---------
        $deviceId = $request->GetDeviceId();
        $action   = $lc($getSlotId($request,'Action') ?? '');
        $szene    = $lc($getSlotId($request,'Szene')  ?? '');
        $device   = $lc($getSlotId($request,'Device') ?? '');
        $room     = $lc($getSlotId($request,'Room')   ?? '');

        // Etagen normalisieren
        $room = preg_replace('/(*UTF8)(*UCP)(?<!\pL)(untergeschoss|ug)(?!\pL)/u', 'keller', $room);
        $room = preg_replace('/(*UTF8)(*UCP)(?<!\pL)obergeschoss(?!\pL)/u', 'og', $room);
        $room = preg_replace('/(*UTF8)(*UCP)(?<!\pL)erdgeschoss(?!\pL)/u', 'eg', $room);
        $room = trim(preg_replace('/\s{2,}/u', ' ', $room));

        $object  = $lc($getSlotId($request,'Object') ?? '');
        $number  = $getSlotCH($request,'Number') ?? null;
        $prozent = $getSlotCH($request,'Prozent') ?? null;
        $alles   = $lc($getSlotId($request,'Alles')  ?? '');

        if ($szene === '') {
            $szene = $szene1 !== '' ? $szene1 : $lc($szene1Val);
        }

        if (isset($kiParserOverride)) {
            if ($action === '') { $action = (string) ($kiParserOverride['action'] ?? ''); }
            if ($device === '') { $device = (string) ($kiParserOverride['device'] ?? ''); }
            if ($room === '')   { $room   = (string) ($kiParserOverride['room'] ?? ''); }
            if ($number === null && isset($kiParserOverride['number'])) { $number = $kiParserOverride['number']; }
        }

        // PENDING_STAGE lesen (Wizard nur bei aktivem Stage)
        $stage = '';
        if (!empty($V['PENDING_STAGE'])) {
            $stage = @GetValueString($V['PENDING_STAGE']);
        }

        // Falls UI-Override aktiv: Device & Domain hart setzen
        $domain = null;
        if ($navForce) {
            $domain = $forcedDomain;
            $device = $forcedDevice;
        }

        if ($navForce) {
            $action = '';
            $device = '';
            $room = '';
            $object = '';
            $alles = '';
            $szene = '';
        }

        if (in_array($action, ['ende','fertig','exit','zurück'], true)) {
            SetValueString($V['DOMAIN_FLAG'], "");
        }

        // --------- Device-Map Wizard Flow (ausgelagert, nur bei aktivem Stage) ---------
        if ($stage !== '') {
            $wizard = require IPS_GetScriptFile((int)$V['DeviceMapWizard']);

            $wzResult = $wizard['handle_wizard'](
                $V,
                $intentName,
                (string)$action,
                (string)$alles,
                (string)$room,
                (string)$device,
                $DM_HELPERS,
                $STAGE_AWAIT_NAME,
                $STAGE_AWAIT_APL
            );

            if ($wzResult !== null) {
                $type     = (string)($wzResult['type'] ?? '');
                $text     = (string)($wzResult['text'] ?? '');
                $reprompt = isset($wzResult['reprompt']) ? (string)$wzResult['reprompt'] : '';

                if ($type === 'ask') {
                    $ask = AskResponse::CreatePlainText($text);
                    if ($reprompt !== '') {
                        $ask->SetRepromptPlainText($reprompt);
                    }
                    return $ask;
                }

                if ($type === 'tell') {
                    return TellResponse::CreatePlainText($text);
                }

                return TellResponse::CreatePlainText(
                    $text !== '' ? $text : 'Assistent beendet.'
                );
            }
        }

        // --------- Room/Number/Action Normalisierung ---------
        $room_raw = $room;
        [$room, $powerHint] = $NORM['extract_power_from_room']($room);
        $room_candidates_text = trim(($room ? $room . ' ' : '') . $object . ' ' . $action . ' ' . $alles . ' ' . $device);
        $room = $roomSpokenCH($ROOMS, $room, $token_norm) ?? $roomSpokenCH($ROOMS, $room_candidates_text, $token_norm) ?? '';

        if (!$navForce) {
            $device = preg_replace('/(*UTF8)(*UCP)\s+\d+(?:[.,]\d+)?$/u', '', $device);
            $device = trim(preg_replace('/\s{2,}/u', ' ', $device));
            $device = preg_replace('/(*UTF8)(*UCP)(?<!\pL)heizung(?!\pL)/u', 'temperatur', $device);
            if (preg_match('/(*UTF8)(*UCP)(?<!\pL)temperatur(?!\pL)/u', $device)) $device = 'temperatur';
        }

        // Nummer/Prozent extrahieren
        [$number, $target]  = $extractNumber($action, $device, $alles, $room, $object, $szene, $number, $normalize_decimal_words, $PAT);
        [$number, $prozent] = $mergeDecimal($number, $prozent, $action, $device, $alles);
        if ($number !== null && $number !== '' && $number !== '?') $target = (float)str_replace(',', '.', (string)$number);

        $action = $normalize_action($action, $device, $alles, $object, $room);
        $power  = $NORM['power_from_tokens']($action, $device, $alles, $object, $room, $powerHint);
        if (!$power) { if (in_array($action, ['ein','an'], true)) $power = 'on'; elseif ($action === 'aus') $power = 'off'; }

        // APL args1/args2/args3 (nur Info / leichte Korrekturen)
        if ($APL['a1'] !== null) {
            $log('debug', 'APL entity args1 parsed', ['a1' => $APL['a1']]);
            if (is_numeric($APL['a1']))       { $number = $APL['a1']; }
            else if ($lc((string)$APL['a1']) !== 'zurück') { $action = $lc((string)$APL['a1']) ?: $action; }
        }

        // --- Domain aus APL-Args ableiten ---
        if ($domain === null) {
            $d = $domainFromAPL($APL, $lc);
            if ($d !== null) {
                $domain = $d;
                if (!$navForce && $device === '') {
                    $device = ($domain === 'heizung') ? 'temperatur' : $domain;
                }
            }
        }

        // --------- Tabs-Matching + Fallback (über CoreHelpers) ---------
        $findTabIdWithCache = static function(string $spoken) use ($buildTabsCache, $findTabIdCH, $ROOMS, $token_norm) : ?string {
            $cache = $buildTabsCache($ROOMS);
            return $findTabIdCH($spoken, $cache, $token_norm);
        };
        $loggerForFallback = static function(string $lvl, string $msg, $ctx=null) use ($log) { $log($lvl,$msg,$ctx); };

        // Globaler Geräte-Tab-Fallback
        if ($domain === null && !$navForce) {
            $fallbackTabCH($domain, $device, 'geraete', $action, $device, $object, $alles, $findTabIdWithCache, $loggerForFallback);
        }
        // Globaler Bewässerung-Tab-Fallback
        if ($domain === null && !$navForce) {
            $fallbackTabCH($domain, $device, 'bewaesserung', $action, $device, $object, $alles, $findTabIdWithCache, $loggerForFallback);
        }

        // --- Fallback: DOMAIN_FLAG als Präferenz
        if ($domain === null) {
            $pref = $getDomainPref($V);
            if ($pref !== '') {
                $domain = $pref;
                if (!$navForce && $device === '') {
                    $device = ($pref === 'heizung') ? 'temperatur' : $pref;
                }
            }
        }

        // Dimmer-Ereignis
        $domainPrefNow = $getDomainPref($V);
        $aplDimmerEvent = (is_numeric($APL['a1'])) && (
            (is_string($APL['a2']) && stripos($APL['a2'], 'licht.') === 0) ||
            (is_string($APL['a2']) && preg_match('/(*UTF8)(*UCP)(?<!\pL)licht(?!\pL)/u', $APL['a2']) === 1) ||
            ($domainPrefNow === 'licht')
        );
        if ($aplDimmerEvent && !$navForce) { $device = 'licht'; $action = ''; }

        // Geräte/Bewässerung: Domain-Erzwingung durch APL-Events
        if ($domain === null && is_string($APL['a1']) && str_starts_with((string)$APL['a1'], 'geraete.')) {
            $domain = 'geraete';
        }
        if (($APL['a1'] ?? null) === 'geraete.setEnum' && is_numeric($APL['a2'] ?? null) && is_numeric($APL['a3'] ?? null)) {
            // IAH_LAST_ALEXA_APL_GERAETE_BEGIN
            if (isset($iahRecordAplWrite)) $iahRecordAplWrite((int)$APL['a2'], (int)$APL['a3'], 'Geräte');
            else RequestAction((int)$APL['a2'], (int)$APL['a3']);
            // IAH_LAST_ALEXA_APL_GERAETE_END
        }
        if ($domain === null && is_string($APL['a1']) && str_starts_with((string)$APL['a1'], 'bewaesserung.')) {
            $domain = 'bewaesserung';
        }
        if (($APL['a1'] ?? null) === 'bewaesserung.setEnum' && is_numeric($APL['a2'] ?? null) && is_numeric($APL['a3'] ?? null)) {
            // IAH_LAST_ALEXA_APL_BEWAESSERUNG_BEGIN
            if (isset($iahRecordAplWrite)) $iahRecordAplWrite((int)$APL['a2'], (int)$APL['a3'], 'Bewässerung');
            else RequestAction((int)$APL['a2'], (int)$APL['a3']);
            // IAH_LAST_ALEXA_APL_BEWAESSERUNG_END
        }

        if ($domain === null && !$navForce && !empty($tabDomainSynonyms)) {
            $slotValues = [$action, $device, $room, $object, $alles, $szene];
            foreach ($slotValues as $slotValue) {
                $slotKey = trim((string) $slotValue);
                if ($slotKey === '') {
                    continue;
                }
                if (isset($tabDomainSynonyms[$slotKey])) {
                    $domain = $tabDomainSynonyms[$slotKey];
                    break;
                }
            }
        }

        if ($domain === null && !$navForce && !empty($rendererDomainSynonyms)) {
            $slotValues = [$action, $device, $room, $object, $alles, $szene];
            foreach ($slotValues as $slotValue) {
                $slotKey = $lc(trim((string) $slotValue));
                if ($slotKey === '') {
                    continue;
                }
                if (isset($rendererDomainSynonyms[$slotKey])) {
                    $domain = $rendererDomainSynonyms[$slotKey];
                    break;
                }
            }
        }

        // --------- Domain-Autodetect (nur wenn nicht navForce) ---------
        if ($domain === null && !$navForce) {
            $domain = $matchDomain($action, $device, $alles, $room);
        }
        $log('debug','domain', ($domain ?? '(auto)'));

        $writeRuntimeString($V['ACTION_VAR'] ?? 0, (string) $action);
        $writeRuntimeString($V['DEVICE_VAR'] ?? 0, (string) $device);
        $writeRuntimeString($V['ROOM_VAR'] ?? 0, (string) $room);
        $writeRuntimeString($V['SZENE_VAR'] ?? 0, (string) $szene);
        $writeRuntimeString($V['OBJECT_VAR'] ?? 0, (string) $object);
        $writeRuntimeString($V['NUMBER_VAR'] ?? 0, $number === null ? '' : (string) $number);
        $writeRuntimeString($V['PROZENT_VAR'] ?? 0, $prozent === null ? '' : (string) $prozent);
        $writeRuntimeString($V['ALLES_VAR'] ?? 0, (string) $alles);

        // --------- Außentemperatur-Shortcut ---------
        $AUSSEN_ALIASES = ['außentemperatur','aussentemperatur'];
        $AUSSEN_ROOMS   = ['draußen','draussen','außen','aussen'];

        $isAussenByRoom = (
            $device === 'heizung'
            && in_array($room, $AUSSEN_ROOMS, true)
            && ($action === '' || $action === 'status')
        );

        if (
            in_array($action,$AUSSEN_ALIASES,true)
            || in_array($device,$AUSSEN_ALIASES,true)
            || in_array($object,$AUSSEN_ALIASES,true)
            || in_array($alles,$AUSSEN_ALIASES,true)
            || $isAussenByRoom
        ) {
            $text = 'Die Außentemperatur beträgt ' . GetValueFormatted($V['AUSSEN_TEMP']);
            $img  = 'https://media.istockphoto.com/id/1323823418/de/foto/niedrigwinkelansicht-thermometer-am-blauen-himmel-mit-sonnenschein.jpg?s=612x612&w=0&k=20&c=iFJaAAxJ_chcBz5Bnjy20HSlULU7AWIW16d_bwlB0Ss=';
            $resetState($V);
            return AskResponse::CreatePlainText($text)
                ->SetStandardCard($text, $text, $img, $img)
                ->SetRepromptPlainText('möchtest du zu Heizung oder zurück? - oder soll ich noch eine Temperatur ansagen?');
        }

        // --------- Device-Map Pflege ---------
        [$alexa, $aplSupported, $isNewDevice] = $DM_HELPERS['ensure']($V['DEVICE_MAP'], (string)$deviceId);
        $log('debug', 'AlexaDevice', ['alexa' => $alexa, 'aplSupported' => $aplSupported ? 'true' : 'false']);

        $writeRuntimeString($V['ALEXA_VAR'] ?? 0, (string) $alexa);

        if (($APL['a1'] ?? null) === 'delete') {
            $map = $DM_HELPERS['load']($V['DEVICE_MAP']); $deleted = false;
            if ($alexa !== '') {
                $alexaLc = mb_strtolower($alexa, 'UTF-8');
                foreach ($map as $k => $entry) {
                    $locLc = mb_strtolower((string)($entry['location'] ?? ''), 'UTF-8');
                    if ($locLc !== '' && $locLc === $alexaLc) { unset($map[$k]); $deleted = true; }
                }
            }
            if (!$deleted && isset($map[$deviceId])) { unset($map[$deviceId]); $deleted = true; }
            $DM_HELPERS['save']($V['DEVICE_MAP'], $map);
            $msg = $deleted ? ('Eintrag „' . $alexa . '“ wurde gelöscht.') : 'Kein passender Eintrag gefunden.';
            return AskResponse::CreatePlainText($msg)->SetRepromptPlainText('Was möchtest du als Nächstes?');
        }

        if ($isNewDevice && ($request->IsLaunchRequest() || $action === '')) {
            SetValueString($V['PENDING_DEVICE'], (string)$deviceId);
            SetValueString($V['PENDING_STAGE'], $STAGE_AWAIT_NAME);
            $msg = 'Neues Gerät erkannt. Wie soll ich das Gerät nennen?';
            return AskResponse::CreatePlainText($msg)->SetRepromptPlainText('Wie soll ich das Gerät nennen?');
        }

        $alexaKey = $roomSpokenCH($ROOMS, $alexa, $token_norm) ?? $normalizeRoom($alexa);
        if (!isset($ROOMS[$alexaKey])) {
            $fallback = isset($ROOMS['wohnzimmer']) ? 'wohnzimmer' : array_key_first($ROOMS);
            $log('debug', 'alexaKey Fallback', ['key' => $alexaKey ?: '(leer)', 'fallback' => $fallback]);
            $alexaKey = $fallback;
        }

        if (gr_match_who_are_you($rawSlots['a'] ?? '', $rawUserText ?? '')) {
            return AskResponse::CreatePlainText('Ich bin die Alexa ' . $alexa)
                ->SetRepromptPlainText('wie kann ich helfen?');
        }

        if (gr_match_who_are_your_creator($rawSlots['a'] ?? '', $rawUserText ?? '')) {
            return AskResponse::CreatePlainText('Andreas, der geniale Programmierer, hat mich erschaffen um im Smart Home zu unterstützen.')
                ->SetRepromptPlainText('wie kann ich helfen?');
        }

        if (gr_match_who_are_andrea($rawSlots['a'] ?? '', $rawUserText ?? '')) {
            return AskResponse::CreatePlainText('Andrea, die liebevolle Frau hat ihn dabei unterstützt und musste seine Launen aushalten!')
                ->SetRepromptPlainText('wie kann ich helfen?');
        }

        $activeDomainPrefForDirectCommands = $getDomainPref($V);
        $activeDomainKeyForDirectCommands = gr_norm_text((string)($domain ?? ''));
        $activeDeviceKeyForDirectCommands = gr_norm_text((string)($device ?? ''));
        $insideDomainTab = (
            $activeDomainPrefForDirectCommands !== ''
            || $activeDomainKeyForDirectCommands !== ''
        );
        if (!$insideDomainTab && !empty($rendererDomainMap)) {
            foreach ($rendererDomainMap as $routeKey => $entry) {
                $keys = [
                    gr_norm_text((string)$routeKey),
                    gr_norm_text((string)($entry['roomDomain'] ?? '')),
                ];
                foreach ((array)($entry['synonyms'] ?? []) as $synonym) {
                    $keys[] = gr_norm_text((string)$synonym);
                }
                $keys = array_filter(array_unique($keys));
                if (
                    in_array($activeDomainKeyForDirectCommands, $keys, true)
                    || in_array($activeDeviceKeyForDirectCommands, $keys, true)
                ) {
                    $insideDomainTab = true;
                    break;
                }
            }
        }

        if (!$insideDomainTab && gr_match_maehroboter($rawSlots['a'] ?? '', $rawUserText ?? '')) {
            return AskResponse::CreatePlainText('Der Mähroboter wurde nicht gesteuert. Bitte einen freigegebenen RoomsCatalog-Befehl verwenden.')
                ->SetRepromptPlainText('wie kann ich helfen?');
        }

        $roborock = $insideDomainTab ? ['matched' => false] : gr_parse_roborock(
            $rawSlots,
            $rawSlotValues,
            $rawUserText ?? '',
            $room ?? '',
            $room_raw ?? ''
        );

        if (!empty($roborock['matched'])) {
            $roborockRoom = (string)($roborock['room'] ?? '');

            return AskResponse::CreatePlainText(
                'Der Roboter wurde nicht gesteuert. Bitte einen freigegebenen RoomsCatalog-Befehl verwenden.'
            )->SetRepromptPlainText('wie kann ich helfen?');
        }

        if ($device === '' && ($action === 'frage' || $action1 === 'frage')) {
            $device = 'temperatur';
            $domain = $domain ?? 'heizung';
        }

        $isPlainGetHaus = (
            $intentName === 'GetHaus'
            && $action === ''
            && $device === ''
            && $room === ''
            && $object === ''
            && $szene === ''
            && $alles === ''
            && (($APL['a1'] ?? null) === null)
            && trim((string)$rawUserText) === ''
            && !$navForce // VoiceRouter: erkannte Kachel nie als leeres GetHaus-Hauptmenü behandeln
        );


        // ===== Tabellen-Router =====
        $ROUTES = [
            'main'         => fn()=> $request->IsLaunchRequest()
                || $isPlainGetHaus
                || ($action==='zurück' && !is_numeric($APL['a1']))
                || ($APL['a1']==='zurück'),
            'main_home'    => fn()=> is_array($APL['args']) && (($APL['args'][0]??'')==='GetHaus') && (($APL['args'][1]??'')==='home'),
            'heizung'      => fn()=> $domain==='heizung' || $device==='heizung' || $device==='temperatur',
            'jalousie'     => fn()=> $domain==='jalousie' || $device==='jalousie',
            'licht'        => fn()=> $domain==='licht'    || $device==='licht',
            'lueftung'     => fn()=> $domain==='lueftung' || $device==='lueftung',
            'geraete'      => fn()=> $domain==='geraete'  || $device==='geraete'  || (is_string($APL['a1']) && str_starts_with((string)$APL['a1'],'geraete.')),
            'bewaesserung' => fn()=> $domain==='bewaesserung' || $device==='bewaesserung' || (is_string($APL['a1']) && str_starts_with((string)$APL['a1'],'bewaesserung.')),
            'external'     => fn()=> isset($selected),
            'settings'     => fn()=> $domain==='einstellungen'
                || $device==='einstellungen'
                || in_array($action, ['einstellung','einstellungen','settings'], true),
        ];

        foreach ($rendererDomainMap as $routeKey => $entry) {
            if (isset($ROUTES[$routeKey])) {
                continue;
            }
            $routePrefix = $routeKey . '.';
            $roomDomainRaw = strtolower((string)($rendererRoomDomainKeys[$routeKey] ?? ($entry['roomDomain'] ?? '')));
            if ($roomDomainRaw === '') {
                $roomDomainRaw = $routeKey;
            }
            $roomDomainPrefix = $roomDomainRaw . '.';
            $domainAlias = $roomDomainRaw;
            if ($domainAlias === '' || in_array($domainAlias, ['devices', 'sprinkler'], true)) {
                $domainAlias = $routeKey;
            }
            $baseRendererPrefix = (strtolower((string)($entry['roomDomain'] ?? 'devices')) === 'sprinkler')
                ? 'bewaesserung.'
                : 'geraete.';
            $ROUTES[$routeKey] = fn() => $domain === $routeKey
                || ($roomDomainRaw !== '' && $domain === $roomDomainRaw)
                || $domain === $domainAlias
                || $device === $routeKey
                || ($roomDomainRaw !== '' && $device === $roomDomainRaw)
                || $device === $domainAlias
                || (is_string($APL['a1']) && str_starts_with((string)$APL['a1'], $routePrefix))
                || ($roomDomainRaw !== '' && is_string($APL['a1']) && str_starts_with((string)$APL['a1'], $roomDomainPrefix))
                || (is_string($APL['a1']) && str_starts_with((string)$APL['a1'], $baseRendererPrefix));
        }

        // Route bestimmen
        $__route = $__route ?? null;
        if ($__route === null) {
            foreach ($ROUTES as $r=>$cond) {
                if ($cond()) { $__route = ($r==='main' || $r==='main_home') ? 'main_launch' : $r; break; }
            }
        }

        // IAH_VOICE_ROUTE_PRIORITY_BEGIN
        // Navigation hat Vorrang vor sämtlichen Legacy-Fallbacks, inklusive
        // 'main_launch'. Ein reiner GetHaus-Kachelname öffnet seine Kachel.
        // Externe Kacheln behalten ihren zuvor ermittelten External-Renderer.
        if ($iahVoiceIsNavigation && $iahVoiceNavKey !== '' && $selected === null) {
            $__route = $iahVoiceNavKey === 'einstellungen' ? 'settings' : $iahVoiceNavKey;
        }
        if ($iahVoiceIsNavigation) {
            $log('info','VoiceRouter.renderRoute',[
                'requested'=>$iahVoiceNavKey,
                'selected'=>(string)($__route??'none'),
                'override'=>$navForce ? 'yes' : 'no'
            ]);
        }
        // IAH_VOICE_ROUTE_PRIORITY_END

        // IAH_APL_TILE_ROUTE_V7_BEGIN
        // Konfigurierte Startkacheln: APL-Klick direkt zur hinterlegten
        // Renderer-Route leiten. Bewusst erst NACH Launch-/Voice-Entscheidungen,
        // damit ein LaunchRequest ohne Klick unverändert funktioniert.
        if (!$IS_LAUNCH && is_array($APL['args'] ?? null)
            && (string)($APL['args'][0] ?? '') === 'GetHaus') {
            // Click ID is one explicit APL argument, not every string in
            // the event. Matching against all arguments could select an older
            // unrelated tile (e.g. Bundesliga while "test" was clicked).
            $rawClick = (string)($APL['args'][1] ?? '');
            if (mb_strtolower(trim($rawClick),'UTF-8') === 'home') {
                $rawClick = (string)($APL['args'][2] ?? '');
            }
            $clickKey = mb_strtolower(trim($rawClick),'UTF-8');
            $configuredTiles = (array)($launchCatalog['tiles'] ?? []);
            $chosenTile = null;
            foreach ($configuredTiles as $tile) {
                if (!is_array($tile)) continue;
                if (mb_strtolower(trim((string)($tile['id'] ?? '')),'UTF-8') === $clickKey) {
                    $chosenTile = $tile;
                    break;
                }
            }
            // Legacy documents occasionally send the visible title instead of
            // the internal ID. Only accept an unambiguous exact title match.
            if ($chosenTile === null && $clickKey !== '') {
                $titleMatches = array_values(array_filter($configuredTiles,
                    static fn($tile): bool => is_array($tile)
                        && mb_strtolower(trim((string)($tile['title'] ?? '')),'UTF-8') === $clickKey));
                if (count($titleMatches) === 1) $chosenTile = $titleMatches[0];
            }
            $log('info','APL.tile.click', [
                'requestType'=>$iahVoiceRequestType,
                'selectedKey'=>$clickKey,
                'found'=>$chosenTile !== null,
                'catalogCount'=>count($configuredTiles),
            ]);
            foreach ($chosenTile === null ? [] : [$chosenTile] as $tile) {
                $tileId = mb_strtolower(trim((string)($tile['id'] ?? '')),'UTF-8');
                $tileAction = (string)($tile['actionType'] ?? '');
                $tileTarget = trim((string)($tile['target'] ?? ''));
                // Installed Action scripts can still run an older sanitizer.
                // The instance property is authoritative for all tile display
                // options, including migrated scripts.
                $rawTiles = json_decode((string)($propsEarly['LaunchCatalog'] ?? '[]'),true);
                foreach (is_array($rawTiles) ? $rawTiles : [] as $rawTile) {
                    if (!is_array($rawTile) || (string)($rawTile['id'] ?? '') !== $tileId) continue;
                    foreach ([
                        'actionType','target','icon','resultTitle','resultIconMode',
                        'resultStatusMode','resultLayout','speakAnswer','useArchive'
                    ] as $field) {
                        if (array_key_exists($field,$rawTile)) $tile[$field]=$rawTile[$field];
                    }
                    $tileAction=(string)($tile['actionType']??'');
                    $tileTarget=trim((string)($tile['target']??''));
                    break;
                }
                // Migrationskompatibilität: die bisherige Bayern-Frage hat
                // bereits eine lokale, schreibgeschützte Bundesliga-Seite.
                if ($tileAction === 'ai_query'
                    && mb_strtolower($tileTarget, 'UTF-8') === 'fußball tabelle bayern münchen') {
                    $tileAction = 'route';
                    $tileTarget = 'bundesliga';
                }
                if ($tileAction === '' && $tileId === 'bundesliga') {
                    $tileAction = 'route';
                    $tileTarget = 'bundesliga';
                }
                if ($tileAction === 'ai_query' && $tileTarget !== ''
                    && mb_strlen($tileTarget,'UTF-8')<=240) {
                    // Dedicated read-only path for APL tile questions.
                    // Never dispatch dynamic questions as device controls.
                    $helperRoot = iah_get_child_object($instanceId,
                        'iahHelper','Alexa new devices helper');
                    $queryScript = iah_get_child_object($helperRoot,
                        'kiHouseControllerScript','KIHouseController');
                    $log('info','APL.tile.ai.start',['id'=>$tileId,
                        'chars'=>mb_strlen($tileTarget,'UTF-8')]);
                    if ($queryScript <= 0 || !function_exists('IPS_RunScriptWaitEx')) {
                        return $kiAlexaKeepOpen('KI-Abfrage nicht verfügbar.','Fehler',
                            $tileTarget,$iahVoiceHasScreen,'tile_ai',[],$tile['title']??'KI-Ergebnis',
                            'device',0,'unknown',true);
                    }
                    try {
                        $queryCfg=[
                            'catalog_script_id'=>(int)($S['ROOMS_CATALOG']??0),
                            'archive_control_id'=>!empty($tile['useArchive'])
                                || !array_key_exists('useArchive',$tile)
                                ? (int)($propsEarly['KIArchiveControlId']??0) : 0,
                            'api_key'=>(string)($propsEarly['KIIntentApiKey']??''),
                            'model'=>(string)($propsEarly['KIModelSelection']??'gpt-6-luna'),
                            'adaptive_analysis'=>(bool)($propsEarly['KIAdaptiveAnalysisEnabled']??true),
                            'house_memory'=>(bool)($propsEarly['KIHouseMemoryEnabled']??true),
                            'memory_archive_control_id'=>(int)($propsEarly['KIArchiveControlId']??0),
                            'max_words'=>(int)($propsEarly['HomeAgentVoiceMaxWords']??60),
                            'timeout_seconds'=>(int)($propsEarly['HomeAgentVoiceTimeoutSeconds']??6),
                            'device_diagnostics'=>(bool)($propsEarly['KIDetailedQueryDiagnostics']??true),
                            'allow_writes'=>false,'ki_cost_instance_id'=>$instanceId,
                            'tile_display'=>true
                        ];
                        $queryJson=IPS_RunScriptWaitEx($queryScript,[
                            'kiCatalogText'=>$tileTarget,
                            'kiCatalogConfigJson'=>json_encode($queryCfg,JSON_UNESCAPED_UNICODE
                                |JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)
                        ]);
                        $queryPayload=is_string($queryJson)?trim($queryJson):'';
                        $queryPayload=ltrim($queryPayload,chr(239).chr(187).chr(191));
                        $queryResult=$queryPayload!==''?json_decode($queryPayload,true):null;
                        $queryDecodeError=json_last_error_msg();
                        if(is_array($queryResult)&&!empty($queryResult['handled'])
                            &&trim((string)($queryResult['answer']??''))!=='') {
                            $log('info','APL.tile.ai.success',['id'=>$tileId,
                                'icon'=>(string)($queryResult['displayIcon']??'device')]);
                            $tileLayout=(string)($tile['resultLayout']??'auto');
                            if(!in_array($tileLayout,['auto','text','status'],true))$tileLayout='auto';
                            $fixedIcon=($tile['resultIconMode']??'ai')==='tile'?(string)($tile['icon']??''):'';
                            $resultTitle=trim((string)($tile['resultTitle']??''));
                            return $kiAlexaKeepOpen(
                                (string)$queryResult['answer'],'Beantwortet',$tileTarget,
                                $iahVoiceHasScreen,'tile_ai',
                                (array)($queryResult['displayRows']??[]),
                                $resultTitle!=='' ? $resultTitle :
                                    (string)($queryResult['displayTitle']??($tile['title']??'KI-Ergebnis')),
                                (string)($queryResult['displayIcon']??'device'),0,
                                (string)($queryResult['displayStatus']??'unknown'),true,
                                $tileLayout,($tile['resultStatusMode']??'auto')!=='off',
                                $fixedIcon,(bool)($tile['speakAnswer']??true));
                        }
                        // Do not log question text, model response, token or sensor data.
                        $reason=is_array($queryResult) ? (string)($queryResult['error']??'unhandled') :
                            ($queryPayload===''?'empty_script_output':'invalid_json');
                        // Classify without copying any returned text, API keys,
                        // user questions or local paths to the log.
                        $outputKind='unknown';
                        $phpErrorClass='none';
                        $phpFile='';
                        $phpLine=0;
                        if ($queryPayload==='') {
                            $outputKind='empty';
                        } elseif (preg_match('/\\b(?:Parse error|syntax error|Fatal error|Uncaught|Compile Error)\\b/i',$queryPayload)) {
                            $outputKind='php_error';
                            $phpErrorClass=preg_match('/Parse error|syntax error/i',$queryPayload)
                                ? 'parse' : (preg_match('/Uncaught/i',$queryPayload)?'uncaught':'fatal');
                        } elseif (preg_match('/\\b(?:Warning|Notice|Deprecated|Recoverable fatal error)\\s*:/i',$queryPayload)) {
                            $outputKind='php_warning';
                            $phpErrorClass=preg_match('/Deprecated/i',$queryPayload)?'deprecated'
                                :(preg_match('/Notice/i',$queryPayload)?'notice':'warning');
                        } elseif (preg_match('/^\\s*</', $queryPayload)) {
                            $outputKind='html';
                        } elseif (json_last_error()===JSON_ERROR_NONE) {
                            $outputKind='valid_json';
                        } elseif (preg_match('/^[\\[{]/',$queryPayload)) {
                            $outputKind='malformed_json';
                        } else {
                            $outputKind='unexpected_text';
                        }
                        if ($outputKind==='php_error' || $outputKind==='php_warning') {
                            if (preg_match('~(?:in|thrown in)\\s+([^\\r\\n]+?\\.php)\\s+(?:on\\s+)?line\\s+(\\d{1,7})~i',
                                $queryPayload,$phpLocation)) {
                                $phpFile=preg_replace('/[^A-Za-z0-9_.-]/','',
                                    basename(str_replace('\\\\','/',$phpLocation[1])))??'';
                                $phpLine=(int)$phpLocation[2];
                            }
                        }
                        $log('warn','APL.tile.ai.no_result',[
                            'id'=>$tileId,'reason'=>mb_substr($reason,0,80,'UTF-8'),
                            'outputKind'=>$outputKind,'phpErrorClass'=>$phpErrorClass,
                            'phpFile'=>$phpFile,'phpLine'=>$phpLine,
                            'outputType'=>get_debug_type($queryJson),
                            'outputLength'=>strlen($queryPayload),
                            'decodeError'=>is_array($queryResult)?'none':$queryDecodeError,
                            'catalogId'=>(int)($queryCfg['catalog_script_id']??0),
                            'queryScriptId'=>$queryScript
                        ]);
                    } catch (Throwable $err) {
                        $log('warn','APL.tile.ai.failed',['id'=>$tileId,
                            'type'=>get_class($err)]);
                    }
                    // One generic failure path for every freely configured
                    // question. Topic-specific providers supply their own
                    // answer, display icon and status when available.
                    return $kiAlexaKeepOpen('Für diese Frage liegt derzeit keine verwertbare Antwort vor.',
                        'Fehler',$tileTarget,$iahVoiceHasScreen,'tile_ai',[],
                        (string)($tile['title']??'KI-Ergebnis'),'device',0,'unknown',true);
                }
                if ($tileAction === 'route' && preg_match('/^[a-z0-9_-]{1,64}$/', $tileTarget)) {
                    $__route = $tileTarget;
                    $log('info','APL.tile.route', ['id'=>$tileId,'route'=>$tileTarget]);
                } else {
                    $log('info','APL.tile.unhandled', ['id'=>$tileId,'action'=>$tileAction]);
                }
                break;
            }
        }

        // IAH_APL_TILE_ROUTE_V7_END

        // IAH_EXTERNAL_ROUTE_V1_BEGIN
        // APL tiles and voice priority can set a bare external page key after
        // the earlier legacy selection. Resolve it only after all overrides.
        $iahRouteKey = strtolower(trim((string)($__route ?? '')));
        if ($iahRouteKey !== '' && !in_array($iahRouteKey, [
            'main','main_home','main_launch','heizung','jalousie','licht','lueftung',
            'geraete','bewaesserung','bundesliga','settings','einstellungen','test','kacheltest','external'
        ], true) && !isset($rendererDomainMap[$iahRouteKey])
            && is_array($externalPages[$iahRouteKey] ?? null)) {
            $selected = $iahRouteKey;
            $__route = 'external';
        }
        // IAH_EXTERNAL_ROUTE_V1_END
        // IAH_GENERAL_ROUTE_BEGIN
        if(isset($iahGeneralTarget)){
            $selected=null;
            $navForce=true;
            $__route=match($iahGeneralTarget){'home'=>'main_launch','tile'=>'kacheltest','webfront'=>'external'};
            if($iahGeneralTarget==='webfront'){
                $selected='webfront';
                $externalPages[$selected]=['title'=>'WebFront','pageKey'=>'webfront'];
                if(empty($pageMappings[$selected]['value'])){
                    $start=trim((string)($V['StartPage']??''));
                    if(!preg_match('/^#[0-9]+$/D',$start))$start=(int)($V['WfcId']??0)>0?'#'.(int)$V['WfcId']:'';
                    $pageMappings[$selected]=['type'=>'external_url','value'=>rtrim($baseUrl,'/').'/'.$start];
                }
            }
        }
        // IAH_GENERAL_ROUTE_END

        // --------- Lazy rooms nur wenn benötigt ---------
        $needsRooms = in_array($__route ?? '', ['main_launch','heizung','jalousie','licht','lueftung','geraete','bewaesserung'], true)
            || (is_string($__route ?? null) && isset($rendererDomainMap[$__route]));
        $rooms = [];
        if ($needsRooms) {
            if (isset($RBUILDER['build_rooms_status']) && is_callable($RBUILDER['build_rooms_status'])) {
                $rooms = $RBUILDER['build_rooms_status']($ROOMS);
            }
        }

        // --------- ROUTE_ALL Call ---------
        if ($__route !== null) {
            // APL override aus Tab-Fallback übernehmen (falls gesetzt)
            $aplArgs = is_array($APL['args']) ? array_values($APL['args']) : [];
            if (isset($GLOBALS['_APL_OVERRIDE'])) {
                $aplArgs[1] = $GLOBALS['_APL_OVERRIDE'][0] ?? ($aplArgs[1] ?? null);
                $aplArgs[2] = $GLOBALS['_APL_OVERRIDE'][1] ?? ($aplArgs[2] ?? null);
            }
            $args1v = $APL['a1'];
            $args2v = $APL['a2'];
            if (isset($GLOBALS['_APL_OVERRIDE'])) {
                $args1v = $GLOBALS['_APL_OVERRIDE'][0] ?? $args1v;
                $args2v = $GLOBALS['_APL_OVERRIDE'][1] ?? $args2v;
            }
            if ($navForce) {
                $aplArgs = [];
                $args1v = '';
                $args2v = '';
            }

            $payload = [
                'route'           => $__route,
                'S'               => [
                    'RENDER_MAIN'         => $S['RENDER_MAIN'],
                    'RENDER_HEIZUNG'      => $S['RENDER_HEIZUNG'],
                    'RENDER_JALOUSIE'     => $S['RENDER_JALOUSIE'],
                    'RENDER_LICHT'        => $S['RENDER_LICHT'],
                    'RENDER_LUEFTUNG'     => $S['RENDER_LUEFTUNG'],
                    'RENDER_GERAETE'      => $S['RENDER_GERAETE'],
                    'RENDER_BEWAESSERUNG' => $S['RENDER_BEWAESSERUNG'],
                    'RENDER_SETTINGS'     => $S['RENDER_SETTINGS'],
                ],
                'V'               => [
                    'AUSSEN_TEMP'   => $V['AUSSEN_TEMP'],
                    'INFORMATION'   => $V['INFORMATION'],
                    'MELDUNGEN'     => $V['MELDUNGEN'],
                    'DOMAIN_FLAG'   => $V['DOMAIN_FLAG'],
                    'SKILL_ACTIVE'  => $V['SKILL_ACTIVE'],
                    'Passwort'      => $V['Passwort'],
                    'TileTestEnabled' => (bool)($V['TileTestEnabled'] ?? true),
                    'TileTestVisualizationId' => (int)($V['TileTestVisualizationId'] ?? 0),
                    'StartPage'     => $V['StartPage'],
                    'WfcId'         => $V['WfcId'],
                    'EnergiePageId' => $V['EnergiePageId'],
                    'KameraPageId'  => $V['KameraPageId'],
                    'pageMappings'  => $pageMappings,
                    'InstanceID'    => $instanceId,
                    'externalKey'   => $selected ?? null,
                ],
                'rooms'           => $rooms,
                'ROOMS'           => $ROOMS,
                'ACTIONS_ENABLED' => $ACTIONS_ENABLED,
                'args1v'          => $args1v,
                'args2v'          => $args2v,
                'args3v'          => $APL['a3'],
                'aplSupported'    => (bool)($aplSupported ?? false),
                'htmlSupported'   => $iahHtmlSupport ?? null,
                'htmlDeviceKey'   => $iahHtmlDeviceKey ?? '',
                'action'          => (string)($action ?? ''),
                'device'          => (string)($device ?? ''),
                'room'            => (string)($room ?? ''),
                'object'          => (string)($object ?? ''),
                'alles'           => (string)($alles ?? ''),
                'number'          => $number,
                'prozent'         => $prozent,
                'power'           => $power,
                'aplArgs'         => $aplArgs,
                'skillActive'     => (bool)GetValueBoolean($V['SKILL_ACTIVE']),
                'alexaKey'        => (string)$alexaKey,
                'alexa'           => (string)$alexa,
                'baseUrl'         => (string)$baseUrl,
                'source'          => (string)$source,
                'token'           => (string)$token,
                'room_raw'        => (string)$room_raw,
                'szene'           => (string)$szene,
                'CFG'             => $CFG,
                'rendererDomains' => array_values($rendererDomainMap),
                'externalPages'   => $externalPages,
            ];

            // IAH_EXTERNAL_RENDER_RESULT_V1_BEGIN
            $iahRenderFailure = '';
            $res = null;
            try {
                $iahRenderOutput = IPS_RunScriptWaitEx($S['ROUTE_ALL'], ['payload'=>json_encode($payload, $JSON)]);
                if (!is_string($iahRenderOutput) || trim($iahRenderOutput) === '') {
                    $iahRenderFailure = 'empty_or_nonstring_result';
                } else {
                    $res = json_decode($iahRenderOutput, true);
                    if (!is_array($res)) $iahRenderFailure = 'invalid_json_result';
                }
            } catch (Throwable $e) {
                $iahRenderFailure = 'renderer_script_exception';
            }
            if (!is_array($res) || empty($res['ok'])) {
                // Log only a controlled reason, never raw renderer output, URLs or credentials.
                if ($iahRenderFailure === '') {
                    $iahRenderError = is_string($res['err'] ?? null) ? $res['err'] : '';
                    $iahRenderFailure = match ($iahRenderError) {
                        'missing external config' => 'missing_external_config',
                        'missing page mapping' => 'missing_page_mapping',
                        'invalid payload' => 'invalid_payload',
                        'render_main failed' => 'render_main_failed',
                        'internal renderer error' => 'internal_renderer_error',
                        default => str_starts_with($iahRenderError, 'unknown route: ')
                            ? 'unknown_route' : 'renderer_not_ok'
                    };
                }
                $iahSafeRoute = static fn(string $key): string =>
                    preg_match('/^[a-z0-9_-]{1,64}$/D', $key) ? $key : 'unknown';
                $iahExternalKey = $__route === 'external' ? (string)($selected ?? '') : '';
                IPS_LogMessage('Alexa', 'Render.error '.json_encode([
                    'route'=>$iahSafeRoute((string)$__route),
                    'externalKey'=>$iahExternalKey === '' ? '' : $iahSafeRoute($iahExternalKey),
                    'reason'=>$iahRenderFailure
                ], $JSON));
                // IAH_LAST_ALEXA_RENDER_ERROR_BEGIN
                if (isset($iahLastOutcome)) $iahLastOutcome((string)$__route, 'Fehler beim Rendern.', 'Fehler');
                // IAH_LAST_ALEXA_RENDER_ERROR_END
                return TellResponse::CreatePlainText('Fehler beim Rendern.');
            }
            // IAH_EXTERNAL_RENDER_RESULT_V1_END
            // Nur ERFOLGREICHE Bildschirm-Navigation als aktuellen Gerätekontext speichern.
            $iahVoiceRouter([
                'op'=>'complete','deviceId'=>$iahVoiceDeviceId,'route'=>(string)$__route,
                'source'=>$iahVoiceIsNavigation ? 'voice_navigation'
                    : ($iahVoiceIsAplEvent ? 'apl_navigation' : 'classic_navigation'),
                'screen'=>$iahVoiceHasScreen
            ]);

            if (array_key_exists('setDomainFlag', (array)($res['flags'] ?? []))) {
                $val = $res['flags']['setDomainFlag'];
                if ($val === '') { SetValueString($V['DOMAIN_FLAG'], ""); }
                elseif (is_string($val)) { SetValueString($V['DOMAIN_FLAG'], $val); }
            }
            if (array_key_exists('setSkillActive', (array)($res['flags'] ?? []))) {
                $s = $res['flags']['setSkillActive'];
                if ($s === true)  { SetValueBoolean($V['SKILL_ACTIVE'], true); }
                if ($s === false) { SetValueBoolean($V['SKILL_ACTIVE'], false); }
            }

            $data       = (array)$res['data'];
            $tokenApl   = (string)($res['aplToken'] ?? 'hv-main');
            $endSession = !empty($data['endSession']);
            $speech     = (string)($data['speech'] ?? '');
            // IAH_LAST_ALEXA_RENDER_BEGIN
            if (isset($iahLastOutcome)) $iahLastOutcome((string)$__route, $speech, 'Verarbeitet');
            // IAH_LAST_ALEXA_RENDER_END
            $reprompt   = (string)($data['reprompt'] ?? '');
            $r = $endSession
                ? TellResponse::CreatePlainText($speech)
                : AskResponse::CreatePlainText($speech)->SetRepromptPlainText($reprompt);
            // IAH_TILE_VOICE_RESPONSE_BEGIN
            // Nach einer Sprachaktion niemals APL.RenderDocument schicken,
            // solange auf genau diesem Echo die HTML-Seite aktiv ist.
            // Explizite "Zurueck"/"Ende"/Kamera/Energie-Navigation bleibt alt.
            if ($iahHtmlPreserve && $iahHtmlDeviceKey !== ''
                && !in_array((string)$__route,
                    ['main_launch','external','test','kacheltest'], true)
                && !$endSession) {
                $r->AddDirective([
                    'type'=>'Alexa.Presentation.HTML.HandleMessage',
                    'message'=>[
                        'type'=>'iah_tile_voice',
                        'changed'=>'true'
                    ]
                ]);
                IPS_LogMessage('Alexa', 'TileVoice.preserve voice_result');
                return iah_tile_quiet_html_response($r,
                    (bool)($propsEarly['TileQuietNoFollowup'] ?? false)
                    && $speech === '');

            }
            // IAH_TILE_VOICE_RESPONSE_END
            $makeCard($r, $data['card'] ?? []);
            $applyApl($r, $data['apl'] ?? [], $tokenApl);

            if (!empty($data['directives']) && is_array($data['directives'])) {
                foreach ($data['directives'] as $d) {
                    $r->AddDirective($d);
                }
            }
            // Only the opt-in HTML mode may omit Alexa's followup field.
            // Normal APL, question/answer, exit, camera and energy remain unchanged.
            return iah_tile_quiet_html_response($r,
                (bool)($propsEarly['TileQuietNoFollowup'] ?? false)
                && (string)$__route === 'external'
                && $speech === '');

        }


        // --------- Finaler KIIntentParser-Fallback, bevor wir "Wie bitte?" sagen ---------
        if ($__route === null && $shouldCallKiParser && $kiParserOverride === null) {
            // NEU – benutze die originalen Slot-Werte
            $kiInputText = $rawUserText !== '' ? trim((string)$rawUserText) : $rawSlotsToText($rawSlotValues);
            $kiInputText = trim(preg_replace('/\s+/', ' ', (string)$kiInputText));

            // A solitary prompt word is not a house command. Do not spend
            // an OpenAI request on Alexa dialogue scaffolding such as "sagen".
            if ($kiInputText !== '' && !preg_match(
                '/^(?:sagen|sage|bitte|ja|nein|okay|ok)$/iu',$kiInputText)) {
                $invokeKiParser($kiInputText, 'final_fallback');
                if ($kiParserOverride !== null) {
                    $action = (string) ($kiParserOverride['action'] ?? $action);
                    $device = (string) ($kiParserOverride['device'] ?? $device);
                    $room   = (string) ($kiParserOverride['room']   ?? $room);
                    if ($number === null && isset($kiParserOverride['number'])) {
                        $number = $kiParserOverride['number'];
                    }

                    // Außentemperatur über KI (z. B. "wie warm ist es draußen")
                    $AUSSEN_ROOMS_FALLBACK = ['draußen','draussen','außen','aussen'];
                    if ($device === 'heizung'
                        && in_array($room, $AUSSEN_ROOMS_FALLBACK, true)
                        && ($action === '' || $action === 'status')
                        && !empty($V['AUSSEN_TEMP'])) {

                        $text = 'Die Außentemperatur beträgt ' . GetValueFormatted($V['AUSSEN_TEMP']);
                        $img  = 'https://media.istockphoto.com/id/1323823418/de/foto/niedrigwinkelansicht-thermometer-am-blauen-himmel-mit-sonnenschein.jpg?s=612x612&w=0&k=20&c=iFJaAAxJ_chcBz5Bnjy20HSlULU7AWIW16d_bwlB0Ss=';
                        $resetState($V);
                        return AskResponse::CreatePlainText($text)
                            ->SetStandardCard($text, $text, $img, $img)
                            ->SetRepromptPlainText('möchtest du zu Heizung oder zurück? - oder soll ich noch eine Temperatur ansagen?');
                    }

                    // Route grob aus Device ableiten (Standard-Domains)
                    $routeKi = null;
                    if (in_array($device, ['heizung','temperatur'], true)) {
                        $routeKi = 'heizung';
                    } elseif ($device === 'jalousie') {
                        $routeKi = 'jalousie';
                    } elseif ($device === 'licht') {
                        $routeKi = 'licht';
                    } elseif (in_array($device, ['lueftung','lüftung'], true)) {
                        $routeKi = 'lueftung';
                    } elseif (in_array($device, ['geraete','geräte'], true)) {
                        $routeKi = 'geraete';
                    } elseif (in_array($device, ['bewaesserung','bewässerung'], true)) {
                        $routeKi = 'bewaesserung';
                    }

                    if ($routeKi !== null) {
                        // Debug-Variablen aktualisieren
                        $writeRuntimeString($V['ACTION_VAR'] ?? 0, (string)$action);
                        $writeRuntimeString($V['DEVICE_VAR'] ?? 0, (string)$device);
                        $writeRuntimeString($V['ROOM_VAR'] ?? 0, (string)$room);
                        $writeRuntimeString($V['NUMBER_VAR'] ?? 0, $number === null ? '' : (string)$number);

                        // rooms nur für den zweiten Versuch bauen
                        $needsRoomsKi = in_array($routeKi, ['main_launch','heizung','jalousie','licht','lueftung','geraete','bewaesserung'], true);
                        $roomsKi = [];
                        if ($needsRoomsKi) {
                            if (isset($RBUILDER['build_rooms_status']) && is_callable($RBUILDER['build_rooms_status'])) {
                                $roomsKi = $RBUILDER['build_rooms_status']($ROOMS);
                            }
                        }

                        $aplArgsKi = is_array($APL['args']) ? array_values($APL['args']) : [];
                        if (isset($GLOBALS['_APL_OVERRIDE'])) {
                            $aplArgsKi[1] = $GLOBALS['_APL_OVERRIDE'][0] ?? ($aplArgsKi[1] ?? null);
                            $aplArgsKi[2] = $GLOBALS['_APL_OVERRIDE'][1] ?? ($aplArgsKi[2] ?? null);
                        }
                        $args1vKi = $APL['a1'];
                        $args2vKi = $APL['a2'];
                        if (isset($GLOBALS['_APL_OVERRIDE'])) {
                            $args1vKi = $GLOBALS['_APL_OVERRIDE'][0] ?? $args1vKi;
                            $args2vKi = $GLOBALS['_APL_OVERRIDE'][1] ?? $args2vKi;
                        }

                        $payloadKi = [
                            'route'           => $routeKi,
                            'S'               => [
                                'RENDER_MAIN'         => $S['RENDER_MAIN'],
                                'RENDER_HEIZUNG'      => $S['RENDER_HEIZUNG'],
                                'RENDER_JALOUSIE'     => $S['RENDER_JALOUSIE'],
                                'RENDER_LICHT'        => $S['RENDER_LICHT'],
                                'RENDER_LUEFTUNG'     => $S['RENDER_LUEFTUNG'],
                                'RENDER_GERAETE'      => $S['RENDER_GERAETE'],
                                'RENDER_BEWAESSERUNG' => $S['RENDER_BEWAESSERUNG'],
                                'RENDER_SETTINGS'     => $S['RENDER_SETTINGS'],
                            ],
                            'V'               => [
                                'AUSSEN_TEMP'   => $V['AUSSEN_TEMP'],
                                'INFORMATION'   => $V['INFORMATION'],
                                'MELDUNGEN'     => $V['MELDUNGEN'],
                                'DOMAIN_FLAG'   => $V['DOMAIN_FLAG'],
                                'SKILL_ACTIVE'  => $V['SKILL_ACTIVE'],
                                'Passwort'      => $V['Passwort'],
                    'TileTestEnabled' => (bool)($V['TileTestEnabled'] ?? true),
                    'TileTestVisualizationId' => (int)($V['TileTestVisualizationId'] ?? 0),
                                'StartPage'     => $V['StartPage'],
                                'WfcId'         => $V['WfcId'],
                                'EnergiePageId' => $V['EnergiePageId'],
                                'KameraPageId'  => $V['KameraPageId'],
                                'pageMappings'  => $pageMappings,
                                'InstanceID'    => $instanceId,
                                'externalKey'   => $selected ?? null,
                            ],
                            'rooms'           => $roomsKi,
                            'ROOMS'           => $ROOMS,
                            'ACTIONS_ENABLED' => $ACTIONS_ENABLED,
                                'args1v'          => $args1vKi,
                                'args2v'          => $args2vKi,
                                'args3v'          => $APL['a3'],
                            'aplSupported'    => (bool)($aplSupported ?? false),
                'htmlSupported'   => $iahHtmlSupport ?? null,
                'htmlDeviceKey'   => $iahHtmlDeviceKey ?? '',
                            'action'          => (string)($action ?? ''),
                            'device'          => (string)($device ?? ''),
                            'room'            => (string)($room ?? ''),
                            'object'          => (string)($object ?? ''),
                            'alles'           => (string)($alles ?? ''),
                            'number'          => $number,
                            'prozent'         => $prozent,
                            'power'           => $power,
                                'aplArgs'         => $aplArgsKi,
                            'skillActive'     => (bool)GetValueBoolean($V['SKILL_ACTIVE']),
                            'alexaKey'        => (string)$alexaKey,
                            'alexa'           => (string)$alexa,
                            'baseUrl'         => (string)$baseUrl,
                            'source'          => (string)$source,
                            'token'           => (string)$token,
                            'room_raw'        => (string)$room_raw,
                            'szene'           => (string)$szene,
                            'CFG'             => $CFG,
                            'rendererDomains' => array_values($rendererDomainMap),
                            'externalPages'   => $externalPages,
                        ];

                        $resKi = json_decode(IPS_RunScriptWaitEx($S['ROUTE_ALL'], ['payload'=>json_encode($payloadKi, $JSON)]), true);
                        if (is_array($resKi) && !empty($resKi['ok'])) {
                            if (array_key_exists('setDomainFlag', (array)($resKi['flags'] ?? []))) {
                                $val = $resKi['flags']['setDomainFlag'];
                                if ($val === '') { SetValueString($V['DOMAIN_FLAG'], ""); }
                                elseif (is_string($val)) { SetValueString($V['DOMAIN_FLAG'], $val); }
                            }
                            if (array_key_exists('setSkillActive', (array)($resKi['flags'] ?? []))) {
                                $s = $resKi['flags']['setSkillActive'];
                                if ($s === true)  { SetValueBoolean($V['SKILL_ACTIVE'], true); }
                                if ($s === false) { SetValueBoolean($V['SKILL_ACTIVE'], false); }
                            }

                            $dataKi       = (array)$resKi['data'];
                            $tokenAplKi   = (string)($resKi['aplToken'] ?? 'hv-main');
                            $endSessionKi = !empty($dataKi['endSession']);
                            $speechKi     = (string)($dataKi['speech'] ?? '');
                            // IAH_LAST_ALEXA_RENDER_KI_BEGIN
                            if (isset($iahLastOutcome)) $iahLastOutcome('KI-Weiterleitung', $speechKi, 'Verarbeitet');
                            // IAH_LAST_ALEXA_RENDER_KI_END
                            $repromptKi   = (string)($dataKi['reprompt'] ?? '');
                            $rKi = $endSessionKi
                                ? TellResponse::CreatePlainText($speechKi)
                                : AskResponse::CreatePlainText($speechKi)->SetRepromptPlainText($repromptKi);
                            $makeCard($rKi, $dataKi['card'] ?? []);
                            $applyApl($rKi, $dataKi['apl'] ?? [], $tokenAplKi);

                            if (!empty($dataKi['directives']) && is_array($dataKi['directives'])) {
                                foreach ($dataKi['directives'] as $d) {
                                    $rKi->AddDirective($d);
                                }
                            }
                            return $rKi;
                        }
                    }
                }
            }
        }

        // --------- Fallback ---------
        if (($APL['a2'] ?? null) != null) {
            // IAH_LAST_ALEXA_APL_FALLBACK_BEGIN
            if (isset($iahLastOutcome)) $iahLastOutcome('Bildschirm', $APL['a2'] . ' ausgewählt', 'Verarbeitet');
            // IAH_LAST_ALEXA_APL_FALLBACK_END
            return AskResponse::CreatePlainText($APL['a2'] . " ausgewählt")->SetRepromptPlainText('');
        }
        $resetState($V);
        // IAH_LAST_ALEXA_NO_MATCH_BEGIN
        if (isset($iahLastOutcome)) $iahLastOutcome('Sprachbefehl', 'Nicht verstanden.', 'Nicht erkannt');
        return AskResponse::CreatePlainText('Nicht verstanden.')->SetRepromptPlainText('');
        // IAH_LAST_ALEXA_NO_MATCH_END

    } catch (Exception $e) {
        IPS_LogMessage('Alexa', "Fehler: " . $e->getMessage() . "\n" . $e->getTraceAsString());
        // IAH_LAST_ALEXA_EXCEPTION_BEGIN
        if (isset($iahLastOutcome)) $iahLastOutcome('Sprachbefehl', 'Ein Fehler ist aufgetreten! Andreas sagen!', 'Fehler');
        // IAH_LAST_ALEXA_EXCEPTION_END
        return TellResponse::CreatePlainText('Ein Fehler ist aufgetreten! Andreas sagen!');
    } finally {
        // IAH_LAST_ALEXA_SAVE_BEGIN
        if (($iahRuntimeRequestType ?? '') === 'SessionEndedRequest') {
            try {
                $iahSkillVar = (int)($V['SKILL_ACTIVE'] ?? 0);
                if ($iahSkillVar > 0 && GetValueBoolean($iahSkillVar)) SetValueBoolean($iahSkillVar, false);
            } catch (Throwable $ignored) {}
        }
        if (!isset($iahLastInteraction) && in_array($iahRuntimeRequestType ?? '', ['LaunchRequest','SessionEndedRequest'], true)) {
            $iahLastInteraction = ['requestType'=>$iahRuntimeRequestType, 'deviceId'=>$iahVoiceDeviceId ?? '',
                'intent'=>$intentName ?? '', 'route'=>'Skill-Sitzung', 'status'=>'Empfangen', 'logOnly'=>true];
        }
        if (!isset($iahLastInteraction) && !empty($wantsExit)) {
            $iahLastInteraction = ['requestType'=>$iahRuntimeRequestType ?? '', 'intent'=>$intentName ?? '',
                'route'=>'Skill beenden', 'status'=>'Verarbeitet', 'logOnly'=>true];
        }
        if (isset($iahLastInteraction, $iahRuntimeStarted)) {
            $iahLastInteraction['durationMs'] = (int)round((hrtime(true) - $iahRuntimeStarted) / (1000 * 1000));
        }
        if (isset($iahLastInteraction) && $instanceId > 0 && function_exists('IAH_RecordAlexaInteraction')) {
            try {
                IAH_RecordAlexaInteraction($instanceId, json_encode($iahLastInteraction,
                    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
            } catch (Throwable $ignored) {
                // The diagnostic must not affect the response sent to Alexa.
            }
        }
        // IAH_LAST_ALEXA_SAVE_END
        // "Ende" nur bei LOG_LEVEL=debug
        $logEarly('debug', 'Ende');
    }
}
