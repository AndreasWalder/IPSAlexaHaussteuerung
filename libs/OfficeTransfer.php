<?php
declare(strict_types=1);

require_once __DIR__.'/../IPSAlexaHaussteuerung/src/SymconScriptSource.php';

/** Manual office channel only. Never write the KNX lock, the old auto switch or the weather alarm. */
trait IAHOfficeTransfer
{
    private function officeBackup():array
    {
        return json_decode($this->ReadAttributeString('OfficeBackup'),true,512,JSON_THROW_ON_ERROR);
    }

    private function officeBridgeSource():string
    {
        return IAHSymconScriptSource::normalize(<<<'BRIDGE'
<?php
// IJS office manual input. No command on direct execution.
if (($_IPS['VARIABLE'] ?? 0) !== 28*1000+160 || !isset($_IPS['VALUE'])) return;
$value = $_IPS['VALUE'];
if (!is_int($value) || !IJS_OfficeInput(IPS_GetParent($_IPS['SELF']), $value)) {
    throw new RuntimeException('Büro: manueller Auftrag abgelehnt. Jalousiediagnose prüfen.');
}
BRIDGE
        );
    }

    protected function officeHash(int $id):string
    {
        return base64_encode(hash('sha256',trim(str_replace("\r","",IPS_GetScriptContent($id))),true));
    }

    private function verifyObserver(int $id):bool
    {
        [$script,$source,$hash]=self::OBSERVERS[$id];
        if(!IPS_EventExists($id)||IPS_GetParent($id)!==$script||!IPS_ScriptExists($script)||$this->officeHash($script)!==$hash)
            throw new RuntimeException('Anzeigeereignis oder Skript geändert #'.$id);
        $e=IPS_GetEvent($id);
        if(($e['EventType']??-1)!==0||($e['TriggerVariableID']??0)!==$source||!is_bool($e['EventActive']??null))
            throw new RuntimeException('Auslöser geändert #'.$id);
        return $e['EventActive'];
    }

    private function officeAutoOff():bool
    {
        $id=24*1000+205;
        return IPS_VariableExists($id)&&IPS_GetParent($id)===40*1000+42
            &&IPS_GetParent(self::INPUT)===40*1000+42&&GetValue($id)===false;
    }

    private function bridgeValid(int $id):bool
    {
        return $id>0&&IPS_ScriptExists($id)&&IPS_GetParent($id)===$this->InstanceID
            &&trim(str_replace("\r","",IPS_GetScriptContent($id)))===trim($this->officeBridgeSource());
    }

    private function officeRow():array
    {
        $rows=$this->mappings();$meta=[IAHJalousieRuntime::class,'metadata'];
        $found=array_filter($rows,static fn($m)=>IAHJalousieCore::officeChannel($m,$meta));
        if(count($found)!==1)throw new RuntimeException('Büro-Kanal nicht eindeutig.');
        $m=reset($found);
        [, $catalog]=$this->catalog();
        $status=$this->officeKeyStatus($m,IAHJalousieCore::catalogRows($catalog),IAHJalousieRuntime::duplicates($rows,$meta));
        if($status!=='bereit')throw new RuntimeException('Büro-Widget: '.$status);
        return $m;
    }

    private function officePlan():array
    {
        if(IPS_HasChanges($this->InstanceID))throw new RuntimeException('Zuerst Änderungen übernehmen und neu öffnen.');
        if($this->officeBackup())throw new RuntimeException('Sicherung vorhanden. Zuerst wiederherstellen.');
        $m=$this->officeRow();
        if(empty($m['reviewed'])||!$this->officeAutoOff())throw new RuntimeException('Zuordnung prüfen und Büro Auto ausschalten.');
        $events=[];
        foreach(self::OBSERVERS as $id=>$unused)$events[$id]=$this->verifyObserver($id);
        $groups=[];
        foreach([35*1000+356,54*1000+18] as $id){
            if(IPS_ScriptExists($id)&&preg_match('/RequestAction\s*\(\s*'.self::INPUT.'\s*,/i',IPS_GetScriptContent($id)))$groups[]=$id;
        }
        return ['at'=>date(DATE_ATOM),'ref'=>$m['ref'],'action'=>self::ORIGINAL,'input'=>self::INPUT,
            'events'=>$events,'groups'=>$groups,'state'=>'prepared','deviceActions'=>0];
    }

    private function restoreOffice(array $b):void
    {
        if(!$b||($b['action']??0)!==self::ORIGINAL||!IPS_ScriptExists(self::ORIGINAL)
            ||$this->officeHash(self::ORIGINAL)!=='71XnD3bNiNfO3g8jWmz/k+DM1v73SwimWlIdJqbbl34=')
            throw new RuntimeException('Keine passende Sicherung oder Originalskript geändert.');
        $current=IPS_GetVariable(self::INPUT)['VariableCustomAction'];
        if(!in_array($current,[self::ORIGINAL,$b['bridge']],true))throw new RuntimeException('Fremde Aktion bleibt erhalten.');
        foreach(self::OBSERVERS as $id=>$unused)$this->verifyObserver($id);
        if(isset($b['ref']))$this->visualRestore($b['ref']);
        if($current!==self::ORIGINAL)IPS_SetVariableCustomAction(self::INPUT,self::ORIGINAL);
        if(IPS_GetVariable(self::INPUT)['VariableCustomAction']!==self::ORIGINAL)throw new RuntimeException('Aktion nicht wiederhergestellt.');
        foreach(self::OBSERVERS as $id=>$unused){
            if($this->verifyObserver($id)!==$b['events'][$id])IPS_SetEventActive($id,$b['events'][$id]);
            if($this->verifyObserver($id)!==$b['events'][$id])throw new RuntimeException('Ereignis nicht wiederhergestellt #'.$id);
        }
        $this->WriteAttributeString('OfficeBackup','[]');
    }

    public function OfficeTransfer(string $operation):string
    {
        if($this->cleanupStarted())return 'Endgültige Migration. Rücknahme gesperrt.';
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            if($operation==='restore'){
                $this->restoreOffice($this->officeBackup());
                return 'Büro: bisheriges Aktionsskript und Anzeigeereignisse wiederhergestellt. Keine Fahrt.';
            }
            $b=$this->officePlan();
            if($operation!=='apply')return 'Büro bereit. '.IAHLightingCatalog::json($b);
            $bridge=(int)$this->ReadAttributeString('OfficeBridge');
            if(!$bridge||!IPS_ScriptExists($bridge)){
                $bridge=IPS_CreateScript(0);
                if(!$bridge)throw new RuntimeException('Skript konnte nicht erstellt werden.');
                IPS_SetParent($bridge,$this->InstanceID);
                IPS_SetName($bridge,'Büro – Eingang der bisherigen Bedienvariable');
                IPS_SetScriptContent($bridge,$this->officeBridgeSource());
                $this->WriteAttributeString('OfficeBridge',(string)$bridge);
            }
            if(!$this->bridgeValid($bridge))throw new RuntimeException('Eingangsskript prüfen.');
            $b['bridge']=$bridge;
            $this->WriteAttributeString('OfficeBackup',IAHLightingCatalog::json($b));
            try{
                foreach($b['events'] as $id=>$active){
                    if($active)IPS_SetEventActive($id,false);
                    if($this->verifyObserver($id))throw new RuntimeException('Anzeigeereignis aktiv #'.$id);
                }
                if(IPS_GetVariable(self::INPUT)['VariableCustomAction']!==self::ORIGINAL)throw new RuntimeException('Aktion geändert.');
                IPS_SetVariableCustomAction(self::INPUT,$bridge);
                if(IPS_GetVariable(self::INPUT)['VariableCustomAction']!==$bridge)throw new RuntimeException('Aktion nicht übernommen.');
                $b['state']='manual';
                $this->WriteAttributeString('OfficeBackup',IAHLightingCatalog::json($b));
            }catch(Throwable $e){
                $this->restoreOffice($b);
                throw $e;
            }
            return 'Büro manuell übernommen. Keine Fahrt. Widget-Status aktualisieren.';
        }catch(Throwable $e){return 'Büro: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    private function officeHold(array $m):string
    {
        if($this->ReadPropertyBoolean('OfficeGuardWind')){
            $wind=json_decode($this->GetBuffer('WindState'),true)?:[];
            $age=time()-($wind['at']??0);
            if(($wind['alarm']??true)||$age<0||$age>25)return 'Wind oder Wetterdaten prüfen';
        }
        if($this->ReadPropertyBoolean('OfficeGuardWindow')){
            $id=24*1000+765;
            $state=IAHJalousieRuntime::read($id);
            $age=time()-($state['updated']??0);
            if(($m['doorPolicy']??'')!=='contact'||($m['door']??0)!==$id||empty($m['safetyVerified'])
                ||!in_array('6/2/16',IAHJalousieRuntime::metadata($id)['addresses']??[],true)
                ||empty($state['available'])||$age<0||$age>180||($state['value']??null)!==$m['doorClosed'])
                return 'Kontakt offen, veraltet oder ungeprüft';
        }
        return '';
    }

    private function officeDrive(int $key,array $m):bool
    {
        if($key!==999&&($hold=$this->officeHold($m))!==''){
            $this->SetValue('LastCommand','Büro gesperrt: '.$hold);return false;
        }
        $position=match($key){0=>0,50=>44,70=>70,100=>100,999=>true,default=>null};
        if($position===null)return false;
        $id=$key===999?10*1000+698:21*1000+163;
        $ok=(bool)RequestAction($id,$position);
        if($ok)$this->SetBuffer('DeviceActions',(string)((int)$this->GetBuffer('DeviceActions')+1));
        $this->SetValue('LastCommand','Büro '.$key.($ok?' angefordert – Rückmeldung abwarten':' abgelehnt'));
        return $ok;
    }

    public function OfficeInput(int $key):bool
    {
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,500))return false;
        try{
            $b=$this->officeBackup();
            if(($b['state']??'')!=='manual')return false;
            $m=$this->officeRow();
            return $m['ref']===$b['ref']&&$this->officeDrive($key,$m);
        }catch(Throwable $e){return false;}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }
}
