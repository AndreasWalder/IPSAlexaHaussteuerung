# Build 127 – Szenen direkt testen, JSON und Einschalt-Auslöser

Im RoomsCatalog-Konfigurator unter **Dynamische Lichtszenen** die Szene markieren und öffnen.

- **Ausgewählte Szene starten (EDIT-Livetest)**: nach Bestätigung einmalig mit den aktuell gespeicherten EDIT-Einstellungen testen, ohne PROD-Übernahme. Die zentrale Lichtanalyse und Szenenausführung müssen aktiv sein. Die bestehende Prüfung der Schaltwege, Versorgung und Erreichbarkeit bleibt erhalten. Der Test zählt als manuelle Szene und setzt die konfigurierte manuelle Sperrzeit.
- **JSON der ausgewählten Szene für Analyse**: enthält Einstellungen, Zielbindungen, aktuelle Variablenwerte, Vorschau für manuelle und automatische Ausführung, Sensoren, Versorgung, Freigaben und verfügbare letzte Diagnose. Lesend, ohne Geräteaktion.
- **Bei jedem Einschalten**: mit Betriebsart Tag, Nacht oder Immer kombinieren. Die laufende Lichtanalyse erkennt neue bestätigte EIN-Rückmeldungen. Ohne explizit gewählte boolesche Rückmeldung werden geprüfte Lampenstatus bzw. die KNX-Versorgungsstatus abgeleitet. Mehrere Versorgungsquellen einer Lampe müssen vollständig EIN sein. Kein zusätzlicher KNX-Lesezyklus. Ein optionaler Bewegungsmelder oder Lux-Sensor ist eine weitere Bedingung. Die erste Beobachtung bildet nur den Ausgangszustand; kurze Wechsel zwischen zwei Analysezyklen können unbemerkt bleiben.
- Für OG Gang Nacht: WLED-Preset als Aktion wählen, Preset 5, Betriebsart Nacht, Szenenwechsel Bei jedem Einschalten. Die getrennten Rückmeldungen beider KNX-Versorgungen müssen EIN sein. Die gemeinsame Versorgung wird nicht ungeprüft eingeschaltet. Bei reiner Einschaltlogik Bewegungsmelder/Lux nicht zuordnen.
- Der vorherige PROD-Szenentest bleibt verfügbar. Automatik benötigt die PROD-Übernahme und die Freigaben der Lichtsteuerung. Keine Migration von bestehenden Szenen nötig.

Tests: PHP-Syntax, vorhandene Build-Tests und zusätzliche simulierte Prüfungen. Keine Ausführung an realen Geräten.
