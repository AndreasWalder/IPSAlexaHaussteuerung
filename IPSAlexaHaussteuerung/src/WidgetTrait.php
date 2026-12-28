<?php
declare(strict_types=1);

require_once __DIR__.'/WidgetManager.php';
require_once __DIR__.'/WidgetDataStore.php';
require_once __DIR__.'/../../libs/HouseMode.php';

trait IAHWidgetTrait
{
    private function registerWidgets(): void
    {
        foreach(['WidgetEnabled','WidgetAllowActions','WidgetBlinds','WidgetLights','WidgetMusic'] as $name)
            $this->RegisterPropertyBoolean($name,in_array($name,['WidgetBlinds','WidgetLights','WidgetMusic'],true));
        foreach(['WidgetSkillId','WidgetClientId','WidgetClientSecret'] as $name)$this->RegisterPropertyString($name,'');
        foreach(IAHWidgetManager::slots() as $name=>$slot)$this->RegisterPropertyString($name,'');
        $this->RegisterPropertyInteger('WidgetModeStatusId',0);
        $this->RegisterPropertyInteger('WidgetBlindControllerID',0);
        $this->RegisterPropertyString('WidgetModeDayValue','true');
        $this->RegisterPropertyString('WidgetModeNightValue','false');
        foreach(['WidgetDevices'=>'{}','WidgetDelivery'=>'{}','WidgetRequests'=>'{}','WidgetSubscriptions'=>'[]'] as $name=>$value)
            $this->RegisterAttributeString($name,$value);
        $this->RegisterTimer('WidgetRefresh',0,self::timerScript('IAH_RefreshWidgets($_IPS["TARGET"]);'));
    }

    private function widgetRead(string $name): array
    {
        return (array)json_decode($this->ReadAttributeString($name),true);
    }
    private function widgetWrite(string $name,array $value): void
    {
        $this->WriteAttributeString($name,json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
    }
    private function widgetEnabled(string $kind): bool
    {
        return $this->ReadPropertyBoolean('WidgetEnabled')&&match($kind){
            'blinds'=>$this->ReadPropertyBoolean('WidgetBlinds'),'lights'=>$this->ReadPropertyBoolean('WidgetLights'),
            'music'=>$this->ReadPropertyBoolean('WidgetMusic'),default=>false};
    }
    private function widgetConfig(): array
    {
        $out=[];
        foreach(IAHWidgetManager::slots() as $name=>$slot)$out[$name]=$this->ReadPropertyString($name);
        return $out;
    }

    /** Read literal PROD arrays afresh, never the editable draft. */
    private function widgetContext(): array
    {
        $settings=$this->getObjectIDByIdentOrName($this->InstanceID,'iahSettings','Einstellungen');
        $ids=$this->systemConfigurationScriptIds($settings);
        $catalogId=$settings>0?$this->getObjectIDByIdentOrName($settings,'roomsCatalog','RoomsCatalog'):0;
        $catalogSource=$this->getScriptContent($catalogId);
        $catalog=IAHVoiceRuleLiteralReader::read($catalogSource);
        $rules=IAHVoiceRuleLiteralReader::read($this->getScriptContent((int)$ids['prod']));
        return ['catalog'=>$catalog,'rules'=>$rules,'ids'=>$ids,'catalogId'=>$catalogId,'catalogHash'=>is_string($catalogSource)?hash('sha256',$catalogSource):''];
    }

    private function widgetForm(): array
    {
        $items=[
            ['type'=>'Label','caption'=>'APL-Widgets für Echo Show 15 (Widget-Panel) und Show 8/10 (geräteseitige Widget-Ansicht). Erst Amazon-Pakete installieren, dann Echos einzeln freigeben. Kein zusätzlicher RoomsCatalog.'],
            ['type'=>'CheckBox','name'=>'WidgetEnabled','caption'=>'Widget-System aktivieren'],
            ['type'=>'CheckBox','name'=>'WidgetAllowActions','caption'=>'Schaltbefehle auf freigegebenen Echos erlauben (standardmäßig aus)'],
            ['type'=>'ValidationTextBox','name'=>'WidgetSkillId','caption'=>'Alexa Skill ID (amzn1.ask.skill.… )'],
            ['type'=>'ValidationTextBox','name'=>'WidgetClientId','caption'=>'Alexa Client ID (Tools → Permissions)'],
            ['type'=>'PasswordTextBox','name'=>'WidgetClientSecret','caption'=>'Alexa Client Secret (nur lokal speichern)'],
        ];
        try {$ctx=$this->widgetContext();}catch(Throwable $e){$ctx=[];}
        $options=[['caption'=>'Keine Aktion','value'=>'']];
        foreach(IAHVoiceRuleEngine::rules((array)($ctx['rules']??[])) as $key=>$unused) {
            $r=IAHWidgetManager::rule((array)$ctx['rules'],(string)$key);
            if($r!==null)$options[]=['caption'=>$r['title'],'value'=>(string)$key];
        }
        foreach(['blinds'=>'Jalousien','lights'=>'Licht'] as $kind=>$label) {
            $panel=[['type'=>'CheckBox','name'=>$kind==='blinds'?'WidgetBlinds':'WidgetLights','caption'=>$label.' aktivieren'],
                ['type'=>'Label','caption'=>'Status aus expliziten Rückmeldungen im PROD-RoomsCatalog. Aktionen werden aus bestätigten PROD-Sprachregeln gewählt. Ohne Zuordnung bleibt die Taste gesperrt.']];
            $modeItems=[];
            foreach(IAHWidgetManager::slots() as $name=>$slot) {
                if($slot[0]!==$kind)continue;
                $opts=$options;$saved=$this->ReadPropertyString($name);
                if($saved!==''&&!in_array($saved,array_column($opts,'value'),true))
                    $opts[]=['caption'=>'Nicht mehr freigegeben: '.$saved,'value'=>$saved];
                $selector=['type'=>'Select','name'=>$name,'caption'=>$slot[2].' · '.$slot[3],'options'=>$opts];
                if($slot[1]==='MODE')$modeItems[]=$selector;else $panel[]=$selector;
            }
            if($kind==='blinds') {
                $panel[]=['type'=>'SelectInstance','name'=>'WidgetBlindControllerID','caption'=>'IPSJalousieSteuerung (0 = bisherige Katalog-Rückmeldung)'];
                $panel[]=['type'=>'Label','caption'=>'Bei ausgewählter Jalousiesteuerung werden deren separate KNX-Positionsrückmeldungen gelesen. Ist der Bericht nicht aktuell, wird keine alte Ersatzposition angezeigt. Hausmodus kommt direkt von IPSHouseMode. Aktionen bleiben bestätigte PROD-Regeln.'];
                $modeItems[]=['type'=>'Label','caption'=>'Die zentrale IPSHouseMode-Instanz liefert den Status automatisch, auch wenn sie unbekannt meldet. Für die Tag-/Nacht-Tasten bestätigte PROD-Regeln wählen, die die zentrale Instanz anfordern. Die folgenden Alt-Werte gelten nur ohne IPSHouseMode.'];
                $modeItems[]=['type'=>'SelectVariable','name'=>'WidgetModeStatusId','caption'=>'Nur ohne IPSHouseMode: tatsächlicher Tag-/Nacht-Status'];
                $modeItems[]=['type'=>'Label','caption'=>'Werte passend zur Variable angeben: true/false (Boolean), 1/0 (Integer) oder „Tag“/„Nacht“ als JSON-Strings mit Anführungszeichen. Nicht aus der Uhrzeit oder dem letzten Befehl ableiten.'];
                $modeItems[]=['type'=>'ValidationTextBox','name'=>'WidgetModeDayValue','caption'=>'Alt-Zuordnung: Statuswert Tag (JSON)'];
                $modeItems[]=['type'=>'ValidationTextBox','name'=>'WidgetModeNightValue','caption'=>'Alt-Zuordnung: Statuswert Nacht (JSON)'];
                $panel[]=['type'=>'ExpansionPanel','caption'=>'Hausmodus – bestehende Sprachbefehle Tag / Nacht','expanded'=>false,'items'=>$modeItems];
            }
            $items[]=['type'=>'ExpansionPanel','caption'=>$label,'items'=>$panel,'expanded'=>false];
        }
        $items[]=['type'=>'CheckBox','name'=>'WidgetMusic','caption'=>'Hausmusik (Titel, Interpret, Steuerung des jeweiligen Echos)'];
        $devices=$this->widgetRead('WidgetDevices');
        $delivery=$this->widgetRead('WidgetDelivery');
        $opts=[['caption'=>'Echo auswählen','value'=>'']];
        $rows=[];
        foreach($devices as $key=>$d) {
            $label=($d['label']??'')?:'Echo '.substr((string)$key,0,8);
            $opts[]=['caption'=>$label.' · '.(!empty($d['approved'])?'freigegeben':'wartet auf Freigabe'),'value'=>(string)$key];
            $rows[]=['label'=>$label,'state'=>!empty($d['approved'])?'freigegeben':'gesperrt',
                'seen'=>date('d.m. H:i:s',(int)($d['seen']??0)),
                'delivery'=>(string)($delivery[$key]['code']??'noch nicht gesendet')];
        }
        $items[]=['type'=>'Label','caption'=>'Geräte: Widget auf einem Echo installieren bzw. Aktualisieren antippen. Liste neu öffnen, Gerät anhand der letzten Anmeldung auswählen und eindeutig benennen. Erst danach erhält es Daten.'];
        $items[]=['type'=>'List','name'=>'WidgetDevicesView','caption'=>'Bekannte Echos','rowCount'=>5,'add'=>false,'delete'=>false,
            'columns'=>[['name'=>'label','caption'=>'Echo','width'=>'auto'],['name'=>'state','caption'=>'Freigabe','width'=>'120px'],
                ['name'=>'seen','caption'=>'Letzter Kontakt','width'=>'140px'],['name'=>'delivery','caption'=>'Data Store','width'=>'180px']],'values'=>$rows];
        $items[]=['type'=>'Select','name'=>'WidgetSelectedDevice','caption'=>'Echo','options'=>$opts,'value'=>''];
        $items[]=['type'=>'ValidationTextBox','name'=>'WidgetDeviceLabel','caption'=>'Gerätename (z. B. Show 15 Wand)','value'=>''];
        $items[]=['type'=>'RowLayout','items'=>[
            ['type'=>'Button','caption'=>'Echo freigeben','onClick'=>'IAH_SetWidgetDevice($id, $WidgetSelectedDevice, $WidgetDeviceLabel, true);'],
            ['type'=>'Button','caption'=>'Freigabe entziehen','onClick'=>'IAH_SetWidgetDevice($id, $WidgetSelectedDevice, "", false);'],
            ['type'=>'Button','caption'=>'Status jetzt aktualisieren','onClick'=>'IAH_ForceWidgetRefresh($id);']
        ]];
        $items[]=['type'=>'Label','name'=>'WidgetNotice','caption'=>'Pakete und Schritt-für-Schritt-Anleitung: docs/AlexaWidgets.md im Repository.'];
        return ['type'=>'ExpansionPanel','caption'=>'Alexa Widgets – Konfigurator','expanded'=>false,'items'=>$items];
    }

    private function configureWidgetTimer(bool $running): void
    {
        $on=$running&&$this->ReadPropertyBoolean('WidgetEnabled');
        $this->SetTimerInterval('WidgetRefresh',$on?15*1000:0);
        if($running) {
            try {$ctx=$on?$this->widgetContext():[];$this->widgetSubscribe(IAHWidgetManager::statusIds((array)($ctx['catalog']??[])));}
            catch(Throwable $e){}
        }
    }

    /** An explicitly selected, exact controller instance; no other script or arbitrary variable invoked. */
    private function widgetBlindReportId(): int
    {
        $instance=$this->ReadPropertyInteger('WidgetBlindControllerID');
        if($instance<=0||!IPS_InstanceExists($instance))return 0;
        try{
            $info=IPS_GetInstance($instance);
            if(strcasecmp((string)($info['ModuleInfo']['ModuleID']??''),'{441A16EE-8215-43C5-B11A-6BAE0FCB1635}')!==0)return 0;
            foreach(IPS_GetChildrenIDs($instance) as $child){
                if(IPS_VariableExists($child)&&(IPS_GetObject($child)['ObjectIdent']??'')==='Report')return $child;
            }
        }catch(Throwable $e){}
        return 0;
    }

    private function widgetSubscribe(array $statusIds): void
    {
        if(!defined('VM_UPDATE'))return;
        $controller=$this->ReadPropertyInteger('WidgetBlindControllerID')>0;
        $ids=array_merge(array_keys($statusIds['lights']??[]),$controller?[]:array_keys($statusIds['blinds']??[]));
        if($this->widgetEnabled('blinds')) {
            if($controller&&($reportId=$this->widgetBlindReportId())>0)$ids[]=$reportId;
            $central=IAHHouseMode::current();
            if($central!==null){
                foreach(['dayId','nightId'] as $role)if((int)($central[$role]??0)>0)$ids[]=(int)$central[$role];
                // The raw pair can change before the central stability check has completed.
                // Observe the two central output variables in addition to the pair.
                if((int)($central['instance']??0)>0){
                    foreach(['Mode','Known'] as $ident){
                        $id=@IPS_GetObjectIDByIdent($ident,(int)$central['instance']);
                        if($id)$ids[]=(int)$id;
                    }
                }
            }elseif(!$controller&&($modeId=$this->ReadPropertyInteger('WidgetModeStatusId'))>0)$ids[]=$modeId;
        }
        $ids=array_values(array_unique($ids));
        $ids=array_values(array_filter($ids,static fn($id)=>IPS_VariableExists((int)$id)));
        $announcements=$this->widgetRead('AnnouncementSubscriptions');
        foreach($this->widgetRead('WidgetSubscriptions') as $id)
            if(!in_array($id,$ids,true)&&!in_array($id,$announcements,true))$this->UnregisterMessage((int)$id,VM_UPDATE);
        foreach($ids as $id)$this->RegisterMessage((int)$id,VM_UPDATE);
        $this->widgetWrite('WidgetSubscriptions',$ids);
    }

    private function widgetVariableChanged(int $id,int $message,array $data): void
    {
        if(!defined('VM_UPDATE')||$message!==VM_UPDATE||!$this->ReadPropertyBoolean('WidgetEnabled')||empty($data[1])
            ||!in_array($id,$this->widgetRead('WidgetSubscriptions'),true))return;
        if($this->GetBuffer('WidgetDirty')==='1')return;
        $this->SetBuffer('WidgetDirty','1');
        $this->SetTimerInterval('WidgetRefresh',3*1000);
    }

    public function SetWidgetDevice(string $key,string $label,bool $approved): void
    {
        $lock='IAH.Widget.Registry.'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,1000))return;
        try {
            $devices=$this->widgetRead('WidgetDevices');
            if(!isset($devices[$key])||($devices[$key]['skill']??'')!==$this->ReadPropertyString('WidgetSkillId'))
                throw new RuntimeException('Bitte ein bekanntes Echo wählen.');
            $label=trim($label);
            if($approved&&($label===''||strlen($label)>80))throw new RuntimeException('Bitte einen eindeutigen Gerätenamen eingeben.');
            $devices[$key]['approved']=$approved;
            if($approved)$devices[$key]['label']=$label;
            $this->widgetWrite('WidgetDevices',$devices);
            $this->SetBuffer('WidgetForce','1');
            $this->UpdateFormField('WidgetNotice','caption',$approved?'Echo freigegeben. Status wird beim nächsten Timer gesendet.':'Freigabe entzogen. Weitere Aktionen und Statusübertragung sind gesperrt.');
            $this->SetTimerInterval('WidgetRefresh',$this->ReadPropertyBoolean('WidgetEnabled')?1000:0);
        } catch(Throwable $e){$this->UpdateFormField('WidgetNotice','caption','Gerät nicht geändert. Auswahl und Name prüfen.');}
        finally{IPS_SemaphoreLeave($lock);}
    }

    public function ForceWidgetRefresh(): void
    {
        $this->SetBuffer('WidgetForce','1');
        $this->RefreshWidgets();
        $this->UpdateFormField('WidgetNotice','caption','Synchronisierung angestoßen. Liste nach Abschluss neu öffnen.');
    }

    private function widgetSnapshot(string $kind,array $ctx,array $device): array
    {
        $allow=$this->ReadPropertyBoolean('WidgetAllowActions');
        $base=['enabled'=>$this->widgetEnabled($kind),'actions'=>$allow];
        if(!$base['enabled'])return ['enabled'=>false,'actions'=>false,'rows'=>[],'status'=>'Widget deaktiviert'];
        if($kind==='music') {
            $s=$this->musicState()['sessions'][$device['musicKey']]??[];
            $track=IAHMusicQueue::track($s)??[];
            $active=!empty($this->musicProps()['OwnAudioEnabled']);
            return $base+['title'=>IAHMusicCatalogue::clean($track['title']??'Hausmusik'),
                'artist'=>IAHMusicCatalogue::clean($track['artist']??''),'status'=>match($s['status']??'idle'){
                    'playing'=>'Wiedergabe','paused','pausing'=>'Pause','stopped'=>'Gestoppt','transition'=>'Lädt','failed'=>'Wiedergabefehler',default=>'Keine Wiedergabe'},
                'playing'=>($s['status']??'')==='playing','hasTrack'=>$track!==[],'musicEnabled'=>$active];
        }
        $ids=IAHWidgetManager::statusIds((array)($ctx['catalog']??[]));
        $read=static function(int $id) {
            try{return IPS_VariableExists($id)?GetValue($id):null;}catch(Throwable $e){return null;}
        };
        $config=$this->widgetConfig();
        $rules=(array)($ctx['rules']??[]);
        $commandsAllowed=$allow&&is_array($ctx['catalog']??null);
        $data=$base+['rows'=>IAHWidgetManager::rows($kind,$ids,$config,$rules,$commandsAllowed,$read),
            'status'=>is_array($ctx['catalog']??null)?'':'RoomsCatalog PROD nicht lesbar'];
        if($kind==='blinds') {
            $central=IAHHouseMode::current();
            if($this->ReadPropertyInteger('WidgetBlindControllerID')>0){
                $report=IAHWidgetManager::controllerReport($read($this->widgetBlindReportId()),(int)($ctx['catalogId']??0),(string)($ctx['catalogHash']??''),time());
                foreach($data['rows'] as &$row)$row['status']=IAHWidgetManager::controllerSummary($report,$row['id']);
                unset($row);
                $data['mode']=IAHWidgetManager::effectiveMode($config,$rules,$commandsAllowed,$central,$report['houseMode']??null,'"day"','"night"');
            }else{
                $data['mode']=IAHWidgetManager::effectiveMode($config,$rules,$commandsAllowed,$central,$central===null?$read($this->ReadPropertyInteger('WidgetModeStatusId')):null,
                    $this->ReadPropertyString('WidgetModeDayValue'),$this->ReadPropertyString('WidgetModeNightValue'));
            }
        }
        return $data;
    }

    /** Push only changed snapshots (heartbeat every 5 min); retry with bounded backoff. */
    public function RefreshWidgets(): void
    {
        $this->SetBuffer('WidgetDirty','0');
        $this->SetTimerInterval('WidgetRefresh',$this->ReadPropertyBoolean('WidgetEnabled')?15*1000:0);
        if(!$this->ReadPropertyBoolean('WidgetEnabled'))return;
        $lock='IAH.Widget.Sync.'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,100))return;
        try {
            $skill=$this->ReadPropertyString('WidgetSkillId');
            $devices=$this->widgetRead('WidgetDevices');
            $delivery=$this->widgetRead('WidgetDelivery');
            $force=$this->GetBuffer('WidgetForce')==='1';
            $this->SetBuffer('WidgetForce','0');
            if(!$devices)return;
            $ctx=$this->widgetContext();
            $this->widgetSubscribe(IAHWidgetManager::statusIds((array)($ctx['catalog']??[])));
            $client=trim($this->ReadPropertyString('WidgetClientId'));
            $secret=$this->ReadPropertyString('WidgetClientSecret');
            $auth=(array)json_decode($this->GetBuffer('WidgetLwa'),true);
            $authKey=hash('sha256',$skill.'|'.$client.'|'.$secret);
            $http=[IAHWidgetDataStore::class,'http'];
            foreach($devices as $key=>$device) {
                if(empty($device['approved'])||($device['skill']??'')!==$skill||empty($device['packages']))continue;
                $old=$delivery[$key]??[];
                if(!$force&&(int)($old['retryAt']??0)>time())continue;
                $snapshots=[];
                foreach(array_unique((array)$device['packages']) as $kind) {
                    if(!in_array($kind,IAHWidgetManager::PACKAGES,true))continue;
                    $snapshots[$kind]=$this->widgetSnapshot($kind,$ctx,$device);
                }
                if(!$snapshots)continue;
                $digest=hash('sha256',serialize($snapshots));
                if(!$force&&($old['hash']??'')===$digest&&time()-(int)($old['sent']??0)<5*60)continue;
                $code='credentials_missing';$success=false;
                if($client!==''&&$secret!=='') {
                    if(($auth['key']??'')!==$authKey||(int)($auth['expires']??0)<=time()) {
                        $auth=IAHWidgetDataStore::token($client,$secret,$http)+['key'=>$authKey];
                        $this->SetBuffer('WidgetLwa',json_encode($auth,JSON_THROW_ON_ERROR));
                    }
                    $code='lwa_failed';
                    if(!empty($auth['token'])) {
                        $commands=[];
                        foreach($snapshots as $kind=>$data) {
                            $data['updated']=date('H:i:s');
                            $commands[]=IAHWidgetManager::command($kind,$data);
                        }
                        // Re-read approval before network delivery, not a stale local registry.
                        $current=$this->widgetRead('WidgetDevices')[$key]??[];
                        if(empty($current['approved'])||($current['skill']??'')!==$skill)continue;
                        $res=IAHWidgetDataStore::push($auth['token'],$device['device'],$commands,$http);
                        $status=(int)($res['status']??0);
                        $success=$status===200&&IAHWidgetManager::delivered($res['body'],$device['device']);
                        $code=$success?'zugestellt':($status===200?'Echo nicht erreicht':'HTTP '.$status);
                        if($status===401||$status===403){$auth=[];$this->SetBuffer('WidgetLwa','');}
                    }
                }
                $fail=$success?0:min(6,(int)($old['fail']??0)+1);
                $delivery[$key]=['code'=>$code,'hash'=>$success?$digest:'','sent'=>$success?time():($old['sent']??0),
                    'fail'=>$fail,'retryAt'=>$success?0:time()+min(5*60,15*(2**$fail))];
            }
            $this->widgetWrite('WidgetDelivery',array_intersect_key($delivery,$devices));
        } catch(Throwable $e){IPS_LogMessage('AlexaWidgets','Synchronisierung fehlgeschlagen: '.get_class($e));}
        finally{IPS_SemaphoreLeave($lock);}
    }

    /** Only the existing verified Alexa endpoint may call this entry point.
     * Raw request identity never reaches a device action; the configured skill and approved Echo are checked again.
     */
    public function HandleWidgetEvent(string $json): string
    {
        $reply=static fn(array $r):string=>json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        if(strlen($json)>128*1024)return '{}';
        $lock='IAH.Widget.Registry.'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,1000))return '{}';
        try {
            $env=json_decode($json,true,32,JSON_THROW_ON_ERROR);
            $e=(array)($env['request']??[]);
            if(!$this->ReadPropertyBoolean('WidgetEnabled')||!IAHWidgetManager::isEvent($e))return '{}';
            $identity=IAHWidgetManager::identity($env,$this->ReadPropertyString('WidgetSkillId'));
            if($identity===null||!IAHWidgetManager::requestFresh($e,time()))return '{}';
            $key=$identity['key'];$type=$e['type'];
            $args=$e['arguments']??[];
            $kind=$type==='Alexa.Presentation.APL.UserEvent'&&is_array($args)?($args[1]??''):
                (IAHWidgetManager::PACKAGES[$e['payload']['packageId']??$e['packageId']??'']??'');
            if(!is_string($kind)||!in_array($kind,IAHWidgetManager::PACKAGES,true))return '{}';
            $devices=$this->widgetRead('WidgetDevices');
            $d=$devices[$key]??null;
            $register=$type==='Alexa.DataStore.PackageManager.UsagesInstalled'||$type==='Alexa.DataStore.PackageManager.UpdateRequest'
                ||($type==='Alexa.Presentation.APL.UserEvent'&&$args===['iahWidgetV1',$kind,'refresh']);
            if($register) {
                if($d===null) {
                    if(count($devices)>=12)return '{}';
                    $d=$identity+['label'=>'','approved'=>false,'packages'=>[]];
                }
                $d['packages']=array_values(array_unique(array_merge((array)$d['packages'],[$kind])));
                $d['seen']=time();$devices[$key]=$d;
                $this->widgetWrite('WidgetDevices',$devices);
                $this->SetBuffer('WidgetForce','1');
                $this->SetTimerInterval('WidgetRefresh',1000);
                return '{}';
            }
            if($type==='Alexa.DataStore.PackageManager.UsagesRemoved'&&$d!==null) {
                $d['packages']=array_values(array_diff((array)$d['packages'],[$kind]));
                if(!$d['packages'])unset($devices[$key]);else $devices[$key]=$d;
                $this->widgetWrite('WidgetDevices',$devices);
                return '{}';
            }
            if($type!=='Alexa.Presentation.APL.UserEvent'||!is_array($args)||!array_is_list($args)||$d===null||empty($d['approved'])
                ||!in_array($kind,$d['packages'],true)||!$this->widgetEnabled($kind)||!$this->ReadPropertyBoolean('WidgetAllowActions'))return '{}';
            // Replay suppression across all widget commands. Requests outside the Alexa freshness window are rejected above.
            $recent=$this->widgetRead('WidgetRequests');
            $recent=array_filter($recent,static fn($t)=>is_int($t)&&time()-$t<=150);
            $rid=hash('sha256',$e['requestId']);
            if(isset($recent[$rid]))return '{}';
            // Cap per device command frequency; a deliberate fresh press can follow after 2 seconds.
            if(time()-(int)($d['lastAction']??0)<2)return '{}';
            $recent[$rid]=time();$this->widgetWrite('WidgetRequests',array_slice($recent,-200,null,true));
            $d['lastAction']=time();$d['seen']=time();$devices[$key]=$d;$this->widgetWrite('WidgetDevices',$devices);
            $this->SetBuffer('WidgetForce','1');$this->SetTimerInterval('WidgetRefresh',3*1000);
            if($kind==='music') {
                if(count($args)!==3||!in_array($args[2],['open','pause','resume','previous','next','stop'],true))return '{}';
                $musicArgs=$args[2]==='open'?['GetHaus','hausmusik']:['iahHausmusik','control',$args[2]];
                $result=json_decode($this->HausmusikAplEvent($identity['musicKey'],$reply($musicArgs),'iah-hausmusik'),true);
                return $reply(['music'=>is_array($result)?$result:[]]);
            }
            if(count($args)!==6||$args[2]!=='rule'||!is_string($args[3])
                ||!in_array($args[4],[0,1,2],true)||!is_string($args[5]))return '{}';
            $property='WidgetRule_'.$kind.'_'.$args[3].'_'.$args[4];
            if(!isset(IAHWidgetManager::slots()[$property]))return '{}';
            $ctx=$this->widgetContext();
            if(!is_array($ctx['rules'])||!is_array($ctx['catalog']))return '{}';
            $r=IAHWidgetManager::rule($ctx['rules'],$this->ReadPropertyString($property));
            if($r===null||!hash_equals($r['hash'],$args[5]))return '{}';
            $result=IAHVoiceRuleEngine::run($ctx['rules'],$ctx['catalog'],$r['alias'],[
                'forbiddenScriptIds'=>$this->voiceRuleForbiddenScripts($ctx['ids'],$ctx['catalogId']),
                'recordAction'=>function(int $id,mixed $value):void{
                    $this->RecordAlexaVariableAction($id,'Widget','RequestAction',json_encode($value,JSON_THROW_ON_ERROR));
                }]);
            IPS_LogMessage('AlexaWidgets',!empty($result['ok'])?'Freigegebene Aktion angenommen':'Aktion abgelehnt oder teilweise ausgeführt');
            return '{}';
        } catch(Throwable $error) {IPS_LogMessage('AlexaWidgets','Ereignis verworfen: '.get_class($error));return '{}';}
        finally{IPS_SemaphoreLeave($lock);}
    }
}
