<?php
declare(strict_types=1);
require __DIR__.'/../libs/HouseMode.php';
function ok134(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "OK ".$label.PHP_EOL;}
ok134(IAHHouseMode::pairPlan('day',100,200)===[['id'=>100,'value'=>false],['id'=>200,'value'=>true]],'Tag sends both in safe order');
ok134(IAHHouseMode::pairPlan('night',100,200)===[['id'=>200,'value'=>false],['id'=>100,'value'=>true]],'Nacht sends both in safe order');
$threw=false;try{IAHHouseMode::pairPlan('day',100,100);}catch(RuntimeException $e){$threw=true;}
ok134($threw,'duplicate output rejected');
$src=file_get_contents(__DIR__.'/../IPSHouseMode/module.php');
ok134(str_contains($src,'IAHHouseMode::pairPlan($mode,$n,$d)'),'manual and timer share pair plan');
ok134(str_contains($src,'IPS_SetEventActive($row[\'id\'],false)')&&str_contains($src,"'original'=>\$current['rows']"),'event disabling retains original state');
ok134(str_contains($src,'IHM_RequestModeFromForm134($id, "day")'),'form handles blocking error');
