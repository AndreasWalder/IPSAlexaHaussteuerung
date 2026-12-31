# Build 106 – Licht-Rückmeldungen und behutsame Bestandsintegration

## Migration
RoomsCatalog-Konfigurator → Adaptive Lichtsteuerung → Build 106 – ETS-Lichtstatus jetzt übernehmen (EDIT + PROD wenn synchron).
Hobbyraum Tür: DPT1-Status 1/4/7 und bisheriger KNX-EIS-Switch 1/1/7 bleiben getrennt. Alte EIS-Konfiguration wird anhand Modul-ID, GroupFunction, GroupInterpretation, Gruppenadresse und Schreib-/Empfangsfähigkeit geprüft. Keine ETS-Änderung.
Kinderzimmer klein: Status aus DPT2-Funktionswert, Prozentwert und vorhandener Dimm-/Schaltweg bleiben erhalten. Nur wenn die beiden bestehenden Ereignisse eindeutig auf den DPT2-Funktionswert reagieren.
Der Export (32) liefert zwei geplante Katalogkorrekturen bei erfolgreicher Live-Prüfung. Wiederholte Migration ist unverändert. Backups, synchrones PROD und Formularaktualisierung wie bisher.

## Analyse und optionale Rückkehr
- Standard weiterhin Analyse, keine automatische Freigabe durch Installation.
- EG Küche: optionaler Rückkehrweg nach 15 Minuten nachgewiesener Ruhe, drei vorhandene Bewegungsmelder, frische Meldungen nach Szenenbeginn, mindestens eine beobachtete fallende Flanke, keine Bewegung, genau eine aktive Szene. Nur unverändertes anhand der bereitgestellten Skriptsicherung per SHA-256 geprüftes Bestands-Aktionsskript und Sperr-Aktionsskript. Der alte Rückweg kann das Licht einschalten; nicht automatisch aktivieren. Neue Szene oder Beobachtungslücke beginnt den Ruhezeitraum neu.
- OG Gang vorne: optionaler einmaliger AUS-Befehl ausschließlich nach beobachtetem Tag→Nacht-Wechsel, Restlicht von vorher, kein späterer Schaltwert, beide Melder nach Übergang AUS, mindestens 60 Sekunden Ruhe, unveränderter nativer Einzelbefehl. Kein Gruppen-AUS, kein Stiege-AUS. Default aus.
- OG Bad: nur Analyse. Bestehende Szenen-AUS-Routine enthält einen Fallback AUS/EIN und wird nicht automatisch aufgerufen. Weitere frei konfigurierbare Rückkehrregeln bleiben Vorschau.
- Versuche werden persistent pro Übergang gespeichert; kein wiederholtes Schalten bei Timeout. Manuelles Aktualisieren der Analyse führt keine Aktionen aus. Aktionsanzahl und letzter Versuch werden im Bericht erfasst, ohne Bestätigung eines physischen Erfolgs vorzutäuschen.

## Diagnostik
24-Stunden-Speicher der beobachteten EIN/AUS-Telegramme mit Originalzeitstempel, ohne Vollständigkeitsbehauptung. Separate OG-Gang-Bewegungs-/Lichtadressen und Status-GA der Glastaster; KNX-Cache und berechneter Wert werden verglichen, tatsächliche Tasteranzeige nicht als bewiesen behandelt. Hue/WLED-Kandidaten mit Katalogbesitz und nativer/Versorgungsvariable; keine unbestätigte Topologie automatisch übernehmen. Identifizierte Bestandsskripte und aktive untergeordnete Ereignisse im Export. Keine Altobjekte löschen.
Status-Sendeversuch wird vor Busaufruf gespeichert und bei Reload beibehalten, damit ein Timeout nicht sofort einen identischen Sendeversuch auslöst.
