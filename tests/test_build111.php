<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/WidgetManager.php';

set_error_handler(static function(int $severity,string $message,string $file,int $line):never {
    throw new ErrorException($message,0,$severity,$file,$line);
});

function check111(bool $ok,string $label):void {
    if(!$ok)throw new RuntimeException($label);
}
// Never call the real Symcon interface in these regression tests.
$hallCalls=0;
function IPS_GetInstanceListByModuleID(string $id):array {return [1];}
function ILS_HallPresentation110(int $id):string {global $hallCalls;++$hallCalls;return 'AUS';}

$now=time();
$entry=['floor'=>'OG','position'=>42,'reviewed'=>true,'ids'=>['positionFeedback'=>11]];
$report=['items'=>[$entry,['floor'=>'EG','position'=>20,'reviewed'=>true,'ids'=>['positionFeedback'=>12]]]];
check111(IAHWidgetManager::controllerSummary([], 'OG')==='Status nicht aktuell','missing controller report');
check111(IAHWidgetManager::controllerSummary(['items'=>[]], 'OG')==='Keine Rückmeldung','empty controller report');
check111(IAHWidgetManager::controllerSummary($report,'OG')==='42 % Ø Position','OG blind summary');
check111(IAHWidgetManager::controllerSummary($report,'EG')==='20 % Ø Position','EG blind summary');
check111(IAHWidgetManager::controllerSummary($report,'ALL')==='31 % Ø Position','whole house blinds');
check111(IAHWidgetManager::controllerSummary($report,'KG')==='Keine Rückmeldung','floor without blinds');
$entry['issues']=['position_feedback_unverified'];
check111(IAHWidgetManager::controllerSummary(['items'=>[$entry]],'OG')==='Status unbekannt','unknown feedback');
$entry=['floor'=>'OG','position'=>100,'closedPosition'=>100,'reviewed'=>true,'ids'=>['positionFeedback'=>11],
    'states'=>['positionFeedback'=>['updated'=>$now]]];
check111(IAHWidgetManager::controllerSummary(['items'=>[$entry]],'OG')==='Vollständig geschlossen','closed label preserved');
check111($hallCalls===0,'blind controller never evaluates WLED');

$ids=['blinds'=>[1=>'OG'],'lights'=>[2=>'OG',3=>'EG']];
$read=static fn(int $id)=>match($id){1=>50,2=>true,3=>false,default=>null};
check111(IAHWidgetManager::summary($ids,'blinds','OG',$read)==='50 % Ø Position','fallback blind summary');
check111(IAHWidgetManager::summary($ids,'lights','EG',$read)==='0/1 an','EG light summary without hall');
check111($hallCalls===0,'no Hall query for blinds or EG lights');
check111(IAHWidgetManager::summary($ids,'lights','OG',$read)==='1/1 an · WLED Gang: AUS','OG lights with Hall');
check111(IAHWidgetManager::summary($ids,'lights','ALL',$read)==='1/2 an · WLED Gang: AUS','all lights with Hall');
check111(IAHWidgetManager::summary([],'lights','OG',$read)==='Keine Rückmeldung · WLED Gang: AUS','Hall retained without other feedback');
check111($hallCalls===3,'only relevant light summaries call Hall');
$rows=IAHWidgetManager::rows('lights',$ids,[],[],false,$read);
check111(count($rows)===4&&$rows[0]['status']==='1/1 an · WLED Gang: AUS'&&$rows[3]['status']==='1/2 an · WLED Gang: AUS','light widget rows');
check111($rows[0]['action0']===false&&$rows[3]['action1']===false,'read-only state never authorizes switching');
restore_error_handler();
echo "Build111 widget controller and light summaries: no warnings, WLED only for light widgets.\n";
