<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/OfficeFeedback114.php';
set_error_handler(static function(int $s,string $m,string $f,int $l):never{throw new ErrorException($m,0,$s,$f,$l);});
function check114(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
$d=IAHOfficeFeedback114::desired([true,true,true],[90,90,90]);
check114($d===['switch'=>true,'dim'=>90,'mixed'=>false],'actual export: all three 90');
check114(IAHOfficeFeedback114::desired([true,false,true],[90,90,90])['dim']===0,'off beats remembered dim');
check114(IAHOfficeFeedback114::desired([true,true,true],[30,40,50])['dim']===40,'old mixed-level policy');
check114(IAHOfficeFeedback114::desired([true,true,true],[0,90,90])===null,'contradictory status held');
check114(IAHOfficeFeedback114::desired([true,true,null],[90,90,90])===null,'unknown boolean blocked');
check114(IAHOfficeFeedback114::desired([true,true,true],[90,101,90])===null,'invalid dim blocked');
$q=IAHOfficeFeedback114::queue($d,[],100);
check114($q['step']==='dim','dim first');
$state=IAHOfficeFeedback114::started($q['state'],'dim',100);
check114(IAHOfficeFeedback114::queue($d,$state,101)['step']===null,'failed attempt backoff');
$state=IAHOfficeFeedback114::completed($state,'dim');
$q=IAHOfficeFeedback114::queue($d,$state,102);
check114($q['step']==='switch','switch second');
$state=IAHOfficeFeedback114::completed(IAHOfficeFeedback114::started($q['state'],'switch',102),'switch');
check114(IAHOfficeFeedback114::queue($d,$state,120)['step']===null,'no repeated status when unchanged');
$d2=IAHOfficeFeedback114::desired([true,true,true],[65,65,65]);
check114(IAHOfficeFeedback114::queue($d2,$state,120)['step']==='dim','brightness change reasserts both');
$d3=IAHOfficeFeedback114::desired([true,true,false],[65,65,0]);
check114(IAHOfficeFeedback114::queue($d3,$state,121)['step']==='dim','switch change reasserts both');
$sent=[];
IAHOfficeFeedback114::sendDim(90,static function($instance,$value) use (&$sent){$sent[]=[$instance,$value];return true;});
check114($sent===[[58799,90]],'only exact DPT5 feedback instance');
try{IAHOfficeFeedback114::sendDim(101,static fn()=>true);throw new LogicException('invalid value accepted');}catch(RuntimeException $e){}
try{IAHOfficeFeedback114::sendDim(90,static fn()=>false);throw new LogicException('failed telegram accepted');}catch(RuntimeException $e){}
check114(!IAHOfficeFeedback114::snapshot(['id'=>47227],[],[],1)['available'],'wrong output refused before APIs');
check114(!IAHOfficeFeedback114::snapshot(['id'=>38988,'ga'=>'1/4/32','instance'=>25121],['quality'=>'derived_feedback','mode'=>'all_on','sourceIds'=>[14141,47188,22717]],[47227=>true],1)['available'],'active target trigger blocked');
restore_error_handler();
echo "Build114 all-on fixture, ordering, retry guard, exact target and mixed-level tests passed.\n";
