<?php
declare(strict_types=1);

trait IAHKitchenTransfer
{
    private const KINPUT=46*1000+924;
    private const KORIGINAL=17*1000+62;
    private const KEVENTS=[
        42*1000+536=>[49*1000+140,13*1000+326,'WDHxLHbIgIPePChC5oElR35Zyh8ZrMlSE6WCadWeKVE='],
        50*1000+547=>[26*1000+758,28*1000+776,'p39Od/GuV7UIDnYH5CFKgiA73AV2569MaIm668+m9OM=']
    ];

    private function kitchenBackup():array
    {
        return json_decode($this->ReadAttributeString('KitchenBackup'),true,512,JSON_THROW_ON_ERROR);
    }

    private function kitchenSource():string
    {
        return IAHSymconScriptSource::normalize(<<<'SCRIPT'
<?php
if (($_IPS['VARIABLE']??0)!==46*1000+924 || !is_int($_IPS['VALUE']??null)) return;
if (!IJS_KitchenInput(IPS_GetParent($_IPS['SELF']),$_IPS['VALUE'])) throw new RuntimeException('Küche Fenster gesperrt. Diagnose prüfen.');
SCRIPT
        );
    }

    private function kitchenEvents():array
    {
        $states=[];
        foreach(self::KEVENTS as $id=>[$script,$trigger,$hash]){
            if(!IPS_EventExists($id)||IPS_GetParent($id)!==$script||!IPS_ScriptExists($script)||$this->officeHash($script)!==$hash)
                throw new RuntimeException('Anzeige geändert #'.$id);
            $e=IPS_GetEvent($id);
            if(($e['EventType']??-1)!==0||($e['TriggerVariableID']??0)!==$trigger||!is_bool($e['EventActive']??null))
                throw new RuntimeException('Auslöser geändert #'.$id);
            $states[$id]=$e['EventActive'];
        }
        return $states;
    }

    private function kitchenChannel(array $m):bool
    {
        if(($m['legacyAction']??0)!==self::KINPUT||($m['room']??'')!=='kueche'||($m['floor']??'')!=='EG')return false;
        foreach(['positionFeedback'=>[19*1000+738,4],'positionSet'=>[15*1000+201,5],'stop'=>[28*1000+776,2],'tiltSet'=>[14*1000+262,7]] as $role=>[$id,$group]){
            if(($m[$role]??0)!==$id||(IAHJalousieRuntime::metadata($id)['ga']??'')!=="2/$group/19")return false;
        }
        return IPS_GetParent(self::KINPUT)===20*1000+255&&IPS_VariableExists(15*1000+343)
            &&IPS_GetParent(15*1000+343)===20*1000+255&&GetValue(15*1000+343)===false;
    }

    private function kitchenRestore(array $b):void
    {
        if(!$b||!IPS_ScriptExists(self::KORIGINAL)||$this->officeHash(self::KORIGINAL)!=='Ry8vKjcXgLcvJa5XtA1EWBpB6mZxSEH7Yc0k/KUYQnA='
            ||!in_array(IPS_GetVariable(self::KINPUT)['VariableCustomAction'],[self::KORIGINAL,$b['bridge']],true))
            throw new RuntimeException('Original oder Aktion geändert.');
        $this->kitchenEvents();
        $approved=json_decode($this->ReadAttributeString('Approvals'),true)?:[];
        unset($approved[$b['ref']]);
        $this->WriteAttributeString('Approvals',IAHLightingCatalog::json($approved));
        $this->visualRestore($b['ref']);
        IPS_SetVariableCustomAction(self::KINPUT,self::KORIGINAL);
        foreach($b['events'] as $id=>$active)IPS_SetEventActive($id,$active);
        if(IPS_GetVariable(self::KINPUT)['VariableCustomAction']!==self::KORIGINAL||$this->kitchenEvents()!==$b['events'])
            throw new RuntimeException('Rücksicherung prüfen.');
        $this->WriteAttributeString('KitchenBackup','[]');
    }

    public function KitchenTransfer(string $operation):string
    {
        if($this->cleanupStarted())return 'Endgültige Migration. Rücknahme gesperrt.';
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            if(IPS_HasChanges($this->InstanceID)||json_decode($this->GetBuffer('Queue'),true))return 'Änderungen speichern und Stillstand abwarten.';
            $b=$this->kitchenBackup();
            if($operation==='restore'){
                $this->kitchenRestore($b);
                return 'Küche Fenster wiederhergestellt. Einzelfreigabe entfernt.';
            }
            if($b)return 'Sicherung vorhanden. Zuerst wiederherstellen.';
            $found=array_filter($this->mappings(),fn($m)=>$this->kitchenChannel($m));
            if(count($found)!==1)return 'Küche Fenster – Zuordnung prüfen und Küche Fenster Auto ausschalten.';
            $m=reset($found);$ref=$m['ref'];
            if(IPS_GetVariable(self::KINPUT)['VariableCustomAction']!==self::KORIGINAL
                ||$this->officeHash(self::KORIGINAL)!=='Ry8vKjcXgLcvJa5XtA1EWBpB6mZxSEH7Yc0k/KUYQnA=')return 'Altaktion geändert.';
            $events=$this->kitchenEvents();
            $plan=$this->plan('DEVICE:'.$ref,'close');
            if($operation!=='apply')return IAHLightingCatalog::json(['events'=>$events,'plan'=>$plan,'deviceActions'=>0]);
            if(!$this->ReadPropertyBoolean('Active')||count($plan)!==1||!empty($plan[0]['blockers'])||!isset($plan[0]['target'])
                ||!isset($this->visualBindings()[$ref]))return 'Zuerst Einzelfreigabe, Schutz und Verknüpfungen prüfen.';
            $binding=$this->visualBindings()[$ref];
            if($binding['input']!==self::KINPUT||!IPS_LinkExists($binding['link'])||IPS_GetLink($binding['link'])['TargetID']!==$binding['control'])return 'Verknüpfung prüfen.';
            $bridge=(int)$this->ReadAttributeString('KitchenBridge');
            if(!$bridge||!IPS_ScriptExists($bridge)){
                $bridge=IPS_CreateScript(0);
                if(!$bridge)throw new RuntimeException('Skript fehlt.');
                IPS_SetParent($bridge,$this->InstanceID);
                IPS_SetName($bridge,'Küche Fenster – bisheriger Eingang');
                IPS_SetScriptContent($bridge,$this->kitchenSource());
                $this->WriteAttributeString('KitchenBridge',(string)$bridge);
            }
            if(IPS_GetParent($bridge)!==$this->InstanceID||trim(str_replace("\r","",IPS_GetScriptContent($bridge)))!==trim($this->kitchenSource()))return 'Eingangsskript geändert.';
            $b=['state'=>'prepared','bridge'=>$bridge,'ref'=>$ref,'events'=>$events,'action'=>self::KORIGINAL];
            $this->WriteAttributeString('KitchenBackup',IAHLightingCatalog::json($b));
            try{
                foreach($events as $id=>$active)if($active)IPS_SetEventActive($id,false);
                if(array_filter($this->kitchenEvents())||IPS_GetVariable(self::KINPUT)['VariableCustomAction']!==self::KORIGINAL)throw new RuntimeException('Übergabe unterbrochen.');
                IPS_SetVariableCustomAction(self::KINPUT,$bridge);
                if(IPS_GetVariable(self::KINPUT)['VariableCustomAction']!==$bridge)throw new RuntimeException('Aktion fehlt.');
                $b['state']='manual';
                $this->WriteAttributeString('KitchenBackup',IAHLightingCatalog::json($b));
            }catch(Throwable $e){$this->kitchenRestore($b);throw $e;}
            return 'Küche Fenster übernommen. Keine Fahrt ausgelöst.';
        }catch(Throwable $e){return 'Küche Fenster: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    public function KitchenInput(int $value):bool
    {
        $b=$this->kitchenBackup();
        if(($b['state']??'')!=='manual'||!isset(self::VIEW_COMMANDS[$value])||IPS_GetVariable(self::KINPUT)['VariableCustomAction']!==$b['bridge'])return false;
        return str_ends_with($this->ExecuteScene('DEVICE:'.$b['ref'],self::VIEW_COMMANDS[$value]),'Aufträge vorgemerkt (noch nicht bestätigt).');
    }
}
