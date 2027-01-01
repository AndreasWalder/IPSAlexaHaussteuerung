<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/LightingOverview112.php';
function check124(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "OK: $label\n";}
$now=1000;$values=[];
$c=IAHLivingRoomHue124::class;$ids=array_keys($c::SOURCES);$ceiling=$ids;array_pop($ceiling);
$base=['kind'=>'light','room'=>'wohnzimmer','roomLabel'=>'Wohnzimmer','floor'=>'EG','group'=>'switches'];
$rows=[
 'ceil'=>$base+['title'=>'Wohnzimmer Deckenlicht alle','ids'=>['status'=>$c::CEILING_OUTPUT,'command'=>0],'rule'=>['statusMode'=>'all_on','statusSources'=>implode(',',$ceiling),'statusOutputId'=>$c::CEILING_OUTPUT,'statusPublishGA'=>'1/4/64']],
 'strip'=>$base+['title'=>'Wohnzimmer LED Schlange Versorgung','ids'=>['status'=>$c::STRIP,'command'=>0],'rule'=>[]],
 'hue'=>$base+['title'=>'Wohnzimmer alle Hue','ids'=>['status'=>20946,'command'=>20946],'rule'=>['statusCommandReliable'=>false]],
 'left'=>$base+['title'=>'Wohnzimmer Links Deckenlicht','ids'=>['status'=>36213,'command'=>18011],'rule'=>[]],
];
foreach(array_merge($ids,[$c::PRIORITY]) as $id)$values[$id]=['available'=>true,'value'=>false,'updated'=>990,'changed'=>980];
foreach([$c::NATIVE,$c::STRIP_NATIVE] as $id)$values[$id]=['available'=>true,'value'=>true,'updated'=>970,'changed'=>960];
$read=static function($id)use(&$values){return $values[$id]??[];};
$source=static fn($id,$p)=>true;$native=static fn($strip)=>true;
$collect=static fn()=>IAHLivingRoomHue124::collect($rows,$read,$now,$source,$native);
$s=$collect();
check124($s['catalogVerified']&&$s['power']['total']===8&&$s['ceiling']['total']===7,'seven ceiling sources and separate strip');
check124($s['hue']['value']===false&&$s['strip']['value']===false&&$s['combined']['value']===false,'all KNX off beats native stale on');
$values[36213]['value']=true;$values[36213]['changed']=995;$values[36213]['updated']=995;
$s=$collect();
check124($s['power']['on']===1&&!$s['power']['allOff']&&$s['hue']['value']===null,'one feed on does not mean lamp on; old native feedback rejected');
check124($c::branch($s,36213)['available']===false&&$c::branch($s,13727)['value']===false,'powered branch unknown, unpowered branch off');
$values[$c::NATIVE]['updated']=999;$s=$collect();
check124($s['hue']['value']===true&&$s['combined']['value']===true&&$s['strip']['value']===false,'fresh group ON and independent strip OFF');
$values[$c::NATIVE]['value']=false;$s=$collect();
check124($s['hue']['value']===false&&$s['combined']['value']===false,'fresh group OFF despite powered relay');
$values[$c::STRIP]['value']=true;$values[$c::STRIP]['updated']=995;$values[$c::STRIP]['changed']=995;$values[$c::STRIP_NATIVE]['updated']=999;
$s=$collect();check124($s['strip']['value']===true&&$s['combined']['value']===true,'strip separately contributes to overall logical status');
$special=IAHLightPresentation122::report($rows,$read,$now,$s['hue'],static fn($id,$p)=>true,static fn($id,$ga)=>true);
$o=IAHLightingOverview112::build($rows,[],[],[],$read,static fn($id)=>'Quelle',$s['hue'],$special,$s);
check124($o['floors']['EG']['on']===1&&$o['floors']['EG']['total']===3,'Hue group and strip counted once, powered Hue relay not counted as light');
check124(count(array_filter($o['details'],static fn($v)=>$v['type']==='Hue-Versorgung'))===1,'power feed remains visible separately');
$values[$c::PRIORITY]=[];$s=$collect();check124(!$s['power']['complete']&&$s['hue']['value']===null,'unconfirmed DPT2 priority fails closed');
$bad=$rows;$bad['ceil']['rule']['statusSources']='36213,23380';$s=$c::collect($bad,$read,$now,$source,$native);
check124(!$s['catalogVerified']&&$s['hue']['value']===null,'changed catalog fails closed');
$s=$c::collect($rows,$read,$now,$source,static fn($strip)=>false);
check124(!$s['hue']['available']&&!$s['strip']['available'],'wrong native identity fails closed');
check124($c::logical(['allOff'=>false,'complete'=>true,'latestChange'=>999,'state'=>'1/8'],['available'=>true,'value'=>true,'updated'=>999],$now,true)['value']===null,'same-second update not known after power change');
