<?php
// The runtime mock already has the transferred channel table, actions, events and active links.
function IPS_GetObjectList(){return array_keys($GLOBALS['fixtureObjects']);}
function IPS_ObjectExists($id){return isset($GLOBALS['fixtureObjects'][$id]);}
function IPS_GetScriptTimer($id){return 0;}
function IPS_GetScript($id){return ['ScriptType'=>0,'ScriptFile'=>$id.'.ips.php'];}
function IPS_GetReferenceList($id){return [];}
function IPS_GetKernelDir(){return $GLOBALS['fixtureDir'];}
function IPS_DeleteLink($id){
    if(($GLOBALS['failLink']??0)===$id)return false;
    unset($GLOBALS['fixtureObjects'][$id],$GLOBALS['targets'][$id]);return true;
}
function IPS_DeleteScript($id,$file){unset($GLOBALS['fixtureObjects'][$id]);return true;}
function IPS_DeleteEvent($id){unset($GLOBALS['fixtureObjects'][$id]);return true;}
function IPS_DeleteInstance($id){
    foreach(IPS_GetChildrenIDs($id) as $child)unset($GLOBALS['fixtureObjects'][$child]);
    unset($GLOBALS['fixtureObjects'][$id]);return true;
}

$save=[$officeParents,$vals,$oldIdent,$targets,$updated,$cfgs];
$fixtureDir=sys_get_temp_dir().'/blind-check-'.bin2hex(random_bytes(5));
mkdir($fixtureDir,0700);
$fixtureObjects=(new ReflectionMethod(IPSJalousieSteuerung::class,'retiredObjects'))->invoke(null);
foreach($fixtureObjects as $id=>[$type,$parent,$wanted]){
    if($parent)$officeParents[$id]=$parent;
    if($type===6)$targets[$id]=$wanted;
    if($type===2){$oldIdent[$id]=$wanted;$vals[$id]??='';$updated[$id]??=time();}
}
foreach($constants['HOUSE_CHANNELS'] as $input=>$spec)$fixtureObjects[$input]=[2,$spec[1],null];
foreach($controls as $ctrl)$vals[$ctrl]=0;
$targets[14505]=59828;$targets[21716]=54819;$officeParents[14505]=$officeParents[21716]=17858;
$clean=clone $module;
$beforeCleanup=$calls;
$fixtureObjects[901234]=[6,0,null];$targets[901234]=40042;
$msg=$clean->CleanLegacy('preview','');
$review=json_decode($clean->GetBuffer('CleanupPreview'),true);
runtimeCheck(!empty($review['issues'])&&str_contains($review['issues'][0],'901234'),'third-party link blocks deletion '.$msg);
runtimeCheck(str_contains($clean->CleanLegacy('commit',$review['token']),'Abgebrochen'),'blocked confirmation');
unset($fixtureObjects[901234],$targets[901234]);
$msg=$clean->CleanLegacy('preview','');
$review=json_decode($clean->GetBuffer('CleanupPreview'),true);
runtimeCheck($review['count']===316&&!$review['issues'],'complete preview '.$msg);
runtimeCheck(str_contains($clean->CleanLegacy('commit','wrong'),'Abgebrochen')&&!$clean->attrs['CleanupState'],'reject stale token');
$clean->CleanLegacy('preview','');
$failLink=10752;
$msg=$clean->CleanLegacy('commit',json_decode($clean->GetBuffer('CleanupPreview'),true)['token']);
runtimeCheck($clean->attrs['CleanupState']==='migrating'&&is_file($clean->attrs['CleanupArchive']),'verified backup before interruption '.$msg);
$failLink=0;
$msg=$clean->CleanLegacy('preview','');
$review=json_decode($clean->GetBuffer('CleanupPreview'),true);
runtimeCheck($review&&!$review['issues'],'safe resume preview '.$msg);
$msg=$clean->CleanLegacy('commit',$review['token']);
runtimeCheck($clean->attrs['CleanupState']==='done'&&count($fixtureObjects)===26,'cleanup leaves inputs '.$msg);
runtimeCheck($calls===$beforeCleanup&&str_contains($clean->HouseTransfer('restore'),'gesperrt'),'no movement or legacy restore');
runtimeCheck(count(json_decode($clean->VisualRoutes(500),true))===26,'26 controls after cleanup');
runtimeCheck(!array_filter(array_column(json_decode($clean->PlanScene('ALL','close'),true)['plan'],'blockers')),'motion guards independent of deleted controllers');
runtimeCheck(!str_contains($clean->GetConfigurationForm(),'Gesamte Hausübernahme zurücknehmen'),'hide obsolete handover');
unlink($clean->attrs['CleanupArchive']);rmdir($fixtureDir.'/JalousieBackups');rmdir($fixtureDir);
unset($fixtureObjects);
[$officeParents,$vals,$oldIdent,$targets,$updated,$cfgs]=$save;
