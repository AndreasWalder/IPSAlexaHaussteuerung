# Hausmusik – Test mit bestehendem Alexa-Custom-Skill

Für Build 24 und die vorhandene Navidrome-Bibliothek: [dynamische Navidrome-Suche](Hausmusik_Navidrome_Build24.md). Diese Anleitung beschreibt weiterhin die optionale einzelne Stream-URL aus Build 23.

## Was dieser Test macht

Kein neuer Skill, kein Music-Skill-API-Zugriff, kein SMAPI-Setup und keine
Anpassung am produktiven Alexa-Interaktionsmodell durch das PHP-Modul.
Der vorhandene Custom Skill benutzt AudioPlayer.Play / AudioPlayer.Stop
über das Patami SDK (bestehende TellResponse/AddDirective-Schnittstelle).
Die drei neuen Intents werden ausschließlich durch ihre exakten Namen
erkannt; Licht, KNX, Heizung, RoomsCatalog, KI und die bestehende APL bleiben
unverändert. Hausmusik ist ab Installation deaktiviert.

**Diese Version ist ein isolierter Test, kein vollständiger Music-Assistant-
Player.** Keine Playlists, Warteschlangen, Wiedergabefortsetzung, Multiroom,
Musikdienst-Kataloge oder Fernstart anderer Echo-Geräte. Live-Test am Echo
steht noch aus. Event-Zustellung und leere Event-Antworten hängen vom
installierten Patami-Gateway ab. Events werden, wenn sie das Action-Skript
erreichen, nur sicher protokolliert; keine Hausgeräteaktionen.

## 1. Einen eigenen MP3-Teststream bereitstellen

Verwende ausschließlich eine selbst erstellte oder ausdrücklich zum
Streaming autorisierte Audiodatei. Für den ersten Test ist eine einzige
MP3-Datei ausreichend. Alexa fordert eine von außen erreichbare HTTPS-URL
auf Port 443 mit vertrauenswürdigem Zertifikat an. Keine lokalen IP-Adressen,
QuickConnect-Anmeldung, Basic Auth, Dateiliste oder direkte Freigabe von
Navidrome, Music Assistant bzw. DSM. Eine URL mit einem geheimen, zufälligen
Pfadsegment ist für einen kurzzeitigen privaten Test möglich; jede Person,
die diese URL kennt, kann sie bis zur Sperrung abrufen.

**Option bei bestehendem Synology-Reverse-Proxy und Caddy auf 127.0.0.1:5080:**

1. Sichere die vorhandene Docker-Compose-Datei und Caddyfile.
2. Lege im Projektordner `own-audio/test.mp3` an. Keine weiteren Dateien
   freigeben. Ergänze bei den bestehenden Volumes des Caddy-Containers
   (nicht bei Music Assistant):

   ```yaml
   - ./own-audio/test.mp3:/srv/own-audio/test.mp3:ro
   ```

3. Generiere lokal mit PowerShell ein neues zufälliges 32-Byte-Pfadtoken:

   ```powershell
   $bytes = New-Object byte[] 32
   $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
   $rng.GetBytes($bytes)
   $rng.Dispose()
   ([BitConverter]::ToString($bytes)).Replace("-", "").ToLower()
   ```

4. Im vorhandenen Caddyfile innerhalb des bereits bestehenden
   `http://:5080 { ... }`-Blocks ergänzen, vor dem abschließenden 404-Fallback.
   `TOKEN_HIER_ERSETZEN` durch den generierten privaten Wert ersetzen:

   ```caddyfile
   @own_audio {
       method GET HEAD
       path /own-audio/TOKEN_HIER_ERSETZEN/test.mp3
   }
   handle @own_audio {
       root * /srv/own-audio
       rewrite * /test.mp3
       file_server
   }
   ```

   Caddy bleibt ausschließlich an 127.0.0.1 gebunden. Der bestehende
   DSM-Reverse-Proxy mit gültigem Zertifikat stellt HTTPS bereit.
   Keine zusätzlichen Portweiterleitungen einrichten. Caddy-Konfiguration
   vor dem Neustart validieren; nur Caddy aktualisieren. Die übrigen
   bestehenden Routen und Container nicht ändern.

5. Prüfe von außerhalb des Heimnetzes:
   `https://DEIN-HTTPS-HOST/own-audio/TOKEN_HIER_ERSETZEN/test.mp3` liefert
   deine MP3 (HTTP 200, HEAD möglich, Bereichsanfrage HTTP 206).
   Unrichtiger Token und Ordnerpfad müssen HTTP 404 liefern.
   Teile die echte URL nicht im Chat, GitHub oder Logs.
   Die Caddy-/DSM-Protokollierung darf den geheimen URL-Pfad nicht
   öffentlich zugänglich machen. Nach dem Test Route entfernen oder
   Token ersetzen; bei Testende ggf. nicht mehr benötigte WAN-Freigabe
   deaktivieren. Dieses Beispiel ist kein zeitlich ablaufender signierter
   Medienspeicher und nicht als dauerhaftes öffentliches Musikportal gedacht.

## 2. IP-Symcon

Im Modul **IPSAlexaHaussteuerung → Hausmusik – eigene Audiostreams (Test)**:

- Erlaubter DNS-Hostname: nur den vorhandenen HTTPS-Host, ohne Schema/Pfad.
- Test-Alias: `test`.
- Neue Zeile: Aktiv, Name `Eigener Test`, Aliase `test, mein test`,
  URL: die private HTTPS-URL zum eigenen MP3.
- Hausmusik aktivieren, Änderungen übernehmen.

Das Action-Skript erhält genau einen markierten Block; für vorhandene
Skripte wird zuvor der bestehende verifizierte Backup-Mechanismus verwendet
(maximal fünf Action-Backups). Bei uneindeutigem Anker erfolgt kein Patch.
Kein automatisches Ersetzen der RoomsCatalog-/SystemConfiguration-Daten.
URLs verbleiben in den lokalen Symcon-Einstellungen und sind für lokale
Symcon-Administratoren sichtbar.

## 3. Bestehenden Alexa-Skill ergänzen

Im Alexa Developer Console beim vorhandenen Skill die deutsche Sprachversion
auswählen, AudioPlayer muss aktiviert sein. Unter Build / Interaction Model /
JSON Editor zuerst das vorhandene Modell lokal sichern. Die drei Objekte aus
`Hausmusik_Intents_de-DE.json` in das bestehende Array
`interactionModel.languageModel.intents` **ergänzen**; nicht alles ersetzen.
Speichern und Build Model. Nur für den privaten Entwicklungstest verwenden.

Im IPSAlexaHaussteuerung-Modul unter **Alexa-Intents synchronisieren** das
vollständige aktualisierte Alexa-Modell einfügen, die bestehende GetHaus-Instanz
als Referenz wählen, Retarget ausgeschaltet lassen und zunächst Vorschau.
Nur die drei Hausmusik-Intents neu erstellen/auf das bestehende Action-Skript
zuordnen. Bestehende Zuordnungen nicht umstellen. Wenn weitere Änderungen
vorgeschlagen werden, nicht übernehmen; die drei Intents alternativ einzeln
manuell als Patami Custom Skill Intent (Script) hinzufügen.

## 4. Test am Echo

- „Alexa, frage Haussteuerung, starte Hausmusik Test.“
- „Alexa, frage Haussteuerung, spiele Hausmusik mein Test.“
- „Alexa, stopp.“ (nativer Player-Stopp)
- Optional: „Alexa, frage Haussteuerung, stoppe Hausmusik.“

Im Symcon-Logkanal Alexa erscheinen nur neutrale Statuscodes:
`Hausmusik.directive play_sent` bedeutet, dass das Action-Skript die
Directive ergänzt hat; es bestätigt **nicht** die tatsächliche Wiedergabe.
`Hausmusik.event AudioPlayer.PlaybackStarted` ist ein empfangenes Start-
Ereignis, falls das Gateway es an das Action-Skript leitet.
`sdk_or_helper_error` bedeutet eine abgefangene SDK- oder Helper-Ausnahme.
Bei fehlender Wiedergabe bitte die Alexa-Logmeldung ohne URL/Token und die
Alexa-Testkonsole prüfen. Keine echten Zugangsdaten veröffentlichen.

Rollback: Hausmusik deaktivieren, Änderungen übernehmen; optional nur die
drei neuen Intent-Zuordnungen aus dem Skill entfernen. Bei Bedarf vorhandenes
verifiziertes Action-Backup wiederherstellen und zum ursprünglichen Branch
zurückwechseln. Keine produktive Änderung an anderen Diensten erforderlich.

Referenz: https://developer.amazon.com/en-US/docs/alexa/custom-skills/use-long-form-audio.html
