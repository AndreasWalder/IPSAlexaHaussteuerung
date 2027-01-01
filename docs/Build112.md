# Build 112 – Zentrale Lichtstatus-Auswertung (01.01.2027)

- Eine frische, an den aktuellen PROD-Katalog gebundene Übersicht nach Etage,
  Raum und Lichtkreis. Keine physische Lampenzahl: gleiche Status-IDs,
  Dimmer-Aliase und Gruppen nicht doppelt zählen; explizite Einzelquellen
  von Sammelgruppen ergänzen. Unbekannte, native Schätzwerte, offene Gruppen
  und Steckdosen getrennt anzeigen.
- WLED Gang E/F zählt als ein logischer Verbraucher. Hue Küche Theke,
  WLED Elternzimmer und vorhandene Taster-Statusausgaben bleiben unverändert.
- Lichtstatus-Instanz: vier explizite Bestätigungen für tatsächliche Versorgung
  der WLED Küche-Schlange (1/4/25), Bad Dusche (1/4/48), Bad Whirlpool
  (1/4/49) und Hue Wohnzimmer Schlange (1/4/72). Erst Bestätigung und
  Live-Identitätsprüfung erlauben eine lokale Auswertung. Stromlos = AUS;
  native ON-Caches nach Stromwechsel nur aktuell als Schätzung.
  Keine neuen KNX-Status-Schreibrechte oder Geräteaktionen.
- Wohnzimmer Hue-Gruppe separat bestätigen; native aktuelle Gruppenmeldung
  nur als Schätzung, nicht zusätzlich zählen. TV-Szene und Garderobe
  Zeitautomatik sind keine normalen Licht-Istzustände. Fehlende 1.1.58-
  Rückmeldungen bleiben offen.
- Neue Modulvariablen: Licht – Ganzes Haus, eingeschaltete Lichtkreise,
  Anzahl eingeschaltet, Anzahl unbekannt, Statusliste (HTMLBox).
  -1 für nicht verfügbare Anzahl; Anzeige für WebFront/Kachel verlinkbar.
- Alexa Licht-Statusbereich und Licht-/Allgemein-Widget nutzen die Übersicht.
  Staler/ungültiger Bericht ist unbekannt, nicht ein alter Schaltbefehl.
  Bestehende Schalt-, Dimm- und Jalousieaktionen bleiben unverändert.
- Expliziter Button für Alt-Skript 33564: Quellfingerprint, Zielidentitäten,
  Ereignis- und Referenzprüfung, Originalbackup. Nur bei bestandener Prüfung
  rekursive alte Sammlung durch zentrale read-only Kompatibilitätsbrücke
  ersetzen. IDs 12398/43150 und bestehendes Timerereignis erhalten.
  Bei unbekannten Werten nicht fälschlich Boolean AUS schreiben. Keine
  Löschung; Wohnzimmer/Büro-Dimmer und andere Szenenskripte bleiben erhalten.
- KNX-Zeitüberschreitungen in Hausanalyse nach Route, seit aktuellem Build
  und letztem Auftreten unterscheiden. Keine Änderung der Sendefrequenz.
- Nach Update Status aktualisieren, physische Versorgungen in der
  Instanzkonfiguration bestätigen, dann erneut Status aktualisieren.
  Lichtstatus-Liste und Widgets prüfen, anschließend bewusst Alt-Skript-
  Ablösung wählen. Neue Hausanalyse exportieren.
