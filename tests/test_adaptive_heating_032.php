<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/HeatingSystemQuery.php';
date_default_timezone_set('Europe/Vienna');
function check(bool $c,string $why):void {if(!$c)throw new RuntimeException($why);}
function IPS_GetInstanceListByModuleID(string $id):array{return [100];}
function IPS_GetChildrenIDs(int $id):array{return [101,102];}
function IPS_VariableExists(int $id):bool{return isset($GLOBALS['data'][$id]);}
function IPS_GetObject(int $id):array{return ['ParentID'=>100,'ObjectIdent'=>$id===101?'AFDStatus':'PlantSchemaData'];}
function IPS_GetVariable(int $id):array{return ['VariableType'=>3];}
function GetValue(int $id):string{return json_encode($GLOBALS['data'][$id]);}
function RequestAction(...$a):void{throw new RuntimeException('external write');}
$now=time();$archive=['WriteEnabled'=>false,'End'=>$now-20,'ObservedStarts'=>1,'LastIgnition'=>$now-300,'PartialObservationCount'=>3,
 'Day'=>['Start'=>strtotime('today'),'End'=>$now-20,'ObservedStarts'=>1,'CoveragePercent'=>30],
 'Week'=>['Start'=>strtotime('monday this week midnight'),'End'=>$now-20,'ObservedStarts'=>2,'CoveragePercent'=>20],
 'Month'=>['Start'=>strtotime('first day of this month midnight'),'End'=>$now-20,'ObservedStarts'=>5,'CoveragePercent'=>12]];
$GLOBALS['data']=[101=>['Schema'=>1,'WriteEnabled'=>false,'At'=>$now,'ReceivedAt'=>$now,'SampleAt'=>$now-10,'Valid'=>true,'Meta'=>['pollIntervalSeconds'=>60],
 'Measurements'=>['fireRoomTemperature'=>120,'burnOffState'=>'Abbrand'],'History'=>['LastIgnition'=>$now-600,'ObservedIgnitionsToday'=>1],'ArchiveHistory'=>$archive],
 102=>['At'=>date(DATE_ATOM),'WriteEnabled'=>false,'ControlStudy'=>['FloorTargetC'=>38.1,'MasterTargetC'=>10,'Settings'=>['HeatingSendTarget'=>['LiveValue'=>0]],'TargetGapObserved'=>true],
 'InstallationLive'=>['S4C'=>37,'STBLabelC'=>50],'Signals'=>['m2_position'=>['Fresh'=>true,'Value'=>64]]]];
$catalog=['dataSources'=>['heating_system'=>['provider'=>'ObjectTreeHeating','domain'=>'heizung','kiEnabled'=>true]]];
$q=static fn($t)=>IAHHeatingSystemQuery::query($catalog,$t);
check(str_contains($q('Wie oft habe ich diese Woche den Kachelofen eingeheizt?')['answer'],'Archivstarts: 2'),'week archive');
check(str_contains($q('Wie viele Teilbeobachtungen hat der Kachelofen?')['answer'],'keine zusätzlichen Heizstarts'),'partial fragment');
check(str_contains($q('Wann habe ich den Kachelofen zuletzt eingeheizt?')['answer'],date('d.m.Y H:i',$now-300)),'newer archive start');
check(str_contains($q('Wie hoch ist der Sollwert im Führungsregelkreis?')['answer'],'10,0 °C'),'master target');
check(str_contains($q('Wie ist der STB Status?')['answer'],'kein physischer Auslösenachweis'),'STB safe claim');
check(str_contains($q('Wie steht der Mischer?')['answer'],'64,0 %'),'estimated motion');
check(IAHHeatingSystemQuery::topic('Schalte den Mischer ein')===null,'no control route');
check(str_contains(IAHHeatingSystemQuery::query([], 'Wie ist der STB Status?')['answer'],'keine lesbare'),'catalog permission');
$GLOBALS['data'][102]['At']=date(DATE_ATOM,$now-180);
check(str_contains($q('Wie ist der STB Status?')['answer'],'nicht verfügbar'),'stale schema');
echo "PASS v0.32 adaptive diagnostics and archive voice/visual, authorization and stale values\n";
