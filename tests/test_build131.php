<?php
declare(strict_types=1);
require __DIR__.'/test_build129.php';
$c=IAHStability131::class;
$r=$c::observe([],100,200,[],[]);
ok126(!$r['restartDetected']&&!$r['restarts'],'first observation is baseline, not restart');
$r=$c::observe($r,210,220,[],[]);
ok126($r['restartDetected']&&count($r['restarts'])===1,'new kernel boot recorded');
$r=$c::observe($r,210,290,[],[]);
ok126(!$r['restartDetected']&&count($r['restarts'])===1,'restart not counted twice');
$r=$c::threads([1=>['StartTime'=>100,'Sender'=>'TimerEvent','SenderID'=>4,'FilePath'=>'Observe'],2=>['StartTime'=>110,'Sender'=>'TimerEvent','SenderID'=>4,'FilePath'=>'Observe'],3=>['StartTime'=>0],4=>['StartTime'=>119,'FilePath'=>'secret PHP source'] ],120);
ok126($r['busy']===3&&count($r['long'])===2&&count($r['possibleOverlap'])===1,'thread overlap and duration');
ok126(!str_contains(json_encode($r),'secret PHP'),'no arbitrary script source in report');
ok126($c::process(['schema'=>'symcon-process131','at'=>100,'state'=>'ok'],300)['state']==='stale','stale Windows sample');
ok126($c::process([],300)['state']==='not_installed','optional sampler not installed');
