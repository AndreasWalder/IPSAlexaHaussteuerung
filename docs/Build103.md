# Build 103 – ETS Licht-Rückmeldungen und passive Übergangsdiagnose

## ETS Stand 30.12.2026
Die 17 neuen Adressen 1/4/65–81 sind in ETS und Symcon vorhanden. Die neuen Value-Variablen hatten noch keinen Update-Zeitstempel. Archiv-Einträge waren im settings-Export nicht enthalten; der neue Live-Check zeigt den tatsächlichen Archivstatus.

**ETS-Korrektur zwingend:** Aktor 1.1.62, Objekt 16 (HUE Wohnzimmer rechts) wieder auf 1/4/39, Objekt 17 (HUE Wohnzimmer Mitte rechts) wieder auf 1/4/40. Entferne dort 1/4/80 bzw. 1/4/81. Aktor 1.1.78, Objekt 16 (OG Stiegenhaus LED Decke Schiff 1 Status) auf 1/4/80, Objekt 17 (Schiff 2 Status) auf 1/4/81. Die beiden neuen Adressen bleiben im Build 103 aus der Katalogmigration ausgeschlossen, bis ein neuer ETS-Export vorliegt. Geräte anschließend programmieren. Taster-Rückmeldeobjekte 1.1.47 #6/#11, 1.1.41 #51 sowie weitere betroffene Taster auf die korrekte Einzel- oder Gesamtquelle prüfen; Schaltadressen nicht ändern.

## RoomsCatalog
Unter Adaptive Lichtsteuerung (RoomsCatalog EDIT): neue ETS-Lichtstatus prüfen; geprüfte ETS-Lichtstatus in EDIT vorbereiten. 12 Katalogeinträge aus dem bisherigen Export werden bei identischer Zuordnung vorbereitet. Einzelrückmeldungen behalten alle Schaltbefehle. Keyboard 1/4/41 wird aus A/D berechnet, Wohnzimmer Gesamtstatus benutzt anschließend beide physischen Quellen direkt (kein Publisher-Zyklus). Küche Theke/Schlange, Außen Blumentrog und Außen Deckenlicht erhalten getrennte lokale Gesamtstatus (ALL_ON), nie eine Schaltvariable als Ausgabe. Alte 1/4/25 ist nur Schlange, alte 1/4/16 ist kein physischer Status mehr und wird nicht auf KNX beschrieben. Freigabe und Übernahme nach PROD bleiben bewusst getrennt. Bestehende Status-Publisher-Freigaben werden nicht verändert. Vor PROD alle Statusquellen am realen Licht prüfen.

## Adaptive Lichtsteuerung
Passiver Wechsel Tag→Nacht erkennt zurückgebliebene Tageskanäle OG Gang vorne und Stiegenhaus Deckenlicht. Kein Gruppen-AUS, da die Tag-/Nachtgruppen gemeinsame Verbraucher besitzen. Wartezeit konfigurierbar (90 s). Kein fälschlicher Wechsel beim ersten Start. OG Bad: beobachteter Sperrwunsch + Bewegungsaktivität; 30 Minuten konfigurierbare Ruhezeit, weitere Räume/Szenen als Liste. Jeder Bewegungspuls (auch beobachtetes späteres AUS-Update) setzt den Ruhezeitraum zurück. Bei fehlenden Werten oder Beobachtungslücke keine automatische Freigabe. Kein Licht-AUS, kein Szenen-AUS/EIN, kein Aufheben der Sperre: tatsächliche Abwesenheit und sicherer Rückkehrpfad müssen zuerst bestätigt sein. Ergebnisse und ETS-Archiv-/Statusprüfung in Hausanalyse integriert.

## Test
Lokale PHP-Lint-Prüfung, Wechsel-/Szenen-/Katalogfixtures, bestehende Status-Publisher-, Diagnose-, Formular-, Sprach- und Jalousie-Tests. Physische Geräte/ETS und Symcon-Instanzformulare müssen vor Verwendung am Haus geprüft werden.
