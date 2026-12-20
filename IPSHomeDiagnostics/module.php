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
        $this->RegisterAttributeString('Inventory','{}');
        $this->RegisterAttributeString('Subscribed','[]');
        $this->RegisterAttributeString('KnxCursor','{}');
        $this->RegisterAttributeString('TraceSeen','[]');
        $this->RegisterAttributeInteger('TraceCursor',0);
        $this->RegisterAttributeInteger('TraceBoot',0);
        $this->RegisterAttributeString('CatalogHash','');
        $this->RegisterVariableString('Summary','Diagnose Zusammenfassung','',0);
        $this->RegisterVariableString('Report','Diagnose JSON Export','',1);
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
        }
    }

    private function subscribe(array $ids): void
    {
        $old=json_decode($this->ReadAttributeString('Subscribed'),true)?:[];
        $ids=array_values(array_filter($ids,static fn($id)=>IPS_VariableExists($id)));
        if (!defined('VM_UPDATE')) $ids=[];
        if (defined('VM_UPDATE')) {
            foreach (array_diff($old,$ids) as $id) $this->UnregisterMessage($id,VM_UPDATE);
            foreach (array_diff($ids,$old) as $id) $this->RegisterMessage($id,VM_UPDATE);
        }
        $this->WriteAttributeString('Subscribed',IAHLightingCatalog::json($ids));
    }

    public function MessageSink($TimeStamp,$SenderID,$Message,$Data)
    {
        if (!$this->ReadPropertyBoolean('Active') || !defined('VM_UPDATE') || $Message!==VM_UPDATE) return;
        if (!in_array((int)$SenderID,json_decode($this->ReadAttributeString('Subscribed'),true)?:[],true)) return;
        try {
            $value=IAHLightingCatalog::value((int)$SenderID);
            if (!($value['available']??false)) return;
            (new IAHDiagnosticJournal($this->InstanceID))->append([['kind'=>'variable','time'=>microtime(true),'id'=>(int)$SenderID,
                'value'=>$value['value'],'changed'=>is_bool($Data[1]??null)?$Data[1]:null,'updated'=>$value['updated']]]);
        } catch(Throwable $e) { $this->SendDebug('Passive observation','Journal update failed',0); }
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
        $rows=[];$budget=60;
        $count=count($ids);
        $cursor=$count?($this->ReadAttributeInteger('TraceCursor')%$count):0;
        $visit=array_merge(array_slice($ids,$cursor),array_slice($ids,0,$cursor));
        foreach (array_slice($visit,0,120) as $id) {
            if ($budget<=0) break;
            $cursor++;
            try {
                foreach (array_reverse((array)IPS_GetTraceIDList($id)) as $traceId) {
                    if ($budget<=0) break;
                    if (!is_int($traceId) || isset($seen[$traceId])) continue;
                    $budget--;
                    $list=IPS_GetTraceList($traceId);
                    $seen[$traceId]=true;
                    foreach (array_slice((array)$list,0,30) as $entry) {
                        if (!is_array($entry)) continue;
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
        return ['coverage'=>'bounded_best_effort','rows'=>$rows];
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
            $this->subscribe($result['variables']);
            $knx=IAHHomeDiagnosticsCore::knx($result['variables']);
            $triggers=IAHHomeDiagnosticsCore::triggers($result['variables']);
            $group=max(-1,min(31,$this->ReadPropertyInteger('KnxLightingMainGroup')));
            $inventory=json_decode($this->ReadAttributeString('Inventory'),true)?:[];
            if (($inventory['hash']??'')!==$hash||($inventory['group']??-2)!==$group||time()-(int)($inventory['at']??0)>600) {
                $inventory=IAHHomeDiagnosticsCore::candidates($result['variables'],$group)+['hash'=>$hash,'group'=>$group,'at'=>time()];
                $inventory['ets']=IAHHomeDiagnosticsCore::ets($id,$group,array_values(array_unique(array_merge($knx['addresses'],$inventory['addresses']??[]))));
                $this->WriteAttributeString('Inventory',IAHLightingCatalog::json($inventory));
            }
            $mappedAddresses=$knx['addresses'];
            $knx['addresses']=array_values(array_unique(array_merge($mappedAddresses,$inventory['addresses']??[],$inventory['ets']['addresses']??[])));
            $result['discovery']=$inventory;
            $result['mappedAddresses']=$mappedAddresses;
            foreach($knx['instances'] as $protocol) if($protocol['emulated']===true)
                $result['findings'][]=['kind'=>'review','code'=>'knx_emulated_status','id'=>$protocol['id'],'ga'=>$protocol['ga']];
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
            }
            $trace=$this->traces($result['variables']);
            $journal->append($trace['rows']);
            $recent=array_values(array_filter($journal->recent(500),static function($event) use($result,$knx) {
                if (($event['kind']??'')==='knx') return in_array($event['ga']??'', $knx['addresses'],true);
                return in_array((int)($event['id']??$event['observedFor']??0),$result['variables'],true);
            }));
            $lighting=[];
            if (function_exists('IAL_GetReport')) {
                foreach (IPS_GetInstanceListByModuleID('{E7FC80FB-7CB6-48C4-AD53-8F5680C072B6}') as $instance) {
                    $candidate=json_decode(IAL_GetReport($instance),true);
                    if (is_array($candidate)&&($candidate['catalogId']??0)===$id&&($candidate['catalogHash']??'')===$hash
                        && time()-(int)($candidate['at']??0)<180) $lighting[]=$candidate;
                }
            }
            $result['adaptiveLighting']=count($lighting)===1?$lighting[0]:null;
            $result['findings']=array_merge($result['findings'],IAHHomeDiagnosticsCore::correlations($rows,$recent,time()));
            $unmapped=[];
            foreach($recent as $event) if(($event['kind']??'')==='knx'&&!in_array($event['ga'],$mappedAddresses,true)) $unmapped[$event['ga']]=true;
            $result['observedUnmappedKnxAddresses']=array_keys($unmapped);
            $result+=['schema'=>1,'mode'=>'passive','at'=>time(),'catalogId'=>$id,'catalogHash'=>$hash,'deviceActions'=>0,
                'protocols'=>$knx,'multipleTriggers'=>$triggers,'events'=>$recent,
                'coverage'=>['knx'=>$knxData['coverage'],'knxGap'=>$knxData['gap'],'loggerActive'=>$knxData['loggerActive']??null,
                    'trace'=>$trace['coverage'],'variableUpdates'=>defined('VM_UPDATE'),'eventExportLimit'=>500]];
            $this->SetValue('Report',IAHLightingCatalog::json($result));
            $this->SetValue('Summary',count($result['items']).' Katalogeintraege, '.count($result['findings']).' Pruefhinweise, '.count($recent).' Ereignisse. Keine Geraeteaktionen.');
            $this->WriteAttributeString('CatalogHash',$hash);
        } catch(Throwable $e) {
            $this->subscribe([]);
            $this->SetValue('Summary','Diagnose unvollstaendig: '.$e->getMessage());
            $this->SetValue('Report','{}');
        }
    }

    public function GetVoiceSummary(int $catalogId): string
    {
        if (!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('AllowVoiceSummary')) return '{}';
        $report=json_decode((string)$this->GetValue('Report'),true)?:[];
        if (($report['catalogId']??0)!==$catalogId || time()-(int)($report['at']??0)>max(180,$this->ReadPropertyInteger('Interval')*3)) return '{}';
        return IAHLightingCatalog::json(['count'=>count($report['items']??[]),'findings'=>count($report['findings']??[]),
            'events'=>count($report['events']??[]),'lighting'=>$report['adaptiveLighting']['counts']??null,'coverage'=>$report['coverage'],'at'=>$report['at']]);
    }

    public function GetConfigurationForm(): string
    {
        $report=json_decode((string)$this->GetValue('Report'),true)?:[];
        $titles=[];
        foreach($report['items']??[] as $item) $titles[$item['ref']]=$item['title'];
        $findings=[];
        foreach($report['findings']??[] as $finding) $findings[]=[
            'code'=>$finding['code']??'','device'=>$titles[$finding['ref']??'']??'',
            'object'=>(int)($finding['id']??$finding['commandId']??0),'note'=>$finding['note']??''
        ];
        return IAHLightingCatalog::json(['elements'=>[
            ['type'=>'Label','caption'=>'Passiv: keine KNX-Lese-/Schreibtelegramme, keine Schaltbefehle. Lokal, maximal 5 Journaldateien.'],
            ['type'=>'CheckBox','name'=>'Active','caption'=>'Diagnose aktivieren'],
            ['type'=>'SelectScript','name'=>'CatalogScriptID','caption'=>'RoomsCatalog PROD (0 = automatisch)'],
            ['type'=>'SelectInstance','name'=>'KnxLoggerInstance','caption'=>'KNXDeviceTools Traffic Logger (0 = automatisch)'],
            ['type'=>'NumberSpinner','name'=>'KnxLightingMainGroup','caption'=>'KNX-Licht-Hauptgruppe fuer Suchkandidaten (-1 = aus)','minimum'=>-1,'maximum'=>31],
            ['type'=>'CheckBox','name'=>'UseTrace','caption'=>'Insight-Traces nutzen falls verfuegbar'],
            ['type'=>'CheckBox','name'=>'AllowVoiceSummary','caption'=>'Alexa aggregierte Diagnose erlauben (nur lesend)'],
            ['type'=>'NumberSpinner','name'=>'Interval','caption'=>'Intervall (Sekunden)','minimum'=>10,'maximum'=>120]
        ],'actions'=>[
            ['type'=>'Button','caption'=>'Diagnose aktualisieren','onClick'=>'IHD_Tick($id); echo "Diagnose abgeschlossen. Neu laden.";'],
            ['type'=>'Label','caption'=>(string)$this->GetValue('Summary')],
            ['type'=>'Label','caption'=>'KNX: '.($report['coverage']['knx']??'unbekannt').' | Trace: '.($report['coverage']['trace']??'unbekannt').' | ETS: '.($report['discovery']['ets']['coverage']??'unbekannt')],
            ['type'=>'List','name'=>'FindingPreview','caption'=>'Pruefhinweise (keine bestaetigten Fehler)','rowCount'=>12,'add'=>false,'delete'=>false,
                'columns'=>[
                    ['name'=>'code','caption'=>'Pruefung','width'=>'220px','save'=>false],
                    ['name'=>'device','caption'=>'Geraet','width'=>'180px','save'=>false],
                    ['name'=>'object','caption'=>'Objekt-ID','width'=>'90px','save'=>false],
                    ['name'=>'note','caption'=>'Hinweis','width'=>'auto','save'=>false]
                ],'values'=>$findings],
            ['type'=>'Label','caption'=>'JSON aus der Variable Diagnose JSON Export kopieren. Enthaelt lokale Geraetenamen, IDs und gefilterte Ereignisse.']
        ]]);
    }
}
