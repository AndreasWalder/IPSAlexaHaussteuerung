<?php
declare(strict_types=1);

require_once __DIR__.'/../resources/helpers/OwnAudio.php';
require_once __DIR__.'/MusicQueue.php';
require_once __DIR__.'/MusicSettings.php';
require_once __DIR__.'/MusicApl.php';

trait IAHMusicTrait
{
    /** Prepare a merged copy only; the user saves/builds it in Alexa Developer Console. */
    public function PrepareHausmusikModel(string $raw): void
    {
        try {
            $intents=json_decode((string)file_get_contents(dirname(__DIR__,2).'/docs/Hausmusik_Intents_de-DE.json'),true,64,JSON_THROW_ON_ERROR);
            $result=IAHMusicModel::merge($raw,$intents);
            $this->UpdateFormField('AlexaIntentSyncJson','value',json_encode($result['model'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            $this->UpdateFormField('AlexaIntentSyncStatus','caption',count($result['added']).' fehlende Musik-Intents ergänzt. Bestehende Intents unverändert. JSON kopieren, in Alexa speichern und Modell bauen; anschließend Vorschau prüfen.');
        } catch(Throwable $ignored) {
            $this->UpdateFormField('AlexaIntentSyncStatus','caption','Bitte das vollständige Alexa-JSON mit vorhandenem GetHaus-Intent einfügen. Nichts wurde geändert.');
        }
    }

    private function musicProps(): array
    {
        $owner=IAHMusicSettings::owner($this->InstanceID);
        if ($owner<0) return array_replace(IAHMusicSettings::DEFAULTS,['OwnAudioQueueEnabled'=>false, 'configOwner'=>-1]);
        $artwork=['musicArtworkBase'=>$this->ReadPropertyString('BaseUrl'),'musicArtworkSource'=>$this->InstanceID];
        if ($owner>0) return IAHMusicSettings::legacy($owner)+['configOwner'=>$owner]+$artwork;
        $p=[];
        foreach (IAHMusicSettings::DEFAULTS as $name=>$default)
            $p[$name]=is_bool($default)?$this->ReadPropertyBoolean($name):(is_int($default)?$this->ReadPropertyInteger($name):$this->ReadPropertyString($name));
        return $p+['configOwner'=>0]+$artwork;
    }

    /** Stage only this tile using the existing revision-checked navigation editor. */
    public function HausmusikStageAplTile(): string
    {
        try {
            $p=$this->musicProps();
            if (!$p['OwnAudioEnabled']) return 'Hausmusik zuerst aktivieren und übernehmen.';
            $live=json_decode($this->ReadPropertyString('LaunchCatalog'),true,64,JSON_THROW_ON_ERROR);
            $draft=json_decode($this->visualNavigationReadProperty('LaunchCatalog'),true,64,JSON_THROW_ON_ERROR);
            if (!is_array($live)||!array_is_list($live)||!is_array($draft)||!array_is_list($draft))
                return 'Kachelkonfiguration ungültig. Keine Änderung.';
            // With an empty list the runtime uses defaults. Do not accidentally replace them.
            if ($draft===[]) $draft=$this->readLaunchCatalogProperty()['tiles']??[];
            $liveStatus=IAHMusicApl::tileStatus($live);
            $draftStatus=IAHMusicApl::tileStatus($draft);
            if ($liveStatus==='conflict'||$draftStatus==='conflict')
                return 'Schlüssel hausmusik ist bereits anders belegt. Bitte im APL-Editor prüfen.';
            if ($liveStatus==='ready'&&$draftStatus==='ready') return 'Hausmusik-Startkachel ist bereits in PROD.';
            if ($draftStatus==='ready') return 'Hausmusik ist bereits in EDIT. Änderungen prüfen und nach PROD übernehmen.';
            $draft[]=IAHMusicApl::TILE;
            $this->visualNavigationStageProperties(['LaunchCatalog'=>json_encode($draft,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
            return 'Hausmusik-Startkachel in EDIT angelegt. In der Haussteuerung APL-EDIT prüfen und nach PROD übernehmen.';
        } catch(Throwable $ignored) { return 'APL-Kachel konnte nicht in EDIT angelegt werden. PROD bleibt unverändert.'; }
    }

    /** The signed Alexa request supplies the current Echo's hashed device key.
     *  Never use Echo Remote, a client-supplied device ID, or a pending UI command here. */
    public function HausmusikAplEvent(string $key,string $argsJson,string $documentToken): string
    {
        $json=static fn(array $r):string=>json_encode($r,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
        try {
            if (strlen($argsJson)>4096) return $json(['handled'=>true,'speech'=>'Ungültige Musikauswahl.']);
            $args=json_decode($argsJson,true,16,JSON_THROW_ON_ERROR);
            $e=is_array($args)?IAHMusicApl::event($args,$documentToken):null;
            if ($e===null) return $json(['handled'=>false]);
            $p=$this->musicProps();
            if (!preg_match('/^[a-f0-9]{64}$/D',$key)||$e['command']==='invalid')
                return $json(IAHMusicQueue::result('apl_invalid','Ungültige Musikauswahl.'));
            $tiles=json_decode($this->ReadPropertyString('LaunchCatalog'),true);
            if (!is_array($tiles)||IAHMusicApl::tileStatus($tiles)!=='ready')
                return $json(IAHMusicQueue::result('apl_tile_missing','Hausmusik-Startkachel ist noch nicht veröffentlicht.'));
            if (!$p['OwnAudioEnabled']||!$p['OwnAudioNavEnabled'])
                return $json(IAHMusicQueue::result('apl_disabled','Hausmusik oder die Musikbibliothek ist deaktiviert.'));
            if ($e['command']==='browse') {
                $s=$this->musicState();$state=IAHMusicQueue::publicState($s['sessions'][$key]??[]);
                try {
                    $rows=IAHMusicCatalogue::browse($this->musicCall($p),$e['kind'],'',$e['id'],$e['offset']);
                    $error='';
                } catch(Throwable $ignored) { $rows=[];$error='Navidrome nicht erreichbar.'; }
                return $json(['handled'=>true,'code'=>$error===''?'apl_browse':'apl_nav_error','speech'=>'',
                    'apl'=>IAHMusicApl::page($e,$rows,$state,$error)]);
            }
            if (!$p['OwnAudioQueueEnabled']) return $json(IAHMusicQueue::result('apl_queue_disabled','Musikwarteschlange zuerst aktivieren.'));
            return $json($this->musicLocked(function(array &$s) use ($key,$p,$e):array {
                if (in_array($e['command'],['play','playFrom'],true)) {
                    $call=$this->musicCall($p);
                    $selected=$e['command']==='playFrom'
                        ? IAHMusicCatalogue::fromList($call,$e['kind'],$e['id'],$e['songId'],$e['index'])
                        : ['tracks'=>IAHMusicCatalogue::byId($call,$e['kind'],$e['id']),'position'=>0];
                    $tracks=$selected['tracks']??[];
                    if (!$tracks) return IAHMusicQueue::result('apl_no_tracks','Keine abspielbaren Titel gefunden.');
                    $echo=(int)(array_search($key,$s['mapping'],true)?:0);
                    $new=IAHMusicQueue::start($tracks,$echo);
                    $r=IAHMusicQueue::play($new,$p,(int)$selected['position']);
                    if (isset($r['directive'])) $s['sessions'][$key]=$new;
                    return $r;
                }
                if (!isset($s['sessions'][$key])) return IAHMusicQueue::result('apl_no_session','Auf diesem Echo läuft keine Hausmusik.');
                return IAHMusicQueue::control($s['sessions'][$key],$p,$e['control']);
            }));
        } catch(Throwable $ignored) { return $json(IAHMusicQueue::result('apl_error','Hausmusik konnte nicht verarbeitet werden.')); }
    }

    /** Only routing flags, never NAS credentials or stream URLs. */
    public function HausmusikRuntimeFlags(): string
    {
        try {
            $p=$this->musicProps();
            return json_encode(array_intersect_key($p,array_flip(['OwnAudioEnabled','OwnAudioQueueEnabled','OwnAudioEchoTestEnabled','configOwner'])));
        } catch(Throwable $ignored) { return json_encode(['OwnAudioEnabled'=>false,'OwnAudioQueueEnabled'=>false,'OwnAudioEchoTestEnabled'=>false,'configOwner'=>-1]); }
    }

    public function HausmusikDiagnostic(string $message): void
    {
        // Accept only bounded fixed diagnostic words/codes, not URLs, tokens or arbitrary exception strings.
        if (!preg_match('/^[A-Za-z0-9 ._=-]{1,200}$/D',$message)) return;
        try {
            IPS_LogMessage('Hausmusik',$message);
            $lock='IAH.MusicLog.'.$this->InstanceID;
            if (!IPS_SemaphoreEnter($lock,500)) return;
            try {
                $rows=json_decode($this->ReadAttributeString('HausmusikDiagnosticLog'),true);
                if (!is_array($rows)) $rows=[];
                $rows[]=['at'=>date('d.m.Y H:i:s'),'message'=>$message];
                $this->WriteAttributeString('HausmusikDiagnosticLog',json_encode(array_slice($rows,-200),JSON_THROW_ON_ERROR));
            } finally { IPS_SemaphoreLeave($lock); }
        } catch(Throwable $ignored) {}
    }

    public function HausmusikDiagnosticData(): string
    {
        try {
            $p=$this->musicProps(); $s=$this->musicState();
            $rows=json_decode($this->ReadAttributeString('HausmusikDiagnosticLog'),true);
            $tileRows=json_decode($this->ReadPropertyString('LaunchCatalog'),true);
            $sessions=[];
            foreach ($s['sessions']??[] as $q) $sessions[]=['echo'=>(int)($q['echo']??0),'status'=>(string)($q['status']??''),
                'tracks'=>count($q['tracks']??[]),'position'=>(int)($q['pos']??0)+1,
                'nextAvailable'=>isset($q['order'][(int)($q['pos']??0)+1])||!empty($q['loop']),
                'nextEnqueued'=>!empty($q['nextToken']),'interrupted'=>!empty($q['interrupted'])];
            $action=0; $migration=false;
            try {
                $action=$this->getActionScriptId();
                if ($action>0 && IPS_ScriptExists($action)) $migration=str_contains((string)$this->getScriptContent($action),'IAH_OWN_AUDIO_SETTINGS_V8');
            } catch(Throwable $ignored) {}
            return json_encode(['owner'=>(int)$p['configOwner'],'musicEnabled'=>$p['OwnAudioEnabled'],'queueEnabled'=>$p['OwnAudioQueueEnabled'],
                'navEnabled'=>$p['OwnAudioNavEnabled'],'navServerValid'=>IAHNavidrome::localServer($p['OwnAudioNavServer'])!==null,
                'navUserSet'=>$p['OwnAudioNavUser']!=='','navPasswordSet'=>$p['OwnAudioNavPassword']!=='',
                'proxyConfigured'=>IAHNavidrome::streamUrl($p,'config-check')!==null,
                'echoTestEnabled'=>$p['OwnAudioEchoTestEnabled'],'testEcho'=>(int)$p['OwnAudioTestEchoId'],
                'actionId'=>$action,'actionCurrent'=>$migration,'alexaStartTile'=>IAHMusicApl::tileStatus(is_array($tileRows)?$tileRows:[]),'sessions'=>$sessions,'mappedEchoes'=>count($s['mapping']??[]),
                'pending'=>is_array($s['pending']??null)&&($s['pending']['until']??0)>=time(),'logs'=>is_array($rows)?$rows:[]],
                JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        } catch(Throwable $ignored) {return '{"error":"diagnostic_unavailable","logs":[]}';}
    }
    public function HausmusikClearDiagnostic(): void
    {
        $lock='IAH.MusicLog.'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock,500)) return;
        try {$this->WriteAttributeString('HausmusikDiagnosticLog','[]');} finally {IPS_SemaphoreLeave($lock);}
    }

    public function HausmusikTestConnection(): string
    {
        try {
            $p=$this->musicProps();
            IAHNavidrome::request($p,'ping');
            $ok=IAHNavidrome::streamUrl($p,'config-check')!==null;
            $this->HausmusikDiagnostic($ok?'nav_connection_ok proxy_config_ok':'nav_connection_ok proxy_config_missing');
            return json_encode(['ok'=>$ok,'message'=>$ok?'Navidrome erreichbar; Proxy-Konfiguration formal gültig. Echo-Wiedergabe separat testen.':'Navidrome erreichbar; Proxy-Hostname oder Signaturschlüssel ungültig.']);
        } catch(Throwable $ignored) {
            $this->HausmusikDiagnostic('nav_connection_failed');
            return json_encode(['ok'=>false,'message'=>'Navidrome nicht erreichbar oder Anmeldung fehlgeschlagen.']);
        }
    }

    public function HausmusikTestEcho(): string
    {
        try {
            $p=$this->musicProps();$echo=(int)$p['OwnAudioTestEchoId'];$invocation=trim($p['OwnAudioTestInvocation']);
            if (!$p['OwnAudioEnabled'] || !$p['OwnAudioEchoTestEnabled'] || !$this->musicEchoValid($echo)
                || !function_exists('ECHOREMOTE_TextCommand') || !preg_match('/^[a-zA-ZäöüÄÖÜß][a-zA-ZäöüÄÖÜß ]{0,62}$/uD',$invocation))
                throw new RuntimeException('echo_not_ready');
            $ok=ECHOREMOTE_TextCommand($echo,'sage '.$invocation.' befehl musikprobe')===true;
            $this->HausmusikDiagnostic($ok?'echo_test_command_accepted':'echo_test_command_rejected');
            return json_encode(['ok'=>$ok,'message'=>$ok?'Musikprobe an ausgewähltes Echo gesendet. Noch keine bestätigte Wiedergabe.':'Echo Remote hat den Befehl abgelehnt.']);
        } catch(Throwable $ignored) {
            $this->HausmusikDiagnostic('echo_test_not_ready');
            return json_encode(['ok'=>false,'message'=>'Hausmusik, Musikprobe, einzelnes Echo und Aufrufname prüfen.']);
        }
    }

    private function musicCall(array $p): callable
    {
        if (!$p['OwnAudioEnabled'] || !$p['OwnAudioNavEnabled']) throw new RuntimeException('music_disabled');
        return static fn(string $method,array $params)=>IAHNavidrome::request($p,$method,$params);
    }
    private function musicState(): array
    {
        $s=json_decode($this->ReadAttributeString('HausmusikState'),true);
        return is_array($s)?$s+['sessions'=>[],'mapping'=>[],'pending'=>null]:['sessions'=>[],'mapping'=>[],'pending'=>null];
    }
    private function musicLocked(callable $fn): array
    {
        $lock='IAH.Music.'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 1000)) return ['handled'=>true,'code'=>'queue_busy','speech'=>'Hausmusik ist gerade beschäftigt.'];
        try {
            $s=$this->musicState();
            $r=$fn($s);
            // Bound persistent queue storage. No raw Alexa IDs, stream URLs, credentials or request bodies.
            if (count($s['sessions'])>24) {
                uasort($s['sessions'],static fn($a,$b)=>($b['updated']??0)<=>($a['updated']??0));
                $s['sessions']=array_slice($s['sessions'],0,24,true);
            }
            $this->WriteAttributeString('HausmusikState',json_encode($s,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
            return $r;
        } finally { IPS_SemaphoreLeave($lock); }
    }

    /** Called only by the installed Action script. The caller supplies SHA-256(deviceId), never a raw request. */
    public function HausmusikDispatch(string $key,string $type,string $intent,string $alias,string $token,int $offset): string
    {
        $p=$this->musicProps(); $result=['handled'=>false,'code'=>'queue_unhandled','speech'=>''];
        if (!$p['OwnAudioEnabled']) return json_encode($result);
        if ($intent==='HausmusikArtistIntent') { $intent='HausmusikPlayIntent'; $alias='musik von '.$alias; }
        if ($intent==='HausmusikTestIntent' || (!$p['OwnAudioQueueEnabled'] && in_array($intent,['HausmusikPlayIntent','HausmusikStopIntent'],true)))
            return json_encode(IAHOwnAudio::decide($p,$intent,$alias)+['handled'=>true],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        if (!$p['OwnAudioQueueEnabled']) return json_encode($result);
        try {
            if (!preg_match('/^[a-f0-9]{64}$/D',$key)) $key='';
            $offset=max(0,min(12*60*60*1000,$offset));
            $result=$this->musicLocked(function(array &$s) use ($p,$key,$type,$intent,$alias,$token,$offset): array {
                $event=str_starts_with($type,'AudioPlayer.') || str_starts_with($type,'PlaybackController.');
                $resolved=$key;
                // Audio events sometimes omit device context. A globally unique owned token suffices,
                // but never switch to a different device when a device context was supplied.
                if ($resolved==='' && $event && IAHMusicQueue::owned($token)) {
                    $matches=[];
                    foreach ($s['sessions'] as $k=>$session) if (($session['token']??'')===$token || ($session['nextToken']??'')===$token) $matches[]=$k;
                    if (count($matches)===1) $resolved=$matches[0];
                }
                if ($event) {
                    if ($resolved==='' || !isset($s['sessions'][$resolved])) return IAHMusicQueue::result('queue_event_unmatched');
                    $q=&$s['sessions'][$resolved];
                    if (str_starts_with($type,'PlaybackController.')) {
                        $cmd=['PlaybackController.NextCommandIssued'=>'next','PlaybackController.PreviousCommandIssued'=>'previous',
                            'PlaybackController.PauseCommandIssued'=>'pause','PlaybackController.PlayCommandIssued'=>'resume'][$type]??'';
                        if ($cmd==='') return IAHMusicQueue::result('queue_ignored');
                        // Some gateways omit AudioPlayer context on screen taps. The verified request
                        // for this skill and same device may control its existing (not ended) queue.
                        $sameToken=IAHMusicQueue::owned($token)&&($q['token']??'')===$token;
                        $sameDeviceTap=$token===''&&$key!==''&&$resolved===$key
                            && IAHMusicQueue::owned((string)($q['token']??''))
                            && in_array($q['status']??'', ['sent','playing','transition','paused','pausing'],true);
                        if (!$sameToken&&!$sameDeviceTap) return IAHMusicQueue::result('queue_stale');
                        return IAHMusicQueue::control($q,$p,$cmd);
                    }
                    return IAHMusicQueue::event($q,$p,$type,$token,$offset);
                }
                if ($intent==='HausmusikUiIntent') {
                    if (!$p['OwnAudioEchoTestEnabled'] || $resolved==='') return IAHMusicQueue::result('queue_target_missing','Musikstart nicht verfügbar.');
                    $pending=$s['pending'];
                    if (!is_array($pending) || ($pending['until']??0)<time()) {
                        $s['pending']=null; return IAHMusicQueue::result('queue_no_pending','Keine Musikauswahl vorhanden.');
                    }
                    $echo=(int)$pending['echo'];
                    $mapped=$s['mapping'][(string)$echo]??'';
                    if (($mapped!=='' && $mapped!==$resolved) || in_array($resolved,array_diff_key($s['mapping'],[(string)$echo=>true]),true)) {
                        return IAHMusicQueue::result('queue_wrong_echo','Dieses Echo ist nicht das ausgewählte Gerät.');
                    }
                    // First explicit, targeted text request binds the device; never fan out.
                    $s['pending']=null;
                    if (($pending['command']??'')==='play') {
                        $new=IAHMusicQueue::start($pending['tracks']??[],$echo);
                        $r=IAHMusicQueue::play($new,$p,0);
                        if (isset($r['directive'])) { $s['mapping'][(string)$echo]=$resolved; $s['sessions'][$resolved]=$new; }
                        return $r;
                    }
                    if ($mapped!==$resolved || !isset($s['sessions'][$resolved])) return IAHMusicQueue::result('queue_empty','Keine Hausmusik-Wiedergabe vorhanden.');
                    return IAHMusicQueue::control($s['sessions'][$resolved],$p,(string)$pending['command']);
                }
                if ($intent==='HausmusikPlayIntent') {
                    // Preserve manually configured streams. No second catalogue search for a manual match.
                    $manual=IAHOwnAudio::decide(array_replace($p,['OwnAudioNavEnabled'=>false]),$intent,$alias);
                    if ($manual['code']!=='not_found') {
                        if (isset($manual['directive']) && $resolved!=='') unset($s['sessions'][$resolved]);
                        return $manual+['handled'=>true];
                    }
                    if ($resolved==='') return IAHMusicQueue::result('queue_device_missing','Ich konnte das Wiedergabegerät nicht eindeutig zuordnen.');
                    $tracks=IAHMusicCatalogue::byVoice($this->musicCall($p),$alias);
                    if (!$tracks) return IAHMusicQueue::result('nav_no_match','Kein eindeutiger Treffer. Bitte wähle den Titel in der Musikübersicht.');
                    $echo=(int)(array_search($resolved,$s['mapping'],true)?:0);
                    $new=IAHMusicQueue::start($tracks,$echo);
                    $r=IAHMusicQueue::play($new,$p,0);
                    if (isset($r['directive'])) $s['sessions'][$resolved]=$new;
                    return $r;
                }
                if ($intent==='HausmusikStopIntent') {
                    if ($resolved!=='' && isset($s['sessions'][$resolved])) return IAHMusicQueue::control($s['sessions'][$resolved],$p,'stop');
                    // Dedicated stop retains compatibility with the isolated test and manual streams.
                    return IAHOwnAudio::decide($p,$intent,'')+['handled'=>true];
                }
                $command=IAHMusicQueue::CONTROLS[$intent]??'';
                if ($command==='' || $resolved==='' || !isset($s['sessions'][$resolved])) return ['handled'=>false,'code'=>'queue_unhandled','speech'=>''];
                $q=&$s['sessions'][$resolved];
                $own=IAHMusicQueue::owned($token) && ($q['token']===$token || $q['nextToken']===$token);
                // Only resume an explicitly paused owned queue without a token; never intercept house Stop/Cancel.
                if (!$own && !($command==='resume' && $token==='' && $q['status']==='paused')) return ['handled'=>false,'code'=>'queue_unhandled','speech'=>''];
                if ($own && $command==='pause' && $token===$q['token'] && $offset>0) $q['offset']=$offset;
                return IAHMusicQueue::control($q,$p,$command);
            });
        } catch (Throwable $ignored) { $result=IAHMusicQueue::result('queue_error','Hausmusik konnte nicht verarbeitet werden.'); }
        return json_encode($result,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** Undo a reservation when the Patami SDK could not serialize a directive. */
    public function HausmusikRejectDirective(string $token): void
    {
        if (!IAHMusicQueue::owned($token)) return;
        $this->musicLocked(static function(array &$s) use($token): array {
            foreach ($s['sessions'] as &$q) {
                if ($q['nextToken']===$token) { $q['nextToken']=''; $q['nextPos']=-1; }
                if ($q['token']===$token && $q['status']==='sent') $q['status']='failed';
            }
            unset($q); return [];
        });
    }

    private function musicEchoValid(int $id): bool
    {
        if ($id<=0 || !IPS_InstanceExists($id)) return false;
        $d=IPS_GetInstance($id); $parent=(int)($d['ConnectionID']??0);
        return strtoupper((string)($d['ModuleInfo']['ModuleID']??''))===self::ECHO_REMOTE_DEVICE_MODULE
            && (int)($d['InstanceStatus']??0)===102 && $parent>0 && IPS_InstanceExists($parent)
            && (int)(IPS_GetInstance($parent)['InstanceStatus']??0)===102;
    }

    /** Authenticated Symcon module API for the visualisation. No signed URL is returned. */
    public function HausmusikBrowse(string $kind,string $query,string $id,int $offset): string
    {
        try {
            $result=IAHMusicCatalogue::browse($this->musicCall($this->musicProps()),$kind,$query,$id,$offset);
            return json_encode(['ok'=>true]+$result,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        } catch(Throwable $ignored) { return json_encode(['ok'=>false,'message'=>'Navidrome nicht erreichbar oder Musik deaktiviert.']); }
    }

    /** Only the dedicated signed image hook uses this endpoint. */
    public function HausmusikArtworkRequest(string $kind,string $cover,int $expires,string $signature): string
    {
        try {
            $p=$this->musicProps();
            if (!$p['OwnAudioEnabled'] || !IAHOwnAudio::artworkAuthorized($p,$kind,$cover,$expires,$signature))
                return json_encode(['ok'=>false]);
            $bytes=false;
            if ($kind==='art' && $cover!=='' && $p['OwnAudioNavEnabled']) {
                try {
                    $image=IAHNavidrome::cover($p,$cover,512);
                    $raw=is_array($image)?base64_decode((string)($image['data']??''),true):false;
                    if (is_string($raw) && ($image['mime']??'')==='image/jpeg') $bytes=$raw;
                    // The URL uses .jpg and always returns real JPEG bytes.
                    elseif (is_string($raw) && function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
                        $gd=@imagecreatefromstring($raw);
                        if ($gd!==false) {
                            ob_start();
                            try { $written=@imagejpeg($gd,null,85); $jpeg=ob_get_contents(); }
                            finally { ob_end_clean(); imagedestroy($gd); }
                            if ($written && is_string($jpeg)) $bytes=$jpeg;
                        }
                    }
                } catch (Throwable $ignored) {}
            }
            if (!is_string($bytes) || strlen($bytes)>768*1024) {
                $file=$kind==='background'?'HausmusikBackground.jpg':'HausmusikArtwork.jpg';
                $bytes=@file_get_contents(dirname(__DIR__).'/resources/images/'.$file);
            }
            if (!is_string($bytes) || strlen($bytes)>768*1024) return json_encode(['ok'=>false]);
            return json_encode(['ok'=>true,'mime'=>'image/jpeg','data'=>base64_encode($bytes)],JSON_THROW_ON_ERROR);
        } catch (Throwable $ignored) { return json_encode(['ok'=>false]); }
    }

    public function HausmusikCover(string $id): string
    {
        try {
            $p=$this->musicProps();
            $cover=$p['OwnAudioEnabled']&&$p['OwnAudioNavEnabled']?IAHNavidrome::cover($p,$id):null;
            return json_encode(['ok'=>$cover!==null,'id'=>$id,'cover'=>$cover]);
        } catch(Throwable $ignored) { return json_encode(['ok'=>false]); }
    }

    public function HausmusikSnapshot(int $echo): string
    {
        try {
            $devices=[];
            foreach (IPS_GetInstanceListByModuleID(self::ECHO_REMOTE_DEVICE_MODULE) as $id) {
                $id=(int)$id;
                if ($this->musicEchoValid($id)) $devices[]=['id'=>$id,'name'=>IAHMusicCatalogue::clean(IPS_GetName($id))];
            }
            $s=$this->musicState();
            $key=$s['mapping'][(string)$echo]??'';
            $q=$s['sessions'][$key]??[];
            $pending=$s['pending'];
            $waiting=is_array($pending) && ($pending['until']??0)>=time() && (int)$pending['echo']===$echo;
            $volume=null;
            if ($echo>0 && $this->musicEchoValid($echo)) {
                $var=@IPS_GetObjectIDByIdent('EchoVolume',$echo);
                if ($var && IPS_VariableExists($var) && (int)(IPS_GetVariable($var)['VariableType']??-1)===1)
                    $volume=max(0,min(100,(int)GetValue($var)));
            }
             $p=$this->musicProps();
            return json_encode(['ok'=>true,'devices'=>$devices,'volume'=>$volume,'defaultEcho'=>$p['OwnAudioTestEchoId'],
                'waiting'=>$waiting,'enabled'=>$p['OwnAudioQueueEnabled'] && $p['OwnAudioEnabled']
                    && $p['OwnAudioEchoTestEnabled'],'state'=>IAHMusicQueue::publicState($q)],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        } catch(Throwable $ignored) { return json_encode(['ok'=>false,'message'=>'Musikstatus nicht verfügbar.']); }
    }

    public function HausmusikSetVolume(int $echo,int $volume): string
    {
        try {
             $p=$this->musicProps();
            if (!$p['OwnAudioEnabled'] || !$p['OwnAudioEchoTestEnabled']
                || !$this->musicEchoValid($echo) || $volume<0 || $volume>100 || !function_exists('ECHOREMOTE_SetVolume'))
                throw new RuntimeException('volume');
            $ok=ECHOREMOTE_SetVolume($echo,$volume)===true;
            return json_encode(['ok'=>$ok,'message'=>$ok?'Lautstärke von Echo Remote angenommen.':'Lautstärke konnte nicht geändert werden.']);
        } catch(Throwable $ignored) { return json_encode(['ok'=>false,'message'=>'Lautstärkesteuerung nicht verfügbar.']); }
    }

    public function HausmusikUiCommand(int $echo,string $command,string $kind,string $id): string
    {
        $lease='';
        try {
            $p=$this->musicProps();
            $invocation=trim($p['OwnAudioTestInvocation']);
            if (!$p['OwnAudioQueueEnabled'] || !$p['OwnAudioEnabled'] || !$p['OwnAudioEchoTestEnabled']
                || !$this->musicEchoValid($echo) || !function_exists('ECHOREMOTE_TextCommand')
                || !preg_match('/^[a-zA-ZäöüÄÖÜß][a-zA-ZäöüÄÖÜß ]{0,62}$/uD',$invocation))
                return json_encode(['ok'=>false,'message'=>'Hausmusik, Musikprobe und ein einzelnes aktives Echo konfigurieren.']);
            if (!in_array($command,['play','pause','resume','stop','next','previous','restart','shuffle_on','shuffle_off','loop_on','loop_off'],true))
                return json_encode(['ok'=>false,'message'=>'Unbekannter Musikbefehl.']);
            $tracks=$command==='play'?IAHMusicCatalogue::byId($this->musicCall($p),$kind,$id):[];
            if ($command==='play' && (!$tracks || IAHNavidrome::streamUrl($p,$tracks[0]['id'])===null))
                return json_encode(['ok'=>false,'message'=>'Keine abspielbaren Titel oder Musikzugang ungültig.']);
            $lease=bin2hex(random_bytes(16));
            $r=$this->musicLocked(static function(array &$s) use($echo,$command,$tracks,$lease): array {
                if (is_array($s['pending']) && ($s['pending']['until']??0)>=time()) return ['ok'=>false,'message'=>'Ein Musikbefehl wartet noch auf Alexa.'];
                $key=$s['mapping'][(string)$echo]??'';
                if ($command!=='play' && ($key==='' || !isset($s['sessions'][$key]))) return ['ok'=>false,'message'=>'Auf diesem Echo zuerst Musik aus dieser Übersicht starten.'];
                $s['pending']=['echo'=>$echo,'command'=>$command,'tracks'=>$tracks,'lease'=>$lease,'until'=>time()+45];
                return ['ok'=>true];
            });
            if (empty($r['ok'])) return json_encode(['ok'=>false,'message'=>$r['message']??'Musik beschäftigt.']);
            if (ECHOREMOTE_TextCommand($echo,'sage '.$invocation.' befehl musikstart')===true) {
                $this->HausmusikDiagnostic('ui_echo_command_accepted');
                return json_encode(['ok'=>true,'message'=>'Echo-Befehl angenommen; warte auf Alexa.']);
            }
        } catch(Throwable $ignored) {}
        if ($lease!=='') $this->musicLocked(static function(array &$s) use($lease): array {
            if (($s['pending']['lease']??'')===$lease) $s['pending']=null;
            return [];
        });
        $this->HausmusikDiagnostic('ui_echo_command_failed');
        return json_encode(['ok'=>false,'message'=>'Echo konnte nicht gestartet werden.']);
    }
}
