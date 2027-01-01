<?php
declare(strict_types=1);
require dirname(__DIR__).'/libs/RoomsCatalogDeviceActions.php';
require dirname(__DIR__).'/libs/BlindVoice.php';
$GLOBALS['calls']=[];
function IPS_InstanceExists(int $id):bool{return in_array($id,[101,102,103,104],true);}
function IPS_GetInstance(int $id):array{return ['ModuleInfo'=>['ModuleID'=>$id===104?'other':IAHRoomsCatalogDeviceActions::ROBO_MODULE]];}
function IPS_GetProperty(int $id,string $key):mixed{return $key==='Klasse'?($id===103?'maeher':'sauger'):false;}
function ROBO_Starten(int $id):string{$GLOBALS['calls'][]=['start',$id];return '📤 Auftrag gesendet';}
function ROBO_Stoppen(int $id):string{$GLOBALS['calls'][]=['stop',$id];return '📤 Auftrag gesendet';}
function ROBO_Anhalten(int $id):string{$GLOBALS['calls'][]=['pause',$id];return '⛔ Fehler';}
function ROBO_ZurStation(int $id):string{$GLOBALS['calls'][]=['home',$id];return '📤 Auftrag gesendet';}
function IPS_VariableExists(int $id):bool{return $id===201;}
function IPS_GetObject(int $id):array{return ['ObjectParentID'=>101,'ObjectIdent'=>'Akku'];}
function GetValue(int $id):int{return 78;}
function expect(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function robot(int $id,string $title,array $aliases=[]):array{
    return ['title'=>$title,'synonyms'=>$title,'kiEnabled'=>true,'kiReadOnly'=>false,'ai'=>[
        'type'=>'robot','version'=>1,'source'=>['instanceId'=>$id],'review'=>['status'=>'confirmed'],
        'robotControl'=>['instanceId'=>$id,'actions'=>['start'=>true,'pause'=>true,'stop'=>true,'home'=>true],
            'aliases'=>$aliases,'outdoorStartConfirmed'=>false]]];
}
function catalog(array $entries):array{return ['rooms'=>['buero'=>['display'=>'Büro','domains'=>['devices'=>['roboter'=>$entries]]]]];}
$mova=robot(101,'Mova',['start'=>['unten Staubsaugen','Moba']]);
$roborock=robot(102,'Roborock');
$worx=robot(103,'Worx');
$cat=catalog(['mova'=>$mova,'robo'=>$roborock,'worx'=>$worx]);
$run=static fn($t,$enabled=true,$question=false)=>IAHRoomsCatalogDeviceActions::voice($cat,$t,$enabled,$question);
expect($run('Starte Mova')['status']==='Gesendet','explicit start');
expect($run('Befehl Roborock stoppen')['status']==='Gesendet','suffix stop');
expect($run('unten Staubsaugen')['status']==='Gesendet','explicit saved alias');
expect($run('Moba')['status']==='Gesendet','explicit saved short alias');
expect($run('Pausiere Mova')['status']==='Prüfen','provider failure must not report sent');
$n=count($GLOBALS['calls']);
expect($run('Starte Mähroboter')['status']==='Gesperrt','outdoor safety');
expect($run('Starte Mova',false)['status']==='Gesperrt','global disabled');
expect($run('Starte Mova',true,true)===null,'question never writes');
expect($run('Starte Roboter')['status']==='Prüfen','ambiguous');
expect($run('Starte Mova und Roborock')['status']==='Prüfen','multiple devices rejected');
expect($run('Mova')['status']==='Prüfen','bare name no movement unless separately configured');
expect(count($GLOBALS['calls'])===$n,'blocked cases made no calls');
$readOnly=$mova;$readOnly['kiReadOnly']=true;
expect(IAHRoomsCatalogDeviceActions::voice(catalog(['mova'=>$readOnly]),'Start Mova',true)['status']==='Gesperrt','read-only');
$mismatch=$mova;$mismatch['ai']['source']['instanceId']=104;
expect(IAHRoomsCatalogDeviceActions::voice(catalog(['mova'=>$mismatch]),'Starte Mova',true)['status']==='Gesperrt','wrong module');
$unreviewed=$mova;$unreviewed['ai']['review']['status']='pending';
expect(IAHRoomsCatalogDeviceActions::voice(catalog(['mova'=>$unreviewed]),'Starte Mova',true)['status']==='Gesperrt','review gate');
$mova['ai']['additionalReads']=[['id'=>201,'label'=>'Akkustand','parent'=>101,'ident'=>'Akku']];
expect(str_contains(IAHRoomsCatalogDeviceActions::voice(catalog(['mova'=>$mova]),'Wie ist Akkustand von Mova?',false,true)['answer'],'78'),'explicit named read');
expect(count($GLOBALS['calls'])===$n,'read never writes');
$named=['NAMED:1'=>['title'=>'Abend','aliases'=>['Feierabend'],'refs'=>['a'],'targets'=>['a'=>['position'=>50]]]];
expect(IJSBlindSpeech::parse('aktiviere die Jalousienszene Abends',[],$named)['scene']==='run','Abend plural');
expect(IJSBlindSpeech::parse('Jalousienszene Feierabend',[],$named)['scene']==='run','custom scene alias');
$named['NAMED:2']=['title'=>'Abends','refs'=>['b'],'targets'=>['b'=>['position'=>20]]];
expect(IJSBlindSpeech::parse('Jalousienszene Abend',[],$named)['kind']==='error','ambiguous alias no movement');
echo "Build 123 capability tests OK\n";
