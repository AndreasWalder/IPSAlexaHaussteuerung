# Build 95 – Vollständig öffnen und Endlagen kontrollieren

Bei stillstehenden Jalousien aktualisieren. Die bestehenden Freigaben, der Ausschluss der Wintergarten-Tür bei Gruppenfahrten und die gespeicherten Fahrzeiten bleiben erhalten. Am Widget und in ETS ist keine Änderung erforderlich.

Die normale Taste „Öffnen“ mit Ziel 0 % ohne Lamellenvorgabe verwendet bei den hinterlegten Hauskanälen die jeweilige KNX-Einzeladresse 2/1/n mit DPT 1.008 und dem Wert false. Änderungen an Kanal, Typ, Bus oder Aktion können zur Sperre mit up_channel_unverified führen. 2/1/18 ist eine Sammeladresse und ausgeschlossen. Eigene Szenen, Zwischenpositionen und Schließen bleiben auf der absoluten Positionierung. Für vollständig geschlossene Lamellen gilt ein Vorlauf der Rückmeldung bis zehn Sekunden vor dem Höhenstatus, sofern die Meldung zur laufenden Fahrt gehört. Bei älteren passenden Werten versucht das Modul vor dem Nachstellen eine Statusabfrage, wenn die KNX-Instanz Lesen erlaubt.

Nach einer bestätigten Endlagenfahrt kontrolliert der Dispatcher die lokale Positionsvariable nach fünf und fünfzehn Sekunden. Endchecks lösen keine Korrektur aus. Ein neuer Auftrag für denselben Kanal beendet die Beobachtung. Die Hausanalyse enthält unter jalousieController.endChecks den Wert, Zeitpunkt und Status. deviation bedeutet Abweichung vom Sollwert, unchanged_cache bezeichnet einen unveränderten Stand ohne neuere Meldung. Die Rückmeldung ist keine unabhängige Messung der tatsächlichen Höhe.

Bei aktiver Hausdiagnose und laufendem KNX Traffic Logger enthält blindKnx die gefilterten Telegramme rund um die Fahrten einschließlich Absender und Nutzdaten, soweit im Logger vorhanden. Der Zwischenspeicher ist auf eine Stunde und 2000 Telegramme begrenzt. Lücken, letzte Abfrage und Kürzungen sind ausgewiesen. Fehlende Telegramme beweisen keine Busruhe.

Zuerst Wintergarten Mitte links bei freiem Fahrbereich öffnen, die obere Endlage beobachten und mindestens 20 Sekunden warten. Anschließend die Hausanalyse nach dem nächsten Diagnosezyklus exportieren.
