# Adaptive Lighting und Home Diagnostics – Analysemodus 0.1

Zwei optionale Module derselben Bibliothek. Beide sind nach Installation deaktiviert. Keines sendet KNX-Lese- oder Schreibtelegramme, RequestAction, Hue-/WLED-Aufrufe oder reale Szenen. Bestehende Taster/Skripte/Alexa-Schaltfunktionen bleiben unverändert.

## Einrichtung

1. Bibliothek aktualisieren; im RoomsCatalog-Konfigurator müssen PROD und EDIT getrennt sein.
2. Instanzen **IPSHomeDiagnostics** und **IPSAdaptiveLighting** anlegen. RoomsCatalog PROD kann automatisch aus genau einer gültigen Konfiguration ermittelt oder gezielt ausgewählt werden. Analyse aktivieren.
3. Optional in KNXDeviceTools den **KNX Traffic Logger** als Instanz anlegen, am vorhandenen KNX-Gateway anschließen und aktivieren. Diagnose wählt genau eine Logger-Instanz automatisch, andernfalls auswählen. LogPath bleibt lokal; Loggeraufbewahrung separat konfigurieren. Der Diagnoselog enthält zum Katalog gemappte Gruppenadressen sowie konfigurierte Gruppenadressen der ausgewählten Licht-Hauptgruppe (Standard 1, -1 deaktiviert). Die Module installieren keinen Logger und ändern kein Gateway.
4. Im RoomsCatalog-Konfigurator den Bereich **Adaptive Lichtsteuerung** öffnen, global/raumweise Einstellungen und pro Katalogeintrag Regeln bearbeiten. EDIT wird nur nach explizitem Speichern geändert und vorher gesichert (bestehende Rotation). Über den bestehenden EDIT→PROD-Button veröffentlichen.
5. Mindestens einen normalen Tages-/Nachtzyklus beobachten, zusätzlich Fehlersituationen mit Taster, Alexa, Hue und WLED nachstellen. Wert **Diagnose JSON Export** kopieren. Der Export enthält Lichtanalyse, soweit eine eindeutige aktuelle adaptive Instanz denselben PROD-Hash benutzt. Kein automatischer Upload, keine Übermittlung an Alexa; nur lokal speichern. Journal rotiert auf maximal fünf Dateien, pro Datei ca. 2 MiB.
6. Optional aggregierte Alexa-Zusammenfassung in IPSHomeDiagnostics freigeben. Fragen z.B. „Gibt es Probleme mit der Lichtsteuerung?“ und „Was meldet die Lichtautomatik?“. Bereits vorhandene Hausfragen müssen aktiviert sein.

## Grenzen

- Keine neue permanente Lampenliste. Konfiguration unter lighting in global, Raum und vorhandenen Geräte-Einträgen. Die dargestellten Zeilen sind abgeleitet; separate Schalter-/Dimmer-/Gruppen-Einträge können physisch zusammengehören. Keine automatische Zusammenlegung.
- Vorgaben werden geerbt. Nur gegenüber dem angezeigten Stand veränderte Werte werden als eigene Einstellung gespeichert. Mit „Vorgaben zurücksetzen“ kann ein Eintrag wieder komplett erben. Szenen sind Namen/Vorschläge, nicht echte Szenen-IDs oder aktivierte Effekte.
- Tag/Nacht anhand lokaler Symcon-Zeit. Bewegung und Lux nur aus ausgewählten Katalogsensoren; kein ableitbarer Istwert = unbekannt. Nachlauf basiert auf beobachteter Bewegung. Kein Abschalten ohne gesicherte Automatik-Sitzung, keine behauptete Erkennung manueller Übersteuerung.
- VM_UPDATE-Ereignisse werden lokal mit Beobachtungszeit gespeichert. KNX-Logger hat Sekundenauflösung. Trace-API ab Symcon 9.1, begrenzt und best effort; keine raw Data-Felder, keine Inhalte von Skripten. Zeitliche Nähe ist kein Nachweis von Kausalität.
- Diagnosehinweise wie gemeinsame Status-/Befehlsvariable oder mehrere Trigger sind keine gesicherten Fehler. Hue/WLED werden nur anhand vorhandener Variablen und zugehöriger Instanzen beobachtet; keine Netzwerkabfragen. Unzugeordnete Hue-/WLED-Variablen und KNX-Lichtinstanzen werden als Kandidaten angezeigt. Wenn im RoomsCatalog-Konfigurator ein ETS-Gruppenadress-XML ausgewählt wurde, wird die Licht-Hauptgruppe passiv abgeglichen; fehlende KNX-Instanzen sind Kandidaten, kein Fehlerbeweis. Für Geräte-/Objektverknüpfungen bleibt die vollständige ETS-Projektanalyse notwendig.
- JSON-Export maximal 500 letzte gefilterte Ereignisse; bei Loggerrotation oder Tail-Begrenzung kann Historie fehlen. Journal enthält lokale Objekt-IDs, gefilterte KNX-GAs und Werte sowie den Gerätebezug und ist daher vertraulich. Keine Rohkonfigurationen, Zugangsdaten oder Skriptinhalte.
- Spätere produktive Freigabe erfordert echte Rückmeldung, manuelle Vorranglogik, Befehls-/Status-Korrelation und verifizierte Tests je Raum; in dieser Version existiert bewusst kein produktiver Betriebsmodus.
