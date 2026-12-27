# Build 38 – Quellen, Echo-Zuordnung und Video-Pilot

Keine Änderungen an Patami, Alexa-Intents, Caddy oder den beiden
bestehenden Musik-Bridges. Die Provider-Schalter bleiben unabhängig.

## Echo gezielt zuordnen

- In Hausmusik → Alexa & Wiedergabegeräte ein einzelnes Standard-Echo
  auswählen, übernehmen, dann **Gespeichertes Standard-Echo zuordnen
  (ohne Musikstart)** klicken. Alternativ Echo in der Symcon-Musikkachel
  auswählen und **Echo zuordnen** drücken.
- Der vorhandene Echo-Remote-Textbefehl und HausmusikUiIntent werden mit
  einer kurzlebigen Zuordnungsanforderung verwendet. Bestätigung am
  ausgewählten Echo abwarten; niemals allein auf „Befehl angenommen“
  verlassen. Andere bereits zugeordnete Echos und Wiederholungen werden
  abgewiesen. Nur eine Anfrage gleichzeitig. Das Echo kann eine laufende
  Wiedergabe durch Sprache kurz unterbrechen; die Zuordnung selbst
  sendet keine AudioPlayer-Wiedergabe-Direktive.
- Für jedes gewünschte Einzelgerät wiederholen. Keine automatische
  Zuordnung unbekannter Geräte oder Gruppen. Bei Firmware-/Gerätewechsel
  muss eine falsch gewordene Zuordnung separat geprüft werden.
- Bestehende Warteschlange bleibt erhalten. Der Status pro Echo und die
  native APL-Seite zeigen den aktuellen Track-Provider; der Diagnoseexport
  enthält provider pro Session, Gerätezeile und neuem Übergangsereignis.
  Alte Ereignisse können noch ohne Provider erscheinen. Die interne,
  kompatible Meldung nav_play_sent bleibt erhalten, zusätzlich erscheint
  Hausmusik.source provider=plex bzw. provider=navidrome. Die oberste
  Angabe defaultSource bezeichnet den Standard, nicht den aktiven Titel.

## Video-Pilot (freiwillig, nur autorisierte lokale Dateien)

Zunächst Musik-Funktion beibehalten. In Plex nur eine einzelne gewünschte
Film-/Videobibliothek wählen, z.B. die lokale private Videobibliothek ID 2,
sofern sie ausschließlich freigegebene Inhalte enthält.
In plex-bridge.env HAUSMUSIK_PLEX_VIDEO_SECTION auf diese ID setzen,
den Plex-Bridge-Container neu erstellen, damit ENV eingelesen wird.
In Symcon dieselbe Video-ID eintragen und Video-Pilot aktivieren.
Die Systemprüfung prüft die Bibliothek sowie den signierten HTTPS-HEAD
eines kompatiblen Beispieltitels unter den ersten 100 Einträgen.
Sie startet kein Video. Es muss 200/206 und video/mp4 ergeben.
Falls kein kompatibler Titel gefunden wurde, ist dies kein Nachweis,
dass weitere Seiten ebenfalls keine kompatiblen Titel enthalten.
Nur H.264 / AAC / MP4 bis 1280 × 720, ohne Transcodierung.
Die native Alexa-Übersicht zeigt inkompatible Einträge ohne Play-Aktion.
Auf einem kompatiblen Echo Show Haussteuerung → Hausmusik → Videos
öffnen und ein kompatibles Video bewusst starten. Die vorhandene
VideoApp-Prüfung bleibt aktiv. Launch-Anforderung ist keine bestätigte
Wiedergabe; VideoApp liefert hier keinen AudioPlayer-Status.
Zum Abschalten Schalter und ENV wieder auf deaktiviert/0 setzen.
Keine zusätzlichen Portfreigaben, keine Plex-Token in URLs.
