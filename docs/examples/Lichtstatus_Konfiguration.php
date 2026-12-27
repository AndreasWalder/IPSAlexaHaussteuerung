<?php
declare(strict_types=1);

/**
 * Einmaliges EDIT-Setup für das Haus, nach Update auf Build 40+.
 * Keine Geräteaktionen, keine KNX-Telegramme, keine PROD-Übernahme.
 * true = EDIT speichern, false = Vorschau.
 * Für Wohnzimmer zuerst eine freie DPT 1.011 Status-GA in ETS anlegen
 * und den KNX-Status in Symcon importieren. 1/4/64 war im vorliegenden
 * ETS-Projekt frei; die aktuelle ETS-Zuordnung nochmals prüfen!
 */
$apply = true;
$wohnzimmerGA = '1/4/64';
$wohnzimmerETSBestatigt = false; // erst nach Prüfung/Programmierung des neuen Glastaster-Statusobjekts true setzen.

$ids = IPS_GetInstanceListByModuleID('{0AD6D448-0E89-4F15-AC66-2B6698E5AA60}');
if(count($ids)!==1) throw new RuntimeException('RoomsCatalog-Konfigurator nicht eindeutig.');

$officeStatus = 38 * 1000 + 988;
$officeCommand = 39 * 1000 + 641;
$officeDimmer = 47 * 1000 + 227;
$officeSources = [14 * 1000 + 141, 47 * 1000 + 188, 22 * 1000 + 717];
$saunaStatus = 39 * 1000 + 357;
$saunaOldBrightness = 48 * 1000 + 506;
$saunaCommand = 28 * 1000 + 209;
$saunaValue = 50 * 1000 + 744;
$keyboardStatus = 35 * 1000 + 334;
$keyboardCommand = 24 * 1000 + 753;
$livingSources = [55 * 1000 + 702, 36 * 1000 + 213, 23 * 1000 + 380, 38 * 1000 + 930, 56 * 1000 + 851, $keyboardStatus];

// Protect against stale object IDs after ETS import. This checks live Symcon configuration,
// not the physical ETS associations; those must be confirmed before enabling KNX publication.
$expected = [
    $officeStatus=>'1/4/32',$officeCommand=>'1/1/41',$officeDimmer=>'1/3/5',
    $officeSources[0]=>'1/4/33',$officeSources[1]=>'1/4/34',$officeSources[2]=>'1/4/35',
    $saunaCommand=>'1/1/0',$saunaValue=>'1/3/0',$saunaStatus=>'1/4/0',$saunaOldBrightness=>'1/4/0',
    $keyboardStatus=>'1/4/41',$keyboardCommand=>'1/1/56',
    $livingSources[0]=>'1/4/42',$livingSources[1]=>'1/4/37',$livingSources[2]=>'1/4/38',
    $livingSources[3]=>'1/4/40',$livingSources[4]=>'1/4/39'
];
foreach($expected as $variable=>$ga) {
    if(!IPS_VariableExists($variable))throw new RuntimeException('Fehlende Quellvariable #'.$variable);
    $cfg=json_decode(IPS_GetConfiguration(IPS_GetParent($variable)),true);
    $a=$cfg['Address1']??$cfg['GroupAddress1']??null;
    $b=$cfg['Address2']??$cfg['GroupAddress2']??null;
    $c=$cfg['Address3']??$cfg['GroupAddress3']??null;
    if(implode('/',[$a,$b,$c])!==$ga)throw new RuntimeException('Geänderte GA bei #'.$variable.'; bitte prüfen.');
}

$patches = [
    [
        'commandId'=>$officeCommand,'expectedStatusId'=>$officeStatus,
        'rule'=>['statusMode'=>'all_on','statusSources'=>implode(',', $officeSources),'statusOutputId'=>$officeStatus,'statusPublishGA'=>'1/4/32']
    ],
    [
        'commandId'=>$officeDimmer,'expectedStatusId'=>$officeDimmer,'readStatusId'=>$officeStatus,'linkCommandId'=>$officeCommand,
        'rule'=>[]
    ],
    [
        'commandId'=>$saunaCommand,'expectedStatusId'=>$saunaStatus,
        'rule'=>['statusMode'=>'brightness','statusSources'=>(string)$saunaValue,'statusThreshold'=>3,'statusSharedValue'=>true,'statusOutputId'=>$saunaStatus]
    ],
    [
        'commandId'=>$saunaValue,'expectedStatusId'=>$saunaOldBrightness,'readBrightnessId'=>$saunaValue,'readStatusId'=>$saunaStatus,'linkCommandId'=>$saunaCommand,
        'rule'=>['statusMode'=>'brightness','statusSources'=>(string)$saunaValue,'statusThreshold'=>3,'statusSharedValue'=>true]
    ],
    [
        'commandId'=>$keyboardCommand,'expectedStatusId'=>$keyboardStatus,
        'rule'=>['statusCommandReliable'=>false]
    ]
];

// Do not create or use a command address. Add a read-only RoomsCatalog status
// entry only after a matching, dedicated status instance has been imported.
$matches=[];
foreach($wohnzimmerETSBestatigt ? IPS_GetInstanceListByModuleID('{F3058AB2-AFDC-4479-A053-5F4599DF6F5B}') : [] as $instance) {
    $cfg=json_decode(IPS_GetConfiguration($instance),true);
    if(!is_array($cfg)||!isset($cfg['Address1'],$cfg['Address2'],$cfg['Address3']))continue;
    if(implode('/',[$cfg['Address1'],$cfg['Address2'],$cfg['Address3']])!==$wohnzimmerGA)continue;
    if((int)($cfg['Dimension']??-1)!==11||($cfg['CapabilityWrite']??false)!==true)throw new RuntimeException('Wohnzimmer-Status muss DPT 1.011 mit Schreiben sein.');
    if(trim(IPS_GetName($instance))!=='EG Wohnzimmer Deckenlicht alle Status')throw new RuntimeException('Wohnzimmer-Statusinstanz muss eindeutig EG Wohnzimmer Deckenlicht alle Status heißen.');
    $variable=IPS_GetObjectIDByIdent('Value',$instance);
    if($variable<=0||!IPS_VariableExists($variable)||IPS_GetVariable($variable)['VariableType']!==0)throw new RuntimeException('Wohnzimmer-Statusvariable fehlt.');
    $matches[]=$variable;
}
if(count($matches)>1)throw new RuntimeException('Wohnzimmer-Status-GA nicht eindeutig.');
if(count($matches)===1) {
    $livingStatus=$matches[0];
    $patches[]=[
        'addStatus'=>['room'=>'wohnzimmer','key'=>'decke_alle_status','title'=>'Wohnzimmer Deckenlicht alle','statusId'=>$livingStatus],
        'rule'=>['statusMode'=>'all_on','statusSources'=>implode(',',$livingSources),'statusOutputId'=>$livingStatus,'statusPublishGA'=>$wohnzimmerGA]
    ];
} else {
    echo "Wohnzimmer: separate Status-GA noch nicht bestätigt/importiert; Büro, Sauna und Keyboard werden unabhängig vorbereitet. Skript nach Import erneut ausführen.\n";
}

RCC_ConfigureLightingStatusBatch($ids[0],json_encode($patches,JSON_THROW_ON_ERROR),$apply);
