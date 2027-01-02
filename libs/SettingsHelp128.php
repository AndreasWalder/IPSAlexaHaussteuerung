<?php
/** UI-only help for existing native Symcon forms. Do not invent semantics
 * for zero when the runtime behavior has not been established. */
if (!class_exists('AWSettingsHelp128',false)) {
final class AWSettingsHelp128
{
    private static function specific($layout,$name)
    {
        $map=[
            'IAL'=>[
                'Active'=>'EIN startet die Lichtanalyse und erlaubt nur separat freigegebene Aktionen; AUS stoppt den Analyse-Timer.',
                'SceneActions126'=>'EIN erlaubt bewusst freigegebene Szenen (PROD, Taster, Alexa) und den ausdrücklich bestätigten EDIT-Livetest. AUS sperrt alle Szenenaktionen.',
                'SceneAuto126'=>'EIN erlaubt zusätzlich automatische Auslöser; benötigt Analyse und Szenenfreigabe. AUS lässt manuelle Starts zu.',
                'CatalogScriptID'=>'PROD-Katalog. 0 = eindeutigen RoomsCatalog automatisch über den Konfigurator ermitteln.',
                'Interval'=>'Analyse-Zyklus in Sekunden (5–60, Standard 10). 0 ist nicht zulässig. Einschalt-Szenen reagieren zusätzlich direkt auf bestätigte Statusänderungen.',
                'HandoverGraceSeconds'=>'Beobachtungsfrist beim Tag-/Nachtwechsel, in Sekunden. 60–600; Standard 90. 0 deaktiviert die Funktion nicht.',
                'SceneRecoveryRules'=>'Optionale Rückkehrregeln als JSON-Array. [] = keine eigenen Regeln; vorhandene bestätigte Standardregel kann weiterhin gelten.',
                'KitchenSceneReturn'=>'EIN erlaubt die geprüfte Rückkehr der Küchenszene; kann Licht einschalten. AUS = keine automatische Rückkehr.',
                'BadSceneReturn108'=>'EIN erlaubt nur ausdrücklich freigegebene Bad-Rückkehr. AUS = Schutz vor automatischer Rückkehr.',
                'CorridorHandoverCorrection'=>'EIN erlaubt die einmalige Korrektur von verbliebenem Ganglicht nach Tag-/Nachtwechsel; nur bei bestätigtem AUS beider Melder.'
            ],
            'ILS'=>[
                'Active'=>'EIN aktualisiert die Statusberechnung; AUS stoppt den Timer.',
                'Interval'=>'Abstand der Statusberechnung in Sekunden. Standard 2. Die Analyse läuft nicht schneller, indem 0 gesetzt wird.',
                'PublishKNX'=>'EIN erlaubt ausschließlich konfigurierte und geprüfte Status-Gruppenadressen. AUS = nur lokale Statusberechnung.',
                'PublishOfficeFeedback114'=>'EIN veröffentlicht die bestätigte Büro-Gesamtrückmeldung; AUS = keine Büro-Status-Telegramme.',
                'SyncSmartOff117'=>'EIN gleicht betroffene Hue/WLED-Leuchten bei bestätigtem KNX AUS ab. AUS = kein automatischer AUS-Abgleich.',
                'WledOffWait136'=>'0–500 ms, Standard 500. Nur bei zentral angefordertem KNX AUS für WLED Dusche und Elternzimmer, wenn die Versorgung noch EIN ist. 0 = natives AUS ohne Rückmeldewartezeit. Bei fehlender Rückmeldung folgt der ursprünglich angeforderte KNX-AUS-Befehl trotzdem; Schutzregeln bleiben aktiv. Keine Verzögerung direkter KNX-Taster.'
            ],
            'IHD'=>[
                'Active'=>'EIN startet die passive Hausdiagnose. AUS stoppt den periodischen Analyse-Timer.',
                'Interval'=>'Analyseintervall in Sekunden, Standard 20. Nicht als Geräte-Schaltintervall verwenden.',
                'CatalogScriptID'=>'RoomsCatalog PROD; 0 = automatisch ermitteln, sofern eindeutig.',
                'KnxLoggerInstance'=>'KNX-Logger-Instanz; keine Auswahl/0 = keine explizite Logger-Instanz.',
                'KnxNames132'=>'Optionale lokale JSON-Datei mit ETS-Teilnehmer- und Gruppenadressnamen. Leer = nur Adressen anzeigen. Die Namen ändern keine Zuordnung und keine Schaltberechtigung. Nur die gültigen Gruppen-Telegrammzeilen des gewählten Loggers werden gezählt.',
                'StabilityMonitoring131'=>'Standard EIN: alle 60 Sekunden Neustarts und laufende Threads beobachten. AUS stoppt die Stichproben; keine Geräteaktion. Windows-CPU/RAM nur mit optionalem externen Sampler.',
                'RestartPushInstance131'=>'0/Keine = kein Push. Eine unterstützte WebFront- oder Kachelvisualisierungsinstanz auswählen, um nach einem erkannten Neustart eine Meldung anzufordern. Erstmessung ohne Push; Zustellung erst nach dem Neustart.',
                'TimerMonitoring'=>'EIN analysiert die registrierten Modul-Timer; AUS deaktiviert die Timerüberwachung.',
                'TimerMonitorInterval'=>'Abstand der Timerprüfung in Sekunden, Standard 60.',
                'KnxLightingMainGroup'=>'KNX-Hauptgruppe für Licht; 1 entspricht 1/x/y. 0 ist Hauptgruppe 0, nicht pauschal AUS.',
                'UseTrace'=>'EIN berücksichtigt verfügbare Trace-Daten der Diagnose. AUS = ohne Trace.',
                'AllowVoiceSummary'=>'EIN erlaubt die freigegebene Zusammenfassung über Sprache.'
            ],
            'IHM'=>[
                'Active'=>'EIN beobachtet die KNX-Hausbetriebsart alle 5 Sekunden, AUS stoppt den Timer und alle Automatikaktionen. Standard EIN.',
                'NightVariableID'=>'Boolean Nacht (1) / Tag (0), GA 5/0/3. Keine/0 = ungültig.',
                'DayVariableID'=>'Boolean Tag (1) / Nacht (0), GA 5/0/2. Keine/0 = ungültig.',
                'LegacyReviewed'=>'EIN nur wenn konkurrierende Zeitereignisse, Skripte und KNX-Schreiber überprüft/deaktiviert sind. AUS sperrt neue Schreibaktionen. Standard AUS.',
                'AutoModeEnabled'=>'EIN erlaubt die Zeit-/Sonnen-/Lux-Automatik zusätzlich zu den KNX-Freigaben. AUS = nur Vorschau, keine automatischen Telegramme. Standard AUS.',
                'AutoDayStart'=>'Frühester Tagbeginn (HH:MM, 00:00–23:59), vor Nachtbeginn. Standard 05:00. Leere/ungültige Zeit sperrt Automatik.',
                'AutoNightStart'=>'Spätester Nachtbeginn (HH:MM, 00:00–23:59), nach Tagbeginn. Standard 22:00. Leere/ungültige Zeit sperrt Automatik.',
                'AutoSunriseID'=>'Optional: Integer-Unix-Zeitstempel des heutigen Sonnenaufgangs. Tag beginnt erst ab der späteren Zeit (Uhrzeit/Sonnenaufgang). 0 = nur Uhrzeit. Fehlender/veralteter Wert sperrt Automatik.',
                'AutoSunsetID'=>'Optional: Integer-Unix-Zeitstempel des heutigen Sonnenuntergangs. Nacht beginnt ab der früheren Zeit. 0 = nur Uhrzeit. Fehlender/veralteter Wert sperrt Automatik.',
                'AutoLuxID'=>'Optional: numerische Außenhelligkeit in lx. 0 = Lux ignorieren; nur Zeit/Sonne. Kein gültiger Wert im Tagesfenster = kein neuer Automatikbefehl.',
                'AutoLuxDay'=>'Oberer Lux-Grenzwert für Tag, größer als Nachtgrenze. Standard 100 lx. 0 ungültig.',
                'AutoLuxNight'=>'Unterer Lux-Grenzwert für Nacht, kleiner als Taggrenze. Standard 50 lx. 0 = nur bei 0 Lux. Dazwischen bleibt der bisherige Lux-Modus erhalten.',
                'AutoLuxDelay'=>'Minuten, die eine neue Lux-Grenze stabil sein muss (0–60). Standard 5; 0 = sofort beim nächsten stabilen KNX-Status.',
                'AutoLuxMaxAge'=>'Maximales Alter der Lux-Rückmeldung in Minuten (0–1440). Standard 30; 0 = kein Alterslimit, weiterhin gültiger Messwert erforderlich.',
                'AutoManualMinutes'=>'Manuelle/Alexa/externe KNX-Wechsel sperren Automatik für 0–1440 Minuten. Standard 0 = bis zum nächsten Wechsel des Automatik-Sollmodus; positive Werte = feste Dauer.',
                'PublishKNX'=>'EIN erlaubt die getrennt freigegebene KNX-Modusveröffentlichung. AUS = keine KNX-Schreibaktion.','RulesEnabled'=>'EIN erlaubt konfigurierte Moduswechsel-Regeln. AUS = nur Moduserkennung.','ModeRules'=>'Liste der expliziten Modusregeln; leer = keine Regel.'],
            'RCC'=>['RoomsCatalogScriptID'=>'Produktiver RoomsCatalog. Änderungen zuerst in EDIT vornehmen; erst nach bestätigter Übernahme gilt der neue Stand.','RoomsCatalogEditScriptID'=>'Eigenes separates EDIT-Skript. Hier landen Entwürfe. Keine/0 ist nicht einsatzbereit.'],
            'IPSBewaesserung'=>['WinterPauseEnabled'=>'EIN sperrt die automatische Bewässerung während der Winterpause. AUS = keine saisonale Sperre.','WinterStartMonth'=>'Monat, ab dem die Winterpause beginnt (1–12, 0 ungültig).','WinterStartDay'=>'Tag des Beginns der Winterpause (1–31, abhängig vom Monat).','WinterEndMonth'=>'Monat des letzten Winterpausentages (1–12).','WinterEndDay'=>'Letzter Tag der Pause, einschließlich. Bewässerung erst am Folgetag.','PumpeAktorID'=>'Schaltvariable der Pumpe. Keine/0 = keine zugeordnete Pumpenvariable.'],
            'IPSAdaptiveHeating'=>['OutdoorID'=>'Außentemperatur-Messvariable. Keine/0 = fehlende explizite Messquelle.','FlowID'=>'Vorlauf-Isttemperatur. Keine/0 = keine explizite Quelle.','ReturnID'=>'Rücklauf-Isttemperatur. Keine/0 = keine explizite Rücklaufquelle.','DisableReturnSensor'=>'EIN deaktiviert die Rücklauf-Sensorauswertung. AUS nutzt die konfigurierte Quelle.','PumpContinuousExpected'=>'EIN bedeutet, dass ein kontinuierlicher Pumpenbetrieb grundsätzlich erwartet wird.','LearningStart'=>'Beginn des Zeitraums, ab dem Archivwerte zur Analyse herangezogen werden.'],
            'IPSPVRegelung'=>['AutoRunOnStart'=>'EIN erlaubt automatischen Start der Regelung beim Instanzstart. AUS = kein unmittelbarer Auto-Start.','BatteryChargePowerUnit'=>'Einheit des Batterieladeleistungs-Messwerts. kW und W nicht verwechseln.','BatterySocVarID'=>'Messvariable für den Ladezustand des Speichers in Prozent. Keine/0 = nicht zugeordnet.','GridMeterID'=>'Messquelle für Leistung am Netzanschlusspunkt. Keine/0 = nicht zugeordnet.','HeatingRodDaysAfterTargetReached'=>'Anzahl Tage seit Erreichen der Zieltemperatur, die für die Heizstablogik ausgewertet werden.'],
            'IPSUSV'=>['BatteryStringsConfigured'=>'Anzahl konfigurierter Batteriestränge. Nur passend zur tatsächlichen USV-Konfiguration einstellen.'],
        ];
        return isset($map[$layout][$name])?$map[$layout][$name]:'';
    }

    private static function caption($item)
    {
        return (string)($item->caption??$item->label??$item->name??'Einstellung');
    }

    private static function description($item,$layout,$name='')
    {
        $name=$name!==''?$name:($item->name??'');
        $type=$item->type??'';
        $text=self::specific($layout,$name);
        $caption=self::caption($item);
        if($text===''){
            if($type==='CheckBox')$text='EIN = die bezeichnete Option aktiv; AUS = diese Option inaktiv. Weitere notwendige Freigaben bleiben unabhängig davon gültig.';
            elseif(in_array($type,['SelectVariable','SelectObject','SelectInstance','SelectScript','SelectCategory','SelectEvent','SelectLink','SelectMedia'],true))
                $text='Wähle das passende Symcon-Objekt für „'.$caption.'“. Keine/0 = keine explizite Zuordnung; je nach Modul kann eine automatische Ermittlung erfolgen oder die Funktion nicht verfügbar sein.';
            elseif(in_array($type,['NumberSpinner','HorizontalSlider','IntervalBox'],true)){
                $text='Zahlenwert für „'.$caption.'“.';
                if(preg_match('/(?:0\s*=|0\s*[:–-])/u',$caption))$text.=' Die im Feldnamen angegebene 0-Regel gilt.';
                elseif(isset($item->minimum)&&$item->minimum>0)$text.=' 0 ist außerhalb des erlaubten Bereichs.';
                else $text.=' 0 darf nicht pauschal als AUS interpretiert werden; die fachliche Sonderbedeutung ist für dieses Feld noch nicht dokumentiert.';
            }elseif(in_array($type,['Select','RadioButtonGroup','SelectProfile','SelectModule','SelectIcon','SelectLocation','SelectCondition','SelectAction'],true))
                $text='Wähle die passende Option für „'.$caption.'“. Es gilt die Beschriftung der gewählten Option, auch wenn intern der Wert 0 verwendet wird.';
            elseif($type==='SelectColor')$text='RGB-Farbe; 0 = Schwarz, nicht AUS. Transparent nur, wenn ausdrücklich angeboten.';
            elseif($type==='SelectTime')$text='Uhrzeit für „'.$caption.'“; 00:00 ist Mitternacht, nicht automatisch deaktiviert.';
            elseif(in_array($type,['SelectDate','SelectDateTime'],true))$text='Datum bzw. Datum und Uhrzeit für „'.$caption.'“.';
            elseif($type==='PasswordTextBox')$text='Zugangsdaten für „'.$caption.'“. Nicht in Diagnoseausgaben kopieren. Leer nur, wenn die Verbindung ohne diesen Wert konfiguriert werden darf.';
            else $text='Eingabe für „'.$caption.'“. Leer bedeutet keine Eingabe; eine besondere fachliche Wirkung hängt von der jeweiligen Einstellung ab.';
        }
        if(isset($item->minimum))$text.=' Minimum: '.$item->minimum.'.';
        if(isset($item->maximum))$text.=' Maximum: '.$item->maximum.'.';
        if(isset($item->suffix)&&is_string($item->suffix)&&$item->suffix!=='')$text.=' Einheit: '.trim($item->suffix).'.';
        if(isset($item->options)&&is_array($item->options)){
            $options=[];foreach($item->options as $option)if(isset($option->caption))$options[]=(string)$option->caption;
            if($options&&count($options)<=10)$text.=' Auswahl: '.implode(' / ',$options).'.';
        }
        return $text;
    }

    private static function help($title,$items,$caption='?')
    {
        return (object)['type'=>'PopupButton','caption'=>$caption,'width'=>$caption==='?'?'36px':'',
            'popup'=>(object)['caption'=>$title,'items'=>$items]];
    }
    private static function label($caption){return (object)['type'=>'Label','caption'=>$caption];}
    private static function input($item)
    {
        return is_object($item)&&!empty($item->name)&&in_array($item->type??'',['CheckBox','ValidationTextBox','PasswordTextBox','NumberSpinner','HorizontalSlider','IntervalBox','Select','RadioButtonGroup','SelectVariable','SelectObject','SelectInstance','SelectScript','SelectCategory','SelectEvent','SelectLink','SelectMedia','SelectProfile','SelectModule','SelectIcon','SelectLocation','SelectCondition','SelectAction','SelectColor','SelectTime','SelectDate','SelectDateTime','SelectValue','SelectFile','ScriptEditor'],true);
    }
    private static function items($items,$layout)
    {
        $out=[];
        foreach($items as $item){
            if(!is_object($item)){$out[]=$item;continue;}
            if(($item->type??'')==='RowLayout'&&isset($item->items)&&is_array($item->items)){
                // Preserve custom, already explained scene fields.
                $explained=false;foreach($item->items as $child)if(($child->type??'')==='PopupButton'&&($child->caption??'')==='?')$explained=true;
                if($explained){$out[]=$item;continue;}
            }
            if(isset($item->items)&&is_array($item->items))$item->items=self::items($item->items,$layout);
            if(isset($item->form)&&is_array($item->form))$item->form=self::items($item->form,$layout);
            if(isset($item->popup->items)&&is_array($item->popup->items))$item->popup->items=self::items($item->popup->items,$layout);
            if(isset($item->options)&&is_array($item->options))
                foreach($item->options as $option)if(isset($option->items)&&is_array($option->items))$option->items=self::items($option->items,$layout);
            if(self::input($item)&&($item->visible??true)&&($item->enabled??true)&&empty($item->multiline)){
                $out[]=(object)['type'=>'RowLayout','items'=>[$item,self::help(self::caption($item),[self::label(self::description($item,$layout))])]];
            }else{
                $out[]=$item;
                // Preserve large multiline editors and list widths. Add help
                // below them rather than narrowing the editable surface.
                if(self::input($item)&&($item->visible??true)&&($item->enabled??true))
                    $out[]=self::help(self::caption($item),[self::label(self::description($item,$layout))],'? Hilfe: '.self::caption($item));
                if(($item->type??'')==='List'&&!is_array($item->form??null)&&!empty($item->columns)){
                    $help=[];foreach($item->columns as $column)if(isset($column->edit)&&($column->visible??true)){
                        $edit=clone $column->edit;$edit->caption=self::caption($column);
                        $help[]=self::label(self::caption($column).': '.self::description($edit,$layout,$column->name??''));
                    }
                    if($help)$out[]=self::help(self::caption($item),$help,'? Spaltenhilfe');
                }
            }
        }
        return $out;
    }

    public static function apply($form,$layout)
    {
        if(!is_object($form))return $form;
        foreach(['elements','actions'] as $key)if(isset($form->$key)&&is_array($form->$key))$form->$key=self::items($form->$key,$layout);
        return $form;
    }
}
}
