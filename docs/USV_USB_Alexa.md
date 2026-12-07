# USV über USB mit der Haussteuerung verknüpfen

Das separate Modul [IPSUSV](https://github.com/AndreasWalder/IPSUSV) liest eine APC Easy UPS über den USB-COM-Port des Windows-Servers. Die erste Version zielt auf SRVPM1KIL-E; die Kommunikation muss an der Hardware noch geprüft werden.

## Einrichtung

1. IPSUSV installieren und dessen USB-/COM-Anbindung einrichten. Die Diagnose muss aktuelle Werte liefern.
2. Diese Alexa-Modulbibliothek aktualisieren und die Alexa-Haussteuerungsinstanz übernehmen. Dadurch werden der Sprachrouter und KIHouseController einschließlich USV-Helfer neu erzeugt.
3. Im RoomsCatalog-Konfigurator **USV – USB-Modul mit Alexa verknüpfen** öffnen und die IPSUSV-Instanz auswählen.
4. **USV scannen** und **USV nach EDIT übernehmen**. Der Import verwendet die gemeinsame Backup-Rotation mit maximal fünf Sicherungen.
5. Über die globale Funktion **EDIT NACH PROD ÜBERNEHMEN** veröffentlichen.

Die USV erscheint zusätzlich als **virtueller, nur lesbarer Geräte-Eintrag** unter
**Haus → energie → usv → USV**. Der zugehörige technische Schlüssel bleibt
`dataSources.ups_<InstanzID>` (kein zweites, unabhängiges Gerät).
Im normalen Geräteeditor öffnet das Zahnrad den USV-Dialog. Dort lassen
sich der angezeigte Name, die KI-Gesamtfreigabe und einzelne **KI-Lesefreigaben**
ändern; eine USV-Schaltfreigabe gibt es bewusst nicht.

**EDIT-/PROD-Übernahme:** Nach dem Import erscheint die Quelle auch in
„Änderungen in EDIT vor PROD“ als „Neu“ oder „Geändert“, sofern sie noch
nicht im PROD-Katalog identisch vorhanden ist. Die globale
**EDIT NACH PROD ÜBERNEHMEN**-Funktion kopiert neben den normalen Geräten
auch die vollständigen `dataSources`. Bei bereits identischen Quellen
ist die Änderungsübersicht leer. Die Scan-Vorschau allein veröffentlicht
noch keine Daten.

Die USV wird als `dataSources.ups_<InstanzID>` im bestehenden Katalog gespeichert. Es werden ausschließlich bekannte Variablen direkt unter der ausgewählten IPSUSV-Instanz übernommen. Erneute Importe erhalten deaktivierte Messwerte und eine deaktivierte KI-Freigabe.

## Fehler „EDIT ist kein statischer Array-Katalog“

In älteren Modulversionen wurden fünfstellige IP-Symcon-IDs beim USV-Import
und bei der Bearbeitung im USV-Zahnrad-Dialog in PHP-Rechenausdrücke umgewandelt.
Damit war der Katalog zwar weiterhin als PHP ausführbar, wurde jedoch
aus Sicherheitsgründen von **EDIT NACH PROD ÜBERNEHMEN** abgelehnt.

Die USV-Import- und Editor-Funktionen speichern den Katalog jetzt als
**verifiziertes, statisches PHP-Array**. Bereits betroffene EDIT-Skripte
müssen nach der Modulaktualisierung **einmalig** über
**EDIT/PROD PROBLEME BEHEBEN → EDIT ALS STATISCHES ARRAY REPARIEREN (BACKUP)**
bereinigt werden. Dabei bleibt PROD unverändert und der alte EDIT-Quelltext
wird vorher gesichert. Anschließend wie gewohnt
**EDIT NACH PROD ÜBERNEHMEN** verwenden. **Die USV nicht vorher neu
scannen oder neu importieren**, sofern die 20 Messwerte bereits im EDIT
angezeigt werden.

## Abfragen im Haussteuerung-Skill

| Frage | Ausgabe |
|---|---|
| Wie geht es meiner USV? | Status, Batterieladung, geschätzte Laufzeit und Auslastung |
| Wie lange hält meine USV noch? | Geschätzte Restlaufzeit bei aktueller Last |
| Wie voll ist der Akku meiner USV? | Batterieladung und Akkubetrieb |
| Wie hoch ist die Auslastung meiner USV? | Auslastung und aus U × I berechnete Scheinleistung |
| Hat meine USV eine Störung? | Status, Störungs-, Batterie- und Bypassmeldungen |

Die Antworten und `displayRows` für die vorhandene dynamische APL-Anzeige entstehen lokal. Die Restlaufzeit bleibt ausdrücklich eine Schätzung. Die erste Version unterstützt eine veröffentlichte USV-Datenquelle. Bei mehreren Quellen meldet sie die Mehrdeutigkeit.

Der Helfer prüft Modul-ID, Variablen-Ident, Elterninstanz, Datentyp und Freigabe. Er liest den zusammenhängenden `USV_GetSnapshot()` statt einzeln zusammengesuchter Werte. Ohne aktuelle Verbindung oder bei zu alten Daten werden keine früheren Messwerte als aktuell ausgegeben. Unbekannte Werte werden ausgelassen; echte Nullwerte bleiben gültig. Ein Abschalten der USV oder des Servers ist über diesen Helfer nicht möglich.

Eine gemessene Leistung in Watt sowie Archivfragen sind in dieser ersten Integration nicht enthalten. Die ausgegebene Scheinleistung bleibt in VA. Die Anzahl physisch angeschlossener Akkukästen wird nicht aus einem Konfigurationswert abgeleitet.
