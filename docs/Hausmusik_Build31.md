# Build 31 – Hausmusik im Alexa-Hauptmenü (Echo Show)

Die Hausmusik-Kachel im IP-Symcon-Objektbaum und eine Alexa-APL-Startkachel sind unterschiedliche Dinge. Die bestehende Symcon-Kachel bleibt optional. Für den Echo Show:

1. Bibliothek aktualisieren; bestehende IPSAlexaHaussteuerung und Hausmusik übernehmen.
2. Hausmusik → Musik-Visualisierung – Echo Show & Symcon → **Alexa-Startkachel Hausmusik in EDIT anlegen**.
3. In IPSAlexaHaussteuerung die APL-EDIT-Änderungen kontrollieren, prüfen und nach PROD übernehmen (die vorhandene Navigation-EDIT/PROD-Sicherung bleibt unverändert).
4. Alexa, starte Haussteuerung. Die Kachel Hausmusik öffnen. Künstler, Alben und Playlists durchsuchen; Titel oder ganze Auswahl abspielen. Die Schaltfläche Haus führt ins bisherige Hauptmenü.
5. Die Wiedergabe startet auf demselben Echo, das das APL-Ereignis geschickt hat. Kein Echo Remote oder Gerätemapping für diesen Weg. Der native AudioPlayer übernimmt den Bildschirm beim Start; nach Öffnen des Skills kann erneut gewählt werden. Kein Multiroom, keine neuen Sprach-Intents für die Touch-Kachel erforderlich.

Die ursprüngliche Alexa-Startseiten-Konfiguration wird nicht automatisch veröffentlicht. Die Aktion akzeptiert nur den expliziten Startkachel-Schlüssel und Musik-APL-Ereignisse mit dem zugehörigen Dokumenttoken, überprüft die Modulzuordnung und nutzt die konfigurierte Navidrome-Bibliothek. Signierte Stream-URLs werden ausschließlich im AudioPlayer-Play-Direktiv an Alexa geliefert, nicht im APL-Datensatz oder in der Diagnose.

Diagnose: alexaStartTile = ready/missing/conflict; actionCurrent = V7-Action vorhanden; Hausmusik.apl apl_browse, nav_play_sent usw. PlaybackStarted bleibt die tatsächliche Bestätigung. Auch ein Echo-Remote-ACK bestätigt noch keine Wiedergabe.
