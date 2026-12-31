# Build 107 – stabilere Hausdiagnose und Lichtstatus

- Hausdiagnose: JSON bis 900 KiB bleibt inline. Größere Berichte werden vollständig und per SHA-256 geprüft in zwei lokalen, instanzbezogenen Slots gespeichert (bis 16 MiB). Die Variablen enthalten dann einen kompakten Verweis. Instanzformular, Raum-/Gesamtexport und Sprachzusammenfassung lesen den vollständigen Bericht; externe Skripte, die den JSON-Wert direkt auslesen, können stattdessen die Modul-Funktion GetReport verwenden. Kein Abschneiden.
- KNX-Status: höchstens eine Statusübertragung pro Timerdurchlauf; Zeitüberschreitung und Fehler als Ergebnis der betroffenen Ausgabe, Wiederholung nach 30/60/120/240 s. Keine neue Schaltfreigabe. Bereits konfigurierte Freigaben bleiben erhalten.
- Lichtstatus: sechs bekannte Hue/WLED-Geräte mit getrennter nativer Rückmeldung und KNX-Versorgungskandidaten (vier bekannte Paare). Zeitstempel und Abweichungen sichtbar; keine unbestätigte Topologie wird nach PROD geschrieben.
- OG Bad: eigene Rückkehrvorschau nach 20 Minuten bestätigter Ruhezeit mit frischer Bewegungsrückmeldung. Alte Route mit möglichem Netz-Aus/Ein bleibt blockiert für automatische Rückkehr. Keine automatische neue Bad-Steuerung.
- Hausanalyse: statische Bestands-Skript-Prüfung ergänzt die aktiven Ereignisse aus Build 106; keine Deaktivierung und keine Löschung.
- Nach Update: Hausdiagnose aktualisieren, Hausanalyse exportieren, Lichtstatus und Adaptive Lichtsteuerung prüfen. Kein erneuter RoomsCatalog-Import erforderlich.
