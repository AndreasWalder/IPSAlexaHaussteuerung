<?php
declare(strict_types=1);
namespace IAHKICost;

trait OpenAICostsTrait
{
    private function officialCostCategory(): int
    {
        $root=(int)@\IPS_GetObjectIDByIdent('iahKICost',$this->InstanceID);
        return $root>0?(int)@\IPS_GetObjectIDByIdent('iahKICostAlle',$root):0;
    }

    private function EnsureOfficialOpenAICostVariables(): void
    {
        $cat=$this->officialCostCategory();if($cat<=0)return;
        foreach([
            'openaiOfficialTodayUSD'=>['OpenAI – gemeldete Kosten heute (USD, UTC)',VARIABLETYPE_FLOAT,'IAH.KICostUSD'],
            'openaiOfficialMonthUSD'=>['OpenAI – gemeldete Kosten diesen Monat (USD, UTC)',VARIABLETYPE_FLOAT,'IAH.KICostUSD'],
            'openaiOfficialPeriodUSD'=>['OpenAI – gemeldete Kosten im Zeitraum (USD)',VARIABLETYPE_FLOAT,'IAH.KICostUSD'],
            'openaiOfficialAvailable'=>['OpenAI – Kostenabruf aktuell erfolgreich',VARIABLETYPE_BOOLEAN,''],
            'openaiOfficialPeriod'=>['OpenAI – Auswertungszeitraum (UTC)',VARIABLETYPE_STRING,''],
            'openaiOfficialRetrievedAt'=>['OpenAI – Kosten zuletzt abgerufen',VARIABLETYPE_STRING,''],
            'openaiOfficialStatus'=>['OpenAI – Kostenquelle / Abrufstatus',VARIABLETYPE_STRING,''],
            'openaiCreditBalance'=>['OpenAI – verbleibendes Guthaben',VARIABLETYPE_STRING,''],
            'openaiAccessStatus'=>['OpenAI – letzter API-Zustand',VARIABLETYPE_STRING,''],
            'openaiAccessErrorCode'=>['OpenAI – letzter API-Fehlercode',VARIABLETYPE_STRING,''],
            'openaiAccessCheckedAt'=>['OpenAI – API-Zustand zuletzt festgestellt',VARIABLETYPE_STRING,''],
        ] as $ident=>[$name,$type,$profile])$this->ensureVar($cat,$name,$ident,$type,$profile,null);
        $this->PublishOfficialOpenAICosts();
    }

    private function officialCostSignature(): string
    {
        return hash('sha256',$this->ReadPropertyString('OpenAICostAdminKey')."\0"
            .$this->ReadPropertyString('OpenAICostSince'));
    }

    protected function FetchOfficialOpenAICosts(string $key,string $since,int $now): array
    {
        return \IAHOpenAICosts::fetch($key,$since,$now);
    }

    public function RefreshOpenAICosts(): bool
    {
        $enabled=$this->ReadPropertyBoolean('OpenAICostSyncEnabled');
        $key=trim($this->ReadPropertyString('OpenAICostAdminKey'));
        $this->SetTimerInterval('OpenAICostRefresh',$enabled&&$key!==''?15*60*1000:0);
        if(!$enabled||$key===''){$this->PublishOfficialOpenAICosts();return false;}
        $mutex='IAH.OpenAICosts.'.$this->InstanceID;
        if(!\IPS_SemaphoreEnter($mutex,100))return false;
        try{
            $signature=$this->officialCostSignature();
            $state=json_decode($this->ReadAttributeString('OpenAICostSnapshot'),true);
            if(!is_array($state)||($state['signature']??'')!==$signature)$state=['signature'=>$signature];
            try{
                $data=$this->FetchOfficialOpenAICosts($key,$this->ReadPropertyString('OpenAICostSince'),time());
                $state=['signature'=>$signature,'data'=>$data,'error'=>''];$ok=true;
            }catch(\Throwable $e){
                $state['error']=$e instanceof \IAHOpenAICostsException?$e->getMessage()
                    :'Offizielle Kosten konnten technisch nicht abgerufen werden.';
                $ok=false;
                \IPS_LogMessage('Alexa','OpenAICosts.refresh_failed '.json_encode([
                    'reason'=>$e instanceof \IAHOpenAICostsException?$e->reason:'internal',
                    'httpStatus'=>in_array((int)$e->getCode(),[400,401,403,429,500,502,503,504],true)?(int)$e->getCode():0,
                ],JSON_THROW_ON_ERROR));
            }
            $this->WriteAttributeString('OpenAICostSnapshot',json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        }finally{\IPS_SemaphoreLeave($mutex);}
        $this->PublishOfficialOpenAICosts();
        if(method_exists($this,'RefreshKICostDisplay'))$this->RefreshKICostDisplay();
        return $ok;
    }

    private function officialCostView(): array
    {
        $state=json_decode($this->ReadAttributeString('OpenAICostSnapshot'),true);
        $current=is_array($state)&&($state['signature']??'')===$this->officialCostSignature();
        $data=$current&&is_array($state['data']??null)?$state['data']:null;
        $enabled=$this->ReadPropertyBoolean('OpenAICostSyncEnabled');
        $hasKey=trim($this->ReadPropertyString('OpenAICostAdminKey'))!=='';
        $fresh=$data!==null&&time()-(int)$data['retrievedAt']<=30*60
            &&gmdate('Y-m-d',(int)$data['end'])===gmdate('Y-m-d');
        $status=match(true){
            !$enabled=>'Offizieller Kostenabruf deaktiviert.',
            !$hasKey=>'Separater OpenAI-Admin-Schlüssel für den Kostenabruf fehlt.',
            !empty($state['error'])&&$current=>'Abruf fehlgeschlagen: '.$state['error'],
            $data===null=>'Noch keine offiziellen Kostendaten abgerufen.',
            !$fresh=>'Abruf veraltet – letzte erfolgreiche Werte.',
            default=>'OpenAI Costs API · gesamte Organisation · USD · Tagesgrenzen UTC. Meldedaten können nachlaufen.',
        };
        if($data!==null&&(!$enabled||!empty($state['error'])))$status.=' Angezeigt wird der letzte erfolgreiche Stand.';
        return ['data'=>$data,'status'=>$status,'available'=>$enabled&&$hasKey&&$fresh&&empty($state['error'])];
    }

    private function officialAccessView(): array
    {
        $state=json_decode($this->ReadAttributeString('OpenAIAccessSnapshot'),true);
        if(!is_array($state)||($state['keySignature']??'')!==hash('sha256',$this->ReadPropertyString('KIIntentApiKey')))
            return ['status'=>'Noch nicht geprüft – API-ZUGRIFF JETZT PRÜFEN verwenden.','code'=>'','at'=>''];
        return $state;
    }

    public function RecordOpenAIAccessStatus(string $json): bool
    {
        $input=json_decode($json,true);
        if(!is_array($input))return false;
        $code=(string)($input['apiErrorCode']??'');
        $known=['credit_balance_exhausted','insufficient_quota','organization_usage_limit_exceeded',
            'organization_spend_limit_exceeded','project_spend_limit_exceeded','api_key_spend_limit_exceeded',
            'rate_limit_exceeded','slow_down','invalid_api_key','model_not_found'];
        if(!in_array($code,$known,true))$code='';
        $kind=(string)($input['errorKind']??'');
        $status=match(true){
            ($input['ok']??false)===true=>'API erreichbar (letzte erfolgreiche Antwort).',
            $code==='credit_balance_exhausted'=>'Guthaben aufgebraucht (API-Antwort).',
            $kind==='api_quota'=>'Guthaben- oder Nutzungslimit erreicht (API-Antwort).',
            $kind==='api_rate_limit'=>'Anfragelimit erreicht (API-Antwort).',
            $kind==='api_rate_or_quota'=>'API-Limit erreicht; genaue Ursache nicht mitgeteilt.',
            $kind==='api_auth'=>'API-Schlüssel oder Berechtigungen abgelehnt.',
            $kind==='api_model'=>'Ausgewähltes Modell nicht verfügbar.',
            $kind==='api_configuration'=>'KI-Konfiguration unvollständig.',
            $kind==='api_timeout'=>'API-Zeitlimit erreicht.',
            $kind==='api_transport'=>'API-Verbindung fehlgeschlagen.',
            $kind==='api_unavailable'=>'KI-Dienst nicht verfügbar.',
            in_array($kind,['api_invalid_answer','api_invalid_response'],true)=>'API-Antwort nicht verwertbar.',
            default=>'',
        };
        if($status==='')return false;
        $state=['status'=>$status,'code'=>$code,
            'at'=>(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna')))->format(DATE_ATOM),
            'keySignature'=>hash('sha256',$this->ReadPropertyString('KIIntentApiKey'))];
        $this->WriteAttributeString('OpenAIAccessSnapshot',json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $this->PublishOfficialOpenAICosts();
        return true;
    }

    private function PublishOfficialOpenAICosts(): void
    {
        $cat=$this->officialCostCategory();if($cat<=0)return;
        $view=$this->officialCostView();$data=$view['data'];$access=$this->officialAccessView();
        $values=['openaiOfficialAvailable'=>$view['available'],'openaiOfficialStatus'=>$view['status'],
            'openaiCreditBalance'=>'Kein dokumentierter öffentlicher Abruf; kein automatisch bekannter Geldbetrag.',
            'openaiAccessStatus'=>$access['status'],'openaiAccessErrorCode'=>$access['code'],
            'openaiAccessCheckedAt'=>$access['at'],
            'openaiOfficialRetrievedAt'=>$data!==null?(new \DateTimeImmutable('@'.$data['retrievedAt']))
                ->setTimezone(new \DateTimeZone('Europe/Vienna'))->format(DATE_ATOM):'',
            'openaiOfficialPeriod'=>$data!==null?gmdate('Y-m-d H:i:s',$data['start']).' bis '
                .gmdate('Y-m-d H:i:s',$data['end']).' UTC':'Noch keine Daten',
        ];
        foreach(['openaiOfficialTodayUSD'=>'todayUSD','openaiOfficialMonthUSD'=>'monthUSD',
            'openaiOfficialPeriodUSD'=>'periodUSD'] as $ident=>$field){
            $id=(int)@\IPS_GetObjectIDByIdent($ident,$cat);
            if($id>0&&\IPS_VariableExists($id)){
                // Before the first valid fetch (or after changing accounts), never show a misleading zero.
                \IPS_SetHidden($id,$data===null);
                if($data!==null)\SetValueFloat($id,(float)$data[$field]);
            }
        }
        foreach($values as $ident=>$value){
            $id=(int)@\IPS_GetObjectIDByIdent($ident,$cat);
            if($id<=0||!\IPS_VariableExists($id))continue;
            if(is_bool($value))\SetValueBoolean($id,$value);else \SetValueString($id,$value);
        }
        if(method_exists($this,'UpdateFormField'))$this->UpdateFormField('OpenAICostStatus','caption',$view['status']);
    }

    private function RenderOfficialOpenAICosts(): string
    {
        if(!method_exists($this,'ReadAttributeString'))return '';
        $view=$this->officialCostView();$data=$view['data'];$access=$this->officialAccessView();
        $esc=static fn(string $value):string=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<div style="border:1px solid #aac4d6;border-radius:8px;padding:12px;margin:12px 0">'
            .'<b>Von OpenAI gemeldete Kosten · gesamte Organisation</b><p>'.$esc($view['status']).'</p>';
        if($data!==null){
            $html.='<p>Heute (UTC): $'.number_format($data['todayUSD'],6,',','.')
                .' · Monat (UTC): $'.number_format($data['monthUSD'],6,',','.')
                .' · Zeitraum: $'.number_format($data['periodUSD'],6,',','.').'</p>'
                .'<p>Zeitraum: '.gmdate('Y-m-d',$data['start']).' bis '.gmdate('Y-m-d H:i:s',$data['end'])
                .' UTC · Abgerufen: '.gmdate('Y-m-d H:i:s',$data['retrievedAt']).' UTC</p>';
        }
        return $html.'<p>Letzter API-Zustand: '.$esc($access['status']).' '.$esc($access['code']).' '.$esc($access['at']).'</p>'
            .'<p>Verbleibendes Prepaid-Guthaben: nicht automatisch abrufbar. Verbrauchskosten sind kein Kontostand.</p></div>';
    }
}
