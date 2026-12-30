# Build 93 – Jalousien schließen

## Einrichtung

1. IPSAlexaHaussteuerung bei stillstehenden Jalousien aktualisieren. Die bisherige Widget-Version 1.10.0 kann bleiben.
2. Unter „Alexa Widgets – Konfigurator“ → „Jalousien“ die Option „Ganzes Haus, EG und OG direkt über IPSJalousieSteuerung bedienen“ aktiviert lassen. Sie gilt für alle sechs Gruppentasten je Bereich. Bestehende Regeln bleiben gespeichert und sind bei aktiver Option für diese Tasten außer Kraft. Bei fehlender Freigabe bleibt die Taste gesperrt. Die Sprachsteuerung außerhalb des Widgets bleibt unverändert.
3. „Status jetzt aktualisieren“ wählen und auf die Zustellung warten. Vorherige Tasten mit veraltetem Befehlsschlüssel werden abgelehnt.
4. Zum Test eine einzelne Jalousie mit sicherem Fahrbereich wählen. Die Wintergarten-Tür bleibt aus Sammelbefehlen ausgeschlossen. Sie ist nur einzeln oder als ausdrücklich ausgewähltes Mitglied einer eigenen Szene bedienbar.

## Rückmeldungen

Eine getrennte Rückmeldung darf höchstens fünf Minuten alt sein, muss nach dem letzten Kernelstart aktualisiert worden sein und innerhalb von zwei Prozentpunkten zum Ziel liegen. Ein neuerer abweichender Positionsbefehl verhindert die Abkürzung. Stimmen die Werte, entfällt der Positionsbefehl. Vor einem Lamellenbefehl prüft die Steuerung die Freigaben und die Position erneut. Eine bestätigte Lamellenstellung nach oder bei der Positionsmeldung erspart auch den Lamellenbefehl.

Bei veralteter Position kann der Dispatcher während eines freigegebenen Auftrags die getrennte KNX-Statusinstanz einmal abfragen. Dafür müssen „Lesen“ und „Empfangen“ in Symcon aktiviert sein und das Rückmeldeobjekt des Aktors muss Leseanfragen auf der zugeordneten Gruppenadresse beantworten. Die Antwort muss als Wert in Symcon ankommen. Bei ausbleibender Antwort wird nach vier Sekunden der normale Positionsbefehl verwendet. Fehlt das Leserecht, wird der normale Befehl direkt verwendet. Bei ausstehender Lamellenbestätigung wird nach vier Sekunden ebenfalls höchstens einmal nachgefragt. Die Software verändert keine KNX-Einstellungen.

Bleibt die Position unbestätigt, wird keine Lamellenfahrt aus einem alten Wert abgeleitet. Die Diagnose enthält dann den Wartezeitfehler und bei einem Abfrageversuch den Lesestatus. Die Nachbeobachtung sendet keine Befehle.

Wiederholte gleiche Fahrziele für Haus, Etage, Raum und Einzelgerät teilen den laufenden Auftrag. Bei individuellen Szenen gilt dies innerhalb derselben Szene. Ein anderes Ziel ersetzt den Auftrag, Stopp hat Vorrang.

## Nachvollziehen

In „Widget-Diagnose“ und im gemeinsamen Export unter `alexaHaussteuerung[].widgetDiagnostics.events` stehen Taste, Ausführungsweg, Ziel und Befehl. Ein angenommener Auftrag bestätigt den Eingang. Die Rückmeldungen stehen unter `houseDiagnostics.jalousieController`. Die Anzeige für Gerät, Raum und Gruppe unterscheidet erreichte Höhe, offene Lamellen, vollständigen Schluss und veraltete Werte.
