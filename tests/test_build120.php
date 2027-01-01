<?php
require_once __DIR__.'/../libs/IrrigationSeason120.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/IrrigationQueryEngine.php';
function check($b,$msg){if(!$b)throw new RuntimeException($msg);}
$s=['provider'=>'ObjectTreeIrrigation','sourceRootId'=>52811,'controllers'=>[52811],'winterFromMonth'=>11,'winterUntilMonth'=>3,'points'=>[],'kiEnabled'=>true,'voiceActions'=>[123]];
foreach(['2027-10-14 23:59:59'=>false,'2027-10-15 00:00:00'=>true,'2028-04-30 23:59:59'=>true,'2028-05-01 00:00:00'=>false] as $date=>$expected){
 $now=new DateTimeImmutable($date,new DateTimeZone('Europe/Vienna'));
 check(IAHIrrigationSeason120::mode($s,$now)['winter']===$expected,$date);
 check(IAHIrrigationQuery::mode($s,$now)['winter']===$expected,'Alexa '.$date);
}
$a=['rooms'=>['unchanged'=>true],'dataSources'=>['irrigation_52811'=>$s,'other'=>['custom'=>true]]];
$b=$a;$b['rooms']['unpublished']=true;
$na=IAHIrrigationSeason120::migrate($a);$nb=IAHIrrigationSeason120::migrate($b);
check($na['rooms']===$a['rooms']&&$nb['rooms']===$b['rooms'],'independent config preserved');
check($na['dataSources']['irrigation_52811']['voiceActions']===[123],'voice grants retained');
check($na['dataSources']['other']===$a['dataSources']['other'],'other sources untouched');
check(IAHIrrigationSeason120::migrate($na)===$na,'idempotent');
check($na['dataSources']['irrigation_52811']['winterFromDay']===15,'exact start stored');
echo "Build120 season, Alexa boundaries and independent catalog snapshots passed.\n";
