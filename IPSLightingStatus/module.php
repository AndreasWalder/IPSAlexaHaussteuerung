<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/LightingStatusPublisher.php';

class IPSLightingStatus extends IPSModule
{
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyBoolean('Active',false);
        $this->RegisterPropertyBoolean('PublishKNX',false);
        $this->RegisterPropertyInteger('Interval',2);
        $this->RegisterAttributeString('LastSent','{}');
        $this->RegisterVariableString('Summary','Status Zusammenfassung','',0);
        $this->RegisterVariableString('Report','Status JSON','',1);
        $this->RegisterTimer('Status',0,'ILS_Tick($_IPS["TARGET"]);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->WriteAttributeString('LastSent','{}');
        $active=$this->ReadPropertyBoolean('Active');
        $this->SetTimerInterval('Status',$active?max(1,min(30,$this->ReadPropertyInteger('Interval')))*1000:0);
        if(!$active) $this->SetValue('Summary','Statusberechnung deaktiviert. Keine Ausgaben.');
    }

    public function Tick(): void
    {
        if(!$this->ReadPropertyBoolean('Active'))return;
        if(!IPS_SemaphoreEnter('IAHLightingStatusPublisher',500))return;
        try {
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
            $last=json_decode($this->ReadAttributeString('LastSent'),true)?:[];
            $next=[];$items=[];$writes=0;$local=0;
            $publish=$this->ReadPropertyBoolean('PublishKNX');
            foreach($rows as $ref=>$row) {
                if(empty($row['rule']['statusOutputId']))continue;
                $item=['room'=>$row['roomLabel'],'title'=>$row['title'],'status'=>IAHLightingCatalog::status($row,[IAHLightingCatalog::class,'value'])];
                try {
                    $target=IAHLightingStatusPublisher::target($row,$rows,$triggers);
                    $item['target']=$target;
                    $value=IAHLightingStatusPublisher::value($item['status']);
                    if($value===null)throw new RuntimeException('Keine eindeutige Statusquelle; Ausgabe bleibt unverändert.');
                    $sent=$last[$ref]??[];
                    if($publish&&$target['ga']!=='') {
                        if(IAHLightingStatusPublisher::shouldSend($target,$value,$sent,time(),true)) {
                            // Persist failed/attempted send first, so repeated failures are rate limited even on an exception.
                            $next[$ref]=['id'=>$target['id'],'ga'=>$target['ga'],'value'=>$value,'at'=>time(),'ok'=>false];
                            $ok=IPS_RequestAction($target['instance'],'Value',$value);
                            if(!$ok)throw new RuntimeException('KNX-Statusübertragung nicht akzeptiert.');
                            $next[$ref]['ok']=true;$writes++;
                        } else $next[$ref]=$sent;
                        $item['knx']=!empty($next[$ref]['ok'])&&($next[$ref]['value']??null)===$value?'Status gesendet':'Wartet / Wiederholung begrenzt';
                    } else $item['knx']=$target['ga']===''?'Nur lokal':'Vorschau – KNX deaktiviert';
                    // Never write a KNX instance's read-only status variable directly, even after publication.
                    // Only the owning KNX module updates its cache via the explicit status action.
                    if(IAHLightingStatusPublisher::updateLocal($target,$value))$local++;
                    $item['actual']=IAHLightingCatalog::value($target['id']);
                    $item['result']=$target['ga']!==''&&!$publish?'Vorschau (keine Änderung der KNX-Variable)':'OK';
                } catch(Throwable $e) {
                    if(!isset($next[$ref])&&isset($last[$ref]))$next[$ref]=$last[$ref];
                    $item['result']=$e->getMessage();
                }
                $items[]=$item;
            }
            $this->WriteAttributeString('LastSent',IAHLightingCatalog::json($next));
            $this->SetValue('Report',IAHLightingCatalog::json(['at'=>time(),'catalogId'=>$id,'catalogHash'=>$hash,'items'=>$items,'knxStatusWrites'=>$writes,'localStatusUpdates'=>$local,'deviceActions'=>0]));
            $this->SetValue('Summary',count($items).' Statusausgaben; '.$writes.' KNX-Rückmeldungen, '.$local.' lokale Updates. Keine Lampen-Schaltbefehle.');
        } catch(Throwable $e) {
            $this->SetValue('Summary','Lichtstatus: '.$e->getMessage());
        } finally {IPS_SemaphoreLeave('IAHLightingStatusPublisher');}
    }

    public function GetConfigurationForm(): string
    {
        $report=json_decode((string)$this->GetValue('Report'),true)?:[];$values=[];
        foreach($report['items']??[] as $i) {
            $s=$i['status']??[];$v=!empty($s['partial'])?'Teilweise EIN':(($s['value']??null)===true?'EIN':(($s['value']??null)===false?'AUS':'Unbekannt'));
            $values[]=['room'=>$i['room'],'title'=>$i['title'],'value'=>$v,'ga'=>$i['target']['ga']??'','result'=>$i['result'],'knx'=>$i['knx']??''];
        }
        $columns=[];
        foreach(['room'=>'Raum','title'=>'Licht','value'=>'Berechneter Status','ga'=>'Status-GA','knx'=>'Übertragung','result'=>'Ergebnis'] as $name=>$caption)
            $columns[]=['name'=>$name,'caption'=>$caption,'width'=>$name==='result'?'auto':'150px','save'=>false];
        return IAHLightingCatalog::json(['elements'=>[
            ['type'=>'Label','caption'=>'Ausgaben ausschließlich aus RoomsCatalog PROD. KNX nur separat bestätigte DPT 1.011 Status-GA (1/4/x). Keine Schaltadressen, keine adaptive Steuerung.'],
            ['type'=>'CheckBox','name'=>'Active','caption'=>'Lichtstatus berechnen / lokale Ausgaben aktualisieren'],
            ['type'=>'CheckBox','name'=>'PublishKNX','caption'=>'Explizit konfigurierte KNX-Status-GA senden (ETS-Zuordnung vorher prüfen)'],
            ['type'=>'NumberSpinner','name'=>'Interval','caption'=>'Intervall (Sekunden)','minimum'=>1,'maximum'=>30]
        ],'actions'=>[
            ['type'=>'Button','caption'=>'Status jetzt aktualisieren','onClick'=>'ILS_Tick($id); echo "Status aktualisiert. Neu laden.";'],
            ['type'=>'Label','caption'=>(string)$this->GetValue('Summary')],
            ['type'=>'List','name'=>'Outputs','caption'=>'Statusausgaben aus PROD','rowCount'=>12,'add'=>false,'delete'=>false,'columns'=>$columns,'values'=>$values]
        ]]);
    }
}
