# Adaptive Lighting und Home Diagnostics – Analysemodus 0.1

Zwei optionale Module derselben Bibliothek. Beide sind nach Installation deaktiviert. Keines sendet KNX-Lese- oder Schreibtelegramme, RequestAction, Hue-/WLED-Aufrufe oder reale Szenen. Bestehende Taster/Skripte/Alexa-Schaltfunktionen bleiben unverändert.

## Einrichtung

1. Bibliothek aktualisieren; im RoomsCatalog-Konfigurator müssen PROD und EDIT getrennt sein.
2. Instanzen **IPSHomeDiagnostics** und **IPSAdaptiveLighting** anlegen. RoomsCatalog PROD kann automatisch aus genau einer gültigen Konfiguration ermittelt oder gezielt ausgewählt werden. Analyse aktivieren.
3. Optional in KNXDeviceTools den **KNX Traffic Logger** als Instanz anlegen, am vorhandenen KNX-Gateway anschließen und aktivieren. Diagnose wählt genau eine Logger-Instanz automatisch, andernfalls auswählen. LogPath bleibt lokal; Loggeraufbewahrung separat konfigurieren. Der Diagnoselog enthält zum Katalog gemappte Gruppenadressen sowie konfigurierte Gruppenadressen der ausgewählten Licht-Hauptgruppe (Standard 1, -1 deaktiviert). Die Module installieren keinen Logger und ändern kein Gateway.
4. Im RoomsCatalog-Konfigurator den Bereich **Adaptive Lichtsteuerung** öffnen, global/raumweise Einstellungen und pro Katalogeintrag Regeln bearbeiten. EDIT wird nur nach explizitem Speichern geändert und vorher gesichert (bestehende Rotation). Über den bestehenden EDIT→PROD-Button veröffentlichen.
5. Mindestens einen normalen Tages-/Nachtzyklus beobachten, zusätzlich Fehlersituationen mit Taster, Alexa, Hue und WLED nachstellen. Wert **Diagnose JSON Export** kopieren. Der Export enthält Lichtanalyse, soweit eine eindeutige aktuelle adaptive Instanz denselben PROD-Hash benutzt. Kein automatischer Upload, keine Übermittlung an Alexa; nur lokal speichern. Journal rotiert auf maximal fünf Dateien, pro Datei ca. 2 MiB.
6. Optional aggregierte Alexa-Zusammenfassung in IPSHomeDiagnostics freigeben. Fragen z.B. „Gibt es Probleme mit der Lichtsteuerung?“ und „Was meldet die Lichtautomatik?“. Bereits vorhandene Hausfragen müssen aktiviert sein.

## Grenzen

- Keine neue permanente Lampenliste. Konfiguration unter lighting in global, Raum und vorhandenen Geräte-Einträgen. Die dargestellten Zeilen sind abgeleitet; separate Schalter-/Dimmer-/Gruppen-Einträge können physisch zusammengehören. Keine automatische Zusammenlegung.
- Vorgaben werden geerbt. Nur gegenüber dem angezeigten Stand veränderte Werte werden als eigene Einstellung gespeichert. Mit „Vorgaben zurücksetzen“ kann ein Eintrag wieder komplett erben. Szenen sind Namen/Vorschläge, nicht echte Szenen-IDs oder aktivierte Effekte.
- Tag/Nacht anhand lokaler Symcon-Zeit. Bewegung und Lux nur aus ausgewählten Katalogsensoren; kein ableitbarer Istwert = unbekannt. Nachlauf basiert auf beobachteter Bewegung. Kein Abschalten ohne gesicherte Automatik-Sitzung, keine behauptete Erkennung manueller Übersteuerung.
- VM_UPDATE-Ereignisse werden lokal mit Beobachtungszeit gespeichert. KNX-Logger hat Sekundenauflösung. Trace-API ab Symcon 9.1, begrenzt und best effort; keine raw Data-Felder, keine Inhalte von Skripten. Zeitliche Nähe ist kein Nachweis von Kausalität.
- Diagnosehinweise wie gemeinsame Status-/Befehlsvariable oder mehrere Trigger sind keine gesicherten Fehler. Hue/WLED werden nur anhand vorhandener Variablen und zugehöriger Instanzen beobachtet; keine Netzwerkabfragen. Unzugeordnete Hue-/WLED-Variablen und KNX-Lichtinstanzen werden als Kandidaten angezeigt. Wenn im RoomsCatalog-Konfigurator ein ETS-Gruppenadress-XML ausgewählt wurde, wird die Licht-Hauptgruppe passiv abgeglichen; fehlende KNX-Instanzen sind Kandidaten, kein Fehlerbeweis. Für Geräte-/Objektverknüpfungen bleibt die vollständige ETS-Projektanalyse notwendig.
- JSON-Export maximal 500 letzte gefilterte Ereignisse; bei Loggerrotation oder Tail-Begrenzung kann Historie fehlen. Journal enthält lokale Objekt-IDs, gefilterte KNX-GAs und Werte sowie den Gerätebezug und ist daher vertraulich. Keine Rohkonfigurationen, Zugangsdaten oder Skriptinhalte.
- Spätere produktive Freigabe erfordert echte Rückmeldung, manuelle Vorranglogik, Befehls-/Status-Korrelation und verifizierte Tests je Raum; in dieser Version existiert bewusst kein produktiver Betriebsmodus.

## Erweiterte Lichtdiagnose (Build 7)

- Hausdiagnose unterscheidet Prüfbedarf und Informationen. Initialwerte ohne Aktualisierung sind keine bestätigte Rückmeldung. Eine Status-Emulation ist kein Fehlerbeweis; unabhängige Status-GAs, gemeinsam verwendete Variablen/GAs und beobachtete Telegramme werden getrennt angezeigt. Unveränderte Befehle mit bereits bekanntem passendem Status lösen keinen fehlenden-Rückmeldungs-Hinweis aus.
- Trigger mit unterschiedlichen exakten EIN-/AUS-Werten werden als getrennt gekennzeichnet. Bei anderen Triggerkombinationen oder Bedingungen bleibt die Bewertung vorsichtig. Regelmäßige Telegramme sind lediglich Hinweise auf zyklische Übertragung.
- Unter Adaptive Lichtsteuerung im Konfigurator Vorschläge suchen, physisch prüfen, einzeln in EDIT übernehmen. Zusätzliche Rückmeldevariablen und die Verknüpfung eines vorhandenen Schalt-/Dimmeintrags mit einer Haupt-Lichtregel sind optional. Die vorhandenen Katalogeinträge, Schaltziele, Berechtigungen und Alexa-Funktionen bleiben erhalten. Nur die Lichtanalyse zählt die verknüpfte Zeile nicht als eigenständige Regel. Nach einem Speichern Vorschläge neu suchen (EDIT-Version hat sich geändert); anschließend wie gewohnt nach PROD übernehmen.
- Raumfilter und Raum-JSON-Export in der Hausdiagnose. Der Raumexport filtert die aufbewahrten Journale vor dem Ereignislimit. Nur dem Raum zugeordnete Variablen und bekannte Gruppenadressen sind enthalten. Die kumulierten Stundenblöcke werden inkrementell aufgebaut; das 24-Stunden-Fenster kann einen älteren Teilstundenblock enthalten. Keine vollständige KNX-Busstatistik, kein Beweis für Kausalität. Die Raumstatistik zählt keine Trace-Zeilen.

## Build 8 – Korrekturen anhand realer Diagnose

- Vorschläge prüfen Etage, eindeutigen Namen und vorhandene Raumzuordnung. Eine bereits einem anderen Raum zugeordnete Rückmeldevariable wird nicht angeboten. Abweichende Namen einer bereits verknüpften Hue-/WLED-Instanz sind ein separater Prüfhinweis, kein übernehmbarer Vorschlag.
- KNX, Variablen und Insight-Traces haben getrennte Kontingente. Der Haus-Export enthält maximal 220 KNX-, 220 Variablen- und 60 Trace-Zeilen. Die Analyse nutzt je bis zu 1200 KNX- und Variablenereignisse aus der letzten Stunde (begrenzte Journalsuche), Trace maximal 100 der letzten 15 Minuten. Raumexport filtert vor den getrennten Kontingenten. Ältere Insight-Traces werden nicht neu importiert. Die 24h-Statistik zählt nach Ereigniszeit; beim Versionswechsel wird sie aus dem vorhandenen Journal neu aufgebaut. Regelmäßige Telegrammsequenzen werden auch bei größeren Unterbrechungen erkannt. Alle Werte bleiben best effort, keine vollständige Busstatistik.

## Build 9 – Überwachung der Variablenaufzeichnung

Bei jedem Diagnoselauf werden die tatsächlichen VM_UPDATE-Registrierungen der Instanz mit den benötigten Katalogvariablen abgeglichen. Der Button **Variablenbeobachtung neu verbinden** registriert ausschließlich die passiven Nachrichtenfilter erneut. Es werden keine Geräteaktionen oder KNX-Lesetelegramme ausgelöst. Die Diagnose zeigt Soll-/Ist-Registrierungen, letzten Nachrichteneingang, letzten Journaleintrag und neuere Variablen-Metadaten an. Wenn die Aufzeichnung nachweislich zurückliegt, wird die Schaltbefehls-/Statuskorrelation ausgesetzt, statt alte Ereignisse als Rückmeldefehler zu melden. Die Metadaten selbst werden nicht als empfangene Schalttelegramme ausgegeben. Die Zeitwerte und Stichproben sind best effort.

## Build 10 – KNX-Quellenaktualität und gleichzeitige Rückmeldung

Die Diagnose weist den letzten rohen und akzeptierten Logger-Zeitstempel, Dateistand, Dateigröße, Leseposition, Restbytes sowie unvollständige oder überlange Zeilen aus. Eine normale unvollständige Zeile wird beim nächsten Lauf erneut gelesen; eine überlange Zeile wird mit explizitem Gap bis zum Zeilenende übersprungen. Die Aktualität des KNX-Exports wird separat von Variablenbeobachtung und Trace geprüft. Ein neuer Variablenzeitstempel einer KNX-Instanz ist kein Beweis für einen empfangenen Busframe. Die zuletzt registrierte passende Statusaktualisierung innerhalb 200 ms vor der Befehlsvariable kann bei weiterhin passendem Iststatus als zeitlich kompatibel gelten, nicht als Kausalitätsnachweis. Die Auswertung bleibt passiv.

## Build 11 – KNX-Filterdiagnose und Schutz vorhandener Rückmeldungen

Der zuletzt nichtleere Logger-Leselauf weist die Anzahl akzeptierter und abgelehnter Zeilen getrennt aus, inklusive fehlender oder ungültiger GA, ungültiger Zeitstempel und Adressen außerhalb des Filters. Nur begrenzte Adress-/Formatzähler, keine fremden Telegrammwerte. Gültige dreistufige Gruppenadressen werden von Leerzeichen und führenden Nullen bereinigt; andere Darstellungen werden nicht geraten. Eine bereits getrennt zugewiesene Statusvariable wird nicht durch einen bloßen Namensvorschlag ersetzt; manuelle Zuordnung in EDIT bleibt möglich.

## Build 12 – Traffic Logger Zeilenlimit

KNXDeviceTools Traffic Logger schreibt bei erreichtem `MaxLinesPerFile` Systemzeilen mit `type: system` und `event: max_lines_reached`. Diese zählen weder als Telegramm noch als fehlende GA. Die Hausdiagnose erkennt den Stopp anhand der Systemmeldung, zeigt das konfigurierte Limit und markiert die Datenlücke. Der Zustand bleibt über leere Leseläufe erhalten und endet bei einem neuen Logdateinamen oder dem nächsten gültigen Telegramm (auch außerhalb des Lichtfilters). Andere Systemmeldungen werden getrennt und ohne beliebige Nutzdaten gezählt. Der Logger wird nicht automatisch umkonfiguriert oder rotiert. Das Limit im KNX Traffic Logger passend zum tatsächlichen Tagesverkehr und Speicherplatz einstellen; ggf. die Rotation im Logger manuell auslösen. Fehlende Telegramme können nicht rekonstruiert werden.


## Build 13 – Alexa: Live-Diagnose und Archiv
- Alexa liest freigegebene, frische Hausdiagnose-Zusammenfassungen für denselben PROD RoomsCatalog; Prüfhinweise, KNX-Logger-Limit, Beobachtungslücken, Registrierung und Lichtanalyse bleiben ausdrücklich passiv.
- Unabhängig bestätigte Licht-Rückmeldungen aus `lighting.statusFeedbackId` bzw. `brightnessFeedbackId` haben Vorrang bei Leseabfragen (Boolean bzw. numerisches Feedback). Bestehende Schreibrollen werden nicht umgebogen.
- Die optionale IPSAdaptiveHeating-Instanz liefert ihren aktuellen `DiagnosticReport` (Schema 1, WriteEnabled=false). Alexa verwendet nur ausgewählte Diagnosekennzahlen; keine neue Gerätedatenbank, keine Regler-/KNX-/Modbus-Aktion. Bei fehlendem, mehrdeutigem oder älter als 90 Minuten erhaltenem Bericht wird keine aktuelle Aussage behauptet.
- Eindeutige historische Raumtemperaturfragen verwenden ausschließlich Raum-Istwerte aus PROD, keine Kollektor-/Boiler-/Gerätesensoren. Kalendermonate und ASR-Varianten werden vor einer Live-Auswertung erkannt.
- Für „Wie lange war das Licht im Wohnzimmer gestern eingeschaltet?“ wird die Vereinigungsdauer der archivierten, freigegebenen Licht-Rückmeldungen berechnet. Gleichzeitige Lampen zählen nur einmal. Schalthäufigkeit meint OFF→ON des Raums (mindestens eine Lampe); unvollständiges Archiv erlaubt keine exakte Anzahl. Die direkte Folgefrage „Wie oft wurde es heute eingeschaltet?“ verwendet denselben Raum nur im gültigen Echo-Sitzungskontext.
- Netzausfallfragen verwenden ausschließlich die veröffentlichte IPSUSV-Rückmeldung UtilityFail; fehlende Archivierung wird erklärt, niemals automatisch aktiviert. Akkubetrieb ist nicht ohne weiteres ein Netzausfall.

## Build 14 – Beobachtung vorgeschlagener Rückmeldevariablen

Die vorhandenen Status-Zuordnungsvorschläge werden passiv angereichert: verfügbare Variablenwerte mit Aktualisierungszeit, Gruppenadressen des Kandidaten, welche davon zum bestehenden Filter gehören, sowie das jüngste passende Schreib-/Antworttelegramm der begrenzten KNX-Stichprobe. Reine Lesetelegramme zählen nicht als Statusbeleg. Keine Erweiterung der Journal-Filter oder VM_UPDATE-Abonnements; keine eigenständige Lampenliste, keine Übernahme nach EDIT/PROD. Eine passende Namens- und GA-Beobachtung ist kein Beweis des physikalischen Zusammenhangs. Auswahl und Freigabe weiterhin im RoomsCatalog-Konfigurator.
