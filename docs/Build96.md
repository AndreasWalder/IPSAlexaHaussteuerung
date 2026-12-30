# Build 96 – Vollständig schließen über KNX Ab

Bei stillstehenden Jalousien aktualisieren. Die bestehenden Freigaben, gelernten Zeiten und die Ausnahme für die Wintergarten-Tür bleiben erhalten. Die Widget-Konfiguration kann bestehen bleiben.

Die normale Schließtaste der zentralen Jalousiesteuerung verwendet bei den hinterlegten Hauskanälen für Höhe 100 % mit Lamellenziel 100 % oder ohne Lamellenziel den Einzelbefehl Ab (2/1/n, DPT 1.008, true). Die Prüfung des Busses und der Zuordnung entspricht der Auf-Taste. Bei ungültiger Zuordnung sperrt down_channel_unverified den Befehl. Die Sammeladresse 2/1/18 bleibt ausgeschlossen. Eigene benannte Szenen, abweichende Zielwerte, Beschattung und Zwischenpositionen behalten ihre Positionssteuerung.

Der Aktor übernimmt die Lamellenstellung. Nach dem Ab-Befehl sendet Symcon keinen Lamellenbefehl. Die erste frische Höhenmeldung von 100 % bestimmt die gemessene Fahrzeit. Nach fünf und fünfzehn Sekunden liest die Steuerung die lokalen Rückmeldungen. Bei einem Lamellenziel wartet der Auftrag bis zur zweiten Kontrolle. Ein neuer abweichender Auftrag oder Stopp beendet die Beobachtung.

Im Diagnoseexport enthält jalousieController.endChecks die Höhe und bei Raffstores mit Lamellenziel auch tiltActual, tiltUpdated und tiltStatus. Eine Meldung vor oder zur Befehlszeit gilt als veraltet. Die Abschlussmeldung end_deviation weist auf eine Abweichung hin, end_unconfirmed auf fehlende Bestätigung. Auch bei einer bereits bestätigten geschlossenen Höhe erfolgt keine Lamellenkorrektur. Die Rückmeldungen sind keine unabhängige Messung der tatsächlichen Bewegung.

Zum Prüfen bei freiem Fahrweg zuerst Wintergarten Mitte links öffnen und nach Abschluss über die normale Schließtaste schließen. Nach der Endlage mindestens 20 Sekunden und den nächsten Diagnosezyklus abwarten. Die Hausanalyse enthält die verfügbaren Telegramme unter blindKnx.
