<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/FormRefresh.php';
require_once __DIR__.'/../libs/Stability131.php';
require_once __DIR__.'/../libs/AdaptiveLightingCore.php';
require_once __DIR__.'/../libs/HouseMode.php';
require_once __DIR__.'/../libs/LightingTransition.php';
require_once __DIR__.'/../libs/LightingRecovery106.php';
require_once __DIR__.'/../libs/LightingReview107.php';
require_once __DIR__.'/../libs/LegacyLightingPatch108.php';

require_once __DIR__.'/../libs/SceneRuntime126.php';
class IPSAdaptiveLighting extends IPSModule
{
    use IAHFormRefresh, IAHSceneRuntime126;
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyBoolean('SceneActions126',false);
        $this->RegisterPropertyBoolean('SceneAuto126',false);
        $this->RegisterAttributeString('SceneButtons126','{}');
        $this->RegisterAttributeString('ScenePowerInputs128','{}');
        $this->RegisterAttributeString('SceneState126','{}');
        $this->RegisterPropertyBoolean('Active',false);
        $this->RegisterPropertyInteger('CatalogScriptID',0);
        $this->RegisterPropertyInteger('Interval',10);
        $this->RegisterPropertyString('ReportRoom','');
        $this->RegisterPropertyInteger('HandoverGraceSeconds',90);
        $this->RegisterPropertyString('SceneRecoveryRules','[]');
        $this->RegisterPropertyBoolean('KitchenSceneReturn',false);
        $this->RegisterPropertyBoolean('BadSceneReturn108',false);
        $this->RegisterPropertyBoolean('CorridorHandoverCorrection',false);
        $this->RegisterAttributeString('RecoveryAttempts','{}');
        $this->RegisterAttributeString('Memory','{}');
        $this->RegisterVariableString('Summary','Zusammenfassung','',0);
        $this->RegisterVariableString('Analysis','Lichtanalyse JSON','',1);
        $this->RegisterTimer('Analyse',0,'IAL_Tick($_IPS["TARGET"], true);');
        $this->RegisterTimer('ScenePending128',0,'IAL_SceneFast128($_IPS["TARGET"]);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->sceneButtons126([]);
        $this->SetTimerInterval('ScenePending128',0);
        $state=json_decode($this->ReadAttributeString('SceneState126'),true)?:[];
        unset($state['pending'],$state['previous'],$state['follow129']);
        $this->WriteAttributeString('SceneState126',json_encode($state));
        $this->SetTimerInterval('Analyse',$this->ReadPropertyBoolean('Active')?max(5,min(60,$this->ReadPropertyInteger('Interval')))*1000:0);
        if (!$this->ReadPropertyBoolean('Active')) {
            $this->WriteAttributeString('Memory','{}');
            $this->SetValue('Summary','Analyse deaktiviert. Keine Geraeteaktionen.');
            $this->SetValue('Analysis','{}');
        }
    }

    public function Tick(bool $allowActions=false): void
    {
        IAHStability131::guard("IALTick131.".$this->InstanceID,fn()=> $this->tickOnce131($allowActions));
    }

    private function tickOnce131(bool $allowActions):void
    {
        if (!$this->ReadPropertyBoolean('Active')) return;
        try {
            $id=IAHLightingCatalog::resolve($this->ReadPropertyInteger('CatalogScriptID'));
            [$catalog,$hash]=IAHLightingCatalog::read($id);
            $stored=json_decode($this->ReadAttributeString('Memory'),true)?:[];
            $rows=IAHLightingCatalog::rows($catalog);
            $houseMode=IAHHouseMode::current();
            $result=IAHAdaptiveLightingCore::evaluate($rows,
                [IAHLightingCatalog::class,'value'],time(),($stored['hash']??'')===$hash?($stored['memory']??[]):[],$houseMode);
            $previous=($stored['hash']??'')===$hash?($stored['transition']??[]):[];
            $diag=$this->transitionDiagnostics($rows,$houseMode??[],$previous,$allowActions);
            $this->WriteAttributeString('Memory',IAHLightingCatalog::json(['hash'=>$hash,'memory'=>$result['memory'],'transition'=>$diag['memory']]));
            unset($diag['memory']);
            $result['transitions']=$diag;
            $result['deviceActions']=$diag['deviceActions']??0;
            $result['dynamicScenes126']=$this->sceneTick126($catalog,$rows,$hash,$houseMode??[],$allowActions);
            $result['deviceActions']+=$result['dynamicScenes126']['deviceActions']??0;
            unset($result['memory']);
            $counts=array_count_values(array_column($result['items'],'proposal'));
            $result+=['schema'=>1,'mode'=>($this->ReadPropertyBoolean('KitchenSceneReturn')||$this->ReadPropertyBoolean('CorridorHandoverCorrection')||$this->ReadPropertyBoolean('BadSceneReturn108'))?'analysis_with_opt_in_recovery':'analysis_only','at'=>time(),'catalogId'=>$id,'catalogHash'=>$hash,'counts'=>$counts];
            if($this->ReadPropertyBoolean('SceneActions126'))$result['mode']='opt_in_scenes';
            $summary=(count($result['items'])-($counts['linked']??0)).' selbststaendige Lichtregeln, '.($counts['linked']??0).' verknuepfte Eintraege; '.($counts['would_on']??0).' Einschaltvorschlaege; '.($counts['disabled']??0).' noch nicht konfiguriert. '.($result['deviceActions']??0).' angeforderte Aktionen im Analysezyklus.';
            $payload=IAHLightingCatalog::json($result);
            if(strlen($payload)>950000){
                $result['dynamicScenes126']['reason']='Anzeige gekürzt · Größenlimit';
                foreach($result['dynamicScenes126']['items']??[] as $idx=>$row)
                    unset($result['dynamicScenes126']['items'][$idx]['plan'],$result['dynamicScenes126']['items'][$idx]['feeds'],$result['dynamicScenes126']['items'][$idx]['supplyValues'],$result['dynamicScenes126']['items'][$idx]['targets']);
                $payload=IAHLightingCatalog::json($result);
                if(strlen($payload)>950000)throw new RuntimeException('Lichtanalyse zu groß. Szenenumfang prüfen.');
            }
            $this->SetValue('Analysis',$payload);
            $this->SetValue('Summary',$summary);
        } catch(Throwable $e) {
            if(IAHStability131::lost($e))throw $e;
            $this->SetValue('Analysis','{}');
            $this->SetValue('Summary','Analyse nicht verfuegbar: '.$e->getMessage());
        }
    }

    private function transitionDiagnostics(array $rows,array $mode,array $previous,bool $allowActions): array
    {
        $now=time();$read=[IAHLightingCatalog::class,'value'];
        $lights=[];
        foreach(['OG Gang Deckenlicht'=>[55*1000+908,'1/4/10'],'Stiegenhaus Deckenlicht'=>[48*1000+275,'1/4/9']] as $name=>[$id,$ga])
            $lights[$name]=IAHLightingMigration103::checkSource($id,$ga)?$read($id):['available'=>false];
        $handover=IAHLightingTransition::handover($mode,$lights,$previous['handover']??[],$now,max(60,min(600,$this->ReadPropertyInteger('HandoverGraceSeconds'))));
        $memory=['handover'=>$handover['memory'],'scenes'=>[]];unset($handover['memory']);
        $rules=json_decode($this->ReadPropertyString('SceneRecoveryRules'),true);
        if(!is_array($rules)||!array_is_list($rules))$rules=[];
        // Default only for the existing verified OG Bad arrangement; other rooms can be configured freely.
        if(!$rules&&IAHLightingMigration103::checkSource(36*1000+449,'6/1/15')&&IPS_VariableExists(44*1000+270)
            &&IPS_GetName(44*1000+270)==='Bewegungsmelder sperren')
            $rules=[['name'=>'OG Bad','lock'=>44*1000+270,'motion'=>36*1000+449,'idle'=>20]];
        $scenes=[];
        foreach(array_slice($rules,0,30) as $rule){
            if(!is_array($rule))continue;
            $name=trim((string)($rule['name']??''));$lock=(int)($rule['lock']??0);$motion=(int)($rule['motion']??0);
            if($name===''||$lock<=0||$motion<=0||$lock===$motion)continue;
            $key=hash('sha256',json_encode($rule));$idle=max(5,min(180,(int)($rule['idle']??30)))*60;
            $result=IAHLightingTransition::scene($read($lock),$read($motion),$previous['scenes'][$key]??[],$now,$idle,max(15,3*$this->ReadPropertyInteger('Interval')));
            $memory['scenes'][$key]=$result['memory'];unset($result['memory']);
            $scenes[]=['name'=>$name,'lockId'=>$lock,'motionId'=>$motion,'idleMinutes'=>intdiv($idle,60),'result'=>'Vorschau – keine Geräteaktion']+$result;
        }
        $badLock=IPS_VariableExists(44*1000+270)&&IPS_GetName(44*1000+270)==='Bewegungsmelder sperren'?$read(44*1000+270):['available'=>false];
        $bad=IAHLightingReview107::bad($badLock,$this->verifiedMotion([36*1000+449=>'6/1/15']),$previous['bad107']??[],$now,max(15,3*$this->ReadPropertyInteger('Interval')));
        $memory['bad107']=$bad['memory'];unset($bad['memory']);
        $actions=0;
        $bad['enabled']=$this->ReadPropertyBoolean('BadSceneReturn108');
        $bad['patch']=IAHLegacyLightingPatch108::status(IAHLegacyLightingPatch108::BAD);
        $bad['result']=match($bad['patch']['state']){
            'installed'=>$bad['enabled']?'Sichere Route installiert; keine Netzschaltung':'Sichere Route installiert; Rückkehrfreigabe deaktiviert',
            'ready'=>'Sichere Route muss einmal installiert werden',
            default=>'Bestandsskript fehlt oder wurde geändert; automatische Rückkehr gesperrt'
        };
        if($bad['state']==='return_candidate'){
            $bad['reason']='20 Minuten Ruhe mit beobachteter AUS-Flanke; Rückkehr nur über verifizierte Route';
            if($bad['enabled']&&$allowActions)$bad['result']=$this->attemptBadReturn($memory['bad107'],$actions);
        }
        $scenes[]=$bad;
        $kitchenSensors=$this->verifiedMotion([15*1000+252=>'6/1/28',28*1000+759=>'6/1/17',46*1000+292=>'6/1/16']);
        $lock=$this->kitchenLock();
        $k=IAHLightingRecovery106::quiet($lock,$kitchenSensors,$previous['kitchen']??[],$now,15*60,max(15,3*$this->ReadPropertyInteger('Interval')));
        $memory['kitchen']=$k['memory'];unset($k['memory']);
        $k['name']='EG Küche (3 Melder)';$k['lockId']=35*1000+189;
        $k['enabled']=$this->ReadPropertyBoolean('KitchenSceneReturn');
        if($k['state']==='return_candidate'&&$k['enabled']&&$allowActions){
            $id=IAHLightingRecovery106::kitchenAction();
            // Re-read the motion states immediately before invoking the existing, hash-verified scene action.
            $last=IAHLightingRecovery106::quiet($this->kitchenLock(),$this->verifiedMotion([15*1000+252=>'6/1/28',28*1000+759=>'6/1/17',46*1000+292=>'6/1/16']),$memory['kitchen'],time(),15*60,max(15,3*$this->ReadPropertyInteger('Interval')));
            if($id&&$last['state']==='return_candidate'&&($last['memory']['token']??0)===($lock['changed']??0)&&IAHLightingRecovery106::kitchenAction()===$id){
                $k['result']=$this->attemptRecovery('kitchen',(int)($lock['changed']??0),$id,$actions);
            }else $k['result']='Bestehende Szenenaktion/Modus nicht eindeutig oder neue Bewegung; keine Aktion';
        }
        $scenes[]=$k;
        $m=$this->verifiedMotion([28*1000+997=>'6/1/7',50*1000+645=>'6/1/30']);
        $command=57*1000+559;
        $c=IAHLightingRecovery106::corridor($handover,$mode,$lights['OG Gang Deckenlicht']??[],$this->corridorCommandState(),$m,$now);
        $c['enabled']=$this->ReadPropertyBoolean('CorridorHandoverCorrection');
        if($c['state']==='ready'&&$c['enabled']&&$allowActions){
            $latest=IAHLightingRecovery106::corridor($handover,IAHHouseMode::current()??[],$read(55*1000+908),$this->corridorCommandState(),$this->verifiedMotion([28*1000+997=>'6/1/7',50*1000+645=>'6/1/30']),time());
            if($latest['state']==='ready'&&IAHLightingRecovery106::corridorCommandValid($command)&&IAHLightingMigration106::checkBoolean(55*1000+908,'1/4/10'))
                $c['result']=$this->attemptRecovery('corridor',(int)$c['token'],$command,$actions);
            else $c['result']='Live-Prüfung verhindert Ausschalten';
        }
        return ['handover'=>$handover,'corridorCorrection'=>$c,'badNoCycle'=>$bad+['route'=>array_replace(IAHLightingReview107::badRoute(),['automaticReturn'=>$bad['enabled']&&$bad['patch']['state']==='installed','required'=>'Manuelle Alt-Rückkehr bleibt unverändert; automatische Route ohne Netzzyklus separat prüfen.'])],'scenes'=>$scenes,'memory'=>$memory,'deviceActions'=>$actions,'lastRecoveryAttempts'=>json_decode($this->ReadAttributeString('RecoveryAttempts'),true)?:[]];
    }



    private function corridorCommandState(): array
    {
        $single=IAHLightingCatalog::value(57*1000+559);
        $group=IAHLightingCatalog::value(51*1000+727);
        if(!IAHLightingCatalog::initialized($single)||!IAHLightingCatalog::initialized($group)||!IAHLightingMigration106::checkBoolean(51*1000+727,'1/1/66'))return ['available'=>false];
        $single['updated']=max((int)$single['updated'],(int)$group['updated']);
        return $single;
    }

    private function kitchenLock(): array
    {
        $lock=IAHLightingCatalog::value(35*1000+189);
        foreach([41*1000+775,47*1000+751,26*1000+242] as $id){
            $s=IAHLightingCatalog::value($id);
            if(!IAHLightingCatalog::initialized($s)||!is_bool($s['value']??null))return ['available'=>false];
            $lock['changed']=max((int)($lock['changed']??0),(int)($s['changed']??0));
        }
        return $lock;
    }

    private function verifiedMotion(array $sources): array
    {
        $out=[];foreach($sources as $id=>$ga)$out[$id]=IAHLightingMigration106::checkBoolean($id,$ga)?IAHLightingCatalog::value($id):['available'=>false];
        return $out;
    }

    public function InstallBadReturn108(): string
    {
        return IAHLegacyLightingPatch108::install(IAHLegacyLightingPatch108::BAD);
    }

    private function attemptBadReturn(array $previous,int &$actions):string
    {
        if(!IPS_SemaphoreEnter('IAHLightingRecovery106',0))return 'Rückkehr bereits in Bearbeitung';
        try{
            $active=0;foreach(IPS_GetInstanceListByModuleID('{E7FC80FB-7CB6-48C4-AD53-8F5680C072B6}') as $instance)if(IPS_GetProperty($instance,'Active'))$active++;
            if($active!==1)return 'Nur eine aktive Lichtanalyse zulässig';
            $scene=IAHLegacyLightingPatch108::badScene();
            if(!$scene)return 'Szenenaktion oder Sperrroute nicht verifiziert';
            $lock=IAHLightingCatalog::value(44*1000+270);$sensors=$this->verifiedMotion([36*1000+449=>'6/1/15']);
            $last=IAHLightingRecovery106::quiet($lock,$sensors,$previous,time(),20*60,max(15,3*$this->ReadPropertyInteger('Interval')));
            $token=(int)($lock['changed']??0);$motion=(int)($sensors[36*1000+449]['changed']??0);
            if($last['state']!=='return_candidate'||!$token||$motion<=$token||time()-$motion<20*60||IAHLegacyLightingPatch108::badScene()!==$scene)return 'Neue Bewegung oder nicht verifizierte Rückkehr';
            $attempts=json_decode($this->ReadAttributeString('RecoveryAttempts'),true)?:[];
            if((int)($attempts['bad108']['token']??0)===$token)return 'Für diese Sperrperiode bereits angefordert; Rückmeldung prüfen';
            $attempts['bad108']=['token'=>$token,'at'=>time(),'target'=>$scene,'result'=>'attempt'];$this->WriteAttributeString('RecoveryAttempts',IAHLightingCatalog::json($attempts));
            $actions++;
            try{$ok=IPS_RunScriptEx(45*1000+253,['IAHBadReturn108'=>$scene,'IAHBadLockToken'=>$token,'IAHBadMotionToken'=>$motion]);$attempts['bad108']['result']=$ok?'requested':'rejected';}
            catch(Throwable $e){$attempts['bad108']['result']='error';}
            $this->WriteAttributeString('RecoveryAttempts',IAHLightingCatalog::json($attempts));
            return 'Rückkehr '.$attempts['bad108']['result'].'; Sperr- und Szenenstatus beobachten';
        }finally{IPS_SemaphoreLeave('IAHLightingRecovery106');}
    }

    private function attemptRecovery(string $key,int $token,int $id,int &$actions): string
    {
        if(!$token||!IPS_SemaphoreEnter('IAHLightingRecovery106',0))return 'Rückkehr bereits in Bearbeitung';
        try{
            $active=0;foreach(IPS_GetInstanceListByModuleID('{E7FC80FB-7CB6-48C4-AD53-8F5680C072B6}') as $instance)
                if(IPS_GetProperty($instance,'Active'))$active++;
            if($active!==1)return 'Nur eine aktive Lichtanalyse zulässig';
            $attempts=json_decode($this->ReadAttributeString('RecoveryAttempts'),true)?:[];
            if((int)($attempts[$key]['token']??0)===$token)return 'Für diesen Übergang bereits versucht; keine Wiederholung';
            $attempts[$key]=['token'=>$token,'at'=>time(),'target'=>$id,'result'=>'attempt'];$this->WriteAttributeString('RecoveryAttempts',IAHLightingCatalog::json($attempts));
            $actions++;
            try{RequestAction($id,false);$attempts[$key]['result']='requested';}
            catch(Throwable $e){$attempts[$key]['result']='error';}
            $this->WriteAttributeString('RecoveryAttempts',IAHLightingCatalog::json($attempts));
            return 'Einmaliger Befehl: '.$attempts[$key]['result'].'; Rückmeldung prüfen';
        }finally{IPS_SemaphoreLeave('IAHLightingRecovery106');}
    }

    public function GetReport(): string
    {
        return $this->ReadPropertyBoolean('Active')?(string)$this->GetValue('Analysis'):'{}';
    }

    public function GetConfigurationForm(): string
    {
        $report=json_decode((string)$this->GetValue('Analysis'),true)?:[];
        $values=[];$rooms=[];$selected=$this->ReadPropertyString('ReportRoom');
        foreach (($report['items']??[]) as $item) {
            $rooms[$item['room']]=$item['roomLabel']??$item['room'];
            if($selected!==''&&$selected!==$item['room']) continue;
            $value=array_intersect_key($item,array_flip(['room','title','period','scenePhase','proposal','reason','brightness','color','scene']));
            $value['room']=$rooms[$item['room']];
            $value['period']=['day'=>'Tag','night'=>'Nacht','linked'=>'Verknüpft','unknown'=>'Unbekannt'][$value['period']]??$value['period'];
            $value['proposal']=['disabled'=>'Nicht freigegeben','blocked'=>'Gesperrt','unknown'=>'Unklar','would_on'=>'Einschalten','keep'=>'Beibehalten','observe'=>'Beobachten','linked'=>'Siehe Haupteintrag'][$value['proposal']]??$value['proposal'];
            $value['day']=!empty($item['profiles']['day']['allowed'])?'Freigegeben':'Gesperrt';
            $value['night']=!empty($item['profiles']['night']['allowed'])?'Freigegeben':'Gesperrt';
            $value['rotation']=['activation'=>'Bewegungssitzung','time'=>'Zeitintervall','shuffle_time'=>'Zufällig nach Zeit','shuffle_activation'=>'Zufällig je Bewegung'][$item['rotation']??'']??'—';
            $smart=$item['smartStatus']??null;
            $value['smartStatus']=$smart===null?'—':(($smart['value']??null)===true?'EIN':(($smart['value']??null)===false?'AUS':'Unbekannt')).(!empty($smart['partial'])?' (teilweise)':'').(($smart['quality']??'')==='cached_feedback'?' (Cache)':'');
            if($smart!==null&&is_bool($smart['candidateValue']??null)&&!$smart['available'])$value['smartStatus'].=' (Hue meldet '.($smart['candidateValue']?'EIN':'AUS').', unbestätigt)';
            $value['protect']=!empty($item['neverAutoOff'])?'Nie automatisch AUS':'—';
            $value['temperature']=$item['sceneProfile']['temperature']??null;
            $value['effect']=$item['sceneProfile']['preset']??$item['sceneProfile']['effect']??null;
            $value['huePower']=isset($item['huePower'])?IAHHuePowerTopology::label($item['huePower']['state']):'—';
            $values[]=$value;
        }
        asort($rooms,SORT_NATURAL|SORT_FLAG_CASE);
        $options=[['caption'=>'Alle Räume','value'=>'']];
        foreach($rooms as $key=>$name) $options[]=['caption'=>$name,'value'=>(string)$key];
        $transitions=$report['transitions']??[];$transitionRows=[];
        foreach($transitions['scenes']??[] as $scene)$transitionRows[]=$scene;
        $columns=[];
        foreach (['room'=>'Raum','title'=>'Lampe','period'=>'Profil','scenePhase'=>'Szenenphase','day'=>'Tag','night'=>'Nacht','rotation'=>'Szenenwechsel','proposal'=>'Vorschlag','reason'=>'Begruendung','huePower'=>'Hue / Versorgung','smartStatus'=>'Hue/WLED Lichtstatus','protect'=>'Ausschaltung','brightness'=>'%','color'=>'Farbe','scene'=>'Szene','temperature'=>'Mired','effect'=>'Preset / Effekt'] as $name=>$caption)
            $columns[]=['name'=>$name,'caption'=>$caption,'width'=>$name==='reason'?'auto':'120px','save'=>false];
        return IAHLightingCatalog::json($this->withFormRefresh(['elements'=>[
            (require dirname(__DIR__).'/libs/ModuleVersion.php'),
            ['type'=>'Label','caption'=>'Standard: Analyse. Bestehende Rückkehrfreigaben bleiben erhalten; OG Bad ist separat opt-in. Lichtregeln im RoomsCatalog (EDIT).'],
            ['type'=>'CheckBox','name'=>'Active','caption'=>'Analyse aktivieren'],
            ['type'=>'CheckBox','name'=>'SceneActions126','caption'=>'Freigegebene PROD-Szenen über Symcon, Taster und Alexa ausführen'],
            ['type'=>'CheckBox','name'=>'SceneAuto126','caption'=>'Zusätzlich automatische Szenenwechsel erlauben'],
            ['type'=>'SelectScript','name'=>'CatalogScriptID','caption'=>'RoomsCatalog PROD (0 = automatisch)'],
            ['type'=>'NumberSpinner','name'=>'Interval','caption'=>'Intervall (Sekunden)','minimum'=>5,'maximum'=>60],
            ['type'=>'NumberSpinner','name'=>'HandoverGraceSeconds','caption'=>'Tag/Nacht: Nachlauf bis Diagnose (Sekunden)','minimum'=>60,'maximum'=>600],
            ['type'=>'CheckBox','name'=>'KitchenSceneReturn','caption'=>'EG Küche: geprüfte vorhandene Szenenaktion nach 15 Minuten Ruhe erlauben (kann Licht einschalten)'],
            ['type'=>'CheckBox','name'=>'CorridorHandoverCorrection','caption'=>'OG Gang vorne: verbliebenes Taglicht nach Tag/Nacht-Wechsel bei bestätigtem AUS beider Melder einmal ausschalten'],
            ['type'=>'CheckBox','name'=>'BadSceneReturn108','caption'=>'OG Bad: sichere Szenenrückkehr nach 20 Minuten bestätigter Ruhe (kein AUS/EIN der Versorgung)'],
            ['type'=>'Label','caption'=>'OG Bad: zuerst sichere Route installieren. Bei fehlendem Snapshot bleibt der Lichtzustand erhalten; Automatik wird freigegeben. Keine automatische Rückkehr bei Bewegung.'], 
            ['type'=>'Label','caption'=>'Empfohlene Ruhezeiten: Bad 20, WC 5, Küche 15, Büro 20, Wohnzimmer und Wintergarten 30 Minuten. Sperrwunsch und unabhängige Bewegung pro Raum auswählen. Die frei konfigurierbaren Regeln sind nur Vorschau.'],
            ['type'=>'List','name'=>'SceneRecoveryRules','caption'=>'Szenenrückkehr pro Raum (Vorschau; leer = Standard OG Bad)','rowCount'=>16,'add'=>true,'delete'=>true,'columns'=>[
                ['name'=>'name','caption'=>'Raum / Szene','width'=>'auto','add'=>'','edit'=>['type'=>'ValidationTextBox']],
                ['name'=>'lock','caption'=>'Sperrwunsch (Boolean)','width'=>'180px','add'=>0,'edit'=>['type'=>'SelectVariable']],
                ['name'=>'motion','caption'=>'Bewegung (Boolean)','width'=>'180px','add'=>0,'edit'=>['type'=>'SelectVariable']],
                ['name'=>'idle','caption'=>'Ruhezeit (Min.)','width'=>'120px','add'=>30,'edit'=>['type'=>'NumberSpinner','minimum'=>5,'maximum'=>180]]]],
            ['type'=>'Select','name'=>'ReportRoom','caption'=>'Raumfilter (Übernehmen)','options'=>$options],
        ],'actions'=>[
            ...$this->sceneResults126($report['dynamicScenes126']??[]),
            ['type'=>'Label','name'=>'BadPatch108','caption'=>'OG Bad Rückkehrroute: '.IAHLegacyLightingPatch108::status(IAHLegacyLightingPatch108::BAD)['state']],
            ['type'=>'Button','caption'=>'OG Bad – sichere Rückkehrroute installieren (mit Backup, keine Testfahrt)','confirm'=>'Geprüftes Bestandsskript mit neuer Rückkehrroute ergänzen und Original sichern?','onClick'=>'echo IAL_InstallBadReturn108($id); IAL_Tick($id, false); IAL_RefreshConfigurationResults($id);'],
            ['type'=>'Button','caption'=>'Analyse jetzt aktualisieren','onClick'=>'IAL_Tick($id, false); IAL_RefreshConfigurationResults($id);'],
            ['type'=>'Label','caption'=>(string)$this->GetValue('Summary')],
            ['type'=>'Label','caption'=>'Hausbetriebsart: '.($report['houseMode']['mode']??'Zeitprofil (kein Zentralmodul)').' – '.($report['houseMode']['reason']??'')],
            ['type'=>'Label','caption'=>'Tag/Nacht-Übergang: '.($transitions['handover']['reason']??'Noch keine Messung')],
            ['type'=>'Label','caption'=>'OG Gang Korrektur: '.($transitions['corridorCorrection']['reason']??'Noch keine Messung').' '.($transitions['corridorCorrection']['result']??'')],
            ['type'=>'List','name'=>'SceneRecoveryResults','caption'=>'Szenenrückkehr und Freigabe','rowCount'=>16,'add'=>false,'delete'=>false,'values'=>$transitionRows,'columns'=>[
                ['name'=>'name','caption'=>'Raum','width'=>'180px','save'=>false],
                ['name'=>'state','caption'=>'Zustand','width'=>'150px','save'=>false],
                ['name'=>'quietSeconds','caption'=>'Ruhe s','width'=>'90px','save'=>false],
                ['name'=>'idleMinutes','caption'=>'Soll min','width'=>'90px','save'=>false],
                ['name'=>'lockId','caption'=>'Sperre ID','width'=>'90px','save'=>false],
                ['name'=>'motionId','caption'=>'Melder ID','width'=>'90px','save'=>false],
                ['name'=>'reason','caption'=>'Befund','width'=>'auto','save'=>false],['name'=>'result','caption'=>'Aktion','width'=>'auto','save'=>false]]],
            ['type'=>'List','name'=>'LightingAnalysisRows','caption'=>'Lichtanalyse','rowCount'=>18,'add'=>false,'delete'=>false,'columns'=>$columns,'values'=>$values]
        ]],'IAL',true));
    }
}

