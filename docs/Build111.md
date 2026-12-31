# Build 111 – WidgetRefresh Hotfix (01.01.2027)

- Build 110 hat bei der WLED-Integration versehentlich Lichtstatus-Code auch
  in `controllerSummary()` eingefügt. Diese Funktion dient ausschließlich
  der Jalousie-Zusammenfassung und besitzt keinen Parameter `$kind`.
- Entfernt den fehlerhaften Block dort; die WLED-Gesamtanzeige in der
  Licht-Zusammenfassung für Obergeschoss und Ganzes Haus bleibt erhalten.
- Regressionstest reproduziert die Warnung vor dem Fix und prüft nachher
  leere, unbekannte, gültige und geschlossene Jalousie-Rückmeldungen sowie
  Lichtwidget-Zusammenfassungen mit und ohne WLED. PHP-Warnungen führen
  zum Testfehler.
- Keine Änderung an Geräteaktionen, RoomsCatalog, KNX oder der
  Build-110-Maintenance. Bestehende Schatten-/Statusanzeigen bleiben erhalten.
- Hausanalyse Build 110 vom 01.01.2027 00:54:23: alle drei Wartungspatches
  installiert; Integrity-Check 0 Fehler / 0 Warnungen (25 Informationen).
  Keine erneute Installation dieser Skriptkorrekturen erforderlich.
