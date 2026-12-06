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
        if (!RCCDeviceTechnicalAudit::isLiteralArraySource((string)IPS_GetScriptContent($edit))) {
            throw new RuntimeException('Der EDIT-Katalog muss ein statisches PHP-Array sein.');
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
            $next = IAHSymconScriptSource::normalize("<?php\nreturn " . var_export($catalog, true) . ";\n");
            if ((string)IPS_GetScriptContent($edit) !== $original) throw new RuntimeException('EDIT wurde verändert. Bitte neu scannen.');
            $backup = $this->catalogBackupCurrentEdit($edit, $original, 'before_usv_import');
            try {
                IPS_SetScriptContent($edit, $next);
                if ((string)IPS_GetScriptContent($edit) !== $next) throw new RuntimeException('Speicherprüfung fehlgeschlagen.');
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
