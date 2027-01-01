<?php
declare(strict_types=1);

require_once __DIR__.'/WidgetManager.php';
require_once __DIR__.'/WidgetBrowser.php';
require_once __DIR__.'/WidgetDataStore.php';
require_once __DIR__.'/../../libs/HouseMode.php';

trait IAHWidgetTrait
{
    private function registerWidgets(): void
    {
        foreach(['WidgetEnabled','WidgetAllowActions','WidgetBlinds','WidgetLights','WidgetMusic','WidgetGeneral','WidgetBlindDetailActions'] as $name)
            $this->RegisterPropertyBoolean($name,in_array($name,['WidgetBlinds','WidgetLights','WidgetMusic'],true));
        foreach(['WidgetSkillId','WidgetClientId','WidgetClientSecret'] as $name)$this->RegisterPropertyString($name,'');
        foreach(IAHWidgetManager::slots() as $name=>$slot)$this->RegisterPropertyString($name,'');
        $this->RegisterPropertyString('GeneralBrowserMode','auto');
        $this->RegisterPropertyString('GeneralBrowserBase','');
        $this->RegisterPropertyInteger('GeneralBrowserWebId',0);
        $this->RegisterPropertyInteger('GeneralBrowserTileId',0);
        $this->RegisterPropertyBoolean('GeneralBrowserFullscreen',false);
        $this->RegisterPropertyBoolean('GeneralHideAlexa',true);
        $this->RegisterPropertyBoolean('GeneralFastStart',true);
        $this->RegisterPropertyInteger('WidgetModeStatusId',0);
        $this->RegisterPropertyInteger('WidgetBlindControllerID',0);
        $this->RegisterPropertyBoolean('WidgetCentralBlinds',true);
        $this->RegisterPropertyInteger('WidgetBlindHomeSeconds',60);
        $this->RegisterPropertyString('WidgetBlindLayout','auto');
        $this->RegisterPropertyString('WidgetModeDayValue','true');
        $this->RegisterPropertyString('WidgetModeNightValue','false');
        foreach(['WidgetDevices'=>'{}','WidgetDelivery'=>'{}','WidgetRequests'=>'{}','WidgetSubscriptions'=>'[]','WidgetDiagnostics'=>'[]'] as $name=>$value)
            $this->RegisterAttributeString($name,$value);
        $this->RegisterVariableString('WidgetDiagnosticReport','Alexa Widgets – Diagnose JSON','',900);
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
    /** Bounded, credential-free history. Only internal codes, known event types and short fingerprints. */
    private function widgetDiagnostic(string $code,string $event='',string $kind='',string $key='',int $http=0,int $curl=0,?bool $session=null,array $trace=[]): void
    {
        $lock='IAH.Widget.Diagnostics.'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,100)){IPS_LogMessage('AlexaWidgets','diagnostic_busy');return;}
        try{
            $code=preg_replace('/[^a-z0-9_]/i','',substr($code,0,80))?:'unknown';
            $event=in_array($event,['Alexa.DataStore.PackageManager.UsagesInstalled','Alexa.DataStore.PackageManager.UpdateRequest','Alexa.DataStore.PackageManager.UsagesRemoved','Alexa.DataStore.PackageManager.InstallationError','Alexa.DataStore.DataStoreError','Alexa.Presentation.APL.UserEvent','Alexa.Presentation.APL.RuntimeError'],true)?$event:($event===''?'':'other');
            $row=['at'=>time(),'code'=>$code,'event'=>$event,'kind'=>in_array($kind,IAHWidgetManager::PACKAGES,true)?$kind:'','echo'=>preg_match('/^[a-f0-9]{64}$/D',$key)?substr($key,0,8):'',
                'http'=>max(0,min(599,$http)),'curl'=>max(0,min(999,$curl)),'session'=>$session,'count'=>1];
            $row+=array_intersect_key($trace,array_flip(['button','route','target','command','controller']));
            $history=$this->widgetRead('WidgetDiagnostics');$last=end($history);$repeated=false;
            if(is_array($last)&&time()-($last['at']??0)<30&&!$trace&&!isset($last['button'])&&array_diff_assoc(array_diff_key($row,['at'=>0,'count'=>0]),array_diff_key($last,['at'=>0,'count'=>0]))===[]){
                $row['count']=(int)($last['count']??1)+1;array_pop($history);$repeated=true;
            }
            $history[]=$row;$this->widgetWrite('WidgetDiagnostics',array_slice($history,-200));
            // No raw Alexa request, URL, token, user ID, session ID or exception message in logs.
            if(!$repeated)IPS_LogMessage('AlexaWidgets',json_encode($row,JSON_THROW_ON_ERROR));
            if(method_exists($this,'SetValue'))$this->SetValue('WidgetDiagnosticReport',$this->GetWidgetDiagnostics());
        }catch(Throwable $e){if(self::widgetDetached($e)&&$e instanceof ErrorException)throw $e;IPS_LogMessage('AlexaWidgets','diagnostic_storage_error');}
        finally{IPS_SemaphoreLeave($lock);}
    }

    public function GetWidgetDiagnostics(): string
    {
        $devices=$this->widgetRead('WidgetDevices');$delivery=$this->widgetRead('WidgetDelivery');$recent=$this->widgetRead('WidgetDiagnostics');
        $echoes=[];foreach($devices as $key=>$d)$echoes[]=['echo'=>substr((string)$key,0,8),'approved'=>!empty($d['approved']),'seen'=>(int)($d['seen']??0),'browser'=>$d['browserStatus']??'ungeprüft','blindLayout'=>$d['blindLayout']??'inherit','packages'=>array_values(array_intersect((array)($d['packages']??[]),IAHWidgetManager::PACKAGES)),'delivery'=>$delivery[$key]['code']??'not_sent'];
        return json_encode(['generatedAt'=>date(DATE_ATOM),'widgetEnabled'=>$this->ReadPropertyBoolean('WidgetEnabled'),'actionsEnabled'=>$this->ReadPropertyBoolean('WidgetAllowActions'),
            'skillIdConfigured'=>str_starts_with(trim($this->ReadPropertyString('WidgetSkillId')),'amzn1.ask.skill.'),'clientConfigured'=>trim($this->ReadPropertyString('WidgetClientId'))!=='','secretConfigured'=>$this->ReadPropertyString('WidgetClientSecret')!=='',
            'extendedBlindActionsAvailable'=>IAHWidgetManager::extendedBlindActionsAvailable(),'blindLayout'=>IAHWidgetManager::layout($this->ReadPropertyString('WidgetBlindLayout')),
            'patamiWidgetApiAvailable'=>function_exists('ACSWebHook_GetWidgetEventIntentId'),
            'centralBlindGroups'=>$this->ReadPropertyBoolean('WidgetCentralBlinds'),
            'blindDetailsEnabled'=>$this->ReadPropertyBoolean('WidgetBlindDetailActions'),'blindControllerConfigured'=>$this->ReadPropertyInteger('WidgetBlindControllerID')>0,
            'registered'=>count($devices),'echoes'=>$echoes,'events'=>$recent,'diagnosticDeviceActions'=>0],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }

    /** Explicit token connectivity test; no credentials printed and no device commands sent. */
    public function TestWidgetCredentials(): string
    {
        $client=trim($this->ReadPropertyString('WidgetClientId'));$secret=$this->ReadPropertyString('WidgetClientSecret');
        if($client===''||$secret===''){$this->widgetDiagnostic('credentials_missing');return 'Client ID oder Client Secret fehlt.';}
        try{
            $auth=IAHWidgetDataStore::token($client,$secret,[IAHWidgetDataStore::class,'http']);
            $ok=!empty($auth['token']);$http=(int)($auth['http']??0);$curl=(int)($auth['curl']??0);
            $this->widgetDiagnostic($ok?'lwa_test_success':'lwa_test_failed','','','',$http,$curl);$this->RefreshWidgetPanel();
            return $ok?'Amazon LWA Anmeldung erfolgreich. Kein Gerät wurde gesteuert.':'Amazon LWA Anmeldung fehlgeschlagen (HTTP '.$http.', cURL '.$curl.'). Diagnose prüfen.';
        }catch(Throwable $e){$this->widgetDiagnostic('lwa_test_exception');return 'LWA-Test fehlgeschlagen. Diagnose prüfen.';}
    }

    private static function widgetWindHint(array $report): string
    {
        $blocked=0;
        foreach($report['items']??[] as $item){
            if(array_intersect((array)($item['activationBlockers']??[]),['house_wind_hold','office_wind_hold']))$blocked++;
        }
        if(!$blocked)return '';
        $wind=$report['officeWind']??[];
        $seconds=max(0,(int)($wind['remainingSeconds']??0)+(int)($wind['at']??0)-time());
        return 'Windsperre '.$blocked.'/'.count($report['items']).($seconds>0?' · mind. '.ceil($seconds/60).' min':'');
    }

    /** The same local permissions and action tokens as the next delivery. No device calls. */
    private function widgetEchoCapabilities(array $device,array $ctx,array &$cache): array
    {
        $result=[];
        foreach(IAHWidgetManager::PACKAGES as $kind){
            $field='can_'.$kind;
            if(!in_array($kind,(array)($device['packages']??[]),true))$state='nicht angemeldet';
            elseif(!$this->widgetEnabled($kind))$state='deaktiviert';
            elseif(empty($device['approved']))$state='gesperrt';
            elseif(($device['skill']??'')!==trim($this->ReadPropertyString('WidgetSkillId')))$state='Skill prüfen';
            elseif(!$this->ReadPropertyBoolean('WidgetAllowActions'))$state='nur Anzeige';
            elseif(trim($this->ReadPropertyString('WidgetClientId'))===''||$this->ReadPropertyString('WidgetClientSecret')==='')$state='Zugang fehlt';
            elseif($kind==='general')$state='angemeldet';
            elseif(isset($cache[$kind]))$state=$cache[$kind];
            else try{
                $snap=$this->widgetSnapshot($kind,$ctx,$device);
                if($kind==='music')$state=empty($snap['musicEnabled'])?'Audio aus':(empty($snap['hasTrack'])?'kein Titel':'Audio aktiv');
                else{
                    $parts=[];
                    foreach($snap['rows'] as $row){
                        if($kind==='blinds'&&$row['id']==='KG')continue;
                        $ok=[];
                        foreach(IAHWidgetManager::ACTIONS[$kind] as $i=>$action)if(!empty($row['action'.$i]))$ok[]=$action;
                        $parts[]=$row['id'].' '.(!$ok?'–':(count($ok)===count(IAHWidgetManager::ACTIONS[$kind])?'alle':implode('/',$ok)));
                    }
                    if($kind==='blinds'){
                        $n=$ready=0;
                        foreach($snap['details']??[] as $page)foreach($page['rows']??[] as $row){
                            if(!empty($row['next'])||isset($row['scope']))continue;
                            $n++;
                            if(!empty($row['action0'])||!empty($row['action1']))$ready++;
                        }
                        $parts[]=$this->ReadPropertyBoolean('WidgetBlindDetailActions')?'Einzel Auf/Zu '.$ready.'/'.$n:'Einzel aus';
                    }
                    if(!empty($snap['status']))array_unshift($parts,$snap['status']);
                    $state=implode(' · ',$parts);
                    $cache[$kind]=$state;
                }
            }catch(Throwable $e){$state='Prüfung fehlgeschlagen';}
            $result[$field]=$state;
        }
        return $result;
    }

    public function RefreshWidgetPanel(): void
    {
        try{
            $devices=$this->widgetRead('WidgetDevices');$delivery=$this->widgetRead('WidgetDelivery');$rows=[];$opts=[['caption'=>'Echo auswählen','value'=>'']];
            try{$ctx=$this->widgetContext();}catch(Throwable $e){$ctx=[];}
            $capCache=[];
            foreach($devices as $key=>$d){$label=($d['label']??'')?:'Echo '.substr((string)$key,0,8);$approved=!empty($d['approved']);$opts[]=['caption'=>$label.' · '.($approved?'freigegeben':'wartet auf Freigabe'),'value'=>(string)$key];$rows[]=$this->widgetEchoCapabilities($d,$ctx,$capCache)+['label'=>$label,'state'=>$approved?'freigegeben':'gesperrt','seen'=>date('d.m. H:i:s',(int)($d['seen']??0)),'remote'=>(string)($d['homeEcho']??0),'layout'=>$d['blindLayout']??'inherit','browser'=>$d['browserStatus']??'ungeprüft','delivery'=>(string)($delivery[$key]['code']??'noch nicht gesendet')];}
            $this->UpdateFormField('WidgetDevicesView','values',json_encode($rows,JSON_THROW_ON_ERROR));
            $this->UpdateFormField('WidgetSelectedDevice','options',json_encode($opts,JSON_THROW_ON_ERROR));
            $this->UpdateFormField('WidgetDiagnosticsView','values',json_encode($this->widgetDiagnosticRows(),JSON_THROW_ON_ERROR));
        }catch(Throwable $e){/* No open form is normal. Ring remains available. */}
    }
    private function widgetDiagnosticRows(): array
    {
        $rows=[];foreach(array_reverse($this->widgetRead('WidgetDiagnostics')) as $r)$rows[]=['time'=>date('d.m. H:i:s',(int)($r['at']??0)),'code'=>$r['code']??'','button'=>$r['button']??'','route'=>$r['route']??'','target'=>$r['target']??'','command'=>$r['command']??'','event'=>$r['event']??'','kind'=>$r['kind']??'','echo'=>$r['echo']??'','http'=>($r['http']??0)?:'','curl'=>($r['curl']??0)?:'','session'=>isset($r['session'])?($r['session']?'ja':'nein'):'—','count'=>(int)($r['count']??1)];return $rows;
    }

    /** Configure only empty dedicated slots; no PROD rule/script creation and NO actuator action. */
    public function PrepareWidgetBindings(): string
    {
        if($this->ReadPropertyBoolean('WidgetAllowActions'))return 'Zuerst Widget-Schaltfreigabe deaktivieren und Übernehmen.';
        try{
            $instances=IPS_GetInstanceListByModuleID('{441A16EE-8215-43C5-B11A-6BAE0FCB1635}');
            $selected=$this->ReadPropertyInteger('WidgetBlindControllerID');
            if(!$selected&&count($instances)===1)$selected=(int)$instances[0];
            $valid=$selected>0&&in_array($selected,array_map('intval',$instances),true);
            $modeInstances=IPS_GetInstanceListByModuleID(IAHHouseMode::MODULE);$mode=count($modeInstances)===1;
            if($valid&&$this->ReadPropertyInteger('WidgetBlindControllerID')!==$selected)IPS_SetProperty($this->InstanceID,'WidgetBlindControllerID',$selected);
            $count=0;
            foreach(IAHWidgetManager::slots() as $name=>$slot){
                if($slot[0]!=='blinds'||!IAHWidgetManager::blindFloorVisible($slot[1])||$this->ReadPropertyString($name)!=='')continue;
                if(($slot[1]==='MODE'&&$mode)||($slot[1]!=='MODE'&&$valid)){
                    IPS_SetProperty($this->InstanceID,$name,'@controller');++$count;
                }
            }
            IPS_SetProperty($this->InstanceID,'WidgetAllowActions',false);
            IPS_ApplyChanges($this->InstanceID);$this->widgetDiagnostic('bindings_prepared');
            return $count.' freie Felder mit Modul-Zuordnungen vorbereitet. Bestehende Regeln unverändert. Kein Schreibzugriff auf Geräte oder PROD. Anzeige wird aktualisiert.';
        }catch(Throwable $e){$this->widgetDiagnostic('binding_prepare_error');return 'Vorbereitung abgebrochen. Diagnose prüfen; Schaltfreigabe bleibt aus.';}
    }

    private function widgetUsesController(string $name):bool
    {
        $central=$this->ReadPropertyBoolean('WidgetCentralBlinds')
            &&preg_match('/^WidgetRule_blinds_(ALL|EG|OG)_[0-5]$/D',$name);
        return $central||$this->ReadPropertyString($name)==='@controller';
    }

    /** Native binding is slot-scoped, pinned to current real module configuration and actual report. */
    private function widgetNativeBinding(string $property,array $ctx,?string &$reason=null): ?array
    {
        $slot=IAHWidgetManager::slots()[$property]??null;
        if(!$slot||$slot[0]!=='blinds'||!IAHWidgetManager::blindFloorVisible($slot[1])||!$this->widgetUsesController($property)||!is_array($ctx['catalog']??null)){$reason='controller_binding_invalid';return null;}
        if(in_array($slot[3],['Mitte','Lüften','Stop'],true)&&!IAHWidgetManager::extendedBlindActionsAvailable()){$reason='widget_protocol_update_required';return null;}
        try{
            if(!IAHHouseMode::kernelReady()){$reason='kernel_not_ready';return null;}
            $mode=$slot[1]==='MODE';$module=$mode?IAHHouseMode::MODULE:'{441A16EE-8215-43C5-B11A-6BAE0FCB1635}';
            $instances=array_map('intval',IPS_GetInstanceListByModuleID($module));
            $id=$mode?(count($instances)===1?$instances[0]:0):$this->ReadPropertyInteger('WidgetBlindControllerID');
            if(!$id||!in_array($id,$instances,true)){$reason='controller_instance_missing_or_ambiguous';return null;}
            $raw=IAHHouseMode::readReadyConfiguration($id);
            if($raw===null){$reason='controller_interface_not_ready';return null;}
            $cfg=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(empty($cfg['Active'])){$reason='controller_analysis_inactive';return null;}
            if($mode){
                if(empty($cfg['PublishKNX'])||empty($cfg['LegacyReviewed'])){$reason='house_mode_not_released';return null;}
                if(empty(IAHHouseMode::current()['known'])){$reason='house_mode_unknown';return null;}
                if(!function_exists('IHM_SetMode')){$reason='house_mode_function_missing';return null;}
                $scene=$slot[3]==='Tag'?'day':'night';
            }else{
                if(empty($cfg['ControlEnabled'])||empty($cfg['OwnershipConfirmed'])){$reason='blind_control_not_released';return null;}
                if(!function_exists('IJS_ExecuteScene')){$reason='blind_controller_function_missing';return null;}
                $reportId=$this->widgetBlindReportId();
                $report=$reportId?IAHWidgetManager::controllerReport(GetValue($reportId),(int)($ctx['catalogId']??0),(string)($ctx['catalogHash']??''),time()):[];
                if(($report['mode']??'')!=='manual'){$reason='blind_report_missing_stale_or_not_manual';return null;}
                $items=array_values(array_filter($report['items']??[],static fn($r)=>!IAHJalousieCore::directOnly($r)&&($slot[1]==='ALL'||($r['floor']??'')===$slot[1])));
                if(!$items){$reason='blind_group_empty';return null;}
                foreach($items as $item)if(empty($item['imported'])||!isset($item['activationBlockers'])||$item['activationBlockers']!==[]){$reason='blind_mapping_or_safety_blocked';return null;}
                $scene=match($slot[3]){'Auf'=>'open','Zu'=>'close','Beschatten'=>'shade','Mitte'=>'middle','Lüften'=>'vent','Stop'=>'stop'};
                if(in_array($scene,['middle','vent','stop'],true)){
                    $mappings=[];foreach(json_decode((string)($cfg['Mappings']??'[]'),true)?:[] as $m)if(is_array($m)&&is_string($m['ref']??null))$mappings[$m['ref']]=$m;
                    foreach($items as $item){
                        $m=$mappings[$item['ref']??'']??null;
                        if(!$m||IAHJalousieCore::target($m,$slot[1],$scene)===null||($scene==='stop'&&empty($m['stop']))){$reason='blind_scene_not_mapped';return null;}
                    }
                }
            }
            return ['instance'=>$id,'mode'=>$mode,'group'=>$slot[1],'scene'=>$scene,'hash'=>hash('sha256',serialize([$property,$id,$raw,$ctx['catalogHash']??'']))];
        }catch(Throwable $e){$reason='controller_read_exception';return null;}
    }

    // Called while the widget registry lock is held. Only a digest is persisted.
    private function widgetLocalUrl(string $base,string $url,string $target,int $id,array &$device): string
    {
        unset($device['screenTicket']);
        if(!$this->ReadPropertyBoolean('GeneralBrowserFullscreen'))return $url;
        $ticket=bin2hex(random_bytes(24));
        $device['screenTicket']=['hash'=>hash('sha256',$ticket),'target'=>$target,'id'=>$id,'until'=>time()+60];
        return rtrim($base,'/').'/hook/iah-visu-'.$this->InstanceID.'?v=82#'.$ticket;
    }

    /** Pair an approved widget with exactly one local Echo Remote device. */
    public function SetWidgetHomeEcho(string $key,int $remote): void
    {
        $lock='IAH.Widget.Registry.'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,1000))return;
        try{
            $devices=$this->widgetRead('WidgetDevices');
            if(empty($devices[$key]['approved'])||($devices[$key]['skill']??'')!==trim($this->ReadPropertyString('WidgetSkillId'))
                ||($remote!==0&&!in_array($remote,IPS_GetInstanceListByModuleID(self::ECHO_REMOTE_DEVICE_MODULE),true))){
                $this->UpdateFormField('WidgetNotice','caption','Freigegebenes Echo und passende Echo-Remote-Instanz auswählen.');
                return;
            }
            unset($devices[$key]['homeTicket']);
            $devices[$key]['homeEcho']=$remote;
            $this->widgetWrite('WidgetDevices',$devices);
            $this->RefreshWidgetPanel();
            $this->UpdateFormField('WidgetNotice','caption',$remote>0?'Echo Remote #'.$remote.' zugeordnet. Visualisierung neu öffnen.':'Zuordnung entfernt.');
        }finally{IPS_SemaphoreLeave($lock);}
    }

    // The browser supplies only a single-use token, never a device ID or command.
    private function widgetReturnHome(string $ticket): array
    {
        $error=['status'=>'expired'];
        if(!preg_match('/^[a-f0-9]{48}$/D',$ticket)||!$this->widgetEnabled('general')
            ||!$this->ReadPropertyBoolean('WidgetAllowActions')||!$this->ReadPropertyBoolean('GeneralBrowserFullscreen')
            ||!in_array($this->ReadPropertyString('GeneralBrowserMode'),['auto','local'],true))return $error;
        $lock='IAH.Widget.Registry.'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,1000))return $error;
        $remote=0;
        try{
            $devices=$this->widgetRead('WidgetDevices');
            foreach($devices as $key=>$device){
                $row=$device['homeTicket']??null;
                if(!is_array($row)||!hash_equals((string)$row['hash'],hash('sha256',$ticket)))continue;
                unset($devices[$key]['homeTicket']);
                $this->widgetWrite('WidgetDevices',$devices);
                if($row['until']<time()||empty($device['approved'])||!in_array('general',$device['packages']??[],true)
                    ||($device['skill']??'')!==trim($this->ReadPropertyString('WidgetSkillId'))
                    ||($device['homeEcho']??0)!==$row['remote'])return $error;
                $remote=(int)$row['remote'];
                break;
            }
        }finally{IPS_SemaphoreLeave($lock);}
        if($remote<=0)return $error;
        try{
            $target=$this->echoRemoteTarget($remote);
            if(!$target['ready']||$target['allDevices']||!function_exists('ECHOREMOTE_TextCommand'))return ['status'=>'unavailable'];
            $sent=ECHOREMOTE_TextCommand($remote,'öffne Haussteuerung');
        }catch(Throwable $e){$sent=false;}
        $this->widgetDiagnostic($sent?'browser_home_sent':'browser_home_failed','','general',$key);
        return ['status'=>$sent?'sent':'failed'];
    }

    private function widgetRedeemScreen(string $ticket): ?array
    {
        if(!preg_match('/^[a-f0-9]{48}$/D',$ticket)||!$this->widgetEnabled('general')
            ||!$this->ReadPropertyBoolean('WidgetAllowActions')||!$this->ReadPropertyBoolean('GeneralBrowserFullscreen')
            ||!in_array($this->ReadPropertyString('GeneralBrowserMode'),['auto','local'],true))return null;
        $lock='IAH.Widget.Registry.'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,1000))return null;
        try{
            $devices=$this->widgetRead('WidgetDevices');
            foreach($devices as $key=>$device){
                $row=$device['screenTicket']??null;
                if(!is_array($row)||!hash_equals((string)($row['hash']??''),hash('sha256',$ticket)))continue;
                unset($devices[$key]['screenTicket']);
                $this->widgetWrite('WidgetDevices',$devices);
                $target=$row['target'];$tile=$target==='tile';
                $id=$this->ReadPropertyInteger($tile?'GeneralBrowserTileId':'GeneralBrowserWebId')
                    ?: $this->ReadPropertyInteger($tile?'TileTestVisualizationId':'WfcId');
                if(($row['until']??0)<time()||empty($device['approved'])||!in_array('general',$device['packages']??[],true)
                    ||($device['skill']??'')!==trim($this->ReadPropertyString('WidgetSkillId'))
                    ||($tile&&!$this->ReadPropertyBoolean('TileTestEnabled'))||$id!==$row['id']
                    ||IAHWidgetBrowser::url($this->ReadPropertyString('GeneralBrowserBase'),$target,$id)===null)return null;
                $result=['target'=>$target,'id'=>$id];
                $remote=(int)($device['homeEcho']??0);
                if($remote>0){
                    $nonce=bin2hex(random_bytes(24));
                    $devices[$key]['homeTicket']=['hash'=>hash('sha256',$nonce),'remote'=>$remote,'until'=>time()+3600];
                    $this->widgetWrite('WidgetDevices',$devices);
                    $result['home']=$nonce;
                }
                return $result;
            }
            return null;
        }finally{IPS_SemaphoreLeave($lock);}
    }

    // Symcon generates HookInstance::ProcessHookData() without a return type.
    // Keep this method untyped so the generated override is compatible.
    protected function ProcessHookData()
    {
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        $method=$_SERVER['REQUEST_METHOD']??'';
        if($method==='GET'&&$this->widgetEnabled('general')&&$this->ReadPropertyBoolean('GeneralBrowserFullscreen')){
            // This cacheable shell contains no URL, ticket, identity or live home data.
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: private, max-age=86400');
            header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; connect-src 'self'; frame-src 'self'; frame-ancestors 'none'; base-uri 'none'");
            readfile(__DIR__.'/../resources/html/IAHVisu.html');
            return;
        }
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        $body=$method==='POST'?(string)file_get_contents('php://input',false,null,0,54):'';
        $data=str_starts_with($body,'home:')?$this->widgetReturnHome(substr($body,5)):$this->widgetRedeemScreen($body);
        if($data===null){http_response_code(403);echo '{}';return;}
        echo json_encode($data,JSON_THROW_ON_ERROR);
    }

    private function widgetEnabled(string $kind): bool
    {
        return $this->ReadPropertyBoolean('WidgetEnabled')&&match($kind){
            'blinds'=>$this->ReadPropertyBoolean('WidgetBlinds'),'lights'=>$this->ReadPropertyBoolean('WidgetLights'),
            'general'=>$this->ReadPropertyBoolean('WidgetGeneral'),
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
            ['type'=>'Label','caption'=>'Patami 3.7 erforderlich: Im Alexa WebHook unter Alexa – optionale Erweiterungen den Haus-Widget-Ereignis-Intent auf den bestehenden Skript-Intent mit dem Haussteuerungs-Action-Skript setzen. Bei fehlenden Echos zusätzlich die Patami Gateway-Diagnose prüfen.'],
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
        $items[]=['type'=>'ExpansionPanel','caption'=>'Allgemein','expanded'=>true,'items'=>[
            ['type'=>'CheckBox','name'=>'WidgetGeneral','caption'=>'Allgemein aktivieren (Hausvisu, WebFront, Kachelvisu und Hausstatus)'],
            ['type'=>'Label','caption'=>'Lokale Visualisierung für WebFront und Kachelvisu'],
            ['type'=>'Select','name'=>'GeneralBrowserMode','caption'=>'Öffnungsmodus','options'=>[
                ['caption'=>'Automatisch (lokal bevorzugen, sonst Alexa)','value'=>'auto'],
                ['caption'=>'Lokaler Browser (kein automatischer Wechsel)','value'=>'local'],
                ['caption'=>'Alexa Web API wie bisher','value'=>'alexa']]],
            ['type'=>'ValidationTextBox','name'=>'GeneralBrowserBase','caption'=>'Lokale Basisadresse mit http:// oder https:// und Port'],
            ['type'=>'Label','caption'=>'Nur private IPv4-Adresse, kein Pfad oder Passwort. Leer verwendet die bisherige Alexa-Ansicht.'],
            ['type'=>'NumberSpinner','name'=>'GeneralBrowserWebId','caption'=>'WebFront-ID (0 übernimmt WfcId)','minimum'=>0,'maximum'=>99999],
            ['type'=>'NumberSpinner','name'=>'GeneralBrowserTileId','caption'=>'Kachelvisu-ID (0 übernimmt TileTestVisualizationId)','minimum'=>0,'maximum'=>99999],
            ['type'=>'CheckBox','name'=>'GeneralHideAlexa','caption'=>'„In Alexa öffnen“ ausblenden'],
            ['type'=>'CheckBox','name'=>'GeneralFastStart','caption'=>'Schnellstart (Browserfreigabe je Echo 24 Stunden merken)'],
            ['type'=>'CheckBox','name'=>'GeneralBrowserFullscreen','caption'=>'Automatisches Vollbild mit Menü über lokalen WebHook'],
            ['type'=>'Label','caption'=>'Für ausschließlich lokale Aufrufe „Lokaler Browser“ wählen. Automatisch wechselt bei Startfehlern weiterhin zu Alexa.'],
            ['type'=>'Label','caption'=>'Patami ab Build 8 erforderlich. Die Browserfreigabe bestätigt keinen Seitenaufbau.']
        ]];
        foreach(['blinds'=>'Jalousien','lights'=>'Licht'] as $kind=>$label) {
            $panel=[['type'=>'CheckBox','name'=>$kind==='blinds'?'WidgetBlinds':'WidgetLights','caption'=>$label.' aktivieren'],
                ['type'=>'Label','caption'=>'Status aus expliziten Rückmeldungen im PROD-RoomsCatalog. Aktionen nutzen bestätigte PROD-Sprachregeln oder explizit vorbereitete Modul-Zuordnungen. Ohne Zuordnung/Freigabe bleibt die Taste gesperrt.']];
            if($kind==='blinds'){
                $panel[]=['type'=>'CheckBox','name'=>'WidgetCentralBlinds','caption'=>'Ganzes Haus, EG und OG direkt über IPSJalousieSteuerung bedienen'];
                $panel[]=['type'=>'Label','caption'=>'Bei aktiver Zentralsteuerung bleiben alte Gruppenregeln gespeichert und sind wirkungslos. Fehlt eine Freigabe, bleibt die Taste gesperrt. Hausmodus und Einzelszenen bleiben separat.'];
            }
            $modeItems=[];
            foreach(IAHWidgetManager::slots() as $name=>$slot) {
                if($slot[0]!==$kind||($kind==='blinds'&&!IAHWidgetManager::blindFloorVisible($slot[1])))continue;
                $opts=$options;if($kind==='blinds')$opts[]=['caption'=>$slot[1]==='MODE'?'Automatisch: zentrale IPSHouseMode':'Automatisch: IPSJalousieSteuerung','value'=>'@controller'];$saved=$this->ReadPropertyString($name);
                if($saved!==''&&!in_array($saved,array_column($opts,'value'),true))
                    $opts[]=['caption'=>'Nicht mehr freigegeben: '.$saved,'value'=>$saved];
                $caption=$slot[2].' · '.$slot[3];
                if($kind==='blinds'&&$slot[1]!=='MODE'&&$saved!==''&&$saved!=='@controller')
                    $caption.=$this->widgetUsesController($name)?' · alte Sprachregel inaktiv':' · Sprachregel aktiv';
                $selector=['type'=>'Select','name'=>$name,'caption'=>$caption,'options'=>$opts];
                if($slot[1]==='MODE')$modeItems[]=$selector;else $panel[]=$selector;
            }
            if($kind==='blinds') {
                $panel[]=['type'=>'NumberSpinner','name'=>'WidgetBlindHomeSeconds','caption'=>'Zur Startseite nach Inaktivität (Sekunden, 0 = aus)','minimum'=>0,'maximum'=>3600,'digits'=>0];
                $panel[]=['type'=>'Label','caption'=>'Ab IAHJalousien 1.10.0 für alle Echos. Jede Bedienung startet die Zeit auf diesem Echo neu. Die Rückkehr ändert nur die Anzeige.'];
                $panel[]=['type'=>'Select','name'=>'WidgetBlindLayout','caption'=>'Darstellung im Widget (Standard für alle Echos)','options'=>$this->widgetLayoutOptions(false)];
                $panel[]=['type'=>'Label','caption'=>'Amazon bestimmt die äußere Kachelgröße (WIDGET_M). Darstellungsgröße und Einträge pro Seite sind einstellbar. Mitte, Lüften und Stop benötigen Patami 3.7 Build 6.'];
                $panel[]=['type'=>'CheckBox','name'=>'WidgetBlindDetailActions','caption'=>'Räume, einzelne Jalousien und zentrale Szenen über IPSJalousieSteuerung steuern'];
                $panel[]=['type'=>'Label','caption'=>'Räume und Jalousien kommen aus PROD. Szenen werden in der Jalousie- und Beschattungssteuerung gepflegt. Detailaktionen nur mit bestätigten Modul-Zuordnungen und freigegebener Jalousiesteuerung. Keine Alt-Aktor-Schreibzugriffe.'];
                $panel[]=['type'=>'SelectInstance','name'=>'WidgetBlindControllerID','caption'=>'IPSJalousieSteuerung (0 = bisherige Katalog-Rückmeldung)'];
                $panel[]=['type'=>'Label','caption'=>'Bei ausgewählter Jalousiesteuerung werden deren separate KNX-Positionsrückmeldungen gelesen. Ist der Bericht nicht aktuell, wird keine alte Ersatzposition angezeigt. Hausmodus kommt direkt von IPSHouseMode. Automatische Modul-Zuordnungen benutzen ausschließlich dessen geschützte Aufträge.'];
                $modeItems[]=['type'=>'Label','caption'=>'Die zentrale IPSHouseMode-Instanz liefert den Status automatisch, auch wenn sie unbekannt meldet. Für die Tag-/Nacht-Tasten die zentrale Modul-Zuordnung oder bestätigte PROD-Regeln wählen. Die folgenden Alt-Werte gelten nur ohne IPSHouseMode.'];
                $modeItems[]=['type'=>'SelectVariable','name'=>'WidgetModeStatusId','caption'=>'Nur ohne IPSHouseMode: tatsächlicher Tag-/Nacht-Status'];
                $modeItems[]=['type'=>'Label','caption'=>'Werte passend zur Variable angeben: true/false (Boolean), 1/0 (Integer) oder „Tag“/„Nacht“ als JSON-Strings mit Anführungszeichen. Nicht aus der Uhrzeit oder dem letzten Befehl ableiten.'];
                $modeItems[]=['type'=>'ValidationTextBox','name'=>'WidgetModeDayValue','caption'=>'Alt-Zuordnung: Statuswert Tag (JSON)'];
                $modeItems[]=['type'=>'ValidationTextBox','name'=>'WidgetModeNightValue','caption'=>'Alt-Zuordnung: Statuswert Nacht (JSON)'];
                $panel[]=['type'=>'ExpansionPanel','caption'=>'Hausmodus – bestehende Sprachbefehle Tag / Nacht','expanded'=>false,'items'=>$modeItems];
            }
            $items[]=['type'=>'ExpansionPanel','caption'=>$label,'items'=>$panel,'expanded'=>false];
        }
        $bindingRows=[];foreach(IAHWidgetManager::slots() as $name=>$slot){
            if($slot[0]!=='blinds'||!IAHWidgetManager::blindFloorVisible($slot[1]))continue;$saved=$this->ReadPropertyString($name);$reason=null;
            if($this->widgetUsesController($name)){
                $status=$this->widgetNativeBinding($name,$ctx,$reason)!==null?'Modul bereit (Widget-Freigabe erforderlich)':($reason??'controller_not_ready');
                if($saved!==''&&$saved!=='@controller')$status.=' · alte Regel inaktiv: '.$saved;
            }else $status=$saved===''?'Nicht zugeordnet':'PROD-Sprachregel · '.$saved;
            $bindingRows[]=['target'=>$slot[2].' · '.$slot[3],'state'=>$status];
        }
        $items[]=['type'=>'ExpansionPanel','caption'=>'Zuordnungsprüfung (nur gespeicherte Einstellungen)','items'=>[['type'=>'List','caption'=>'Bereitschaft','rowCount'=>8,'add'=>false,'delete'=>false,'columns'=>[['name'=>'target','caption'=>'Schaltfläche','width'=>'auto','save'=>false],['name'=>'state','caption'=>'Bereitschaft / Sperrgrund','width'=>'auto','save'=>false]],'values'=>$bindingRows]]];
        $items[]=['type'=>'Label','caption'=>'Erst Einstellungen übernehmen. Vorbereitung füllt nur freie Jalousie-/Tag-Nacht-Felder, Schaltfreigabe bleibt aus.'];
        $items[]=['type'=>'Button','caption'=>'Modul-Zuordnungen automatisch vorbereiten','onClick'=>'echo IAH_PrepareWidgetBindings($id); IAH_RefreshConfigurationForm($id);'];
        $items[]=['type'=>'CheckBox','name'=>'WidgetMusic','caption'=>'Hausmusik (Titel, Interpret, Steuerung des jeweiligen Echos)'];
        $devices=$this->widgetRead('WidgetDevices');
        $delivery=$this->widgetRead('WidgetDelivery');
        $opts=[['caption'=>'Echo auswählen','value'=>'']];
        $rows=[];$capCache=[];
        foreach($devices as $key=>$d) {
            $label=($d['label']??'')?:'Echo '.substr((string)$key,0,8);
            $opts[]=['caption'=>$label.' · '.(!empty($d['approved'])?'freigegeben':'wartet auf Freigabe'),'value'=>(string)$key];
            $rows[]=$this->widgetEchoCapabilities($d,$ctx,$capCache)+['label'=>$label,'state'=>!empty($d['approved'])?'freigegeben':'gesperrt',
                'seen'=>date('d.m. H:i:s',(int)($d['seen']??0)),
                'remote'=>(string)($d['homeEcho']??0),'layout'=>$d['blindLayout']??'inherit','browser'=>$d['browserStatus']??'ungeprüft','delivery'=>(string)($delivery[$key]['code']??'noch nicht gesendet')];
        }
        $items[]=['type'=>'Label','caption'=>'Geräte: Widget auf einem Echo installieren bzw. Aktualisieren antippen. Echo- und Diagnoseliste aktualisieren, Gerät anhand der letzten Anmeldung auswählen und eindeutig benennen. Erst danach erhält es Daten.'];
        $items[]=['type'=>'List','name'=>'WidgetDevicesView','caption'=>'Bekannte Echos','rowCount'=>5,'add'=>false,'delete'=>false,
            'columns'=>[['name'=>'label','caption'=>'Echo','width'=>'auto'],['name'=>'state','caption'=>'Freigabe','width'=>'120px'],
                ['name'=>'can_blinds','caption'=>'Jalousien · Freigaben (– gesperrt)','width'=>'570px'],
                ['name'=>'can_lights','caption'=>'Licht','width'=>'280px'],
                ['name'=>'can_music','caption'=>'Musik','width'=>'135px'],
                ['name'=>'can_general','caption'=>'Allgemein','width'=>'135px'],
                ['name'=>'remote','caption'=>'Echo Remote','width'=>'110px'],['name'=>'browser','caption'=>'OpenURL','width'=>'145px'],['name'=>'layout','caption'=>'Darstellung','width'=>'100px'],['name'=>'seen','caption'=>'Letzter Kontakt','width'=>'140px'],['name'=>'delivery','caption'=>'Data Store','width'=>'180px']],'values'=>$rows];
        $items[]=['type'=>'Select','name'=>'WidgetSelectedDevice','caption'=>'Echo','options'=>$opts,'value'=>''];
        $items[]=['type'=>'ValidationTextBox','name'=>'WidgetDeviceLabel','caption'=>'Gerätename (z. B. Show 15 Wand)','value'=>''];
        $items[]=['type'=>'RowLayout','items'=>[
            ['type'=>'Button','caption'=>'Echo freigeben','onClick'=>'IAH_SetWidgetDevice($id, $WidgetSelectedDevice, $WidgetDeviceLabel, true);'],
            ['type'=>'Button','caption'=>'Freigabe entziehen','onClick'=>'IAH_SetWidgetDevice($id, $WidgetSelectedDevice, "", false);'],
            ['type'=>'Button','caption'=>'Status jetzt aktualisieren','onClick'=>'IAH_ForceWidgetRefresh($id);']
        ]];
        $homeOptions=[['caption'=>'Zuordnung entfernen','value'=>0]];
        $remoteIds=function_exists('IPS_GetInstanceListByModuleID')&&function_exists('IPS_GetName')
            ? IPS_GetInstanceListByModuleID(self::ECHO_REMOTE_DEVICE_MODULE) : [];
        foreach($remoteIds as $remote){
            $homeOptions[]=['caption'=>IPS_GetName($remote).' (#'.$remote.')','value'=>$remote];
        }
        $items[]=['type'=>'Select','name'=>'WidgetHomeRemote','caption'=>'Alexa-Hausvisualisierung auf diesem Echo (Echo Remote 2)','options'=>$homeOptions,'value'=>0];
        $items[]=['type'=>'Button','caption'=>'Echo für Hausvisualisierung zuordnen','onClick'=>'IAH_SetWidgetHomeEcho($id, $WidgetSelectedDevice, $WidgetHomeRemote);'];
        $items[]=['type'=>'Label','caption'=>'Oben das freigegebene Echo auswählen und die passende Instanz zuordnen. Zentrale Echo-Ausgabe aktivieren. 0 entfernt die Zuordnung.'];
        $items[]=['type'=>'Select','name'=>'WidgetDeviceLayout','caption'=>'Jalousien-Darstellung für gewählten Echo','options'=>$this->widgetLayoutOptions(true),'value'=>'inherit'];
        $items[]=['type'=>'Button','caption'=>'Darstellung für Echo speichern','onClick'=>'IAH_SetWidgetDeviceLayout($id, $WidgetSelectedDevice, $WidgetDeviceLayout);'];
        $items[]=['type'=>'Button','caption'=>'Echo- und Diagnoseliste neu laden','onClick'=>'IAH_RefreshWidgetPanel($id);'];
        $diagCols=[];foreach(['time'=>'Zeit','code'=>'Ergebnis / Grund','button'=>'Taste','route'=>'Ausführung','target'=>'Ziel','command'=>'Befehl','event'=>'Ereignis','kind'=>'Widget','echo'=>'Echo','http'=>'HTTP','curl'=>'cURL','session'=>'Session','count'=>'Anzahl'] as $name=>$caption)$diagCols[]=['name'=>$name,'caption'=>$caption,'width'=>'auto','save'=>false];
        $items[]=['type'=>'ExpansionPanel','caption'=>'Widget-Diagnose – letzte 200 Ereignisse','items'=>[
            ['type'=>'Label','caption'=>'Kein Eingang nach Antippen: Alexa/Gateway oder Installationsmodus prüfen. Standard-Anmeldung kann eine Skill-Session öffnen. Keine Zugangsdaten protokolliert.'],
            ['type'=>'List','name'=>'WidgetDiagnosticsView','caption'=>'Anmeldungen, Freigaben, Ablehnungen und Data Store','rowCount'=>12,'add'=>false,'delete'=>false,'columns'=>$diagCols,'values'=>$this->widgetDiagnosticRows()],
            ['type'=>'Button','caption'=>'Amazon-Zugangsdaten testen','onClick'=>'echo IAH_TestWidgetCredentials($id);'],
            ['type'=>'Button','caption'=>'Diagnose JSON ausgeben','onClick'=>'echo IAH_GetWidgetDiagnostics($id);']]];
        $items[]=['type'=>'Label','name'=>'WidgetNotice','caption'=>'Pakete und Schritt-für-Schritt-Anleitung: docs/AlexaWidgets.md im Repository.'];
        return ['type'=>'ExpansionPanel','caption'=>'Alexa Widgets – Konfigurator','expanded'=>false,'items'=>$items];
    }

    private function configureWidgetTimer(bool $running): void
    {
        $on=$running&&$this->ReadPropertyBoolean('WidgetEnabled');
        $this->SetTimerInterval('WidgetRefresh',$on?15*1000:0);
        if($running) {
            try {$ctx=$on?$this->widgetContext():[];$this->widgetSubscribe(IAHWidgetManager::statusIds((array)($ctx['catalog']??[])));}
            catch(Throwable $e){$this->widgetDiagnostic('subscription_setup_error');}
            if($on)$this->widgetDiagnostic('widget_configured');
            elseif(method_exists($this,'SetValue'))$this->SetValue('WidgetDiagnosticReport',$this->GetWidgetDiagnostics());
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
        if($this->widgetEnabled('general')&&($tempId=$this->ReadPropertyInteger('VarAussenTemp'))>0)$ids[]=$tempId;
        if($this->widgetEnabled('blinds')||$this->widgetEnabled('general')) {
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
        if(!IPS_SemaphoreEnter($lock,1000)){$this->widgetDiagnostic('registry_busy');return;}
        try {
            $devices=$this->widgetRead('WidgetDevices');
            if(!isset($devices[$key])||($devices[$key]['skill']??'')!==trim($this->ReadPropertyString('WidgetSkillId')))
                throw new RuntimeException('Bitte ein bekanntes Echo wählen.');
            $label=trim($label);
            if($approved&&($label===''||strlen($label)>80))throw new RuntimeException('Bitte einen eindeutigen Gerätenamen eingeben.');
            $devices[$key]['approved']=$approved;
            if(!$approved)unset($devices[$key]['localPending'],$devices[$key]['screenTicket'],$devices[$key]['openUntil'],$devices[$key]['homeTicket'],$devices[$key]['homeEcho']);
            if($approved)$devices[$key]['label']=$label;
            $this->widgetWrite('WidgetDevices',$devices);
            $this->SetBuffer('WidgetForce','1');
            $this->widgetDiagnostic($approved?'echo_approved':'echo_revoked','','',$key);
            $this->RefreshWidgetPanel();
            $this->UpdateFormField('WidgetNotice','caption',$approved?'Echo freigegeben. Status wird beim nächsten Timer gesendet.':'Freigabe entzogen. Weitere Aktionen und Statusübertragung sind gesperrt.');
            $this->SetTimerInterval('WidgetRefresh',$this->ReadPropertyBoolean('WidgetEnabled')?1000:0);
        } catch(Throwable $e){$this->widgetDiagnostic('echo_selection_invalid');$this->UpdateFormField('WidgetNotice','caption','Gerät nicht geändert. Auswahl und Name prüfen.');}
        finally{IPS_SemaphoreLeave($lock);}
    }

    private function widgetLayoutOptions(bool $inherit): array
    {
        $opts=$inherit?[['caption'=>'Wie Standard','value'=>'inherit']]:[];
        foreach(['auto'=>'Automatisch','compact'=>'Kompakt','normal'=>'Normal','large'=>'Groß'] as $value=>$caption)$opts[]=['caption'=>$caption,'value'=>$value];
        return $opts;
    }

    public function SetWidgetDeviceLayout(string $key,string $layout): void
    {
        $lock='IAH.Widget.Registry.'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,1000)){$this->widgetDiagnostic('registry_busy');return;}
        try{
            $devices=$this->widgetRead('WidgetDevices');
            if(!isset($devices[$key])||($devices[$key]['skill']??'')!==trim($this->ReadPropertyString('WidgetSkillId'))
                ||!in_array($layout,['inherit','auto','compact','normal','large'],true))throw new RuntimeException('Auswahl ungültig');
            if($layout==='inherit')unset($devices[$key]['blindLayout']);else $devices[$key]['blindLayout']=$layout;
            $this->widgetWrite('WidgetDevices',$devices);
            $this->SetBuffer('WidgetForce','1');
            $this->widgetDiagnostic('echo_layout_saved','','blinds',$key);
            $this->SetTimerInterval('WidgetRefresh',$this->ReadPropertyBoolean('WidgetEnabled')?1000:0);
            $this->RefreshWidgetPanel();
            $this->UpdateFormField('WidgetNotice','caption','Darstellung gespeichert. Status wird synchronisiert.');
        }catch(Throwable $e){$this->widgetDiagnostic('echo_layout_invalid');$this->UpdateFormField('WidgetNotice','caption','Darstellung nicht geändert. Echo und Auswahl prüfen.');}
        finally{IPS_SemaphoreLeave($lock);}
    }

    public function ForceWidgetRefresh(): void
    {
        $this->runWidgetRefresh(true);
    }

    /** Local navigation is independent from action permissions. Rebuild all detail tokens
     * from the current catalog and controller report, never accept a client-supplied target. */
    private function widgetBlindDetails(array $ctx,callable $read): array
    {
        $id=$this->ReadPropertyInteger('WidgetBlindControllerID');
        $report=$id>0?IAHWidgetManager::controllerReport($read($this->widgetBlindReportId()),(int)($ctx['catalogId']??0),(string)($ctx['catalogHash']??''),time()):[];
        $raw='';
        if($id>0&&$this->ReadPropertyBoolean('WidgetAllowActions')&&$this->ReadPropertyBoolean('WidgetBlindDetailActions')
            &&function_exists('IJS_ExecuteScene')&&IAHHouseMode::kernelReady()
            &&in_array($id,array_map('intval',IPS_GetInstanceListByModuleID(IAHJalousieCore::MODULE)),true)){
            $raw=IAHHouseMode::readReadyConfiguration($id)??'';
        }
        return IAHWidgetManager::blindDetails((array)($ctx['catalog']??[]),$report,$id>0,$read,$id,$raw,(string)($ctx['catalogHash']??''),IAHWidgetManager::extendedBlindActionsAvailable());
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
        if(in_array($kind,['lights','general'],true)){
            $overview=IAHWidgetManager::overview112((string)($ctx['catalogHash']??''));
            if($overview!==null)$ids['overview112']=$overview;
        }
        $read=static function(int $id) {
            try{return IPS_VariableExists($id)?GetValue($id):null;}catch(Throwable $e){return null;}
        };
        $config=$this->widgetConfig();
        $rules=(array)($ctx['rules']??[]);
        if($kind==='general'){
            $tempId=$this->ReadPropertyInteger('VarAussenTemp');
            $temp=$tempId>0?$read($tempId):null;
            $central=IAHHouseMode::current();
            $modeId=$this->ReadPropertyInteger('WidgetModeStatusId');
            $actual=$central===null&&$modeId>0?$read($modeId):null;
            $day=$this->ReadPropertyString('WidgetModeDayValue');
            $night=$this->ReadPropertyString('WidgetModeNightValue');
            if($central===null&&$this->ReadPropertyInteger('WidgetBlindControllerID')>0){
                $report=IAHWidgetManager::controllerReport($read($this->widgetBlindReportId()),(int)($ctx['catalogId']??0),(string)($ctx['catalogHash']??''),time());
                $actual=$report['houseMode']??null;$day='"day"';$night='"night"';
            }
            $mode=IAHWidgetManager::effectiveMode($config,$rules,false,$central,$actual,$day,$night);
            return $base+['mode'=>match($mode['status']){'day'=>'Tag','night'=>'Nacht',default=>'–'},
                'outside'=>(is_float($temp)||is_int($temp))&&is_finite($temp)?number_format($temp,1,',','').' °C':'–',
                'lights'=>IAHWidgetManager::summary($ids,'lights','ALL',$read),
                'tile'=>$this->ReadPropertyBoolean('TileTestEnabled')];
        }
        $commandsAllowed=$allow&&is_array($ctx['catalog']??null);
        $data=$base+['rows'=>IAHWidgetManager::rows($kind,$ids,$config,$rules,$commandsAllowed,$read,IAHWidgetManager::extendedBlindActionsAvailable()),
            'status'=>is_array($ctx['catalog']??null)?'':'RoomsCatalog PROD nicht lesbar'];
        if($kind==='blinds') {
            $central=IAHHouseMode::current();
            if($this->ReadPropertyInteger('WidgetBlindControllerID')>0){
                $report=IAHWidgetManager::controllerReport($read($this->widgetBlindReportId()),(int)($ctx['catalogId']??0),(string)($ctx['catalogHash']??''),time());
                $hint=self::widgetWindHint($report);
                if(!$report)$data['status']='Controllerbericht fehlt oder veraltet';
                elseif($report['mode']!=='manual')$data['status']='Nur Analyse';
                elseif($hint!=='')$data['status']=$hint;
                foreach($data['rows'] as &$row)if($row['id']!=='KG')$row['status']=IAHWidgetManager::controllerSummary($report,$row['id']);
                unset($row);
                $data['mode']=IAHWidgetManager::effectiveMode($config,$rules,$commandsAllowed,$central,$report['houseMode']??null,'"day"','"night"');
            }else{
                $data['mode']=IAHWidgetManager::effectiveMode($config,$rules,$commandsAllowed,$central,$central===null?$read($this->ReadPropertyInteger('WidgetModeStatusId')):null,
                    $this->ReadPropertyString('WidgetModeDayValue'),$this->ReadPropertyString('WidgetModeNightValue'));
            }
        }
        if($kind==='blinds'){
            $data['homeSeconds']=max(0,min(3600,$this->ReadPropertyInteger('WidgetBlindHomeSeconds')));
            $data['layout']=IAHWidgetManager::layout($device['blindLayout']??$this->ReadPropertyString('WidgetBlindLayout'));
            $data['details']=$this->widgetBlindDetails($ctx,$read)['pages'];
            foreach($data['rows'] as &$row)foreach(array_keys(IAHWidgetManager::BLIND_SCENES) as $idx){
                $property='WidgetRule_blinds_'.$row['id'].'_'.$idx;
                if(!$this->widgetUsesController($property))continue;
                $binding=$commandsAllowed?$this->widgetNativeBinding($property,$ctx):null;
                $row['action'.$idx]=$binding!==null;$row['hash'.$idx]=$binding['hash']??'';
            }unset($row);
            // The four home destinations share the same paged detail layout.
            foreach($data['rows'] as $groupRow){
                $key=$groupRow['id'];
                if(!in_array($key,['EG','OG','ALL'],true))continue;
                $groupRow['floor']=$key;$groupRow['next']='';$groupRow['scope']='group';
                $groupRow['title']=$key==='ALL'?'Ganzes Haus':'Alle · '.$groupRow['title'];
                if($key==='ALL')$data['details'][$key]=['title'=>'Ganzes Haus','parent'=>'home','rows'=>[]];
                array_unshift($data['details'][$key]['rows'],$groupRow);
            }
            foreach([0,1] as $idx){$property='WidgetRule_blinds_MODE_'.$idx;if(!$this->widgetUsesController($property))continue;
                $binding=$commandsAllowed?$this->widgetNativeBinding($property,$ctx):null;$data['mode']['action'.$idx]=$binding!==null;$data['mode']['hash'.$idx]=$binding['hash']??'';}
        }
        return $data;
    }

    /** Push only changed snapshots (heartbeat every 5 min); retry with bounded backoff. */
    public function RefreshWidgets(): void
    {
        $this->runWidgetRefresh(false);
    }

    private function widgetRefreshReady():bool
    {
        return empty($this->isApplyingChanges)&&IPS_GetKernelRunlevel()===KR_READY&&IPS_InstanceExists($this->InstanceID);
    }

    private static function widgetDetached(Throwable $e):bool
    {
        return str_contains($e->getMessage(),'InstanceInterface is not available');
    }

    private function runWidgetRefresh(bool $manual):void
    {
        if(!$this->widgetRefreshReady())return;
        // A module reload can detach the SDK interface even while the instance ID still exists.
        $previous=null;
        $previous=set_error_handler(static function(int $level,string $message,string $file,int $line)use(&$previous){
            if(in_array($level,[E_WARNING,E_USER_WARNING],true)&&str_contains($message,'InstanceInterface is not available')){
                // Native SDK warnings can name the call site or the SDK wrapper itself.
                $caller=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,3);
                if($file===__FILE__||in_array(__FILE__,array_column($caller,'file'),true))
                    throw new ErrorException($message,0,$level,$file,$line);
            }
            return $previous?$previous($level,$message,$file,$line):false;
        });
        try{
            if($manual)$this->SetBuffer('WidgetForce','1');
            $this->syncWidgetsOnce();
            if($manual&&$this->widgetRefreshReady()){
                $this->RefreshWidgetPanel();
                $this->UpdateFormField('WidgetNotice','caption','Synchronisierung angestoßen. Die Diagnoseliste wurde aktualisiert.');
            }
        }catch(Throwable $e){
            if(!self::widgetDetached($e))throw $e;
        }finally{
            restore_error_handler();
        }
    }

    private function syncWidgetsOnce():void
    {
        $enabled=$this->ReadPropertyBoolean('WidgetEnabled');
        // Only accelerated callbacks need to restore the normal periodic interval.
        if(!$enabled||$this->GetBuffer('WidgetDirty')==='1'||$this->GetBuffer('WidgetForce')==='1'){
            $this->SetBuffer('WidgetDirty','0');
            $this->SetTimerInterval('WidgetRefresh',$enabled?15*1000:0);
        }
        if(!$enabled){if($this->GetBuffer('WidgetForce')==='1'){$this->SetBuffer('WidgetForce','0');$this->widgetDiagnostic('widget_system_disabled');}return;}
        $lock='IAH.Widget.Sync.'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,100))return;
        try {
            $skill=trim($this->ReadPropertyString('WidgetSkillId'));
            $devices=$this->widgetRead('WidgetDevices');
            $delivery=$this->widgetRead('WidgetDelivery');
            $force=$this->GetBuffer('WidgetForce')==='1';
            $this->SetBuffer('WidgetForce','0');
            if(!$devices){if($force)$this->widgetDiagnostic('no_registered_echo');return;}
            if($force&&!array_filter($devices,static fn($d)=>!empty($d['approved'])&&($d['skill']??'')===$skill))$this->widgetDiagnostic('no_approved_echo');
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
                $code='credentials_missing';$success=false;$status=0;$curl=0;
                if($client!==''&&$secret!=='') {
                    if(($auth['key']??'')!==$authKey||(int)($auth['expires']??0)<=time()) {
                        $auth=IAHWidgetDataStore::token($client,$secret,$http)+['key'=>$authKey];
                        if(!$this->widgetRefreshReady()||!$this->ReadPropertyBoolean('WidgetEnabled'))return;
                        $this->SetBuffer('WidgetLwa',json_encode($auth,JSON_THROW_ON_ERROR));
                    }
                    $code='lwa_failed';$status=(int)($auth['http']??0);$curl=(int)($auth['curl']??0);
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
                        if(!$this->widgetRefreshReady()||!$this->ReadPropertyBoolean('WidgetEnabled'))return;
                        $status=(int)($res['status']??0);$curl=(int)($res['curl']??0);
                        $success=$status===200&&IAHWidgetManager::delivered($res['body'],$device['device']);
                        $code=$success?'zugestellt':($status===200?'Echo nicht erreicht':'HTTP '.$status);
                        if($status===401||$status===403){$auth=[];$this->SetBuffer('WidgetLwa','');}
                    }
                }
                $this->widgetDiagnostic($success?'delivery_success':($code==='lwa_failed'?'lwa_failed':($code==='credentials_missing'?'credentials_missing':'delivery_failed')),'','',$key,$status,$curl);
                $fail=$success?0:min(6,(int)($old['fail']??0)+1);
                $delivery[$key]=['code'=>$code,'hash'=>$success?$digest:'','sent'=>$success?time():($old['sent']??0),
                    'fail'=>$fail,'retryAt'=>$success?0:time()+min(5*60,15*(2**$fail))];
            }
            $this->widgetWrite('WidgetDelivery',array_intersect_key($delivery,$devices));
            if(method_exists($this,'SetValue'))$this->SetValue('WidgetDiagnosticReport',$this->GetWidgetDiagnostics());
            if($force)$this->RefreshWidgetPanel();
        } catch(Throwable $e){
            if(self::widgetDetached($e))throw $e;
            if($this->widgetRefreshReady())$this->widgetDiagnostic('sync_exception');
        }
        finally{IPS_SemaphoreLeave($lock);}
    }

    /** Only the existing verified Alexa endpoint may call this entry point.
     * Raw request identity never reaches a device action; the configured skill and approved Echo are checked again.
     */
    public function HandleWidgetEvent(string $json): string
    {
        $reply=static fn(array $r):string=>json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        if(strlen($json)>128*1024){$this->widgetDiagnostic('request_too_large');return '{}';}
        $lock='IAH.Widget.Registry.'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,1000)){$this->widgetDiagnostic('registry_busy');return '{}';}
        $type='';$kind='';$key='';$session=null;$trace=[];
        try {
            $env=json_decode($json,true,32,JSON_THROW_ON_ERROR);
            $e=(array)($env['request']??[]);$type=is_string($e['type']??null)?$e['type']:'';
            $session=is_string($env['session']['sessionId']??null)&&$env['session']['sessionId']!=='';
            $log=function(string $code)use(&$type,&$kind,&$key,&$session,&$trace):void{$this->widgetDiagnostic($code,$type,$kind,$key,0,0,$session,$trace);};
            $log('request_received');
            if(!$this->ReadPropertyBoolean('WidgetEnabled')){$log('widget_system_disabled');return '{}';}
            if(!IAHWidgetManager::isEvent($e)){$log('unsupported_event');return '{}';}
            $skill=trim($this->ReadPropertyString('WidgetSkillId'));
            if($skill===''){$log('skill_id_missing');return '{}';}
            $sys=(array)($env['context']['System']??[]);
            if(($sys['application']['applicationId']??null)!==$skill){$log('skill_id_mismatch');return '{}';}
            $identity=IAHWidgetManager::identity($env,$skill);
            if($identity===null){
                $device=$sys['device']['deviceId']??null;$user=$sys['user']['userId']??null;
                $log(!is_string($device)||$device===''?'device_id_missing':(!is_string($user)||$user===''?'user_id_missing':(!str_starts_with($device,'amzn1.ask.device.')?'device_id_invalid':'device_or_user_identity_invalid')));return '{}';
            }
            $key=$identity['key'];
            if(!IAHWidgetManager::requestFresh($e,time())){$log('timestamp_or_request_id_invalid');return '{}';}
            if(in_array($type,['Alexa.DataStore.PackageManager.InstallationError','Alexa.DataStore.DataStoreError','Alexa.Presentation.APL.RuntimeError'],true)){$log('alexa_reported_error');return '{}';}
            $args=$e['arguments']??[];
            $candidate=$type==='Alexa.Presentation.APL.UserEvent'&&is_array($args)?($args[1]??''):(IAHWidgetManager::PACKAGES[$e['payload']['packageId']??$e['packageId']??'']??'');
            if(!is_string($candidate)||!in_array($candidate,IAHWidgetManager::PACKAGES,true)){$log('widget_package_unknown');return '{}';}$kind=$candidate;
            $devices=$this->widgetRead('WidgetDevices');$d=$devices[$key]??null;
            $pair=$type==='Alexa.Presentation.APL.UserEvent'&&$args===['iahWidgetV1',$kind,'pair'];
            $register=$type==='Alexa.DataStore.PackageManager.UsagesInstalled'||$type==='Alexa.DataStore.PackageManager.UpdateRequest'
                ||($type==='Alexa.Presentation.APL.UserEvent'&&($args===['iahWidgetV1',$kind,'refresh']||$pair));
            if($register) {
                if(!$this->widgetEnabled($kind)){$log('widget_type_disabled');return '{}';}
                if($d===null) {
                    if(count($devices)>=12){$log('registry_limit');return '{}';}
                    $d=$identity+['label'=>'','approved'=>false,'packages'=>[]];
                }
                $d['packages']=array_values(array_unique(array_merge((array)$d['packages'],[$kind])));
                $d['seen']=time();$devices[$key]=$d;
                $this->widgetWrite('WidgetDevices',$devices);
                $this->SetBuffer('WidgetForce','1');$this->SetTimerInterval('WidgetRefresh',1000);
                $log(empty($d['approved'])?'registered_pending':'registered_approved');$this->RefreshWidgetPanel();
                return $pair&&$session?$reply(['pair'=>empty($d['approved'])?'pending':'approved']):'{}';
            }
            if($type==='Alexa.DataStore.PackageManager.UsagesRemoved'){
                if($d===null){$log('remove_unknown_echo');return '{}';}
                $d['packages']=array_values(array_diff((array)$d['packages'],[$kind]));
                if(!$d['packages'])unset($devices[$key]);else $devices[$key]=$d;
                $this->widgetWrite('WidgetDevices',$devices);$log('widget_removed');$this->RefreshWidgetPanel();return '{}';
            }
            if($type!=='Alexa.Presentation.APL.UserEvent'||!is_array($args)||!array_is_list($args)){$log('event_arguments_invalid');return '{}';}
            if($kind==='blinds'&&count($args)===6&&$args[2]==='rule'&&is_string($args[3])&&is_int($args[4])){
                $slot=IAHWidgetManager::slots()['WidgetRule_blinds_'.$args[3].'_'.$args[4]]??null;
                if($slot)$trace=['button'=>$slot[2].' · '.$slot[3],'route'=>'unverified'];
            }
            if($d===null){$log('echo_not_registered');return '{}';}
            if(empty($d['approved'])){$log('echo_not_approved');return '{}';}
            if(!in_array($kind,$d['packages'],true)||!$this->widgetEnabled($kind)){$log('package_not_enabled');return '{}';}
            if(!$this->ReadPropertyBoolean('WidgetAllowActions')){$log('actions_disabled');return '{}';}
            $recent=$this->widgetRead('WidgetRequests');
            $recent=array_filter($recent,static fn($t)=>is_int($t)&&time()-$t<=150);$rid=hash('sha256',$e['requestId']);
            if(isset($recent[$rid])){$log('duplicate_request');return '{}';}
            // A verified stop tap must not be suppressed just because a move
            // was tapped immediately before it. Repeated stop taps remain limited.
            $stopTap=$kind==='blinds'&&count($args)===6&&($args[2]??null)==='rule'&&($args[4]??null)===5&&in_array($args[3]??null,['EG','OG','ALL'],true)&&IAHWidgetManager::extendedBlindActionsAvailable();
            $browserFeedback=$kind==='general'&&count($args)===4;
            if($browserFeedback){
                $pending=$d['localPending']??[];
                if(!$session||($args[3]==='manual'&&$this->ReadPropertyBoolean('GeneralHideAlexa'))||!in_array($args[2],['tile','webfront'],true)||!in_array($args[3],['allowed','blocked','failed','manual'],true)
                    ||($pending['target']??null)!==$args[2]||($pending['until']??0)<time()
                    ||!is_string($e['token']??null)||($pending['token']??null)!==$e['token']
                    ||($args[3]==='failed'&&empty($pending['attempted']))||($pending['events']??0)>=12){
                    $log('browser_feedback_denied');return '{}';
                }
                $d['localPending']['events']=($pending['events']??0)+1;
            }
            if(!$browserFeedback&&time()-(int)($d[$stopTap?'lastStopAction':'lastAction']??0)<2){$log('rate_limited');return '{}';}
            if($stopTap)$d['lastStopAction']=time();
            $recent[$rid]=time();$this->widgetWrite('WidgetRequests',array_slice($recent,-200,null,true));
            $d['lastAction']=time();$d['seen']=time();$devices[$key]=$d;$this->widgetWrite('WidgetDevices',$devices);
            if($kind!=='general'){$this->SetBuffer('WidgetForce','1');$this->SetTimerInterval('WidgetRefresh',3*1000);}
            if($kind==='general'){
                if(!$session||(!$browserFeedback&&count($args)!==3)||!in_array($args[2],['home','webfront','tile'],true)
                    ||($args[2]==='tile'&&!$this->ReadPropertyBoolean('TileTestEnabled'))){
                    $log('general_navigation_denied');return '{}';
                }
                $target=$args[2];
                $mode=$this->ReadPropertyString('GeneralBrowserMode');
                $base=trim($this->ReadPropertyString('GeneralBrowserBase'));
                if($target!=='home'&&in_array($mode,['auto','local'],true)&&$base!==''){
                    $tile=$target==='tile';
                    $viewId=$this->ReadPropertyInteger($tile?'GeneralBrowserTileId':'GeneralBrowserWebId')
                        ?: $this->ReadPropertyInteger($tile?'TileTestVisualizationId':'WfcId');
                    $url=IAHWidgetBrowser::url($base,$target,$viewId);
                    if($url===null){
                        $log('browser_config_invalid');
                    }elseif(!$browserFeedback){
                        $token='iah-local-'.bin2hex(random_bytes(16));
                        $d['localPending']=['target'=>$target,'token'=>$token,'until'=>time()+120];
                        unset($d['screenTicket']);
                        $fast=$this->ReadPropertyBoolean('GeneralFastStart')&&($d['openUntil']??0)>time();
                        $d['localPending']['attempted']=$fast;
                        $fastUrl=$fast?$this->widgetLocalUrl($base,$url,$target,$viewId,$d):null;
                        $d['browserStatus']=$fast?'Schnellstart':'Prüfung läuft';
                        $devices[$key]=$d;$this->widgetWrite('WidgetDevices',$devices);
                        $log(($fast?'browser_fast_':'browser_probe_').$target);
                        return $reply(IAHWidgetBrowser::launch($target,$token,!$this->ReadPropertyBoolean('GeneralHideAlexa'),$fastUrl));
                    }else{
                        $state=$args[3];
                        $d['browserStatus']=match($state){'allowed'=>'erlaubt','blocked'=>'nicht verfügbar','failed'=>'Start fehlgeschlagen','manual'=>'Alexa gewählt'};
                        $d['localPending']['attempted']=$state==='allowed';
                        unset($d['screenTicket']);
                        if($state==='allowed'){
                            $d['openUntil']=time()+86400;
                            $url=$this->widgetLocalUrl($base,$url,$target,$viewId,$d);
                        }else unset($d['openUntil']);
                        $devices[$key]=$d;$this->widgetWrite('WidgetDevices',$devices);
                        $log('browser_'.$state.'_'.$target);
                        if($state==='allowed')return $reply(IAHWidgetBrowser::execute($e['token'],$target,$url,'Falls der Browser nicht startet, hier erneut wählen.'));
                        if($state!=='manual'&&$mode==='local')return $reply(IAHWidgetBrowser::execute($e['token'],$target,null,
                            $state==='blocked'?'Browser auf diesem Gerät gesperrt.':'Browserstart fehlgeschlagen.'));
                    }
                }
                unset($d['localPending'],$d['screenTicket']);$devices[$key]=$d;$this->widgetWrite('WidgetDevices',$devices);
                $log('general_open_'.$args[2]);
                return $reply(['navigation'=>$args[2]]);
            }
            if($kind==='music') {
                if(count($args)!==3||!in_array($args[2],['open','pause','resume','previous','next','stop'],true)){$log('music_command_invalid');return '{}';}
                $musicArgs=$args[2]==='open'?['GetHaus','hausmusik']:['iahHausmusik','control',$args[2]];
                $result=json_decode($this->HausmusikAplEvent($identity['musicKey'],$reply($musicArgs),'iah-hausmusik'),true);
                $log(is_array($result)?'music_request_processed':'music_response_invalid');
                return $reply(['music'=>is_array($result)?$result:[]]);
            }
            if(count($args)!==6||$args[2]!=='rule'||!is_string($args[3])||!in_array($args[4],[0,1,2,3,4,5],true)||!is_string($args[5])){$log('action_arguments_invalid');return '{}';}
            if($kind==='blinds'&&$args[4]>=3&&!IAHWidgetManager::extendedBlindActionsAvailable()){$log('widget_protocol_update_required');return '{}';}
            $property='WidgetRule_'.$kind.'_'.$args[3].'_'.$args[4];
            if($kind==='blinds'&&!IAHWidgetManager::blindFloorVisible($args[3])){$log('blind_floor_hidden');return '{}';}
            if(!isset(IAHWidgetManager::slots()[$property])){$log('action_slot_invalid');return '{}';}
            $ctx=$this->widgetContext();
            if(!is_array($ctx['catalog'])){$log('prod_catalog_unavailable');return '{}';}
            // Patami validates the signed floor/action/hash envelope.
            // Detail capability has a distinct server-generated hash; do not widen a floor rule.
            if($kind==='blinds'&&in_array($args[3],['OG','EG','ALL'],true)&&$this->ReadPropertyBoolean('WidgetBlindDetailActions')){
                $read=static function(int $id){try{return $id>0&&IPS_VariableExists($id)?GetValue($id):null;}catch(Throwable $e){return null;}};
                $detail=$this->widgetBlindDetails($ctx,$read)['commands'][$args[5]]??null;
                if($detail!==null){
                    if($detail['floor']!==$args[3]||$detail['index']!==$args[4]){$log('detail_scope_mismatch');return '{}';}
                    $trace=['button'=>$detail['label'].' · '.($detail['scene']==='run'?'Ausführen':IAHWidgetManager::ACTIONS['blinds'][$args[4]]),
                        'route'=>!empty($detail['officeKey'])?'office':'detail','target'=>$detail['group'],'command'=>$detail['scene'],'controller'=>$detail['instance']];
                    if(!empty($detail['officeKey'])){
                        $ok=function_exists('IJS_OfficeWidgetKey')&&IJS_OfficeWidgetKey($detail['instance'],$detail['group'],$detail['scene']);
                        $log($ok?'office_key_requested':'office_key_rejected');return '{}';
                    }
                    $ok=str_ends_with(IJS_ExecuteScene($detail['instance'],$detail['group'],$detail['scene']),'Aufträge vorgemerkt (noch nicht bestätigt).');
                    $log($ok?'controller_detail_accepted':'controller_detail_rejected');return '{}';
                }
            }
            if($this->widgetUsesController($property)){
                $trace['route']='controller';
                $reason=null;$native=$this->widgetNativeBinding($property,$ctx,$reason);
                if($native===null){$log($reason??'controller_not_ready');return '{}';}
                if(!hash_equals($native['hash'],$args[5])){$log('action_hash_mismatch');return '{}';}
                $trace+=['target'=>$native['group'],'command'=>$native['scene'],'controller'=>$native['instance']];
                // The module itself revalidates all current safety conditions immediately before writing.
                if($native['mode'])$ok=IHM_SetMode($native['instance'],$native['scene'])===true;
                else $ok=str_ends_with(IJS_ExecuteScene($native['instance'],$native['group'],$native['scene']),'Aufträge vorgemerkt (noch nicht bestätigt).');
                $log($ok?'controller_command_accepted':'controller_command_rejected');return '{}';
            }
            if(!is_array($ctx['rules'])){$log('prod_rules_unavailable');return '{}';}
            $r=IAHWidgetManager::rule($ctx['rules'],$this->ReadPropertyString($property));
            if($r===null){$log('rule_not_confirmed_or_missing');return '{}';}
            if(!hash_equals($r['hash'],$args[5])){$log('action_hash_mismatch');return '{}';}
            if($kind==='blinds')$trace+=['target'=>$r['key'],'command'=>'voice_rule'];
            if($kind==='blinds')$trace['route']='legacy';
            $result=IAHVoiceRuleEngine::run($ctx['rules'],$ctx['catalog'],$r['alias'],[
                'forbiddenScriptIds'=>$this->voiceRuleForbiddenScripts($ctx['ids'],$ctx['catalogId']),
                'recordAction'=>function(int $id,mixed $value):void{$this->RecordAlexaVariableAction($id,'Widget','RequestAction',json_encode($value,JSON_THROW_ON_ERROR));}]);
            $log(!empty($result['ok'])?'rule_action_accepted':'rule_action_rejected_or_partial');return '{}';
        } catch(Throwable $error) {$this->widgetDiagnostic('event_exception',$type,$kind,$key,0,0,$session,$trace);return '{}';}
        finally{IPS_SemaphoreLeave($lock);}
    }
}
