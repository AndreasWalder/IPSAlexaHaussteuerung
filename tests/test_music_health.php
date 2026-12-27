<?php
declare(strict_types=1);
require __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/OwnAudio.php';
require __DIR__.'/../IPSAlexaHaussteuerung/src/MusicQueue.php';
require __DIR__.'/../IPSAlexaHaussteuerung/src/MusicHealth.php';
$count=0;
function ck(bool $b,string $label):void {global $count;if(!$b)throw new RuntimeException($label);++$count;}
$now=time();$p=['OwnAudioNavServer'=>'http://192.168.1.6:4533','OwnAudioNavUser'=>'listener','OwnAudioNavPassword'=>'private-password',
    'OwnAudioAllowedHost'=>'audio.example.org','OwnAudioNavSigningKey'=>str_repeat('a',64),'OwnAudioEnabled'=>true,'OwnAudioNavEnabled'=>true];
$data=['artist'=>[['id'=>'art','name'=>'Artist']], 'album'=>[['id'=>'alb','title'=>'Album']],
    'song'=>[['id'=>'one','title'=>'One','artist'=>'Artist','created'=>gmdate('c',$now-10),'path'=>'PRIVATE_FILE_PATH'],
        ['id'=>'two','title'=>'Two','artist'=>'Artist','created'=>gmdate('c',$now-40*24*60*60)],
        ['id'=>'three','title'=>'Three','created'=>gmdate('c',$now-20)]]];
$call=static function($method,$params) use($data) {
    if($method==='ping')return ['status'=>'ok','serverVersion'=>'0.65.0'];
    ck($method==='search3'&&$params['query']==='','only read-only enumeration');
    $r=[];foreach($data as $k=>$rows)$r[$k]=array_slice($rows,$params[$k.'Offset'],$params[$k.'Count']);
    return ['searchResult3'=>$r];
};
$r=IAHMusicHealth::inventory($call,microtime(true)+5,10,1);
ck($r['complete']&&$r['counts']['song']['count']===3&&$r['counts']['artist']['count']===1,'complete counts');
ck($r['newComplete']&&$r['newCount']===2&&$r['newSongs'][0]['title']==='One','new song dates and sorting');
ck(!str_contains(json_encode($r),'PRIVATE_FILE_PATH'),'no file path');
$r=IAHMusicHealth::inventory($call,microtime(true)+5,1,1);
ck(!$r['complete']&&$r['counts']['song']['count']===1&&!$r['counts']['song']['complete'],'bounded partial count');
$r=IAHMusicHealth::inventory(static fn($m,$a)=>['searchResult3'=>['song'=>[['id'=>'repeat','title'=>'Repeat']]]],microtime(true)+5,10,1);
ck(!$r['complete']&&$r['reason']==='duplicate_or_invalid_page','duplicate pages not counted as complete');
$requests=[];
$head=static function($url) use(&$requests,$now){
    $requests[]=$url;
    $invalid=str_contains($url,'/'.str_repeat('0',64).'.mp3');
    return ['tls'=>true,'http'=>$invalid?403:200,'mime'=>$invalid?'':'audio/mpeg','expires'=>$now+30*24*60*60];
};
$r=IAHMusicHealth::run($p,$call,$head);
$checks=array_column($r['checks'],null,'check');
ck($checks['Ungültige Streamsignatur']['status']==='OK'&&$checks['Signierter Musikstream']['status']==='OK','negative and positive HEAD');
ck(count($requests)===2&&str_contains($requests[1],'/one/'),'signed real track probe only');
ck($checks['Zertifikat gültig bis']['status']==='OK','certificate expires in 30 days');
ck(!str_contains(json_encode($r),'private-password')&&!str_contains(json_encode($r),str_repeat('a',64))&&!str_contains(json_encode($r),'https://')&&!str_contains(json_encode($r),'PRIVATE_FILE_PATH'),'report redacted');
$r=IAHMusicHealth::run($p,$call,static fn($url)=>['tls'=>true,'http'=>200,'mime'=>'audio/mpeg','expires'=>null]);
$checks=array_column($r['checks'],null,'check');
ck($checks['Ungültige Streamsignatur']['status']==='Fehler'&&$checks['Zertifikat gültig bis']['status']==='Nicht geprüft','security failure not green; missing expiry unknown');
echo "OK: $count music health checks\n";
