# Build 47 – zentrale Hausbetriebsart

Eine Instanz **IPSHouseMode / Hausbetriebsart Tag/Nacht** anlegen. Die aus dem Screenshot stammenden Zuordnungen sind vorausgefüllt:

| Betriebsart | Nacht/Tag #18303 / GA 5/0/3 | Tag/Nacht #45510 / GA 5/0/2 |
|---|---|---|
| Tag | false | true |
| Nacht | true | false |

Zuerst nur beobachten. Die native KNX-Rückmeldung wird zweimal auf Konsistenz geprüft; beide gleich, nicht initialisiert oder fehlend bedeutet unbekannt. Das Modul schreibt beim Anlegen, Übernehmen, Neustart oder Beobachten keine KNX-Werte. Die adaptive Lichtsteuerung nutzt die zentrale Betriebsart, wenn diese existiert; bei unklarer Betriebsart keine neuen Automatikvorschläge. Ohne Instanz bleibt das bisherige Zeitprofil erhalten. Die Zeitfenster Morgen/Tag/Abend dienen ausschließlich der Szenenauswahl innerhalb des bestätigten Tags, nicht dem Wechsel der Hausbetriebsart.

## Umstieg
1. Vorsorge: Symcon-Sicherung, bestehende Skripte und Ereignisse prüfen. Die Kandidaten #49365, #44605, #23685 und #38135 nicht blind löschen. Der Konfigurator zeigt die Skripte und direkt zugeordneten Variablenereignisse. Externe Zeitereignisse und Alexa-Skripte separat prüfen – keine vollständige statische Aufrufanalyse.
2. Bestehende konkurrierende Schreiber / Rückkopplungen deaktivieren; die gewollten Folgefunktionen prüfen. Erst dann „Alt-Steuerung geprüft“ und „KNX-Schreiben“ einschalten. Das Modul benutzt die native Variablenaktion; bei CustomAction, falscher GA, fehlender Aktion oder unpassendem Typ verweigert es den Befehl. Beim alten EIS ohne auslesbare GA wird ausschließlich die explizit dokumentierte Instanz #38400 / #45510 nach Bestätigung zugelassen, keine beliebige EIS-Variable.
3. Tag/Nacht per Instanz anfordern, ETS-Monitor und beide Rückmeldungen prüfen. Beim Wechsel wird zuerst das bisherige Flag gelöscht, dann das neue gesetzt. Schon passende Werte werden nicht erneut gesendet. Teilfehler oder Timeout werden gemeldet, keine stillen Wiederholungen. Bestätigung bedeutet lokale KNX-Variablenwerte, kein unabhängiger physischer Nachweis.
4. Bestehende Alexa-Sprachregeln (z. B. „Gute Nacht“, „Guten Morgen“) oder Alexa-Smart-Home-Zuordnung auf die neue aktionsfähige Variable **Nacht** umstellen: true=Nacht, false=Tag. Alternativ IHM_SetMode($instance, "night"/"day") aus einem autorisierten Symcon-Skript. Keine automatische Änderung der produktiven Alexa-Regeln. „Ist Tag oder Nacht?“ ist eine neue lesende Diagnosefrage.
5. Eigene Regeln optional in der zentralen Liste konfigurieren: Tag/Nacht, Variable mit nativer Aktion + JSON-Wert oder Skript. Nur bei stabil erkanntem Wechsel, nicht initial beim Start. Standardmäßig aus; pro Ziel und Wechsel höchstens eine Anforderung. Vor Aktivierung alle Folgeaktionen prüfen (besonders Badezimmer, Jalousien, Heizung). Externe Verbraucher können auf die String-Variable Hausbetriebsart (day/night/unknown) und Gültigkeit reagieren. Keine eigene Zeitschaltung, alte Zeitgeber können bewusst auf die zentrale Aktion umgestellt werden.

## Licht und Diagnose
- RoomsCatalog bleibt die Lichtdatenquelle; Vorschläge für Statuszuordnungen als Batch erst prüfen, dann gleicher Batch nach EDIT speichern. PROD bleibt unverändert. Smart-Licht-Inventar zeigt noch nicht zugeordnete Hue/WLED-Instanzen. Physische Zuordnungen bestätigen, kein Erfinden von Lampen.
- Szenensatz Tagesverlauf: vor 09:00 Morgen, 09:00–17:00 Tag, danach Abend; separater Nacht-Szenensatz Orientierungslicht. Nur Vorschau. Bei beobachtetem AUS während Belegung wird erneutes Einschalten vorsorglich 900 Sekunden gesperrt (konfigurierbar), keine behauptete Herkunftserkennung.
- Hue: Kandidatenwert/Onlinezeit zusätzlich sichtbar, ohne unbestätigten Status auf KNX zu publizieren. Keine aktiven Netzwerkabfragen. Ein bekannter Betriebsartwechsel löst keine neue Lichtaktion aus.
- Hausanalyse enthält zentrale Betriebsart, letzte Aufträge, historische KNX-Häufungen mit aktuellen Absender/Stichproben und datierte/undatierte Warnungsgruppen; weder Lücken noch Doppelzeilen gelten als Defektbeweis.

## Alexa Kamera-/Energie-Visualisierung
- Späte APL-/Sprach-Routen zu konfigurierten externen Seiten verwenden wieder den External-Renderer samt Seitenschlüssel. Die vorhandenen pageMappings bleiben maßgeblich; interne Renderer und Sonderrouten bleiben erhalten.
- Der Renderer akzeptiert auch die direkten Seitenschlüssel von älteren Action-Skripten. Bestehende individualisierte Action-Skripte werden anhand eindeutiger Marker gesichert und gezielt migriert. Kein Überschreiben des vollständigen Action-Skripts.
- `symconWarnings.alexaRenderMessages` enthält zusätzlich einen begrenzten Auszug der Render-Ursachen und HTML.Start-Diagnosen. Keine Ausgabe von rohen Renderer-Ergebnissen, URLs oder Zugangsdaten.
- Nach Modulaktualisierung und Übernehmen der Alexa-Instanz Kamera und Energie am Echo öffnen und zurück zum Hauptmenü wechseln. Die serverseitigen Tests decken das Routing und die erzeugte HTML.Start-Direktive ab; die tatsächliche Alexa-Browser-/WebFront-Anzeige muss vor Ort geprüft werden.
