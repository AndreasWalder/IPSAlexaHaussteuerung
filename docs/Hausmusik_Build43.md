# Build 43 – Plex-Video wechseln

Bei Build 40–42 wartete die Bridge nach der letzten Segmentanfrage bis zu
120 Sekunden, bevor sie die alte HLS-Sitzung freigab. Eine neue Videoauswahl
währenddessen wurde mit HTTP 503 abgewiesen. Das konnte am Echo Show zu einem
schwarzen Bildschirm führen.

Eine neue, gültig signierte und über die Plex-Metadaten für die konfigurierte
Videobibliothek geprüfte Auswahl darf jetzt die bisherige Bridge-Sitzung
ersetzen. Erst nach erfolgreichem Stop-Aufruf für genau diese alte Sitzung
wird die neue Transcodierung gestartet. Bei einem fehlgeschlagenen Stop bleibt
der Slot reserviert. HEAD-Prüfungen, alte Segment-URLs, veraltete signierte
Wiedergabe-URLs und fremde Bibliotheken können den Wechsel nicht auslösen.
Bei verschiedenen Links aus derselben Sekunde ist die Reihenfolge nicht
eindeutig; erneut auswählen, wenn der Zeitstempel identisch ist.

Es gibt weiterhin maximal eine aktive Plex-Transcodierung dieser Bridge.
Andere Plex-Clients oder Patami werden nicht umkonfiguriert. Weder Zugangsdaten
noch Signaturen oder private Video-Titel werden in die neuen Logs geschrieben.

## Synology: nur eine Datei austauschen

1. Die bisherige `/volume1/docker/hausmusik/plex-bridge.py` sichern.
2. Die Datei aus dem ZIP an derselben Stelle ersetzen.
3. Nur den Plex-Bridge-Container neu erstellen bzw. starten. Keine Änderung
   an `plex-bridge.env`, Caddy, Compose, Navidrome, Music Assistant oder Patami.
   Über SSH optional:
   
       cd /volume1/docker/hausmusik
       sudo docker compose up -d --no-deps --force-recreate plex-bridge

4. In Symcon Systemprüfung ausführen. Die bisherige Build-42-Videoantwort
   bleibt kompatibel; Build 43 enthält das gleiche Update im Repository.
5. Am Echo Show ein Video starten, zur Hausmusik zurückkehren, ein anderes
   Video auswählen. Kein Warten auf das alte Leerlauf-Timeout erforderlich,
   sofern Plex den Stop bestätigt.
6. Im Containerprotokoll sollte stehen:

       Hausmusik Plex HLS: switching video, stopping previous session
       Hausmusik Plex HLS: previous session stopped
       Hausmusik Plex HLS: manifest ready, target=720p

Diese Meldungen bestätigen die Übergabe der Sitzungen, nicht die tatsächliche
Darstellung auf dem Echo Show. Bei Fehlern stehen zusätzlich sichere Hinweise
zur Stufe, etwa „previous stop failed“ oder „media playlist failed HTTP 502“,
im Log. Die tatsächliche Wiedergabe auf einem Echo muss vor Ort geprüft werden.
