# Build 110 – Lichtstatus und Bestandswartung (01.01.2027)

- ETS 1.1.58 Berker, installierte Applikation M-0006_A-0004-01-79DD:
  12 Schaltobjekte, keine unabhängigen Statusobjekte. Gruppenadressen und
  Türöffner unverändert. Kein Schaltwert als unabhängige Rückmeldung.
- Hue nach Netzversorgung: nach Startphase und mit aktuellem nativen Status
  seit dem Einschalten ist eine lokale Schätzung möglich (max. 300 s).
  Explizit offline, fehlende Versorgung und veraltete Werte werden nicht
  als erreichbar gewertet. KNX-Publikation benötigt bestätigte Rückmeldung;
  Dimmerfreigaben bleiben unverändert.
- OG Gang WLED E/F: read-only Gesamtstatus in Licht-APL (Anzeige und
  Statusbereich) und Widget-Zusammenfassung OG/Ganzes Haus. Keine neuen
  Befehle, keine Änderung der gemeinsam verwendeten Schaltadresse.
- Hausdiagnose: KNX-Zeitüberschreitungen nach Zeit, Wind, Temperatur und
  Gateway gruppiert. Kein Eingriff in Wind- oder Zeittelegramme.
- Hausdiagnose > Energie und Huawei-PV korrigieren (Backup):
  nur exakt geprüfte Quellstände, Sicherung in IAHLegacyBackups.
  Energieverbrauch: leere/ungültige Archivwerte als fehlend; Jahresvergleich
  nur mit beiden Messwerten. Vorhandene Tarife, Faktoren, Zeiträume bleiben.
  PV: externen Wetterwidget-Identifier in zwei Skripten ohne Änderung
  des resultierenden JS-URLs trennen. Installationsskript niemals ausführen.
- Altlicht: Abhängigkeitsvorschau inklusive Variablenaktionen. Bestehende
  globale Lichtstatus-Ausgaben und Dimmereignisse bleiben erhalten, bis
  ein vollständiger gleichwertiger Ersatz und alle Verbraucher geklärt sind.
- Nach Update: Korrekturbutton, Licht Theke aus/ein und Rückmeldung prüfen,
  WLED OG prüfen, neuen Hausanalyseexport und Integrity-Check ausführen.
