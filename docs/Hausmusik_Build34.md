# Build 34 – Hausmusik als Musikmanager

Patami 3.6 und die vorhandene WebHook-/Intent-Zuordnung bleiben unverändert.
Keine Änderung an der Synology, an Navidrome-Zugangsdaten oder am Caddyfile.
Die bewährten signierten AudioPlayer- und Bild-URLs werden weiterverwendet.

## Echo Show

- Hausmusik-Kachel: deutlich beschrifteter Button **Haussteuerung** führt
  zur bestehenden Startseite. Während der nativen Audiowiedergabe ist
  weiterhin „Alexa, starte Haussteuerung“ nötig; die native Player-Ansicht
  unterstützt keine zusätzlichen eigenen Schaltflächen.
- Künstler, Alben, Titel, Playlists, Favoriten, zuletzt gehört und aktuelle
  Warteschlange. Tastatureingabe für die Suche auf APL-1.4-kompatiblen Geräten.
- Auswahl eines einzelnen Titels im Album/in der Playlist behält die übrigen
  Titel. Titel, Alben, Künstler und Playlists können angehängt werden (maximal
  200 Titel pro Warteschlange). Das Anhängen unterbricht nicht den laufenden
  Titel und ändert keinen bereits vorgeladenen Titel.
- Zufall/Wiederholung, vorheriger/nächster Titel, Fortsetzen und Stopp.
  Nicht abspielende Änderungen bleiben in der Musikübersicht; AudioPlayer-
  Direktiven werden nicht mit APL RenderDocument kombiniert.
- Cover und Album-/Künstlername. Lautstärke erscheint nur für das eindeutig
  durch die Symcon-Kachel zugeordnete, aktive Einzel-Echo mit lesbarer Lautstärke.
- Die letzte Warteschlange samt bestätigtem Offset bleibt getrennt pro
  Echo gespeichert. Favoriten (maximal 100) und zuletzt bestätigte Titel
  (maximal 50, neueste zuerst) sind lokal für diese Hausmusik-Bibliothek
  gemeinsam gespeichert; Navidrome-Playlists und Dateien werden nicht geändert.

## Kachelvisualisierung (Symcon 7.1+)

Favoriten und Verlauf als Register, [+] zum Anhängen, Sterne für Favoriten,
Play-Buttons in der Warteschlange, Auswahl aus Album/Playlist mit Kontext.
Der Button **Haussteuerung am Echo** sendet nur nach Antippen einen Aufruf an
das ausgewählte aktive Echo. Für Aktionen am Echo muss wie bisher Musikprobe
aktiviert sein und das Gerät durch einen ersten Kachel-Wiedergabestart zugeordnet
worden sein. Kein Gruppen- oder Multiroom-Transport.

## Sprachbefehle

Wenn der bestehende Hausbefehl einen vollständigen Textslot liefert, beispielsweise:
- Alexa, sage Haussteuerung, spiele Playlist Party ab.
- Alexa, sage Haussteuerung, zeige Playlists.
- Alexa, sage Haussteuerung, öffne Hausmusik.
- Alexa, sage Haussteuerung, Hausmusik fortsetzen.

Optional über die bekannte Musik-Intent-Verwaltung die neuen dedizierten Intents
für Musikauswahl, Playlists, Suchbegriff, Playlist-Wiedergabe und Fortsetzen
ergänzen. Bestehende Intents werden nicht automatisch verändert; die Vorschau
meldet Sample-Konflikte. Das Alexa-Modell muss nur dann manuell in der
Developer Console gespeichert/gebaut werden, wenn man diese dedizierten Intents
verwenden möchte. Neue Custom-Intents benötigen bei der Wiedergabe weiterhin
den Skill-Aufrufnamen. Die vorhandenen Standard-Audio-Intents und Patamis
Fallback bleiben unverändert.

## Update

Bibliothek von main aktualisieren und die vorhandene Haussteuerung sowie
Hausmusik jeweils übernehmen. Der bekannte generierte Musikblock im Action-
Skript wird gezielt aktualisiert, benutzerdefinierte Blöcke werden nicht
überschrieben. Die Hausmusik-Diagnose zeigt, ob die neue Version des
Action-Blocks aktiv ist. Vorhandene Bibliotheks-/Modul-GUIDs bleiben gleich.

Die automatische Titelfortsetzung erfordert die echten AudioPlayer-Ereignisse.
Die Tests simulieren Symcon und Patami; ein Live-Test der neuen APL-Ansicht
und Tastatur auf dem tatsächlichen Echo-Gerät ist erforderlich.
