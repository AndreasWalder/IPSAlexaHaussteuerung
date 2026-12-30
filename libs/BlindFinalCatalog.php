<?php
declare(strict_types=1);

/** Final feedback reconciliation; no command IDs, permissions, named programs or actuator configuration change. */
trait IJSBlindFinalCatalog
{
    private function finalTiltIdent(string $ref):string{return 'FeedbackTilt'.substr($ref,0,20);}

    private function syncFinalTilt(array $rows):void
    {
        if(!$this->cleanupDone())return;
        foreach($rows as $ref=>$m){
            if(empty($m['tiltFeedback']))continue;
            $format=IAHJalousieCore::slatEncoding(IAHJalousieRuntime::metadata($m['tiltFeedback']));
            if($format!=='byte')continue;
            $state=IAHJalousieCore::slatValue(IAHJalousieRuntime::read($m['tiltFeedback']),$format);
            $value=IAHJalousieCore::percent($state['value']??null);
            if($value===null||empty($state['available']))continue;
            $ident=$this->finalTiltIdent($m['ref']);
            $var=@IPS_GetObjectIDByIdent($ident,$this->InstanceID);
            if(!$var){
                $this->RegisterVariableInteger($ident,$m['title'].' · Lamellenrückmeldung (%)',IPS_VariableProfileExists('~Intensity.100')?'~Intensity.100':'',500);
                $var=$this->GetIDForIdent($ident);
            }
            if($var&&IPS_VariableExists($var)&&IPS_GetParent($var)===$this->InstanceID&&(GetValue($var)!==$value||!(IPS_GetVariable($var)['VariableUpdated']??0)))$this->SetValue($ident,$value);
        }
    }

    private function finalCatalogPlan():array
    {
        if(!$this->cleanupDone()||$this->houseModeState()!=='manual'||$this->finalAudit()['state']!=='ok')throw new RuntimeException('Abgeschlossene, geprüfte Hausübernahme erforderlich.');
        [$prod,$catalog,$prodHash]=$this->catalog();
        $edits=[];
        foreach(IPS_GetInstanceListByModuleID('{0AD6D448-0E89-4F15-AC66-2B6698E5AA60}') as $rcc){
            if((int)IPS_GetProperty($rcc,'RoomsCatalogScriptID')!==$prod)continue;
            $edit=(int)IPS_GetProperty($rcc,'RoomsCatalogEditScriptID');
            if($edit&&$edit!==$prod&&IPS_ScriptExists($edit))$edits[]=$edit;
        }
        if(count($edits)!==1)throw new RuntimeException('RoomsCatalog EDIT nicht eindeutig.');
        $edit=$edits[0];[$draft,$editHash]=IAHLightingCatalog::read($edit);
        if($draft!==$catalog)throw new RuntimeException('EDIT und PROD unterscheiden sich. Erst vorhandene Änderungen prüfen.');
        $next=$catalog;$rows=$this->mappings();$live=IAHJalousieCore::catalogRows($catalog);$changes=[];$skipped=[];
        if(count($rows)!==26||count($live)!==26)throw new RuntimeException('26 Jalousien erforderlich.');
        foreach($rows as $ref=>$m){
            $r=$live[$ref]??[];
            if(($r['legacyAction']??0)!==$m['legacyAction'])throw new RuntimeException('Eingangsbindung geändert.');
            $meta=[IAHJalousieRuntime::class,'metadata'];
            if(IAHJalousieCore::mappingIssues($m,$meta)||!in_array(IAHJalousieCore::channelAudit(array_replace($m,$r),$meta)['state'],['same_variable','same_channel'],true))throw new RuntimeException('Kanal prüfen: '.$m['title']);
            $e=&$next;foreach($r['path'] as $key)$e=&$e[$key];
            if(($e['ai']['type']??'')!=='blind'||!is_array($e['ai']['variables']??null))throw new RuntimeException('Jalousietyp prüfen: '.$m['title']);
            $roles=['position'=>$m['positionFeedback']];
            if($m['tiltFeedback']){
                $format=IAHJalousieCore::slatEncoding($meta($m['tiltFeedback']));
                if($format==='percent')$roles['tilt']=$m['tiltFeedback'];
                elseif($format==='byte'){
                    $var=@IPS_GetObjectIDByIdent($this->finalTiltIdent($ref),$this->InstanceID);
                    if($var&&IPS_VariableExists($var)&&IPS_GetParent($var)===$this->InstanceID&&
                        (IPS_GetVariable($var)['VariableType']??-1)===1&&(IPS_GetVariable($var)['VariableAction']??0)<=1&&(IPS_GetVariable($var)['VariableCustomAction']??0)<=1)$roles['tilt']=$var;
                    else $skipped[]=$m['title'].' · Byte-Lamelle: Prozent-Rückmeldung noch nicht bereit';
                }else $skipped[]=$m['title'].' · Lamellenformat prüfen';
            }
            if(!$m['tiltSet']&&!$m['tiltFeedback']&&($stale=IAHJalousieCore::id($e['ai']['variables']['tilt']??0))){
                $changes[]=['title'=>$m['title'],'role'=>'tilt (Rolladen ohne Lamellen)','old'=>$stale,'new'=>0];unset($e['ai']['variables']['tilt']);
            }
            foreach($roles as $role=>$new){
                $old=IAHJalousieCore::id($e['ai']['variables'][$role]??0);
                if(!$new||$new===$m['legacyAction'])throw new RuntimeException('Ungültige Rückmeldung: '.$m['title']);
                // Only update matching legacy *read* aliases, never action/targetPosition.
                foreach($role==='position'?['lesen','posRead','aiPositionId']:['aiTiltId'] as $alias){
                    if(!empty($e[$alias])&&IAHJalousieCore::id($e[$alias])!==$new){
                        if(IAHJalousieCore::id($e[$alias])!==$old)throw new RuntimeException('Abweichender Lesealias: '.$m['title'].' '.$alias);
                        $changes[]=['title'=>$m['title'],'role'=>$alias,'old'=>$e[$alias],'new'=>$new];$e[$alias]=$new;
                    }
                }
                if($old!==$new){$changes[]=['title'=>$m['title'],'role'=>$role,'old'=>$old,'new'=>$new];$e['ai']['variables'][$role]=$new;}
            }
            unset($e);
        }
        $token=hash('sha256',IAHLightingCatalog::json([$prod,$edit,$prodHash,$editHash,$changes,$skipped]));
        return compact('prod','edit','prodHash','editHash','next','changes','skipped','token');
    }

    public function FinalCatalogFeedback(string $operation,string $token):string
    {
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            $p=$this->finalCatalogPlan();
            if($operation==='preview'){
                $this->SetBuffer('FinalCatalogPreview',IAHLightingCatalog::json(['at'=>time(),'token'=>$p['token'],'changes'=>$p['changes'],'skipped'=>$p['skipped']]));
                return count($p['changes']).' Rückmeldungen zur Korrektur. Keine Geräteaktion.';
            }
            $preview=json_decode($this->GetBuffer('FinalCatalogPreview'),true)?:[];
            if($operation!=='commit'||IPS_HasChanges($this->InstanceID)||$token!==($preview['token']??'')||!hash_equals($p['token'],$token)||time()-($preview['at']??0)>900||
                json_decode($this->GetBuffer('Queue'),true)||json_decode($this->GetBuffer('EndChecks'),true))
                throw new RuntimeException('Vorschau wiederholen und Stillstand abwarten.');
            if(!$p['changes'])return 'Keine Änderungen erforderlich.';
            $old=[];foreach(['edit','prod'] as $role){
                $old[$role]=(string)IPS_GetScriptContent($p[$role]);
                if(hash('sha256',$old[$role])!==$p[$role.'Hash'])throw new RuntimeException('Katalog geändert.');
            }
            $source="<?php\nreturn ".var_export($p['next'],true).";\n";
            if(IAHVoiceRuleLiteralReader::read($source)!==$p['next'])throw new RuntimeException('Katalog nicht verlustfrei serialisierbar.');
            require_once __DIR__.'/../RoomsCatalogConfigurator/libs/CatalogBackupRotation.php';
            $backups=[];foreach(['edit','prod'] as $role)$backups[]=RCCBackupRotation::create($p[$role],$old[$role],strtoupper($role),'JalousieFeedbackFinal',[$p['prod'],$p['edit']]);
            foreach(['edit','prod'] as $role)if((string)IPS_GetScriptContent($p[$role])!==$old[$role])throw new RuntimeException('Katalog nach Sicherung geändert.');
            $touched=[];
            try{
                foreach(['edit','prod'] as $role){
                    if((string)IPS_GetScriptContent($p[$role])!==$old[$role])throw new RuntimeException('Katalog geändert: '.$role);
                    $touched[]=$role;
                    if(IPS_SetScriptContent($p[$role],$source)===false||(string)IPS_GetScriptContent($p[$role])!==$source)throw new RuntimeException('Schreibprüfung '.$role);
                }
                if($this->finalAudit()['state']!=='ok')throw new RuntimeException('Steuerwege nach Korrektur prüfen.');
            }catch(Throwable $e){
                foreach(array_reverse($touched) as $role)if((string)IPS_GetScriptContent($p[$role])===$source)IPS_SetScriptContent($p[$role],$old[$role]);
                throw new RuntimeException($e->getMessage().' · Sicherungen #'.implode(', #',$backups).' prüfen.');
            }
            $this->SetBuffer('FinalCatalogPreview','');
            $this->SetBuffer('FinalCatalogReportCache','');
            return count($p['changes']).' Rückmeldungen in EDIT und PROD korrigiert. Sicherungen #'.implode(', #',$backups).'. Keine Geräteaktionen.';
        }catch(Throwable $e){$this->SetBuffer('FinalCatalogPreview','');return 'Abgebrochen: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    private function finalCatalogReport():array
    {
        if(!$this->cleanupDone())return ['state'=>'migration_pending'];
        $cached=json_decode($this->GetBuffer('FinalCatalogReportCache'),true)?:[];
        if(($cached['at']??0)>time()-60&&($cached['at']??0)<=time())return $cached;
        try{$p=$this->finalCatalogPlan();$report=['state'=>$p['changes']||$p['skipped']?'review':'ok','changes'=>$p['changes'],'skipped'=>$p['skipped'],'deviceActions'=>0];}
        catch(Throwable $e){$report=['state'=>'review','reason'=>$e->getMessage(),'deviceActions'=>0];}
        $report['at']=time();$this->SetBuffer('FinalCatalogReportCache',IAHLightingCatalog::json($report));return $report;
    }

    /** Form callback only; the transaction continues to validate the exact displayed token. */
    public function FinalCatalogFeedbackForm(string $operation,string $token):void
    {
        $message=$this->FinalCatalogFeedback($operation,$token);
        $this->SetBuffer('FinalCatalogNotice',$message);
        $panel=$this->finalCatalogForm();
        $ok=true;
        try{foreach($panel['items'] as $field){
            $name=$field['name']??'';
            if($name==='IJSFinalCatalogNotice')$ok=$this->UpdateFormField($name,'caption',$message)!==false&&$ok;
            elseif($name==='IJSFinalCatalogSkipped')$ok=$this->UpdateFormField($name,'caption',$field['caption'])!==false&&$ok;
            elseif($name==='IJSFinalCatalogRows')$ok=$this->UpdateFormField($name,'values',IAHLightingCatalog::json($field['values']))!==false&&$ok;
            elseif($name==='IJSFinalCatalogCommit'){
                // Disable before changing the token, then enable only for a valid preview.
                $ok=$this->UpdateFormField($name,'enabled',false)!==false&&$ok;
                $ok=$this->UpdateFormField($name,'onClick',$field['onClick'])!==false&&$ok;
                if($ok&&$field['enabled'])$ok=$this->UpdateFormField($name,'enabled',true)!==false;
            }
        }
        }catch(Throwable $e){$ok=false;}
        if(!$ok){echo $message;$this->RefreshConfigurationForm();}
    }

    private function finalCatalogForm():array
    {
        $p=json_decode($this->GetBuffer('FinalCatalogPreview'),true)?:[];
        $valid=$p&&time()-($p['at']??0)<=900&&($p['at']??0)<=time();
        $items=[['type'=>'Label','caption'=>'Nur Positions- und Lamellenrückmeldungen. EDIT = PROD vorausgesetzt. Steuer-IDs bleiben unverändert.'],
            ['type'=>'Button','caption'=>'Rückmeldungen automatisch prüfen','onClick'=>'IJS_FinalCatalogFeedbackForm($id, "preview", "");'],
            ['type'=>'Label','name'=>'IJSFinalCatalogNotice','caption'=>$valid?count($p['changes']).' Rückmeldungen zur Korrektur. Keine Geräteaktion.':($this->GetBuffer('FinalCatalogNotice')?:'Vorschau erstellen, um den Abgleich zu prüfen.')],
            ['type'=>'Label','name'=>'IJSFinalCatalogSkipped','caption'=>implode(' · ',$valid?($p['skipped']??[]):[])],
            ['type'=>'List','name'=>'IJSFinalCatalogRows','rowCount'=>8,'add'=>false,'delete'=>false,'columns'=>[
                ['name'=>'title','caption'=>'Jalousie','width'=>'auto'],['name'=>'role','caption'=>'Rückmeldung','width'=>'120px'],
                ['name'=>'old','caption'=>'Alt','width'=>'80px'],['name'=>'new','caption'=>'Neu','width'=>'80px']],'values'=>$valid?$p['changes']:[]],
            ['type'=>'Button','name'=>'IJSFinalCatalogCommit','caption'=>'Geprüfte Rückmeldungen in EDIT und PROD übernehmen','enabled'=>$valid&&!empty($p['changes']),
                'confirm'=>'Nur die angezeigten Rückmeldungen in beiden Katalogen korrigieren? Automatische Sicherungen, keine Fahrt.',
                'onClick'=>'IJS_FinalCatalogFeedbackForm($id, "commit", '.var_export($valid?$p['token']:'',true).');']];
        return ['type'=>'ExpansionPanel','caption'=>'RoomsCatalog – aktuelle Jalousierückmeldungen','items'=>$items];
    }
}
