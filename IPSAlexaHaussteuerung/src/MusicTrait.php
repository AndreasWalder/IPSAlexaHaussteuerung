<?php
declare(strict_types=1);

require_once __DIR__.'/../resources/helpers/OwnAudio.php';
require_once __DIR__.'/MusicQueue.php';
require_once __DIR__.'/MusicSettings.php';
require_once __DIR__.'/MusicApl.php';
require_once __DIR__.'/MusicHealth.php';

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

    /** Local library and queue views, all bounded and free of access credentials. */
    private function musicRows(array $p,array $s,string $kind,string $query,string $id,int $offset,string $key='',int $size=50): array
    {
        $source=IAHMusicPlex::sourceFor($p,$kind,$id);$kind=IAHMusicPlex::baseKind($kind);
        if ($kind==='queue') {
            $queue=IAHMusicQueue::publicState($s['sessions'][$key]??[])['queue'];
            $rows=array_slice($queue,max(0,$offset),IAHMusicApl::PAGE_SIZE+1);
            return ['rows'=>array_slice($rows,0,IAHMusicApl::PAGE_SIZE),'more'=>count($rows)>IAHMusicApl::PAGE_SIZE];
        }
        if ($kind==='video') return IAHMusicPlex::browse($p,$kind,$query,$id,$offset,$size);
        $scoped=IAHMusicPlex::scope($p,$source);
        if (in_array($kind,['favorites','recent'],true)) {
            $library=$s['library'];
            $library[$kind]=array_values(array_filter($library[$kind]??[],static fn($r)=>(($r['provider']??'')==='plex')===($source==='plex')));
            return IAHMusicLibrary::list($library,$kind,$query,$offset);
        }
        if ($source==='plex') return IAHMusicPlex::browse($scoped,$kind,$query,$id,$offset,$size);
        return IAHMusicCatalogue::browse($this->musicCall($scoped),$kind,$query,$id,$offset);
    }

    private function musicSourceCall(array $p,string $kind,string $id): callable
    {
        return $this->musicCall(IAHMusicPlex::scope($p,IAHMusicPlex::sourceFor($p,$kind,$id)));
    }

    private function musicAplPage(array $p,string $key,array $e,string $message=''): array
    {
        $s=$this->musicState();
        try {
            $rows=$this->musicRows($p,$s,$e['kind'],$e['query']??'',$e['id'],$e['offset'],$key,IAHMusicApl::PAGE_SIZE);
        } catch(Throwable $ignored) { $rows=[];$message='Medienbibliothek nicht erreichbar.'; }
        // A title can advance while a catalogue request is in flight. Read the
        // latest state of this exact Alexa device after the network request.
        $s=$this->musicState();$state=IAHMusicQueue::publicState($s['sessions'][$key]??[]);
        if ($e['kind']==='queue') $rows=$this->musicRows($p,$s,$e['kind'],'','',$e['offset'],$key);
        $state['favoriteIds']=IAHMusicLibrary::favoriteIds($s['library']);
        $state['videoEnabled']=IAHMusicPlex::videoEnabled($p);
        $state['videoAplEnabled']=$state['videoEnabled']&&!empty($p['OwnAudioPlexVideoAplEnabled']);
        $state['sources']=IAHMusicPlex::sources($p);
        $state['source']=IAHMusicPlex::sourceFor($p,$e['kind'],$e['id']);
        if (isset($state['track']['coverId']))
            $state['cover']=IAHOwnAudio::artworkUrl(IAHMusicPlex::artProps($p),'art',(string)$state['track']['coverId'])??'';
        $echo=(int)(array_search($key,$s['mapping'],true)?:0);
        $state['volume']=$this->musicEchoVolume($echo);
        return ['handled'=>true,'code'=>'apl_browse','speech'=>'','apl'=>IAHMusicApl::page($e,$rows,$state,$message)];
    }

    private function musicFavorite(array $p,string $id,bool $enabled,string $kind='song'): array
    {
        // Removing a track remains possible even after it was removed from Navidrome.
        $track=$enabled?(IAHMusicCatalogue::byId($this->musicSourceCall($p,$kind,$id),'song',$id)[0]??null):['id'=>$id,'title'=>'Favorit'];
        if (!is_array($track)) return IAHMusicQueue::result('favorite_missing','Titel nicht gefunden.');
        return $this->musicLocked(static function(array &$s) use($track,$enabled): array {
            if (!IAHMusicLibrary::favorite($s['library'],$track,$enabled))
                return IAHMusicQueue::result('favorite_missing','Titel nicht gefunden.');
            return IAHMusicQueue::result('favorite_saved',$enabled?'Zu Favoriten hinzugefügt.':'Aus Favoriten entfernt.');
        });
    }

    /** The verified skill request supplies the current Echo's hashed device key.
     *  Never use a client-supplied device ID or select an unrelated Echo. */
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
            if (!IAHMusicPlex::enabled($p)&&!IAHMusicPlex::videoEnabled($p))
                return $json(IAHMusicQueue::result('apl_disabled','Hausmusik oder die Musikbibliothek ist deaktiviert.'));
            if (in_array($e['command'],['videoPlay','videoNative'],true)) {
                $r=IAHMusicPlex::video($p,$e['id']);
                $this->musicLogProvider($r+['provider'=>'plex']);
                if (($r['videoMode']??'')==='hls') $this->HausmusikDiagnostic('Hausmusik.video mode=hls quality='.(int)$r['videoQuality']);
                elseif (($r['videoMode']??'')==='direct') $this->HausmusikDiagnostic('Hausmusik.video mode=direct');
                if (($r['directive']['type']??'')==='VideoApp.Launch') {
                    // Preserve list offset and search for this exact device only.
                    $this->musicLocked(static function(array &$s) use($key):array {
                        $view=IAHMusicApl::videoView($s['views'][$key]??[]);
                        unset($s['views'][$key]);$s['views'][$key]=$view;
                        $s['views']=array_slice($s['views'],-24,null,true);
                        return ['ok'=>true];
                    });
                    if ($e['command']==='videoPlay'&&!empty($p['OwnAudioPlexVideoAplEnabled']))
                        $r['videoApl']=IAHMusicApl::videoPage($r['directive']);
                }
                return $json($r);
            }
            $message='';
            $command=$e['command'];
            $isHomeTile=$args===['GetHaus','hausmusik']||$args===['GetHaus','home','hausmusik'];
            if (IAHMusicPlex::videoEnabled($p) && ($isHomeTile || in_array($command,['videoList','videoBack','videoEnded','videoError'],true))) {
                $saved=$this->musicState()['views'][$key]??[];
                if (!$isHomeTile||($saved['kind']??'')==='video') {
                    $e=IAHMusicApl::videoView($saved);
                    if ($command==='videoError') {
                        $message='APL-Videowiedergabe fehlgeschlagen. VideoApp als Alternative wählen.';
                        $this->HausmusikDiagnostic('Hausmusik.video apl_playback_failed');
                    } elseif (in_array($command,['videoBack','videoEnded'],true)) {
                        $this->HausmusikDiagnostic('Hausmusik.video apl_return');
                    }
                }
            } elseif (in_array($command,['videoList','videoBack','videoEnded','videoError'],true)) {
                return $json(IAHMusicQueue::result('video_disabled','Plex-Videotest ist deaktiviert.'));
            }
            if ($e['command']==='browse') {
                if (!IAHMusicPlex::enabled($p)&&$e['kind']!=='video') $e=['command'=>'browse','kind'=>'video','id'=>'','offset'=>0];
                $this->musicLocked(static function(array &$s) use($e,$key): array {
                    unset($s['views'][$key]); $s['views'][$key]=$e;
                    $s['views']=array_slice($s['views'],-24,null,true);
                    return ['ok'=>true];
                });
                return $json($this->musicAplPage($p,$key,$e,$message));
            }
            if (!$p['OwnAudioQueueEnabled']) return $json(IAHMusicQueue::result('apl_queue_disabled','Musikwarteschlange zuerst aktivieren.'));
            if ($e['command']==='favorite') {
                $r=$this->musicFavorite($p,$e['id'],$e['enabled'],$e['kind']??'song');
            } elseif ($e['command']==='volume') {
                // APL knows only its hashed Alexa device. Volume is available only
                // after this very device has been explicitly mapped via the Symcon tile.
                $s=$this->musicState();$echo=(int)(array_search($key,$s['mapping'],true)?:0);
                $vol=$this->musicEchoVolume($echo);
                $v=$vol===null?[]:json_decode($this->HausmusikSetVolume($echo,max(0,min(100,$vol+$e['delta']))),true);
                $r=IAHMusicQueue::result('apl_volume',$v['message']??'Lautstärke auf diesem Echo nicht zugeordnet.');
            } else {
                $r=$this->musicLocked(function(array &$s) use ($key,$p,$e):array {
                    if (in_array($e['command'],['play','playFrom','append'],true)) {
                        $call=$this->musicSourceCall($p,$e['kind'],$e['id']);
                        $kind=IAHMusicPlex::baseKind($e['kind']);
                        $selected=$e['command']==='playFrom'
                            ? IAHMusicCatalogue::fromList($call,$kind,$e['id'],$e['songId'],$e['index'])
                            : ['tracks'=>IAHMusicCatalogue::byId($call,$kind,$e['id']),'position'=>0];
                        $tracks=$selected['tracks']??[];
                        if (!$tracks) return IAHMusicQueue::result('apl_no_tracks','Keine abspielbaren Titel gefunden.');
                        $echo=(int)(array_search($key,$s['mapping'],true)?:0);
                        if ($e['command']==='append') {
                            if (!isset($s['sessions'][$key])) $s['sessions'][$key]=IAHMusicQueue::start([],$echo);
                            return IAHMusicQueue::append($s['sessions'][$key],$tracks);
                        }
                        $new=IAHMusicQueue::start($tracks,$echo);
                        $new['source']=['kind'=>$e['kind'],'id'=>$e['id']];
                        $r=IAHMusicQueue::play($new,$p,(int)$selected['position']);
                        if (isset($r['directive'])) $s['sessions'][$key]=$new;
                        return $r;
                    }
                    if (!isset($s['sessions'][$key])) return IAHMusicQueue::result('apl_no_session','Auf diesem Echo läuft keine Hausmusik.');
                    if ($e['command']==='jump') return IAHMusicQueue::jump($s['sessions'][$key],$p,$e['position'],$e['id']);
                    return IAHMusicQueue::control($s['sessions'][$key],$p,$e['control']);
                });
            }
            // Native Play and Stop still use the proven AudioPlayer response path.
            // Non-play actions stay in the music UI instead of closing the skill.
            if (isset($r['directive'])) { $this->musicLogProvider($r); return $json($r); }
            $s=$this->musicState();
            $view=$s['views'][$key]??['kind'=>'artist','id'=>'','offset'=>0];
            $page=$this->musicAplPage($p,$key,$view,(string)($r['speech']??''));
            $page['code']=$r['code'];
            return $json($page);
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

    private function musicLogProvider(array $r): void
    {
        $provider=$r['provider']??'';
        $code=$r['code']??'';
        if (in_array($provider,['plex','navidrome'],true)
            && preg_match('/^[a-z_]{1,60}$/D',(string)$code))
            $this->HausmusikDiagnostic('Hausmusik.source provider='.$provider.' event='.$code);
    }

    public function HausmusikDiagnosticData(): string
    {
        try {
            $p=$this->musicProps(); $s=$this->musicState();
            $rows=json_decode($this->ReadAttributeString('HausmusikDiagnosticLog'),true);
            $tileRows=json_decode($this->ReadPropertyString('LaunchCatalog'),true);
            $health=json_decode($this->ReadAttributeString('HausmusikHealth'),true);
            $sessions=[];
            foreach ($s['sessions']??[] as $q) $sessions[]=['echo'=>(int)($q['echo']??0),'status'=>(string)($q['status']??''),
                'provider'=>IAHMusicQueue::provider(IAHMusicQueue::track($q)),
                'tracks'=>count($q['tracks']??[]),'position'=>(int)($q['pos']??0)+1,
                'nextAvailable'=>isset($q['order'][(int)($q['pos']??0)+1])||!empty($q['loop']),
                'nextEnqueued'=>!empty($q['nextToken']),'interrupted'=>!empty($q['interrupted'])];
            $action=0; $migration=false;
            try {
                $action=$this->getActionScriptId();
                if ($action>0 && IPS_ScriptExists($action)) $migration=str_contains((string)$this->getScriptContent($action),'IAH_OWN_AUDIO_SETTINGS_V10');
            } catch(Throwable $ignored) {}
            return json_encode(['owner'=>(int)$p['configOwner'],'musicEnabled'=>$p['OwnAudioEnabled'],'queueEnabled'=>$p['OwnAudioQueueEnabled'],
                'navEnabled'=>$p['OwnAudioNavEnabled'],'navServerValid'=>IAHNavidrome::localServer($p['OwnAudioNavServer'])!==null,
                'navUserSet'=>$p['OwnAudioNavUser']!=='','navPasswordSet'=>$p['OwnAudioNavPassword']!=='',
                'source'=>IAHMusicPlex::defaultSource($p),'defaultSource'=>IAHMusicPlex::defaultSource($p),'sources'=>IAHMusicPlex::sources($p),
                'plexEnabled'=>!empty($p['OwnAudioPlexEnabled']),'plexConfigured'=>IAHMusicPlex::config($p),'plexVideoEnabled'=>IAHMusicPlex::videoEnabled($p),
                'plexVideoAplEnabled'=>!empty($p['OwnAudioPlexVideoAplEnabled']),
                'plexVideoTranscodeEnabled'=>IAHMusicPlex::transcodeEnabled($p),'plexVideoQuality'=>IAHMusicPlex::videoQuality($p),
                'proxyConfigured'=>IAHNavidrome::streamUrl($p,'config-check')!==null,
                'plexProxyConfigured'=>IAHMusicPlex::streamUrl($p,'px-1','mp3')!==null,
                'echoTestEnabled'=>$p['OwnAudioEchoTestEnabled'],'testEcho'=>(int)$p['OwnAudioTestEchoId'],
                'actionId'=>$action,'actionCurrent'=>$migration,'alexaStartTile'=>IAHMusicApl::tileStatus(is_array($tileRows)?$tileRows:[]),'sessions'=>$sessions,'favorites'=>count($s['library']['favorites']??[]),'recent'=>count($s['library']['recent']??[]),'mappedEchoes'=>count($s['mapping']??[]),
                'systemHealth'=>is_array($health)&&($health['sources']??[])===IAHMusicPlex::sources($p)?$health:[], 'deviceStatus'=>$this->musicDeviceOverview($s), 'transitions'=>$s['transitions'],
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

    public function HausmusikTestPlex(): string
    {
        try {
            $p=$this->musicProps();$sections=IAHMusicPlex::sections($p);
            return json_encode(['ok'=>true,'sections'=>$sections,'message'=>'Plex-Anmeldung erfolgreich. Bibliotheks-IDs unten auswählen.'],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        } catch(Throwable $ignored) {return json_encode(['ok'=>false,'message'=>'Plex nicht erreichbar oder Token ungültig.']);}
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
        if (!in_array($p['musicProvider']??IAHMusicPlex::defaultSource($p),IAHMusicPlex::sources($p),true)) throw new RuntimeException('music_disabled');
        if (IAHMusicPlex::selected($p)) return static fn(string $method,array $params)=>IAHMusicPlex::call($p,$method,$params);
        return static fn(string $method,array $params)=>IAHNavidrome::request($p,$method,$params);
    }
    private function musicState(): array
    {
        $s=json_decode($this->ReadAttributeString('HausmusikState'),true);
        $s=is_array($s)?$s:[];
        foreach (['sessions','mapping','library','views','transitions'] as $name) if (!is_array($s[$name]??null)) $s[$name]=[];
        if (!is_array($s['pending']??null)) $s['pending']=null;
        return $s;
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
                    $wasAutomatic=!empty($q['autoNext'])||($q['status']??'')==='transition'||(($q['nextToken']??'')!==''&&$q['nextToken']===$token);
                    // Capture the callback provider before queue advancement; an ENQUEUE
                    // directive has its own next-track provider (mixed queues are valid).
                    $eventTrack=IAHMusicQueue::track($q,(($q['nextToken']??'')!==''&&$q['nextToken']===$token)?(int)$q['nextPos']:null);
                    $r=IAHMusicQueue::event($q,$p,$type,$token,$offset);
                    if (!in_array($r['code'],['queue_stale','queue_ignored'],true))
                        $r+=['provider'=>IAHMusicQueue::provider($eventTrack)];
                    if (!in_array($r['code'],['queue_stale','queue_ignored'],true)) {
                        $q['lastEventAt']=time();$q['lastEvent']=$type;
                        if ($type==='AudioPlayer.PlaybackFinished'&&$r['code']==='nav_play_sent') $q['autoNext']=true;
                        if (in_array($type,['AudioPlayer.PlaybackNearlyFinished','AudioPlayer.PlaybackFinished','AudioPlayer.PlaybackFailed'],true)
                            || ($type==='AudioPlayer.PlaybackStarted'&&$wasAutomatic))
                            self::musicEventRecord($s,$q,$type,$r['code']);
                        if ($type==='AudioPlayer.PlaybackStarted') unset($q['autoNext']);
                    }
                    if ($r['code']==='queue_playing' && ($track=IAHMusicQueue::track($q))!==null)
                        IAHMusicLibrary::record($s['library'],$track);
                    return $r;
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
                    if (!$this->musicEchoValid($echo)) {
                        $s['pending']=null;
                        return IAHMusicQueue::result('queue_target_missing','Ausgewähltes Echo ist nicht verfügbar.');
                    }
                    $s['pending']=null;
                    if (($pending['command']??'')==='map') {
                        $s['mapping'][(string)$echo]=$resolved;
                        if (isset($s['sessions'][$resolved])) $s['sessions'][$resolved]['echo']=$echo;
                        return IAHMusicQueue::result('echo_mapped','Echo-Zuordnung bestätigt.');
                    }
                    if (($pending['command']??'')==='play') {
                        $new=IAHMusicQueue::start($pending['tracks']??[],$echo);
                        if (is_array($pending['source']??null)) $new['source']=$pending['source'];
                        $r=IAHMusicQueue::play($new,$p,(int)($pending['position']??0));
                        if (isset($r['directive'])) { $s['mapping'][(string)$echo]=$resolved; $s['sessions'][$resolved]=$new; }
                        return $r;
                    }
                    if ($mapped!==$resolved || !isset($s['sessions'][$resolved])) return IAHMusicQueue::result('queue_empty','Keine Hausmusik-Wiedergabe vorhanden.');
                    if (($pending['command']??'')==='jump') {
                        return IAHMusicQueue::jump($s['sessions'][$resolved],$p,(int)($pending['position']??-1),(string)($pending['songId']??''));
                    }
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
                    $tracks=IAHMusicPlex::voice($p,$alias,fn($scoped,$phrase)=>IAHMusicCatalogue::byVoice($this->musicCall($scoped),$phrase));
                    if (!$tracks) return IAHMusicQueue::result('nav_no_match','Kein eindeutiger Treffer. Bitte wähle den Titel in der Musikübersicht.');
                    $echo=(int)(array_search($resolved,$s['mapping'],true)?:0);
                    $new=IAHMusicQueue::start($tracks,$echo);
                    $r=IAHMusicQueue::play($new,$p,0);
                    if (isset($r['directive'])) $s['sessions'][$resolved]=$new;
                    return $r;
                }
                if ($intent==='HausmusikResumeIntent') {
                    if ($resolved!=='' && isset($s['sessions'][$resolved])) return IAHMusicQueue::control($s['sessions'][$resolved],$p,'resume');
                    return IAHMusicQueue::result('queue_empty','Keine letzte Wiedergabe vorhanden.');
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
        $this->musicLogProvider($result);
        if (($result['code']??'')==='echo_mapped') $this->HausmusikDiagnostic('echo_mapping_confirmed');
        return json_encode($result,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** Undo a reservation when the Patami SDK could not serialize a directive. */
    public function HausmusikRejectDirective(string $token): void
    {
        if (!IAHMusicQueue::owned($token)) return;
        $this->musicLocked(static function(array &$s) use($token): array {
            foreach ($s['sessions'] as &$q) {
                if ($q['nextToken']===$token) { self::musicEventRecord($s,$q,'DirectiveRejected','queue_next_rejected'); $q['nextToken']=''; $q['nextPos']=-1; }
                if ($q['token']===$token && $q['status']==='sent') { self::musicEventRecord($s,$q,'DirectiveRejected','queue_play_rejected'); $q['status']='failed'; }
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
            $p=$this->musicProps();
            if (!IAHMusicPlex::enabled($p)&&!IAHMusicPlex::videoEnabled($p)) throw new RuntimeException('music_disabled');
            $s=$this->musicState();
            $result=$this->musicRows($p,$s,$kind,$query,$id,$offset);
            $result['favoriteIds']=IAHMusicLibrary::favoriteIds($s['library']);
            return json_encode(['ok'=>true]+$result,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        } catch(Throwable $ignored) { return json_encode(['ok'=>false,'message'=>'Medienbibliothek nicht erreichbar oder Musik deaktiviert.']); }
    }

    /** Only the dedicated signed image hook uses this endpoint. */
    public function HausmusikArtworkRequest(string $kind,string $cover,int $expires,string $signature): string
    {
        try {
            $p=$this->musicProps();
            if (!$p['OwnAudioEnabled'] || !IAHOwnAudio::artworkAuthorized(IAHMusicPlex::artProps($p),$kind,$cover,$expires,$signature))
                return json_encode(['ok'=>false]);
            $bytes=false;
            if ($kind==='art' && $cover!=='') {
                try {
                    $image=IAHMusicPlex::cover($p,$cover,512);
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
            $cover=$p['OwnAudioEnabled']?IAHMusicPlex::cover($p,$id):null;
            return json_encode(['ok'=>$cover!==null,'id'=>$id,'cover'=>$cover]);
        } catch(Throwable $ignored) { return json_encode(['ok'=>false]); }
    }

    private function musicEchoVolume(int $echo): ?int
    {
        if ($echo<=0 || !$this->musicEchoValid($echo)) return null;
        $var=@IPS_GetObjectIDByIdent('EchoVolume',$echo);
        return $var && IPS_VariableExists($var) && (int)(IPS_GetVariable($var)['VariableType']??-1)===1
            ? max(0,min(100,(int)GetValue($var))):null;
    }

    private function musicDeviceOverview(array $s): array
    {
        $devices=[];$known=[];
        foreach (IPS_GetInstanceListByModuleID(self::ECHO_REMOTE_DEVICE_MODULE) as $id) {
            $id=(int)$id;
            if ($id<=0 || !IPS_InstanceExists($id)) continue;
            $key=$s['mapping'][(string)$id]??'';
            if ($key!=='') $known[$key]=true;
            $q=$s['sessions'][$key]??[];
            $track=IAHMusicQueue::track($q);
            $devices[]=['id'=>$id,'name'=>IAHMusicCatalogue::clean(IPS_GetName($id)),'available'=>$this->musicEchoValid($id),
                'mapped'=>$key!=='','status'=>$key===''?'unmapped':($q['status']??'idle'),
                'provider'=>IAHMusicQueue::provider($track),'title'=>$track['title']??'','artist'=>$track['artist']??'','album'=>$track['album']??'',
                'position'=>isset($q['pos'])?(int)$q['pos']+1:0,'total'=>count($q['order']??[])]
                + IAHMusicQueue::display($q);
        }
        $n=0;
        foreach ($s['sessions'] as $key=>$q) {
            if (isset($known[$key])) continue;
            $track=IAHMusicQueue::track($q);
            $devices[]=['id'=>0,'name'=>'Alexa ohne Echo-Zuordnung '.(++$n),'available'=>null,'mapped'=>false,
                'status'=>$q['status']??'idle','provider'=>IAHMusicQueue::provider($track),'title'=>$track['title']??'','artist'=>$track['artist']??'','album'=>$track['album']??'',
                'position'=>(int)($q['pos']??0)+1,'total'=>count($q['order']??[])]
                + IAHMusicQueue::display($q);
        }
        return $devices;
    }

    private static function musicEventRecord(array &$s,array $q,string $event,string $code): void
    {
        $track=IAHMusicQueue::track($q);
        $s['transitions'][]=['at'=>time(),'echo'=>(int)($q['echo']??0),'event'=>$event,'result'=>$code,
            'provider'=>IAHMusicQueue::provider($track),'title'=>$track['title']??'','position'=>(int)($q['pos']??0)+1];
        $s['transitions']=array_slice($s['transitions'],-80);
    }

    /** Explicit read-only probe; normal rendering never starts a library scan or network check. */
    public function HausmusikSystemCheck(): string
    {
        $lock='IAH.MusicHealth.'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock,50)) return json_encode(['ok'=>false,'message'=>'Systemprüfung läuft bereits.']);
        try {
            $p=$this->musicProps();
            $cache=json_decode($this->ReadAttributeString('HausmusikHealth'),true);
            if (is_array($cache) && ($cache['sources']??null)===IAHMusicPlex::sources($p) && ($cache['checkedAt']??0)>time()-30)
                return json_encode(['ok'=>true,'message'=>'Letztes Prüfergebnis (maximal 30 Sekunden alt).']);
            $sources=IAHMusicPlex::sources($p);$reports=[];$checks=[];
            foreach ($sources as $source) {
                try {
                    $r=$source==='plex'?IAHMusicPlex::health($p):IAHMusicHealth::run($p,static fn($method,$params)=>IAHNavidrome::request($p,$method,$params),static fn($url)=>IAHMusicHealth::head($url));
                } catch(Throwable $ignored) { $r=['checkedAt'=>time(),'checks'=>[['check'=>'Systemprüfung','status'=>'Fehler','detail'=>'Quelle konnte nicht geprüft werden.']]]; }
                $reports[$source]=$r;
                foreach ($r['checks']??[] as $c) {$c['check']=($source==='plex'?'Plex':'Navidrome').' · '.$c['check'];$checks[]=$c;}
            }
            $report=['checkedAt'=>time(),'sources'=>$sources,'reports'=>$reports,'checks'=>$checks];
            $this->WriteAttributeString('HausmusikHealth',json_encode($report,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
            return json_encode(['ok'=>true,'message'=>'Systemprüfung abgeschlossen. Einzelprüfungen und Teilzählungen beachten.']);
        } catch(Throwable $ignored) {return json_encode(['ok'=>false,'message'=>'Systemprüfung fehlgeschlagen.']);}
        finally {IPS_SemaphoreLeave($lock);}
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
            $volume=$this->musicEchoVolume($echo);
            $state=IAHMusicQueue::publicState($q);
            $overview=$this->musicDeviceOverview($s);
            $playing=array_values(array_filter($overview,static fn($d)=>$d['id']>0&&$d['available']&&$d['displayStatus']==='playing'));
            $state['favoriteIds']=IAHMusicLibrary::favoriteIds($s['library']);
             $p=$this->musicProps();
            return json_encode(['ok'=>true,'devices'=>$devices,'volume'=>$volume,'defaultEcho'=>$p['OwnAudioTestEchoId'],
                'preferredEcho'=>count($playing)===1?$playing[0]['id']:0,'deviceStatus'=>$overview,
                'waiting'=>$waiting,'source'=>IAHMusicPlex::defaultSource($p),'sources'=>IAHMusicPlex::sources($p),'videoEnabled'=>IAHMusicPlex::videoEnabled($p),'libraryEnabled'=>IAHMusicPlex::enabled($p),'enabled'=>$p['OwnAudioQueueEnabled'] && $p['OwnAudioEnabled']
                    && $p['OwnAudioEchoTestEnabled'],'state'=>$state],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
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
            if (IAHMusicPlex::enabled($p) && in_array($command,['favorite_on','favorite_off'],true)) {
                $r=$this->musicFavorite($p,$id,$command==='favorite_on',$kind);
                return json_encode(['ok'=>$r['code']==='favorite_saved','message'=>$r['speech']]);
            }
            if (!$p['OwnAudioQueueEnabled'] || !$p['OwnAudioEnabled'] || !$p['OwnAudioEchoTestEnabled']
                || !$this->musicEchoValid($echo) || !function_exists('ECHOREMOTE_TextCommand')
                || !preg_match('/^[a-zA-ZäöüÄÖÜß][a-zA-ZäöüÄÖÜß ]{0,62}$/uD',$invocation))
                return json_encode(['ok'=>false,'message'=>'Hausmusik, Musikprobe und ein einzelnes aktives Echo konfigurieren.']);
            if ($command==='home') {
                $active=$this->musicState()['pending'];
                if (is_array($active) && ($active['until']??0)>=time() && (int)($active['echo']??0)===$echo)
                    return json_encode(['ok'=>false,'message'=>'Ein Musikbefehl wartet noch auf Alexa.']);
                $ok=ECHOREMOTE_TextCommand($echo,'starte '.$invocation)===true;
                return json_encode(['ok'=>$ok,'message'=>$ok?'Haussteuerung am ausgewählten Echo angefordert.':'Echo-Befehl abgelehnt.']);
            }
            if ($command==='append') {
                $tracks=IAHMusicCatalogue::byId($this->musicSourceCall($p,$kind,$id),IAHMusicPlex::baseKind($kind),$id);
                $r=$this->musicLocked(static function(array &$s) use($echo,$tracks): array {
                    $key=$s['mapping'][(string)$echo]??'';
                    if (is_array($s['pending'])&&($s['pending']['until']??0)>=time()&&(int)($s['pending']['echo']??0)===$echo)
                        return IAHMusicQueue::result('queue_busy','Ein Musikbefehl wartet noch auf Alexa.');
                    if ($key===''||!isset($s['sessions'][$key]))
                        return IAHMusicQueue::result('queue_target_missing','Bitte auf diesem Echo zuerst Musik aus dieser Kachel starten.');
                    return IAHMusicQueue::append($s['sessions'][$key],$tracks);
                });
                return json_encode(['ok'=>$r['code']==='queue_appended','message'=>$r['speech']??'Warteschlange beschäftigt.']);
            }
            if (!in_array($command,['map','play','jump','playFrom','pause','resume','stop','next','previous','restart','shuffle_on','shuffle_off','loop_on','loop_off'],true))
                return json_encode(['ok'=>false,'message'=>'Unbekannter Musikbefehl.']);
            $position=0;$source=[];
            if ($command==='playFrom') {
                // Keep the existing public function signature stable. The tile sends
                // an exact album/playlist ID and index in kind, the checked song ID in id.
                if (!preg_match('/^((?:plex_|navidrome_)?(?:album|playlist)):([A-Za-z0-9_-]{1,128}):([0-9]{1,4})$/D',$kind,$m))
                    return json_encode(['ok'=>false,'message'=>'Ungültige Titelauswahl.']);
                $selected=IAHMusicCatalogue::fromList($this->musicSourceCall($p,$m[1],$m[2]),IAHMusicPlex::baseKind($m[1]),$m[2],$id,(int)$m[3]);
                $tracks=$selected['tracks']??[];$position=(int)($selected['position']??0);
                $source=['kind'=>$m[1],'id'=>$m[2]];
                $command='play';
            } elseif ($command==='play') {
                $tracks=IAHMusicCatalogue::byId($this->musicSourceCall($p,$kind,$id),IAHMusicPlex::baseKind($kind),$id);
                $source=['kind'=>$kind,'id'=>$id];
            } else {
                $tracks=[];
                if ($command==='jump') {
                    if (!ctype_digit($kind)||(int)$kind>=IAHMusicCatalogue::MAX_TRACKS||!IAHNavidrome::validId($id))
                        return json_encode(['ok'=>false,'message'=>'Ungültige Warteschlangenposition.']);
                    $position=(int)$kind;
                }
            }
            if ($command==='play' && (!$tracks || IAHMusicPlex::trackUrl($p,$tracks[$position])===null))
                return json_encode(['ok'=>false,'message'=>'Keine abspielbaren Titel oder Musikzugang ungültig.']);
            $lease=bin2hex(random_bytes(16));
            $r=$this->musicLocked(static function(array &$s) use($echo,$command,$tracks,$lease,$position,$source,$id): array {
                if (is_array($s['pending']) && ($s['pending']['until']??0)>=time()) return ['ok'=>false,'message'=>'Ein Musikbefehl wartet noch auf Alexa.'];
                $key=$s['mapping'][(string)$echo]??'';
                if ($command==='map' && $key!=='') return ['ok'=>false,'message'=>'Echo ist bereits zugeordnet.'];
                if (!in_array($command,['play','map'],true) && ($key==='' || !isset($s['sessions'][$key]))) return ['ok'=>false,'message'=>'Auf diesem Echo zuerst Musik aus dieser Übersicht starten.'];
                $s['pending']=['echo'=>$echo,'command'=>$command,'tracks'=>$tracks,'lease'=>$lease,'position'=>$position,'source'=>$source,'songId'=>$command==='jump'?$id:'','until'=>time()+45];
                return ['ok'=>true];
            });
            if (empty($r['ok'])) return json_encode(['ok'=>false,'message'=>$r['message']??'Musik beschäftigt.']);
            if (ECHOREMOTE_TextCommand($echo,'sage '.$invocation.' befehl musikstart')===true) {
                $this->HausmusikDiagnostic($command==='map'?'echo_mapping_requested':'ui_echo_command_accepted');
                return json_encode(['ok'=>true,'waiting'=>true,'message'=>$command==='map'?'Zuordnung angefordert. Nur die Alexa-Rückmeldung bestätigt sie.':'Echo-Befehl angenommen; warte auf Alexa.']);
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
