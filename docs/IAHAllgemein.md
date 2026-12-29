# Allgemein auf dem Echo Show

1. ipspatami 3.7 Build 7 und danach IPSAlexaHaussteuerung Build 74 installieren. In der Instanz unter Alexa Widgets „Allgemein“ aktivieren und übernehmen. Bei widget_patch_custom_block_preserved oder general_route_anchor_invalid im Log das eigene Action-Skript mit resources/action_entry.php abgleichen.
2. Im bestehenden Skill das zusätzliche Paket aus integrations/alexa-widgets/skill-package/dataStorePackages/IAHAllgemein einbinden. Im Editor den Inhalt von documents/document.json verwenden. WIDGET_M, de-DE, Paket-ID IAHAllgemein. Die bisherigen drei Widgets behalten. Für eine Veröffentlichung eigene Vorschau und eigenes Icon einsetzen.
3. Auf dem Echo hinzufügen, unten anmelden und in Symcon freigeben. Die globale Aktionsfreigabe gilt auch für die bisherigen Widgets. Vor Aktivierung deren Zuordnungen prüfen. Ohne Freigabe bleiben die drei Navigationstasten gesperrt.
4. Hausvisu öffnet die Hauptseite. WebFront verwendet die Seitenzuordnung webfront oder die Basisadresse mit StartPage bzw. WfcId. Eine Anmeldung kann nötig sein. Kachelvisu nutzt die bestehende HTML-Route kacheltest mit ihrer Instanz und Anmeldekonfiguration. Ein ausgeschalteter Kacheltest sperrt die Taste.
5. Die Anzeige nutzt Hausmodus, VarAussenTemp und Licht-Rückmeldungen aus RoomsCatalog PROD. Die Uhrzeit unten ist der letzte übertragene Stand. Antippen fordert neue Daten an. Zwischen zwei Aufrufen mindestens zwei Sekunden abwarten.

Die Eingabedateien unter integrations/alexa-widgets/general bearbeiten und generate.py ausführen. Die Widget-Diagnose meldet general_open_home, general_open_webfront bzw. general_open_tile bei angenommener Navigation. Den tatsächlichen Seitenaufbau am Gerät prüfen.
