<?php
declare(strict_types=1);
require_once __DIR__.'/../../libs/LightingCatalog.php';
require_once __DIR__.'/../../libs/LightingBindings.php';
require_once __DIR__.'/../../libs/HuePowerTopology.php';
require_once __DIR__.'/../../libs/AdaptiveLightingCore.php';
require_once __DIR__.'/../../libs/LightingMigration106.php';
require_once __DIR__.'/../../libs/LightingEvidence106.php';
require_once __DIR__.'/../../libs/LightingReview109.php';

require_once __DIR__.'/SceneEditor126.php';
trait RCCLightingEditorTrait
{
    use RCCSceneEditor126;
    public function ReloadLightingEditView(): void
    {
        echo $this->refreshLightingView('Gespeicherten Licht-EDIT neu geladen. Keine Katalogänderung.');
    }

    private function refreshLightingView(string $message): string
    {
        try {
            IAHLightingCatalog::read($this->ReadPropertyInteger('RoomsCatalogEditScriptID'));
        } catch(Throwable $e) {return 'EDIT nicht lesbar: '.$e->getMessage();}
        try {
            $this->reloadAllFromCatalog();
            $this->RefreshVisibleLists();
            [$values,$scopes]=$this->lightingFormData();
            $this->UpdateFormField('LightingRows','values',IAHLightingCatalog::json($values));
            $this->UpdateFormField('LightingScopes','values',IAHLightingCatalog::json($scopes));
            $this->UpdateFormField('LightingProposals','values','[]');
            $this->UpdateFormField('LightingProposalNotice','caption','Ansicht aktualisiert; Vorschläge bei Bedarf neu suchen.');
            $this->UpdateFormField('LightingNotice','caption',$message);
        } catch(Throwable $e) {
            $this->RefreshConfigurationForm();
            return $message.' Anzeige über Formularaktualisierung neu aufgebaut. '.$e->getMessage();
        }
        return $message;
    }

    private function lightingDefaults(): array
    {
        return ['enabled'=>false,'dayAllowed'=>false,'nightAllowed'=>false,'dayStart'=>'05:00','nightStart'=>'22:00',
            'dayBrightness'=>70,'nightBrightness'=>15,'dayColor'=>'','nightColor'=>'','dayScenes'=>'','nightScenes'=>'',
            'dayColors'=>'','nightColors'=>'','sceneRotation'=>'time','sceneMinutes'=>60,'holdSeconds'=>120,'luxLimit'=>0,'motionRef'=>'','luxRef'=>'','groupRef'=>'']+IAHLightingScenes::FIELDS+array_fill_keys(array_keys(IAHLightingBindings::FIELDS),0)+IAHHuePowerTopology::FIELDS+IAHLightingCatalog::STATUS_FIELDS+IAHSmartLightingStatus::FIELDS;
    }

    private function lightingDeviceFields(): array
    {
        return array_merge(['groupRef'],array_keys(IAHLightingBindings::FIELDS),array_keys(IAHHuePowerTopology::FIELDS),array_keys(IAHLightingCatalog::STATUS_FIELDS),array_keys(IAHSmartLightingStatus::FIELDS));
    }

    private function lightingFormData(): array
    {
        $id=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
        if ($id<=0 || $id===$this->ReadPropertyInteger('RoomsCatalogScriptID') || !IPS_ScriptExists($id)) throw new RuntimeException('EDIT und PROD getrennt konfigurieren.');
        [$catalog,$hash]=IAHLightingCatalog::read($id);
        $rows=IAHLightingCatalog::rows($catalog);
        $motion=[['caption'=>'Nicht zugeordnet','value'=>'']];
        $lux=$motion;$values=[];$groups=[['caption'=>'Eigene Lichtregel','value'=>'']];
        foreach($rows as $ref=>$row) {
            $option=['caption'=>$row['roomLabel'].' / '.$row['title'],'value'=>$ref];
            if($row['kind']==='motion') $motion[]=$option;
            if($row['kind']==='lux') $lux[]=$option;
            if($row['kind']!=='light') continue;
            $groups[]=$option;
            $localFields=array_fill_keys(array_keys(IAHLightingBindings::FIELDS),0)+['groupRef'=>'']+IAHHuePowerTopology::FIELDS+IAHLightingCatalog::STATUS_FIELDS+IAHSmartLightingStatus::FIELDS;
            $values[]=array_replace($this->lightingDefaults(),$row['effective'],$localFields,array_intersect_key($row['rule'],$localFields),['ref'=>$ref,'hash'=>$hash,'room'=>$row['roomLabel'],'title'=>$row['title'],'group'=>$row['group'],'inheritAll'=>false]);
        }
        // Scope rows contain defaults, not duplicate devices.
        $scopes=[array_replace($this->lightingDefaults(),(array)($catalog['global']['lighting']??[]),['ref'=>'global','hash'=>$hash,'room'=>'Ganzes Haus (Vorgabe)','inheritAll'=>false])];
        $rooms=$catalog['rooms']??$catalog;
        foreach ($rooms as $key=>$room) {
            if ($key==='global'||!is_array($room)||!isset($room['domains'])) continue;
            $scopes[]=array_replace($this->lightingDefaults(),(array)($catalog['global']['lighting']??[]),(array)($room['lighting']??[]),['ref'=>(string)$key,'hash'=>$hash,'room'=>(string)($room['display']??$key),'inheritAll'=>false]);
        }
        return [$values,$scopes,$motion,$lux,$groups];
    }

    private function lightingPanel(): array
    {
        try {
            [$values,$scopes,$motion,$lux,$groups]=$this->lightingFormData();
            $columns=[
                ['name'=>'ref','caption'=>'Referenz','width'=>'0px','save'=>false],
                ['name'=>'hash','caption'=>'Version','width'=>'0px','save'=>false],
                ['name'=>'room','caption'=>'Raum','width'=>'140px','save'=>false],
                ['name'=>'title','caption'=>'Lampe','width'=>'220px','save'=>false],
                ['name'=>'group','caption'=>'Katalogtyp','width'=>'90px','save'=>false]
            ];
            $captions=['enabled'=>'Analyse','dayAllowed'=>'Tag erlaubt','nightAllowed'=>'Nacht erlaubt','dayStart'=>'Tag ab','nightStart'=>'Nacht ab',
                'dayBrightness'=>'Tag %','nightBrightness'=>'Nacht %','dayColor'=>'Tag Farbe','nightColor'=>'Nacht Farbe',
                'dayScenes'=>'Tag Szenen','nightScenes'=>'Nacht Szenen','dayColors'=>'Tag Farbpalette','nightColors'=>'Nacht Farbpalette','sceneRotation'=>'Szenenwechsel','sceneMinutes'=>'Szenenintervall min','holdSeconds'=>'Nachlauf s','luxLimit'=>'Lux max (0=aus)',
                'motionRef'=>'Bewegung','luxRef'=>'Luxsensor','colorFeedbackId'=>'Farbstatus-ID','onlineFeedbackId'=>'Online-ID',
                'groupRef'=>'Gemeinsame Lichtregel','statusFeedbackId'=>'Status-Rückmeldung','brightnessFeedbackId'=>'Helligkeits-Rückmeldung',
                'temperatureFeedbackId'=>'Farbtemperatur-ID','effectFeedbackId'=>'Effekt-ID','presetFeedbackId'=>'Preset-ID','sceneFeedbackId'=>'Szenenstatus-ID',
                'statusMode'=>'Statusquelle','statusSources'=>'Quellvariablen (IDs)','statusThreshold'=>'EIN über %','statusSharedValue'=>'Dimmwert gemeinsam','statusCommandReliable'=>'Befehlswert zuverlässig','statusOutputId'=>'Status-Ausgabe (ID)','statusPublishGA'=>'KNX-Status-GA','statusOnly'=>'Nur Status','hueConsumers'=>'Hue-Instanzen / Online-ID','hueStartupSeconds'=>'Hue Start s','hueProfiles'=>'Hue Einzelprofile (JSON)',
                'daySceneSet'=>'Szenenauswahl Tag','nightSceneSet'=>'Szenenauswahl Nacht','dayRotation'=>'Wechsel Tag','nightRotation'=>'Wechsel Nacht',
                'daySceneProfiles'=>'Eigene Szenen Tag (JSON)','nightSceneProfiles'=>'Eigene Szenen Nacht (JSON)','neverAutoOff'=>'Nie automatisch AUS','manualHoldSeconds'=>'Sperre nach beobachtetem AUS (s)',
                'wledInstance'=>'WLED-Instanz','wledPowerMode'=>'WLED-Versorgung','wledFreshSeconds'=>'WLED Statusalter (s)','smartStatusMode'=>'Hue Gruppenstatus',
                'smartStatusOutputId'=>'Smart Status-Ausgabe','smartStatusPublishGA'=>'Separate Smart Status-GA'];
            foreach ($this->lightingDefaults() as $name=>$default) {
                $edit=['type'=>is_bool($default)?'CheckBox':(is_int($default)?'NumberSpinner':'ValidationTextBox')];
                if ($name==='motionRef'||$name==='luxRef') $edit=['type'=>'Select','options'=>$name==='motionRef'?$motion:$lux];
                if(in_array($name,['sceneRotation','dayRotation','nightRotation'],true)){
                    $opts=[['caption'=>'Zeitintervall','value'=>'time'],['caption'=>'Je neuer Bewegungssitzung','value'=>'activation'],['caption'=>'Zufällig nach Zeit','value'=>'shuffle_time'],['caption'=>'Zufällig je neuer Bewegung','value'=>'shuffle_activation']];
                    if($name!=='sceneRotation')array_unshift($opts,['caption'=>'Gemeinsamer Szenenwechsel','value'=>'inherit']);
                    $edit=['type'=>'Select','options'=>$opts];
                }
                if(in_array($name,['daySceneSet','nightSceneSet'],true))$edit=['type'=>'Select','options'=>[['caption'=>'Eigene Szenen / Palette','value'=>'custom'],['caption'=>'Tageslicht abwechslungsreich','value'=>'varied'],['caption'=>'Ruhig / warm','value'=>'calm'],['caption'=>'Farbig / lebendig','value'=>'colorful'],['caption'=>'Tagesverlauf (Morgen/Tag/Abend)','value'=>'daytime'],['caption'=>'Orientierungslicht','value'=>'orientation']]];
                if($name==='wledPowerMode')$edit=['type'=>'Select','options'=>[['caption'=>'Nativ, dauerhaft versorgt','value'=>'native'],['caption'=>'Getrennte KNX-Versorgung','value'=>'knx']]];
                if($name==='smartStatusMode')$edit=['type'=>'Select','options'=>[['caption'=>'Alle EIN','value'=>'all_on'],['caption'=>'Mindestens eine EIN','value'=>'any_on']]];
                if($name==='wledInstance')$edit=['type'=>'SelectInstance'];
                if($name==='statusMode') $edit=['type'=>'Select','options'=>[
                    ['caption'=>'Direkte Rückmeldung','value'=>'direct'],['caption'=>'Alle Teillichter EIN','value'=>'all_on'],
                    ['caption'=>'Letzter Schaltwert (unbestätigt)','value'=>'last_command'],['caption'=>'Helligkeitsrückmeldung > 0','value'=>'brightness']]];
                if($name==='groupRef') $edit=['type'=>'Select','options'=>$groups];
                if(array_key_exists($name,IAHLightingBindings::FIELDS)||in_array($name,['statusOutputId','smartStatusOutputId'],true)) $edit=['type'=>'SelectVariable'];
                $columns[]=['name'=>$name,'caption'=>$captions[$name],'width'=>in_array($name,['motionRef','luxRef','dayScenes','nightScenes','dayColors','nightColors','sceneRotation','groupRef','hueConsumers','hueProfiles','statusMode','statusSources','daySceneSet','nightSceneSet','dayRotation','nightRotation','daySceneProfiles','nightSceneProfiles','wledInstance','wledPowerMode','smartStatusMode','smartStatusOutputId','smartStatusPublishGA'],true)?'180px':'100px','edit'=>$edit];
            }
            $columns[]=['name'=>'inheritAll','caption'=>'Vorgaben zurücksetzen','width'=>'150px','edit'=>['type'=>'CheckBox']];
            $excluded=array_merge(['title','group'],$this->lightingDeviceFields());
            $scopeColumns=array_values(array_filter($columns,static fn($c)=>!in_array($c['name'],$excluded,true)));
            $callback=static function(string $list,bool $scope,array $fields):string {
                $pairs=[];
                foreach (array_merge(['ref','hash','inheritAll'],$fields) as $key) $pairs[]=var_export($key,true).' => ($'.$list.'['.var_export($key,true).'] ?? null)';
                return 'RCC_SaveLightingSettings($id, json_encode(['.implode(',',$pairs).']), '.($scope?'true':'false').');';
            };
            $fields=array_keys($this->lightingDefaults());
            $editId=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
            [$cat]=IAHLightingCatalog::read($editId);
            $discovery=IAHSmartLightingStatus::evaluate(IAHLightingCatalog::rows($cat),[IAHLightingCatalog::class,'value'],time(),IAHLightingBindings::inventory());
            $unassigned=[];
            foreach($discovery['unassigned'] as $d)$unassigned[]=['name'=>$d['name'],'module'=>$d['module'],'instance'=>$d['instance'],'status'=>implode(', ',array_column($d['properties']['status']??[],'id'))];
            return ['type'=>'ExpansionPanel','caption'=>'Adaptive Lichtsteuerung (RoomsCatalog EDIT)','expanded'=>$this->GetBuffer('SceneSelection126')!=='','items'=>[
                $this->sceneEditor126($cat,$motion,$lux),
                ['type'=>'Button','caption'=>'Gespeicherten Licht-EDIT neu laden','onClick'=>'RCC_ReloadLightingEditView($id);'],
                ['type'=>'Label','name'=>'LightingNotice','caption'=>'Nur Analyse. Keine Geraeteaktionen. Speichern aendert ausschliesslich EDIT; PROD-Uebernahme wie bisher.'],
                ['type'=>'Label','caption'=>'Haus-/Raumvorgaben werden geerbt. Nur geaenderte Werte werden als eigene Vorgabe gespeichert. Vorgaben zurücksetzen entfernt eigene Lichtregeln, nicht den Katalogeintrag oder die explizite Hue-Stromversorgung oder Statusableitung.'],
                ['type'=>'List','name'=>'LightingScopes','caption'=>'Vorgaben Haus und Raeume','rowCount'=>5,'add'=>false,'delete'=>false,
                    'columns'=>$scopeColumns,'values'=>$scopes,'onEdit'=>$callback('LightingScopes',true,array_values(array_diff($fields,$this->lightingDeviceFields())))],
                ['type'=>'List','name'=>'LightingRows','caption'=>'Vorhandene Licht-Katalogeintraege','rowCount'=>18,'add'=>false,'delete'=>false,
                    'columns'=>$columns,'values'=>$values,'onEdit'=>$callback('LightingRows',false,$fields)],
                ['type'=>'Label','caption'=>'Verknüpfte Zeilen nutzen die Lichtregel des gewählten Haupteintrags im selben Raum. Die ursprünglichen Schalt-/Dimmeinträge und Alexa-Befehle bleiben bestehen. Die Analyse bleibt passiv. Optionale Status-Ausgaben werden ausschließlich durch die separate Instanz IPSLightingStatus aktualisiert; KNX nur explizit freigegebene Status-GA. Statusquelle und Quellvariablen (IDs kommagetrennt) gemeinsam ändern. Letzter Schaltwert ist immer unbestätigt; er löst keinen Automatikvorschlag aus.'],
                ['type'=>'Label','caption'=>'KNX-gespeiste Hue: Im bestehenden KNX-Schalteintrag Hue-Instanz-IDs kommagetrennt eintragen; optional Instanz-ID:Online-ID. Zigbee Connectivity wird über Hue-DeviceID und Bridge zugeordnet; deren Statusvariable muss aktiviert sein. Der Lampenstatus ist keine Erreichbarkeit. Einzelprofile sind optionales JSON je Instanz-ID mit dayBrightness, nightBrightness, dayColor, nightColor. Keine neue Geräteliste.'],
                ['type'=>'Label','caption'=>'Szenensätze: Tageslicht, ruhig/warm, farbig, Tagesverlauf oder Orientierungslicht. Zentrale Hausbetriebsart hat Vorrang vor lokalen Zeitgrenzen. Tag und Nacht separat wählen; Zufallswechsel vermeidet direkte Wiederholung. Eigene JSON-Szenen mit name, brightness, color (#RRGGBB), alternativ temperature (mired), optional WLED effect oder allein preset. Bad/Dusche/Whirlpool immer vor automatischem AUS geschützt.'],
                ['type'=>'Label','caption'=>'WLED im vorhandenen Licht-Katalogeintrag auswählen. Nativ = dauerhaft versorgt; KNX = zu diesem Eintrag gehört die bestätigte separate physische Stromversorgung. Aktionslose Status-Spiegel entstehen in Lichtstatus; separate Smart Status-GA nur nach ETS-Prüfung.'],
                ['type'=>'List','name'=>'UnassignedSmartLights','caption'=>'Gefundene Hue/WLED-Geräte ohne bestätigte Zuordnung (nur Fundliste)','rowCount'=>18,'add'=>false,'delete'=>false,'columns'=>[
                    ['name'=>'name','caption'=>'Gerät','width'=>'auto','save'=>false],['name'=>'module','caption'=>'Typ','width'=>'150px','save'=>false],['name'=>'instance','caption'=>'Instanz-ID','width'=>'100px','save'=>false],['name'=>'status','caption'=>'Status-ID','width'=>'100px','save'=>false]],'values'=>$unassigned],
                ['type'=>'Button','caption'=>'Wintergarten – Glasschrank Gesamtstatus in EDIT einrichten',
                    'confirm'=>'Eigene lokale Statusvariable anlegen und EDIT sichern? EIN nur wenn oben und unten EIN sind. PROD bleibt unverändert.',
                    'onClick'=>'RCC_PrepareGlassCabinetStatus($id);'],
                ['type'=>'Button','caption'=>'Hue / WLED / KNX, Lichtgruppen und Raumsensoren – Vorschläge suchen','onClick'=>'RCC_PreviewLightingBindings($id);'],
                ['type'=>'List','name'=>'LightingProposals','caption'=>'Zuordnungsvorschläge – einzeln nach Prüfung übernehmen','rowCount'=>12,'add'=>false,'delete'=>false,
                    'columns'=>[
                        ['name'=>'accept','caption'=>'EDIT übernehmen','width'=>'110px','edit'=>['type'=>'CheckBox']],
                        ['name'=>'room','caption'=>'Raum','width'=>'130px','save'=>false],
                        ['name'=>'title','caption'=>'Kataloggerät','width'=>'190px','save'=>false],
                        ['name'=>'source','caption'=>'Quelle / Ziel','width'=>'200px','save'=>false],
                        ['name'=>'role','caption'=>'Eigenschaft','width'=>'120px','save'=>false],
                        ['name'=>'variableId','caption'=>'Variable','width'=>'75px','save'=>false],
                        ['name'=>'existingId','caption'=>'Bisher','width'=>'75px','save'=>false],
                        ['name'=>'note','caption'=>'Prüfhinweis','width'=>'auto','save'=>false],
                        ['name'=>'token','caption'=>'Referenz','width'=>'0px','save'=>false],
                    ],'values'=>[],'onEdit'=>'if (($LightingProposals["accept"] ?? false) === true) RCC_ApplyLightingProposal($id, (string)($LightingProposals["token"] ?? ""));'],
                ['type'=>'Button','caption'=>'Nicht zugeordnete Hue-/WLED-Instanzen anzeigen','onClick'=>'RCC_PreviewSmartLightingInventory($id);'],
                ['type'=>'List','name'=>'SmartLightingInventory','caption'=>'Smart-Licht-Inventar (lesend; physisch prüfen, danach im bestehenden Lichteintrag auswählen)','rowCount'=>18,'add'=>false,'delete'=>false,'columns'=>[
                    ['name'=>'instance','caption'=>'Instanz','width'=>'85px','save'=>false],
                    ['name'=>'name','caption'=>'Gerät','width'=>'200px','save'=>false],
                    ['name'=>'module','caption'=>'Typ','width'=>'130px','save'=>false],
                    ['name'=>'properties','caption'=>'Rückmeldungen','width'=>'auto','save'=>false]],'values'=>[]],
                ['type'=>'Button','caption'=>'Hue / WLED: Versorgung und nativen Status vergleichen','onClick'=>'RCC_PreviewSmartSupply104($id);'],
                ['type'=>'List','name'=>'SmartSupply104','caption'=>'Smart-Licht und separate Versorgung (Kandidaten, nur lesend)','rowCount'=>21,'add'=>false,'delete'=>false,'values'=>[],'columns'=>[
                    ['name'=>'instance','caption'=>'Instanz','width'=>'85px','save'=>false],
                    ['name'=>'name','caption'=>'Gerät','width'=>'200px','save'=>false],
                    ['name'=>'nativeId','caption'=>'Native ID','width'=>'90px','save'=>false],
                    ['name'=>'native','caption'=>'Licht','width'=>'110px','save'=>false],
                    ['name'=>'supplyId','caption'=>'Versorgung ID','width'=>'100px','save'=>false],
                    ['name'=>'supply','caption'=>'Versorgung','width'=>'110px','save'=>false],
                    ['name'=>'catalogOwners','caption'=>'Native Katalogzuordnung','width'=>'200px','save'=>false],
                    ['name'=>'supplyOwners','caption'=>'Versorgung im Katalog','width'=>'200px','save'=>false],
                    ['name'=>'note','caption'=>'Prüfung','width'=>'auto','save'=>false]]],
                ['type'=>'Button','caption'=>'Build 109 – ETS-Lichtstatus prüfen','onClick'=>'RCC_PrepareETSStatus103($id, false);'],
                ['type'=>'Button','caption'=>'Build 109 – ETS-Lichtstatus jetzt übernehmen (EDIT + PROD wenn synchron)','onClick'=>'RCC_PrepareETSStatus103($id, true);',
                    'confirm'=>'Offene Formularänderungen zuerst speichern. Geprüfte Lesezuordnungen und Archivierung übernehmen. PROD nur bei vorher identischem EDIT/PROD. Backups werden erstellt. Keine Geräteaktion.'],
                ['type'=>'Label','name'=>'ETSStatus103Notice','caption'=>'Build 109: Gang-WLED E/F bestätigt, Wohnzimmer L Eingang zuordnen und offene Gruppen als Schaltwert markieren. Keine Schaltfreigabe. WLED-Status automatisch im Lichtstatus.'],
                ['type'=>'List','name'=>'ETSStatus103Inventory','caption'=>'Neue Rückmeldungen – Liveprüfung','rowCount'=>21,'add'=>false,'delete'=>false,'values'=>[],'columns'=>[
                    ['name'=>'ga','caption'=>'GA','width'=>'85px','save'=>false],
                    ['name'=>'id','caption'=>'Variable','width'=>'80px','save'=>false],
                    ['name'=>'name','caption'=>'Rückmeldung','width'=>'220px','save'=>false],
                    ['name'=>'archive','caption'=>'Archiv','width'=>'85px','save'=>false],
                    ['name'=>'state','caption'=>'Status','width'=>'150px','save'=>false],
                    ['name'=>'note','caption'=>'Befund','width'=>'auto','save'=>false]]],
                ['type'=>'Button','caption'=>'Eindeutige Statuszuordnungen als Batch prüfen','onClick'=>'RCC_ApplySuggestedFeedbackBatch($id, false);'],
                ['type'=>'Button','caption'=>'Geprüfte Statuszuordnungen in EDIT übernehmen','onClick'=>'RCC_ApplySuggestedFeedbackBatch($id, true);'],
                ['type'=>'Label','name'=>'LightingProposalNotice','caption'=>'Vorschläge prüfen. Keine automatische Zuordnung oder Zusammenlegung. Szenen und optionale Palettenfarben kommagetrennt (z.B. #FFAA66,#FFDD99). Wechsel nach Zeit oder neuer Bewegungssitzung; keine Geräteaktion.']
            ]];
        } catch(Throwable $e) {
            return ['type'=>'ExpansionPanel','caption'=>'Adaptive Lichtsteuerung','expanded'=>false,'items'=>[['type'=>'Label','caption'=>$e->getMessage()]]];
        }
    }

    private function lightingBindingProposals(): array
    {
        $edit=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
        if($edit<=0||$edit===$this->ReadPropertyInteger('RoomsCatalogScriptID')) throw new RuntimeException('EDIT/PROD nicht getrennt.');
        [$catalog,$hash]=IAHLightingCatalog::read($edit);
        $rows=IAHLightingCatalog::rows($catalog);
        $proposals=IAHLightingBindings::proposals($rows,IAHLightingBindings::inventory());
        foreach(IAHLightingBindings::groups($rows) as $g) {
            $primary=$rows[$g['target']];
            $proposals[]=$g+['field'=>'groupRef','source'=>$primary['title'].' ('.$primary['group'].')','role'=>'Lichtregel','variableId'=>0,'existingId'=>0];
        }
        foreach(IAHAdaptiveLightingCore::sensorSuggestions($rows) as $p)$proposals[]=$p;
        foreach($proposals as &$p) {
            $value=in_array($p['field'],['groupRef','motionRef','luxRef'],true)?$p['target']:$p['variableId'];
            $p['token']=IAHLightingCatalog::json(['hash'=>$hash,'ref'=>$p['ref'],'field'=>$p['field'],'value'=>$value]);
            $p['accept']=false;
        }
        unset($p);
        return $proposals;
    }

    public function ApplySuggestedFeedbackBatch(bool $apply=false): void
    {
        try {
            $edit=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
            [$catalog,$hash]=IAHLightingCatalog::read($edit);$rows=IAHLightingCatalog::rows($catalog);
            $patches=[];$seen=[];
            foreach($this->lightingBindingProposals() as $p){
                if($p['field']!=='statusFeedbackId')continue;
                $r=$rows[$p['ref']]??[];$id=(int)$p['variableId'];$command=(int)($r['ids']['command']??0);
                if(!$command||isset($seen[$command])||!IPS_VariableExists($id)||(IPS_GetVariable($id)['VariableType']??-1)!==0)continue;
                $seen[$command]=true;
                $patch=['commandId'=>$command,'expectedStatusId'=>(int)$r['ids']['status'],'rule'=>['statusFeedbackId'=>$id]];
                if(($r['group']??'')==='dimmers')$patch['readStatusId']=$id;
                $patches[]=$patch;
            }
            if(!$patches){echo 'Keine eindeutigen Boolean-Rückmeldungen vorgeschlagen.';return;}
            $json=IAHLightingCatalog::json(array_slice($patches,0,20));
            $signature=hash('sha256',$hash.$json);
            if($apply&&$this->GetBuffer('LightingFeedbackBatch')!==$signature)throw new RuntimeException('Bitte denselben Batch zuerst prüfen; EDIT oder Vorschläge geändert.');
            if(!$apply)$this->SetBuffer('LightingFeedbackBatch',$signature);
            $this->ConfigureLightingStatusBatch($json,$apply);
            if($apply)$this->SetBuffer('LightingFeedbackBatch','');
        }catch(Throwable $e){echo $e->getMessage();}
    }

    public function PreviewSmartLightingInventory(): void
    {
        try {
            [$catalog,$hash]=IAHLightingCatalog::read($this->ReadPropertyInteger('RoomsCatalogEditScriptID'));
            $inventory=IAHLightingBindings::inventory();$rows=IAHLightingCatalog::rows($catalog);
            $smart=IAHSmartLightingStatus::evaluate($rows,[IAHLightingCatalog::class,'value'],time(),$inventory);
            $values=[];
            foreach($smart['unassigned'] as $d){
                $fields=[];foreach($d['properties']??[] as $role=>$matches)foreach($matches as $v)$fields[]=$role.': #'.$v['id'];
                $values[]=['instance'=>$d['instance'],'name'=>$d['name'],'module'=>$d['module'],'properties'=>implode(', ',$fields)];
            }
            $this->UpdateFormField('SmartLightingInventory','values',IAHLightingCatalog::json($values));
        }catch(Throwable $e){echo $e->getMessage();}
    }

    public function PreviewLightingBindings(): void
    {
        try {
            $proposals=$this->lightingBindingProposals();
            $this->UpdateFormField('LightingProposals','values',IAHLightingCatalog::json($proposals));
            $message=count($proposals).' Vorschläge. Einzelne Zuordnung nach physischer Prüfung auswählen; nur EDIT.';
        } catch(Throwable $e) {$message='Vorschläge nicht verfügbar: '.$e->getMessage();}
        $this->UpdateFormField('LightingProposalNotice','caption',$message);
        echo $message;
    }

    public function ApplyLightingProposal(string $token): void
    {
        try {
            if(strlen($token)>1024) throw new RuntimeException('Ungültiger Vorschlag.');
            $input=json_decode($token,true,512,JSON_THROW_ON_ERROR);
            $found=false;
            foreach($this->lightingBindingProposals() as $candidate) if(hash_equals($candidate['token'],$token)) {$found=true;break;}
            if(!$found) throw new RuntimeException('Vorschlag veraltet oder nicht mehr verfügbar. Neu suchen.');
            $this->SaveLightingSettings(IAHLightingCatalog::json(['ref'=>$input['ref'],'hash'=>$input['hash'],$input['field']=>$input['value']]),false);
        } catch(Throwable $e) {
            $this->UpdateFormField('LightingProposalNotice','caption',$e->getMessage());
            echo $e->getMessage();
        }
    }

    /** Convenient one-time EDIT setup with an explicitly confirmed existing KNX command variable. */
    public function ConfigureHuePower(int $commandId,string $consumers,int $startupSeconds): void
    {
        try {
            if($commandId<=0) throw new RuntimeException('KNX-Befehlsvariable auswählen.');
            $id=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
            if($id<=0||$id===$this->ReadPropertyInteger('RoomsCatalogScriptID')) throw new RuntimeException('EDIT/PROD nicht getrennt.');
            [$catalog,$hash]=IAHLightingCatalog::read($id);
            $matches=array_filter(IAHLightingCatalog::rows($catalog),static fn($r)=>$r['kind']==='light'&&$r['group']==='switches'&&($r['ids']['command']??0)===$commandId);
            if(count($matches)!==1) throw new RuntimeException('KNX-Schalteintrag in EDIT nicht eindeutig.');
            $this->SaveLightingSettings(IAHLightingCatalog::json(['ref'=>array_key_first($matches),'hash'=>$hash,'hueConsumers'=>$consumers,'hueStartupSeconds'=>$startupSeconds]),false);
        } catch(Throwable $e) {echo 'Hue-Stromversorgung: '.$e->getMessage();}
    }

    /**
     * Correct one explicitly identified legacy dimmer, using the existing KNX switch
     * as the sole adaptive rule and the confirmed Hue group as the manual dimmer.
     * Never changes PROD, device configuration or device values.
     */
    public function ConfigureHueGroupDimmer(int $commandId,int $groupId,int $oldBrightnessId,int $oldStateId,string $consumers,int $startupSeconds=45,bool $apply=false): void
    {
        try {
            $edit=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
            $prod=$this->ReadPropertyInteger('RoomsCatalogScriptID');
            if($edit<=0||$prod<=0||$edit===$prod||!IPS_ScriptExists($edit)||!IPS_ScriptExists($prod)) throw new RuntimeException('EDIT/PROD nicht getrennt.');
            $original=(string)IPS_GetScriptContent($edit);
            $catalog=IAHVoiceRuleLiteralReader::read($original);
            if(!is_array($catalog)) throw new RuntimeException('Kein statischer Katalog.');
            $rows=IAHLightingCatalog::rows($catalog);
            $matches=array_filter($rows,static fn($r)=>$r['kind']==='light'&&$r['group']==='switches'&&$r['ids']['command']===$commandId);
            if(count($matches)!==1) throw new RuntimeException('KNX-Versorgung nicht eindeutig.');
            $supplyRef=array_key_first($matches);$supply=$matches[$supplyRef];
            if($startupSeconds<5||$startupSeconds>300) throw new RuntimeException('Hue-Startzeit ungültig.');
            $entries=IAHHuePowerTopology::parse($consumers);
            if(!$entries) throw new RuntimeException('Hue-Verbraucher fehlen.');
            $instance=IPS_InstanceExists($groupId)?IPS_GetInstance($groupId):[];
            if(strcasecmp((string)($instance['ModuleInfo']['ModuleName']??''),'HUE Grouped Light')!==0||($instance['ConnectionID']??0)<=0)
                throw new RuntimeException('Bestätigte HUE Grouped Light-Instanz erforderlich.');
            foreach($entries as $id=>$entry) {
                $lamp=IPS_InstanceExists($id)?IPS_GetInstance($id):[];
                if(strcasecmp((string)($lamp['ModuleInfo']['ModuleName']??''),'HUE Light')!==0||
                    ($lamp['ConnectionID']??0)!==$instance['ConnectionID']) throw new RuntimeException('Hue-Verbraucher und Gruppe müssen an derselben Bridge liegen.');
            }
            if(!IPS_VariableExists($oldBrightnessId)||!isset($entries[IPS_GetParent($oldBrightnessId)]))
                throw new RuntimeException('Bisherige Helligkeit gehört keinem bestätigten Hue-Verbraucher.');
            $roles=[];
            foreach(IPS_GetChildrenIDs($groupId) as $var) {
                if(!IPS_VariableExists($var)) continue;
                $v=IPS_GetVariable($var);
                $ident=(string)(IPS_GetObject($var)['ObjectIdent']??'');
                $role=match($ident){'on'=>'status','brightness'=>'brightness','color'=>'color','color_temperature'=>'colorTemperature',default=>null};
                if($role===null||!IAHLightingBindings::validType($role,(int)($v['VariableType']??-1))) continue;
                if(isset($roles[$role])) throw new RuntimeException('Hue-Gruppenvariable nicht eindeutig.');
                $roles[$role]=$var;
                if($role==='brightness'&&(($v['VariableAction']??0)!==$groupId||($v['VariableCustomAction']??0)!==0))
                    throw new RuntimeException('Hue-Gruppenhelligkeit benötigt die native Hue-Aktion.');
            }
            if(!isset($roles['status'],$roles['brightness'])) throw new RuntimeException('Hue-Gruppenstatus oder Helligkeit fehlt.');
            $path=$supply['path'];$switchKey=array_pop($path);array_pop($path);
            $domain=&$catalog;
            foreach($path as $part) $domain=&$domain[$part];
            $power=&$domain['switches'][$switchKey];
            $newKey=$switchKey.'_hue_dimmen';
            $entity=(string)($power['entityId']??'');
            if(!str_starts_with($entity,'light.')) throw new RuntimeException('Eindeutige Licht-Entity der Versorgung erforderlich.');
            $newEntity='dim.'.substr($entity,6);
            $title=(string)$power['title'].' dimmen';
            $legacy=array_filter($rows,static fn($r)=>$r['room']===$supply['room']&&$r['group']==='dimmers'&&
                $r['ids']['brightness']===$oldBrightnessId&&$r['ids']['command']===$oldBrightnessId&&$r['ids']['status']===$oldStateId);
            if(!$legacy&&isset($domain['dimmers'][$newKey])) {
                $existing=$domain['dimmers'][$newKey];
                if(($existing['entityId']??null)===$newEntity&&($existing['value']??null)===$roles['brightness']&&($existing['set']??null)===$roles['brightness']&&
                    ($existing['state']??null)===$supply['ids']['status']&&($existing['lighting']['groupRef']??null)===$supplyRef&&
                    ($power['lighting']['hueConsumers']??null)===$consumers) {echo 'Hue-Gruppendimmer bereits korrigiert; keine Änderung.';return;}
            }
            if(count($legacy)!==1||isset($domain['dimmers'][$newKey])) throw new RuntimeException('Alter Dimmer nicht eindeutig oder Ziel bereits belegt.');
            $oldRef=array_key_first($legacy);$oldRow=$legacy[$oldRef];$oldPath=$oldRow['path'];$oldKey=end($oldPath);
            $old=$domain['dimmers'][$oldKey];
            if(($old['value']??0)!==$oldBrightnessId||($old['set']??0)!==$oldBrightnessId||($old['state']??0)!==$oldStateId)
                throw new RuntimeException('Bisherige Dimmerzuordnung wurde zwischenzeitlich geändert.');
            if($oldStateId===$supply['ids']['status']||!array_filter($rows,static fn($r)=>$r['room']===$supply['room']&&$r['group']==='switches'&&$r['ids']['status']===$oldStateId))
                throw new RuntimeException('Bisheriger Status gehört nicht nachweisbar zu einem anderen bestehenden Schalter.');
            if(!empty($old['lighting'])) throw new RuntimeException('Alter Dimmer hat eigene Lichtregeln; vor Korrektur manuell prüfen.');
            foreach($rows as $ref=>$r) if($ref!==$oldRef&&($r['entity']===$newEntity||($r['rule']['groupRef']??'')===$oldRef))
                throw new RuntimeException('Entity-Konflikt oder Verweis auf den alten Dimmer.');
            // Old entity references in other configuration entries must be resolved rather than silently broken.
            unset($domain['dimmers'][$oldKey]);
            $oldEntity=(string)($old['entityId']??'');
            $hasRef=static function(mixed $node) use (&$hasRef,$oldEntity,$oldRef):bool {
                if(is_array($node)) {foreach($node as $key=>$v) if(($oldEntity!==''&&$key===$oldEntity)||$key===$oldRef||$hasRef($v)) return true;return false;}
                return $node===$oldRef||($oldEntity!==''&&$node===$oldEntity);
            };
            if($hasRef($catalog)) throw new RuntimeException('Andere EDIT-Konfiguration verweist auf alten Dimmer; zuerst prüfen.');
            $old['title']=$title;
            $old['synonyms']=(string)($power['synonyms']??'');
            $old['entityId']=$newEntity;
            $old['pairedSwitch']=$entity;
            $old['value']=$old['set']=$roles['brightness'];
            // UI power is the independently confirmed KNX supply, not stale Hue brightness.
            $old['state']=$supply['ids']['status'];
            $old['min']=0;$old['max']=100;$old['step']=1;
            $old['ai']['variables']['power']=$old['ai']['variables']['status']=$supply['ids']['status'];
            $old['ai']['variables']['control']=$old['ai']['variables']['brightness']=$roles['brightness'];
            $old['ai']['review']=['status'=>'pending','note'=>'Hue-Gruppe bestätigt; Helligkeitsaktion und physische Rückmeldung vor Ort prüfen.'];
            $old['lighting']=['groupRef'=>$supplyRef,'statusFeedbackId'=>$roles['status'],'brightnessFeedbackId'=>$roles['brightness']];
            if(isset($roles['color'])) $old['lighting']['colorFeedbackId']=$roles['color'];
            if(isset($roles['colorTemperature'])) $old['lighting']['temperatureFeedbackId']=$roles['colorTemperature'];
            // Explicit marker for the legacy Alexa renderer: no inference from a dimmer value or name.
            $old['hueGroupInstance']=$groupId;
            $power['lighting']??=[];
            if(!empty($power['lighting']['hueConsumers'])&&IAHHuePowerTopology::parse($power['lighting']['hueConsumers'])!==$entries)
                throw new RuntimeException('Versorgung hat bereits eine andere Hue-Zuordnung.');
            $power['lighting']['hueConsumers']=$consumers;
            $power['lighting']['hueStartupSeconds']=$startupSeconds;
            $domain['dimmers'][$newKey]=$old;
            unset($power,$domain);
            $nextRows=IAHLightingCatalog::rows($catalog);
            $topology=IAHHuePowerTopology::describe($nextRows)[$supplyRef]??[];
            if(!($topology['valid']??false)||!empty($topology['legacyMappings'])) throw new RuntimeException(($topology['error']??'')?:'Weitere widersprüchliche Hue-Mappings zuerst prüfen.');
            $next=IAHLightingCatalog::encode($catalog);
            $message=$oldRow['title'].' → '.$title.'; KNX-Status '.$supply['ids']['status'].'; Hue-Gruppe '.$groupId.', Helligkeit '.$roles['brightness'].'.';
            if(!$apply) {echo 'Vorschau (keine Änderung): '.$message;return;}
            if((string)IPS_GetScriptContent($edit)!==$original) throw new RuntimeException('EDIT gleichzeitig geändert.');
            $backup=$this->catalogBackupCurrentEdit($edit,$original,'before_hue_group_dimmer');
            if((string)IPS_GetScriptContent($edit)!==$original) throw new RuntimeException('EDIT gleichzeitig geändert.');
            IPS_SetScriptContent($edit,$next);
            if((string)IPS_GetScriptContent($edit)!==$next) throw new RuntimeException('Schreibverifikation fehlgeschlagen; Backup #'.$backup.' prüfen.');
            echo $this->refreshLightingView('EDIT gespeichert, Backup #'.$backup.'. '.$message.' PROD unverändert. Keine Geräteaktionen.');
        } catch(Throwable $e) {echo 'Hue-Gruppendimmer: '.$e->getMessage();}
    }

    /**
     * Configure one known light by its command/status IDs. Preview by default.
     * The old status/command bindings remain intact for other consumers.
     */
    public function ConfigureLightingStatus(int $commandId,int $expectedStatusId,string $mode,string $sources,bool $apply=false): void
    {
        try {
            $edit=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
            $prod=$this->ReadPropertyInteger('RoomsCatalogScriptID');
            if($edit<=0||$prod<=0||$edit===$prod||!IPS_ScriptExists($prod)) throw new RuntimeException('EDIT/PROD nicht getrennt.');
            [$catalog,$hash]=IAHLightingCatalog::read($edit);
            $matches=array_filter(IAHLightingCatalog::rows($catalog),static fn($r)=>$r['kind']==='light'&&
                ($r['ids']['command']??0)===$commandId&&($r['ids']['status']??0)===$expectedStatusId);
            if($commandId<=0||$expectedStatusId<=0||count($matches)!==1) throw new RuntimeException('Erwarteter Licht-Katalogeintrag nicht eindeutig.');
            $row=reset($matches);
            $rule=array_replace($row['rule'],['statusMode'=>$mode,'statusSources'=>$sources]);
            IAHLightingCatalog::validateStatusRule($row,$rule);
            if($row['rule']===$rule) {echo 'Bereits konfiguriert: '.$row['title'].'. Keine Änderung.';return;}
            if(!$apply) {echo 'Vorschau: '.$row['roomLabel'].' / '.$row['title'].' – '.$mode.' ('.$sources.'). Nur EDIT; keine Geräteaktionen.';return;}
            $this->SaveLightingSettings(IAHLightingCatalog::json(['ref'=>$row['ref'],'hash'=>$hash,'statusMode'=>$mode,'statusSources'=>$sources]),false);
        } catch(Throwable $e) {echo 'Licht-Status: '.$e->getMessage();}
    }

    /**
     * Stage a set of explicitly selected status repairs in one EDIT backup.
     * No actions, variable writes, new device commands or PROD changes.
     */
    /** One-time migration of the existing combined cabinet switch, never a KNX write. */
    public function PrepareGlassCabinetStatus(): void
    {
        $lock='RCCGlassCabinetStatus';
        if(!IPS_SemaphoreEnter($lock,500)){echo 'Bearbeitung läuft bereits.';return;}
        try {
            $edit=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
            $prod=$this->ReadPropertyInteger('RoomsCatalogScriptID');
            if($edit===$prod||!IPS_ScriptExists($prod)||!IPS_ScriptExists($edit)) throw new RuntimeException('EDIT/PROD prüfen.');
            $original=IPS_GetScriptContent($edit);
            [$catalog,$hash]=IAHLightingCatalog::read($edit);
            if(hash('sha256',$original)!==$hash) throw new RuntimeException('EDIT gleichzeitig geändert.');
            $root=&$catalog;
            if(isset($catalog['rooms'])) $root=&$catalog['rooms'];
            if(!isset($root['wintergarten']['domains']['licht']['switches'])) throw new RuntimeException('Wintergarten fehlt.');
            $lights=&$root['wintergarten']['domains']['licht']['switches'];
            $key='spot_glasschrank_';
            $top=21*1000+428; $bottom=24*1000+925; $command=33*1000;
            foreach(['oben'=>$top,'unten'=>$bottom] as $part=>$source){
                if(($lights[$key.$part]['state']??null)!==$source||!IPS_VariableExists($source)
                    ||(IPS_GetVariable($source)['VariableType']??-1)!==0) throw new RuntimeException('Rückmeldung prüfen: '.$part);
            }
            $group=&$lights[$key.'oben_und_unten'];
            if(($group['toggle']??null)!==$command||!IPS_VariableExists($command)
                ||($group['entityId']??'')!=='light.eg_wintergarten_spot_glasschrank_oben_und_unten')
                throw new RuntimeException('Gruppenschalter stimmt nicht überein.');
            $ident='WintergartenGlasschrankGesamtstatus';
            $parent=IPS_GetParent($edit);
            $out=(int)@IPS_GetObjectIDByIdent($ident,$parent);
            if($out>0&&($group['state']??0)===$out&&($group['lighting']['statusMode']??'')==='all_on'
                &&($group['lighting']['statusSources']??'')===$top.','.$bottom&&($group['lighting']['statusOutputId']??0)===$out){
                echo $this->refreshLightingView('Bereits in EDIT eingerichtet. Keine Änderung.');return;
            }
            if($out>0||($group['state']??null)!==$top||($group['ai']['variables']['status']??null)!==$top
                ||($group['ai']['variables']['power']??null)!==$top||($group['ai']['variables']['control']??null)!==$command
                ||!empty($group['lighting'])) throw new RuntimeException('Bestehende Zuordnung oder Statusregel prüfen. Keine Änderung.');
            if(IAHLightingCatalog::read($prod)[0]!==$catalog) throw new RuntimeException('Offene EDIT-Änderungen zuerst prüfen.');
            $backup=$this->catalogBackupCurrentEdit($edit,$original,'before_cabinet_status');
            if($backup<=0) throw new RuntimeException('Sicherung fehlgeschlagen.');
            $out=IPS_CreateVariable(0);
            if(!$out) throw new RuntimeException('Statusvariable konnte nicht angelegt werden.');
            IPS_SetParent($out,$parent);
            IPS_SetIdent($out,$ident);
            IPS_SetName($out,'Wintergarten Glasschrank beide – Status');
            if((int)IPS_GetObjectIDByIdent($ident,$parent)!==$out) throw new RuntimeException('Neue Variable prüfen: #'.$out);
            $group['state']=$group['ai']['variables']['power']=$group['ai']['variables']['status']=$out;
            $group['lighting']=['statusMode'=>'all_on','statusSources'=>$top.','.$bottom,'statusOutputId'=>$out,'statusPublishGA'=>''];
            unset($group,$lights,$root);
            $next=IAHLightingCatalog::encode($catalog);
            if(IPS_GetScriptContent($edit)!==$original) throw new RuntimeException('EDIT geändert. Neue Variable #'.$out.' prüfen.');
            IPS_SetScriptContent($edit,$next);
            if(IPS_GetScriptContent($edit)!==$next) throw new RuntimeException('EDIT prüfen. Backup #'.$backup);
            echo $this->refreshLightingView('EDIT gespeichert. Status #'.$out.', Backup #'.$backup.'. PROD unverändert. Bitte prüfen.');
        } catch(Throwable $e){echo $e->getMessage();}
        finally { IPS_SemaphoreLeave($lock); }
    }

    public function PreviewSmartSupply104(): void
    {
        try{
            [$catalog]=IAHLightingCatalog::read($this->ReadPropertyInteger('RoomsCatalogEditScriptID'));
            $rows=IAHLightingEvidence106::legacyReview(IAHLightingCatalog::rows($catalog),IAHLightingBindings::inventory(),[IAHLightingCatalog::class,'value']);
            $this->UpdateFormField('SmartSupply104','values',IAHLightingCatalog::json($rows));
            echo count($rows).' native Lichtmeldungen verglichen; Versorgungskandidaten ohne automatische Schaltzuordnung.';
        }catch(Throwable $e){echo $e->getMessage();}
    }

    public function PrepareETSStatus103(bool $apply=false): void
    {
        $lock='RCCETSStatusMigration';
        if(!IPS_SemaphoreEnter($lock,500)){echo 'Bearbeitung läuft.';return;}
        try{
            $edit=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');$prod=$this->ReadPropertyInteger('RoomsCatalogScriptID');
            if($edit===$prod||!IPS_ScriptExists($edit)||!IPS_ScriptExists($prod))throw new RuntimeException('EDIT und PROD getrennt konfigurieren.');
            $raw=IPS_GetScriptContent($edit);[$catalog,$hash]=IAHLightingCatalog::read($edit);
            if(hash('sha256',$raw)!==$hash)throw new RuntimeException('EDIT geändert.');
            $prodRaw=IPS_GetScriptContent($prod);
            $inventory=IAHLightingMigration104::inventory();
            $this->UpdateFormField('ETSStatus103Inventory','values',IAHLightingCatalog::json($inventory));
            $valid=[IAHLightingMigration106::class,'valid'];
            $parent=IPS_GetParent($edit);
            $resolveLocal=static function(string $ident,string $title,int $existing)use($parent,$apply):int{
                $id=(int)@IPS_GetObjectIDByIdent($ident,$parent);
                if($id){
                    $v=IPS_GetVariable($id);
                    if(IPS_InstanceExists(IPS_GetParent($id))||($v['VariableType']??-1)!==0||($v['VariableAction']??-1)!==0||!in_array($v['VariableCustomAction']??-1,[0,1],true)
                        ||($existing&&$existing!==$id)||IPS_GetName($id)!==$title.' – Gesamtstatus')
                        throw new RuntimeException('Lokaler Status kollidiert: '.$ident);
                    return $id;
                }
                if($existing){
                    // Previously configured local outputs can survive a renamed/moved ident.
                    if(!IPS_VariableExists($existing)||IPS_InstanceExists(IPS_GetParent($existing)))throw new RuntimeException('Bestehender Gesamtstatus nicht lokal: '.$title);
                    $v=IPS_GetVariable($existing);
                    if(($v['VariableType']??-1)!==0||($v['VariableAction']??-1)!==0||!in_array($v['VariableCustomAction']??-1,[0,1],true)
                        ||IPS_GetName($existing)!==$title.' – Gesamtstatus')
                        throw new RuntimeException('Bestehender Gesamtstatus nicht eindeutig: '.$title);
                    return $existing;
                }
                if(!$apply)return 1; // only an in-memory preview, never stored
                $id=IPS_CreateVariable(0);
                if(!$id)throw new RuntimeException('Variable konnte nicht angelegt werden: '.$title);
                IPS_SetParent($id,$parent);IPS_SetIdent($id,$ident);IPS_SetName($id,$title.' – Gesamtstatus');
                if((int)IPS_GetObjectIDByIdent($ident,$parent)!==$id)throw new RuntimeException('Neue Variable prüfen: #'.$id);
                return $id;
            };
            // The apply click validates a fresh snapshot; a preview is optional.
            if($apply&&IPS_GetScriptContent($edit)!==$raw)throw new RuntimeException('EDIT gleichzeitig geändert.');
            $backup=$apply?$this->catalogBackupCurrentEdit($edit,$raw,'before_ets_light_status'):0;
            if($apply&&$backup<=0)throw new RuntimeException('Backup nicht erstellt.');
            $plan=IAHLightingReview108::bedroomPlan(IAHLightingMigration106::plan($catalog,$valid,[IAHLightingMigration106::class,'command'],$resolveLocal,[IAHLightingMigration106::class,'dimmerPair']));
            $plan=IAHLightingReview109::plan($plan,[IAHLightingMigration106::class,'command'],[IAHLightingReview109::class,'verified'],$resolveLocal,[IAHLightingReview109::class,'lEntranceVerified']);
            $message=($apply?'EDIT geprüft':'Vorschau').': '.count($plan['changes']).' Änderungen. '.implode('; ',$plan['changes']).'. '.implode('; ',$plan['notes']).'. Keine Geräteaktion.';
            if($apply&&$catalog!==$plan['catalog']){
                $next=IAHLightingCatalog::encode($plan['catalog']);
                if(IPS_GetScriptContent($edit)!==$raw)throw new RuntimeException('EDIT geändert; neue lokale Statusvariablen prüfen.');
                // Validate all changed catalog status recipes before storing.
                $rows=IAHLightingCatalog::rows($plan['catalog']);
                foreach($rows as $row)if(in_array($row['title'],$plan['changes'],true))IAHLightingCatalog::validateStatusRule($row,$row['rule']);
                IPS_SetScriptContent($edit,$next);
                if(IPS_GetScriptContent($edit)!==$next)throw new RuntimeException('EDIT Schreibprüfung fehlgeschlagen; Backup #'.$backup);
                $message=$this->refreshLightingView($message.' Backup #'.$backup.'.');
                $this->SetBuffer('ETSStatus103Hash','');
            }elseif(!$apply)$this->SetBuffer('ETSStatus103Hash',$hash);
            if($apply){
                $archive=IAHLightingMigration104::archive();
                $message.=' Archiv neu aktiviert: '.$archive['enabled'].'. '.implode('; ',$archive['errors']);
                if($prodRaw===$raw&&IPS_GetScriptContent($prod)===$prodRaw&&IPS_GetScriptContent($edit)===IAHLightingCatalog::encode($plan['catalog'])&&$catalog!==$plan['catalog']){
                    // Existing backup/verification workflow, only when no unrelated EDIT changes existed.
                    $this->SaveEditToProd();
                    $message.=IPS_GetScriptContent($prod)===IPS_GetScriptContent($edit)?' PROD synchron übernommen.':' PROD nicht übernommen; Meldung prüfen.';
                }elseif($prodRaw!==$raw)$message.=' EDIT hatte weitere Änderungen: PROD bewusst nicht automatisch übernommen.';
                else $message.=' EDIT und PROD bereits synchron; keine neue Katalogänderung.';
                $inventory=IAHLightingMigration104::inventory();
            }
            $this->UpdateFormField('ETSStatus103Notice','caption',$message);
            $this->UpdateFormField('ETSStatus103Inventory','values',IAHLightingCatalog::json($inventory));
            echo $message;
        }catch(Throwable $e){$message='ETS-Lichtstatus: '.$e->getMessage();$this->UpdateFormField('ETSStatus103Notice','caption',$message);echo $message;}
        finally{IPS_SemaphoreLeave($lock);}
    }

    public function ConfigureLightingStatusBatch(string $json,bool $apply=false): void
    {
        try {
            $input=json_decode($json,true,512,JSON_THROW_ON_ERROR);
            if(!is_array($input)||!array_is_list($input)||!count($input)||count($input)>20) throw new RuntimeException('Ungültige Statusliste.');
            $edit=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');$prod=$this->ReadPropertyInteger('RoomsCatalogScriptID');
            if($edit<=0||$prod<=0||$edit===$prod||!IPS_ScriptExists($prod)) throw new RuntimeException('EDIT/PROD nicht getrennt.');
            $original=(string)IPS_GetScriptContent($edit);
            [$catalog,$hash]=IAHLightingCatalog::read($edit);
            if(hash('sha256',$original)!==$hash) throw new RuntimeException('EDIT gleichzeitig geändert.');
            $before=$catalog;$messages=[];$seen=[];
            foreach($input as $patch) {
                if(!is_array($patch)||!is_array($patch['rule']??null)) throw new RuntimeException('Statusregel fehlt.');
                $fields=IAHLightingCatalog::STATUS_FIELDS+['groupRef'=>'','statusFeedbackId'=>0,'brightnessFeedbackId'=>0];
                if(array_diff_key($patch['rule'],$fields)) throw new RuntimeException('Nicht erlaubtes Statusfeld.');
                foreach($patch['rule'] as $name=>$value) if(gettype($value)!==gettype($fields[$name])) throw new RuntimeException('Unpassender Typ: '.$name);
                $rows=IAHLightingCatalog::rows($catalog);
                if(isset($patch['addStatus'])) {
                    $a=$patch['addStatus'];$room=(string)($a['room']??'');$key=(string)($a['key']??'');$title=trim((string)($a['title']??''));$id=(int)($a['statusId']??0);
                    if(!preg_match('/^[a-z0-9_]+$/D',$key)||$title===''||strlen($title)>150||!IPS_VariableExists($id)||(IPS_GetVariable($id)['VariableType']??-1)!==0)
                        throw new RuntimeException('Statusgruppe nicht eindeutig oder Statusvariable fehlt.');
                    $root=&$catalog;if(isset($catalog['rooms'])) $root=&$catalog['rooms'];
                    if(!isset($root[$room]['domains']['licht']['switches'])||!is_array($root[$room]['domains']['licht']['switches'])) throw new RuntimeException('Lichtraum nicht gefunden.');
                    $devices=&$root[$room]['domains']['licht']['switches'];
                    if(!isset($devices[$key])) {
                        foreach($rows as $existing) if(($existing['ids']['status']??0)===$id||($existing['ids']['command']??0)===$id) throw new RuntimeException('Statusvariable bereits im Katalog belegt.');
                        $devices[$key]=['title'=>$title,'state'=>$id,'toggle'=>0,'entityId'=>'light.'.$room.'_'.$key,'order'=>90,'kiEnabled'=>true,'kiReadOnly'=>true,
                            'iconOn'=>'bulb_on.png','iconOff'=>'bulb_off.png','ai'=>['version'=>1,'type'=>'light','variables'=>['power'=>$id,'status'=>$id],'stateMapping'=>['on'=>true,'off'=>false]],
                            'lighting'=>['statusOnly'=>true,'enabled'=>false]];
                    } elseif(($devices[$key]['state']??0)!==$id||!empty($devices[$key]['toggle'])||empty($devices[$key]['lighting']['statusOnly'])) throw new RuntimeException('Statusgruppe kollidiert mit vorhandenem Eintrag.');
                    unset($devices,$root);
                    $rows=IAHLightingCatalog::rows($catalog);
                    $matches=array_filter($rows,static fn($r)=>$r['room']===$room&&($r['path'][count($r['path'])-1]??null)===$key&&($r['ids']['status']??0)===$id&&empty($r['ids']['command']));
                } else {
                    $command=(int)($patch['commandId']??0);$expected=(int)($patch['expectedStatusId']??0);
                    $allowed=array_filter([$expected,(int)($patch['readStatusId']??0),(int)($patch['rule']['statusFeedbackId']??0)]);
                    $matches=array_filter($rows,static fn($r)=>$r['kind']==='light'&&$command>0&&($r['ids']['command']??0)===$command&&in_array($r['ids']['status']??0,$allowed,true));
                }
                if(count($matches)!==1) throw new RuntimeException('Erwarteter Licht-Katalogeintrag nicht eindeutig.');
                $row=reset($matches);$ref=$row['ref'];
                if(isset($seen[$ref])) throw new RuntimeException('Doppelter Eintrag im Status-Batch.');
                $seen[$ref]=true;
                $rule=array_replace($row['rule'],$patch['rule']);
                if(isset($patch['addStatus'])) {$rule['statusOnly']=true;$rule['enabled']=false;}
                // Change only read-side value/status mappings; preserve set/toggle and all permissions.
                if(isset($patch['readBrightnessId'])||isset($patch['readStatusId'])) {
                    if($row['group']!=='dimmers') throw new RuntimeException('Lesezuordnung nur für Dimmeintrag.');
                    $node=&$catalog;foreach($row['path'] as $segment) $node=&$node[$segment];
                    if(isset($patch['readBrightnessId'])) {
                        $id=(int)$patch['readBrightnessId'];
                        if(!IPS_VariableExists($id)||!in_array(IPS_GetVariable($id)['VariableType']??-1,[1,2],true)) throw new RuntimeException('Helligkeitswert fehlt.');
                        $node['value']=$id;$node['ai']['variables']['brightness']=$id;$rule['brightnessFeedbackId']=$id;
                    }
                    if(isset($patch['readStatusId'])) {
                        $id=(int)$patch['readStatusId'];
                        if(!IPS_VariableExists($id)||(IPS_GetVariable($id)['VariableType']??-1)!==0) throw new RuntimeException('Boolean-Status fehlt.');
                        $node['state']=$id;$node['ai']['variables']['power']=$id;$node['ai']['variables']['status']=$id;$rule['statusFeedbackId']=$id;
                    }
                    unset($node);
                }
                if(isset($patch['linkCommandId'])) {
                    $primary=(int)$patch['linkCommandId'];
                    $targets=array_filter($rows,static fn($r)=>$r['room']===$row['room']&&($r['ids']['command']??0)===$primary&&$r['ref']!==$ref);
                    if(count($targets)!==1) throw new RuntimeException('Lichtgruppe nicht eindeutig.');
                    $rule['groupRef']=array_key_first($targets);
                }
                $catalog=IAHLightingCatalog::setRule($catalog,$row['path'],$rule,true);
                $updated=IAHLightingCatalog::rows($catalog);
                IAHLightingCatalog::validateStatusRule($updated[$ref],$rule);
                if(!empty($rule['groupRef'])&&IAHLightingCatalog::groupTarget($updated,$ref)!==$rule['groupRef']) throw new RuntimeException('Lichtgruppen-Verknüpfung ungültig.');
                $messages[]=$row['roomLabel'].' / '.$row['title'];
            }
            if($catalog===$before) {echo 'Bereits konfiguriert. Keine Änderung.';return;}
            if(!$apply) {echo 'Vorschau: '.implode('; ',$messages).'. Nur EDIT; keine Geräteaktionen.';return;}
            $next=IAHLightingCatalog::encode($catalog);
            if((string)IPS_GetScriptContent($edit)!==$original) throw new RuntimeException('EDIT gleichzeitig geändert.');
            $backup=$this->catalogBackupCurrentEdit($edit,$original,'before_status_batch');
            if((string)IPS_GetScriptContent($edit)!==$original) throw new RuntimeException('EDIT gleichzeitig geändert.');
            IPS_SetScriptContent($edit,$next);
            if((string)IPS_GetScriptContent($edit)!==$next) throw new RuntimeException('Schreibverifikation fehlgeschlagen; Backup #'.$backup.' prüfen.');
            echo $this->refreshLightingView('EDIT gespeichert, Backup #'.$backup.'. '.implode('; ',$messages).'. PROD unverändert. Keine Geräteaktionen.');
        } catch(Throwable $e) {echo 'Status-Batch: '.$e->getMessage();}
    }

    public function SaveLightingSettings(string $json,bool $scope=false): void
    {
        try {
            $input=json_decode($json,true,512,JSON_THROW_ON_ERROR);
            $edit=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
            $prod=$this->ReadPropertyInteger('RoomsCatalogScriptID');
            if ($edit<=0||$prod<=0||$edit===$prod||!IPS_ScriptExists($edit)||!IPS_ScriptExists($prod)) throw new RuntimeException('EDIT/PROD nicht getrennt.');
            $original=(string)IPS_GetScriptContent($edit);
            $catalog=IAHVoiceRuleLiteralReader::read($original);
            if (!is_array($catalog)||($input['hash']??'')!==hash('sha256',$original)) throw new RuntimeException('EDIT veraltet, neu laden.');
            $rows=IAHLightingCatalog::rows($catalog);$ref=(string)($input['ref']??'');
            if($scope) {
                if($ref==='global') {$existing=(array)($catalog['global']['lighting']??[]);$effective=array_replace($this->lightingDefaults(),$existing);}
                else {
                    $room=isset($catalog['rooms'])?($catalog['rooms'][$ref]??null):($catalog[$ref]??null);
                    if(!is_array($room)||!isset($room['domains'])) throw new RuntimeException('Raum nicht gefunden.');
                    $existing=(array)($room['lighting']??[]);
                    $effective=array_replace($this->lightingDefaults(),(array)($catalog['global']['lighting']??[]),$existing);
                }
            } else {
                if(($rows[$ref]['kind']??'')!=='light') throw new RuntimeException('Lampe nicht im Katalog.');
                $existing=$rows[$ref]['rule'];
                $local=array_fill_keys(array_keys(IAHLightingBindings::FIELDS),0)+['groupRef'=>'']+IAHHuePowerTopology::FIELDS+IAHLightingCatalog::STATUS_FIELDS+IAHSmartLightingStatus::FIELDS;
                $effective=array_replace($this->lightingDefaults(),$rows[$ref]['effective'],$local,array_intersect_key($existing,$local));
            }
            $reset=($input['inheritAll']??false)===true;
            $rule=$reset?(array_diff_key($existing,$this->lightingDefaults())+array_intersect_key($existing,IAHHuePowerTopology::FIELDS+IAHLightingCatalog::STATUS_FIELDS+IAHSmartLightingStatus::FIELDS)):$existing;
            foreach($this->lightingDefaults() as $key=>$default) {
                if($reset||!array_key_exists($key,$input)||$input[$key]===null||($scope&&in_array($key,$this->lightingDeviceFields(),true))) continue;
                $value=$input[$key];
                if(is_bool($default)) {if(!is_bool($value)) throw new RuntimeException('Ungueltiger Schalterwert.');}
                elseif(is_int($default)) {
                    if(!is_numeric($value)||floor((float)$value)!==(float)$value) throw new RuntimeException('Ganzzahl erwartet.');
                    $value=(int)$value;
                    $min=['sceneMinutes'=>15,'holdSeconds'=>5,'hueStartupSeconds'=>5,'wledFreshSeconds'=>30][$key]??0;
                    $max=['dayBrightness'=>100,'nightBrightness'=>100,'sceneMinutes'=>240,'holdSeconds'=>3600,'luxLimit'=>100*1000,'hueStartupSeconds'=>300,'statusThreshold'=>99,'wledFreshSeconds'=>3600,'manualHoldSeconds'=>3600][$key]??(100*1000);
                    if($value<$min||$value>$max) throw new RuntimeException('Wert ausserhalb des Bereichs: '.$key);
                    if(array_key_exists($key,IAHLightingBindings::FIELDS)&&$value>0&&$value!==($effective[$key]??null)) {
                        if(!IPS_VariableExists($value)||!IAHLightingBindings::validType(IAHLightingBindings::FIELDS[$key],(int)(IPS_GetVariable($value)['VariableType']??-1)))
                            throw new RuntimeException('Rückmeldevariable fehlt oder Variablentyp ist unpassend.');
                    }
                } else {
                    if(!is_string($value)||strlen($value)>match($key){'hueConsumers'=>1024,'hueProfiles','daySceneProfiles','nightSceneProfiles'=>4096,default=>250}) throw new RuntimeException('Ungueltiger Textwert.');
                    if(in_array($key,['dayStart','nightStart'],true)&&!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D',$value)) throw new RuntimeException('Zeitformat HH:MM verwenden.');
                    if(in_array($key,['dayColor','nightColor'],true)&&$value!==''&&!preg_match('/^#[a-fA-F0-9]{6}$/D',$value)) throw new RuntimeException('Farbe als #RRGGBB eingeben.');
                    if(in_array($key,['dayColors','nightColors'],true))IAHAdaptiveLightingCore::palette($value);
                    if(in_array($key,['sceneRotation','dayRotation','nightRotation'],true)&&!in_array($value,$key==='sceneRotation'?['time','activation','shuffle_time','shuffle_activation']:['inherit','time','activation','shuffle_time','shuffle_activation'],true))throw new RuntimeException('Ungültiger Szenenwechsel.');
                    if(in_array($key,['daySceneSet','nightSceneSet'],true)&&!in_array($value,['custom','varied','calm','colorful','daytime','orientation'],true))throw new RuntimeException('Ungültiger Szenensatz.');
                    if(in_array($key,['daySceneProfiles','nightSceneProfiles'],true))IAHLightingScenes::custom($value);
                    if($key==='wledPowerMode'&&!in_array($value,['native','knx'],true))throw new RuntimeException('Ungültige WLED-Versorgung.');
                    if($key==='smartStatusMode'&&!in_array($value,['all_on','any_on'],true))throw new RuntimeException('Ungültiger Gruppenstatus.');
                    if($key==='smartStatusPublishGA'&&$value!==''&&(!preg_match('/^1\/4\/(?:0|[1-9][0-9]{0,2})$/D',$value)||(int)substr($value,4)>255))throw new RuntimeException('Separate Status-GA 1/4/x wählen.');
                    if(in_array($key,['motionRef','luxRef'],true)&&$value!==''&&($rows[$value]['kind']??'')!==($key==='motionRef'?'motion':'lux')) throw new RuntimeException('Sensorreferenz nicht im Katalog.');
                }
                if($key==='groupRef'&&$value!==''&&$value!==($effective[$key]??null)) {
                    $test=$rows;$test[$ref]['rule']['groupRef']=$value;
                    if(IAHLightingCatalog::groupTarget($test,$ref)!==$value) throw new RuntimeException('Haupteintrag muss eine eigenständige Lampe desselben Raums sein.');
                    foreach($rows as $other=>$entry) if($other!==$ref&&($entry['rule']['groupRef']??'')===$ref)
                        throw new RuntimeException('Diese Lampe ist bereits Haupteintrag. Erst vorhandene Verknüpfungen lösen.');
                }
                if(!$reset && $value!==($effective[$key]??null)) $rule[$key]=$value;
            }
            if ($scope) {
                if ($ref==='global') $catalog['global']['lighting']=$rule;
                else {
                    $path=isset($catalog['rooms'])?['rooms',$ref]:[$ref];
                    $room=isset($catalog['rooms'])?($catalog['rooms'][$ref]??null):($catalog[$ref]??null);
                    if(!is_array($room)||!isset($room['domains'])) throw new RuntimeException('Raum nicht gefunden.');
                    $catalog=IAHLightingCatalog::setRule($catalog,$path,$rule,true);
                }
            } else {
                if (($rows[$ref]['kind']??'')!=='light') throw new RuntimeException('Lampe nicht im Katalog.');
                $catalog=IAHLightingCatalog::setRule($catalog,$rows[$ref]['path'],$rule,true);
            }
            if(!$scope) {
                IAHLightingCatalog::validateStatusRule($rows[$ref],$rule);
                $configured=(string)($rule['hueConsumers']??'');
                $entries=IAHHuePowerTopology::parse($configured);
                IAHHuePowerTopology::profiles((string)($rule['hueProfiles']??''),$entries);
                $updatedRows=IAHLightingCatalog::rows($catalog);
                if(!empty($rule['wledInstance'])){
                    $wled=IAHSmartLightingStatus::wledTopology($updatedRows,IAHSmartLightingStatus::selectedWled($updatedRows));
                    if(!($wled[$ref]['valid']??false))throw new RuntimeException($wled[$ref]['error']??'WLED-Zuordnung ungültig.');
                }
                if(!empty($rule['smartStatusPublishGA'])&&empty($rule['smartStatusOutputId']))throw new RuntimeException('Separate Statusvariable auswählen.');
                if(!empty($rule['smartStatusOutputId'])&&!$entries&&empty($rule['wledInstance']))throw new RuntimeException('Zuerst Hue/WLED zuordnen.');
                if($entries) {
                    $topologies=IAHHuePowerTopology::describe(IAHLightingCatalog::rows($catalog));
                    if(!($topologies[$ref]['valid']??false)) throw new RuntimeException($topologies[$ref]['error']??'Hue-Stromversorgung ungültig.');
                }
            }
            if($catalog===IAHVoiceRuleLiteralReader::read($original)) throw new RuntimeException('Keine Aenderung erforderlich.');
            $next=IAHLightingCatalog::encode($catalog);
            if ((string)IPS_GetScriptContent($edit)!==$original) throw new RuntimeException('EDIT gleichzeitig geaendert.');
            $backup=$this->catalogBackupCurrentEdit($edit,$original,'before_lighting_edit');
            if ((string)IPS_GetScriptContent($edit)!==$original) throw new RuntimeException('EDIT gleichzeitig geaendert.');
            IPS_SetScriptContent($edit,$next);
            if ((string)IPS_GetScriptContent($edit)!==$next) throw new RuntimeException('Schreibverifikation fehlgeschlagen; Backup #'.$backup.' pruefen.');
            $message=$this->refreshLightingView('EDIT gespeichert, Backup #'.$backup.'. PROD unveraendert.');
        } catch(Throwable $e) {$message='Licht-EDIT: '.$e->getMessage();}
        $this->UpdateFormField('LightingNotice','caption',$message);
        echo $message;
    }
}


