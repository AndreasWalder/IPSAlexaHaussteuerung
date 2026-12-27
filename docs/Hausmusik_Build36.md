# Build 36 – Plex als optionale Medienquelle

Navidrome bleibt die Standard-Musikquelle. Patami, Alexa-Intents, vorhandene
Synology-Dateien, die bestehenden Navidrome-Einstellungen und der Musikproxy
auf Port 5081 bleiben unverändert. Nur der bekannte, automatisch generierte
Hausmusik-Block im Action-Skript wird für das optionale VideoApp-Interface
erweitert. Individuell geänderte Blöcke werden nicht überschrieben.

## 1. In Symcon Plex vorbereiten

1. Modul IPSAlexaHaussteuerung auf Build 36 aktualisieren. Hausmusik öffnen.
   Keine erneute Übernahme alter Einstellungen erforderlich.
2. Unter **Plex – Musik & Video (optional)** die lokale Plex-Server-URL,
   z. B. `http://192.168.1.10:32400` (anpassen), und ein Plex-Zugriffstoken
   eines möglichst eingeschränkten Kontos eintragen. Das Token niemals in
   Chat, URL, GitHub oder Diagnose kopieren. Einen dedizierten Benutzer mit
   ausschließlich den freigegebenen Bibliotheken empfehlen wir.
3. Übernehmen. **Plex-Verbindung testen / Bibliotheks-IDs anzeigen** klicken.
   ID der Bibliothek vom Typ `artist` als Musikbibliothek eintragen.
   Video: optional die ID einer einzigen Film- (`movie`) oder
   Serienbibliothek (`show`) wählen; zunächst deaktiviert lassen.
4. Einen neuen unabhängigen zufälligen 64-stelligen Hex-Schlüssel erstellen,
   beispielsweise in PowerShell mit:
   ```powershell
   $b = New-Object byte[] 32
   $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
   $rng.GetBytes($b)
   ($b | ForEach-Object { $_.ToString("x2") }) -join ""
   $rng.Dispose()
   ```
   In Symcon als Plex-Proxy-Signaturschlüssel speichern.
   Musikquelle noch nicht umstellen, bevor der Proxy bereit ist.

## 2. Synology – nur ergänzen

Im bestehenden Projektordner `/volume1/docker/hausmusik/`:

* [plex-bridge.py](../integrations/hausmusik/plex-bridge.py) speichern.
* [plex-bridge.env.example](../integrations/hausmusik/plex-bridge.env.example)
  als `plex-bridge.env` kopieren. Lokale URL, Token, denselben neuen Schlüssel
  und dieselben Bibliotheks-IDs wie in Symcon einsetzen. Video-ID zunächst 0.
  Die Datei privat halten und nicht in Git einchecken.
* Den Dienst aus [plex-compose.fragment.yaml](../integrations/hausmusik/plex-compose.fragment.yaml)
  unter dem vorhandenen `services:` ergänzen.
* Den Block aus [plex-Caddyfile.fragment](../integrations/hausmusik/plex-Caddyfile.fragment)
  in den vorhandenen `http://:5080 { ... }`-Block vor der abschließenden
  Catch-all-Route einfügen. Vorhandene Routen NICHT entfernen.
* Projektänderungen anwenden. Port 5082 bleibt auf 127.0.0.1 gebunden;
  keine zusätzliche Router-Portfreigabe. Der bestehende öffentliche
  HTTPS-Hostname auf Port 443 wird weiterverwendet.

Der neue Bridge-Dienst prüft Signatur und Ablaufzeit, Bibliotheks-ID,
Medientyp, Codec, genau einen Part sowie den lokalen Plex-Pfad. Er akzeptiert
GET/HEAD und einzelne Byte-Ranges, verwendet das Plex-Token intern im Header
und folgt keinen Redirects. Stream-URLs enthalten nur kurzlebige
Berechtigungen, keine Plex-Zugangsdaten. URLs sind während ihrer Gültigkeit
verwendbare Berechtigungen (Audio 30 Minuten, Video 3 Stunden); keine
öffentlichen Caddy-Access-Logs für diese Route aktivieren. Plex selbst
nicht ins Internet freigeben. HTTP innerhalb des LAN nur in vertrauenswürdigem
Netz; HTTPS verwendet echte Zertifikatsprüfung. Kein Abschalten der TLS-Prüfung.

## 3. Musik testen

1. In Hausmusik Musikquelle Plex wählen, Musikwarteschlange aktiviert lassen.
2. Übernehmen und **Systemprüfung starten**. Plex-Anmeldung,
   Bibliothekszahlen, neue Titel (begrenzte Erfassung), TLS/Zertifikat,
   ungültige Signatur (403) und signierte HEAD-Probe beachten.
3. In der Symcon-Musikübersicht einen einzelnen Echo auswählen und einen
   kompatiblen Titel starten. Alternativ auf Echo Show Hausmusik öffnen.
4. Künstler, Alben, Titel, Playlists, Zufall, Favoriten, Warteschlange und
   Standard-Wiedergabesteuerung verwenden. Sprachbefehle wie
   „spiele Musik von …“ laufen über das unveränderte Haussteuerungsmodell.
5. Navidrome kann jederzeit wieder ausgewählt werden. Bestehende
   Warteschlangen behalten ihre Quelle; bei einem Server-/Bibliothekswechsel
   vorher die alte Wiedergabe stoppen. Favoriten/Verlauf werden nach Quelle
   gefiltert, nicht gelöscht.

**Direct Play:** MP3 und AAC/M4A. Andere Audioformate werden nicht transcodiert,
sondern bei der Warteschlangenbildung ausgelassen; direkte Auswahl eines
ungeeigneten Titels startet keinen anderen Titel. Maximal 200 Titel pro
Warteschlange, bis zu 501 Einträge in verschachtelten Album-/Playlistlisten.
Plex-Playlists werden nicht verändert. Metadaten/UI können auch ungeeignete
Dateien anzeigen. Plex-Zählung umfasst die Bibliothek, nicht nur Direct Play.
Der Musikplayer zeigt den letzten bestätigten Hausmusik-Status; fremde Skills
oder Plex-Wiedergaben anderer Clients sind nicht enthalten.

## 4. Video-Pilot (separat)

Erst nach erfolgreichem Musiktest eine Video-Bibliotheks-ID sowohl in Symcon
als auch in `plex-bridge.env` setzen, Bridge neu starten und
**Plex-Videos auf Echo Show aktivieren** in Symcon übernehmen.
Im Alexa Developer Portal des vorhandenen Custom Skills ggf. das
VideoApp-Interface aktivieren und Modell speichern/builden. Unterstützte
Echo Shows melden VideoApp als Interface. Hausmusik → Videos → Titel
antippen. In der Symcon-Kachel können Videos durchsucht werden; gestartet
wird bewusst nur direkt am Echo Show. Das Sendesignal ist keine
Wiedergabebestätigung. Alexa übernimmt Videoanzeige/Steuerung. Keine
automatische Video-Warteschlange, keine Video-Steuerung aus Symcon.
Plex-Video: ein MP4-Part mit H.264, AAC, höchstens 1280×720. Kein MKV,
HEVC, 4K, keine Transcodierung oder Untertitel-Auswahl. Private Sammlung
bzw. ausdrücklich autorisierte Dateien. Je nach Echo-Show-Modell, Plex-
Version und Audio-/Videoprofil muss dies am Gerät bestätigt werden.
Nur eigene/autorisierte lokale Dateien; kein Abruf aus externen Quellen.
Bei schwarzem Bildschirm oder fehlendem VideoApp die Videofunktion wieder
deaktivieren. Navidrome bleibt davon unberührt.
