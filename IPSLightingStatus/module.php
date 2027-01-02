<?php
declare(strict_types=1);
require_once __DIR__."/../libs/Stability131.php";
require_once __DIR__.'/../libs/LightingMigration104.php';
require_once __DIR__.'/../libs/FormRefresh.php';
require_once __DIR__.'/../libs/LightingStatusPublisher.php';
require_once __DIR__.'/../libs/SmartLightingStatus.php';
require_once __DIR__.'/../libs/LightingReview109.php';
require_once __DIR__.'/../libs/LightingOverview112.php';
require_once __DIR__.'/../libs/LegacyLight112.php';
require_once __DIR__.'/../libs/LightCleanup113.php';
require_once __DIR__.'/../libs/OfficeDim113.php';
require_once __DIR__.'/../libs/OfficeFeedback114.php';
require_once __DIR__.'/../libs/TimeSync116.php';
require_once __DIR__.'/../libs/WledOff136.php';

final class ILSInterfaceUnavailable extends RuntimeException {}

class IPSLightingStatus extends IPSModule
{
    use IAHFormRefresh;
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyBoolean('Active',false);
        $this->RegisterPropertyInteger('WledBedroomSupply',59*1000+968);
        $this->RegisterPropertyInteger('WledHallSupply',0);
        $this->RegisterPropertyBoolean('PublishKNX',false);
        $this->RegisterPropertyBoolean('PublishOfficeFeedback114',false);
        $this->RegisterPropertyBoolean('SyncSmartOff117',true);
        $this->RegisterAttributeString('SmartOff117State','{}');
        $this->RegisterPropertyInteger('WledOffWait136',500);
        $this->RegisterAttributeString('WledOff136History','[]');
        $this->RegisterAttributeString('OfficeFeedback114State','{}');
        $this->RegisterPropertyInteger('Interval',2);
        $this->RegisterAttributeString('LastSent','{}');
        $this->RegisterAttributeString('Cleanup113','{}');
        $this->RegisterAttributeString('LightScripts113','[]');
        $this->RegisterAttributeString('SmartVariables','{}');
        $this->RegisterVariableString('WledHallStatus','OG Gang WLED – Lichtstatus (E/F)','',2);
        foreach(IAHLightingOverview112::PAIRS as $key=>$p)$this->RegisterPropertyBoolean($key,false);
        $this->RegisterPropertyBoolean('ConfirmLivingHueGroup112',false);
        $this->RegisterPropertyBoolean('ConfirmLivingHueAllOnRelay122',false);
        $this->RegisterVariableInteger('OfficeDim113','Büro Deckenlicht alle – berechneter Dimmwert','~Intensity.100',8);
        $this->RegisterVariableBoolean('OfficeDimKnown113','Büro Dimmwert bekannt','',9);
        $this->EnableAction('OfficeDim113');
        $this->RegisterVariableString('HouseLightSummary','Licht – Ganzes Haus','',3);
        $this->RegisterVariableString('HouseLightList','Licht – eingeschaltete Lichtkreise','',4);
        $this->RegisterVariableInteger('HouseLightCount','Licht – Anzahl eingeschaltet','',5);
        $this->RegisterVariableInteger('HouseLightUnknown','Licht – Anzahl unbekannt','',6);
        $this->RegisterVariableString('HouseLightTable','Licht – Statusliste','~HTMLBox',7);
        $this->RegisterVariableString('Summary','Status Zusammenfassung','',0);
        $this->RegisterVariableString('Report','Status JSON','',1);
        $this->RegisterTimer('OfficeFast116',0,'ILS_OfficeFast116($_IPS["TARGET"]);');
        $this->RegisterTimer('SmartOff117',0,'ILS_SmartOffTick117($_IPS["TARGET"]);');
        $this->RegisterTimer('Status',0,'ILS_Tick($_IPS["TARGET"]);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $active=$this->ReadPropertyBoolean('Active');
        $this->publishHallText('Unbekannt');
        $this->publishOverview112([]);
        $this->SetValue('OfficeDimKnown113',false);
        $this->WriteAttributeString('OfficeFeedback114State','{}');
        $this->SetBuffer('OfficeDirty116','0');
        $this->SetTimerInterval('OfficeFast116',0);
        $this->SetTimerInterval('SmartOff117',0);
        $this->SetBuffer('SmartOffRules117','{}');
        foreach($this->officeSources116() as $source){
            $this->UnregisterMessage($source,VM_UPDATE);
            if($this->officeEnabled116()&&IPS_VariableExists($source))$this->RegisterMessage($source,VM_UPDATE);
        }
        if($this->officeEnabled116())$this->scheduleOffice116();
        $this->SetTimerInterval('Status',$active?max(1,min(30,$this->ReadPropertyInteger('Interval')))*1000:0);
        if(!$active) { $this->WriteAttributeString('LastSent','{}'); $this->invalidateSmartMirrors(); $this->SetValue('Report','{}'); $this->publishHallText('Unbekannt'); $this->SetValue('Summary','Statusberechnung deaktiviert. Keine Ausgaben.'); }
    }

    private function updateMirror(int $id,bool $value): bool
    {
        $old=IAHLightingCatalog::value($id);
        if(IAHLightingCatalog::initialized($old)&&($old['value']??null)===$value)return false;
        $ident=(string)(IPS_GetObject($id)['ObjectIdent']??'');
        if(!str_starts_with($ident,'SmartLight_')||IPS_GetParent($id)!==$this->InstanceID)throw new RuntimeException('Fremde Variable ist kein Status-Spiegel.');
        $this->SetValue($ident,$value);
        return true;
    }

    /** Never claim a last retained Boolean is confirmed when the publisher is stopped. */
    private function invalidateSmartMirrors(): void
    {
        $old=$this->statusData('SmartVariables');
        if(!$old)return;
        try {
            $blocked=[];
            foreach(IPS_GetEventList() as $eventId){
                $event=IPS_GetEvent($eventId);
                if(!empty($event['EventActive'])){
                    $blocked[(int)($event['TriggerVariableID']??0)]=true;
                    $blocked[IPS_GetParent($eventId)]=true;
                }
            }
            foreach($old as $entry){
                $id=(int)($entry['known']??0);
                if($id<=0||isset($blocked[$id])||!IPS_VariableExists($id)||IPS_GetParent($id)!==$this->InstanceID)continue;
                $meta=IPS_GetVariable($id);
                if(($meta['VariableType']??-1)===0&&(int)($meta['VariableAction']??-1)===0&&in_array((int)($meta['VariableCustomAction']??-1),[0,1],true))
                    $this->updateMirror($id,false);
            }
        }catch(ILSInterfaceUnavailable $e){throw $e;}catch(Throwable $e){$this->SendDebug('Smart status','Status bekannt konnte nicht invalidiert werden: '.$e->getMessage(),0);}
    }

    private function statusData(string $name): array
    {
        $raw=$this->ReadAttributeString($name);
        if(!is_string($raw))throw new ILSInterfaceUnavailable();
        return json_decode($raw,true)?:[];
    }

    public function Tick(): void
    {
        IAHStability131::guard("ILSTick131.".$this->InstanceID,fn()=> $this->TickOnce131());
    }

    private function TickOnce131():void
    {
        // A module reload can detach the instance during an already running timer.
        $previous=null;
        $previous=set_error_handler(static function($level,$message,$file,$line)use(&$previous){
            if($level===E_WARNING&&str_contains($message,'InstanceInterface is not available')){
                throw new ILSInterfaceUnavailable();
            }
            return $previous?$previous($level,$message,$file,$line):false;
        });
        try{
            $this->publishStatus();
        }catch(ILSInterfaceUnavailable $e){
            // Preserve the last report and mirrors. The next regular tick retries.
            return;
        }finally{
            restore_error_handler();
        }
    }

    private function officeSources116():array
    {
        return array_merge(IAHOfficeFeedback114::SOURCE_IDS,[13*1000+73,29*1000+962,33*1000+326]);
    }

    private function officeEnabled116():bool
    {
        return $this->ReadPropertyBoolean('Active')&&$this->ReadPropertyBoolean('PublishKNX')&&$this->ReadPropertyBoolean('PublishOfficeFeedback114');
    }

    private function scheduleOffice116(bool $dirty=true):void
    {
        if($dirty)$this->SetBuffer('OfficeDirty116',(string)microtime(true));
        $this->SetTimerInterval('OfficeFast116',250);
    }

    public function MessageSink($TimeStamp,$SenderID,$Message,$Data)
    {
        parent::MessageSink($TimeStamp,$SenderID,$Message,$Data);
        if((int)$Message===VM_UPDATE&&in_array((int)$SenderID,$this->officeSources116(),true)&&$this->officeEnabled116()&&!empty($Data[1]))
            $this->scheduleOffice116();
    }

    public function OfficeFast116():void
    {
        IAHStability131::guard("ILSOfficeFast116131.".$this->InstanceID,fn()=> $this->OfficeFast116Once131());
    }

    private function OfficeFast116Once131():void
    {
        $previous=null;
        $previous=set_error_handler(static function($level,$message,$file,$line)use(&$previous){
            if($level===E_WARNING&&str_contains($message,'InstanceInterface is not available'))throw new ILSInterfaceUnavailable();
            return $previous?$previous($level,$message,$file,$line):false;
        });
        try{
            if(!$this->officeEnabled116()){$this->SetTimerInterval('OfficeFast116',0);return;}
            if(microtime(true)-(float)$this->GetBuffer('OfficeDirty116')<0.18)return;
            if(!IPS_SemaphoreEnter('IAHLightingStatusPublisher',0))return;
            try{
                $started=microtime(true);
                $this->SetTimerInterval('OfficeFast116',0);
                if(count(array_filter(IPS_GetInstanceListByModuleID('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}'),static fn($id)=>IPS_GetProperty($id,'Active')))!==1)return;
                [$catalog]=IAHLightingCatalog::read(IAHLightingCatalog::resolve(0));
                $rows=IAHLightingCatalog::rows($catalog);$triggers=[];
                foreach(IPS_GetEventList() as $eventId){
                    $e=IPS_GetEvent($eventId);
                    if(!empty($e['EventActive'])){$triggers[(int)($e['TriggerVariableID']??0)]=true;$triggers[IPS_GetParent($eventId)]=true;}
                }
                foreach($rows as $row){
                    if((int)($row['rule']['statusOutputId']??0)!==IAHOfficeFeedback114::SWITCH_ID)continue;
                    $target=IAHLightingStatusPublisher::target($row,$rows,$triggers);
                    $status=IAHLightingCatalog::status($row,[IAHLightingCatalog::class,'value']);
                    $snapshot=IAHOfficeFeedback114::snapshot($target,$status,$triggers,$this->GetIDForIdent('OfficeDim113'));
                    if(empty($snapshot['available']))return;
                    $state=$this->statusData('OfficeFeedback114State');
                    $q=IAHOfficeFeedback114::queueFast($snapshot,$state,microtime(true));
                    if((float)$this->GetBuffer('OfficeDirty116')>$started){$this->scheduleOffice116(false);return;}
                    $state=$q['state'];$step=$q['step'];
                    if($step===null)return;
                    $state=IAHOfficeFeedback114::started($state,$step,time());
                    $state['last'][$step]['preciseAt']=microtime(true);
                    $this->WriteAttributeString('OfficeFeedback114State',IAHLightingCatalog::json($state));
                    try{
                        if($step==='dim')IAHOfficeFeedback114::sendDim($snapshot['dim']);
                        else {
                            IAHLightingStatusPublisher::send($target,$snapshot['switch']);
                            $last=$this->statusData('LastSent');$ref=$row['ref'];
                            $last[$ref]=IAHLightingStatusPublisher::started($target,$snapshot['switch'],$last[$ref]??[],time());
                            $last[$ref]['ok']=true;$last[$ref]['failures']=0;
                            $this->WriteAttributeString('LastSent',IAHLightingCatalog::json($last));
                        }
                        $state=IAHOfficeFeedback114::completed($state,$step);unset($state['error']);
                    }catch(ILSInterfaceUnavailable $e){throw $e;}
                    catch(Throwable $e){$state['error']=$e->getMessage();}
                    $this->WriteAttributeString('OfficeFeedback114State',IAHLightingCatalog::json($state));
                    $this->updateOfficeDim113($triggers);
                    if(($state['step']??'')!=='done'&&empty($state['error']))$this->scheduleOffice116(false);
                    return;
                }
            }finally{IPS_SemaphoreLeave('IAHLightingStatusPublisher');}
        }catch(ILSInterfaceUnavailable $e){return;}
        catch(Throwable $e){$this->SendDebug('Büro Status',$e->getMessage(),0);}
        finally{restore_error_handler();}
    }

    private function smartOffEnabled117():bool
    {
        return $this->ReadPropertyBoolean('Active')&&$this->ReadPropertyBoolean('SyncSmartOff117');
    }

    private function smartOffRules117(?array $rows=null):array
    {
        if($rows===null){
            [$catalog]=IAHLightingCatalog::read(IAHLightingCatalog::resolve(0));
            $rows=IAHLightingCatalog::rows($catalog);
        }
        $confirmed=[];foreach(IAHLightingOverview112::PAIRS as $key=>$p)$confirmed[$key]=$this->ReadPropertyBoolean($key);
        return IAHSmartOff117::rules($rows,$confirmed);
    }

    private function smartOffSingle117():bool
    {
        $count=0;
        foreach(IPS_GetInstanceListByModuleID('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}') as $i)
            if(IPS_GetProperty($i,'Active'))$count++;
        return $count===1;
    }

    private function smartOffBadReady117(array $rule,int $now):bool
    {
        return empty($rule['bad'])||IAHSmartOff117::badReady([IAHSmartOff117::class,'guardRead'],$now);
    }

    private function smartOffNeeds117(array $r,array $state,int $now):bool
    {
        $read=[IAHLightingCatalog::class,'value'];
        $v=$read($r['native']);
        if(!IAHSmartOff117::known($v,$now)||$v['value']!==true||!IAHSmartOff117::allOff($r['sources'],$read,$now)||
            !$this->smartOffBadReady117($r,$now))return false;
        // Let the confirmed kitchen group go first; individual lamp correction is a bounded fallback.
        if(isset($r['groupNative'])){
            $g=$read($r['groupNative']);$groupLast=$state[$r['groupNative']]??[];
            if(($g['value']??null)===true&&(($groupLast['cycle']??'')!==IAHSmartOff117::cycle($r,$read)||
                (int)($groupLast['attempts']??0)<2))return false;
        }
        return IAHSmartOff117::eligible($state[$r['native']]??[],IAHSmartOff117::cycle($r,$read),$now);
    }

    /** A lightweight report on the existing status cycle; network writes occur only in the separate worker. */
    private function smartOffReport117(array $rows,string $hash):array
    {
        // Only metadata is cached. All KNX/native values and send-time topology are live.
        $cached=json_decode($this->GetBuffer('SmartOffRules117'),true)?:[];
        if(($cached['hash']??'')!==$hash||time()-(int)($cached['at']??0)>=15){
            $cached=['hash'=>$hash,'at'=>time(),'rules'=>$this->smartOffRules117($rows)];
            $this->SetBuffer('SmartOffRules117',IAHLightingCatalog::json($cached));
        }
        $rules=$cached['rules'];$state=$this->statusData('SmartOff117State');$now=time();$read=[IAHLightingCatalog::class,'value'];$items=[];
        $enabled=$this->smartOffEnabled117();$pending=false;
        foreach($rules as $id=>$r){
            $native=$read($id);$off=IAHSmartOff117::allOff($r['sources'],$read,$now);
            $need=$enabled&&$this->smartOffNeeds117($r,$state,$now);$pending=$pending||$need;
            $values=[];foreach($r['sources'] as $source=>$ga){$v=$read($source);$values[]=IAHSmartOff117::known($v,$now)?($v['value']?'EIN':'AUS'):'Unbekannt';}
            $items[]=['name'=>$r['name'],'ga'=>implode(' + ',array_values($r['sources'])),'power'=>implode(' / ',$values),
                'native'=>IAHSmartOff117::known($native,$now)?($native['value']?'EIN':'AUS'):'Unbekannt',
                'result'=>!$enabled?'Deaktiviert':(!$off?'Keine AUS-Korrektur':(!$this->smartOffBadReady117($r,$now)?'Bad: Schutz / Ruhezeit':(($native['value']??null)===false?'Nativ AUS':($need?'AUS vorgemerkt':'AUS ausstehend / Wiederholung begrenzt')))),
                'last'=>$state[$id]['result']??'','at'=>$state[$id]['at']??0];
        }
        foreach(IAHSmartOff117::independentGroups() as [$name,$instance,$native,$instanceName,$result]){
            if(isset($rules[$native]))continue;
            $valid=IAHSmartOff117::nativeValid(['instance'=>$instance,'native'=>$native,'name'=>$instanceName,'module'=>'HUE Grouped Light','ident'=>'on']);
            $v=$valid?$read($native):[];
            $items[]=['name'=>$name,'ga'=>'—','power'=>'—','native'=>IAHSmartOff117::known($v,$now)?($v['value']?'EIN':'AUS'):'Unbekannt','result'=>$result,'last'=>'','at'=>0];
        }
        if($pending)$this->SetTimerInterval('SmartOff117',250);
        return ['enabled'=>$enabled,'items'=>$items,'pending'=>$pending,'preOff136'=>$this->statusData('WledOff136History')];
    }

    /** Native OFF after confirmed power-off; never switch supply back on to repair the app. */
    public function SmartOffTick117():void
    {
        IAHStability131::guard("ILSSmartOffTick117131.".$this->InstanceID,fn()=> $this->SmartOffTick117Once131());
    }

    private function SmartOffTick117Once131():void
    {
        $previous=null;
        $previous=set_error_handler(static function($level,$message,$file,$line)use(&$previous){
            if($level===E_WARNING&&str_contains($message,'InstanceInterface is not available'))throw new ILSInterfaceUnavailable();
            return $previous?$previous($level,$message,$file,$line):false;
        });
        try{
            $this->SetTimerInterval('SmartOff117',0);
            if(!$this->smartOffEnabled117()||!$this->smartOffSingle117()||!IPS_SemaphoreEnter('IAHSmartOff117',0))return;
            try{
                $state=$this->statusData('SmartOff117State');
                foreach($this->smartOffRules117() as $r){
                    if(!$this->smartOffNeeds117($r,$state,time()))continue;
                    if($this->smartOffSend117($r,$state,[],'KNX-Rückmeldung'))break; // No burst of bridge actions; regular status cycle schedules the next.
                }
            }finally{IPS_SemaphoreLeave('IAHSmartOff117');}
        }catch(ILSInterfaceUnavailable $e){return;}
        catch(Throwable $e){$this->SendDebug('SmartOff117',$e->getMessage(),0);}
        finally{restore_error_handler();}
    }

    /** Called only before an already authorized central OFF command.
     * A bounded WLED feedback observation may precede the original OFF; no power-ON action. */
    public function BeforeSmartPowerOff117(int $command):void
    {
        if(!in_array($command,[48*1000+901,53*1000+419,56*1000+705,16*1000+998,22*1000+660,56*1000+533,
            51*1000+727,29*1000+546,56*1000+807,34*1000+411,22*1000+33,33*1000+392,59*1000+572],true)||
            !$this->smartOffEnabled117()||!$this->smartOffSingle117()||!IPS_SemaphoreEnter('IAHSmartOff117',0))return;
        try{
            $state=$this->statusData('SmartOff117State');
            foreach($this->smartOffRules117() as $r){
                if(!isset($r['commands'][$command]))continue;
                [$ga,$covered]=$r['commands'][$command];
                if(!IAHSmartOff117::commandSafe($command,$ga))continue;
                if(!$this->smartOffSend117($r,$state,$covered,'Vor KNX-AUS',$command)&&!empty($r['preOff136']))
                    $this->recordWledOff136($r,$command,['result'=>'Keine native Aktion (Schutz, Rückmeldung, Sperre oder Wiederholungsgrenze)','waitMs'=>0]);
            }
        }finally{IPS_SemaphoreLeave('IAHSmartOff117');}
    }

    private function recordWledOff136(array $r,int $command,array $detail):void
    {
        $history=$this->statusData('WledOff136History');
        array_unshift($history,['at'=>time(),'time'=>date('d.m. H:i:s'),'name'=>$r['name'],'command'=>$command,'native'=>$r['native'],'knx'=>'Ursprünglicher AUS-Aufruf folgt im Aufrufer (nicht bestätigt)']+$detail);
        $this->WriteAttributeString('WledOff136History',IAHLightingCatalog::json(array_slice($history,0,20)));
    }

    private function smartOffSend117(array $r,array &$state,array $covered,string $route,int $command=0):bool
    {
        $locks=[];$read=[IAHLightingCatalog::class,'value'];$id=$r['native'];
        try{
            if(!empty($r['bad']))foreach(['OGBadV19AppSync','ZentraleSzenensteuerung','KuecheAllgemeinSteuerung','WLEDFarbsteuerung'] as $lock){
                if(!IPS_SemaphoreEnter($lock,0))return false;
                $locks[]=$lock;
            }
            $now=time();$v=$read($id);
            if(!IAHSmartOff117::known($v,$now)||$v['value']!==true||!IAHSmartOff117::allOff($r['sources'],$read,$now,$covered)||
                !$this->smartOffEnabled117()||!$this->smartOffBadReady117($r,$now))return false;
            $cycle=IAHSmartOff117::cycle($r,$read);$last=$state[$id]??[];
            if(!IAHSmartOff117::eligible($last,$cycle,$now))return false;
            $state[$id]=['cycle'=>$cycle,'at'=>$now,'attempts'=>($last['cycle']??'')===$cycle?1+(int)($last['attempts']??0):1,
                'result'=>$route.': AUS angefordert (nicht bestätigt)'];
            $this->WriteAttributeString('SmartOff117State',IAHLightingCatalog::json($state));
            $preOff=$command>0&&!empty($r['preOff136']);
            $observe=$preOff&&IAHWledOff136::powered($r,$covered,$read,$now);
            $detail=['nativeBefore'=>$v,'waitMs'=>0,'result'=>'Versorgung nicht als EIN bestätigt: keine Wartezeit'];
            try{
                $requestedAt=time();
                IAHSmartOff117::send($r);
                if($observe){
                    $detail=IAHWledOff136::wait($this->ReadPropertyInteger('WledOffWait136'),$v,$requestedAt,fn()=>$read($id),
                        fn()=>IAHWledOff136::powered($r,$covered,$read,time()))+$detail;
                    $state[$id]['result']=$route.': '.$detail['result'];
                }
            }catch(Throwable $e){
                $state[$id]['result']=$route.': '.$e->getMessage();
                $detail['result']='Native Aktion oder Rückmeldeprüfung fehlgeschlagen';
            }
            if($preOff)$this->recordWledOff136($r,$command,$detail);
            $this->WriteAttributeString('SmartOff117State',IAHLightingCatalog::json($state));
            return true;
        }finally{foreach(array_reverse($locks) as $lock)IPS_SemaphoreLeave($lock);}
    }

    private function publishStatus(): void
    {
        if(!$this->ReadPropertyBoolean('Active'))return;
        if(!IPS_SemaphoreEnter('IAHLightingStatusPublisher',500))return;
        try {
            $last=$this->statusData('LastSent');
            $oldVariables=$this->statusData('SmartVariables');
            // Exactly one active publisher and the uniquely resolved PROD catalog, never EDIT.
            $count=0;
            foreach(IPS_GetInstanceListByModuleID('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}') as $id)
                if(IPS_GetProperty($id,'Active'))$count++;
            if($count!==1)throw new RuntimeException('Genau eine aktive Lichtstatus-Instanz erforderlich.');
            $id=IAHLightingCatalog::resolve(0);
            [$catalog,$hash]=IAHLightingCatalog::read($id);
            $rows=IAHLightingCatalog::rows($catalog);$triggers=[];
            foreach(IPS_GetEventList() as $eventId) {
                $event=IPS_GetEvent($eventId);
                if(!empty($event['EventActive'])) {
                    if(!empty($event['TriggerVariableID']))$triggers[(int)$event['TriggerVariableID']]=true;
                    $parent=IPS_GetParent($eventId);
                    if(IPS_VariableExists($parent))$triggers[$parent]=true;
                }
            }
            $next=[];$items=[];$writes=0;$local=0;$busBudget=1;
            $publish=$this->ReadPropertyBoolean('PublishKNX');
            $officeFeedback=['available'=>false,'reason'=>'Büro-Rückmeldung nicht freigegeben oder nicht im PROD gefunden'];
            foreach($rows as $ref=>$row) {
                if(empty($row['rule']['statusOutputId']))continue;
                $item=['room'=>$row['roomLabel'],'title'=>$row['title'],'status'=>IAHLightingCatalog::status($row,[IAHLightingCatalog::class,'value'])];
                try {
                    $target=IAHLightingStatusPublisher::target($row,$rows,$triggers);
                    $item['target']=$target;
                    $value=IAHLightingStatusPublisher::value($item['status']);
                    if($value===null)throw new RuntimeException('Keine eindeutige Statusquelle; Ausgabe bleibt unverändert.');
                    $sent=$last[$ref]??[];
                    $paired=false;
                    if($target['id']===IAHOfficeFeedback114::SWITCH_ID){
                        try{$officeFeedback=IAHOfficeFeedback114::snapshot($target,$item['status'],$triggers,$this->GetIDForIdent('OfficeDim113'));}
                        catch(ILSInterfaceUnavailable $e){throw $e;}
                        catch(Throwable $e){$officeFeedback=['available'=>false,'reason'=>'Büro-Dimmrückmeldung nicht prüfbar: '.$e->getMessage()];}
                        $officeFeedback['enabled']=$publish&&$this->ReadPropertyBoolean('PublishOfficeFeedback114');
                        if($officeFeedback['enabled']&&!empty($officeFeedback['available'])){
                            $paired=true;
                            $state=$this->statusData('OfficeFeedback114State');
                            $q=IAHOfficeFeedback114::queueFast($officeFeedback,$state,microtime(true));
                            $next[$ref]=$sent;
                            if($q['step']!==null)$this->scheduleOffice116(false);
                            // Keep binary feedback available if the dim telegram fails.
                            if(($state['step']??'')==='dim'&&!empty($state['error'])&&$q['step']===null)$paired=false;
                            $officeFeedback['sequence']=$state;
                            $officeFeedback['actualDim']=GetValue(IAHOfficeDim113::COMMAND);
                            $officeFeedback['actualSwitch']=GetValue(IAHOfficeFeedback114::SWITCH_ID);
                            $item['knx']=($state['step']??'')==='done'?'Status gesendet':'Büro: Dimmwert → Schaltstatus ausstehend';
                        }
                    }
                    if(!$paired&&$publish&&$target['ga']!=='') {
                        if($busBudget>0&&IAHLightingStatusPublisher::shouldSend($target,$value,$sent,time(),true)) {
                            // Persist failed/attempted send first, so repeated failures are rate limited even on an exception.
                            $busBudget--;
                            $next[$ref]=IAHLightingStatusPublisher::started($target,$value,$sent,time());
                            $this->WriteAttributeString('LastSent',IAHLightingCatalog::json(array_replace($last,$next)));
                            IAHLightingStatusPublisher::send($target,$value);
                            if($target['id']===IAHOfficeFeedback114::SWITCH_ID){
                                $officeState=$this->statusData('OfficeFeedback114State');
                                if(($officeState['step']??'')==='done'&&str_starts_with((string)($officeState['key']??''),$value?'0:':'1:'))
                                    $this->WriteAttributeString('OfficeFeedback114State','{}');
                            }
                            $next[$ref]['ok']=true;$next[$ref]['failures']=0;$writes++;
                            $this->WriteAttributeString('LastSent',IAHLightingCatalog::json(array_replace($last,$next)));
                        } else $next[$ref]=$sent;
                        $item['knx']=!empty($next[$ref]['ok'])&&($next[$ref]['value']??null)===$value?'Status gesendet':'Wartet / Wiederholung begrenzt';
                    } elseif(!$paired) $item['knx']=$target['ga']===''?'Nur lokal':'Vorschau – KNX deaktiviert';
                    // Never write a KNX instance's read-only status variable directly, even after publication.
                    // Only the owning KNX module updates its cache via the explicit status action.
                    if(IAHLightingStatusPublisher::updateLocal($target,$value))$local++;
                    $item['actual']=IAHLightingCatalog::value($target['id']);
                    $item['result']=$target['ga']!==''?(!$publish?'Vorschau (keine Änderung der KNX-Variable)':($item['knx']==='Status gesendet'?'OK':'Ausstehend')):'OK';
                } catch(ILSInterfaceUnavailable $e){throw $e;}catch(Throwable $e) {
                    if(!isset($next[$ref])&&isset($last[$ref]))$next[$ref]=$last[$ref];
                    $item['result']=$e->getMessage();
                }
                $items[]=$item;
            }
            $smart=IAHSmartLightingStatus::evaluate($rows,[IAHLightingCatalog::class,'value'],time());
            $smartItems=[];$activeVariables=[];
            $children=[];
            foreach(($smart['items']||$oldVariables)?IPS_GetChildrenIDs($this->InstanceID):[] as $child) $children[(string)(IPS_GetObject($child)['ObjectIdent']??'')]=$child;
            foreach($smart['items'] as $ref=>$state){
                $row=$rows[$ref];$item=['ref'=>$ref,'room'=>$row['roomLabel'],'title'=>$row['title'],'status'=>$state,'result'=>'Nur Status, keine Schaltung'];
                $ident='SmartLight_'.substr($ref,0,32);$knownIdent=$ident.'_Known';
                try {
                    // These are module-owned, actionless Boolean mirrors, never native Hue/WLED variables.
                    foreach([$ident=>$row['roomLabel'].' / '.$row['title'].' – Licht EIN',$knownIdent=>$row['roomLabel'].' / '.$row['title'].' – Status bekannt'] as $key=>$name){
                        if(!isset($children[$key])){$this->RegisterVariableBoolean($key,$name,'',10);$children[$key]=$this->GetIDForIdent($key);}
                        $variable=$children[$key];
                        if(!IPS_VariableExists($variable)||(IPS_GetVariable($variable)['VariableType']??-1)!==0||isset($triggers[$variable]))
                            throw new RuntimeException('Status-Spiegel mit aktivem Ereignis oder falschem Typ; keine Ausgabe.');
                        $m=IPS_GetVariable($variable);
                        if((int)($m['VariableAction']??0)!==0||!in_array((int)($m['VariableCustomAction']??0),[0,1],true))throw new RuntimeException('Status-Spiegel mit Aktion; keine Ausgabe.');
                    }
                    $activeVariables[$ref]=['value'=>$children[$ident],'known'=>$children[$knownIdent]];
                    $item['mirror']=$activeVariables[$ref];
                    $value=$state['value']??null;$known=is_bool($value)&&!empty($state['available']);
                    if($known&&$this->updateMirror($children[$ident],$value))$local++;
                    if($this->updateMirror($children[$knownIdent],$known))$local++;
                    if(!empty($row['rule']['smartStatusOutputId'])){
                        $target=IAHLightingStatusPublisher::smartTarget($row,$rows,$triggers,$smart['items']);$item['target']=$target;
                        if(!$known)throw new RuntimeException('Lichtstatus unbekannt; Ausgabe bleibt unverändert.');
                        if($target['ga']===''){
                            if(IAHLightingStatusPublisher::updateLocal($target,$value))$local++;
                            $item['knx']='Nur lokal';
                        }elseif(($state['quality']??'')!=='derived_feedback')$item['knx']='Keine ausreichend bestätigte Rückmeldung für KNX';
                        elseif(!$publish)$item['knx']='Vorschau – KNX deaktiviert';
                        else{
                            $key='smart:'.$ref;$sent=$last[$key]??[];
                            if($busBudget>0&&IAHLightingStatusPublisher::shouldSend($target,$value,$sent,time(),true)){
                                $busBudget--;
                                $next[$key]=IAHLightingStatusPublisher::started($target,$value,$sent,time());
                                $this->WriteAttributeString('LastSent',IAHLightingCatalog::json(array_replace($last,$next)));
                                IAHLightingStatusPublisher::send($target,$value);
                                $next[$key]['ok']=true;$next[$key]['failures']=0;$writes++;
                                $this->WriteAttributeString('LastSent',IAHLightingCatalog::json(array_replace($last,$next)));
                            }else $next[$key]=$sent;
                            $item['knx']=!empty($next[$key]['ok'])&&($next[$key]['value']??null)===$value?'Status gesendet':'Wartet / Wiederholung begrenzt';
                        }
                    }
                }catch(ILSInterfaceUnavailable $e){throw $e;}catch(Throwable $e){$item['result']=$e->getMessage();$key='smart:'.$ref;if(!isset($next[$key])&&isset($last[$key]))$next[$key]=$last[$key];}
                $smartItems[]=$item;
            }
            // Removed topology: old Boolean must no longer appear confirmed.
            foreach(array_diff_key($oldVariables,$activeVariables) as $old){
                $known=(int)($old['known']??0);
                if($known>0&&IPS_VariableExists($known)&&IPS_GetParent($known)===$this->InstanceID&&!isset($triggers[$known])){
                    $meta=IPS_GetVariable($known);
                    if(($meta['VariableType']??-1)===0&&(int)($meta['VariableAction']??-1)===0&&in_array((int)($meta['VariableCustomAction']??-1),[0,1],true))
                        $this->updateMirror($known,false);
                }
            }
            $this->WriteAttributeString('SmartVariables',IAHLightingCatalog::json($activeVariables+$oldVariables));
            $this->WriteAttributeString('LastSent',IAHLightingCatalog::json($next));
            $hall=IAHLightingReview109::hall(time());
            $this->publishHallText($hall['state'],$triggers);
            $confirmation=[];foreach(IAHLightingOverview112::PAIRS as $key=>$p)$confirmation[$key]=$this->ReadPropertyBoolean($key);
            $pair112=IAHLightingOverview112::pairs($confirmation,[IAHLightingCatalog::class,'value'],time());
            $now122=time();$read122=[IAHLightingCatalog::class,'value'];
            $living124=IAHLivingRoomHue124::collect($rows,$read122,$now122);
            $living122=$living124['hue'];
            $special122=IAHLightPresentation122::report($rows,$read122,$now122,$living122);
            $overview112=IAHLightingOverview112::build($rows,$smart['items'],$hall,$pair112,$read122,
                static fn(int $id)=>IPS_VariableExists($id)?IPS_GetName(IPS_GetParent($id)):'',$living122,$special122,$living124);
            $this->publishOverview112($overview112,$triggers);
            try{$smartOff117=$this->smartOffReport117($rows,$hash);}
            catch(ILSInterfaceUnavailable $e){throw $e;}
            catch(Throwable $e){$smartOff117=['enabled'=>false,'error'=>$e->getMessage(),'items'=>[]];}
            $this->updateOfficeDim113($triggers);
            $oldReport=json_decode((string)$this->GetValue('Report'),true)?:[];
            $details=array_intersect_key($oldReport,array_flip(['detailsAt116','feedbackReview','priorityReview','smartPairs107','groupReview108']));
            if(($oldReport['catalogHash']??'')!==$hash||time()-(int)($details['detailsAt116']??0)>=15){
                $details=['detailsAt116'=>time(),'feedbackReview'=>IAHLightingMigration104::feedbackReview($rows,[IAHLightingCatalog::class,'value']),
                    'priorityReview'=>IAHLightingPriority::review([IAHLightingCatalog::class,'value']),
                    'smartPairs107'=>IAHLightingReview109::switches([28*1000+100=>$this->ReadPropertyInteger('WledBedroomSupply')],time(),$hall),
                    'groupReview108'=>IAHLightingReview109::groups($rows,$special122)];
            }
            $this->SetValue('Report',IAHLightingCatalog::json(['at'=>time(),'catalogId'=>$id,'catalogHash'=>$hash,'items'=>$items,'smartItems'=>$smartItems,'wledHall109'=>$hall,'overview112'=>$overview112,'livingRoom124'=>$living124,'pairs112'=>$pair112,'officeFeedback114'=>$officeFeedback,'smartOff117'=>$smartOff117,'knxStatusWrites'=>$writes,'localStatusUpdates'=>$local,'deviceActions'=>0]+$details));
            $this->SetValue('Summary',count($items).' Statusausgaben, '.count($smartItems).' Hue/WLED-Lichtstatus; '.$writes.' KNX-Rückmeldungen, '.$local.' lokale Updates. Separate native AUS-Synchronisierung: '.($this->smartOffEnabled117()?'aktiv':'deaktiviert').'.');
        } catch(ILSInterfaceUnavailable $e){throw $e;}catch(Throwable $e) {
            $this->invalidateSmartMirrors();
            $this->publishHallText('Unbekannt');
            $this->publishOverview112([]);
            $this->SetValue('Report','{}');
            $this->SetValue('Summary','Lichtstatus: '.$e->getMessage());
        } finally {IPS_SemaphoreLeave('IAHLightingStatusPublisher');}
    }

    /** All consumers share a single, fresh PROD snapshot. No device action. */
    public function OverviewPresentation112(string $catalogHash):string
    {
        return IAHStability131::guard('ILSOverview131.'.$this->InstanceID,fn()=> $this->overviewOnce131($catalogHash),'{}');
    }

    private function overviewOnce131(string $catalogHash):string
    {
        if(!$this->ReadPropertyBoolean('Active'))return '{}';
        try{
            $r=json_decode((string)$this->GetValue('Report'),true)?:[];
            $id=IAHLightingCatalog::resolve(0);
            if(!$id||($r['catalogId']??0)!==$id||!is_int($r['at']??null)||$r['at']>time()||time()-$r['at']>90)return '{}';
            $hash=hash('sha256',(string)IPS_GetScriptContent($id));
            if(($r['catalogHash']??'')!==$hash||($catalogHash!==''&&$catalogHash!==$hash))return '{}';
            if(count(array_filter(IPS_GetInstanceListByModuleID('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}'),static fn($i)=>IPS_GetProperty($i,'Active'))) !== 1)return '{}';
            return IAHLightingCatalog::json($r['overview112']??[]);
        }catch(Throwable $e){return '{}';}
    }

    private function publishOverview112(array $overview,?array $triggers=null):void
    {
        if($triggers===null){
            if(!function_exists('IPS_GetEventList'))return;
            $triggers=[];
            foreach(IPS_GetEventList() as $id){$e=IPS_GetEvent($id);if(!empty($e['EventActive'])){$triggers[(int)($e['TriggerVariableID']??0)]=true;$triggers[IPS_GetParent($id)]=true;}}
        }
        $all=$overview['floors']['ALL']??[];
        $text=$all['text']??'Lichtstatus nicht aktuell';
        $list=implode("\n",$all['onList']??[]);
        if(!$all)$list='Status nicht aktuell';
        elseif($list==='')$list=!empty($all['unknown'])||!empty($all['openGroups'])?'Kein bestätigtes EIN; Rückmeldungen offen':'Kein Lichtkreis EIN';
        $esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<div style="font-family:system-ui"><p>'.$esc($text).'</p><table style="width:100%;border-collapse:collapse"><thead><tr><th>Raum</th><th>Licht</th><th>Typ</th><th>Status</th></tr></thead><tbody>';
        foreach(array_merge($overview['items']??[],$overview['details']??[]) as $row){
            $html.='<tr><td>'.$esc($row['room']).'</td><td>'.$esc($row['title']).'</td><td>'.$esc($row['type']).'</td><td>'.$esc($row['state']).'</td></tr>';
        }
        $html.='</tbody></table></div>';
        foreach(['HouseLightSummary'=>[3,$text],'HouseLightList'=>[3,$list],'HouseLightCount'=>[1,$all['on']??-1],
            'HouseLightUnknown'=>[1,$all['unknown']??-1],'HouseLightTable'=>[3,$html]] as $ident=>[$type,$value]){
            $id=(int)$this->GetIDForIdent($ident);
            if(!$id||isset($triggers[$id])||!IPS_VariableExists($id)||IPS_GetParent($id)!==$this->InstanceID)continue;
            $m=IPS_GetVariable($id);
            if(($m['VariableType']??-1)!==$type||($m['VariableAction']??-1)!==0||!in_array((int)($m['VariableCustomAction']??-1),[0,1],true))continue;
            if($this->GetValue($ident)!==$value)$this->SetValue($ident,$value);
        }
    }

    private function updateOfficeDim113(array $triggers=[]):void
    {
        $id=$this->GetIDForIdent('OfficeDim113');$known=$this->GetIDForIdent('OfficeDimKnown113');
        if(isset($triggers[$id])||isset($triggers[$known]))return;
        $value=IAHOfficeDim113::read();
        if($value!==null&&$this->GetValue('OfficeDim113')!==$value)$this->SetValue('OfficeDim113',$value);
        if($this->GetValue('OfficeDimKnown113')!==($value!==null))$this->SetValue('OfficeDimKnown113',$value!==null);
    }

    public function RequestAction($Ident,$Value)
    {
        if($Ident!=='OfficeDim113'||!is_int($Value)||$Value<0||$Value>100||
            !$this->ReadPropertyBoolean('Active')||!IAHOfficeDim113::commandValid()||
            !IPS_LinkExists(IAHOfficeDim113::LINK)||IPS_GetLink(IAHOfficeDim113::LINK)['TargetID']!==$this->GetIDForIdent('OfficeDim113'))
            throw new RuntimeException('Büro-Dimmen nicht freigegeben oder ungültiger Wert.');
        // Only direct manual interaction; never from the periodic status calculation.
        RequestAction(IAHOfficeDim113::COMMAND,$Value);
    }

    public function InstallOfficeDim113():string
    {
        if(!$this->ReadPropertyBoolean('Active')||empty(json_decode($this->OverviewPresentation112(''),true)['floors']['ALL']['total']))return 'Lichtstatus zuerst aktivieren und aktualisieren.';
        $id=$this->GetIDForIdent('OfficeDim113');
        foreach(IPS_GetEventList() as $event){
            $e=IPS_GetEvent($event);
            if(!empty($e['EventActive'])&&in_array((int)($e['TriggerVariableID']??0),[$id,$this->GetIDForIdent('OfficeDimKnown113')],true))return 'Neue Spiegelvariable hat unerwartete Ereignisse.';
        }
        if(!IPS_SemaphoreEnter('IAHLegacyLight112',0))return 'Migration läuft bereits.';
        try{$this->updateOfficeDim113();return IAHOfficeDim113::install($id);}
        finally{IPS_SemaphoreLeave('IAHLegacyLight112');}
    }

    public function ScanLightScripts113():string
    {
        $rows=IAHLightCleanup113::inventory();
        $this->WriteAttributeString('LightScripts113',IAHLightingCatalog::json($rows));
        return count($rows).' Skripte im KNX-Licht-Zweig. Nur Bestandsprüfung.';
    }

    public function ResendOfficeFeedback114():string
    {
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('PublishKNX')||!$this->ReadPropertyBoolean('PublishOfficeFeedback114'))
            return 'Büro-Status und KNX-Statusausgaben zuerst freigeben und übernehmen.';
        if(!IPS_SemaphoreEnter('IAHLightingStatusPublisher',500))return 'Statusberechnung läuft gerade; bitte erneut versuchen.';
        try{$this->WriteAttributeString('OfficeFeedback114State','{}');}
        finally{IPS_SemaphoreLeave('IAHLightingStatusPublisher');}
        $this->scheduleOffice116();
        return 'Büro-Status neu vorgemerkt: Dimmwert und EIN/AUS werden zeitnah aus aktuellen Einzelwerten gesendet.';
    }

    public function PreviewLightCleanup113():string
    {
        try{
            $p=IAHLightCleanup113::plan($this->OverviewPresentation112(''),$this->GetIDForIdent('OfficeDim113'));
            unset($p['objects']);
            $this->WriteAttributeString('Cleanup113',IAHLightingCatalog::json($p));
            return count($p['rows']).' Altobjekte · '.count($p['problems']).' Hindernisse. '.($p['problems']?implode(' | ',$p['problems']).'. ':'').'Keine Geräteaktion.';
        }catch(Throwable $e){$this->WriteAttributeString('Cleanup113','{}');return 'Prüfung gestoppt: '.$e->getMessage();}
    }

    public function ExecuteLightCleanup113():string
    {
        if(IPS_HasChanges($this->InstanceID))return 'Bitte offene Einstellungen zuerst übernehmen.';
        $p=json_decode($this->ReadAttributeString('Cleanup113'),true)?:[];
        if(!IPS_SemaphoreEnter('IAHLightingStatusPublisher',500))return 'Lichtstatus läuft gerade. Bitte erneut versuchen.';
        try{$result=IAHLightCleanup113::execute($this->OverviewPresentation112(''),$p['hash']??'',$this->GetIDForIdent('OfficeDim113'));}
        finally{IPS_SemaphoreLeave('IAHLightingStatusPublisher');}
        $this->WriteAttributeString('Cleanup113','{}');
        return $result;
    }

    public function OptimizeTime116():string
    {
        if(IPS_HasChanges($this->InstanceID))return 'Bitte offene Einstellungen zuerst übernehmen.';
        return IAHTimeSync116::install();
    }

    private function cleanupComplete116():bool
    {
        foreach([33*1000+564,28*1000+963,12*1000+398,43*1000+150,IAHOfficeDim113::SCRIPT,...array_keys(IAHOfficeDim113::EVENTS)] as $id)
            if(IPS_ObjectExists($id))return false;
        return true;
    }

    public function InstallLegacyLight112():string
    {
        return IAHLegacyLight112::install($this->OverviewPresentation112(''));
    }

    /** Read-only presentation, evaluated against current physical sources. */
    public function HallPresentation110(): string
    {
        if(!$this->ReadPropertyBoolean('Active'))return 'Unbekannt';
        $hall=IAHLightingReview109::hall(time());
        return $hall['state'].(($hall['quality']??'')==='cached_feedback'?' (nativ)':'');
    }

    private function publishHallText(string $state,?array $triggers=null):void
    {
        $id=(int)$this->GetIDForIdent('WledHallStatus');
        if($id<=0||!IPS_VariableExists($id)||IPS_GetParent($id)!==$this->InstanceID)return;
        $meta=IPS_GetVariable($id);
        if(($meta['VariableType']??-1)!==3||($meta['VariableAction']??-1)!==0||!in_array((int)($meta['VariableCustomAction']??-1),[0,1],true))return;
        if($triggers===null){
            $triggers=[];
            foreach(IPS_GetEventList() as $eventId){
                $event=IPS_GetEvent($eventId);
                if(!empty($event['EventActive'])){$triggers[(int)($event['TriggerVariableID']??0)]=true;$triggers[IPS_GetParent($eventId)]=true;}
            }
        }
        if(!isset($triggers[$id])&&$this->GetValue('WledHallStatus')!==$state)$this->SetValue('WledHallStatus',$state);
    }

    public function GetConfigurationForm(): string
    {
        $report=json_decode((string)$this->GetValue('Report'),true)?:[];$values=[];
        foreach($report['items']??[] as $i) {
            $s=$i['status']??[];$v=!empty($s['partial'])?'Teilweise EIN':(($s['value']??null)===true?'EIN':(($s['value']??null)===false?'AUS':'Unbekannt'));
            $values[]=['room'=>$i['room'],'title'=>$i['title'],'value'=>$v,'ga'=>$i['target']['ga']??'','result'=>$i['result'],'knx'=>$i['knx']??''];
        }
        foreach($report['smartItems']??[] as $i){
            $s=$i['status'];$v=($s['value']??null)===true?'EIN':(($s['value']??null)===false?'AUS':'Unbekannt');
            $values[]=['room'=>$i['room'],'title'=>$i['title'].' ('.$s['protocol'].')','value'=>$v.(!empty($s['partial'])?' · teilweise':''),'ga'=>$i['target']['ga']??'',
                'result'=>$s['reason'].' · '.$i['result'],'knx'=>$i['knx']??'Nur eigener Status-Spiegel'];
        }
        $columns=[];
        foreach(['room'=>'Raum','title'=>'Licht','value'=>'Berechneter Status','ga'=>'Status-GA','knx'=>'Übertragung','result'=>'Ergebnis'] as $name=>$caption)
            $columns[]=['name'=>$name,'caption'=>$caption,'width'=>$name==='result'?'auto':'150px','save'=>false];
        $confirmFields=[];
        foreach(IAHLightingOverview112::PAIRS as $key=>$p)$confirmFields[]=['type'=>'CheckBox','name'=>$key,'caption'=>$p[4].' – tatsächliche Versorgung '.$p[3].' bestätigen (nur Status)'];
        $overview=$report['overview112']??[];$all=$overview['floors']['ALL']??[];
        $cleanup=json_decode($this->ReadAttributeString('Cleanup113'),true)?:[];
        $office=$report['officeFeedback114']??[];
        $officeText=empty($office['available'])?($office['reason']??'Noch keine Auswertung'):('Dimmwert '.($office['dim']??'—').'% / GA 1/3/5: '.($office['actualDim']??'—').'% · EIN/AUS '.(!empty($office['switch'])?'EIN':'AUS').' / GA 1/4/32: '.(!empty($office['actualSwitch'])?'EIN':'AUS').' · '.(empty($office['enabled'])?'Vorschau':(($office['sequence']['step']??'')==='done'?'Beide Statuswerte gesendet':'Übertragung ausstehend')).(!empty($office['sequence']['error'])?' · '.$office['sequence']['error']:''));
        $form=['elements'=>[
            (require dirname(__DIR__).'/libs/ModuleVersion.php'),
            ['type'=>'Label','caption'=>'Ausgaben ausschließlich aus RoomsCatalog PROD. KNX nur separat bestätigte DPT 1.011 Status-GA (1/4/x). Hue/WLED-Lichtstatus separat von der Stromversorgung; unbekannt lässt den Boolean stehen und setzt Status bekannt auf AUS. Keine KNX-Schaltadressen, keine adaptive Steuerung. Native Hue/WLED-AUS-Synchronisierung separat aktivierbar.'],
            ['type'=>'CheckBox','name'=>'Active','caption'=>'Lichtstatus berechnen / lokale Ausgaben aktualisieren'],
            ['type'=>'CheckBox','name'=>'SyncSmartOff117','caption'=>'Hue/WLED: bei bestätigtem KNX AUS betroffene native Lampen ausschalten (kein KNX-EIN, keine Farben/Szenen)'],
            ['type'=>'NumberSpinner','name'=>'WledOffWait136','caption'=>'WLED Dusche / Elternzimmer: maximale AUS-Rückmeldewartezeit (ms)','minimum'=>0,'maximum'=>500],
            ['type'=>'CheckBox','name'=>'PublishKNX','caption'=>'Explizit konfigurierte KNX-Status-GA senden (ETS-Zuordnung vorher prüfen)'],
            ['type'=>'CheckBox','name'=>'PublishOfficeFeedback114','caption'=>'Büro alle – MDT-Glastaster-Status 1/3/5 und 1/4/32 gemeinsam senden (ETS: 1/3/5 nur Statusobjekt, keine Aktoren)'],
            ['type'=>'NumberSpinner','name'=>'Interval','caption'=>'Intervall (Sekunden)','minimum'=>1,'maximum'=>30],
            ['type'=>'Label','caption'=>'WLED Gang: zwei feste bestätigte KNX-Quellen E/F (1/4/80 und 1/4/81), ein gemeinsamer WLED-Controller. Elternzimmer separat. Keine KNX-Schaltfreigabe.'],
            ['type'=>'SelectVariable','name'=>'WledBedroomSupply','caption'=>'WLED Elternzimmer – bestätigter KNX-Versorgungsstatus'],
            ...$confirmFields,
            ['type'=>'Label','caption'=>'Wohnzimmer: automatische ETS-geprüfte Auswertung der sieben Deckenrückmeldungen und der separaten LED-Schlange. Keine zusätzliche Schaltfreigabe.'],
        ],'actions'=>[
            ['type'=>'Button','caption'=>'Status jetzt aktualisieren','onClick'=>'ILS_Tick($id); ILS_RefreshConfigurationResults($id);'],
            ['type'=>'Label','caption'=>(string)$this->GetValue('Summary')],
            ['type'=>'List','name'=>'WledOff136Rows','caption'=>'WLED – zentrale Ausschaltreihenfolge (letzte 20 Versuche)','rowCount'=>8,'add'=>false,'delete'=>false,
                'values'=>array_map(static fn($r)=>array_intersect_key($r,array_flip(['time','name','command','native','waitMs','result'])),$this->statusData('WledOff136History')),'columns'=>array_map(static fn($n,$c)=>['name'=>$n,'caption'=>$c,'width'=>$n==='result'?'auto':'130px','save'=>false],
                    ['time','name','command','native','waitMs','result'],['Zeit','Gerät','KNX Schalt-ID','Native ID','Wartezeit (ms)','Befund'])],
            ['type'=>'List','name'=>'SmartOff117Rows','caption'=>'Hue/WLED – zentrale AUS-Synchronisierung','rowCount'=>15,'add'=>false,'delete'=>false,
                'values'=>$report['smartOff117']['items']??[],'columns'=>array_map(static fn($n,$c)=>['name'=>$n,'caption'=>$c,'width'=>in_array($n,['result','last'],true)?'auto':'145px','save'=>false],
                    ['name','ga','power','native','result','last'],['Gerät','KNX Status-GA','Versorgung','Nativ','Ergebnis','Letzter Versuch'])],
            ['type'=>'Label','name'=>'OfficeFeedback114Result','caption'=>'Büro alle (MDT 1.1.70): '.$officeText],
            ['type'=>'Button','caption'=>'Büro alle – beide Statuswerte neu senden','confirm'=>'Nur bestätigte Status-GAs 1/3/5 und 1/4/32 aktualisieren? Keine Lampen-Schaltbefehle.','onClick'=>'echo ILS_ResendOfficeFeedback114($id); ILS_RefreshConfigurationResults($id);'],
            ['type'=>'Label','name'=>'LivingRoom124State','caption'=>'Wohnzimmer · KNX Decke: '.($report['livingRoom124']['ceiling']['state']??'Unbekannt').' · Hue: '.($report['livingRoom124']['hue']['state']??'Unbekannt').' · Schlange: '.($report['livingRoom124']['strip']['state']??'Unbekannt').' · Hue gesamt: '.($report['livingRoom124']['combined']['state']??'Unbekannt')],
            ['type'=>'List','name'=>'LivingRoom124Sources','caption'=>'Wohnzimmer – KNX-Versorgungsrückmeldungen','rowCount'=>8,'add'=>false,'delete'=>false,
                'values'=>array_values($report['livingRoom124']['sources']??[]),
                'columns'=>array_map(static fn($n,$c)=>['name'=>$n,'caption'=>$c,'width'=>$n==='name'?'auto':'110px','save'=>false],
                    ['actor','ga','id','name','state'],['Aktor','Status-GA','ID','Lichtkreis','Versorgung'])],
            ['type'=>'Label','name'=>'Overview112Text','caption'=>'Zentrale Lichtkreise (keine physische Lampenzahl): '.($all['text']??'Noch keine Auswertung')],
            ['type'=>'List','name'=>'Overview112','caption'=>'Ganzes Haus – zentrale Lichtstatusliste','rowCount'=>26,'add'=>false,'delete'=>false,
                'values'=>array_merge($overview['items']??[],$overview['details']??[]),
                'columns'=>array_map(static fn($name,$caption)=>['name'=>$name,'caption'=>$caption,'width'=>$name==='reason'?'auto':'150px','save'=>false],
                    ['floor','room','title','type','state','reason'],['Etage','Raum','Licht','Typ','Status','Befund'])],
            ['type'=>'Label','name'=>'LegacyLight112State','caption'=>'Alte Status-Sammlung: '.IAHLegacyLight112::status()],
            ['type'=>'Button','caption'=>'Alte globale Lichtstatus-Sammlung gesichert ablösen','confirm'=>'Vorhandene IDs und Zeitereignis behalten; nur geprüften Alt-Quelltext durch lesende Kompatibilitätsbrücke ersetzen?','onClick'=>'echo ILS_InstallLegacyLight112($id); ILS_RefreshConfigurationForm($id);'],
            ['type'=>'Label','name'=>'OfficeDim113State','caption'=>'Büro Dimmwert: '.($this->GetValue('OfficeDimKnown113')?((string)$this->GetValue('OfficeDim113').'% (lokal berechnet)'):'Unbekannt').' · '.(IAHOfficeDim113::retired()?'Alt-Ereignisse deaktiviert':'Alt-Steuerung noch nicht abgelöst / bereits entfernt')],
            ['type'=>'Button','caption'=>'Büro-Dimmerskript durch lokale Berechnung ersetzen','confirm'=>'Vorhandenen Visualisierungslink auf den neuen Gruppen-Dimmer umstellen und die drei Alt-Ereignisse deaktivieren? Keine Testfahrt, keine KNX-Schaltaktion.','onClick'=>'echo ILS_InstallOfficeDim113($id); ILS_RefreshConfigurationForm($id);'],
            ['type'=>'ExpansionPanel','caption'=>'Alte Lichtstatus-Objekte endgültig bereinigen','items'=>[
                ['type'=>'Label','name'=>'Cleanup113Summary','caption'=>isset($cleanup['hash'])?count($cleanup['rows']).' Altobjekte · '.count($cleanup['problems']).' Hindernisse: '.implode(' | ',$cleanup['problems']):'Zuerst Abhängigkeiten prüfen. Aktive Links, KNX-Objekte, Archivhistorie und Dimm-/Szenenskripte bleiben erhalten.'],
                ['type'=>'Button','caption'=>'Abhängigkeiten und Löschliste prüfen','onClick'=>'echo ILS_PreviewLightCleanup113($id); ILS_RefreshConfigurationResults($id);'],
                ['type'=>'List','name'=>'Cleanup113Rows','caption'=>'Geprüfte Altobjekte','rowCount'=>15,'add'=>false,'delete'=>false,'values'=>$cleanup['rows']??[],
                    'columns'=>array_map(static fn($n,$c)=>['name'=>$n,'caption'=>$c,'width'=>$n==='name'?'auto':'150px','save'=>false],['id','type','name','result'],['ID','Typ','Objekt','Aktion'])],
                ['type'=>'Button','caption'=>'Geprüfte Altobjekte sichern und endgültig entfernen','confirm'=>'Nur die geprüften Altobjekte endgültig löschen? Die Sicherung enthält keine automatische Wiederherstellung der alten IDs.','onClick'=>'echo ILS_ExecuteLightCleanup113($id); ILS_RefreshConfigurationResults($id);']]],
            ['type'=>'Button','caption'=>'Vorhandene Lichtskripte prüfen','onClick'=>'echo ILS_ScanLightScripts113($id); ILS_RefreshConfigurationResults($id);'],
            ['type'=>'List','name'=>'LightScripts113Rows','caption'=>'Bestand KNX / Licht – Skripte (nicht automatisch löschen)','rowCount'=>26,'add'=>false,'delete'=>false,
                'values'=>json_decode($this->ReadAttributeString('LightScripts113'),true)?:[],
                'columns'=>array_map(static fn($n,$c)=>['name'=>$n,'caption'=>$c,'width'=>in_array($n,['name','result'],true)?'auto':'100px','save'=>false],
                    ['id','name','events','actions','result'],['ID','Skriptpfad','Aktive Ereignisse','Aktionen','Befund'])],
            ['type'=>'List','name'=>'Outputs','caption'=>'Statusausgaben aus PROD','rowCount'=>18,'add'=>false,'delete'=>false, 'columns'=>$columns,'values'=>$values],
            ['type'=>'List','name'=>'SmartPairs107','caption'=>'Hue/WLED – native Rückmeldung und KNX getrennt','rowCount'=>12,'add'=>false,'delete'=>false,'values'=>$report['smartPairs107']??[],
                'columns'=>array_map(static fn($name,$caption)=>['name'=>$name,'caption'=>$caption,'width'=>$name==='result'?'auto':'150px','save'=>false],
                    ['name','native','nativeTime','ga','relay','relayTime','logical','candidateText','result'],['Gerät','Nativ','Nativ aktualisiert','KNX GA','KNX','KNX aktualisiert','Lichtzustand','Versorgungskandidaten','Befund'])],
            ['type'=>'List','name'=>'WledHallControls109','caption'=>'OG Gang WLED – existierende native Steuerung (keine neue Schaltfreigabe)','rowCount'=>5,'add'=>false,'delete'=>false,'values'=>$report['wledHall109']['controls']??[],
                'columns'=>array_map(static fn($name,$caption)=>['name'=>$name,'caption'=>$caption,'width'=>$name==='result'?'auto':'150px','save'=>false],
                    ['role','id','ident','result'],['Funktion','Variable','Ident','Befund'])],
            ['type'=>'List','name'=>'GroupReview108','caption'=>'Gruppenstatus – Einzelrückmeldungen und offene Mitgliedschaft','rowCount'=>12,'add'=>false,'delete'=>false,'values'=>$report['groupReview108']??[],
                'columns'=>array_map(static fn($name,$caption)=>['name'=>$name,'caption'=>$caption,'width'=>$name==='result'?'auto':'150px','save'=>false],
                    ['title','ga','sources','candidates','state','evidence','result'],['Gruppe','Schalt-GA','Bestätigte IDs','Kandidaten (nicht bestätigt)','Status','ETS / Symcon Befund','Ergebnis'])],
            ['type'=>'List','name'=>'Feedback104','caption'=>'Alle Licht-Rückmeldungen – Prüfbefunde','rowCount'=>24,'add'=>false,'delete'=>false,
                'values'=>$report['feedbackReview']??[],'columns'=>[
                    ['name'=>'room','caption'=>'Raum','width'=>'120px','save'=>false],
                    ['name'=>'title','caption'=>'Licht','width'=>'220px','save'=>false],
                    ['name'=>'statusId','caption'=>'Status-ID','width'=>'90px','save'=>false],
                    ['name'=>'commandId','caption'=>'Schalt-ID','width'=>'90px','save'=>false],
                    ['name'=>'value','caption'=>'Wert','width'=>'120px','save'=>false],
                    ['name'=>'statusTime','caption'=>'Letzte Rückmeldung','width'=>'145px','save'=>false],
                    ['name'=>'commandTime','caption'=>'Letzter Schaltwert','width'=>'145px','save'=>false],
                    ['name'=>'priority','caption'=>'DPT2 Priorität','width'=>'100px','save'=>false],
                    ['name'=>'result','caption'=>'Befund','width'=>'auto','save'=>false]]]
        ]];
        $main=[];$maintenance=[];$diagnostics=[];
        $complete=$this->cleanupComplete116();
        foreach($form['actions'] as $action){
            $caption=$action['caption']??'';$name=$action['name']??'';
            if(in_array($name,['LegacyLight112State','OfficeDim113State'],true)||
                in_array($caption,['Alte globale Lichtstatus-Sammlung gesichert ablösen','Büro-Dimmerskript durch lokale Berechnung ersetzen','Alte Lichtstatus-Objekte endgültig bereinigen'],true)){
                if($complete)continue;
                if($caption==='Alte globale Lichtstatus-Sammlung gesichert ablösen'&&IAHLegacyLight112::status()!=='bereit')continue;
                if($caption==='Büro-Dimmerskript durch lokale Berechnung ersetzen'&&(!IPS_ObjectExists(IAHOfficeDim113::SCRIPT)||IAHOfficeDim113::retired()))continue;
                if($caption==='Alte Lichtstatus-Objekte endgültig bereinigen')
                    $action['items'][3]['onClick']='echo ILS_ExecuteLightCleanup113($id); ILS_RefreshConfigurationForm($id);';
                $maintenance[]=$action;
            }elseif(in_array($name,['LightScripts113Rows','SmartPairs107','WledHallControls109','GroupReview108','Feedback104','Outputs'],true)||
                $caption==='Vorhandene Lichtskripte prüfen')$diagnostics[]=$action;
            else $main[]=$action;
        }
        $timeStatus=IAHTimeSync116::status();
        $main[]=['type'=>'Label','name'=>'FinalLight116','caption'=>'Licht-Abschluss: '.($complete?'bekannte Altobjekte entfernt':'Bereinigung noch offen').' · KNX-Zeit: '.$timeStatus];
        if($timeStatus==='Optimierung verfügbar')$maintenance[]=['type'=>'Button','caption'=>'KNX-Zeittelegramme optimieren','confirm'=>'Das vorhandene Zeit-Skript sichern und die Telegrammrate reduzieren? IDs, Zeitereignis und Ziele bleiben erhalten.','onClick'=>'echo ILS_OptimizeTime116($id); ILS_RefreshConfigurationForm($id);'];
        if($maintenance)$main[]=['type'=>'ExpansionPanel','caption'=>'Einmalige Abschlussarbeiten','items'=>$maintenance];
        $main[]=['type'=>'ExpansionPanel','caption'=>'Erweiterte Lichtdiagnose','items'=>$diagnostics];
        $form['actions']=$main;
        return IAHLightingCatalog::json($this->withFormRefresh($form,'ILS',true));
    }
}

