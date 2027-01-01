# Build 114 – Büro alle: MDT-Glastaster-Rückmeldung

Hausanalyse vom 01.01.2027 01:33:52: alle drei Lichtkreise EIN / jeweils 90 %, berechneter Schaltstatus EIN und GA 1/4/32 gesendet; bisherige Gruppen-DPT5-Variable weiterhin 0 %. Build 113 hatte die alte Rückmeldung auf 1/3/5 unterbunden.

ETS-Export KNX aktuell Sillian(2):
- Aktoren Mean Well 1.1.56, 1.1.68, 1.1.69: Objekt 2 Schalten (1/1/41 und jeweilige Einzel-GA), Objekt 4 relativ dimmen (1/2/6 und jeweilige Einzel-GA), Objekt 3 Schaltstatus 1/4/33–35, Objekt 6 Dimmwertstatus 1/3/6–8. Objekt 5 absolut dimmen hat in diesem Export keine entsprechende Gruppenzuordnung.
- MDT Glastaster II Smart 1.1.70, Gruppenfunktion: Status Schalten O-2-2_R-210 liest 1/4/32; Status Dimmwert O-2-3_R-216 liest 1/3/5. Keine Aktorobjekte an 1/3/5 im Export. Die historische Symcon-Instanz 58799 / Value 47227 wird deshalb nach expliziter ETS-Bestätigung ausschließlich in der neuen automatischen Rückmelderoute als Statusziel verwendet.
- Keine Änderung an den Schalt- oder relativen Dimmadressen, keine Neuaktivierung des alten Skripts. Die existierende manuelle Absolutdimmroute wird nicht erweitert; deren physische Wirkung ist durch den ETS-Export nicht nachgewiesen.

Aktivierung: Lichtstatus → „Büro alle – MDT-Glastaster-Status 1/3/5 und 1/4/32 gemeinsam senden“ anwählen (nur wenn ETS-Verknüpfungen weiterhin wie oben), Übernehmen; bestehende Freigabe für KNX-Statusausgaben muss aktiv sein. Die Übertragung erfolgt automatisch in Reihenfolge Dimmwert → Schaltstatus, je ein Telegramm pro freiem Timerzyklus. Bei gleicher Helligkeit der drei Kreise wird der gemeinsame Wert gesendet; bei abweichenden Werten bisherige Mitte-Regel, bei mindestens einem bestätigten AUS wird 0 % und AUS gemeldet. Unbekannte oder widersprüchliche Eingangswerte sperren den zusätzlichen Dimmpfad; der normale Schaltstatus bleibt bestehen. Kein periodisches Dauerfeuer, begrenzte Wiederholungen und expliziter Status-Neusendebutton. Diagnose zeigt Sollwerte, Symcon-Cache, Übertragungszustand und Fehler; physische Anzeige ist erst nach Sichtprüfung bestätigt.

Prüfung: alle drei auf 90 %, dann einen Dimmer ändern, einen Kreis ausschalten, alle wieder einschalten. Neuen Export erstellen. Alt-Dimmerskript und deaktivierte Ereignisse erst nach tatsächlichem Funktionstest bereinigen.
