# Kochmappe auf Alexa

Im Modul **IPSAlexaHaussteuerung → Kochen** den vollständigen Pfad zur DOCX-Datei auf dem Symcon-Server eintragen und **Übernehmen** wählen. Das Dienstkonto von Symcon braucht Leserechte für die Datei. Die Pfadangabe und die Word-Datei bleiben auf dem Server.

Die Kachel **Kochen** auf dem Startbildschirm öffnet die Rezeptübersicht. Für den direkten Sprachaufruf **Kochen** als Wert im Alexa-Slot `Device` des vorhandenen `GetHaus`-Intents hinterlegen, falls Alexa das Wort noch nicht an den Skill liefert. Rezeptnamen können über den vorhandenen freien Frageslot übergeben werden, etwa mit „Frage Apfelstrudel“. Die ergänzten Muster „Zeige Rezept für …“ und „Öffne Rezept für …“ stehen in [HomeAgentFrageIntent.json](HomeAgentFrageIntent.json) und müssen für diese Satzformen im Alexa-Sprachmodell übernommen werden.

Die Kochmappe wird nach einer Änderung neu eingelesen. Neue Rezeptnamen als Word-Überschrift oder im vorhandenen Überschriftenformat anlegen. Das erste eingebettete JPEG oder PNG ab der Überschrift dient als Rezeptfoto. Die Fotos werden über den bestehenden HTTPS-Bilder-WebHook ausgeliefert. Beim Antippen oder Sprachaufruf erscheint zuerst eine Seite mit Titel und Foto. Zutaten und Zubereitung werden in einem späteren Schritt ergänzt.

Für Rezepte ohne Foto verwendet die mitgelieferte Zuordnung diese Beispielbilder. Andere neue Rezepte ohne Bild erscheinen mit dem Kochsymbol.

- [Erdbeer-Tiramisu, Bashiba auf Chefkoch](https://www.chefkoch.de/rezepte/1033988711441/Erdbeer-Tiramisu.html)
- [Sahnedessert als Beispiel für Rahmcreme, Magic Drinks](https://www.magic-drinks.com/productos/cremosos/cremoso-de-vainilla)
- [Marmeladengläser als gemeinsames Motiv, NIST](https://www.nist.gov/blogs/blogrige/its-sampling-and-buying-jam)
