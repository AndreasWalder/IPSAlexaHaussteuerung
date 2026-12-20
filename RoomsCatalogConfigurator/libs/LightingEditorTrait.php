<?php
declare(strict_types=1);
require_once __DIR__.'/../../libs/LightingCatalog.php';

trait RCCLightingEditorTrait
{
    private function lightingDefaults(): array
    {
        return ['enabled'=>false,'dayAllowed'=>false,'nightAllowed'=>false,'dayStart'=>'05:00','nightStart'=>'22:00',
            'dayBrightness'=>70,'nightBrightness'=>15,'dayColor'=>'','nightColor'=>'','dayScenes'=>'','nightScenes'=>'',
            'sceneMinutes'=>60,'holdSeconds'=>120,'luxLimit'=>0,'motionRef'=>'','luxRef'=>'','colorFeedbackId'=>0,'onlineFeedbackId'=>0];
    }

    private function lightingFormData(): array
    {
        $id=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
        if ($id<=0 || $id===$this->ReadPropertyInteger('RoomsCatalogScriptID') || !IPS_ScriptExists($id)) throw new RuntimeException('EDIT und PROD getrennt konfigurieren.');
        [$catalog,$hash]=IAHLightingCatalog::read($id);
        $rows=IAHLightingCatalog::rows($catalog);
        $motion=[['caption'=>'Nicht zugeordnet','value'=>'']];
        $lux=$motion;$values=[];
        foreach($rows as $ref=>$row) {
            $option=['caption'=>$row['roomLabel'].' / '.$row['title'],'value'=>$ref];
            if($row['kind']==='motion') $motion[]=$option;
            if($row['kind']==='lux') $lux[]=$option;
            if($row['kind']!=='light') continue;
            $values[]=array_replace($this->lightingDefaults(),$row['effective'],['ref'=>$ref,'hash'=>$hash,'room'=>$row['roomLabel'],'title'=>$row['title'],'group'=>$row['group'],'inheritAll'=>false]);
        }
        // Scope rows contain defaults, not duplicate devices.
        $scopes=[array_replace($this->lightingDefaults(),(array)($catalog['global']['lighting']??[]),['ref'=>'global','hash'=>$hash,'room'=>'Ganzes Haus (Vorgabe)','inheritAll'=>false])];
        $rooms=$catalog['rooms']??$catalog;
        foreach ($rooms as $key=>$room) {
            if ($key==='global'||!is_array($room)||!isset($room['domains'])) continue;
            $scopes[]=array_replace($this->lightingDefaults(),(array)($catalog['global']['lighting']??[]),(array)($room['lighting']??[]),['ref'=>(string)$key,'hash'=>$hash,'room'=>(string)($room['display']??$key),'inheritAll'=>false]);
        }
        return [$values,$scopes,$motion,$lux];
    }

    private function lightingPanel(): array
    {
        try {
            [$values,$scopes,$motion,$lux]=$this->lightingFormData();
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
                'motionRef'=>'Bewegung','luxRef'=>'Luxsensor','colorFeedbackId'=>'Farbstatus-ID','onlineFeedbackId'=>'Online-ID'];
            foreach ($this->lightingDefaults() as $name=>$default) {
                $edit=['type'=>is_bool($default)?'CheckBox':(is_int($default)?'NumberSpinner':'ValidationTextBox')];
                if ($name==='motionRef'||$name==='luxRef') $edit=['type'=>'Select','options'=>$name==='motionRef'?$motion:$lux];
                $columns[]=['name'=>$name,'caption'=>$captions[$name],'width'=>in_array($name,['motionRef','luxRef','dayScenes','nightScenes'],true)?'180px':'100px','edit'=>$edit];
            }
            $columns[]=['name'=>'inheritAll','caption'=>'Vorgaben zuruecksetzen','width'=>'150px','edit'=>['type'=>'CheckBox']];
            $scopeColumns=array_values(array_filter($columns,static fn($c)=>!in_array($c['name'],['title','group','colorFeedbackId','onlineFeedbackId'],true)));
            $callback=static function(string $list,bool $scope,array $fields):string {
                $pairs=[];
                foreach (array_merge(['ref','hash','inheritAll'],$fields) as $key) $pairs[]=var_export($key,true).' => ($'.$list.'['.var_export($key,true).'] ?? null)';
                return 'RCC_SaveLightingSettings($id, json_encode(['.implode(',',$pairs).']), '.($scope?'true':'false').');';
            };
            $fields=array_keys($this->lightingDefaults());
            return ['type'=>'ExpansionPanel','caption'=>'Adaptive Lichtsteuerung (RoomsCatalog EDIT)','expanded'=>false,'items'=>[
                ['type'=>'Label','name'=>'LightingNotice','caption'=>'Nur Analyse. Keine Geraeteaktionen. Speichern aendert ausschliesslich EDIT; PROD-Uebernahme wie bisher.'],
                ['type'=>'Label','caption'=>'Haus-/Raumvorgaben werden geerbt. Nur geaenderte Werte werden als eigene Vorgabe gespeichert. Vorgaben zuruecksetzen entfernt eigene Lichtregeln, nicht den Katalogeintrag.'],
                ['type'=>'List','name'=>'LightingScopes','caption'=>'Vorgaben Haus und Raeume','rowCount'=>5,'add'=>false,'delete'=>false,
                    'columns'=>$scopeColumns,'values'=>$scopes,'onEdit'=>$callback('LightingScopes',true,array_values(array_diff($fields,['colorFeedbackId','onlineFeedbackId'])))],
                ['type'=>'List','name'=>'LightingRows','caption'=>'Vorhandene Licht-Katalogeintraege','rowCount'=>18,'add'=>false,'delete'=>false,
                    'columns'=>$columns,'values'=>$values,'onEdit'=>$callback('LightingRows',false,$fields)],
                ['type'=>'Label','caption'=>'Szenennamen kommagetrennt (nur Vorschlaege); Farbe z.B. #FFAA66. Gruppen/Dimmer koennen dieselbe physische Lampe repraesentieren.']
            ]];
        } catch(Throwable $e) {
            return ['type'=>'ExpansionPanel','caption'=>'Adaptive Lichtsteuerung','expanded'=>false,'items'=>[['type'=>'Label','caption'=>$e->getMessage()]]];
        }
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
                $effective=array_replace($this->lightingDefaults(),$rows[$ref]['effective']);
            }
            $reset=($input['inheritAll']??false)===true;
            $rule=$reset?array_diff_key($existing,$this->lightingDefaults()):$existing;
            foreach($this->lightingDefaults() as $key=>$default) {
                if(!array_key_exists($key,$input)||$input[$key]===null) continue;
                $value=$input[$key];
                if(is_bool($default)) {if(!is_bool($value)) throw new RuntimeException('Ungueltiger Schalterwert.');}
                elseif(is_int($default)) {
                    if(!is_numeric($value)||floor((float)$value)!==(float)$value) throw new RuntimeException('Ganzzahl erwartet.');
                    $value=(int)$value;
                    $min=['sceneMinutes'=>15,'holdSeconds'=>5][$key]??0;
                    $max=['dayBrightness'=>100,'nightBrightness'=>100,'sceneMinutes'=>240,'holdSeconds'=>3600,'luxLimit'=>100*1000][$key]??(100*1000);
                    if($value<$min||$value>$max) throw new RuntimeException('Wert ausserhalb des Bereichs: '.$key);
                    if(in_array($key,['colorFeedbackId','onlineFeedbackId'],true)&&$value>0&&!IPS_VariableExists($value)) throw new RuntimeException('Rueckmeldevariable fehlt.');
                } else {
                    if(!is_string($value)||strlen($value)>250) throw new RuntimeException('Ungueltiger Textwert.');
                    if(in_array($key,['dayStart','nightStart'],true)&&!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D',$value)) throw new RuntimeException('Zeitformat HH:MM verwenden.');
                    if(in_array($key,['dayColor','nightColor'],true)&&$value!==''&&!preg_match('/^#[a-fA-F0-9]{6}$/D',$value)) throw new RuntimeException('Farbe als #RRGGBB eingeben.');
                    if(in_array($key,['motionRef','luxRef'],true)&&$value!==''&&($rows[$value]['kind']??'')!==($key==='motionRef'?'motion':'lux')) throw new RuntimeException('Sensorreferenz nicht im Katalog.');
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
            $message='EDIT gespeichert, Backup #'.$backup.'. PROD unveraendert.';
        } catch(Throwable $e) {$message='Licht-EDIT: '.$e->getMessage();}
        $this->UpdateFormField('LightingNotice','caption',$message);
        echo $message;
    }
}
