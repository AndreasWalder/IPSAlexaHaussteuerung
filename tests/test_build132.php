<?php
declare(strict_types=1);
require __DIR__.'/test_build130.php';
require_once __DIR__.'/../libs/DiagnosticJournal.php';
$c=IAHKnxBus132::class;
$option=RCCSceneForm128::catalogOption('test_room/motion',['kind'=>'motion','roomLabel'=>'Testraum','title'=>'Test Bewegung','ids'=>['motion'=>321]]);
ok($option===['caption'=>'#321 · Testraum / Test Bewegung','value'=>'test_room/motion'],'motion caption includes actual variable ID; saved reference unchanged');
ok(str_starts_with(RCCSceneForm128::targetCaption(['name'=>'Gang','instance'=>100,'ids'=>['power'=>101]]),'#100 · Gang'),'native lamp caption contains instance ID');
ok(str_starts_with(RCCSceneForm128::targetCaption(['name'=>'KNX','ids'=>['power'=>101]]),'#101 · KNX'),'KNX lamp caption contains action variable ID');
$dir=sys_get_temp_dir().'/knx132-'.bin2hex(random_bytes(6));mkdir($dir);
$path=$dir.'/20270102-080000_KNXTrafficLog.jsonl';
$now=time();$rows=[];
for($i=0;$i<6;$i++)$rows[]=['ga'=>'7/1/11','pa'=>'1.1.88','unix'=>$now-50+10*$i,'apci'=>'write','payload'=>'80'];
$rows[]=['ga'=>'05/3/001','pa'=>'1.1.20','unix'=>$now,'apci'=>'write','payload'=>'1234'];
$rows[]=['type'=>'system','unix'=>$now,'event'=>'other'];
file_put_contents($path,implode("\n",array_map('json_encode',$rows))."\n");
try{
    $r=IAHDiagnosticJournal::readKnx($dir,[],['7/1/11']);
    ok(count($r['rows'])===6&&count($r['allRows'])===7,'outside-scope group counted without altering filtered journal');
    ok($r['allRows'][6]['ga']==='5/3/1','canonical address normalization retained');
    $state=$c::observe([],$r['allRows'],$now,$r['gap'],true,0);
    $report=$c::report($state,$now);
    ok($report['total']===7&&$report['participants'][0]['pa']==='1.1.88'&&$report['participants'][0]['count']===6,'participant ranking includes all group rows');
    ok($report['cycles'][0]['ga']==='7/1/11'&&$report['cycles'][0]['interval']===10,'unchanged periodic payload detected');
    ok($report['comparison']['current24Complete']===null,'partial window not reported as full day');
    ok($c::unpack($c::pack($state))===$state,'persistent compressed counter round-trip');
    $again=IAHDiagnosticJournal::readKnx($dir,$r['cursor'],['7/1/11']);
    ok(!$again['allRows'],'same log offset not counted twice');
    $names=$c::names(base64_encode(json_encode(['schema'=>'knx-names132','participants'=>['1.1.88'=>'Aktor'],'groups'=>['7/1/11'=>'Entnahme']])));
    ok($c::report($state,$now,$names)['participants'][0]['name']==='Aktor','private ETS names annotate sender');
    ok($c::names('garbage')['state']==='invalid','invalid file handled safely');
    $h=intdiv($now,3600);$history=[];for($i=$h-48;$i<$h;$i++)$history[$i]=['count'=>$i<$h-24?100:75,'gap'=>false];
    $state['history']=$history;
    ok($c::report($state,$now)['comparison']['changePct']===-25.0,'comparison uses complete equal windows');
    $state['history'][$h-2]['gap']=true;
    ok($c::report($state,$now)['comparison']['changePct']===null,'gap blocks misleading comparison');
}finally{unlink($path);rmdir($dir);}
