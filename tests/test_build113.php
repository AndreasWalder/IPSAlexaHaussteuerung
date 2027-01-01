<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/OfficeDim113.php';
require_once __DIR__.'/../libs/LightCleanup113.php';
require_once __DIR__.'/../libs/LightingOverview112.php';
set_error_handler(static function(int $s,string $m,string $f,int $l):never{throw new ErrorException($m,0,$s,$f,$l);});
function check113(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
check113(IAHOfficeDim113::calculate([90,60,30])===60,'old middle value policy retained');
check113(IAHOfficeDim113::calculate([90,0,30])===0,'any off => zero');
check113(IAHOfficeDim113::calculate([90,60,101])===null,'unknown invalid values');
check113(IAHLightCleanup113::references('GetValue(12398);',12398),'decimal ref');
check113(IAHLightCleanup113::references('GetValue(12 * 1000 + 398);',12398),'normalized ref');
check113(!IAHLightCleanup113::references('GetValue(123980);',12398),'not partial ref');
$rows=['a'=>['kind'=>'light','room'=>'test','roomLabel'=>'Test','floor'=>'KG','title'=>'Sauna','group'=>'dimmers','ids'=>['status'=>1,'command'=>2],
    'rule'=>['statusMode'=>'brightness','statusSources'=>'2','statusThreshold'=>3,'statusSharedValue'=>true]]];
$read=static fn($id)=>['available'=>true,'value'=>0,'updated'=>150];
$o=IAHLightingOverview112::build($rows,[],[],[],$read,static fn($id)=>'');
check113($o['items'][0]['estimateValue']===false&&$o['items'][0]['value']===null,'dim estimate not physical confirmation');
check113($o['floors']['ALL']['unconfirmedEstimates']===1&&$o['floors']['ALL']['on']===0,'count quality separately');
$file=file_get_contents(__DIR__.'/../libs/OfficeDim113.php');
check113(!preg_match('/\b(?:RequestAction|KNX_Send\w*|SetValue\w*)\s*\(/',$file),'no automatic device action in office helper');
check113(!preg_match('/\b(?:RequestAction|KNX_Send\w*|SetValue\w*)\s*\(/',file_get_contents(__DIR__.'/../libs/LightCleanup113.php')),'cleanup cannot send commands');
echo "Build113 calculation, estimates, reference matching and no-device-action tests passed.\n";
