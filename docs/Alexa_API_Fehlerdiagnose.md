# API zuerst, lokaler Rückfall und Visualisierung

## Befund im Log vom 7. Dezember 2026

Im übergebenen vollständigen Ausschnitt (21:30–21:34 Uhr) scheitern drei Hausfragen:

| Zeit | Erkannter Wortlaut | Befund |
| --- | --- | --- |
| 21:34:12 | wann war zum schluss die haus tür auf | Lokaler Sprachabgleich greift nicht; API antwortet 429 |
| 21:34:20 | wann war zum schluss die haus tür offen | Lokaler Sprachabgleich greift nicht; API antwortet 429 |
| 21:34:27 | wie viel lichter sind eingeschaltet | Singular „wie viel“ fehlte im Abgleich; API antwortet 429 |

Die Eingabe wurde als Hausfrage erkannt und korrekt weitergeleitet. „Bitte anders
formulieren“ war die allgemeine technische Fehlerantwort und in diesen Fällen
irreführend. Der alte Code protokollierte ausschließlich den HTTP-Status. Deshalb
lässt sich aus diesen Logs nicht entscheiden, ob Guthaben/Quota oder ein temporäres
Anfragelimit die Ursache war. Ein falscher Schlüssel oder ein nicht verfügbares
Modell ist damit ebenfalls nicht getestet.

Die Launch-/Kachelausgaben, ausgeschlossenen Testräume und Unterschiede zwischen
Live-Konfiguration und Snapshot sind Diagnoseinformationen, keine zusätzlichen
fehlgeschlagenen Sprachabfragen. Der Renderer verwendet die Live-Konfiguration.

## Neuer Ablauf

Bei aktivierter Option **Hausfragen zuerst über API beantworten** startet zuerst
die API-Abfrage. Die API erhält lesende Werkzeuge für die freigegebenen Istwerte,
Archive und vorhandenen Fachauswertungen. Die Antwort enthält Titel und ein
zugelassenes Symbol. Die Funktion `read_house_answer` kann die ursprüngliche Frage
über die vorhandenen geprüften Auswertungen lesen; unbekannte Kombinationen können
mit den allgemeinen Datenwerkzeugen abgefragt werden.

Scheitert die API, wird die ursprüngliche Frage innerhalb desselben Zeitbudgets
lokal ausgewertet. Alexa nennt den API-Fehlergrund und anschließend das lokale
Ergebnis. Wenn keine lokale Auswertung vorhanden ist, wird das ausdrücklich
gesagt. Fehlende Daten werden nicht erfunden. Quota-, Rate- und Authentifizierungsfehler
werden nicht unmittelbar erneut angefragt. Schreibbefehle werden nicht wiederholt.

Türabfragen erkennen jetzt auch „zum Schluss“, „Haus Tür“ und „auf“. „Heute“ und
„gestern“ begrenzen die Archivsuche korrekt. Die Lichtabfrage versteht zusätzlich
„wie viel“ und „wieviel“.

Alle Hausantworten und Fehlerantworten erhalten eine Symbolseite auf APL-fähigen
Echo-Geräten sowie eine Karte für die Alexa-App. Bereits vorhandene Spezialseiten
und Messwertzeilen bleiben erhalten. Bei einem lokalen Rückfall zeigt die Seite
zusätzlich den API-Fehlergrund.

## API im eigenen IP-Symcon prüfen

1. Repository aktualisieren und die Alexa-Modulinstanz mit **Änderungen übernehmen**
   aktualisieren. Dabei werden KIHouseController und die betroffenen Abschnitte
   bestehender Action-Skripte aktualisiert.
2. **KI-Haussteuerung – ChatGPT + RoomsCatalog** öffnen und die Option
   **Hausfragen zuerst über API beantworten** aktiviert lassen.
3. **API-ZUGRIFF JETZT PRÜFEN** anklicken. Der Test verwendet den gespeicherten
   API-Schlüssel und das ausgewählte Modell. Er zeigt HTTP-Status, sicheren
   API-Fehlercode und eine verständliche Erklärung. Der Schlüssel und rohe
   API-Antworten werden nicht ausgegeben. Ein erfolgreicher Test wird in der
   vorhandenen Kostenstatistik berücksichtigt.
4. Bei 429 den angezeigten Code prüfen:
   `insufficient_quota` / Guthaben-/Ausgaben-/Nutzungslimit: das betroffene
   API-Konto prüfen; `rate_limit_exceeded` / `slow_down`: Anfragerate und Limits
   prüfen. Ohne genaueren Code behauptet die Diagnose keine bestimmte Ursache.

Der kleine Diagnoseaufruf prüft Erreichbarkeit, Schlüssel und Modellzugriff.
Ein erfolgreicher kleiner Aufruf schließt ein Tokenlimit bei umfangreichen
Hausabfragen nicht aus. Deren Logs enthalten deshalb ebenfalls `errorKind`,
`httpStatus`, `apiErrorCode` und `apiErrorType`.

Offizielle Erläuterung:
https://help.openai.com/en/articles/5955604-troubleshooting-api-rate-limits-and-429-errors

## Tests

`test_house_query_failures.php` prüft die geloggten Sprachformen, die sichere
Klassifizierung von API-Fehlern und die tatsächlich gesprochene Action-Fehlerantwort.
`test_house_api_first.php` prüft API-vor-lokal, Erfolg, Quota-/Rate-Ausfälle,
echte Rückmeldungen, unveränderte Messwerte, Diagnose und fehlende lokale Auswertung.
`test_house_visual_answers.php` führt die echte APL-Ausgabe für Archiv, API,
Rückfall und Fehler aus. Die Shelly-Tests prüfen zusätzlich Archivzeitraum,
Varianten und die Migration des erzeugten Skripts.
