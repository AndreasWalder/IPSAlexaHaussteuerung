<?php
declare(strict_types=1);
require __DIR__.'/../libs/LightingMigration105.php';
function ensure105(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$catalog=[];
foreach(['stiegenhaus','wohnzimmer','og_gang','bad','hobbyraum','kueche'] as $room)$catalog[$room]=['domains'=>['licht'=>['switches'=>[]]]];
$catalog['hobbyraum']['domains']['licht']['switches']['tuer_decke']=['title'=>'Hobbyraum Tür Deckenlicht','state'=>51419,'toggle'=>51419,'ai'=>['variables'=>['power'=>51419,'control'=>51419,'status'=>51419]]];
$catalog['kueche']['domains']['licht']['switches']['theke_und_schlange']=['title'=>'Küche Theke und Schlange','state'=>52923,'toggle'=>14841,'ai'=>['variables'=>['control'=>14841]]];
$valid=static fn($id,$ga)=>true;
$command=static fn($id,$ga)=>str_starts_with($ga,'1/1/');
$local=static function($ident,$title,$existing){throw new RuntimeException('fixture collision');};
$p=IAHLightingMigration105::plan($catalog,$valid,$command,$local);
ensure105(count($p['changes'])===12,'one invalid local group does not block the rest');
$h=$p['catalog']['hobbyraum']['domains']['licht']['switches']['tuer_decke'];
ensure105($h['state']===37811&&$h['toggle']===51419&&$h['ai']['variables']['control']===51419,'safe status-only migration');
ensure105(IAHLightingMigration105::plan($p['catalog'],$valid,$command,$local)['changes']===[],'idempotent');
$q=IAHLightingMigration105::plan($catalog,static fn()=>false,$command,$local);
ensure105($q['catalog']===$catalog,'unverified sources not changed');
$f=['available'=>true,'updated'=>100,'value'=>false];$pri=['available'=>true,'updated'=>100,'value'=>true];
$r=IAHLightingPriority::evaluate($f,$pri);
ensure105($r['value']===false&&$r['priority']===true,'forced off separate from priority');
$f['value']=true;ensure105(IAHLightingPriority::evaluate($f,$pri)['value']===true,'forced on');
$pri['value']=false;ensure105(IAHLightingPriority::evaluate($f,$pri)['priority']===false,'normal on');
$pri['updated']=90;ensure105(IAHLightingPriority::evaluate($f,$pri)['priority']===null,'stale priority cannot be treated as current');
$events=[
 ['kind'=>'knx','time'=>100,'ga'=>'1/4/78','pa'=>'1.1.62','apci'=>'write','payload'=>'81'],
 ['kind'=>'knx','time'=>101,'ga'=>'1/4/78','pa'=>'1.1.62','apci'=>'write','payload'=>'80'],
 ['kind'=>'knx','time'=>102,'ga'=>'1/4/78','pa'=>'1.1.1','apci'=>'write','payload'=>'81'],
 ['kind'=>'knx','time'=>102,'ga'=>'1/4/11','pa'=>'1.1.40','apci'=>'write','payload'=>'83'],
 ['kind'=>'knx','time'=>103,'ga'=>'1/4/11','pa'=>'1.1.40','apci'=>'write','payload'=>'82'],
];
$review=array_column(IAHLightingMigration105::telegramReview($events),null,'ga');
ensure105($review['1/4/78']['onAt']===100&&$review['1/4/78']['offAt']===101&&$review['1/4/78']['count']===2,'exclude other senders');
ensure105($review['1/4/11']['onAt']===102&&$review['1/4/11']['offAt']===103,'DPT2 function bit');
ensure105($review['1/4/79']['count']===0,'missing sample is not defect');
echo "Build 105 migration and status diagnostics tests passed.\n";
