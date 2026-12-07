<?php
declare(strict_types=1);

trait RCCShellyDoorContactsTrait
{
    /** Explicit owner action: add the two verified contacts to EDIT and enable their history. */
    public function ImportShellyDoorContactsToEdit(): void
    {
        try {
            $edit=$this->ReadPropertyInteger('RoomsCatalogEditScriptID');
            if($edit<=0 || $edit===$this->ReadPropertyInteger('RoomsCatalogScriptID') || !IPS_ScriptExists($edit))
                throw new RuntimeException('EDIT und PROD müssen unterschiedliche Katalogskripte sein.');
            $original=(string)IPS_GetScriptContent($edit);
            $catalog=IAHVoiceRuleLiteralReader::read($original);
            if(!RCCDeviceTechnicalAudit::isLiteralArraySource($original) || !is_array($catalog))
                throw new RuntimeException('EDIT ist kein statischer Array-Katalog. Zuerst EDIT ALS STATISCHES ARRAY REPARIEREN verwenden.');
            $rooms=$this->roomMap($catalog);
            $contacts=[];$added=0;
            foreach(require __DIR__.'/ShellyDoorContactsPreset.php' as $key=>$spec) {
                $instance=(int)$spec['instanceId'];$contact=(int)$spec['contactId'];
                if(!IPS_InstanceExists($instance)
                    || strtoupper((string)(IPS_GetInstance($instance)['ModuleInfo']['ModuleID']??''))!=='{3551089F-4CDF-4440-B7FA-3ACB88CAD23F}'
                    || !IPS_VariableExists($contact))
                    throw new RuntimeException($spec['title'].': erwarteter Shelly-BLU-Kontakt nicht gefunden.');
                $object=IPS_GetObject($contact);$variable=IPS_GetVariable($contact);
                if((int)($object['ParentID']??$object['ObjectParentID']??0)!==$instance
                    || ($object['ObjectIdent']??'')!=='Contact' || ($variable['VariableType']??-1)!==0
                    || (int)($variable['VariableAction']??0)>0 || (int)($variable['VariableCustomAction']??0)>0)
                    throw new RuntimeException($spec['title'].': Kontaktvariable hat eine andere Herkunft, einen anderen Typ oder eine Schreibaktion.');

                $existing=[];
                foreach($rooms as $rk=>$room) foreach((array)($room['domains']??[]) as $domain=>$groups) {
                    // The contacts live in grouped sensor domains, never flat heating/blind lists.
                    if(in_array($domain,['heizung','jalousie'],true))continue;
                    foreach((array)$groups as $group=>$devices) foreach((array)$devices as $dk=>$device) {
                        if(!is_array($device))continue;
                        $bindings=(array)($device['ai']['variables']??[]);
                        if((int)($device['discoverySourceId']??0)===$instance
                            || in_array($contact,array_map('intval',$bindings),true)
                            || (int)($device['state']??0)===$contact)
                            $existing[]=[$rk,$domain,$group,$dk,$device];
                    }
                }
                if(count($existing)>1)throw new RuntimeException($spec['title'].': mehrfach im Katalog zugeordnet; bitte zuerst bereinigen.');
                if($existing!==[]) {
                    // Reimport never moves, renames, duplicates or re-enables an existing device.
                    $device=$existing[0][4];
                    if(($device['ai']['type']??'')!=='door'
                        || (int)($device['ai']['variables']['open']??0)!==$contact)
                        throw new RuntimeException($spec['title'].': bestehende Zuordnung bitte im Geräteeditor prüfen.');
                    if(($device['kiEnabled']??false)===true)$contacts[$contact]=$spec['title'];
                    continue;
                }
                $matches=[];
                foreach($rooms as $rk=>$room) {
                    if(!is_array($room)||!is_array($room['domains']??null))continue;
                    $labels=array_merge([(string)$rk,(string)($room['display']??'')],
                        (array)($room['aliases']??[]));
                    $floor=RCCGuidedDiscovery::norm((string)($room['floor']??''));
                    foreach($labels as $label) {
                        $label=RCCGuidedDiscovery::norm((string)$label);
                        $name=RCCGuidedDiscovery::norm($spec['room']);
                        if(($label===$name||$label==='eg'.$name)
                            && in_array($floor,['eg','erdgeschoss','parterre'],true))$matches[(string)$rk]=true;
                    }
                }
                if(count($matches)!==1)throw new RuntimeException('Raum EG '.$spec['room'].' nicht eindeutig im EDIT-Katalog gefunden.');
                $roomKey=(string)array_key_first($matches);
                if(isset($rooms[$roomKey]['domains']['sensoren']['tueren'][$key]))
                    throw new RuntimeException($spec['title'].': Geräteschlüssel bereits anderweitig belegt.');
                $rooms[$roomKey]['domains']['sensoren']['tueren'][$key]=[
                    'title'=>$spec['title'],'synonyms'=>$spec['synonyms'],
                    'state'=>$contact,'kiEnabled'=>true,'kiReadOnly'=>true,
                    'discoverySourceId'=>$instance,'discoverySourceType'=>'instance',
                    'ai'=>['version'=>1,'type'=>'door','variables'=>['open'=>$contact],
                        'stateMapping'=>['open'=>true,'closed'=>false],
                        'review'=>['status'=>'confirmed','note'=>'Shelly BLU Contact: true = offen, false = geschlossen.']]
                ];
                $contacts[$contact]=$spec['title'];$added++;
            }
            if(isset($catalog['rooms'])&&is_array($catalog['rooms']))$catalog['rooms']=$rooms;
            else $catalog=$rooms;
            if($added>0) {
                $next="<?php\nreturn ".var_export($catalog,true).";\n";
                if(!RCCDeviceTechnicalAudit::isLiteralArraySource($next)
                    || IAHVoiceRuleLiteralReader::read($next)!==$catalog)
                    throw new RuntimeException('Import erzeugte keinen statischen Katalog.');
                if((string)IPS_GetScriptContent($edit)!==$original)
                    throw new RuntimeException('EDIT wurde zwischenzeitlich geändert. Import erneut starten.');
                $backup=$this->catalogBackupCurrentEdit($edit,$original,'before_shelly_doors');
                try {
                    IPS_SetScriptContent($edit,$next);
                    if((string)IPS_GetScriptContent($edit)!==$next)
                        throw new RuntimeException('EDIT konnte nicht verifiziert gespeichert werden.');
                } catch(Throwable $e) {
                    IPS_SetScriptContent($edit,$original);
                    if((string)IPS_GetScriptContent($edit)!==$original)
                        throw new RuntimeException('Rücknahme unklar. Sicherung #'.$backup.' prüfen.');
                    throw $e;
                }
            }
            $archive=$this->huaweiEditorArchiveId();$enabled=0;$errors=[];
            if($archive>0&&function_exists('AC_SetLoggingStatus')) {
                foreach($contacts as $id=>$title)try {
                    if(!function_exists('AC_GetLoggingStatus')||!AC_GetLoggingStatus($archive,$id)) {
                        if(AC_SetLoggingStatus($archive,$id,true)===false)$errors[]=$title;
                        else $enabled++;
                    }
                }catch(Throwable $e){$errors[]=$title;}
                if($enabled>0&&function_exists('IPS_ApplyChanges'))try {
                    IPS_ApplyChanges($archive);
                }catch(Throwable $e){$errors[]='Archive Control übernehmen';}
            }
            $this->reloadAllFromCatalog();$this->RefreshVisibleLists();
            echo $added.' neue Türkontakte in EDIT gespeichert. '
                .($archive>0?$enabled.' Kontakt-Aufzeichnungen aktiviert. '
                    :'Bitte Archive Control an der Alexa-Instanz auswählen und den Import erneut ausführen. ')
                .($errors!==[]?'Archiv bitte prüfen: '.implode(', ',$errors).'. ':'')
                .'Zum Aktivieren EDIT NACH PROD ÜBERNEHMEN verwenden. Vergangene Ereignisse sind nur mit vorhandenen Archivwerten verfügbar.';
        }catch(Throwable $e){echo 'Türkontakt-Import: '.$e->getMessage();}
    }
}
