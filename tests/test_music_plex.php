<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/MusicTrait.php';
function ck(bool $b,string $label):void {if(!$b)throw new RuntimeException($label);}
$p=array_replace(IAHMusicSettings::DEFAULTS,['OwnAudioEnabled'=>true,'OwnAudioSource'=>'plex','OwnAudioPlexEnabled'=>true,'OwnAudioPlexMusicSection'=>5,
    'OwnAudioPlexVideoEnabled'=>true,'OwnAudioPlexVideoSection'=>6,'OwnAudioPlexServer'=>'http://10.255.255.254:32400',
    'OwnAudioPlexToken'=>'fixture-secret','OwnAudioPlexSigningKey'=>str_repeat('a',64),'OwnAudioAllowedHost'=>'audio.example.org']);
ck(IAHMusicPlex::enabled($p)&&IAHMusicPlex::videoEnabled($p)&&IAHMusicPlex::config($p),'opt in');
ck(!IAHMusicPlex::selected(IAHMusicSettings::DEFAULTS),'default navidrome');
ck(!IAHMusicPlex::config(array_replace($p,['OwnAudioPlexServer'=>'https://8.8.8.8:32400'])),'no public upstream');
ck(!IAHMusicPlex::config(array_replace($p,['OwnAudioPlexToken'=>"x\r\nX-Test: value"])),'reject header injection');
$mp3=['container'=>'mp3','audioCodec'=>'mp3','Part'=>[['key'=>'/library/parts/4/5/file.mp3','file'=>'PRIVATE_PATH']]];
$aac=['container'=>'m4a','audioCodec'=>'aac','Part'=>[['key'=>'/library/parts/4/5/file.m4a']]];
$flac=['container'=>'flac','audioCodec'=>'flac','Part'=>[['key'=>'/library/parts/4/5/file.flac']]];
$meta=static fn($id,$title,$media,$section=5)=>['ratingKey'=>$id,'title'=>$title,'type'=>'track','librarySectionID'=>$section,'grandparentTitle'=>'Fixture Artist','parentTitle'=>'Fixture Album','grandparentRatingKey'=>'7','duration'=>123000,'Media'=>[$media]];
$rows=IAHMusicPlex::convert(['Metadata'=>[$meta('8','First',$mp3),$meta('9','Second',$flac),$meta('10','Third',$aac),$meta('11','Foreign',$mp3,6)]],'song',5);
ck(count($rows)===3&&$rows[0]['id']==='px-8'&&$rows[0]['plexFormat']==='mp3'&&$rows[1]['plexFormat']===''&&$rows[2]['plexFormat']==='m4a','format, section and namespace');
ck(!str_contains(json_encode($rows),'PRIVATE_PATH')&&!str_contains(json_encode($rows),'library/parts'),'only normalized metadata');
$call=static function($method,$args)use($rows){return match($method){
 'getAlbum'=>['album'=>['song'=>$rows]],'getArtist'=>['artist'=>['id'=>'px-7','name'=>'Fixture Artist','provider'=>'plex']],
 'getArtistTracks'=>['song'=>$rows],'search3'=>['searchResult3'=>['artist'=>[['id'=>'px-7','name'=>'Fixture Artist','provider'=>'plex']]]],
 default=>[]};};
$queue=IAHMusicCatalogue::byVoice($call,'musik von Fixture Artist');
ck(count($queue)===2&&$queue[1]['id']==='px-10','artist voice, incompatible song skipped');
$selected=IAHMusicCatalogue::fromList($call,'album','px-12','px-10',2);
ck($selected['position']===1&&count($selected['tracks'])===2,'list position kept after unsupported track removed');
ck(IAHMusicCatalogue::fromList($call,'album','px-12','px-9',1)===[],'unsupported selected track not replaced');
$q=IAHMusicQueue::start($queue);
$r=IAHMusicQueue::play($q,$p,0);$url=$r['directive']['audioItem']['stream']['url'];
ck(str_contains($url,'/hausmusik/v2/plex/audio/8/')&&str_ends_with($url,'.mp3')&&!str_contains($url,'fixture-secret'),'Plex URL only signed capability');
$token=$r['directive']['audioItem']['stream']['token'];
IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackStarted',$token,0);
$r=IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackNearlyFinished',$token,0);
ck(str_ends_with($r['directive']['audioItem']['stream']['url'],'.m4a')&&$r['directive']['playBehavior']==='ENQUEUE','same queue and automatic next');
ck(IAHMusicPlex::streamUrl($p,'px-0','mp3')===null&&IAHMusicPlex::streamUrl($p,'px-8','mp4')===null,'bad ID and media kind rejected');
ck(IAHMusicPlex::streamUrl($p,'px-8','mp3','audio',1000)==='https://audio.example.org/hausmusik/v2/plex/audio/8/2800/'.hash_hmac('sha256',"v2\naudio\n8\nmp3\n2800",str_repeat('a',64)).'.mp3','signature exact');
$video=['container'=>'mp4','audioCodec'=>'aac','videoCodec'=>'h264','width'=>1280,'height'=>720,'Part'=>[['key'=>'/library/parts/4/5/video.mp4']]];
ck(IAHMusicPlex::format(['Media'=>[$video]],true)==='mp4','video compatible');
ck(IAHMusicPlex::format(['Media'=>[array_replace($video,['height'=>1080])]],true)==='','video too large');
ck(IAHMusicApl::event(['iahHausmusik','videoPlay','px-8'],IAHMusicApl::TOKEN)['command']==='videoPlay','valid APL video event');
ck(IAHMusicApl::event(['iahHausmusik','videoPlay','px-8'],'other')['command']==='invalid','wrong document token');
ck(IAHMusicPlex::video(array_replace($p,['OwnAudioPlexVideoEnabled'=>false]),'px-8')['code']==='video_disabled','default deny video launch');
$page=IAHMusicApl::page(['kind'=>'video','id'=>'','offset'=>0],['rows'=>[['id'=>'px-20','kind'=>'video','title'=>'Fixture video']]],['videoEnabled'=>true]);
ck($page['ds']['music']['rows'][0]['title']==='Fixture video'&&str_contains(json_encode($page),'videoPlay'),'native video selection');
// APL player is opt-in; its back-stack list and explicit fallback are independently tested.
ck(IAHMusicPlex::DEFAULTS['OwnAudioPlexVideoAplEnabled']===false,'native remains default');
$pilotPage=IAHMusicApl::page(['kind'=>'video','id'=>'','offset'=>20,'query'=>'Urlaub'],['rows'=>[['id'=>'px-20','kind'=>'video','title'=>'Fixture','plexFormat'=>'mp4']]],['videoEnabled'=>true,'videoAplEnabled'=>true]);
ck($pilotPage['doc']['settings']['Back']['backstackId']==='iah-plex-videos'&&$pilotPage['doc']['extensions'][0]['uri']==='aplext:backstack:10','video selection joins APL backstack');
ck(!isset($page['doc']['extensions'])&&str_contains(json_encode($pilotPage),'videoNative'),'native default unaffected and explicit fallback event');
$vp=IAHMusicApl::videoPage(['type'=>'VideoApp.Launch','videoItem'=>['source'=>'https://example.org/signed/index.m3u8','metadata'=>['title'=>'Fixture']]]);
ck($vp['token']===IAHMusicApl::VIDEO_TOKEN&&$vp['ds']['video']['url']==='https://example.org/signed/index.m3u8','APL player uses only authorized signed stream');
$encoded=json_encode($vp['doc']);
ck(str_contains($encoded,'videoBack')&&str_contains($encoded,'videoEnded')&&str_contains($encoded,'videoError')&&str_contains($encoded,'ControlMedia'),'return, finish, failure and local controls');
ck(!str_contains($encoded,'example.org'),'signed URL only in video datasource');
ck(IAHMusicApl::event(['iahHausmusik','videoBack'],IAHMusicApl::VIDEO_TOKEN)['command']==='videoBack','scoped player return');
ck(IAHMusicApl::event(['iahHausmusik','videoBack'],IAHMusicApl::TOKEN)['command']==='invalid','wrong player token rejected');
ck(IAHMusicApl::event(['iahHausmusik','videoNative','px-8'],IAHMusicApl::TOKEN)['command']==='videoNative','explicit VideoApp remains available');
ck(IAHMusicApl::videoView(['kind'=>'video','offset'=>40,'query'=>'Urlaub'])===['command'=>'browse','kind'=>'video','id'=>'','offset'=>40,'query'=>'Urlaub'],'remember exact page and search');
ck(IAHMusicApl::videoView(['kind'=>'artist','offset'=>40])['offset']===0,'no music selection reused as video');
$both=array_replace($p,['OwnAudioNavEnabled'=>true]);
ck(IAHMusicPlex::sources($both)===['navidrome','plex'],'both sources active despite old selector');
ck(IAHMusicPlex::sources(array_replace($both,['OwnAudioPlexEnabled'=>false]))===['navidrome'],'Plex switch independent');
ck(IAHMusicPlex::sources(array_replace($both,['OwnAudioNavEnabled'=>false]))===['plex'],'Navidrome switch independent');
ck(!IAHMusicPlex::enabled(array_replace($both,['OwnAudioEnabled'=>false])),'master switch');
ck(IAHMusicPlex::sourceFor($both,'navidrome_artist','px-8')==='navidrome','explicit source beats legacy ID guessing');
ck(IAHMusicPlex::sourceFor($both,'plex_artist','')==='plex','Plex browsing');
ck(IAHMusicPlex::sourceFor($both,'song','px-8')==='plex','legacy Plex ID routing');
$called=[];
$search=static function($scoped,$phrase)use(&$called,$rows) {
    $called[]=[$scoped['musicProvider'],$phrase];
    return $scoped['musicProvider']==='plex'?IAHMusicCatalogue::playable(IAHMusicCatalogue::rows($rows,'song')):[];
};
ck(count(IAHMusicPlex::voice($both,'Fixture Artist',$search))===2&&$called===[['navidrome','Fixture Artist'],['plex','Fixture Artist']],'voice fallback in order');
$called=[];
ck(count(IAHMusicPlex::voice($both,'Fixture Artist auf Plex',$search))===2&&$called===[['plex','Fixture Artist']],'explicit voice provider');
$called=[];
ck(IAHMusicPlex::voice(array_replace($both,['OwnAudioPlexEnabled'=>false]),'Fixture Artist auf Plex',$search)===[]&&$called===[],'disabled explicit provider fails closed');
ck(IAHMusicPlex::trackUrl(array_replace($both,['OwnAudioPlexEnabled'=>false]),$queue[0])===null,'disabled Plex cannot issue new stream');
ck(IAHMusicPlex::trackUrl(array_replace($both,['OwnAudioNavEnabled'=>false]),['id'=>'abc'])===null,'disabled Navidrome cannot issue new stream');
ck(str_starts_with(IAHMusicPlex::streamUrl(array_replace($both,['OwnAudioPlexAllowedHost'=>'plex.example.org']),'px-8','mp3'),'https://plex.example.org/'),'separate Plex host');
ck(IAHMusicApl::event(['iahHausmusik','browse','plex_artist','',0],IAHMusicApl::TOKEN)['kind']==='plex_artist','APL source browsing');
ck(IAHMusicApl::event(['iahHausmusik','playFrom','plex_album','px-12','px-8',0],IAHMusicApl::TOKEN)['kind']==='plex_album','APL source playFrom');
$page=IAHMusicApl::page(['kind'=>'plex_artist','id'=>'','offset'=>0],['rows'=>[['id'=>'px-8','kind'=>'artist','title'=>'Fixture Artist','provider'=>'plex']]],['sources'=>['navidrome','plex'],'source'=>'plex']);
ck($page['ds']['music']['rows'][0]['nested']==='plex_artistAlbums'&&str_contains(json_encode($page),'navidrome_artist'),'both APL buttons and scoped drilldown');
ck(IAHMusicQueue::publicState($q)['provider']==='plex','actual queue provider');
$mixed=IAHMusicQueue::start([$rows[0],['id'=>'nav-song','title'=>'Navidrome test']]);
$both=array_replace($both,['OwnAudioNavSigningKey'=>str_repeat('b',64)]);
$playing=IAHMusicQueue::play($mixed,$both,0);
ck($playing['provider']==='plex','issued Plex directive source');
ck(IAHMusicQueue::provider(IAHMusicQueue::track($mixed,1))==='navidrome','mixed queue next source derived from track');
$page=IAHMusicApl::page(['kind'=>'video','id'=>'','offset'=>0],['rows'=>[['id'=>'px-20','kind'=>'video','title'=>'Supported','plexFormat'=>'mp4'],['id'=>'px-21','kind'=>'video','title'=>'Unsupported','plexFormat'=>'']]],['videoEnabled'=>true]);
ck($page['ds']['music']['rows'][0]['playable']&&!$page['ds']['music']['rows'][1]['playable'],'video launch limited to compatible rows');
$large=array_replace($video,['width'=>1440,'height'=>1440,'bitrate'=>17249]);
$details=IAHMusicPlex::videoDetails(['Media'=>[$large]]);
$big=['id'=>'px-18','plexFormat'=>'']+$details;
ck($details['videoWidth']===1440&&$details['videoCandidate'],'source metadata');
ck(IAHMusicPlex::videoPlan($p,$big)['videoMode']==='unsupported','transcode opt-in');
$hls=array_replace($p,['OwnAudioPlexVideoTranscodeEnabled'=>true]);
foreach ([480,720,1080] as $quality) {
    $qcfg=array_replace($hls,['OwnAudioPlexVideoQuality'=>$quality]);
    ck(IAHMusicPlex::videoPlan($qcfg,$big)===['videoMode'=>'hls','videoQuality'=>$quality],'quality selection');
}
ck(IAHMusicPlex::videoPlan($hls,['plexFormat'=>'mp4','videoWidth'=>1280,'videoHeight'=>720])['videoMode']==='direct','direct playback preserved');
ck(IAHMusicPlex::hlsUrl($p,'px-18',1000,str_repeat('b',32))===null,'no opt-in no HLS signature');
ck(IAHMusicPlex::hlsUrl($hls,'px-18',1000,str_repeat('b',32))==='https://audio.example.org/hausmusik/v2/plex/hls/18/720/11800/'.str_repeat('b',32).'/99600b642f833faefabb7b48e45dda1c791a4738195276321a4782327dd15531/index.m3u8','shared HLS signature');
echo "Plex adapter, direct format, dual sources, queue, APL, signing tests passed\n";
