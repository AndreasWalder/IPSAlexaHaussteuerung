<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/SmartLightingStatus.php';
require_once __DIR__.'/../libs/LightingScenes.php';
function verifySmart(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$now=1000;
$state=static fn(bool $value,int $updated,int $changed)=>['available'=>true,'value'=>$value,'updated'=>$updated,'changed'=>$changed];
$values=[1=>$state(false,950,950),2=>$state(true,900,900),3=>$state(false,900,900),4=>$state(true,900,900),5=>$state(true,900,900)];
$read=static function(int $id)use(&$values){return $values[$id]??['available'=>false];};
$hue=['valid'=>true,'statusId'=>1,'commandId'=>9,'startupSeconds'=>45,'legacyMappings'=>[],'devices'=>[
    ['instance'=>20,'name'=>'A','ids'=>['status'=>2,'online'=>3]],['instance'=>21,'name'=>'B','ids'=>['status'=>4,'online'=>5]]
]];
$s=IAHSmartLightingStatus::hue($hue,$read,$now,'all_on');
verifySmart($s['value']===false&&$s['quality']==='derived_feedback','KNX OFF overrides stale Hue ON');
$values[1]=$state(true,950,950);
verifySmart(IAHSmartLightingStatus::hue($hue,$read,$now,'all_on')['value']===null,'power on without new device status and reachability unknown');
$values[2]=$state(true,980,980);$values[3]=$state(true,980,980);$values[4]=$state(false,980,980);$values[5]=$state(true,980,980);
$s=IAHSmartLightingStatus::hue($hue,$read,$now,'all_on');
verifySmart($s['value']===false&&$s['partial']&&$s['knownCount']===2,'known partial group');
verifySmart(IAHSmartLightingStatus::hue($hue,$read,$now,'any_on')['value']===true,'any on mode');
$values[5]=$state(false,985,985);
verifySmart(IAHSmartLightingStatus::hue($hue,$read,$now,'any_on')['value']===null,'offline unknown, no guessed confirmation');
$wled=['valid'=>true,'mode'=>'native','instance'=>30,'name'=>'WLED','maxAge'=>60,'ids'=>['status'=>2],'statusId'=>1];
verifySmart(IAHSmartLightingStatus::wled($wled,$read,$now)['quality']==='cached_feedback','native without online only cached');
verifySmart(IAHSmartLightingStatus::wled($wled,$read,$now+100)['value']===null,'stale native cache unknown');
$wled['mode']='knx';$values[1]=$state(false,990,990);
verifySmart(IAHSmartLightingStatus::wled($wled,$read,$now)['value']===false,'KNX OFF overrides WLED ON');
$values[1]=$state(true,990,990);
verifySmart(IAHSmartLightingStatus::wled($wled,$read,$now)['value']===null,'WLED pre-power status not current');
$wled['ids']['online']=3;$values[2]=$state(true,995,995);$values[3]=$state(true,995,995);
verifySmart(IAHSmartLightingStatus::wled($wled,$read,$now)['quality']==='derived_feedback','fresh WLED with online');
$legacy=['brightness'=>80,'scenes'=>[],'colors'=>[]];
$pool=IAHLightingScenes::pool(['daySceneSet'=>'varied'],'day',$legacy);
verifySmart(count($pool)===4,'day presets');
$night=IAHLightingScenes::pool(['nightSceneSet'=>'calm'],'night',array_replace($legacy,['brightness'=>15]));
verifySmart(max(array_column($night,'brightness'))<=15,'night presets scale separately');
$prev=[];$last='';
foreach(range(0,20) as $i){
    $s=IAHLightingScenes::choose($pool,'shuffle_time','lamp-a','day',$i,$prev);
    verifySmart($s['scene']['name']!==$last,'shuffle no consecutive repeats');
    verifySmart(IAHLightingScenes::choose($pool,'shuffle_time','lamp-a','day',$i,$s['memory'])===$s,'same slot stable');
    $prev=$s['memory'];$last=$s['scene']['name'];
}
verifySmart(IAHLightingScenes::custom('[{"name":"Glut","preset":3}]')[0]['preset']===3,'WLED preset');
try {IAHLightingScenes::custom('[{"name":"X","color":"#000000","preset":7}]');throw new LogicException('invalid mixed preset not rejected');}
catch(RuntimeException $e){}
echo "Smart status and rotating scene profiles passed.\n";
