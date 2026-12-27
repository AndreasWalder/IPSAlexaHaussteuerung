<?php
declare(strict_types=1);

require_once __DIR__ . '/../IPSAlexaHaussteuerung/resources/helpers/OwnAudio.php';
require_once __DIR__ . '/../IPSAlexaHaussteuerung/resources/action_entry.php';

$count = 0;
function check(bool $ok, string $test): void
{
    global $count;
    if (!$ok) throw new RuntimeException('Failed: ' . $test);
    ++$count;
}
$host = 'audio.example.org';
$url = 'https://' . $host . '/own-audio/private-test/test.mp3';
$row = ['enabled'=>true, 'name'=>'Eigener Test', 'aliases'=>'Test, MÜSli', 'url'=>$url];
$props = ['SystemConfigScriptId'=>14, 'LOG_LEVEL'=>'info', 'OwnAudioEnabled'=>true, 'OwnAudioTestAlias'=>'test',
    'OwnAudioAllowedHost'=>$host, 'OwnAudioStreams'=>json_encode([$row]),'OwnAudioNavSigningKey'=>str_repeat('a',64),'musicArtworkBase'=>'https://icons.example.org','musicArtworkSource'=>42];

$result = IAHOwnAudio::decide($props, 'HausmusikTestIntent', '');
check($result['code']==='play_sent' && $result['directive']['type']==='AudioPlayer.Play', 'play');
check($result['directive']['playBehavior']==='REPLACE_ALL', 'replace all');
check($result['directive']['audioItem']['stream']['url']===$url, 'configured URL');
check($result['directive']['audioItem']['stream']['offsetInMilliseconds']===0, 'start');
check($result['directive']['audioItem']['metadata']['title']==='Eigener Test', 'metadata');
check(!str_contains($result['speech'], $url), 'no URL in spoken result');
check($result['directive']['audioItem']['stream']['token'] !== IAHOwnAudio::decide($props, 'HausmusikTestIntent', '')['directive']['audioItem']['stream']['token'], 'fresh token');
check(IAHOwnAudio::decide($props, 'HausmusikPlayIntent', '  müSLi  ')['code']==='play_sent', 'alias');
check(IAHOwnAudio::decide($props, 'HausmusikPlayIntent', 'https://other.example.org/test.mp3')['code']==='not_found', 'voice cannot inject URL');
check(IAHOwnAudio::decide($props, 'HausmusikPlayIntent', '')['code']==='missing_alias', 'no fallback');
check(IAHOwnAudio::decide($props, 'GetHaus', 'test')['code']==='unhandled', 'no house intent interception');
check(IAHOwnAudio::decide(array_replace($props,['OwnAudioEnabled'=>false]), 'HausmusikTestIntent', '')['code']==='disabled', 'disabled');
check(IAHOwnAudio::decide(array_replace($props,['OwnAudioEnabled'=>'false']), 'HausmusikTestIntent', '')['code']==='disabled', 'strict opt in');
check(IAHOwnAudio::decide($props,'HausmusikStopIntent','')['directive']===['type'=>'AudioPlayer.Stop'], 'stop');
check(IAHOwnAudio::decide(array_replace($props,['OwnAudioStreams'=>'{bad']), 'HausmusikTestIntent','')['code']==='invalid_catalog', 'invalid JSON');
check(IAHOwnAudio::decide(array_replace($props,['OwnAudioStreams'=>json_encode([$row,$row])]), 'HausmusikTestIntent','')['code']==='duplicate_alias', 'duplicate alias');
check(IAHOwnAudio::decide(array_replace($props,['OwnAudioStreams'=>json_encode([array_replace($row,['enabled'=>false])])]), 'HausmusikTestIntent','')['code']==='not_found', 'disabled row');
foreach ([
    'http://' . $host . '/test.mp3',
    'https://' . $host . ':8443/test.mp3',
    'https://' . $host . '.evil.example.org/test.mp3',
    'https://evil.example.org/test.mp3',
    'https://user:pass@' . $host . '/test.mp3',
    'https://' . $host . '/test.mp3#fragment',
    'https://' . $host . '/x%0D%0A.mp3',
    'https://' . $host . '/test file.mp3',
    'https://' . $host . '/',
    'https://' . $host . '\\evil.example.org/test.mp3',
] as $bad) check(!IAHOwnAudio::validUrl($bad,$host), 'reject invalid URL');
check(!IAHOwnAudio::validUrl('https://127.0.0.1/test.mp3','127.0.0.1'), 'reject IP host');
check(!IAHOwnAudio::validUrl('https://nas.local/test.mp3','nas.local'), 'reject local hostname');
check(IAHOwnAudio::validUrl('https://' . $host . ':443/test.mp3?sig=private',$host), 'HTTPS 443 and bearer path/query');
check(IAHOwnAudio::decide(array_replace($props,['OwnAudioAllowedHost'=>'other.example.org']), 'HausmusikTestIntent','')['code']==='invalid_stream', 'host mismatch');

 // Integration test: execute actual generated Action branch using minimal Patami/Symcon stand-ins.
class TellResponse implements JsonSerializable
{
    public array $directives = [];
    protected array $body;
    public function __construct(public string $speech) {$this->body=['response'=>['outputSpeech'=>['text'=>$speech],'shouldEndSession'=>true,'directives'=>[]]];}
    public function jsonSerialize(): mixed {return $this->body;}
    public function SetRequest(object $request): void {$this->body=['response'=>['directives'=>$this->directives,'shouldEndSession'=>true],'sessionAttributes'=>[]];}
    public static function CreatePlainText(string $speech): self {return new self($speech);}
    public function AddDirective(array $directive): void
    {
        if (!empty($GLOBALS['rejectDirective'])) throw new RuntimeException('simulated SDK rejection');
        $this->directives[] = $directive;
        $this->body['response']['directives'][]=$directive;
    }
}
class AudioTestRequest
{
    public function __construct(private array $data) {}
}
function IPS_GetParent(int $id): int {return [11=>12, 13=>12, 14=>($GLOBALS['wrongHelperOwner'] ?? 13), 21=>22][$id] ?? 0;}
function IPS_InstanceExists(int $id): bool {return in_array($id, [12,22], true);}
function IPS_GetInstanceListByModuleID(string $id): array {return $GLOBALS['moduleInstances'] ?? [12];}
function IPS_GetConfiguration(int $id): string {return json_encode($GLOBALS['props']);}
function IPS_GetObjectIDByIdent(string $ident, int $parent): int|false
{
    return $parent === 12 && $ident === 'iahHelper' ? 13 : ($parent === 13 && $ident === 'ownAudioScript' ? 14 : false);
}
function IPS_GetObjectIDByName(string $name,int $parent): false {return false;}
function IPS_ScriptExists(int $id): bool {return $id===14;}
function IPS_GetScriptFile(int $id): string {return __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/OwnAudio.php';}
function IPS_LogMessage(string $channel, string $message): void {$GLOBALS['logs'][]=$message;}

$_IPS = ['SELF'=>11];
$logs = [];
$test = new AudioTestRequest(['request'=>['type'=>'IntentRequest','intent'=>['name'=>'HausmusikTestIntent']]]);
$answer = Execute($test);
check($answer instanceof TellResponse && $answer->directives[0]['type']==='AudioPlayer.Play', 'Action sends actual directive');
$props['OwnAudioEchoTestEnabled']=true;
$existing = new AudioTestRequest(['request'=>['type'=>'IntentRequest','intent'=>['name'=>'HausBefehlIntent',
    'slots'=>['Frage'=>['value'=>'Hausmusik Test']]]]]);
$existingAnswer = Execute($existing);
check($existingAnswer instanceof TellResponse && $existingAnswer->directives[0]['type']==='AudioPlayer.Play', 'Existing HausBefehlIntent opt-in test');
check($existingAnswer->directives[0]['audioItem']['stream']['url']===$url, 'Existing test uses configured stream');
$existingAlternate = new AudioTestRequest(['request'=>['type'=>'IntentRequest','intent'=>['name'=>'HausBefehlIntent',
    'slots'=>['frage'=>['slotValue'=>['value'=>'Haus Musik Test']]]]]]);
check(Execute($existingAlternate)->directives[0]['type']==='AudioPlayer.Play','Alternate exact phrase');
foreach (['house musiktest', 'musikprobe', 'Musik Probe', 'musiktest', 'hausmusiktest'] as $phrase) {
    $recognized = new AudioTestRequest(['request'=>['type'=>'IntentRequest','intent'=>['name'=>'HausBefehlIntent',
        'slots'=>['Frage'=>['value'=>$phrase]]]]]);
    check(Execute($recognized)->directives[0]['type']==='AudioPlayer.Play', 'Exact observed/short test alias: ' . $phrase);
}
$getHaus = new AudioTestRequest(['request'=>['type'=>'IntentRequest','intent'=>['name'=>'GetHaus',
    'slots'=>['action'=>['value'=>'musikprobe'], 'room'=>['name'=>'room']]]]]);
check(Execute($getHaus)->directives[0]['type']==='AudioPlayer.Play', 'GetHaus exact Musikprobe from actual log');
$_IPS = [];
check(Execute($getHaus)->directives[0]['type']==='AudioPlayer.Play', 'Patami without SELF uses unique config instance');
check(in_array('Hausmusik.diagnostic instance=unique_config', $logs, true), 'unique resolution logged');
$_IPS=['SELF'=>21];
check(Execute($getHaus)->directives[0]['type']==='AudioPlayer.Play', 'Patami external script with unrelated parent');
$moduleInstances = [12,22];
$_IPS=[];
check(Execute($getHaus)->directives===[], 'ambiguous instances fail closed');
check(in_array('Hausmusik.diagnostic failed stage=instance_check code=instance_unverified errorType=RuntimeException', $logs, true), 'instance failure diagnosed');
$_IPS=['SELF'=>11];
check(Execute($getHaus)->directives[0]['type']==='AudioPlayer.Play', 'directly owned action with multiple instances');
$moduleInstances=[12];
$wrongHelperOwner=22;
check(Execute($getHaus)->directives===[], 'wrong helper owner rejected');
check(in_array('Hausmusik.diagnostic failed stage=helper_resolve code=helper_missing errorType=RuntimeException', $logs, true), 'helper failure diagnosed');
unset($wrongHelperOwner);
$props['OwnAudioEchoTestEnabled']=false;
$play = new AudioTestRequest(['request'=>['type'=>'IntentRequest','intent'=>['name'=>'HausmusikPlayIntent',
    'slots'=>['stream'=>['value'=>'Müsli']]]]]);
check(Execute($play)->directives[0]['audioItem']['stream']['url']===$url, 'Action slot');
$stop = new AudioTestRequest(['request'=>['type'=>'IntentRequest','intent'=>['name'=>'HausmusikStopIntent']]]);
check(Execute($stop)->directives[0]['type']==='AudioPlayer.Stop', 'Action stop');
$event = new AudioTestRequest(['request'=>['type'=>'AudioPlayer.PlaybackStarted',
    'token'=>$answer->directives[0]['audioItem']['stream']['token']]]);
check(Execute($event)===null && in_array('Hausmusik.event AudioPlayer.PlaybackStarted',$logs,true), 'Event guard, no directive or house action');
$rejectDirective = true;
check(Execute($test)->directives===[] && in_array('Hausmusik.directive sdk_or_helper_error',$logs,true), 'SDK fail closed');
check(in_array('Hausmusik.diagnostic failed stage=directive_add code=directive_error errorType=RuntimeException', $logs, true), 'SDK stage diagnosed');
$rejectDirective = false;
$props['OwnAudioEnabled']=false;
check(Execute($test)->directives===[], 'disabled Action');
check(!str_contains(implode("\n",$logs), $url) && !str_contains(implode("\n",$logs), $answer->directives[0]['audioItem']['stream']['token']), 'no secrets in Action logs');

// Queue route: wrapper only exists after the legacy regression checks above.
if (!function_exists('IAH_HausmusikDispatch')) {
    function IAH_HausmusikDispatch(int $instance,string $key,string $type,string $intent,string $alias,string $token,int $offset): string {
        $GLOBALS['queueCalls'][]=[$instance,$key,$type,$intent,$alias,$token,$offset];
        return json_encode($GLOBALS['queueResult']);
    }
    function IAH_HausmusikRejectDirective(int $instance,string $token): void {$GLOBALS['rejectedTokens'][]=$token;}
}
$props['OwnAudioEnabled']=true;
$props['OwnAudioEchoTestEnabled']=true;
$props['OwnAudioQueueEnabled']=true;
$queueResult=['handled'=>true,'code'=>'nav_play_sent','speech'=>'Musik','directive'=>$answer->directives[0]];
$device=['System'=>['device'=>['deviceId'=>'fictional-device']]];
$startUi=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'IntentRequest','intent'=>['name'=>'GetHaus','slots'=>['action'=>['value'=>'musikstart']]]]]);
check(Execute($startUi)->directives[0]['type']==='AudioPlayer.Play','UI exact trigger through real Action');
check($queueCalls[0][1]===hash('sha256','fictional-device')&&$queueCalls[0][3]==='HausmusikUiIntent','device hash and UI intent');
$queueResult=['handled'=>true,'code'=>'queue_enqueued','speech'=>'','directive'=>array_replace($answer->directives[0],['playBehavior'=>'ENQUEUE'])];
$callback=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'AudioPlayer.PlaybackNearlyFinished','token'=>$answer->directives[0]['audioItem']['stream']['token']]]);
$eventResponse=Execute($callback);
check($eventResponse instanceof TellResponse,'event keeps SDK type');
check(array_keys(json_decode(json_encode($eventResponse),true)['response'])===['directives'],'event response has only directive');
$rejectDirective=true;
check(Execute($callback)===null&&!empty($rejectedTokens),'event SDK rejection returns null and rolls back token');
$rejectDirective=false;
$before=count($queueCalls);
check(Execute($test)->directives[0]['type']==='AudioPlayer.Play'&&count($queueCalls)===$before,'legacy Musikprobe remains independent');

if (!function_exists('IAH_HausmusikRuntimeFlags')) {
    function IAH_HausmusikRuntimeFlags(int $instance): string {return json_encode(['configOwner'=>55,'OwnAudioEnabled'=>true,'OwnAudioQueueEnabled'=>true,'OwnAudioEchoTestEnabled'=>true]);}
    function IAH_HausmusikDiagnostic(int $instance,string $message):void {$GLOBALS['musicLogs'][]=$message;}
}
$props['OwnAudioEnabled']=false; // The migrated module is now the sole source.
$queueResult=['handled'=>true,'code'=>'nav_play_sent','speech'=>'Musik','directive'=>$answer->directives[0]];
$voiceArtist=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'IntentRequest','intent'=>['name'=>'GetHaus','slots'=>['action'=>['value'=>'spiele Musik von Bon Jovi']]]]]);
check(Execute($voiceArtist)->directives[0]['type']==='AudioPlayer.Play','existing GetHaus explicit artist voice');
$last=end($queueCalls);check($last[3]==='HausmusikArtistIntent'&&$last[4]==='Bon Jovi','artist selector preserves actual artist');
$voicePlay=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'IntentRequest','intent'=>['name'=>'HausBefehlIntent','slots'=>['Frage'=>['value'=>'Spiele Bon Jovi ab']]]]]);
check(Execute($voicePlay)->directives[0]['type']==='AudioPlayer.Play','existing house play phrase');
$last=end($queueCalls);check($last[3]==='HausmusikPlayIntent'&&$last[4]==='Bon Jovi','play suffix stripped');
$dedicated=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'IntentRequest','intent'=>['name'=>'HausmusikArtistIntent','slots'=>['artist'=>['value'=>'Bon Jovi']]]]]);
check(Execute($dedicated)->directives[0]['type']==='AudioPlayer.Play','dedicated artist intent');
$last=end($queueCalls);check($last[3]==='HausmusikArtistIntent'&&$last[4]==='Bon Jovi','dedicated artist exact slot');
check(Execute($test)->directives[0]['type']==='AudioPlayer.Play','musicprobe uses active child even when old enabled false');
check(in_array('Hausmusik.diagnostic voice_artist',$musicLogs,true)&&in_array('Hausmusik.directive nav_play_sent',$musicLogs,true),'isolated diagnostic channel');

// Early APL routing through the installed Action. Native view/play stays on request device.
class AskResponse extends TellResponse {
    public static function Create(): self {return new self('');}
}
function IAH_HausmusikAplEvent(int $id,string $key,string $args,string $token):string {
    $GLOBALS['aplCalls'][]=[$id,$key,json_decode($args,true),$token];
    return json_encode($GLOBALS['aplResult']);
}
$aplResult=['handled'=>true,'code'=>'apl_browse','speech'=>'','apl'=>['token'=>'iah-hausmusik','doc'=>['type'=>'APL'],'ds'=>['music'=>[]]]];
$tile=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'Alexa.Presentation.APL.UserEvent','arguments'=>['GetHaus','home','hausmusik'],'token'=>'main']]);
$r=Execute($tile);
check($r instanceof AskResponse&&$r->directives[0]['type']==='Alexa.Presentation.APL.RenderDocument','actual APL tile action render');
check($aplCalls[0][1]===hash('sha256','fictional-device')&&$aplCalls[0][2]===['GetHaus','hausmusik'],'actual APL tile hash and normalized click');
$aplResult=['handled'=>true,'code'=>'nav_play_sent','speech'=>'Musik','directive'=>$answer->directives[0]];
$tap=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'Alexa.Presentation.APL.UserEvent','arguments'=>['iahHausmusik','play','artist','artist-id'],'token'=>'iah-hausmusik']]);
$r=Execute($tap);
check(!($r instanceof AskResponse)&&count($r->directives)===1&&$r->directives[0]['type']==='AudioPlayer.Play','actual APL play returns only audio directive');
check($aplCalls[1][2]===['iahHausmusik','play','artist','artist-id'],'APL exact item selection');
$rejectDirective=true;
$r=Execute($tap);
check($r->directives===[]&&in_array($answer->directives[0]['audioItem']['stream']['token'],$rejectedTokens,true),'APL SDK failure rejects pending token');
$rejectDirective=false;

// Video must not use the audio callback serializer: actual Action result
// is a SDK-compatible named response and contains only the VideoApp directive.
$videoDirective=['type'=>'VideoApp.Launch','videoItem'=>[
    'source'=>'https://audio.example.org/fixture/index.m3u8','metadata'=>['title'=>'Fixture']]];
$videoDevice=$device;$videoDevice['System']['device']['supportedInterfaces']=['Alexa.Presentation.APL'=>[],'VideoApp'=>[]];
$aplResult=['handled'=>true,'code'=>'video_hls_launch_sent','speech'=>'','directive'=>$videoDirective];
$videoTap=new AudioTestRequest(['context'=>$videoDevice,'request'=>['type'=>'Alexa.Presentation.APL.UserEvent','arguments'=>['iahHausmusik','videoPlay','px-18'],'token'=>'iah-hausmusik']]);
$r=Execute($videoTap);
$expectedVideo=['version'=>'1.0','response'=>['directives'=>[$videoDirective]]];
check($r instanceof TellResponse&&$r->GetData()===$expectedVideo,'video response is SDK-compatible and omits session field');
check(json_decode($r->GetText(),true)===$expectedVideo&&json_decode(json_encode($r),true)===$expectedVideo,'video wire format');
check($r->IsAudioEventResponse(),'video response not retained as repeatable speech');
$r->SetRequest($videoTap);
check(json_decode($r->GetText(),true)===$expectedVideo,'video wire format remains valid after SDK attaches request');
check(in_array('Hausmusik.video response_ready',$musicLogs,true),'video response serialized successfully');
// APL video only when opted in by module and the requesting device reports H.264.
$aplResult['videoApl']=['token'=>'iah-hausmusik-video','doc'=>['type'=>'APL'],'ds'=>['video'=>['url'=>$videoDirective['videoItem']['source']]]];
$aplVideoDevice=$videoDevice;$aplVideoDevice['Viewport']=['video'=>['codecs'=>['H_264_41']]];
$aplVideoTap=new AudioTestRequest(['context'=>$aplVideoDevice,'request'=>['type'=>'Alexa.Presentation.APL.UserEvent','arguments'=>['iahHausmusik','videoPlay','px-18'],'token'=>'iah-hausmusik']]);
$r=Execute($aplVideoTap);
check($r->GetData()['response']['directives'][0]['type']==='Alexa.Presentation.APL.RenderDocument'&&$r->GetData()['response']['shouldEndSession']===true,'embedded video ends voice session without opening microphone');
check($r->IsAudioEventResponse()&&in_array('Hausmusik.video apl_response_ready',$musicLogs,true),'embedded signed video is not repeatable speech');
check(Execute($videoTap)->GetData()===$expectedVideo,'missing APL video codec keeps native fallback');
unset($aplResult['videoApl']);
$unsupportedVideo=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'Alexa.Presentation.APL.UserEvent','arguments'=>['iahHausmusik','videoPlay','px-18'],'token'=>'iah-hausmusik']]);
$before=count($aplCalls);
check(Execute($unsupportedVideo)->directives===[]&&count($aplCalls)===$before,'video denied on unsupported device');
$aplResult['directive']['videoItem']['source']=null;
check(Execute($videoTap)->directives===[]&&in_array('Hausmusik.apl response_error stage=video_response errorType=RuntimeException',$musicLogs,true),'precise safe video response diagnostic');

// Tokenless physical playback controls must reach the dispatcher with
// a verified current device; the module checks that device's queue.
$queueResult=['handled'=>true,'code'=>'nav_play_sent','speech'=>'','directive'=>$answer->directives[0]];
$tapNext=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'PlaybackController.NextCommandIssued']]);
$r=Execute($tapNext);
check($r instanceof TellResponse&&$r->directives[0]['type']==='AudioPlayer.Play','tokenless native next forwarded');
$last=end($queueCalls);
check($last[1]===hash('sha256','fictional-device')&&$last[2]==='PlaybackController.NextCommandIssued'&&$last[5]==='','tokenless current device only');
check(in_array('Hausmusik.event_received type=PlaybackController.NextCommandIssued token=missing device=present',$musicLogs,true),'arrival logged before token guard');
$foreign=new AudioTestRequest(['context'=>array_replace($device,['AudioPlayer'=>['token'=>'foreign']]),'request'=>['type'=>'PlaybackController.NextCommandIssued']]);
$before=count($queueCalls);
check(Execute($foreign)===null&&count($queueCalls)===$before,'foreign token still ignored');
$queueResult=['handled'=>true,'code'=>'nav_play_sent','speech'=>'Musik','directive'=>$answer->directives[0]];
$voicePlaylist=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'IntentRequest','intent'=>['name'=>'GetHaus','slots'=>['action'=>['value'=>'Spiele Playlist Party ab']]]]]);
check(Execute($voicePlaylist)->directives[0]['type']==='AudioPlayer.Play','voice playlist existing house intent');
$last=end($queueCalls);check($last[3]==='HausmusikPlayIntent'&&$last[4]==='Playlist Party','playlist marker preserved');
$voiceResume=new AudioTestRequest(['context'=>$device,'request'=>['type'=>'IntentRequest','intent'=>['name'=>'HausmusikResumeIntent']]]);
check(Execute($voiceResume)->directives[0]['type']==='AudioPlayer.Play','explicit resume routed');
$last=end($queueCalls);check($last[3]==='HausmusikResumeIntent','resume intent unchanged');
$screen=$device;$screen['System']['device']['supportedInterfaces']=['Alexa.Presentation.APL'=>[]];
$aplResult=['handled'=>true,'code'=>'apl_browse','speech'=>'','apl'=>['token'=>'iah-hausmusik','doc'=>['type'=>'APL'],'ds'=>['music'=>[]]]];
$voiceBrowse=new AudioTestRequest(['context'=>$screen,'request'=>['type'=>'IntentRequest','intent'=>['name'=>'GetHaus','slots'=>['action'=>['value'=>'zeige playlists']]]]]);
check(Execute($voiceBrowse) instanceof AskResponse,'voice playlists renders APL');
$last=end($aplCalls);check($last[2]===['iahHausmusik','browse','playlist','',0]&&$last[3]==='iah-hausmusik','voice navigation scoped');
$voiceVideos=new AudioTestRequest(['context'=>$screen,'request'=>['type'=>'IntentRequest','intent'=>['name'=>'GetHaus','slots'=>['action'=>['value'=>'zeige Plex-Videos']]]]]);
check(Execute($voiceVideos) instanceof AskResponse&&end($aplCalls)[2]===['iahHausmusik','videoList'],'exact video voice shortcut');
$backDevice=$screen;$backDevice['Alexa.Presentation.APL']=['token'=>'iah-hausmusik-video'];
$voiceBack=new AudioTestRequest(['context'=>$backDevice,'request'=>['type'=>'IntentRequest','intent'=>['name'=>'AMAZON.NavigateBackIntent']]]);
check(Execute($voiceBack) instanceof AskResponse&&end($aplCalls)[2]===['iahHausmusik','videoBack']&&end($aplCalls)[3]==='iah-hausmusik-video','back intent only for active video document');
$template=file_get_contents(__DIR__.'/../IPSAlexaHaussteuerung/resources/action_entry.php');
$begin='        // IAH_OWN_AUDIO_V1_BEGIN';$end='        // IAH_OWN_AUDIO_V1_END';
$generated=substr($template,strpos($template,$begin),strpos($template,$end)+strlen($end)-strpos($template,$begin));
check(str_contains($generated,'IAH_VIDEO_RESPONSE_V42')&&str_contains($generated,'class IAHHausmusikVideoResponse'),'video response included in installed Action migration block');
check(str_contains(file_get_contents(__DIR__.'/../IPSAlexaHaussteuerung/module.php'),'919504865f033588560d105f18413fd188ddb4e0f1d7d459cfa51d25d11b0820'),'known previous generated block permitted for update');
echo "OK: $count OwnAudio checks\n";
