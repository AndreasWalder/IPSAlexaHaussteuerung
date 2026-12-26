# Build 25–27 – Wiedergabetest auf einem ausgewählten Echo

**Build 27:** Patami kann den Action-Handler ohne eigene `SELF`-ID aufrufen.
Eine eindeutig konfigurierte Modulinstanz wird nun auch in diesem Fall akzeptiert;
bei mehreren Instanzen ist eine direkte Zuordnung erforderlich. `GetHaus` mit dem
exakten Slot `action=musikprobe` wird ebenfalls unterstützt. Nach „Alexa, starte
Haussteuerung“ kann direkt „Musikprobe“ gesagt werden.

**Build 26:** Ein echter Test erreichte den HausBefehlIntent, aber Alexa
transkribierte „Hausmusik Test“ als „house musiktest“. Die exakten Varianten
werden jetzt erkannt; der kürzere bevorzugte Testtext ist „Musikprobe“.
Der Button sendet nun „sage haussteuerung befehl musikprobe“. Zur isolierten
Prüfung: „Alexa, starte Haussteuerung“, danach „Befehl Musikprobe“ sagen.

Keine Änderungen an Navidrome, Docker oder Caddy erforderlich. Der
vorhandene Custom Skill und **sein bereits eingerichteter HausBefehlIntent**
werden verwendet. Der Test benötigt Echo Remote 2 mit der Funktion
`ECHOREMOTE_TextCommand`. Dieses Modul ist eine inoffizielle Alexa-
Integration; die erfolgreiche Annahme eines Textbefehls ist noch keine
Bestätigung der Musikwiedergabe.

## Konfiguration

1. IPSAlexaHaussteuerung aus dem main-Branch aktualisieren.
2. Unter Hausmusik – Navidrome bleiben die bisherigen Einstellungen erhalten.
   Die über HTTPS signierte URL sollte sich bereits im Browser öffnen lassen.
3. Unter **Echo-Wiedergabetest ohne neue Intents**:
   - Vorhandenen HausBefehlIntent für den exakten Hausmusik-Test freigeben.
   - Ein einzelnes physisches Echo-Gerät aus den Echo-Remote-Instanzen wählen.
   - Aufrufname des vorhandenen Skills: beispielsweise `haussteuerung`.
   - Übernehmen.
4. **Musiktest auf ausgewähltem Echo starten** klicken.

Der Befehl lautet intern ab Build 26: `sage haussteuerung befehl musikprobe`.
Der bereits konfigurierte Intent muss das Sample `befehl {Frage}` mit dem
Slot `Frage` besitzen und auf das vorhandene Action-Skript zeigen. Der genaue
Testtext wird nur bei aktiviertem Testschalter als Musiktest behandelt;
normale Hausbefehle und die bestehende generische Testfunktion bleiben
unverändert.

Falls der vorhandene Skill den Befehl nicht erkennt, prüfe zunächst die
bestehende Intent-Zuordnung (HausBefehlIntent). Alternativ dieselbe Phrase
am gewünschten Echo sprechen: „Alexa, starte Haussteuerung“, danach „Befehl Musikprobe“. Kein neuer Alexa-Intent wird automatisch erstellt.

Das Modul sendet mit Echo Remote nur einen Textbefehl an die ausgewählte
Geräteinstanz, niemals an alle Geräte. Die tatsächliche Audiowiedergabe
erfolgt durch die AudioPlayer.Play-Directive des Custom Skills auf dem
angesprochenen Echo. Die vorhandene Streaming-URL wird ohne Änderungen an
der Synology frisch erzeugt. Die Testfunktion kann jederzeit wieder
deaktiviert werden.

## Diagnose

- „Testbefehl von Echo Remote angenommen“: Echo-Remote-API hat den Befehl
  akzeptiert, noch keine Play-Bestätigung.
- `Hausmusik.directive nav_play_sent` / `play_sent`: Directive wurde erstellt.
- `Hausmusik.event AudioPlayer.PlaybackStarted`: falls das bestehende
  Patami-Gateway den Event weiterleitet.
- „Hausmusik konnte nicht gestartet werden“ oder
  `sdk_or_helper_error`: Die neue Zeile `Hausmusik.diagnostic failed stage=...`
  unterscheidet Instanzprüfung, Helferauflösung/-laden, Stream-Suche,
  Antworterzeugung und Directive. Keine URLs, Tokens oder Zugangsdaten loggen.
- Wenn der Echo normal antwortet, aber keine Musik abspielt, Alexa-Skill
  und AudioPlayer-Antwort untersuchen. Nicht automatisch weitere Intents
  oder andere Echo-Geräte umstellen.

Die Action-Installation ersetzt nur den unveränderten, bereits markierten
Build-23/24/25/26-Hausmusik-Block. Sie erstellt davor ein verifiziertes Action-
Backup und erhält bestehende individuelle Skriptänderungen außerhalb des
Blocks; bei verändertem alten Block erfolgt keine Ersetzung.

Quelle Echo Remote: https://github.com/roastedelectrons/IPSymconEchoRemote
