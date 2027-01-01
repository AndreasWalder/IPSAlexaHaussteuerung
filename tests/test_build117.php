<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/SmartOff117.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/RendererActionDiagnostics.php';
function check117(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
$state=static fn(mixed $v,int $updated=100,int $changed=95)=>['available'=>true,'value'=>$v,'updated'=>$updated,'changed'=>$changed];
$on=$state(true);$off=$state(false);$sources=[1=>'1/4/80',2=>'1/4/81'];
$read=static fn($id)=>$id===1?$off:$on;
check117(!IAHSmartOff117::allOff($sources,$read,120),'shared WLED: one ON prevents group OFF');
check117(IAHSmartOff117::allOff($sources,$read,120,[2]),'direct command covers last ON supply');
check117(!IAHSmartOff117::allOff($sources,$read,120,[1]),'direct command cannot cut other supply');
check117(IAHSmartOff117::allOff($sources,static fn($id)=>$off,120),'all sources confirmed off');
check117(!IAHSmartOff117::allOff($sources,static fn($id)=>$id===1?$off:[],120,[2]),'unknown source blocks even preoff');
check117(!IAHSmartOff117::allOff($sources,static fn($id)=>$state(false,121),120),'future status blocked');
check117(!IAHSmartOff117::allOff([],static fn($id)=>$off,120),'empty mapping blocked');
check117(IAHSmartOff117::eligible([],'cycle',100),'first mismatch');
check117(!IAHSmartOff117::eligible(['cycle'=>'cycle','at'=>100,'attempts'=>1],'cycle',130),'rate limit');
check117(IAHSmartOff117::eligible(['cycle'=>'cycle','at'=>100,'attempts'=>1],'cycle',160),'single retry');
check117(!IAHSmartOff117::eligible(['cycle'=>'cycle','at'=>100,'attempts'=>2],'cycle',1000),'no repeated offline spam');
check117(IAHSmartOff117::eligible(['cycle'=>'cycle','at'=>100,'attempts'=>2],'new',104),'new power cycle');
$guard=[55710=>false,31422=>false,49434=>false,18916=>'Aus',48160=>false,44270=>false,10987=>false,
    44470=>'Aus',36975=>'Aus',32252=>'',36449=>false];
$guardRead=static fn($id)=>array_key_exists($id,$guard)?$state($guard[$id]):[];
check117(IAHSmartOff117::badReady($guardRead,1400),'bathroom quiet and no manual mode');
check117(!IAHSmartOff117::badReady($guardRead,120),'bathroom quiet-time protection');
$guard[36449]=true;
check117(!IAHSmartOff117::badReady(static fn($id)=>$state($guard[$id]),1400),'motion prevents any bathroom action');
$guard[36449]=false;$guard[31422]=true;
check117(!IAHSmartOff117::badReady(static fn($id)=>$state($guard[$id]),1400),'scene protects group');
check117(IAHSmartOff117::independentGroups()[0][2]===56164,'independent bedroom Hue explicitly excluded from supply association');
$order=[];
function IPS_GetInstanceListByModuleID(string $id):array{return [1];}
function IPS_GetProperty(int $id,string $key):bool{return true;}
function ILS_BeforeSmartPowerOff117(int $id,int $command):void{global $order;$order[]=['pre',$command];}
function RequestAction(int $id,mixed $v):bool{global $order;$order[]=['action',$id,$v];return true;}
$dispatch=iah_renderer_action_dispatch(0,'Licht');
check117($dispatch('RequestAction',100,0)===true&&$order===[['pre',100],['action',100,0]],'native preoff before authorized central KNX command');
$order=[];$dispatch('RequestAction',100,1);
check117($order===[['action',100,1]],'ON route unchanged');
$order=[];iah_renderer_action_dispatch(0,'Jalousie')('RequestAction',100,0);
check117($order===[['action',100,0]],'other domain unchanged');
echo "Build117 dual supplies, independent Hue, bathroom guards, retry and command order passed.\n";
