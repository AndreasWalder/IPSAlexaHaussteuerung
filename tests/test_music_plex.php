<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/MusicTrait.php';
function ck(bool $b,string $label):void {if(!$b)throw new RuntimeException($label);}
$p=array_replace(IAHMusicSettings::DEFAULTS,['OwnAudioEnabled'=>true,'OwnAudioSource'=>'plex','OwnAudioPlexMusicSection'=>5,
    'OwnAudioPlexVideoEnabled'=>true,'OwnAudioPlexVideoSection'=>6,'OwnAudioPlexServer'=>'http://192.168.1.10:32400',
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
echo "Plex adapter, direct format, queue, APL, signing tests passed\n";
