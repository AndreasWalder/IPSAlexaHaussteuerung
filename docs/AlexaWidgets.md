# Alexa Widgets – gemeinsamer Stand mit Build 47 (Build 48, Pilot)

Jalousien, Licht und Hausmusik als drei getrennte, installierbare APL-Medium-Widgets für den vorhandenen Custom Skill. Hauptziel: Echo Show 15 Wand; Show 10 und 8 nutzen dieselben responsiven Dokumente. Amazon entscheidet auf dem Gerät, ob das Widget persistent, im Panel oder als Schnellzugriff erscheint. Alexa+ und die konkrete Firmware müssen auf den eigenen Geräten geprüft werden.

## 1. IP-Symcon

1. Modulbibliothek IPSAlexaHaussteuerung aktualisieren, die Hauptinstanz öffnen und **Übernehmen** wählen. Das markierte Action-Skriptsegment wird mit vorhandenem verifiziertem (max. 5) Backup eingefügt und die vorhandene Navigation / Hausmusik bleibt erhalten. Bei einem individuell abweichenden Anker erscheint eine Meldung `AlexaWidgets`; Original nicht manuell überschreiben.
2. Unter **Alexa Widgets – Konfigurator** den Schalter Widget-System aktivieren, Skill-ID und LWA Skill-Client-ID/-Secret eintragen (Alexa Developer Console → Tools → Permissions, unten Alexa Client Id und Alexa Client Secret). Nicht in GitHub/Chat kopieren! Diese Daten bleiben lokal in Symcon.
3. Schaltbefehle vorerst deaktiviert lassen; Jalousien-/Licht-/Hausmusik-Typen aktivieren. Übernehmen.
4. Für jede Etage OG, EG, KG bzw. Ganzes Haus im Widget-Konfigurator die gewünschte bereits bestätigte PROD-Sprachregel auswählen. Bei Bedarf vorher unter „Szenen und eigene Alexa-Befehle“ passende Regeln erstellen, prüfen und EDIT → PROD veröffentlichen; vorhandene Gruppenbefehle/Skripte mit den KNX/Hue/WLED-Schutzlogiken verwenden (Bad/Dusche und Hue-Netzversorgung beachten). Keine automatische Gruppen-Schaltung, keine KI und keine unbestätigten Geräteaktionen. Ohne Zuordnung bleiben die Tasten gesperrt.
5. Nachdem das Widget auf einem Echo installiert ist, dort ↻ antippen. Im Modul die Konfiguration neu öffnen. Das bekannte Echo anhand Zeitpunkt/Fingerprint auswählen, z. B. „Show 15 Wand“ nennen und einzeln freigeben. Alle anderen Echos bleiben gesperrt. Wiederhole einzeln für Show 10 und 8. Widget-Aktualisierung anklicken bzw. Timer abwarten. Erst danach Schaltfreigabe einschalten und übernehmen.

### Hausmodus Tag/Nacht und Beschattung (Jalousien 1.2)

Die zentrale **IPSHouseMode** aus Build 47 ist die maßgebliche Datenquelle. Sobald sie existiert, liest das Widget automatisch deren bestätigte, stabile und aktuelle Betriebsart. Bei unbekannter, deaktivierter, mehrfach vorhandener oder veralteter zentraler Instanz zeigt es unbekannt an und verwendet keine Alt-Variable. Unter Jalousien → Hausmodus die beiden bestätigten PROD-Sprachregeln auswählen, die auf die zentrale Instanz (z. B. Nacht-Variable mit false/true) umgestellt wurden. Ohne bestätigte Zuordnung bleiben die Tasten gesperrt. Keine automatische neue Schaltlogik und keine Änderung bestehender Alexa-Regeln. Nur ohne IPSHouseMode kann alternativ die frühere Rückmeldevariable mit typisierten JSON-Werten verwendet werden.

**Mit IPSJalousieSteuerung:** Im Jalousie-Panel unter „IPSJalousieSteuerung“ die neue Instanz auswählen. Das Widget verwendet dann die separaten Positionsrückmeldungen aus deren aktuellem PROD-Bericht und den Tag/Nacht-Modus unabhängig davon direkt von IPSHouseMode. Bei fehlendem, veraltetem oder fremdem Katalogbericht bleiben die Positionswerte unbekannt; kein stiller Rückfall auf die bisherigen Positionsvariablen. Für die Steuerbefehle weiterhin explizit bestätigte PROD-Regeln mit den neuen Aktionsvariablen zuordnen. Der Modus wird ausschließlich über die zentrale Instanz geschaltet, nicht durch das Jalousiemodul.

Pro Etage und Gesamtgruppe stehen Auf, Zu und Beschatten (☀) unabhängig zur Verfügung. Beschatten benötigt eine eigene bestätigte PROD-Regel; niemals automatisch die Auf-Regel oder einen pauschalen Positionswert verwenden. Ohne Zuordnung bleibt die Taste gesperrt.

Jalousien-APL verwendet Version 1.2.0, dasselbe Paket `IAHJalousien` und denselben Data-Store-Key. Im bestehenden Widget in der Amazon-Konsole das neue `documents/document.json` importieren, speichern und zur Vorschau bzw. auf dem Show 15 erneut testen. Das Layout ist für die schmalen WIDGET_M-Viewports dimensioniert.

## 2. Amazon – einmaliger Einbau

Im gewohnten Custom Skill (nicht Alexa Smart Home Skill):

- Build → Interfaces: **Alexa Presentation Language**, **Data Store Packages**, **Data Store** aktivieren. Alexa Extensions → **Data Store** auswählen (`alexaext:datastore:10`). Speichern, Modell bauen.
- Multimodal Responses → Widget → Create Widget → Upload. Die Dateien stehen unter `integrations/alexa-widgets/skill-package/dataStorePackages/`. Jeweils die `documents/document.json` hochladen und **exakt** als `IAHJalousien`, `IAHLicht`, `IAHHausmusik` speichern.
- Im Manifest-Editor die jeweilige `manifest.json` übernehmen. Der vom Editor erzeugte Default-Datensatz ist leer; `datasources/default.json` und `presentations/default.tpl` sind für den ASK CLI Export enthalten. Die Icons/Vorschau-URIs sind Amazons Entwicklungsplatzhalter; bei einer öffentlichen Veröffentlichung eigene passende Bilder hinterlegen. Amazon listet für die Widget-Metadaten `de-DE`; ein zusätzlicher eigener de-AT-Eintrag ist in der Widget-Referenz nicht dokumentiert.
- Alternativ vorhandenes Skill-Paket mit ASK CLI exportieren (Development), nur die drei Ordner aus `dataStorePackages` hinein kopieren und sorgfältig zusammenführen. **Kein komplettes vorhandenes skill.json oder Interaktionsmodell ersetzen!** Die drei Interfaces im bestehenden Manifest hinzufügen bzw. in der Console aktivieren; mit ASK CLI deployen, wenn die vorhandenen Einstellungen geprüft sind.
- Amazon: [Widget-Test](https://developer.amazon.com/en-US/docs/alexa/alexa-presentation-language/test-widget.html), [Widget-Erstellung](https://developer.amazon.com/en-US/docs/alexa/alexa-presentation-language/create-and-manage-widgets.html). Im Editor zunächst Preview, danach die angebotene Testinstallation auf demselben Amazon-Entwicklerkonto auf dem jeweiligen echten Echo verwenden. Normale öffentliche Galerie benötigt ggf. Veröffentlichung/Zertifizierung. Ob Alexa+ diese Test-Widgets auf der Firmware tatsächlich zulässt ist erst nach Gerätetest geklärt.

## 3. Funktionen und Grenzen

- Read-only Start: Licht Anzahl eingeschalteter **eindeutiger expliziter** Rückmeldevariablen, Jalousien Durchschnitt aus tatsächlichen Positionsrückmeldungen. Keine Interpretation von Fahrbefehlen als Status. Fehlende/inkonsistente Rückmeldungen sind unbekannt. Die Prozentrichtung wird nicht als offen/geschlossen gedeutet. Read-only Status ist keine Geräte-Freigabe.
- Statusänderungen werden über die registrierten VM_UPDATE-Nachrichten entprellt; 15-s-Timer als Fallback und für Musik, unveränderte Daten höchstens alle 5 min als Heartbeat. Die UI zeigt den letzten Datenstand; HTTP 200 zählt nur bei expliziter SUCCESS-Zustellung. Exponentielle Wiederholung bei Fehlern, keine Offline-Queue mit alten Werten.
- Daten werden ausschließlich an explizit freigegebene Geräte via EU Data Store REST API gesendet. LWA-Scope `alexa::datastore`. Die vorhandene Alexa-Gateway-Authentifizierung ist Voraussetzung; der zusätzliche Check prüft Skill-/Geräte-/Nutzerbindung, Zeitstempel und bei Actions Request-Replay, Freigaben und Regelrevision. Kein neuer öffentlicher Webhook. Gerätewechsel erfordert neue Freigabe. Bei Freigabeentzug werden keine neuen Daten oder Aktionen zugelassen; alte Anzeige bleibt möglicherweise lokal auf dem Echo, bis das Widget entfernt wird. Bei Deaktivierung bleibt ebenfalls ggf. ein alter Datenstand sichtbar; die Server-Aktionen sind gesperrt.
- Licht/Jalousie führen nur exakt die lokal ausgewählte PROD-Regel aus; geänderte Regeln machen alte Buttons ungültig. Konfigurationsprüfung und Rechte entsprechen der bestehenden Sprachregel-Engine (keine neuen freien IDs). Der Status ist immer gelesene Rückmeldung, nicht Befehlsannahme. Die vorliegende Wohnungsschutzlogik muss im verwendeten Skript erhalten bleiben.
- Hausmusik: Titel/Interpret/Wiedergabestatus je Echo, vorheriger/nächster Titel, Play/Pause und Bibliothek öffnen. Benutzt die vorhandene Hausmusik-Warteschlange und den normalen Alexa AudioPlayer- bzw. APL-Skill-Pfad (STANDARD-Event); kann den Skill kurz öffnen. Keine beliebige Musik-App-Fernsteuerung, kein YouTube, keine Video-Wiedergabe im Widget. Cover/Seek/Lautstärke nicht Teil dieses Piloten.
- Amazon-Pakete werden nicht durch ein Symcon-Update hochgeladen. Die tatsächliche Amazon-Skill-Konfiguration und eine Alexa+ Geräteprüfung stehen noch aus.

## 4. Abnahme

Auf dem 15 beginnen: Widget installierbar, ↻ erzeugt ein wartendes Echo, keine Werte vor Freigabe, Status nach Freigabe, manuelles KNX-Licht sichtbar, Datenstand sichtbar, falsche/alte Schaltregel gesperrt, danach genau eine sichere Gruppenregel prüfen. Musik aus bestehender Hausmusik starten, Titelstatus anzeigen, Play/Pause und Weiter/Zurück am selben Echo testen. Auf 10/8 wiederholen. Keine Live-Geräteaktionen während Installation/Update/Datenabgleich.

Quellen: [APL Data Store](https://developer.amazon.com/en-US/docs/alexa/alexa-presentation-language/apl-ext-data-store-extension.html), [Data Store REST](https://developer.amazon.com/en-US/docs/alexa/alexa-presentation-language/data-store-rest-api-reference.html), [Package-Referenz](https://developer.amazon.com/en-US/docs/alexa/alexa-presentation-language/apl-package-reference.html), [SendEvent](https://developer.amazon.com/en-US/docs/alexa/alexa-presentation-language/apl-send-event-command.html).

## Build 51 – Jalousien Widget 1.3.0

Tag/Nacht erhalten sichtbare Sonnen-/Mondsymbole; die dritte Taste bleibt Beschattung, auf breiteren Viewports zusätzlich beschriftet. Paket `IAHJalousien`, bestehender Data-Store-Key und Event-/Hash-Validierung bleiben kompatibel. Die bestehende Freigabe über separate bestätigte PROD-Regeln (Auf, Zu, Beschatten und zentraler Hausmodus) wird nicht automatisch geändert. Bitte das neue `documents/document.json` und Manifest im bestehenden Widget aktualisieren und Echo Show 15 zuerst testen. Kein automatischer Amazon-Upload.

## Build 52 – Anmeldung und Diagnose

- Neue Paketversionen: `IAHJalousien` 1.4.0, `IAHLicht` 1.1.0, `IAHHausmusik` 1.1.0. Der ↻-Button verwendet nun `SendEvent` mit `interactionMode: STANDARD` für den Befehl `pair`. Der Skill kann dadurch kurz geöffnet werden und nach einer tatsächlich vorhandenen Session die Anmeldung bestätigen. Alte `refresh`-Ereignisse und Lifecycle-Callbacks bleiben kompatibel; es wird niemals eine Session-ID erzeugt. Die übrigen Bedienelemente bleiben unverändert.
- Nach Update von Symcon und Übernehmen kontrollieren, ob `widget_patch_updated` in Meldungen → AlexaWidgets erscheint. Ein individuell veränderter markierter Block wird nicht überschrieben (`widget_patch_custom_block_preserved`). Neue Dokumente und Manifeste manuell in der Alexa Developer Console aktualisieren und die neue Widget-Version auf dem Show installieren. Keine Zugangsdaten veröffentlichen.
- In **Alexa Widgets – Konfigurator** Zugangsdaten testen (LWA, ohne Geräteaktion). Auf dem tatsächlichen Show 15 den ↻-Button drücken. Unter **Bekannte Echos** und **Widget-Diagnose** nachsehen, ggf. „Echo- und Diagnoseliste neu laden“. `registered_pending` bedeutet: Gerät angekommen, jetzt Namen vergeben und ausschließlich dieses Gerät freigeben. `delivery_success` bestätigt die explizite Data-Store-Zustellung, nicht eine KNX-Aktion.
- Falls Alexa weiterhin „ungültige Session-ID“ sagt: zuerst normalen Skill-Aufruf testen, dann ↻. `gateway_action_ingress session=yes/no` in Symcon-Meldungen zeigt, ob die Anfrage das Action-Skript erreicht. `request_received` zeigt Eingang in der Widget-Instanz; `gateway_action_route_missing` kennzeichnet ein Routingproblem zwischen Action-Skript und Instanz. Ohne Eingangsmarker kann unser Modul die Anfrage nicht beurteilen – insbesondere kann ein vorgelagertes Gateway sie bereits abweisen. Diese Meldung allein beweist weder einen Fehler in der Session-Verwaltung noch einen erfolgreichen Fix. Keine künstliche Session-ID und keine Umgehung der Alexa-Prüfung.
- Diagnose erfasst Ablehnungsgründe, Registrierungen, Freigaben, API/HTTP-/cURL-Fehler, Session vorhanden ja/nein und kurze Echo-Fingerprints. Die letzten 200 Ereignisse (Wiederholungen zusammengefasst) stehen im Konfigurator und in der String-Variable `Alexa Widgets – Diagnose JSON`; zusätzlich unter Hausdiagnose (passiv). Keine rohen Session-, Nutzer- oder Geräte-IDs, keine Zugangstokens oder Secrets in diesem Bericht. Keine neuen Schaltaktionen durch die Diagnose. Fehler, die vor dem Action-Skript entstehen, sind nur anhand eines fehlenden Eingangs bzw. über das Gateway nachweisbar.
- **Modul-Zuordnungen automatisch vorbereiten** zuerst bei deaktivierter Widget-Schaltfreigabe und übernommenen Einstellungen verwenden. Es werden nur leere Jalousie-/Tag-Nacht-Felder mit der eindeutigen IPSJalousieSteuerung (oder explizit ausgewählter Instanz) bzw. eindeutigen IPSHouseMode-Instanz belegt. Bestehende PROD-Sprachregeln bleiben unverändert und können weiter verwendet werden. Die Bereitschaftsliste zeigt, warum ein Feld gesperrt bleibt. Direkte Aktionen erfordern die Modulfreigaben, aktuelle Katalog-/Rückmeldedaten, sichere bestätigte Zuordnungen, gültigen Aktionshash, Echo-Freigabe und separate Widget-Schaltfreigabe. Tag/Nacht wird ausschließlich über die zentrale Instanz geschaltet; keine neue Parallelsteuerung. Die Module prüfen ihre Schutzlogik beim tatsächlichen Auftrag nochmals. Keine automatische Übernahme von KNX-Aktoren, keine Aktorbewegung bei Vorbereitung, keine Änderung von PROD.

 
## Build 54 – Patami 3.7 Widget-Gateway (beide Updates erforderlich)

Das LWA-Testergebnis HTTP 200 prüft nur die ausgehende Token-Verbindung. Eine leere Echo-Liste ohne Eingangsereignisse kann entstehen, wenn der Alexa-WebHook Sitzungen für Widget-Ereignisse voraussetzt. Patami 3.7 trennt signaturgeprüfte Widget-Lifecycle-/UserEvents von Sprach- und Audioanfragen. Sessionlose Ereignisse werden ohne erfundene Session-ID verarbeitet. Die Haussteuerung akzeptiert nur den lokal konfigurierten, vom Gateway verifizierten und der richtigen Haussteuerungsinstanz zugeordneten Action-Skriptpfad. Andere Pfade werden ohne Aktion abgelehnt.

1. Patami 3.7 und IPSAlexaHaussteuerung Build 54 aktualisieren. In der Haussteuerung Übernehmen, damit der bekannte Build-52/53-Action-Block nach Backup automatisch aktualisiert wird. Bei individueller Änderung bleibt der Block erhalten; Meldungen prüfen.
2. In der **Alexa WebHook I/O-Instanz** (Patami) unter **Alexa – optionale Erweiterungen** den **Haus-Widget-Ereignis-Intent** auf den bereits vorhandenen Skript-Intent (z. B. GetHaus) setzen, der zum selben WebHook gehört und das modulverwaltete Action-Skript der Haussteuerung ausführt. Keine neue Sprachregel oder zweite Skill-ID anlegen. Skill-ID und erlaubter Alexa-Nutzer müssen im Gateway korrekt konfiguriert sein; die Signaturprüfung bleibt für Widget-Anfragen zwingend. Übernehmen.
3. In der Haussteuerung Widget-Schaltfreigabe zunächst ausschalten, Widget-System und Jalousien aktiv lassen. Zugangsdaten unverändert lassen, wenn der LWA-Test erfolgreich ist. Paket Jalousien 1.4.0 weiterverwenden; kein erneuter Dokumentimport nur für Build 54 erforderlich.
4. Install/Send to Device in Amazon erneut probieren, auf dem tatsächlichen Echo ↻ antippen. Gateway-Diagnose in Patami und AlexaWidgets-Meldungen prüfen: `gateway_action_owner_verified`, `gateway_action_ingress session=yes/no`, `request_received`, `registered_pending`. Echo-Liste neu laden, das Gerät benennen und einzeln freigeben. Erst nach überprüfter Statuszustellung die gewünschten bestätigten Zuordnungen und Schaltfreigaben aktivieren.
5. Ohne Ankunft am Gateway: Amazon-Endpoint und Test-/Installationskontext kontrollieren. Bei Gateway-Fehler: Diagnose mit Fehlercode, Ereignistyp und Session vorhanden ja/nein kopieren. `gateway_widget_provenance_missing` weist auf fehlenden neuen Vertrauenspfad hin, `gateway_action_route_missing` auf eine falsche lokale Skriptzuordnung. Das Feld `patamiWidgetApiAvailable` ist nur ein Hinweis auf die installierte API, kein Nachweis einer aktiven Route. Keine Schlüssel, Nutzungs- oder Geräte-IDs kopieren.

Keine Geräteaktionen durch Installation, Diagnose oder Anmeldung. Die tatsächliche Amazon-/Echo-Kompatibilität muss auf Show 15/10/8 geprüft werden.

## Jalousien-Widget 1.5.0 (Build 57)

- Keller entfällt im Jalousien-Widget und in dessen Zuordnungsformular; alte Keller-Tasten sind serverseitig gesperrt. Licht-Keller bleibt unverändert. Alte Widget-Versionen behalten die ursprünglichen Positionsindizes, damit keine falsche Etagenaktion möglich ist.
- Obergeschoss/Erdgeschoss: Etagenname antippen → Räume, Raumpfeil → Einzeljalousien. Zurück und Seitenwechsel erfolgen lokal (je drei Zeilen), ohne eine Alexa-Sitzung zu starten. Tag/Nacht und Ganzes Haus bleiben auf der Startseite.
- Raum-/Geräteliste stammt aus dem aktuellen PROD-RoomsCatalog. Bei ausgewählter IPSJalousieSteuerung werden nur aktuelle separate Positionsrückmeldungen gelesen. Kein Rückgriff auf alte Positionsbefehle.
- Neue Option „Räume und einzelne Jalousien über IPSJalousieSteuerung steuern“ ist standardmäßig aus. Nach Auswahl der Instanz und geprüfter Migration kann sie zusammen mit der bestehenden Widget-Schaltfreigabe aktiviert werden. Auf, Zu und Beschatten nutzen ausschließlich geprüfte aktuelle Modulaufträge (ROOM / DEVICE); kein direkter Alt-Aktorzugriff, kein Umgehen von Wind-/Tür-/Sperrschutz. Nicht unterstützte Beschattung bleibt gesperrt.
- Patami 3.7 Build 5 genügt: Detailaktionen nutzen denselben signierten Floor/Action/Hash-Rahmen. Der Hash bindet genau Raum/Gerät, Aktion, Controller und aktuelle Katalog-/Konfigurationsversion. Der Empfänger rekonstruiert den Auftrag erneut und der Controller prüft ihn beim Schreiben.
- Update auf Symcon: IPSAlexaHaussteuerung aktualisieren, Widget-Instanz konfigurieren, Status aktualisieren. In der Alexa Developer Console das vorhandene IAHJalousien-Widget auf 1.5.0 aktualisieren (Dokument und Package-Version); Install/Send to Device auf dem Show 15 prüfen. Die grafische APL-Vorschau und die reale Bedienung müssen am Echo geprüft werden.


## Jalousien-Widget 1.6.0 (gemeinsamer Build 58, Patami 3.7 Build 6)

Build 58 führt den parallel veröffentlichten Build 57 (Lichteditor) mit der Jalousien-Widget-Erweiterung zusammen.

- Auf, Zu, Beschatten, Mitte, Lüften und Stop auf Etage, Raum und Einzeljalousie. Alte Indizes 0–2 bleiben erhalten; neu 3–5. Aktualisiere Patami zuerst: Nur bei verfügbarer neuer Gateway-API werden die zusätzlichen Tasten serverseitig freigegeben.
- Mitte fährt standardmäßig 50 %, Lüften 20 % des bestätigten Wegs von Auf nach Zu. Pro Jalousie können abweichende absolute KNX-Positionen im Modul eingetragen werden (-1 = Standard); geänderte Zuordnungen erfordern erneute Prüfung. Keine erfundene Lamellenstellung. Stop nutzt nur den geprüften Schritt/Stop-Kanal, ersetzt betroffene wartende Fahrbefehle und wird priorisiert; keine Not-Aus-Funktion.
- In der Haussteuerung → Alexa Widgets → Jalousien: Darstellung Automatisch / Kompakt / Normal / Groß. Bei Bekannte Echos einen Echo auswählen und seine Darstellung speichern oder Wie Standard wählen. Je nach tatsächlichem Viewport und Einstellung erscheinen bis zu drei, zwei bzw. eine Zeile pro Seite. Alle Aktionen und Seiten bleiben erreichbar. Amazon bestimmt die äußere Kachelgröße; das Paket verwendet weiterhin den unterstützten Zieltyp WIDGET_M.
- Nach beiden Modulupdates Schaltfreigabe zunächst deaktivieren, neue Modul-Zuordnungen vorbereiten und einzeln prüfen; bestehende Zuordnungen bleiben erhalten. Widget-Dokument und Package-Version 1.6.0 in der Alexa Developer Console aktualisieren. Auf Show 15/10/8 visuell prüfen; bei der Installation, Diagnose und Layoutwahl wird kein KNX-Aktor angesteuert.

## Jalousien 1.7.0 · Build 87

Im bestehenden Widget IAHJalousien das Dokument documents/document.json ersetzen und die Widget-Version auf 1.7.0 setzen. Das Widget auf die verwendeten Echos übertragen. Der Symcon-Data-Store und die Freigaben bleiben unverändert.

Beim Öffnen eines Raums wird dessen Ziel vor dem Wechsel auf die erste Geräteseite gelesen. Zurück führt zur bisherigen Raumseite. Zum Prüfen EG öffnen, zu Küche blättern und den Namen oder Pfeil antippen. Auf den Geräteseiten müssen Küche Fenster, Küche West links und Küche West rechts erscheinen. Für diese Prüfung ist kein Fahrbefehl nötig.

## Jalousien 1.8.0 · Build 88

Die Startseite öffnet Erdgeschoss, Obergeschoss, Ganzes Haus und Szene. Tag und Nacht bleiben darunter verfügbar. Nur die Tasten in der jeweiligen Ansicht erteilen Fahrbefehle.

Unter Jalousie- und Beschattungssteuerung → Zentrale Jalousien-Szenen pro gewünschter Jalousie eine Zeile hinzufügen. Den gleichen Szenennamen exakt wiederholen und jeweils die Jalousie auswählen. Auch gemischte Etagen sind möglich. Eine Szene ist eine Gruppe mit gemeinsamem Befehl. Mit Beschatten, Mitte oder Lüften gelten die hinterlegten Werte der einzelnen Jalousien. Die Wintergarten-Tür gehört ausschließlich nach expliziter Auswahl zu einer eigenen Szene. Die Standardgruppen lassen sie immer aus. Schutzprüfungen bleiben aktiv. Eine ungültige oder doppelte Zeile sperrt die zentralen Szenen bis zur Korrektur. Vor der ersten Fahrt die Mitglieder prüfen.

Nach Übernehmen jede gewünschte Variable „Szene · Name“ aus der Jalousiesteuerung im WebFront verlinken. Eine Änderung der Mitglieder erhält den Link. Nach Umbenennen die neue Variable verlinken. Die Alexa-Jalousievisualisierung ergänzt diese Gruppen bei den Szenen mit Auf und Zu. Bestehende Katalog-Szenen bleiben erhalten, daher eindeutige Namen verwenden.

Das vorhandene IAHJalousien-Widget auf Version 1.8.0 bringen und das APL-Dokument ersetzen. Die Widget-Detailsteuerung und den Jalousiecontroller in der Alexa-Instanz verwenden. Daten synchronisieren und das Widget an die Echos senden. Kein neues Patami-Protokoll. Die vorherige Widgetversion benötigt weiterhin die Aktualisierung des APL-Dokuments.

## Jalousien 1.9.0 · Build 89

Unter „Zentrale Jalousien-Szenen“ wird jede Szene einmal angelegt. In der Zeile „Jalousien und Ziele“ werden die gewünschten Geräte hinzugefügt. Jede Jalousie kann in jeder Szene ein anderes Ziel haben. Ein leerer Entwurf bleibt ohne Bedienvariable.

„Offen“, „Geschlossen“, „Beschattung“, „Mitte“ und „Lüften“ verwenden die zugehörigen Gerätevorgaben. „Eigene Werte“ verwendet nur die Prozentfelder derselben Zeile. Lamelle -1 überspringt den Lamellenbefehl. 0 sendet ausdrücklich 0 %. Position wird zuerst angefahren, die Lamelle erst nach neuer Positionsrückmeldung. Für Rollläden ohne Lamelle -1 wählen. Wiederverwendbare Profile vor der Zuordnung speichern und das Formular neu öffnen.

Im Widget 1.9.0 und im WebFront „Ausführen“ oder „Stopp“ verwenden. Die vorhandene Alexa-Jalousieansicht öffnet für neue Szenen beim Antippen von Auf oder Zu erst ein Menü mit Ausführen und Stopp. Die bisherigen Gruppen aus Build 88 behalten ihre gemeinsamen Befehle. Die Wintergarten-Tür wird nur durch eine eigene Zuordnungszeile in eine Szene aufgenommen. Geänderte Ziele erfordern eine aktuelle Anzeige.

## Build 90 – Automatische Rückkehr zur Startseite

In IPSAlexaHaussteuerung unter „Alexa Widgets – Konfigurator“ → „Jalousien“ die Sekunden bis zur Rückkehr einstellen. 60 Sekunden sind voreingestellt. 0 deaktiviert die Rückkehr, maximal sind 3600 Sekunden möglich. Nach Übernehmen „Status jetzt aktualisieren“ wählen. Das Paket IAHJalousien 1.10.0 einmalig auf den Echos aktualisieren.

Die Dauer gilt zentral für das Jalousie-Widget. Jedes Echo misst die Zeit seit der letzten Bedienung unabhängig. Statusmeldungen verlängern die Zeit nicht. Die Kachel zeigt anschließend wieder Erdgeschoss, Obergeschoss, Ganzes Haus und Szene. Laufende Fahrten bleiben unverändert. Bei pausierter Anzeige kann die Rückkehr erst nach dem Aufwecken sichtbar werden. Licht, Allgemein und Hausmusik haben keine internen Unterseiten. Die Einstellung schließt keine externen Seiten oder Skills.
