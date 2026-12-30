# Build 101 – Formularaktualisierung und Alexa-Jalousiebefehle

- Alle acht Module der Bibliothek erhalten unter Version/Build eine einheitliche Schaltfläche „Formular aktualisieren“. Ergebnislisten werden möglichst direkt aktualisiert, strukturelle Änderungen benutzen die native Formularaktualisierung. Keine Geräteaktion durch Aktualisieren; offene Änderungen werden nicht automatisch übernommen.
- RoomsCatalog und Jalousie: Vorschau, Bestätigung und Status aktualisieren sich unmittelbar. Der exakte Vorschau-Token bleibt an die Bestätigung gebunden. Die abschließende Migration muss bei bereits korrigiertem Katalog nicht wiederholt werden.
- Alexa: Explizite Jalousiebefehle werden vor der Navigation behandelt. GetHaus-Slots werden bei unvollständigem SDK-Text rekonstruiert; eine vorhandene zentrale Steuerungsfreigabe bleibt Voraussetzung. Fehler führen zu einer verständlichen Rückmeldung statt zur stillen Navigation. APL-Klicks werden nicht als Sprachbefehle interpretiert.
- Das vorhandene Action-Skript wird gezielt und mit Sicherung aktualisiert; eigener Code bleibt erhalten. Die Hausanalyse zeigt die tatsächlich verknüpften Alexa-Intent-Skripte, den Stand der Sprachbrücke und die letzte Sprachinteraktion getrennt von APL.
- Projektregel in AGENTS.md dauerhaft dokumentiert.

## Test am Echo
In der Modulverwaltung aktualisieren und die Alexa-Instanz übernehmen. Im geöffneten Skill „Öffne die Jalousie im Büro“ sagen. Die Rückmeldung soll den zentralen Auftrag oder eine nachvollziehbare Sperre zeigen, nicht nur das Menü. Danach genügt eine neue Hausanalyse. Die tatsächliche Fahrt am Echo ist nicht durch lokale Mock-Tests belegbar.
