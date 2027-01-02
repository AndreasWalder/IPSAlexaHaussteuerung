<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/WledOff136.php';
function ok136(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "OK $label\n";}
$now=time();$on=['available'=>true,'value'=>true,'updated'=>$now,'changed'=>$now];
$off=array_replace($on,['value'=>false]);$old=array_replace($off,['updated'=>$now-1,'changed'=>$now-1]);
$t=0;$clock=static function()use(&$t){return $t;};$sleep=static function($ms)use(&$t){$t+=$ms;};
$run=static function($limit,$read,$power=true)use(&$t,$clock,$sleep,$on,$now){$t=0;return IAHWledOff136::wait($limit,$on,$now,$read,static fn()=>$power,$clock,$sleep);};
$r=$run(500,static fn()=>$off);ok136($r['waitMs']===0&&str_contains($r['result'],'beobachtet'),'fresh OFF immediately');
$r=$run(500,static function()use(&$t,$off,$on){return $t>=75?$off:$on;});ok136($r['waitMs']===75&&$r['nativeAfter']['value']===false,'wait only until new OFF');
$r=$run(900,static fn()=>$on);ok136($r['waitMs']===500&&str_contains($r['result'],'Keine neue'),'timeout hard capped');
$r=$run(100,static fn()=>$old);ok136($r['waitMs']===100&&str_contains($r['result'],'Keine neue'),'stale OFF rejected');
$r=$run(0,static fn()=>throw new RuntimeException('unexpected read'));ok136($r['waitMs']===0,'zero disables wait');
$r=$run(500,static fn()=>throw new RuntimeException('unexpected read'),false);ok136($r['waitMs']===0,'no observation if supply off');
$rule=['module'=>'WLED','preOff136'=>true,'sources'=>[1=>'1/4/1']];
ok136(IAHWledOff136::powered($rule,[1],static fn()=>$on,$now),'verified covered ON source');
ok136(!IAHWledOff136::powered($rule,[],static fn()=>$on,$now),'no passive wait');
ok136(!IAHWledOff136::powered($rule,[1],static fn()=>$off,$now),'no wait after OFF');
ok136(!IAHWledOff136::powered(array_replace($rule,['preOff136'=>false]),[1],static fn()=>$on,$now),'other lamps unchanged');
