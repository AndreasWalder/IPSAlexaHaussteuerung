# Build 94 – Fahrzeiten, Lamellen und Lichtstatus

Bei stillstehenden Jalousien aktualisieren. Die bestehenden Widget-Tasten und Freigaben bleiben erhalten. Unter „Aktuelle Diagnose“ zeigen „Auf (Anzahl)“ und „Zu (Anzahl)“ die mittlere Zeit vom Positionsbefehl bis zur Zielrückmeldung in Sekunden und die Anzahl berücksichtigter Fahrten. Bei fehlenden Werten steht ein Strich. Die Zeiten enthalten mögliche Rückmeldeverzögerungen. Die ETS-Parameter bleiben unverändert.

Beim Update wird der lokale Befehlsverlauf ausgewertet. Je bestätigter Zuordnung bleiben die letzten sechs vollständigen Fahrten je Richtung erhalten. Teilfahrten, wiederverwendete Positionen und Messungen unter 70 % der längsten Zeit der jeweiligen Richtung zählen nicht für den Mittelwert. Bei geänderter Zuordnung lernt die Steuerung neu. Die Wartezeit richtet sich je Richtung nach der längsten Zeit plus 30 Sekunden, mindestens dem konfigurierten Wert und anfangs 120 Sekunden, nach zwei Messungen mindestens 60 Sekunden, maximal 300 Sekunden. Die Diagnose zeigt die größere der beiden Wartezeiten.

Nach einer Positionsfahrt wartet die Steuerung bis drei Sekunden nach der Zielmeldung. Eine zur Fahrt gehörende Lamellenmeldung darf bis zu drei Sekunden vor der Positionsmeldung liegen. Bei höchstens zwei Prozentpunkten Abweichung und gültiger Rückmeldung entfällt die Nachstellung. Der Verlauf zeigt die Entscheidung in tiltDecision. Freigaben und Positionsbestätigung werden vor dem Nachstellen erneut geprüft.

Für den Test „Ganzes Haus öffnen“ wählen, auf den Abschluss aller Rückmeldungen warten, danach EG und OG schließen. Die Wintergarten-Tür bleibt bei Gruppenfahrten ausgenommen. Anschließend die Hausanalyse exportieren.

Bei einem Verlust der Instanzschnittstelle während des Lichtstatus-Timers wird der Durchlauf abgebrochen. Der nächste reguläre Timer versucht die Berechnung erneut.
