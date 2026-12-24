<?php
declare(strict_types=1);
require_once __DIR__.'/../../libs/LightingCatalog.php';
require_once __DIR__.'/../../libs/LightingBindings.php';
require_once __DIR__.'/../../libs/HuePowerTopology.php';

trait RCCLightingEditorTrait
{
    private function lightingDefaults(): array
    {
        return ['enabled'=>false,'dayAllowed'=>false,'nightAllowed'=>false,'dayStart'=>'05:00','nightStart'=>'22:00',
            'dayBrightness'=>70,'nightBrightness'=>15,'dayColor'=>'','nightColor'=>'','dayScenes'=>'','nightScenes'=>'',
            'sceneMinutes'=>60,'holdSeconds'=>120,'luxLimit'=>0,'motionRef'=>'','luxRef'=>'','groupRef'=>'']+array_fill_keys(array_keys(IAHLightingBindings::FIELDS),0)+IAHHuePowerTopology::FIELDS;
    }

    private function lightingDeviceFields(): array
    {
        return array_merge(['groupRef'],array_keys(IAHLightingBindings::FIELDS),array_keys(IAHHuePowerTopology::FIELDS));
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
            $localFields=array_fill_keys(array_keys(IAHLightingBindings::FIELDS),0)+['groupRef'=>'']+IAHHuePowerTopology::FIELDS;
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
                'dayScenes'=>'Tag Szenen','nightScenes'=>'Nacht Szenen','sceneMinutes'=>'Szenenintervall min','holdSeconds'=>'Nachlauf s','luxLimit'=>'Lux max (0=aus)',
                'motionRef'=>'Bewegung','luxRef'=>'Luxsensor','colorFeedbackId'=>'Farbstatus-ID','onlineFeedbackId'=>'Online-ID',
                'groupRef'=>'Gemeinsame Lichtregel','statusFeedbackId'=>'Status-Rückmeldung','brightnessFeedbackId'=>'Helligkeits-Rückmeldung',
                'temperatureFeedbackId'=>'Farbtemperatur-ID','effectFeedbackId'=>'Effekt-ID','presetFeedbackId'=>'Preset-ID','sceneFeedbackId'=>'Szenenstatus-ID',
                'hueConsumers'=>'Hue-Instanzen / Online-ID','hueStartupSeconds'=>'Hue Start s','hueProfiles'=>'Hue Einzelprofile (JSON)'];
            foreach ($this->lightingDefaults() as $name=>$default) {
                $edit=['type'=>is_bool($default)?'CheckBox':(is_int($default)?'NumberSpinner':'ValidationTextBox')];
                if ($name==='motionRef'||$name==='luxRef') $edit=['type'=>'Select','options'=>$name==='motionRef'?$motion:$lux];
                if($name==='groupRef') $edit=['type'=>'Select','options'=>$groups];
                if(array_key_exists($name,IAHLightingBindings::FIELDS)) $edit=['type'=>'SelectVariable'];
                $columns[]=['name'=>$name,'caption'=>$captions[$name],'width'=>in_array($name,['motionRef','luxRef','dayScenes','nightScenes','groupRef','hueConsumers','hueProfiles'],true)?'180px':'100px','edit'=>$edit];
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
            return ['type'=>'ExpansionPanel','caption'=>'Adaptive Lichtsteuerung (RoomsCatalog EDIT)','expanded'=>false,'items'=>[
                ['type'=>'Label','name'=>'LightingNotice','caption'=>'Nur Analyse. Keine Geraeteaktionen. Speichern aendert ausschliesslich EDIT; PROD-Uebernahme wie bisher.'],
                ['type'=>'Label','caption'=>'Haus-/Raumvorgaben werden geerbt. Nur geaenderte Werte werden als eigene Vorgabe gespeichert. Vorgaben zurücksetzen entfernt eigene Lichtregeln, nicht den Katalogeintrag oder die explizite Hue-Stromversorgung.'],
                ['type'=>'List','name'=>'LightingScopes','caption'=>'Vorgaben Haus und Raeume','rowCount'=>5,'add'=>false,'delete'=>false,
                    'columns'=>$scopeColumns,'values'=>$scopes,'onEdit'=>$callback('LightingScopes',true,array_values(array_diff($fields,$this->lightingDeviceFields())))],
                ['type'=>'List','name'=>'LightingRows','caption'=>'Vorhandene Licht-Katalogeintraege','rowCount'=>18,'add'=>false,'delete'=>false,
                    'columns'=>$columns,'values'=>$values,'onEdit'=>$callback('LightingRows',false,$fields)],
                ['type'=>'Label','caption'=>'Verknüpfte Zeilen nutzen die Lichtregel des gewählten Haupteintrags im selben Raum. Die ursprünglichen Schalt-/Dimmeinträge und Alexa-Befehle bleiben bestehen. Zusatz-Rückmeldungen sind nur für die passive Analyse.'],
                ['type'=>'Label','caption'=>'KNX-gespeiste Hue: Im bestehenden KNX-Schalteintrag Hue-Instanz-IDs kommagetrennt eintragen; optional Instanz-ID:Online-ID. Zigbee Connectivity wird über Hue-DeviceID und Bridge zugeordnet; deren Statusvariable muss aktiviert sein. Der Lampenstatus ist keine Erreichbarkeit. Einzelprofile sind optionales JSON je Instanz-ID mit dayBrightness, nightBrightness, dayColor, nightColor. Keine neue Geräteliste.'],
                ['type'=>'Button','caption'=>'Hue / WLED / KNX und Lichtgruppen – Vorschläge suchen','onClick'=>'RCC_PreviewLightingBindings($id);'],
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
                ['type'=>'Label','name'=>'LightingProposalNotice','caption'=>'Vorschläge prüfen. Keine automatische Zuordnung oder Zusammenlegung. Szenennamen kommagetrennt (nur Vorschläge); Farbe z.B. #FFAA66.']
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
        foreach($proposals as &$p) {
            $value=$p['field']==='groupRef'?$p['target']:$p['variableId'];
            $p['token']=IAHLightingCatalog::json(['hash'=>$hash,'ref'=>$p['ref'],'field'=>$p['field'],'value'=>$value]);
            $p['accept']=false;
        }
        unset($p);
        return $proposals;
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
                $local=array_fill_keys(array_keys(IAHLightingBindings::FIELDS),0)+['groupRef'=>'']+IAHHuePowerTopology::FIELDS;
                $effective=array_replace($this->lightingDefaults(),$rows[$ref]['effective'],$local,array_intersect_key($existing,$local));
            }
            $reset=($input['inheritAll']??false)===true;
            $rule=$reset?(array_diff_key($existing,$this->lightingDefaults())+array_intersect_key($existing,IAHHuePowerTopology::FIELDS)):$existing;
            foreach($this->lightingDefaults() as $key=>$default) {
                if($reset||!array_key_exists($key,$input)||$input[$key]===null||($scope&&in_array($key,$this->lightingDeviceFields(),true))) continue;
                $value=$input[$key];
                if(is_bool($default)) {if(!is_bool($value)) throw new RuntimeException('Ungueltiger Schalterwert.');}
                elseif(is_int($default)) {
                    if(!is_numeric($value)||floor((float)$value)!==(float)$value) throw new RuntimeException('Ganzzahl erwartet.');
                    $value=(int)$value;
                    $min=['sceneMinutes'=>15,'holdSeconds'=>5,'hueStartupSeconds'=>5][$key]??0;
                    $max=['dayBrightness'=>100,'nightBrightness'=>100,'sceneMinutes'=>240,'holdSeconds'=>3600,'luxLimit'=>100*1000,'hueStartupSeconds'=>300][$key]??(100*1000);
                    if($value<$min||$value>$max) throw new RuntimeException('Wert ausserhalb des Bereichs: '.$key);
                    if(array_key_exists($key,IAHLightingBindings::FIELDS)&&$value>0&&$value!==($effective[$key]??null)) {
                        if(!IPS_VariableExists($value)||!IAHLightingBindings::validType(IAHLightingBindings::FIELDS[$key],(int)(IPS_GetVariable($value)['VariableType']??-1)))
                            throw new RuntimeException('Rückmeldevariable fehlt oder Variablentyp ist unpassend.');
                    }
                } else {
                    if(!is_string($value)||strlen($value)>match($key){'hueConsumers'=>1024,'hueProfiles'=>4096,default=>250}) throw new RuntimeException('Ungueltiger Textwert.');
                    if(in_array($key,['dayStart','nightStart'],true)&&!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D',$value)) throw new RuntimeException('Zeitformat HH:MM verwenden.');
                    if(in_array($key,['dayColor','nightColor'],true)&&$value!==''&&!preg_match('/^#[a-fA-F0-9]{6}$/D',$value)) throw new RuntimeException('Farbe als #RRGGBB eingeben.');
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
                $configured=(string)($rule['hueConsumers']??'');
                $entries=IAHHuePowerTopology::parse($configured);
                IAHHuePowerTopology::profiles((string)($rule['hueProfiles']??''),$entries);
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
            $this->reloadAllFromCatalog();
            $this->RefreshVisibleLists();
            [$values,$scopes]=$this->lightingFormData();
            $this->UpdateFormField('LightingRows','values',IAHLightingCatalog::json($values));
            $this->UpdateFormField('LightingScopes','values',IAHLightingCatalog::json($scopes));
            $this->UpdateFormField('LightingProposals','values','[]');
            $this->UpdateFormField('LightingProposalNotice','caption','EDIT geändert; Vorschläge bei Bedarf neu suchen.');
            $message='EDIT gespeichert, Backup #'.$backup.'. PROD unveraendert.';
        } catch(Throwable $e) {$message='Licht-EDIT: '.$e->getMessage();}
        $this->UpdateFormField('LightingNotice','caption',$message);
        echo $message;
    }
}
