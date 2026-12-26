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
    'OwnAudioAllowedHost'=>$host, 'OwnAudioStreams'=>json_encode([$row])];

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
class TellResponse
{
    public array $directives = [];
    public function __construct(public string $speech) {}
    public static function CreatePlainText(string $speech): self {return new self($speech);}
    public function AddDirective(array $directive): void
    {
        if (!empty($GLOBALS['rejectDirective'])) throw new RuntimeException('simulated SDK rejection');
        $this->directives[] = $directive;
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

echo "OK: $count OwnAudio checks\n";
