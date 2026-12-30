# IP-Symcon-Projektregeln

- Die Symcon-Dokumentation für KI-Agenten steht unter https://www.symcon.de/de/llms.txt.
- Für PHP-Funktionen zuerst https://www.symcon.de/de/llms/function-index.md bzw. für Modulfunktionen https://www.symcon.de/de/llms/function-index-modules.md lesen.
- In produktivem PHP und erzeugten IP-Symcon-Skripten keine Dezimalzahl-Literale mit fünf oder mehr aufeinanderfolgenden Ziffern verwenden. Die Symcon-Referenzprüfung kann sie als Objekt-IDs behandeln und fehlende Objekte melden.
- Zeiten, Größen und Grenzwerte als gleichwertige Berechnungen schreiben, etwa `10 * 1000`, `60 * 1000` oder `24 * 60 * 60`.
- Auch feste Objektzuordnungen im Programmcode als gleichwertige Berechnungen schreiben. Ihre numerischen Werte und die vorhandene Prüfung von ID, Typ und Herkunft erhalten.
- Skriptvorlagen und beim Installieren eingebettete Helfer gemeinsam prüfen. Für neue Skriptquellen `IAHSymconScriptSource::normalize()` verwenden. Katalogdaten weiterhin mit dem vorhandenen statischen Array-Format lesen und speichern.
- Alexa-Dialoge und Auswahlmenüs enthalten ausschließlich Frage und Optionen. Zusätze wie „Sage zum Beispiel …“ weder sprechen noch auf dem Display oder in Alexa-Karten ausgeben. Das gilt auch für Rückfragen, Wiederholungen, Hilfetexte und Reprompts.
- Auswahloptionen einheitlich mit bloßen Ziffern „1“, „2“, … beschriften, ohne „Nummer“. Dafür die gemeinsame Dialogdarstellung verwenden; gesprochene Auswahlantworten weiterhin unterstützen.

- Bei allen IPS-Modulen in der Instanzkonfiguration die installierte Version und den Build als erstes Element aus library.json anzeigen.

- In sämtlichen IP-Symcon-Modulen direkt unter Version/Build „Formular aktualisieren“ anbieten. Vorschauen, Prüfungen, Statuslisten und Speichern-Aktionen aktualisieren die offene Instanzkonfiguration automatisch: bevorzugt UpdateFormField für benannte Ergebnisfelder; ReloadForm nur bei Strukturwechsel oder bewusstem vollständigen Neuladen. Niemals für einen UI-Refresh Geräteaktionen oder IPS_ApplyChanges auslösen, niemals ungefragt ungespeicherte Eingaben überschreiben. Keine Anweisung zum manuellen Schließen und erneuten Öffnen. Bei Drittmodulen und anderen Repositories dieselbe Konvention bei künftigen Änderungen verwenden.

- Große Konfigurationsdialoge und verschachtelte editierbare Listen in allen IPS-Modulen nach ihrem Inhalt dimensionieren: möglichst alle relevanten Zeilen zugleich, für umfangreiche Listen meist 15–26 sichtbare Zeilen, vorhandene größere Größen beibehalten; breite Hauptspalte flexibel (auto), keine undokumentierten Popup-Abmessungen. Kleine Eingaben und rein lesende Diagnosen nicht unnötig aufblähen. Bei fachlich geordneten Listen Drag & Drop ermöglichen, Reihenfolge beim Speichern und Ausführen erhalten.
