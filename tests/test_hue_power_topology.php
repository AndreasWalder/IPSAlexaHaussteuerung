<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HomeDiagnosticsCore.php';
require_once __DIR__.'/../RoomsCatalogConfigurator/libs/LightingEditorTrait.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/HomeDiagnosticsVoice.php';
function ensureHue(bool $ok,string $label): void {if(!$ok) throw new RuntimeException($label);}
$objects=[
    11=>['parent'=>101,'type'=>0,'name'=>'Status'],12=>['parent'=>102,'type'=>0,'name'=>'Schalten'],
    21=>['parent'=>201,'type'=>0,'name'=>'Status'],22=>['parent'=>201,'type'=>1,'name'=>'Helligkeit'],23=>['parent'=>201,'type'=>1,'name'=>'Farbe'],
    24=>['parent'=>301,'type'=>3,'name'=>'Status','ident'=>'State'],31=>['parent'=>202,'type'=>0,'name'=>'Status'],
    32=>['parent'=>202,'type'=>1,'name'=>'Helligkeit'],33=>['parent'=>202,'type'=>1,'name'=>'Farbe'],34=>['parent'=>202,'type'=>0,'name'=>'Online'],
    41=>['parent'=>104,'type'=>0,'name'=>'Status'],42=>['parent'=>105,'type'=>0,'name'=>'Schalten'],51=>['parent'=>106,'type'=>0,'name'=>'Bewegung']
];
$modules=[101=>'KNX DPT 1',102=>'KNX DPT 1',104=>'KNX DPT 1',105=>'KNX DPT 1',106=>'KNX DPT 1',201=>'HUE Light',202=>'HUE Light',301=>'HUE Zigbee Connectivity'];
function IPS_VariableExists(int $id): bool {return isset($GLOBALS['objects'][$id]);}
function IPS_InstanceExists(int $id): bool {return isset($GLOBALS['modules'][$id]);}
function IPS_GetParent(int $id): int {return $GLOBALS['objects'][$id]['parent'];}
function IPS_GetVariable(int $id): array {return ['VariableType'=>$GLOBALS['objects'][$id]['type'],'VariableUpdated'=>time(),'VariableChanged'=>time(),'VariableAction'=>$GLOBALS['objects'][$id]['action']??0,'VariableCustomAction'=>0];}
function GetValue(int $id): mixed {return $GLOBALS['rawConnectivity'][$id]??$GLOBALS['values'][$id]??null;}
function IPS_GetName(int $id): string {return $GLOBALS['objects'][$id]['name']??('Instance '.$id);}
function IPS_GetObject(int $id): array {return ['ObjectIdent'=>$GLOBALS['objects'][$id]['ident']??''];}
function IPS_GetInstance(int $id): array {return ['ModuleInfo'=>['ModuleName'=>$GLOBALS['modules'][$id]],'ConnectionID'=>401];}
function IPS_GetChildrenIDs(int $id): array {return array_keys(array_filter($GLOBALS['objects'],static fn($o)=>$o['parent']===$id));}
function IPS_GetInstanceListByModuleID(string $id): array {return $id==='{88465699-1C57-429B-924A-CAA56F45762F}'?[301]:[7];}
function IPS_GetConfiguration(int $id): string {return json_encode(['DeviceID'=>in_array($id,[201,301],true)?'device-a':'device-b']);}
$now=time();
$values=[11=>false,12=>false,21=>true,22=>90,23=>0,24=>false,31=>true,32=>100,33=>0,34=>false,41=>false,42=>false,51=>true];
$changed=$now-100;$onlineAt=$now-90;
$read=static function(int $id)use(&$values,&$changed,&$onlineAt,&$now):array {
    if(!array_key_exists($id,$values)) return ['available'=>false];
    $t=match($id){11=>$changed,24,34=>$onlineAt,default=>$now-1};
    return ['available'=>true,'value'=>$values[$id],'updated'=>$t,'changed'=>$t];
};
$catalog=['kueche'=>['display'=>'Küche','domains'=>['licht'=>['switches'=>[
    'theke'=>['title'=>'Theke','state'=>11,'toggle'=>12,'lighting'=>['hueConsumers'=>'201:24,202','hueProfiles'=>'{"201":{"nightBrightness":12,"nightColor":"#AA4400"}}','enabled'=>true,'dayAllowed'=>true,'nightAllowed'=>true,'hueStartupSeconds'=>45,'dayStart'=>'23:59','nightStart'=>'00:00']],
    'other'=>['title'=>'Anrichte','state'=>41,'toggle'=>42]
]],'sensoren'=>['bewegung'=>['m'=>['title'=>'Bewegung','id'=>51]]]]]];
$rows=IAHLightingCatalog::rows($catalog);[$theke,$other,$motion]=array_keys($rows);
$catalog['kueche']['domains']['licht']['switches']['theke']['lighting']['motionRef']=$motion;
$rows=IAHLightingCatalog::rows($catalog);
$s=IAHHuePowerTopology::describe($rows)[$theke];
ensureHue($s['valid']&&count($s['devices'])===2,'two consumers on one supply');
ensureHue($s['devices'][0]['ids']['online']===24&&$s['devices'][1]['ids']['online']===34,'explicit connectivity and direct online');
$auto=$rows;$auto[$theke]['rule']['hueConsumers']='201,202';
ensureHue(IAHHuePowerTopology::describe($auto)[$theke]['devices'][0]['ids']['online']===24,'auto-match by same bridge and DeviceID');
$wrong=$rows;$wrong[$theke]['rule']['hueConsumers']='202:24';
ensureHue(!IAHHuePowerTopology::describe($wrong)[$theke]['valid'],'other Hue device connectivity rejected');
ensureHue(IAHLightingCatalog::isHueConnectivityVariable(24,IPS_GetVariable(24))&&IAHLightingCatalog::hueConnectivityValue('connected')===true
    &&IAHLightingCatalog::hueConnectivityValue('connectivity_issue')===false&&IAHLightingCatalog::hueConnectivityValue('secret')===null,'only allowlisted connectivity states');
$rawConnectivity=[24=>'connected',21=>'connected'];
ensureHue(IAHLightingCatalog::value(24)['value']===true&&IAHLightingCatalog::value(24)['connectivityState']==='connected','actual read normalizes known connectivity');
ensureHue(!IAHLightingCatalog::value(21)['available'],'other variable strings not accepted');
$rawConnectivity[24]='private arbitrary state';
ensureHue(!IAHLightingCatalog::value(24)['available'],'unexpected connectivity string not exported');
unset($rawConnectivity);


$o=IAHHuePowerTopology::observe($s,$read,$now);
ensureHue($o['counts']===['power_off'=>2],'offline while KNX OFF is normal even with cached Hue ON');
$report=IAHHomeDiagnosticsCore::inspect($rows,$read);
ensureHue(count($report['items'])===3&&isset($report['items'][0]['ids']['hue_201_status'])&&in_array(24,$report['variables'],true),'no extra catalog entries, observe consumer vars');
ensureHue(!in_array('hue_offline_powered',array_column($report['findings'],'code'),true),'no false offline finding');
$a=IAHAdaptiveLightingCore::evaluate($rows,$read,$now,[]);
ensureHue($a['deviceActions']===0&&$a['items'][0]['proposal']==='would_on'&&$a['items'][0]['huePlan']['steps'][0]['step']==='knx_on','only proposed supply on');
$plan=IAHHuePowerTopology::plan($o,'night',15,'#FFFFFF','Relax');
ensureHue(array_column($plan['steps'],'step')===['knx_on','confirm_knx_on','wait_for_hue_reachability','hue_settings_if_reachable','wait_for_hue_reachability','hue_settings_if_reachable'],'ordered hypothetical plan');
ensureHue($plan['steps'][3]['brightness']===12&&$plan['steps'][3]['color']==='#AA4400'&&$plan['steps'][5]['brightness']===15,'individual override and shared fallback');
$values[11]=true;$changed=$now-10;$onlineAt=$now-90;
ensureHue(IAHHuePowerTopology::observe($s,$read,$now)['state']==='starting','old reachability ignored during startup');
$changed=$now-100;$onlineAt=$now-10;
ensureHue(IAHHuePowerTopology::observe($s,$read,$now)['counts']===['offline_powered'=>2],'fresh offline after grace');
ensureHue(count(array_filter(IAHHomeDiagnosticsCore::inspect($rows,$read)['findings'],static fn($f)=>$f['code']==='hue_offline_powered'))===2,'two evidenced powered offline warnings');
$onlineAt=$now-200;
ensureHue(IAHHuePowerTopology::observe($s,$read,$now)['state']==='unknown_online','stale offline is not fault');
$onlineAt=$now-5;$values[24]=true;$values[34]=true;
ensureHue(IAHHuePowerTopology::observe($s,$read,$now)['state']==='online','reachability since power-up');
unset($s['devices'][0]['ids']['online']);
ensureHue(IAHHuePowerTopology::observe($s,$read,$now)['state']==='unknown_online','Hue status true is not online confirmation');
$duplicate=$rows;$duplicate[$other]['rule']['hueConsumers']='201';
$dup=IAHHuePowerTopology::describe($duplicate);
ensureHue(!$dup[$theke]['valid']&&!$dup[$other]['valid'],'duplicate power ownership blocked');
$bad=$rows;$bad[$theke]['rule']['hueConsumers']='201:21';
ensureHue(!IAHHuePowerTopology::describe($bad)[$theke]['valid'],'Hue switch state cannot serve as reachability');
$legacy=$rows;$legacy[$other]['ids']['brightness']=22;
$top=IAHHuePowerTopology::describe($legacy)[$theke];
ensureHue($top['valid']&&count($top['legacyMappings'])===1,'existing different mapping disclosed');
ensureHue(IAHHuePowerTopology::plan(IAHHuePowerTopology::observe($top,$read,$now),'night',15,'','')['state']==='blocked_review','no plan for conflicting legacy assignment');
$invalid=$rows;$invalid[$theke]['ids']['status']=12;
ensureHue(!IAHHuePowerTopology::describe($invalid)[$theke]['valid'],'shared command/status rejected');
$values[11]=false;
$clean=$catalog;unset($clean['kueche']['domains']['licht']['switches']['theke']['lighting']);
$scripts=[1=>IAHLightingCatalog::encode($clean),2=>IAHLightingCatalog::encode($clean)];
function IPS_ScriptExists(int $id): bool {return isset($GLOBALS['scripts'][$id]);}
function IPS_GetScriptContent(int $id): string {return $GLOBALS['scripts'][$id];}
function IPS_SetScriptContent(int $id,string $source): void {$GLOBALS['scripts'][$id]=$source;}
class HueEditorHost {
    use RCCLightingEditorTrait;
    public array $backups=[];
    public function ReadPropertyInteger(string $key): int {return $key==='RoomsCatalogEditScriptID'?2:1;}
    private function catalogBackupCurrentEdit(int $id,string $source,string $reason): int {$this->backups[]=$source;return 5;}
    private function reloadAllFromCatalog(): void {}
    private function RefreshVisibleLists(): void {}
    public function UpdateFormField(string $name,string $field,mixed $value): void {}
    public function formData(): array {return $this->lightingFormData();}
    public function panel(): array {return $this->lightingPanel();}
}
$editor=new HueEditorHost();$prod=$scripts[1];
ob_start();$editor->ConfigureHuePower(12,'201:24,202',45);$notice=ob_get_clean();
ensureHue(str_contains($notice,'EDIT gespeichert')&&$scripts[1]===$prod&&count($editor->backups)===1,'confirmed command config edits EDIT only: '.$notice);
[$formRows]=$editor->formData();
ensureHue($formRows[0]['hueConsumers']==='201:24,202'&&$formRows[1]['hueConsumers']==='','device-local fields not inherited');
ob_start();$editor->ConfigureHuePower(42,'201',45);$notice=ob_get_clean();
ensureHue(str_contains($notice,'mehrere Stromversorgungen')&&count($editor->backups)===1,'duplicate rejected before backup: '.$notice);
$row=$formRows[0];$row['inheritAll']=true;
ob_start();$editor->SaveLightingSettings(json_encode($row),false);ob_end_clean();
$cfg=IAHVoiceRuleLiteralReader::read($scripts[2]);
ensureHue($cfg['kueche']['domains']['licht']['switches']['theke']['lighting']['hueConsumers']==='201:24,202','reset does not erase wiring');
// Explicit correction of a misassigned Hue dimmer, existing switch untouched.
$modules[203]='HUE Grouped Light';
$objects[61]=['parent'=>203,'type'=>0,'name'=>'Status','ident'=>'on','action'=>203];
$objects[62]=['parent'=>203,'type'=>1,'name'=>'Helligkeit','ident'=>'brightness','action'=>203];
$objects[63]=['parent'=>203,'type'=>1,'name'=>'Farbe','ident'=>'color','action'=>203];
$fix=$catalog;
$fix['kueche']['domains']['licht']['switches']['theke']['entityId']='light.test_theke';
$fix['kueche']['domains']['licht']['switches']['theke']['synonyms']='theke, tresen';
$fix['kueche']['domains']['licht']['dimmers']['anrichte']=['title'=>'Anrichte','synonyms'=>'anrichte','entityId'=>'dim.test_wrong',
    'value'=>22,'set'=>22,'state'=>41,'kiEnabled'=>true,'kiReadOnly'=>true,'ai'=>['type'=>'dimmer','variables'=>['power'=>41,'status'=>41,'control'=>22,'brightness'=>22]]];
$fix['global']['custom']=['keep'=>123];
$scripts=[1=>IAHLightingCatalog::encode($fix),2=>IAHLightingCatalog::encode($fix)];
$fixProd=$scripts[1];$fixEdit=$scripts[2];$editor=new HueEditorHost();
ob_start();$editor->ConfigureHueGroupDimmer(12,203,22,41,'201:24,202',45,false);$notice=ob_get_clean();
ensureHue(str_contains($notice,'Vorschau')&&$scripts[2]===$fixEdit&&count($editor->backups)===0,'group dim preview: '.$notice);
ob_start();$editor->ConfigureHueGroupDimmer(12,203,22,41,'201:24,202',45,true);$notice=ob_get_clean();
ensureHue(str_contains($notice,'EDIT gespeichert')&&$scripts[1]===$fixProd&&count($editor->backups)===1,'group dim apply: '.$notice);
$fixed=IAHVoiceRuleLiteralReader::read($scripts[2]);$room=$fixed['kueche']['domains']['licht'];$d=$room['dimmers']['theke_hue_dimmen'];
ensureHue(!isset($room['dimmers']['anrichte'])&&$room['switches']['other']===$fix['kueche']['domains']['licht']['switches']['other'],'only erroneous dimmer removed, actual switch preserved');
ensureHue($d['value']===62&&$d['set']===62&&$d['state']===11&&$d['lighting']['statusFeedbackId']===61&&$d['lighting']['colorFeedbackId']===63,
    'shared Hue group brightness & logical status separate from KNX supply');
ensureHue($d['pairedSwitch']==='light.test_theke'&&$d['entityId']==='dim.test_theke'&&$d['hueGroupInstance']===203&&$d['kiReadOnly']===true&&$d['synonyms']==='theke, tresen','aliases, guard and permissions');
ensureHue($room['switches']['theke']['lighting']['hueProfiles']===$fix['kueche']['domains']['licht']['switches']['theke']['lighting']['hueProfiles']&&$fixed['global']===$fix['global'],'existing profiles and other settings retained');
$fixedRows=IAHLightingCatalog::rows($fixed);$fixedTopology=IAHHuePowerTopology::describe($fixedRows)[$theke];
ensureHue($fixedTopology['valid']&&!$fixedTopology['legacyMappings']&&IAHLightingCatalog::groupTarget($fixedRows,array_key_last(array_filter($fixedRows,static fn($r)=>$r['group']==='dimmers')))===$theke,'one adaptive rule plus shared, linked dimmer');
ob_start();$editor->ConfigureHueGroupDimmer(12,203,22,41,'201:24,202',45,true);$notice=ob_get_clean();
ensureHue(str_contains($notice,'bereits korrigiert')&&count($editor->backups)===1,'group change idempotent');

// Explicit stale and cross-device IDs fail before any write.
$scripts[2]=$fixEdit;
ob_start();$editor->ConfigureHueGroupDimmer(12,201,22,41,'201:24,202',45,true);$notice=ob_get_clean();
ensureHue(str_contains($notice,'Grouped Light')&&$scripts[2]===$fixEdit&&count($editor->backups)===1,'reject non-group target');
$fix['global']['voiceReference']='dim.test_wrong';$scripts[2]=IAHLightingCatalog::encode($fix);
ob_start();$editor->ConfigureHueGroupDimmer(12,203,22,41,'201:24,202',45,true);$notice=ob_get_clean();
ensureHue(str_contains($notice,'verweist auf alten Dimmer')&&count($editor->backups)===1,'do not break other configured references');
function IHD_GetVoiceSummary(int $instance,int $catalog): string {
    return json_encode(['at'=>time(),'findings'=>0,'count'=>3,'coverage'=>['knx'=>'filtered','knxGap'=>false],
        'huePower'=>['power_off'=>2,'unknown_online'=>1],'rooms'=>['kueche'=>['name'=>'Küche','findings'=>0,'count'=>2,'huePower'=>['power_off'=>2]]]]);
}
$voice=IAHHomeDiagnosticsVoice::answer('Gibt es Probleme mit der Lichtsteuerung in der Küche?',1);
ensureHue(str_contains($voice['answer'],'stromlos; das ist normal')&&!str_contains($voice['answer'],'nicht nachgewiesen'),'room-scoped passive voice summary');
ensureHue(IAHHomeDiagnosticsVoice::answer('Schalte die Küche ein',1)===null,'do not route real control to diagnostic');
echo "Hue power supply topology: passive state, explicit ownership, ordered plan, EDIT and voice regressions passed.\n";
