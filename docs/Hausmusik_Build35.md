# Build 35 – Systemdiagnose und aktuelle Wiedergabe

Keine Änderung an Patami, Alexa-Interaktionsmodell, Action-Skript, Caddy,
Navidrome-Zugangsdaten oder den Dateien auf der Synology.

## Systemdiagnose

Hausmusik-Instanz öffnen, unter Systemdiagnose die Schaltfläche **Systemprüfung
starten** verwenden. Die Prüfung ist lesend, spielt keine Musik ab, lädt keine
Audiodatei herunter und ändert keinen Gerätezustand. Sie kann einige Sekunden
dauern. Die Ergebnisse werden als datierte Momentaufnahme gespeichert.
Normale Aufrufe der Konfiguration oder Visualisierung lösen keine neuen
Netzwerkprüfungen oder Bibliothekszählungen aus.

- Navidrome-Ping mit bestehender Anmeldung, Serverversion und lokale Adresse.
- Formale Proxy-/Signaturschlüsselprüfung, HTTPS-HEAD zur absichtlich ungültigen
  Signatur (erwartet 403), HEAD für einen tatsächlich vorhandenen Bibliothekstitel
  (erwartet 200/206 und Audio-Content-Type). Kein Passwort oder Streamlink im
  Bericht. Kein Redirect. Der TLS-Backend muss das Enddatum liefern können;
  andernfalls ist es als nicht geprüft gekennzeichnet.
- Firewall, tatsächliche Kontorechte und normale Patami-Signaturprüfung sind
  aus diesen Checks nicht ableitbar und müssen separat überprüft werden.
- OpenSubsonic-Leerbibliothekssuche mit Pagination, eindeutige Künstler-/Album-/
  Titel-IDs, maximal 40 Seiten und ein 12-Sekunden-Zeitbudget für die Zählung.
  Bei Abbruch/Serverfehler werden Mindestzahlen angezeigt, nicht Vollständigkeit
  behauptet. Neue Titel: vom Server gemeldetes created-Datum in den letzten
  30 Tagen, maximal 30 Titel angezeigt (keine absoluten NAS-Dateipfade).
  Bei fehlenden Datumsangaben oder Teilzählung ist die Erfassung eingeschränkt.
- Echo-Übersicht umfasst auch inaktive konfigurierte Echo-Remote-Instanzen.
  Status ist ausschließlich der letzte Hausmusik-Status, nicht die Wiedergabe
  fremder Skills oder Amazon Music. Nicht zugeordnete Alexa-Sitzungen werden
  separat und ohne Steuerbutton dargestellt.
- Letzte 80 relevante automatische Übergangsereignisse und Playback-Fehler
  mit Ergebnis, Zeit, Echo (soweit bekannt) und Titel. Verspätete Callbacks alter
  Tokens werden weiterhin ignoriert. Fehlende Rückmeldungen (Start / Übergang
  > 45 Sekunden; nach erwartetem Titelende mit Toleranz) sind Warnungen, keine
  künstlich erzeugten Fehler oder Stop-Befehle.

## Musikvisualisierung

Auf Echo Show beim Öffnen oben den laufenden/zuletzt bekannten Titel des
ansprechenden Geräts anzeigen. Der Aktualisieren-Button liest den aktuellen
Zustand erneut. Keine Kombination von AudioPlayer und APL-Render. Die von
Alexa gemeldete Unterbrechung für einen Sprachbefehl wird als solche angezeigt.
In der Symcon-Kachel sitzt der Player jetzt vor der Bibliothek. Beim Öffnen
wird ein eindeutig laufendes, zugeordnetes Echo vorausgewählt, sonst das
Standard-Echo. Die Liste zeigt alle Geräte, einschließlich nicht zugeordneter
Sitzungen. Position während bestätigter Wiedergabe ist als Schätzung markiert.
Ein unbekanntes Echo kann man nicht automatisch der richtigen Symcon-ID zuordnen.

## Plex

Plex und Navidrome können denselben Musikordner lesen; keine Musikdateien
verdoppeln. Plex als alternative Quelle erfordert eine getrennte API-/Token-
Integration und sichere Stream-Weiterleitung. Videos (eigene/autorisierte)
sind über VideoApp.Launch auf unterstützten Echo-Show-Geräten grundsätzlich
möglich, aber nicht Teil dieses Builds. Vorher Video-Interface, Formate,
Transcoding-Leistung und eine getrennte abgesicherte Video-Route testen.
