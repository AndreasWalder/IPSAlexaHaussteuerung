# Build 92

## Jalousien

Die Regelung wertet für jede Jalousie die letzten zwölf geeigneten Fahrzeiten aus dem gespeicherten Verlauf von maximal 500 Ereignissen aus. Nur Messungen derselben bestätigten Zuordnung zählen. Sie messen die Zeit bis zur Positionsrückmeldung, nicht die Motorlaufzeit. Ohne ausreichende Erfahrung gelten mindestens 120 Sekunden. Nach zwei vollständigen Fahrten je Richtung (mindestens 95 Prozentpunkte) sind es mindestens 60 Sekunden. Hinzu kommt als weitere Untergrenze die längste Messung plus 30 Sekunden Reserve. Der konfigurierte Mindestwert bleibt erhalten, die Obergrenze ist 300 Sekunden. Die Lamellenwartezeit bleibt beim eingestellten Wert.

Nach einem Timeout beobachtet das Modul bis zu 180 Sekunden weiter. Es sendet keine nachträglichen Befehle. Eine neue Fahrt, Stopp, Neustart oder Neuladen beendet die Nachbeobachtung. Der Verlauf behält den Timeout-Zeitpunkt und ergänzt die verspätete Bestätigung. Eine beobachtete Übereinstimmung beweist keine mechanische Bewegung. Auch externe Taster können dieselbe Position bewirken.

„Letzte Szenenfahrten“ zeigt die zuletzt protokollierte Ausführung jeder eigenen Szene mit Position und Lamelle je Jalousie. Ein Häkchen kennzeichnet ein bestätigtes Ziel, ein Strich ein nicht angefordertes Ziel. Unter „Aktuelle Diagnose“ stehen die Wartezeit und die Anzahl der Messungen. Das Echo-Widget ab 1.10.0 verwendet die vorhandenen Statuszeilen. Die Anzeige folgt den Analyse- und Übertragungsintervallen. Sehr kurze Fahrten können vor dem nächsten Refresh beendet sein.

## Gemeinsame Hausanalyse

Die passive Hausdiagnose führt den Lichtabgleich je gemeinsam genutzter Schalt- und Statusvariable durch. Unter `houseDiagnostics.lightFeedbackReview` stehen exakte Namenstreffer aus ETS, KNX, Hue und WLED mit Prüfhilfen. Es gibt keine automatische Änderung an EDIT oder PROD.

`installedLibraries` enthält Version und Build der von Symcon gemeldeten Bibliotheken. Die Hausdiagnose vermerkt die erste Beobachtung der jeweiligen Version und vergleicht sie beim Export mit den lokalen Meldungszeiten. Vor der ersten Beobachtung ist kein genauer Installationszeitpunkt ableitbar. `symconWarnings.timeline` trennt den vorherigen Export vom aktuellen Zeitraum und listet die Meldungsindizes seit dem beobachteten Haussteuerungs-Build. `incidents` enthält den mehrzeiligen Text mit ID und Herkunft, soweit im Log verfügbar. Vertrauliche Inhalte werden gefiltert, Meldungen über 8192 Zeichen gekennzeichnet und gekürzt. Der Logausschnitt bleibt auf 100 Vorfälle begrenzt.

## Test nach dem Update

1. Im Stillstand das Modul aktualisieren und die nächste Analyse abwarten.
2. Küche West einzeln über das Widget fahren und die Rückmeldung in der Instanzdiagnose prüfen.
3. Eine Szene mit unterschiedlichen Zielen testen. Position und Lamelle getrennt kontrollieren.
4. Über „Hausdiagnose (passiv)“ den gemeinsamen Export neu erstellen.
