<?php
declare(strict_types=1);

// Exercise the real installer without building the unrelated module UI.
class IPSModule {}
function IPS_GetObjectIDByIdent(string $ident,int $parent): int { return 700; }
function IPS_SetScriptContent(int $id,string $source): void { $GLOBALS['doorGenerated']=$source; }
function IPS_LogMessage(string $name,string $message): void { throw new RuntimeException($message); }
require_once __DIR__.'/../IPSAlexaHaussteuerung/module.php';
$module=new IPSAlexaHaussteuerung();
$file=__DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/KIHouseController.php';
(new ReflectionMethod($module,'ensureScriptTemplate'))->invoke($module,200,'KIHouseController','kiHouseControllerScript',$file);
$source=$GLOBALS['doorGenerated']??'';
if(!str_contains($source,'final class IAHDoorContactQuery')
    || str_contains($source,'// IAH_DOOR_CONTACT_QUERY_INSERT'))
    throw new RuntimeException('Door query helper was not embedded in the installed script.');
token_get_all($source,TOKEN_PARSE);
eval(substr($source,5));
if(!class_exists('IAHDoorContactQuery',false)||!function_exists('iah_rc_voice'))
    throw new RuntimeException('Installed script did not load the door query helper.');
echo "PASS: real installer embeds, parses and loads the door contact query.\n";
