<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/OfficeFeedback114.php';
require_once __DIR__.'/../libs/TimeSync116.php';
function check116(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
$a=['switch'=>true,'dim'=>71];$b=['switch'=>true,'dim'=>90];$off=['switch'=>false,'dim'=>0];
$q=IAHOfficeFeedback114::queueFast($a,[],100.0);
check116($q['step']==='dim','initial dim');
$s=IAHOfficeFeedback114::started($q['state'],'dim',100);$s['last']['dim']['preciseAt']=100.0;
$s=IAHOfficeFeedback114::completed($s,'dim');
check116(IAHOfficeFeedback114::queueFast($a,$s,100.25)['step']==='switch','fast paired second telegram');
check116(IAHOfficeFeedback114::queueFast($b,$s,100.30)['step']==='dim','new brightness preempts stale switch');
check116(IAHOfficeFeedback114::queueFast($off,$s,100.30)['step']==='dim','OFF preempts old brightness');
$s=IAHOfficeFeedback114::completed(IAHOfficeFeedback114::started($s,'switch',100),'switch');
check116(IAHOfficeFeedback114::queueFast($a,$s,110.0)['step']===null,'stable feedback never repeats');
$q=IAHOfficeFeedback114::queueFast($off,$s,110.0);
$s=IAHOfficeFeedback114::started($q['state'],'dim',110);
check116(IAHOfficeFeedback114::queueFast($b,$s,111.0)['step']===null,'retry budget survives input change');
check116(IAHOfficeFeedback114::queueFast($b,$s,140.0)['step']==='dim','retry eventually');
$script=IAHTimeSync116::replacement();
check116($script===IAHSymconScriptSource::normalize($script),'normalized script');
check116(substr_count($script,'EIB_Time(')===1,'old bus time retained');
check116(str_contains($script,'$minute%5===0')&&str_contains($script,'$minute===1')&&str_contains($script,'$minute%5===2'),'staggered destinations');
check116(!preg_match('/\b\d{5,}\b/',$script),'no raw IDs');
echo "Build116 fast feedback, preemption, retry and time-script guards passed.\n";
