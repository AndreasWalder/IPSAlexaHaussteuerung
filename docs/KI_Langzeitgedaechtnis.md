# KI-Langzeitgedächtnis

Standardmäßig aktiv, ausschließlich für lesende Hausfragen. Das Gedächtnis speichert in einem lokalen IP-Symcon-Attribut keine Antworten, Messwerte, API-Schlüssel oder Rohtranskripte aus automatischen Beobachtungen. Es merkt sich nach zwei gleichen, deterministisch überprüften Abfragewegen einen unverbindlichen Hinweis für den nächsten API-Aufruf. Alle Messwerte werden weiterhin frisch gelesen. Schaltrechte werden nicht geändert. Kein zusätzlicher API-Aufruf.

Bei Strukturänderung des produktiven RoomsCatalog, Änderung von Geräte-/Variablenbindungen, Variablenprofilen oder der Archivinstanz wird das gesamte Gedächtnis vorsorglich invalidiert. Die Prüfung erfolgt bei Abfragen sowie alle zehn Minuten, zusätzlich beim Start. Lernkandidaten verfallen nach 14 Tagen, bestätigte Rezepte nach 90 Tagen ohne erneute Bestätigung. Maximal 160 Rezepte. Konflikte und nicht mehr geeignete Lesewege verwerfen den alten Hinweis.

Manuelle, explizit bestätigte Korrekturen vollständiger lesender Hausfragen sind unter KI-Haussteuerung → KI-Langzeitgedächtnis möglich. Keine unscharfe Ersetzung, keine Schaltbefehle; maximal 80 Korrekturen, 180 Tage Gültigkeit. Einträge lassen sich manuell löschen, das Gedächtnis komplett leeren oder abschalten. Abschalten verwirft den Speicher. Es wird nicht automatisch aus unbestätigten KI-Aussagen, Vermutungen oder persönlichen Vorlieben gelernt. Historische Daten verbleiben im IP-Symcon Archiv.

Die Kostenübersicht bleibt unverändert. Diagnose JSON zeigt Rezepte und ausdrücklich gespeicherte Korrekturen. Der vorherige CI-Test zur Reihenfolge des Lese-/Schreibschutzes wurde durch Wiederherstellung seiner ursprünglichen Initialisierung repariert.

Kachelfragen ohne Archivzugriff bekommen einen separaten Abfrageschlüssel. Die strukturelle Signatur berücksichtigt die konfigurierte Archivinstanz, nicht die vorübergehende Einschränkung einer einzelnen Kachel. Temporäre Provider-Daten und aktuelle Messwerte sind nicht Teil des Fingerprints.

## Wiederkehrende Meldungen

Alle zehn Minuten prüft der lokale Timer höchstens sechs eindeutig als Boolean typisierte, aktiv archivierte Alarm-, Wasser-, Fehler- oder Online-Rückmeldungen. Nur mindestens zwei dokumentierte Aktivierungen in sieben Tagen mit bekannter Ausgangslage werden gespeichert (keine Mehrfachzählung gleicher Werte, keine unvollständigen Archive). Erkenntnisse sind zeitlich markiert, verfallen nach zwei Stunden ohne neue Prüfung und werden nach Wegfall der Datenquelle oder des Befunds verworfen. Die Diagnose zeigt die historischen Anzahlen; an die KI gelangen bei expliziten Fragen nach wiederkehrenden Störungen passende Namen/Rollen als Hinweis für frische Datenabfragen, nie alte Zustände oder Anzahlen als aktuelle Fakten. Keine zusätzlichen API-Aufrufe, keine automatische Alarmdiagnose oder Schaltaktion.
