# Kochmappe auf Alexa

In der Instanz **IPSAlexaHaussteuerung** steht oben **Kochen – Word-Kochmappe**. Mit **Word-Datei auswählen → Prüfen und speichern** die DOCX-Datei hochladen. Nach erfolgreicher Prüfung schließt sich der Dialog. Im Formular stehen die Bestätigung und die Anzahl der erkannten Rezepte. Beim nächsten Upload ersetzt Symcon die bisherige Kochmappe nach erfolgreicher Prüfung.

Die Kachel **Kochen** auf dem Startbildschirm öffnet die Rezeptübersicht. Für den direkten Sprachaufruf **Kochen** als Wert im Alexa-Slot `Device` des vorhandenen `GetHaus`-Intents hinterlegen, falls Alexa das Wort noch nicht an den Skill liefert. Rezeptnamen können über den vorhandenen freien Frageslot übergeben werden, etwa mit „Frage Apfelstrudel“. Die ergänzten Muster „Zeige Rezept für …“ und „Öffne Rezept für …“ stehen in [HomeAgentFrageIntent.json](HomeAgentFrageIntent.json) und müssen für diese Satzformen im Alexa-Sprachmodell übernommen werden.

Beim Antippen eines Rezepts oder beim Sprachaufruf öffnet sich dieselbe Rezeptseite. Das Foto steht links, die Zutaten rechts und die nummerierte Zubereitung darunter. Eine Zutat antippen, um sie abzuhaken. Die Häkchen gelten für die gerade geöffnete Seite.

Bei mehreren Treffern kannst du die angebotene Ziffer sagen oder die Kachel antippen. Die Rezeptseite bittet das Echo per APL, den Bildschirm beim Lesen bis zu 15 Minuten wach zu halten. Danach gilt der angefragte Leerlauf von zwei Minuten. Die tatsächliche Laufzeit hängt vom Echo ab.

Die Kochmappe wird nach einem neuen Upload neu eingelesen. Neue Rezeptnamen als Word-Überschrift oder im vorhandenen Überschriftenformat anlegen. Überschriften wie **Zutaten** und **Zubereitung** helfen bei der Zuordnung. Die Seite verwendet den Text aus der Kochmappe. Das erste eingebettete JPEG oder PNG ab der Rezeptüberschrift dient als Foto und wird über den bestehenden HTTPS-Bilder-WebHook ausgeliefert.

Für Rezepte ohne Foto verwendet die mitgelieferte Zuordnung diese Beispielbilder. Andere neue Rezepte ohne Bild erscheinen mit dem Kochsymbol.

- [Erdbeer-Tiramisu, Bashiba auf Chefkoch](https://www.chefkoch.de/rezepte/1033988711441/Erdbeer-Tiramisu.html)
- [Sahnedessert als Beispiel für Rahmcreme, Magic Drinks](https://www.magic-drinks.com/productos/cremosos/cremoso-de-vainilla)
- [Marmeladengläser als gemeinsames Motiv, NIST](https://www.nist.gov/blogs/blogrige/its-sampling-and-buying-jam)
