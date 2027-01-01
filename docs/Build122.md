# Build 122 – sechs Licht-/Modus-Zuordnungen

Update der Bibliothek IPSAlexaHaussteuerung; in **Lichtstatus (Symcon / KNX Rückmeldung)** die gespeicherten Einstellungen beibehalten, **Status jetzt aktualisieren** nur bei Bedarf. Danach in **Hausdiagnose (passiv)** die Diagnose aktualisieren. Die neue Liste **Licht – geprüfte Statuszuordnungen** und der Gesamtexport zeigen dieselbe zentrale Statusansicht.

- 1/1/66: fünf ETS-zugeordnete Rückmeldungen (1/4/10, 1/4/9, 1/4/22, 1/4/80, 1/4/81) separat bewerten. Der Berker-Ausgang 8 besitzt keine eigene Rückmeldung. Auch fünfmal AUS ergibt keinen bestätigten Gesamtstatus. WLED-Versorgung ist nicht gleich WLED-Leuchtzustand.
- 1/1/78: native Wohnzimmer-Hue-Gruppe (#57815 / #55957), nur mit vorhandener expliziter Gruppenbestätigung. Teilversorgung der LED-Schlange 1/4/72 wird separat dargestellt. Nur wenn tatsächlich ALLE Gruppenmitglieder an diesem Versorgungsrelais hängen, darf zusätzlich die neue standardmäßig deaktivierte Bestätigung gesetzt werden. Bei bekannter vollständiger Versorgung AUS überstimmt KNX den nativen Altwert; nach EIN ist eine neue native Meldung erforderlich. Keine neue Schaltfreigabe. Unbekannte oder nicht aktuelle Gruppenwerte bleiben offen.
- 1/1/83: Fernsehmodus (invertierte Hue-Szene), letzter Befehlswert als Modus gekennzeichnet. Keine zusätzliche Lichtkreiszählung; keine Änderung vorhandener Skripte oder Befehlsrichtung.
- 1/1/71: Balkon – letzter Schaltwert geschätzt, keine separate Berker-Rückmeldung, nicht als bestätigt EIN/AUS zählen.
- 1/1/48: Automatikfreigabe separat von Steckdosenrückmeldung 1/4/70. Keine neue Zeitsteuerung.
- 1/1/20: gemeinsame Rückmeldung 1/4/15 plus fehlender Berker-Ausgang 7. Kein vollständiger Türlichtstatus aus der Einfahrtmeldung ableiten.
- OfficeFast116: temporär nicht verfügbare RoomsCatalog-Konfiguratoreigenschaft abgefangen; uneindeutige PROD-Auflösung liefert keinen Katalog. Keine EDIT-Ausweichroute. Bestehende Bürosequenz bleibt unverändert.
- Alexa-Statusansicht, Lichtwidget-Zählung und passive Hausdiagnose verwenden dieselbe zentrale Darstellung. Schaltflächen bleiben Befehle und werden für diese Sonderfälle entsprechend bezeichnet. EG-Widget ergänzt den Hue-Gruppenstatus.

Die Zuordnung basiert auf dem bestätigten ETS-Stand, exakten Symcon-IDs, GA und unveränderten Objektzuordnungen. Werte sind lokale Symcon-Cachewerte, keine unabhängig gemessene Leuchtstärke oder elektrische Kontaktprüfung. Keine Änderung von ETS, RoomsCatalog, Szenen, Intents, Aktoren, Archivierung oder Schaltberechtigungen durch Build 122.
