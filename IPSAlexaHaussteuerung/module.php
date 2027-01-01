<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/FormRefresh.php';
require_once __DIR__.'/src/BlindActionPatch.php';
require_once __DIR__.'/../libs/RoomsCatalogDeviceActions.php';

require_once __DIR__ . '/src/Helpers.php';
require_once __DIR__ . '/src/SymconScriptSource.php';
require_once __DIR__ . '/src/CookingCatalog.php';
require_once __DIR__ . '/src/CookingPresentation.php';
require_once __DIR__ . '/src/CookingAssistant.php';
require_once __DIR__ . '/src/CookingInteractionTrait.php';
require_once __DIR__ . '/src/LogTrait.php';
require_once __DIR__ . '/src/KICostAccounting.php';
require_once __DIR__ . '/src/KICostCurrency.php';
require_once __DIR__ . '/src/AlexaLogBuffer.php';
require_once __DIR__ . '/src/AlexaLogTrait.php';
require_once __DIR__ . '/src/SystemConfigurationManager.php';
require_once __DIR__ . '/src/SystemNavigationEditor.php';
require_once __DIR__ . '/src/VisualNavigationEditorTrait.php';
require_once __DIR__ . '/src/VisualNavigationGroupTrait.php';
require_once __DIR__ . '/src/VoiceRuleEngine.php';
require_once __DIR__ . '/src/VoiceRuleLiteralReader.php';
require_once __DIR__ . '/src/VoiceRuleAiMatcher.php';
require_once __DIR__ . '/src/VoiceRulePreviewForm.php';
if (!class_exists('IAHHouseQuestionContext', false)) {
    require_once __DIR__ . '/src/HouseQuestionContext.php';
}
require_once __DIR__ . '/src/VoiceLegacyMigration.php';
require_once __DIR__ . '/src/HouseMemory.php';
require_once __DIR__ . '/src/HouseMemoryTrait.php';
require_once __DIR__ . '/src/VoiceRuleEditorTrait.php';
require_once __DIR__ . '/src/LastAlexaInteractionTrait.php';
require_once __DIR__ . '/src/AlexaIntentSyncTrait.php';
require_once __DIR__ . '/src/SystemNavigationMigration.php';
require_once __DIR__ . '/src/KICostTrait.php';
require_once __DIR__ . '/src/EchoRemoteTrait.php';
require_once __DIR__ . '/src/MusicTrait.php';
require_once __DIR__ . '/src/WidgetTrait.php';
require_once __DIR__ . '/src/WeatherForecastTrait.php';
require_once __DIR__ . '/src/HomeConnectTrait.php';
require_once __DIR__ . '/src/AnnouncementTrait.php';
require_once __DIR__ . '/src/Router.php';
require_once __DIR__ . '/src/Routes/RouteAll.php';
require_once __DIR__ . '/src/Renderers/RenderMain.php';
require_once __DIR__ . '/src/Renderers/RenderHeizung.php';
require_once __DIR__ . '/src/Renderers/RenderJalousie.php';
require_once __DIR__ . '/src/Renderers/RenderLicht.php';
require_once __DIR__ . '/src/Renderers/RenderLueftung.php';
require_once __DIR__ . '/src/Renderers/RenderGeraete.php';
require_once __DIR__ . '/src/Renderers/RenderBewaesserung.php';
require_once __DIR__ . '/src/Renderers/RenderSettings.php';
require_once __DIR__ . '/src/Renderers/RenderExternal.php';

class IPSAlexaHaussteuerung extends IPSModule
{
    use IAHFormRefresh;
    use IAHCookingInteractionTrait;
    use \IPSAlexaHaussteuerung\LogTrait;
    use \IAHKICost\KICostTrait;
    use \IAHAlexaLog\AlexaLogTrait;
    use IAHVoiceRuleEditorTrait;
    use IAHHouseMemoryTrait;
    use IAHLastAlexaInteractionTrait;
    use IAHAlexaIntentSyncTrait;
    use IAHVisualNavigationEditorTrait;
    use IAHVisualNavigationGroupTrait;
    use IAHEchoRemoteTrait;
    use IAHMusicTrait;
    use IAHWidgetTrait;
    use IAHWeatherForecastTrait;
    use IAHHomeConnectTrait;
    use IAHAnnouncementTrait {
        MessageSink as private handleAnnouncementMessage;
    }

    /** @var bool */
    private $isApplyingChanges = false;

    public function Create()
    {
        parent::Create();
        $this->registerWidgets();

        // Core settings
        // Independent, opt-in Custom Skill AudioPlayer test (not Amazon Music API).
        $this->RegisterPropertyBoolean('OwnAudioEnabled', false);
        $this->RegisterPropertyBoolean('OwnAudioQueueEnabled', true);
        $this->RegisterAttributeString('HausmusikState', '{}');
        $this->RegisterAttributeString('HausmusikDiagnosticLog', '[]');
        $this->RegisterAttributeString('HausmusikHealth', '{}');
        $this->RegisterPropertyString('OwnAudioAllowedHost', '');
        $this->RegisterPropertyString('OwnAudioTestAlias', 'test');
        $this->RegisterPropertyString('OwnAudioStreams', '[]');
        $this->RegisterPropertyBoolean('OwnAudioNavEnabled', false);
        $this->RegisterPropertyString('OwnAudioNavServer', '');
        $this->RegisterPropertyString('OwnAudioNavUser', '');
        $this->RegisterPropertyString('OwnAudioNavPassword', '');
        $this->RegisterPropertyString('OwnAudioNavSigningKey', '');
        foreach (IAHMusicPlex::DEFAULTS as $name=>$value) {
            if (is_bool($value)) $this->RegisterPropertyBoolean($name,$value);
            elseif (is_int($value)) $this->RegisterPropertyInteger($name,$value);
            else $this->RegisterPropertyString($name,$value);
        }
        $this->RegisterPropertyBoolean('OwnAudioEchoTestEnabled', false);
        $this->RegisterPropertyInteger('OwnAudioTestEchoId', 0);
        $this->RegisterPropertyString('OwnAudioTestInvocation', 'haussteuerung');
        $this->RegisterPropertyBoolean('EchoRemoteEnabled', false);
        $this->RegisterPropertyInteger('EchoRemoteDeviceId', 0);
        $this->RegisterPropertyBoolean('EchoRemoteAllDevices', true);
        $this->RegisterAttributeString('EchoRemoteLastResult', 'not_sent');
        $this->RegisterPropertyBoolean('TauernwetterForecastEnabled', true);
        $this->RegisterAttributeString('TauernwetterForecastCache', '{}');
        $this->RegisterTimer('WeatherForecastRefresh', 0, self::timerScript('IAH_RefreshWeatherForecast($_IPS["TARGET"]);'));
        $this->RegisterPropertyBoolean('HomeConnectEnabled', true);
        $this->RegisterPropertyInteger('HomeConnectRootId', 0);
        $this->RegisterAttributeString('HomeConnectDeviceSettings', '{}');
        $this->RegisterAttributeString('HouseholdCatalogManaged', '0');
        $this->RegisterPropertyBoolean('AnnouncementsEnabled', true);
        foreach (['AnnouncementRules'=>'{}', 'AnnouncementState'=>'{}', 'AnnouncementQueue'=>'[]',
            'AnnouncementHistory'=>'[]', 'AnnouncementTemplatesSeen'=>'[]', 'AnnouncementSubscriptions'=>'[]'] as $name=>$value) {
            $this->RegisterAttributeString($name, $value);
        }
        $this->RegisterTimer('AnnouncementDispatch', 0, self::timerScript('IAH_ProcessAnnouncements($_IPS["TARGET"]);'));
        $this->RegisterTimer('AnnouncementRefresh', 0, self::timerScript('IAH_RefreshAnnouncements($_IPS["TARGET"]);'));
        $this->RegisterPropertyString('BaseUrl', '');
        $this->RegisterPropertyString('Source', '');
        $this->RegisterPropertyString('Token', '');
        $this->RegisterPropertyString('Passwort', '');
        $this->RegisterPropertyString('StartPage', '#' . (45 * 1000 + 315));
        $this->RegisterPropertyInteger('WfcId', (45 * 1000 + 315));
        $this->RegisterPropertyString('LOG_LEVEL', 'debug');
        $this->RegisterPropertyString(
            'RendererDomains',
            json_encode($this->rendererDomainDefaults(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        $launchDefaults = $this->launchCatalogDefaults();
        $this->RegisterPropertyString(
            'LaunchCatalog',
            json_encode((array)($launchDefaults['tiles'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        $this->RegisterPropertyString('LaunchTitle', (string) ($launchDefaults['title'] ?? 'HAUS VISUALISIERUNG'));
        $this->RegisterPropertyString(
            'LaunchSubtitleTemplate',
            (string) ($launchDefaults['subtitleTemplate'] ?? 'Raumname: {{alexa}}')
        );
        $this->RegisterPropertyString(
            'LaunchFooterText',
            (string) ($launchDefaults['footerText'] ?? 'Wähle eine Kachel.')
        );
        $this->RegisterPropertyString('LaunchLogo', (string) ($launchDefaults['logo'] ?? 'Logo.png'));
        $this->RegisterPropertyString('LaunchHomeIcon', (string) ($launchDefaults['homeIcon'] ?? 'HomeIcon.png'));
        $this->RegisterPropertyString('LaunchHeaderIcon', (string) ($launchDefaults['headerIcon'] ?? 'Icon.png'));
        $this->RegisterPropertyInteger('SystemConfigScriptId', 0);
        $this->RegisterPropertyBoolean('KIIntentEnabled', true);
        $this->RegisterPropertyBoolean('VoiceRulesAiReadOnlyEnabled', true);
        $this->RegisterPropertyString('KIIntentApiKey', '');
        $this->RegisterPropertyString('KIIntentModel', 'gpt-4.1-mini'); // Altwert: weiterhin für bestehende Konfigurationen gespeichert
        // Neue zentrale Modellauswahl (auch bei bereits installierten Modulen standardmäßig Luna).
        $this->RegisterPropertyString('KIModelSelection', 'gpt-6-luna');
        $this->RegisterPropertyBoolean('KIAdaptiveAnalysisEnabled', true);
        $this->RegisterPropertyBoolean('KIHouseMemoryEnabled', true);
        $this->RegisterAttributeString('KIHouseMemory', '{}');
        $this->RegisterTimer('HouseMemoryRefresh', 0, self::timerScript('IAH_RefreshHouseMemory($_IPS["TARGET"]);'));
        $this->RegisterPropertyString('KIIntentLogChannel', 'Alexa');
        $this->RegisterPropertyInteger('KIIntentRateLimit', 60);
        $this->RegisterPropertyBoolean('HomeAgentVoiceEnabled', false);
        $this->RegisterPropertyBoolean('KIHousePreferAI', true);
        // V3.4.6: Nur noch direkter RoomsCatalog + OpenAI. Alte
        // HomeAgent-MCP-Zugangsdaten werden nicht mehr registriert.
        // Die bisherigen Voice-Flags bleiben fuer Upgrade-Kompatibilitaet.
        $this->RegisterPropertyBoolean('HomeAgentVoiceRouteCommands', false);
        $this->RegisterPropertyInteger('HomeAgentVoiceMaxWords', 20);
        $this->RegisterPropertyInteger('HomeAgentVoiceTimeoutSeconds', 6);
        // Lokale Diagnose bei Hausfragen: Istwerte, Profile und IPS-Variablen-IDs
        // werden NICHT an OpenAI uebertragen, sondern nur in IPS-Logs ausgegeben.
        $this->RegisterPropertyBoolean('KIDetailedQueryDiagnostics', false);
        // Explicit new opt-in: previous installations may still have legacy diagnostics=true.
        $this->RegisterPropertyBoolean('KIFullDeviceDiagnosticsEnabled', false);
        // Nur diese eine Archivinstanz wird fuer KI-Verlaufsfragen benoetigt.
        $this->RegisterPropertyInteger('KIArchiveControlId', 0);
        $this->RegisterPropertyFloat('KICostMonthlyWarningUSD', 5.00); // Historischer Konfigurationswert
        $this->RegisterPropertyFloat('KICostMonthlyWarningEUR', 5.00);
        $this->RegisterPropertyFloat('KICostManualUsdToEur', 0.0);
        $this->RegisterAttributeString('KICostFxData', '');
        $this->RegisterAttributeInteger('KICostNextRateUpdate', 0);
        $this->RegisterPropertyString('KICostPriceTableJson', json_encode(iah_ki_price_table()));
        $this->RegisterPropertyBoolean('OpenAICostSyncEnabled', false);
        $this->RegisterPropertyString('OpenAICostAdminKey', '');
        $this->RegisterPropertyString('OpenAICostSince', '');
        $this->RegisterAttributeString('OpenAICostSnapshot', '');
        $this->RegisterAttributeString('OpenAIAccessSnapshot', '');
        $this->RegisterPropertyBoolean('VoiceRouterStoreTranscript', true);
        $this->RegisterAttributeString('DelayedPageSwitchPayload', '');
        $this->RegisterAttributeString('SystemNavigationEditorNotice', '');
        $this->RegisterAttributeString('LaunchIconDiagnostics', '');
        $this->RegisterAttributeString('CookingCatalog', '{}');
        $this->RegisterAttributeString('CookingChoices', '{}');
        $this->RegisterAttributeString('CookingProgress', '{}');
        $this->RegisterPropertyBoolean('CookingAIEnabled', false);
        $this->RegisterAttributeString('VisualNavNotice', '');
        $this->RegisterAttributeString('VisualNavBackup', '');
        $this->RegisterAttributeString('VisualNavDraft', '');
        $this->RegisterAttributeString('VisualNavDraftPreview', '');
        $this->RegisterAttributeString('VisualNavDiagnosticLog', '[]');
        $this->RegisterAttributeString('VisualNavHistory', '[]');
        $this->RegisterAttributeString('UnifiedPublishPreview', '');
        $this->RegisterAttributeString('UnifiedPublishNotice', '');
        $this->RegisterAttributeString('SystemNavigationPublishPreview', '');
        $this->RegisterAttributeString('VoiceRuleEditorNotice', '');
        $this->RegisterAttributeString('VoiceRulesPublishPreview', '');
        $this->RegisterAttributeString('VoiceRulesDiagnosticJson', '');
        $this->RegisterAttributeString('VoiceRulesDiagnosticTrace', '[]');
        $this->RegisterAttributeString('HouseQuestionContexts', '{}');
        $this->RegisterAttributeString('AlexaIntentSyncPreview', '');
        $this->RegisterTimer('DelayedPageSwitch', 0, self::timerScript('IAH_HandleDelayedPageSwitch($_IPS["TARGET"]);'));
        $this->RegisterTimer('KICostRefresh', 0, self::timerScript(
            'IAH_UpdateKICostExchangeRate($_IPS["TARGET"]); IAH_RefreshKICostDisplay($_IPS["TARGET"]);'));
        $this->RegisterTimer('OpenAICostRefresh', 0, self::timerScript('IAH_RefreshOpenAICosts($_IPS["TARGET"]);'));
        $this->RegisterTimer('AlexaLogRefresh', 0, self::timerScript('IAH_RefreshAlexaLogBuffer($_IPS["TARGET"]);'));

        // Pages
        $this->RegisterPropertyString(
            'PageMappings',
            json_encode($this->pageMappingDefaults(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        // Legacy fallbacks (migrated into PageMappings automatically)
        $this->RegisterPropertyString('EnergiePageId', 'item2124');
        $this->RegisterPropertyString('KameraPageId', 'item9907');

        // Diagnostics payload editor
        $this->RegisterPropertyString('DiagPayload', '{"route":"main_launch","aplSupported":true}');
        // Isolierter Alexa-Kachelvisualisierungstest, WebFront bleibt unveraendert.
        $this->RegisterPropertyBoolean('TileTestEnabled', true);
        // 0 = Visualisierungsauswahl unter /tile/, ansonsten Instanz-ID.
        $this->RegisterPropertyInteger('TileTestVisualizationId', 0);
        // Opt-in: experimenteller localStorage-Ersatz nur bei Alexa Kacheltest.
        $this->RegisterPropertyBoolean('TileTestStorageCompat', true);
        // Real-URL-Bootstrap ist nur bei explizit aktiviertem
        // localStorage-Kompatibilitaetstest aktiv; 'srcdoc' als Vergleich.
        $this->RegisterPropertyString('TileTestBootstrapMode', 'url');
        // Opt-in: nur die eigene Tile-Testvisualisierung automatisch anmelden.
        // Das Passwort bleibt in Symcon-Properties (nicht in GitHub/URLs/Logs).
        $this->RegisterPropertyBoolean('TileAutoLoginEnabled', true);
        $this->RegisterPropertyString('TileAutoLoginPassword', '');
        // Only same Echo device may keep its live HTML document on a voice turn.
        // Existing Alexa routes remain untouched when this mode is disabled.
        $this->RegisterPropertyBoolean('TilePreserveHtmlOnVoice', true);
        $this->RegisterPropertyBoolean('TilePerformanceDiagnostics', true);
        // No heavy server-to-server HTTP probe when starting a Tile test.
        $this->RegisterPropertyBoolean('TileFastBootstrapEnabled', true);
        // Explicit opt-in: HTML.Start without an automatic follow-up microphone.
        // Fallback to the original response when SDK serialization cannot be verified.
        $this->RegisterPropertyBoolean('TileQuietNoFollowup', true);
        // Productive Visu is intentionally a three-field setup. Historical
        // Tile properties remain registered so installations preserve the
        // already proven auto-login/quiet behavior without migration loss.
        $this->RegisterPropertyBoolean('VisuDebugEnabled', false);
        // Dauerhaftes Alexa-Kommando "Test"; das Ziel ist spaeter erweiterbar.
        $this->RegisterPropertyString('AlexaTestTarget', 'kacheltest');

        // Optional status variables (allow linking existing values instead of auto-created ones)
        $this->RegisterPropertyInteger('VarInformation', 0);
        $this->RegisterPropertyInteger('VarMeldungen', 0);
        $this->RegisterPropertyInteger('VarAussenTemp', 0);
        $this->RegisterPropertyInteger('VarHeizraumIst', 0);
        $this->RegisterPropertyInteger('VarOgGangIst', 0);
        $this->RegisterPropertyInteger('VarTechnikIst', 0);

        // WebHook (optional): expose /hook/ipshalexa for Skill endpoint

    }

    public function ApplyChanges()
    {
        $this->isApplyingChanges = true;
        try {
            parent::ApplyChanges();
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            $this->RegisterMessage(0, IPS_KERNELSHUTDOWN);
            $this->EnsureInfrastructure();
            $this->startBackgroundTimers();
        } finally {
            $this->isApplyingChanges = false;
        }
    }

    private function startBackgroundTimers(): void
    {
        if (IPS_GetKernelRunlevel() !== KR_READY) return;
        $this->RefreshAnnouncements();
        $this->configureBackgroundTimers(true);
    }

    private function configureBackgroundTimers(bool $running): void
    {
        $this->configureWidgetTimer($running);
        $this->SetTimerInterval('WeatherForecastRefresh', $running && $this->ReadPropertyBoolean('TauernwetterForecastEnabled') ? 1000 : 0);
        $this->SetTimerInterval('AnnouncementRefresh', $running ? 60 * 1000 : 0);
        $this->SetTimerInterval('KICostRefresh', $running ? 60 * 1000 : 0);
        $official=$running&&$this->ReadPropertyBoolean('OpenAICostSyncEnabled')
            &&trim($this->ReadPropertyString('OpenAICostAdminKey'))!=='';
        $snapshot=json_decode($this->ReadAttributeString('OpenAICostSnapshot'),true);
        $initial=!is_array($snapshot)||($snapshot['signature']??'')!==$this->officialCostSignature();
        $this->SetTimerInterval('OpenAICostRefresh',$official?($initial?5*1000:15*60*1000):0);
        $this->SetTimerInterval('AlexaLogRefresh', $running ? 15 * 1000 : 0);
        $this->SetTimerInterval('HouseMemoryRefresh', $running ? 10 * 60 * 1000 : 0);
        if($running)$this->RefreshHouseMemory();
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($SenderID === 0 && $Message === IPS_KERNELSTARTED) {
            $this->startBackgroundTimers();
            return;
        }
        if ($SenderID === 0 && $Message === IPS_KERNELSHUTDOWN) {
            $this->configureBackgroundTimers(false);
            $this->SetTimerInterval('AnnouncementDispatch', 0);
            $this->SetTimerInterval('DelayedPageSwitch', 0);
            return;
        }
        $this->handleAnnouncementMessage($TimeStamp, $SenderID, $Message, $Data);
        $this->widgetVariableChanged((int)$SenderID,(int)$Message,(array)$Data);
    }

    private static function timerScript(string $command): string
    {
        $prefix = '<?php ';
        $source = $prefix . 'if (IPS_GetKernelRunlevel() === KR_READY && IPS_InstanceExists($_IPS["TARGET"])) { ' . $command . ' }';
        return substr(IAHSymconScriptSource::normalize($source), strlen($prefix));
    }

    /**
     * Ensure categories & runtime variables exist
     */
    private function EnsureInfrastructure(): void
    {
        $root = $this->InstanceID;
        $catSettings = $this->ensureCategory($root, 'Einstellungen', 'iahSettings');
        $catHelper = $this->ensureCategory($root, 'Alexa new devices helper', 'iahHelper');
        $catRenderers = $this->ensureCategory($root, 'Renderers', 'iahRenderers');

        $this->ensureRoomsCatalogTemplate($catSettings);
        $this->ensureActionScript($catRenderers);
        $this->ensureHelperScripts($catHelper);
        $this->ensureRendererScripts($catRenderers);

        $catDiag = $this->ensureCategory($root, 'Diagnose', 'iahDiag');
        $this->EnsureAlexaLogInfrastructure($catDiag);
        $htmlDiag=$this->ensureCategory($catDiag,'Web API for Games – Kamera/Energie','iahExternalHtmlDiag');
        $tileSessions=$this->ensureVar($htmlDiag,'Alexa HTML-Status je Gerät (intern)',
            'iahTileHtmlSessions',VARIABLETYPE_STRING,'','{}');
        IPS_SetHidden($tileSessions,true);
        $this->ensureVar($htmlDiag,'Letzter HTML-Diagnosebericht (JSON)','iahHtmlLast',VARIABLETYPE_STRING,'~TextBox',null);
        $this->ensureVar($htmlDiag,'Letzte 20 HTML-Diagnosen (JSON-Zeilen)','iahHtmlHistory',VARIABLETYPE_STRING,'~TextBox',null);
        $this->ensureVar($htmlDiag,'Letztes Browser-Ereignis (JSON)','iahHtmlBrowserLast',VARIABLETYPE_STRING,'~TextBox',null);
        $this->ensureVar($htmlDiag,'Letzte 100 Browser-Ereignisse (JSON-Zeilen)','iahHtmlBrowserHistory',VARIABLETYPE_STRING,'~TextBox',null);
        // Idempotente Einrichtung: keine separaten Installationsskripte erforderlich.
        $this->ensureExternalHtmlBrowserDiagnostics($catHelper);
        $voiceDiag = $this->ensureCategory($catDiag, 'KI-Sprachrouter und APL-Navigation', 'iahVoiceDiag');
        // Entscheidungen und UI-Kontext pro anonymisiertem Alexa-Gerät.
        $rawVoiceState = $this->ensureVar($voiceDiag, 'Router-Datenspeicher (nicht bearbeiten)', 'iahVoiceState', VARIABLETYPE_STRING, '', null);
        IPS_SetHidden($rawVoiceState, true);
        $this->ensureVar($voiceDiag, 'Letzte Routerentscheidung (JSON)', 'iahVoiceLast', VARIABLETYPE_STRING, '', null);
        $this->ensureVar($voiceDiag, 'Letzte 80 Routerentscheidungen (JSON)', 'iahVoiceHistory', VARIABLETYPE_STRING, '', null);
        $this->ensureVar($voiceDiag, 'Routingzähler (JSON)', 'iahVoiceCounters', VARIABLETYPE_STRING, '', null);
        $this->ensureVar($voiceDiag, 'Alexa-UI-Kontext je Gerät (JSON)', 'iahVoiceContexts', VARIABLETYPE_STRING, '', null);

        // Einstellungen toggles (Defaults wie im Original-Flow: aktiv = true)
        $this->ensureVar($catSettings, 'bewaesserung_toggle', 'bewaesserungToggle', VARIABLETYPE_BOOLEAN, '', true);
        $this->ensureVar($catSettings, 'geraete_toggle', 'geraeteToggle', VARIABLETYPE_BOOLEAN, '', true);
        $this->ensureVar($catSettings, 'heizung_stellen', 'heizungStellen', VARIABLETYPE_BOOLEAN, '', true);
        $this->ensureVar($catSettings, 'jalousie_steuern', 'jalousieSteuern', VARIABLETYPE_BOOLEAN, '', true);
        $this->ensureVar($catSettings, 'licht_dimmers', 'lichtDimmers', VARIABLETYPE_BOOLEAN, '', true);
        $this->ensureVar($catSettings, 'licht_switches', 'lichtSwitches', VARIABLETYPE_BOOLEAN, '', true);
        $this->ensureVar($catSettings, 'lueftung_toggle', 'lueftungToggle', VARIABLETYPE_BOOLEAN, '', true);
        $this->ensureVar($catSettings, 'szene_toggle', 'szeneToggle', VARIABLETYPE_BOOLEAN, '', true);

        // This value is derived from the instance settings, not runtime state.
        $wfc = $this->ReadPropertyInteger('WfcId');
        $pageMappings = $this->readPageMappingsProperty();
        $page = $this->findDefaultWfcPageId($pageMappings);
        $wfcParamsId = $this->ensureVar($catSettings, 'WFC PageSwitch Params', 'wfcPageParams', VARIABLETYPE_STRING, '');
        $wfcParams = json_encode(['page' => $page, 'wfc' => $wfc], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($wfcParams) && GetValueString($wfcParamsId) !== $wfcParams) {
            SetValueString($wfcParamsId, $wfcParams);
        }

        // Helper
        $this->ensureVar($catHelper, 'DeviceMapJson', 'deviceMapJson', VARIABLETYPE_STRING, '', null);
        $this->ensureVar($catHelper, 'PendingDeviceId', 'pendingDeviceId', VARIABLETYPE_STRING, '', '');
        $this->ensureVar($catHelper, 'PendingStage', 'pendingStage', VARIABLETYPE_STRING, '', '');

        $diagVars = [
            ['action', 'action'],
            ['device', 'device'],
            ['room', 'room'],
            ['szene', 'szene'],
            ['object', 'object'],
            ['number', 'number'],
            ['prozent', 'prozent'],
            ['alles', 'alles'],
            ['alexa', 'alexa'],
        ];
        foreach ($diagVars as [$ident, $name]) {
            $this->adoptChildToCategory($root, $catDiag, $ident, $name);
            $this->ensureVar($catDiag, $name, $ident, VARIABLETYPE_STRING, '', null);
        }
        $this->ensureLastAlexaInteraction($catDiag);

        // Runtime vars under instance
        $this->ensureVar($root, 'skillActive', 'skillActive', VARIABLETYPE_BOOLEAN, '', false);
        $this->ensureVar($root, 'dumpFile', 'dumpFile', VARIABLETYPE_STRING, '', '');
        $this->ensureVar($root, 'lastVariableDevice', 'lastVarDevice', VARIABLETYPE_STRING, '', '');
        $this->ensureVar($root, 'lastVariableId', 'lastVarId', VARIABLETYPE_STRING, '', '');
        $this->ensureVar($root, 'lastVariableAction', 'lastVarAction', VARIABLETYPE_STRING, '', '');
        $this->ensureVar($root, 'lastVariableValue', 'lastVarValue', VARIABLETYPE_STRING, '', '');
        $this->ensureVar($root, 'log_recent', 'logRecent', VARIABLETYPE_STRING, '', '');
        $this->ensureVar($root, 'domain_flag', 'domainFlag', VARIABLETYPE_STRING, '', '');
        $this->ensureVar($root, 'activeTabState', 'activeTabState', VARIABLETYPE_STRING, '', '');

        $systemConfigurationId = $this->ensureSystemConfigurationScript($catSettings, $catHelper);
        $this->ensureSystemConfigurationStagingScripts($catSettings, $systemConfigurationId);
        $this->EnsureKICostInfrastructure();
        // Hinweis: Die Statusvariablen (Information/Meldungen/Außentemperatur) werden nicht mehr automatisch
        // erstellt. Sie müssen über die Instanzkonfiguration mit bestehenden Variablen verknüpft werden.
    }

    private function ensureCategory(int $parent, string $name, string $ident): int
    {
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        if (!$id) {
            $id = @IPS_GetObjectIDByName($name, $parent);
        }
        if (!$id) {
            $id = IPS_CreateCategory();
        }

        IPS_SetParent($id, $parent);
        IPS_SetName($id, $name);
        IPS_SetIdent($id, $ident);

        return $id;
    }

    private function adoptChildToCategory(int $sourceParent, int $targetParent, string $ident, string $name): void
    {
        if ($sourceParent <= 0 || $targetParent <= 0) {
            return;
        }

        $id = @IPS_GetObjectIDByIdent($ident, $sourceParent);
        if (!$id && $name !== '') {
            $id = @IPS_GetObjectIDByName($name, $sourceParent);
        }

        if ($id && IPS_GetParent($id) !== $targetParent) {
            IPS_SetParent($id, $targetParent);
        }
    }

    private function ensureVar(
        int $parent,
        string $name,
        string $ident,
        int $type,
        string $profile,
        $defaultValue = null
    ): int {
        // 1) adopt existing by ident OR by name
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        if (!$id) {
            $byName = @IPS_GetObjectIDByName($name, $parent);
            if ($byName) {
                $id = $byName;
                IPS_SetIdent($id, $ident);
            }
        }

        // 2) create if still missing
        $created = !$id;
        if ($created) {
            $id = IPS_CreateVariable($type);
            IPS_SetParent($id, $parent);
            IPS_SetName($id, $name);
            IPS_SetIdent($id, $ident);
            if ($profile !== '') {
                @IPS_SetVariableCustomProfile($id, $profile);
            }
        }

        // Defaults are for new variables only. In particular, refreshing the
        // instance must not clear diagnostics or re-enable existing actions.
        if ($created && $defaultValue !== null) {
            switch ($type) {
                case VARIABLETYPE_BOOLEAN:
                    @SetValueBoolean($id, (bool) $defaultValue);
                    break;
                case VARIABLETYPE_INTEGER:
                    @SetValueInteger($id, (int) $defaultValue);
                    break;
                case VARIABLETYPE_FLOAT:
                    @SetValueFloat($id, (float) $defaultValue);
                    break;
                case VARIABLETYPE_STRING:
                    @SetValueString($id, (string) $defaultValue);
                    break;
            }
        }

        return $id;
    }

    private function getObjectIDByIdentOrName(int $parent, string $ident, string $name): int
    {
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        if ($id) {
            return (int) $id;
        }

        $id = @IPS_GetObjectIDByName($name, $parent);
        if ($id) {
            return (int) $id;
        }

        return 0;
    }

    public function GetConfigurationForm()
    {
        $formPath = __DIR__ . '/form.json';
        if (!is_file($formPath)) {
            return json_encode(['elements' => [], 'actions' => []]);
        }

        $content = file_get_contents($formPath);
        $form = json_decode((string) $content, true);
        if (!is_array($form)) {
            $form = ['elements' => [], 'actions' => []];
        }

        if (!isset($form['elements']) || !is_array($form['elements'])) {
            $form['elements'] = [];
        }
        if (!isset($form['actions']) || !is_array($form['actions'])) {
            $form['actions'] = [];
        }

        // Nach abgeschlossener Migration nur noch den produktiven
        // Navigation-Editor anzeigen; keine Einmal-Migrationsassistenten.
        // Legacy-Felder bleiben als Expertenansicht erhalten, statt vier
        // getrennte Haupttabellen anzuzeigen. Werte/Properties bleiben gleich.
        $legacyPanels = [];
        $keptElements = [];
        foreach ($form['elements'] as $element) {
            if (in_array((string)($element['caption'] ?? ''), [
                'Page-Zuordnungen', 'Renderer-Domains', 'Launch-Kacheln'
            ], true) && ($element['type'] ?? '') === 'ExpansionPanel') {
                $legacyPanels[] = $element;
            } else {
                $keptElements[] = $element;
            }
        }
        $form['elements'] = array_merge([$this->buildCookingForm()], $keptElements);
        $visual = $this->buildVisualNavigationForm();
        $visual['items'][] = [
            'type'=>'ExpansionPanel',
            'caption'=>'Experteneinstellungen (bisherige Tabellen)',
            'expanded'=>false,'items'=>$legacyPanels
        ];
        $form['elements'][] = $visual;
        $form['elements'][]=$this->buildVoiceRuleEditorForm();
        $form['elements'][]=$this->buildEchoRemotePanel();
        $form['elements'][] = ['type'=>'Label','caption'=>'Hausmusik: Einstellungen, Musiktests, Diagnose und Kachel in der eigenständigen Hausmusik-Instanz. Alte Werte bleiben bis zur einmaligen Übernahme wirksam.'];
        $form['elements'][]=$this->buildWeatherForecastPanel();
        $form['elements'][]=$this->buildHomeConnectPanel();
        $form['elements'][]=$this->buildAnnouncementPanel();
        $form['elements'][]=$this->widgetForm();
        $form['actions'][]=$this->buildAlexaIntentSyncForm();

        // Keep every configuration section collapsed on initial load, including sections
        // assembled dynamically by traits. Do not change values, actions or callbacks.
        $collapsePanels = static function (array $items) use (&$collapsePanels): array {
            foreach ($items as &$item) {
                if (!is_array($item)) continue;
                if (($item['type'] ?? '') === 'ExpansionPanel') $item['expanded'] = false;
                if (isset($item['items']) && is_array($item['items'])) {
                    $item['items'] = $collapsePanels($item['items']);
                }
            }
            unset($item);
            return $items;
        };
        $form['elements'] = $collapsePanels($form['elements']);
        $form['actions'] = $collapsePanels($form['actions']);

        // Read the installed library on every form load, including local updates.
        $metadataPath = dirname(__DIR__) . '/library.json';
        $metadata = is_readable($metadataPath)
            ? json_decode((string) file_get_contents($metadataPath), true)
            : null;
        $version = trim((string) ($metadata['version'] ?? ''));
        $build = $metadata['build'] ?? null;
        $caption = 'IPSAlexaHaussteuerung'
            . ($version !== '' ? ' · Version ' . $version : '')
            . ' · Build ' . (is_numeric($build) ? (string) $build : 'unbekannt');
        array_unshift($form['elements'], ['type' => 'Label', 'caption' => $caption]);

        return json_encode($this->withFormRefresh($form,'IAH'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // Legacy script entry points: runtime settings now come from the uniquely linked Hausmusik instance.
    public function TestOwnAudioNavidrome(): void
    {
        $this->HausmusikTestConnection();
    }
    public function TestOwnAudioEcho(): void
    {
        $this->HausmusikTestEcho();
    }

    private function readConfigurationArrayFromScript(int $scriptId): ?array
    {
        if ($scriptId <= 0 || !IPS_ScriptExists($scriptId)) {
            return null;
        }
        $path = @IPS_GetScriptFile($scriptId);
        if (!is_string($path) || $path === '' || !is_file($path)) {
            return null;
        }
        try {
            $result = @include $path;
            return is_array($result) ? $result : null;
        } catch (\Throwable $e) {
            return null;
        }
    }


    /**
     * V3.3.4 – Navigation ist zuerst nur ein ENTWURF in SystemConfigurationEdit.
     * RoomsCatalog/PROD und die Renderer werden hier bewusst NIE geaendert.
     */
    private function navigationEditorContext(): array
    {
        $settings = $this->getObjectIDByIdentOrName($this->InstanceID, 'iahSettings', 'Einstellungen');
        $ids = $this->systemConfigurationScriptIds($settings);
        $catalogId = $settings > 0
            ? $this->getObjectIDByIdentOrName($settings, 'roomsCatalog', 'RoomsCatalog') : 0;
        return [
            'ids' => $ids,
            'catalogId' => $catalogId,
            'editSource' => $this->getScriptContent($ids['edit']),
            'edit' => $this->readConfigurationArrayFromScript($ids['edit']),
            'catalogSource' => $this->getScriptContent($catalogId),
            'catalog' => $this->readConfigurationArrayFromScript($catalogId),
        ];
    }

    private function systemNavigationEditorSummary(array $context): string
    {
        $ids = $context['ids'];
        $config = $context['edit'];
        if ($ids['edit'] <= 0 || !is_array($config)) {
            return 'SystemConfigurationEdit fehlt oder ist nicht lesbar. Modulkonfiguration uebernehmen und erneut oeffnen.';
        }
        $nav = $config['navigation'] ?? null;
        if (!is_array($nav)) {
            $scanned = IAHSystemConfigurationManager::inventoryNavigation($context['catalog'] ?? []);
            return sprintf('Noch nicht importiert · %d Tabs aus RoomsCatalog gefunden · %d Hinweise · EDIT #%d',
                count($scanned['entries']), count($scanned['warnings']), $ids['edit']);
        }
        if (($nav['schemaVersion'] ?? null) !== IAHSystemNavigationEditor::SCHEMA) {
            return 'Vorhandener navigation-Bereich hat ein unbekanntes Datenmodell. Keine automatische Aenderung.';
        }
        $items = IAHSystemNavigationEditor::items($config);
        $active = count(array_filter($items, static fn($e): bool => is_array($e) && !empty($e['enabled'])));
        $prod = $this->readConfigurationArrayFromScript((int)($ids['prod'] ?? 0));
        $live = is_array($prod) && ($prod['navigation']['mode'] ?? '') === 'active';
        return sprintf('%d Navigations-Tabs (%d aktiv) · EDIT #%d · %s',
            count($items), $active, $ids['edit'],
            $live ? 'PROD aktiv. Aenderungen ueber die Schaltflaechen unten uebernehmen.' : 'Navigation noch nicht produktiv aktiv.');
    }

    private function buildSystemNavigationEditorForm(): array
    {
        $context = $this->navigationEditorContext();
        $edit = is_array($context['edit']) ? $context['edit'] : [];
        $catalog = is_array($context['catalog']) ? $context['catalog'] : [];
        $rooms = isset($catalog['rooms']) && is_array($catalog['rooms']) ? $catalog['rooms'] : $catalog;
        $roomOptions = [];
        foreach ($rooms as $roomKey => $room) {
            if (!is_array($room)) continue;
            $key = (string) $roomKey;
            if ($key === '') continue;
            $label = (string) ($room['display'] ?? $room['name'] ?? $key);
            $roomOptions[] = ['caption' => $label . ' (' . $key . ')', 'value' => $key];
        }
        if ($roomOptions === []) {
            $roomOptions[] = ['caption' => 'global', 'value' => 'global'];
        }
        $published = $this->readConfigurationArrayFromScript((int)($context['ids']['prod']??0));
        $migrationFinished=is_array($published)
            && ($published['navigation']['mode']??'')==='active';
        $published = $this->readConfigurationArrayFromScript((int)($context['ids']['prod'] ?? 0));
        $objectExists = function_exists('IPS_ObjectExists') ? 'IPS_ObjectExists' : null;
        $rows = IAHSystemNavigationEditor::rows($edit, $published, $objectExists);
        $rowData = [
            'entryKey' => '($SystemNavigationEditRows["entryKey"] ?? "")',
            'revision' => '($SystemNavigationEditRows["revision"] ?? "")',
            'roomKey' => '($SystemNavigationEditRows["roomKey"] ?? "")',
            'domainKey' => '($SystemNavigationEditRows["domainKey"] ?? "")',
            'title' => '($SystemNavigationEditRows["title"] ?? "")',
            'objectId' => '($SystemNavigationEditRows["objectId"] ?? 0)',
            'sortOrder' => '($SystemNavigationEditRows["sortOrder"] ?? 0)',
            'aliases' => '($SystemNavigationEditRows["aliases"] ?? "")',
            'enabled' => '($SystemNavigationEditRows["enabled"] ?? false)',
        ];
        $params = [];
        foreach ($rowData as $key => $expression) {
            $params[] = var_export($key, true) . ' => ' . $expression;
        }
        $onEdit = 'IAH_SaveSystemNavigationTab($id, json_encode(['
            . implode(', ', $params)
            . '], JSON_INVALID_UTF8_SUBSTITUTE));';
        $onCreate = 'IAH_CreateSystemNavigationTab($id, json_encode(['
            . '"roomKey" => $SystemNavNewRoom, '
            . '"domainKey" => $SystemNavNewDomain, '
            . '"title" => $SystemNavNewTitle, '
            . '"objectId" => $SystemNavNewObject, '
            . '"sortOrder" => $SystemNavNewOrder, '
            . '"aliases" => $SystemNavNewAliases, '
            . '"enabled" => $SystemNavNewEnabled'
            . '], JSON_INVALID_UTF8_SUBSTITUTE));';
        $fields = [
            ['name' => 'roomKey', 'caption' => 'Raum', 'width' => '120px',
                'add' => '', 'edit' => ['type' => 'Select', 'options' => $roomOptions]],
            ['name' => 'domainKey', 'caption' => 'Bereich', 'width' => '105px',
                'add' => '', 'edit' => ['type' => 'ValidationTextBox']],
            ['name' => 'tabKey', 'caption' => 'Tab-Key', 'width' => '125px',
                'add' => '', 'save' => false, 'visible' => !$migrationFinished],
            ['name' => 'title', 'caption' => 'Anzeigename', 'width' => '170px',
                'add' => '', 'edit' => ['type' => 'ValidationTextBox']],
            ['name' => 'objectId', 'caption' => 'IPS-Objekt', 'width' => '130px',
                'add' => 0, 'edit' => ['type' => 'SelectObject']],
            ['name' => 'sortOrder', 'caption' => 'Reihenfolge', 'width' => '90px',
                'add' => 100, 'edit' => ['type' => 'NumberSpinner']],
            ['name' => 'aliases', 'caption' => 'Synonyme', 'width' => '185px',
                'add' => '', 'edit' => ['type' => 'ValidationTextBox']],
            ['name' => 'enabled', 'caption' => 'Aktiv', 'width' => '65px',
                'add' => true, 'edit' => ['type' => 'CheckBox']],
            ['name' => 'review', 'caption' => 'Status', 'width' => '125px', 'add' => '', 'save' => false],
            ['name' => 'legacyPath', 'caption' => 'Herkunft', 'width' => '290px',
                'add' => '', 'save' => false, 'visible' => !$migrationFinished],
            ['name' => 'entryKey', 'caption' => 'Interne ID', 'width' => '150px',
                'add' => '', 'save' => false, 'visible' => false],
            ['name' => 'revision', 'caption' => 'Revision', 'width' => '100px',
                'add' => '', 'save' => false, 'visible' => false],
        ];
        $notice = $this->ReadAttributeString('SystemNavigationEditorNotice');
        $hasNavigationDraft = is_array($edit['navigation'] ?? null);
        return [
            'type' => 'ExpansionPanel',
            'caption' => 'Navigation & Tabs',
            'expanded' => false,
            'items' => [
                ['type'=>'Label','caption'=>'Navigation zentral verwalten: '
                    .'SystemConfigurationEdit bearbeiten, mit Vorschau und '
                    .'gesichertem Backup nach PROD uebernehmen. '
                    .'Keine Einmal-Migrationswerkzeuge.'],
                ['type'=>'RowLayout','items'=>[
                    ['type'=>'Button','caption'=>'EDIT NEU LADEN',
                        'onClick'=>'IAH_ReloadSystemNavigationEditor($id);'],
                ]],
                ['type' => 'Label', 'name' => 'SystemNavigationEditorSummary',
                    'caption' => $this->systemNavigationEditorSummary($context)],
                ['type' => 'Label', 'name' => 'SystemNavigationEditorNotice',
                    'caption' => $notice, 'visible' => $notice !== ''],
                ['type'=>'ExpansionPanel','caption'=>'SystemConfiguration-Backups (maximal 5)',
                    'expanded'=>false,'items'=>[
                        ['type'=>'Label','caption'=>'EDIT und PROD teilen sich fuenf Sicherungsstaende. '
                            .'Der neueste steht oben. Aktive Skripte bleiben unveraendert.'],
                        ['type'=>'Button','caption'=>'BACKUPS ANZEIGEN',
                            'onClick'=>'IAH_RefreshSystemConfigurationBackups($id);'],
                        ['type'=>'Button','caption'=>'ALTE BACKUPS AUF MAXIMAL 5 AUFRÄUMEN',
                            'confirm'=>'Alte SystemConfiguration-Sicherungsstände dauerhaft entfernen? '
                                .'Die fünf neuesten bleiben erhalten. EDIT und PROD bleiben unverändert.',
                            'onClick'=>'IAH_PruneSystemConfigurationBackups($id);'],
                        ['type'=>'List','name'=>'SystemBackupRows','caption'=>'Gesicherte Staende (neueste zuerst)',
                            'rowCount'=>5,'add'=>false,'delete'=>false,
                            'loadValuesFromConfiguration'=>false,'values'=>[],
                            'columns'=>[
                                ['name'=>'name','caption'=>'Datum / Uhrzeit · Sicherung','width'=>'auto','save'=>false],
                                ['name'=>'source','caption'=>'Quelle','width'=>'100px','save'=>false],
                                ['name'=>'sha','caption'=>'SHA-256','width'=>'115px','save'=>false]
                            ]]
                    ]],
                ['type' => 'List', 'name' => 'SystemNavigationEditRows',
                    'caption' => 'Navigationsbereiche',
                    'rowCount' => 12, 'loadValuesFromConfiguration' => false,
                    'add' => false, 'delete' => false,
                    'columns' => $fields, 'values' => $rows,
                    'onEdit' => $onEdit,
                ],
                ['type'=>'Label','caption'=>'Navigation in EDIT speichern. '
                    .'Die Prüfung und Freigabe erfolgt zentral über '
                    .'"Änderungen EDIT vor PROD" im Alexa-Modul.'],
                ['type' => 'Label', 'caption' => 'Neuen Navigations-Tab anlegen:'],
                ['type' => 'RowLayout', 'items' => [
                    ['type' => 'Select', 'name' => 'SystemNavNewRoom', 'caption' => 'Raum',
                        'options' => $roomOptions, 'value' => $roomOptions[0]['value']],
                    ['type' => 'ValidationTextBox', 'name' => 'SystemNavNewDomain',
                        'caption' => 'Bereich', 'value' => 'devices'],
                    ['type' => 'ValidationTextBox', 'name' => 'SystemNavNewTitle',
                        'caption' => 'Navigations-Titel', 'value' => ''],
                    ['type' => 'SelectObject', 'name' => 'SystemNavNewObject',
                        'caption' => 'IPS-Objekt-ID', 'value' => 0],
                    ['type' => 'NumberSpinner', 'name' => 'SystemNavNewOrder',
                        'caption' => 'Reihenfolge', 'value' => 100],
                    ['type' => 'ValidationTextBox', 'name' => 'SystemNavNewAliases',
                        'caption' => 'Synonyme (Komma-getrennt)', 'value' => ''],
                    ['type' => 'CheckBox', 'name' => 'SystemNavNewEnabled',
                        'caption' => 'Aktiv', 'value' => true],
                ]],
                ['type' => 'Button', 'name' => 'SystemNavigationAddButton',
                    'caption' => 'TAB IN EDIT ANLEGEN', 'onClick' => $onCreate],
            ],
        ];
    }

    public function SaveSystemNavigationTab(string $payload): void
    {
        $data = json_decode($payload, true);
        if (!is_array($data)) {
            $this->updateSystemNavigationNotice('Ungueltige Navigationsdaten.');
            return;
        }
        $context = $this->navigationEditorContext();
        try {
            if (!is_array($context['edit'])) throw new RuntimeException('EDIT nicht lesbar.');
            $next = IAHSystemNavigationEditor::update($context['edit'], $data);
            $this->saveSystemNavigationEdit($context, $next, 'before_navigation_edit');
            $this->updateSystemNavigationNotice('Navigation in SystemConfigurationEdit gespeichert (noch nicht live).');
            $this->ReloadSystemNavigationEditor();
        } catch (\Throwable $e) {
            $this->updateSystemNavigationNotice('Aenderung abgebrochen: ' . $e->getMessage());
        }
    }

    public function CreateSystemNavigationTab(string $payload): void
    {
        $data = json_decode($payload, true);
        if (!is_array($data)) {
            $this->updateSystemNavigationNotice('Ungueltige Angaben fuer neuen Tab.');
            return;
        }
        $context = $this->navigationEditorContext();
        try {
            if (!is_array($context['edit']) || !is_array($context['catalog'])) {
                throw new RuntimeException('EDIT oder RoomsCatalog nicht lesbar.');
            }
            $rooms = isset($context['catalog']['rooms']) && is_array($context['catalog']['rooms'])
                ? $context['catalog']['rooms'] : $context['catalog'];
            $key = (string) ($data['roomKey'] ?? '');
            if (!isset($rooms[$key]) || !is_array($rooms[$key])) {
                throw new RuntimeException('Raum existiert nicht. Zuerst im RoomsCatalog anlegen.');
            }
            $next = IAHSystemNavigationEditor::create($context['edit'], $data);
            $this->saveSystemNavigationEdit($context, $next, 'before_navigation_create');
            $this->updateSystemNavigationNotice('Neuer Tab in EDIT angelegt (noch nicht live).');
            $this->ReloadSystemNavigationEditor();
        } catch (\Throwable $e) {
            $this->updateSystemNavigationNotice('Neuer Tab abgebrochen: ' . $e->getMessage());
        }
    }

    /** Explicit cleanup of the existing verified SystemConfiguration backup container. */
    public function PruneSystemConfigurationBackups(): void
    {
        try {
            $ctx=$this->navigationEditorContext();
            $backupId=(int)($ctx['ids']['backup']??0);
            if($backupId<=0 || !IPS_ScriptExists($backupId))
                throw new \RuntimeException('SystemConfiguration_Backup fehlt.');
            $original=$this->getScriptContent($backupId);
            $backup=$this->readConfigurationArrayFromScript($backupId);
            if(!is_array($backup)||!is_array($backup['snapshots']??null))
                throw new \RuntimeException('SystemConfiguration_Backup ist nicht lesbar.');
            $before=count($backup['snapshots']);
            $backup['snapshots']=$this->normalizeSystemBackupSnapshots($backup['snapshots']);
            $new=IAHSystemNavigationEditor::encode($backup);
            if($new!==$original){
                IPS_SetScriptContent($backupId,$new);
                if($this->getScriptContent($backupId)!==$new){
                    IPS_SetScriptContent($backupId,$original);
                    throw new \RuntimeException('Schreibprüfung fehlgeschlagen; Backup wiederhergestellt.');
                }
            }
            $message='SystemConfiguration-Backups: vorher '.$before.', jetzt '
                .count($backup['snapshots']).'. EDIT und PROD unveraendert.';
            $this->RefreshSystemConfigurationBackups();
        }catch(\Throwable $error){
            $message='SystemConfiguration-Backup-Aufraeumen: '.$error->getMessage();
        }
        IPS_LogMessage('Alexa',$message);
        echo $message;
    }

    /** Explicit on-demand backup list; do not parse the backup during form load. */
    public function RefreshSystemConfigurationBackups(): void
    {
        try {
            $ctx=$this->navigationEditorContext();
            $ids=$ctx['ids']??[];
            $backup=$this->readConfigurationArrayFromScript((int)($ids['backup']??0));
            $rows=[];
            foreach(array_reverse((array)($backup['snapshots']??[])) as $snapshot){
                if(!is_array($snapshot))continue;
                $id=(int)($snapshot['sourceScriptId']??0);
                $source=$id===(int)($ids['prod']??0)?'PROD':
                    ($id===(int)($ids['edit']??0)?'EDIT':'Skript #'.$id);
                $label=(string)($snapshot['name']??'');
                if($label===''){
                    $stamp=strtotime((string)($snapshot['createdAt']??''))?:0;
                    $label=($stamp>0?date('Y-m-d_H-i-s',$stamp):'Datum unbekannt')
                        .' SystemConfiguration_'.$source.'_Backup_'
                        .(string)($snapshot['reason']??'Legacy');
                }
                $rows[]=['name'=>$label,'source'=>$source,
                    'sha'=>substr((string)($snapshot['sha256']??''),0,12)];
            }
            $this->UpdateFormField('SystemBackupRows','values',
                json_encode(array_slice($rows,0,5),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
        }catch(\Throwable $error){
            $this->UpdateFormField('SystemBackupRows','values','[]');
            IPS_LogMessage('Alexa','SystemConfiguration-Backup-Liste: '.$error->getMessage());
        }
    }

    public function ReloadSystemNavigationEditor(): void
    {
        $context = $this->navigationEditorContext();
        $published = $this->readConfigurationArrayFromScript((int)($context['ids']['prod'] ?? 0));
        $objectExists = function_exists('IPS_ObjectExists') ? 'IPS_ObjectExists' : null;
        $rows = IAHSystemNavigationEditor::rows($context['edit'] ?? [], $published, $objectExists);
        $this->UpdateFormField('SystemNavigationEditRows', 'values', json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        $this->UpdateFormField('SystemNavigationEditorSummary', 'caption', $this->systemNavigationEditorSummary($context));
    }

    private function updateSystemNavigationNotice(string $message): void
    {
        $this->WriteAttributeString('SystemNavigationEditorNotice', $message);
        $this->UpdateFormField('SystemNavigationEditorNotice', 'caption', $message);
        $this->UpdateFormField('SystemNavigationEditorNotice', 'visible', true);
        echo $message;
    }

    /**
     * Jeder EDIT-Schreibvorgang: Original-PHP-Array sichern, dann schreiben,
     * danach verifizieren. Kein PROD- und RoomsCatalog-Schreibzugriff.
     */
    private function saveSystemNavigationEdit(array $context, array $next, string $reason): void
    {
        $ids = $context['ids'];
        $editId = (int) $ids['edit'];
        $backupId = (int) $ids['backup'];
        $raw = $context['editSource'];
        if ($editId <= 0 || $backupId <= 0 || !is_string($raw)
            || !IAHSystemNavigationEditor::isLiteralArraySource($raw)
            || !IPS_ScriptExists($editId) || !IPS_ScriptExists($backupId)
            || $raw !== $this->getScriptContent($editId)) {
            throw new RuntimeException('EDIT/Backup ungueltig oder EDIT wurde zwischenzeitlich geaendert.');
        }
        if (!is_array($context['edit']) || ($next === $context['edit'])) {
            return;
        }
        $backup = $this->readConfigurationArrayFromScript($backupId);
        if (!is_array($backup) || !is_array($backup['snapshots'] ?? null)
            || $backup['snapshots'] === []) {
            throw new RuntimeException('Sicherungsformat ungueltig. Keine Aenderung geschrieben.');
        }
        $prevHash = hash('sha256', $raw);
        $snapshots = $backup['snapshots'];
        $last = end($snapshots);
        if (($last['sha256'] ?? '') !== $prevHash) {
            $snapshots[] = [
                'name' => date('Y-m-d_H-i-s').' SystemConfigurationEdit_Backup_'.$reason,
                'createdAt' => date('c'),
                'reason' => $reason,
                'sourceScriptId' => $editId,
                'sha256' => $prevHash,
                'phpSource' => $raw,
            ];
        }
        // Five-slot rolling history across PROD and EDIT. The oldest is
        // replaced on the sixth write; the active scripts are untouched.
        $backup['snapshots'] = $this->normalizeSystemBackupSnapshots($snapshots);
        $backupSource = IAHSystemNavigationEditor::encode($backup);
        IPS_SetScriptContent($backupId, $backupSource);
        if ($this->getScriptContent($backupId) !== $backupSource) {
            throw new RuntimeException('Backup konnte nicht verifiziert werden. EDIT bleibt unveraendert.');
        }
        $nextSource = IAHSystemNavigationEditor::encode($next);
        try {
            IPS_SetScriptContent($editId, $nextSource);
            if ($this->getScriptContent($editId) !== $nextSource) {
                throw new RuntimeException('EDIT konnte nicht verifiziert werden.');
            }
        } catch (\Throwable $e) {
            IPS_SetScriptContent($editId, $raw);
            throw $e;
        }
    }


    /**
     * Ongoing navigation publishing after completed V3.3 migration.
     * Independent of the one-off migration receipt; the EDIT, PROD and
     * RoomsCatalog sources are protected by a fresh 10-minute hash preview.
     */
    private function navigationPublishContext(): array
    {
        $ctx=$this->navigationEditorContext();
        $prodId=(int)($ctx['ids']['prod']??0);
        $ctx['prodSource']=$this->getScriptContent($prodId);
        $ctx['prod']=$this->readConfigurationArrayFromScript($prodId);
        return $ctx;
    }

    private function navigationPublishPlan(array $ctx): array
    {
        $ids=$ctx['ids']??[];
        $prodId=(int)($ids['prod']??0);
        $editId=(int)($ids['edit']??0);
        $backupId=(int)($ids['backup']??0);
        $catalogId=(int)($ctx['catalogId']??0);
        if($prodId<=0 || $editId<=0 || $backupId<=0 || $catalogId<=0
            || count(array_unique([$prodId,$editId,$backupId,$catalogId]))!==4
            || !IPS_ScriptExists($prodId) || !IPS_ScriptExists($editId)
            || !IPS_ScriptExists($backupId) || !IPS_ScriptExists($catalogId)
            || !is_array($ctx['prod']??null) || !is_array($ctx['edit']??null)
            || !is_array($ctx['catalog']??null))
            throw new \RuntimeException('SystemConfiguration/RoomsCatalog-Skripte nicht vorhanden oder ungueltig.');
        foreach(['prodSource','editSource','catalogSource'] as $field) {
            if(!is_string($ctx[$field]??null)
                || !IAHSystemNavigationEditor::isLiteralArraySource($ctx[$field]))
                throw new \RuntimeException('Dynamisches PHP in Konfiguration; keine Uebernahme.');
        }
        if(($ctx['prod']['navigation']['mode']??'')!=='active')
            throw new \RuntimeException('Produktive Navigation ist nicht aktiv. '
                .'Aus Sicherheitsgruenden keine automatische Migration.');
        $exists=static fn(int $id):bool=>function_exists('IPS_ObjectExists')
            ? IPS_ObjectExists($id):true;
        return IAHSystemNavigationMigration::updatedProductive(
            $ctx['prod'],$ctx['edit'],$ctx['catalog'],$exists);
    }

    /** Reuse the existing SystemConfiguration_Backup container, keep five entries. */
    private function normalizeSystemBackupSnapshots(array $snapshots): array
    {
        foreach($snapshots as &$snapshot){
            if(!is_array($snapshot))continue;
            if(!isset($snapshot['name']) || !is_string($snapshot['name'])
                || $snapshot['name']===''){
                $timestamp=strtotime((string)($snapshot['createdAt']??''))?:0;
                $prefix=$timestamp>0?date('Y-m-d_H-i-s',$timestamp):'0000-00-00_00-00-00';
                $source=(int)($snapshot['sourceScriptId']??0);
                $snapshot['name']=$prefix.' SystemConfiguration_Backup_'
                    .($source>0?'Script'.$source.'_':'')
                    .(string)($snapshot['reason']??'Legacy');
            }
        }
        unset($snapshot);
        return array_values(array_slice($snapshots,-5));
    }

    /** Append one verified backup snapshot (maximum five). */
    private function appendNavigationBackup(int $scriptId,int $sourceId,string $source,string $reason): void
    {
        $backup=$this->readConfigurationArrayFromScript($scriptId);
        if(!is_array($backup) || !is_array($backup['snapshots']??null))
            throw new \RuntimeException('SystemConfiguration_Backup fehlt oder ist ungueltig.');
        $backup['snapshots'][]=[
            'name'=>date('Y-m-d_H-i-s').' SystemConfiguration_PROD_Backup_'.$reason,
            'createdAt'=>date('c'), 'reason'=>$reason,
            'sourceScriptId'=>$sourceId,
            'sha256'=>hash('sha256',$source),'phpSource'=>$source
        ];
        $backup['snapshots']=$this->normalizeSystemBackupSnapshots($backup['snapshots']);
        $backupSource=IAHSystemNavigationEditor::encode($backup);
        IPS_SetScriptContent($scriptId,$backupSource);
        if($this->getScriptContent($scriptId)!==$backupSource)
            throw new \RuntimeException('SystemConfiguration_Backup nicht verifiziert.');
    }

    public function PreviewSystemNavigationUpdate(): void
    {
        $this->WriteAttributeString('SystemNavigationPublishPreview','');
        try {
            $ctx=$this->navigationPublishContext();
            $plan=$this->navigationPublishPlan($ctx);
            $hashes=[];
            foreach(['prodHash'=>'prodSource','editHash'=>'editSource',
                'roomsHash'=>'catalogSource'] as $hash=>$field)
                $hashes[$hash]=hash('sha256',$ctx[$field]);
            $preview=array_merge([
                'time'=>time(),'ids'=>$ctx['ids'],
                'catalogId'=>(int)$ctx['catalogId']],$hashes);
            $this->WriteAttributeString('SystemNavigationPublishPreview',
                json_encode($preview,JSON_THROW_ON_ERROR));
            $this->updateSystemNavigationNotice(sprintf(
                'VORSCHAU OK: %d Navigationseintraege geprueft. '
                .'Bei Freigabe wird nur SystemConfiguration PROD aktualisiert. '
                .'Backup mit verifizierten Originaldaten vor dem Schreiben.',
                count(IAHSystemNavigationEditor::items($plan))));
        } catch(\Throwable $error) {
            $this->updateSystemNavigationNotice('Navigation-Pruefung blockiert: '.$error->getMessage());
        }
    }

    public function PublishSystemNavigationUpdate(): void
    {
        try {
            $preview=json_decode($this->ReadAttributeString('SystemNavigationPublishPreview'),true);
            $ctx=$this->navigationPublishContext();
            if(!is_array($preview) || (int)($preview['time']??0)<time()-600
                || ($preview['ids']??null)!==$ctx['ids']
                || (int)($preview['catalogId']??0)!==(int)$ctx['catalogId'])
                throw new \RuntimeException('Bitte eine neue Navigation-Vorschau pruefen.');
            foreach(['prodHash'=>'prodSource','editHash'=>'editSource',
                'roomsHash'=>'catalogSource'] as $hash=>$field)
                if(!is_string($ctx[$field]??null)
                    || !hash_equals((string)($preview[$hash]??''),
                        hash('sha256',$ctx[$field])))
                    throw new \RuntimeException('SystemConfiguration oder RoomsCatalog seit Vorschau geaendert.');
            $plan=$this->navigationPublishPlan($ctx);
            $source=IAHSystemNavigationEditor::encode($plan);
            if($source===$ctx['prodSource']) {
                $this->WriteAttributeString('SystemNavigationPublishPreview','');
                $this->updateSystemNavigationNotice('PROD-Navigation ist bereits identisch.');
                return;
            }
            $prodId=(int)$ctx['ids']['prod'];
            $editId=(int)$ctx['ids']['edit'];
            $backupId=(int)$ctx['ids']['backup'];
            if($this->getScriptContent($prodId)!==$ctx['prodSource']
                || $this->getScriptContent($editId)!==$ctx['editSource']
                || $this->getScriptContent((int)$ctx['catalogId'])!==$ctx['catalogSource'])
                throw new \RuntimeException('Eine Quelle wurde waehrend der Freigabe geaendert.');
            $this->appendNavigationBackup($backupId,$prodId,$ctx['prodSource'],
                'before_navigation_edit_to_prod');
            if($this->getScriptContent($prodId)!==$ctx['prodSource']
                || $this->getScriptContent($editId)!==$ctx['editSource'])
                throw new \RuntimeException('Eine Quelle wurde seit der Sicherung geaendert.');
            try {
                IPS_SetScriptContent($prodId,$source);
                if($this->getScriptContent($prodId)!==$source)
                    throw new \RuntimeException('PROD-Schreibverifikation fehlgeschlagen.');
            } catch(\Throwable $error) {
                IPS_SetScriptContent($prodId,$ctx['prodSource']);
                if($this->getScriptContent($prodId)!==$ctx['prodSource'])
                    throw new \RuntimeException('PROD-Rollback nicht verifiziert. '
                        .'SystemConfiguration_Backup #'.$backupId.' pruefen.');
                throw $error;
            }
            $this->WriteAttributeString('SystemNavigationPublishPreview','');
            $this->updateSystemNavigationNotice('Navigation aus EDIT nach PROD uebernommen. '
                .'SystemConfiguration-Backup aktualisiert. RoomsCatalog unveraendert.');
        } catch(\Throwable $error) {
            $this->updateSystemNavigationNotice('Navigation nicht freigegeben: '.$error->getMessage());
        }
    }

    /**
     * Button handler from form
     */
    public function TestOpenPage(int $which)
    {
        $V = $this->BuildVars();
        $pageMappings = (array)($V['pageMappings'] ?? []);
        $key = $which === 1 ? 'energie' : 'kamera';
        $page = '';
        if (isset($pageMappings[$key]) && ($pageMappings[$key]['type'] ?? '') === 'wfc_item') {
            $page = (string) ($pageMappings[$key]['value'] ?? '');
        }
        if ($page === '') {
            $legacy = $which === 1
                ? $this->ReadPropertyString('EnergiePageId')
                : $this->ReadPropertyString('KameraPageId');
            $page = trim($legacy);
        }

        $pageWfc=(int)($pageMappings[$key]['wfcId']??0);
        $this->TriggerPageSwitch($page, $pageWfc>0?$pageWfc:(int)$V['WfcId']);
    }

    public function TriggerPageSwitch(string $pageId, int $wfcId): void
    {
        $pageId = trim($pageId);
        if ($pageId === '' || $wfcId <= 0) {
            return;
        }

        $payload = json_encode([
            'page' => $pageId,
            'wfc'  => $wfcId,
        ], JSON_UNESCAPED_SLASHES);

        $this->WriteAttributeString('DelayedPageSwitchPayload', (string) $payload);
        $this->SetTimerInterval('DelayedPageSwitch', 10 * 1000);
    }

    public function HandleDelayedPageSwitch(): void
    {
        $raw = $this->ReadAttributeString('DelayedPageSwitchPayload');
        $data = @json_decode($raw, true);
        $this->SetTimerInterval('DelayedPageSwitch', 0);
        $this->WriteAttributeString('DelayedPageSwitchPayload', '');

        if (!is_array($data)) {
            $this->log('warn', 'DelayedPageSwitch: invalid payload', ['raw' => $raw]);
            return;
        }

        $page = (string) ($data['page'] ?? '');
        $wfc = (int) ($data['wfc'] ?? 0);
        if ($page === '' || $wfc <= 0) {
            $this->log('warn', 'DelayedPageSwitch: missing params', ['data' => $data]);
            return;
        }

        if (!IPS_InstanceExists($wfc)) {
            $this->log('warn', 'DelayedPageSwitch: WFC missing', ['wfc' => $wfc]);
            return;
        }

        try {
            WFC_SwitchPage($wfc, $page);
        } catch (\Throwable $t) {
            $this->log('error', 'DelayedPageSwitch failed', ['msg' => $t->getMessage()]);
        }
    }

    /**
     * Legacy-compatible API
     */
    public function RunRouteAll(string $payloadJson)
    {
        $payload = @json_decode($payloadJson, true);
        if (!is_array($payload)) {
            $payload = [];
        }

        $cfg = $this->BuildConfig();
        $router = new \IPSAlexaHaussteuerung\Router();
        $res = $router->route($payload, $cfg);

        return json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'RunRouteAll':
                if (!is_string($Value)) {
                    $Value = json_encode($Value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
                if (!is_string($Value)) {
                    $Value = '';
                }

                return $this->RunRouteAll($Value);

            case 'ManualRefresh':
                return $this->ManualRefresh();

            default:
                trigger_error('Invalid ident for IPSAlexaHaussteuerung: ' . (string) $Ident, E_USER_NOTICE);
        }

        return null;
    }

    /**
     * Build merged config for Router/Renderers
     */
    private function BuildConfig(): array
    {
        return [
            'V'         => $this->BuildVars(),
            'S'         => $this->BuildScripts(),
            'LOG_LEVEL' => $this->ReadPropertyString('LOG_LEVEL'),
            'rendererDomains' => $this->readRendererDomainsProperty(),
            'launchCatalog' => $this->readLaunchCatalogProperty(),
        ];
    }

    private function BuildVars(): array
    {
        $root = $this->InstanceID;
        $settings = $this->getObjectIDByIdentOrName($root, 'iahSettings', 'Einstellungen');
        $helper = $this->getObjectIDByIdentOrName($root, 'iahHelper', 'Alexa new devices helper');
        $diag    = $this->getObjectIDByIdentOrName($root, 'iahDiag', 'Diagnose');
        if ($diag <= 0) {
            $diag = $root;
        }

        $get = function (int $parent, string $ident) {
            return (int) @IPS_GetObjectIDByIdent($ident, $parent);
        };

        $resolveVar = static function (int $id): int {
            if ($id > 0 && IPS_VariableExists($id)) {
                return $id;
            }

            return 0;
        };

        $deviceMapJsonVar = $get((int) $helper, 'deviceMapJson');

        $pageMappings = $this->readPageMappingsProperty();
        $startPage = $this->deriveStartPage();
        $energieLegacy = $this->legacyPageIdFromMappings(
            $pageMappings,
            'energie',
            $this->ReadPropertyString('EnergiePageId')
        );
        $kameraLegacy = $this->legacyPageIdFromMappings(
            $pageMappings,
            'kamera',
            $this->ReadPropertyString('KameraPageId')
        );

        return [
            'BaseUrl'       => $this->ReadPropertyString('BaseUrl'),
            'TileTestEnabled' => $this->ReadPropertyBoolean('TileTestEnabled'),
            'TileTestVisualizationId' => $this->ReadPropertyInteger('TileTestVisualizationId'),
            'Source'        => $this->ReadPropertyString('Source'),
            'Token'         => $this->ReadPropertyString('Token'),
            'Passwort'      => $this->ReadPropertyString('Passwort'),
            'StartPage'     => $startPage,
            'WfcId'         => $this->ReadPropertyInteger('WfcId'),
            'EnergiePageId' => $energieLegacy,
            'KameraPageId'  => $kameraLegacy,
            'pageMappings'  => $pageMappings,
            'InstanceID'    => $this->InstanceID,
            'KIIntentParser' => $this->buildKiIntentParserConfig(),
            // IDs der erzeugten/verknüpften Variablen
            'vars'          => [
                'settings_cat'       => (int) $settings,
                'helper_cat'         => (int) $helper,
                'bewaesserung_toggle' => $get((int) $settings, 'bewaesserungToggle'),
                'geraete_toggle'      => $get((int) $settings, 'geraeteToggle'),
                'heizung_stellen'     => $get((int) $settings, 'heizungStellen'),
                'jalousie_steuern'    => $get((int) $settings, 'jalousieSteuern'),
                'licht_dimmers'       => $get((int) $settings, 'lichtDimmers'),
                'licht_switches'      => $get((int) $settings, 'lichtSwitches'),
                'lueftung_toggle'     => $get((int) $settings, 'lueftungToggle'),
                'wfc_page_params'     => $get((int) $settings, 'wfcPageParams'),
                'devicemap_json'      => $deviceMapJsonVar,
                'pending_deviceid'    => $get((int) $helper, 'pendingDeviceId'),
                'pending_stage'       => $get((int) $helper, 'pendingStage'),
                'action'              => (int) @IPS_GetObjectIDByIdent('action', $diag),
                'device'              => (int) @IPS_GetObjectIDByIdent('device', $diag),
                'room'                => (int) @IPS_GetObjectIDByIdent('room', $diag),
                'szene'               => (int) @IPS_GetObjectIDByIdent('szene', $diag),
                'object'              => (int) @IPS_GetObjectIDByIdent('object', $diag),
                'number'              => (int) @IPS_GetObjectIDByIdent('number', $diag),
                'prozent'             => (int) @IPS_GetObjectIDByIdent('prozent', $diag),
                'alles'               => (int) @IPS_GetObjectIDByIdent('alles', $diag),
                'skill_active'        => (int) @IPS_GetObjectIDByIdent('skillActive', $root),
                'dump_file'           => (int) @IPS_GetObjectIDByIdent('dumpFile', $root),
                'last_var_device'     => (int) @IPS_GetObjectIDByIdent('lastVarDevice', $root),
                'last_var_id'         => (int) @IPS_GetObjectIDByIdent('lastVarId', $root),
                'last_var_action'     => (int) @IPS_GetObjectIDByIdent('lastVarAction', $root),
                'last_var_value'      => (int) @IPS_GetObjectIDByIdent('lastVarValue', $root),
                'log_recent'          => (int) @IPS_GetObjectIDByIdent('logRecent', $root),
                'active_tab_state'    => (int) @IPS_GetObjectIDByIdent('activeTabState', $root),
            ],
            'scripts'       => [
                'rooms_catalog' => $this->getObjectIDByIdentOrName((int) $settings, 'roomsCatalog', 'RoomsCatalog'),
                'ki_intent_parser' => $this->getObjectIDByIdentOrName((int) $helper, 'kiIntentParserScript', 'KI_IntentParser'),
            ],
        ];
    }

    private function buildKiIntentParserConfig(): array
    {
        return [
            'enabled'       => $this->ReadPropertyBoolean('KIIntentEnabled'),
            'api_key'        => $this->ReadPropertyString('KIIntentApiKey'),
            'model'          => $this->ReadPropertyString('KIModelSelection'),
            'log_channel'    => $this->ReadPropertyString('KIIntentLogChannel'),
            'rate_limit_sec' => $this->ReadPropertyInteger('KIIntentRateLimit'),
        ];
    }

    private function BuildScripts(): array
    {
        return [
            'ACTION'            => $this->getActionScriptId(),
            'ROUTE_ALL'         => $this->getRendererScriptId('iahRouteAllRenderer', 'Route_allRenderer'),
            'RENDER_MAIN'       => $this->getRendererScriptId('iahRenderLaunch', 'LaunchRequest'),
            'RENDER_SETTINGS'   => $this->getRendererScriptId('iahRenderSettings', 'EinstellungsRender'),
            'RENDER_EXTERNAL'   => $this->getRendererScriptId('iahRenderExternal', 'ExternalRenderer'),
            'RENDER_HEIZUNG'    => $this->getRendererScriptId('iahRenderHeizung', 'HeizungRenderer'),
            'RENDER_JALOUSIE'   => $this->getRendererScriptId('iahRenderJalousie', 'JalousieRenderer'),
            'RENDER_LICHT'      => $this->getRendererScriptId('iahRenderLicht', 'LichtRenderer'),
            'RENDER_LUEFTUNG'   => $this->getRendererScriptId('iahRenderLueftung', 'LüftungRenderer'),
            'RENDER_GERAETE'    => $this->getRendererScriptId('iahRenderGeraete', 'GeraeteRenderer'),
            'RENDER_BEWAESSERUNG' => $this->getRendererScriptId('iahRenderBewaesserung', 'BewaesserungRenderer'),
        ];
    }

    private function getActionScriptId(): int
    {
        // Action is installed below Renderers, not necessarily directly below the instance.
        // Resolve its real location before trying legacy global fallbacks.
        $rendererCat = $this->getObjectIDByIdentOrName($this->InstanceID, 'iahRenderers', 'Renderers');
        $nested = $this->getObjectIDByIdentOrName(
            $rendererCat, 'iahActionEntry', 'Action (Haus\\Übersicht/Einstellungen Entry)');
        if ($nested > 0 && IPS_ScriptExists($nested)) {
            return $nested;
        }
        $id = @IPS_GetObjectIDByIdent('iahActionEntry', $this->InstanceID);
        if ($id) {
            return (int) $id;
        }

        $name = 'Action (Haus\\Übersicht/Einstellungen Entry)';
        $local = @IPS_GetObjectIDByName($name, $this->InstanceID);
        if ($local) {
            IPS_SetIdent($local, 'iahActionEntry');
            return (int) $local;
        }

        $global = @IPS_GetObjectIDByName('Action', 0);
        return (int) $global;
    }

    private function ensureActionScript(int $parent): int
    {
        $ident = 'iahActionEntry';
        $name = 'Action (Haus\\Übersicht/Einstellungen Entry)';
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        $isNew = false;

        if (!$id) {
            $byName = @IPS_GetObjectIDByName($name, $parent);
            if ($byName) {
                $id = $byName;
                IPS_SetIdent($id, $ident);
            }
        }

        if (!$id) {
            $id = IPS_CreateScript(0);
            IPS_SetParent($id, $parent);
            IPS_SetName($id, $name);
            IPS_SetIdent($id, $ident);
            $isNew = true;
        }

        $template = __DIR__ . '/resources/action_entry.php';
        if (($isNew || $this->scriptContentIsEmpty((int) $id)) && is_file($template)) {
            $content = file_get_contents($template);
            if ($content !== false) {
                IPS_SetScriptContent($id, $content);
            }
        }
        $this->patchActionScriptTabScopedDirectCommands((int) $id);
        $this->patchActionScriptKIVoice((int) $id);
        $this->patchActionScriptVoiceNavigation((int) $id);
        $this->patchActionScriptSafeRequestLogging((int) $id);
        $this->patchActionScriptExternalHtmlMetadata((int) $id);
        $this->patchActionScriptTileTestNavigation((int) $id);
        $this->patchActionScriptTileVoiceBridge((int) $id);
        $this->patchActionScriptTileQuietFollowup((int) $id);
        $this->patchActionScriptVisuVoice((int) $id);
        $this->patchActionScriptNavigationMigration((int) $id);
        $this->patchActionScriptRoomUiMigration((int) $id);
        $this->patchActionScriptVoiceRules((int)$id);
        $this->patchActionScriptLastAlexaInteraction((int)$id);
        $this->patchActionScriptLaunchLiveConfig((int)$id);
        $this->patchActionScriptAplTileRoute((int)$id);
        $this->patchActionScriptExternalRoute((int)$id);
        $this->patchActionScriptAiStatusPage((int)$id);
        $this->patchActionScriptCooking((int)$id);
        $this->patchActionScriptOwnAudio((int)$id);
        $this->patchActionScriptWidgets((int)$id);
        $this->patchActionScriptCentralBlindVoice((int)$id);
        $this->patchActionScriptCatalogDeviceVoice((int)$id);

        $current = $this->getScriptContent((int)$id);
        if (is_string($current)) {
            $updated = IAHSymconScriptSource::normalize($current);
            if ($updated !== $current) IPS_SetScriptContent($id, $updated);
        }

        return (int) $id;
    }


    /**
     * Action is a user-customized generated IPS script. Patch only the
     * verified question-capture anchor, never replace a whole script.
     * Original is preserved as a separately verifiable backup.
     */
    /**
     * Back up a customized Action script as a separate hidden PHP script.
     * The original script stays untouched until this readback succeeds.
     * This helper is shared by the existing RoomUi and VoiceRules patches.
     */
    /**
     * Aktualisiert gezielt die LaunchCatalog-Quelle eines bereits existierenden
     * Action-Skripts. Andere Konfigurationsfelder und eigene Anpassungen bleiben.
     */
    /**
     * Kleiner, versionsmarkierter APL-Kachelpatch.
     * Der bestehende Action-Skriptinhalt wird nicht ersetzt; ein lesbares
     * Backup muss vor jedem Upgrade erfolgreich erstellt werden.
     */
    /** The generated action may predate Build 100 or have been modified.
     * Upgrade only the identified blind routing section after other patches. */
    private function patchActionScriptCentralBlindVoice(int $scriptId):void
    {
        $current=$this->getScriptContent($scriptId);
        $template=@file_get_contents(__DIR__.'/resources/action_entry.php');
        if(!is_string($current)||!is_string($template))return;
        try{
            $next=IAHBlindActionPatch::apply($current,$template);
            if($next===$current)return;
            $this->createNavigationCatalogBackup($scriptId,'BeforeCentralBlindVoice',$current);
            if($this->getScriptContent($scriptId)!==$current)throw new RuntimeException('Action geändert.');
            IPS_SetScriptContent($scriptId,$next);
            if($this->getScriptContent($scriptId)!==$next){
                IPS_SetScriptContent($scriptId,$current);
                throw new RuntimeException('Schreibprüfung fehlgeschlagen.');
            }
        }catch(Throwable $e){IPS_LogMessage('Alexa','Jalousie-Sprachpfad nicht aktualisiert: '.$e->getMessage());}
    }

    /** The normal Alexa request path can only use this instance's live PROD catalog. */
    public function RoomsCatalogDeviceVoice(int $catalogId,string $spoken,bool $globalEnabled,bool $question=false):string
    {
        $settings=$this->getObjectIDByIdentOrName($this->InstanceID,'iahSettings','Einstellungen');
        $prod=$settings>0?$this->getObjectIDByIdentOrName($settings,'roomsCatalog','RoomsCatalog'):0;
        if($prod<=0||$prod!==$catalogId)return '{}';
        try{
            $catalog=IAHVoiceRuleLiteralReader::read((string)IPS_GetScriptContent($prod));
            if(!is_array($catalog))return '{}';
            $result=IAHRoomsCatalogDeviceActions::voice($catalog,$spoken,$globalEnabled,$question);
            return json_encode($result??[],JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE)?:'{}';
        }catch(Throwable $e){return '{}';}
    }

    private function patchActionScriptCatalogDeviceVoice(int $scriptId):void
    {
        $current=$this->getScriptContent($scriptId);
        $template=@file_get_contents(__DIR__.'/resources/action_entry.php');
        if(!is_string($current)||!is_string($template))return;
        $begin='        // IAH_CATALOG_DEVICE_VOICE_123_BEGIN';
        $end='        // IAH_CATALOG_DEVICE_VOICE_123_END';
        $anchor='        // IAH_CENTRAL_BLIND_VOICE_BEGIN';
        if(str_contains($current,$begin))return;
        $start=strpos($template,$begin);$finish=strpos($template,$end);
        if($start===false||$finish===false||$finish<=$start||substr_count($current,$anchor)!==1)return;
        $block=substr($template,$start,$finish+strlen($end)-$start);
        $next=str_replace($anchor,$block."\n".$anchor,$current);
        $next=str_replace("'Ok verstanden, mähen gestartet!'","'Der Mähroboter wurde nicht gesteuert. Bitte einen freigegebenen RoomsCatalog-Befehl verwenden.'",$next);
        $next=str_replace("'Ok verstanden, ich beginne mit der Reinigung' . (\$roborockRoom !== '' ? ' im ' . \$roborockRoom : '') . '.'",
            "'Der Roboter wurde nicht gesteuert. Bitte einen freigegebenen RoomsCatalog-Befehl verwenden.'",$next);
        $next=IAHSymconScriptSource::normalize($next);
        try{
            $this->createNavigationCatalogBackup($scriptId,'BeforeCatalogDeviceVoice',$current);
            if($this->getScriptContent($scriptId)!==$current)throw new RuntimeException('Action geändert.');
            IPS_SetScriptContent($scriptId,$next);
            if($this->getScriptContent($scriptId)!==$next){
                IPS_SetScriptContent($scriptId,$current);
                throw new RuntimeException('Schreibprüfung fehlgeschlagen.');
            }
        }catch(Throwable $e){IPS_LogMessage('Alexa','RoomsCatalog-Sprachpfad nicht aktualisiert: '.$e->getMessage());}
    }

    private function patchActionScriptCooking(int $scriptId): void
    {
        $current = $this->getScriptContent($scriptId);
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        $begin = '        // IAH_COOKING_BEGIN';
        $end = '        // IAH_COOKING_END';
        $anchor = '        // IAH_VOICE_RULES_V37_BEGIN';
        if (!is_string($current) || !is_string($template)
            || str_contains($current, '// IAH_COOKING_DIALOG_V8')) return;
        $from = strpos($template, $begin);
        $to = strpos($template, $end);
        if ($from === false || $to === false || $to <= $from) return;
        $block = substr($template, $from, $to + strlen($end) - $from);
        $oldFrom = strpos($current, $begin);
        $oldTo = strpos($current, $end);
        if ($oldFrom !== false || $oldTo !== false) {
            if ($oldFrom === false || $oldTo === false || $oldTo <= $oldFrom
                || substr_count($current, $begin) !== 1 || substr_count($current, $end) !== 1) return;
            $next = substr_replace($current, '', $oldFrom, $oldTo + strlen($end) - $oldFrom);
        } else {
            $next = $current;
        }
        if (substr_count($next, $anchor) !== 1) return;
        $next = str_replace($anchor, $block . "\n\n" . $anchor, $next);
        try {
            $this->createNavigationCatalogBackup($scriptId, 'BeforeCooking', $current);
            IPS_SetScriptContent($scriptId, IAHSymconScriptSource::normalize($next));
        } catch (Throwable $error) {
            IPS_LogMessage('Alexa', 'Kochen: Action-Skript konnte nicht ergänzt werden.');
        }
    }

    /** Preserve the customized Action script and insert only one verified block. */
    private function patchActionScriptOwnAudio(int $scriptId): void
    {
        $current = $this->getScriptContent($scriptId);
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        $begin = '        // IAH_OWN_AUDIO_V1_BEGIN';
        $end = '        // IAH_OWN_AUDIO_V1_END';
        $anchor = '        $CFG = iah_build_system_configuration($instanceId);';
        if (!is_string($current) || !is_string($template)) return;
        $from = strpos($template, $begin);
        $to = strpos($template, $end);
        if ($from === false || $to === false || $from >= $to) return;
        $block = substr($template, $from, $to + strlen($end) - $from);
        if (substr_count($current, $begin) === 1 && substr_count($current, $end) === 1) {
            $oldFrom = strpos($current, $begin);
            $oldTo = strpos($current, $end);
            if ($oldFrom === false || $oldTo === false || $oldTo <= $oldFrom) return;
            $length = $oldTo + strlen($end) - $oldFrom;
            $oldBlock = substr($current, $oldFrom, $length);
            if ($oldBlock === $block) return;
            // Upgrade only the known generated blocks through Build 44. Preserve
            // any user-edited block and all surrounding Action code.
            if (!in_array(hash('sha256', str_replace("\r\n", "\n", $oldBlock)), [
                'a41f7e91a42fee485d92afba71168d4704b6c45ef865b0402c21cfd17f6a29e1',
                '3c715975fffdf29ddea567125ab661c224a39046357a14dc68d440d8aa218993',
                '7dd5d933ee94f53f05b91b21e73a8741dc30b32f1280efc7cb93a0a791252266',
                'ba6473b03e984757e0b42fb10980a306d2f6d70d297c98129893a3ec74214dfb',
                '8d1ba4904441a9d5e5ed97cfb20337cfd58b5dd3bb63ac67d971f79697718247',
                '76ae6764683498fa08a175ee29fd1782575b67374ab2ce3c6c6dffe475f1882d',
                'dae63529461053f85ee7708ae14ac0818191f0a29470b5320ad1cc5c6eac8130',
                'c4574b575858b61bd74a029a3b4056754dbd5f770b155bab715117bb4cd06975',
                '8c468fb9b08d96de8ecc23b5c7ec4319626b22d959a51d20fbdd46986fd34fcf',
                '919504865f033588560d105f18413fd188ddb4e0f1d7d459cfa51d25d11b0820',
                '5e8b61cc3704aa8f37d0c5241989e54be2a26862f1af192b7919c90c81402103',
            ], true)) {
                IPS_LogMessage('Alexa', 'Hausmusik: bestehender Action-Block wurde individuell geändert; Update übersprungen.');
                return;
            }
            $next = IAHSymconScriptSource::normalize(substr_replace($current, $block, $oldFrom, $length));
        } else {
            if (str_contains($current, $begin) || str_contains($current, $end) || substr_count($current, $anchor) !== 1) {
                IPS_LogMessage('Alexa', 'Hausmusik: Action-Anker nicht eindeutig; keine Änderung.');
                return;
            }
            $next = IAHSymconScriptSource::normalize(str_replace($anchor, $block . "\n" . $anchor, $current));
        }
        try {
            $this->createNavigationCatalogBackup($scriptId, 'BeforeOwnAudio', $current);
            IPS_SetScriptContent($scriptId, $next);
            if ($this->getScriptContent($scriptId) !== $next) {
                IPS_SetScriptContent($scriptId, $current);
                IPS_LogMessage('Alexa', 'Hausmusik: Action-Update nicht verifiziert.');
            }
        } catch (Throwable $ignored) {
            IPS_LogMessage('Alexa', 'Hausmusik: Action-Update abgebrochen.');
        }
    }

    /** Insert only the new marked block; never replace the user's generated Action. */
    private function patchActionScriptWidgets(int $scriptId): void
    {
        $current=$this->getScriptContent($scriptId);
        $template=@file_get_contents(__DIR__.'/resources/action_entry.php');
        $begin='        // IAH_WIDGET_V1_BEGIN';$end='        // IAH_WIDGET_V1_END';$anchor='        // IAH_OWN_AUDIO_V1_BEGIN';
        if(!is_string($current)||!is_string($template))return;
        $routeAnchor='        // IAH_EXTERNAL_ROUTE_V1_END';
        $addRoute=!str_contains($current,'// IAH_GENERAL_ROUTE_BEGIN');
        if($addRoute&&(substr_count($current,$routeAnchor)!==1||!preg_match('~        // IAH_GENERAL_ROUTE_BEGIN.*?// IAH_GENERAL_ROUTE_END~s',$template,$routeMatch))){
            IPS_LogMessage('AlexaWidgets','general_route_anchor_invalid');return;
        }
        if(substr_count($template,$begin)!==1||substr_count($template,$end)!==1){IPS_LogMessage('AlexaWidgets','widget_patch_template_invalid');return;}
        $from=strpos($template,$begin);$to=strpos($template,$end);if($to<=$from)return;
        $block=substr($template,$from,$to+strlen($end)-$from);
        $nBegin=substr_count($current,$begin);$nEnd=substr_count($current,$end);
        if($nBegin===1&&$nEnd===1){
            $a=strpos($current,$begin);$b=strpos($current,$end);if($b<=$a){IPS_LogMessage('AlexaWidgets','widget_patch_order_invalid');return;}
            $old=substr($current,$a,$b+strlen($end)-$a);
            $canonical=static fn(string $s)=>str_replace("\r\n","\n",$s);
            if($canonical($old)===$canonical($block)&&!$addRoute)return;
            if($canonical($old)!==$canonical($block)&&!in_array(hash('sha256',$canonical($old)),['1f3f658bc160aed531686c2d60490338e36542ae28d734fd27db8ed61c1089a5','d36e28a46716e4a2c0d2ee4fe0baa6aa7ed51498d6b31acc1b4c11385466e891','7ea3e791a0bc86a1ea3e5634edf9f612a257aff7702b8afd601c7ae401cc7d5b','2099c1d81722b7fe133864bf51eda17667a08cdd825d46f4cad61bafe202a2ba'],true)){IPS_LogMessage('AlexaWidgets','widget_patch_custom_block_preserved');return;}
            $next=IAHSymconScriptSource::normalize(substr_replace($current,$block,$a,strlen($old)));
        }elseif($nBegin===0&&$nEnd===0&&substr_count($current,$anchor)===1){
            $next=IAHSymconScriptSource::normalize(str_replace($anchor,$block."\n".$anchor,$current));
        }else{IPS_LogMessage('AlexaWidgets','widget_patch_anchor_invalid');return;}
        try{
            if($addRoute)$next=str_replace($routeAnchor,$routeAnchor."\n".$routeMatch[0],$next);
            $this->createNavigationCatalogBackup($scriptId,'BeforeWidgetsV3',$current);
            IPS_SetScriptContent($scriptId,$next);
            if($this->getScriptContent($scriptId)!==$next){IPS_SetScriptContent($scriptId,$current);IPS_LogMessage('AlexaWidgets','widget_patch_verification_failed');}
            else IPS_LogMessage('AlexaWidgets','widget_patch_updated');
        }catch(Throwable $e){IPS_LogMessage('AlexaWidgets','widget_patch_failed');}
    }

    private function patchActionScriptAplTileRoute(int $scriptId): void
    {
        $current = $this->getScriptContent($scriptId);
        $template = @file_get_contents(__DIR__.'/resources/action_entry.php');
        if (!is_string($current) || $current === '' || !is_string($template)) {
            IPS_LogMessage('Alexa','APL.TileRoute: Action-Skript oder Vorlage nicht lesbar.');
            return;
        }

        $begin = '        // IAH_APL_TILE_ROUTE_V7_BEGIN';
        $end = '        // IAH_APL_TILE_ROUTE_V7_END';
        if (substr_count($template,$begin)!==1 || substr_count($template,$end)!==1) {
            IPS_LogMessage('Alexa','APL.TileRoute: Vorlage V7 nicht eindeutig.');
            return;
        }
        $from = strpos($template,$begin);
        $to = strpos($template,$end,$from+strlen($begin));
        if ($to===false) return;
        $block = substr($template,$from,$to+strlen($end)-$from);
        if (str_contains($current,$begin) && str_contains($current,$end)) {
            IPS_LogMessage('Alexa','APL.TileRoute: V7 bereits aktiv. Action #'.$scriptId);
            return;
        }

        $oldVersion = str_contains($current,'IAH_APL_TILE_ROUTE_V6_BEGIN') ? 'V6'
            : (str_contains($current,'IAH_APL_TILE_ROUTE_V5_BEGIN') ? 'V5'
            : (str_contains($current,'IAH_APL_TILE_ROUTE_V4_BEGIN') ? 'V4'
            : (str_contains($current,'IAH_APL_TILE_ROUTE_V3_BEGIN') ? 'V3'
            : (str_contains($current,'IAH_APL_TILE_ROUTE_V2_BEGIN') ? 'V2' : 'V1'))));
        $oldBegin = '        // IAH_APL_TILE_ROUTE_'.$oldVersion.'_BEGIN';
        $oldEnd = '        // IAH_APL_TILE_ROUTE_'.$oldVersion.'_END';
        if (substr_count($current,$oldBegin)===1 && substr_count($current,$oldEnd)===1) {
            $oldFrom = strpos($current,$oldBegin);
            $oldTo = strpos($current,$oldEnd,$oldFrom+strlen($oldBegin));
            if ($oldTo===false) return;
            $next = substr($current,0,$oldFrom).$block
                .substr($current,$oldTo+strlen($oldEnd));
        } else {
            if (str_contains($current,$oldBegin) || str_contains($current,$oldEnd)
                || str_contains($current,$begin) || str_contains($current,$end)) {
                IPS_LogMessage('Alexa','APL.TileRoute: vorhandene Marker unvollständig; keine Änderung.');
                return;
            }
            $anchor = '        // --------- Lazy rooms nur wenn benötigt ---------';
            if (substr_count($current,$anchor)!==1) {
                IPS_LogMessage('Alexa','APL.TileRoute: Einfügeanker nicht eindeutig. Action #'.$scriptId);
                return;
            }
            $next = str_replace($anchor,$block."\n\n".$anchor,$current);
        }
        if ($next===$current) return;
        try {
            $this->createNavigationCatalogBackup($scriptId,'BeforeAplTileRouteV7',$current);
            IPS_SetScriptContent($scriptId,$next);
            if ($this->getScriptContent($scriptId)!==$next) {
                IPS_SetScriptContent($scriptId,$current);
                IPS_LogMessage('Alexa','APL.TileRoute: Verifizierung fehlgeschlagen, zurückgesetzt.');
                return;
            }
            IPS_LogMessage('Alexa','APL.TileRoute: V7 in Action #'.$scriptId.' installiert.');
        } catch (\Throwable $e) {
            IPS_LogMessage('Alexa','APL.TileRoute: Installation abgebrochen: '.get_class($e));
        }
    }

    /**
     * Update the dedicated APL status renderer in an already generated Action
     * script. The V7 tile router passes status/icon metadata to this closure;
     * replacing the entire script would destroy local customisations.
     */
    /**
     * Resolve late external-route overrides and log safe render failure causes.
     * Upgrade only verified anchors in the locally customised Action script.
     */
    private function patchActionScriptExternalRoute(int $scriptId): void
    {
        $current = $this->getScriptContent($scriptId);
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        if (!is_string($current) || $current === '' || !is_string($template)) return;
        $next = $current;
        try {
            $extract = static function(string $source, string $marker, string $indent): string {
                $begin = $indent . '// ' . $marker . '_BEGIN';
                $end = $indent . '// ' . $marker . '_END';
                if (substr_count($source, $begin) !== 1 || substr_count($source, $end) !== 1)
                    throw new RuntimeException('Marker nicht eindeutig: ' . $marker);
                $from = strpos($source, $begin);
                $to = strpos($source, $end, $from + strlen($begin));
                if ($to === false) throw new RuntimeException('Marker-Reihenfolge ungültig.');
                return substr($source, $from, $to + strlen($end) - $from);
            };
            $routeMarker = 'IAH_EXTERNAL_ROUTE_V1';
            $resultMarker = 'IAH_EXTERNAL_RENDER_RESULT_V1';
            $routeBlock = $extract($template, $routeMarker, '        ');
            $resultBlock = $extract($template, $resultMarker, '            ');
            if (str_contains($next, $routeMarker)) {
                $extract($next, $routeMarker, '        ');
            } else {
                $anchor = '        // --------- Lazy rooms nur wenn benötigt ---------';
                if (substr_count($next, $anchor) !== 1)
                    throw new RuntimeException('Routenanker nicht eindeutig.');
                $next = str_replace($anchor, $routeBlock . "\n\n" . $anchor, $next);
            }
            if (str_contains($next, $resultMarker)) {
                $extract($next, $resultMarker, '            ');
            } else {
                $legacy = <<<'PHP'
            $res = json_decode(IPS_RunScriptWaitEx($S['ROUTE_ALL'], ['payload'=>json_encode($payload, $JSON)]), true);

            if (!is_array($res) || empty($res['ok'])) {
                // IAH_LAST_ALEXA_RENDER_ERROR_BEGIN
                if (isset($iahLastOutcome)) $iahLastOutcome((string)$__route, 'Fehler beim Rendern.', 'Fehler');
                // IAH_LAST_ALEXA_RENDER_ERROR_END
                return TellResponse::CreatePlainText('Fehler beim Rendern.');
            }
PHP;
                $pattern = '~' . str_replace("\n", '\\r?\\n', preg_quote($legacy, '~')) . '~';
                if (preg_match_all($pattern, $next) !== 1)
                    throw new RuntimeException('Render-Ergebnis-Block nicht eindeutig.');
                $next = preg_replace_callback($pattern, static fn(): string => $resultBlock, $next, 1);
            }
            if ($next === $current) return;
            token_get_all($next, TOKEN_PARSE);
            $backupId = $this->createNavigationCatalogBackup($scriptId, 'ExternalRouteV1', $current);
            IPS_SetScriptContent($scriptId, $next);
            if ($this->getScriptContent($scriptId) !== $next) {
                IPS_SetScriptContent($scriptId, $current);
                throw new RuntimeException('Action-Update nicht verifiziert, Backup #' . $backupId);
            }
            IPS_LogMessage('Alexa', 'ExternalRoute.migration installiert, Backup #' . $backupId);
        } catch (Throwable $e) {
            IPS_LogMessage('Alexa', 'ExternalRoute.migration error: ' . get_class($e)
                . '; individuelles Action-Skript prüfen.');
        }
    }

    private function patchActionScriptAiStatusPage(int $scriptId): void
    {
        $current = $this->getScriptContent($scriptId);
        $template = @file_get_contents(__DIR__.'/resources/action_entry.php');
        if (!is_string($current) || $current === '' || !is_string($template)) return;
        $startMarker = '        // IAH_HOUSE_SUMMARY_BEGIN';
        $endMarker = '        // IAH_HOUSE_SUMMARY_END';
        if (substr_count($template,$startMarker)!==1 || substr_count($template,$endMarker)!==1
            || substr_count($current,$startMarker)!==1 || substr_count($current,$endMarker)!==1) {
            IPS_LogMessage('Alexa','APL.KIStatus: Statusseiten-Marker nicht eindeutig.');
            return;
        }
        $start = strpos($template,$startMarker);
        $stop = strpos($template,$endMarker,$start+strlen($startMarker));
        $newBlock = substr($template,$start,$stop+strlen($endMarker)-$start);
        $oldStart = strpos($current,$startMarker);
        $oldStop = strpos($current,$endMarker,$oldStart+strlen($startMarker));
        $oldBlock = substr($current,$oldStart,$oldStop+strlen($endMarker)-$oldStart);
        if ($newBlock===$oldBlock) return;
        $next = substr($current,0,$oldStart).$newBlock
            .substr($current,$oldStop+strlen($endMarker));
        try {
            $this->createNavigationCatalogBackup($scriptId,'BeforeAiStatusPageV1',$current);
            IPS_SetScriptContent($scriptId,$next);
            if ($this->getScriptContent($scriptId)!==$next) {
                IPS_SetScriptContent($scriptId,$current);
                IPS_LogMessage('Alexa','APL.KIStatus: Statusseiten-Update zurückgesetzt.');
                return;
            }
            IPS_LogMessage('Alexa','APL.KIStatus: dynamische KI-Statusseite installiert. Action #'.$scriptId);
        } catch (\Throwable $e) {
            IPS_LogMessage('Alexa','APL.KIStatus: Update abgebrochen: '.get_class($e));
        }
    }

    private function patchActionScriptLaunchLiveConfig(int $scriptId): void
    {
        $current = $this->getScriptContent($scriptId);
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        if (!is_string($current) || !is_string($template) || $current === '') return;
        if (str_contains($current, 'IAH_LAUNCH_LIVE_CONFIG_V1_END')) return;

        $begin = '            // IAH_LAUNCH_LIVE_CONFIG_V1_BEGIN';
        $end = '            // IAH_LAUNCH_LIVE_CONFIG_V1_END';
        $from = strpos($template, $begin);
        $to = $from === false ? false : strpos($template, $end, $from);
        if ($from === false || $to === false) return;
        $newBlock = substr($template, $from, $to + strlen($end) - $from);
        $pattern = '/            \\$launchCatalog = is_array\\(\\$data\\[\'launchCatalog\'\\] \\?\\? null\\)\\s*\\? \\$data\\[\'launchCatalog\'\\]\\s*: iah_build_launch_catalog\\(\\$props\\);/';
        if (!preg_match($pattern, $current)) {
            @IPS_LogMessage('Alexa.LaunchTiles', 'PATCH_SKIP reason=LAUNCH_CONFIG_ANCHOR_MISSING script='.$scriptId);
            return;
        }
        $updated = preg_replace($pattern, str_replace('\\', '\\\\', $newBlock), $current, 1, $count);
        if (!is_string($updated) || $count !== 1 || $updated === $current) return;
        // Backup vor jeder gezielten Migration des benutzerdefinierten Action-Skripts.
        $this->createNavigationCatalogBackup($scriptId, 'LaunchCatalog Live-Konfiguration V1', $current);
        IPS_SetScriptContent($scriptId, $updated);
        @IPS_LogMessage('Alexa.LaunchTiles', 'PATCH_OK script='.$scriptId.' source=INSTANCE_PROPERTIES');
    }

    private function createNavigationCatalogBackup(
        int $scriptId,string $reason,string $originalSource
    ): int {
        if($scriptId<=0 || !IPS_ScriptExists($scriptId)
            || $this->getScriptContent($scriptId)!==$originalSource
            || !function_exists('IPS_CreateScript')
            || !function_exists('IPS_SetScriptContent')
            || !function_exists('IPS_GetParent')
            || !function_exists('IPS_SetParent')
            || !function_exists('IPS_SetName')) {
            throw new RuntimeException('Action-Backup blockiert: Quelle nicht eindeutig.');
        }
        $backupId=(int)IPS_CreateScript(0);
        if($backupId<=0 || $backupId===$scriptId)
            throw new RuntimeException('Action-Backup konnte nicht angelegt werden.');
        $parent=(int)IPS_GetParent($scriptId);
        IPS_SetParent($backupId,$parent);
        IPS_SetName($backupId,
            date('Y-m-d_H-i-s').' AlexaActionBackup_'
            .preg_replace('/[^A-Za-z0-9_]/','',$reason).'_#'.$scriptId);
        if(function_exists('IPS_SetHidden'))IPS_SetHidden($backupId,true);
        IPS_SetScriptContent($backupId,$originalSource);
        if($this->getScriptContent($backupId)!==$originalSource
            || $this->getScriptContent($scriptId)!==$originalSource)
            throw new RuntimeException('Action-Backup nicht verifiziert; Original bleibt unveraendert.');
        $this->pruneActionBackupScripts($scriptId,$backupId);
        return $backupId;
    }

    /** Keep five verified Alexa Action script backups in their original folder. */
    private function pruneActionBackupScripts(int $sourceId,int $newBackupId): void
    {
        if(!function_exists('IPS_DeleteScript')||!function_exists('IPS_GetChildrenIDs')
            ||!function_exists('IPS_ScriptExists')||!function_exists('IPS_GetName'))return;
        $found=[];
        foreach((array)IPS_GetChildrenIDs((int)IPS_GetParent($sourceId)) as $id) {
            $id=(int)$id;
            if($id<1||$id===$sourceId||!IPS_ScriptExists($id))continue;
            $name=(string)IPS_GetName($id);
            if(!preg_match('/^(?:20\\d{2}-\\d{2}-\\d{2}_\\d{2}-\\d{2}-\\d{2}\\s+)?AlexaActionBackup_/',$name))continue;
            $stamp='00000000000000';
            if(preg_match('/(20\\d{2})-(\\d{2})-(\\d{2})_(\\d{2})-(\\d{2})-(\\d{2})/',$name,$m))
                $stamp=implode('',array_slice($m,1,6));
            elseif(preg_match('/(20\\d{6})_(\\d{6})/',$name,$m))
                $stamp=$m[1].$m[2];
            $found[$id]=$stamp.sprintf('%010d',$id);
        }
        arsort($found,SORT_STRING);
        foreach(array_slice(array_keys($found),5) as $id) {
            if($id===$sourceId || $id===$newBackupId || !IPS_ScriptExists($id))continue;
            try {
                IPS_DeleteScript($id,true);
            }catch(\Throwable $error){
                IPS_LogMessage('Alexa','Action-Backup #'.$id.' konnte nicht entfernt werden: '
                    .$error->getMessage());
            }
        }
    }

    private function patchActionScriptVoiceRules(int $scriptId): void
    {
        $current=$this->getScriptContent($scriptId);
        $template=@file_get_contents(__DIR__.'/resources/action_entry.php');
        if(!is_string($current)||$current===''||!is_string($template))return;
        $begin='        // IAH_VOICE_RULES_V37_BEGIN';
        $end='        // IAH_VOICE_RULES_V37_END';
        $i=strpos($template,$begin);
        $j=$i===false?false:strpos($template,$end,$i);
        $anchor='        // IAH_ALEXA_QUESTION_CAPTURE_END';
        if($i===false||$j===false||substr_count($template,$begin)!==1
            || substr_count($template,$end)!==1){
            IPS_LogMessage('Alexa','VoiceRules.V371 Action-Vorlage unvollstaendig.');
            return;
        }
        $block=substr($template,$i,$j+strlen($end)-$i);
        $beginCount=substr_count($current,$begin);
        $endCount=substr_count($current,$end);
        if($beginCount===1 && $endCount===1) {
            // Upgrade only this explicitly delimited integration block;
            // preserve all other customized lines in installed Action script.
            $start=strpos($current,$begin);
            $stop=strpos($current,$end,$start+strlen($begin));
            if($stop===false){
                IPS_LogMessage('Alexa','VoiceRules.V371 Action-Block ungueltig.');
                return;
            }
            $next=substr($current,0,$start).$block
                .substr($current,$stop+strlen($end));
        }elseif($beginCount===0 && $endCount===0
            && substr_count($current,$anchor)===1) {
            $next=str_replace($anchor,$anchor."\n".$block,$current);
        }else {
            IPS_LogMessage('Alexa',
                'VoiceRules.V371 Action-Patch blockiert: fehlende oder doppelte Marker.');
            return;
        }
        if($next===$current)return;
        $this->createNavigationCatalogBackup($scriptId,'ActionBeforeVoiceRulesV37',$current);
        try {
            IPS_SetScriptContent($scriptId,$next);
            if($this->getScriptContent($scriptId)!==$next)
                throw new RuntimeException('VoiceRules Action-Patch nicht verifiziert.');
        }catch(Throwable $error){
            IPS_SetScriptContent($scriptId,$current);
            IPS_LogMessage('Alexa','VoiceRules.V37 Action-Patch rückgängig gemacht.');
        }
    }

    /**
     * Alte Alexa-Action-Skripte bleiben erhalten; das Modul aktualisiert
     * einzelne erkannte Abschnitte statt sie pauschal zu überschreiben.
     * Die externe HTML-Diagnose benötigt die HTML-Gerätefähigkeit im
     * Routing-Payload – APL allein ist KEIN Nachweis für HTML-Unterstützung.
     */
    /**
     * V3.3.5 – Patch only two recognized anchors in previously customized
     * Alexa Action scripts; never replace an entire installed script.
     */
    private function patchActionScriptNavigationMigration(int $scriptId): void
    {
        $current = $this->getScriptContent($scriptId);
        if (!is_string($current) || $current === '') return;
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        if (!is_string($template)) return;
        $cfgTag = 'IAH_NAVIGATION_CONFIG_V335';
        $overlayStart = '        // IAH_NAVIGATION_OVERLAY_V335_BEGIN';
        $overlayEnd = '        // IAH_NAVIGATION_OVERLAY_V335_END';
        if (str_contains($current, $cfgTag) && str_contains($current, $overlayEnd)) return;
        $next = $current;
        if (!str_contains($next, $cfgTag)) {
            $anchor = "                'launchCatalog' => \$launchCatalog,\n            ];";
            $replacement = "                'launchCatalog' => \$launchCatalog,\n"
                . "                // IAH_NAVIGATION_CONFIG_V335: only activated PROD drafts are exposed to Alexa.\n"
                . "                'navigation' => is_array(\$data['navigation'] ?? null) ? \$data['navigation'] : [],\n            ];";
            if (substr_count($next, $anchor) !== 1) return;
            $next = str_replace($anchor, $replacement, $next);
        }
        if (!str_contains($next, $overlayEnd)) {
            $from = strpos($template, $overlayStart);
            $to = $from === false ? false : strpos($template, $overlayEnd, $from);
            if ($from === false || $to === false) return;
            $block = substr($template, $from, $to + strlen($overlayEnd) - $from);
            $anchor = "        \$ROOMS = iah_merge_global_room_domains((array) require IPS_GetScriptFile(\$S['ROOMS_CATALOG']));";
            if (substr_count($next, $anchor) !== 1) return;
            $next = str_replace($anchor, $block, $next);
        }
        if (str_contains($next, $cfgTag) && str_contains($next, $overlayEnd)
            && $next !== $current) {
            IPS_SetScriptContent($scriptId, $next);
        }
    }

    /** Updates only the two well-known insertion points in existing Action scripts. */
    private function patchActionScriptRoomUiMigration(int $scriptId): void
    {
        $source=$this->getScriptContent($scriptId);
        $template=@file_get_contents(__DIR__.'/resources/action_entry.php');
        if (!is_string($source) || $source==='' || !is_string($template)) return;
        $marker='IAH_ROOM_UI_OVERLAY_V3311_BEGIN';
        $end='IAH_ROOM_UI_OVERLAY_V3311_END';
        $configMarker="'roomUi' => is_array(\$data['roomUi'] ?? null)";
        if (str_contains($source,$marker) && str_contains($source,$end)
            && str_contains($source,$configMarker)) return;
        $next=$source;
        if (!str_contains($next,$configMarker)) {
            $anchor="                'navigation' => is_array(\$data['navigation'] ?? null) ? \$data['navigation'] : [],";
            if (substr_count($next,$anchor)!==1) {
                IPS_LogMessage('Alexa','RoomUi V3.3.11: Action-Konfigurationsanker unklar; Migration gesperrt.');
                return;
            }
            $next=str_replace($anchor,$anchor."\n"
                ."                'roomUi' => is_array(\$data['roomUi'] ?? null) ? \$data['roomUi'] : [],",$next);
        }
        if (!str_contains($next,$marker)) {
            $begin=strpos($template,"        // ".$marker);
            $finish=$begin===false?false:strpos($template,"        // ".$end,$begin);
            if ($begin===false || $finish===false) return;
            $finish+=strlen("        // ".$end);
            $block=substr($template,$begin,$finish-$begin);
            $anchor="        \$catalogRooms = (array) require IPS_GetScriptFile(\$S['ROOMS_CATALOG']);";
            if (substr_count($next,$anchor)!==1) {
                IPS_LogMessage('Alexa','RoomUi V3.3.11: Action-Rendereranker unklar; Migration gesperrt.');
                return;
            }
            $next=str_replace($anchor,$anchor."\n".$block,$next);
        }
        if (!str_contains($next,$configMarker) || !str_contains($next,$marker)
            || !str_contains($next,$end)) return;
        if ($next===$source) return;
        // Eine bestehende kundenspezifische Action-Datei NIE pauschal ersetzen.
        $this->createNavigationCatalogBackup($scriptId,'ActionBeforeRoomUiV3311',$source);
        IPS_SetScriptContent($scriptId,$next);
        if ($this->getScriptContent($scriptId)!==$next) {
            IPS_SetScriptContent($scriptId,$source);
            IPS_LogMessage('Alexa','RoomUi V3.3.11: Action-Patch verifiziert fehlgeschlagen, Backup liegt vor.');
        }
    }

    private function patchActionScriptExternalHtmlMetadata(int $scriptId): void
    {
        $current=$this->getScriptContent($scriptId);
        if(!is_string($current)||$current==='')return;
        $needle="'aplSupported'    => (bool)(\$aplSupported ?? false),";
        $addition="\n                'htmlSupported'   => \$iahHtmlSupport ?? null,";
        if(strpos($current,"'htmlSupported'   =>")!==false)return;
        if(strpos($current,$needle)===false){
            IPS_LogMessage('Alexa','ExternalHTML.migration: Payload-Feld nicht erkannt; bitte bestehendes Action-Skript prüfen.');
            return;
        }
        $new=str_replace($needle,$needle.$addition,$current);
        IPS_SetScriptContent($scriptId,$new);
        IPS_LogMessage('Alexa','ExternalHTML.migration: HTML-Geraetefaehigkeit in Action-Payload ergaenzt.');
    }



    /**
     * Keine externen Netzwerkaufrufe und keine Ausgabe des Tokens.
     * Der Test unterscheidet fehlende Dateinamen, WebHook und HTTPS.
     */
    public function CheckLaunchIcons(): void
    {
        $tiles = (array)($this->readLaunchCatalogProperty()['tiles'] ?? []);
        $defaultIcons = [];
        foreach ((array)($this->launchCatalogDefaults()['tiles'] ?? []) as $item) {
            if (is_array($item) && isset($item['id'])) {
                $defaultIcons[(string)$item['id']] = (string)($item['icon'] ?? '');
            }
        }
        $dir = rtrim(IPS_GetKernelDir(), '/\\') . DIRECTORY_SEPARATOR . 'user'
            . DIRECTORY_SEPARATOR . 'icons';
        $files = [];
        foreach ($tiles as $tile) {
            if (!is_array($tile)) continue;
            $name = trim((string)($tile['icon'] ?? ''));
            if ($name === '') {
                $name = $defaultIcons[(string)($tile['id'] ?? '')] ?? '';
            }
            if ($name !== '') $files[$name] = true;
        }
        foreach ([
            $this->ReadPropertyString('LaunchLogo'),
            $this->ReadPropertyString('LaunchHomeIcon'),
            $this->ReadPropertyString('LaunchHeaderIcon')
        ] as $name) {
            $name = trim($name);
            if ($name !== '') $files[$name] = true;
        }
        $missing = [];
        foreach (array_keys($files) as $name) {
            if ($name !== basename($name) || !is_file($dir . DIRECTORY_SEPARATOR . $name)) {
                $missing[] = $name;
            }
        }
        sort($missing);
        $hookState = 'nicht eingerichtet';
        $controllers = function_exists('IPS_GetInstanceListByModuleID')
            ? (array)IPS_GetInstanceListByModuleID('{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}')
            : [];
        $helper = $this->getObjectIDByIdentOrName($this->InstanceID, 'iahHelper', 'Alexa new devices helper');
        $target = $this->getObjectIDByIdentOrName($helper, 'iahAlexaIconsHook', 'AlexaIconsHook');
        foreach ($controllers as $controller) {
            $hooks = json_decode((string)@IPS_GetProperty((int)$controller, 'Hooks'), true);
            if (!is_array($hooks)) continue;
            foreach ($hooks as $hook) {
                if (($hook['Hook'] ?? '') !== '/hook/iah-alexa-icons') continue;
                $hookState = $target > 0 && (int)($hook['TargetID'] ?? 0) === $target
                    ? 'korrekt registriert' : 'belegt von anderem Skript';
                break 2;
            }
        }
        $scheme = strtolower((string)parse_url($this->ReadPropertyString('BaseUrl'), PHP_URL_SCHEME));
        $https = $scheme === 'https';
        $token = trim($this->ReadPropertyString('Token')) !== '';
        $summary = sprintf(
            'Kachel-Icons: %d/%d Dateien vorhanden. Icon-WebHook: %s. HTTPS: %s. Token gesetzt: %s.',
            count($files)-count($missing), count($files), $hookState,
            $https ? 'ja' : 'nein', $token ? 'ja' : 'nein'
        );
        if ($missing !== []) {
            $summary .= ' Fehlende Dateien unter user/icons/: ' . implode(', ', $missing) . '.';
        } elseif (!$https) {
            $summary .= ' Alexa benoetigt einen von aussen erreichbaren HTTPS-Endpunkt fuer die Bilder.';
        }
        $this->WriteAttributeString('LaunchIconDiagnostics', $summary);
        $this->UpdateFormField('LaunchIconDiagnostics', 'caption', $summary);
        echo $summary;
    }

    /**
     * Diagnose-Shell und WebHooks automatisch bei Uebernehmen bereitstellen.
     * Vorhandene Fremd-Hooks werden NIEMALS ueberschrieben.
     * Die produktive alte alexa-shell.html wird NICHT veraendert.
     */
    private function ensureExternalHtmlBrowserDiagnostics(int $helperCategory): void
    {
        $receiver = $this->ensureScriptTemplate(
            $helperCategory, 'ExternalHtmlBrowserReceiver', 'iahHtmlBrowserReceiver',
            __DIR__ . '/resources/helpers/ExternalHtmlBrowserReceiver.php'
        );
        $tileCredential = $this->ensureScriptTemplate(
            $helperCategory, 'TileAutoLoginCredential', 'iahTileAutoLoginCredential',
            __DIR__ . '/resources/helpers/TileAutoLoginCredential.php'
        );

        $musicArtwork = $this->ensureScriptTemplate(
            $helperCategory, 'HausmusikArtworkHook', 'iahHausmusikArtworkHook',
            __DIR__ . '/resources/helpers/HausmusikArtworkHook.php'
        );
        $icons = $this->ensureScriptTemplate(
            $helperCategory, 'AlexaIconsHook', 'iahAlexaIconsHook',
            __DIR__ . '/resources/helpers/WebHookIcons.php'
        );
        // WebHookIcons liest das bereits konfigurierte Modul-Token zur Laufzeit.
        // Weder API-Schluessel noch Passwoerter ins Skript kopieren.
        $iconsContent = $this->getScriptContent($icons);
        if (is_string($iconsContent)) {
            $updated = str_replace(
                "\$SECRET = '';",
                "\$SECRET = (string)@IPS_GetProperty(" . $this->InstanceID . ", 'Token');",
                $iconsContent
            );
            $updated = IAHSymconScriptSource::normalize($updated);
            if ($updated !== $iconsContent) {
                IPS_SetScriptContent($icons, $updated);
            }
        }

        // A fixed, harmless resource in the protected root lets Silk perform
        // its own HTTP authentication. Never store or relay any credentials.
        $marker = IPS_GetKernelDir() . 'user' . DIRECTORY_SEPARATOR . 'iah-visu-check.txt';
        if (!file_exists($marker) && is_dir(dirname($marker))) {
            $handle = @fopen($marker, 'xb');
            if ($handle !== false) {
                fwrite($handle, 'IAH-USER-OK');
                fclose($handle);
            } else {
                IPS_LogMessage('Alexa', 'ExternalHTML.setup user_marker_unavailable');
            }
        }
        $dir = IPS_GetKernelDir() . 'user' . DIRECTORY_SEPARATOR . 'icons';
        if (is_dir($dir) || @mkdir($dir, 0755, true)) {
            // Two locally hosted HTML files. Do not overwrite arbitrary
            // user icons; both filenames are reserved for this module.
            foreach ([
                'alexa-diagnostic-shell.html',
                'alexa-tile-url-bootstrap.html'
            ] as $filename) {
                $template = __DIR__ . '/resources/html/' . $filename;
                $dest = $dir . DIRECTORY_SEPARATOR . $filename;
                if (!is_file($template)) {
                    IPS_LogMessage('Alexa', 'ExternalHTML.setup missing_template ' . $filename);
                    continue;
                }
                $source = @file_get_contents($template);
                if (is_string($source) && (!is_file($dest) ||
                    @hash_file('sha256', $dest) !== hash('sha256', $source))) {
                    if (@file_put_contents($dest, $source, LOCK_EX) === false) {
                        IPS_LogMessage('Alexa', 'ExternalHTML.setup cannot_write_shell ' . $filename);
                    }
                }
            }
        } else {
            IPS_LogMessage('Alexa', 'ExternalHTML.setup cannot_create_icons_directory');
        }
        $cookingIcon = @file_get_contents(__DIR__ . '/resources/images/Kochen.png');
        if (is_dir($dir) && is_string($cookingIcon)
            && @file_get_contents($dir . DIRECTORY_SEPARATOR . 'Kochen.png') !== $cookingIcon) {
            @file_put_contents($dir . DIRECTORY_SEPARATOR . 'Kochen.png', $cookingIcon, LOCK_EX);
        }

        $controllers = function_exists('IPS_GetInstanceListByModuleID')
            ? IPS_GetInstanceListByModuleID('{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}') : [];
        if (!is_array($controllers) || count($controllers) === 0) {
            IPS_LogMessage('Alexa', 'ExternalHTML.setup webhook_control_missing');
            return;
        }
        $control = (int)$controllers[0];
        $hooks = json_decode((string)IPS_GetProperty($control, 'Hooks'), true);
        if (!is_array($hooks)) {
            IPS_LogMessage('Alexa', 'ExternalHTML.setup invalid_webhook_configuration');
            return;
        }
        $changed = false;
        foreach ([
            // Neue, modulspezifische Endpunkte: bestehende /hook/icons und
            // /hook/alexa-html-debug aus alten Tests oder anderen Modulen
            // werden nicht angeruehrt.
            '/hook/iah-visu-'.(int)$this->InstanceID => (int)$this->InstanceID,
            '/hook/iah-alexa-shell' => $icons,
            // Exklusiver Endpunkt fuer Kachel-Icons; vorhandene
            // /hook/icons-Registrierungen bleiben unangetastet.
            '/hook/iah-alexa-icons' => $icons,
            '/hook/iah-hausmusik-art.jpg' => $musicArtwork,
            '/hook/iah-alexa-html-debug' => $receiver,
            '/hook/iah-alexa-tile-credential' => $tileCredential
        ] as $name => $target) {
            $present = false;
            foreach ($hooks as $index => $existing) {
                if (($existing['Hook'] ?? '') !== $name) {
                    continue;
                }
                $present = true;
                $existingTarget = (int)($existing['TargetID'] ?? 0);
                if ($existingTarget <= 0 || !IPS_ObjectExists($existingTarget)) {
                    $hooks[$index]['TargetID'] = (int)$target;
                    $changed = true;
                    IPS_LogMessage('Alexa', 'ExternalHTML.setup dedicated_hook_repaired ' . $name);
                } elseif ($existingTarget !== (int)$target) {
                    // Nichts von Fremdmodulen bzw. vom Benutzer ueberschreiben.
                    IPS_LogMessage('Alexa', 'ExternalHTML.setup hook_exists_external ' . $name);
                }
                break;
            }
            if (!$present) {
                $hooks[] = ['Hook' => $name, 'TargetID' => (int)$target];
                $changed = true;
            }
        }
        if ($changed) {
            IPS_SetProperty($control, 'Hooks', json_encode($hooks, JSON_UNESCAPED_SLASHES));
            IPS_ApplyChanges($control);
            IPS_LogMessage('Alexa', 'ExternalHTML.setup dedicated_hooks_registered');
        }
    }

    /**
     * Spezielle Sprach-Aliase in vorhandene, benutzerangepasste
     * Action-Skripte uebernehmen; keine komplette Ueberschreibung.
     */
    private function patchActionScriptTileTestNavigation(int $scriptId): void
    {
        $current = $this->getScriptContent($scriptId);
        if (!is_string($current) || $current === '' || str_contains($current, "'test'=>'test'")) {
            return;
        }
        // Bereits migrierte Bestandsinstallationen ebenfalls aktualisieren.
        $oldAlias = "'kacheltest'=>'kacheltest','kachelvisualisierung'=>'kacheltest',";
        if (str_contains($current, $oldAlias)) {
            $updated = str_replace($oldAlias, "'test'=>'test',\n                     " . $oldAlias, $current);
        } else {
            $old = "'listen'=>'listen','energie'=>'energie','kamera'=>'kamera',";
            if (!str_contains($current, $old)) {
                IPS_LogMessage('Alexa', 'TileTest.migration action_alias_marker_not_found');
                return;
            }
            $new = $old . "\n                     'test'=>'test',"
                . "'kacheltest'=>'kacheltest','kachelvisualisierung'=>'kacheltest',";
            $updated = str_replace($old, $new, $current);
        }
        if ($updated !== $current) {
            IPS_SetScriptContent($scriptId, $updated);
            IPS_LogMessage('Alexa', 'TileTest.migration action_alias_added');
        }
    }

    /**
     * Existing installations have customized Alexa Action scripts. Upgrade only
     * the three isolated, clearly recognized HTML bridge sections; never
     * replace the complete user's Action script.
     */
    private function patchActionScriptTileVoiceBridge(int $scriptId): void
    {
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        $current = $this->getScriptContent($scriptId);
        if (!is_string($template) || !is_string($current) || $current === '') return;

        $begin = '        // IAH_TILE_VOICE_BRIDGE_BEGIN';
        $end = '        // IAH_TILE_VOICE_BRIDGE_END';
        $from = strpos($template, $begin);
        $to = $from === false ? false : strpos($template, $end, $from);
        if ($from === false || $to === false) return;
        $block = substr($template, $from, $to + strlen($end) - $from);
        $oldFrom = strpos($current, $begin);
        $oldTo = $oldFrom === false ? false : strpos($current, $end, $oldFrom);
        if ($oldFrom !== false && $oldTo !== false) {
            $current = substr_replace($current, $block,
                $oldFrom, $oldTo + strlen($end) - $oldFrom);
        } else {
            $deviceLine = "        \$iahVoiceDeviceId = method_exists(\$request, 'GetDeviceId') ? (string)\$request->GetDeviceId() : '';";
            if (!str_contains($current, $deviceLine)) {
                IPS_LogMessage('Alexa','TileVoice.migration device_anchor_missing');
                return;
            }
            $current = str_replace($deviceLine, $deviceLine . "\n" . $block, $current);
        }
        $resumeStart = '        // Bereits sichtbare Kachel: "Test" ist KEIN erneuter HTML.Start.';
        $resumeEnd = '        $iahVoiceDecision = $iahVoiceRouter([';
        $tf = strpos($template, $resumeStart);
        $tt = $tf === false ? false : strpos($template, $resumeEnd, $tf);
        if ($tf === false || $tt === false || !str_contains($current, $resumeEnd)) return;
        $resume = substr($template, $tf, $tt - $tf);
        if (!str_contains($current, "TileVoice.preserve test_resume")) {
            $current = str_replace($resumeEnd, $resume . $resumeEnd, $current);
        }
        $payloadAnchor = "                'htmlSupported'   => \$iahHtmlSupport ?? null,";
        $payloadAddition = "\n                'htmlDeviceKey'   => \$iahHtmlDeviceKey ?? '',";
        if (!str_contains($current, "'htmlDeviceKey'")) {
            $current = str_replace($payloadAnchor,
                $payloadAnchor . $payloadAddition, $current);
        }
        $start = '            // IAH_TILE_VOICE_RESPONSE_BEGIN';
        $finish = '            // IAH_TILE_VOICE_RESPONSE_END';
        $tf = strpos($template,$start);
        $tt = $tf === false ? false : strpos($template,$finish,$tf);
        if ($tf === false || $tt === false) return;
        $newBlock = substr($template,$tf,$tt + strlen($finish) - $tf);
        $oldFrom = strpos($current,$start);
        $oldTo = $oldFrom === false ? false : strpos($current,$finish,$oldFrom);
        if ($oldFrom !== false && $oldTo !== false) {
            $current = substr_replace($current,$newBlock,
                $oldFrom,$oldTo + strlen($finish)-$oldFrom);
        } else {
            $needle = "            \$makeCard(\$r, \$data['card'] ?? []);";
            if (!str_contains($current,$needle)) {
                IPS_LogMessage('Alexa','TileVoice.migration result_anchor_missing');
                return;
            }
            $current = str_replace($needle,$newBlock . "\n" . $needle,$current);
        }
        $old = $this->getScriptContent($scriptId);
        if ($current !== $old) {
            IPS_SetScriptContent($scriptId,$current);
            IPS_LogMessage('Alexa','TileVoice.migration active');
        }
    }

    /**
     * Upgrade only the known response handling sections. Existing user
     * customization and the AlexaCustomSkillIntent gateway are untouched.
     * Unrecognized Action versions keep the known-good Alexa behavior.
     */
    private function patchActionScriptTileQuietFollowup(int $scriptId): void
    {
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        $current = $this->getScriptContent($scriptId);
        if (!is_string($template) || !is_string($current) || $current === '') return;

        $start = '// IAH_TILE_QUIET_HELPER_BEGIN';
        $end = '// IAH_TILE_QUIET_HELPER_END';
        $startPos = strpos($template, $start);
        $endPos = $startPos === false ? false : strpos($template, $end, $startPos);
        if ($startPos === false || $endPos === false) return;
        $helper = substr($template, $startPos, $endPos + strlen($end) - $startPos);

        if (!str_contains($current, $start)) {
            $entry = "function Execute(\$request = null)\n{";
            if (!str_contains($current, $entry)) {
                IPS_LogMessage('Alexa', 'TileQuiet.migration execute_anchor_missing');
                return;
            }
            $current = str_replace($entry, $helper . "\n\n" . $entry, $current);
        } else {
            $oldFrom = strpos($current, $start);
            $oldTo = strpos($current, $end, $oldFrom);
            if ($oldTo === false) return;
            $current = substr_replace($current, $helper,
                $oldFrom, $oldTo + strlen($end) - $oldFrom);
        }

        // Voice-resume branch inserted previously by Tile Voice Bridge.
        $resume = "            return \$resumed;";
        $resumeNew = "            return iah_tile_quiet_html_response(\$resumed,\n"
            . "                (bool)(\$propsEarly['TileQuietNoFollowup'] ?? false));";
        if (str_contains($current, $resume)) {
            $current = str_replace($resume, $resumeNew, $current);
        }

        // HTML.Start branch returns an SDK AskResponse; never substitute
        // an arbitrary PHP array or JSON string.
        $oldTail = <<<'PHP'
            if (!empty($data['directives']) && is_array($data['directives'])) {
                foreach ($data['directives'] as $d) {
                    $r->AddDirective($d);
                }
            }
            return $r;
PHP;
        $newTail = <<<'PHP'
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
PHP;
        if (str_contains($current, $oldTail)) {
            $current = str_replace($oldTail, $newTail, $current);
        } elseif (!str_contains($current, "&& (string)\$__route === 'external'")) {
            IPS_LogMessage('Alexa', 'TileQuiet.migration render_anchor_missing');
            return;
        }
        $existing = $this->getScriptContent($scriptId);
        if ($current !== $existing) {
            IPS_SetScriptContent($scriptId, $current);
            IPS_LogMessage('Alexa', 'TileQuiet.migration installed');
        }
    }

    /**
     * The user's customized Action stays intact. Replace the exact,
     * known legacy navigation aliases and the one Visu resume condition.
     * Route 'test' remains available for future experiments.
     */
    private function patchActionScriptVisuVoice(int $scriptId): void
    {
        $original = $this->getScriptContent($scriptId);
        if (!is_string($original) || $original === '') return;
        $current = $original;

        // An existing installed Action script contains its own exact-match
        // alias maps: updating the repository template alone is not enough.
        // Add only "wizo" (the actually observed Alexa speech transcription)
        // and NOT "wieso" (a normal German question).
        $oldVisu = "'visu'=>'kacheltest','visualisierung'=>'kacheltest'";
        $newVisu = "'visu'=>'kacheltest','wizo'=>'kacheltest','visualisierung'=>'kacheltest'";
        if (str_contains($current, $oldVisu)) {
            $current = str_replace($oldVisu, $newVisu, $current);
        }

        // Insert Visu only beside the old, unmistakable Kacheltest alias.
        $needle = "'kacheltest'=>'kacheltest','kachelvisualisierung'=>'kacheltest',";
        $extra = "'visu'=>'kacheltest','visualisierung'=>'kacheltest',\n                     ";
        if (str_contains($current, $needle) && !str_contains($current, "'visu'=>'kacheltest'")) {
            $current = str_replace($needle, $extra . $needle, $current);
        }
        // Some user scripts use the fallback map in a separate section.
        $fallback = "'kamera'=>'kamera','test'=>'test','info'=>'info',";
        if (str_contains($current, $fallback) && !str_contains($current, "'kamera'=>'kamera','test'=>'test',\n                'visu'=>'kacheltest'")) {
            $current = str_replace($fallback,
                "'kamera'=>'kamera','test'=>'test',\n                'visu'=>'kacheltest','visualisierung'=>'kacheltest','info'=>'info',",
                $current);
        }

        $old = "\$iahHtmlPreserve && \$iahLegacyNavKey === 'test'";
        $new = "\$iahHtmlPreserve && \$iahLegacyNavKey === 'kacheltest'";
        if (str_contains($current, $old)) {
            $current = str_replace($old, $new, $current);
        }
        // Update previously generated, individually customized Action scripts
        // in place. Only inject the dedicated VisuIntent handler at its unique
        // existing anchor. The working HTML/password/Enter code is untouched.
        $visuStart = '// IAH_VISU_INTENT_BEGIN';
        $visuEnd = '// IAH_VISU_INTENT_END';
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        if (is_string($template) && str_contains($template, $visuStart)) {
            $startPos = strpos($template, $visuStart);
            $endPos = strpos($template, $visuEnd, $startPos);
            if ($endPos !== false) {
                $visuBlock = substr($template, $startPos,
                    $endPos + strlen($visuEnd) - $startPos);
                $existingStart = strpos($current, $visuStart);
                $existingEnd = $existingStart === false ? false
                    : strpos($current, $visuEnd, $existingStart);
                if ($existingStart !== false && $existingEnd !== false) {
                    $current = substr_replace($current, $visuBlock,
                        $existingStart,
                        $existingEnd + strlen($visuEnd) - $existingStart);
                } else {
                    $anchor = '        // Bereits sichtbare Visu:';
                    if (str_contains($current, $anchor)) {
                        $current = str_replace($anchor, $visuBlock . "\n" . $anchor, $current);
                    } else {
                        IPS_LogMessage('Alexa', 'Visu.migration dedicated_intent_anchor_missing');
                    }
                }
            }
        }

        $current = str_replace(
            '// Bereits sichtbare Kachel: "Test" ist KEIN erneuter HTML.Start.',
            '// Bereits sichtbare Visu: kein erneuter HTML.Start.',
            $current
        );

        if ($current !== $original) {
            IPS_SetScriptContent($scriptId, $current);
            IPS_LogMessage('Alexa','Visu.migration action_alias_active');
        }
    }

    private function ensureHelperScripts(int $parent): void
    {
        $map = [
            ['name' => 'CoreHelpers', 'ident' => 'coreHelpersScript', 'file' => __DIR__ . '/resources/helpers/CoreHelpers.php'],
            ['name' => 'DeviceMap', 'ident' => 'deviceMapScript', 'file' => __DIR__ . '/resources/helpers/DeviceMap.php'],
            ['name' => 'RoomBuilderHelpers', 'ident' => 'roomBuilderHelpersScript', 'file' => __DIR__ . '/resources/helpers/RoomBuilderHelpers.php'],
            ['name' => 'DeviceMapWizard', 'ident' => 'deviceMapWizardScript', 'file' => __DIR__ . '/resources/helpers/DeviceMapWizard.php'],
            ['name' => 'Lexikon', 'ident' => 'lexikonScript', 'file' => __DIR__ . '/resources/helpers/Lexikon.php'],
            ['name' => 'Normalizer', 'ident' => 'normalizerScript', 'file' => __DIR__ . '/resources/helpers/Normalizer.php'],
            ['name' => 'KI_IntentParser', 'ident' => 'kiIntentParserScript', 'file' => __DIR__ . '/resources/helpers/KIIntentParser.php'],
            ['name' => 'KIHouseController', 'ident' => 'kiHouseControllerScript', 'file' => __DIR__ . '/resources/helpers/KIHouseController.php'],
            ['name' => 'VoiceIntentRouter', 'ident' => 'voiceIntentRouterScript', 'file' => __DIR__ . '/resources/helpers/VoiceIntentRouter.php'],
            ['name' => 'OwnAudio', 'ident' => 'ownAudioScript', 'file' => __DIR__ . '/resources/helpers/OwnAudio.php'],
            ['name' => 'NavigationRuntime', 'ident' => 'navigationRuntimeScript', 'file' => __DIR__ . '/resources/helpers/NavigationRuntime.php'],
            ['name' => 'ExternalHtmlProbe', 'ident' => 'externalHtmlProbeScript', 'file' => __DIR__ . '/resources/helpers/ExternalHtmlProbe.php'],
        ];

        foreach ($map as $def) {
            $this->ensureScriptTemplate($parent, $def['name'], $def['ident'], $def['file']);
        }
    }

    private function ensureRendererScripts(int $parent): void
    {
        $base = __DIR__ . '/resources/renderers/';
        $map = [
            ['name' => 'Route_allRenderer',   'ident' => 'iahRouteAllRenderer',   'file' => $base . 'Route_allRenderer.php'],
            ['name' => 'LaunchRequest',       'ident' => 'iahRenderLaunch',       'file' => $base . 'LaunchRequest.php'],
            ['name' => 'HeizungRenderer',     'ident' => 'iahRenderHeizung',      'file' => $base . 'RenderHeizung.php'],
            ['name' => 'JalousieRenderer',    'ident' => 'iahRenderJalousie',     'file' => $base . 'RenderJalousie.php'],
            ['name' => 'LichtRenderer',       'ident' => 'iahRenderLicht',        'file' => $base . 'RenderLicht.php'],
            ['name' => 'LüftungRenderer',     'ident' => 'iahRenderLueftung',     'file' => $base . 'RenderLueftung.php'],
            ['name' => 'GeraeteRenderer',     'ident' => 'iahRenderGeraete',      'file' => $base . 'RenderGeraete.php'],
            ['name' => 'BewaesserungRenderer','ident' => 'iahRenderBewaesserung', 'file' => $base . 'RenderBewaesserung.php'],
            ['name' => 'EinstellungsRender',  'ident' => 'iahRenderSettings',     'file' => $base . 'RenderSettings.php'],
            ['name' => 'ExternalRenderer',    'ident' => 'iahRenderExternal',     'file' => $base . 'RenderExternal.php'],
        ];

        foreach ($map as $def) {
            $this->ensureScriptTemplate($parent, $def['name'], $def['ident'], $def['file']);
        }
    }

    private function ensureScriptTemplate(int $parent, string $name, string $ident, string $template): int
    {
        $id = @IPS_GetObjectIDByIdent($ident, $parent);

        if (!$id) {
            $byName = @IPS_GetObjectIDByName($name, $parent);
            if ($byName) {
                $id = $byName;
                IPS_SetIdent($id, $ident);
            }
        }

        if (!$id) {
            $id = IPS_CreateScript(0);
            IPS_SetParent($id, $parent);
            IPS_SetName($id, $name);
            IPS_SetIdent($id, $ident);
        }

        if (is_file($template)) {
            $content = file_get_contents($template);
            if ($content !== false) {
                if (str_contains($content, '// IAH_PV_STATUS_QUESTION_INSERT')) {
                    $recognizer = file_get_contents(__DIR__ . '/resources/helpers/PvStatusQuestion.php');
                    $recognizer = is_string($recognizer)
                        ? preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/', '', $recognizer)
                        : null;
                    if (!is_string($recognizer) || !str_contains($recognizer, 'final class IAHPvStatusQuestion')) {
                        IPS_LogMessage('Alexa', 'Sprachskript nicht erneuert: PV-Spracherkennung fehlt.');
                        return (int)$id;
                    }
                    $content = str_replace('// IAH_PV_STATUS_QUESTION_INSERT',
                        'if (!class_exists(\'IAHPvStatusQuestion\', false)) {' . "\n" . $recognizer . "\n}", $content);
                }
                foreach (['IAH_HOUSE_QUERY_FAILURE_INSERT'=>['HouseQueryFailure.php','IAHHouseQueryFailure'],'IAH_UPS_INSERT'=>['Ups.php','IAHUps'],'IAH_XSENSE_INSERT'=>['XSense.php','IAHXSense'],'IAH_SECURITY_QUERY_INSERT'=>['SecurityQuery.php','IAHSecurityQuery'],'IAH_DOOR_CONTACT_QUERY_INSERT'=>['DoorContactQuery.php','IAHDoorContactQuery']] as $marker=>[$file,$class]) {
                    if (!str_contains($content,'// '.$marker)) continue;
                    $source=file_get_contents(__DIR__.'/resources/helpers/'.$file);
                    $source=is_string($source)?preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/','',$source):null;
                    if (!is_string($source)||!str_contains($source,'final class '.$class)) return (int)$id;
                    $content=str_replace('// '.$marker,"if (!class_exists('".$class."',false)) {\n".$source."\n}",$content);
                }
                if (str_contains($content, '// IAH_SYSTEM_HISTORY_INSERT')) {
                    $history=file_get_contents(__DIR__.'/resources/helpers/SystemHistoryQuery.php');
                    $history=is_string($history)?preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/','',$history):null;
                    if (!is_string($history)||!str_contains($history,'final class IAHSystemHistory')) return (int)$id;
                    $content=str_replace('// IAH_SYSTEM_HISTORY_INSERT',"if (!class_exists('IAHSystemHistory',false)) {\n".$history."\n}",$content);
                }
                if (str_contains($content, '// IAH_HEATING_SYSTEM_INSERT')) {
                    $heating = file_get_contents(__DIR__ . '/resources/helpers/HeatingSystemQuery.php');
                    $heating = is_string($heating)
                        ? preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/', '', $heating) : null;
                    if (!is_string($heating) || !str_contains($heating, 'final class IAHHeatingSystemQuery')) {
                        IPS_LogMessage('Alexa', 'Sprachskript nicht erneuert: Heizungsabfrage fehlt.');
                        return (int)$id;
                    }
                    $content = str_replace('// IAH_HEATING_SYSTEM_INSERT',
                        "if (!class_exists('IAHHeatingSystemQuery', false)) {\n" . $heating . "\n}", $content);
                }
                if (str_contains($content, '// IAH_HOME_CONNECT_INSERT')) {
                    $home = file_get_contents(__DIR__ . '/resources/helpers/HomeConnect.php');
                    $home = is_string($home) ? preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/', '', $home) : null;
                    if (!is_string($home) || !str_contains($home, 'final class IAHHomeConnect')) return (int)$id;
                    $content = str_replace('// IAH_HOME_CONNECT_INSERT', "if (!class_exists('IAHHomeConnect', false)) {\n" . $home . "\n}", $content);
                }
                if (str_contains($content, '// IAH_HOUSEHOLD_DEVICES_INSERT')) {
                    $adapter=file_get_contents(__DIR__.'/resources/helpers/HomeAssistantAppliances.php');
                    $adapter=is_string($adapter)?preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/','',$adapter):null;
                    if (!is_string($adapter)||!str_contains($adapter,'final class IAHHomeAssistantAppliances')) return (int)$id;
                    $household=file_get_contents(__DIR__.'/resources/helpers/HouseholdDevices.php');
                    $household=is_string($household)?preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/','',$household):null;
                    if (!is_string($household)||!str_contains($household,'final class IAHHouseholdDevices')) return (int)$id;
                    $content=str_replace('// IAH_HOUSEHOLD_DEVICES_INSERT',"if (!class_exists('IAHHomeAssistantAppliances', false)) {\n".$adapter."\n}\n"
                        ."if (!class_exists('IAHHouseholdDevices', false)) {\n".$household."\n}",$content);
                }
                if (str_contains($content, '// IAH_TAUERNWETTER_FORECAST_INSERT')) {
                    $forecast=file_get_contents(__DIR__.'/resources/helpers/TauernwetterForecast.php');
                    $forecast=is_string($forecast)?preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/','',$forecast):null;
                    if (!is_string($forecast)||!str_contains($forecast,'final class IAHTauernwetterForecast')) return (int)$id;
                    $content=str_replace('// IAH_TAUERNWETTER_FORECAST_INSERT',"if (!class_exists('IAHTauernwetterForecast', false)) {\n".$forecast."\n}",$content);
                }
                if (str_contains($content, '// IAH_WEATHER_STATION_INSERT')) {
                    $weather=file_get_contents(__DIR__.'/resources/helpers/WeatherStation.php');
                    $weather=is_string($weather)?preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/','',$weather):null;
                    if (!is_string($weather)||!str_contains($weather,'final class IAHWeatherStation')) return (int)$id;
                    $content=str_replace('// IAH_WEATHER_STATION_INSERT',"if (!class_exists('IAHWeatherStation', false)) {\n".$weather."\n}",$content);
                }
                if (str_contains($content, '// IAH_RENDERER_ACTION_DIAGNOSTICS_INSERT')) {
                    $helper = file_get_contents(__DIR__ . '/resources/helpers/RendererActionDiagnostics.php');
                    $helper = is_string($helper)
                        ? preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/', '', $helper)
                        : null;
                    if (!is_string($helper) || !str_contains($helper, 'function iah_renderer_action_dispatch(')) {
                        IPS_LogMessage('Alexa', 'Renderer nicht erneuert: Variablenaktions-Diagnose fehlt.');
                        return (int)$id;
                    }
                    $content = str_replace('// IAH_RENDERER_ACTION_DIAGNOSTICS_INSERT',
                        'if (!function_exists(\'iah_renderer_action_dispatch\')) {' . "\n" . $helper . "\n}", $content);
                }
                // KIHouseController wird als IPS-Skript gespeichert: relative
                // Modulpfade existieren zur Ausfuehrungszeit dort NICHT.
                // Deshalb die zentrale Typ-Registry beim Installieren
                // in die Vorlage einbetten (eine Quelle im Repository).
                if ($ident === 'kiHouseControllerScript') {
                    $context = file_get_contents(__DIR__ . '/src/HouseQuestionContext.php');
                    if (!is_string($context) || !str_contains($content, '// IAH_HOUSE_QUESTION_CONTEXT_INSERT')) {
                        IPS_LogMessage('Alexa', 'KIHouseController nicht erneuert: Etagenauflösung fehlt.');
                        return (int)$id;
                    }
                    $context = preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/', '', $context);
                    if (!is_string($context)) return (int)$id;
                    $content = str_replace('// IAH_HOUSE_QUESTION_CONTEXT_INSERT',
                        'if (!class_exists(\'IAHHouseQuestionContext\', false)) {' . "\n" . $context . "\n}", $content);
                    $registryFile = dirname(__DIR__) . '/RoomsCatalogConfigurator/libs/DeviceTypeRegistry.php';
                    $registry = is_file($registryFile) ? file_get_contents($registryFile) : false;
                    if (!is_string($registry) || strpos($registry, 'final class RCCDeviceTypeRegistry') === false) {
                        IPS_LogMessage('Alexa', 'KIHouseController nicht erneuert: zentrale Geraeteregistry fehlt.');
                        return (int)$id;
                    }
                    $registry = preg_replace('/^<\\?php\\s*declare\\(strict_types=1\\);\\s*/', '', $registry);
                    if (!is_string($registry) || !str_contains($content, '// IAH_DEVICETYPE_REGISTRY_INSERT')) {
                        IPS_LogMessage('Alexa', 'KIHouseController nicht erneuert: Registry-Platzhalter ungueltig.');
                        return (int)$id;
                    }
                    $content = str_replace('// IAH_DEVICETYPE_REGISTRY_INSERT',
                        'if (!class_exists(\'RCCDeviceTypeRegistry\', false)) {' . "\n"
                        . $registry . "\n" . '}', $content);

                    // Wie bei der zentralen Typ-Registry laeuft die Query-Engine
                    // im erzeugten Symcon-Skript ohne Modul-Dateipfade.
                    $queryFile = __DIR__ . '/resources/helpers/HouseQueryEngine.php';
                    $query = is_file($queryFile) ? file_get_contents($queryFile) : false;
                    if (!is_string($query)
                        || !str_contains($query, 'function iah_ai_query_house(')
                        || !str_contains($content, '// IAH_HOUSE_QUERY_ENGINE_INSERT')) {
                        IPS_LogMessage('Alexa', 'KIHouseController nicht erneuert: KI-Query-Engine fehlt.');
                        return (int)$id;
                    }
                    $query = preg_replace('/^<\\?php\\s*declare\\(strict_types=1\\);\\s*/', '', $query);
                    if (!is_string($query)) return (int)$id;
                    $content = str_replace('// IAH_HOUSE_QUERY_ENGINE_INSERT',
                        'if (!function_exists(\'iah_ai_query_house\')) {' . "\n"
                        . $query . "\n" . '}', $content);

                    // Auch die Archiv-Historie muss im zur Laufzeit generierten
                    // IP-Symcon-Skript eingebettet sein, statt require __DIR__.
                    $archiveFile = __DIR__ . '/resources/helpers/ArchiveHistoryEngine.php';
                    $archiveSource = is_file($archiveFile) ? file_get_contents($archiveFile) : false;
                    if (!is_string($archiveSource)
                        || !str_contains($archiveSource,'function iah_archive_query(')
                        || !str_contains($content,'// IAH_ARCHIVE_HISTORY_ENGINE_INSERT')) {
                        IPS_LogMessage('Alexa','KIHouseController nicht erneuert: ArchiveHistoryEngine fehlt.');
                        return (int)$id;
                    }
                    $archiveSource = preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/','',$archiveSource);
                    if (!is_string($archiveSource)) return (int)$id;
                    $content = str_replace('// IAH_ARCHIVE_HISTORY_ENGINE_INSERT',
                        'if (!function_exists(\'iah_archive_query\')) {' . "\n"
                        . $archiveSource . "\n" . '}', $content);

                    // V3.6: publish provider-based HuaweiPV read-only query
                    // engine as part of generated Symcon KIHouseController.
                    $energyFile = __DIR__.'/resources/helpers/EnergyQueryEngine.php';
                    $energySource=is_file($energyFile)?file_get_contents($energyFile):false;
                    if(!is_string($energySource)
                        || !str_contains($energySource,'function iah_energy_query(')
                        || !str_contains($content,'// IAH_ENERGY_QUERY_ENGINE_INSERT')) {
                        IPS_LogMessage('Alexa',
                            'KIHouseController nicht erneuert: Energie-Datenquellen-Engine fehlt.');
                        return (int)$id;
                    }
                    $energySource=preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/',
                        '',$energySource);
                    if(!is_string($energySource))return (int)$id;
                    $content=str_replace('// IAH_ENERGY_QUERY_ENGINE_INSERT',
                        'if (!function_exists(\'iah_energy_query\')) {'."\n"
                        .$energySource."\n".'}',$content);
                    $irrigation=file_get_contents(__DIR__.'/resources/helpers/IrrigationQueryEngine.php');
                    $irrigation=is_string($irrigation)
                        ?preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/','',$irrigation):null;
                    if (!is_string($irrigation)||!str_contains($content,'// IAH_IRRIGATION_QUERY_ENGINE_INSERT')) {
                        IPS_LogMessage('Alexa','KIHouseController nicht erneuert: Bewässerungsabfrage fehlt.');
                        return (int)$id;
                    }
                    // The generated IPS script cannot resolve module-relative require_once paths.
                    $season=file_get_contents(dirname(__DIR__).'/libs/IrrigationSeason120.php');
                    $season=is_string($season)?preg_replace('/^<\?php\s*declare\(strict_types=1\);\s*/','',$season):null;
                    $seasonRequire="require_once dirname(__DIR__,3).'/libs/IrrigationSeason120.php';";
                    if(!is_string($season)||!str_contains($season,'final class IAHIrrigationSeason120')
                        ||substr_count($irrigation,$seasonRequire)!==1){
                        IPS_LogMessage('Alexa','KIHouseController nicht erneuert: Bewässerung-Saison fehlt.');
                        return (int)$id;
                    }
                    $irrigation=str_replace($seasonRequire,'',$irrigation);
                    $content=str_replace('// IAH_IRRIGATION_QUERY_ENGINE_INSERT',
                        "if (!class_exists('IAHIrrigationSeason120', false)) {\n".$season."\n}\n"
                        ."if (!class_exists('IAHIrrigationQuery', false)) {\n".$irrigation."\n}",$content);
                }
                $content = IAHSymconScriptSource::normalize($content);
                IPS_SetScriptContent($id, $content);
            }
        }

        return (int) $id;
    }

    private function getRendererScriptId(string $ident, string $name): int
    {
        $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        if ($id) {
            return (int) $id;
        }

        $renderersCat = @IPS_GetObjectIDByIdent('iahRenderers', $this->InstanceID);
        if ($renderersCat) {
            $id = @IPS_GetObjectIDByIdent($ident, $renderersCat);
            if ($id) {
                return (int) $id;
            }
        }

        return $this->findScriptIdByName($name);
    }

    private function findScriptIdByName(string $name): int
    {
        $local = @IPS_GetObjectIDByName($name, $this->InstanceID);
        if ($local) {
            return (int) $local;
        }

        $global = @IPS_GetObjectIDByName($name, 0);
        return (int) $global;
    }

    private function ensureRoomsCatalogTemplate(int $parent): int
    {
        $name = 'RoomsCatalog';
        $ident = 'roomsCatalog';
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        $isNew = false;

        if (!$id) {
            $byName = @IPS_GetObjectIDByName($name, $parent);
            if ($byName) {
                $id = $byName;
                IPS_SetIdent($id, $ident);
            }
        }

        if (!$id) {
            $id = IPS_CreateScript(0);
            IPS_SetParent($id, $parent);
            IPS_SetName($id, $name);
            IPS_SetIdent($id, $ident);
            $isNew = true;
        }

        if ($isNew) {
            $template = __DIR__ . '/resources/helpers/RoomsCatalog.php';
            if (is_file($template)) {
                $content = file_get_contents($template);
                if ($content !== false) {
                    IPS_SetScriptContent($id, $content);
                }
            }
        }

        return (int) $id;
    }

    private function ensureSystemConfigurationScript(int $settingsCat, int $helperCat): int
    {
        $parent = $settingsCat;
        $ident = 'iahSystemConfiguration';
        $name = 'SystemConfiguration';
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        $isNew = false;

        if (!$id) {
            $byName = @IPS_GetObjectIDByName($name, $parent);
            if ($byName) {
                $id = $byName;
                IPS_SetIdent($id, $ident);
            }
        }

        if (!$id) {
            $id = IPS_CreateScript(0);
            IPS_SetParent($id, $parent);
            IPS_SetName($id, $name);
            IPS_SetIdent($id, $ident);
            $isNew = true;
        }

        if ($isNew || $this->scriptContentIsEmpty((int) $id)) {
            $snapshot = $this->buildSystemConfigurationSnapshot($settingsCat, $helperCat);
            $content = "<?php\nreturn " . var_export($snapshot, true) . ";\n";
            IPS_SetScriptContent($id, $content);
        }

        return (int) $id;
    }

    /**
     * V3.3.3: Staging einmalig initialisieren, danach NICHT automatisch ändern.
     * Der produktive Inhalt wird exakt übernommen, auch wenn er eigene Felder,
     * Kommentare oder Formatierungen enthält.
     */
    private function ensureSystemConfigurationStagingScripts(int $settingsCat, int $fallbackProdId): void
    {
        $configuredId = $this->ReadPropertyInteger('SystemConfigScriptId');
        $sourceId = $configuredId > 0 && IPS_ScriptExists($configuredId)
            ? $configuredId : $fallbackProdId;
        $source = $this->getScriptContent($sourceId);
        if ($source === null || trim($source) === '') {
            return;
        }

        $this->ensureUnmodifiedStagingScript(
            $settingsCat, 'SystemConfigurationEdit', 'iahSystemConfigurationEdit', $source
        );
        $initialBackup = [
            'schemaVersion' => 1,
            'snapshots' => [[
                'name' => date('Y-m-d_H-i-s').' SystemConfiguration_PROD_Backup_initial',
                'createdAt' => date('c'),
                'reason' => 'initial_v3_3_3',
                'sourceScriptId' => $sourceId,
                'sha256' => hash('sha256', $source),
                // Originaltext, keine verlustbehaftete Array-Konvertierung.
                'phpSource' => $source,
            ]],
        ];
        $this->ensureUnmodifiedStagingScript(
            $settingsCat, 'SystemConfiguration_Backup', 'iahSystemConfigurationBackup',
            "<?php\nreturn " . var_export($initialBackup, true) . ";\n"
        );
    }

    private function ensureUnmodifiedStagingScript(int $parent, string $name, string $ident, string $initialContent): int
    {
        $id = $this->getObjectIDByIdentOrName($parent, $ident, $name);
        if ($id > 0) {
            // Bereits vorhandene EDIT-/Backup-Skripte niemals überschreiben.
            return $id;
        }
        $id = IPS_CreateScript(0);
        IPS_SetParent($id, $parent);
        IPS_SetName($id, $name);
        IPS_SetIdent($id, $ident);
        IPS_SetScriptContent($id, $initialContent);
        return (int) $id;
    }

    /** @return array{prod:int,edit:int,backup:int} */
    private function systemConfigurationScriptIds(int $settingsCat): array
    {
        if ($settingsCat <= 0) {
            return ['prod' => 0, 'edit' => 0, 'backup' => 0];
        }
        $configured = $this->ReadPropertyInteger('SystemConfigScriptId');
        $local = $this->getObjectIDByIdentOrName($settingsCat, 'iahSystemConfiguration', 'SystemConfiguration');
        return [
            'prod' => $configured > 0 && IPS_ScriptExists($configured) ? $configured : $local,
            'edit' => $this->getObjectIDByIdentOrName($settingsCat, 'iahSystemConfigurationEdit', 'SystemConfigurationEdit'),
            'backup' => $this->getObjectIDByIdentOrName($settingsCat, 'iahSystemConfigurationBackup', 'SystemConfiguration_Backup'),
        ];
    }

    private function scriptContentIsEmpty(int $scriptId): bool
    {
        if ($scriptId <= 0 || !IPS_ScriptExists($scriptId)) {
            return true;
        }

        if (function_exists('IPS_GetScriptContent')) {
            $content = @IPS_GetScriptContent($scriptId);
            if (is_string($content)) {
                $trimmed = trim($content);
                return $trimmed === '' || $trimmed === '<?php';
            }
        }

        $file = @IPS_GetScriptFile($scriptId);
        if (is_string($file) && $file !== '' && is_file($file)) {
            $content = @file_get_contents($file);
            if (is_string($content)) {
                $trimmed = trim($content);
                return $trimmed === '' || $trimmed === '<?php';
            }
        }

        return false;
    }

    private function getScriptContent(int $scriptId): ?string
    {
        if ($scriptId <= 0 || !IPS_ScriptExists($scriptId)) {
            return null;
        }

        if (function_exists('IPS_GetScriptContent')) {
            $content = @IPS_GetScriptContent($scriptId);
            if (is_string($content)) {
                return $content;
            }
        }

        $file = @IPS_GetScriptFile($scriptId);
        if (is_string($file) && $file !== '' && is_file($file)) {
            $content = @file_get_contents($file);
            if (is_string($content)) {
                return $content;
            }
        }

        return null;
    }

    private function patchActionScriptTabScopedDirectCommands(int $scriptId): void
    {
        $content = $this->getScriptContent($scriptId);
        if (!is_string($content) || $content === '') {
            return;
        }

        $updated = $content;
        $guard = <<<'PHP'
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
PHP;

        if (strpos($updated, 'activeDomainKeyForDirectCommands') === false) {
            if (strpos($updated, '$activeDomainPrefForDirectCommands = $getDomainPref($V);') !== false) {
                $updated = preg_replace(
                    '/\n\s*\$activeDomainPrefForDirectCommands = \$getDomainPref\(\$V\);\R\s*\$insideDomainTab = \(\$activeDomainPrefForDirectCommands !== \'\'\);\R\s*\R\s*if \(!\$insideDomainTab && gr_match_maehroboter\(/',
                    "\n" . $guard . "\n\n        if (!\$insideDomainTab && gr_match_maehroboter(",
                    $updated,
                    1
                ) ?? $updated;
            } else {
                $updated = str_replace(
                    '        if (gr_match_maehroboter(',
                    $guard . "\n\n        if (!\$insideDomainTab && gr_match_maehroboter(",
                    $updated
                );
            }
        }

        if (strpos($updated, "\$insideDomainTab ? ['matched' => false] : gr_parse_roborock(") === false) {
            $updated = str_replace(
                '        $roborock = gr_parse_roborock(',
                "        \$roborock = \$insideDomainTab ? ['matched' => false] : gr_parse_roborock(",
                $updated
            );
        }

        if ($updated !== $content) {
            IPS_SetScriptContent($scriptId, $updated);
        }
    }


    /**
     * Sicherheitsmigration für bereits bestehende/angepasste Action-Skripte.
     * Der Action-Quelltext wird beim Modulupdate bewusst NICHT komplett
     * überschrieben; deshalb den bestehenden alten REQUEST_RAW-Block gezielt
     * ersetzen. Andere benutzerdefinierte Funktionen bleiben erhalten.
     */
    private function patchActionScriptSafeRequestLogging(int $scriptId): void
    {
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        $content = $this->getScriptContent($scriptId);
        if (!is_string($template) || !is_string($content)) {
            return;
        }
        $begin = '        // IAH_SAFE_REQUEST_LOG_BEGIN';
        $end = '        // IAH_SAFE_REQUEST_LOG_END';
        $from = strpos($template, $begin);
        $to = strpos($template, $end, $from === false ? 0 : $from);
        if ($from === false || $to === false) {
            return;
        }
        $safe = substr($template, $from, $to + strlen($end) - $from);
        $oldFrom = strpos($content, $begin);
        $oldTo = $oldFrom === false ? false : strpos($content, $end, $oldFrom);
        if ($oldFrom !== false && $oldTo !== false) {
            $updated = substr_replace($content, $safe, $oldFrom, $oldTo + strlen($end) - $oldFrom);
        } else {
            $oldFrom = strpos($content, '        // REQUEST_RAW immer loggen bei LOG_LEVEL info + debug');
            $oldTo = $oldFrom === false ? false : strpos($content, '    } catch (Throwable $e) {', $oldFrom);
            if ($oldFrom === false || $oldTo === false) {
                // Keine bekannte REQUEST_RAW-Version: niemals Fremdcode zerstören.
                IPS_LogMessage('Alexa', 'SecurityMigration: REQUEST_RAW-Block nicht erkannt; Action-Skript manuell prüfen.');
                return;
            }
            $updated = substr_replace($content, $safe . "\n", $oldFrom, $oldTo - $oldFrom);
        }
        // Weitere bekannte Diagnosezeilen aus älteren Action-Skripten maskieren.
        $updated = str_replace(
            "IPS_LogMessage('Alexa', 'REQUEST_RAW error: ' . \$e->getMessage());",
            "IPS_LogMessage('Alexa', 'REQUEST_META errorType=' . get_class(\$e));",
            $updated
        );
        $updated = str_replace(
            "\$log('debug', 'HomeAgentVoice.recognized_text', ['text' => \$homeAgentSpokenQuestion]);",
            "\$log('debug', 'HomeAgentVoice.recognized_text', ['chars' => mb_strlen(\$homeAgentSpokenQuestion, 'UTF-8')]);",
            $updated
        );
        $updated = str_replace(
            "\$log('debug', 'KIIntentParser.trigger.' . \$reason, ['text' => \$text]);",
            "\$log('debug', 'KIIntentParser.trigger.' . \$reason, ['chars' => mb_strlen(\$text, 'UTF-8')]);",
            $updated
        );
        // Der Home-Agent-Hook wird bereits direkt davor aus dem sicheren
        // Action-Template aktualisiert; ein zweiter String-Patch ist unnötig.
        if ($updated !== $content) {
            IPS_SetScriptContent($scriptId, $updated);
            IPS_LogMessage('Alexa', 'SecurityMigration: Alexa-Action-Logging ohne Zugangsdaten aktualisiert.');
        }
    }

    /**
     * Der KI-Sprachrouter sitzt im HOME_AGENT_VOICE_HOOK, der eigentliche
     * UI-Override aber direkt DANACH. Ältere Installationen behalten ihre
     * Action-Skripte. Deshalb bei Modulupdates auch den UI-Override gezielt
     * migrieren, damit "Licht" über HomeAgentFrageIntent wirklich navigiert.
     *
     * Es wird nur der klar erkennbare, kleine UI-Override-Bereich ersetzt;
     * komplette Action-Skripte und lokale andere Anpassungen bleiben erhalten.
     */
    private function patchActionScriptVoiceNavigation(int $scriptId): void
    {
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        $current = $this->getScriptContent($scriptId);
        if (!is_string($template) || !is_string($current)) return;

        $start = '        // IAH_VOICE_NAVIGATION_BEGIN';
        $end = '        // IAH_VOICE_NAVIGATION_END';
        $templateStart = strpos($template, $start);
        $templateEnd = strpos($template, $end, $templateStart === false ? 0 : $templateStart);
        if ($templateStart === false || $templateEnd === false) return;
        $nav = substr($template, $templateStart, $templateEnd + strlen($end) - $templateStart);
        $existingStart = strpos($current, $start);
        $existingEnd = $existingStart === false ? false : strpos($current, $end, $existingStart);
        if ($existingStart !== false && $existingEnd !== false) {
            $updated = substr_replace($current, $nav, $existingStart, $existingEnd + strlen($end) - $existingStart);
        } else {
            $existingStart = strpos($current, '        // FRÜHER, HARTER UI-OVERRIDE');
            $nextBlock = "        if (is_array(\$APL['args']) && count(\$APL['args']) >= 2 && (string)\$APL['args'][0] === 'GetHaus') {";
            $existingEnd = $existingStart === false ? false : strpos($current, $nextBlock, $existingStart);
            if ($existingStart === false || $existingEnd === false) {
                IPS_LogMessage('Alexa', 'VoiceRouter.migration: bestehender UI-Block nicht erkannt; bitte Action-Skript prüfen.');
                return;
            }
            $oldBlock = substr($current, $existingStart, $existingEnd - $existingStart);
            if (strpos($oldBlock, '$navForce = false;') === false
                || strpos($oldBlock, '$forcedDevice = null;') === false) {
                IPS_LogMessage('Alexa', 'VoiceRouter.migration: unbekannter UI-Block; kein Überschreiben.');
                return;
            }
            $updated = substr_replace($current, $nav . "\n", $existingStart, $existingEnd - $existingStart);
        }

        // Auch die vorherige Hauptmenü-Route aus einer älteren Installation
        // muss den neuen VoiceRouter-Back- und Home-Kontext berücksichtigen.
        if (strpos($updated, '$__route = $iahVoiceForceHome ?') === false) {
            $oldRoute = '        $__route = null;';
            $newRoute = "        \$__route = \$iahVoiceForceHome ? 'main_launch' : null;";
            if (strpos($updated, $oldRoute) !== false) {
                $updated = str_replace($oldRoute, $newRoute, $updated);
            }
        }
        // Bestehende Action-Skripte werden beim Modulupdate absichtlich
        // nicht komplett überschrieben. Daher den konkreten Fehler aus der
        // Live-Diagnose (isPlainGetHaus verdrängt navForce) mit migrieren.
        $oldPlain = "            && trim((string)\$rawUserText) === ''\n        );";
        $newPlain = "            && trim((string)\$rawUserText) === ''\n"
            . "            && !\$navForce // VoiceRouter: erkannte Kachel nie als leeres GetHaus-Hauptmenü behandeln\n"
            . "        );";
        if (strpos($updated, $oldPlain) !== false) {
            $updated = str_replace($oldPlain, $newPlain, $updated);
        }

        // Auch die endgültige Routenzuweisung nach dem Tabellen-Router
        // mitziehen. Dadurch wird die Kachel auch bei anderen Legacy-
        // Fallbacks nicht fälschlich wieder zu main_launch.
        $priorityBegin = '        // IAH_VOICE_ROUTE_PRIORITY_BEGIN';
        $priorityEnd = '        // IAH_VOICE_ROUTE_PRIORITY_END';
        $templateBegin = strpos($template, $priorityBegin);
        $templateEnd = $templateBegin === false ? false : strpos($template, $priorityEnd, $templateBegin);
        if ($templateBegin !== false && $templateEnd !== false) {
            $priority = substr($template, $templateBegin,
                $templateEnd + strlen($priorityEnd) - $templateBegin);
            $oldBegin = strpos($updated, $priorityBegin);
            $oldEnd = $oldBegin === false ? false : strpos($updated, $priorityEnd, $oldBegin);
            if ($oldBegin !== false && $oldEnd !== false) {
                $updated = substr_replace($updated, $priority, $oldBegin,
                    $oldEnd + strlen($priorityEnd) - $oldBegin);
            } else {
                $lazy = '        // --------- Lazy rooms nur wenn benötigt ---------';
                $lazyPos = strpos($updated, $lazy);
                if ($lazyPos !== false) {
                    $updated = substr_replace($updated, $priority . "\n\n", $lazyPos, 0);
                } else {
                    IPS_LogMessage('Alexa',
                        'VoiceRouter.migration: Route-Prioritätsabschnitt nicht erkannt; bitte Action-Skript prüfen.');
                }
            }
        }
        if ($updated !== $current) {
            IPS_SetScriptContent($scriptId, $updated);
            IPS_LogMessage('Alexa', 'VoiceRouter.migration: UI-Navigation und Route-Priorität aktualisiert.');
        }
    }

    private function patchActionScriptKIVoice(int $scriptId): void
    {
        $template = @file_get_contents(__DIR__ . '/resources/action_entry.php');
        $content = $this->getScriptContent($scriptId);
        if (!is_string($template) || !is_string($content)) {
            return;
        }
        $start = '        // HOME_AGENT_VOICE_HOOK_BEGIN';
        $end = '        // HOME_AGENT_VOICE_HOOK_END';
        $first = strpos($template, $start);
        $last = strpos($template, $end);
        if ($first === false || $last === false || $last < $first) {
            return;
        }
        $hook = substr($template, $first, $last + strlen($end) - $first);
        $existingStart = strpos($content, $start);
        $existingEnd = strpos($content, $end);
        if ($existingStart !== false && $existingEnd !== false && $existingEnd >= $existingStart) {
            $updated = substr_replace($content, $hook, $existingStart, $existingEnd + strlen($end) - $existingStart);
        } else {
            $pos = strpos($content, '        // FRÜHER, HARTER UI-OVERRIDE');
            if ($pos === false) {
                return;
            }
            $line = strrpos(substr($content, 0, $pos), "\n");
            $at = $line === false ? $pos : $line + 1;
            $updated = substr_replace($content, $hook . "\n\n", $at, 0);
        }
        $updated = str_replace('Sag mir einen Namen, zum Beispiel Küche oder Wohnzimmer.',
            'Wie soll ich das Gerät nennen?', $updated);
        if ($updated !== $content) {
            IPS_SetScriptContent($scriptId, $updated);
        }
    }

    private function buildSystemConfigurationSnapshot(int $settingsCat, int $helperCat): array
    {
        $root = $this->InstanceID;
        $getVar = function (int $parent, string $ident, string $name = ''): int {
            $id = @IPS_GetObjectIDByIdent($ident, $parent);
            if ($id) {
                return (int) $id;
            }
            if ($name !== '') {
                $byName = @IPS_GetObjectIDByName($name, $parent);
                if ($byName) {
                    IPS_SetIdent($byName, $ident);
                    return (int) $byName;
                }
            }
            return 0;
        };

        $resolveVar = static function (int $id): int {
            if ($id > 0 && IPS_VariableExists($id)) {
                return $id;
            }
            return 0;
        };

        $lueftungToggleVar = $getVar($settingsCat, 'lueftungToggle', 'lueftung_toggle');
        $diagCat = $this->getObjectIDByIdentOrName($root, 'iahDiag', 'Diagnose');
        if ($diagCat <= 0) {
            $diagCat = $root;
        }

        $pageMappings = $this->readPageMappingsProperty();
        $startPage = $this->deriveStartPage();
        $energieLegacy = $this->legacyPageIdFromMappings(
            $pageMappings,
            'energie',
            $this->ReadPropertyString('EnergiePageId')
        );
        $kameraLegacy = $this->legacyPageIdFromMappings(
            $pageMappings,
            'kamera',
            $this->ReadPropertyString('KameraPageId')
        );

        $var = [
            'BaseUrl'       => $this->ReadPropertyString('BaseUrl'),
            'TileTestEnabled' => $this->ReadPropertyBoolean('TileTestEnabled'),
            'TileTestVisualizationId' => $this->ReadPropertyInteger('TileTestVisualizationId'),
            'Source'        => $this->ReadPropertyString('Source'),
            'Token'         => $this->ReadPropertyString('Token'),
            'Passwort'      => $this->ReadPropertyString('Passwort'),
            'StartPage'     => $startPage,
            'LOG_LEVEL'     => $this->ReadPropertyString('LOG_LEVEL'),
            'WfcId'         => $this->ReadPropertyInteger('WfcId'),
            'EnergiePageId' => $energieLegacy,
            'KameraPageId'  => $kameraLegacy,
            'pageMappings'  => $pageMappings,
            'KIIntentParser' => $this->buildKiIntentParserConfig(),
            'ActionsEnabled' => [
                'heizung_stellen'     => $getVar($settingsCat, 'heizungStellen', 'heizung_stellen'),
                'jalousie_steuern'    => $getVar($settingsCat, 'jalousieSteuern', 'jalousie_steuern'),
                'licht_switches'      => $getVar($settingsCat, 'lichtSwitches', 'licht_switches'),
                'licht_dimmers'       => $getVar($settingsCat, 'lichtDimmers', 'licht_dimmers'),
                'lueft_stellen'       => $lueftungToggleVar,
                'lueftung_toggle'     => $lueftungToggleVar,
                'geraete_toggle'      => $getVar($settingsCat, 'geraeteToggle', 'geraete_toggle'),
                'bewaesserung_toggle' => $getVar($settingsCat, 'bewaesserungToggle', 'bewaesserung_toggle'),
                'szene_toggle'        => $getVar($settingsCat, 'szeneToggle', 'szene_toggle'),
            ],
            'DEVICE_MAP'     => $getVar($helperCat, 'deviceMapJson', 'DeviceMapJson'),
            'PENDING_DEVICE' => $getVar($helperCat, 'pendingDeviceId', 'PendingDeviceId'),
            'PENDING_STAGE'  => $getVar($helperCat, 'pendingStage', 'PendingStage'),
            'DOMAIN_FLAG'    => $getVar($root, 'domainFlag', 'domain_flag'),
            'SKILL_ACTIVE'   => $getVar($root, 'skillActive', 'skillActive'),
            'ACTIVE_TAB_STATE' => $getVar($root, 'activeTabState', 'activeTabState'),
            'lastVariableDevice' => $getVar($root, 'lastVarDevice', 'lastVariableDevice'),
            'lastVariableId'     => $getVar($root, 'lastVarId', 'lastVariableId'),
            'lastVariableAction' => $getVar($root, 'lastVarAction', 'lastVariableAction'),
            'lastVariableValue'  => $getVar($root, 'lastVarValue', 'lastVariableValue'),
            'ACTION_VAR'         => $getVar($diagCat, 'action', 'action'),
            'DEVICE_VAR'         => $getVar($diagCat, 'device', 'device'),
            'ROOM_VAR'           => $getVar($diagCat, 'room', 'room'),
            'SZENE_VAR'          => $getVar($diagCat, 'szene', 'szene'),
            'OBJECT_VAR'         => $getVar($diagCat, 'object', 'object'),
            'NUMBER_VAR'         => $getVar($diagCat, 'number', 'number'),
            'PROZENT_VAR'        => $getVar($diagCat, 'prozent', 'prozent'),
            'ALLES_VAR'          => $getVar($diagCat, 'alles', 'alles'),
            'AUSSEN_TEMP'    => $resolveVar($this->ReadPropertyInteger('VarAussenTemp')),
            'INFORMATION'    => $resolveVar($this->ReadPropertyInteger('VarInformation')),
            'MELDUNGEN'      => $resolveVar($this->ReadPropertyInteger('VarMeldungen')),
            'HEIZRAUM_IST'   => $resolveVar($this->ReadPropertyInteger('VarHeizraumIst')),
            'OG_GANG_IST'    => $resolveVar($this->ReadPropertyInteger('VarOgGangIst')),
            'TECHNIK_IST'    => $resolveVar($this->ReadPropertyInteger('VarTechnikIst')),
            'CoreHelpers'        => $getVar($helperCat, 'coreHelpersScript', 'CoreHelpers'),
            'DeviceMap'          => $getVar($helperCat, 'deviceMapScript', 'DeviceMap'),
            'RoomBuilderHelpers' => $getVar($helperCat, 'roomBuilderHelpersScript', 'RoomBuilderHelpers'),
            'DeviceMapWizard'    => $getVar($helperCat, 'deviceMapWizardScript', 'DeviceMapWizard'),
            'Lexikon'            => $getVar($helperCat, 'lexikonScript', 'Lexikon'),
            'KIIntentParserScript' => $getVar($helperCat, 'kiIntentParserScript', 'KI_IntentParser'),
        ];

        $scripts = [
            'ROUTE_ALL'           => $this->getRendererScriptId('iahRouteAllRenderer', 'Route_allRenderer'),
            'RENDER_MAIN'         => $this->getRendererScriptId('iahRenderLaunch', 'LaunchRequest'),
            'RENDER_SETTINGS'     => $this->getRendererScriptId('iahRenderSettings', 'EinstellungsRender'),
            'RENDER_EXTERNAL'     => $this->getRendererScriptId('iahRenderExternal', 'ExternalRenderer'),
            'RENDER_HEIZUNG'      => $this->getRendererScriptId('iahRenderHeizung', 'HeizungRenderer'),
            'RENDER_JALOUSIE'     => $this->getRendererScriptId('iahRenderJalousie', 'JalousieRenderer'),
            'RENDER_LICHT'        => $this->getRendererScriptId('iahRenderLicht', 'LichtRenderer'),
            'RENDER_LUEFTUNG'     => $this->getRendererScriptId('iahRenderLueftung', 'LüftungRenderer'),
            'RENDER_GERAETE'      => $this->getRendererScriptId('iahRenderGeraete', 'GeraeteRenderer'),
            'RENDER_BEWAESSERUNG' => $this->getRendererScriptId('iahRenderBewaesserung', 'BewaesserungRenderer'),
            'ROOMS_CATALOG'       => $getVar($settingsCat, 'roomsCatalog', 'RoomsCatalog'),
            'NORMALIZER'          => $getVar($helperCat, 'normalizerScript', 'Normalizer'),
        ];

        $requiredVars = ['CoreHelpers', 'DeviceMap', 'RoomBuilderHelpers', 'DeviceMapWizard', 'Lexikon', 'DEVICE_MAP', 'PENDING_DEVICE', 'PENDING_STAGE', 'DOMAIN_FLAG', 'SKILL_ACTIVE', 'ACTION_VAR', 'DEVICE_VAR', 'ROOM_VAR'];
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

        return [
            'var' => $var,
            'script' => $scripts,
            'missing' => $missing,
            'rendererDomains' => $this->readRendererDomainsProperty(),
            'launchCatalog' => $this->readLaunchCatalogProperty(),
        ];
    }

    /**
     * Rebind and re-check infrastructure and scripts; returns summary string
     */
    public function DiagRebind(): string
    {
        $this->EnsureInfrastructure();
        $S = $this->BuildScripts();
        $ok = [];
        foreach ($S as $k => $v) {
            $ok[] = $k . ':' . ($v ?: 0);
        }

        return 'Scripts: [' . implode(', ', $ok) . ']';
    }

    /**
     * Build and run a minimal test payload ('main_launch')
     */
    public function DiagTestLaunch(): string
    {
        $payload = ['route' => 'main_launch', 'aplSupported' => true];
        $router = new \IPSAlexaHaussteuerung\Router();
        $res = $router->route($payload, $this->BuildConfig());

        return $this->writeDiagnosticDump($res);
    }

    /**
     * Sends the custom JSON payload (from property DiagPayload) through the Router and stores the result
     * in dumpFile var + log
     */
    public function DiagSendCustom(): string
    {
        $json = $this->ReadPropertyString('DiagPayload');
        $payload = @json_decode($json, true);
        if (!is_array($payload)) {
            $payload = [];
        }

        $router = new \IPSAlexaHaussteuerung\Router();
        $res = $router->route($payload, $this->BuildConfig());
        $out = $this->writeDiagnosticDump($res);
        $this->log('info', 'DiagSendCustom result', ['len' => strlen($out)]);
        return $out;
    }

    private function writeDiagnosticDump(array $result): string
    {
        $out = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($out)) return '';
        $dumpId = (int) ($this->BuildVars()['vars']['dump_file'] ?? 0);
        if ($dumpId > 0) @SetValueString($dumpId, $out);
        return $out;
    }

    /**
     * Clears the dumpFile variable (Antwort-Vorschau)
     */
    public function DiagClearDump(): void
    {
        $dumpId = (int) ($this->BuildVars()['vars']['dump_file'] ?? 0);
        if ($dumpId > 0) {
            @SetValueString($dumpId, '');
        }
    }

    /**
     * Clears the recent log buffer
     */
    public function DiagClearLogs(): void
    {
        $logId = (int) ($this->BuildVars()['vars']['log_recent'] ?? 0);
        if ($logId > 0) {
            @SetValueString($logId, '');
        }
    }

    /**
     * Rebuilds renderer scripts and helper structure manually via the configuration form button.
     */
    public function ManualRefresh(): string
    {
        $this->log('info', 'Manual refresh requested from configuration form');
        $summary = $this->DiagRebind();
        $this->log('info', 'Manual refresh completed', ['summary' => $summary]);

        return 'alles neu aktualisiert';
    }

    private function readRendererDomainsProperty(?array $catalog=null): array
    {
        $raw = $this->ReadPropertyString('RendererDomains');
        $data = json_decode($raw, true);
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
            $base = $this->rendererDomainBase($route);
            $override = $this->rendererDomainDefaultsMap()[$route] ?? [];
            $custom = $this->sanitizeRendererDomainEntry($entry);
            $custom['route'] = $route;
            $map[$route] = array_merge($base, $override, $custom);
        }

        foreach ($this->rendererDomainDefaults() as $def) {
            $route = $def['route'];
            if (!isset($map[$route])) {
                $map[$route] = $def;
            } else {
                $map[$route] = array_merge($def, $map[$route]);
            }
        }

        $claimedDomains = [];
        foreach ($map as $entry) {
            $roomDomain = strtolower((string)($entry['roomDomain'] ?? ''));
            if ($roomDomain === '') {
                $roomDomain = strtolower((string)($entry['route'] ?? ''));
            }
            if ($roomDomain !== '') {
                $claimedDomains[$roomDomain] = true;
            }
        }

        $dynamicRoutes = $catalog===null
            ? $this->discoverRoomsCatalogTabDomains()
            : $this->extractRoomsCatalogTabDomains($catalog['rooms'] ?? $catalog,true);
        foreach ($dynamicRoutes as $route => $entry) {
            $roomDomain = strtolower((string)($entry['roomDomain'] ?? $route));
            if (isset($claimedDomains[$roomDomain])) {
                continue;
            }
            if (!isset($map[$route])) {
                $map[$route] = array_merge($this->rendererDomainBase($route), $entry);
            }
            $claimedDomains[$roomDomain] = true;
        }

        return array_values($map);
    }

    private function sanitizeRendererDomainEntry(array $entry): array
    {
        $out = [];
        $stringFields = ['logName', 'roomDomain', 'title', 'subtitle', 'speechEmpty', 'aplDoc', 'aplToken', 'toggleVarKey'];
        foreach ($stringFields as $key) {
            if (!array_key_exists($key, $entry)) {
                continue;
            }
            $val = trim((string)$entry[$key]);
            if ($val === '') {
                continue;
            }
            $out[$key] = $val;
        }

        return $out;
    }

    private function discoverRoomsCatalogTabDomains(): array
    {
        $settings = $this->getObjectIDByIdentOrName($this->InstanceID, 'iahSettings', 'Einstellungen');
        if ($settings <= 0) {
            return [];
        }

        $scriptId = $this->getObjectIDByIdentOrName($settings, 'roomsCatalog', 'RoomsCatalog');
        if ($scriptId <= 0 || !IPS_ScriptExists($scriptId)) {
            return [];
        }

        $path = IPS_GetScriptFile($scriptId);
        if (!is_string($path) || $path === '' || !is_file($path)) {
            return [];
        }

        try {
            $rooms = @include $path;
        } catch (\Throwable $e) {
            $rooms = null;
        }

        if (!is_array($rooms)) {
            return [];
        }

        $settingsConfigId = $this->systemConfigurationScriptIds($settings)['prod'];
        $system = $this->readConfigurationArrayFromScript($settingsConfigId);
        if (is_array($system) && is_array($system['navigation'] ?? null)) {
            $rooms = IAHSystemNavigationMigration::project($rooms, $system['navigation']);
        }
        return $this->extractRoomsCatalogTabDomains($rooms);
    }

    private function extractRoomsCatalogTabDomains(array $rooms,bool $includeSynonyms=false): array
    {
        $routes = [];
    
        foreach ($rooms as $room) {
            if (!is_array($room)) {
                continue;
            }
    
            $domains = (array)($room['domains'] ?? []);
            foreach ($domains as $domainKey => $definition) {
                $tabs = (array)($definition['tabs'] ?? []);
                if ($tabs === []) {
                    // nur Domains mit tabs
                    continue;
                }
    
                $baseDomain = strtolower((string)$domainKey);
                $route      = $this->normalizeRoomsCatalogDomainRoute($baseDomain, $tabs);
                if ($route === '' || isset($routes[$route])) {
                    continue;
                }
    
                $title = $this->inferRoomsCatalogDomainTitle($tabs, $route);
    
                $routes[$route] = [
                    'route'      => $route,
                    'roomDomain' => $baseDomain !== '' ? $baseDomain : $route,
                    'title'      => $title,
                    'logName'    => $title,
                ];
                if ($includeSynonyms) foreach ($tabs as $tab) {
                    if (!is_array($tab)) continue;
                    foreach ((array)($tab['synonyms'] ?? []) as $synonym) {
                        if (is_string($synonym)) $routes[$route]['synonyms'][] = $synonym;
                    }
                }
            }
        }
    
        return $routes;
    }

    private function normalizeRoomsCatalogDomainRoute(string $domainKey, array $tabs): string
    {
        $domainKey = strtolower($domainKey);
        $titleSlug = $this->slugifyRoute($this->inferRoomsCatalogDomainTitle($tabs, $domainKey));
        if ($titleSlug !== '') {
            return $titleSlug;
        }

        return $this->slugifyRoute($domainKey);
    }

    private function slugifyRoute(string $raw): string
    {
        $slug = strtolower(trim($raw));
        $slug = strtr($slug, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $slug = preg_replace('/[^a-z0-9]+/i', '-', $slug);
        $slug = trim((string)$slug, '-');

        return $slug;
    }

    private function inferRoomsCatalogDomainTitle(array $tabs, string $route): string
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

    private function rendererDomainDefaults(): array
    {
        $defaults = [];
        foreach ($this->rendererDomainDefaultsMap() as $route => $override) {
            $defaults[] = array_merge($this->rendererDomainBase($route), $override);
        }

        return $defaults;
    }

    private function rendererDomainDefaultsMap(): array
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

    private function cookingUploadPath(): string
    {
        return IPS_GetKernelDir() . 'kochmappe' . DIRECTORY_SEPARATOR . $this->InstanceID . '.docx';
    }

    private function cookingRecipes(string $path): array
    {
        clearstatcache(true, $path);
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'docx' || !is_file($path)) {
            throw new RuntimeException('Symcon findet dort keine DOCX-Datei. Bitte Pfad und Ordnerrechte prüfen.');
        }
        $file = @fopen($path, 'rb');
        if ($file === false) {
            throw new RuntimeException('Der Symcon-Dienst kann die Datei nicht öffnen. Bitte die Leserechte prüfen.');
        }
        $stat = fstat($file);
        fclose($file);
        $stamp = hash('sha256', IAHCookingCatalog::FORMAT_VERSION . ':' . $path . ':' . ($stat['mtime'] ?? '') . ':' . ($stat['size'] ?? '')
            . ':' . ($stat['ino'] ?? ''));
        $cached = json_decode($this->ReadAttributeString('CookingCatalog'), true);
        if (($cached['stamp'] ?? '') === $stamp && is_array($cached['recipes'] ?? null)) {
            return $cached['recipes'];
        }
        $recipes = IAHCookingCatalog::read($path, $this->cookingImageDirectory());
        $this->WriteAttributeString('CookingCatalog', json_encode(
            ['stamp'=>$stamp, 'recipes'=>$recipes], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $recipes;
    }

    private function cookingImageDirectory(): string
    {
        $directory = IPS_GetKernelDir() . 'user' . DIRECTORY_SEPARATOR . 'icons';
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Der Bilderordner für die Kochmappe ist nicht verfügbar.');
        }
        return $directory;
    }

    private function cookingDocumentStatus(): string
    {
        $path = $this->cookingUploadPath();
        if (!is_file($path)) {
            return 'Noch keine Word-Kochmappe ausgewählt.';
        }
        try {
            $recipes = $this->cookingRecipes($path);
            return 'Kochmappe aktiv und lesbar. ' . count($recipes) . ' Rezepte erkannt.';
        } catch (RuntimeException $error) {
            return $error->getMessage();
        } catch (Throwable $error) {
            return 'Die Word-Kochmappe konnte nicht eingelesen werden.';
        }
    }

    private function buildCookingForm(): array
    {
        return ['type'=>'ExpansionPanel', 'caption'=>'Kochen – Word-Kochmappe',
            'expanded'=>false, 'items'=>[
                ['type'=>'Label', 'name'=>'CookingDocumentStatus', 'caption'=>$this->cookingDocumentStatus()],
                ['type'=>'PopupButton', 'name'=>'CookingFilePicker', 'caption'=>'Word-Datei auswählen', 'popup'=>[
                    'caption'=>'Word-Kochmappe', 'closeCaption'=>'Abbrechen',
                    'items'=>[
                        ['type'=>'SelectFile', 'name'=>'CookingUpload', 'caption'=>'DOCX-Datei', 'extensions'=>'.docx'],
                        ['type'=>'Label', 'caption'=>'Beim Speichern öffnet Symcon die Datei und prüft die Rezeptüberschriften.']
                    ],
                    'buttons'=>[['caption'=>'Prüfen und speichern',
                        'onClick'=>'IAH_UploadCookingDocument($id, (string)$CookingUpload);']]
                ]],
                ['type'=>'CheckBox','name'=>'CookingAIEnabled',
                    'caption'=>'Freie Kochfragen an die KI senden (Frage, ggf. Rezept oder Gerätename)']
            ]];
    }

    public function UploadCookingDocument(string $encoded): void
    {
        $temporary = '';
        $stream = null;
        $saved = false;
        try {
            $length = strlen($encoded);
            if ($length === 0 || $length > 32 * 1024 * 1024) {
                throw new RuntimeException('Bitte eine DOCX-Datei bis 24 MiB auswählen.');
            }
            if ($length % 4 !== 0) {
                throw new RuntimeException('Die Datei konnte nicht übertragen werden.');
            }
            $target = $this->cookingUploadPath();
            $directory = dirname($target);
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('Der Symcon-Dienst kann den Ordner für die Kochmappe nicht anlegen.');
            }
            $temporary = $directory . DIRECTORY_SEPARATOR . bin2hex(random_bytes(12)) . '.tmp';
            $stream = @fopen($temporary, 'xb');
            if ($stream === false) {
                throw new RuntimeException('Der Symcon-Dienst kann die Kochmappe nicht speichern.');
            }
            // SelectFile already holds the Base64 string in memory. Keep the
            // decoded copy on disk and split at complete Base64 quartets.
            $blockSize = 32 * 1024;
            for ($offset = 0; $offset < $length; $offset += $blockSize) {
                $block = substr($encoded, $offset, $blockSize);
                $bytes = base64_decode($block, true);
                if ($bytes === false || $bytes === ''
                    || ($offset + $blockSize < $length && strlen($bytes) !== 3 * intdiv($blockSize, 4))) {
                    throw new RuntimeException('Die Datei konnte nicht übertragen werden.');
                }
                if (@fwrite($stream, $bytes) !== strlen($bytes)) {
                    throw new RuntimeException('Der Symcon-Dienst kann die Kochmappe nicht speichern.');
                }
            }
            $closed = fclose($stream);
            $stream = null;
            unset($encoded, $block, $bytes);
            if (!$closed) {
                throw new RuntimeException('Der Symcon-Dienst kann die Kochmappe nicht speichern.');
            }
            // Validate the document during upload. Images are extracted on
            // the next catalog read, without the upload payload in memory.
            $recipes = IAHCookingCatalog::read($temporary, null);
            if ($recipes === []) {
                throw new RuntimeException('Die Datei enthält keine erkennbaren Rezeptüberschriften.');
            }
            if (!@rename($temporary, $target)) {
                throw new RuntimeException('Der Symcon-Dienst kann die Kochmappe nicht ablegen.');
            }
            $this->WriteAttributeString('CookingCatalog', '{}');
            $this->WriteAttributeString('CookingChoices', '{}');
            $this->WriteAttributeString('CookingProgress', '{}');
            $result = 'Kochmappe erfolgreich gespeichert. ' . count($recipes) . ' Rezepte erkannt.';
            $saved = true;
        } catch (RuntimeException $error) {
            $result = $error->getMessage();
        } catch (Throwable $error) {
            $result = 'Die Word-Kochmappe konnte nicht verarbeitet werden.';
        } finally {
            if (is_resource($stream)) fclose($stream);
            if ($temporary !== '' && is_file($temporary)) @unlink($temporary);
        }
        if (!$saved) {
            echo $result;
            return;
        }
        // Symcon closes a PopupButton when its callback emits no output.
        $this->UpdateFormField('CookingDocumentStatus', 'caption', $result);
    }

    public function GetCookingResponse(string $spoken, string $event, string $value, bool $screen, string $conversation = ''): string
    {
        $path = $this->cookingUploadPath();
        $command = $event === '' ? IAHCookingAssistant::command($spoken) : [];
        $progressKey = $this->cookingProgressKey($conversation);
        $progress = $this->cookingProgress($progressKey);
        $mode = (string)($progress['mode'] ?? '');
        $insideMenu = in_array($mode, ['menu','recipe','advice'], true) || isset($progress['recipe']);
        if ($event === 'leave') {
            if ($insideMenu || isset($progress['pendingAdvice'])) $this->cookingProgress($progressKey, ['mode'=>'outside']);
            return '';
        }
        if ($event === 'emptyQuestion') {
            if (!$insideMenu) return '';
            $question = 'Was möchtest du zum Kochen wissen?';
            return json_encode(['speech'=>$question,'reprompt'=>$question], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        $backView = null;
        if ($event === 'back') {
            if (!in_array($mode, ['recipe','advice'],true) && !isset($progress['recipe']) && $value !== 'cooking') {
                if ($insideMenu) $this->cookingProgress($progressKey, ['mode'=>'outside']);
                return '';
            }
            $backView = $progress['back'] ?? ['kind'=>'all','page'=>0];
            [$event,$value] = match ($backView['kind'] ?? '') {
                'search' => ['searchPage',json_encode($backView,JSON_THROW_ON_ERROR)],
                'choices' => ['restoreChoices',''],
                'recipe' => ['recipe',(string)($backView['id'] ?? '')],
                default => ['page',(string)($backView['page'] ?? 0)]
            };
        }
        $awaitingDish = $progress['pendingAdvice'] ?? null;
        if ($event === '' && $command === [] && is_array($awaitingDish)
            && (int)($awaitingDish['until'] ?? 0) >= time()
            && $insideMenu && !IAHCookingAssistant::isOpenCookingQuestion($spoken)
            && IAHCookingCatalog::find([], $spoken) === []
            && preg_match('/^[\p{L}][\p{L}\p{M}\s-]{1,58}$/uD', trim($spoken))) {
            $role = (string)$awaitingDish['role'];
            $this->cookingProgress($progressKey, array_diff_key($progress,['pendingAdvice'=>true]));
            $question = 'Wie bereite ich '.trim($spoken).' mit dem genannten Küchengerät zu?';
            return json_encode($this->cookingAdviceResponse($question,['role'=>$role],$screen,$progressKey),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        if (($command['kind'] ?? '') === 'deviceAdvice') {
            $refersToDish = preg_match('/\b(?:dafuer|(?:das|es) (?:bei|mit|im|in|machen|garen|backen|kochen|zubereiten))\b/',
                IAHCookingCatalog::key($spoken)) === 1;
            $adviceRecipe = null;
            if ($refersToDish && !empty($progress['recipe']) && is_file($path)) {
                try { $adviceRecipe = array_column($this->cookingRecipes($path),null,'id')[$progress['recipe']] ?? null; }
                catch (Throwable $ignored) {}
            }
            if ($refersToDish && $adviceRecipe === null && ($mode !== 'advice' || empty($progress['advice']))) {
                $role = (string)$command['role'];
                $device = $this->cookingDevices()[$role]['name'] ?? 'diesem Gerät';
                $question = 'Welches Gericht möchtest du mit '.$device.' zubereiten?';
                $this->cookingProgress($progressKey, array_replace($progress,
                    ['mode'=>$insideMenu ? $mode : 'menu', 'pendingAdvice'=>['role'=>$role,'until'=>time()+120]]));
                return json_encode(['speech'=>$question,'reprompt'=>$question],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            }
            return json_encode($this->cookingAdviceResponse($spoken,$command,$screen,$progressKey,$adviceRecipe),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        $selection = match (true) {
            $event === 'open' => ['page'=>0],
            $event === 'page' && ctype_digit($value) => ['page'=>(int)$value],
            default => IAHCookingCatalog::find([], $spoken)
        };
        if ($path === '' || !is_file($path) || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'docx') {
            return ($event !== '' || $selection !== [] || ($command !== [] && empty($command['contextOnly'])))
                ? json_encode(['speech'=>'Die Kochmappe ist noch nicht eingerichtet.'], JSON_THROW_ON_ERROR) : '';
        }
        try {
            $recipes = $this->cookingRecipes($path);
        } catch (Throwable $error) {
            if ($event === '' && $selection === [] && ($command === [] || !empty($command['contextOnly']))) return '';
            return json_encode(['speech'=>'Die Kochmappe konnte nicht gelesen werden.'], JSON_THROW_ON_ERROR);
        }
        if ($event === 'searchPage' || ($command['kind'] ?? '') === 'search') {
            $query = $event === 'searchPage' && strlen($value) <= 1600 ? json_decode($value,true) : $command;
            if (!is_array($query)) return '';
            $reply = $this->cookingSearchResponse($recipes,$query,$screen,$event!=='searchPage');
            if (!empty($reply['searchMatches'])) {
                $this->cookingProgress($progressKey, ['mode'=>'menu','view'=>['kind'=>'search',
                    'terms'=>IAHCookingAssistant::terms((array)($query['terms'] ?? [])),
                    'few'=>!empty($query['few']),'page'=>(int)($query['page'] ?? 0)]]);
            }
            return json_encode($reply,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        if ($command !== [] && ($command['kind'] ?? '') !== 'question') {
            $reply = $this->cookingFollowUp($command,$spoken,$recipes,$progressKey);
            if ($reply !== null) return json_encode($reply,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        $contextKey = $conversation !== '' ? hash('sha256', $conversation) : '';
        $contexts = $contextKey !== '' ? json_decode($this->ReadAttributeString('CookingChoices'), true) : [];
        $contexts = is_array($contexts) ? $contexts : [];
        $pending = $contexts[$contextKey] ?? [];
        $number = $event === '' ? IAHCookingCatalog::choiceNumber($spoken) : 0;
        $hasChoiceView = $mode === 'menu' && ($progress['view']['kind'] ?? '') === 'choices';
        if ($hasChoiceView && isset($progress['view']['until'])) $pending = $progress['view'];
        $activeChoice = $number > 0 && (int)($pending['until'] ?? 0) >= time()
            && ($hasChoiceView || $mode === '' || ($mode === 'menu' && !isset($progress['view'])));
        if ($activeChoice) {
            $byId = array_column($recipes, null, 'id');
            $value = (string)($pending['ids'][$number - 1] ?? '');
            if (!isset($byId[$value])) {
                $selection = ['choices'=>$this->cookingRecipesByIds($recipes,$pending['ids'])];
            } else {
                $event = 'recipe';
            }
        }
        if ($event === 'recipe') {
            $selection = ['missing'=>true];
            foreach ($recipes as $recipe) {
                if ($recipe['id'] === $value) {
                    $selection = ['recipe'=>$recipe];
                    break;
                }
            }
        } elseif ($event === 'restoreChoices') {
            $matches = $this->cookingRecipesByIds($recipes,(array)($backView['ids'] ?? []));
            $selection = $matches !== [] ? ['choices'=>$matches] : ['page'=>0];
        } elseif ($event === '' && !$activeChoice) {
            $selection = IAHCookingCatalog::find($recipes, $spoken);
        }
        if (!empty($selection['choices'])) {
            $selection['choices'] = array_slice($selection['choices'], 0, 12);
        }
        if ($contextKey !== '' && $selection !== [] && (!empty($selection['choices']) || isset($contexts[$contextKey]))) {
            $now = time();
            $contexts = array_filter($contexts, static fn(array $context): bool => $context['until'] >= $now);
            unset($contexts[$contextKey]);
            if (!empty($selection['choices'])) {
                $contexts[$contextKey] = ['until'=>$now + 120, 'ids'=>array_column($selection['choices'], 'id')];
            }
            $this->WriteAttributeString('CookingChoices', json_encode(array_slice($contexts, -32, null, true), JSON_THROW_ON_ERROR));
        }
        if (($selection === [] || !empty($selection['missing'])) && $insideMenu && IAHCookingAssistant::isOpenCookingQuestion($spoken)) {
            $recipe = array_column($recipes,null,'id')[$progress['recipe'] ?? ''] ?? null;
            return json_encode($this->cookingAdviceResponse($spoken,$command,$screen,$progressKey,$recipe),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        if ($selection === []) return '';
        if (!empty($selection['missing'])) {
            $response = ['speech'=>'Dieses Rezept finde ich in der Kochmappe nicht.'];
        } elseif (!empty($selection['choices'])) {
            $recipes = array_values($selection['choices']);
            $this->cookingProgress($progressKey, ['mode'=>'menu','view'=>['kind'=>'choices',
                'ids'=>array_column($recipes,'id'),'until'=>time()+120]]);
            $options = [];
            foreach ($recipes as $index => $recipe) $options[] = ($index + 1) . '. ' . $recipe['title'];
            $prompt = 'Welches Rezept möchtest du? ' . implode('. ', $options) . '.';
            $response = ['speech'=>$event === 'restoreChoices' && $screen ? '' : $prompt,'reprompt'=>$prompt];
        } else {
            if (isset($selection['recipe'])) {
                $recipeId = $selection['recipe']['id'];
                $origin = $backView['back'] ?? $this->cookingSelectionView($progress,$recipes,$recipeId);
                $this->cookingProgress($progressKey, ['mode'=>'recipe','recipe'=>$recipeId,
                    'step'=>(int)($backView['step'] ?? 0),'back'=>$origin]);
                $selection['recommendation'] = IAHCookingAssistant::recommendations($selection['recipe'],$this->cookingDevices());
            } elseif (isset($selection['page'])) {
                $this->cookingProgress($progressKey, ['mode'=>'menu','view'=>['kind'=>'all','page'=>(int)$selection['page']]]);
            }
            $overviewSpeech = $recipes === [] ? 'Die Kochmappe enthält keine Rezeptüberschriften.'
                : ($event === 'page' && $screen ? '' : 'Kochen. Braten und Backen.');
            $response = ['speech'=>($backView !== null && $screen) ? '' : ($selection['recipe']['title']
                ?? $overviewSpeech)];
        }
        if ($screen && empty($selection['missing'])) {
            $response['apl'] = IAHCookingPresentation::render($recipes, $selection,
                $this->ReadPropertyString('BaseUrl'), $this->ReadPropertyString('Token'));
        }
        return json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function launchCatalogDefaults(): array
    {
        $file = __DIR__ . '/resources/helpers/LaunchCatalogDefaults.php';
        $defaults = @include $file;
        if (is_array($defaults)) {
            return $defaults;
        }

        return [
            'title' => 'HAUS VISUALISIERUNG',
            'subtitleTemplate' => 'Raumname: {{alexa}}',
            'footerText' => 'Wähle eine Kachel.',
            'logo' => 'Logo.png',
            'homeIcon' => 'HomeIcon.png',
            'headerIcon' => 'Icon.png',
            'tiles' => [],
        ];
    }

    private function readLaunchCatalogProperty(): array
    {
        $defaults = $this->launchCatalogDefaults();
        $raw = json_decode($this->ReadPropertyString('LaunchCatalog'), true);
        $tiles = [];
        if (is_array($raw)) {
            foreach ($raw as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $tile = $this->sanitizeLaunchCatalogEntry($entry);
                if ($tile !== null) {
                    $tiles[] = $tile;
                }
            }
        }
        if ($tiles === []) {
            $tiles = (array)($defaults['tiles'] ?? []);
        } else {
            $hasBundesliga = false;
            foreach ($tiles as $tile) {
                if (strtolower((string)($tile['id'] ?? '')) === 'bundesliga') {
                    $hasBundesliga = true;
                    break;
                }
            }
            if (!$hasBundesliga) {
                foreach ((array)($defaults['tiles'] ?? []) as $tile) {
                    if (strtolower((string)($tile['id'] ?? '')) === 'bundesliga') {
                        $tiles[] = $tile;
                        break;
                    }
                }
            }
        }

        $readString = static function (string $value, string $fallback): string {
            $trimmed = trim($value);
            return $trimmed !== '' ? $trimmed : $fallback;
        };

        return [
            'title' => $readString($this->ReadPropertyString('LaunchTitle'), (string) ($defaults['title'] ?? '')),
            'subtitleTemplate' => $readString(
                $this->ReadPropertyString('LaunchSubtitleTemplate'),
                (string) ($defaults['subtitleTemplate'] ?? '')
            ),
            'footerText' => $readString(
                $this->ReadPropertyString('LaunchFooterText'),
                (string) ($defaults['footerText'] ?? '')
            ),
            'logo' => $readString($this->ReadPropertyString('LaunchLogo'), (string) ($defaults['logo'] ?? 'Logo.png')),
            'homeIcon' => $readString(
                $this->ReadPropertyString('LaunchHomeIcon'),
                (string) ($defaults['homeIcon'] ?? 'HomeIcon.png')
            ),
            'headerIcon' => $readString(
                $this->ReadPropertyString('LaunchHeaderIcon'),
                (string) ($defaults['headerIcon'] ?? 'Icon.png')
            ),
            'tiles' => $tiles,
        ];
    }

    private function sanitizeLaunchCatalogEntry(array $entry): ?array
    {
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

        $actionType = (string)($entry['actionType'] ?? '');
        $target = trim((string)($entry['target'] ?? ''));
        if (in_array($actionType, ['route', 'ai_query'], true) && $target !== '') {
            $tile['actionType'] = $actionType;
            $tile['target'] = $target;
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

    private function pageMappingDefaults(): array
    {
        return [
            ['key' => 'energie', 'type' => 'wfc_item', 'value' => 'item2124', 'label' => 'Energie'],
            ['key' => 'kamera', 'type' => 'wfc_item', 'value' => 'item9907', 'label' => 'Kamera'],
        ];
    }

    private function readPageMappingsProperty(): array
    {
        $raw = json_decode($this->ReadPropertyString('PageMappings'), true);
        $map = [];
        if (is_array($raw)) {
            foreach ($raw as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $parsed = $this->sanitizePageMappingEntry($entry);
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
                'energie' => trim($this->ReadPropertyString('EnergiePageId')),
                'kamera'  => trim($this->ReadPropertyString('KameraPageId')),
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
            foreach ($this->pageMappingDefaults() as $entry) {
                $parsed = $this->sanitizePageMappingEntry($entry);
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

    private function sanitizePageMappingEntry(array $entry): ?array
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
        // Optional Classic WebFront source. Older mappings without this
        // property continue using the existing global WfcId.
        if ($type === 'wfc_item' && (int)($entry['wfcId'] ?? 0) > 0) {
            $normalized['wfcId'] = (int)$entry['wfcId'];
        }

        return $normalized;
    }

    private function legacyPageIdFromMappings(array $pageMappings, string $key, string $fallback): string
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

    private function findDefaultWfcPageId(array $pageMappings): string
    {
        if (isset($pageMappings['energie']) && ($pageMappings['energie']['type'] ?? '') === 'wfc_item') {
            $value = trim((string) ($pageMappings['energie']['value'] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        foreach ($pageMappings as $entry) {
            if (($entry['type'] ?? '') !== 'wfc_item') {
                continue;
            }
            $value = trim((string) ($entry['value'] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return trim($this->ReadPropertyString('EnergiePageId'));
    }

    private function deriveStartPage(): string
    {
        $raw = trim($this->ReadPropertyString('StartPage'));
        $wfcId = (int) $this->ReadPropertyInteger('WfcId');

        if ($raw !== '' && !preg_match('/^#?\d+$/', $raw)) {
            return $raw;
        }

        if ($wfcId > 0) {
            return '#' . $wfcId;
        }

        return $raw;
    }

    private function rendererDomainBase(string $route): array
    {
        $normalizedRoute = strtolower($route);
        $title = $normalizedRoute !== '' ? ucfirst($normalizedRoute) : 'Renderer';
        $tokenSlug = preg_replace('/[^a-z0-9]+/i', '', $normalizedRoute);
        if ($tokenSlug === '') {
            $tokenSlug = 'renderer';
        }

        return [
            'route'        => $normalizedRoute,
            'logName'      => $title,
            'roomDomain'   => 'devices',
            'title'        => $title,
            'subtitle'     => 'Steckdosen & mehr',
            'speechEmpty'  => 'Keine Einträge im RoomsCatalog konfiguriert.',
            'aplDoc'       => 'doc://alexa/apl/documents/' . $title,
            'aplToken'     => 'hv-' . $tokenSlug,
            'toggleVarKey' => $normalizedRoute . '_toggle',
        ];
    }
}
