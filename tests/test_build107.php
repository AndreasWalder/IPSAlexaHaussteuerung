<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/DiagnosticSnapshot107.php';
require_once __DIR__.'/../libs/LightingStatusPublisher.php';
require_once __DIR__.'/../libs/LightingReview107.php';
function check107(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$base=sys_get_temp_dir().'/iah-test-'.bin2hex(random_bytes(6));
$s=new IAHDiagnosticSnapshot107(101,$base);
$big=['at'=>42,'catalogId'=>5,'items'=>[str_repeat('Ä',600*1024)]];
try{
    $small=['items'=>['a']];
    check107($s->decode('Report',$s->encode('Report',$small,'{}'))===$small,'inline');
    $a=$s->encode('Report',$big,'{}');
    check107(strlen($a)<1024&&$s->decode('Report',$a)===$big,'full oversized');
    $b=$s->encode('Report',$big+['extra'=>1],$a);
    check107($s->decode('Report',$a)===$big&&$s->decode('Report',$b)===$big+['extra'=>1],'two slots');
    try{(new IAHDiagnosticSnapshot107(102,$base))->decode('Report',$a);throw new LogicException('cross-instance read');}catch(RuntimeException $e){}
    file_put_contents($base.'/101/snapshot-Report-1.json','broken');
    try{$s->decode('Report',$b);throw new LogicException('corruption accepted');}catch(RuntimeException $e){}
    check107($s->decode('Report',$a)===$big,'other snapshot intact');
}finally{foreach(glob($base.'/101/*')?:[] as $f)unlink($f);rmdir($base.'/101');rmdir($base);}
$t=['id'=>3,'ga'=>'1/4/32','instance'=>4];$a=IAHLightingStatusPublisher::started($t,true,[],100);
check107(!IAHLightingStatusPublisher::shouldSend($t,false,$a,129,true)&&IAHLightingStatusPublisher::shouldSend($t,true,$a,130,true),'retry 30s');
$b=IAHLightingStatusPublisher::started($t,true,$a,130);
check107(!IAHLightingStatusPublisher::shouldSend($t,true,$b,189,true)&&IAHLightingStatusPublisher::shouldSend($t,true,$b,190,true),'retry 60s');
try{IAHLightingStatusPublisher::send($t,true,static function(){trigger_error('Timeout',E_USER_WARNING);return false;});throw new LogicException('warning ignored');}catch(RuntimeException $e){check107(str_contains($e->getMessage(),'Timeout'),'warning converted');}
IAHLightingStatusPublisher::send($t,true,static fn()=>true);
$state=static fn(bool $v,int $at)=>['available'=>true,'value'=>$v,'updated'=>$at,'changed'=>$at];
check107(str_contains(IAHLightingReview107::comparison($state(true,100),$state(false,110),120),'älter'),'cache mismatch');
check107(str_contains(IAHLightingReview107::comparison($state(true,100),[],120),'nicht bestätigt'),'missing relay');
$r=IAHLightingReview107::bad($state(true,10),[$state(false,20)],[],20,60);
check107(!$r['enabled']&&$r['state']!=='return_candidate','no startup action');
$p=$r['memory'];
for($n=30;$n<=1240;$n+=10){$r=IAHLightingReview107::bad($state(true,10),[$state(false,30)],$p,$n,60);$p=$r['memory'];}
check107($r['state']==='return_candidate'&&!$r['enabled']&&str_contains($r['result'],'keine Rückkehraktion'),'quiet remains preview');
echo "Build107 snapshot, timeout and read-only review tests passed.\n";
