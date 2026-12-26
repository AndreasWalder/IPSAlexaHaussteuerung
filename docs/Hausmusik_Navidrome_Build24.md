# Hausmusik Build 24 – dynamische Navidrome-Suche

Die Erweiterung ist unabhängig von der Haussteuerung. Der bisherige
Hausmusik-Schalter und der neue Navidrome-Schalter müssen beide aktiv sein.
Bereits konfigurierte einzelne Streams funktionieren weiterhin und haben
Vorrang. Keine Änderungen an RoomsCatalog, KNX, APL oder vorhandenen Alexa-
Intent-Zuordnungen. Kein neuer Amazon-Musik-Skill erforderlich.

**Funktionsumfang:** Suche nach Titel, Künstler und Album, Zufallstitel und
Auswahl des ersten Titels einer exakt benannten Playlist. Der AudioPlayer
spielt den ausgewählten Titel auf dem angesprochenen Echo. Automatische
Playlist-Fortsetzung, Multiroom und eine APL-Musikoberfläche sind noch nicht
enthalten. Patami-Eventzustellung und tatsächliche Echo-Wiedergabe müssen
am bestehenden System bestätigt werden.

Nur eigene bzw. zur privaten Wiedergabe autorisierte Medien der eigenen
Navidrome-Bibliothek verwenden. Keine öffentlichen Musikdienste weiterleiten.

## Architektur

- Symcon fragt ausschließlich die konfigurierte private IPv4-Adresse von
  Navidrome mit der Subsonic-API ab. Es verwendet die Subsonic-Token-
  Authentifizierung und keine öffentlichen API-URLs.
- Ein separater Bridge-Container auf der Synology nimmt ausschließlich an
  127.0.0.1:5081 signierte GET/HEAD-Anfragen für einzelne Titel-IDs an.
  Er ruft nur den fest vorgegebenen privaten Navidrome-Streaming-Endpunkt
  auf und fordert MP3 mit maximal 192 kbit/s an.
- Der vorhandene Caddy-Filter an 127.0.0.1:5080 leitet ausschließlich
  `/hausmusik/v1/audio/*` (GET/HEAD) an die neue Bridge weiter. DSM bleibt der
  HTTPS-Endpunkt mit gültigem Zertifikat auf öffentlichem Port 443.
- Der URL-Pfad enthält Titel-ID, Ablaufzeit und eine HMAC-SHA256-Signatur;
  keine Navidrome-Benutzerdaten. Der Link ist 30 Minuten gültig und bis dahin
  als Bearer-Link wiederverwendbar. Ein laufender Stream kann darüber hinaus
  fortgesetzt werden; neue Anfragen nach Ablauf werden abgelehnt. Keine
  Ordnerfreigabe, keine öffentliche Subsonic-API, keine öffentliche Suche.
  HTTPS schützt den externen Transport. Der interne HTTP-Aufruf benötigt
  ein vertrauenswürdiges privates LAN; HTTPS mit vertrauenswürdigem
  Zertifikat ist ebenfalls möglich.
- Beide Komponenten benötigen denselben lokalen Signaturschlüssel.
  Zugriff auf die Schlüssel, NAS-Umgebungsdatei, Symcon-Konfiguration,
  Reverse-Proxy-Logs und öffentliche Bearer-URLs auf Administratoren
  beschränken. Bei Verlust Schlüssel auf beiden Seiten rotieren.

## 1. Navidrome vorbereiten

Der vorhandene Container bleibt bestehen. Die bestehende read-only
Zuordnung vom Synology-Musikordner nach `/music` wird weiterverwendet.

Im Navidrome-Webinterface einen separaten normalen Benutzer für Hausmusik
anlegen (kein Administrator); ihm die gewünschte Bibliothek zuweisen und
sicherstellen, dass benötigte Playlists für diesen Benutzer sichtbar sind.
Alternativ ein bereits vorhandenes nicht-administratives Konto benutzen.
Ein starkes eigenes Passwort wählen, keine Amazon- oder Symcon-Zugangsdaten.

## 2. Zwei Dateien auf die Synology kopieren

Im bestehenden Projektordner (normalerweise `/volume1/docker/hausmusik`):

- `integrations/hausmusik/hausmusik-bridge.py` als `hausmusik-bridge.py`.
- `integrations/hausmusik/hausmusik-bridge.env.example` als
  `hausmusik-bridge.env` kopieren.

Die Python-Datei muss für den unprivilegierten Container lesbar sein.
Die Environment-Datei nur lokal für Administratoren zugänglich machen.
Sie enthält Zugangsdaten und darf niemals nach GitHub oder in den Chat.

Signaturschlüssel lokal mit PowerShell generieren:

```powershell
$bytes = New-Object byte[] 32
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
$rng.GetBytes($bytes)
$rng.Dispose()
([BitConverter]::ToString($bytes)).Replace("-", "").ToLower()
```

Diesen zufälligen 64-stelligen Hex-Wert einmal erzeugen und sowohl in der
Environment-Datei als auch in IP-Symcon hinterlegen. Platzhalter in der
Environment-Datei ersetzen:

```dotenv
HAUSMUSIK_NAVIDROME_URL=http://PRIVATE_NAS_IP:4533
HAUSMUSIK_NAVIDROME_USER=LOCAL_NAVIDROME_USER
HAUSMUSIK_NAVIDROME_PASSWORD=CHANGE_ME
HAUSMUSIK_SIGNING_SECRET=REPLACE_WITH_64_RANDOM_HEX_CHARACTERS
```

Ein starkes zufälliges Passwort aus alphanumerischen Zeichen erleichtert
die Env-Datei-Eingabe. Bei Sonderzeichen gelten die Compose-Regeln für
env_file (z. B. einfache Anführungszeichen für literale Dollarzeichen).
Keinen anderen bestehenden Container umkonfigurieren.

## 3. Compose ergänzen

Sichere die bestehende docker-compose.yml und Caddyfile.synology.
Den vollständigen Service in `integrations/hausmusik/compose.fragment.yaml`
unter dem bestehenden `services:` ergänzen. Die drei bestehenden Services
bleiben unverändert. Kein `ports:` und keine weitere Router-Freigabe
einrichten! Die Bridge benötigt keinen Mount des Musikordners und keinen
Docker-Socket.

## 4. Caddy ergänzen

Innerhalb des bestehenden lokalen `http://:5080 { ... }`-Blocks, vor dem
letzten 404-Fallback, `integrations/hausmusik/Caddyfile.fragment` einfügen.
Die vorhandenen Routen unverändert lassen. Nur der vorhandene öffentliche
HTTPS-Domainname über DSM-Caddy wird verwendet.

Caddy-Konfiguration validieren, bevor der Proxy neu gestartet wird, z. B. im
Caddy-Containerterminal:

```sh
caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
```

Im Container Manager die neue Bridge herstellen und Caddy neu laden.
Wenn SSH verwendet wird: im Projektordner
`docker compose up -d --no-deps hausmusik-bridge alexa-proxy`.
Bei einem in-place geänderten Caddyfile kann zusätzlich
`docker compose restart alexa-proxy` erforderlich sein. Andere Container
nicht unnötig neu starten.

Checks:

- Im Caddy-Containerterminal: `wget -qO- http://127.0.0.1:5081/healthz`
  ergibt `ok`. Der Healthcheck prüft nur, ob die Bridge lauscht.
- Außerhalb des LAN: `curl.exe -I https://DEIN-HTTPS-HOST/hausmusik/v1/audio/test`
  muss HTTP **403** ergeben. Die nicht signierte Anfrage darf keinerlei
  Audio liefern. **404** bedeutet typischerweise fehlende Caddy-Route;
  **502** deutet auf die Bridge-Verbindung hin.
- Die interne Navidrome-URL und Port 4533 dürfen niemals eine WAN-
  Weiterleitung erhalten. Keine anderen Pfade oder die ganze Bibliothek
  freigeben. Die Bridge-Health-Route nicht per Caddy freigeben.

## 5. Symcon Build 24

Im Modul IPSAlexaHaussteuerung / Hausmusik:

- Hausmusik aktivieren: Ja.
- Erlaubter DNS-Hostname: der bestehende öffentliche HTTPS-Hostname,
  ohne Schema, Port oder Pfad.
- Navidrome-Suche aktivieren: Ja.
- Lokale Navidrome-URL: die private NAS-Adresse mit Port, wie in der
  Environment-Datei; keine Pfade, keine Zugangsdaten in der URL.
- Navidrome-Benutzer und -Passwort wie oben.
- Signaturschlüssel exakt wie in der Bridge-Datei eingeben.
- Test-Alias: `test`, eigene Streamliste kann leer bleiben.
- Änderungen übernehmen und auf **NAVIDROME VERBINDUNG TESTEN** klicken.
  Der Test prüft die Anmeldung lokal und das Format des DNS-Hostnamens
  und Schlüssels, nicht den externen Proxy oder die Echo-Wiedergabe.

## 6. Vorhandener Alexa-Skill und Sprachtest

Wenn die drei Intents bereits eingerichtet sind, müssen keine neuen
Patami-Zuordnungen erstellt werden. Andernfalls die drei Intent-Objekte
aus `docs/Hausmusik_Intents_de-DE.json` in das **bestehende**
de-DE-Interaktionsmodell ergänzen (nicht ersetzen) und Model bauen.
Bei schon vorhandenen Intents nur zusätzliche Samples ergänzen,
kein doppeltes Intent-Objekt anlegen. Über die bestehende
Alexa-Intent-Synchronisierung bzw. manuell dem Action-Skript zuordnen.

Beispiele mit den vorhandenen Samples:

- „Alexa, frage Haussteuerung, starte Hausmusik Test.“ (ein Zufallstitel)
- „Alexa, frage Haussteuerung, spiele Hausmusik Musik von [Künstler].“
- „Alexa, frage Haussteuerung, spiele Musik von [Künstler].“
- „Alexa, frage Haussteuerung, spiele Hausmusik [Titel].“
- „Alexa, frage Haussteuerung, spiele Hausmusik zufällige Musik.“
- „Alexa, frage Haussteuerung, spiele Hausmusik Playlist [Name].“
  (erster Titel der exakt benannten Playlist)
- „Alexa, stopp.“

Symcon-Log: `Hausmusik.directive nav_play_sent` bedeutet, dass die
AudioPlayer-Directive erstellt wurde, **nicht**, dass Alexa sie ausgeführt
hat. `Hausmusik.event AudioPlayer.PlaybackStarted` ist ein empfangenes
Start-Ereignis, sofern das Patami-Gateway dieses an Action weiterleitet.
`nav_config`, `nav_no_match`, `nav_lookup_failed` sind neutrale
Diagnosecodes. Private URLs und Schlüssel nicht in Logs oder im Chat teilen.

Rollback: Navidrome-Suche deaktivieren. Die einzelnen Streams aus Build 23
funktionieren weiterhin. Caddy-Route und Bridge entfernen, wenn der
öffentliche Streaming-Zugang nicht mehr benötigt wird.

Referenzen:
- https://navidrome.org/docs/developers/subsonic-api/
- https://subsonic.org/pages/api.jsp
- https://developer.amazon.com/en-US/docs/alexa/custom-skills/audioplayer-interface-reference.html
