<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/LightingMigration106.php';
require_once __DIR__.'/../libs/LightingEvidence106.php';
require_once __DIR__.'/../libs/FormRefresh.php';
require_once __DIR__.'/../libs/Stability131.php';
require_once __DIR__.'/../libs/SmartLightingStatus.php';
require_once __DIR__.'/../libs/HomeDiagnosticsCore.php';
require_once __DIR__.'/../libs/DiagnosticJournal.php';
require_once __DIR__.'/../libs/DiagnosticSnapshot107.php';
require_once __DIR__.'/../libs/IrrigationDiagnostics120.php';
require_once __DIR__.'/../libs/IrrigationHistory121.php';
require_once __DIR__.'/../libs/KnxTraffic121.php';
require_once __DIR__.'/../libs/KnxMaintenance121.php';
require_once __DIR__.'/../libs/LightingReview109.php';
require_once __DIR__.'/../libs/LightPresentation122.php';
require_once __DIR__.'/../libs/LivingRoomHue124.php';
require_once __DIR__.'/../libs/LegacyLightingPatch108.php';
require_once __DIR__.'/../libs/LegacyMaintenance110.php';
require_once __DIR__.'/../libs/BlindTelegramWindow.php';
require_once __DIR__.'/../libs/UnifiedHouseDiagnostics.php';
require_once __DIR__.'/../libs/HouseDiagnosticsStream135.php';
require_once __DIR__.'/../libs/TimerDiagnostics125.php';
require_once __DIR__.'/../libs/HouseHealth.php';
require_once __DIR__.'/../libs/HouseMode.php';
require_once __DIR__.'/../libs/JalousieRuntime.php';

class IPSHomeDiagnostics extends IPSModule
{
    use IAHFormRefresh;
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyBoolean('Active',false);
        $this->RegisterPropertyInteger('CatalogScriptID',0);
        $this->RegisterPropertyInteger('KnxLoggerInstance',0);
        $this->RegisterPropertyString('KnxNames132','');
        $this->RegisterAttributeString('KnxBaseline132','{}');
        $this->RegisterPropertyBoolean('UseTrace',true);
        $this->RegisterPropertyBoolean('AllowVoiceSummary',false);
        $this->RegisterPropertyInteger('Interval',20);
        $this->RegisterPropertyBoolean('TimerMonitoring',true);
        $this->RegisterPropertyBoolean('StabilityMonitoring131',true);
        $this->RegisterPropertyInteger('RestartPushInstance131',0);
        $this->RegisterAttributeString('StabilityState131','{}');
        $this->RegisterPropertyInteger('TimerMonitorInterval',60);
        $this->RegisterAttributeString('TimerMonitorState125','{}');
        $this->RegisterPropertyInteger('KnxLightingMainGroup',1);
        $this->RegisterPropertyString('ReportRoom','');
        $this->RegisterAttributeString('ObservedBuilds','{}');
        $this->RegisterAttributeString('Inventory','{}');
        $this->RegisterAttributeString('IrrigationHistory121','{}');
        $this->RegisterAttributeString('AggregateState','{}');
        $this->RegisterAttributeString('Subscribed','[]');
        $this->RegisterAttributeString('KnxCursor','{}');
        $this->RegisterAttributeString('LightEvidence106','{}');
        $this->RegisterAttributeString('TraceSeen','[]');
        $this->RegisterAttributeInteger('TraceCursor',0);
        $this->RegisterAttributeInteger('TraceBoot',0);
        $this->RegisterAttributeString('CatalogHash','');
        $this->RegisterAttributeString('IntegrityHistory','[]');
        $this->RegisterAttributeString('ReviewExportState','{}');
        $this->RegisterVariableString('Summary','Diagnose Zusammenfassung','',0);
        $this->RegisterVariableString('Report','Diagnose JSON Export','',1);
        $this->RegisterVariableString('RoomReport','Raumdiagnose JSON Export','',2);
        $this->RegisterVariableString('Statistics','24h Statistik JSON','',3);
        $this->RegisterVariableString('TimerSummary','Timerüberwachung Zusammenfassung','',4);
        $this->RegisterVariableString('TimerReport','Timerüberwachung JSON','',5);
        $this->RegisterVariableString('StabilitySummary131','Stabilität Zusammenfassung','',6);
        $this->RegisterVariableString('StabilityReport131','Stabilität JSON','',7);
        $this->RegisterTimer('Observe',0,'IHD_Tick($_IPS["TARGET"]);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->captureBuilds();
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('StabilityMonitoring131')){
            $this->SetValue('StabilitySummary131','Stabilitätsüberwachung deaktiviert.');
            $this->SetValue('StabilityReport131','{}');
        }
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('TimerMonitoring')){
            $this->SetValue('TimerSummary','Timerüberwachung deaktiviert – Historie bleibt erhalten.');
            $this->SetValue('TimerReport','{}');
        }
        $this->SetTimerInterval('Observe',$this->ReadPropertyBoolean('Active')?max(10,min(120,$this->ReadPropertyInteger('Interval')))*1000:0);
        if (!$this->ReadPropertyBoolean('Active')) {
            $this->subscribe([]);
            $this->SetValue('Summary','Diagnose deaktiviert.');
            $this->SetValue('Report','{}');
            $this->SetValue('RoomReport','{}');
            $this->SetValue('Statistics','{}');
        }
    }

    private function captureBuilds():array
    {
        $old=json_decode($this->ReadAttributeString('ObservedBuilds'),true)?:[];
        try{$builds=IAHUnifiedHouseDiagnostics::builds($old,time());}
        catch(Throwable $e){if(self::lostInterface($e))throw $e;return $old;}
        if($builds!==$old)$this->WriteAttributeString('ObservedBuilds',IAHLightingCatalog::json($builds));
        return $builds;
    }

    private function subscribe(array $ids): array
    {
        $ids=array_values(array_unique(array_map('intval',array_filter($ids,static fn($id)=>IPS_VariableExists($id)))));
        if (!defined('VM_UPDATE')) {
            $this->WriteAttributeString('Subscribed','[]');
            return ['expected'=>count($ids),'active'=>0,'missing'=>count($ids),'repaired'=>0,'available'=>false];
        }
        $unavailable=['expected'=>count($ids),'active'=>0,'missing'=>count($ids),'repaired'=>0,'available'=>false];
        $messages=$this->GetMessageList();
        if(!is_array($messages))return $unavailable;
        // Persist desired sender filter first, then reconcile the actual SDK message registrations.
        $this->WriteAttributeString('Subscribed',IAHLightingCatalog::json($ids));
        $plan=IAHHomeDiagnosticsCore::subscriptionPlan($ids,$messages,VM_UPDATE);
        foreach($plan['remove'] as $id) $this->UnregisterMessage($id,VM_UPDATE);
        foreach($plan['add'] as $id) $this->RegisterMessage($id,VM_UPDATE);
        $messages=$this->GetMessageList();
        if(!is_array($messages))return $unavailable;
        $verified=IAHHomeDiagnosticsCore::subscriptionPlan($ids,$messages,VM_UPDATE);
        return ['expected'=>count($ids),'active'=>count(array_intersect($ids,$verified['active'])),
            'missing'=>count($verified['add']),'repaired'=>count(array_diff($plan['add'],$verified['add'])),'available'=>true];
    }

    public function MessageSink($TimeStamp,$SenderID,$Message,$Data)
    {
        if (!$this->ReadPropertyBoolean('Active') || !defined('VM_UPDATE') || (int)$Message!==VM_UPDATE) return;
        $id=(int)$SenderID;
        if (!in_array($id,json_decode($this->ReadAttributeString('Subscribed'),true)?:[],true)) return;
        $this->SetBuffer('VmLastReceived',(string)time());
        $this->SetBuffer('VmReceived',(string)((int)$this->GetBuffer('VmReceived')+1));
        try {
            $value=IAHLightingCatalog::value($id);
            if (!($value['available']??false)) return;
            (new IAHDiagnosticJournal($this->InstanceID))->append([['kind'=>'variable','time'=>microtime(true),'id'=>$id,
                'value'=>isset($value['connectivityState'])?(IAHLightingCatalog::hueConnectivityValue($Data[0]??null)??$value['value']):((is_bool($Data[0]??null)||is_int($Data[0]??null)||is_float($Data[0]??null))?$Data[0]:$value['value']),'changed'=>is_bool($Data[1]??null)?$Data[1]:null,'updated'=>$value['updated']]]);
            $this->SetBuffer('VmLastWritten',(string)time());
        } catch(Throwable $e) {
            $this->SetBuffer('VmWriteErrors',(string)((int)$this->GetBuffer('VmWriteErrors')+1));
            $this->SendDebug('Passive observation','Journal update failed',0);
        }
    }

    /** Rebuild only this instance's passive message subscriptions. No device I/O. */
    public function ReconnectVariableObservation(): void
    {
        if(!$this->ReadPropertyBoolean('Active')) return;
        $this->subscribe([]);
        $this->Tick();
    }

    private function traces(array $ids): array
    {
        if (!$this->ReadPropertyBoolean('UseTrace')) return ['coverage'=>'disabled','rows'=>[]];
        if (!function_exists('IPS_GetTraceIDList')||!function_exists('IPS_GetTraceList')) return ['coverage'=>'unavailable','rows'=>[]];
        $boot=function_exists('IPS_GetKernelStartTime')?(int)IPS_GetKernelStartTime():0;
        if ($boot!==$this->ReadAttributeInteger('TraceBoot')) {
            $this->WriteAttributeString('TraceSeen','[]');
            $this->WriteAttributeInteger('TraceBoot',$boot);
        }
        $seen=array_fill_keys(json_decode($this->ReadAttributeString('TraceSeen'),true)?:[],true);
        $rows=[];$budget=30;$minTime=time()-15*60;
        $count=count($ids);
        $cursor=$count?($this->ReadAttributeInteger('TraceCursor')%$count):0;
        $visit=array_merge(array_slice($ids,$cursor),array_slice($ids,0,$cursor));
        foreach (array_slice($visit,0,120) as $id) {
            if ($budget<=0||count($rows)>=100) break;
            $cursor++;
            try {
                foreach (array_slice(array_reverse((array)IPS_GetTraceIDList($id)),0,20) as $traceId) {
                    if ($budget<=0||count($rows)>=100) break;
                    if (!is_int($traceId) || isset($seen[$traceId])) continue;
                    $budget--;
                    $list=IPS_GetTraceList($traceId);
                    $seen[$traceId]=true;
                    foreach (array_slice((array)$list,0,30) as $entry) {
                        if (!is_array($entry)) continue;
                        // Historic Insight entries must not occupy the live journal.
                        if(!is_int($entry['TimeStamp']??null)||$entry['TimeStamp']<$minTime||$entry['TimeStamp']>time()+60) continue;
                        if(count($rows)>=100) break;
                        $row=['kind'=>'trace','time'=>is_int($entry['TimeStamp']??null)?(float)$entry['TimeStamp']:microtime(true),'observedAt'=>microtime(true),'observedFor'=>$id,'traceId'=>$traceId,'precision'=>is_int($entry['TimeStamp']??null)?'seconds':'observation'];
                        foreach (['ObjectID','ParentID','TraceID','SenderID','TimeStamp','Timestamp','Message'] as $key)
                            if (is_int($entry[$key]??null)||is_float($entry[$key]??null)) $row[$key]=$entry[$key];
                        if (is_string($entry['Sender']??null)&&preg_match('/^[A-Za-z_]{1,32}$/D',$entry['Sender'])) $row['Sender']=$entry['Sender'];
                        $safeData=[];
                        foreach (['VariableID','ActionID','EventID','ScriptID','InstanceID','SenderID','Value','OldValue'] as $key) {
                            $v=$entry['Data'][$key]??null;
                            if (is_int($v)||is_float($v)||is_bool($v)) $safeData[$key]=$v;
                        }
                        if($safeData) $row['numericData']=$safeData;
                        if(isset($row['ObjectID'],$row['Sender'])) $rows[]=$row;
                    }
                }
            } catch(Throwable $e) { continue; }
        }
        $this->WriteAttributeString('TraceSeen',IAHLightingCatalog::json(array_slice(array_keys($seen),-3000)));
        $this->WriteAttributeInteger('TraceCursor',$count?$cursor%$count:0);
        return ['coverage'=>'recent_bounded_best_effort','rows'=>$rows];
    }

    private static function lostInterface(Throwable $e):bool
    {
        return str_contains($e->getMessage(),'InstanceInterface is not available');
    }

    public function Tick(): void
    {
        IAHStability131::guard('IHDTick131.'.$this->InstanceID,fn()=> $this->observeOnce());
    }

    private function stabilityReport131():array
    {
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('StabilityMonitoring131'))return ['state'=>'disabled'];
        $r=json_decode($this->ReadAttributeString('StabilityState131'),true)?:[];
        if(!empty($r['at'])&&time()-$r['at']>180)$r['state']='stale';
        return $r;
    }

    private function monitorStability131():void
    {
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('StabilityMonitoring131'))return;
        $now=time();$old=$this->stabilityReport131();
        $boot=function_exists('IPS_GetKernelStartTime')?(int)IPS_GetKernelStartTime():0;
        if($boot===($old['boot']??0)&&$now-($old['at']??0)<60)return;
        $r=IAHStability131::observe($old,$boot,$now,IAHStability131::sampleThreads($now),IAHStability131::readProcess($now));
        if($r['restartDetected']){
            $id=$this->ReadPropertyInteger('RestartPushInstance131');
            $r['restarts'][0]['push']='disabled';
            if($id>0)$r['restarts'][0]['push']='not_sent';
            // Persist first, so a failed push cannot produce repeated notifications.
            $this->WriteAttributeString('StabilityState131',IAHLightingCatalog::json($r));
            IPS_LogMessage('Hausdiagnose','Symcon-Neustart erkannt. Ursache unbekannt; Windows-Ereignisse prüfen.');
            if($id>0){
                try{
                    if(IPS_InstanceExists($id)&&function_exists('WFC_PushNotification')&&(IPS_GetInstance($id)['ModuleInfo']['ModuleName']??'')==='WebFront Configurator'){
                        $ok=WFC_PushNotification($id,'Symcon Neustart','Symcon wurde neu gestartet. Ursache unbekannt.','',0);
                        $r['restarts'][0]['push']=$ok===false?'failed':'requested';
                    }elseif(IPS_InstanceExists($id)&&function_exists('VISU_PostNotificationEx')&&in_array(IPS_GetInstance($id)['ModuleInfo']['ModuleName']??'',['Visualization','Tile Visualization','Kachel-Visualisierung'],true)){
                        $ok=VISU_PostNotificationEx($id,'Symcon Neustart','Symcon wurde neu gestartet. Ursache unbekannt.','','',0);
                        $r['restarts'][0]['push']=$ok===false?'failed':'requested';
                    }else $r['restarts'][0]['push']='unsupported_visualization';
                }catch(Throwable $e){if(IAHStability131::lost($e))throw $e;$r['restarts'][0]['push']='failed';}
            }
        }
        $this->WriteAttributeString('StabilityState131',IAHLightingCatalog::json($r));
        $this->SetValue('StabilitySummary131',IAHStability131::summary($r));
        $this->SetValue('StabilityReport131',IAHLightingCatalog::json($r));
    }

    public function GetStabilityReport131():string
    {
        return IAHLightingCatalog::json($this->stabilityReport131());
    }

    /** System infrastructure: no RoomsCatalog device mappings and no timer actions. */
    private function timerReport125(bool $full=false):array
    {
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('TimerMonitoring')){
            $r=IAHTimerDiagnostics125::report([],$full);$r['state']='disabled';return $r;
        }
        $r=IAHTimerDiagnostics125::report(json_decode($this->ReadAttributeString('TimerMonitorState125'),true)?:[],$full);
        if($r['at']&&time()-$r['at']>max(180,3*$this->ReadPropertyInteger('TimerMonitorInterval')))$r['state']='stale';
        return $r;
    }

    private function monitorTimers125(bool $force):void
    {
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('TimerMonitoring'))return;
        if(!function_exists('IPS_GetTimerList')||!function_exists('IPS_GetTimer'))return;
        $interval=max(60,min(300,$this->ReadPropertyInteger('TimerMonitorInterval')));
        if(!$force&&time()-(int)$this->GetBuffer('TimerScan125')<$interval)return;
        $lock='IHDTimerMonitor'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,0))return;
        try{
            $old=json_decode($this->ReadAttributeString('TimerMonitorState125'),true)?:[];
            // Independent observations; repeated button clicks cannot manufacture warnings.
            if(time()-(int)($old['at']??0)<($force?30:$interval)){
                $this->SetBuffer('TimerScan125',(string)($old['at']??0));return;
            }
            $sample=IAHTimerDiagnostics125::sample();
            $logs=function_exists('IPS_GetLogDir')?IAHTimerDiagnostics125::logs(IPS_GetLogDir(),$sample['at']):[];
            $state=IAHTimerDiagnostics125::analyze($old,$sample,$logs);
            $this->WriteAttributeString('TimerMonitorState125',IAHLightingCatalog::json($state));
            $report=IAHTimerDiagnostics125::report($state);
            $this->SetValue('TimerSummary',IAHTimerDiagnostics125::summary($report));
            $this->SetValue('TimerReport',IAHLightingCatalog::json($report));
            $this->SetBuffer('TimerScan125',(string)$sample['at']);
        }finally{IPS_SemaphoreLeave($lock);}
    }

    public function RefreshTimerMonitoring():string
    {
        $this->monitorTimers125(true);
        $r=$this->timerReport125();
        $this->UpdateFormField('TimerSummary125','caption',IAHTimerDiagnostics125::summary($r));
        $this->UpdateFormField('TimerCoverage125','caption',$this->timerCoverage125($r));
        $this->UpdateFormField('TimerIssues125','values',IAHLightingCatalog::json($this->timerRows125($r['issues'])));
        $this->UpdateFormField('TimerFast125','values',IAHLightingCatalog::json($this->timerRows125($r['fast'])));
        $this->UpdateFormField('TimerHistory125','values',IAHLightingCatalog::json($this->timerHistoryRows125($r['history'])));
        $this->UpdateFormField('TimerLog125','values',IAHLightingCatalog::json($this->timerHistoryRows125($r['logEvents'])));
        $this->UpdateFormField('TimerOwners125','values',IAHLightingCatalog::json($r['owners']));
        return IAHTimerDiagnostics125::summary($r);
    }

    public function GetTimerReport():string
    {
        return IAHLightingCatalog::json($this->timerReport125(true));
    }

    private function timerCoverage125(array $r):string
    {
        return 'TimerPool-Protokoll: '.$r['logState'].' | Wiederholt beobachtete Auffälligkeiten, keine Laufzeitmessung. '
            .'Historie: maximal 7 Tage/400 Ereignisse, bis 200 TimerPool-Meldungen; vollständiges erfasstes Inventar im Gesamtexport. Keine Timeraktionen.';
    }

    private function timerRows125(array $rows):array
    {
        return array_map(static fn($r)=>['id'=>$r['id'],'instance'=>$r['instance'],'owner'=>$r['owner'],'module'=>$r['module'],'name'=>$r['name'],
            'interval'=>($r['interval']/1000).' s','lastRun'=>$r['lastRun']?date('d.m. H:i:s',$r['lastRun']):'—',
            'nextRun'=>$r['nextRun']?date('d.m. H:i:s',$r['nextRun']):'—','note'=>IAHTimerDiagnostics125::label($r['status'])],$rows);
    }

    private function timerHistoryRows125(array $rows):array
    {
        return array_map(static fn($r)=>['at'=>date('d.m. H:i:s',$r['at']),'id'=>$r['id']?:'—','instance'=>$r['instance']??'—',
            'owner'=>$r['owner']??'Nicht zugeordnet','name'=>$r['name']??'—','note'=>IAHTimerDiagnostics125::label($r['kind'])
                .(isset($r['newId'])?' → #'.$r['newId']:'').(isset($r['association'])?match($r['association']){
                    'historical_candidate'=>' (historischer Kandidat)','ambiguous'=>' (mehrdeutig)',default=>' (Zuordnung unbekannt)'}:'')],$rows);
    }

    private function collectIntegrity():array
    {
        $current=IAHHouseHealth::integrity();
        $history=json_decode($this->ReadAttributeString('IntegrityHistory'),true)?:[];
        $changed=false;
        foreach($current as $id=>$row){
            if(empty($row['errors'])&&empty($row['warnings']))continue;
            $entries=$history[$id]??[];
            if(end($entries)===$row)continue;
            $entries[]=$row;
            $history[$id]=array_slice($entries,-5);
            $changed=true;
        }
        if($changed)$this->WriteAttributeString('IntegrityHistory',IAHLightingCatalog::json($history));
        return ['current'=>$current,'lastProblems'=>$history];
    }

    private function observeOnce(): void
    {
        if (!$this->ReadPropertyBoolean('Active')) return;
        try{$this->monitorStability131();}catch(Throwable $e){if(self::lostInterface($e))throw $e;$this->SetValue('StabilitySummary131','Stabilitätsstichprobe fehlgeschlagen: '.$e->getMessage());}
        try{$this->monitorTimers125(false);}catch(Throwable $e){if(self::lostInterface($e))throw $e;
            $this->SetValue('TimerSummary','Timerüberwachung: Stichprobe fehlgeschlagen; letzter Bericht bleibt erhalten.');
            $this->SetBuffer('TimerScan125',(string)time());}
        $interval=$this->ReadPropertyInteger('Interval');
        if(time()-(int)$this->GetBuffer('BuildCheckAt')>=60){
            $this->captureBuilds();
            $this->SetBuffer('BuildCheckAt',(string)time());
        }
        try{$this->collectIntegrity();}catch(Throwable $e){if(self::lostInterface($e))throw $e;}
        try {
            $id=IAHLightingCatalog::resolve($this->ReadPropertyInteger('CatalogScriptID'));
            [$catalog,$hash]=IAHLightingCatalog::read($id);
            $rows=IAHLightingCatalog::rows($catalog);
            $result=IAHHomeDiagnosticsCore::inspect($rows,[IAHLightingCatalog::class,'value']);
            $wled=IAHSmartLightingStatus::wledTopology($rows,IAHSmartLightingStatus::selectedWled($rows));
            foreach($wled as $ref=>$topology){
                if(!$topology['valid'])$result['findings'][]=['kind'=>'review','code'=>'wled_topology_invalid','ref'=>$ref,'instance'=>$topology['instance'],'note'=>$topology['error']];
                else foreach($topology['ids'] as $role=>$var){
                    $result['variables'][]=$var;
                    foreach($result['items'] as &$item)if($item['ref']===$ref){
                        $key='wled_'.$topology['instance'].'_'.$role;
                        $item['ids'][$key]=$var;$item['states'][$key]=IAHLightingCatalog::value($var);
                        break;
                    }
                    unset($item);
                }
            }
            // Use one validated snapshot for both inventory and controller diagnostics.
            $blindController=$this->cachedModule(IAHJalousieCore::MODULE,'Report',$id,$hash,180,true);
            try {
                $blindReport=IAHUnifiedHouseDiagnostics::blindInventory($blindController,IAHJalousieCore::catalogRows($catalog));
                if($blindReport===null){
                    $blind=IAHJalousieRuntime::discover($catalog,0,false);
                    $blindReport=IAHJalousieCore::report($blind['rows'],[IAHJalousieRuntime::class,'metadata'],[IAHJalousieRuntime::class,'read']);
                    $blindReport+=['mode'=>'passive','deviceActions'=>0,'source'=>'legacyDiscovery'];
                }
                $result['jalousien']=$blindReport;
                $result['findings']=array_merge($result['findings'],$blindReport['findings']);
                $result['variables']=array_merge($result['variables'],$blindReport['variables']);
            }catch(Throwable $e){if(self::lostInterface($e))throw $e;$result['jalousien']=['state'=>'unavailable','deviceActions'=>0];}
            $result['variables']=array_values(array_unique(array_merge($result['variables'],IAHIrrigationDiagnostics120::ids($catalog))));
            // Only observe catalog-derived lighting/sensor/blind variables.
            $subscription=$this->subscribe($result['variables']);
            $knx=IAHHomeDiagnosticsCore::knx($result['variables']);
            $triggers=IAHHomeDiagnosticsCore::triggers($result['variables']);
            $group=max(-1,min(31,$this->ReadPropertyInteger('KnxLightingMainGroup')));
            $inventory=json_decode($this->ReadAttributeString('Inventory'),true)?:[];
            if (($inventory['hash']??'')!==$hash||($inventory['group']??-2)!==$group||!isset($inventory['lightingSources'])||time()-(int)($inventory['at']??0)>600) {
                $inventory=IAHHomeDiagnosticsCore::candidates($result['variables'],$group)+['hash'=>$hash,'group'=>$group,'at'=>time()];
                $inventory['lightingSources']=IAHLightingBindings::inventory();
                $inventory['ets']=IAHHomeDiagnosticsCore::ets($id,$group,array_values(array_unique(array_merge($knx['addresses'],$inventory['addresses']??[]))));
                $this->WriteAttributeString('Inventory',IAHLightingCatalog::json($inventory));
            }
            $mappedAddresses=$knx['addresses'];
            $knx['addresses']=array_values(array_unique(array_merge($mappedAddresses,$inventory['addresses']??[],$inventory['ets']['addresses']??[],IAHLightingEvidence106::addresses())));
            $result['discovery']=$inventory;
            $result['mappedAddresses']=$mappedAddresses;
            $bindings=IAHLightingBindings::reviewBindings($rows,$inventory['lightingSources']??[]);
            $result['lightingBindings']=$bindings['proposals'];
            $result['smartLighting']=IAHSmartLightingStatus::evaluate($rows,[IAHLightingCatalog::class,'value'],time(),$inventory['lightingSources']??[]);
            $result['bindingConflicts']=$bindings['conflicts'];
            foreach($bindings['conflicts'] as $problem) $result['findings'][]=['kind'=>'review','code'=>'binding_name_conflict','ref'=>$problem['ref'],'id'=>$problem['mappedIds'][0]??0,'note'=>$problem['note'].' Quelle: '.$problem['source']];
            $result['groupSuggestions']=IAHLightingBindings::groups($rows);
            $result['knxDptInventory']=IAHUnifiedHouseDiagnostics::dptInventory();
            $result['knxDptConflicts']=IAHUnifiedHouseDiagnostics::dptConflicts($result['knxDptInventory']);
            $result['findings']=array_merge($result['findings'],$result['knxDptConflicts']);
            $journal=new IAHDiagnosticJournal($this->InstanceID);
            $logger=$this->ReadPropertyInteger('KnxLoggerInstance');
            if ($logger===0) {
                $loggers=IPS_GetInstanceListByModuleID('{E26AE98C-1FC9-755B-E766-3FB448A345A7}');
                if (count($loggers)===1) $logger=(int)reset($loggers);
            }
            $knxData=['coverage'=>'logger_not_selected','gap'=>false,'rows'=>[]];
            $cursor=json_decode($this->ReadAttributeString('KnxCursor'),true)?:[];
            $bus=IAHKnxBus132::unpack($cursor['bus132']??null);
            if ($logger>0 && IPS_InstanceExists($logger) && strcasecmp((string)(IPS_GetInstance($logger)['ModuleInfo']['ModuleID']??''),'{E26AE98C-1FC9-755B-E766-3FB448A345A7}')===0) {
                $dir=(string)IPS_GetProperty($logger,'LogPath');
                if ($dir==='') $dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'logs'.DIRECTORY_SEPARATOR.'knx';
                $scopeGA=array_values(array_unique(array_merge($knx['addresses'],IJSBlindTelegramWindow::addresses())));
                $loggerKey=hash('sha256',$logger.'|'.$dir);
                if(isset($cursor['loggerKey132'])&&$cursor['loggerKey132']!==$loggerKey){$cursor=[];$bus=[];}
                $knxData=IAHDiagnosticJournal::readKnx($dir,$cursor,$scopeGA);
                $blindCache=IJSBlindTelegramWindow::collect(json_decode($this->GetBuffer('BlindKnx'),true)?:[],
                    $knxData['rows'],time(),$knxData['gap']);
                $this->SetBuffer('BlindKnx',IAHLightingCatalog::json($blindCache));
                $knxData['rows']=array_values(array_filter($knxData['rows'],static fn($r)=>in_array($r['ga'],$knx['addresses'],true)));
                $journal->append($knxData['rows']);
                $knxData['loggerActive']=(bool)IPS_GetProperty($logger,'Active');
                $knxData['observation']['configuredMaxLines']=(int)IPS_GetProperty($logger,'MaxLinesPerFile');
                $cursor=$knxData['cursor'];$cursor['loggerKey132']=$loggerKey;
            }
            // All group telegrams are counted before the existing RoomsCatalog filter; no second journal.
            $bus=IAHKnxBus132::observe($bus,$knxData['allRows']??[],time(),(bool)($knxData['gap']??false)||!isset($knxData['observation']['file']),
                (bool)($knxData['loggerActive']??false),(int)($knxData['observation']['pendingBytes']??0),(int)($knxData['unclassified']??0));
            $cursor['bus132']=IAHKnxBus132::pack($bus);
            $this->WriteAttributeString('KnxCursor',IAHLightingCatalog::json($cursor));
            unset($knxData['allRows'],$cursor);
            $result['knxBus132']=$this->knxBusReport132($bus);
            unset($bus);
            $trace=$this->traces($result['variables']);
            $journal->append($trace['rows']);
            $scope=self::eventFilter($result['variables'],$knx['addresses']);
            $now=time();
            $fresh=static fn(array $e):bool=>$scope($e)&&($e['time']??0)>=$now-(($e['kind']??'')==='trace'?15*60:3600);
            $samples=$journal->recentByKind(['knx'=>1200,'variable'=>1200,'trace'=>100],$fresh);
            $recent=IAHDiagnosticJournal::exportByKind($samples,['knx'=>220,'variable'=>220,'trace'=>60]);
            $lightEvidence=IAHLightingEvidence106::collect($samples['knx'],json_decode($this->ReadAttributeString('LightEvidence106'),true)?:[],time(),(bool)($knxData['gap']??false));
            $this->WriteAttributeString('LightEvidence106',IAHLightingCatalog::json($lightEvidence));
            $result['etsLightEvidence24h']=$lightEvidence;
            $result['analysisSampleCounts']=array_map('count',$samples);
            $result['exportSampleCounts']=array_count_values(array_column($recent,'kind'));
            // Enrich only existing status proposals; no new subscriptions or bus reads.
            $candidateIds=[];
            foreach($result['lightingBindings'] as $binding) if(($binding['role']??'')==='status'&&($binding['variableId']??0)>0)
                $candidateIds[]=(int)$binding['variableId'];
            $candidateProtocols=IAHHomeDiagnosticsCore::knx(array_values(array_unique($candidateIds)));
            $result['lightingBindings']=IAHHomeDiagnosticsCore::bindingEvidence($result['lightingBindings'],$candidateProtocols['instances'],$samples['knx'],$knx['addresses'],
                static function(int $id,int $expectedParent):array {
                    if(!IPS_VariableExists($id)||$expectedParent<=0||IPS_GetParent($id)!==$expectedParent) return ['available'=>false,'reason'=>'source_changed'];
                    return IAHLightingCatalog::value($id);
                });
            $result['knxObservation']=IAHHomeDiagnosticsCore::knxCoverage($result['items'],$knx['instances'],$samples['knx'],$knxData,$now,$interval);
            $result['variableObservation']=IAHHomeDiagnosticsCore::variableCoverage($result['items'],$samples['variable'],$now,$interval,$subscription,[
                'lastReceivedAt'=>(int)$this->GetBuffer('VmLastReceived'),'lastWrittenAt'=>(int)$this->GetBuffer('VmLastWritten'),
                'received'=>(int)$this->GetBuffer('VmReceived'),'errors'=>(int)$this->GetBuffer('VmWriteErrors')]);
            $aggregate=json_decode($this->ReadAttributeString('AggregateState'),true)?:[];
            $scopeHash=hash('sha256',IAHLightingCatalog::json([2,$hash,$group,$knx['addresses']]));
            $state=($aggregate['hash']??'')===$scopeHash?($aggregate['state']??[]):[];
            $state=$journal->aggregate($state,time(),(bool)($knxData['gap']??false),1024*1024,$scope);
            $this->WriteAttributeString('AggregateState',IAHLightingCatalog::json(['hash'=>$scopeHash,'state'=>$state]));
            $result['statistics']=IAHDiagnosticJournal::statistics($state,time());
            try {
                $result['irrigation']=IAHIrrigationDiagnostics120::collect($catalog,$knx,$state,$samples,$now,(bool)($knxData['gap']??false));
                $result['irrigation']['trafficWarnings']=IAHKnxTraffic121::irrigation($result['irrigation']);
                foreach($result['irrigation']['trafficWarnings'] as $cycle)
                    $result['irrigation']['findings'][]=['kind'=>'review','code'=>'irrigation_cycle121','id'=>$cycle['id'],'note'=>$cycle['ga'].' / '.$cycle['pa'].' · '.$cycle['interval'].' s · '.$cycle['note']];
                $result['findings']=array_merge($result['findings'],$result['irrigation']['findings']);
            }catch(Throwable $e){$result['irrigation']=['state'=>'unavailable','error'=>$e->getMessage(),'deviceActions'=>0];}
            $result['knxTrafficHotspots']=IAHUnifiedHouseDiagnostics::trafficHotspots($result['statistics'],$samples['knx'],$now);
            $this->storeDiagnostic('Statistics',$result['statistics']);
            $feedback=IAHHomeDiagnosticsCore::feedback($result['items'],$knx['instances'],$samples['knx']);
            $result['feedback']=$feedback['byRef'];
            $result['periodicTelegramPatterns']=IAHHomeDiagnosticsCore::recurringTelegrams($samples['knx']);
            $result['findings']=array_merge($result['findings'],$feedback['findings']);
            $adaptive=$this->cachedModule('{E7FC80FB-7CB6-48C4-AD53-8F5680C072B6}','Analysis',$id,$hash,180);
            $status=$this->cachedModule('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}','Report',$id,$hash,90);
            $result['adaptiveLighting']=$adaptive['report']??null;
            $result['lightingStatus']=$status['report']??null;
            $result['livingRoom124']=$result['lightingStatus']['livingRoom124']??IAHLivingRoomHue124::collect($rows,[IAHLightingCatalog::class,'value'],time());
            $result['statusAssociations122']=$result['lightingStatus']['overview112']['special122']??IAHLightPresentation122::report($rows,[IAHLightingCatalog::class,'value'],time(),$result['livingRoom124']['hue']);
            $result['jalousieController']=$blindController['report']??null;
            $result['houseMode']=IAHHouseMode::current();
            unset($adaptive['report'],$status['report'],$blindController['report']);
            $result['moduleSnapshots']=['adaptiveLighting'=>$adaptive,'lightingStatus'=>$status,'jalousieSteuerung'=>$blindController,'irrigation'=>['systems'=>$result['irrigation']['systems']??[],'state'=>$result['irrigation']['state']??'observed']];
            if(!in_array($result['variableObservation']['state'],['registrations_missing','metadata_ahead_of_observations','callback_without_journal'],true))
                $result['findings']=array_merge($result['findings'],IAHHomeDiagnosticsCore::correlations($rows,$samples['variable'],time(),$result['items']));
            $result['items']=IAHLivingRoomHue124::diagnosticItems(IAHLightPresentation122::diagnosticItems($result['items'],$result['statusAssociations122']),$result['livingRoom124']);
            $unmapped=[];
            foreach($samples['knx'] as $event) if(($event['kind']??'')==='knx'&&!in_array($event['ga'],$mappedAddresses,true)) $unmapped[$event['ga']]=true;
            $result['observedUnmappedKnxAddresses']=array_keys($unmapped);
            $result['lightFeedbackReview']=IAHUnifiedHouseDiagnostics::lightReview($result);
            $result['findingCounts']=array_count_values(array_column($result['findings'],'kind'));
            $result+=['schema'=>2,'mode'=>'passive','at'=>time(),'catalogId'=>$id,'catalogHash'=>$hash,'deviceActions'=>0,
                'protocols'=>$knx,'multipleTriggers'=>$triggers,'events'=>$recent,
                'coverage'=>['knx'=>$knxData['coverage'],'knxGap'=>$knxData['gap'],'knxObservation'=>$result['knxObservation']['state'],'loggerActive'=>$knxData['loggerActive']??null,
                    'trace'=>$trace['coverage'],'variableUpdates'=>defined('VM_UPDATE'),'variableObservation'=>$result['variableObservation']['state'],'eventExportLimit'=>500,'eventSourceLimits'=>['knx'=>220,'variable'=>220,'trace'=>60],'analysisWindowSeconds'=>3600,'traceWindowSeconds'=>15*60]];
            $reviewState=IAHUnifiedHouseDiagnostics::observe(json_decode($this->ReadAttributeString('ReviewExportState'),true)?:[],$result['findings'],time(),$hash);
            $this->WriteAttributeString('ReviewExportState',IAHLightingCatalog::json($reviewState));
            $result['reviewChanges']=IAHUnifiedHouseDiagnostics::changes($reviewState);
            $result['timerMonitoring']=$this->timerReport125();
            $result['stability131']=$this->stabilityReport131();
            $this->storeDiagnostic('Report',$result);
            $this->SetValue('Summary',count($result['items']).' Licht/Sensor-Katalogeinträge, '.($result['jalousien']['counts']['devices']??0).' Jalousien, '.($result['findingCounts']['review']??0).' zu prüfen, '.($result['findingCounts']['info']??0).' Informationen, '.count($recent).' Ereignisse. Keine Geraeteaktionen.');
            $this->WriteAttributeString('CatalogHash',$hash);
        } catch(Throwable $e) {
            if(self::lostInterface($e))throw $e;
            if($e instanceof IAHDiagnosticStorageUnavailable){$this->SetValue('Summary','Diagnosespeicher: '.$e->getMessage().' – letzter Bericht bleibt erhalten.');return;}
            $this->subscribe([]);
            $this->SetValue('Summary','Diagnose unvollstaendig: '.$e->getMessage());
            $this->SetValue('Report','{}');
            $this->SetValue('RoomReport','{}');
            $this->SetValue('Statistics','{}');
        }
    }


    private function storeDiagnostic(string $kind,array $data): void
    {
        $lock='IAHHomeDiagnosticsStore'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,1000))throw new IAHDiagnosticStorageUnavailable('Diagnosespeicher beschäftigt.');
        try{
            $snapshot=new IAHDiagnosticSnapshot107($this->InstanceID);
            $payload=$snapshot->encode($kind,$data,(string)$this->GetValue($kind));
            $this->SetValue($kind,$payload);
            if((string)$this->GetValue($kind)!==$payload)throw new RuntimeException('Diagnosemanifest Schreibprüfung fehlgeschlagen.');
        }catch(Throwable $e){if(self::lostInterface($e))throw $e;throw new IAHDiagnosticStorageUnavailable($e->getMessage(),0,$e);}finally{IPS_SemaphoreLeave($lock);}
    }

    private function readDiagnostic(string $kind): array
    {
        $snapshot=new IAHDiagnosticSnapshot107($this->InstanceID);
        $raw=(string)$this->GetValue($kind);
        try{return $snapshot->decode($kind,$raw);}
        catch(Throwable $e){
            // A second timer may have published and rotated the old slot; retry only with a new manifest.
            $next=(string)$this->GetValue($kind);
            if($next!==$raw)return $snapshot->decode($kind,$next);
            throw $e;
        }
    }

    private function knxBusReport132(?array $state=null):array
    {
        if($state===null){
            $cursor=json_decode($this->ReadAttributeString('KnxCursor'),true)?:[];
            $state=IAHKnxBus132::unpack($cursor['bus132']??null);
        }
        $baseline=json_decode($this->ReadAttributeString('KnxBaseline132'),true)?:[];
        if(($baseline['startedAt']??null)!==($state['startedAt']??0))$baseline=[];
        $r=IAHKnxBus132::report($state,time(),IAHKnxBus132::names($this->ReadPropertyString('KnxNames132')),$baseline);
        $r['state']=!$this->ReadPropertyBoolean('Active')?'disabled':(empty($r['at'])?'not_started':(time()-$r['at']>180?'stale':(!$r['loggerActive']?'logger_inactive':'observing')));
        return $r;
    }

    public function GetKnxBus132():string
    {
        return IAHLightingCatalog::json($this->knxBusReport132());
    }

    public function SaveKnxBaseline132():string
    {
        $r=$this->knxBusReport132();
        $count=$r['comparison']['current24Complete'];
        if($r['state']!=='observing'||$count===null)return 'Noch keine 24 vollständigen Beobachtungsstunden ohne erkannte Lücke.';
        $this->WriteAttributeString('KnxBaseline132',IAHLightingCatalog::json(['at'=>time(),'end'=>intdiv(time(),3600)*3600,'count'=>$count,'startedAt'=>$r['startedAt']]));
        return 'Vergleichsbasis gespeichert: '.$count.' Telegrammzeilen in 24 vollständigen Stunden. Keine Geräteaktion.';
    }
    public function GetReport(): string
    {
        return IAHLightingCatalog::json($this->readDiagnostic('Report'));
    }

    /** Read cached module reports only. Never invoke a timer or action on another instance. */
    private function cachedModule(string $module,string $ident,int $catalogId,string $hash,int $maxAge,bool $controller=false): array
    {
        $items=[];
        foreach(IPS_GetInstanceListByModuleID($module) as $instance) {
            try {
                $c=json_decode(IPS_GetConfiguration($instance),true)?:[];
                $raw=IAHUnifiedHouseDiagnostics::variable($instance,$ident);
                $items[]=['instance'=>$instance,'active'=>($c['Active']??false)===true,'publishKNX'=>$c['PublishKNX']??null,'report'=>is_string($raw)?(json_decode($raw,true)?:[]):[]];
            }catch(Throwable $e){$items[]=['instance'=>$instance,'active'=>false];}
        }
        return IAHUnifiedHouseDiagnostics::snapshot($items,$catalogId,$hash,time(),$maxAge,$controller,$module==='{E7FC80FB-7CB6-48C4-AD53-8F5680C072B6}')+['report'=>null];
    }

    /** Create or overwrite precisely one local, hidden document owned by this diagnostic instance. */
    public function ExportComplete(): string
    {
        $exportLock='IHDCompleteExport'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($exportLock,0))return 'Ein Gesamtexport läuft bereits.';
        try {
            if(!$this->ReadPropertyBoolean('Active'))throw new RuntimeException('Hausdiagnose aktivieren.');
            $report=$this->readDiagnostic('Report');
            $catalogId=(int)($report['catalogId']??0);
            if(!$catalogId||time()-(int)($report['at']??0)>max(180,$this->ReadPropertyInteger('Interval')*3))
                throw new RuntimeException('Bitte Diagnose + Inventar aktualisieren und anschließend erneut exportieren.');
            [$catalog,$hash]=IAHLightingCatalog::read($catalogId);
            if($hash!==($report['catalogHash']??''))throw new RuntimeException('RoomsCatalog wurde geändert; bitte Diagnose aktualisieren.');
            // Refresh snapshots by reading the cached variables, not by executing other modules.
            $adapt=$this->cachedModule('{E7FC80FB-7CB6-48C4-AD53-8F5680C072B6}','Analysis',$catalogId,$hash,180);
            $status=$this->cachedModule('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}','Report',$catalogId,$hash,90);
            $report['adaptiveLighting']=$adapt['report'];$report['lightingStatus']=$status['report'];
            try{$report['etsLightStatus']=IAHLightingMigration104::inventory();$report['etsLightTelegramReview']=array_values($report['etsLightEvidence24h']['rows']??[]);$report['priorityFeedback']=IAHLightingPriority::review([IAHLightingCatalog::class,'value']);}catch(Throwable $e){$report['etsLightStatus']=['error'=>$e->getMessage()];}
            $blindController=$this->cachedModule(IAHJalousieCore::MODULE,'Report',$catalogId,$hash,180,true);
            $report['jalousieController']=$blindController['report']??null;
            $report['blindKnx']=IJSBlindTelegramWindow::evidence(json_decode($this->GetBuffer('BlindKnx'),true)?:[],
                $report['jalousieController']['recentCommands']??[],time());
            unset($adapt['report'],$status['report'],$blindController['report']);
            $report['moduleSnapshots']=['adaptiveLighting'=>$adapt,'lightingStatus'=>$status,'jalousieSteuerung'=>$blindController,'irrigation'=>['systems'=>$report['irrigation']['systems']??[],'state'=>$report['irrigation']['state']??'observed']];
            $room=trim($this->ReadPropertyString('ReportRoom'));
            $roomReport=null;
            if($room!=='')try{$roomReport=json_decode($this->ExportRoom($room),true);}catch(Throwable $e){$roomReport=['state'=>'unavailable','room'=>$room];}
            $editIds=[];
            foreach(IPS_GetInstanceListByModuleID('{0AD6D448-0E89-4F15-AC66-2B6698E5AA60}') as $rcc)
                if(IAHLightingCatalog::configuratorProperty($rcc,'RoomsCatalogScriptID')===$catalogId){$editId=IAHLightingCatalog::configuratorProperty($rcc,'RoomsCatalogEditScriptID');if($editId!==null)$editIds[]=$editId;}
            $editIds=array_values(array_unique(array_filter($editIds)));
            $edit=count($editIds)===1&&$editIds[0]!==$catalogId?IAHUnifiedHouseDiagnostics::readCatalog($editIds[0],false):['state'=>'missing_or_ambiguous'];
            $alexa=[];
            foreach(IPS_GetInstanceListByModuleID('{F528D4D0-5729-4315-AE88-9BBABDBD0392}') as $instance) {
                try {
                    $c=json_decode(IPS_GetConfiguration($instance),true)?:[];
                    $selected=array_intersect_key($c,array_flip(['LOG_LEVEL','KIIntentEnabled','KIModelSelection','KIAdaptiveAnalysisEnabled','VoiceRulesAiReadOnlyEnabled','KIHousePreferAI','HomeAgentVoiceEnabled','HomeAgentVoiceRouteCommands','KIDetailedQueryDiagnostics','KIFullDeviceDiagnosticsEnabled','KIArchiveControlId','OpenAICostSyncEnabled','OwnAudioEnabled','OwnAudioQueueEnabled','HomeConnectEnabled','TilePerformanceDiagnostics','VisuDebugEnabled','SystemConfigScriptId']));
                    $settings=IAHUnifiedHouseDiagnostics::child($instance,'iahSettings');
                    $systemProd=(int)($c['SystemConfigScriptId']??0);
                    if(!$systemProd||!IPS_ScriptExists($systemProd))$systemProd=$settings?IAHUnifiedHouseDiagnostics::child($settings,'iahSystemConfiguration'):0;
                    $systemEdit=$settings?IAHUnifiedHouseDiagnostics::child($settings,'iahSystemConfigurationEdit'):0;
                    $log=IAHUnifiedHouseDiagnostics::variable($instance,'logRecent');
                    $windNotice=null;
                    try{
                        if(function_exists('IAH_WindNoticeDiagnostics'))$windNotice=json_decode(IAH_WindNoticeDiagnostics($instance),true);
                    }catch(Throwable $e){}
                    $diag=IAHUnifiedHouseDiagnostics::child($instance,'iahDiag');
                    $lastVoice=$diag?json_decode((string)IAHUnifiedHouseDiagnostics::variable($diag,'iahLastVoiceInteraction'),true):null;
                    $lastInteraction=$diag?json_decode((string)IAHUnifiedHouseDiagnostics::variable($diag,'iahLastAlexaInteraction'),true):null;
                    $renderer=IAHUnifiedHouseDiagnostics::child($instance,'iahRenderers');
                    $action=$renderer?IAHUnifiedHouseDiagnostics::child($renderer,'iahActionEntry'):0;
                    $action=$action?:IAHUnifiedHouseDiagnostics::child($instance,'iahActionEntry');
                    $routes=[];
                    foreach(IPS_GetInstanceListByModuleID('{F14921A2-405D-4576-A389-95FB9A5CD730}') as $intent){
                        try{
                            $name=(string)IPS_GetProperty($intent,'IntentName');
                            if(!in_array(strtolower($name),['gethaus','hausbefehlintent','homeagentfrageintent'],true))continue;
                            $script=(int)IPS_GetProperty($intent,'Patami_IPS_Services_Alexa_Skills_Custom_Intents_Custom_ScriptIntent_ScriptID');
                            $source=$script&&IPS_ScriptExists($script)?(string)IPS_GetScriptContent($script):'';
                            $routes[]=['intent'=>$name,'instance'=>$intent,'script'=>$script,'matchesModuleAction'=>$script===$action&&$action>0,
                                'centralBlindVoice'=>str_contains($source,'// IAH_CENTRAL_BLIND_VOICE_BEGIN'),
                                'centralBlindVoiceV101'=>str_contains($source,'// IAH_CENTRAL_BLIND_VOICE_V101')];
                        }catch(Throwable $ignored){}
                    }
                    $alexa[]=['voiceRouting'=>['actionScript'=>$action,'bridgeAvailable'=>function_exists('IJS_VoiceCommand'),'intents'=>$routes,
                            'lastVoice'=>$lastVoice,'lastInteraction'=>$lastInteraction],
                        'windNotice'=>$windNotice,'instance'=>$instance,'status'=>IPS_GetInstance($instance)['InstanceStatus']??null,'configuration'=>$selected,
                        'roomsCatalogId'=>$settings?IAHUnifiedHouseDiagnostics::child($settings,'roomsCatalog'):0,
                        'systemConfiguration'=>IAHUnifiedHouseDiagnostics::readCatalog($systemProd,false),'systemConfigurationEdit'=>IAHUnifiedHouseDiagnostics::readCatalog($systemEdit,false),
                        'skillActive'=>IAHUnifiedHouseDiagnostics::variable($instance,'skillActive'),
                        'widgetDiagnostics'=>json_decode((string)IAHUnifiedHouseDiagnostics::variable($instance,'WidgetDiagnosticReport'),true),
                        'recentLog'=>is_string($log)?IAHUnifiedHouseDiagnostics::recentLogs($log):[],
                        'logAvailable'=>is_string($log)];
                }catch(Throwable $e){$alexa[]=['instance'=>$instance,'state'=>'unavailable'];}
            }
            $heating=[];
            foreach(IPS_GetInstanceListByModuleID('{D3C9DDB1-3DC9-4517-A478-1049E405B4BB}') as $instance) {
                try {
                    $raw=IAHUnifiedHouseDiagnostics::variable($instance,'DiagnosticReport');
                    $h=is_string($raw)&&strlen($raw)<=2*1024*1024?json_decode($raw,true):null;
                    $heating[]=['instance'=>$instance,'state'=>is_array($h)?'cached':'unavailable','report'=>is_array($h)?$h:null];
                }catch(Throwable $e){$heating[]=['instance'=>$instance,'state'=>'unavailable'];}
            }
            $state=json_decode($this->ReadAttributeString('ReviewExportState'),true)?:[];
            // Compare against the exact report being written, even if a passive timer ran in between.
            $state=IAHUnifiedHouseDiagnostics::observe($state,$report['findings']??[],(int)$report['at'],$hash);
            try{$health=IAHHouseHealth::scan($report['jalousieController']??[],time());}
            catch(Throwable $e){$health=['state'=>'unavailable'];}
            try{$health['integrity']=$this->collectIntegrity();}catch(Throwable $e){$health['integrity']=['state'=>'unavailable'];}
            $builds=$this->captureBuilds();
            $lib=json_decode((string)file_get_contents(__DIR__.'/../library.json'),true);
            $warnings=IAHUnifiedHouseDiagnostics::classify(IAHUnifiedHouseDiagnostics::systemWarnings(IPS_GetLogDir()),
                $builds,(int)($state['baselineAt']??0),time(),$lib['id']);
            $warnings=IAHUnifiedHouseDiagnostics::blindCleanupContext($warnings,$report['jalousieController']??[]);
            $warnings['comparison']=IAHUnifiedHouseDiagnostics::warningSummary($warnings['messages']??[],(int)($state['baselineAt']??0),time());
            $report['timerMonitoring']=$this->timerReport125();
            $report['stability131']=$this->stabilityReport131();
            $report['knxBus132']=$this->knxBusReport132();
            $report['lightingGatewayReview']=IAHLightingMigration105::gatewayReview($warnings['incidents']??[]);
            $report['knxTraffic121']=['timeouts'=>IAHKnxTraffic121::timeouts($warnings['incidents']??[]),'maintenance'=>IAHKnxMaintenance121::statuses(),'deviceActions'=>0];
            $report['irrigation']['archiveHistory121']=IAHIrrigationHistory121::collect($catalog,$report['irrigation']['rows']??[],time());
            $this->WriteAttributeString('IrrigationHistory121',IAHLightingCatalog::json(['hash'=>$hash,'history'=>$report['irrigation']['archiveHistory121']]));
            $report['maintenance110']=['actor158'=>IAHLegacyMaintenance110::actor158(),'patches'=>IAHLegacyMaintenance110::statuses(),'glastaster'=>IAHLegacyMaintenance110::gateway($warnings['incidents']??[])];
            $report['smartLegacyReview']=IAHLightingEvidence106::legacyReview(IAHLightingCatalog::rows($catalog),IAHLightingBindings::inventory(),[IAHLightingCatalog::class,'value']);
            $report['glastasterFeedbackReview']=IAHLightingEvidence106::keypadReview($report['lightingStatus']??[],$report['etsLightEvidence24h']??[]);
            $report['legacyLightScripts']=IAHLightingEvidence106::scripts();
            $report['legacyLightReview107']=IAHLightingReview107::legacy();
            $report['wledHall109']=IAHLightingReview109::hall(time());
            $pairs109=IAHLightingReview109::switches([],time(),$report['wledHall109']);
            $report['smartPairs107']=$report['lightingStatus']['smartPairs107']??$pairs109;
            $report['smartPairs107']=array_values(array_merge(array_filter($report['smartPairs107'],static fn($v)=>($v['instance']??0)!==IAHLightingReview109::INSTANCE),array_filter($pairs109,static fn($v)=>($v['instance']??0)===IAHLightingReview109::INSTANCE)));
            $rows122=IAHLightingCatalog::rows($catalog);
            $report['livingRoom124']=$report['lightingStatus']['livingRoom124']??IAHLivingRoomHue124::collect($rows122,[IAHLightingCatalog::class,'value'],time());
            $report['statusAssociations122']=$report['lightingStatus']['overview112']['special122']??IAHLightPresentation122::report($rows122,[IAHLightingCatalog::class,'value'],time(),$report['livingRoom124']['hue']);
            $report['groupReview108']=IAHLightingReview109::groups($rows122,$report['statusAssociations122']);
            $report['items']=IAHLivingRoomHue124::diagnosticItems(IAHLightPresentation122::diagnosticItems($report['items']??[],$report['statusAssociations122']),$report['livingRoom124']);
            try{$report['legacyDependencies108']=IAHLegacyMaintenance110::cleanup();}catch(Throwable $e){$report['legacyDependencies108']=['error'=>$e->getMessage()];}
            $report['badReturnRoute107']=IAHLightingReview107::badRoute();
            $report['legacyPatches108']=['bad'=>IAHLegacyLightingPatch108::status(IAHLegacyLightingPatch108::BAD),'heating'=>IAHLegacyLightingPatch108::status(IAHLegacyLightingPatch108::HEATING)];
            $houseMode=IAHHouseMode::current();
            $report['houseMode']=$houseMode;
            if(isset($houseMode['instance'])){
                $raw=IAHUnifiedHouseDiagnostics::variable((int)$houseMode['instance'],'Report');
                $houseMode['report']=is_string($raw)?json_decode($raw,true):null;
            }
            $result=['schema'=>'IAH-house-diagnostics-1','generatedAt'=>date(DATE_ATOM),'catalogId'=>$catalogId,'catalogHash'=>$hash,
                'deviceActions'=>0,'scope'=>'Lokale Diagnose: alle Katalog-Domänen, Licht, Jalousien, KNX/Hue/WLED, Alexa, Heizungsanalyse soweit verfügbar. Keine Roh-Zugangsdaten.',
                'houseDiagnostics'=>$report,'selectedRoomDiagnostics'=>$roomReport,'reviewChanges'=>IAHUnifiedHouseDiagnostics::changes($state),
                'roomsCatalog'=>['prod'=>['id'=>$catalogId,'hash'=>$hash,'catalog'=>$catalog],
                    'edit'=>$edit,'sameContent'=>isset($edit['hash'])?$edit['hash']===$hash:null,'bindings'=>IAHUnifiedHouseDiagnostics::catalogVariables($catalog)],
                'alexaHaussteuerung'=>$alexa,'adaptiveHeating'=>$heating,
                'timerMonitoring'=>$this->timerReport125(true),'stability131'=>$report['stability131'],'houseMode'=>$houseMode,'symconWarnings'=>$warnings,'systemHealth'=>$health,'installedLibraries'=>$builds,'houseBuild'=>$lib['build']];
            // Stream redacted JSON directly to disk. No full-size redacted array, JSON or base64 copy.
            unset($report,$catalog,$roomReport,$edit,$alexa,$heating,$health,$warnings,$rows122,$pairs109);
            $media=IAHUnifiedHouseDiagnostics::child($this->InstanceID,'CompleteDiagnosticFile');
            $file='media/Hausanalyse-'.$this->InstanceID.'.txt';
            if(!$media){
                $media=IPS_CreateMedia(5);
                IPS_SetParent($media,$this->InstanceID);IPS_SetIdent($media,'CompleteDiagnosticFile');IPS_SetName($media,'Hausanalyse.txt');
                IPS_SetHidden($media,true);
                if(!IPS_SetMediaFile($media,$file,false))throw new RuntimeException('Medienpfad konnte nicht eingerichtet werden.');
            }elseif(!IPS_MediaExists($media)||(int)(IPS_GetMedia($media)['MediaType']??-1)!==5||basename(str_replace('\\','/',(string)(IPS_GetMedia($media)['MediaFile']??'')))!==basename($file))
                throw new RuntimeException('Vorhandenes Exportobjekt ist nicht die erwartete Diagnosedatei.');
            $absolute=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$file);
            $mediaPath=str_replace('\\','/',(string)(IPS_GetMedia($media)['MediaFile']??''));
            if(strcasecmp($mediaPath,$file)!==0&&strcasecmp($mediaPath,str_replace('\\','/',$absolute))!==0)
                throw new RuntimeException('Diagnosemedium ist nicht an den erwarteten lokalen Pfad gebunden.');
            if(!IPS_SetMediaCached($media,false))throw new RuntimeException('Dateibasierter Medienmodus konnte nicht eingerichtet werden.');
            $bytes=IAHHouseDiagnosticsStream135::write($absolute,$result);
            unset($result);
            if(!IPS_SendMediaEvent($media))throw new RuntimeException('Datei geschrieben, aber Medienaktualisierung fehlgeschlagen.');
            $this->WriteAttributeString('ReviewExportState',IAHLightingCatalog::json(IAHUnifiedHouseDiagnostics::exported($state)));
            return 'Hausanalyse.txt erstellt (Medienobjekt #'.$media.', '.round($bytes/1024/1024,2).' MB). Im Objektbaum öffnen oder herunterladen. Nur diese eine Datei weitergeben.';
        }catch(Throwable $e){return 'Gesamtexport nicht verfügbar: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave($exportLock);}
    }

    public function GetVoiceSummary(int $catalogId): string
    {
        if (!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('AllowVoiceSummary')) return '{}';
        try{$report=$this->readDiagnostic('Report');}catch(Throwable $e){return '{}';}
        if (($report['catalogId']??0)!==$catalogId || time()-(int)($report['at']??0)>max(180,$this->ReadPropertyInteger('Interval')*3)) return '{}';
        // A report from before a PROD catalog edit is not evidence for the current inventory.
        try { [, $hash]=IAHLightingCatalog::read($catalogId); }
        catch(Throwable $e){return '{}';}
        if(($report['catalogHash']??'')!==$hash||($report['deviceActions']??-1)!==0)return '{}';
        $rooms=[];$refs=[];$huePower=[];$statusQuality=[];$statusDetails=[];$smartStatus=[];
        foreach($report['items']??[] as $item){
            $key=(string)($item['room']??'');
            if($key==='')continue;
            $rooms[$key]??=['name'=>(string)($item['roomLabel']??$key),'count'=>0,'findings'=>0,'codes'=>[],'lighting'=>[],'huePower'=>[],'statusQuality'=>[],'statusDetails'=>[]];
            $rooms[$key]['count']++;
            $refs[$item['ref']??'']=$key;
            if(isset($item['states']['status']['quality'])) {
                $quality=$item['states']['status']['quality'];
                $statusQuality[$quality]=($statusQuality[$quality]??0)+1;
                $rooms[$key]['statusQuality'][$quality]=($rooms[$key]['statusQuality'][$quality]??0)+1;
                $state=$item['states']['status'];
                $detail=['title'=>$item['title'],'quality'=>$quality,'value'=>$state['value']??null,'partial'=>!empty($state['partial']),'updated'=>$state['updated']??0];
                if(isset($item['presentationType122']))$detail+=['type'=>$item['presentationType122'],'state'=>$state['state']??'Unbekannt','reason'=>$state['reason']??''];
                if(count($rooms[$key]['statusDetails'])<20) $rooms[$key]['statusDetails'][]=$detail;
                if(count($statusDetails)<20) $statusDetails[]=$detail+['room'=>$rooms[$key]['name']];
            }
            if(isset($item['huePower'])) {
                $states=$item['huePower']['counts']??[];
                if(empty($item['huePower']['valid'])) $states=['invalid'=>1];
                foreach($states as $state=>$number) {
                    $huePower[$state]=($huePower[$state]??0)+(int)$number;
                    $rooms[$key]['huePower'][$state]=($rooms[$key]['huePower'][$state]??0)+(int)$number;
                }
            }
        }
        foreach($report['smartLighting']['items']??[] as $ref=>$state){
            $key=$refs[$ref]??'';
            $kind=($state['quality']??'')==='cached_feedback'?'cached':(($state['value']??null)===true?'on':(($state['value']??null)===false?'off':'unknown'));
            $smartStatus[$kind]=($smartStatus[$kind]??0)+1;
            if(isset($rooms[$key]))$rooms[$key]['smartStatus'][$kind]=($rooms[$key]['smartStatus'][$kind]??0)+1;
        }
        $codes=[];
        foreach($report['findings']??[] as $finding){
            if(($finding['kind']??'')!=='review')continue;
            $code=(string)($finding['code']??'unknown');
            $codes[$code]=($codes[$code]??0)+1;
            $keys=[];
            foreach(array_merge([$finding['ref']??''],$finding['refs']??[]) as $ref)
                if(isset($refs[$ref]))$keys[$refs[$ref]]=true;
            foreach(array_keys($keys) as $key){
                $rooms[$key]['findings']++;
                $rooms[$key]['codes'][$code]=($rooms[$key]['codes'][$code]??0)+1;
            }
        }
        $readiness=['day'=>0,'night'=>0,'motionMissing'=>0,'rotationActivation'=>0,'sceneRules'=>0];
        foreach($report['adaptiveLighting']['items']??[] as $item){
            $key=$item['room']??'';$proposal=(string)($item['proposal']??'unknown');
            if(isset($rooms[$key]))$rooms[$key]['lighting'][$proposal]=($rooms[$key]['lighting'][$proposal]??0)+1;
            if($proposal==='linked'||!empty($item['statusOnly'])||empty($item['profiles']))continue;
            $counts=['day'=>!empty($item['enabled'])&&!empty($item['profiles']['day']['allowed']),
                'night'=>!empty($item['enabled'])&&!empty($item['profiles']['night']['allowed']),
                'motionMissing'=>empty($item['motionRef']),'rotationActivation'=>str_ends_with(($item['rotation']??''),'activation'),
                'sceneRules'=>!empty($item['profiles']['day']['sceneProfiles'])||!empty($item['profiles']['night']['sceneProfiles'])||!empty($item['profiles']['day']['scenes'])||!empty($item['profiles']['night']['scenes'])||!empty($item['profiles']['day']['colors'])||!empty($item['profiles']['night']['colors'])];
            foreach($counts as $k=>$v)if($v){
                $readiness[$k]++;
                if(isset($rooms[$key]))$rooms[$key]['lightingReadiness'][$k]=($rooms[$key]['lightingReadiness'][$k]??0)+1;
            }
        }
        $sub=$report['variableObservation']['subscription']??[];
        $filter=$report['knxObservation']['lastFilterRead']??[];
        $timer=$this->timerReport125();
        return IAHLightingCatalog::json(['timerMonitoring'=>array_intersect_key($timer,array_flip(['at','state','complete','total','sampled','counts','logState'])),'count'=>count($report['items']??[]),
            'findings'=>$report['findingCounts']['review']??count($report['findings']??[]),
            'information'=>$report['findingCounts']['info']??0,'codes'=>$codes,'rooms'=>$rooms,
            'events'=>count($report['events']??[]),'smartStatus'=>$smartStatus,'huePower'=>$huePower,'statusQuality'=>$statusQuality,'statusDetails'=>$statusDetails,'lighting'=>$report['adaptiveLighting']['counts']??null,'lightingReadiness'=>$readiness,'reviewChanges'=>['new'=>count($report['reviewChanges']['newSinceLastExport']??[])],
            'coverage'=>$report['coverage'],'registration'=>['active'=>$sub['active']??null,'expected'=>$sub['expected']??null],
            'knxFilter'=>['accepted'=>$filter['acceptedRows']??null,'read'=>$filter['rawRowsRead']??null],
            'at'=>$report['at']]);
    }

    public function InstallKnxMaintenance121(): string
    {
        if(function_exists('IPS_HasChanges')&&IPS_HasChanges($this->InstanceID))return 'Bitte offene Einstellungen übernehmen.';
        return IAHKnxMaintenance121::install();
    }

    /** Explicit read, never executes on the observe timer or when opening the form. */
    public function RefreshIrrigationHistory121(): string
    {
        try{
            $r=$this->readDiagnostic('Report');
            $id=(int)($r['catalogId']??0);
            if(!$id)return 'Bitte zuerst Diagnose + Inventar aktualisieren.';
            [$catalog,$hash]=IAHLightingCatalog::read($id);
            if(($r['catalogHash']??'')!==$hash)return 'Katalog geändert: bitte zuerst Diagnose aktualisieren.';
            $history=IAHIrrigationHistory121::collect($catalog,$r['irrigation']['rows']??[],time());
            $this->WriteAttributeString('IrrigationHistory121',IAHLightingCatalog::json(['hash'=>$hash,'history'=>$history]));
            $this->RefreshConfigurationResults();
            return 'Archiv lesend geprüft: '.$history['state'].'. Keine Geräteaktion.';
        }catch(Throwable $e){return 'Archivprüfung fehlgeschlagen: '.$e->getMessage();}
    }

    public function InstallMaintenance110(): string
    {
        return IAHLegacyMaintenance110::install();
    }

    public function PreviewLightCleanup110(): string
    {
        $rows=IAHLegacyMaintenance110::cleanup();$values=[];
        foreach($rows as $row)$values[]=['id'=>$row['id'],'name'=>$row['name'],'refs'=>implode(', ',array_merge($row['scriptRefs']??[],$row['links']??[],$row['actions']??[])),
            'events'=>implode(', ',array_map(static fn($v)=>$v['id'].(!empty($v['active'])?' (aktiv)':''),$row['events']??[])),'result'=>$row['result']];
        $this->UpdateFormField('Cleanup110','values',json_encode($values,JSON_UNESCAPED_UNICODE));
        return 'Abhängigkeiten geprüft. Keine Löschung oder Deaktivierung.';
    }

    public function InstallHeatingDisplay108(): string
    {
        return IAHLegacyLightingPatch108::install(IAHLegacyLightingPatch108::HEATING);
    }

    public function RefreshInventory(): void
    {
        if(!$this->ReadPropertyBoolean('Active')) return;
        $this->WriteAttributeString('Inventory','{}');
        $this->Tick();
    }

    private static function eventFilter(array $ids,array $addresses): callable
    {
        $idSet=array_fill_keys($ids,true);$gaSet=array_fill_keys($addresses,true);
        return static function(array $e)use($idSet,$gaSet):bool {
            if(($e['kind']??'')==='knx') return isset($gaSet[$e['ga']??'']);
            return isset($idSet[(int)($e['id']??$e['observedFor']??0)]);
        };
    }

    /** The console button uses the saved property, not a transient form variable. */
    public function ExportSelectedRoom(): string
    {
        $room=trim($this->ReadPropertyString('ReportRoom'));
        if($room==='') return 'Bitte einen Raum auswählen und übernehmen.';
        if(!$this->ReadPropertyBoolean('Active')) return 'Diagnose ist deaktiviert.';
        try {
            $this->ExportRoom($room);
            return 'Raumdiagnose JSON Export aktualisiert.';
        } catch(RuntimeException $e) {
            return $e->getMessage();
        }
    }

    /** Explicit room export reads the retained journal before imposing the event cap. */
    public function ExportRoom(string $room): string
    {
        if(!$this->ReadPropertyBoolean('Active')) return '{}';
        $report=$this->readDiagnostic('Report');
        if(time()-(int)($report['at']??0)>max(180,$this->ReadPropertyInteger('Interval')*3)) throw new RuntimeException('Bitte Diagnose aktualisieren.');
        $items=array_values(array_filter($report['items']??[],static fn($r)=>($r['room']??'')===$room));
        $blinds=array_values(array_filter($report['jalousien']['items']??[],static fn($r)=>($r['room']??'')===$room));
        if(!$items&&!$blinds) throw new RuntimeException('Raum nicht im aktuellen Diagnosebericht.');
        $allItems=array_merge($items,$blinds);
        $refs=array_fill_keys(array_column($allItems,'ref'),true);
        $ids=[];foreach($allItems as $item) foreach($item['ids'] as $id) if($id>0) $ids[$id]=$id;
        $protocols=array_values(array_filter($report['protocols']['instances']??[],static fn($p)=>isset($ids[$p['id']])));
        $ga=[];foreach($protocols as $p) foreach($p['ga']??[] as $address) $ga[$address]=$address;
        $supplementary=IAHHomeDiagnosticsCore::roomKnxCandidates($room,$report['items']??[],$report['discovery']??[],$report['protocols']['instances']??[]);
        $ga=array_values($ga);$ids=array_values($ids);
        $ga=array_values(array_unique(array_merge($ga,array_column($supplementary,'ga'))));
        $filter=self::eventFilter($ids,$ga);
        $journal=new IAHDiagnosticJournal($this->InstanceID);
        $now=time();
        $fresh=static fn(array $e):bool=>$filter($e)&&($e['time']??0)>=$now-(($e['kind']??'')==='trace'?15*60:24*3600);
        $samples=$journal->recentByKind(['knx'=>1200,'variable'=>1200,'trace'=>100],$fresh,true);
        $events=IAHDiagnosticJournal::exportByKind($samples,['knx'=>450,'variable'=>450,'trace'=>100]);
        $findings=array_values(array_filter($report['findings']??[],static function($f)use($refs,$ids) {
            if(isset($refs[$f['ref']??''])) return true;
            foreach($f['refs']??[] as $r) if(isset($refs[$r])) return true;
            return in_array((int)($f['id']??$f['commandId']??0),$ids,true);
        }));
        $aggregate=json_decode($this->ReadAttributeString('AggregateState'),true)?:[];
        $keys=[];foreach($ids as $id) $keys['variable:'.$id]=true;
        foreach($ga as $address) $keys['knx:'.$address]=true;
        $data=['schema'=>2,'mode'=>'passive','catalogId'=>$report['catalogId'],'catalogHash'=>$report['catalogHash'],'at'=>time(),
            'room'=>$room,'roomLabel'=>$allItems[0]['roomLabel']??$room,'deviceActions'=>0,'items'=>$items,'jalousien'=>$blinds,'findings'=>$findings,
            'jalousieController'=>array_values(array_filter($report['jalousieController']['items']??[],static fn($a)=>($a['room']??'')===$room)),
            'houseMode'=>$report['houseMode']??null,
            'protocols'=>$protocols,'supplementaryKnxAddresses'=>$supplementary,'feedback'=>array_intersect_key($report['feedback']??[],$refs),
            'multipleTriggers'=>array_values(array_filter($report['multipleTriggers']??[],static fn($t)=>in_array($t['id'],$ids,true))),
            'lightingBindings'=>array_values(array_filter($report['lightingBindings']??[],static fn($p)=>isset($refs[$p['ref']]))),
            'bindingConflicts'=>array_values(array_filter($report['bindingConflicts']??[],static fn($p)=>isset($refs[$p['ref']]))),
            'groupSuggestions'=>array_values(array_filter($report['groupSuggestions']??[],static fn($p)=>isset($refs[$p['ref']]))),
            'adaptiveLighting'=>array_values(array_filter($report['adaptiveLighting']['items']??[],static fn($a)=>isset($refs[$a['ref']]))),
            'knxObservationHousewide'=>$report['knxObservation']??[],
            'variableObservationHousewide'=>array_diff_key($report['variableObservation']??[],['metadataAheadIds'=>true]),
            'periodicTelegramPatterns'=>IAHHomeDiagnosticsCore::recurringTelegrams($samples['knx']),'events'=>$events,'analysisSampleCounts'=>array_map('count',$samples),'exportSampleCounts'=>array_count_values(array_column($events,'kind')),
            'statistics'=>IAHDiagnosticJournal::statistics($aggregate['state']??[],time(),$keys),
            'coverage'=>['eventExportLimit'=>1000,'eventSourceLimits'=>['knx'=>450,'variable'=>450,'trace'=>100],'filter'=>'catalog_room_ids_ga_and_name_candidates','note'=>'Katalogvariablen und zugeordnete KNX-Adressen plus bereits erfasste KNX-Namenskandidaten. Namenskandidaten sind keine bestätigten Zuordnungen; weitere Adressen können fehlen. Gemeinsam genutzte Adressen können mehreren Räumen gehören.']];
        $json=IAHLightingCatalog::json($data);$this->storeDiagnostic('RoomReport',$data);
        return $json;
    }

    public function GetConfigurationForm(): string
    {
        try{$report=$this->readDiagnostic('Report');}catch(Throwable $e){$report=[];$snapshotError=$e->getMessage();}
        $cachedHistory=json_decode($this->ReadAttributeString('IrrigationHistory121'),true)?:[];
        $history=($cachedHistory['hash']??null)===($report['catalogHash']??'')?($cachedHistory['history']??[]):[];
        $archiveRows=[];
        foreach($history['rows']??[] as $r){
            $run=$r['lastCompleteRun']??null;
            $archiveRows[]=['device'=>$r['device'],'id'=>$r['id'],'state'=>$r['state'],
                'last'=>$run?date('d.m.Y H:i',(int)$run['start']):'—','duration'=>$run?round($run['seconds']/60,1).' min':'—',
                'count'=>$r['observedCompleteRuns']??0,'note'=>!empty($r['limitReached'])?'Stichprobe begrenzt':'Lokaler Modulstatus'];
        }
        $titles=[];$rooms=[];$itemsByRef=[];$idRooms=[];
        foreach(array_merge($report['items']??[],$report['jalousien']['items']??[]) as $item) {
            $titles[$item['ref']]=$item['title'];$itemsByRef[$item['ref']]=$item;
            $rooms[$item['room']]=$item['roomLabel']??$item['room'];
            foreach($item['ids'] as $id) if($id>0) $idRooms[$id][$item['room']]=true;
        }
        asort($rooms,SORT_NATURAL|SORT_FLAG_CASE);
        $options=[['caption'=>'Alle Räume','value'=>'']];
        foreach($rooms as $key=>$name) $options[]=['caption'=>$name,'value'=>$key];
        $selected=$this->ReadPropertyString('ReportRoom');
        $findings=[];
        foreach($report['findings']??[] as $finding) {
            $refs=$finding['refs']??[($finding['ref']??'')];$object=(int)($finding['id']??$finding['commandId']??0);
            $roomKeys=$idRooms[$object]??[];$devices=[];
            foreach($refs as $ref) if(isset($itemsByRef[$ref])) {
                $roomKeys[$itemsByRef[$ref]['room']]=true;$devices[]=$titles[$ref];
            }
            if($selected!==''&&!isset($roomKeys[$selected])) continue;
            $findings[]=['severity'=>($finding['kind']??'review')==='info'?'Info':'Prüfen',
                'code'=>str_starts_with($finding['code']??'','jalousie_')?'Jalousie: '.IAHJalousieCore::issueLabel(substr($finding['code'],9)):IAHHomeDiagnosticsCore::findingLabel($finding['code']??''),'device'=>implode(', ',array_unique($devices)),
                'room'=>implode(', ',array_map(static fn($r)=>$rooms[$r]??$r,array_keys($roomKeys))),
                'object'=>$object,'note'=>$finding['note']??''];
        }
        usort($findings,static fn($a,$b)=>($a['severity']==='Info')<=>($b['severity']==='Info'));
        $columns=static function(array $fields):array {
            $c=[];foreach($fields as $name=>$caption) $c[]=['name'=>$name,'caption'=>$caption,'width'=>$name==='note'?'auto':($name==='device'?'220px':'125px'),'save'=>false];return $c;
        };
        $feedback=[];
        foreach($report['feedback']??[] as $ref=>$f) {
            $item=$itemsByRef[$ref]??[];if(!$item||($selected!==''&&$item['room']!==$selected)) continue;
            $state=$item['states']['status']??[];
            $display=IAHLightingCatalog::initialized($state)?(!empty($state['partial'])?'Teilweise EIN':(($state['value']??null)===true?'EIN':(($state['value']??null)===false?'AUS':(string)($state['value']??'')))):'Unbekannt';
            if(($state['quality']??'')==='command_estimate') $display.=' (unbestätigt)';
            if(($state['quality']??'')==='value_estimate') $display.=' (Dimmwert)';
            $feedback[]=['room'=>$item['roomLabel']??$item['room'],'device'=>$item['title'],'status'=>match($f['classification']??'') {
                'separate_ga_observed'=>'Eigene GA beobachtet','separate_ga_unobserved'=>'Eigene GA ohne Beobachtung','shared_variable'=>'Gemeinsame Variable',
                'shared_ga'=>'Gemeinsame GA','missing'=>'Fehlt','derived_feedback'=>'Berechnet (Rückmeldungen)','value_estimate'=>'Berechnet (lokaler Dimmwert)','command_estimate'=>'Schaltwert (unbestätigt)','unknown'=>'Berechnung unbekannt',default=>'Nur Variablenwert'
            },'ga'=>implode(', ',($f['sourceGA']??[])?:($f['statusGA']??[])),'value'=>$display,
                'updated'=>!empty($state['updated'])?date('d.m. H:i:s',(int)$state['updated']):'—','initialized'=>!empty($f['initialized'])?'Ja':'Nein'];
        }
        $candidateRows=[];
        foreach($report['lightingBindings']??[] as $candidate) {
            if(($candidate['role']??'')!=='status'||($selected!==''&&$candidate['room']!==$selected)) continue;
            $obs=$candidate['observation']??[];$state=$obs['state']??[];$telegram=$obs['lastValueTelegram']??null;
            $value=($obs['initialized']??false)?(($state['value']??null)===true?'EIN':(($state['value']??null)===false?'AUS':(string)($state['value']??''))):'Nicht bestätigt';
            $candidateRows[]=['room'=>$candidate['roomLabel']??$candidate['room'],'device'=>$candidate['title'],'object'=>$candidate['variableId'],
                'ga'=>implode(', ',$obs['ga']??[]),'value'=>$value,'updated'=>!empty($state['updated'])?date('d.m. H:i:s',(int)$state['updated']):'—',
                'telegram'=>!empty($telegram['time'])?date('d.m. H:i:s',(int)$telegram['time']).' / '.($telegram['pa']??''):'—'];
        }
        $hueRows=[];
        foreach($report['items']??[] as $item) {
            if(!isset($item['huePower'])||($selected!==''&&$selected!==$item['room'])) continue;
            $s=$item['huePower'];
            if(empty($s['valid'])) {$hueRows[]=['room'=>$item['roomLabel'],'device'=>$item['title'],'consumer'=>'—','state'=>IAHHuePowerTopology::label('invalid'),'note'=>$s['error']??''];continue;}
            foreach($s['devices'] as $consumer) $hueRows[]=['room'=>$item['roomLabel'],'device'=>$item['title'],'consumer'=>$consumer['name'],
                'state'=>IAHHuePowerTopology::label($consumer['state']),'note'=>!empty($s['legacyMappings'])?'Weitere Katalogzuordnung prüfen':(!isset($consumer['ids']['online'])&&isset($consumer['connectivityInstance'])?'Statusvariable in Zigbee Connectivity #'.$consumer['connectivityInstance'].' aktivieren':'')];
        }
        $blindRows=[];
        foreach($report['jalousien']['items']??[] as $item){
            if($selected!==''&&$selected!==$item['room'])continue;
            $blindRows[]=['room'=>$item['roomLabel'],'device'=>$item['title'],
                'position'=>$item['position']===null?'Unbekannt':$item['position'].' %',
                'feedbackGA'=>$item['positionGA']??'—','commandGA'=>$item['commandGA']??'—','catalogGA'=>implode(', ',$item['channelAudit']['catalogCommandGAs']??[]),'channel'=>$item['channelAudit']['state']??'unknown','stop'=>implode('; ',$item['channelAudit']['stop']['reasons']??[]),
                'note'=>implode('; ',array_map([IAHJalousieCore::class,'issueLabel'],$item['issues']))];
        }
        $patterns=[];
        foreach($report['periodicTelegramPatterns']??[] as $p) $patterns[]=['ga'=>$p['ga'],'pa'=>$p['pa'],'interval'=>$p['intervalSeconds'],'count'=>$p['count'],'payload'=>$p['payload']];
        $triggerRows=[];
        foreach($report['multipleTriggers']??[] as $t) {
            if($selected!==''&&!isset($idRooms[$t['id']][$selected])) continue;
            $triggerRows[]=['object'=>$t['id'],'classification'=>match($t['classification']??'') {'disjoint_values'=>'Getrennte Werte','potential_overlap'=>'Mögliche Überschneidung',default=>'Prüfen'},
                'events'=>implode(', ',array_column($t['events'],'event')),'note'=>$t['note']];
        }
        $stat=$report['statistics']['totals']??[];
        $knxHealth=$report['knxObservation']??[];$knxStatus=match($knxHealth['state']??'') {
            'recent_sample'=>'Aktuelle Telegramme','logger_inactive'=>'Logger deaktiviert',
            'logger_max_lines_reached'=>'Logger gestoppt: Zeilenlimit erreicht',
            'logger_file_not_recent'=>'Loggerdatei nicht aktuell','knx_metadata_ahead_of_sample'=>'Neuere KNX-Variablen als Telegramme',
            'journal_sample_lagging'=>'Auswertungsstichprobe hinkt nach','pending_input'=>'Noch nicht vollständig gelesen','incomplete_or_oversized_line'=>'Unvollständige oder überlange Zeile',
            'no_recent_filtered_telegrams'=>'Keine aktuellen gefilterten Telegramme','no_recent_sample'=>'Keine aktuelle Stichprobe',
            default=>$knxHealth['state']??'Noch unbekannt'};
        $vm=$report['variableObservation']??[];$vmStatus=match($vm['state']??'') {
            'registrations_missing'=>'Registrierungen fehlen','metadata_ahead_of_observations'=>'Live-Werte neuer als Aufzeichnung',
            'callback_without_journal'=>'Nachrichten empfangen, Journal hinkt nach','recent_observation'=>'Aktuelle Beobachtungen',
            'no_recent_observation'=>'Keine aktuelle Beobachtung',default=>'Noch unbekannt'};
        $timers=$this->timerReport125();
        $bus=$this->knxBusReport132();
        $comparison=$bus['comparison'];
        $busColumns=static function(array $fields):array{
            $cols=[];foreach($fields as $key=>$label)$cols[]=['name'=>$key,'caption'=>$label,'width'=>$key==='note'?'auto':($key==='name'?(isset($fields['note'])?'260px':'auto'):'115px'),'save'=>false];return $cols;
        };
        $hourRows=[];foreach(array_reverse($bus['hourly']) as $row)$hourRows[]=['hour'=>date('d.m. H:i',$row['hour']),'count'=>$row['count'],'complete'=>$row['complete']?'Ja':'Teil/Lücke'];
        $stability=$this->stabilityReport131();
        $restartRows=[];foreach($stability['restarts']??[] as $r)$restartRows[]=['at'=>date('d.m.Y H:i:s',$r['at']),'note'=>$r['reason'],'push'=>$r['push']??'—'];
        $timerColumns=$columns(['id'=>'Timer-ID','instance'=>'Instanz-ID','owner'=>'Instanz','module'=>'Modul','name'=>'Timer','interval'=>'Intervall','lastRun'=>'Letzter Lauf','nextRun'=>'Nächster Lauf','note'=>'Beobachtung']);
        return IAHLightingCatalog::json($this->withFormRefresh(['elements'=>[
            (require dirname(__DIR__).'/libs/ModuleVersion.php'),
            ['type'=>'Label','caption'=>'Passiv: keine KNX-Lese-/Schreibtelegramme, keine Schaltbefehle. Lokal, maximal 5 Journaldateien.'],
            ['type'=>'CheckBox','name'=>'Active','caption'=>'Diagnose aktivieren'],
            ['type'=>'SelectScript','name'=>'CatalogScriptID','caption'=>'RoomsCatalog PROD (0 = automatisch)'],
            ['type'=>'SelectInstance','name'=>'KnxLoggerInstance','caption'=>'KNXDeviceTools Traffic Logger (0 = automatisch)'],
            ['type'=>'SelectFile','name'=>'KnxNames132','caption'=>'ETS-Teilnehmer- und GA-Namen (JSON, optional)','extensions'=>'.json'],
            ['type'=>'NumberSpinner','name'=>'KnxLightingMainGroup','caption'=>'KNX-Licht-Hauptgruppe für Suchkandidaten (-1 = aus)','minimum'=>-1,'maximum'=>31],
            ['type'=>'CheckBox','name'=>'UseTrace','caption'=>'Insight-Traces nutzen falls verfügbar'],
            ['type'=>'CheckBox','name'=>'AllowVoiceSummary','caption'=>'Alexa aggregierte Diagnose erlauben (nur lesend)'],
            ['type'=>'NumberSpinner','name'=>'Interval','caption'=>'Intervall (Sekunden)','minimum'=>10,'maximum'=>120],
            ['type'=>'CheckBox','name'=>'TimerMonitoring','caption'=>'Zentrale Timerüberwachung (nur lesen)'],
            ['type'=>'CheckBox','name'=>'StabilityMonitoring131','caption'=>'Stabilitätsüberwachung (passiv)'],
            ['type'=>'SelectInstance','name'=>'RestartPushInstance131','caption'=>'Neustart-Push: Visualisierung (0 = aus)'],
            ['type'=>'NumberSpinner','name'=>'TimerMonitorInterval','caption'=>'Timer-Stichprobe (Sekunden)','minimum'=>60,'maximum'=>300],
            ['type'=>'Select','name'=>'ReportRoom','caption'=>'Raumfilter (Übernehmen)','options'=>$options]
        ],'actions'=>[
            ['type'=>'Button','caption'=>'Diagnose + Inventar aktualisieren','onClick'=>'IHD_RefreshInventory($id); IHD_RefreshConfigurationResults($id);'],
            ['type'=>'ExpansionPanel','caption'=>'KNX-Verkehr – alle Gruppenadressen (passiv)','expanded'=>false,'items'=>[
                ['type'=>'Label','caption'=>'Status: '.$bus['state'].' · Namensdatei: '.$bus['namesState'].' · Ist-Zähler: '.$bus['total'].' Telegrammzeilen · Messbeginn: '.($bus['startedAt']?date('d.m.Y H:i',$bus['startedAt']):'—').' · Nicht klassifizierte Zeilen seit Beginn: '.$bus['unclassifiedSinceStart'].' · Begrenzte Ranglistenzeilen: '.$bus['droppedRankRows']],
                ['type'=>'Label','caption'=>$bus['note']],
                ['type'=>'Label','caption'=>'Letzte 24 vollständige Stunden: '.($comparison['current24Complete']??'noch keine vollständige Messung').' · Vorherige 24 Stunden: '.($comparison['previous24Complete']??'—').' · Änderung: '.($comparison['changePct']===null?'—':$comparison['changePct'].' %') .' · Vergleich gleicher lückenfreier Stunden: '.$comparison['matchedHours'].' h · '.($comparison['matchedChangePct']===null?'—':$comparison['matchedChangePct'].' %').' · Gespeicherte Vergleichsbasis: '.($comparison['baseline']['count']??'—').' · Differenz: '.($comparison['baselineChangePct']===null?'—':$comparison['baselineChangePct'].' %')],
                ['type'=>'Button','caption'=>'Aktuelle 24h als Vergleichsbasis speichern','confirm'=>'Vorhandene Vergleichsbasis durch die letzten 24 vollständigen Stunden ersetzen?','onClick'=>'echo IHD_SaveKnxBaseline132($id); IHD_RefreshConfigurationResults($id);'],
                ['type'=>'Button','caption'=>'KNX-Verkehr JSON anzeigen','onClick'=>'echo IHD_GetKnxBus132($id);'],
                ['type'=>'List','name'=>'KnxParticipants132','caption'=>'Teilnehmer – erfasste Telegramme','rowCount'=>18,'add'=>false,'delete'=>false,'columns'=>$busColumns(['pa'=>'Phys. Adresse','name'=>'ETS-Teilnehmer','count'=>'24h-Blöcke','lastHour'=>'Letzte Stunde','share'=>'Anteil %']),'values'=>$bus['participants']],
                ['type'=>'List','name'=>'KnxGroups132','caption'=>'Gruppenadressen – erfasste Telegramme','rowCount'=>18,'add'=>false,'delete'=>false,'columns'=>$busColumns(['ga'=>'GA','name'=>'ETS-Name','count'=>'24h-Blöcke','lastHour'=>'Letzte Stunde','share'=>'Anteil %']),'values'=>$bus['groups']],
                ['type'=>'List','name'=>'KnxRoutes132','caption'=>'Häufigste Teilnehmer/GA-Kombinationen (max. 200)','rowCount'=>15,'add'=>false,'delete'=>false,'columns'=>$busColumns(['pa'=>'Absender','ga'=>'GA','name'=>'ETS-Name','count'=>'Telegramme','note'=>'Prüfvorschlag']),'values'=>$bus['routes']],
                ['type'=>'List','name'=>'KnxCycles132','caption'=>'Zyklisch unveränderte Werte – aktuelle Folge','rowCount'=>15,'add'=>false,'delete'=>false,'columns'=>$busColumns(['pa'=>'Absender','ga'=>'GA','name'=>'ETS-Name','interval'=>'Intervall s','run'=>'Folge','count'=>'Telegramme','perDayProjection'=>'Projektion/Tag','note'=>'Prüfung']),'values'=>$bus['cycles']],
                ['type'=>'List','name'=>'KnxHourly132','caption'=>'Stundenhistorie (7 Tage)','rowCount'=>24,'add'=>false,'delete'=>false,'columns'=>$busColumns(['hour'=>'Stunde','count'=>'Telegramme','complete'=>'Vollständig']),'values'=>$hourRows]
            ]],
            ['type'=>'ExpansionPanel','caption'=>'Symcon-Stabilität (passiv)','expanded'=>false,'items'=>[
                ['type'=>'Label','caption'=>IAHStability131::summary($stability)],
                ['type'=>'Label','caption'=>'Thread-Stichprobe alle 60 s; kurze Überlappungen können unentdeckt bleiben. Windows-Prozessdaten nur mit optionalem externen Sampler.'],
                ['type'=>'List','name'=>'RestartList131','caption'=>'Erkannte Neustarts','rowCount'=>5,'add'=>false,'delete'=>false,'columns'=>$columns(['at'=>'Start','note'=>'Befund','push'=>'Push']),'values'=>$restartRows],
                ['type'=>'List','name'=>'ThreadList131','caption'=>'Laufende Threads ≥ 10 s','rowCount'=>8,'add'=>false,'delete'=>false,'columns'=>$columns(['thread'=>'Thread','sender'=>'Auslöser','owner'=>'ID','function'=>'Funktion','seconds'=>'Sekunden']),'values'=>array_map(static fn($v)=>array_intersect_key($v,array_flip(['thread','sender','owner','function','seconds'])),$stability['threads']['long']??[])]
            ]],
            ['type'=>'ExpansionPanel','caption'=>'Zentrale Timerüberwachung (passiv)','expanded'=>false,'items'=>[
                ['type'=>'Label','name'=>'TimerSummary125','caption'=>IAHTimerDiagnostics125::summary($timers)],
                ['type'=>'Label','name'=>'TimerCoverage125','caption'=>$this->timerCoverage125($timers)],
                ['type'=>'Button','caption'=>'Timer jetzt prüfen','onClick'=>'echo IHD_RefreshTimerMonitoring($id);'],
                ['type'=>'List','name'=>'TimerIssues125','caption'=>'Aktuelle Prüfhinweise','rowCount'=>10,'add'=>false,'delete'=>false,'columns'=>$timerColumns,'values'=>$this->timerRows125($timers['issues'])],
                ['type'=>'List','name'=>'TimerLog125','caption'=>'TimerPool-Fehlermeldungen mit historischer Zuordnung (letzte 100)','rowCount'=>12,'add'=>false,'delete'=>false,
                    'columns'=>$columns(['at'=>'Zeitpunkt','id'=>'Timer-ID','instance'=>'Instanz-ID','owner'=>'Instanz','name'=>'Timer','note'=>'Meldung/Zuordnung']),'values'=>$this->timerHistoryRows125($timers['logEvents'])],
                ['type'=>'List','name'=>'TimerHistory125','caption'=>'Timeränderungen und Meldungen (letzte 100)','rowCount'=>16,'add'=>false,'delete'=>false,
                    'columns'=>$columns(['at'=>'Zeitpunkt','id'=>'Timer-ID','instance'=>'Instanz-ID','owner'=>'Instanz','name'=>'Timer','note'=>'Ereignis/Zuordnung']),'values'=>$this->timerHistoryRows125($timers['history'])],
                ['type'=>'List','name'=>'TimerFast125','caption'=>'Timer mit Intervall ≤ 10 s (max. 100)','rowCount'=>18,'add'=>false,'delete'=>false,'columns'=>$timerColumns,'values'=>$this->timerRows125($timers['fast'])],
                ['type'=>'List','name'=>'TimerOwners125','caption'=>'Instanzen nach Auffälligkeiten und schnellen Timern (max. 100)','rowCount'=>16,'add'=>false,'delete'=>false,
                    'columns'=>$columns(['instance'=>'Instanz-ID','owner'=>'Instanz','module'=>'Modul','total'=>'Timer','active'=>'Aktiv','fast'=>'≤10 s','issues'=>'Prüfen']),'values'=>$timers['owners']]
            ]],
            ['type'=>'Button','caption'=>'Variablenbeobachtung neu verbinden','onClick'=>'IHD_ReconnectVariableObservation($id); IHD_RefreshConfigurationResults($id);'],
            ['type'=>'Label','caption'=>'Build 110 – Energieverbrauch und Huawei-PV: drei gesicherte Quellstand-Korrekturen. Keine Skriptausführung.'],
            ['type'=>'List','name'=>'Maintenance110','caption'=>'Geprüfte Skriptkorrekturen','rowCount'=>5,'add'=>false,'delete'=>false,
                'columns'=>$columns(['id'=>'ID','name'=>'Skript','state'=>'Quellstand']),'values'=>IAHLegacyMaintenance110::statuses()],
            ['type'=>'Button','caption'=>'Energie und Huawei-PV korrigieren (Backup)','confirm'=>'Nur exakt geprüfte Quellstände sichern und ändern? Keine Skriptausführung.','onClick'=>'echo IHD_InstallMaintenance110($id); IHD_RefreshConfigurationResults($id);'],
            ['type'=>'List','name'=>'Actor158_110','caption'=>'ETS Berker 1.1.58 – installierte Applikation ohne separate Statusobjekte','rowCount'=>12,'add'=>false,'delete'=>false,
                'columns'=>$columns(['channel'=>'Ausgang','ga'=>'Schalt-GA','result'=>'Befund']),'values'=>IAHLegacyMaintenance110::actor158()],
            ['type'=>'List','name'=>'Cleanup110','caption'=>'Altlicht – kontrollierte Bereinigung (Vorschau)','rowCount'=>8,'add'=>false,'delete'=>false,
                'columns'=>$columns(['id'=>'ID','name'=>'Objekt','refs'=>'Skript/Link/Aktion','events'=>'Ereignisse','result'=>'Entscheidung']),'values'=>[]],
            ['type'=>'Button','caption'=>'Alte Lichtstatus-Skripte – Abhängigkeiten prüfen (nur Vorschau)','onClick'=>'echo IHD_PreviewLightCleanup110($id);'],
            ['type'=>'Label','name'=>'HeatingPatch108','caption'=>'Alte Heizungsvisualisierung: '.IAHLegacyLightingPatch108::status(IAHLegacyLightingPatch108::HEATING)['state']],
            ['type'=>'Button','caption'=>'Heizungs-Statusanzeige korrigieren (Backup, keine Schaltung)','confirm'=>'Zwei zyklische KNX-Schreibzugriffe im geprüften Anzeigeskript entfernen und Original sichern?','onClick'=>'echo IHD_InstallHeatingDisplay108($id); IHD_RefreshConfigurationResults($id);'],
            ['type'=>'Button','caption'=>'Gesamte Hausanalyse als Datei erstellen','onClick'=>'echo IHD_ExportComplete($id);'],
            ['type'=>'Button','caption'=>'JSON für ausgewählten Raum erzeugen','onClick'=>'echo IHD_ExportSelectedRoom($id);'],
            ['type'=>'Label','caption'=>(string)$this->GetValue('Summary').(isset($snapshotError)?' – '.$snapshotError:'')],
            ['type'=>'Label','caption'=>'KNX: '.($report['coverage']['knx']??'unbekannt').' | Trace: '.($report['coverage']['trace']??'unbekannt').' | ETS: '.($report['discovery']['ets']['coverage']??'unbekannt')],
            ['type'=>'Label','caption'=>'KNX-Quellenprüfung: '.$knxStatus.' | Letztes Telegramm: '.(!empty($knxHealth['lastSampleAt'])?date('d.m. H:i:s',(int)$knxHealth['lastSampleAt']):'keines').' | Dateistand: '.(!empty($knxHealth['fileMtime'])?date('d.m. H:i:s',(int)$knxHealth['fileMtime']):'unbekannt').' | Restbytes: '.($knxHealth['pendingBytes']??0)],
            ['type'=>'Label','caption'=>'KNX-Filter: '.($knxHealth['lastFilterRead']['acceptedRows']??0).' von '.($knxHealth['lastFilterRead']['rawRowsRead']??0).' Zeilen übernommen | Kein passender GA-Eintrag: '.($knxHealth['lastFilterRead']['rejectedReasons']['ga_outside_scope']??0).' | GA-Format/Typ: '.(($knxHealth['lastFilterRead']['rejectedReasons']['ga_invalid_format']??0)+($knxHealth['lastFilterRead']['rejectedReasons']['ga_not_string']??0)).' | GA fehlt: '.($knxHealth['lastFilterRead']['rejectedReasons']['ga_missing']??0).' | Systemzeilen: '.($knxHealth['lastFilterRead']['systemRows']??0)],
            ['type'=>'Label','caption'=>($knxHealth['state']??'')==='logger_max_lines_reached'?'KNX Traffic Logger: Zeilenlimit '.($knxHealth['activeLineLimit']['lines']??$knxHealth['configuredMaxLines']??'unbekannt').' erreicht. Bitte Logger-Limit erhöhen oder Datei im Logger rotieren. Diagnose bleibt passiv.':'KNX Traffic Logger: Konfiguriertes Zeilenlimit '.($knxHealth['configuredMaxLines']??'unbekannt')],
            ['type'=>'Label','caption'=>'Variablenbeobachtung: '.$vmStatus.' | Registrierung '.($vm['subscription']['active']??0).'/'.($vm['subscription']['expected']??0).' | Letztes Journal: '.(!empty($vm['lastJournalEvent'])?date('d.m. H:i:s',(int)$vm['lastJournalEvent']):'keines').' | Neuere Metadaten: '.($vm['metadataAheadCount']??0)],
            ['type'=>'Label','caption'=>'Analyse-Stichprobe: KNX '.($report['analysisSampleCounts']['knx']??0).' | Variable '.($report['analysisSampleCounts']['variable']??0).' | Trace '.($report['analysisSampleCounts']['trace']??0).'. Getrennte Kontingente.'],
            ['type'=>'Label','caption'=>'24h (Stundenblöcke, erfasste Zeilen): KNX '.($stat['knx']??0).' | Variable '.($stat['variable']??0).' | Trace '.($stat['trace']??0).'. Keine vollständige Busstatistik.'],
            ['type'=>'List','name'=>'StatusAssociations122','caption'=>'Licht – geprüfte Statuszuordnungen','rowCount'=>7,'add'=>false,'delete'=>false,
                'columns'=>$columns(['title'=>'Licht/Modus','ga'=>'Schalt-GA','type'=>'Typ','state'=>'Status','reason'=>'Befund']),
                'values'=>array_values(array_map(static fn($v)=>array_intersect_key($v,array_flip(['title','ga','type','state','reason'])),$report['statusAssociations122']??[]))],
            ['type'=>'List','name'=>'FindingPreview','caption'=>'Diagnosehinweise','rowCount'=>12,'add'=>false,'delete'=>false,
                'columns'=>$columns(['severity'=>'Bewertung','code'=>'Prüfung','room'=>'Raum','device'=>'Gerät','object'=>'Objekt-ID','note'=>'Hinweis']),'values'=>$findings],
            ['type'=>'Label','caption'=>'Jalousiesteuerung: '.($report['moduleSnapshots']['jalousieSteuerung']['state']??'nicht verfügbar').' | Hausmodus: '.($report['houseMode']['mode']??($report['jalousieController']['houseMode']??'unbekannt')).' (nur gelesen)'],
            ['type'=>'Label','caption'=>'Bewässerung (passiv): '.count($report['irrigation']['systems']??[]).' Anlage(n) | erfasste KNX-Zeilen: '.($report['irrigation']['traffic']['totals']['knx']??'unbekannt').' | Keine Geräteaktion'],
            ...array_map(static function($sys){$texts=[];foreach($sys['controllers']??[] as $id=>$d)$texts[]='#'.$id.' '.($d['text']??$d['state']);return ['type'=>'Label','caption'=>($sys['title']??'Bewässerung').': '.(!empty($sys['winter'])?'WINTERSPERRE':'Saisonfreigabe').' | '.implode(' | ',$texts)];},array_values($report['irrigation']['systems']??[])),
            ['type'=>'List','name'=>'IrrigationCycles121','caption'=>'Bewässerung – auffällige zyklische Telegramme','rowCount'=>8,'add'=>false,'delete'=>false,
                'columns'=>$columns(['ga'=>'GA','pa'=>'Absender','interval'=>'Zyklus s','retainedRows'=>'Erfasste Zeilen','perDayProjection'=>'Hochrechnung/Tag','note'=>'Prüfung']),'values'=>array_map(static fn($r)=>array_intersect_key($r,array_flip(['ga','pa','interval','retainedRows','perDayProjection','note'])),$report['irrigation']['trafficWarnings']??[])],
            ['type'=>'ExpansionPanel','caption'=>'Bewässerung – Langzeitarchiv (nur lesen)','expanded'=>false,'items'=>[
                ['type'=>'Label','name'=>'IrrigationHistoryState121','caption'=>'366 Tage, max. 256 Archivwerte pro Variable; vollständige AUS–EIN–AUS-Flanken. '.($history['state']??'Noch nicht abgefragt')],
                ['type'=>'Button','caption'=>'Bewässerungsarchiv aktualisieren','onClick'=>'echo IHD_RefreshIrrigationHistory121($id);'],
                ['type'=>'List','name'=>'IrrigationHistoryRows121','caption'=>'Letzte belegte vollständige Laufzeit','rowCount'=>12,'add'=>false,'delete'=>false,
                    'columns'=>$columns(['device'=>'Gerät','id'=>'ID','state'=>'Archiv','last'=>'Letzter Start','duration'=>'Laufzeit','count'=>'Belegte Läufe','note'=>'Abdeckung']),'values'=>$archiveRows]
            ]],
            ['type'=>'ExpansionPanel','caption'=>'KNX-Optimierung – einmalige Wartung','expanded'=>false,'items'=>[
                ['type'=>'Label','caption'=>'Temperatur: unveränderten Text nicht wiederholt senden; Änderungen bleiben erhalten. Uhrzeit: bisherige Intervalle bleiben, getrennte Fehlerdiagnose. Wind bleibt geschützt.'],
                ['type'=>'List','name'=>'KnxMaintenance121','caption'=>'Geprüfte Skriptstände','rowCount'=>3,'add'=>false,'delete'=>false,
                    'columns'=>$columns(['id'=>'ID','name'=>'Funktion','state'=>'Status']),'values'=>IAHKnxMaintenance121::statuses()],
                ['type'=>'Button','caption'=>'KNX Temperatur und Zeit optimieren (Backup)','confirm'=>'Nur exakt geprüfte Quellstände mit unveränderten KNX-Zielen sichern und ersetzen? Kein Skript wird ausgeführt. Wind bleibt unverändert.','onClick'=>'echo IHD_InstallKnxMaintenance121($id); IHD_RefreshConfigurationResults($id);']
            ]],
            ['type'=>'List','name'=>'Irrigation120','caption'=>'Bewässerung – Pumpe, Kreise, Status und KNX-Zuordnung','rowCount'=>18,'add'=>false,'delete'=>false,
                'columns'=>$columns(['device'=>'Gerät/Variable','id'=>'ID','ga'=>'KNX-GA','state'=>'Wert','note'=>'Prüfung']),'values'=>array_map(static fn($r)=>array_intersect_key($r,array_flip(['device','id','ga','state','note'])),$report['irrigation']['rows']??[])],
            ['type'=>'List','name'=>'JalousiePreview','caption'=>'Jalousien – passive Zuordnung und Istwerte','rowCount'=>10,'add'=>false,'delete'=>false,
                'columns'=>$columns(['room'=>'Raum','device'=>'Jalousie','position'=>'Istwert','feedbackGA'=>'Positions-GA','commandGA'=>'Befehl-GA','catalogGA'=>'Katalog-GA','channel'=>'Kanalabgleich','stop'=>'Stop-Prüfung','note'=>'Prüfhinweise']),'values'=>$blindRows],
            ['type'=>'List','name'=>'FeedbackPreview','caption'=>'Rückmeldung und Beobachtungsbasis','rowCount'=>10,'add'=>false,'delete'=>false,
                'columns'=>$columns(['room'=>'Raum','device'=>'Gerät','status'=>'Statusquelle','ga'=>'Quell-GA','value'=>'Wert','updated'=>'Aktualisiert','initialized'=>'Initialisiert']),'values'=>$feedback],
            ['type'=>'List','name'=>'CandidateEvidence','caption'=>'Status-Zuordnungsvorschläge (noch nicht übernommen)','rowCount'=>6,'add'=>false,'delete'=>false,
                'columns'=>$columns(['room'=>'Raum','device'=>'Gerät','object'=>'Kandidat-ID','ga'=>'Kandidat-GA','value'=>'Wert','updated'=>'Aktualisiert','telegram'=>'Letztes Bus-Ereignis']),'values'=>$candidateRows],
            ['type'=>'List','name'=>'TriggerPreview','caption'=>'Mehrfachtrigger – Bedingungen berücksichtigt soweit vergleichbar','rowCount'=>6,'add'=>false,'delete'=>false,
                'columns'=>$columns(['object'=>'Variable','classification'=>'Bewertung','events'=>'Ereignisse','note'=>'Hinweis']),'values'=>$triggerRows],
            ['type'=>'List','name'=>'HuePowerPreview','caption'=>'KNX-gespeiste Hue – passive Stromversorgung und Erreichbarkeit','rowCount'=>6,'add'=>false,'delete'=>false,
                'columns'=>$columns(['room'=>'Raum','device'=>'KNX-Versorgung','consumer'=>'Hue-Lampe','state'=>'Beobachtung','note'=>'Hinweis']),'values'=>$hueRows],
            ['type'=>'List','name'=>'PeriodicPreview','caption'=>'Zyklische Telegramme (hausweit, keine Fehlerbestätigung)','rowCount'=>6,'add'=>false,'delete'=>false,
                'columns'=>$columns(['ga'=>'GA','pa'=>'Absender','interval'=>'Intervall s','count'=>'Anzahl','payload'=>'Wert roh']),'values'=>$patterns],
            ['type'=>'Label','caption'=>'Für die gemeinsame Analyse nur Hausanalyse.txt herunterladen. Der Export enthält auch einen ausgewählten Raum, wenn ein Raumfilter gesetzt ist. Die bisherigen JSON-Variablen bleiben für bestehende Integrationen verfügbar.']
        ]],'IHD',true));
    }
}

