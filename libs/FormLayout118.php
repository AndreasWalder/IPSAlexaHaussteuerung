<?php
declare(strict_types=1);

/** Presentation only: keep properties, list schemas, callbacks and guards intact.
 * Unknown controls are always retained. No Symcon calls or device actions. */
final class IAHFormLayout118
{
    private static function panel(string $caption,array $items,bool $expanded=false):array
    {
        return ['type'=>'ExpansionPanel','caption'=>$caption,'expanded'=>$expanded,'items'=>$items];
    }

    /** Move matching controls into a collapsed section, in original order. */
    private static function group(array &$items,string $caption,callable $matches):void
    {
        $keep=[];$group=[];
        foreach($items as $item){
            if($matches($item))$group[]=$item;
            else $keep[]=$item;
        }
        if($group)$keep[]=self::panel($caption,$group);
        $items=$keep;
    }

    private static function names(array $names):callable
    {
        return static fn($item)=>in_array($item['name']??'',$names,true);
    }

    private static function starts(array $prefixes):callable
    {
        return static function($item)use($prefixes):bool{
            foreach($prefixes as $prefix)if(str_starts_with((string)($item['caption']??''),$prefix))return true;
            return false;
        };
    }

    /** Put known important controls before the other controls, preserving all. */
    private static function first(array &$items,callable $matches):void
    {
        $front=[];$rest=[];
        foreach($items as $item){
            if($matches($item))$front[]=$item;
            else $rest[]=$item;
        }
        $items=array_merge($front,$rest);
    }

    private static function retireButton(array &$items,string $caption,string $prefix,bool $done):void
    {
        $keep=[];
        foreach($items as $item){
            if(($item['type']??'')==='Button'&&str_starts_with($item['caption']??'',$caption)){
                if($done)continue;
                // Installation changes the visible form shape; reload safely
                // (the shared refresh refuses to discard pending edits).
                $item['onClick']=str_replace($prefix.'_RefreshConfigurationResults($id);',$prefix.'_RefreshConfigurationForm($id);',$item['onClick']??'');
            }
            $keep[]=$item;
        }
        $items=$keep;
    }

    private static function hideInstalled(array &$items,string $stateName,string $button,string $prefix):void
    {
        $done=false;
        foreach($items as $item)if(($item['name']??'')===$stateName)
            $done=str_ends_with((string)($item['caption']??''),': installed');
        self::retireButton($items,$button,$prefix,$done);
    }

    public static function apply(array $form,string $prefix,bool $blindDone=false):array
    {
        $e=$form['elements']??[];$a=$form['actions']??[];
        switch($prefix){
            case 'IJS':
                if($blindDone){
                    // The retired cleanup panel contains only archived status
                    // labels after completion; keep the archive info, no wizard.
                    foreach($a as &$item){
                        if(($item['caption']??'')==='Alte Jalousiesteuerung bereinigen'){
                            $item=self::panel('Abgeschlossene Migration – Sicherungsnachweis',$item['items']??[]);
                        }
                    }unset($item);
                    foreach($e as &$item){
                        if(($item['caption']??'')==='Zentrale Jalousien-Szenen'){
                            self::group($item['items'],'Bisherige Szenengruppen (nur bei Bedarf)',self::names(['NamedScenes']));
                        }
                        if(($item['caption']??'')==='Aktive manuelle Steuerung – erst nach Übergabe'){
                            $item['caption']='Steuerungsfreigabe, Schutz und Fahrzeiten';
                            self::group($item['items'],'Büro-Test und optionale Schutzparameter',static fn($i)=>in_array($i['name']??'',['OfficeManualWidget','OfficeOnly','OfficeGuardWind','OfficeGuardWindow'],true)||str_starts_with($i['caption']??'','Dafür Büro-Test'));
                        }
                    }unset($item);
                    // Keep the guidance for new/repaired channels in the expert area.
                    array_splice($e,1,0,[['type'=>'Label','caption'=>'Jalousie-Migration abgeschlossen. Szenen und laufende Steuerung bleiben erhalten.']]);
                    $a=array_values(array_filter($a,static function($item):bool{
                        if(($item['caption']??'')!=='Hauskonfiguration automatisch vorbereiten'||!str_starts_with($item['items'][0]['caption']??'','0 Wetter-/Sonnenwerte und 0 Raumzuordnungen'))return true;
                        foreach($item['items']??[] as $child)
                            if(($child['caption']??'')==='Geprüfte Vorschläge übernehmen')return !empty($child['enabled']);
                        return true;
                    }));
                }
                self::group($e,'Jalousien – Zuordnungen und technische Einstellungen',static fn($i)=>in_array($i['name']??'',['CatalogScriptID','LegacyShadeVariableID','Mappings','Interval'],true)||self::starts(['Hausmodus – zentrale Instanz','Erst Zuordnung und KNX-Schutz prüfen.'])($i));
                foreach($e as &$item)if(($item['caption']??'')==='Jalousien – Zuordnungen und technische Einstellungen')
                    foreach($item['items'] as &$child)if(($child['name']??'')==='Mappings')$child['rowCount']=max(12,min(30,count($child['values']??[])));
                unset($item,$child);
                self::group($e,'Wind, Sonne und Alexa-Warnung',self::starts(['Windvorwarnung','KNX-Windalarm','Wind / Sonnenschutz']));
                self::group($a,'Detaillierte Rückmeldungen und Fahrdiagnose',self::starts(['Lamellenrückmeldungen','Fahrtests aus dem Verlauf','Aktuelle Diagnose','Vorschau Ganzes Haus']));
                self::group($a,'Wartung und Katalogabgleich',self::starts(['RoomsCatalog – aktuelle Jalousierückmeldungen','Hauskonfiguration automatisch vorbereiten','Abgeschlossene Migration']));
                // Before completion leave the actual migration and transactional
                // cleanup accessible, including interrupted cleanup.
                foreach($a as &$item)if(($item['caption']??'')==='Letzte Szenenfahrten · Zielwerte und Rückmeldungen')$item['rowCount']=12;
                unset($item);
                self::first($a,self::starts(['Analyse aktualisieren']));
                break;
            case 'ILS':
                self::group($e,'Technische Statusquellen und Versorgungszuordnung',static fn($i)=>in_array($i['name']??'',['Interval','WledBedroomSupply','ConfirmLivingHueGroup112'],true)||str_starts_with($i['caption']??'','WLED Gang:')||($i['type']??'')==='ExpansionPanel');
                self::group($a,'Hue/WLED – AUS-Abgleich',self::names(['SmartOff117Rows']));
                self::group($a,'Büro – Glastaster-Rückmeldung',static fn($i)=>($i['name']??'')==='OfficeFeedback114Result'||str_starts_with($i['caption']??'','Büro alle – beide Statuswerte'));
                break;
            case 'IAL':
                self::group($e,'Technische Einstellungen und Szenen-Vorschau',static fn($i)=>in_array($i['name']??'',['CatalogScriptID','Interval','HandoverGraceSeconds','SceneRecoveryRules'],true)||str_starts_with($i['caption']??'','Empfohlene Ruhezeiten:'));
                self::hideInstalled($a,'BadPatch108','OG Bad – sichere Rückkehrroute installieren','IAL');
                self::group($a,'Detaillierte Lichtanalyse',self::names(['LightingAnalysisRows']));
                self::group($a,'Wartung – sichere Bad-Rückkehrroute',static fn($i)=>($i['name']??'')==='BadPatch108'||str_starts_with($i['caption']??'','OG Bad – sichere Rückkehrroute installieren'));
                break;
            case 'IHD':
                self::group($e,'Quellen und technische Einstellungen',self::names(['CatalogScriptID','KnxLoggerInstance','KnxLightingMainGroup','UseTrace','Interval']));
                self::group($a,'Diagnosequellen und Beobachtung',self::starts(['Variablenbeobachtung neu verbinden','KNX:','KNX-Quellenprüfung:','KNX-Filter:','Variablenbeobachtung:','Analyse-Stichprobe:','24h (']));
                self::group($a,'Detailbefunde – Jalousien, Licht, KNX',self::names(['JalousiePreview','FeedbackPreview','CandidateEvidence','TriggerPreview','HuePowerPreview','PeriodicPreview','Actor158_110']));
                self::hideInstalled($a,'HeatingPatch108','Heizungs-Statusanzeige korrigieren','IHD');
                $maintenanceInstalled=false;
                foreach($a as $item)if(($item['name']??'')==='Maintenance110'){
                    $rows=$item['values']??[];
                    $maintenanceInstalled=(bool)$rows&&!array_filter($rows,static fn($r)=>($r['state']??'')!=='installed');
                }
                self::retireButton($a,'Energie und Huawei-PV korrigieren','IHD',$maintenanceInstalled);
                self::group($a,'Wartung – geprüfte Bestandsskripte',static fn($i)=>in_array($i['name']??'',['Maintenance110','HeatingPatch108','Cleanup110'],true)||self::starts(['Build 110 –','Energie und Huawei-PV korrigieren','Heizungs-Statusanzeige korrigieren','Alte Lichtstatus-Skripte –'])($i));
                self::first($a,self::starts(['Diagnose + Inventar aktualisieren','Gesamte Hausanalyse als Datei erstellen','JSON für ausgewählten Raum erzeugen']));
                break;
            case 'IHM':
                self::group($e,'Optionale Aktionen bei Moduswechsel',self::names(['RulesEnabled','ModeRules']));
                self::group($a,'Bestandsprüfung und Alexa-Zuordnung',self::starts(['Alexa:','Altbestand (nur lesend):']));
                break;
            case 'IAHMUSIC':
                self::group($e,'Einrichtung und Übernahme der Musikeinstellungen',static fn($i)=>($i['name']??'')==='MusicMigrationStatus'||($i['items'][0]['name']??'')==='MusicImportButton');
                foreach($e as &$item)if(($item['type']??'')==='ExpansionPanel')$item['expanded']=false;
                unset($item);
                break;
            case 'IAH':
                self::group($e,'Verbindung, Zugangsdaten und Protokollierung',self::names(['BaseUrl','Source','Token','Passwort','WfcId','LOG_LEVEL','SystemConfigScriptId']));
                self::group($e,'Startseite und allgemeine Anzeigevariablen',self::names(['StartPage','LaunchTitle','LaunchSubtitleTemplate','LaunchFooterText','LaunchLogo','LaunchHomeIcon','LaunchHeaderIcon','VarInformation','VarMeldungen','VarAussenTemp','VarHeizraumIst','VarOgGangIst','VarTechnikIst']));
                self::group($a,'Wartung der Alexa-Instanz',self::starts(['Instanz aktualisieren']));
                break;
            case 'RCC':
                // Keep the first two items (version/reset row) fixed for the
                // shared refresh button. All publishing/EDIT controls survive.
                self::group($e,'Sicherungen und Reparatur',self::starts(['BACKUP WIEDERHERSTELLEN','EDIT/PROD PROBLEME BEHEBEN','RoomsCatalog ueberpruefen']));
                self::group($e,'Importe und weitere Datenquellen',self::starts(['Geraete erkennen, inventarisieren','KNX-GRUPPENADRESSEN','ENERGIE-DATENQUELLEN']));
                foreach($e as &$item)if(($item['caption']??'')==='Adaptive Lichtsteuerung (RoomsCatalog EDIT)'){
                    self::group($item['items'],'Zuordnungen und Diagnose (bei Bedarf)',static fn($i)=>self::names(['UnassignedSmartLights','LightingProposals','SmartLightingInventory','SmartSupply104','ETSStatus103Notice','ETSStatus103Inventory'])($i)||self::starts(['Wintergarten – Glasschrank Gesamtstatus','Hue / WLED / KNX, Lichtgruppen','Nicht zugeordnete Hue-/WLED-Instanzen','Hue / WLED: Versorgung','Build 109 – ETS-Lichtstatus','Eindeutige Statuszuordnungen','Geprüfte Statuszuordnungen'])($i));
                }unset($item);
                break;
        }
        $form['elements']=$e;$form['actions']=$a;
        return $form;
    }
}
