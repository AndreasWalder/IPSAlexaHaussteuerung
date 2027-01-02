<?php
declare(strict_types=1);
require __DIR__.'/../libs/HouseDiagnosticsStream135.php';
function ok135(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "OK ".$label.PHP_EOL;}
$path=tempnam(sys_get_temp_dir(),'iah135-');
try{
    $small=['nested'=>['secret'=>'private','url'=>'https://example.test/secret','regular'=>'ok','json'=>'{"token":"x","a":2}'],'list'=>[1,true,null,[]]];
    IAHHouseDiagnosticsStream135::write($path,$small);
    ok135(json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR)===IAHUnifiedHouseDiagnostics::redact($small),'stream redaction identical including JSON strings');
    $previous=file_get_contents($path);$failed=false;
    try{IAHHouseDiagnosticsStream135::write($path,['invalid'=>INF]);}catch(Throwable $e){$failed=true;}
    ok135($failed&&file_get_contents($path)===$previous,'failed export preserves previous file');
    ini_set('memory_limit','64M');
    $rows=[];
    for($i=0;$i<22000;$i++)$rows[]=['i'=>$i,'text'=>str_repeat('x',1100).$i,'secret'=>'private'];
    $start=memory_get_usage(true);$bytes=IAHHouseDiagnosticsStream135::write($path,['rows'=>$rows]);
    clearstatcache(true,$path);ok135($bytes>20*1024*1024&&filesize($path)===$bytes,'large stream under 64 MB, no materialized JSON');
    echo 'Start memory '.round($start/1024/1024,1).' MB; peak '.round(memory_get_peak_usage(true)/1024/1024,1).' MB; file '.round($bytes/1024/1024,1)." MB\n";
}finally{unlink($path);}
