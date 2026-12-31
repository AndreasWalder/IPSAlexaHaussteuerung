# Build 109 – Lichtstatus, WLED und Szenenautomatik

Ausgangsstand: Eigentümerbestätigung E/F, ETS-Export vom 31.12.2026 und Hausanalyse (Build 108, 17:13:53).

- Gang WLED #57965: beide KNX-Rückmeldungen 1/4/80 (#56341) und 1/4/81 (#47242) sind fest zugeordnet. 1/1/66 und 1/1/85 sind **gemeinsame** Schaltwege, keine unabhängigen LED-Schaltadressen. Die alte Einzelquellen-Auswahl wird nicht mehr verwendet. Beide AUS überstimmen einen alten nativen EIN-Cache. Bei einer fehlenden oder veralteten Rückmeldung bleibt der Status unbekannt; ein Teilzustand wird getrennt ausgewiesen. WLED-Nativstatus ohne Online-Nachweis bleibt eine Cache-Rückmeldung.
- Die neue passive Textvariable **OG Gang WLED – Lichtstatus (E/F)** in IPSLightingStatus kann in die Visualisierung eingebunden werden. Text statt Boolean verhindert die Verwechslung eines unbekannten Zustands mit AUS. Keine neue Alexa-Schaltfreigabe. Farbe #32187, Helligkeit #50335, Effekt #59211 und Preset-Befehl #20240 werden anhand von Instanz, Ident, Variablentyp und bestehender nativer Aktion geprüft. Preset aktivieren ist kein Preset-Istwert. Die vorhandenen WLED-Steuerungen bleiben unverändert.
- Wohnzimmer L Eingang: ETS-Eingang 1/1/57 schaltet 1.1.7 Objekt 0 und 1.1.62 Objekt 4. Bei live bestätigter 1/4/42 (DPT2 Funktionswert #55702, Priorität #31106) und 1/4/39 (#56851) wird über den vorhandenen Katalog-Button ein separater lokaler Gesamtstatus angelegt. Kein KNX-Schreiben. Beide EIN = Gesamt-EIN; bei einem EIN wird in der Diagnose teilweise EIN angezeigt.
- Andere Gruppen behalten ihren Befehlsweg, aber das Modul darf einen gemeinsamen Schalt-/Statuswert nicht mehr als unabhängige Rückmeldung interpretieren. Die Anzeige im bestehenden externen Alexa-Lichtskript ist dadurch nicht automatisch geändert. Keine falsche automatische Gruppenzuordnung. ETS-/Symcon-Kandidaten und Gründe werden im Lichtstatus und Hausanalyse-Export gezeigt.
- OG Bad: Installationszustand und deaktivierte Freigabe werden getrennt angezeigt. Der vorhandene explizite Installationsbutton sichert und prüft das Bestandsskript, anschließend wird die Analyse ohne Geräteaktionen aktualisiert. Keine Änderung der Schutzlogik. OG Gang Tag/Nacht, Küche und vorhandene Freigaben bleiben unverändert.
- Altlichtskripte bleiben aktiv, bis ihre Abhängigkeiten geprüft sind. Keine ETS-Programmierung durch das Modul.

## Nach dem Update

1. RoomsCatalog Konfigurator: **Build 109 – ETS-Lichtstatus jetzt übernehmen (EDIT + PROD wenn synchron)**. Backup und Live-Prüfung erfolgen wie bisher. Die vorhandenen Freigaben bleiben erhalten.
2. Lichtstatus: **Status jetzt aktualisieren**; WLED E/F und nativen Status kontrollieren. Die Textvariable ist separat verlinkbar.
3. Adaptive Lichtsteuerung: falls noch ready, **OG Bad – sichere Rückkehrroute installieren (mit Backup, keine Testfahrt)**. Anschließend Szenenrückkehr testen, ohne Dusche/Bad-Schutz zu ändern.
4. Bei den Gruppen mit fehlendem Aktorstatus: ETS-Kanäle anhand der Übersicht prüfen. Insbesondere 1.1.58 Objekt 7 (Stiegenhaus Seitenlicht), Objekt 1 (Balkonlicht), Objekt 6 (Außen Tür). Kein neuer GA-Vorschlag ohne verfügbare Kommunikationsobjekte und Live-Prüfung. Wohnzimmer Hue/TV und Garderobe sind bestehende Logikpfade, keine rein KNX-basierte Lichtgruppe.
5. Hausanalyse exportieren, damit tatsächliche Telegramme, lokale Spiegel, Rückkehr und neue Modulmeldungen geprüft werden können.

Keine Geräteaktion bei Migration oder Update ausgelöst; reale Hardware / Alexa-Sitzung muss vor Ort geprüft werden.
