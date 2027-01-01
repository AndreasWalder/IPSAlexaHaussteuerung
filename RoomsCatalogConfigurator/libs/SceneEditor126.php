<?php
declare(strict_types=1);
require_once __DIR__.'/../../libs/DynamicScenes126.php';
require_once __DIR__.'/SceneForm128.php';
trait RCCSceneEditor126
{
    private function sceneEditor126(array $cat,array $motion,array $lux):array
    {
        try{
            $targets=IAHDynamicScenes126::targets(IAHLightingCatalog::rows($cat));
            $scenes=IAHDynamicScenes126::scenes($cat);
            $hash=hash('sha256',serialize($cat));$prodScenes=null;
            try{[$prod]=IAHLightingCatalog::read($this->ReadPropertyInteger('RoomsCatalogScriptID'));$prodScenes=IAHDynamicScenes126::scenes($prod);}catch(Throwable $e){}
            $rooms=['all'=>'Raumübergreifend'];
            foreach($cat['rooms']??$cat as $k=>$r)if(isset($r['domains']['licht'])&&$k!=='global')$rooms[$k]=$r['display']??$k;
            $select=static fn($opts)=>['type'=>'Select','options'=>array_map(static fn($v,$c)=>['value'=>$v,'caption'=>$c],array_keys($opts),array_values($opts))];
            $number=static fn($min,$max)=>['type'=>'NumberSpinner','minimum'=>$min,'maximum'=>$max];
            $text=['type'=>'ValidationTextBox'];$bool=['type'=>'CheckBox'];
            $header=[
                'room'=>['Raum',$select($rooms)],'name'=>['Szenenname',$text],'period'=>['Betriebsart',$select(IAHDynamicScenes126::PERIODS)],
                'trigger'=>['Szenenwechsel',$select(IAHDynamicScenes126::MODES)],'hold'=>['Manuelle Sperre (min)',$number(0,1440)],
                'powerTrigger'=>['Einschalt-Rückmeldung',['type'=>'SelectVariable']],
                'motion'=>['Bewegungsmelder',['type'=>'Select','options'=>$motion]],'lux'=>['Helligkeitssensor',['type'=>'Select','options'=>$lux]],
                'limit'=>['Unter Lux',$number(1,200*1000)],'clock'=>['Uhrzeit (HH:MM)',$text],'minutes'=>['Intervall (min)',$number(1,1440)],
                'rotation'=>['Wechselgruppe',$text],'shuffle'=>['Zufälliger Wechsel',$bool],'button'=>['Glastaster – separater EIN-Impuls',['type'=>'SelectVariable']],
                'alexa'=>['Alexa erlauben',$bool],'enabled'=>['Freigabe für PROD',$bool]];
            $opts=[];
            foreach($targets as $id=>$t){
                $caps=array_map(static fn($role)=>['power'=>'EIN/AUS','dim'=>'%','rgb'=>'RGB','ct'=>'Weiß','effect'=>'Effekt','preset'=>'Preset'][$role],array_keys($t['ids']));
                $opts[$id]=$t['name'].' · '.implode(', ',$caps);
            }
            natcasesort($opts);
            foreach($scenes as $s)foreach($s['lamps'] as $l)$opts[$l['target']]??='Nicht mehr zugeordnet · '.$l['target'];
            $fields=['target'=>['Lampe',$select($opts)],'type'=>['Aktion',$select(IAHDynamicScenes126::TYPES)],
                'percent'=>['Helligkeit %',$number(0,100)],'color'=>['Farbe',['type'=>'SelectColor','allowTransparent'=>false]],
                'ct'=>['Farbtemperatur (Mired)',$number(153,500)],'preset'=>['Preset Nr.',$number(1,250)],'effect'=>['Effekt Nr.',$number(0,255)],'offAfter'=>['Automatisch AUS (s)',$number(0,3600)],'wledAddress'=>['WLED IPv4 (Rückmeldung)',$text],'rebind'=>['Zuordnung neu bestätigen',$bool]];
            $defaults=['target'=>array_key_first($opts)??'','type'=>'on','percent'=>0,'color'=>0xFFBB66,'ct'=>370,'preset'=>1,'effect'=>0,'offAfter'=>0,'wledAddress'=>'','rebind'=>false];
            $columns=static function($fields,$defaults,$visible){
                $cols=[['name'=>'uid','caption'=>'ID','visible'=>false,'add'=>'','save'=>true]];
                foreach($fields as $k=>[$label,$edit])$cols[]=['name'=>$k,'caption'=>$label,'visible'=>isset($visible[$k]),'width'=>$visible[$k]??'0px','add'=>$defaults[$k],'edit'=>$edit,'save'=>true];
                return $cols;
            };
            $form=static function($fields){
                $items=[];foreach($fields as $k=>[$label,$edit])$items[]=RCCSceneForm128::field($k,$label,$edit);
                return $items;
            };
            $lampList=['type'=>'List','name'=>'SceneLamps128','caption'=>'Lampen und Aktionen dieser Szene','add'=>true,'delete'=>true,'rowCount'=>15,
                'columns'=>$columns($fields,$defaults,['target'=>'auto','type'=>'120px','percent'=>'100px','color'=>'75px','ct'=>'110px','preset'=>'90px','effect'=>'90px','offAfter'=>'120px']),
                'form'=>$form($fields),'values'=>[]];
            $cols=$columns($header,IAHDynamicScenes126::DEFAULTS,['room'=>'135px','name'=>'auto','period'=>'90px','trigger'=>'165px','hold'=>'100px','enabled'=>'100px']);
            $cols[]=['name'=>'SceneLamps128','visible'=>false,'add'=>[],'edit'=>['type'=>'List'],'save'=>true];
            $cols[]=['name'=>'lampCount128','caption'=>'Lampen','width'=>'80px','save'=>false,'add'=>0];
            $cols[]=['name'=>'prodState128','caption'=>'EDIT / PROD','width'=>'150px','save'=>false,'add'=>'Neu in EDIT'];
            $values=[];
            foreach($scenes as $id=>$s)$values[]=['uid'=>$id,'SceneLamps128'=>RCCSceneForm128::lampRows($s['lamps']),
                'lampCount128'=>count($s['lamps']),'prodState128'=>$prodScenes===null?'PROD nicht lesbar':RCCSceneForm128::sceneState($s,$prodScenes[$id]??null)]+array_intersect_key($s+IAHDynamicScenes126::DEFAULTS,$header);
            $list=['type'=>'List','name'=>'Scenes126','caption'=>'Lichtszenen','add'=>true,'delete'=>false,'rowCount'=>8,'columns'=>$cols,'values'=>$values,
                'form'=>[['type'=>'RowLayout','items'=>[
                    ['type'=>'ColumnLayout','items'=>$form($header)],
                    ['type'=>'ColumnLayout','items'=>[$lampList,
                        ['type'=>'Label','caption'=>'Lampen hier hinzufügen, bearbeiten oder entfernen. OK im Szenendialog speichert alles gemeinsam in EDIT. Abbrechen verwirft alle Änderungen.'],
                        ['type'=>'Label','caption'=>'WLED-Preset: Aktion WLED-Preset wählen, nicht EIN. Bei Dimmen muss Prozent größer als 0 sein. WLED IPv4 für echte Preset-Bestätigung, optional Automatisch AUS in Sekunden.'],
                        ['type'=>'Label','caption'=>'Bei Änderungen der Lampen einer bereits freigegebenen Szene anschließend Freigabe erneut bestätigen.']]]]]]];
            // Save only the parent dialog. The nested list has no write callbacks.
            $pairs=['"uid"=>($Scenes126["uid"]??"")','"lamps128"=>($Scenes126["SceneLamps128"]??null)'];
            foreach(IAHDynamicScenes126::DEFAULTS as $field=>$default)$pairs[]=var_export($field,true).' => ($Scenes126['.var_export($field,true).'] ?? '.var_export($default,true).')';
            foreach(['onAdd'=>'add','onEdit'=>'edit'] as $event=>$op)$list[$event]='RCC_ChangeScene126($id,"'.$hash.'","","Scenes126'.$op.'",json_encode(['.implode(',',$pairs).']));';
            $items=[['type'=>'Label','caption'=>'Über das Zahnrad Szeneneinstellungen und Lampen gemeinsam bearbeiten. Die Hilfe (?) erklärt jeden Wert. Nur gespeichertes EDIT kann getestet oder nach PROD übernommen werden.'],
                $list];
            foreach(['preview'=>'Vorschau und Schaltwege prüfen','live127'=>'Ausgewählte Szene starten (EDIT-Livetest)','json127'=>'JSON der ausgewählten Szene für Analyse','copy'=>'Szene duplizieren','delete'=>'Szene löschen','test'=>'Gespeicherte PROD-Szene testen'] as $op=>$caption){
                $b=['type'=>'Button','caption'=>$caption,'enabled'=>(bool)$scenes,'onClick'=>'RCC_ChangeScene126($id,"'.$hash.'","","'.$op.'",json_encode(["uid"=>$Scenes126["uid"]??""]));'];
                if(in_array($op,['delete','live127','test'],true))$b['confirm']=$op==='delete'?'Markierte Szene in EDIT löschen?':'Markierte Szene jetzt tatsächlich schalten?';
                $items[]=$b;
            }
            return ['type'=>'ExpansionPanel','caption'=>'Dynamische Lichtszenen','expanded'=>$this->GetBuffer('SceneSelection126')!=='','items'=>$items];
        }catch(Throwable $e){return ['type'=>'Label','caption'=>'Szeneneditor · '.$e->getMessage()];}
    }

    private function sceneDiagnostic127(array $cat,array $rows,string $key,int $prod):array
    {
        $scene=IAHDynamicScenes126::scenes($cat)[$key];
        $out=['schema'=>'lightScene127','at'=>date(DATE_ATOM),'source'=>'EDIT','key'=>$key,'scene'=>$scene,'warnings'=>[]];
        $read=[IAHLightingCatalog::class,'value'];
        $targets=[];
        try{[$live]=IAHLightingCatalog::read($prod);$out['prodIdentical']=(IAHDynamicScenes126::scenes($live)[$key]??null)===$scene;}
        catch(Throwable $e){$out['prodError']=$e->getMessage();}
        try{$targets=IAHDynamicScenes126::targets($rows);}catch(Throwable $e){$out['warnings'][]=$e->getMessage();}
        $out['lamps']=[];
        foreach($scene['lamps'] as $l){
            $t=$targets[$l['target']]??null;$entry=['settings'=>$l,'target'=>$t,'current'=>[]];
            if($t){
                $ids=array_unique(array_filter(array_merge(array_values($t['ids']),array_keys($t['feeds']),[$t['status']??0,$t['online']??0])));
                foreach($ids as $id)$entry['current'][$id]=$read($id);
                $entry['bindingMatches']=$t['signature']===($l['signature']??'');
            }
            if(($l['type']??'')==='on'&&($l['preset']??1)>1)$out['warnings'][]=($t['name']??$l['target']).' · EIN ignoriert Preset '.$l['preset'];
            $out['lamps'][]=$entry;
        }
        try{IAHDynamicScenes126::header($scene,$rows);$out['headerValid']=true;}
        catch(Throwable $e){$out['headerValid']=false;$out['warnings'][]=$e->getMessage();}
        foreach(['manual'=>false,'automatic'=>true] as $k=>$auto){
            try{$out['plans'][$k]=IAHDynamicScenes126::plan($scene,$targets,$auto);}
            catch(Throwable $e){$out['plans'][$k]=['blocked'=>$e->getMessage()];}
        }
        foreach(['motion','lux'] as $k){
            $ref=$scene[$k]??'';
            if($ref==='')continue;
            $r=$rows[$ref]??[];$id=$r['ids'][$k]??0;
            $out['sensors'][$k]=['ref'=>$ref,'name'=>$r['title']??'', 'id'=>$id,'feedback'=>$read($id)];
        }
        if(IAHDynamicScenes126::isPowerTrigger127($scene)){
            try{$out['powerTrigger']=IAHDynamicScenes126::powerInputs127($scene,$targets,$read);}
            catch(Throwable $e){$out['warnings'][]=$e->getMessage();}
        }
        require_once __DIR__.'/../../libs/HouseMode.php';
        try{$out['houseMode']=IAHHouseMode::current();}catch(Throwable $e){$out['warnings'][]='Tag/Nacht · '.$e->getMessage();}
        $ids=IPS_GetInstanceListByModuleID(IAHDynamicScenes126::MODULE);
        if(count($ids)===1){
            try{
                $id=$ids[0];$cfg=json_decode(IPS_GetConfiguration($id),true)?:[];
                $out['execution']=['instance'=>$id]+array_intersect_key($cfg,array_flip(['Active','SceneActions126','SceneAuto126','Interval','CatalogScriptID']));
                $rid=@IPS_GetObjectIDByIdent('Analysis',$id);
                $report=$rid?json_decode((string)GetValue($rid),true):[];
                $dynamic=$report['dynamicScenes126']??[];
                $out['lastAnalysis']=['at'=>$report['at']??null,'items'=>array_values(array_filter($dynamic['items']??[],static fn($r)=>($r['key']??'')===$key)),
                    'history'=>array_values(array_filter($dynamic['history']??[],static fn($r)=>($r['name']??'')===$scene['name'])),
                    'pending'=>array_intersect_key($dynamic['pending']??[],array_flip([$key,'edit:'.$key])),
                    'followups'=>array_values(array_filter($dynamic['followups']??[],static fn($r)=>in_array($r['key']??'',[$key,'edit:'.$key],true)))];
            }catch(Throwable $e){$out['warnings'][]='Lichtdiagnose · '.$e->getMessage();}
        }else $out['warnings'][]='Keine eindeutige Lichtsteuerungsinstanz';
        return $out;
    }

    public function ChangeScene126(string $hash,string $key,string $op,string $json):void
    {
        try{
            $edit=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');$prod=$this->ReadPropertyInteger('RoomsCatalogScriptID');
            IAHDynamicScenes126::check($edit>0&&$prod>0&&$edit!==$prod&&IPS_ScriptExists($prod),'EDIT und PROD prüfen');
            [$cat,$version]=IAHLightingCatalog::read($edit);$original=IPS_GetScriptContent($edit);
            IAHDynamicScenes126::check(hash('sha256',serialize($cat))===$hash&&hash('sha256',$original)===$version,'EDIT wurde geändert. Formular neu laden.');
            $input=json_decode($json,true,16,JSON_THROW_ON_ERROR);
            $scenes=IAHDynamicScenes126::scenes($cat);$rows=IAHLightingCatalog::rows($cat);
            $uid=$input['uid']??'';
            if($op==='open'||$op==='Scenes126edit'||$key==='')$key=$uid;
            if($op!=='Scenes126add')IAHDynamicScenes126::check(isset($scenes[$key]),'Szene markieren');
            if($op==='open'){$this->SetBuffer('SceneSelection126',$key);$this->ReloadForm();return;}
            if($op==='Scenes126add'||$op==='Scenes126edit'){
                if($op==='Scenes126add')$key='ds'.bin2hex(random_bytes(6));
                $s=array_replace(IAHDynamicScenes126::DEFAULTS,array_intersect_key($input,IAHDynamicScenes126::DEFAULTS));
                $s['rotation']=trim($s['rotation']);
                $s['name']=trim($s['name']);$oldLamps=$scenes[$key]['lamps']??[];
                $s['lamps']=$oldLamps;
                if(array_key_exists('lamps128',$input)&&$input['lamps128']!==null){
                    IAHDynamicScenes126::check(is_array($input['lamps128']),'Lampenliste ungültig');
                    $targets=IAHDynamicScenes126::targets($rows);
                    $s['lamps']=RCCSceneForm128::saveLamps($input['lamps128'],$oldLamps,$targets);
                    if($s['lamps']&&$s['lamps']!==$oldLamps)IAHDynamicScenes126::plan($s,$targets,false);
                    if(($scenes[$key]['enabled']??false)&&$s['lamps']!==$oldLamps)$s['enabled']=false;
                }
                IAHDynamicScenes126::header($s,$rows);
                foreach($scenes as $id=>$other)if($id!==$key){
                    IAHDynamicScenes126::check(strcasecmp($s['name'],$other['name'])!==0,'Name bereits vergeben');
                    if($s['rotation']!==''&&$s['rotation']===$other['rotation'])
                        IAHDynamicScenes126::check($s['shuffle']===($other['shuffle']??false),'Zufall für dieselbe Wechselgruppe einheitlich wählen');
                    IAHDynamicScenes126::check(!$s['button']||$s['button']!==$other['button'],'Taster bereits belegt');
                }
                if($s['enabled'])IAHDynamicScenes126::plan($s,IAHDynamicScenes126::targets($rows),$s['trigger']!=='manual');
                $scenes[$key]=$s;
            }elseif($op==='copy'){
                $s=$scenes[$key];$key='ds'.bin2hex(random_bytes(6));$s['name'].=' Kopie '.substr($key,-4);
                $s['button']=0;$s['enabled']=$s['alexa']=false;$scenes[$key]=$s;
            }elseif($op==='delete'){unset($scenes[$key]);$key='';}
            elseif($op==='remove'){
                IAHDynamicScenes126::check(isset($scenes[$key]['lamps'][$uid]),'Lampe markieren');
                unset($scenes[$key]['lamps'][$uid]);$scenes[$key]['enabled']=false;
            }elseif(in_array($op,['Lamps126add','Lamps126edit'],true)){
                if($op==='Lamps126add')$uid='l'.bin2hex(random_bytes(5));
                else IAHDynamicScenes126::check(isset($scenes[$key]['lamps'][$uid]),'Lampe fehlt');
                $targets=IAHDynamicScenes126::targets($rows);
                IAHDynamicScenes126::check(isset($targets[$input['target']]),'Ziel nicht verfügbar');
                $input['uid']=$uid;$input['signature']=$targets[$input['target']]['signature'];
                $scenes[$key]['lamps'][$uid]=$input;$scenes[$key]['enabled']=false;
                IAHDynamicScenes126::plan($scenes[$key],$targets,false);
            }elseif($op==='json127'){
                echo json_encode($this->sceneDiagnostic127($cat,$rows,$key,$prod),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
                return;
            }elseif($op==='live127'){
                $ids=IPS_GetInstanceListByModuleID(IAHDynamicScenes126::MODULE);
                IAHDynamicScenes126::check(count($ids)===1&&function_exists('IAL_TestEditScene127')&&IAHLightingCatalog::resolve(IPS_GetProperty($ids[0],'CatalogScriptID'))===$prod,'Lichtinstanz oder PROD-Zuordnung prüfen');
                echo IAL_TestEditScene127($ids[0],$this->InstanceID,$key,$version);return;
            }elseif($op==='preview'||$op==='test'){
                $s=$scenes[$key];$plan=IAHDynamicScenes126::plan($s,IAHDynamicScenes126::targets($rows),$s['trigger']!=='manual');
                if($op==='preview'){
                    $lines=['Vorschau ohne Geräteaktion'];
                    foreach($plan['feeds'] as $id=>$cmd)$lines[]='Versorgung #'.$id.' · '.($cmd?'bei Bedarf EIN über #'.$cmd:'extern einschalten');
                    foreach($plan['writes'] as $id=>$v)$lines[]=$plan['checks'][$id][0].' · '.$plan['checks'][$id][1].' #'.$id.' → '.json_encode($v);
                    foreach($plan['follow'] as $j)$lines[]=$j['name'].' · '.($j['preset']!==null?($j['address']!==''?'Preset-Istwertprüfung':'Preset ohne unabhängige Bestätigung'):'').' · AUS nach '.$j['offAfter'].' s (0 = aus)';
                    echo implode("\n",$lines);return;
                }
                [$live]=IAHLightingCatalog::read($prod);
                $ids=IPS_GetInstanceListByModuleID(IAHDynamicScenes126::MODULE);
                IAHDynamicScenes126::check((IAHDynamicScenes126::scenes($live)[$key]??null)===$s&&count($ids)===1&&function_exists('IAL_RunScene126')&&IAHLightingCatalog::resolve(IPS_GetProperty($ids[0],'CatalogScriptID'))===$prod,'PROD-Szene oder Lichtinstanz abweichend');
                echo IAL_RunScene126($ids[0],$key,'Symcon');return;
            }else throw new RuntimeException('Unbekannte Aktion');
            $cat['global']['dynamicScenes126']=$scenes;$next=IAHLightingCatalog::encode($cat);
            IAHDynamicScenes126::check(IPS_GetScriptContent($edit)===$original,'EDIT veraltet');
            $backup=$this->catalogBackupCurrentEdit($edit,$original,'before_scene126');
            IAHDynamicScenes126::check($backup>0&&IPS_GetScriptContent($edit)===$original,'Backup oder EDIT prüfen');
            IPS_SetScriptContent($edit,$next);
            IAHDynamicScenes126::check(IPS_GetScriptContent($edit)===$next,'Schreibprüfung fehlgeschlagen · Backup #'.$backup);
            $this->SetBuffer('SceneSelection126',$key);$this->ReloadForm();
        }catch(Throwable $e){$this->ReloadForm();echo 'Szene · '.$e->getMessage();}
    }
}
