<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/FormRefresh.php';
require_once __DIR__.'/../libs/JalousieRuntime.php';
require_once __DIR__.'/../libs/BlindProgress.php';
require_once __DIR__.'/../libs/JalousieMigration.php';
require_once __DIR__.'/../libs/HouseMode.php';

require_once __DIR__.'/../libs/BlindPreparation.php';

require_once __DIR__.'/../libs/OfficeWind.php';

require_once __DIR__.'/../libs/OfficeTransfer.php';
require_once __DIR__.'/../libs/KitchenTransfer.php';
require_once __DIR__.'/../libs/HouseTransfer.php';
require_once __DIR__.'/../libs/BlindCleanup.php';

require_once __DIR__.'/../libs/BlindViews.php';
require_once __DIR__.'/../libs/BlindObserveGuard.php';
require_once __DIR__.'/../libs/BlindScenes.php';
require_once __DIR__.'/../libs/BlindVoice.php';
require_once __DIR__.'/../libs/BlindFinalCatalog.php';

class IPSJalousieSteuerung extends IPSModule
{
    use IAHFormRefresh;
    use IJSBlindVoice, IJSBlindFinalCatalog, IJSBlindCleanup, IAHOfficeTransfer, IAHBlindViews, IAHKitchenTransfer, IAHHouseTransfer;
    private const VIEW_PARENTS=['EG'=>59*1000+828,'OG'=>54*1000+819];
    private const VIEW_COMMANDS=[0=>'open',100=>'close',50=>'middle',70=>'vent',888=>'shade',999=>'stop'];

    private const INPUT=28*1000+160;
    private const ORIGINAL=44*1000+513;
    private const OBSERVERS=[
        44*1000+986=>[28*1000+628,35*1000+491,'RK6XEoIMkdWYCyw66lV+bX7rarRFGYDzT4EhlmyUn6k='],
        21*1000+235=>[53*1000+510,10*1000+698,'SlfNxIqiztenrDJlBGE9kerpUCoXmQ8FC6Mg6IpsoaI=']
    ];



    private const PREFIX='IJS';
    private const ACTIONS=['SceneOG'=>'OG','SceneEG'=>'EG','SceneKG'=>'KG','SceneALL'=>'ALL','SceneLegacyShade'=>'LEGACY_SHADE'];
    private const COMMANDS=[1=>'open',2=>'close',3=>'shade',4=>'stop',5=>'middle',6=>'vent'];

    public function Create()
    {
        parent::Create();
        foreach(['OfficeGuardWind','OfficeGuardWindow','OfficeManualWidget','WindOutput','OfficeOnly','Active','ControlEnabled','OwnershipConfirmed','SolarAnalysis'] as $name)$this->RegisterPropertyBoolean($name,false);
        foreach(['CatalogScriptID'=>0,'LegacyShadeVariableID'=>0,'DayStatusID'=>0,'NightStatusID'=>0,'WindID'=>0,'GustID'=>0,'SolarID'=>0,'SunAzimuthID'=>0,'SunElevationID'=>0,'Interval'=>10,'WeatherAge'=>180,'SolarAge'=>600,'TravelTimeout'=>90] as $name=>$value)$this->RegisterPropertyInteger($name,$value);
        foreach(['WindMax'=>0.0,'GustMax'=>0.0,'SolarOn'=>0.0,'SolarOff'=>0.0,'TemperatureOn'=>23.0,'SunAngle'=>70.0,'MinElevation'=>5.0] as $name=>$value)$this->RegisterPropertyFloat($name,$value);
        $this->RegisterPropertyString('Mappings','[]');
        $this->RegisterPropertyString('NamedScenes','[]');
        $this->RegisterPropertyString('ScenePrograms','[]');
        $this->RegisterPropertyString('SceneProfiles','[]');
        $this->RegisterAttributeString('CleanupState','');
        $this->RegisterAttributeString('CleanupArchive','');
        $this->RegisterAttributeString('CleanupDigest','');
        $this->RegisterAttributeString('SceneControls','[]');
        $this->RegisterAttributeString('VisualBindings','[]');
        $this->RegisterPropertyFloat('WindNotice',20.0);
        $this->RegisterPropertyFloat('GustNotice',25.0);
        $this->RegisterVariableBoolean('WindNoticeActive','Windvorwarnung Raffstores','',7);
        $this->RegisterAttributeString('OfficeBackup','[]');
        $this->RegisterAttributeString('WindHistory','[]');
        $this->RegisterAttributeString('StrokeTimes','{}');
        $this->RegisterAttributeString('CommandHistory','[]');
        $this->RegisterAttributeString('LegacySlats','[]');
        $this->RegisterAttributeString('HouseBackup','[]');
        $this->RegisterAttributeString('HouseBridge','0');
        $this->RegisterAttributeString('TransferStage','');
        $this->RegisterAttributeString('KitchenBackup','[]');
        $this->RegisterAttributeString('KitchenBridge','0');
        $this->RegisterAttributeString('OfficeBridge','0');
        $this->RegisterVariableString('OfficeFeedback','Büro – KNX-Istposition','',8);
        $this->RegisterAttributeString('MappingBackups','[]');
        $this->RegisterAttributeString('Approvals','{}');
        $this->RegisterVariableString('Summary','Jalousien Übersicht','',0);
        $this->RegisterVariableString('Report','Diagnose JSON','',1);
        $this->RegisterVariableString('HouseMode','Hausmodus (nur Rückmeldung)','',2);
        $this->RegisterVariableString('LastCommand','Letzter Auftrag','',3);
        $this->ensureSceneProfile();
        foreach(self::ACTIONS as $ident=>$group){
            $this->RegisterVariableInteger($ident,IAHJalousieCore::GROUPS[$group],'IJS.Scene',10+array_search($ident,array_keys(self::ACTIONS),true));
            $this->EnableAction($ident);
        }
        $this->RegisterVariableString('WindPreview','Wind und Böen – Vergleichswert','',10);
        $this->RegisterVariableString('WindStatus','Windalarm Büro', '', 9);
        $this->RegisterTimer('WindWatch',0,'IJS_WindWatch($_IPS["TARGET"]);');
        $this->RegisterTimer('Observe',0,'IJS_Tick($_IPS["TARGET"]);');
        $this->RegisterTimer('Dispatch',0,'IJS_Dispatch($_IPS["TARGET"]);');
    }

    private function ensureSceneProfile(): void
    {
        if(!IPS_VariableProfileExists('IJS.Program'))IPS_CreateVariableProfile('IJS.Program',1);
        IPS_SetVariableProfileValues('IJS.Program',0,2,1);
        foreach(['Bereit','Ausführen','Stopp'] as $v=>$label)IPS_SetVariableProfileAssociation('IJS.Program',$v,$label,'',-1);
        if(!IPS_VariableProfileExists('IJS.Scene'))IPS_CreateVariableProfile('IJS.Scene',1);
        IPS_SetVariableProfileValues('IJS.Scene',0,6,1);
        // Keep the existing association values stable, append the two presets.
        foreach([0=>'Bereit',1=>'Auf',2=>'Zu',3=>'Beschatten',4=>'Stop',5=>'Mitte',6=>'Lüften'] as $value=>$label)
            IPS_SetVariableProfileAssociation('IJS.Scene',$value,$label,'',-1);
    }

    private function windContextKey():string
    {
        return hash('sha256',IAHLightingCatalog::json([$this->ReadPropertyInteger('WindID'),$this->ReadPropertyInteger('GustID'),
            $this->ReadPropertyFloat('WindMax'),$this->ReadPropertyFloat('GustMax'),$this->ReadPropertyInteger('WeatherAge'),
            $this->ReadPropertyBoolean('WindOutput'),$this->ReadPropertyBoolean('OfficeOnly'),$this->ReadPropertyBoolean('ControlEnabled')]));
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $buffer=$this->GetBuffer('WindState');
        $before=json_decode($buffer,true)?:[];
        // A module reload can discard the buffer. Never use an older report after
        // a more recent alarm, monitoring error, or explicit reset ('{}').
        if($buffer===''&&$this->ReadPropertyBoolean('Active')&&!$this->ReadPropertyBoolean('WindOutput')){
            $saved=json_decode((string)$this->GetValue('Report'),true)['officeWind']??[];
            $history=json_decode($this->ReadAttributeString('WindHistory'),true)?:[];
            $event=end($history);
            if(is_array($saved)&&$event&&($event['at']??PHP_INT_MAX)<=($saved['at']??0)
                &&($event['cause']??null)===($saved['cause']??'')
                &&($event['reason']??null)===($saved['reason']??[])
                &&($event['since']??null)===($saved['since']??0))$before=$saved;
        }
        $this->SetBuffer('WindState','{}');
        if($before&&$this->ReadPropertyBoolean('Active')&&!$this->ReadPropertyBoolean('WindOutput')){
            $resume=IAHOfficeWind::resume($before,IPS_GetKernelStartTime(),$this->windContextKey(),
                IAHOfficeWind::station(52*1000+763,'windspeedmph'),IAHOfficeWind::station(31*1000+520,'windgustmph'),time());
            if($resume)$this->SetBuffer('WindState',IAHLightingCatalog::json($resume));
        }
        $this->SetValue('WindPreview','Keine aktuelle Auswertung');
        $this->SetTimerInterval('WindWatch',$this->ReadPropertyBoolean('Active')?10*1000:0);
        $this->ensureSceneProfile();
        $this->syncNamedControls();
        $this->SetBuffer('Queue','[]');
        $this->SetBuffer('EndChecks','[]');
        $this->SetBuffer('LateWatch','[]');
        $this->SetBuffer('QueueBoot',(string)IPS_GetKernelStartTime());
        $this->SetBuffer('Results',''); // retire obsolete oversized duplicate, retain CommandHistory
        $this->learnStrokes(json_decode($this->ReadAttributeString('CommandHistory'),true)?:[]);
        $this->SetBuffer('DeviceActions','0');
        $this->SetTimerInterval('Dispatch',0);
        $this->SetTimerInterval('Observe',$this->ReadPropertyBoolean('Active')?max(5,min(60,$this->ReadPropertyInteger('Interval')))*1000:0);
        if($this->ReadPropertyBoolean('Active')){
            if(!$this->ReadPropertyBoolean('WindOutput'))$this->WindWatch();
            $this->Tick();
        }
        else{
            $this->SetValue('Summary','Deaktiviert – keine Geräteaktionen.');
            $this->SetValue('Report','{}');
            $this->SetValue('HouseMode','Unbekannt');
        }
    }

    private function recordWind(array $state):void
    {
        $events=json_decode($this->ReadAttributeString('WindHistory'),true)?:[];
        $previous=end($events);
        $event=['at'=>$state['at'],'cause'=>$state['cause'],'reason'=>$state['reason'],'since'=>$state['since'],
            'wind'=>$state['wind']['value']??null,'gust'=>$state['gust']['value']??null,
            'windMax'=>$state['windMax']??null,'gustMax'=>$state['gustMax']??null];
        if($previous&&$previous['reason']===$event['reason']&&$previous['since']===$event['since']
            &&$previous['cause']===$event['cause'])return;
        $events[]=$event;
        $this->WriteAttributeString('WindHistory',IAHLightingCatalog::json(array_slice($events,-100)));
    }

    public function WindWatch():void
    {
        if(!$this->ReadPropertyBoolean('Active')||!IPS_SemaphoreEnter('IJSWind'.$this->InstanceID,100))return;
        try{
            $last=json_decode($this->GetBuffer('WindState'),true)?:[];
            $now=time();
            $state=IAHOfficeWind::evaluate($last,IAHOfficeWind::station(52*1000+763,'windspeedmph'),
                IAHOfficeWind::station(31*1000+520,'windgustmph'),$this->ReadPropertyFloat('WindMax'),
                $this->ReadPropertyFloat('GustMax'),$this->ReadPropertyInteger('WeatherAge'),$now);
            $notice=IAHOfficeWind::notice($last['notice']??[],$state,$this->ReadPropertyFloat('WindNotice'),$this->ReadPropertyFloat('GustNotice'));
            $state['boot']=IPS_GetKernelStartTime();
            $state['config']=$this->windContextKey();
            $state['notice']=$notice;
            $preview=IAHOfficeWind::notice([],$state,50.0,50.0);
            $state['preview50']=$preview;
            $label=$preview['active']?'erreicht':($preview['valid']?'unterschritten':'Messwerte fehlen oder veraltet');
            $this->SetValue('WindPreview','50 km/h Wind oder Böe · '.$label.' · nur Beobachtung, keine Schutzfahrt');
            if($this->GetValue('WindNoticeActive')!==$notice['active'])$this->SetValue('WindNoticeActive',$notice['active']);
            $state['sentAt']=$last['sentAt']??0;
            $state['sentValue']=$last['sentValue']??null;
            $state['target']=$last['target']??0;
            $state['output']='Vorschau';
            $enabled=$this->ReadPropertyBoolean('WindOutput')&&$this->ReadPropertyBoolean('OfficeOnly')
                &&$this->ReadPropertyBoolean('ControlEnabled')&&$this->ReadPropertyBoolean('OwnershipConfirmed');
            if($enabled){
                $state['output']='KNX zyklisch';
                if($state['sentValue']!==$state['alarm']||$now-$state['sentAt']>=60||$now<$state['sentAt']){
                    $target=IAHOfficeWind::output();
                    $state['target']=$target;
                    if(!$target)$state['output']='Ziel fehlt oder uneindeutig';
                    elseif(!RequestAction($target,$state['alarm']))$state['output']='Senden fehlgeschlagen';
                    else{$state['sentAt']=$now;$state['sentValue']=$state['alarm'];}
                }
            }elseif($this->ReadPropertyBoolean('WindOutput'))$state['output']='Freigabe fehlt';
            $this->SetBuffer('WindState',IAHLightingCatalog::json($state));
            $this->SetValue('WindStatus',$state['output'].' · '.($state['alarm']?'Alarm · ':'').IAHOfficeWind::label($state,$now));
            try{$this->recordWind($state);}catch(Throwable $ignored){}
        }catch(Throwable $e){
            $this->SetBuffer('WindState','{}');
            try{$this->recordWind(['at'=>time(),'cause'=>'error','reason'=>['evaluation_failed'],'since'=>0]);}catch(Throwable $ignored){}
            $this->SetValue('WindPreview','Messung fehlgeschlagen');$this->SetValue('WindStatus','Fehler: '.$e->getMessage());
        }finally{IPS_SemaphoreLeave('IJSWind'.$this->InstanceID);}
    }

    private function mappings(): array
    {
        $rows=json_decode($this->ReadPropertyString('Mappings'),true)?:[];
        $out=[];
        foreach($rows as $m){
            if(!is_array($m)||!is_string($m['ref']??null)||!preg_match('/^[a-f0-9]{64}$/D',$m['ref']))continue;
            foreach(['legacyAction','legacyScript','positionFeedback','positionSet','tiltFeedback','tiltSet','stop','lock','door','temperature','catalogPosition','catalogTilt','catalogStatus'] as $k)$m[$k]=IAHJalousieCore::id($m[$k]??0);
            foreach(['openPosition','closedPosition','closedTilt','shadePosition','shadeTilt','azimuth'] as $k)$m[$k]=is_numeric($m[$k]??null)?(int)$m[$k]:-1;
            foreach(['middlePosition','ventPosition'] as $k)$m[$k]=IAHJalousieCore::presetOverride(array_key_exists($k,$m)?$m[$k]:-1);
            foreach(['reviewed','legacyRetired','safetyVerified','auto','lockClear','doorClosed'] as $k)$m[$k]=($m[$k]??false)===true;
            $m['exterior']=($m['exterior']??true)!==false;
            if($this->cleanupDone())$m['legacyScript']=0;
            $out[$m['ref']]=$m;
        }
        return $out;
    }

    private function catalog(): array
    {
        $id=IAHLightingCatalog::resolve($this->ReadPropertyInteger('CatalogScriptID'));
        [$catalog,$hash]=IAHLightingCatalog::read($id);
        return [$id,$catalog,$hash];
    }

    private const WEATHER_FIELDS=['WindID','GustID','SolarID','SunAzimuthID','SunElevationID'];

    private function housePreparation():array
    {
        if($this->ReadPropertyBoolean('ControlEnabled')||$this->ReadPropertyBoolean('OwnershipConfirmed'))
            throw new RuntimeException('Vorbereitung nur vor Übergabe bei deaktivierter Steuerung.');
        [$id,$catalog,$hash]=$this->catalog();
        $config=[];
        foreach(self::WEATHER_FIELDS as $name)$config[$name]=$this->ReadPropertyInteger($name);
        $raw=json_decode($this->ReadPropertyString('Mappings'),true,512,JSON_THROW_ON_ERROR);
        if(!is_array($raw)||count($raw)!==count($this->mappings()))throw new RuntimeException('Zuordnungen prüfen.');
        $plan=IAHBlindPreparation::plan($config,array_values($raw),IAHJalousieCore::catalogRows($catalog),
            [IAHBlindPreparation::class,'sensor'],[IAHBlindPreparation::class,'inspect']);
        return $plan+['token'=>hash('sha256',IAHLightingCatalog::json([$id,$hash,$config,$raw,$plan])),
            'before'=>$config,'hash'=>$hash,'original'=>array_values($raw)];
    }

    public function ApplyHousePreparation(string $token):string
    {
        if($this->houseModeState()!=='')return 'Zuerst Hausübernahme zurücknehmen.';
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            if(IPS_HasChanges($this->InstanceID))return 'Änderungen zuerst übernehmen.';
            $plan=$this->housePreparation();
            if(!hash_equals($plan['token'],$token))return 'Vorschau veraltet. Bitte Vorschau erneut prüfen.';
            if(!$plan['changes']&&!$plan['added'])return 'Keine Ergänzungen.';
            $backup=json_decode($this->ReadAttributeString('MappingBackups'),true)?:[];
            $backup[]=['at'=>date(DATE_ATOM),'catalogHash'=>$plan['hash'],'mappings'=>$plan['original'],
                'weather'=>array_intersect_key($plan['before'],$plan['changes'])];
            $this->WriteAttributeString('MappingBackups',IAHLightingCatalog::json(array_slice($backup,-5)));
            foreach($plan['changes'] as $name=>$value)IPS_SetProperty($this->InstanceID,$name,$value);
            if($plan['added'])IPS_SetProperty($this->InstanceID,'Mappings',IAHLightingCatalog::json($plan['rows']));
            IPS_ApplyChanges($this->InstanceID);
            return count($plan['changes']).' Wetter-/Sonnenwerte und '.$plan['added'].' Raumzuordnungen ergänzt. Anzeige wird aktualisiert.';
        }catch(Throwable $e){return 'Vorbereitung fehlgeschlagen: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    private function context(): array
    {
        // One authority: a present central instance, including an unknown/invalid state,
        // always wins. The old explicitly selected pair is read-only compatibility
        // for installations without IPSHouseMode, never a fallback for invalid central data.
        $central=IAHHouseMode::current();
        if($central!==null){
            $mode=!empty($central['known'])&&in_array($central['mode']??null,['day','night'],true)?$central['mode']:'unknown';
            $dayId=(int)($central['dayId']??0);$nightId=(int)($central['nightId']??0);
            $day=$central['day']??[];$night=$central['night']??[];
            $source='central_knx';$reason=(string)($central['reason']??'');$instance=(int)($central['instance']??0);
        }else{
            $dayId=$this->ReadPropertyInteger('DayStatusID');$nightId=$this->ReadPropertyInteger('NightStatusID');
            $day=IAHJalousieRuntime::read($dayId);$night=IAHJalousieRuntime::read($nightId);
            $mode=$dayId>0&&$nightId>0&&$dayId!==$nightId?IAHJalousieCore::mode($day['value']??null,$night['value']??null):'unknown';
            $source='legacy_readonly';$reason=$mode==='unknown'?'Keine gültige Tag/Nacht-Rückmeldung':'Explizite Alt-Zuordnung ohne zentrale Instanz';$instance=0;
        }
        $c=['control'=>$this->ReadPropertyBoolean('Active')&&$this->ReadPropertyBoolean('ControlEnabled'),
            'ownership'=>$this->ReadPropertyBoolean('OwnershipConfirmed'),'auto'=>$this->ReadPropertyBoolean('SolarAnalysis'),
            'mode'=>$mode,'modeSource'=>$source,'modeReason'=>$reason,'modeInstance'=>$instance,
            'dayId'=>$dayId,'nightId'=>$nightId,'day'=>$day,'night'=>$night];
        foreach(['WindID'=>'windId','GustID'=>'gustId','SolarID'=>'solarId','SunAzimuthID'=>'sunAzimuthId','SunElevationID'=>'sunElevationId','WeatherAge'=>'weatherAge','SolarAge'=>'solarAge'] as $prop=>$key)$c[$key]=$this->ReadPropertyInteger($prop);
        foreach(['WindMax'=>'windMax','GustMax'=>'gustMax','SolarOn'=>'solarOn','SolarOff'=>'solarOff','TemperatureOn'=>'temperatureOn','SunAngle'=>'sunAngle','MinElevation'=>'minElevation'] as $prop=>$key)$c[$key]=$this->ReadPropertyFloat($prop);
        return $c;
    }

    /** Explicit import; writes only this instance's configuration. Existing mappings remain intact. */
    public function ImportLegacy(): string
    {
        if($this->houseModeState()!=='')return 'Zuerst Hausübernahme zurücknehmen.';
        if($this->kitchenBackup())return 'Zuerst Küche Fenster zurückstellen.';
        if($this->officeBackup())return 'Vor Neuimport Büro zurückstellen.';
        [$id,$catalog,$hash]=$this->catalog();
        $discovered=IAHJalousieRuntime::discover($catalog,$this->ReadPropertyInteger('LegacyShadeVariableID'));
        $old=$this->mappings();$rows=IAHJalousieCore::merge($old,$discovered['rows']);
        $backup=json_decode($this->ReadAttributeString('MappingBackups'),true)?:[];
        $backup[]=['at'=>date(DATE_ATOM),'catalogHash'=>$hash,'mappings'=>array_values($old)];
        $this->WriteAttributeString('MappingBackups',IAHLightingCatalog::json(array_slice($backup,-5)));
        IPS_SetProperty($this->InstanceID,'Mappings',IAHLightingCatalog::json($rows));
        if($discovered['shadeVariable'])IPS_SetProperty($this->InstanceID,'LegacyShadeVariableID',$discovered['shadeVariable']);
        // Import always returns to observation; never switch on merely by importing.
        IPS_SetProperty($this->InstanceID,'ControlEnabled',false);
        IPS_SetProperty($this->InstanceID,'OwnershipConfirmed',false);
        IPS_ApplyChanges($this->InstanceID);
        return count($discovered['rows']).' Kandidaten, '.(count($rows)-count($old)).' neu, '.$discovered['legacyShadeCount'].' Mitglieder der bisherigen Beschattung. Steuerung deaktiviert.';
    }

    /** Only the EDIT configured by the unique matching RoomsCatalogConfigurator is eligible. */
    private function migrationContext(): array
    {
        [$prod,$catalog,$prodHash]=$this->catalog();$edits=[];
        foreach(IPS_GetInstanceListByModuleID('{0AD6D448-0E89-4F15-AC66-2B6698E5AA60}') as $rcc){
            if((int)IPS_GetProperty($rcc,'RoomsCatalogScriptID')!==$prod)continue;
            $edit=(int)IPS_GetProperty($rcc,'RoomsCatalogEditScriptID');
            if($edit>0&&$edit!==$prod&&IPS_ScriptExists($edit))$edits[]=$edit;
        }
        if(count($edits)!==1)throw new RuntimeException('RoomsCatalog EDIT nicht eindeutig konfiguriert.');
        $edit=$edits[0];[$draft,$editHash]=IAHLightingCatalog::read($edit);
        $rows=IAHJalousieRuntime::discover($draft,0,false)['rows'];
        $plan=IAHJalousieMigration::preview($draft,$rows,[IAHJalousieRuntime::class,'metadata']);
        $token=hash('sha256',IAHLightingCatalog::json([$prod,$edit,$prodHash,$editHash,$plan]));
        return ['prod'=>$prod,'edit'=>$edit,'prodHash'=>$prodHash,'editHash'=>$editHash,'draft'=>$draft,'plan'=>$plan,'token'=>$token];
    }

    public function PreviewCatalogMigration(): string
    {
        try{$c=$this->migrationContext();return IAHLightingCatalog::json($c['plan']+['token'=>$c['token'],'editId'=>$c['edit']]);}
        catch(Throwable $e){return IAHLightingCatalog::json(['error'=>$e->getMessage(),'deviceActions'=>0]);}
    }

    /** Explicit, hash-bound batch transfer to EDIT only. No write to PROD or actuators. */
    public function ApplyCatalogMigration(string $token): string
    {
        if($this->houseModeState()!=='')return 'Zuerst Hausübernahme zurücknehmen.';
        if($this->ReadPropertyBoolean('ControlEnabled'))return 'Zuerst manuelle Jalousiesteuerung deaktivieren.';
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            $c=$this->migrationContext();if(!hash_equals($c['token'],$token))throw new RuntimeException('Vorschau veraltet. Vorschau erneut prüfen.');
            if(!$c['plan']['changes'])return 'Keine vollständigen Zuordnungen verfügbar.';
            $edit=$c['edit'];$prod=$c['prod'];$old=(string)IPS_GetScriptContent($edit);
            if(hash('sha256',$old)!==$c['editHash']||hash('sha256',(string)IPS_GetScriptContent($prod))!==$c['prodHash'])throw new RuntimeException('Katalog seit Vorschau geändert.');
            $next=IAHJalousieMigration::apply($c['draft'],$c['plan']['changes']);
            $source="<?php\nreturn ".var_export($next,true).";\n";
            if(IAHVoiceRuleLiteralReader::read($source)!==$next)throw new RuntimeException('EDIT lässt sich nicht verlustfrei speichern.');
            require_once __DIR__.'/../RoomsCatalogConfigurator/libs/CatalogBackupRotation.php';
            $backup=RCCBackupRotation::create($edit,$old,'EDIT','JalousieKNX',[$prod,$edit]);
            if((string)IPS_GetScriptContent($edit)!==$old||hash('sha256',(string)IPS_GetScriptContent($prod))!==$c['prodHash'])throw new RuntimeException('Katalog nach Backup geändert.');
            try{
                if(IPS_SetScriptContent($edit,$source)===false||(string)IPS_GetScriptContent($edit)!==$source)throw new RuntimeException('EDIT-Schreibprüfung fehlgeschlagen.');
            }catch(Throwable $e){
                if((string)IPS_GetScriptContent($edit)===$source)IPS_SetScriptContent($edit,$old);
                throw new RuntimeException($e->getMessage().' Sicherung #'.$backup.'; EDIT prüfen.');
            }
            return count($c['plan']['changes']).' vollständige Bindungen nach EDIT übernommen. Backup #'.$backup.'. Bitte im RoomsCatalogConfigurator prüfen und separat nach PROD übernehmen. Keine Geräteaktion.';
        }catch(Throwable $e){return 'Abgebrochen: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    /** Restore configuration only, with disarm and approval reset. No legacy script changes. */
    public function RestoreLastMappingBackup(): string
    {
        if($this->houseModeState()!=='')return 'Zuerst Hausübernahme zurücknehmen.';
        if($this->kitchenBackup())return 'Zuerst Küche Fenster zurückstellen.';
        if($this->officeBackup())return 'Zuerst manuelle Büro-Übernahme zurückstellen.';
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            $backup=json_decode($this->ReadAttributeString('MappingBackups'),true)?:[];
            $last=end($backup);if(!is_array($last['mappings']??null))return 'Keine Mappingsicherung vorhanden.';
            $current=array_values($this->mappings());[,,$hash]=$this->catalog();
            if(($last['catalogHash']??'')!==$hash)return 'Katalogänderung seit Sicherung: bitte Zuordnungen manuell prüfen.';
            foreach(array_keys($this->visualBindings()) as $key)$this->visualRestore($key);
            $weather=array_intersect_key($last['weather']??[],array_flip(self::WEATHER_FIELDS));
            $undo=[];
            foreach($weather as $name=>$value)$undo[$name]=$this->ReadPropertyInteger($name);
            $backup[]=['at'=>date(DATE_ATOM),'catalogHash'=>$hash,'mappings'=>$current,'weather'=>$undo];
            $this->WriteAttributeString('MappingBackups',IAHLightingCatalog::json(array_slice($backup,-5)));
            $this->WriteAttributeString('Approvals','{}');
            IPS_SetProperty($this->InstanceID,'ControlEnabled',false);IPS_SetProperty($this->InstanceID,'OwnershipConfirmed',false);
            foreach($weather as $name=>$value)IPS_SetProperty($this->InstanceID,$name,(int)$value);
            IPS_SetProperty($this->InstanceID,'Mappings',IAHLightingCatalog::json($last['mappings']));IPS_ApplyChanges($this->InstanceID);
            return 'Mappings wiederhergestellt, Freigaben gelöscht und Steuerung deaktiviert. Keine Geräteaktion.';
        }catch(Throwable $e){return 'Abgebrochen: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    /** Explicitly capture binding metadata. This does not certify external hardware safety. */
    private function tiltSources():array
    {
        $found=[];
        foreach(array_merge(IPS_GetInstanceListByModuleID(IAHJalousieCore::DPT5),IPS_GetInstanceListByModuleID(IAHJalousieCore::DPT20)) as $parent){
            $instance=IPS_GetInstance($parent);
            foreach(IPS_GetChildrenIDs($parent) as $id){
                $v=IAHJalousieRuntime::metadata($id);
                if(!$v||!preg_match('~^2/4/(3[2-9]|4[0-46-9]|5[0-3])$~D',$v['ga']))continue;
                $encoding=IAHJalousieCore::slatEncoding($v);
                $eligible=$encoding!==''
                    &&($instance['InstanceStatus']??0)===102&&$v['customAction']===0;
                $found[]=['id'=>$id,'ga'=>$v['ga'],'name'=>IPS_GetName($parent),'eligible'=>$eligible,'encoding'=>$encoding,'dimension'=>$v['dimension'],'emulated'=>$v['emulated'],'write'=>$v['write']];
            }
        }
        return $found;
    }

    public function SingleBlind(string $ref,string $operation):string
    {
        if($this->houseModeState()!=='')return 'Zuerst Hausübernahme zurücknehmen.';
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            $rows=$this->mappings();$m=$rows[$ref]??null;
            if(!$m)return 'Gespeicherte Jalousie auswählen.';
            $approved=json_decode($this->ReadAttributeString('Approvals'),true)?:[];
            if($operation==='revoke'){
                if(($this->kitchenBackup()['ref']??'')===$ref)return 'Zuerst Küche Fenster wiederherstellen.';
                if(($this->officeBackup()['ref']??'')===$ref)return 'Bitte Büro über die Büro-Rücksicherung wiederherstellen.';
                if(json_decode($this->GetBuffer('Queue'),true))return 'Erst Stillstand und leere Warteschlange abwarten.';
                unset($approved[$ref]);
                $this->WriteAttributeString('Approvals',IAHLightingCatalog::json($approved));
                $this->visualRestore($ref);
                return $m['title'].' – Freigabe entfernt. Alte Automatik bleibt unverändert.';
            }
            [, $catalog]=$this->catalog();$live=IAHJalousieCore::catalogRows($catalog);
            $meta=[IAHJalousieRuntime::class,'metadata'];
            $dups=IAHJalousieRuntime::duplicates($rows,$meta);
            $approved[$ref]=IAHJalousieCore::seal($m,$meta);
            $issues=$this->blockers($m,$live,$dups,$approved,$this->context(),false);
            $audit=IAHJalousieCore::channelAudit(array_replace($m,array_intersect_key($live[$ref]??[],array_flip(['catalogPosition','catalogTilt','catalogStatus']))),$meta);
            if(!in_array($audit['state'],['same_channel','same_variable'],true))$issues[]='channel_unverified';
            $view=$this->visualSync($m,[],$live[$ref]??[],false,false);
            if(!in_array($view['state'],['legacy','blocked'],true))$issues[]=$view['state'];
            if(IAHJalousieCore::officeChannel($m,$meta))$issues[]='use_office_transfer';
            if($operation==='check')return IAHLightingCatalog::json(['title'=>$m['title'],'blockers'=>$issues,'views'=>$view,'audit'=>$audit,
                'reviewed'=>!empty($m['reviewed']),'legacyRetired'=>!empty($m['legacyRetired']),'safetyVerified'=>!empty($m['safetyVerified']),
                'tiltSourcesForReview'=>$this->tiltSources(),'deviceActions'=>0]);
            if($operation!=='approve'||!$this->ReadPropertyBoolean('Active')||$issues)return 'Gesperrt – '.implode(', ',$issues?:['Modus prüfen']);
            if(json_decode($this->GetBuffer('Queue'),true))return 'Warteschlange noch belegt.';
            $this->WriteAttributeString('Approvals',IAHLightingCatalog::json($approved));
            return $m['title'].' freigegeben. Verknüpfungen nach der nächsten Analyse kontrollieren. Keine Fahrt ausgelöst.';
        }catch(Throwable $e){return 'Prüfung: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    public function ReviewMappings(): string
    {
        if($this->houseModeState()!=='')return 'Zuerst Hausübernahme zurücknehmen.';
        [, $catalog]=$this->catalog();$live=IAHJalousieCore::catalogRows($catalog);
        $rows=$this->mappings();$metadata=[IAHJalousieRuntime::class,'metadata'];
        $duplicates=IAHJalousieRuntime::duplicates($rows,$metadata);$approved=[];
        foreach($rows as $ref=>$m){
            if(empty($m['reviewed'])||isset($duplicates[$ref])||!isset($live[$ref])||$live[$ref]['legacyAction']!==$m['legacyAction']||IAHJalousieCore::mappingIssues($m,$metadata))continue;
            $current=array_replace($m,array_intersect_key($live[$ref],array_flip(['catalogPosition','catalogTilt','catalogStatus'])));
            if(IAHJalousieCore::channelAudit($current,$metadata)['state']==='channel_mismatch')continue;
            $approved[$ref]=IAHJalousieCore::seal($m,$metadata);
        }
        $this->WriteAttributeString('Approvals',IAHLightingCatalog::json($approved));
        return count($approved).' technische Zuordnungen bestätigt. Alte Steuerung und Hardware-Schutz getrennt prüfen.';
    }

    private function blockers(array $m,array $live,array $duplicates,array $approved,array $c,bool $stop): array
    {
        $metadata=[IAHJalousieRuntime::class,'metadata'];$ref=$m['ref'];
        $issues=IAHJalousieCore::mappingIssues($m,$metadata);
        $stage=$this->houseModeState();
        if($stage!==''){
            if($stage!=='manual')$issues[]='house_transfer_busy';
            else{
                $issues=array_merge($issues,$this->houseGuard($m));
                if((IPS_GetVariable($m['legacyAction'])['VariableCustomAction']??0)!==(int)$this->ReadAttributeString('HouseBridge'))$issues[]='house_input_changed';
                $wind=json_decode($this->GetBuffer('WindState'),true)?:[];
                if(($wind['alarm']??true)||time()-($wind['at']??0)>25||($wind['at']??0)>time())$issues[]='house_wind_hold';
            }
        }
        $kb=$this->kitchenBackup();
        if($kb&&($ref===$kb['ref']||$m['legacyAction']===self::KINPUT)){
            if($ref!==$kb['ref']||$kb['state']!=='manual'||!$this->kitchenChannel($m)
                ||IPS_GetVariable(self::KINPUT)['VariableCustomAction']!==$kb['bridge']||array_filter($this->kitchenEvents()))$issues[]='kitchen_transfer_changed';
        }
        if(IAHJalousieCore::officeChannel($m,$metadata)){
            $wind=json_decode($this->GetBuffer('WindState'),true)?:[];
            if(($wind['alarm']??true)||time()-($wind['at']??0)>25||($wind['at']??0)>time())$issues[]='office_wind_hold';
            if($this->ReadPropertyBoolean('WindOutput')&&(($wind['sentValue']??null)!==false||time()-($wind['sentAt']??0)>75||($wind['output']??'')!=='KNX zyklisch'))$issues[]='wind_output_unconfirmed';
        }
        if($this->ReadPropertyBoolean('OfficeOnly')&&!IAHJalousieCore::officeChannel($m,$metadata))$issues[]='office_test_only';
        if(isset($live[$ref])){
            $current=array_replace($m,array_intersect_key($live[$ref],array_flip(['catalogPosition','catalogTilt','catalogStatus'])));
            if(IAHJalousieCore::channelAudit($current,$metadata)['state']==='channel_mismatch')$issues[]='catalog_channel_mismatch';
        }
        if(!isset($live[$ref])||$live[$ref]['legacyAction']!==$m['legacyAction'])$issues[]='catalog_mapping_changed';
        if(isset($duplicates[$ref]))$issues[]='shared_actuator_binding';
        if(!isset($approved[$ref])||$approved[$ref]!==IAHJalousieCore::seal($m,$metadata))$issues[]='mapping_not_confirmed_or_changed';
        foreach(IPS_GetInstanceListByModuleID(IAHJalousieCore::MODULE) as $other){
            if($other!==$this->InstanceID&&IPS_GetProperty($other,'Active')&&IPS_GetProperty($other,'ControlEnabled')){$issues[]='other_controller_active';break;}
        }
        return array_values(array_unique(array_merge($issues,IAHJalousieCore::safety($m,$c,[IAHJalousieRuntime::class,'read'],time(),$stop))));
    }

    private const OFFICE_KEYS=['open'=>0,'close'=>100,'middle'=>50,'vent'=>70,'stop'=>999];

    private function officeKeyStatus(array $m,array $live,array $duplicates):string
    {
        if(!$this->ReadPropertyBoolean('OfficeManualWidget'))return 'aus';
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('OfficeOnly')
            ||$this->ReadPropertyBoolean('ControlEnabled')||$this->ReadPropertyBoolean('OwnershipConfirmed')
            ||$this->ReadPropertyBoolean('WindOutput'))return 'Modus prüfen';
        $ref=$m['ref'];$meta=[IAHJalousieRuntime::class,'metadata'];
        if(!IAHJalousieCore::officeChannel($m,$meta)||isset($duplicates[$ref])||IAHJalousieCore::mappingIssues($m,$meta)
            ||($live[$ref]['room']??'')!=='buero'||($live[$ref]['floor']??'')!=='EG'||($m['floor']??'')!=='EG'
            ||($live[$ref]['legacyAction']??0)!==$m['legacyAction']||($live[$ref]['catalogPosition']??0)!==$m['positionFeedback']
            ||!empty($m['legacyRetired']))return 'Büro-Zuordnung prüfen';
        foreach(IPS_GetInstanceListByModuleID(IAHJalousieCore::MODULE) as $other)
            if($other!==$this->InstanceID&&IPS_GetProperty($other,'Active')&&IPS_GetProperty($other,'ControlEnabled'))return 'Zweite Steuerung aktiv';
        $b=$this->officeBackup();
        if($b){
            if(($b['state']??'')!=='manual'||$ref!==$b['ref']||!$this->officeAutoOff()
                ||!$this->bridgeValid($b['bridge'])||IPS_GetVariable(self::INPUT)['VariableCustomAction']!==$b['bridge'])
                return 'Büro-Übernahme prüfen';
            foreach(self::OBSERVERS as $event=>$unused)if($this->verifyObserver($event))return 'Altes Anzeigeereignis aktiv';
        }else{
        $script=44*1000+513;
        if(!IPS_VariableExists($m['legacyAction'])||!IPS_ScriptExists($script)
            ||(IPS_GetVariable($m['legacyAction'])['VariableCustomAction']??0)!==$script
            ||$this->officeHash($script)!=='71XnD3bNiNfO3g8jWmz/k+DM1v73SwimWlIdJqbbl34=')return 'Büro-Tasterskript geändert';
        }
        $lock=$meta(52*1000+839);
        if(($lock['ga']??'')!=='2/6/0'||($lock['dimension']??0)!==3)return 'Sperrobjekt prüfen';
        $value=IAHJalousieRuntime::read(52*1000+839);
        if(empty($value['available'])||($value['value']??null)!==false)return 'Sperrbefehl aktiv oder unbekannt';
        return 'bereit';
    }

    public function OfficeWidgetKey(string $group,string $scene):bool
    {
        if(!isset(self::OFFICE_KEYS[$scene])||!str_starts_with($group,'DEVICE:')||!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,500))return false;
        try{
            $ref=substr($group,7);$rows=$this->mappings();$m=$rows[$ref]??null;
            if(!$m||!$this->ReadPropertyBoolean('OfficeManualWidget'))return false;
            [, $catalog]=$this->catalog();
            $dup=IAHJalousieRuntime::duplicates($rows,[IAHJalousieRuntime::class,'metadata']);
            if($this->officeKeyStatus($m,IAHJalousieCore::catalogRows($catalog),$dup)!=='bereit')return false;
            if($this->officeBackup())return $this->officeDrive(self::OFFICE_KEYS[$scene],$m);
            if($scene==='vent')return false;
            $ok=(bool)RequestAction($m['legacyAction'],self::OFFICE_KEYS[$scene]);
            $this->SetValue('LastCommand','Büro-Taster '.$scene.($ok?' angefordert – Position prüfen':' abgelehnt'));
            if($ok)$this->SetBuffer('DeviceActions',(string)((int)$this->GetBuffer('DeviceActions')+1));
            return $ok;
        }catch(Throwable $e){return false;}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    private function officeReleaseCheck():array
    {
        if($this->officeBackup())throw new RuntimeException('Manuelle Büro-Übernahme aktiv. Vor Moduswechsel zurückstellen.');
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('OfficeOnly'))
            throw new RuntimeException('Analyse und Test auf Büro beschränken aktivieren.');
        $meta=[IAHJalousieRuntime::class,'metadata'];
        $rows=$this->mappings();
        $office=array_filter($rows,static fn($m)=>IAHJalousieCore::officeChannel($m,$meta));
        if(count($office)!==1)throw new RuntimeException('Büro-Kanal nicht eindeutig.');
        $m=reset($office);$ref=$m['ref'];
        [, $catalog]=$this->catalog();$live=IAHJalousieCore::catalogRows($catalog);
        $c=$this->context();$missing=[];
        if(($live[$ref]['room']??'')!=='buero'||($live[$ref]['floor']??'')!=='EG'||($m['floor']??'')!=='EG'
            ||($live[$ref]['catalogPosition']??0)!==$m['positionFeedback'])$missing[]='Büro-Katalogbindung';
        if(!$m['reviewed'])$missing[]='Zuordnung geprüft';
        if(!$m['legacyRetired']||!$c['ownership'])$missing[]='Übergabe der bisherigen Steuerung';
        if(!$m['safetyVerified'])$missing[]='Schutz geprüft';
        if(!$m['exterior'])$missing[]='Außen';
        if(!in_array($m['doorPolicy']??'',['not_door','contact'],true))$missing[]='Türschutz';
        if(!in_array($m['lockPolicy']??'',['feedback','hardware_verified'],true))$missing[]='Sperrschutz';
        if(($m['lockPolicy']??'')==='feedback'&&$m['lock']===52*1000+839)$missing[]='Sperrbefehl ist keine Rückmeldung';
        if($c['windMax']<=0||$c['gustMax']<=0)$missing[]='Wind- und Böengrenze';
        if($c['windId']!==52*1000+763||$c['gustId']!==31*1000+520)$missing[]='Froggit-Quellen';
        if($this->ReadPropertyBoolean('WindOutput')&&!$c['control'])$missing[]='KNX-Windalarm separat in Betrieb nehmen';
        $seal=IAHJalousieCore::seal($m,$meta);
        $c['control']=true; // Evaluate the proposed state only. Never change ownership or safety evidence.
        $issues=$this->blockers($m,$live,IAHJalousieRuntime::duplicates($rows,$meta),[$ref=>$seal],$c,false);
        $targets=[];
        foreach(['open','close','stop','middle','vent'] as $scene){
            $targets[$scene]=IAHJalousieCore::target($m,'DEVICE:'.$ref,$scene);
            if(!$targets[$scene]&&in_array($scene,['open','close','stop'],true))$missing[]=$scene;
        }
        $wind=json_decode($this->GetBuffer('WindState'),true)?:[];
        if(in_array('office_wind_hold',$issues,true))$missing[]=implode(', ',$wind['reason']??['Winddaten fehlen']);
        return ['missing'=>array_values(array_unique(array_merge($missing,$issues))),'targets'=>$targets,'ref'=>$ref,'seal'=>$seal,'deviceActions'=>0];
    }

    public function OfficeWidgetTest(bool $enable):string
    {
        if($this->houseModeState()!=='')return 'Zuerst Hausübernahme zurücknehmen.';
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            if($enable&&IPS_HasChanges($this->InstanceID))return 'Zuerst Änderungen übernehmen.';
            $check=$this->officeReleaseCheck();
            if(!$enable)return IAHLightingCatalog::json($check);
            if($check['missing'])return 'Gesperrt: '.implode(', ',$check['missing']);
            if($this->ReadPropertyBoolean('ControlEnabled'))return 'Steuerung bereits aktiv. Keine Änderung.';
            // Install only the reviewed office seal. Never carry approvals of other rooms into a test.
            $this->WriteAttributeString('Approvals',IAHLightingCatalog::json([$check['ref']=>$check['seal']]));
            IPS_SetProperty($this->InstanceID,'ControlEnabled',true);
            IPS_ApplyChanges($this->InstanceID);
            return 'Nur Büro aktiviert. Nach Neustart der Windprüfung 10 ruhige Minuten abwarten. Keine Fahrt ausgelöst.';
        }catch(Throwable $e){return 'Büro: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    private function namedGroups():array
    {
        return IJSNamedScenes::read($this->ReadPropertyString('NamedScenes'),$this->mappings(),
            $this->ReadPropertyString('ScenePrograms'),$this->ReadPropertyString('SceneProfiles'));
    }

    /** Copy saved configuration only; never start a drive from the editor. */
    public function CloneSceneProgram(string $source,string $name):string
    {
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            if(IPS_HasChanges($this->InstanceID))return 'Zuerst Änderungen übernehmen.';
            foreach(['Queue','EndChecks','LateWatch'] as $buffer)
                if(json_decode($this->GetBuffer($buffer),true))return 'Bitte warten, bis laufende Fahrten und Rückmeldeprüfungen abgeschlossen sind.';
            $old=$this->ReadPropertyString('ScenePrograms');
            $legacy=$this->ReadPropertyString('NamedScenes');
            $programs=IJSNamedScenes::cloneProgram($old,$legacy,$source,$name);
            $next=IAHLightingCatalog::json($programs);
            IJSNamedScenes::read($legacy,$this->mappings(),$next,$this->ReadPropertyString('SceneProfiles'));
            if(IPS_HasChanges($this->InstanceID)||IPS_GetProperty($this->InstanceID,'ScenePrograms')!==$old)
                throw new RuntimeException('Konfiguration geändert. Bitte nochmals versuchen.');
            IPS_SetProperty($this->InstanceID,'ScenePrograms',$next);
            try{
                if(IPS_ApplyChanges($this->InstanceID)===false||IPS_GetProperty($this->InstanceID,'ScenePrograms')!==$next)
                    throw new RuntimeException('Kopie konnte nicht gespeichert werden.');
            }catch(Throwable $e){
                if(IPS_GetProperty($this->InstanceID,'ScenePrograms')===$next){
                    IPS_SetProperty($this->InstanceID,'ScenePrograms',$old);
                    IPS_ApplyChanges($this->InstanceID);
                }
                throw $e;
            }
        }catch(Throwable $e){return $e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
        try{$this->RefreshConfigurationForm();}catch(Throwable $e){IPS_LogMessage('Jalousien','Szenenkopie gespeichert; Formularaktualisierung: '.$e->getMessage());}
        return 'Szene „'.trim($name).'“ geklont. Keine Fahrt ausgelöst.';
    }

    private function syncNamedControls():void
    {
        $old=json_decode($this->ReadAttributeString('SceneControls'),true)?:[];
        try{$groups=$this->namedGroups();}
        catch(InvalidArgumentException $e){$this->SetValue('LastCommand',$e->getMessage());return;}
        $next=[];
        foreach($groups as $group=>$item){
            $ident=$item['ident'];
            $this->RegisterVariableInteger($ident,'Szene · '.$item['title'],isset($item['targets'])?'IJS.Program':'IJS.Scene',30+count($next));
            $this->EnableAction($ident);
            $next[$ident]=$group;
        }
        foreach(array_diff_key($old,$next) as $ident=>$unused){
            if(preg_match('/^Named[a-f0-9]{24}$/D',$ident))$this->UnregisterVariable($ident);
        }
        $this->WriteAttributeString('SceneControls',IAHLightingCatalog::json($next));
    }

    public function NamedSceneRoutes(int $catalogId):string
    {
        try{
            [$id]=$this->catalog();
            if($id!==$catalogId||!$this->ReadPropertyBoolean('Active'))return '[]';
            $out=[];
            foreach($this->namedGroups() as $group=>$item)
                $out[]=['title'=>$item['title'],'group'=>$group,'program'=>isset($item['targets'])];
            return IAHLightingCatalog::json($out);
        }catch(Throwable $e){return '[]';}
    }

    private function plan(string $group,string $scene): array
    {
        [, $catalog]=$this->catalog();$live=IAHJalousieCore::catalogRows($catalog);
        $rows=$this->mappings();$metadata=[IAHJalousieRuntime::class,'metadata'];
        $duplicates=IAHJalousieRuntime::duplicates($rows,$metadata);
        $approved=json_decode($this->ReadAttributeString('Approvals'),true)?:[];$c=$this->context();$plan=[];
        $named=null;
        if(str_starts_with($group,'NAMED:')){
            $named=$this->namedGroups()[$group]??[];
            if(!$named)throw new RuntimeException('Szene geändert oder nicht vorhanden.');
        }
        $discovered=IAHJalousieRuntime::discover($catalog,$this->ReadPropertyInteger('LegacyShadeVariableID'),false);
        foreach($discovered['rows'] as $ref=>$candidate)if(!isset($rows[$ref])&&IAHJalousieCore::selected($candidate,$group))
            $plan[]=['ref'=>$ref,'title'=>$candidate['title'],'target'=>null,'blockers'=>['not_imported']];
        $orderedRows=$rows;
        if($named!==null){
            $orderedRows=[];
            foreach($named['refs'] as $ref)if(isset($rows[$ref]))$orderedRows[$ref]=$rows[$ref];
        }
        foreach($orderedRows as $ref=>$m){
            $selected=$named!==null?in_array($ref,$named['refs'],true):IAHJalousieCore::selected($m,$group);
            if(!$selected)continue;
            $target=$named!==null?IJSNamedScenes::target($m,$named,$scene):IAHJalousieCore::target($m,$group,$scene);
            if($target===null){$skip=$scene==='shade'&&($group==='LEGACY_SHADE'?($m['legacyShadePolicy']??'none'):($m['shadePolicy']??'none'))==='none';$plan[]=['ref'=>$ref,'title'=>$m['title']??$ref,'target'=>null,'blockers'=>[$skip?'shade_not_applicable':'scene_not_configured']];continue;}
            $issues=$this->blockers($m,$live,$duplicates,$approved,$c,$scene==='stop');
            if(isset($target['tilt'])&&!$m['tiltSet'])$issues[]='tilt_command_missing';
            if(str_starts_with($scene,'tilt:')){
                $existing=json_decode($this->GetBuffer('Queue'),true)?:[];
                if(isset($existing[$ref])||!$this->currentTarget(IAHJalousieRuntime::read($m['positionFeedback']),$m['positionSet'],$target['position'],time()))$issues[]='position_not_confirmed';
            }
            $plan[]=['ref'=>$ref,'title'=>$m['title']??$ref,'target'=>$target,'blockers'=>$issues,'seal'=>$approved[$ref]??''];
        }
        return $plan;
    }

    public function PlanScene(string $group,string $scene): string
    {
        try{return IAHLightingCatalog::json(['group'=>$group,'scene'=>$scene,'deviceActions'=>0,'plan'=>$this->plan($group,$scene)]);}
        catch(Throwable $e){return IAHLightingCatalog::json(['state'=>'unavailable','message'=>$e->getMessage(),'deviceActions'=>0]);}
    }

    public function RequestAction($Ident,$Value)
    {
        if(is_string($Ident)&&str_starts_with($Ident,'Blind')&&is_int($Value)){
            $this->visualCommand($Ident,$Value);return;
        }
        if(is_string($Ident)&&str_starts_with($Ident,'Named')){
            if(!is_int($Value)||!isset(self::COMMANDS[$Value]))throw new InvalidArgumentException('Ungültige Szenenaktion.');
            $controls=json_decode($this->ReadAttributeString('SceneControls'),true)?:[];
            $group=$controls[$Ident]??'';
            $def=$this->namedGroups()[$group]??[];
            if(($def['ident']??null)!==$Ident)throw new RuntimeException('Szene erneut laden.');
            $command=isset($def['targets'])?([1=>'run',2=>'stop'][$Value]??''):self::COMMANDS[$Value];
            $message=$this->ExecuteScene($group,$command);
            if(!str_ends_with($message,'Aufträge vorgemerkt (noch nicht bestätigt).'))throw new RuntimeException($message);
            return;
        }
        if(!isset(self::ACTIONS[$Ident])||!is_int($Value)||!isset(self::COMMANDS[$Value]))throw new InvalidArgumentException('Ungültiger Jalousieauftrag.');
        $this->SetValue($Ident,0);
        $message=$this->ExecuteScene(self::ACTIONS[$Ident],self::COMMANDS[$Value]);
        if(!str_ends_with($message,'Aufträge vorgemerkt (noch nicht bestätigt).'))throw new RuntimeException($message);
    }

    /** Explicit manual action only. All configured targets must pass preflight; no automatic sun movement. */
    public function ExecuteScene(string $group,string $scene): string
    {
        if(!isset(IAHJalousieCore::SCENES[$scene])&&!IAHJalousieCore::customScene($scene)&&!($scene==='run'&&str_starts_with($group,'NAMED:')))return 'Unbekannter Auftrag.';
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            $plan=$this->plan($group,$scene);$ready=[];$blocked=[];
            foreach($plan as $p){
                // Rollers without a shade preset are intentionally not moved by a shade command.
                if($p['target']===null&&$scene==='shade'&&$p['blockers']===['shade_not_applicable'])continue;
                if($p['blockers'])$blocked[]=$p;else $ready[]=$p;
            }
            if($blocked||!$ready){
                $message='Kein Auftrag ausgeführt: '.count($blocked).' blockiert, '.count($ready).' bereit.';
                $this->SetValue('LastCommand',$message);
                return $message;
            }
            $queue=$this->GetBuffer('QueueBoot')===(string)IPS_GetKernelStartTime()?(json_decode($this->GetBuffer('Queue'),true)?:[]):[];
            $this->SetBuffer('QueueBoot',(string)IPS_GetKernelStartTime());
            // Replace pending commands for the same device. Prioritize a verified Stop
            // ahead of other queued moves, without bypassing the KNX safety rules.
            $batch=bin2hex(random_bytes(8));
            $title=str_starts_with($group,'NAMED:')?$this->namedGroups()[$group]['title']:$scene;
            $watch=json_decode($this->GetBuffer('LateWatch'),true)?:[];
            $history=json_decode($this->ReadAttributeString('CommandHistory'),true)?:[];
            $checks=json_decode($this->GetBuffer('EndChecks'),true)?:[];
            $new=[];$changed=false;
            foreach($ready as $p){
                $ref=$p['ref'];
                unset($watch[$ref]);
                if(isset($queue[$ref])){
                    $prev=$queue[$ref];
                    // Keep the original deadline, scope and feedback when the same move is already underway.
                    if($scene!=='stop'&&$prev['seal']===$p['seal']&&$prev['target']===$p['target']
                        &&($group===$prev['group']||(!str_starts_with($group,'NAMED:')&&!str_starts_with($prev['group'],'NAMED:')))){
                        $queue[$ref]['merged']=($prev['merged']??0)+1;
                        if($scene==='run'&&in_array($prev['stage'],['send','tilt'],true)&&!isset($prev['positionSent'])){
                            // Pending members can be merged into this new ordered batch.
                            // Already moving members keep their original feedback deadline.
                            $new[$ref]=$queue[$ref];
                            $new[$ref]['batch']=$batch;
                            $new[$ref]['sceneTitle']=$title;
                            unset($queue[$ref]);
                        }
                        continue;
                    }
                    $p['requireNew']=true;
                    $history[]=$prev+['at'=>time(),'result'=>'replaced','mappingSeal'=>$prev['seal']];
                    $changed=true;
                }
                unset($checks[$ref]);
                if($scene==='run')unset($queue[$ref]); // reinsert replaced jobs in program order
                $new[$ref]=$p+['stage'=>'send','queued'=>time(),'group'=>$group,'scene'=>$scene,'batch'=>$batch,'sceneTitle'=>$title];
            }
            $this->SetBuffer('EndChecks',IAHLightingCatalog::json($checks));
            if($changed)$this->saveHistory($history);
            $this->SetBuffer('LateWatch',IAHLightingCatalog::json($watch));
            $queue=$scene==='stop'?$new+$queue:array_replace($queue,$new);
            $this->SetBuffer('Queue',IAHLightingCatalog::json($queue));
            if($new)$this->SetTimerInterval('Dispatch',1000);
            $message=count($ready).' Aufträge vorgemerkt (noch nicht bestätigt).';
            $this->SetValue('LastCommand',$message);return $message;
        }catch(Throwable $e){return 'Auftrag abgelehnt: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    /** Revalidate every write. At most one bus command per timer tick. */
    private function learnStrokes(array $events):void
    {
        $old=$this->ReadAttributeString('StrokeTimes');
        $saved=IJSBlindProgress::learn(json_decode($old,true)?:[],$events,json_decode($this->ReadAttributeString('Approvals'),true)?:[]);
        $json=IAHLightingCatalog::json($saved);
        if($json!==$old)$this->WriteAttributeString('StrokeTimes',$json);
    }

    private function saveHistory(array $events):void
    {
        $this->learnStrokes($events);
        $json=IAHLightingCatalog::json(array_slice($events,-500));
        $this->WriteAttributeString('CommandHistory',$json);
    }

    private function progress(array $rows,array $approved):array
    {
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,100))return [];
        try{
            $events=json_decode($this->ReadAttributeString('CommandHistory'),true)?:[];
            $queue=json_decode($this->GetBuffer('Queue'),true)?:[];
            $watch=json_decode($this->GetBuffer('LateWatch'),true)?:[];
            $now=time();$dirty=false;
            foreach($watch as $ref=>$batch){
                unset($watch[$ref]);
                if(isset($queue[$ref])||!isset($rows[$ref],$approved[$ref])||
                    $this->GetBuffer('QueueBoot')!==(string)IPS_GetKernelStartTime())continue;
                for($i=count($events)-1;$i>=0;--$i){
                    $event=$events[$i];
                    if($event['ref']!==$ref)continue;
                    if(($event['batch']??null)!==$batch||$event['result']!=='feedback_timeout'||
                        $event['mappingSeal']!==$approved[$ref]||$now-$event['at']>180)break;
                    $m=$rows[$ref];
                    if($m['positionFeedback']===$m['positionSet']||$m['positionFeedback']!==$event['positionSource']||
                        $m['tiltFeedback']!==$event['tiltSource'])break;
                    $position=IAHJalousieRuntime::read($m['positionFeedback']);
                    $tilt=[];
                    if(isset($event['target']['tilt'])&&$m['tiltFeedback']&&$m['tiltFeedback']!==$m['tiltSet']){
                        $format=IAHJalousieCore::slatEncoding(IAHJalousieRuntime::metadata($m['tiltFeedback']));
                        if($format!=='')$tilt=IAHJalousieCore::slatValue(IAHJalousieRuntime::read($m['tiltFeedback']),$format);
                    }
                    $next=IJSBlindProgress::late($event,$position,$tilt,$now);
                    if($next!==$event){$events[$i]=$next;$dirty=true;}
                    if($next['result']==='feedback_timeout')$watch[$ref]=$batch;
                    break;
                }
            }
            if($dirty)$this->saveHistory($events);
            if($this->GetBuffer('LateWatch')!==IAHLightingCatalog::json($watch))$this->SetBuffer('LateWatch',IAHLightingCatalog::json($watch));
            return IJSBlindProgress::summary($events,$queue,$approved);
        }finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    // Only read the separate, verified KNX feedback instance during an explicit action.
    private function requestBlindFeedback(int $feedback,int $command):string
    {
        if(!$feedback||$feedback===$command||!function_exists('KNX_RequestStatus'))return 'unavailable';
        try{
            $info=IAHJalousieRuntime::metadata($feedback);
            if(empty($info['receive'])||empty($info['parent'])||!preg_match('~^2/4/[0-9]+$~D',$info['ga']??'')
                ||!in_array($info['module'],[IAHJalousieCore::DPT5,IAHJalousieCore::DPT20],true)
                ||$info['ga']===(IAHJalousieRuntime::metadata($command)['ga']??''))return 'invalid_source';
            $parent=$info['parent'];
            $cfg=json_decode(IPS_GetConfiguration($parent),true);
            if(($cfg['CapabilityRead']??false)!==true)return 'reading_disabled';
            if((IPS_GetInstance($parent)['InstanceStatus']??0)!==102||IPS_HasChanges($parent))return 'not_ready';
            return KNX_RequestStatus($parent)?'requested':'rejected';
        }catch(Throwable $e){return 'read_error';}
    }

    private function currentTarget(array $state,int $command,int $target,int $now):bool
    {
        $at=$state['updated']??0;
        if(!IJSBlindProgress::matches($state,max($now-301,IPS_GetKernelStartTime()),$now,$target))return false;
        $last=IAHJalousieRuntime::read($command);
        if(($last['updated']??0)<=$at)return true;
        $value=IAHJalousieCore::percent($last['value']??null);
        return $value!==null&&abs($value-$target)<=2;
    }

    // ETS P-041F: individual 2/1/n DPT 1.008 objects only. Channel 18 is a group.
    private const UP_CHANNELS=[
        0=>[43*1000+860,35*1000+491],
        1=>[27*1000+695,29*1000+9],
        2=>[23*1000+712,55*1000+396],
        3=>[33*1000+799,58*1000+674],
        4=>[52*1000+307,13*1000+287],
        5=>[29*1000+31,25*1000+579],
        6=>[40*1000+721,41*1000+535],
        7=>[33*1000+687,32*1000+358],
        8=>[39*1000+308,58*1000+292],
        9=>[19*1000+360,16*1000+280],
        10=>[32*1000+481,19*1000+165],
        11=>[16*1000+902,39*1000+102],
        12=>[20*1000+251,17*1000+587],
        13=>[43*1000+286,24*1000+693],
        14=>[32*1000+271,26*1000+533],
        15=>[42*1000+749,36*1000+749],
        16=>[32*1000+890,38*1000+33],
        17=>[29*1000+817,12*1000+285],
        19=>[33*1000+882,13*1000+326],
        20=>[49*1000+908,33*1000+918],
        21=>[35*1000+390,42*1000+99],
        22=>[10*1000+122,30*1000+135],
        23=>[57*1000+185,28*1000+976],
        24=>[29*1000+66,29*1000+626],
        25=>[41*1000+832,39*1000+272],
        26=>[26*1000+162,13*1000+950],
    ];

    private function upVariable(array $m):int
    {
        $binding=self::HOUSE_CHANNELS[$m['legacyAction']??0]??null;
        if(!$binding||$binding[5]!==$m['positionSet']||$binding[6]!==$m['positionFeedback'])return 0;
        $n=$binding[0];
        if(!isset(self::UP_CHANNELS[$n]))return 0;
        [$parent,$id]=self::UP_CHANNELS[$n];
        $up=IAHJalousieRuntime::metadata($id);
        $set=IAHJalousieRuntime::metadata($m['positionSet']);
        $fb=IAHJalousieRuntime::metadata($m['positionFeedback']);
        if(($set['ga']??'')!=="2/5/$n"||($fb['ga']??'')!=="2/4/$n"||
            ($up['ga']??'')!=="2/1/$n"||$up['module']!==IAHJalousieCore::DPT1||
            $up['type']!==0||$up['dimension']!==8||!$up['write']||$up['parent']!==$parent||
            $up['action']!==$parent||$up['customAction']!==0||IPS_HasChanges($parent))return 0;
        $instance=IPS_GetInstance($parent);
        $bus=$instance['ConnectionID']??0;
        if(($instance['InstanceStatus']??0)!==102||!$bus||$bus!==(IPS_GetInstance($set['parent'])['ConnectionID']??0)
            ||$bus!==(IPS_GetInstance($fb['parent'])['ConnectionID']??0))return 0;
        return $id;
    }

    private function observeEnds(array &$checks,int $now):array
    {
        $completed=[];
        $history=json_decode($this->GetBuffer('EndHistory'),true)?:[];
        $changed=false;
        foreach($checks as $ref=>&$check){
            if($now<$check['at']+$check['delay'])continue;
            $state=IAHJalousieRuntime::read($check['source']);
            $actual=IAHJalousieCore::percent($state['value']??null);
            $fresh=($state['updated']??0)>$check['at'];
            $sample=$check+['ref'=>$ref,'checkedAt'=>$now,'actual'=>$actual,'updated'=>$state['updated']??0,
                'status'=>$actual===null?'unavailable':($actual!==$check['target']?'deviation':($fresh?'confirmed':'unchanged_cache'))];
            if(isset($check['tiltTarget'])){
                $id=$check['tiltSource'];
                $encoding=IAHJalousieCore::slatEncoding(IAHJalousieRuntime::metadata($id));
                $angle=$encoding===''?[]:IAHJalousieCore::slatValue(IAHJalousieRuntime::read($id),$encoding);
                $sample['tiltActual']=$angle['value']??null;
                $sample['tiltUpdated']=$angle['updated']??0;
                $sample['tiltStatus']=match(true){
                    $sample['tiltActual']===null=>'unavailable',
                    $sample['tiltUpdated']<=$check['sentAt']||$sample['tiltUpdated']>$now=>'stale',
                    $sample['tiltActual']!==$check['tiltTarget']=>'deviation',
                    default=>'confirmed'
                };
            }
            $history[]=$sample;
            $changed=true;
            if($check['delay']===5)$check['delay']=15;
            else{
                $completed[$ref]=$sample;
                unset($checks[$ref]);
            }
        }
        unset($check);
        if($changed)$this->SetBuffer('EndHistory',IAHLightingCatalog::json(array_slice($history,-200)));
        return $completed;
    }

    public function Dispatch(): void
    {
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,100))return;
        try{
            $queue=json_decode($this->GetBuffer('Queue'),true)?:[];
            if($this->GetBuffer('QueueBoot')!==(string)IPS_GetKernelStartTime()||!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('ControlEnabled')){
                $this->SetBuffer('EndChecks','[]');$this->SetBuffer('Queue','[]');$this->SetTimerInterval('Dispatch',0);return;
            }
            $checks=json_decode($this->GetBuffer('EndChecks'),true)?:[];
            $completed=$this->observeEnds($checks,time());
            $this->SetBuffer('EndChecks',IAHLightingCatalog::json($checks));
            if(!$queue){
                if(!$checks)$this->SetTimerInterval('Dispatch',0);
                return;
            }
            [, $catalog]=$this->catalog();$live=IAHJalousieCore::catalogRows($catalog);$rows=$this->mappings();
            $meta=[IAHJalousieRuntime::class,'metadata'];$duplicates=IAHJalousieRuntime::duplicates($rows,$meta);
            $approved=json_decode($this->ReadAttributeString('Approvals'),true)?:[];
            $ctx=$this->context();$now=time();$timeout=max(15,min(300,$this->ReadPropertyInteger('TravelTimeout')));
            $results=json_decode($this->ReadAttributeString('CommandHistory'),true)?:[];$sent=false;$dirty=false;
            // Prevent later program members overtaking an initial status-read
            // wait or a first movement using only the slats.
            $firstStart=[];
            foreach($queue as $ref=>$pending){
                if(($pending['scene']??'')==='run'&&in_array($pending['stage']??'',['send','tilt'],true)
                    &&!isset($pending['positionSent']))
                    $firstStart[$pending['batch']]??=$ref;
            }
            foreach($queue as $ref=>&$p){
                if(($p['scene']??'')==='run'&&in_array($p['stage']??'',['send','tilt'],true)
                    &&!isset($p['positionSent'])&&($firstStart[$p['batch']]??$ref)!==$ref)continue;
                $m=$rows[$ref]??null;$stage=$p['stage'];$target=$p['target'];
                $reason=null;
                $scope=$p['group'];$expected=null;
                if($m&&str_starts_with($scope,'NAMED:')){
                    try{$expected=IJSNamedScenes::target($m,$this->namedGroups()[$scope]??[],$p['scene']);}
                    catch(Throwable $e){$expected=null;}
                }elseif($m)$expected=IAHJalousieCore::target($m,$scope,$p['scene']);
                if(!$m||$p['seal']!==($approved[$ref]??null)||$expected===null||$expected!==$target)$reason='mapping_changed';
                elseif(($stage==='send'||$stage==='tilt')&&$now-$p['queued']>300)$reason='queue_expired';
                elseif($bad=$this->blockers($m,$live,$duplicates,$approved,$ctx,!empty($target['stop'])))$reason=implode(', ',$bad);
                elseif($stage==='wait_end'){
                    // Only observe. Neither an unconfirmed nor a deviating angle authorizes a correction.
                    if(isset($checks[$ref]))continue;
                    $sample=$completed[$ref]??null;
                    if(!$sample||$sample['batch']!==$p['batch'])$reason='end_unconfirmed';
                    else{
                        $p['observed']['position']=['value'=>$sample['actual'],'updated'=>$sample['updated']];
                        $p['observed']['tilt']=['value'=>$sample['tiltActual'],'updated'=>$sample['tiltUpdated']];
                        $p['positionOK']=$sample['actual']===$target['position'];
                        $p['tiltOK']=$sample['tiltStatus']==='confirmed';
                        $reason=match(true){
                            $p['positionOK']&&$p['tiltOK']=>'feedback_target_observed',
                            $sample['status']==='deviation'||$sample['tiltStatus']==='deviation'=>'end_deviation',
                            default=>'end_unconfirmed'
                        };
                    }
                }
                elseif($stage==='wait_position'||$stage==='wait_tilt'){
                    $isTilt=$stage==='wait_tilt';$state=IAHJalousieRuntime::read($m[$isTilt?'tiltFeedback':'positionFeedback']);
                    if($isTilt){
                        $format=IAHJalousieCore::slatEncoding($meta($m['tiltFeedback']));
                        if($format!=='')$state=IAHJalousieCore::slatValue($state,$format);
                    }
                    $p['observed'][$isTilt?'tilt':'position']=['value'=>$state['value']??null,'updated'=>$state['updated']??0];
                    $want=$target[$isTilt?'tilt':'position'];$actual=IAHJalousieCore::percent($state['value']??null);
                    if($actual!==null&&abs($actual-$want)<=((!$isTilt&&in_array($p['drive']??'',['knx_up','knx_down'],true))?0:2)&&($state['updated']??0)>$p['sentAt']){
                        if(!$isTilt){
                            $p['positionOK']=true;
                            $p['positionConfirmedAt']=$state['updated'];
                            if(in_array($want,[0,100],true)){
                                $checks[$ref]=['at'=>$state['updated'],'delay'=>5,'source'=>$m['positionFeedback'],
                                    'title'=>$p['title'],'batch'=>$p['batch'],'target'=>$want,'initial'=>$actual];
                            }
                            $p['travelSeconds']=IJSBlindProgress::measured($p,$state['updated']);
                        }else $p['tiltOK']=true;
                        if(!$isTilt&&$target['tilt']!==null){
                            if(($p['drive']??'')==='knx_down'){
                                $checks[$ref]+=['tiltSource'=>$p['tiltSource'],'tiltTarget'=>$target['tilt'],'sentAt'=>$p['positionSent']];
                                $p['stage']='wait_end';
                                $p['tiltDecision']='actuator_only';
                            }else $p['stage']='tilt';
                            continue;
                        }
                        $reason='feedback_target_observed';
                    }elseif($now-$p['sentAt']>($isTilt?$timeout:$p['waitSeconds']))$reason='feedback_timeout';
                    elseif(!$sent&&$isTilt&&!isset($p['tiltRead'])&&$now-$p['sentAt']>=4){
                        $p['tiltRead']=$this->requestBlindFeedback($m['tiltFeedback'],$m['tiltSet']);
                        $sent=$p['tiltRead']==='requested';
                    }
                }elseif(!$sent){
                    $id=0;$value=null;
                    if(!empty($target['stop'])){$id=$m['stop'];$value=true;}
                    elseif($stage==='send'){
                        $p['positionSource']=$m['positionFeedback'];
                        $p['tiltSource']=$m['tiltFeedback']??0;
                        $initial=IAHJalousieRuntime::read($m['positionFeedback']);
                        $p['startPosition']=IAHJalousieCore::percent($initial['value']??null);
                        $timing=IJSBlindProgress::timing([],$ref,$p['seal'],$timeout,json_decode($this->ReadAttributeString('StrokeTimes'),true)?:[]);
                        $from=$p['startPosition'];
                        $direction=$from===null||$from===$target['position']?null:($from>$target['position']?'up':'down');
                        $p['waitSeconds']=($timing[$direction]??$timing)['waitSeconds'];
                        $canReuse=empty($p['requireNew'])&&$m['positionFeedback']!==$m['positionSet'];
                        $mode=$p['scene'];
                        if($mode==='run')$mode=$this->namedGroups()[$scope]['modes'][$ref]??'custom';
                        $fullUp=$mode==='open'&&$target['position']===0&&$target['tilt']===null;
                        $fullDown=$mode==='close'
                            &&$target['position']===100&&in_array($target['tilt'],[null,100],true)
                            &&isset(self::HOUSE_CHANNELS[$m['legacyAction']??0]);
                        // A newer manual up/down telegram can invalidate an otherwise fresh height.
                        $channel=self::HOUSE_CHANNELS[$m['legacyAction']??0][0]??null;
                        if($canReuse&&isset(self::UP_CHANNELS[$channel])){
                            $movement=IAHJalousieRuntime::read(self::UP_CHANNELS[$channel][1]);
                            if(($movement['updated']??0)>($initial['updated']??0))$canReuse=false;
                        }
                        $tiltOnly=str_starts_with($mode,'tilt:');
                        if($tiltOnly&&(!$canReuse||!$this->currentTarget($initial,$m['positionSet'],$target['position'],$now)))$reason='position_not_confirmed';
                        elseif($canReuse&&(!$fullUp||$from===0)&&(!$fullDown||$from===100)&&$this->currentTarget($initial,$m['positionSet'],$target['position'],$now)){
                            $p['positionOK']=true;
                            $p['positionReused']=true;
                            $p['positionConfirmedAt']=$initial['updated'];
                            $p['observed']['position']=['value'=>$initial['value'],'updated'=>$initial['updated']];
                            if($target['tilt']===null)$reason='feedback_target_observed';
                            elseif($fullDown){
                                $encoding=IAHJalousieCore::slatEncoding($meta($m['tiltFeedback']));
                                $angle=$encoding===''?[]:IAHJalousieCore::slatValue(IAHJalousieRuntime::read($m['tiltFeedback']),$encoding);
                                $p['observed']['tilt']=$angle;
                                $p['tiltDecision']='actuator_only';
                                $p['tiltOK']=($angle['value']??null)===100&&($angle['updated']??0)>=$initial['updated']-10
                                    &&$this->currentTarget($angle,$m['tiltSet'],100,$now);
                                $reason=$p['tiltOK']?'feedback_target_observed':'end_unconfirmed';
                            }else{$p['stage']='tilt';continue;}
                        }else{
                            if($canReuse&&($initial['updated']??0)<$now-300&&!isset($p['positionRead'])){
                                $p['positionRead']=$this->requestBlindFeedback($m['positionFeedback'],$m['positionSet']);
                                if($p['positionRead']==='requested'){
                                    $p['readAt']=$now;$sent=true;continue;
                                }
                            }
                            if(isset($p['readAt'])&&$now-$p['readAt']<4&&($initial['updated']??0)<$p['readAt'])continue;
                            $id=$m['positionSet'];$value=$target['position'];
                            if(($fullUp||$fullDown)&&isset(self::HOUSE_CHANNELS[$m['legacyAction']??0])){
                                $id=$this->upVariable($m);
                                if(!$id)$reason=$fullDown?'down_channel_unverified':'up_channel_unverified';
                                else{$value=$fullDown;$p['drive']=$fullDown?'knx_down':'knx_up';}
                            }
                        }
                    }
                    elseif($stage==='tilt'){
                        $state=IAHJalousieRuntime::read($m['positionFeedback']);$position=IAHJalousieCore::percent($state['value']??null);
                        $valid=!empty($p['positionReused'])
                            ?$this->currentTarget($state,$m['positionSet'],$target['position'],$now)
                            :($position!==null&&abs($position-$target['position'])<=2&&($state['updated']??0)>$p['sentAt']);
                        if(str_starts_with($p['scene'],'tilt:')){
                            $channel=self::HOUSE_CHANNELS[$m['legacyAction']??0][0]??null;
                            if(isset(self::UP_CHANNELS[$channel])&&(IAHJalousieRuntime::read(self::UP_CHANNELS[$channel][1])['updated']??0)>($state['updated']??0))$valid=false;
                        }
                        if(!$valid){$p['positionOK']=false;$reason='position_not_confirmed';}
                        else{
                            $angle=[];
                            if(!empty($m['tiltFeedback'])&&$m['tiltFeedback']!==$m['tiltSet']){
                                $encoding=IAHJalousieCore::slatEncoding($meta($m['tiltFeedback']));
                                if($encoding!=='')$angle=IAHJalousieCore::slatValue(IAHJalousieRuntime::read($m['tiltFeedback']),$encoding);
                            }
                            // The actuator can report slats just before or after height.
                            $reused=!empty($p['positionReused']);
                            $confirmed=$p['positionConfirmedAt']??$state['updated'];
                            $at=$angle['updated']??0;
                            $near=$at>=$confirmed-3&&($reused||$at>$p['positionSent']);
                            if(!$reused&&$target['position']===100&&$target['tilt']===100&&$at>$p['positionSent']&&$at>=$confirmed-10)$near=true;
                            if(!$reused&&$now<$confirmed+3)continue;
                            if(!$near&&!$reused&&$target['position']===100&&$target['tilt']===100&&($angle['value']??null)===100){
                                if(!isset($p['preTiltRead'])){
                                    $p['preTiltRead']=$this->requestBlindFeedback($m['tiltFeedback'],$m['tiltSet']);
                                    $p['preTiltAt']=$now;
                                    if($p['preTiltRead']==='requested'){$sent=true;continue;}
                                }
                                if($p['preTiltRead']==='requested'&&$now-$p['preTiltAt']<4)continue;
                            }
                            if($near&&$this->currentTarget($angle,$m['tiltSet'],$target['tilt'],$now)){
                                $p['tiltDecision']='already_at_target';
                                $p['tiltOK']=true;$p['observed']['tilt']=$angle;$reason='feedback_target_observed';
                            }else{
                                $p['tiltDecision']=!$angle?'missing_feedback':(!$near||$at<$now-300?'stale_feedback':'target_not_confirmed');
                                $p['tiltBefore']=$angle['value']??null;
                                $id=$m['tiltSet'];$value=$target['tilt'];
                            }
                        }
                    }else $reason='unknown_stage';
                    if(!$reason&&$id>0&&$value!==null){
                        $sent=true;
                        // Never write feedback or run legacy scripts.
                        try{
                            if(!RequestAction($id,$value))$reason='command_rejected';
                            else{
                                $this->SetBuffer('DeviceActions',(string)((int)$this->GetBuffer('DeviceActions')+1));
                                $p['sentAt']=time();
                                if($stage==='send')$p['positionSent']=$p['sentAt'];
                                $results[]=['at'=>$p['sentAt'],'ref'=>$ref,'title'=>$p['title'],'scene'=>$p['scene'],'group'=>$p['group'],
                                    'result'=>'command_sent','batch'=>$p['batch'],'channel'=>self::HOUSE_CHANNELS[$m['legacyAction']??0][0]??null,
                                    'drive'=>$stage==='tilt'?'tilt':($p['drive']??(!empty($target['stop'])?'stop':'position')),'stage'=>$stage,'id'=>$id,'value'=>$value,'target'=>$target,'queued'=>$p['queued']];
                                $dirty=true;
                                if(!empty($target['stop']))$reason='stop_sent_not_confirmed';
                                elseif($stage==='tilt'&&!$m['tiltFeedback'])$reason='tilt_sent_not_confirmed';
                                else $p['stage']=$stage==='tilt'?'wait_tilt':'wait_position';
                            }
                        }catch(Throwable $e){$reason='command_error';}
                    }elseif(!$reason)$reason='command_not_mapped';
                }
                if($reason!==null){
                    if($reason==='feedback_timeout'){
                        $watch=json_decode($this->GetBuffer('LateWatch'),true)?:[];
                        $watch[$ref]=$p['batch'];
                        $this->SetBuffer('LateWatch',IAHLightingCatalog::json($watch));
                    }
                    $results[]=array_intersect_key($p,array_flip(['batch','sceneTitle','positionSent','positionSource','tiltSource',
                        'waitSeconds','startPosition','travelSeconds','positionOK','tiltOK','positionRead','tiltRead','positionReused','positionConfirmedAt','tiltDecision','tiltBefore','drive','preTiltRead','merged']))+
                        ['at'=>$now,'ref'=>$ref,'title'=>$p['title'],'scene'=>$p['scene'],'result'=>$reason,
                        'mappingSeal'=>$p['seal'],'group'=>$p['group'],'stage'=>$stage,'queued'=>$p['queued'],'sentAt'=>$p['sentAt']??null,'target'=>$target,'observed'=>$p['observed']??[]];
                    $dirty=true;
                    unset($queue[$ref]);
                }
            }
            unset($p);
            $this->SetBuffer('Queue',IAHLightingCatalog::json($queue));
            if($dirty){
                $this->saveHistory($results);
            }
            $this->SetBuffer('EndChecks',IAHLightingCatalog::json($checks));
            if(!$queue&&!$checks)$this->SetTimerInterval('Dispatch',0);
            $this->SetValue('LastCommand',count($queue).' offen. Letzte Rückmeldung: '.($results?end($results)['result']:'ausstehend'));
        }catch(Throwable $e){
            $this->SetTimerInterval('Dispatch',0);$this->SetBuffer('Queue','[]');$this->SetBuffer('EndChecks','[]');
            $this->SetValue('LastCommand','Auftrag abgebrochen: '.$e->getMessage());
        }finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    public function Tick(): void
    {
        IAHBlindObserveGuard::run(fn()=> $this->observeOnce());
    }

    private function observeOnce():void
    {
        if(!$this->ReadPropertyBoolean('Active'))return;
        try{
            [$id,$catalog,$hash]=$this->catalog();$rows=$this->mappings();$c=$this->context();
            $discovery=IAHJalousieRuntime::discover($catalog,$this->ReadPropertyInteger('LegacyShadeVariableID'),false);
            $live=IAHJalousieCore::catalogRows($catalog);
            $inspect=IAHJalousieCore::merge($rows,$discovery['rows']);
            // Display current catalog references after EDIT→PROD without overwriting stored actuator mappings.
            foreach($inspect as &$candidate){$latest=$live[$candidate['ref']]??[];$candidate=array_replace($candidate,array_intersect_key($latest,array_flip(['catalogPosition','catalogTilt','catalogStatus'])));}unset($candidate);
            $meta=[IAHJalousieRuntime::class,'metadata'];$read=[IAHJalousieRuntime::class,'read'];
            $analysis=$inspect;$slatPlans=[];
            try{$sources=$this->tiltSources();}catch(Throwable $e){if(IAHBlindObserveGuard::isDetached($e))throw $e;$sources=[];}
            foreach($analysis as &$row){
                if(empty($row['tiltSet']))continue;
                $p=IAHJalousieCore::slatPlan($meta($row['positionSet'])['ga']??'',$meta($row['tiltSet'])['ga']??'',$sources);
                if(!$p)continue;
                $slatPlans[$row['ref']]=$p;
                if(empty($row['tiltFeedback'])&&$p['source']>0)$row['tiltFeedback']=$p['source'];
            }
            unset($row);
            $report=IAHJalousieCore::report($analysis,$meta,$read);
            $this->syncFinalTilt($analysis);
            $report['finalCatalog']=$this->finalCatalogReport();
            $report['cleanup']=['state'=>$this->ReadAttributeString('CleanupState'),'archive'=>$this->ReadAttributeString('CleanupArchive'),
                'removedControllerIds'=>$this->cleanupDone()?array_values(array_map(static fn($spec)=>$spec[1],self::HOUSE_CHANNELS)):[]];
            $report['houseTransfer']=$this->houseModeState()?:'legacy';
            $audit=$this->auditHandover();
            $report['handoverAudit']=$audit;
            $report['legacyControllers']=$this->oldControllerReport();
            foreach($report['legacyControllers']['items'] as $old){
                if($old['state']==='inactive'||($old['state']==='active'&&$report['houseTransfer']!=='manual'))continue;
                $report['findings'][]=['kind'=>'review','code'=>'jalousie_legacy_'.$old['state'],'ref'=>'legacy-'.$old['instance'],
                    'id'=>$old['instance'],'note'=>$old['name'].' · '.($old['status']??'?').' · '.$old['detail'].' · Automatik '.$old['automation']];
            }
            foreach($audit['issues']??[] as $issue)$report['findings'][]=['kind'=>'review','code'=>'jalousie_handover','ref'=>'house','id'=>$this->InstanceID,'note'=>$issue];
            $report['kitchenTransfer']=$this->cleanupDone()?['state'=>'central']:($this->kitchenBackup()?:['state'=>'legacy']);
            $duplicates=IAHJalousieRuntime::duplicates($inspect,$meta);
            $approved=json_decode($this->ReadAttributeString('Approvals'),true)?:[];
            $windState=json_decode($this->GetBuffer('WindState'),true)?:[];
            $windText=IAHOfficeWind::label($windState,time());
            $report['progress']=$this->progress($rows,$approved);
            $history=json_decode($this->ReadAttributeString('CommandHistory'),true)?:[];
            $tests=[];$held=0;
            foreach($history as $event){
                $key=$event['ref'];
                if(empty($event['mappingSeal'])||$event['mappingSeal']!==($approved[$key]??null))continue;
                if(!in_array($event['result'],['feedback_target_observed','feedback_late','feedback_timeout','position_not_confirmed','end_unconfirmed','end_deviation'],true))continue;
                $tests[$key]=['at'=>$event['at'],'result'=>$event['result'],'stage'=>$event['stage']];
            }
            $report['testOverview']=['observed'=>0,'pending'=>0,'failed'=>0];
            foreach($inspect as $m){
                $ref=$m['ref'];$issues=$this->blockers($m,$live,$duplicates,$approved,$c,false);
                foreach($report['items'] as &$item)if($item['ref']===$ref){
                    $item['closedPosition']=IAHJalousieCore::percent($m['closedPosition']??null);
                    $item['closedTilt']=IAHJalousieCore::percent($m['closedTilt']??null);
                    $item['travel']=IJSBlindProgress::timing([],$ref,$approved[$ref]??'',$this->ReadPropertyInteger('TravelTimeout'),
                        json_decode($this->ReadAttributeString('StrokeTimes'),true)?:[]);
                    $item['activationBlockers']=$issues;
                    $windHold=(bool)array_intersect(['house_wind_hold','office_wind_hold'],$issues);
                    if($windHold)++$held;
                    $item['windHoldLabel']=$windHold?$windText:'';
                    $test=array_intersect($issues,['mapping_not_confirmed_or_changed','catalog_mapping_changed'])?[]:($tests[$ref]??[]);
                    $outcome=match($test['result']??null){
                        null=>'pending','feedback_target_observed','feedback_late'=>'observed',default=>'failed'
                    };
                    ++$report['testOverview'][$outcome];
                    $item['testEvidence']=$test+['state'=>$outcome,'label'=>match($outcome){
                        'observed'=>'Zielwert beobachtet','failed'=>'Rückmeldung prüfen',default=>'Offen'
                    }];
                    if(isset($slatPlans[$ref])){
                        $p=$slatPlans[$ref];
                        $p['status']=match(true){
                            !empty($m['tiltFeedback'])&&$m['tiltFeedback']!==$p['source']=>'Manuelle Quelle prüfen',
                            !$p['matches']=>'Symcon-Instanz fehlt',
                            $p['matches']>1=>'Mehrere Quellen',
                            !$p['source']=>'DPT und Empfang prüfen',
                            $item['tilt']===null=>'Warte auf Rückmeldung',
                            !empty($item['states']['tiltFeedback']['emulationEnabled'])=>'Wert · Emulation aktiv',
                            default=>'Wert vorhanden'
                        };
                        $item['slatPlan']=$p;
                    }
                    $item['autoBindings']=IAHOfficeWind::bindings($item['commandGA']??'',$meta,$read);
                    if(($m['room']??'')==='buero'){
                        try{
                            $item['officeKey']=isset($rows[$ref])?$this->officeKeyStatus($m,$live,$duplicates):'Nicht importiert';
                            $b=$this->officeBackup();
                            $report['officeTransfer']=($b?:['state'=>'legacy'])+['windGuard'=>$this->ReadPropertyBoolean('OfficeGuardWind'),'contactGuard'=>$this->ReadPropertyBoolean('OfficeGuardWindow'),'movementHold'=>$b?$this->officeHold($m):''];
                            if($b&&$ref===$b['ref']&&IAHJalousieCore::officeChannel($m,$meta)){
                                $pos=$item['position']??null;
                                $this->SetValue('OfficeFeedback',$pos===null?'Unbekannt':$pos.' %');
                            }
                        }catch(Throwable $e){if(IAHBlindObserveGuard::isDetached($e))throw $e;$item['officeKey']=$e->getMessage();}
                        $report['officeKey']=$item['officeKey'];
                        $report['windOutputRequested']=$this->ReadPropertyBoolean('WindOutput');
                        $item['officeTest']=['channelMatched'=>IAHJalousieCore::officeChannel($m,$meta),
                            'officeOnly'=>$this->ReadPropertyBoolean('OfficeOnly'),'ready'=>!$issues&&$this->ReadPropertyBoolean('OfficeOnly'),
                            'doorPolicy'=>$m['doorPolicy']??'unknown','lockPolicy'=>$m['lockPolicy']??'unknown',
                            'ownership'=>$c['ownership'],'control'=>$c['control'],'safetyVerified'=>!empty($m['safetyVerified']),
                            'weather'=>[]];
                        foreach(['window'=>[24*1000+765,57*1000+542],'lockCommand'=>[52*1000+839,15*1000+153]] as $key=>[$candidate,$parent]){
                            if(($meta($candidate)['parent']??0)===$parent)
                                $item['officeTest'][$key]=['id'=>$candidate,'state'=>$read($candidate),'verified'=>false];
                        }
                        foreach(['wind','gust'] as $name)$item['officeTest']['weather'][$name]=[
                            'id'=>$c[$name.'Id'],'max'=>$c[$name.'Max'],'state'=>$read($c[$name.'Id'])];
                    }
                    if(isset($rows[$ref])&&IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1)){
                        try{
                            $office=($this->officeBackup()['ref']??'')===$ref&&($item['officeKey']??'')==='bereit';
                            $native=$c['control']&&$c['ownership']&&!empty($m['legacyRetired'])&&!empty($m['reviewed'])&&!empty($m['safetyVerified'])&&!$issues;
                            $item['views']=$this->visualSync($m,$item,$live[$ref]??[],$office,$native);
                            $v=$item['views'];$tile=($m['floor']??'')==='EG'?14*1000+505:21*1000+716;
                            $linked=$v['state']==='linked';
                            $item['routes']=['webFrontLink'=>$linked,'tileLink'=>$linked&&IPS_LinkExists($tile)&&IPS_GetParent($tile)===17*1000+858&&IPS_GetLink($tile)['TargetID']===$v['floorParent'],
                                'alexaMapped'=>false,'widgetEligible'=>$office||$native||($item['officeKey']??'')==='bereit'];
                        }catch(Throwable $e){if(IAHBlindObserveGuard::isDetached($e))throw $e;$item['views']=['state'=>'error','message'=>$e->getMessage()];}
                        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
                    }
                    $item['solarProposal']=IAHJalousieCore::solar($m,$c,$read,time());
                    $item['imported']=isset($rows[$ref]);
                }
                unset($item);
                foreach(array_intersect($issues,['catalog_mapping_changed','shared_actuator_binding','mapping_not_confirmed_or_changed','other_controller_active']) as $issue)
                    $report['findings'][]=['kind'=>'review','code'=>'jalousie_'.$issue,'ref'=>$ref,'room'=>$m['room'],'title'=>$m['title'],'note'=>$issue];
            }
            if($this->cleanupDone())$report['officeTransfer']=['state'=>'central'];
            $report['tiltSourcesForReview']=$sources;
            if($this->visualBindings()){
                try{
                    $routes=json_decode($this->VisualRoutes($id),true,512,JSON_THROW_ON_ERROR);
                    foreach($report['items'] as &$row){
                        if(!isset($row['routes']))continue;
                        $view=$row['views'];
                        $route=$routes[$view['input']??0]??[];
                        $row['routes']['alexaMapped']=isset($view['control'])&&($route['control']??0)===$view['control']
                            &&($route['feedback']??0)===$view['feedback'];
                    }
                    unset($row);
                }catch(Throwable $e){if(IAHBlindObserveGuard::isDetached($e))throw $e;$report['routeCheck']='unavailable';}
            }
            $report['officeWind']=$windState;
            $report['windHistory']=json_decode($this->ReadAttributeString('WindHistory'),true)?:[];
            $report['windHoldCount']=$held;
            $report['counts']['review']=count($report['findings']);
            $report+=['schema'=>1,'mode'=>$c['control']?'manual':'analysis_only','at'=>time(),'catalogId'=>$id,'catalogHash'=>$hash,
                'deviceActions'=>(int)$this->GetBuffer('DeviceActions'),'houseMode'=>$c['mode'],'houseModeInputs'=>['source'=>$c['modeSource'],'reason'=>$c['modeReason'],'instance'=>$c['modeInstance'],'known'=>$c['mode']!=='unknown','dayId'=>$c['dayId'],'nightId'=>$c['nightId'],'day'=>$c['day'],'night'=>$c['night']],
                'endChecks'=>json_decode($this->GetBuffer('EndHistory'),true)?:[],'pendingEndChecks'=>count(json_decode($this->GetBuffer('EndChecks'),true)?:[]),
                'pending'=>count(json_decode($this->GetBuffer('Queue'),true)?:[]),'recentCommands'=>json_decode($this->ReadAttributeString('CommandHistory'),true)?:[],
                'solarMode'=>'proposal_only','imported'=>count($rows),'legacyShadeCount'=>$discovery['legacyShadeCount']];
            $this->SetValue('HouseMode',match($c['mode']){'day'=>'Tag','night'=>'Nacht',default=>'Unbekannt / widersprüchlich'});
            $this->SetValue('Report',IAHLightingCatalog::json($report));
            $this->SetValue('Summary',count($inspect).' Jalousien, '.count($rows).' übernommen, '.$report['counts']['review'].' Prüfhinweise. '.($held?$held.' mit Windsperre · '.$windText:($c['control']?'Manueller Betrieb.':('Büro-Widget: '.($report['officeKey']??'aus').'. Automatik aus.'))));
        }catch(Throwable $e){
            if(IAHBlindObserveGuard::isDetached($e))throw $e;
            $this->SetValue('Report','{}');$this->SetValue('Summary','Analyse nicht verfügbar: '.$e->getMessage());$this->SetValue('HouseMode','Unbekannt');
        }
    }

    public function GetReport(): string
    {
        return $this->ReadPropertyBoolean('Active')?(string)$this->GetValue('Report'):'{}';
    }

    public function GetConfigurationForm(): string
    {
        $rows=array_values($this->mappings());$report=json_decode((string)$this->GetValue('Report'),true)?:[];
        $col=static function(string $name,string $caption,string $type='Label',array $extra=[]):array{
            return ['name'=>$name,'caption'=>$caption,'width'=>$type==='Label'?'160px':'120px','save'=>true]+($type==='Label'?[]:['edit'=>['type'=>$type]+$extra]);
        };
        $select=static fn(array $options):array=>['options'=>array_map(static fn($v,$t)=>['caption'=>$t,'value'=>$v],array_keys($options),array_values($options))];
        $cols=[];
        foreach(['ref'=>'Katalog-Schlüssel','room'=>'Raum-Schlüssel','roomLabel'=>'Raum','title'=>'Jalousie','legacyAction'=>'Eingang','legacyScript'=>'Bisheriges Skript','catalogPosition'=>'Katalog-Position','catalogTilt'=>'Katalog-Lamelle','catalogStatus'=>'Katalog-Status','legacyShadePolicy'=>'Alte Beschattung'] as $k=>$caption)$cols[]=$col($k,$caption);
        $cols[]=$col('floor','Etage','Select',$select([''=>'Zuordnen','EG'=>'EG','OG'=>'OG','KG'=>'Keller']));
        foreach(['positionFeedback'=>'Position Ist','positionSet'=>'Position Soll','tiltFeedback'=>'Lamelle Ist','tiltSet'=>'Lamelle Soll','stop'=>'Schritt/Stop','lock'=>'Sperrstatus','door'=>'Türkontakt','temperature'=>'Raumtemperatur'] as $k=>$caption)$cols[]=$col($k,$caption,'SelectVariable');
        foreach(['openPosition'=>'Auf %','closedPosition'=>'Zu %','closedTilt'=>'Zu Lamelle %','shadePosition'=>'Schatten %','shadeTilt'=>'Schatten Lamelle %','middlePosition'=>'Mitte % (-1=50 % relativ)','ventPosition'=>'Lüften % (-1=20 % relativ)'] as $k=>$caption)$cols[]=$col($k,$caption,'NumberSpinner',['minimum'=>-1,'maximum'=>100]);
        $cols[]=$col('shadePolicy','Beschattung','Select',$select(['none'=>'Keine','shade'=>'Beschatten','open'=>'Öffnen']));
        $cols[]=$col('doorPolicy','Türschutz','Select',$select(['unknown'=>'Ungeprüft','contact'=>'Türkontakt','not_door'=>'Kein Türbereich']));
        $cols[]=$col('lockPolicy','Sperre','Select',$select(['unknown'=>'Ungeprüft','feedback'=>'Sperrrückmeldung','hardware_verified'=>'Hardware geprüft']));
        foreach(['doorClosed'=>'Tür geschlossen bei TRUE','lockClear'=>'Sperre frei bei TRUE','exterior'=>'Außen','reviewed'=>'Zuordnung geprüft','legacyRetired'=>'Alt-Automatik abgelöst','safetyVerified'=>'Schutz geprüft','auto'=>'Solar analysieren'] as $k=>$caption)$cols[]=$col($k,$caption,'CheckBox');
        $cols[]=$col('azimuth','Fassadenrichtung °','NumberSpinner',['minimum'=>-1,'maximum'=>359]);
        $preview=[];
        foreach($report['items']??[] as $item)$preview[]=['upTime'=>($item['travel']['up']['seconds']??'–').' s ('.($item['travel']['up']['samples']??0).')',
            'downTime'=>($item['travel']['down']['seconds']??'–').' s ('.($item['travel']['down']['samples']??0).')',
            'travel'=>($item['travel']['waitSeconds']??'–').' s · '.($item['travel']['samples']??0).' Fahrten','scope'=>!empty($item['directOnly'])?'Einzeln + explizite Szene':'Gruppe + einzeln','test'=>$item['testEvidence']['label']??'Offen','wind'=>$item['windHoldLabel']??'','room'=>$item['roomLabel'],'title'=>$item['title'],'floor'=>$item['floor'],'position'=>$item['position']===null?'Unbekannt':$item['position'].' %','issues'=>implode(', ',$item['issues']),'channel'=>($item['channelAudit']['state']??'unknown').' | '.implode(', ',$item['channelAudit']['catalogCommandGAs']??[]),'stop'=>implode('; ',$item['channelAudit']['stop']['reasons']??[]),'blocked'=>implode(', ',$item['activationBlockers']??[]),'solar'=>$item['solarProposal']??'hold'];
        try{$prep=$this->housePreparation();}catch(Throwable $e){$prep=['error'=>$e->getMessage()];}
        $audit=$report['handoverAudit']??[];
        $old=$report['legacyControllers']??[];
        $legacyRows=[];
        foreach($old['items']??[] as $row)$legacyRows[]=['instance'=>(string)$row['instance'],'name'=>$row['name'],'status'=>(string)($row['status']??'?'),
            'automation'=>$row['automation'],'detail'=>($row['matches']??true)?$row['detail']:'Zuordnung prüfen · '.$row['detail'],
            'slats'=>(string)($row['slatsId']??'–')];
        $legacyCols=[];
        foreach(['instance'=>'ID','name'=>'Blind Controller','automation'=>'Automatik','status'=>'Status','detail'=>'Prüfhinweis','slats'=>'Alte Lamellen-ID'] as $key=>$label)
            $legacyCols[]=['name'=>$key,'caption'=>$label,'width'=>'auto','save'=>false];
        $slats=[];
        foreach($report['items']??[] as $item){
            $p=$item['slatPlan']??null;
            if(!$p)continue;
            $slats[]=['name'=>$item['title'],'ga'=>$p['plannedFeedback'],'actor'=>$p['actor'].' / '.$p['object'],
                'format'=>match($item['states']['tiltFeedback']['encoding']??''){'byte'=>'Byte → %','percent'=>'Prozent',default=>'–'},
                'variable'=>$p['source']?'#'.$p['source']:'–','status'=>$p['status']??'Analyse aktualisieren',
                'actual'=>isset($item['tilt'])&&($item['ids']['tiltFeedback']??0)===$p['source']?$item['tilt'].' %':'–',
                'updated'=>!empty($item['states']['tiltFeedback']['updated'])?date('d.m. H:i:s',$item['states']['tiltFeedback']['updated']):'–'];
        }
        usort($slats,static fn($a,$b)=>strcmp($a['ga'],$b['ga']));
        $slatColumns=[];
        foreach(['name'=>'Jalousie','ga'=>'Status-GA','actor'=>'Aktor / Objekt','variable'=>'Variable','format'=>'Format','status'=>'Prüfung','actual'=>'Lamelle Ist','updated'=>'Letzter Wert'] as $name=>$caption)
            $slatColumns[]=['name'=>$name,'caption'=>$caption,'width'=>'auto','save'=>false];
        $choices=[];
        foreach($rows as $row)$choices[]=['caption'=>$row['title'],'value'=>$row['ref']];
        $options=[];
        foreach($rows as $m)if(!empty($m['legacyAction'])&&in_array($m['floor']??'',['EG','OG'],true))
            $options[]=['value'=>IJSNamedScenes::option($m),'caption'=>$m['floor'].' · '.$m['title']];
        array_unshift($options,['caption'=>'Jalousie auswählen','value'=>'']);
        $modes=[''=>'Ziel auswählen','open'=>'Offen','close'=>'Geschlossen','shade'=>'Beschattung',
            'middle'=>'Mitte','vent'=>'Lüften','custom'=>'Eigene Werte'];
        try{
            foreach(IJSNamedScenes::profiles($this->ReadPropertyString('SceneProfiles')) as $key=>$profile)
                $modes[$key]='Profil · '.$profile['name'];
            $summary=count($this->namedGroups()).' ausführbare Szenen';
        }catch(InvalidArgumentException $e){$summary=$e->getMessage().' Szenen bis zur Korrektur gesperrt.';}
        $nameColumn=['name'=>'name','caption'=>'Name','width'=>'220px','save'=>true,'add'=>'','edit'=>['type'=>'ValidationTextBox']];
        $memberColumn=['name'=>'member','caption'=>'Jalousie','width'=>'auto','save'=>true,'add'=>'','edit'=>['type'=>'Select','options'=>$options]];
        $positionColumn=['name'=>'position','caption'=>'Position %','width'=>'115px','save'=>true,'add'=>50,
            'edit'=>['type'=>'NumberSpinner','minimum'=>0,'maximum'=>100]];
        $tiltColumn=['name'=>'tilt','caption'=>'Lamelle %','width'=>'115px','save'=>true,'add'=>-1,
            'edit'=>['type'=>'NumberSpinner','minimum'=>-1,'maximum'=>100]];
        $memberList=['type'=>'List','rowCount'=>max(15,count($options)-1),'changeOrder'=>true,'add'=>true,'delete'=>true,'columns'=>[
            $memberColumn,['name'=>'mode','caption'=>'Ziel / Profil','width'=>'185px','save'=>true,'add'=>'','edit'=>['type'=>'Select']+$select($modes)],
            $positionColumn,$tiltColumn]];
        $cloneOptions=[['caption'=>'Szene auswählen','value'=>'']];
        foreach(json_decode($this->ReadPropertyString('ScenePrograms'),true)?:[] as $program)
            if(is_array($program)&&is_string($program['name']??null)&&trim($program['name'])!=='')
                $cloneOptions[]=['caption'=>$program['name'],'value'=>trim($program['name'])];
        $sceneItems=[
            ['type'=>'Label','caption'=>'Szenen und Jalousien per Drag & Drop verschieben. Fahrstarts einer Szene erfolgen von oben nach unten. Ohne Mitglieder bleibt die Szene ein Entwurf.'],
            ['type'=>'Label','caption'=>'Nur „Eigene Werte“ verwendet die beiden Prozentfelder. Lamelle -1 lässt sie unverändert, 0 ist ein echtes Ziel. Wintergarten-Tür nur nach ausdrücklicher Auswahl.'],
            ['type'=>'List','name'=>'ScenePrograms','caption'=>'Szenen','rowCount'=>max(8,count($cloneOptions)-1),'changeOrder'=>true,'add'=>true,'delete'=>true,'columns'=>[
                $nameColumn,['name'=>'aliases','caption'=>'Alternative Sprachbefehle','width'=>'200px','add'=>'','edit'=>['type'=>'ValidationTextBox']],['name'=>'members','caption'=>'Jalousien und Ziele','width'=>'auto','save'=>true,'add'=>[],'edit'=>$memberList]]],
            ['type'=>'PopupButton','caption'=>'Gespeicherte Szene klonen','popup'=>[
                'caption'=>'Szene klonen','items'=>[
                    ['type'=>'Select','name'=>'IJSCloneSource','caption'=>'Ursprungsszene','options'=>$cloneOptions,'value'=>''],
                    ['type'=>'ValidationTextBox','name'=>'IJSCloneName','caption'=>'Name der neuen Szene','value'=>'']],
                'buttons'=>[['caption'=>'Klonen','onClick'=>'$result = IJS_CloneSceneProgram($id, (string)$IJSCloneSource, (string)$IJSCloneName); echo str_ends_with($result, "geklont. Keine Fahrt ausgelöst.") ? "MESSAGE:" . $result : $result;']]
            ]],
            ['type'=>'Label','caption'=>'Eigene Profile hier speichern, und übernehmen. Änderungen wirken in allen Szenen mit diesem Profil.'],
            ['type'=>'List','name'=>'SceneProfiles','caption'=>'Wiederverwendbare Profile','rowCount'=>3,'add'=>true,'delete'=>true,
                'columns'=>[array_replace($nameColumn,['width'=>'auto']),$positionColumn,$tiltColumn]],
            ['type'=>'Label','caption'=>$summary.' · WebFront: „Szene · Name“ verlinken. Umbenennen oder Entfernen löscht die bisherige Szenenvariable.']
        ];
        if(json_decode($this->ReadPropertyString('NamedScenes'),true)){
            $sceneItems[]=['type'=>'List','name'=>'NamedScenes','caption'=>'Bisherige Gruppen mit gemeinsamem Befehl (Build 88)',
                'rowCount'=>4,'add'=>true,'delete'=>true,'columns'=>[$nameColumn,$memberColumn]];
        }
        $elements=[
            ['type'=>'ExpansionPanel','caption'=>'Zentrale Jalousien-Szenen','expanded'=>true,'items'=>$sceneItems],
            ['type'=>'CheckBox','name'=>'Active','caption'=>'Analyse aktivieren'],
            ['type'=>'Label','caption'=>'Erst Zuordnung und KNX-Schutz prüfen. Import und Analyse senden keine Telegramme. Mitte/Lüften: -1 verwendet 50/20 % des bestätigten Auf-Zu-Wegs; eigene Positionswerte müssen erneut bestätigt werden.'],
            ['type'=>'SelectScript','name'=>'CatalogScriptID','caption'=>'RoomsCatalog PROD (0 = automatisch)'],
            ['type'=>'SelectVariable','name'=>'LegacyShadeVariableID','caption'=>'Alte Beschattungsvariable (optional)'],
            ['type'=>'ExpansionPanel','caption'=>'Hausmodus – zentrale Instanz (nur lesen)','items'=>[
                ['type'=>'Label','caption'=>'IPSHouseMode wird automatisch verwendet. Bei unbekannter, deaktivierter oder mehrfach vorhandener zentraler Instanz bleibt der Hausmodus unbekannt. Keine eigene Tag/Nacht-Schaltung.'],
                ['type'=>'Label','caption'=>'Letzte Diagnose: '.($report['houseMode']??'unknown').' – '.($report['houseModeInputs']['reason']??'Noch nicht beobachtet')],
                ['type'=>'SelectVariable','name'=>'DayStatusID','caption'=>'Nur ohne IPSHouseMode: Tag=1 / Nacht=0'],
                ['type'=>'SelectVariable','name'=>'NightStatusID','caption'=>'Nur ohne IPSHouseMode: Nacht=1 / Tag=0']]],
            ['type'=>'ExpansionPanel','caption'=>'Windvorwarnung für Alexa (ohne Fahrt)','items'=>[
                ['type'=>'Label','caption'=>(string)$this->GetValue('WindPreview')],
                ['type'=>'NumberSpinner','name'=>'WindNotice','caption'=>'Vorwarnung Wind km/h','digits'=>1,'minimum'=>0],
                ['type'=>'NumberSpinner','name'=>'GustNotice','caption'=>'Vorwarnung Böen km/h','digits'=>1,'minimum'=>0],
                ['type'=>'Label','caption'=>'Froggit. Nur Hinweis, keine Schutzgrenze. Durchsage bei Alexa aktivieren. Entwarnung nach 10 ruhigen Minuten.']
            ]],
            ['type'=>'ExpansionPanel','caption'=>'KNX-Windalarm Büro – aktive Ausgabe, getrennt von Alexa','items'=>[
                ['type'=>'Label','caption'=>'Wind und Böen in km/h. Bei Grenzwert, fehlenden oder alten Daten Alarm. Rücknahme nach 10 ruhigen Minuten.'],
                ['type'=>'Label','caption'=>'Für Alexa ausgeschaltet lassen. Aktivierung blockiert den manuellen Büro-Widget-Test. Nur nach ETS-Inbetriebnahme 2/0/9, DPT 1.005, EG Büro Windalarm. Zyklus 60 s, Überwachung im Aktor 180 s.'],
                ['type'=>'Label','caption'=>'Start kann Schutzfahrt auslösen. Bei Abschaltung fällt das zyklische Signal aus. Bestehende Sperrobjekte bleiben unverändert.'],
                ['type'=>'Label','caption'=>(string)$this->GetValue('WindStatus')],
                ['type'=>'CheckBox','name'=>'WindOutput','caption'=>'ETS-Ziel ausschließlich Büro, sichere Alarmfahrt und Überwachung geprüft – Windalarm senden (nur bei Büro-Test, Übergabe und manueller Freigabe)']
            ]],
            ['type'=>'ExpansionPanel','caption'=>'Wind / Sonnenschutz – Grenzwerte selbst festlegen','items'=>array_merge(
                array_map(static fn($n,$c)=>['type'=>'SelectVariable','name'=>$n,'caption'=>$c],['WindID','GustID','SolarID','SunAzimuthID','SunElevationID'],['Wind (km/h)','Böen (km/h)','Sonneneinstrahlung','Sonnenazimut (°)','Sonnenhöhe (°)']),
                array_map(static fn($n,$c)=>['type'=>'NumberSpinner','name'=>$n,'caption'=>$c,'digits'=>1],['WindMax','GustMax','SolarOn','SolarOff','TemperatureOn','SunAngle','MinElevation'],['Windgrenze','Böengrenze','Sonne EIN (Einheit der Quelle)','Sonne AUS','Raumtemperatur EIN °C','Fassadenwinkel ±°','Min. Sonnenhöhe °']),
                [['type'=>'CheckBox','name'=>'SolarAnalysis','caption'=>'Solarvorschläge analysieren (keine automatische Fahrt)']])],
            ['type'=>'List','name'=>'Mappings','caption'=>'Jalousien und Zuordnungen','rowCount'=>12,'add'=>false,'delete'=>false,'columns'=>$cols,'values'=>$rows],
            ['type'=>'ExpansionPanel','caption'=>'Aktive manuelle Steuerung – erst nach Übergabe','items'=>[
                ['type'=>'CheckBox','name'=>'OfficeManualWidget','caption'=>'Büro einzeln im Widget manuell bedienen (nur unter Sicht)'],
                ['type'=>'CheckBox','name'=>'OfficeGuardWind','caption'=>'Nach Übernahme neue Fahrten bei Windalarm oder fehlenden Winddaten sperren (keine Schutzfahrt)'],
                ['type'=>'CheckBox','name'=>'OfficeGuardWindow','caption'=>'Nach Übernahme nur bei geschlossenem Kontakt laut Büro-Zuordnung fahren (maximal 180 Sekunden alt)'],
                ['type'=>'Label','caption'=>'Dafür Büro-Test und Analyse aktiv lassen. Übergabe, manuelle Modulsteuerung und Windalarm-Ausgabe ausgeschaltet lassen.'],
                ['type'=>'CheckBox','name'=>'OfficeOnly','caption'=>'Test auf Büro beschränken (alle anderen Kanäle sperren, Schutzprüfungen bleiben aktiv)'],
                ['type'=>'CheckBox','name'=>'OwnershipConfirmed','caption'=>'Alte Skripte und überlappende Symcon-Automatik bewusst abgelöst; KNX-Sicherheit bleibt aktiv'],
                ['type'=>'CheckBox','name'=>'ControlEnabled','caption'=>'Manuelle Steuerung freigeben'],
                ['type'=>'NumberSpinner','name'=>'TravelTimeout','caption'=>'Wartezeit in Sekunden (Lamelle und Mindestwert für Position, je Richtung anfangs mindestens 120 s)','minimum'=>15,'maximum'=>300]]],
            ['type'=>'NumberSpinner','name'=>'Interval','caption'=>'Analyseintervall (Sekunden)','minimum'=>5,'maximum'=>60]];
        $migration=json_decode($this->PreviewCatalogMigration(),true)?:[];
        $migrationRows=[];foreach($migration['items']??[] as $proposal)$migrationRows[]=['title'=>$proposal['title'],'expected'=>$proposal['expected'],'actual'=>$proposal['actual'],'old'=>implode(' / ',$proposal['old']),'new'=>$proposal['new']?implode(' / ',$proposal['new']):'Manuell','note'=>$proposal['note']];
        $mcols=[];foreach(['title'=>'Jalousie','expected'=>'KNX Soll-GA','actual'=>'Katalog-GA','old'=>'Alt Pos/Lam/Status','new'=>'Vorschlag Pos/Lam/Status','note'=>'Prüfung'] as $k=>$caption)$mcols[]=['name'=>$k,'caption'=>$caption,'width'=>'auto','save'=>false];
        $sceneRows=[];
        foreach($report['progress']['scenes']??[] as $scene){
            foreach($scene['members'] as $member)$sceneRows[]=[
                'name'=>$scene['title'],'device'=>$member['title'],'position'=>$member['position'],
                'tilt'=>$member['tilt'],'result'=>$member['label'],'at'=>date('d.m. H:i:s',$member['at'])];
        }
        $sceneCols=[];
        foreach(['name'=>'Szene','device'=>'Jalousie','position'=>'Position','tilt'=>'Lamelle','result'=>'Ergebnis','at'=>'Stand'] as $key=>$label)
            $sceneCols[]=['name'=>$key,'caption'=>$label,'width'=>'auto','save'=>false];
        $pcols=[];foreach(['room'=>'Raum','title'=>'Jalousie','floor'=>'Etage','scope'=>'Bedienung','position'=>'Istposition','test'=>'Fahrtest','upTime'=>'Auf (Anzahl)','downTime'=>'Zu (Anzahl)','travel'=>'Max. Wartezeit','wind'=>'Windsperre','issues'=>'Prüfhinweise','channel'=>'KNX-Kanal','stop'=>'Stop-Prüfung','blocked'=>'Freigabe fehlt','solar'=>'Sonne Vorschlag'] as $k=>$caption)$pcols[]=['name'=>$k,'caption'=>$caption,'width'=>'auto','save'=>false];
        array_unshift($elements, require dirname(__DIR__).'/libs/ModuleVersion.php');
        $actions=[
            ['type'=>'ExpansionPanel','caption'=>'Hausübernahme – alle 26 Jalousien','expanded'=>true,'items'=>[
                ['type'=>'Label','caption'=>'Alte Blind Controller · '.($old['inactive']??0).'/26 inaktiv · '.($old['active']??0).' aktiv · '.($old['error']??0).' Fehler · '.($old['unknown']??0).' unklar'],
                ['type'=>'List','caption'=>'Altinstanzen laut letzter Analyse','rowCount'=>6,'add'=>false,'delete'=>false,'columns'=>$legacyCols,'values'=>$legacyRows],
                ['type'=>'Button','caption'=>'Alte Blind Controller stilllegen','enabled'=>$this->houseModeState()==='manual',
                    'confirm'=>'Bei Stillstand alte Automatiken ausschalten und nur bei Lamellenfehlern die alte Lamellen-ID sichern und lösen? KNX und neue Steuerung bleiben erhalten.',
                    'onClick'=>'echo IJS_HouseTransfer($id, "retireOld"); IJS_RefreshConfigurationForm($id);'],
                ['type'=>'Button','caption'=>'Alte Lamellenzuordnungen wiederherstellen','enabled'=>$this->ReadAttributeString('LegacySlats')!=='[]',
                    'confirm'=>'Gesicherte Zuordnungen in den alten Instanzen wiederherstellen? Frühere Fehler können zurückkehren. Die Automatik bleibt aus.',
                    'onClick'=>'echo IJS_HouseTransfer($id, "restoreOld"); IJS_RefreshConfigurationForm($id);'],
                ['type'=>'Label','caption'=>isset($audit['at'])?'Kontrolle '.date('H:i:s',$audit['at']).' · Aktionen '.$audit['actions'].'/26 · Links '.$audit['links'].'/26 · pausierte Ereignisse '.$audit['paused'].'/58 '.implode(', ',$audit['issues']):'Noch keine aktuelle Übernahmekontrolle'],
                ['type'=>'Label','caption'=>'Stand: '.($this->houseModeState()?:'bisherige Steuerung').' · Nur manuelle Bedienung. Keine automatische Windfahrt. Beide Wohnzimmer-Schiebetürkontakte werden gemeinsam geprüft.'],
                ['type'=>'Label','caption'=>'Mitte wie bisher 44 % bei Rollläden und 50 % bei Raffstores, Lüften 70 % (eigene Vorgaben bleiben). 58 Anzeigeereignisse werden pausiert.'],
                ['type'=>'Button','caption'=>'Übernahme vorab prüfen (optional)','onClick'=>'echo IJS_HouseTransfer($id, "check");'],
                ['type'=>'Button','caption'=>'Alle 26 Jalousien übernehmen','enabled'=>!$this->houseSnapshot(),
                    'confirm'=>'Ich bestätige Stillstand und freie Fahrwege, geprüfte KNX-Aktorsperren, Türkontakte (Aus = geschlossen) und keine konkurrierende Automatik. Alle manuellen Eingänge einschließlich Gruppen und Alexa umstellen, Büro-Test beenden und Stopp Wohnzimmer Ost korrigieren? Keine Fahrt.',
                    'onClick'=>'echo IJS_HouseTransfer($id, "confirmedManual"); IJS_RefreshConfigurationForm($id);'],
                ['type'=>'Button','caption'=>'Gesamte Hausübernahme zurücknehmen','enabled'=>(bool)$this->houseSnapshot(),'confirm'=>'Bei Stillstand alle bisherigen Aktionen, Anzeigeereignisse, Verknüpfungen und Modulzuordnungen wiederherstellen?','onClick'=>'echo IJS_HouseTransfer($id, "restore"); IJS_RefreshConfigurationForm($id);']
            ]],
            ['type'=>'ExpansionPanel','caption'=>'Lamellenrückmeldungen – 21 Raffstores','items'=>[
                ['type'=>'Label','caption'=>'DPT 5.001 und bestätigte Byte-Instanzen. Nur lesend. Bei aktiver Emulation kann der Wert lokal gesetzt worden sein.'],
                ['type'=>'List','caption'=>'Rückmeldungen','columns'=>$slatColumns,'values'=>$slats,'rowCount'=>12,'add'=>false,'delete'=>false]
            ]],
            ['type'=>'ExpansionPanel','caption'=>'Küche Fenster – Altaktion und zwei Anzeigeereignisse','items'=>[
                ['type'=>'Label','caption'=>'Küche Fenster Auto ausschalten. Erst nach geprüfter Einzelfreigabe und bei Stillstand übernehmen. Zustand: '.($this->kitchenBackup()['state']??'bisheriges Skript')],
                ['type'=>'Button','caption'=>'Übergabe prüfen','onClick'=>'echo IJS_KitchenTransfer($id, "check");'],
                ['type'=>'Button','caption'=>'Küche Fenster übernehmen','confirm'=>'Bei Stillstand Altaktion sichern und Anzeigeereignisse pausieren?','onClick'=>'echo IJS_KitchenTransfer($id, "apply"); IJS_RefreshConfigurationForm($id);'],
                ['type'=>'Button','caption'=>'Küche Fenster wiederherstellen','confirm'=>'Bei Stillstand ursprüngliche Aktion, Link und Ereigniszustände wiederherstellen?','onClick'=>'echo IJS_KitchenTransfer($id, "restore"); IJS_RefreshConfigurationForm($id);']
            ]],
            ['type'=>'ExpansionPanel','caption'=>'Einzelübernahme – Büro und Küche Fenster zuerst','items'=>[
                ['type'=>'Label','caption'=>'Gespeicherte Zuordnung prüfen. Für Büro den eigenen Übergabedialog verwenden. Alte Automatik je Kanal separat ablösen und Schutz prüfen.'],
                ['type'=>'Select','name'=>'SingleRef','caption'=>'Jalousie','options'=>array_merge([['caption'=>'Bitte auswählen','value'=>'']],$choices),'value'=>''],
                ['type'=>'Button','caption'=>'Kanal und Lamellenquellen prüfen','onClick'=>'echo IJS_SingleBlind($id, (string)$SingleRef, "check");'],
                ['type'=>'Button','caption'=>'Nur diese Jalousie freigeben','confirm'=>'Zuordnung, Schutz, Stillstand und Ablösung der alten Steuerung geprüft?','onClick'=>'echo IJS_SingleBlind($id, (string)$SingleRef, "approve"); IJS_RefreshConfigurationForm($id);'],
                ['type'=>'Button','caption'=>'Einzelfreigabe zurücknehmen und Link zurücksetzen','confirm'=>'Bei Stillstand das bisherige Linkziel wiederherstellen?','onClick'=>'echo IJS_SingleBlind($id, (string)$SingleRef, "revoke"); IJS_RefreshConfigurationForm($id);']
            ]],
            ['type'=>'ExpansionPanel','caption'=>'Hauskonfiguration automatisch vorbereiten','expanded'=>false,'items'=>[
                ['type'=>'Label','caption'=>$prep['error']??(count($prep['changes']).' Wetter-/Sonnenwerte und '.$prep['added'].' Raumzuordnungen ergänzbar. Nur gespeicherte Einstellungen. Vorher sichern wir den Stand.')],
                ['type'=>'Label','caption'=>'Einheiten am Sensor prüfen. Windgrenzen, Türschutz, Sperren, Kanaltausch und Freigaben bleiben unverändert.'],
                ['type'=>'List','caption'=>'Vorschau','rowCount'=>10,'add'=>false,'delete'=>false,
                    'columns'=>[array_replace($col('target','Ziel'),['width'=>'240px']),$col('source','Quelle / Fühler'),array_replace($col('note','Prüfung'),['width'=>'auto'])],
                    'values'=>$prep['view']??[]],
                ['type'=>'Button','caption'=>'Geprüfte Vorschläge übernehmen','enabled'=>!empty($prep['changes'])||!empty($prep['added']),
                    'confirm'=>'Gespeicherte Einstellungen ergänzen? Vorher offene Änderungen übernehmen.',
                    'onClick'=>'echo IJS_ApplyHousePreparation($id, '.var_export($prep['token']??'',true).'); IJS_RefreshConfigurationForm($id);']
            ]],
            ['type'=>'Button','caption'=>'Vorhandene Jalousien importieren (lesend)','onClick'=>'echo IJS_ImportLegacy($id); IJS_RefreshConfigurationForm($id);'],
            ['type'=>'Button','caption'=>'Gespeicherte geprüfte Zuordnungen bestätigen','onClick'=>'echo IJS_ReviewMappings($id); IJS_RefreshConfigurationForm($id);'],
            ['type'=>'Label','caption'=>'KNX-Kanalabgleich (EDIT): '.($migration['error']??(count($migration['changes']??[]).' eindeutige Tauschvorschläge; physische Zuordnung vorher bestätigen.'))],
            ['type'=>'List','caption'=>'Zuordnungsvorschläge – Position / Lamelle / Status','rowCount'=>8,'add'=>false,'delete'=>false,'columns'=>$mcols,'values'=>$migrationRows],
            ['type'=>'Button','caption'=>'Geprüfte Kanalzuordnungen gemeinsam nach EDIT übernehmen','enabled'=>!empty($migration['changes'])&&!$this->ReadPropertyBoolean('ControlEnabled'),'onClick'=>'echo IJS_ApplyCatalogMigration($id, '.var_export($migration['token']??'',true).'); IJS_RefreshConfigurationForm($id);'],
            ['type'=>'Button','caption'=>'Letzte Mappingsicherung wiederherstellen (Steuerung deaktivieren)','onClick'=>'echo IJS_RestoreLastMappingBackup($id); IJS_RefreshConfigurationForm($id);'],
            ['type'=>'Button','caption'=>'Analyse aktualisieren','onClick'=>'IJS_Tick($id); IJS_RefreshConfigurationResults($id);'],
            ['type'=>'ExpansionPanel','caption'=>'Büro – bisherige Steuerung ablösen','expanded'=>true,'items'=>[
                ['type'=>'Label','caption'=>'Manuelle Bedienung und bestehende Gruppen. Büro Auto muss aus bleiben. Die optionalen Sperren gelten nach Übernahme für neue Fahrbefehle.'],
                ['type'=>'Label','caption'=>'Büro-Test: '.($report['officeKey']??'Analyse aktualisieren').($this->ReadPropertyBoolean('ControlEnabled')?' · Für den Büro-Widget-Test „Manuelle Steuerung freigeben“ ausschalten.':'')],
                ['type'=>'Label','caption'=>'Übernahme: '.($this->officeBackup()['state']??'bisheriges Skript')],
                ['type'=>'Button','caption'=>'Übernahme prüfen','onClick'=>'echo IJS_OfficeTransfer($id, "check");'],
                ['type'=>'Button','caption'=>'Büro übernehmen','enabled'=>!$this->officeBackup(),'confirm'=>'Büro-Aktion umstellen und die beiden alten Anzeigeereignisse pausieren? Nur bei Stillstand und freiem Fahrweg. Keine Fahrt.','onClick'=>'echo IJS_OfficeTransfer($id, "apply"); IJS_RefreshConfigurationForm($id);'],
                ['type'=>'Button','caption'=>'Alte Steuerung wiederherstellen','enabled'=>(bool)$this->officeBackup(),'confirm'=>'Büro auf die gesicherte Aktion und die vorherigen Ereigniszustände zurückstellen?','onClick'=>'echo IJS_OfficeTransfer($id, "restore"); IJS_RefreshConfigurationForm($id);']
            ]],
            ['type'=>'Label','caption'=>'Büro-Widget: '.($report['officeKey']??'aus')],
            ['type'=>'Button','caption'=>'Büro – neue Modulsteuerung prüfen (ohne Fahrt)','onClick'=>'echo IJS_OfficeWidgetTest($id, false);'],
            ['type'=>'Button','caption'=>'Nur Büro – manuelle Steuerung freigeben','enabled'=>$this->ReadPropertyBoolean('OfficeOnly')&&!$this->ReadPropertyBoolean('ControlEnabled'),
                'confirm'=>'Nur Büro für manuelle Befehle einschließlich Widget freigeben? Andere technische Freigaben werden zurückgesetzt. Keine Testfahrt.',
                'onClick'=>'echo IJS_OfficeWidgetTest($id, true); IJS_RefreshConfigurationForm($id);'],
            ['type'=>'Button','caption'=>'Vorschau Ganzes Haus – Beschatten','onClick'=>'echo IJS_PlanScene($id, "ALL", "shade");'],
            ['type'=>'Label','caption'=>'Fahrtests aus dem Verlauf · Zielwert beobachtet '.($report['testOverview']['observed']??0).' · Offen '.($report['testOverview']['pending']??0).' · Prüfen '.($report['testOverview']['failed']??0).' · Keine Bestätigung der physischen Fahrt oder des Stopps.'],
            ['type'=>'List','caption'=>'Letzte Szenenfahrten · Zielwerte und Rückmeldungen','rowCount'=>6,'add'=>false,'delete'=>false,'columns'=>$sceneCols,'values'=>$sceneRows],
            ['type'=>'List','caption'=>'Aktuelle Diagnose','rowCount'=>12,'add'=>false,'delete'=>false,'columns'=>$pcols,'values'=>$preview],
            ['type'=>'Label','caption'=>(string)$this->GetValue('Summary')]];
        if($this->cleanupStarted()){
            $actions=array_values(array_filter($actions,static fn($a)=>!preg_match('/^(Hausübernahme|Küche Fenster – Altaktion|Einzelübernahme|Büro –|Büro-Widget|Nur Büro|Vorhandene Jalousien|Gespeicherte geprüfte|Letzte Mappingsicherung|Geprüfte Kanalzuordnungen|KNX-Kanalabgleich|Zuordnungsvorschläge)/u',$a['caption']??'')));
        }
        if($this->houseModeState()==='manual')array_unshift($actions,$this->cleanupForm());
        if($this->cleanupDone())array_unshift($actions,$this->finalCatalogForm());
        return IAHLightingCatalog::json($this->withFormRefresh(['elements'=>$elements,'actions'=>$actions],'IJS',true));
    }
}
