<?php
declare(strict_types=1);

require_once __DIR__ . '/../IPSAlexaHaussteuerung/resources/helpers/OwnAudio.php';
$count = 0;
function checkNav(bool $ok, string $test): void
{
    global $count;
    if (!$ok) throw new RuntimeException('Failed: ' . $test);
    ++$count;
}
$props = [
    'OwnAudioEnabled'=>true, 'OwnAudioNavEnabled'=>true, 'OwnAudioAllowedHost'=>'audio.example.org',
    'OwnAudioTestAlias'=>'test','OwnAudioStreams'=>'[]','OwnAudioNavServer'=>'http://192.168.10.5:4533',
    'OwnAudioNavUser'=>'fictional-user','OwnAudioNavPassword'=>'fictional-password',
    'OwnAudioNavSigningKey'=>str_repeat('a',64),'musicArtworkBase'=>'https://icons.example.org','musicArtworkSource'=>42,
];
$song = ['id'=>'track_a','title'=>'Test title','artist'=>'Example artist','album'=>'Example album'];
$other = ['id'=>'track_b','title'=>'Other title','artist'=>'Someone else'];
$calls = [];
$api = static function(string $method, array $params) use (&$calls, $song, $other): array {
    $calls[] = [$method, $params];
    return match ($method) {
        'getRandomSongs'=>['randomSongs'=>['song'=>[$song]]],
        'search3'=>['searchResult3'=>['song'=>[$other,$song]]],
        'getPlaylists'=>['playlists'=>['playlist'=>[['id'=>'list_a','name'=>'Party']]]],
        'getPlaylist'=>['playlist'=>['entry'=>[$song,$other]]],
        default=>throw new RuntimeException('unexpected method'),
    };
};
$r = IAHOwnAudio::decide($props,'HausmusikTestIntent','',$api);
checkNav($r['code']==='nav_play_sent', 'test chooses random track');
checkNav($calls[0]===['getRandomSongs',['size'=>1]], 'bounded random call');
$url=$r['directive']['audioItem']['stream']['url'];
checkNav(str_contains($url,'/hausmusik/v1/audio/track_a/'), 'signed dedicated route');
checkNav(!str_contains($url,$props['OwnAudioNavUser']) && !str_contains($url,$props['OwnAudioNavPassword'])
    && !str_contains($url,$props['OwnAudioNavSigningKey']), 'no credentials in public URL');
checkNav($r['directive']['audioItem']['metadata']['subtitle']==='Example artist', 'artist metadata');
checkNav($r['directive']['playBehavior']==='REPLACE_ALL', 'single track');
checkNav(IAHOwnAudio::decide($props,'HausmusikPlayIntent','Test title',$api)['directive']['audioItem']['metadata']['title']==='Test title', 'title ranking');
checkNav(IAHOwnAudio::decide($props,'HausmusikPlayIntent','musik von Example artist',$api)['directive']['audioItem']['metadata']['title']==='Test title','artist exact');
checkNav(IAHOwnAudio::decide($props,'HausmusikPlayIntent','Example album',$api)['directive']['audioItem']['metadata']['title']==='Test title','album search');
checkNav(IAHOwnAudio::decide($props,'HausmusikPlayIntent','zufällige musik',$api)['code']==='nav_play_sent','random phrase');
checkNav(IAHOwnAudio::decide($props,'HausmusikPlayIntent','playlist party',$api)['code']==='nav_play_sent','playlist prefix');
checkNav(IAHOwnAudio::decide($props,'HausmusikPlayIntent','meine party-playlist',$api)['code']==='nav_play_sent','playlist suffix');
checkNav(end($calls)===['getPlaylist',['id'=>'list_a']], 'playlist exact ID, no injected method');
checkNav(IAHOwnAudio::decide($props,'HausmusikPlayIntent','playlist fehlt',$api)['code']==='nav_no_match','not found');
checkNav(IAHOwnAudio::decide($props,'HausmusikPlayIntent','musik von fremd',$api)['code']==='nav_no_match','wrong artist');
checkNav(IAHOwnAudio::decide($props,'HausmusikPlayIntent','https://evil.example.org/a',$api)['code']==='nav_no_match','URL spoken cannot fetch');
checkNav(IAHOwnAudio::decide($props,'HausmusikPlayIntent','test title',static fn()=>throw new RuntimeException('fake secret'))['code']==='nav_lookup_failed','API fails closed');
checkNav(IAHOwnAudio::decide(array_replace($props,['OwnAudioNavEnabled'=>false]),'HausmusikTestIntent','',$api)['code']==='not_found','nav disabled');
checkNav(IAHOwnAudio::decide(array_replace($props,['OwnAudioEnabled'=>false]),'HausmusikTestIntent','',$api)['code']==='disabled','global disabled');
checkNav(IAHOwnAudio::decide(array_replace($props,['OwnAudioNavSigningKey'=>'bad']),'HausmusikTestIntent','',$api)['code']==='nav_config','invalid key');
checkNav(IAHOwnAudio::decide(array_replace($props,['OwnAudioNavPassword'=>'']),'HausmusikTestIntent','',$api)['code']==='nav_config','empty credentials');
checkNav(IAHOwnAudio::decide($props,'GetHaus','test',$api)['code']==='unhandled','no house interception');
$manual = ['enabled'=>true,'name'=>'Manually configured','aliases'=>'test','url'=>'https://audio.example.org/private/test.mp3'];
checkNav(IAHOwnAudio::decide(array_replace($props,['OwnAudioStreams'=>json_encode([$manual])]),'HausmusikTestIntent','',$api)['code']==='play_sent','manual stream overrides dynamic');
checkNav(IAHNavidrome::streamUrl($props,'../evil',1000)===null,'unsafe track ID rejected');
$fixed = IAHNavidrome::streamUrl($props,'track_a',1000);
checkNav($fixed === 'https://audio.example.org/hausmusik/v1/audio/track_a/2800/' . hash_hmac('sha256',"v1\ntrack_a\n2800",str_repeat('a',64)) . '.mp3','canonical signature');
foreach (['http://127.0.0.1:4533','http://169.254.169.254','https://public.example.org','http://192.168.1.1/extra','http://user:pass@192.168.1.1','http://192.168.1.1?x=y','http://192.168.1.1#abc','ftp://192.168.1.1','http://172.32.0.1'] as $bad) {
    checkNav(IAHNavidrome::localServer($bad)===null,'reject non-LAN endpoint');
}
foreach (['http://192.168.1.6:4533','http://10.1.2.3','https://172.16.0.1:443'] as $ok) {
    checkNav(IAHNavidrome::localServer($ok)===$ok,'accept configured private root');
}
echo "OK: $count Navidrome checks\n";
