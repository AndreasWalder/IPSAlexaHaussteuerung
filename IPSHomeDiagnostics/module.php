<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HomeDiagnosticsCore.php';
require_once __DIR__.'/../libs/DiagnosticJournal.php';

class IPSHomeDiagnostics extends IPSModule
{
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyBoolean('Active',false);
        $this->RegisterPropertyInteger('CatalogScriptID',0);
        $this->RegisterPropertyInteger('KnxLoggerInstance',0);
        $this->RegisterPropertyBoolean('UseTrace',true);
        $this->RegisterPropertyBoolean('AllowVoiceSummary',false);
        $this->RegisterPropertyInteger('Interval',20);
        $this->RegisterPropertyInteger('KnxLightingMainGroup',1);
        $this->RegisterPropertyString('ReportRoom','');
        $this->RegisterAttributeString('Inventory','{}');
        $this->RegisterAttributeString('AggregateState','{}');
        $this->RegisterAttributeString('Subscribed','[]');
        $this->RegisterAttributeString('KnxCursor','{}');
        $this->RegisterAttributeString('TraceSeen','[]');
        $this->RegisterAttributeInteger('TraceCursor',0);
        $this->RegisterAttributeInteger('TraceBoot',0);
        $this->RegisterAttributeString('CatalogHash','');
        $this->RegisterVariableString('Summary','Diagnose Zusammenfassung','',0);
        $this->RegisterVariableString('Report','Diagnose JSON Export','',1);
        $this->RegisterVariableString('RoomReport','Raumdiagnose JSON Export','',2);
        $this->RegisterVariableString('Statistics','24h Statistik JSON','',3);
        $this->RegisterTimer('Observe',0,'IHD_Tick($_IPS["TARGET"]);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->SetTimerInterval('Observe',$this->ReadPropertyBoolean('Active')?max(10,min(120,$this->ReadPropertyInteger('Interval')))*1000:0);
        if (!$this->ReadPropertyBoolean('Active')) {
            $this->subscribe([]);
            $this->SetValue('Summary','Diagnose deaktiviert.');
            $this->SetValue('Report','{}');
            $this->SetValue('RoomReport','{}');
            $this->SetValue('Statistics','{}');
        }
    }

    private function subscribe(array $ids): array
    {
        $ids=array_values(array_unique(array_map('intval',array_filter($ids,static fn($id)=>IPS_VariableExists($id)))));
        if (!defined('VM_UPDATE')) {
            $this->WriteAttributeString('Subscribed','[]');
            return ['expected'=>count($ids),'active'=>0,'missing'=>count($ids),'repaired'=>0,'available'=>false];
        }
        // Persist desired sender filter first, then reconcile the actual SDK message registrations.
        $this->WriteAttributeString('Subscribed',IAHLightingCatalog::json($ids));
        $plan=IAHHomeDiagnosticsCore::subscriptionPlan($ids,$this->GetMessageList(),VM_UPDATE);
        foreach($plan['remove'] as $id) $this->UnregisterMessage($id,VM_UPDATE);
        foreach($plan['add'] as $id) $this->RegisterMessage($id,VM_UPDATE);
        $verified=IAHHomeDiagnosticsCore::subscriptionPlan($ids,$this->GetMessageList(),VM_UPDATE);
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

    public function Tick(): void
    {
        if (!$this->ReadPropertyBoolean('Active')) return;
        try {
            $id=IAHLightingCatalog::resolve($this->ReadPropertyInteger('CatalogScriptID'));
            [$catalog,$hash]=IAHLightingCatalog::read($id);
            $rows=IAHLightingCatalog::rows($catalog);
            $result=IAHHomeDiagnosticsCore::inspect($rows,[IAHLightingCatalog::class,'value']);
            // Only observe catalog-derived lighting/sensor variables.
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
            $knx['addresses']=array_values(array_unique(array_merge($mappedAddresses,$inventory['addresses']??[],$inventory['ets']['addresses']??[])));
            $result['discovery']=$inventory;
            $result['mappedAddresses']=$mappedAddresses;
            $bindings=IAHLightingBindings::reviewBindings($rows,$inventory['lightingSources']??[]);
            $result['lightingBindings']=$bindings['proposals'];
            $result['bindingConflicts']=$bindings['conflicts'];
            foreach($bindings['conflicts'] as $problem) $result['findings'][]=['kind'=>'review','code'=>'binding_name_conflict','ref'=>$problem['ref'],'id'=>$problem['mappedIds'][0]??0,'note'=>$problem['note'].' Quelle: '.$problem['source']];
            $result['groupSuggestions']=IAHLightingBindings::groups($rows);
            $journal=new IAHDiagnosticJournal($this->InstanceID);
            $logger=$this->ReadPropertyInteger('KnxLoggerInstance');
            if ($logger===0) {
                $loggers=IPS_GetInstanceListByModuleID('{E26AE98C-1FC9-755B-E766-3FB448A345A7}');
                if (count($loggers)===1) $logger=(int)reset($loggers);
            }
            $knxData=['coverage'=>'logger_not_selected','gap'=>false,'rows'=>[]];
            if ($logger>0 && IPS_InstanceExists($logger) && strcasecmp((string)(IPS_GetInstance($logger)['ModuleInfo']['ModuleID']??''),'{E26AE98C-1FC9-755B-E766-3FB448A345A7}')===0) {
                $dir=(string)IPS_GetProperty($logger,'LogPath');
                if ($dir==='') $dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'logs'.DIRECTORY_SEPARATOR.'knx';
                $knxData=IAHDiagnosticJournal::readKnx($dir,json_decode($this->ReadAttributeString('KnxCursor'),true)?:[],$knx['addresses']);
                $journal->append($knxData['rows']);
                $this->WriteAttributeString('KnxCursor',IAHLightingCatalog::json($knxData['cursor']));
                $knxData['loggerActive']=(bool)IPS_GetProperty($logger,'Active');
                $knxData['observation']['configuredMaxLines']=(int)IPS_GetProperty($logger,'MaxLinesPerFile');
            }
            $trace=$this->traces($result['variables']);
            $journal->append($trace['rows']);
            $scope=self::eventFilter($result['variables'],$knx['addresses']);
            $now=time();
            $fresh=static fn(array $e):bool=>$scope($e)&&($e['time']??0)>=$now-(($e['kind']??'')==='trace'?15*60:3600);
            $samples=$journal->recentByKind(['knx'=>1200,'variable'=>1200,'trace'=>100],$fresh);
            $recent=IAHDiagnosticJournal::exportByKind($samples,['knx'=>220,'variable'=>220,'trace'=>60]);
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
            $result['knxObservation']=IAHHomeDiagnosticsCore::knxCoverage($result['items'],$knx['instances'],$samples['knx'],$knxData,$now,$this->ReadPropertyInteger('Interval'));
            $result['variableObservation']=IAHHomeDiagnosticsCore::variableCoverage($result['items'],$samples['variable'],$now,$this->ReadPropertyInteger('Interval'),$subscription,[
                'lastReceivedAt'=>(int)$this->GetBuffer('VmLastReceived'),'lastWrittenAt'=>(int)$this->GetBuffer('VmLastWritten'),
                'received'=>(int)$this->GetBuffer('VmReceived'),'errors'=>(int)$this->GetBuffer('VmWriteErrors')]);
            $aggregate=json_decode($this->ReadAttributeString('AggregateState'),true)?:[];
            $scopeHash=hash('sha256',IAHLightingCatalog::json([2,$hash,$group,$knx['addresses']]));
            $state=($aggregate['hash']??'')===$scopeHash?($aggregate['state']??[]):[];
            $state=$journal->aggregate($state,time(),(bool)($knxData['gap']??false),1024*1024,$scope);
            $this->WriteAttributeString('AggregateState',IAHLightingCatalog::json(['hash'=>$scopeHash,'state'=>$state]));
            $result['statistics']=IAHDiagnosticJournal::statistics($state,time());
            $this->SetValue('Statistics',IAHLightingCatalog::json($result['statistics']));
            $feedback=IAHHomeDiagnosticsCore::feedback($result['items'],$knx['instances'],$samples['knx']);
            $result['feedback']=$feedback['byRef'];
            $result['periodicTelegramPatterns']=IAHHomeDiagnosticsCore::recurringTelegrams($samples['knx']);
            $result['findings']=array_merge($result['findings'],$feedback['findings']);
            $lighting=[];
            if (function_exists('IAL_GetReport')) {
                foreach (IPS_GetInstanceListByModuleID('{E7FC80FB-7CB6-48C4-AD53-8F5680C072B6}') as $instance) {
                    $candidate=json_decode(IAL_GetReport($instance),true);
                    if (is_array($candidate)&&($candidate['catalogId']??0)===$id&&($candidate['catalogHash']??'')===$hash
                        && time()-(int)($candidate['at']??0)<180) $lighting[]=$candidate;
                }
            }
            $result['adaptiveLighting']=count($lighting)===1?$lighting[0]:null;
            if(!in_array($result['variableObservation']['state'],['registrations_missing','metadata_ahead_of_observations','callback_without_journal'],true))
                $result['findings']=array_merge($result['findings'],IAHHomeDiagnosticsCore::correlations($rows,$samples['variable'],time(),$result['items']));
            $unmapped=[];
            foreach($samples['knx'] as $event) if(($event['kind']??'')==='knx'&&!in_array($event['ga'],$mappedAddresses,true)) $unmapped[$event['ga']]=true;
            $result['observedUnmappedKnxAddresses']=array_keys($unmapped);
            $result['findingCounts']=array_count_values(array_column($result['findings'],'kind'));
            $result+=['schema'=>2,'mode'=>'passive','at'=>time(),'catalogId'=>$id,'catalogHash'=>$hash,'deviceActions'=>0,
                'protocols'=>$knx,'multipleTriggers'=>$triggers,'events'=>$recent,
                'coverage'=>['knx'=>$knxData['coverage'],'knxGap'=>$knxData['gap'],'knxObservation'=>$result['knxObservation']['state'],'loggerActive'=>$knxData['loggerActive']??null,
                    'trace'=>$trace['coverage'],'variableUpdates'=>defined('VM_UPDATE'),'variableObservation'=>$result['variableObservation']['state'],'eventExportLimit'=>500,'eventSourceLimits'=>['knx'=>220,'variable'=>220,'trace'=>60],'analysisWindowSeconds'=>3600,'traceWindowSeconds'=>15*60]];
            $this->SetValue('Report',IAHLightingCatalog::json($result));
            $this->SetValue('Summary',count($result['items']).' Katalogeintraege, '.($result['findingCounts']['review']??0).' zu prüfen, '.($result['findingCounts']['info']??0).' Informationen, '.count($recent).' Ereignisse. Keine Geraeteaktionen.');
            $this->WriteAttributeString('CatalogHash',$hash);
        } catch(Throwable $e) {
            $this->subscribe([]);
            $this->SetValue('Summary','Diagnose unvollstaendig: '.$e->getMessage());
            $this->SetValue('Report','{}');
            $this->SetValue('RoomReport','{}');
            $this->SetValue('Statistics','{}');
        }
    }

    public function GetVoiceSummary(int $catalogId): string
    {
        if (!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('AllowVoiceSummary')) return '{}';
        $report=json_decode((string)$this->GetValue('Report'),true)?:[];
        if (($report['catalogId']??0)!==$catalogId || time()-(int)($report['at']??0)>max(180,$this->ReadPropertyInteger('Interval')*3)) return '{}';
        // A report from before a PROD catalog edit is not evidence for the current inventory.
        try { [, $hash]=IAHLightingCatalog::read($catalogId); }
        catch(Throwable $e){return '{}';}
        if(($report['catalogHash']??'')!==$hash||($report['deviceActions']??-1)!==0)return '{}';
        $rooms=[];$refs=[];$huePower=[];$statusQuality=[];$statusDetails=[];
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
        foreach($report['adaptiveLighting']['items']??[] as $item){
            $key=$item['room']??'';$proposal=(string)($item['proposal']??'unknown');
            if(isset($rooms[$key]))$rooms[$key]['lighting'][$proposal]=($rooms[$key]['lighting'][$proposal]??0)+1;
        }
        $sub=$report['variableObservation']['subscription']??[];
        $filter=$report['knxObservation']['lastFilterRead']??[];
        return IAHLightingCatalog::json(['count'=>count($report['items']??[]),
            'findings'=>$report['findingCounts']['review']??count($report['findings']??[]),
            'information'=>$report['findingCounts']['info']??0,'codes'=>$codes,'rooms'=>$rooms,
            'events'=>count($report['events']??[]),'huePower'=>$huePower,'statusQuality'=>$statusQuality,'statusDetails'=>$statusDetails,'lighting'=>$report['adaptiveLighting']['counts']??null,
            'coverage'=>$report['coverage'],'registration'=>['active'=>$sub['active']??null,'expected'=>$sub['expected']??null],
            'knxFilter'=>['accepted'=>$filter['acceptedRows']??null,'read'=>$filter['rawRowsRead']??null],
            'at'=>$report['at']]);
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
        if($room==='') return 'Bitte einen Raum auswählen, übernehmen und neu öffnen.';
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
        $report=json_decode((string)$this->GetValue('Report'),true)?:[];
        if(time()-(int)($report['at']??0)>max(180,$this->ReadPropertyInteger('Interval')*3)) throw new RuntimeException('Bitte Diagnose aktualisieren.');
        $items=array_values(array_filter($report['items']??[],static fn($r)=>($r['room']??'')===$room));
        if(!$items) throw new RuntimeException('Raum nicht im aktuellen Diagnosebericht.');
        $refs=array_fill_keys(array_column($items,'ref'),true);
        $ids=[];foreach($items as $item) foreach($item['ids'] as $id) if($id>0) $ids[$id]=$id;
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
            'room'=>$room,'roomLabel'=>$items[0]['roomLabel']??$room,'deviceActions'=>0,'items'=>$items,'findings'=>$findings,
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
        $json=IAHLightingCatalog::json($data);$this->SetValue('RoomReport',$json);
        return $json;
    }

    public function GetConfigurationForm(): string
    {
        $report=json_decode((string)$this->GetValue('Report'),true)?:[];
        $titles=[];$rooms=[];$itemsByRef=[];$idRooms=[];
        foreach($report['items']??[] as $item) {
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
                'code'=>IAHHomeDiagnosticsCore::findingLabel($finding['code']??''),'device'=>implode(', ',array_unique($devices)),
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
        return IAHLightingCatalog::json(['elements'=>[
            ['type'=>'Label','caption'=>'Passiv: keine KNX-Lese-/Schreibtelegramme, keine Schaltbefehle. Lokal, maximal 5 Journaldateien.'],
            ['type'=>'CheckBox','name'=>'Active','caption'=>'Diagnose aktivieren'],
            ['type'=>'SelectScript','name'=>'CatalogScriptID','caption'=>'RoomsCatalog PROD (0 = automatisch)'],
            ['type'=>'SelectInstance','name'=>'KnxLoggerInstance','caption'=>'KNXDeviceTools Traffic Logger (0 = automatisch)'],
            ['type'=>'NumberSpinner','name'=>'KnxLightingMainGroup','caption'=>'KNX-Licht-Hauptgruppe für Suchkandidaten (-1 = aus)','minimum'=>-1,'maximum'=>31],
            ['type'=>'CheckBox','name'=>'UseTrace','caption'=>'Insight-Traces nutzen falls verfügbar'],
            ['type'=>'CheckBox','name'=>'AllowVoiceSummary','caption'=>'Alexa aggregierte Diagnose erlauben (nur lesend)'],
            ['type'=>'NumberSpinner','name'=>'Interval','caption'=>'Intervall (Sekunden)','minimum'=>10,'maximum'=>120],
            ['type'=>'Select','name'=>'ReportRoom','caption'=>'Raumfilter (übernehmen und neu öffnen)','options'=>$options]
        ],'actions'=>[
            ['type'=>'Button','caption'=>'Diagnose + Inventar aktualisieren','onClick'=>'IHD_RefreshInventory($id); echo "Diagnose abgeschlossen. Neu laden.";'],
            ['type'=>'Button','caption'=>'Variablenbeobachtung neu verbinden','onClick'=>'IHD_ReconnectVariableObservation($id); echo "Passive Registrierung erneuert. Neu laden.";'],
            ['type'=>'Button','caption'=>'JSON für ausgewählten Raum erzeugen','onClick'=>'echo IHD_ExportSelectedRoom($id);'],
            ['type'=>'Label','caption'=>(string)$this->GetValue('Summary')],
            ['type'=>'Label','caption'=>'KNX: '.($report['coverage']['knx']??'unbekannt').' | Trace: '.($report['coverage']['trace']??'unbekannt').' | ETS: '.($report['discovery']['ets']['coverage']??'unbekannt')],
            ['type'=>'Label','caption'=>'KNX-Quellenprüfung: '.$knxStatus.' | Letztes Telegramm: '.(!empty($knxHealth['lastSampleAt'])?date('d.m. H:i:s',(int)$knxHealth['lastSampleAt']):'keines').' | Dateistand: '.(!empty($knxHealth['fileMtime'])?date('d.m. H:i:s',(int)$knxHealth['fileMtime']):'unbekannt').' | Restbytes: '.($knxHealth['pendingBytes']??0)],
            ['type'=>'Label','caption'=>'KNX-Filter: '.($knxHealth['lastFilterRead']['acceptedRows']??0).' von '.($knxHealth['lastFilterRead']['rawRowsRead']??0).' Zeilen übernommen | Kein passender GA-Eintrag: '.($knxHealth['lastFilterRead']['rejectedReasons']['ga_outside_scope']??0).' | GA-Format/Typ: '.(($knxHealth['lastFilterRead']['rejectedReasons']['ga_invalid_format']??0)+($knxHealth['lastFilterRead']['rejectedReasons']['ga_not_string']??0)).' | GA fehlt: '.($knxHealth['lastFilterRead']['rejectedReasons']['ga_missing']??0).' | Systemzeilen: '.($knxHealth['lastFilterRead']['systemRows']??0)],
            ['type'=>'Label','caption'=>($knxHealth['state']??'')==='logger_max_lines_reached'?'KNX Traffic Logger: Zeilenlimit '.($knxHealth['activeLineLimit']['lines']??$knxHealth['configuredMaxLines']??'unbekannt').' erreicht. Bitte Logger-Limit erhöhen oder Datei im Logger rotieren. Diagnose bleibt passiv.':'KNX Traffic Logger: Konfiguriertes Zeilenlimit '.($knxHealth['configuredMaxLines']??'unbekannt')],
            ['type'=>'Label','caption'=>'Variablenbeobachtung: '.$vmStatus.' | Registrierung '.($vm['subscription']['active']??0).'/'.($vm['subscription']['expected']??0).' | Letztes Journal: '.(!empty($vm['lastJournalEvent'])?date('d.m. H:i:s',(int)$vm['lastJournalEvent']):'keines').' | Neuere Metadaten: '.($vm['metadataAheadCount']??0)],
            ['type'=>'Label','caption'=>'Analyse-Stichprobe: KNX '.($report['analysisSampleCounts']['knx']??0).' | Variable '.($report['analysisSampleCounts']['variable']??0).' | Trace '.($report['analysisSampleCounts']['trace']??0).'. Getrennte Kontingente.'],
            ['type'=>'Label','caption'=>'24h (Stundenblöcke, erfasste Zeilen): KNX '.($stat['knx']??0).' | Variable '.($stat['variable']??0).' | Trace '.($stat['trace']??0).'. Keine vollständige Busstatistik.'],
            ['type'=>'List','name'=>'FindingPreview','caption'=>'Diagnosehinweise','rowCount'=>12,'add'=>false,'delete'=>false,
                'columns'=>$columns(['severity'=>'Bewertung','code'=>'Prüfung','room'=>'Raum','device'=>'Gerät','object'=>'Objekt-ID','note'=>'Hinweis']),'values'=>$findings],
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
            ['type'=>'Label','caption'=>'Vollständigen Diagnose JSON Export, Raumdiagnose JSON Export oder 24h Statistik JSON im Objektbaum kopieren. Zuordnungsvorschläge im RoomsCatalog-Konfigurator bearbeiten.']
        ]]);
    }
}
