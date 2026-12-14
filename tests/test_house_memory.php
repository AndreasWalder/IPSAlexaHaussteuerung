<?php
declare(strict_types=1);
require __DIR__.'/../IPSAlexaHaussteuerung/src/HouseMemory.php';
function memoryCheck(bool $ok,string $reason):void {if(!$ok)throw new RuntimeException($reason);}
$now=1700000000;$sig=str_repeat('a',64);$id=123;$key=IAHHouseMemory::questionKey('Wie warm ist es im Bad?');
$store=IAHHouseMemory::reconcile([], $id,$sig,$now);
$recipe=['tool'=>'query_house','args'=>['property'=>'temperature','operation'=>'list','room'=>'Bad']];
$store=IAHHouseMemory::observe($store,$key,$recipe,$now);
memoryCheck(IAHHouseMemory::hint($store,$key)===null,'one observation is not enough');
$store=IAHHouseMemory::observe($store,$key,$recipe,$now+1);
memoryCheck(IAHHouseMemory::hint($store,$key)!==null,'repeat verified recipe');
memoryCheck(!isset($store['entries'][$key]['value']),'no live value stored');
$other=['tool'=>'query_house','args'=>['property'=>'temperature','operation'=>'list','room'=>'Küche']];
$conflict=IAHHouseMemory::observe($store,$key,$other,$now+2);
memoryCheck(IAHHouseMemory::hint($conflict,$key)===null,'conflict immediately demotes previous recipe');
memoryCheck(IAHHouseMemory::hint(IAHHouseMemory::observe($store,$key,null,$now+2),$key)===null,'failed read invalidates recipe');
memoryCheck(IAHHouseMemory::recipe(['tool'=>'set_device','args'=>[]])===null,'no writes');
memoryCheck(IAHHouseMemory::recipe(['tool'=>'query_house','args'=>['operation'=>'list','property'=>'temperature','scriptId'=>12]])===null,'no raw IPS ids');
$store=IAHHouseMemory::correct($store,'Wie warm ist es im Wonzimmer?','Wie warm ist es im Wohnzimmer?',$now);
memoryCheck(IAHHouseMemory::correction($store,'wie warm ist es im wonzimmer?')==='Wie warm ist es im Wohnzimmer?','exact confirmed correction');
memoryCheck(IAHHouseMemory::correction($store,'Wie warm ist es im Wonzimmer gestern?')===null,'no fuzzy correction');
try{IAHHouseMemory::correct($store,'Wie warm ist es im Bad?','Schalte das Licht ein',$now);throw new LogicException('unsafe correction accepted');}catch(InvalidArgumentException $expected){}
$changed=IAHHouseMemory::reconcile($store,$id,str_repeat('b',64),$now+3);
memoryCheck($changed['entries']===[]&&$changed['corrections']===[],'catalog change deletes both');
memoryCheck(IAHHouseMemory::reconcile($store,0,'',$now)['entries']===[],'deleted catalog clears memory');
memoryCheck(IAHHouseMemory::reconcile($store,$id,$sig,$now+181*86400)['corrections']===[],'expiry removes corrections');
memoryCheck(IAHHouseMemory::reconcile($store,$id,$sig,$now+91*86400)['entries']===[],'expiry removes learned recipes');
echo "PASS: local house memory, confirmation, conflict, expiration, write guards and catalog invalidation.\n";


require __DIR__.'/../IPSAlexaHaussteuerung/src/HouseMemoryArchive.php';
$events=[['TimeStamp'=>101,'Value'=>true],['TimeStamp'=>102,'Value'=>true],
    ['TimeStamp'=>103,'Value'=>false],['TimeStamp'=>104,'Value'=>true]];
memoryCheck(IAHHouseMemoryArchive::countEvents(false,$events,100,110)===2,'two distinct alarm episodes');
memoryCheck(IAHHouseMemoryArchive::countEvents(true,$events,100,110)===1,'already active before window is not a new event');
memoryCheck(IAHHouseMemoryArchive::countEvents(null,$events,100,110)===null,'unknown baseline cannot establish a count');
memoryCheck(IAHHouseMemoryArchive::countEvents(false,array_merge($events,[['TimeStamp'=>104,'Value'=>false]]),100,110)===null,'conflicting samples are unknown');
memoryCheck(IAHHouseMemoryArchive::countEvents(false,array_fill(0,500,['TimeStamp'=>101,'Value'=>true]),100,110)===null,'bounded incomplete archive is not evidence');
memoryCheck(IAHHouseMemoryArchive::countEvents(true,[['TimeStamp'=>101,'Value'=>false],['TimeStamp'=>102,'Value'=>true],['TimeStamp'=>103,'Value'=>false]],100,110,true)===2,'offline episodes use inverse online feedback');
$store['insights']['old']=['expires'=>$now+1];
memoryCheck(IAHHouseMemory::reconcile($store,$id,$sig,$now+2)['insights']===[],'historical observation expiry');
memoryCheck(IAHHouseMemory::reconcile($store,$id,str_repeat('b',64),$now)['insights']===[],'changed structure removes historical observations');
echo "PASS: distinct archive events, expiry, unknown baseline, conflicts and bounded history.\n";
