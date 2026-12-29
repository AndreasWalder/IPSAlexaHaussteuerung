# Allgemein auf dem Echo Show

1. ipspatami 3.7 Build 7 und danach IPSAlexaHaussteuerung Build 74 installieren. In der Instanz unter Alexa Widgets „Allgemein“ aktivieren und übernehmen. Bei widget_patch_custom_block_preserved oder general_route_anchor_invalid im Log das eigene Action-Skript mit resources/action_entry.php abgleichen.
2. Im bestehenden Skill das zusätzliche Paket aus integrations/alexa-widgets/skill-package/dataStorePackages/IAHAllgemein einbinden. Im Editor den Inhalt von documents/document.json verwenden. WIDGET_M, de-DE, Paket-ID IAHAllgemein. Die bisherigen drei Widgets behalten. Für eine Veröffentlichung eigene Vorschau und eigenes Icon einsetzen.
3. Auf dem Echo hinzufügen, unten anmelden und in Symcon freigeben. Die globale Aktionsfreigabe gilt auch für die bisherigen Widgets. Vor Aktivierung deren Zuordnungen prüfen. Ohne Freigabe bleiben die drei Navigationstasten gesperrt.
4. Hausvisu öffnet die Hauptseite. WebFront verwendet die Seitenzuordnung webfront oder die Basisadresse mit StartPage bzw. WfcId. Eine Anmeldung kann nötig sein. Kachelvisu nutzt die bestehende HTML-Route kacheltest mit ihrer Instanz und Anmeldekonfiguration. Ein ausgeschalteter Kacheltest sperrt die Taste.
5. Die Anzeige nutzt Hausmodus, VarAussenTemp und Licht-Rückmeldungen aus RoomsCatalog PROD. Die Uhrzeit unten ist der letzte übertragene Stand. Antippen fordert neue Daten an. Zwischen zwei Aufrufen mindestens zwei Sekunden abwarten.

Die Eingabedateien unter integrations/alexa-widgets/general bearbeiten und generate.py ausführen. Die Widget-Diagnose meldet general_open_home, general_open_webfront bzw. general_open_tile bei angenommener Navigation. Den tatsächlichen Seitenaufbau am Gerät prüfen.

## Lokaler Browser ab Build 76

Zuerst Patami 3.7 Build 8 installieren, dann Haussteuerung Build 76 und in der Instanz übernehmen. Die bisherigen Alexa-Widget-Dateien bleiben gleich. Bei widget_patch_custom_block_preserved das eigene Action-Skript mit dem aktuellen Widget-Block abgleichen.

Unter Alexa Widgets → Allgemein → Lokale Visualisierung die interne Basisadresse ohne Pfad und Zugangsdaten eintragen, z. B. http://192.168.10.20:3777. Zulässig sind private IPv4-Adressen (10/8, 172.16/12, 192.168/16). Die beiden IDs auf 0 lassen, um die bestehenden Instanzen zu verwenden, oder getrennt eintragen. Im Heimnetz zunächst direkt in Silk testen. Die lokale URL wird über Alexa an das Gerät übermittelt. Bei HTTP ist die Verbindung im LAN unverschlüsselt. Keine Portfreigabe einrichten.

- Automatisch prüft beim Öffnen die APL-Eigenschaft environment.allowOpenURL. Bei Ablehnung oder gemeldetem Fehler geht es zur bisherigen Alexa-Ansicht.
- Lokaler Browser zeigt bei Ablehnung eine Meldung und ermöglicht den manuellen Wechsel. Eine leere Basisadresse oder ungültige Zuordnung verwendet die bisherige Ansicht.
- Alexa Web API behält den bisherigen Aufruf bei. Hausvisu bleibt unverändert.
- Pro Echo steht das letzte Ergebnis in der Geräteliste. „erlaubt“ ist keine Bestätigung, dass der Browser die Website laden konnte. Bei leerer Seite zur APL-Ansicht zurückkehren und „In Alexa öffnen“ wählen. Nach 120 Sekunden erneut vom Widget starten.

## Schnellstart und Vollbild ab Build 77

Einmal in der Instanz übernehmen. Patami Build 8 und das Widget bleiben unverändert. „In Alexa öffnen“ ist standardmäßig ausgeblendet. Für rein lokale Aufrufe „Lokaler Browser“ auswählen. Automatisch behält den Rückfall auf die Alexa-Ansicht bei gemeldeten Fehlern.

Beim ersten Aufruf prüft das Modul die Browserfreigabe. Danach kann das Echo 24 Stunden lang per OpenURL direkt beim Anzeigen des APL-Dokuments starten. Die APL-Umgebung wird weiterhin lokal geprüft. Eine erneute Freigabeprüfung in Symcon findet bei jedem Start statt. browser_fast_webfront und browser_fast_tile markieren den Schnellstart. Bei Startfehler oder Sperre wird die gespeicherte Freigabe verworfen.

Die Vollbildtaste nutzt jetzt /hook/iah-visu-<Instanz-ID>. Die Seite kommt aus dem Modul. Keine Datei unter /user/ erforderlich. Der Browser darf die statische Oberfläche einen Tag zwischenspeichern. Ein einmaliges Ticket im URL-Fragment ist 60 Sekunden gültig. Nur das Ziel und die ID werden per POST zurückgegeben. Das Ticket ersetzt weder eine Visualisierungsanmeldung noch den Schutz eigener /user/-Inhalte. Nur im vertrauenswürdigen Netz betreiben, möglichst HTTPS verwenden. Die Taste fordert Vollbild per Berührung an. Falls die eingebettete Ansicht leer bleibt, „Direkt öffnen“ wählen. Silk kann Vollbild ablehnen oder beenden.

### Eigene Seiten und Bilder

„Lokale Inhalte“ prüft bei Bedarf über /user/iah-visu-check.txt die normale Browseranmeldung auf derselben Adresse und demselben Port. Das Modul legt die harmlose Textdatei beim Übernehmen im Symcon-Ordner user an. Nach erfolgreicher Prüfung öffnet die Vollbildseite die gewählte Startansicht erneut. Silk kann den Dialog in einem eingebetteten Fenster unterdrücken. Dann die Prüfdatei direkt in Silk über HTTPS öffnen und im selben Browser das Widget erneut starten. Die Meldung IAH-USER-OK bestätigt den Ordnerzugriff, nicht die Erreichbarkeit jedes Bildes. Gleiche Adresse, gleiches Protokoll und gleicher Port sind wichtig. Keine Kennwörter über HTTP eingeben. Bei anderen Hosts, Ports oder abweichenden Berechtigungen ist eine gesonderte Prüfung erforderlich.

## Automatisches Vollbild und Alexa-Hausvisualisierung ab Build 81

„Automatisches Vollbild mit Menü über lokalen WebHook“ eingeschaltet lassen. Silk bekommt direkt beim Laden eine Vollbildanforderung. Falls der Browser eine Benutzergeste verlangt, versucht die Seite es beim Tippen in die gleichursprüngliche Symcon-Ansicht erneut. ☰ bietet weiterhin eine Vollbildtaste. Nach bewusstem Beenden wird erst beim nächsten Start wieder automatisch umgeschaltet.

Für ☰ → Alexa-Hausvisualisierung die zentrale Echo-Ausgabe aktivieren. Im Widget-Konfigurator das freigegebene Echo auswählen, die passende Echo-Remote-2-Instanz auswählen und „Echo für Hausvisualisierung zuordnen“ drücken. Danach die lokale Ansicht erneut über das Widget starten. Zum Entfernen der Bindung „Zuordnung entfernen“ wählen und speichern. Die Gerätezuordnung manuell prüfen.

Die Seite erhält pro Aufruf ein einmaliges, maximal eine Stunde gültiges Ticket zum Anfordern des festen Befehls „öffne Haussteuerung“. Beim Antippen prüft Symcon erneut die Freigabe und das zugeordnete Einzelgerät. Kein Versand an eine Gruppe oder das Standardgerät. Echo Remote muss TextCommand unterstützen. Ob Alexa den Skill tatsächlich öffnet, hängt von der Geräte- und Skillkonfiguration ab. Der direkte Weg über das Widget bleibt verfügbar.

## Kachelvisu ab Build 82

Beim lokalen Start prüft die Vollbildseite schon während der Ladephase auf das Kacheldokument. Sie erfasst Berührungen auch am Fenster und in eingebetteten Dokumenten desselben Ursprungs. Für die erste Minute prüft sie zusätzlich, ob der Browser eine Nutzeraktion innerhalb der Ansicht meldet. Bei erfolgreichem Vollbild oder manuellem Beenden endet die Prüfung. Keine Berührung wird unterdrückt oder künstlich ausgelöst. Falls Silk die Anforderung ablehnt, bleibt ☰ → Vollbild verfügbar.

Test mit node tests/test_iah_fullscreen.cjs. Auf dem Echo nach dem Update die Kachelvisu über das Widget neu starten und eine Kachel antippen.
