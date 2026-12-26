# Build 30 – Hausmusik als eigene Instanz

## Aktualisieren und Einstellungen übernehmen

In Symcon die Bibliothek IPSAlexaHaussteuerung aus main aktualisieren und die
Haussteuerungsinstanz übernehmen, damit der Action-Block aktualisiert wird.
Die bereits vorhandene Instanz **Hausmusik (IPSHausmusik)** öffnen, die verknüpfte
Haussteuerung beibehalten, übernehmen.

1. In Hausmusik **Bisherige Einstellungen übernehmen** klicken und bestätigen.
2. Nach Übernehmen die Konfiguration erneut öffnen. Die gespeicherten alten
   Navidrome-Einstellungen, Proxy-Hostname, Signaturschlüssel, Streams, Echo
   und Skillname werden in die Hausmusik-Instanz kopiert.
3. Der Status muss „Diese Hausmusik-Instanz ist die einzige Quelle“ melden.
   Die alten Parameter bleiben verborgen als Rückfall erhalten; die aktive
   Haussteuerung liest nur noch die neuen Werte. Bei zwei aktiven Besitzern
   wird aus Sicherheitsgründen nicht abgespielt.
4. Bei einer neuen Installation kann man eigene gespeicherte Werte aktivieren,
   anstatt den Altbestand zu übernehmen.

Musik-Tests, Verbindungsdaten, Echo-Auswahl und der Musik-Intent-Abgleich sind
jetzt in Hausmusik konzentriert. Die allgemeine Haussteuerung behält nur ihren
allgemeinen Intent-Abgleich und den gemeinsamen Skill/Action als Transport.

## Musik-Kachel

- Nach Übernehmen wird ein Link **Hausmusik** unter der IPSAlexaHaussteuerung
  angelegt. Bestehende eigene Links werden nicht überschrieben; wiederholtes
  Übernehmen erzeugt keine Duplikate.
- Unter **Musik-Visualisierung** optional die tatsächliche, in der
  Kachelvisualisierung sichtbare Zielkategorie auswählen, übernehmen und
  **Musik-Kachel / Verknüpfungen erstellen** klicken.
- Dort die neue Instanzkachel Hausmusik öffnen oder maximieren. Die
  Konfigurationsseite im Management-Console-Tab ist nicht die Kachel-Visu.
  Das HTML-SDK benötigt Symcon ab 7.1, Vollbild wird ab 9.1 unterstützt.
- Die Diagnose zeigt den Link und ob die HTML-SDK-Darstellung konfiguriert
  werden konnte. Eine konkrete Kachelseite muss in der Kachel-Visualisierung
  sichtbar sein; das Modul verändert keine unbekannte Visu-Kategorie.

## Natürlich sprechen

1. Im bestehenden Alexa-Skill Haussteuerung den vollständigen
   JSON Editor kopieren.
2. **Hausmusik → Alexa-Musik-Intents → Musik-Intents im JSON ergänzen**.
   Build 30 ergänzt HausmusikArtistIntent mit Artist-SearchQuery,
   und HausmusikPlayIntent um „spiele {stream} ab“. Die vorher generierte
   Vorlage „spiele musik von {stream}“ wird gezielt auf den Artist-Intent
   umgestellt. GetHaus und andere Haussteuerungs-Intents bleiben unverändert.
   Wenn eine andere Haussteuerungs-Vorlage denselben Carrier bereits verwendet,
   wird der Konflikt gemeldet, anstatt doppelte Samples anzulegen.
3. Zusammengeführtes JSON im Alexa Developer Portal speichern und **Build Model**
   ausführen.
4. In Hausmusik den bestehenden GetHaus-Skript-Intent auswählen, Zuordnung
   prüfen, anschließend Musik-Intents synchronisieren. Die Synchronisierung
   ist auf die Musik-Intents und GetHaus als Referenz begrenzt; bestehende
   andere Aktionen werden nicht umgestellt.
5. „Alexa, starte Haussteuerung“, dann „Spiele Musik von Bon Jovi“ oder
   „Spiele Bon Jovi ab“. Alternativ in einer Äußerung:
   „Alexa, sage Haussteuerung, spiele Musik von Bon Jovi“.

Auch der allgemeine GetHaus/HausBefehlIntent darf diese eindeutigen Phrasen
liefern, wenn er tatsächlich den vollständigen Text in einem Slot übergibt.
Ein GetHaus ohne Slot-Text (wie im letzten Live-Log) enthält keinen Künstlernamen;
dann kann das Modul die Anfrage nicht rekonstruieren. Bei erneutem Problem bitte
die Musik-Diagnose und ggf. REQUEST_META/Slot-Namen aus dem allgemeinen Alexa-Log
schicken. Kein neuer Skill erforderlich.

## Musik-Diagnose

Hausmusik → **Hausmusik-Diagnose** aktualisieren. Enthält letzte 200
Musikmeldungen, Laufzeit-Konfigurationsbesitzer, Formalsicht auf den
Navidrome-/Proxy-Zugang, Echo-Zuordnungen und Action-/Kachel-Status. Das
kopierbare JSON enthält weder URLs, Schlüssel, Passwörter noch Alexa-Geräte-IDs
oder Stream-Token. Die Ereignisse werden zusätzlich unter Symcon-Logkanal
Hausmusik statt im allgemeinen Alexa-Musikdiagnose-Log gesammelt.

Navidrome-Ping und Musikprobe separat starten. Eine Playlist vollständig
abspielen und PlaybackStarted/PlaybackNearlyFinished prüfen. Fehlen diese
Ereignisse vollständig, muss die Patami-Ereignisweiterleitung separat geprüft
werden. Die automatische Titelübergabe und reale Kachelansicht sind weiterhin
live zu bestätigen. Keine Änderungen an Synology, Docker oder Caddy erforderlich.
