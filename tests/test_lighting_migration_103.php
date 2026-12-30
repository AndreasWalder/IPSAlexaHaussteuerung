<?php
declare(strict_types=1);
require __DIR__.'/../libs/LightingMigration103.php';
require __DIR__.'/../libs/LightingTransition.php';
function ensure(bool $b,string $label):void{if(!$b)throw new RuntimeException($label);}
$node=static fn($name,$cmd,$state,$lighting=[])=>['title'=>$name,'toggle'=>$cmd,'state'=>$state,'ai'=>['variables'=>['control'=>$cmd,'status'=>$state,'power'=>$state]],'lighting'=>$lighting];
$cat=['wintergarten'=>['domains'=>['licht'=>['switches'=>[
    'deckenlicht_kreis_vorne'=>$node('Vorne',56807,56807),'deckenlicht_kreis_hinten'=>$node('Hinten',34411,34411)
]]]],'wohnzimmer'=>['domains'=>['licht'=>['switches'=>[
    'keyboard_deckenlicht'=>$node('Keyboard',24753,35334,['statusCommandReliable'=>false]),
    'decke_alle_status'=>$node('Alle',0,23381,['statusMode'=>'all_on','statusSources'=>'55702,36213,23380,38930,56851,35334','statusOutputId'=>23381,'statusPublishGA'=>'1/4/64'])
]]]],'kueche'=>['domains'=>['licht'=>['switches'=>[
    'schlange'=>$node('Schlange',53419,53419),'theke_und_schlange'=>$node('Theke und Schlange',14841,52923)
]]]]];
$local=static fn($ident,$title,$existing)=>$existing?:9001;
$valid=static fn($id,$ga)=>!in_array($ga,['1/4/80','1/4/81'],true);
$p=IAHLightingMigration103::plan($cat,$valid,$local);
ensure(count($p['changes'])===6,'six expected changes');
$w=$p['catalog']['wohnzimmer']['domains']['licht']['switches'];
ensure($w['keyboard_deckenlicht']['lighting']['statusSources']==='13727,24251','split keyboard');
ensure($w['decke_alle_status']['lighting']['statusSources']==='55702,36213,23380,38930,56851,13727,24251','no cyclic publisher');
$k=$p['catalog']['kueche']['domains']['licht']['switches'];
ensure($k['schlange']['state']===52923&&$k['schlange']['toggle']===53419,'preserve command');
ensure($k['theke_und_schlange']['state']===9001&&$k['theke_und_schlange']['lighting']['statusSources']==='16252,52923','separate group output');
ensure(IAHLightingMigration103::plan($p['catalog'],$valid,$local)['changes']===[],'idempotent');
$q=IAHLightingMigration103::plan($cat,static fn()=>false,$local);
ensure($q['catalog']===$cat&&$q['changes']===[],'unverified remains unchanged');
$state=static fn($v,$t)=>['available'=>true,'value'=>$v,'updated'=>$t,'changed'=>$t];
$day=['known'=>true,'mode'=>'day'];$night=['known'=>true,'mode'=>'night'];
$l=['Gang'=>$state(true,100)];
$a=IAHLightingTransition::handover($night,$l,[],100,90);
ensure($a['state']==='observe','no false startup transition');
$a=IAHLightingTransition::handover($day,$l,[],100,90);
$a=IAHLightingTransition::handover(['known'=>false],$l,$a['memory'],101,90);
$a=IAHLightingTransition::handover($night,$l,$a['memory'],102,90);
ensure($a['state']==='waiting','wait initial handoff');
$a=IAHLightingTransition::handover($night,$l,$a['memory'],193,90);
ensure($a['state']==='day_light_still_on','detect retained light');
$a=IAHLightingTransition::handover($night,['Gang'=>$state(false,194)],$a['memory'],194,90);
ensure($a['state']==='observe','cleared');
$a=IAHLightingTransition::scene($state(true,100),$state(false,100),[],100,300,30);
for($i=110;$i<=400;$i+=10)$a=IAHLightingTransition::scene($state(true,100),$state(false,100),$a['memory'],$i,300,30);
ensure($a['state']==='return_candidate','preview only after continuous quiet');
$a=IAHLightingTransition::scene($state(true,100),$state(false,405),$a['memory'],410,300,30);
ensure($a['state']==='scene_hold'&&$a['quietSeconds']===5,'short unseen pulse resets');
$a=IAHLightingTransition::scene($state(true,100),$state(false,405),$a['memory'],1000,300,30);
ensure($a['quietSeconds']===0,'restart/gap resets');
$a=IAHLightingTransition::scene($state(true,100),[],[] ,1000,300,30);
ensure($a['state']==='unknown','missing motion cannot return');
echo "Lighting migration and transition tests passed.\n";
