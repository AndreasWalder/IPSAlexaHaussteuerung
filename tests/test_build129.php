<?php
declare(strict_types=1);
require __DIR__.'/test_build128.php';
$c=IAHSceneFollowup129::class;
ok126($c::privateAddress('192.168.1.25')&&$c::privateAddress('172.16.0.1')&&$c::privateAddress('10.0.0.2'),'private IPv4 only');
foreach(['127.0.0.1','169.254.169.254','8.8.8.8','192.168.1.2/path','wled.local','172.32.0.1'] as $ip)
    ok126(!$c::privateAddress($ip),'reject non-LAN endpoint '.$ip);
ok126($c::decode('{"ps":5,"on":true}')===['ps'=>5,'on'=>true],'actual WLED preset parsed');
ok126($c::decode('{"ps":"5","on":true}')===null,'invalid response rejected');
ok126($c::decode('{"ps":-1,"on":true}')===['ps'=>-1,'on'=>true],'no active preset is a real mismatch');
ok126($c::decision(['ps'=>5,'on'=>true],5,0,10,30)==='confirmed','no duplicate command when correct');
ok126($c::decision(['ps'=>-1,'on'=>true],5,0,10,30)==='retry','mismatch retry');
ok126($c::decision(['ps'=>3,'on'=>true],5,2,10,30)==='failed','retry cap');
ok126($c::decision(null,5,0,10,30)==='wait','unreachable never blindly resend');
ok126($c::decision(null,5,0,31,30)==='timeout','read timeout bounded');
$feed=[5=>0];$r=static fn($id)=>['available'=>true,'value'=>true,'changed'=>100];
ok126($c::feedSnapshot($feed,$r)===[5=>100],'confirmed feed snapshot');
ok126($c::feedSnapshot($feed,static fn($id)=>['available'=>true,'value'=>false,'changed'=>101])===null,'feed switched off');
$t=['w'=>['name'=>'Streifen','signature'=>'sig','protect'=>false,'ids'=>['power'=>1,'preset'=>2],'scale'=>255,'feeds'=>[5=>0],'wait'=>4,'wled'=>true,'instance'=>800]];
$s=['name'=>'Nacht','enabled'=>true,'lamps'=>[['target'=>'w','signature'=>'sig','type'=>'preset','preset'=>5,'percent'=>0,'offAfter'=>20,'wledAddress'=>'192.168.1.25']]]+IAHDynamicScenes126::DEFAULTS;
$plan=IAHDynamicScenes126::plan($s,$t,true);
ok126($plan['wait']===4&&$plan['follow']['w']['offAfter']===20&&$plan['writes']===[2=>5]&&$plan['touched']===[1,2],'normal scene writes and separate followup');
$s['lamps'][0]['wledAddress']='';ok126(IAHDynamicScenes126::plan($s,$t,true)['wait']===15,'safe fallback boot wait without readback');
$t['w']['protect']=true;reject126(fn()=>IAHDynamicScenes126::plan($s,$t,false),'protected lamp timed off blocked even in manual scene');
$t['w']['protect']=false;$s['lamps'][0]['offAfter']=1;reject126(fn()=>IAHDynamicScenes126::plan($s,$t,false),'off delay range validated');
