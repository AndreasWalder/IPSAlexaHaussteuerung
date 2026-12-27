<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/MusicTrait.php';
$count=0;
function ck(bool $b,string $label):void{global $count;if(!$b)throw new RuntimeException($label);++$count;}
function IPS_SemaphoreEnter(string $s,int $t):bool{return true;}
function IPS_SemaphoreLeave(string $s):bool{return true;}
function IPS_InstanceExists(int $i):bool{return in_array($i,[11,12,13,22],true);}
function IPS_GetInstance(int $i):array{return ['ModuleInfo'=>['ModuleID'=>$i===22?'parent':'{496AB8B5-396A-40E4-AF41-32F4C48AC90D}'],'ConnectionID'=>22,'InstanceStatus'=>102];}
function IPS_GetInstanceListByModuleID(string $id):array{return [11,12];}
function IPS_GetName(int $id):string{return "Echo $id";}
function IPS_GetObjectIDByIdent(string $ident,int $id):false{return false;}
function ECHOREMOTE_TextCommand(int $id,string $cmd):bool{$GLOBALS['sent'][]=[$id,$cmd];return true;}
function ECHOREMOTE_SetVolume(int $id,int $v):bool{$GLOBALS['volume']=[$id,$v];return true;}
class FakeMusic {
    use IAHMusicTrait;
    const ECHO_REMOTE_DEVICE_MODULE='{496AB8B5-396A-40E4-AF41-32F4C48AC90D}';
    public int $InstanceID=1;
    public array $attrs=['HausmusikState'=>'{}','HausmusikDiagnosticLog'=>'[]','HausmusikHealth'=>'{}'];
    public array $launch=[IAHMusicApl::TILE]; public ?array $draft=null;
    public function ReadPropertyBoolean(string $n):bool{return true;}
    public function ReadPropertyString(string $n):string{return ['BaseUrl'=>'https://icons.example.org','LaunchCatalog'=>json_encode($this->launch),'OwnAudioAllowedHost'=>'audio.example.org','OwnAudioNavSigningKey'=>str_repeat('a',64),'OwnAudioTestInvocation'=>'haussteuerung','OwnAudioStreams'=>'[]'][$n]??'dummy';}
    public function ReadPropertyInteger(string $n):int{return 11;}
    public function ReadAttributeString(string $n):string{return $this->attrs[$n];}
    public function WriteAttributeString(string $n,string $v):void{$this->attrs[$n]=$v;}
    private function visualNavigationReadProperty(string $n):string {return json_encode($this->draft??$this->launch);}
    private function visualNavigationStageProperties(array $p):void {$this->draft=json_decode($p['LaunchCatalog'],true);}
    private function readLaunchCatalogProperty():array {return ['tiles'=>[['id'=>'licht','title'=>'Licht']]];}
    private function musicCall(array $p):callable {return static fn($m,$a)=>match($m){
        'getArtists'=>['artists'=>['index'=>[['artist'=>[['id'=>'bon','name'=>'Bon Jovi']]]]]],
        'getArtist'=>['artist'=>['id'=>'bon','name'=>'Bon Jovi','album'=>[['id'=>'alb','title'=>'Album']]]],
        'getAlbum'=>['album'=>['song'=>[['id'=>'a','title'=>'A'],['id'=>'b','title'=>'B']]]],
        'getSong'=>['song'=>['id'=>$a['id'],'title'=>strtoupper($a['id'])]],
        'getPlaylists'=>['playlists'=>['playlist'=>[['id'=>'pls','name'=>'Party']]]],
        'getPlaylist'=>['playlist'=>['entry'=>[['id'=>'c','title'=>'C'],['id'=>'b','title'=>'B']]]],
        'search3'=>['searchResult3'=>['song'=>[['id'=>'a','title'=>'A']]]],
        default=>throw new RuntimeException('unsupported')
    };}
}
$m=new FakeMusic();$key=hash('sha256','device1');$other=hash('sha256','device2');
$ui=fn($id,$cmd,$kind='',$ref='')=>json_decode($m->HausmusikUiCommand($id,$cmd,$kind,$ref),true);
$dispatch=fn($k,$type,$intent,$token='',$offset=0)=>json_decode($m->HausmusikDispatch($k,$type,$intent,'',$token,$offset),true);
ck($ui(11,'play','album','alb')['ok'],'explicit UI start');
ck($sent===[[11,'sage haussteuerung befehl musikstart']],'single fixed targeted request');
ck(!$ui(12,'play','album','alb')['ok'],'overlapping request blocked');
$r=$dispatch($key,'IntentRequest','HausmusikUiIntent');$token=$r['directive']['audioItem']['stream']['token'];
ck($r['code']==='nav_play_sent','UI action consumes queue');
ck($dispatch($key,'IntentRequest','HausmusikUiIntent')['code']==='queue_no_pending','no replay');
ck($dispatch($other,'AudioPlayer.PlaybackStarted','',$token)['code']==='queue_event_unmatched','other device rejected');
ck($dispatch($key,'AudioPlayer.PlaybackStarted','',$token)['code']==='queue_playing','correct device callback');
$shot=json_decode($m->HausmusikSnapshot(11),true);
ck($shot['state']['status']==='playing'&&$shot['state']['total']===2,'UI sees confirmed queue');
ck($shot['state']['displayStatus']==='playing'&&$shot['state']['lastEventAt']>0,'fresh playback event visible');
ck($shot['preferredEcho']===11&&$shot['deviceStatus'][0]['title']==='A'&&$shot['deviceStatus'][1]['status']==='unmapped','all configured Echo status without guessed mapping');
$r=$dispatch($key,'AudioPlayer.PlaybackNearlyFinished','',$token);
$autoToken=$r['directive']['audioItem']['stream']['token'];
ck($r['code']==='queue_enqueued','automatic next enqueued');
ck($dispatch($key,'AudioPlayer.PlaybackFailed','',$autoToken)['code']==='queue_next_failed','automatic failure recorded');
$events=json_decode($m->attrs['HausmusikState'],true)['transitions'];
ck(end($events)['result']==='queue_next_failed'&&!str_contains(json_encode($events),$autoToken),'transition failure has no token');
ck(!$ui(12,'next')['ok'],'no control on unmapped device');
ck($ui(11,'next')['ok'],'next request accepted');
ck($dispatch($other,'IntentRequest','HausmusikUiIntent')['code']==='queue_wrong_echo','mapped request rejects wrong echo');
$r=$dispatch($key,'IntentRequest','HausmusikUiIntent');ck($r['directive']['audioItem']['metadata']['title']==='B','correct Echo next');
$t2=$r['directive']['audioItem']['stream']['token'];
ck($dispatch($key,'IntentRequest','AMAZON.StopIntent','other-token')['handled']===false,'non-owned house stop remains routed');
ck($dispatch($key,'IntentRequest','AMAZON.PauseIntent',$t2)['directive']['type']==='AudioPlayer.Stop','standard pause');
ck($dispatch($key,'AudioPlayer.PlaybackStopped','',$t2,987)['code']==='queue_stopped','paused event');
ck($dispatch($key,'IntentRequest','AMAZON.ResumeIntent')['directive']['audioItem']['stream']['offsetInMilliseconds']===987,'resume without context token');
ck(json_decode($m->HausmusikSetVolume(11,35),true)['ok']&&$volume===[11,35],'direct selected volume');
ck(!json_decode($m->HausmusikSetVolume(11,101),true)['ok'],'volume bounds');
ck(!str_contains($m->attrs['HausmusikState'],'https://')&&!str_contains($m->attrs['HausmusikState'],'device1'),'no URL or raw device ID stored');
$apl=fn($k,$args,$t=IAHMusicApl::TOKEN)=>json_decode($m->HausmusikAplEvent($k,json_encode($args),$t),true);
$r=$apl($key,['GetHaus','hausmusik'],'home-token');
ck($r['code']==='apl_browse'&&$r['apl']['ds']['music']['rows'][0]['title']==='Bon Jovi','APL initial artist list');
ck($r['apl']['doc']['type']==='APL'&&!str_contains(json_encode($r),'audio.example.org'),'native APL without stream URL');
$r=$apl($key,['iahHausmusik','browse','artistAlbums','bon',0]);
ck($r['apl']['ds']['music']['rows'][0]['id']==='alb','artist drilldown');
$r=$apl($key,['iahHausmusik','browse','albumSongs','alb',0]);
ck(count($r['apl']['ds']['music']['rows'])===2,'album track list');
$r=$apl($other,['iahHausmusik','play','album','alb']);
ck($r['directive']['type']==='AudioPlayer.Play'&&$r['code']==='nav_play_sent','native APL plays selected album on current echo');
ck(count($sent)===2,'native APL does not send Echo Remote command');
$aplToken=$r['directive']['audioItem']['stream']['token'];
ck($dispatch($key,'AudioPlayer.PlaybackStarted','',$aplToken)['code']==='queue_stale','APL callback cannot alter another device');
ck($dispatch($other,'AudioPlayer.PlaybackStarted','',$aplToken)['code']==='queue_playing','APL callback binds current device');
$reopen=$apl($other,['GetHaus','hausmusik'],'home-token');
ck($reopen['apl']['ds']['music']['track']==='A'&&str_contains($reopen['apl']['ds']['music']['status'],'Spielt jetzt'),'reopened APL sees exact current device');
$otherShot=json_decode($m->HausmusikSnapshot(11),true);
$unmapped=array_values(array_filter($otherShot['deviceStatus'],static fn($x)=>$x['id']===0));
ck(count($unmapped)===1&&$unmapped[0]['title']==='A'&&!$unmapped[0]['mapped'],'unmapped sessions visible but not guessed');
ck($apl($other,['iahHausmusik','play','album','alb'],'other-token')['code']==='apl_invalid','wrong APL token rejected');
ck($apl($other,['iahHausmusik','play','album','https://bad.example/x'])['code']==='apl_invalid','no injected URL');
ck($apl($other,['iahHausmusik','control','next'])['directive']['audioItem']['metadata']['title']==='B','current echo controls own queue');
ck(!$apl($other,['GetHaus','home'])['handled'],'home remains existing route');
$apl($key,['iahHausmusik','browse','video','',40,'Urlaub']);
$restored=$apl($key,['GetHaus','hausmusik'],'home-token');
$views=json_decode($m->attrs['HausmusikState'],true)['views'];
ck($restored['code']==='apl_browse'&&$views[$key]['kind']==='video'&&$views[$key]['offset']===40&&$views[$key]['query']==='Urlaub','native return via house tile preserves selection');
$apl($other,['GetHaus','hausmusik'],'home-token');
$views=json_decode($m->attrs['HausmusikState'],true)['views'];
ck($views[$other]['kind']==='artist','other Echo never inherits video view');
$back=$apl($key,['iahHausmusik','videoBack'],IAHMusicApl::VIDEO_TOKEN);
ck($back['code']==='apl_browse'&&json_decode($m->attrs['HausmusikState'],true)['views'][$key]['offset']===40,'explicit player back restores saved page');
ck(IAHMusicApl::tileStatus([IAHMusicApl::TILE,IAHMusicApl::TILE])==='conflict','duplicate tile detected');
// A song in an album must select the correct position, not create a one-track queue.
$r=$apl($other,['iahHausmusik','browse','albumSongs','alb',0]);
ck(str_contains(json_encode($r['apl']['doc']),'playFrom'),'song tap sends album context');
ck($r['apl']['ds']['music']['rows'][1]['index']===1,'absolute song index in APL data');
$r=$apl($other,['iahHausmusik','playFrom','album','alb','a',0]);
$fromToken=$r['directive']['audioItem']['stream']['token'];
ck($r['directive']['audioItem']['metadata']['title']==='A','start first selected song');
ck(count(json_decode($m->attrs['HausmusikState'],true)['sessions'][$other]['tracks'])===2,'selected song preserves album');
$r=$dispatch($other,'PlaybackController.NextCommandIssued','');
ck($r['directive']['audioItem']['metadata']['title']==='B','tokenless tap next on known requesting device');
ck($dispatch(hash('sha256','unknown'),'PlaybackController.NextCommandIssued','')['code']==='queue_event_unmatched','tokenless tap cannot guess another device');
ck($dispatch($other,'PlaybackController.PreviousCommandIssued','','foreign-token')['code']==='queue_stale','foreign token rejected');
$r=$apl($other,['iahHausmusik','playFrom','album','alb','b',1]);
ck($r['directive']['audioItem']['metadata']['title']==='B','play from later album track');
ck($apl($other,['iahHausmusik','control','previous'])['directive']['audioItem']['metadata']['title']==='A','previous remains in album');
ck($apl($other,['iahHausmusik','playFrom','album','alb','unknown',1])['code']==='apl_no_tracks','missing song not silently substituted');
// New UI controls preserve current device, queue and the existing house navigation.
$recent=json_decode($m->HausmusikBrowse('recent','','',0),true);
ck($recent['ok']&&count($recent['rows'])>0,'only confirmed playback creates history');
$r=$apl($other,['iahHausmusik','browse','playlist','',0]);
ck($r['apl']['ds']['music']['rows'][0]['title']==='Party','playlist tab');
$r=$apl($other,['iahHausmusik','browse','song','',0,'A']);
ck($r['apl']['ds']['music']['rows'][0]['id']==='a','scoped APL search');
ck($apl($other,['iahHausmusik','browse','song','',0,str_repeat('x',601)])['code']==='apl_invalid','bounded APL search');
$r=$apl($other,['iahHausmusik','favorite','a',1]);
ck(isset($r['apl'])&&!isset($r['directive'])&&$r['code']==='favorite_saved','favorite stays in APL');
$f=json_decode($m->HausmusikBrowse('favorites','','',0),true);
ck($f['rows'][0]['id']==='a','local favorite shown in both visualizations');
$r=$apl($other,['iahHausmusik','control','loop_on']);
ck(isset($r['apl'])&&!isset($r['directive']),'repeat toggle stays in APL');
$r=$apl($other,['iahHausmusik','append','song','c']);
ck($r['code']==='queue_appended'&&isset($r['apl'])&&!isset($r['directive']),'append has no playback directive');
$r=$apl($other,['iahHausmusik','browse','queue','',0]);
ck(count($r['apl']['ds']['music']['rows'])===3&&$r['apl']['ds']['music']['rows'][2]['id']==='c','queue visible and appended');
ck($apl($other,['iahHausmusik','jump',2,'a'])['code']==='queue_changed','stale queue selection rejected');
$r=$apl($other,['iahHausmusik','jump',2,'c']);
ck($r['directive']['audioItem']['metadata']['title']==='C','jump exact queue selection');
ck($ui(11,'favorite_off','song','a')['ok'],'remove local favorite through Symcon');
ck(json_decode($m->HausmusikBrowse('favorites','','',0),true)['rows']===[],'favorite removed');
ck($ui(11,'append','song','c')['ok'],'append on explicitly mapped UI device');
ck(!$ui(12,'append','song','c')['ok'],'unknown Echo mapping not guessed');
ck($ui(11,'playFrom','playlist:pls:1','b')['ok'],'tile starts playlist at selected index');
$r=$dispatch($key,'IntentRequest','HausmusikUiIntent');
ck($r['directive']['audioItem']['metadata']['title']==='B','tile playlist position preserved');
$shot=json_decode($m->HausmusikSnapshot(11),true);
ck($shot['state']['total']===2&&$shot['state']['position']===1,'tile queue intact');
ck($ui(11,'jump','0','c')['ok'],'targeted tile queue jump');
$r=$dispatch($key,'IntentRequest','HausmusikUiIntent');
ck($r['directive']['audioItem']['metadata']['title']==='C','tile queue jump exact');
ck($ui(11,'home')['ok']&&end($sent)===[11,'starte haussteuerung'],'explicit Echo home command');
ck($dispatch($key,'IntentRequest','HausmusikResumeIntent')['directive']['type']==='AudioPlayer.Play','explicit resume works on same echo');
ck($dispatch(hash('sha256','unknown'),'IntentRequest','HausmusikResumeIntent')['code']==='queue_empty','resume never guesses target');
// Mapping does not start music, and retains the already known queue of that device.
$prior=json_decode($m->attrs['HausmusikState'],true)['sessions'][$other];
ck($ui(12,'map')['ok'],'explicit map request for second Echo');
ck(!$ui(11,'map')['ok'],'one pending map at a time');
ck($dispatch($key,'IntentRequest','HausmusikUiIntent')['code']==='queue_wrong_echo','already mapped other device rejected');
$r=$dispatch($other,'IntentRequest','HausmusikUiIntent');
ck($r['code']==='echo_mapped'&&!isset($r['directive']),'map callback has no playback directive');
$after=json_decode($m->attrs['HausmusikState'],true);
ck($after['mapping']['12']===$other&&$after['sessions'][$other]===array_replace($prior,['echo'=>12]),'mapping preserves queue and assigns Echo');
ck($dispatch($other,'IntentRequest','HausmusikUiIntent')['code']==='queue_no_pending','mapping callback replay rejected');
ck(!$ui(12,'map')['ok'],'no silent remapping');
$shot=json_decode($m->HausmusikSnapshot(12),true);
ck($shot['state']['provider']==='navidrome'&&$shot['deviceStatus'][1]['mapped']&&$shot['deviceStatus'][1]['provider']==='navidrome','mapped status identifies actual provider');
$m->launch=[['id'=>'licht','title'=>'Licht','custom'=>'original']];$m->draft=null;
ck(str_contains($m->HausmusikStageAplTile(),'in EDIT angelegt'),'stage APL tile');
ck(count($m->launch)===1&&count($m->draft)===2&&$m->draft[0]===$m->launch[0],'preserve PROD and existing tile data');
ck(str_contains($m->HausmusikStageAplTile(),'bereits in EDIT')&&count($m->draft)===2,'stage idempotent');
$m->launch=[['id'=>'hausmusik','title'=>'Andere Aktion','actionType'=>'ai_query','target'=>'Test']];$m->draft=null;
ck(str_contains($m->HausmusikStageAplTile(),'anders belegt')&&$m->draft===null,'tile conflict fail closed');
echo "OK: $count integration checks\n";
