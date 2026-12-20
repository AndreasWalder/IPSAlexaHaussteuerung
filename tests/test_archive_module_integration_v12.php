<?php
declare(strict_types=1);

require __DIR__.'/../IPSAlexaHaussteuerung/src/HouseQuestionContext.php';
require __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/ArchiveHistoryEngine.php';
require __DIR__.'/../IPSAlexaHaussteuerung/src/HomeDiagnosticsVoice.php';
require __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/Ups.php';
require __DIR__.'/../RoomsCatalogConfigurator/libs/DeviceTypeRegistry.php';
function ck12(bool $test,string $message):void {if(!$test)throw new RuntimeException($message);}
function IPS_InstanceExists(int $id):bool{return $id===1;}
function IPS_GetInstance(int $id):array{return ['ModuleInfo'=>['ModuleID'=>'{43192F0B-135B-4CE7-A0A7-1475603F3060}']];}
function IPS_VariableExists(int $id):bool{return $id>0;}
function IPS_GetVariable(int $id):array{return ['VariableType'=>0];}
function AC_GetAggregationVariables(int $id,bool $db):array{return array_map(static fn($v)=>['VariableID'=>$v,'AggregationActive'=>true], [2,3,4,5]);}
function AC_GetLoggedValues(int $archive,int $id,int $start,int $end,int $limit):array{
    $rows=array_values(array_filter($GLOBALS['archive12'][$id]??[],static fn($r)=>$r['TimeStamp']>=$start&&$r['TimeStamp']<=$end));
    usort($rows,static fn($a,$b)=>$b['TimeStamp']<=>$a['TimeStamp']);return array_slice($rows,0,$limit);
}
function AC_GetAggregatedValues(int $archive,int $id,int $level,int $start,int $end,int $limit):array{
    return [['TimeStamp'=>$start,'Min'=>$id===4?-9:20,'Max'=>$id===4?30:24,'Avg'=>22]];
}
function iah_rc_find(array $devices,array $filters):array{
    return array_values(array_filter($devices,static function($d)use($filters){
        foreach($filters as $k=>$v)if(($d[$k]??'')!==$v)return false;
        return true;
    }));
}
function dev12(int $id,string $name,string $type,string $role,string $room='wohnzimmer',string $domain='licht',string $group='switches'):array{
    return ['id'=>(string)$id,'name'=>$name,'roomKey'=>$room,'room'=>'Wohnzimmer','floor'=>'EG','domain'=>$domain,'group'=>$group,
        'type'=>$type,'reads'=>[$role=>$id],'typed'=>true,'stateMapping'=>[]];
}
$room=['type'=>'room','name'=>'Wohnzimmer','rooms'=>['wohnzimmer']];
$p=iah_archive_local_plan('In welchem Raum war es gestern am kältesten?',null);
ck12($p['roomTemperature']&&$p['statistic']==='min','room minimum plan');
$month=iah_archive_local_plan('Welcher Raum hat diesen Monate höchste Temperatur?',null);
ck12($month['period']==='this_month'&&$month['statistic']==='max','ASR month plan');
$light=iah_archive_local_plan('Wie lang war das Licht im Wohnzimmer gestern eingeschaltet?',$room);
ck12($light['roomLighting']&&$light['operation']==='duration_active','room lighting duration');
$follow=IAHHouseQuestionContext::lightHistoryFollowUp('Wie oft wurde es heute eingeschaltet?','Wie lang war das Licht im Wohnzimmer gestern eingeschaltet?');
ck12($follow!==null&&iah_archive_local_plan($follow,$room)['operation']==='count_active','pronoun history follow-up');
ck12(IAHHouseQuestionContext::lightHistoryFollowUp('Wie oft wurde es heute eingeschaltet?','Wie warm war es gestern?')===null,'no unrelated inference');
ck12(iah_archive_local_plan('Schalte das Licht ein',$room)===null,'no command interception');
ck12(iah_archive_local_plan('Wie warm ist es heute im Wohnzimmer?',$room)===null,'current temperature retains existing reader');
ck12(iah_archive_local_plan('Wie lange war das Licht vorne im Wohnzimmer gestern eingeschaltet?',$room)===null,'named light not aggregated as room');
$devices=[dev12(2,'Raumtemperatur','heating','temperature','wohnzimmer','heizung','heizung'),
    dev12(4,'Solarheizung Kollektor Dach Ost','sensor','temperature','','heizung','archiv')];
$result=iah_archive_query($devices,$p,'gestern',1);
ck12($result['queriedVariables']===1&&$result['devices'][0]['range']['min']===20.0,'no technical temperature in room extrema');
ck12(!str_contains(iah_archive_safe_answer($result)['answer'],'Solarheizung'),'no solar in answer');
[$start,$end]=iah_archive_period('yesterday');
$GLOBALS['archive12']=[
    2=>[['TimeStamp'=>$start-1,'Value'=>false],['TimeStamp'=>$start+60,'Value'=>true],['TimeStamp'=>$start+180,'Value'=>false]],
    3=>[['TimeStamp'=>$start-1,'Value'=>false],['TimeStamp'=>$start+120,'Value'=>true],['TimeStamp'=>$start+240,'Value'=>false]]
];
$lights=[dev12(2,'Lampe A','light','power'),dev12(3,'Lampe B','dimmer','power')];
$result=iah_archive_query($lights,$light,'gestern',1);
ck12($result['roomActivity']['seconds']===180&&$result['roomActivity']['starts']===1&&!$result['partial'],'parallel lighting union');
ck12(str_contains(iah_archive_safe_answer($result)['answer'],'0 h 3 min'),'voice reports room time not arbitrary first lamp');
$countArgs=$light;$countArgs['operation']='count_active';
$result=iah_archive_query($lights,$countArgs,'gestern',1);
ck12(str_contains(iah_archive_safe_answer($result)['answer'],'1 Einschaltphase ('),'count union');
$lights[]=dev12(6,'Unarchiviertes Licht','light','power');
$result=iah_archive_query($lights,$countArgs,'gestern',1);
ck12($result['partial']&&str_contains(iah_archive_safe_answer($result)['answer'],'nicht vollständig belegbar'),'no exact count with missing lamp');
$ups=iah_archive_local_plan('Wie oft gab es diesen Monat einen Stromausfall?',null);
ck12($ups['powerFailure']&&$ups['name']==='USV Netzausfall','exact power-failure intent');
$result=iah_archive_query([dev12(6,'USV Netzausfall','switch','alarm','','usv','archiv')],$ups,'diesen Monat',1);
ck12(str_contains(iah_archive_safe_answer($result)['answer'],'UtilityFail'),'explicit missing feedback diagnostic');
// UtilityFail exists, but the selected month has no known start state.
[$monthStart,$monthEnd]=iah_archive_period('this_month');
$GLOBALS['archive12'][5]=[['TimeStamp'=>$monthStart+60,'Value'=>false]];
$upsDevice=dev12(5,'USV Netzausfall','switch','alarm','','usv','archiv');
$result=iah_archive_query([$upsDevice],$ups,'diesen Monat',1);
$answer=iah_archive_safe_answer($result);
ck12($result['partial']&&str_contains($answer['answer'],'kein USV-Netzausfall belegt')
    &&!str_contains($answer['answer'],'mindestens 0')&&$answer['dataStatus']==='partial','partial zero outage is not a known count');
ck12(str_contains($answer['displayRows'][0]['value'],'Archiv unvollständig'),'partial zero display is not a count');
$GLOBALS['archive12'][5][]=['TimeStamp'=>$monthStart+120,'Value'=>true];
$result=iah_archive_query([$upsDevice],$ups,'diesen Monat',1);
ck12(str_contains(iah_archive_safe_answer($result)['answer'],'mindestens 1 protokollierter USV-Netzausfall'),'partial positive lower bound');
$GLOBALS['archive12'][5]=[['TimeStamp'=>$monthStart+60,'Value'=>false]];
$last=iah_archive_local_plan('Wann war der letzte Stromausfall?',null);
$result=iah_archive_query([$upsDevice],$last,'Wann war der letzte Stromausfall?',1);
ck12(str_contains(iah_archive_safe_answer($result)['answer'],'außerhalb der Aufzeichnung'),'no outage claimed outside recording');
ck12(IAHUps::topic('Wie geht es mit meiner u. s. a. station')==='status','observed USV ASR alias');
ck12(IAHUps::topic('Wie geht es den USA?')===null,'no country alias');
ck12(IAHHouseQuestionContext::incompleteReportQuestion('Was meldet die?'),'truncated utterance');
ck12(!IAHHouseQuestionContext::incompleteReportQuestion('Was meldet die Heizung?'),'complete utterance');
ck12(IAHHomeDiagnosticsVoice::kind('Was meldet die Allergie für Lichtsteuerung?')==='lighting','observed lighting ASR alias');
ck12(IAHHomeDiagnosticsVoice::kind('Was meldet die Lichtsteuerung?')==='lighting','short light analysis question');
ck12(IAHHomeDiagnosticsVoice::kind('Schalte die Lichtsteuerung ein')===null,'no action interception');
function IPS_GetInstanceListByModuleID(string $id):array{return [1];}
function IPS_GetObjectIDByIdent(string $ident,int $instance):int{return $ident==='DiagnosticReport'?2:0;}
function GetValue(int $id):string{return json_encode(['SchemaVersion'=>1,'Module'=>'IPSAdaptiveHeating','ModuleVersion'=>'0.22',
    'GeneratedAt'=>date(DATE_ATOM),'WriteEnabled'=>false,
    'Summary'=>['AnalyzedRooms'=>15,'PrioritizedIssueCount'=>2,'ReturnSensorState'=>'KnownInvalidSource'],
    'Analysis'=>['RoomComfortSummary'=>['AboveHalfK'=>5,'BelowHalfK'=>2]]]);}
function IHD_GetVoiceSummary(int $instance,int $catalog):string{return json_encode(['at'=>time(),'count'=>83,'findings'=>35,
    'rooms'=>['wo'=>['name'=>'Wohnzimmer','count'=>3,'findings'=>1,'codes'=>[],'lighting'=>['would_on'=>1]]],
    'coverage'=>['knx'=>'filtered','knxGap'=>false],'lighting'=>['would_on'=>2]]);}
$heat=IAHHomeDiagnosticsVoice::answer('Was meldet die adaptive Heizungsanalyse?',1);
ck12(str_contains($heat['answer'],'15 Räume')&&str_contains($heat['answer'],'Kein nutzbarer'),'heating summary from fresh report');
$lighting=IAHHomeDiagnosticsVoice::answer('Was meldet die Lichtautomatik im Wohnzimmer?',1);
ck12(str_contains($lighting['answer'],'1 Einschaltvorschläge'),'lighting scope');
$aliasLighting=IAHHomeDiagnosticsVoice::answer('Was meldet die Allergie für Lichtsteuerung?',1);
ck12($aliasLighting['dataStatus']==='observed'&&str_contains($aliasLighting['answer'],'Analysemodus'),'ASR alias reads the actual summary');
ck12(IAHHomeDiagnosticsVoice::answer('Heizung einschalten',1)===null,'no diagnostic switching');
echo "Archive and module integration V12 passed.\n";
