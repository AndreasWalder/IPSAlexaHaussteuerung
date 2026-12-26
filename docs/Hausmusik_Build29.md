# Hausmusik Build 29 – Musikplayer und Symcon-Kachel (Build 28 + 29)

Die bewährte Musikprobe aus Build 27 bleibt unabhängig von der neuen Warteschlange.
Keine Änderungen an Navidrome, Caddy, Docker oder dem Synology-Musikproxy nötig.

## 1. In Symcon aktualisieren

- Die bestehende Bibliothek **IPSAlexaHaussteuerung** auf main aktualisieren.
- Die vorhandene Haussteuerungsinstanz öffnen und Änderungen übernehmen.
- Unter Hausmusik bleiben die vorhandenen Navidrome-Daten, Testschalter und
  der Skill-Aufrufname erhalten. Die neue Warteschlange ist standardmäßig aktiviert,
  setzt weiterhin explizit aktivierte Hausmusik voraus.
- Musikprobe am Echo wiederholen: „Alexa, starte Haussteuerung“, dann „Musikprobe“.
- Die automatische Action-Migration ersetzt nur bekannte unveränderte Hausmusik-
  Blöcke, sichert das Action-Skript und erhält individuelle Änderungen außerhalb des
  Blocks. Bei einer Warnung über einen individuell geänderten Block nicht manuell
  das ganze Action-Skript überschreiben.

## 2. Musik-Kachel (zunächst keine neuen Intents erforderlich)

- Neue Instanz **IPSHausmusik** (Name zum Beispiel Hausmusik) erstellen.
- Bei „Vorhandene Haussteuerung“ die bereits eingerichtete Haussteuerungsinstanz
  auswählen, übernehmen.
- Instanz in die bestehende Kachelvisualisierung verlinken; Kachel vergrößern bzw.
  ab Symcon 9.1 im Vollbild öffnen. HTML-SDK benötigt Symcon >= 7.1.
- Ein einzelnes physisches Echo auswählen. Künstler/Alben/Titel/Playlists
  durchsuchen, per Abspielen oder Alle starten. Zufall wählt bis zu 100 Titel.
- Die Kachel ruft authentifizierte Symcon-SDK-Funktionen auf. Keine neuen
  öffentlich erreichbaren WebHooks, keine Zugangsdaten oder Stream-URLs im Browser.
- Die Instanz übergibt eine einmalige Auswahl an die Haussteuerung. Echo Remote
  sendet genau einen Textbefehl an das ausgewählte Gerät:
  `sage haussteuerung befehl musikstart`. Der bestehende HausBefehlIntent (oder
  GetHaus mit dem exakten Aktionswort Musikstart) nimmt die Auswahl entgegen.
  Das erste empfangene Gerätekennzeichen wird gehasht und mit dieser Echo-Instanz
  verknüpft; spätere Befehle werden nur auf dem verknüpften Echo akzeptiert.
  Es gibt immer nur einen offenen Auftrag; nach 45 Sekunden verfällt er.
  Keine automatische Zuordnung aufgrund von Gerätenamen und kein Senden an alle.
  Erstzuordnung ist noch kein unabhängig bestätigter Geräteidentitätsnachweis;
  bitte beim ersten Start am gewählten Echo kontrollieren.
- Status „Befehl gesendet“ ist keine Wiedergabebestätigung. „Wiedergabe bestätigt“
  setzt das Alexa-Ereignis PlaybackStarted voraus. Wenn die automatische Folge
  nicht läuft, bitte Alexa-Log mit Hausmusik.event und Hausmusik.diagnostic senden.
- Die Steuerung von Pause/Weiter/Nächster/Vorheriger/Stop/Zufall/Wiederholung läuft
  über die ausgewählte Echo-Instanz; tatsächliche Position bei Pause benötigt
  PlaybackStopped. Lautstärke nutzt Echo Remote, sofern dessen EchoVolume-
  Variable und SetVolume-Funktion verfügbar sind.
- Maximal 200 Titel pro Auswahl, Künstlerauswahl begrenzt auf 200 Suchtreffer.
  Angezeigte Position ist die zuletzt bestätigte Position, keine Live-Schätzung.
  Kachel zeigt Textmetadaten und Initialen; beim aktuellen Titel wird das vorhandene
  Cover als begrenztes Rasterbild über das authentifizierte SDK geladen. Favoriten, frei editierbare
  Warteschlange und Echo-Show-APL-Navigation folgen nach dem Live-Test.
- Multiroom-Gruppen/Strecken-Synchronität werden nicht als unterstützt behauptet.

## 3. Spracheingabe (optional, für direkte Künstler-/Album-/Playlist-Suche)

1. Im Alexa Developer Portal das **bestehende** Skill-Modell Haussteuerung öffnen.
2. Unter Build / Interaction Model / JSON Editor das vollständige Modell kopieren.
3. In der Symcon-Haussteuerung unter **Alexa-Intents synchronisieren** das JSON
   einfügen und **Musik-Intents im JSON ergänzen** klicken. Nur fehlende Intents
   werden ergänzt; bestehende Intents, Slots und Samples bleiben unverändert.
4. Das zusammengeführte vollständige JSON kopieren, im Alexa JSON Editor einfügen,
   speichern und Build Model. Niemals das reine Intent-Array als ganzes Modell
   einsetzen. Bei bereits individuell vorhandenen Musik-Intents bleiben deren
   Samples unverändert; die Samples bei Bedarf anhand der Datei
   `Hausmusik_Intents_de-DE.json` manuell ergänzen.
5. In Symcon die vorhandene GetHaus-Instanz wählen, Vorschau prüfen, dann
   Intents synchronisieren. Keine anderen vorhandenen Intents umstellen.
   Wenn Patami einen AMAZON-Built-in nicht anbietet, die Vorschau/Fehlermeldung
   prüfen. Der Sprachtest und die Symcon-Musikauswahl funktionieren davon unabhängig.
6. Beispiele: „Alexa, sage Haussteuerung, spiele Hausmusik von AC/DC“,
   „Alexa, sage Haussteuerung, spiele Hausmusik Album Memento“,
   „Alexa, sage Haussteuerung, spiele Hausmusik Playlist Party“.
   Bei mehrdeutigen exakten Namen Auswahl in der Visu nutzen.

## 4. Ereignis-Diagnose

Die standardisierten AudioPlayer- und PlaybackController-Ereignisse müssen
vom vorhandenen Patami-Gateway an das Action-Skript weitergegeben werden.
Ob die installierte Patami-Version diese Ereignisse in genau dieser Form
weitergibt und eine sprechfreie SDK-Antwort akzeptiert, ist noch live zu prüfen.
Die Implementierung prüft eine sprachfreie Antwort auf die erwartete Directive
und bricht sicher ab, wenn das SDK nicht dafür geeignet ist. Es wird keine
ursprüngliche Sprachantwort auf ein AudioPlayer-Ereignis zurückgeschickt.

- `nav_play_sent`: neue Directive erstellt.
- `queue_playing`: PlaybackStarted empfangen.
- `queue_enqueued`: nächster Titel per ENQUEUE und expectedPreviousToken.
- `queue_transition`: voriger Titel fertig, nächster vorgemerkt.
- `event_response_unsupported`: Patami-SDK-Antwort konnte nicht sicher geprüft werden.
- `queue_wrong_echo`: der empfangene Echo-Kontext war nicht der erwartete.
- `queue_stale`: verspäteter oder fremder Token, kein Titelsprung.
- Keine Events im Log: Gateway-Zuordnung prüfen; keine bestätigte automatische Folge.

Die Warteschlange speichert Titel-IDs, Metadaten, Token und Zustand lokal pro
gehashtem Echo. Signierte URLs werden frisch erstellt, nicht persistiert; keine
Rohgeräte-ID, Zugangsdaten oder URLs in Log/Visu. Wiedergabe über die unveränderte
eigene/ausdrücklich autorisierte Musiksammlung.
