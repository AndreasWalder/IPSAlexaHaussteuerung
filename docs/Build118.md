# Build 118 – aufgeräumte Instanzkonfigurationen

Ausschließlich Formularorganisation in allen acht Modulen der Bibliothek.
Keine Änderung an Steuerung, RoomsCatalog-Daten, KNX-Adressen, IDs, Timerintervallen,
Szenenfahrt oder Freigaben. Kein Löschen von IPS-Objekten.

- Jalousien: Szenen im Vordergrund; nach nachgewiesener Bereinigung nur
  Sicherungsnachweis, keine abgeschlossene Löschroutine; nicht benötigte
  Hausvorbereitung ausblenden, offene Befunde erhalten. Zuordnungen,
  Fahrdiagnose, Schutzparameter und finaler RoomsCatalog-Abgleich getrennt.
- Lichtstatus: zentrale Übersicht; Hue/WLED-AUS-Abgleich, Büro-Rückmeldung
  und technische Quellen in getrennten Rubriken.
- Adaptive Lichtsteuerung: laufende Freigaben sowie Szenenrückkehr;
  Analyse und seltene Wartung separat. Installierte Bad-Korrektur nicht
  erneut als Installationsbutton anbieten.
- Hausdiagnose: Gesamtexport und Befunde im Vordergrund; Quellen, Details
  und Bestandsskript-Wartung getrennt. Nur nachweislich installierte
  Korrekturen nicht erneut anbieten.
- Hausmodus: Tag/Nacht und Freigabe; optionale Regeln und Altbestand getrennt.
- Hausmusik: laufende Einstellungen, seltene Übernahme separat.
- Alexa: Zugangsdaten, Startseite und Wartung getrennt; Sprachregeln,
  Widgets, Navigation und Dienste bleiben erhalten.
- RoomsCatalog: EDIT/PROD und Geräteeditor unverändert; Importe, Sicherungen,
  Reparaturen und Licht-Zuordnungsassistenten bei Bedarf aufklappen.

Version und Formular aktualisieren bleiben oben. Keine automatische Anwendung
ungespeicherter Einstellungen. Die vorhandenen Listenfelder, Callback-Guards
und Transaktions-Token bleiben erhalten. Bei einem Strukturwechsel nach
Skriptinstallation wird die vorhandene sichere Reload-Funktion verwendet.

Tests: test_build118.php, test_form_refresh.php, test_build116.php,
test_build117.php, test_jalousie_runtime.php. Kein Live-Gerätetest.
