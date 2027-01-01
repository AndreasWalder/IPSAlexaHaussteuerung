<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/LightingOverview112.php';
require_once __DIR__.'/../libs/LegacyLight112.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/WidgetManager.php';
set_error_handler(static function(int $s,string $m,string $f,int $l):never{throw new ErrorException($m,0,$s,$f,$l);});
function check112(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$now=200;$v=static fn(bool $x,int $t=150)=>['available'=>true,'value'=>$x,'updated'=>$t,'changed'=>$t];
$values=[1=>$v(true),2=>$v(false),3=>$v(true),4=>$v(true),5=>['available'=>true,'value'=>false,'updated'=>0],6=>$v(true),7=>$v(true)];
$read=static fn($id)=>$values[$id]??[];
$r=static fn($title,$id,$cmd,$rule=[],$group='switches')=>['kind'=>'light','room'=>'test','roomLabel'=>'Test','floor'=>'OG','title'=>$title,'group'=>$group,'ids'=>['status'=>$id,'command'=>$cmd],'rule'=>$rule];
$rows=['a'=>$r('A',1,11),'adim'=>$r('A dim',1,12,[],'dimmers'),'b'=>$r('B',2,13),'group'=>$r('AB',6,16,['statusMode'=>'all_on','statusSources'=>'1,2']),
    'extra'=>$r('BC',7,17,['statusMode'=>'all_on','statusSources'=>'2,3']),'unknown'=>$r('Unknown',5,15),'cmd'=>$r('Shared command',4,4),
    'socket'=>$r('Steckdose',8,18),'scene'=>$r('Fernsehen Licht',55752,55752),'hall1'=>$r('E',56341,0),'hall2'=>$r('F',47242,0),
    'power'=>$r('Smart supply',9,19),'alias'=>$r('alias',1,20,['groupRef'=>'a'],'dimmers')];
$hall=['available'=>true,'value'=>false,'quality'=>'derived_feedback'];$pairs=[9=>['name'=>'Smart','available'=>true,'value'=>false,'quality'=>'derived_feedback']];
$o=IAHLightingOverview112::build($rows,[],$hall,$pairs,$read,static fn($id)=>'Source '.$id);
$all=$o['floors']['ALL'];
check112($all['total']===7&&$all['on']===2&&$all['unknown']===2,'individual dedup and composite expansion');
check112(count(array_filter($o['items'],static fn($x)=>$x['key']==='wled-hall'))===1,'dual WLED counted once');
check112(count(array_filter($o['details'],static fn($x)=>$x['type']==='Szene'))===1,'scene not counted');
check112(count(array_filter($o['details'],static fn($x)=>$x['type']==='Steckdose'))===1,'socket not counted');
check112(count(array_filter($o['details'],static fn($x)=>$x['state']==='Teilweise EIN'))===2,'groups show partial');
$pair=[10,1,2,'1/4/1','test','relay','WLED','Wled_State'];
check112(IAHLightingOverview112::pairState($pair,$read,$now,false,true)['available']===false,'no unconfirmed mapping');
check112(IAHLightingOverview112::pairState($pair,$read,$now,true,false)['available']===false,'no altered identity');
check112(IAHLightingOverview112::pairState($pair,$read,$now,true,true)['value']===false,'power off wins');
$fresh=static fn($id)=>['available'=>true,'value'=>true,'updated'=>$id===1?160:150,'changed'=>150];
check112(IAHLightingOverview112::pairState($pair,$fresh,$now,true,true)['quality']==='cached_feedback','native estimate only');
check112(IAHWidgetManager::summary(['overview112'=>$o],'lights','OG',static fn($id)=>null)===$o['floors']['OG']['text'].' · WLED Gang: AUS','central widget status');
check112(IAHWidgetManager::summary(['overview112'=>[]],'lights','OG',static fn($id)=>true)==='Lichtstatus nicht aktuell','stale never falls back to command');
check112(IAHWidgetManager::summary(['overview112'=>$o,'blinds'=>[1=>'OG']],'blinds','OG',static fn($id)=>50)==='50 % Ø Position','blind summary unaffected');
check112(!preg_match('/\b(?:RequestAction|IPS_RequestAction|KNX_Send\w*|SetValue\w*)\s*\(/',file_get_contents(__DIR__.'/../libs/LightingOverview112.php')),'aggregate no device or variable writes');
restore_error_handler();
echo "Build112 overview, deduplication, logical power, unknown and widget tests passed.\n";
