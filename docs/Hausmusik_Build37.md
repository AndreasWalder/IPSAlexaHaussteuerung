# Build 37 – Navidrome und Plex unabhängig aktivieren

In Hausmusik stehen nun drei aufeinanderfolgende Bereiche zur Verfügung:
* **Hausmusik – Allgemein:** Hauptschalter und Warteschlange.
* **Navidrome – Musikbibliothek & Synology:** eigener Aktiv-Schalter, URL,
  Benutzer, Passwort, HTTPS-Proxy-Hostname, Signaturschlüssel, Verbindungstest.
* **Plex – Musikbibliothek & Synology:** eigener Aktiv-Schalter, private URL,
  Token, Musikbibliotheks-ID, HTTPS-Proxy-Hostname (leer = bisheriger
  Navidrome-Hostname), eigener Signaturschlüssel, Verbindungstest und
  optional Video-Pilot mit eigener Bibliotheks-ID.

Die alte Auswahl "Musikquelle" ist nicht mehr notwendig. Beide Schalter
können gleichzeitig eingeschaltet werden. Die bisherige Navidrome-
Konfiguration bleibt erhalten. Plex startet standardmäßig deaktiviert;
wer bereits in Build 36 Plex eingerichtet hat, muss einmal Plex aktiv
einschalten. Zugangsdaten und Bibliotheks-IDs bleiben erhalten.
Für Plex-Musik muss die gemeinsame Warteschlange aktiv sein.

In der Symcon-Kachel und der nativen Alexa-Übersicht kann zwischen den
aktiven Bibliotheken gewechselt werden. Titel können aus beiden Quellen
in einer Warteschlange stehen; Bibliothek, Favoriten und Verlauf werden
quellenbezogen angezeigt. Unqualifizierte Sprachsuchen probieren zuerst
Navidrome, dann Plex, wenn kein eindeutiger abspielbarer Treffer gefunden
wurde oder Navidrome nicht erreichbar ist. Die Zusätze "auf Plex" bzw.
"auf Navidrome" sind explizite Quellenangaben (Spracherkennung am Gerät
prüfen). Ein ausgeschalteter Anbieter stellt keine neuen Streams bereit;
ein bereits ausgestellter Link wird dadurch nicht rückwirkend ungültig.
Systemprüfung zeigt beide aktivierten Quellen separat.

Keine Änderungen an Patami, Alexa-Interaktionsmodell, Caddy, Navidrome
oder Plex-Bridge. Die [Plex-Proxy-Einrichtung](Hausmusik_Build36.md)
bleibt erforderlich, jedoch wird in Schritt 3 statt der Quellen-Auswahl
der neue Aktiv-Schalter gesetzt. Audio-/Videolimits aus Build 36 gelten
weiterhin. Tatsächliche Plex-Wiedergabe muss vor Ort bestätigt werden.
