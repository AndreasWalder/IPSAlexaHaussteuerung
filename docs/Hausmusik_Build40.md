# Hausmusik Build 40 – optionale Plex-Video-Transcodierung

Die vorhandene Plex-Musikwiedergabe, Navidrome, Music Assistant und Patami bleiben unverändert. Die Transcodierung nutzt Plex Media Server zur Laufzeit über HLS (H.264/AAC, MPEG-TS); Originaldateien werden nicht geändert. Direkt kompatible Videos werden weiterhin direkt abgespielt. Das neue Verfahren ist ein Pilot für kompatible Echo Show mit VideoApp: keine Garantie für jedes Echo-Modell, jeden Plex-Server oder 1080p.

## Synology – nur die vorhandene Plex-Bridge aktualisieren

1. Im Container Manager oder über File Station die bisherige `/volume1/docker/hausmusik/plex-bridge.py` sichern.
2. Die neue `plex-bridge.py` aus diesem Build an dieselbe Stelle kopieren (alte Datei ersetzen).
3. Die **bestehende** `plex-bridge.env` öffnen und die folgenden beiden Zeilen ergänzen bzw. vorhandene Werte ersetzen. Nicht die ganze ENV austauschen! Token, Signaturschlüssel, lokale Plex-Adresse und Bibliotheks-IDs behalten.

    HAUSMUSIK_PLEX_TRANSCODE_ENABLED=1
    HAUSMUSIK_PLEX_TRANSCODE_MAX_QUALITY=720

   Die Video-Bibliotheks-ID muss weiterhin mit Symcon übereinstimmen. Die Bridge bindet nur an die lokale Loopback-Adresse. Der bisherige Caddy-Pfad /hausmusik/v2/plex/* deckt auch die neue Funktion ab. Keine zusätzliche Portfreigabe, keine Änderungen an der Compose-Datei nötig.
4. Nur den Plex-Bridge-Dienst neu erstellen, damit die ENV neu geladen wird. Über SSH im Projektordner (falls genutzt):

    cd /volume1/docker/hausmusik
    sudo docker compose up -d --no-deps --force-recreate plex-bridge

   Alternativ im Container Manager das Projekt mit geänderter ENV aktualisieren, darauf achten, dass der Plex-Bridge-Container neu erstellt wird. Ein bloßer Neustart übernimmt eine veränderte ENV nicht sicher.

## IP-Symcon

1. IPSAlexaHaussteuerung auf Build 40 aktualisieren.
2. Instanz Hausmusik → Plex öffnen. Plex aktiv, Video-Pilot aktiv, passende Videobibliothek-ID.
3. „Inkompatible Videos über Plex transcodieren (HLS-Pilot)“ aktivieren. Zielqualität zunächst 720p (bei hoher NAS-Last: 480p). Speichern.
4. Systemprüfung ausführen. Die Videoformat-Stichprobe zeigt Direkt/HLS/Nicht kompatibel. „HLS-Freigabe“ prüft per signiertem HEAD nur Berechtigung und Metadaten; es startet keine Transcodierung.
5. Am Echo Show Haussteuerung → Hausmusik → Plex → Videos auswählen. Ein inkompatibles Video wird als „HLS – 720p (Ziel)“ angezeigt. Währenddessen im Plex-Dashboard den tatsächlichen Transcode beobachten. Automatische Hardwarebeschleunigung hängt von deinem Plex-Server, dessen Konfiguration und Lizenz ab.

## Sicherheit und Grenzen

* Der Transcode bleibt standardmäßig deaktiviert und muss auf beiden Seiten aktiviert werden.
* Ein signierter HLS-Link gilt maximal drei Stunden; die Bridge prüft die Video-Bibliothek und jede Playlist-/Segmentadresse selbst. Es werden weder Plex-Token noch upstream-Pfade an Alexa weitergereicht.
* Maximal eine aktive Transcode-Sitzung dieser Bridge (andere Plex-Clients werden nicht begrenzt). Bei einer zweiten Sitzung HTTP 503; die erste nach etwa zwei Minuten ohne Abrufe bzw. beim Ablauf beenden lassen. Während einer laufenden Anfrage kann die Freigabe länger dauern.
* 480, 720 und experimentell 1080p sind Obergrenzen der angeforderten Transcodierung, kein gemessener Wiedergabewert; 1080p ist auf NAS/Echo besonders zu testen. Die ENV-Obergrenze muss zur Symcon-Qualität passen.
* HEAD 200 bedeutet keine bestätigte Wiedergabe. HLS-Fehler 502 können auch durch eine inkompatible Plex-Playlist oder Transcoder-Einstellungen entstehen. Keine Sicherheitsprüfung abschalten. Die Bridge protokolliert keine signierten URLs oder Zugangsdaten.
* Nur eigene oder ausdrücklich autorisierte Videos verwenden. Serienbibliotheken/mehrteilige Medien werden nicht vollständig erschlossen; private Film-/Clip-Bibliotheken sind der Pilot.
* Rückkehr zum bisherigen Verhalten: HLS-Schalter in Symcon deaktivieren. Gegebenenfalls ENV auf 0 setzen und Bridge neu erstellen. Die direkte Musik-/Videofunktion bleibt erhalten.
