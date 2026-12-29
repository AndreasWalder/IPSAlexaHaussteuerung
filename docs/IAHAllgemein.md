# Allgemein auf dem Echo Show

1. ipspatami 3.7 Build 7 und danach IPSAlexaHaussteuerung Build 74 installieren. In der Instanz unter Alexa Widgets „Allgemein“ aktivieren und übernehmen. Bei widget_patch_custom_block_preserved oder general_route_anchor_invalid im Log das eigene Action-Skript mit resources/action_entry.php abgleichen.
2. Im bestehenden Skill das zusätzliche Paket aus integrations/alexa-widgets/skill-package/dataStorePackages/IAHAllgemein einbinden. Im Editor den Inhalt von documents/document.json verwenden. WIDGET_M, de-DE, Paket-ID IAHAllgemein. Die bisherigen drei Widgets behalten. Für eine Veröffentlichung eigene Vorschau und eigenes Icon einsetzen.
3. Auf dem Echo hinzufügen, unten anmelden und in Symcon freigeben. Die globale Aktionsfreigabe gilt auch für die bisherigen Widgets. Vor Aktivierung deren Zuordnungen prüfen. Ohne Freigabe bleiben die drei Navigationstasten gesperrt.
4. Hausvisu öffnet die Hauptseite. WebFront verwendet die Seitenzuordnung webfront oder die Basisadresse mit StartPage bzw. WfcId. Eine Anmeldung kann nötig sein. Kachelvisu nutzt die bestehende HTML-Route kacheltest mit ihrer Instanz und Anmeldekonfiguration. Ein ausgeschalteter Kacheltest sperrt die Taste.
5. Die Anzeige nutzt Hausmodus, VarAussenTemp und Licht-Rückmeldungen aus RoomsCatalog PROD. Die Uhrzeit unten ist der letzte übertragene Stand. Antippen fordert neue Daten an. Zwischen zwei Aufrufen mindestens zwei Sekunden abwarten.

Die Eingabedateien unter integrations/alexa-widgets/general bearbeiten und generate.py ausführen. Die Widget-Diagnose meldet general_open_home, general_open_webfront bzw. general_open_tile bei angenommener Navigation. Den tatsächlichen Seitenaufbau am Gerät prüfen.

## Lokaler Browser ab Build 75

Zuerst Patami 3.7 Build 8 installieren, dann Haussteuerung Build 75 und in der Instanz übernehmen. Die bisherigen Alexa-Widget-Dateien bleiben gleich. Bei widget_patch_custom_block_preserved das eigene Action-Skript mit dem aktuellen Widget-Block abgleichen.

Unter Alexa Widgets → Allgemein → lokale Visualisierung die interne Basisadresse ohne Pfad und Zugangsdaten eintragen, z. B. http://192.168.10.20:3777. Zulässig sind private IPv4-Adressen (10/8, 172.16/12, 192.168/16). Die beiden IDs auf 0 lassen, um die bestehenden Instanzen zu verwenden, oder getrennt eintragen. Im Heimnetz zunächst direkt in Silk testen. Die lokale URL wird über Alexa an das Gerät übermittelt. Bei HTTP ist die Verbindung im LAN unverschlüsselt. Keine Portfreigabe einrichten.

- Automatisch prüft beim Öffnen die APL-Eigenschaft environment.allowOpenURL. Bei Ablehnung oder gemeldetem Fehler geht es zur bisherigen Alexa-Ansicht.
- Lokaler Browser zeigt bei Ablehnung eine Meldung und ermöglicht den manuellen Wechsel. Eine leere Basisadresse oder ungültige Zuordnung verwendet die bisherige Ansicht.
- Alexa Web API behält den bisherigen Aufruf bei. Hausvisu bleibt unverändert.
- Pro Echo steht das letzte Ergebnis in der Geräteliste. „erlaubt“ ist keine Bestätigung, dass der Browser die Website laden konnte. Bei leerer Seite zur APL-Ansicht zurückkehren und „In Alexa öffnen“ wählen. Nach 120 Sekunden erneut vom Widget starten.
- Optional integrations/alexa-widgets/IAHVisu.html nach C:\ProgramData\Symcon\webfront\user\ kopieren. Erst wenn /user/IAHVisu.html#tile/12345 mit der eigenen ID erreichbar ist, die Vollbildtaste aktivieren. Vollbild erfordert einen Tipp und Browserunterstützung. Bei blockierter Einbettung „Direkt öffnen“ wählen. Kein erzwungener Dauerbetrieb. Im lokalen Browser gilt die normale Symcon-Anmeldung.
