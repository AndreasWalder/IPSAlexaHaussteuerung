# Kochmappe auf Alexa

In der Instanz **IPSAlexaHaussteuerung** steht oben **Kochen – Word-Kochmappe**. Mit **Word-Datei auswählen → Prüfen und speichern** die DOCX-Datei hochladen. Nach erfolgreicher Prüfung schließt sich der Dialog. Im Formular stehen die Bestätigung und die Anzahl der erkannten Rezepte. Beim nächsten Upload ersetzt Symcon die bisherige Kochmappe nach erfolgreicher Prüfung.

Die Kachel **Kochen** auf dem Startbildschirm öffnet die Rezeptübersicht. Für den direkten Sprachaufruf **Kochen** als Wert im Alexa-Slot `Device` des vorhandenen `GetHaus`-Intents hinterlegen, falls Alexa das Wort noch nicht an den Skill liefert. Rezeptnamen können über den vorhandenen freien Frageslot übergeben werden, etwa mit „Frage Apfelstrudel“. Die ergänzten Muster „Zeige Rezept für …“ und „Öffne Rezept für …“ stehen in [HomeAgentFrageIntent.json](HomeAgentFrageIntent.json) und müssen für diese Satzformen im Alexa-Sprachmodell übernommen werden.

Beim Antippen eines Rezepts oder beim Sprachaufruf öffnet sich dieselbe Rezeptseite. Das Foto steht links, die Zutaten rechts und die nummerierte Zubereitung darunter. Eine Zutat antippen, um sie abzuhaken. Die Häkchen gelten für die gerade geöffnete Seite.

Bei mehreren Treffern kannst du die angebotene Ziffer sagen oder die Kachel antippen. Die Rezeptseite bittet das Echo per APL, den Bildschirm beim Lesen bis zu 15 Minuten wach zu halten. Danach gilt der angefragte Leerlauf von zwei Minuten. Die tatsächliche Laufzeit hängt vom Echo ab.

**Zurück** führt aus einem Rezept auf die zuletzt geöffnete Seite der Rezeptübersicht, zur Zutatensuche oder zur nummerierten Auswahl. Ein Kochvorschlag, der zu einem Rezept geöffnet wurde, führt zurück zum Rezept. **Haus** öffnet die Hausstartseite.

Beim geöffneten Rezept funktionieren Anfragen wie „Ersten Schritt vorlesen“, „Nächster Schritt“, „Lies die Zubereitung vor“ und „Welche Zutaten brauche ich dafür?“. „Zeige mir Rezepte mit Milch und Eiern“ sucht in den Zutatenlisten nach beiden Zutatennamen. Bei „Rezepte mit nur Milch und Eiern“ erscheinen Rezepte mit weniger zusätzlichen Zutaten zuerst. Wenn der Skill den Satz nicht erkennt, lässt sich der vorhandene Einstieg „Frage …“ verwenden. Zusätzliche Sprechmuster stehen in der Alexa-Intent-Datei.

Im geöffneten Rezept liest „Vorlesen“ den aktuellen Schritt und „Und dann?“ den nächsten. Bei „Wie mache ich das bei meinem Dampfbackofen?“ verwendet der Skill das geöffnete Rezept oder fragt nach dem Gericht, wenn der Bezug fehlt.

Unter der Zubereitung stehen **Empfohlene Geräte**. „Bitte Einstellungen übernehmen“ nennt eine Vorschau der im Rezept angegebenen Ofenwerte. Die Vorschau ist eine Datenbasis für spätere Geräteanbindung und führt keine Geräteaktion aus.

Wenn **Freie Kochfragen an die KI senden** aktiv ist, nutzt der Skill bei offenen Fragen im Kochmenü den vorhandenen OpenAI-Zugang. Dafür werden die aktuelle Frage und gegebenenfalls das geöffnete Rezept oder der Name des gewählten Küchengeräts übermittelt. Zutaten, Schritte und eindeutige Geräteeinstellungen aus dem Rezept beantwortet der Skill lokal.

„Wie mache ich Risottoreis mit meinem Dampfgarer?“ funktioniert auch ohne geöffnetes Rezept. Bei eindeutiger Zuordnung im RoomsCatalog zeigt Alexa eine Seite **KI-Kochvorschlag** mit Kacheln für verfügbare Angaben wie Betriebsart, Temperatur, Garzeit, Einsatz, Einschub und Flüssigkeit. Die Anzeige nennt Richtwerte zur manuellen Einstellung. Folgefragen können sich auf den angezeigten Vorschlag beziehen.

Die Kochmappe wird nach einem neuen Upload neu eingelesen. Neue Rezeptnamen als Word-Überschrift oder im vorhandenen Überschriftenformat anlegen. Überschriften wie **Zutaten** und **Zubereitung** helfen bei der Zuordnung. Die Seite verwendet den Text aus der Kochmappe. Das erste eingebettete JPEG oder PNG ab der Rezeptüberschrift dient als Foto und wird über den bestehenden HTTPS-Bilder-WebHook ausgeliefert.

Für Rezepte ohne Foto verwendet die mitgelieferte Zuordnung diese Beispielbilder. Andere neue Rezepte ohne Bild erscheinen mit dem Kochsymbol.

- [Erdbeer-Tiramisu, Bashiba auf Chefkoch](https://www.chefkoch.de/rezepte/1033988711441/Erdbeer-Tiramisu.html)
- [Sahnedessert als Beispiel für Rahmcreme, Magic Drinks](https://www.magic-drinks.com/productos/cremosos/cremoso-de-vainilla)
- [Marmeladengläser als gemeinsames Motiv, NIST](https://www.nist.gov/blogs/blogrige/its-sampling-and-buying-jam)
