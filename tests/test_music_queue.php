<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/OwnAudio.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/MusicQueue.php';
$count=0;
function ck(bool $b,string $label): void {global $count;if(!$b)throw new RuntimeException($label);++$count;}
$p=['OwnAudioAllowedHost'=>'audio.example.org','OwnAudioNavSigningKey'=>str_repeat('a',64),'musicArtworkBase'=>'https://icons.example.org','musicArtworkSource'=>42];
$songs=[['id'=>'a','title'=>'Eins','artist'=>'Artist','artistId'=>'art','album'=>'Album','duration'=>240],
        ['id'=>'b','title'=>'Zwei','artist'=>'Artist','artistId'=>'art','duration'=>200],
        ['id'=>'c','title'=>'Drei','artist'=>'Artist','artistId'=>'art']];
$api=static function(string $m,array $args) use ($songs):array {return match($m){
 'getArtists'=>['artists'=>['index'=>[['name'=>'A','artist'=>[['id'=>'art','name'=>'Artist']]]]]],
 'getArtist'=>['artist'=>['id'=>'art','name'=>'Artist','album'=>[['id'=>'alb','name'=>'Album']]]],
 'getAlbum'=>['album'=>['song'=>$songs]], 'getSong'=>['song'=>$songs[0]],
 'getAlbumList2'=>['albumList2'=>['album'=>[['id'=>'alb','name'=>'Album']]]],
 'getPlaylists'=>['playlists'=>['playlist'=>[['id'=>'pls','name'=>'Party']]]],
 'getPlaylist'=>['playlist'=>['entry'=>[$songs[1],$songs[0]]]],
 'getRandomSongs'=>['randomSongs'=>['song'=>$songs]],
 'search3'=>['searchResult3'=>['song'=>$songs,'artist'=>[['id'=>'art','name'=>'Artist']],'album'=>[['id'=>'alb','name'=>'Album']]]],
 default=>throw new RuntimeException('Unexpected method'),
};};
ck(IAHMusicCatalogue::browse($api,'artist')['rows'][0]['title']==='Artist','artist list');
ck(IAHMusicCatalogue::browse($api,'artistAlbums','','art')['rows'][0]['id']==='alb','artist albums');
ck(count(IAHMusicCatalogue::browse($api,'albumSongs','','alb')['rows'])===3,'album titles');
ck(count(IAHMusicCatalogue::browse($api,'playlistSongs','','pls')['rows'])===2,'playlist titles');
ck(IAHMusicCatalogue::browse($api,'playlist','missing')['rows']===[],'playlist query');
ck(IAHMusicCatalogue::browse($api,'song','Eins')['rows'][0]['id']==='a','search');
ck(IAHMusicCatalogue::byId($api,'song','a')[0]['id']==='a','select ID');
ck(IAHMusicCatalogue::byId($api,'song','b')===[],'no mismatching Song ID');
ck(count(IAHMusicCatalogue::byId($api,'album','alb'))===3,'all album tracks');
ck(count(IAHMusicCatalogue::byId($api,'artist','art'))===3,'all matched artist');
ck(IAHMusicCatalogue::byVoice($api,'Playlist Party')[0]['id']==='b','playlist order');
ck(count(IAHMusicCatalogue::byVoice($api,'Album Album'))===3,'voice album queue');
ck(count(IAHMusicCatalogue::byVoice($api,'von Artist'))===3,'voice artist queue');
ck(count(IAHMusicCatalogue::byVoice($api,'zufällige musik'))===3,'random queue');
ck(IAHMusicCatalogue::byVoice($api,'Eins')[0]['id']==='a','exact song');
ck(IAHMusicCatalogue::byVoice($api,'https://evil.example.org')===[],'reject URL');
ck(IAHMusicCatalogue::byId($api,'album','../x')===[],'reject ID');
$q=IAHMusicQueue::start($songs,123);
$r=IAHMusicQueue::play($q,$p,0);$t=$r['directive']['audioItem']['stream']['token'];
ck($r['directive']['playBehavior']==='REPLACE_ALL'&&$q['status']==='sent','start');
ck(IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackStarted',$t,0)['code']==='queue_playing','confirmed');
$r=IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackNearlyFinished',$t,200000);$next=$r['directive']['audioItem']['stream']['token'];
ck($r['directive']['playBehavior']==='ENQUEUE'&&$r['directive']['audioItem']['stream']['expectedPreviousToken']===$t,'safe enqueue');
ck($r['directive']['audioItem']['metadata']['title']==='Zwei','next title');
ck(IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackNearlyFinished',$t,0)['code']==='queue_no_enqueue','duplicate near');
ck(IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackFinished',$t,0)['code']==='queue_transition','transition not duplicate');
IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackStarted',$next,0);ck($q['pos']===1&&$q['token']===$next,'promote on actual started');
ck(IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackFinished',$t,0)['code']==='queue_stale','late old token');
ck(IAHMusicQueue::control($q,$p,'pause')['directive']['type']==='AudioPlayer.Stop','pause');
IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackStopped',$next,23456);ck($q['status']==='paused'&&$q['offset']===23456,'offset');
$r=IAHMusicQueue::control($q,$p,'resume');ck($r['directive']['audioItem']['stream']['offsetInMilliseconds']===23456,'resume position');
$t2=$r['directive']['audioItem']['stream']['token'];ck($next!==$t2,'fresh token');
ck(IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackStopped',$next,0)['code']==='queue_stale','old stop');
$r=IAHMusicQueue::control($q,$p,'next');ck($q['pos']===2&&$r['directive']['audioItem']['metadata']['title']==='Drei','manual next');
ck(IAHMusicQueue::control($q,$p,'next')['code']==='queue_end','end');
IAHMusicQueue::control($q,$p,'loop_on');IAHMusicQueue::control($q,$p,'next');ck($q['pos']===0,'loop');
IAHMusicQueue::control($q,$p,'shuffle_on');ck($q['shuffle']&&count(array_unique($q['order']))===3,'shuffle preserves tracks');
IAHMusicQueue::control($q,$p,'shuffle_off');ck(!$q['shuffle']&&$q['order']===[0,1,2],'restore order');
$t3=$q['token'];IAHMusicQueue::control($q,$p,'stop');IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackStopped',$t3,12345);ck($q['status']==='stopped'&&$q['offset']===0,'stop resets offset');
ck(IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackNearlyFinished',$t3,0)['code']==='queue_stale','stop blocks enqueue');
ck(!str_contains(json_encode($q),'https://')&&!str_contains(json_encode(IAHMusicQueue::publicState($q)),$t3),'no URL persisted, no token UI');
$initial=['interactionModel'=>['languageModel'=>['invocationName'=>'haussteuerung','intents'=>[['name'=>'GetHaus','samples'=>['alt']],['name'=>'AMAZON.StopIntent','samples'=>[]]]]]];
$spec=json_decode(file_get_contents(__DIR__.'/../docs/Hausmusik_Intents_de-DE.json'),true);
$merge=IAHMusicModel::merge(json_encode($initial),$spec);
ck($merge['model']['interactionModel']['languageModel']['intents'][0]===$initial['interactionModel']['languageModel']['intents'][0],'GetHaus preserved');
ck(!in_array('AMAZON.StopIntent',$merge['added'],true)&&in_array('HausmusikPlayIntent',$merge['added'],true),'merge absent only');
ck(IAHMusicModel::merge(json_encode($merge['model']),$spec)['added']===[],'merge idempotent');
class FakeEventResponse implements JsonSerializable {
    protected array $body;
    public function __construct(array $directive){$this->body=['response'=>['directives'=>[$directive],'outputSpeech'=>['text'=>''],'shouldEndSession'=>true,'card'=>[]],'sessionAttributes'=>[]];}
    public function jsonSerialize():mixed{return $this->body;}
}
$d=['type'=>'AudioPlayer.Stop'];$response=new FakeEventResponse($d);
ck(IAHOwnAudio::silentEventResponse($response,$d)===$response,'same SDK object returned');
ck(json_decode(json_encode($response),true)===['response'=>['directives'=>[$d]]],'audio event has no speech/session/card');
$oldModel=$initial;
$oldModel['interactionModel']['languageModel']['intents'][]=['name'=>'HausmusikPlayIntent','slots'=>[['name'=>'stream','type'=>'AMAZON.SearchQuery']],'samples'=>['spiele musik von {stream}','spiele hausmusik {stream}','mein eigener sample {stream}']];
$updated=IAHMusicModel::merge(json_encode($oldModel),$spec);
$intents=array_column($updated['model']['interactionModel']['languageModel']['intents'],null,'name');
ck(isset($intents['HausmusikArtistIntent']),'new dedicated artist intent');
ck(!in_array('spiele musik von {stream}',$intents['HausmusikPlayIntent']['samples'],true),'no duplicate previous artist carrier');
ck(in_array('spiele {stream} ab',$intents['HausmusikPlayIntent']['samples'],true)&&in_array('mein eigener sample {stream}',$intents['HausmusikPlayIntent']['samples'],true),'natural play form and custom sample preserved');
ck(IAHMusicModel::merge(json_encode($updated['model']),$spec)['updated']===[],'sample migration idempotent');
$conflictModel=$initial;$conflictModel['interactionModel']['languageModel']['intents'][0]['samples'][]='spiele {action} ab';
$conflict=IAHMusicModel::merge(json_encode($conflictModel),$spec);
ck(isset($conflict['conflicts']['spiele {stream} ab']),'duplicate carrier conflict reported, not overwritten');
$subset=json_decode(IAHMusicModel::subset(json_encode($updated['model']),$spec),true);
ck(in_array('GetHaus',array_column($subset['interactionModel']['languageModel']['intents'],'name'),true),'music-only sync keeps GetHaus reference');

// Selection keeps duplicate playlist entries distinct and supports late pages.
$catalog=[['id'=>'a','title'=>'A'],['id'=>'b','title'=>'B'],['id'=>'a','title'=>'A again']];
$selection=static fn($method,$args)=>['playlist'=>['entry'=>$catalog]];
$selected=IAHMusicCatalogue::fromList($selection,'playlist','list','a',2);
ck($selected['position']===2&&count($selected['tracks'])===3,'duplicate playlist entry exact index');
ck(IAHMusicCatalogue::fromList($selection,'playlist','list','a',1)===[],'ambiguous moved playlist entry fails');
ck(IAHMusicCatalogue::fromList($selection,'playlist','list','b',0)['position']===1,'unique moved entry recovered');
$long=[];
for($i=0;$i<350;$i++)$long[]=['id'=>'song-'.$i,'title'=>'Song '.$i];
$selected=IAHMusicCatalogue::fromList(static fn($m,$a)=>['playlist'=>['entry'=>$long]],'playlist','list','song-300',300);
ck(count($selected['tracks'])<=200&&$selected['tracks'][$selected['position']]['id']==='song-300','late selection bounded and exact');
$interrupt=IAHMusicQueue::start($catalog);
$r=IAHMusicQueue::play($interrupt,$p,0);$current=$r['directive']['audioItem']['stream']['token'];
IAHMusicQueue::event($interrupt,$p,'AudioPlayer.PlaybackStarted',$current,0);
$r=IAHMusicQueue::event($interrupt,$p,'AudioPlayer.PlaybackNearlyFinished',$current,50);
$pendingToken=$r['directive']['audioItem']['stream']['token'];
IAHMusicQueue::event($interrupt,$p,'AudioPlayer.PlaybackStopped',$current,60);
ck($interrupt['interrupted']&&$interrupt['nextToken']===$pendingToken,'voice interruption preserves already queued track');
ck(IAHMusicQueue::event($interrupt,$p,'AudioPlayer.PlaybackStarted',$current,60)['code']==='queue_playing','same token resumes after voice interaction');
IAHMusicQueue::control($interrupt,$p,'pause');
IAHMusicQueue::event($interrupt,$p,'AudioPlayer.PlaybackStopped',$current,60);
ck(IAHMusicQueue::event($interrupt,$p,'AudioPlayer.PlaybackStarted',$current,60)['code']==='queue_stale','explicit pause rejects unexpected same-token start');
$q=IAHMusicQueue::start($songs);
$r=IAHMusicQueue::play($q,$p,0);$current=$q['token'];
IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackStarted',$current,0);
IAHMusicQueue::event($q,$p,'AudioPlayer.PlaybackNearlyFinished',$current,0);$next=$q['nextToken'];
$r=IAHMusicQueue::append($q,[$songs[0]]);
ck($r['code']==='queue_appended'&&!isset($r['directive'])&&$q['nextToken']===$next&&$q['token']===$current,'append preserves native enqueued track');
ck($q['order']===[0,1,2,3],'append duplicates in order');
ck(IAHMusicQueue::jump($q,$p,3,'b')['code']==='queue_changed','stale jump rejected');
ck(IAHMusicQueue::jump($q,$p,3,'a')['directive']['audioItem']['metadata']['title']==='Eins','jump exact duplicate');
$library=[];
IAHMusicLibrary::record($library,$songs[0]);IAHMusicLibrary::record($library,$songs[1]);IAHMusicLibrary::record($library,$songs[0]);
ck(array_column(IAHMusicLibrary::list($library,'recent')['rows'],'id')===['a','b'],'recent newest unique');
ck(IAHMusicLibrary::favorite($library,$songs[0],true)&&IAHMusicLibrary::favorite($library,$songs[0],true),'idempotent favorite');
ck(IAHMusicLibrary::favoriteIds($library)===['a'],'favorite unique');
ck(IAHMusicLibrary::list($library,'favorites','no match')['rows']===[],'favorite search');
IAHMusicLibrary::favorite($library,$songs[0],false);
ck(IAHMusicLibrary::favoriteIds($library)===[],'remove favorite');
$full=IAHMusicQueue::start(array_fill(0,IAHMusicCatalogue::MAX_TRACKS,$songs[0]));
ck(IAHMusicQueue::append($full,$songs)['code']==='queue_append_empty','queue cap');
$ready=IAHMusicQueue::start([]);
IAHMusicQueue::append($ready,[$songs[0]]);
ck(!isset(IAHMusicQueue::control($ready,$p,'stop')['directive']),'ready queue never stops unrelated audio');
$r=IAHMusicQueue::play($ready,$p,0);$token=$ready['token'];
IAHMusicQueue::event($ready,$p,'AudioPlayer.PlaybackStarted',$token,0);
IAHMusicQueue::event($ready,$p,'AudioPlayer.PlaybackFinished',$token,0);
IAHMusicQueue::append($ready,[$songs[1]]);
ck($ready['status']==='ready'&&$ready['pos']===1&&$ready['token']==='','finished queue resumes from appended title');
$now=time();$watch=IAHMusicQueue::start($songs);
IAHMusicQueue::play($watch,$p,0);$watch['requestedAt']=$now-46;
ck(IAHMusicQueue::display($watch,$now)['displayStatus']==='uncertain'&&$watch['status']==='sent','missing start only display warning');
$watch['status']='playing';$watch['startedAt']=$now-10;$watch['offset']=3000;
ck(IAHMusicQueue::display($watch,$now)['estimatedOffset']===13000,'estimated progress based on confirmed start');
$watch['startedAt']=$now-400;
ck(IAHMusicQueue::display($watch,$now)['displayStatus']==='uncertain'&&$watch['status']==='playing','missing finished callback only display warning');
$watch['status']='transition';$watch['transitionAt']=$now-46;
ck(IAHMusicQueue::display($watch,$now)['displayStatus']==='uncertain','missing automatic next start warning');
$watch['status']='paused';$watch['interrupted']=true;
ck(IAHMusicQueue::display($watch,$now)['displayStatus']==='interrupted','voice interruption distinct from explicit pause');
echo "OK: $count queue and model checks\n";
