<?php
declare(strict_types=1);

// IAH_HOME_CONNECT_INSERT
if (!class_exists('IAHHomeConnect', false)) {
    require_once __DIR__ . '/HomeConnect.php';
}

// IAH_UPS_INSERT
if (!class_exists('IAHUps', false)) {
    require_once __DIR__ . '/Ups.php';
}

// IAH_PV_STATUS_QUESTION_INSERT
if (!class_exists('IAHPvStatusQuestion', false)) {
    require_once __DIR__ . '/PvStatusQuestion.php';
}

// IAH_HEATING_SYSTEM_INSERT
if (!class_exists('IAHHeatingSystemQuery', false)) {
    require_once __DIR__ . '/HeatingSystemQuery.php';
}

/**
 * Deterministischer Alexa-Sprach-/UI-Router (kein OpenAI-Aufruf).
 * Datenschutz: nicht den Sprachtext, Device-ID, User-ID, Session-ID,
 * APL-Presentation-Token oder volle Event-Arguments speichern/loggen.
 */
function iah_vir_norm(string $text): string
{
    $text=mb_strtolower(trim($text),'UTF-8');
    $text=str_replace(['ä','ö','ü','ß'],['ae','oe','ue','ss'],$text);
    $text=preg_replace('/[^\pL\pN\s_-]/u',' ',$text)??'';
    return trim(preg_replace('/\s+/u',' ',$text)??'');
}
/**
 * Nur für ausdrücklich aktivierte Transkript-Diagnose; max. 400 Zeichen.
 * Keine API-Schlüssel oder potenzielle Credentials aus Sprache in Logs speichern.
 */
function iah_vir_transcript(string $text): string
{
    $text=trim(preg_replace('/[\x00-\x1F\x7F]+/u',' ',$text)??'');
    $text=mb_substr($text,0,400,'UTF-8');
    $text=preg_replace('/\b(?:sk-proj-|sk-|ghp_|github_pat_)[a-zA-Z0-9_-]{12,}\b/u','[GESCHUETZTER_SCHLUESSEL]',$text)??$text;
    $text=preg_replace('/\b(passwort|password|pin|token|api[\s-]?key)\s*(?:ist|lautet|:|=)?\s*[^\s,;.]+/iu','$1 [GESCHUETZT]',$text)??$text;
    return $text;
}
function iah_vir_aliases(array $dynamic=[]): array
{
    $map=[
        'licht'=>'licht','lichter'=>'licht','beleuchtung'=>'licht',
        'jalousie'=>'jalousie','jalousien'=>'jalousie','rollladen'=>'jalousie','rolllaeden'=>'jalousie',
        'rollo'=>'jalousie','rollos'=>'jalousie','beschattung'=>'jalousie',
        'heizung'=>'heizung','temperatur'=>'heizung',
        'lueftung'=>'lueftung','luefter'=>'lueftung','ventilation'=>'lueftung',
        'geraete'=>'geraete','geraet'=>'geraete',
        'bewaesserung'=>'bewaesserung','gartenbewaesserung'=>'bewaesserung',
        'einstellungen'=>'einstellungen','einstellung'=>'einstellungen',
        'sicherheit'=>'sicherheit','listen'=>'listen','energie'=>'energie',
        'kamera'=>'kamera','kameras'=>'kamera',
        // Stabiler Sprachbefehl fuer aktuelle und zukuenftige Experimente.
        // Der Renderer leitet 'test' auf das konfigurierbare Testziel.
        'test'=>'test',
        // Bedienerkommando "Visu": interne technische Route bleibt kacheltest
        // damit Bootstrap, Autologin, Heartbeats und SDK unveraendert laufen.
        // Alexa-DE hat am 01.11.2026 "Visu" als "wizo" transkribiert.
        // Nur diese unueblichen EXAKTEN Einzelwort-Aliase sind erlaubt.
        // "wieso" ist eine reale Frage und darf NIE als Visu gelten.
        'visu'=>'kacheltest','wizo'=>'kacheltest','visualisierung'=>'kacheltest',
        'kacheltest'=>'kacheltest','kachelvisualisierung'=>'kacheltest',
        'kachel visualisierung'=>'kacheltest','kacheln testen'=>'kacheltest',
        'info'=>'info',
        'bundesliga'=>'bundesliga','fussball'=>'bundesliga','tabelle'=>'bundesliga',
        'fc bayern'=>'bundesliga','bayern'=>'bundesliga',
        'informationen'=>'info','szene'=>'szene','szenen'=>'szene',
    ];
    foreach ($dynamic as $item) {
        if (!is_array($item)) continue;
        $route=iah_vir_norm((string)($item['route']??''));
        if ($route==='' || !preg_match('/^[a-z0-9_-]{2,50}$/D',$route)) continue;
        foreach (array_merge([$route,(string)($item['title']??''),(string)($item['roomDomain']??'')],(array)($item['synonyms']??[])) as $label) {
            if(!is_scalar($label))continue;
            $key=iah_vir_norm((string)$label);
            if ($key!=='' && mb_strlen($key,'UTF-8')<=60 && !isset($map[$key])) $map[$key]=$route;
        }
    }
    return $map;
}
/**
 * GetHaus-Intent mit ausschließlich EINEM Navigationsslot.
 *
 * Alexa löst z.B. "Jalousie" als GetHaus/Device=jalousie auf.
 * Das ist eine Kachelnavigation, keine KI-Frage. Sobald ein weiteres
 * Slot (Action, Room, Object, Anzahl usw.) vorhanden ist, wird hier
 * bewusst KEINE Navigationsentscheidung getroffen.
 */
function iah_vir_legacy_gethaus_route(array $input,array $aliases): ?string
{
    if (strcasecmp((string)($input['intent']??''),'GetHaus')!==0) return null;
    if (!empty($input['aplArgs'])) return null;
    $slots=(array)($input['legacySlots']??[]);
    if ($slots===[]) return null;
    $filled=[];
    foreach ($slots as $name=>$value) {
        if (!is_scalar($value)) continue;
        $val=iah_vir_norm((string)$value);
        if ($val!=='' && $val!=='?') $filled[(string)$name]=$val;
    }
    if (count($filled)!==1) return null;
    $key=array_key_first($filled);
    if (!in_array($key,['Device','Action'],true)) return null;
    $word=$filled[$key];
    if (!isset($aliases[$word])) return null;
    // Wenn auch ein freier Text vorliegt, muss er genau den Slotnamen enthalten.
    // "Jalousie runter" darf dadurch niemals wie "Jalousie" navigieren.
    $raw=iah_vir_norm((string)($input['rawText']??''));
    if ($raw!=='' && $raw!==$word) return null;
    return $aliases[$word];
}

function iah_vir_classify(array $input,array $saved=[]): array
{
    $text=iah_vir_norm((string)($input['text']??''));
    $type=(string)($input['requestType']??'');
    $intent=(string)($input['intent']??'');
    $args=(array)($input['aplArgs']??[]);
    $aliases=iah_vir_aliases((array)($input['routes']??[]));
    $current=(string)($saved['domain']??'');
    // Kontext ist nur 30 Minuten gültig; niemals als Aktionsfreigabe behandeln.
    if (time()-(int)($saved['updatedUnix']??0)>1800) $current='';
    $result=['category'=>'passthrough','route'=>'','reason'=>'legacy',
        'contextDomain'=>$current,'apl'=>false,'clarify'=>false];
    if ($type==='Alexa.Presentation.APL.UserEvent' || count($args)>0) {
        $result['apl']=true;
        if (count($args)>=2 && (string)$args[0]==='GetHaus') {
            $key=iah_vir_norm((string)$args[1]);
            if ($key==='home' && isset($args[2])) $key=iah_vir_norm((string)$args[2]);
            if(in_array($key,['home','hauptmenue','startseite','zurueck'],true)){
                return array_replace($result,['category'=>'apl_navigation','route'=>'main_launch','reason'=>'apl_main']);
            }
            if(isset($aliases[$key]))return array_replace($result,
                ['category'=>'apl_navigation','route'=>$aliases[$key],'reason'=>'apl_nav']);
        }
        if($type==='Alexa.Presentation.APL.UserEvent')return array_replace($result,
            ['category'=>'apl_action','reason'=>'apl_other']);
    }
    // Slot-free VisuIntent routes without ASR-transcribed GetHaus.Action.
    // The Alexa interaction model, not PHP, recognizes the utterance.
    // Intent names are provided by Alexa's verified request; the PHP SDK
    // requestType representation may be empty even for real IntentRequests.
    if (strcasecmp($intent, 'VisuIntent') === 0) {
        return array_replace($result, [
            'category'=>'navigation','route'=>'kacheltest','reason'=>'dedicated_visu_intent'
        ]);
    }
    $legacyRoute=iah_vir_legacy_gethaus_route($input,$aliases);
    if ($legacyRoute!==null) return array_replace($result,[
        'category'=>'navigation','route'=>$legacyRoute,'reason'=>'legacy_gethaus_single_slot'
    ]);
    if ($text==='')return $result;
    if (in_array($text,['zurueck','gehe zurueck','geh zurueck','hauptmenue','hauptmenue oeffnen',
        'startseite','zur hauptseite','zur startseite','home','hauptansicht'],true)) {
        $back=(string)($saved['previous']??'');
        if($back==='' || $back===$current || !preg_match('/^(?:main_launch|[a-z][a-z0-9_-]{1,49})$/D',$back))$back='main_launch';
        return array_replace($result,['category'=>'navigation','route'=>$back,'reason'=>'voice_back']);
    }
    if(isset($aliases[$text]))return array_replace($result,
        ['category'=>'navigation','route'=>$aliases[$text],'reason'=>'bare_tile']);
    if(preg_match('/^(?:und )?(?:in|aus|bei|auf|vor|hinter|neben|unter|ueber|zwischen|seit|mit|nach|an|von|zu) welche[rsnm]?\s+\S+\s+\S+/u',$text))
        return array_replace($result,['category'=>'query','reason'=>'prepositional_question']);
    if(preg_match('/^und (?:welche[rsnm]?|wie|was|wann|seit wann|wo|wer|warum|wieso|ist|sind|hat|haben|hast|kennst|gibt)\b/u',$text))
        return array_replace($result,['category'=>'query','reason'=>'new_question_after_and']);
    if(strcasecmp($intent,'HausUndIntent')===0
        || preg_match('/^und(?: |$)/D',$text)
        || (preg_match('/^(?:und )?(?:im|in der|in dem|in den|in|auf der|auf dem|am|beim) ([a-z0-9 ]{1,70})$/D',$text,$location)
            && !preg_match('/\b(?:welche|welcher|wie|ist|sind|schalte|schalten|mach|stelle|'
                .'oeffne|schliesse|starte|stoppe|dimme|fahre|an|aus|ein|auf|zu|prozent)\b/',$location[1])))
        return array_replace($result,['category'=>'query','reason'=>'possible_location_followup']);
    // "Öffne die Jalousie" meint eher die physische Beschattung,
    // "Öffne die Kachel Jalousie" dagegen eindeutig die Navigation.
    if(preg_match('/^oeffne\\s+(?:die\\s+)?(?:jalousie|jalousien|rollo|rollos|rollladen|rolllaeden)(?:\\s|$)/u',$text)) {
        return array_replace($result,['category'=>'action','reason'=>'explicit_blind_action']);
    }
    if (preg_match('/^(?:oeffne|oeffnen|zeige\s+(?:mir\s+)?(?:die\s+)?(?:kachel|seite|ansicht|menue)\s+(?:fuer\s+)?|gehe\s+(?:zu|zum|zur)\s+|geh\s+(?:zu|zum|zur)\s+|wechsle?\s+(?:zu|zum|zur)\s+|navigiere\s+(?:zu|zum|zur)\s+)(.+)$/u',$text,$m)) {
        $target=trim($m[1]);
        $target=preg_replace('/^(?:(?:die|das|den|der|dem|zum|zur|kachel|seite|ansicht|menue|bereich|fuer)\s+)+/u','',$target)??$target;
        if (in_array($target,['startseite','hauptmenue','home','hauptansicht'],true))
            return array_replace($result,['category'=>'navigation','route'=>'main_launch','reason'=>'explicit_home']);
        if(isset($aliases[$target]))return array_replace($result,
            ['category'=>'navigation','route'=>$aliases[$target],'reason'=>'explicit_tile']);
    }
    if (preg_match('/\b(?:x ?sense|x ?sens|ex ?sense|brandmelde\w*|rauchmelde\w*|rauchalarm\w*|wassermelde\w*|wasseralarm\w*|sicherheitsbericht)\b/',$text))
        return array_replace($result,['category'=>'query','reason'=>'security_question']);
    if (preg_match('/\b(?:wetter\w*|tauernwetter|vorhersage|froggit|frogit|ecowitt|433\s*station|wind\w*|boeen?|regen\w*|regnet|geregnet|niederschlag\w*|taupunkt|luftdruck|uv(?: index)?|bodenfeucht\w*|bodensensor\w*|rasenfeucht\w*|frost|friert|aussentemperatur)\b/',$text))
        return array_replace($result,['category'=>'query','reason'=>'weather_question']);
    if (preg_match('/^(?:braucht|brauchen|muss|soll|sollte)\b/',$text)
        && preg_match('/\b(?:rasen|hecke|beet|boden|troege)\b/',$text))
        return array_replace($result,['category'=>'query','reason'=>'weather_care_question']);
    if (preg_match('/\\b(?:fussball|bundesliga|tabelle|fc bayern|bayern)\\b/u', $text))
        return array_replace($result,['category'=>'query','reason'=>'football_question']);
    if (IAHHeatingSystemQuery::stoveTopic($text))
        return array_replace($result,['category'=>'query','reason'=>'kachelofen_question']);
    if (IAHHomeConnect::recognizes($text))
        return array_replace($result,['category'=>'query','reason'=>'home_connect_question']);
    if (IAHHeatingSystemQuery::topic($text) !== null)
        return array_replace($result,['category'=>'query','reason'=>'heating_question']);
    if (preg_match('/^(?:laeuft|laufen|wie viele|status|heizstarts)\b.*\b(?:bewaesserung|gartenpumpe|rohrbegleitheizung|kreise|kreis \d+)\b/',$text))
        return array_replace($result,['category'=>'query','reason'=>'irrigation_question']);
    if (IAHUps::topic($text) !== null)
        return array_replace($result,['category'=>'query','reason'=>'ups_question']);
    if (IAHPvStatusQuestion::match($text)!=='')
        return array_replace($result,['category'=>'query','reason'=>'energy_question']);
    if(preg_match('/^(?:schalte|schalt|mach|stelle|stell|fahre|fahr|oeffne|schliesse|starte|start|stoppe|stop|dimme|dimm|aktiviere|deaktiviere|setze)\b/u',$text)) {
        return array_replace($result,['category'=>'action','reason'=>'explicit_action']);
    }
    if(preg_match('/^(?:wer|was|wann|wo|wie|wieviel|welche|welcher|welches|welchen|welchem|ist|sind|hat|haben|gibt|pruefe|pruef|kontrolliere|zaehle|zeige\s+mir|sag\s+mir|sage\s+mir|warum|wieso|seit\s+wann|kennst|hast|kannst\s+du)\b/u',$text)) {
        return array_replace($result,['category'=>'query','reason'=>'explicit_query']);
    }
    // Kein erratenes Schalten bei unvollständigen Befehlen.
    if ($intent==='HomeAgentFrageIntent')return array_replace($result,
        ['category'=>'clarify','reason'=>'unclear_freetext','clarify'=>true]);
    return $result;
}
function iah_vir_execute(array $input,array &$data,int $now): array
{
    $op=(string)($input['op']??'');
    $device=(string)($input['deviceId']??'');
    // Ohne Alexa-Gerätekennung keine geräteübergreifende Kontext-Zuordnung.
    $deviceHash=$device!=='' ? substr(hash('sha256','IAH-Voice-v1|'.$device),0,16) : 'unknown';
    $devices=&$data['devices'];
    if(!is_array($devices??null))$devices=[];
    $old=$device!=='' ? (array)($devices[$deviceHash]??[]) : [];
    if($op==='classify') {
        $decision=iah_vir_classify($input,$old);
        $kind=(string)$decision['category'];
        $safeAplArgs=[];
        foreach(array_slice((array)($input['aplArgs']??[]),0,4) as $arg) {
            $value=is_scalar($arg)?strtolower(trim((string)$arg)):'';
            $safeAplArgs[]=$value!=='' && preg_match('/^[a-z0-9_-]{1,50}$/D',$value)===1
                ? $value : 'other';
        }
        $isApl=!empty($decision['apl']);
        $diagnostic=[
            'at'=>date('c',$now),'deviceHash'=>$deviceHash,
            'category'=>$kind,'reason'=>(string)$decision['reason'],
            'route'=>(string)$decision['route'],
            'intent'=>substr(preg_replace('/[^a-zA-Z0-9_-]/','',(string)($input['intent']??''))??'',0,70),
            'requestType'=>substr(preg_replace('/[^a-zA-Z0-9_.-]/','',(string)($input['requestType']??''))??'',0,80),
            'chars'=>$isApl?0:mb_strlen((string)($input['text']??''),'UTF-8'),
            'transcript'=>!$isApl&&!empty($input['storeTranscript']) ? iah_vir_transcript((string)($input['text']??'')) : '',
            'screen'=>(bool)($input['screen']??false),
            'viewportMode'=>substr(preg_replace('/[^a-zA-Z]/','',(string)($input['viewportMode']??''))??'',0,16),
            'viewportShape'=>substr(preg_replace('/[^a-zA-Z]/','',(string)($input['viewportShape']??''))??'',0,16),
            'aplSource'=>substr(preg_replace('/[^a-zA-Z]/','',(string)($input['aplSource']??''))??'',0,40),
            'aplArgsCount'=>min(20,count((array)($input['aplArgs']??[]))),
            'aplArgs'=>$safeAplArgs,
            'contextDomain'=>(string)$decision['contextDomain'],
        ];
        $data['last']=$diagnostic;
        $data['history']??=[];
        array_unshift($data['history'],$diagnostic);
        $data['history']=array_slice($data['history'],0,80);
        $data['counts'][$kind]=1+(int)($data['counts'][$kind]??0);
        $decision['deviceHash']=$deviceHash;
        return $decision;
    }
    if($op==='outcome') {
        $backend=(string)($input['backend']??'');
        if(!in_array($backend,['RoomsCatalog','Classic'],true))$backend='unbekannt';
        $entry=[
            'at'=>date('c',$now),'deviceHash'=>$deviceHash,
            'category'=>'ki_outcome','backend'=>$backend,
            'success'=>(bool)($input['success']??false),
            'durationMs'=>max(0,min((60 * 1000),(int)($input['durationMs']??0))),
            'model'=>substr(preg_replace('/[^a-zA-Z0-9_.-]/','',(string)($input['model']??''))??'',0,50)
        ];
        $data['last']=$entry;
        $data['history']??=[];
        array_unshift($data['history'],$entry);
        $data['history']=array_slice($data['history'],0,80);
        $data['counts']['ki_outcome']=1+(int)($data['counts']['ki_outcome']??0);
        return ['ok'=>true];
    }
    if($op==='complete') {
        $route=(string)($input['route']??'');
        if ($device!=='' && (in_array($route,['main_launch','licht','jalousie','heizung','lueftung','geraete','bewaesserung',
            'einstellungen','sicherheit','listen','energie','kamera','info','szene'],true)
            || preg_match('/^[a-z][a-z0-9_-]{1,49}$/D',$route)===1)) {
            $prior=(string)($old['domain']??'');
            if ($prior===$route) $prior=(string)($old['previous']??'main_launch');
            $devices[$deviceHash]=['domain'=>$route,'previous'=>$prior,'updatedUnix'=>$now,
                'screen'=>(bool)($input['screen']??false)];
            $data['lastRoute']=['at'=>date('c',$now),'deviceHash'=>$deviceHash,
                'category'=>'ui_rendered','reason'=>'renderer_success',
                'route'=>$route,'previous'=>$prior,
                'source'=>substr(preg_replace('/[^a-zA-Z0-9_-]/','',(string)($input['source']??''))??'',0,40)];
            $data['last']=$data['lastRoute'];
            $data['history']??=[];
            array_unshift($data['history'],$data['lastRoute']);
            $data['history']=array_slice($data['history'],0,80);
            $data['counts']['ui_rendered']=1+(int)($data['counts']['ui_rendered']??0);
        }
        return ['ok'=>true];
    }
    return ['ok'=>false,'reason'=>'invalid_operation'];
}
function iah_vir_ip_symcon(array $input): array
{
    $instanceId=(int)($input['instanceId']??0);
    if($instanceId<=0||!function_exists('IPS_GetObjectIDByIdent'))return ['ok'=>false];
    // EnsureInfrastructure() erzeugt:
    // Modulinstanz → Diagnose (iahDiag) → KI-Sprachrouter (iahVoiceDiag)
    // → Router-Datenspeicher (iahVoiceState).
    // Der alte direkte Lookup übersprang 'iahDiag' und gab stets
    // ['ok'=>false] zurück, was Action als helper_unavailable meldete.
    $diag=(int)@IPS_GetObjectIDByIdent('iahDiag',$instanceId);
    $category=$diag>0?(int)@IPS_GetObjectIDByIdent('iahVoiceDiag',$diag):0;
    // Rückwärtskompatibel für eventuell ältere manuelle Strukturen.
    if($category<=0)$category=(int)@IPS_GetObjectIDByIdent('iahVoiceDiag',$instanceId);
    $storage=$category>0?(int)@IPS_GetObjectIDByIdent('iahVoiceState',$category):0;
    if($storage<=0||!IPS_VariableExists($storage)) {
        IPS_LogMessage('Alexa','VoiceRouter.storage_missing diag='.(int)($diag>0)
            .' category='.(int)($category>0).' state='.(int)($storage>0));
        return ['ok'=>false,'reason'=>'storage_missing'];
    }
    $lock='IAH.VoiceRouter.'.$instanceId;
    if(!IPS_SemaphoreEnter($lock,1000))return ['ok'=>false,'reason'=>'busy'];
    try {
        $data=json_decode((string)GetValueString($storage),true);
        if(!is_array($data))$data=[];
        $now=time();
        $result=iah_vir_execute($input,$data,$now);
        // Ablaufende Geräte-Kontexte beschränken; keine Rohkennungen speichern.
        foreach ((array)($data['devices']??[]) as $hash=>$device) {
            if($now-(int)($device['updatedUnix']??0)>(24 * 60 * 60))unset($data['devices'][$hash]);
        }
        if(count((array)($data['devices']??[]))>32) {
            uasort($data['devices'],static fn($a,$b)=>(int)($b['updatedUnix']??0)<=>(int)($a['updatedUnix']??0));
            $data['devices']=array_slice($data['devices'],0,32,true);
        }
        SetValueString($storage,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
        foreach ([
            'iahVoiceLast'=>json_encode($data['last']??[],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),
            'iahVoiceHistory'=>json_encode($data['history']??[],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),
            'iahVoiceCounters'=>json_encode($data['counts']??[],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),
            'iahVoiceContexts'=>json_encode($data['devices']??[],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)
        ] as $ident=>$value) {
            $id=(int)@IPS_GetObjectIDByIdent($ident,$category);
            if($id>0&&IPS_VariableExists($id))SetValueString($id,$value);
        }
        if(in_array(($input['op']??''),['classify','complete','outcome'],true)) {
            $last=$data['last']??[];
            // Ausdrücklich erlaubte Sprache im Diagnoseverlauf, aber keine
            // IDs, Access-Tokens oder APL-Argumentinhalte protokollieren.
            IPS_LogMessage('Alexa','VoiceRouter '.json_encode($last,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
        }
        return $result;
    } catch(Throwable $e) {
        IPS_LogMessage('Alexa','VoiceRouter.error type='.get_class($e));
        return ['ok'=>false];
    } finally { IPS_SemaphoreLeave($lock); }
}
if (isset($_IPS['voiceIntentRouterJson']) && is_string($_IPS['voiceIntentRouterJson'])) {
    try {
        $args=json_decode($_IPS['voiceIntentRouterJson'],true,512,JSON_THROW_ON_ERROR);
        echo json_encode(iah_vir_ip_symcon((array)$args),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    } catch(Throwable $e) {
        echo json_encode(['ok'=>false,'reason'=>'invalid_input']);
    }
}
