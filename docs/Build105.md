# Build 105 – ETS-Lichtstatus, Katalogmigration und ABB-Priorität

- RoomsCatalog-Konfigurator → Adaptive Lichtsteuerung → **Build 105 – ETS-Lichtstatus jetzt übernehmen (EDIT + PROD wenn synchron)**. Vorschau optional. Vorher ungespeicherte Formulareingaben speichern. Der aktuelle Katalog wird frisch geprüft, gesichert und aktualisiert; bei abweichendem EDIT wird PROD nicht automatisch überschrieben.
- Bereits konfigurierte lokale Gesamtstatus bleiben erhalten. Konflikte einzelner lokaler Ausgaben werden angezeigt und blockieren nicht andere eindeutige Zuordnungen.
- Hobbyraum Tür: bestehender Schaltweg bleibt erhalten, separate Rückmeldung 1/4/7 wird nur bei Live-Validierung von Quelle und Befehl zugeordnet.
- ABB DPT2: Funktionswert und Steuerungsbit getrennt lesend auswerten. Zwangsführung bzw. unklarer Prioritätsstatus blockiert den entsprechenden Automatikvorschlag im Analysemodus. Keine DPT2-Statusadresse wird geschrieben; bestehende Schaltwege bleiben unverändert.
- Lichtstatus zeigt Zeitpunkte für Rückmeldung/Schaltwert, Gruppenabweichungen und Priorität. Vollständiger Hausanalyse-Export enthält ON/OFF-Belege aus der begrenzten KNX-Beobachtung, getrennte ABB-Prioritätsquellen sowie EIB-Gateway-KeepAlive-Meldungen. Fehlende Stichprobe ist kein Defektbeweis.
- Neue Statusverbraucher bleiben zunächst lesend. Keine Schalt-/Fahraktion, keine Aktivierung einer neuen Lichtautomatik und keine Änderung von ETS, Szenenskripten, Jalousien oder Heizungslogik.
- Letzter bereitgestellter Katalog (Build 104): Plan mit 13 Änderungen bei erfolgreicher Live-Validierung, erneuter Lauf ohne Änderungen. Die jüngsten ETS-Programmierungen sind erst durch einen neuen Hausanalyse-Export bzw. ETS-Export physisch bestätigbar.
