<?php
declare(strict_types=1);
function IPS_GetInstanceListByModuleID($id){return [10];}
function AC_GetAggregationVariables($id,$db){return $GLOBALS['rows'];}
function AC_GetLoggingStatus($archive,$id){return $GLOBALS['active'];}
function AC_GetLoggedValues(...$args){throw new RuntimeException('Raw archive query must not happen');}
require_once __DIR__.'/../libs/LightCleanup113.php';
function ensure119($ok){if(!$ok)throw new RuntimeException('Archive check failed');}
$GLOBALS['rows']=[];$GLOBALS['active']=false;
ensure119(IAHLightCleanup113::archiveProblems(42,IAHLightCleanup113::archiveInventory())===[]);
$GLOBALS['rows']=[['VariableID'=>42,'RecordCount'=>3,'AggregationActive'=>false]];
ensure119(count(IAHLightCleanup113::archiveProblems(42,IAHLightCleanup113::archiveInventory()))===1);
$GLOBALS['rows']=[['VariableID'=>42,'RecordCount'=>0,'AggregationActive'=>false]];
ensure119(IAHLightCleanup113::archiveProblems(42,IAHLightCleanup113::archiveInventory())===[]);
$GLOBALS['active']=true;
ensure119(count(IAHLightCleanup113::archiveProblems(42,IAHLightCleanup113::archiveInventory()))===1);
$GLOBALS['active']=false;$GLOBALS['rows']=[['VariableID'=>42]];
ensure119(count(IAHLightCleanup113::archiveProblems(42,IAHLightCleanup113::archiveInventory()))===1);
$GLOBALS['rows']=false;
ensure119(count(IAHLightCleanup113::archiveProblems(42,IAHLightCleanup113::archiveInventory()))===1);
echo "Build119 archive guards passed.\n";
