# Build 121 – KNX-Verkehr und Bewässerungsdiagnose

## Update
IPSAlexaHaussteuerung aktualisieren, Hausdiagnose #30248 öffnen und **Diagnose + Inventar aktualisieren** ausführen. Die Hausdiagnose bleibt passiv. RoomsCatalog EDIT/PROD und die Wintersperre 15.10.–30.04. werden nicht geändert.

## Einmalige Wartung
Im Bereich **KNX-Optimierung – einmalige Wartung** die Skriptstände ansehen und **KNX Temperatur und Zeit optimieren (Backup)** auswählen. Nur bei exakt bekanntem Skripttext, unveränderten Ereignissen und passenden KNX-Zielen wird installiert. Originale werden unter IAHLegacyBackups im Symcon-Kernelverzeichnis abgelegt. Es wird kein Skript durch den Installer ausgeführt.
- #46420: identischer formatierter Temperaturtext wird innerhalb von 15 Minuten nach bestätigtem lokalem Variablenupdate nicht erneut gesendet. Geänderte Texte werden normal verarbeitet. Keine zusätzlichen Timer oder verzögerten Schreibaufträge.
- #21549: Uhrzeit 5/0/1 bleibt minütlich; Netzteil-Uhrzeit alle fünf Minuten (Minute 3 modulo 5), Wochentag stündlich, Datum bei Bedarf. Getrennte, adressbezogene Fehlerdiagnose ohne Sofortwiederholung.
- #41184 Windgeschwindigkeit sowie #36344 Gateway bleiben unverändert.

## KNX und ETS
Unter **Bewässerung – auffällige zyklische Telegramme** werden gleichartige Schreibsequenzen aus dem begrenzten Journal erkannt. Extrapolation ist kein gemessener Tageswert. MDT AKU-1616.03, PA 1.1.88, Kanal K, GA 7/1/11: im ausgewerteten ETS-Stand Statuszyklus 10 s. In ETS manuell 0 s prüfen, sofern kein Verbraucher auf zyklischen Status angewiesen ist. Keine ETS-Änderung im Modul.
Der Gesamtexport enthält knxTraffic121.timeouts mit Skriptzuordnung und getrennten expliziten GA-Fehlermarkern. Die Route ist kein Nachweis der Fehlerursache.

## Bewässerungsarchiv
**Bewässerungsarchiv aktualisieren** oder Gesamtexport. Nur lesend, 366 Tage, max. 256 Archivwerte je bestätigter Pumpen-/Kreisstatusvariable; weiches Zeitbudget zwischen Abfragen. Keine Archivabfrage aus dem Observe-Timer. Nur vollständig beobachtete AUS–EIN–AUS-Flanken ergeben Laufzeiten. Fehlende, mehrdeutige oder begrenzte Daten werden gekennzeichnet. Lokale Modulzustände sind keine unabhängigen Ventil-/Pumpenrückmeldungen. Keine jährliche Vollständigkeit garantiert.
