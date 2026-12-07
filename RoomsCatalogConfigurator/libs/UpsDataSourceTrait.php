<?php
declare(strict_types=1);

require_once __DIR__ . '/UpsDataSource.php';

trait RCCUpsDataSourceTrait
{
    private function upsEditId(): int
    {
        $edit = $this->ReadPropertyInteger('RoomsCatalogEditScriptID');
        if ($edit <= 0 || $edit === $this->ReadPropertyInteger('RoomsCatalogScriptID') || !IPS_ScriptExists($edit)) {
            throw new RuntimeException('EDIT und PROD müssen unterschiedliche Katalogskripte sein.');
        }
        // The publish action reads the same data with the non-executing literal reader.
        // Checking tokens alone is insufficient: arithmetic expressions such as
        // "(12 * 1000 + 365)" pass the token whitelist but cannot be published.
        $source=(string)IPS_GetScriptContent($edit);
        if (!RCCDeviceTechnicalAudit::isLiteralArraySource($source)
            || !is_array(IAHVoiceRuleLiteralReader::read($source))) {
            throw new RuntimeException('EDIT ist kein statischer Array-Katalog. '
                .'Bitte zuerst EDIT ALS STATISCHES ARRAY REPARIEREN (mit Backup).');
        }
        return $edit;
    }

    private function upsNotice(string $text): void
    {
        $this->WriteAttributeString('UpsDataSourceNotice', $text);
        $this->UpdateFormField('UpsDataSourceNotice', 'caption', $text);
        echo $text;
    }

    public function PreviewUpsDataSource(): void
    {
        $this->WriteAttributeString('UpsDataSourcePreview', '{}');
        try {
            $edit = $this->upsEditId();
            $id = $this->ReadPropertyInteger('UpsDataSourceInstanceId');
            $source = RCCUpsDataSource::scan($id);
            $this->WriteAttributeString('UpsDataSourcePreview', json_encode([
                'id'=>$id, 'editId'=>$edit, 'editHash'=>hash('sha256', (string)IPS_GetScriptContent($edit)),
                'sourceHash'=>hash('sha256', serialize($source)), 'expires'=>time() + 600,
            ], JSON_THROW_ON_ERROR));
            $this->upsNotice('USV-Vorschau: ' . count($source['metrics']) . ' lesbare Werte: '
                . implode(', ', array_column($source['metrics'], 'label')) . '.');
        } catch (Throwable $e) { $this->upsNotice('USV-Vorschau: ' . $e->getMessage()); }
    }

    public function ImportUpsDataSourceToEdit(): void
    {
        try {
            $edit = $this->upsEditId();
            $id = $this->ReadPropertyInteger('UpsDataSourceInstanceId');
            $preview = json_decode($this->ReadAttributeString('UpsDataSourcePreview'), true);
            $original = (string)IPS_GetScriptContent($edit);
            $source = RCCUpsDataSource::scan($id);
            if (!is_array($preview) || ($preview['id'] ?? null) !== $id || ($preview['editId'] ?? null) !== $edit
                || ($preview['expires'] ?? 0) < time() || ($preview['editHash'] ?? '') !== hash('sha256', $original)
                || ($preview['sourceHash'] ?? '') !== hash('sha256', serialize($source))) {
                throw new RuntimeException('Bitte die aktuelle USV zuerst frisch scannen.');
            }
            $catalog = $this->loadRoomsCatalog($edit, 'EDIT');
            $key = 'ups_' . $id;
            $old = $catalog['dataSources'][$key] ?? null;
            if ($old !== null && (!is_array($old) || ($old['provider'] ?? '') !== 'IPSUSV'
                || (int)($old['sourceInstanceId'] ?? 0) !== $id)) {
                throw new RuntimeException('Die Datenquellen-Zuordnung ist bereits anderweitig belegt.');
            }
            if (is_array($old)) {
                foreach ($source['metrics'] as $ident=>&$metric) {
                    if (($old['metrics'][$ident]['enabled'] ?? true) === false) $metric['enabled'] = false;
                }
                unset($metric);
                if (($old['kiEnabled'] ?? true) === false) $source['kiEnabled'] = false;
                if (is_string($old['title'] ?? null)) $source['title'] = $old['title'];
            }
            $catalog['dataSources'][$key] = $source;
            // Keep this a genuine literal PHP array. The general SymconScriptSource
            // normalizer rewrites five-digit IPS IDs into arithmetic expressions,
            // which the safe EDIT->PROD literal reader correctly rejects.
            $next = "<?php\nreturn " . var_export($catalog, true) . ";\n";
            if (!RCCDeviceTechnicalAudit::isLiteralArraySource($next)
                || IAHVoiceRuleLiteralReader::read($next)!==$catalog)
                throw new RuntimeException('USV-Import erzeugte keinen gueltigen statischen Katalog.');
            if ((string)IPS_GetScriptContent($edit) !== $original) throw new RuntimeException('EDIT wurde verändert. Bitte neu scannen.');
            $backup = $this->catalogBackupCurrentEdit($edit, $original, 'before_usv_import');
            try {
                IPS_SetScriptContent($edit, $next);
                if ((string)IPS_GetScriptContent($edit) !== $next
                    || IAHVoiceRuleLiteralReader::read((string)IPS_GetScriptContent($edit))!==$catalog)
                    throw new RuntimeException('Statische EDIT-Speicherpruefung fehlgeschlagen.');
            } catch (Throwable $e) {
                IPS_SetScriptContent($edit, $original);
                if ((string)IPS_GetScriptContent($edit) !== $original) throw new RuntimeException('Rücknahme unklar. Sicherung #' . $backup . ' prüfen.');
                throw $e;
            }
            $this->WriteAttributeString('UpsDataSourcePreview', '{}');
            $this->reloadAllFromCatalog();
            $this->RefreshVisibleLists();
            $this->upsNotice('USV in EDIT gespeichert. Zum Aktivieren EDIT NACH PROD ÜBERNEHMEN verwenden.');
        } catch (Throwable $e) { $this->upsNotice('USV-Import: ' . $e->getMessage()); }
    }


    /** Virtual USV overview entry: only the dedicated source editor may change it. */
    private function upsEditorSource(string $key): array
    {
        $catalog=$this->loadConfiguredCatalog('RoomsCatalogEditScriptID','EDIT');
        $source=$catalog['dataSources'][$key]??null;
        $id=(int)($source['sourceInstanceId']??0);
        if(!is_array($source) || ($source['provider']??'')!=='IPSUSV'
            || $id<=0 || $key!=='ups_'.$id)
            throw new RuntimeException('USV-Datenquelle nicht eindeutig im EDIT-Katalog gefunden.');
        return $source;
    }

    private function upsEditorRows(array $source): array
    {
        $rows=[];
        foreach((array)($source['metrics']??[]) as $ident=>$metric){
            if(!is_string($ident)||!is_array($metric))continue;
            $id=(int)($metric['id']??0);
            $readable=$id>0 && function_exists('IPS_VariableExists')&&IPS_VariableExists($id);
            $value='—';
            if($readable && function_exists('GetValue')){
                try{
                    $raw=GetValue($id);
                    if(is_bool($raw))$value=$raw?'Ja':'Nein';
                    elseif(is_int($raw)||is_float($raw))$value=(string)$raw;
                    elseif(is_string($raw))$value=mb_substr($raw,0,90,'UTF-8');
                }catch(Throwable $ignored){}
            }
            $rows[]=['ident'=>$ident,'title'=>(string)($metric['label']??$ident),
                'id'=>$id,'unit'=>(string)($metric['unit']??''),
                'value'=>$value,'enabled'=>!empty($metric['enabled']),
                'status'=>$readable?'OK':'Variable fehlt'];
        }
        return $rows;
    }

    /** Settings dialog for exactly one existing IPSUSV data source. */
    public function GetUpsDataSourceEditForm(string $key): string
    {
        try{
            $source=$this->upsEditorSource($key);
            $qKey=var_export($key,true);
            $items=[
                ['type'=>'Label','caption'=>'USV-Datenquelle · IPSUSV-Instanz #'
                    .(int)$source['sourceInstanceId'].'. Raum Haus, Bereich energie, Gruppe usv. '
                    .'Diese Quelle ist nur lesbar; Steuerbefehle werden nicht freigegeben. '
                    .'Name und Gesamtfreigabe beim Schliessen speichern, einzelne Messwerte direkt.'],
                ['type'=>'ValidationTextBox','name'=>'title','caption'=>'Gerätename',
                    'value'=>(string)($source['title']??'USV')],
                ['type'=>'CheckBox','name'=>'kiEnabled','caption'=>'USV für Alexa-Abfragen freigeben',
                    'value'=>!empty($source['kiEnabled'])],
                ['type'=>'Label','caption'=>'Werte und Freigaben (nur lesen). '
                    .'Bei fehlendem Livewert bleibt der Messwert im EDIT-Katalog erhalten.'],
                ['type'=>'List','name'=>'UpsMetrics','caption'=>'USV-Messwerte',
                    'rowCount'=>min(20,max(5,count((array)($source['metrics']??[])))),
                    'add'=>false,'delete'=>false,'loadValuesFromConfiguration'=>false,
                    'columns'=>[
                        ['name'=>'ident','caption'=>'Kennung','width'=>'175px','save'=>false],
                        ['name'=>'title','caption'=>'Name','width'=>'180px','save'=>false],
                        ['name'=>'id','caption'=>'Variable','width'=>'75px','save'=>false],
                        ['name'=>'value','caption'=>'Aktuell','width'=>'130px','save'=>false],
                        ['name'=>'unit','caption'=>'Einheit','width'=>'65px','save'=>false],
                        ['name'=>'enabled','caption'=>'KI lesen','width'=>'85px',
                            'edit'=>['type'=>'CheckBox']],
                        ['name'=>'status','caption'=>'Zuordnung','width'=>'125px','save'=>false],
                    ],
                    'values'=>$this->upsEditorRows($source),
                    'onEdit'=>'RCC_SetUpsMetricEnabled($id, '.$qKey.', '
                        .'(string)($UpsMetrics["ident"] ?? ""), (bool)($UpsMetrics["enabled"] ?? false));']
            ];
            return json_encode($items,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        }catch(Throwable $error){
            return json_encode([['type'=>'Label',
                'caption'=>'USV-Editor nicht verfügbar: '.$error->getMessage()]],
                JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }

    private function mutateUpsSource(string $key,callable $change): string
    {
        $edit=$this->upsEditId();
        $original=(string)IPS_GetScriptContent($edit);
        $catalog=$this->loadRoomsCatalog($edit,'EDIT');
        $source=$catalog['dataSources'][$key]??null;
        if(!is_array($source)||($source['provider']??'')!=='IPSUSV'
            || $key!=='ups_'.(int)($source['sourceInstanceId']??0))
            throw new RuntimeException('USV-Datenquelle nicht im EDIT-Katalog.');
        $change($source);
        // Keep the entire UPS source read-only, regardless of UI inputs.
        $source['kiReadOnly']=true;$source['readOnly']=true;$source['allowWrites']=false;
        foreach($source['metrics'] as &$metric){
            if(is_array($metric))$metric['readOnly']=true;
        }
        unset($metric);
        $catalog['dataSources'][$key]=$source;
        $next="<?php\nreturn ".var_export($catalog,true).";\n";
        if (!RCCDeviceTechnicalAudit::isLiteralArraySource($next)
            || IAHVoiceRuleLiteralReader::read($next)!==$catalog)
            throw new RuntimeException('USV-Editor erzeugte keinen gueltigen statischen Katalog.');
        if($next===$original)return 'Keine Änderung erforderlich.';
        if(IPS_GetScriptContent($edit)!==$original)
            throw new RuntimeException('EDIT wurde zwischenzeitlich verändert.');
        $backup=$this->catalogBackupCurrentEdit($edit,$original,'before_ups_editor');
        try{
            IPS_SetScriptContent($edit,$next);
            if(IPS_GetScriptContent($edit)!==$next
                || IAHVoiceRuleLiteralReader::read((string)IPS_GetScriptContent($edit))!==$catalog)
                throw new RuntimeException('USV-Änderung nicht als statisches Array verifiziert.');
        }catch(Throwable $error){
            if(IPS_GetScriptContent($edit)===$next) IPS_SetScriptContent($edit,$original);
            if(IPS_GetScriptContent($edit)!==$original)
                throw new RuntimeException('Rücknahme unklar. EDIT-Sicherung #'.$backup.' prüfen.');
            throw $error;
        }
        $this->reloadAllFromCatalog();
        $this->RefreshVisibleLists();
        return 'USV in EDIT gespeichert, Backup #'.$backup.'. PROD unverändert.';
    }

    public function SaveUpsDataSourceOverview(string $key,string $title,bool $kiEnabled): void
    {
        try{
            $title=trim($title);
            if($title==='' || mb_strlen($title,'UTF-8')>100)
                throw new RuntimeException('USV-Gerätename muss 1 bis 100 Zeichen enthalten.');
            $message=$this->mutateUpsSource($key,static function(array &$source)
                use($title,$kiEnabled):void{
                $source['title']=$title;
                $source['kiEnabled']=$kiEnabled;
            });
        }catch(Throwable $error){$message='USV NICHT GESPEICHERT: '.$error->getMessage();}
        $this->upsNotice($message);
    }

    public function SetUpsMetricEnabled(string $key,string $ident,bool $enabled): void
    {
        try{
            if(!array_key_exists($ident,IAHUps::schema()))
                throw new RuntimeException('Unbekannter IPSUSV-Messwert.');
            $message=$this->mutateUpsSource($key,static function(array &$source)
                use($ident,$enabled):void{
                if(!isset($source['metrics'][$ident])
                    || !is_array($source['metrics'][$ident]))
                    throw new RuntimeException('Messwert nicht mehr in EDIT vorhanden.');
                $source['metrics'][$ident]['enabled']=$enabled;
            });
            $current=$this->upsEditorSource($key);
            $this->UpdateFormField('UpsMetrics','values',
                json_encode($this->upsEditorRows($current),
                    JSON_INVALID_UTF8_SUBSTITUTE));
        }catch(Throwable $error){$message='USV-MESSWERT NICHT GESPEICHERT: '.$error->getMessage();}
        $this->upsNotice($message);
    }

    private function buildUpsDataSourcePanel(): array
    {
        return ['type'=>'ExpansionPanel', 'caption'=>'USV – USB-Modul mit Alexa verknüpfen', 'expanded'=>false,
            'items'=>[
                ['type'=>'SelectInstance', 'name'=>'UpsDataSourceInstanceId', 'caption'=>'IPSUSV-Instanz', 'moduleID'=>IAHUps::MODULE_ID],
                ['type'=>'Button', 'caption'=>'1 – USV scannen', 'onClick'=>'RCC_PreviewUpsDataSource($id);'],
                ['type'=>'Button', 'caption'=>'2 – USV nach EDIT übernehmen', 'onClick'=>'RCC_ImportUpsDataSourceToEdit($id);'],
                ['type'=>'Label', 'name'=>'UpsDataSourceNotice', 'caption'=>$this->ReadAttributeString('UpsDataSourceNotice')],
            ]];
    }
}
