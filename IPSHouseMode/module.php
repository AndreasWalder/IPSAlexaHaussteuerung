<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/FormRefresh.php';
require_once __DIR__.'/../libs/HouseMode.php';
require_once __DIR__.'/../libs/HouseModeSchedule133.php';

class IPSHouseMode extends IPSModule
{
    use IAHFormRefresh;
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyBoolean('Active',true);
        $this->RegisterPropertyBoolean('PublishKNX',false);
        $this->RegisterPropertyBoolean('LegacyReviewed',false);
        $this->RegisterPropertyInteger('NightVariableID',IAHHouseMode::NIGHT_ID);
        $this->RegisterPropertyInteger('DayVariableID',IAHHouseMode::DAY_ID);
        $this->RegisterPropertyBoolean('RulesEnabled',false);
        $this->RegisterPropertyString('ModeRules','[]');
        foreach(IAHHouseModeSchedule133::DEFAULTS as $key=>$value){
            if(is_bool($value))$this->RegisterPropertyBoolean($key,$value);
            elseif(is_int($value))$this->RegisterPropertyInteger($key,$value);
            else $this->RegisterPropertyString($key,$value);
        }
        $this->RegisterAttributeString('AutoState133','{}');
        $this->RegisterAttributeString('LegacyEvents134','{}');
        $this->RegisterAttributeString('StableMode','');
        $this->RegisterAttributeString('Candidate','');
        $this->RegisterAttributeString('LastCommand','{}');
        $this->RegisterAttributeString('LastRules','[]');
        $this->RegisterVariableString('Mode','Hausbetriebsart','',0);
        $this->RegisterVariableBoolean('Known','Tag/Nacht gültig','',1);
        $this->RegisterVariableBoolean('NightMode','Nacht','~Switch',2);
        $this->RegisterVariableBoolean('DayMode','Tag','~Switch',3);
        $this->RegisterVariableString('Report','Hausbetriebsart Diagnose','',4);
        $this->RegisterTimer('Observe',0,'IHM_Tick($_IPS["TARGET"]);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $cfg=$this->autoConfig();
        $state=$this->autoState();
        $signature=hash('sha256',IAHLightingCatalog::json($cfg));
        if(($state['signature']??'')!==$signature){
            // New configuration starts a new evaluation, not a stale pending command.
            $this->saveAutoState(['signature'=>$signature]);
        }
        $this->WriteAttributeString('StableMode','');
        $this->WriteAttributeString('Candidate','');
        $can=$this->ReadPropertyBoolean('Active')&&$this->ReadPropertyBoolean('PublishKNX')&&$this->ReadPropertyBoolean('LegacyReviewed');
        foreach(['NightMode','DayMode'] as $ident){if($can)$this->EnableAction($ident);else $this->DisableAction($ident);}
        $this->SetTimerInterval('Observe',$this->ReadPropertyBoolean('Active')?5*1000:0);
        $this->SetValue('Known',false);
        $this->SetValue('Mode','unknown');
    }

    private function ids(): array
    {
        return [$this->ReadPropertyInteger('NightVariableID'),$this->ReadPropertyInteger('DayVariableID')];
    }

    private function readMode(): array
    {
        [$n,$d]=$this->ids();
        if(count(IPS_GetInstanceListByModuleID(IAHHouseMode::MODULE))!==1||!$this->ReadPropertyBoolean('Active')||$n<=0||$d<=0||$n===$d)
            return ['mode'=>'unknown','known'=>false,'reason'=>'Deaktiviert oder ungültige Zuordnung','source'=>'central_knx'];
        return IAHHouseMode::observe(IAHLightingCatalog::value($n),IAHLightingCatalog::value($d));
    }

    /** Native actions only, never invoke a custom script on a KNX mode output. */
    private function target(int $id,string $ga,int $expectedParent): array
    {
        if(!IPS_VariableExists($id))throw new RuntimeException('KNX-Variable fehlt: '.$id);
        $m=IPS_GetVariable($id);$p=IPS_GetParent($id);
        if(($m['VariableType']??-1)!==0||!IPS_InstanceExists($p)||!HasAction($id)
            ||(int)($m['VariableCustomAction']??-1)!==0||(int)($m['VariableAction']??0)!==$p)
            throw new RuntimeException('Boolean mit nativer KNX-Aktion erforderlich: '.$id);
        $module=(string)(IPS_GetInstance($p)['ModuleInfo']['ModuleName']??'');
        $cfg=json_decode(IPS_GetConfiguration($p),true,512,JSON_THROW_ON_ERROR);
        if(!is_array($cfg)||!preg_match('/^KNX (?:DPT 1|EIS (?:Group|Gruppe))$/i',$module))
            throw new RuntimeException('Keine KNX-DPT-1/EIS-Instanz: '.$p);
        $actual=isset($cfg['Address1'],$cfg['Address2'],$cfg['Address3'])?implode('/',[$cfg['Address1'],$cfg['Address2'],$cfg['Address3']]):null;
        if($actual===null)foreach(['GroupAddress','Address'] as $key){
            $a=$cfg[$key]??null;
            if(is_string($a)&&preg_match('~^\d+/\d+/\d+$~D',$a)){$actual=$a;break;}
        }
        // Old EIS may not expose the three-level address. Only the exact user-confirmed
        // legacy instance is accepted in that case, never an arbitrary boolean.
        if($actual!==$ga&&!(str_contains(strtolower($module),'eis')&&$actual===null&&$p===$expectedParent
            &&$id===IAHHouseMode::DAY_ID))
            throw new RuntimeException('Gruppenadresse stimmt nicht mit '.$ga.' überein.');
        if(isset($cfg['CapabilityWrite'])&&$cfg['CapabilityWrite']!==true)throw new RuntimeException('KNX Schreiben ist deaktiviert.');
        return ['id'=>$id,'instance'=>$p,'ga'=>$ga,'module'=>$module,'gaVerified'=>$actual===$ga];
    }

    public function SetMode(string $mode): bool
    {
        $lock='IHM_'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,1000))throw new RuntimeException('Hausbetriebsart beschäftigt.');
        try{
            $result=$this->sendMode($mode,'manual');
            if($this->ReadPropertyBoolean('AutoModeEnabled'))
                $this->saveAutoState(IAHHouseModeSchedule133::hold($this->autoState(),time(),$this->ReadPropertyInteger('AutoManualMinutes')));
            return $result;
        }finally{IPS_SemaphoreLeave($lock);}
    }

    private function sendMode(string $mode,string $source): bool
    {
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('PublishKNX')||!$this->ReadPropertyBoolean('LegacyReviewed'))
            throw new RuntimeException('KNX-Schreiben erst nach Prüfung der Alt-Skripte freigeben.');
        if(count(IPS_GetInstanceListByModuleID(IAHHouseMode::MODULE))!==1)throw new RuntimeException('Nur eine zentrale Instanz zulässig.');
        $done=[];$plan=[];
        try{
            [$n,$d]=$this->ids();
            if($n===$d)throw new RuntimeException('Tag und Nacht müssen getrennte Variablen sein.');
            $this->target($n,'5/0/3',41*1000+815);$this->target($d,'5/0/2',38*1000+400);
            $old=json_decode($this->ReadAttributeString('LastCommand'),true)?:[];
            if(!empty($old['at'])&&time()-(int)$old['at']<5)throw new RuntimeException('Vorherigen Auftrag abwarten.');
            $legacy=$this->legacyCandidates134();
            if(array_filter($legacy['rows'],static fn($r)=>$r['active']))
                throw new RuntimeException('Alte Tag-/Nacht-Ereignisse sind noch aktiv. Zuerst deaktivieren.');
            $plan=IAHHouseMode::pairPlan($mode,$n,$d);
            foreach($plan as $step){
                if(!RequestAction($step['id'],$step['value']))throw new RuntimeException('KNX-Aktion fehlgeschlagen: '.$step['id']);
                $done[]=$step;
            }
            $this->WriteAttributeString('LastCommand',IAHLightingCatalog::json(['at'=>time(),'mode'=>$mode,'source'=>$source,'sent'=>$done,'state'=>$plan?'sent_pending_feedback':'already_matches']));
            return true;
        }catch(Throwable $e){
            $this->WriteAttributeString('LastCommand',IAHLightingCatalog::json(['at'=>time(),'mode'=>$mode,'source'=>$source,'sent'=>$done,'state'=>'error','reason'=>$e->getMessage()]));
            throw $e;
        }
    }

    private function autoConfig(): array
    {
        $cfg=[];
        foreach(IAHHouseModeSchedule133::DEFAULTS as $key=>$value){
            $cfg[$key]=is_bool($value)?$this->ReadPropertyBoolean($key):(is_int($value)?$this->ReadPropertyInteger($key):$this->ReadPropertyString($key));
        }
        return $cfg;
    }
    private function autoState(): array
    {
        return json_decode($this->ReadAttributeString('AutoState133'),true)?:[];
    }
    private function saveAutoState(array $state): void
    {
        $json=IAHLightingCatalog::json($state);
        if($json!==$this->ReadAttributeString('AutoState133'))$this->WriteAttributeString('AutoState133',$json);
    }

    private function evaluateAuto(array $mode,?string $changed): array
    {
        $cfg=$this->autoConfig();$state=$this->autoState();$now=new DateTimeImmutable();
        $allowed=$cfg['AutoModeEnabled']&&$this->ReadPropertyBoolean('PublishKNX')&&$this->ReadPropertyBoolean('LegacyReviewed');
        $inputs=[];
        [$n,$d]=$this->ids();
        foreach(['AutoSunriseID'=>'sunrise','AutoSunsetID'=>'sunset','AutoLuxID'=>'lux'] as $key=>$name){
            $id=$cfg[$key];
            if($id>0&&!in_array($id,[$n,$d],true)&&IPS_VariableExists($id)&&IPS_GetParent($id)!==$this->InstanceID)
                $inputs[$name]=IAHLightingCatalog::value($id);
        }
        $evaluation=IAHHouseModeSchedule133::evaluate($cfg,$inputs,$now,$state);
        $state=$evaluation['state'];unset($evaluation['state']);
        $last=json_decode($this->ReadAttributeString('LastCommand'),true)?:[];
        if($cfg['AutoModeEnabled']&&$changed!==null&&!(($last['source']??'')==='auto'&&($last['mode']??'')===$changed
            &&time()-(int)($last['at']??0)<=30&&in_array($last['state']??'',['sent_pending_feedback','local_feedback_matches'],true))){
            // An independently observed KNX change is manual, including external scripts.
            // A simultaneous scheduled boundary is already the new phase for this override.
            if($evaluation['desired']!==null)$state['phase']=$evaluation['desired'];
            $state=IAHHouseModeSchedule133::hold($state,time(),$cfg['AutoManualMinutes']);
        }
        if($cfg['AutoManualMinutes']<0||$cfg['AutoManualMinutes']>1440){$allowed=false;$evaluation['reason']='Ungültige manuelle Sperrdauer.';}
        $decision=IAHHouseModeSchedule133::decide($state,$evaluation['desired'],!empty($mode['known'])?$mode['mode']:null,time(),$allowed);
        $state=$decision['state'];
        $this->saveAutoState($state); // persist attempt before any bus action; also retain passive Lux preview
        $result=null;
        if($decision['action']!==null){
            try{$result=$this->sendMode($decision['action'],'auto')?'angefordert':'fehlgeschlagen';}
            catch(Throwable $e){$result=$e->getMessage();}
        }
        return $evaluation+['enabled'=>$cfg['AutoModeEnabled'],'allowed'=>$allowed,'inputs'=>$inputs,'configuration'=>$cfg,'decision'=>$decision['reason'],
            'action'=>$decision['action'],'result'=>$result,'manualUntil'=>$state['manualUntil']??null,
            'manualPhase'=>$state['manualPhase']??null,'attempted'=>!empty($state['attempted'])];
    }

    public function RequestAction($Ident,$Value)
    {
        if(!in_array($Ident,['NightMode','DayMode'],true)||!is_bool($Value))throw new RuntimeException('Ungültige Betriebsart.');
        $this->SetMode(($Ident==='NightMode'?$Value:!$Value)?'night':'day');
    }

    private function rules(): array
    {
        $r=json_decode($this->ReadPropertyString('ModeRules'),true,12,JSON_THROW_ON_ERROR);
        if(!is_array($r)||!array_is_list($r)||count($r)>40)throw new RuntimeException('Maximal 40 Regeln.');
        return $r;
    }

    /** A confirmed new mode may run explicitly enabled rules, once; no retries. */
    private function runRules(string $mode): array
    {
        if(!$this->ReadPropertyBoolean('RulesEnabled')||!$this->ReadPropertyBoolean('LegacyReviewed'))return [];
        $out=[];[$n,$d]=$this->ids();$seen=[];
        foreach($this->rules() as $r){
            if(empty($r['enabled'])||($r['mode']??'')!==$mode)continue;
            $kind=(string)($r['kind']??'variable');$id=(int)($kind==='script'?($r['script']??0):($r['variable']??0));
            try{
                if(!$id||in_array($id,[$n,$d,$this->InstanceID],true)||isset($seen[$kind.':'.$id]))throw new RuntimeException('Ziel fehlt, doppelt oder ist eine Betriebsart-Quelle.');
                $seen[$kind.':'.$id]=true;
                if($kind==='script'){
                    if(!IPS_ScriptExists($id)||IPS_GetParent($id)===$this->InstanceID)throw new RuntimeException('Skript nicht verfügbar.');
                    if(!IPS_RunScriptEx($id,['HOUSE_MODE'=>$mode,'SOURCE'=>'IPSHouseMode']))throw new RuntimeException('Skriptstart fehlgeschlagen.');
                }elseif($kind==='variable'){
                    if(!IPS_VariableExists($id)||IPS_GetParent($id)===$this->InstanceID||!HasAction($id))throw new RuntimeException('Variable mit Aktion erforderlich.');
                    $v=IAHHouseMode::typedValue((string)($r['value']??''),(int)IPS_GetVariable($id)['VariableType']);
                    if(GetValue($id)!==$v&&!RequestAction($id,$v))throw new RuntimeException('Variablenaktion fehlgeschlagen.');
                }else{throw new RuntimeException('Unbekannter Regeltyp.');}
                $out[]=['id'=>$id,'kind'=>$kind,'result'=>'accepted'];
            }catch(Throwable $e){$out[]=['id'=>$id,'kind'=>$kind,'result'=>'error','reason'=>$e->getMessage()];}
        }
        return $out;
    }

    public function Tick(): void
    {
        if(!$this->ReadPropertyBoolean('Active')||!IAHHouseMode::kernelReady())return;
        $lock='IHM_'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,100))return;
        try{
            $r=$this->readMode();$change=null;
            $candidate=$this->ReadAttributeString('Candidate');
            $prev=$this->ReadAttributeString('StableMode');
            if(!$r['known']){
                $this->WriteAttributeString('Candidate','');
                if($this->GetValue('Known'))$this->SetValue('Known',false);
                if($this->GetValue('Mode')!=='unknown')$this->SetValue('Mode','unknown');
            }else{
                $mode=$r['mode'];
                if($candidate===$mode){
                    $change=IAHHouseMode::transition($prev,$r);
                    // Commit the transition before invoking any asynchronous external script.
                    $this->WriteAttributeString('StableMode',$mode);
                    foreach(['NightMode'=>$mode==='night','DayMode'=>$mode==='day','Mode'=>$mode,'Known'=>true] as $ident=>$value)
                        if($this->GetValue($ident)!==$value)$this->SetValue($ident,$value);
                    if($change!==null)$this->WriteAttributeString('LastRules',IAHLightingCatalog::json($this->runRules($change)));
                }else{
                    $this->WriteAttributeString('Candidate',$mode);
                    $r['known']=false;$r['mode']='unknown';$r['reason']='Warte auf stabile Werte';
                    if($this->GetValue('Known'))$this->SetValue('Known',false);
                    if($this->GetValue('Mode')!=='unknown')$this->SetValue('Mode','unknown');
                }
            }
            $r['automation']=$this->evaluateAuto($r,$change);
            $last=json_decode($this->ReadAttributeString('LastCommand'),true)?:[];
            if(($last['state']??'')==='sent_pending_feedback'){
                if($r['known']&&$r['mode']===($last['mode']??null))$last['state']='local_feedback_matches';
                elseif(time()-(int)($last['at']??0)>30)$last['state']='feedback_timeout';
                $this->WriteAttributeString('LastCommand',IAHLightingCatalog::json($last));
            }
            $r+=['at'=>time(),'instance'=>$this->InstanceID,'ids'=>$this->ids(),'publishKNX'=>$this->ReadPropertyBoolean('PublishKNX'),
                'rulesEnabled'=>$this->ReadPropertyBoolean('RulesEnabled'),'legacyReviewed'=>$this->ReadPropertyBoolean('LegacyReviewed'),'legacyInventory'=>$this->legacyInventory(),'lastCommand'=>$last,'lastRules'=>json_decode($this->ReadAttributeString('LastRules'),true)];
            $this->SetValue('Report',IAHLightingCatalog::json($r));
        }catch(Throwable $e){$this->SetValue('Known',false);$this->SetValue('Mode','unknown');$this->SetValue('Report',IAHLightingCatalog::json(['mode'=>'unknown','known'=>false,'reason'=>$e->getMessage(),'at'=>time()]));}
        finally{IPS_SemaphoreLeave($lock);}
    }

    public function GetReport(): string {return (string)$this->GetValue('Report');}

    /** Only the four classic Tag/Nacht events directly beneath the two configured KNX
     * instances, using the same Location boolean and matching specific trigger values. */
    private function legacyCandidates134(): array
    {
        $rows=[];$errors=[];$sources=[];$parents=[];
        foreach($this->ids() as $id){
            if($id<=0||!IPS_VariableExists($id)){$errors[]='KNX-Rückmeldung fehlt.';continue;}
            $parent=IPS_GetParent($id);
            if(!IPS_InstanceExists($parent)||isset($parents[$parent])){$errors[]='KNX-Instanzen nicht eindeutig.';continue;}
            $parents[$parent]=true;
            foreach(['Tag'=>true,'Nacht'=>false] as $name=>$value){
                $matches=[];
                foreach(IPS_GetChildrenIDs($parent) as $script){
                    if(!IPS_ScriptExists($script)||strcasecmp(IPS_GetName($script),$name)!==0)continue;
                    foreach(IPS_GetChildrenIDs($script) as $eid){
                        if(!IPS_EventExists($eid))continue;
                        $ev=IPS_GetEvent($eid);$source=(int)($ev['TriggerVariableID']??0);
                        if(($ev['EventType']??-1)!==0||($ev['TriggerType']??-1)!==4||
                            ($ev['TriggerValue']??null)!==$value||!is_bool($ev['EventActive']??null)||
                            !$source||!IPS_VariableExists($source)||IPS_GetVariable($source)['VariableType']!==0||
                            !in_array(strtolower(trim(IPS_GetName($source))),['ist es tag','ist es tag (location)'],true))continue;
                        $matches[]=['id'=>$eid,'script'=>$script,'instance'=>$parent,'name'=>$name,'source'=>$source,'active'=>$ev['EventActive']];
                    }
                }
                if(count($matches)!==1)$errors[]='Nicht genau ein eindeutiges '.$name.'-Ereignis unter #'.$parent;
                foreach($matches as $row){$rows[]=$row;$sources[$row['source']]=true;}
            }
        }
        if(count($sources)!==1)$errors[]='Keine gemeinsame Location-Variable.';
        return ['rows'=>$rows,'ready'=>count($rows)===4&&count($parents)===2&&!$errors,'errors'=>$errors];
    }

    /** Explicit form action only: no script execution, no property apply, no telegram. */
    public function DisableLegacyEvents134(string $signature): bool
    {
        if(function_exists('IPS_HasChanges')&&IPS_HasChanges($this->InstanceID)){echo 'Zuerst offene Einstellungen übernehmen.';return false;}
        $lock='IHM_'.$this->InstanceID;
        if(!IPS_SemaphoreEnter($lock,1000)){echo 'Hausbetriebsart beschäftigt.';return false;}
        try{
            $current=$this->legacyCandidates134();
            if(!$current['ready']||!hash_equals(hash('sha256',IAHLightingCatalog::json($current['rows'])),$signature))
                throw new RuntimeException('Alt-Ereignisse nicht eindeutig oder Vorschau geändert. Formular aktualisieren.');
            // Verify configured targets and preserve the original event states before changes.
            [$n,$d]=$this->ids();$this->target($n,'5/0/3',41*1000+815);$this->target($d,'5/0/2',38*1000+400);
            $backup=json_decode($this->ReadAttributeString('LegacyEvents134'),true)?:[];
            if(empty($backup['original']))$backup=['at'=>time(),'original'=>$current['rows']];
            $this->WriteAttributeString('LegacyEvents134',IAHLightingCatalog::json($backup));
            foreach($current['rows'] as $row){
                if($row['active']&&!IPS_SetEventActive($row['id'],false))throw new RuntimeException('Deaktivierung fehlgeschlagen: #'.$row['id']);
            }
            $after=$this->legacyCandidates134();
            if(!$after['ready']||array_filter($after['rows'],static fn($r)=>$r['active']))
                throw new RuntimeException('Nicht alle Ereignisse nachweislich inaktiv. Bestand prüfen.');
            echo 'Vier Alt-Ereignisse inaktiv. Skripte und Ereignisse bleiben erhalten. Keine Geräteaktion.';
            return true;
        }catch(Throwable $e){echo $e->getMessage();return false;}
        finally{IPS_SemaphoreLeave($lock);}
    }

    public function RequestModeFromForm134(string $mode): bool
    {
        try{
            $ok=$this->SetMode($mode);
            echo $ok?'Beide KNX-Ausgänge angefordert. Rückmeldung abwarten.':'Moduswechsel fehlgeschlagen.';
            return $ok;
        }catch(Throwable $e){echo $e->getMessage();return false;}
    }

    private function legacyInventory(): array
    {
        $legacy=[];
        foreach($this->ids() as $id)if(IPS_VariableExists($id)){
            $entries=[];
            foreach(function_exists('IPS_GetVariableEventList')?IPS_GetVariableEventList($id):[] as $e)if(IPS_EventExists($e))$entries[]=['id'=>$e,'name'=>IPS_GetName($e),'active'=>IPS_GetEvent($e)['EventActive']??false];
            foreach(IPS_GetChildrenIDs(IPS_GetParent($id)) as $child)if(IPS_ScriptExists($child))$entries[]=['id'=>$child,'name'=>IPS_GetName($child),'type'=>'script'];
            $legacy[]=['id'=>$id,'name'=>IPS_GetName($id),'eventsAndScripts'=>$entries];
        }
        return $legacy;
    }

    public function GetConfigurationForm(): string
    {
        $legacy=$this->legacyInventory();
        $migration=$this->legacyCandidates134();
        $r=json_decode((string)$this->GetValue('Report'),true)?:[];
        return IAHLightingCatalog::json($this->withFormRefresh(['elements'=>[
            (require dirname(__DIR__).'/libs/ModuleVersion.php'),
            ['type'=>'Label','caption'=>'Eine zentrale, komplementäre KNX-Hausbetriebsart. Keine Uhrzeit überschreibt Tag/Nacht.'],
            ['type'=>'CheckBox','name'=>'Active','caption'=>'Beobachten'],
            ['type'=>'SelectVariable','name'=>'NightVariableID','caption'=>'Nacht=1 / Tag=0 (5/0/3)'],
            ['type'=>'SelectVariable','name'=>'DayVariableID','caption'=>'Tag=1 / Nacht=0 (5/0/2)'],
            ['type'=>'Label','caption'=>'Vor Freigabe konkurrierende Alt-Skripte, Alexa-Aktionen und Zeitereignisse prüfen.'],
            ['type'=>'CheckBox','name'=>'LegacyReviewed','caption'=>'Alt-Steuerung geprüft, konkurrierende Schreiber deaktiviert'],
            ['type'=>'CheckBox','name'=>'PublishKNX','caption'=>'Manuelle/Alexa-Tag-Nacht-Befehle auf KNX freigeben'],
            ['type'=>'ExpansionPanel','caption'=>'Automatischer Tag-/Nachtwechsel','items'=>[
                ['type'=>'CheckBox','name'=>'AutoModeEnabled','caption'=>'Automatische Hausbetriebsart aktivieren'],
                ['type'=>'ValidationTextBox','name'=>'AutoDayStart','caption'=>'Tag frühestens (HH:MM)'],
                ['type'=>'ValidationTextBox','name'=>'AutoNightStart','caption'=>'Nacht spätestens (HH:MM)'],
                ['type'=>'SelectVariable','name'=>'AutoSunriseID','caption'=>'Sonnenaufgang (Zeitstempel, optional)'],
                ['type'=>'SelectVariable','name'=>'AutoSunsetID','caption'=>'Sonnenuntergang (Zeitstempel, optional)'],
                ['type'=>'SelectVariable','name'=>'AutoLuxID','caption'=>'Außenhelligkeit (Lux, optional)'],
                ['type'=>'NumberSpinner','name'=>'AutoLuxDay','caption'=>'Tag ab Lux','minimum'=>1,'suffix'=>' lx'],
                ['type'=>'NumberSpinner','name'=>'AutoLuxNight','caption'=>'Nacht bis Lux','minimum'=>0,'suffix'=>' lx'],
                ['type'=>'NumberSpinner','name'=>'AutoLuxDelay','caption'=>'Lux stabil für','minimum'=>0,'maximum'=>60,'suffix'=>' min'],
                ['type'=>'NumberSpinner','name'=>'AutoLuxMaxAge','caption'=>'Lux maximal alt (0 = unbegrenzt)','minimum'=>0,'maximum'=>1440,'suffix'=>' min'],
                ['type'=>'NumberSpinner','name'=>'AutoManualMinutes','caption'=>'Manuelle Sperre (0 = bis Sollwechsel)','minimum'=>0,'maximum'=>1440,'suffix'=>' min'],
                ['type'=>'Label','caption'=>'Automatik nur mit geprüften Alt-Skripten und KNX-Schreibfreigabe. Beim Aktivieren kann der aktuelle Sollmodus angefordert werden.']
            ]],
            ['type'=>'CheckBox','name'=>'RulesEnabled','caption'=>'Zusatzregeln bei eindeutigem Wechsel freigeben (standardmäßig aus)'],
            ['type'=>'List','name'=>'ModeRules','caption'=>'Optionale Aktionen bei bestätigtem Moduswechsel','rowCount'=>10,'add'=>true,'delete'=>true,'columns'=>[
                ['name'=>'enabled','caption'=>'Aktiv','width'=>'65px','add'=>false,'edit'=>['type'=>'CheckBox']],
                ['name'=>'mode','caption'=>'Bei','width'=>'90px','add'=>'night','edit'=>['type'=>'Select','options'=>[['caption'=>'Tag','value'=>'day'],['caption'=>'Nacht','value'=>'night']]]],
                ['name'=>'kind','caption'=>'Aktion','width'=>'110px','add'=>'variable','edit'=>['type'=>'Select','options'=>[['caption'=>'Variable','value'=>'variable'],['caption'=>'Skript','value'=>'script']]]],
                ['name'=>'variable','caption'=>'Variable','width'=>'200px','add'=>0,'edit'=>['type'=>'SelectVariable']],
                ['name'=>'value','caption'=>'Wert (JSON)','width'=>'120px','add'=>'true','edit'=>['type'=>'ValidationTextBox']],
                ['name'=>'script','caption'=>'Skript','width'=>'200px','add'=>0,'edit'=>['type'=>'SelectScript']]
            ]]
        ],'actions'=>[
            ['type'=>'Label','caption'=>'Aktueller Modus: '.($r['mode']??'unknown').' – '.($r['reason']??'Noch nicht beobachtet')],
            ['type'=>'Label','caption'=>'Automatik: '.($r['automation']['decision']??$r['automation']['reason']??'Noch nicht ausgewertet')],
            ['type'=>'Label','caption'=>'Soll: '.($r['automation']['desired']??'unbekannt').' · Fenster: '.($r['automation']['dayFrom']??'–').' bis '.($r['automation']['nightFrom']??'–')],
            ['type'=>'Label','caption'=>'Berechnung: '.($r['automation']['reason']??'Noch nicht ausgewertet')],
            ['type'=>'Label','caption'=>'Manuelle Sperre: '.(isset($r['automation']['manualUntil'])?($r['automation']['manualUntil']>0?date('d.m. H:i',$r['automation']['manualUntil']):'Bis zum Wechsel des Automatik-Solls'):'Keine')],
            ['type'=>'Label','caption'=>'Letzter Modusauftrag: '.($r['lastCommand']['source']??'–').' / '.($r['lastCommand']['mode']??'–').' / '.($r['lastCommand']['state']??'–').(isset($r['lastCommand']['reason'])?' · '.$r['lastCommand']['reason']:'')],
            ['type'=>'Button','caption'=>'Tag anfordern','onClick'=>'IHM_RequestModeFromForm134($id, "day"); IHM_RefreshConfigurationResults($id);'],
            ['type'=>'Button','caption'=>'Nacht anfordern','onClick'=>'IHM_RequestModeFromForm134($id, "night"); IHM_RefreshConfigurationResults($id);'],
            ['type'=>'Label','caption'=>'Alexa: vorhandene Sprachregeln auf die aktionsfähige Variable Nacht (true/false) dieser Instanz umstellen.'],
            ['type'=>'Label','caption'=>'Altbestand (nur lesend): '.IAHLightingCatalog::json($legacy)],
            ['type'=>'Label','caption'=>'Location-Alt-Ereignisse: '.($migration['ready']?'Vier eindeutig erkannt':implode(' · ',$migration['errors']))],
            ['type'=>'List','caption'=>'Vorschau Alt-Ereignisse (nur deaktivieren)','rowCount'=>4,'add'=>false,'delete'=>false,
                'columns'=>[['name'=>'id','caption'=>'Ereignis-ID','width'=>'100px'],['name'=>'instance','caption'=>'KNX-Instanz','width'=>'100px'],
                    ['name'=>'script','caption'=>'Skript-ID','width'=>'100px'],['name'=>'name','caption'=>'Name','width'=>'auto'],
                    ['name'=>'source','caption'=>'Quelle-ID','width'=>'100px'],['name'=>'activeText','caption'=>'Status','width'=>'100px']],
                'values'=>array_map(static fn($v)=>$v+['activeText'=>$v['active']?'Aktiv':'Inaktiv'],$migration['rows'])],
            ['type'=>'Button','caption'=>'Vier erkannte Alt-Ereignisse deaktivieren',
                'enabled'=>$migration['ready']&&!!array_filter($migration['rows'],static fn($v)=>$v['active']),
                'confirm'=>'Nur die angezeigten vier Ereignisse deaktivieren? Skripte bleiben erhalten, keine Geräteaktion. Danach zentrale Automatik/Freigaben prüfen.',
                'onClick'=>'if (IHM_DisableLegacyEvents134($id, "'.hash('sha256',IAHLightingCatalog::json($migration['rows'])).'")) { IHM_RefreshConfigurationForm($id); }']
        ]],'IHM',true));
    }
}
