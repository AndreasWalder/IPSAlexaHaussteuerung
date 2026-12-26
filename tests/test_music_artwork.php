<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/MusicTrait.php';
function verify(bool $condition,string $message):void { if (!$condition) throw new RuntimeException($message); }
$p=['OwnAudioEnabled'=>true,'OwnAudioNavEnabled'=>true,'OwnAudioNavSigningKey'=>str_repeat('a',64),
    'musicArtworkBase'=>'https://icons.example.org','musicArtworkSource'=>42];
$now=time();
$url=IAHOwnAudio::artworkUrl($p,'art','album_abc',$now);
verify(is_string($url)&&str_starts_with($url,'https://icons.example.org/hook/iah-hausmusik-art.jpg?'),'HTTPS image endpoint');
parse_str((string)parse_url($url,PHP_URL_QUERY),$q);
verify($q['source']==='42'&&$q['cover']==='album_abc','bound source and cover');
verify(IAHOwnAudio::artworkAuthorized($p,$q['kind'],$q['cover'],(int)$q['expires'],$q['sig'],$now),'signed URL valid');
verify(!IAHOwnAudio::artworkAuthorized($p,'background',$q['cover'],(int)$q['expires'],$q['sig'],$now),'kind tampering');
verify(!IAHOwnAudio::artworkAuthorized($p,'art','different',(int)$q['expires'],$q['sig'],$now),'cover tampering');
verify(!IAHOwnAudio::artworkAuthorized(array_replace($p,['musicArtworkSource'=>43]),'art',$q['cover'],(int)$q['expires'],$q['sig'],$now),'source tampering');
verify(!IAHOwnAudio::artworkAuthorized($p,'art',$q['cover'],(int)$q['expires'],$q['sig'],(int)$q['expires']),'expiry');
verify(IAHOwnAudio::artworkUrl(array_replace($p,['musicArtworkBase'=>'http://icons.example.org']),'art')===null,'no HTTP');
verify(IAHOwnAudio::artworkUrl(array_replace($p,['musicArtworkBase'=>'https://user:pass@icons.example.org']),'art')===null,'no credentials');
verify(IAHOwnAudio::artworkUrl(array_replace($p,['musicArtworkBase'=>'https://icons.example.org?token=abc']),'art')===null,'no token in base');
verify(IAHOwnAudio::artworkUrl($p,'art','../file')===null,'no paths');
$stream=['token'=>'demo','url'=>'https://audio.example.org/song.mp3','offsetInMilliseconds'=>0];
$item=IAHOwnAudio::audioItem($p,$stream,'Song','Artist','album_abc');
verify(array_keys($item['metadata'])===['title','subtitle','art','backgroundImage'],'all four fields');
verify($item['stream']===$stream,'unchanged stream');
verify(IAHOwnAudio::audioItem([],$stream,'Song','Artist')===['stream'=>$stream],'no incomplete metadata');
$assetDir=__DIR__.'/../IPSAlexaHaussteuerung/resources/images/';
foreach(['HausmusikArtwork.jpg','HausmusikBackground.jpg'] as $name) {
    $info=getimagesize($assetDir.$name);
    verify($info['mime']==='image/jpeg'&&filesize($assetDir.$name)<768*1024,'real bounded JPEG asset');
}
class FakeArtwork {
    use IAHMusicTrait;
    public int $InstanceID=42;
    public function ReadPropertyString(string $name):string {return match($name){
        'BaseUrl'=>'https://icons.example.org','OwnAudioNavSigningKey'=>str_repeat('a',64),default=>''};}
    public function ReadPropertyInteger(string $name):int{return 0;}
    public function ReadPropertyBoolean(string $name):bool{return $name==='OwnAudioEnabled';}
}
$m=new FakeArtwork();
$bg=IAHOwnAudio::artworkUrl($p,'background');
parse_str((string)parse_url($bg,PHP_URL_QUERY),$qs);
$r=json_decode($m->HausmusikArtworkRequest('background','',(int)$qs['expires'],$qs['sig']),true);
verify($r['ok']===true&&base64_decode($r['data'])===file_get_contents($assetDir.'HausmusikBackground.jpg'),'actual fallback');
verify(json_decode($m->HausmusikArtworkRequest('art','',(int)$qs['expires'],$qs['sig']),true)['ok']===false,'wrong signature cannot access picture');
echo "Hausmusik artwork tests passed\n";
