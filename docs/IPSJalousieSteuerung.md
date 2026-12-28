# IPSJalousieSteuerung – Pilot und Migrationsablauf

Eigenständige IP-Symcon-Instanz in der Bibliothek IPSAlexaHaussteuerung, Präfix `IJS`. Die vorhandenen KNX-Taster, Aktor-Sperren und Hardware-Windschutz bleiben unangetastet. Keine festen lokalen Objekt-IDs im Repository.

## Installation und Analyse

1. Instanz **IPSJalousieSteuerung** anlegen. Analyse aktivieren. Steuerfreigabe und Übernahmebestätigung ausgeschaltet lassen.
2. PROD-RoomsCatalog auswählen (0 = eindeutige automatische Suche).
3. „Vorhandene Jalousien importieren (lesend)“ betätigen. Der Import liest die statischen initialen Zuordnungen alter Aktionsskripte, ohne sie auszuführen. Er ergänzt neue Zuordnungen, überschreibt bestehende nicht; maximal fünf Mappingsicherungen.
4. Bei Bedarf alte Beschattungsvariable auswählen. Wird sie nicht automatisch eindeutig erkannt, erfolgt kein Übernehmen der historischen Szene. Die historische Gruppe wird aus den expliziten 888/0-Aufrufen ermittelt und nicht auf das ganze Haus vergrößert. Die Schließszene nutzt dieselbe importierte Mitgliedschaft; bei abweichenden realen Gruppen zuerst prüfen.
5. Im Formular Position Ist/Soll, Lamelle Ist/Soll, Schritt/Stop, Etage, Sollwerte und Tür-/Sperrrückmeldungen prüfen. Prozentwerte stammen aus alten Skripten; -1 bedeutet unbekannt, nicht 0 %. Reguläre Beschattung lässt Geräte ohne explizites Preset unberührt. Es werden nur separate direkte geprüfte KNX-Gruppen geschrieben, keine Legacy-Aktionsskripte.
6. Die zentrale **IPSHouseMode** aus Build 47 wird ohne zusätzliche Zuordnung automatisch erkannt. Es gilt ihre bestätigte, stabile und aktuelle Rückmeldung. Widerspruch, Deaktivierung, mehrere Instanzen und veralteter Bericht ergeben unbekannt; kein Rückfall auf Alt-Werte. Nur wenn überhaupt keine IPSHouseMode-Instanz existiert, kann die bisherige explizite Rückmeldepaar-Zuordnung lesend eingesetzt werden. Das Modul ändert Tag/Nacht niemals.

## Hausdiagnose (passiv)

Die bestehende Hausdiagnose liest die Katalog-Zuordnungen und gespeicherten Werte, meldet Soll/Ist-Unterschiede, nicht verifizierte KNX-Bindungen und fehlende separate Lamellenrückmeldung. Sie beobachtet zugehörige Variablen und vorhandene KNX-Logger-Daten. Sie führt keine Skripte und keine KNX-Lese- oder Schreibaufträge aus. Der aktuelle Controller-Bericht wird nur als Cache gelesen; dessen manuelle Geräteaktionen sind keine Aktionen der Hausdiagnose. Raumexport sowie Gesamtexport enthalten Jalousien.

## Übergabe (nicht automatisch)

- Zuerst eine einzelne Jalousie auswählen und deren reale Fahrt, Orientierung, Rückmeldungen, Tür-, Sperr- und Windschutz vor Ort prüfen.
- Alt-Automatik für diese Jalousie bewusst ablösen, aber KNX-Hardwareschutz erhalten. Kein Parallelbetrieb mit weiteren Symcon-Steuerungen. Bestehende Alexa-Regeln erst nach Test umstellen; keine stillschweigende Änderung.
- Sichere Grenzwerte gemäß Aktor/Behang/Hersteller auswählen; keine pauschalen Windwerte voreingestellt. Unbekannte oder veraltete Wetterwerte blockieren eine Fahrt. Schritt/Stop kann bei Stillstand Lamellen bewegen und hat daher dieselben Schutzbedingungen.
- „Zuordnung geprüft“, „Alt-Automatik abgelöst“ und „Schutz geprüft“ je Gerät setzen; Änderungsübernahme, danach „Gespeicherte geprüfte Zuordnungen bestätigen“. Bei geänderter KNX-Bindung oder Zuordnung wird die Freigabe ungültig.
- Erst anschließend die manuelle Steuerung freigeben. `IJS_PlanScene` liefert die Vorschau, `IJS_ExecuteScene` übernimmt gültige Aufträge. Aufträge für Gruppen werden vor dem ersten Schreiben geprüft und erneut vor jedem Telegramm. Fehlende oder widersprüchliche Zuordnungen blockieren die Fahrt. Keine automatische Wiederholung; bei fehlender Positionsrückmeldung wird keine Lamellenfahrt ausgelöst. Es handelt sich nicht um ein zertifiziertes Sicherheitsmodul.
- Ein Auftrag wird nur als gesendet bzw. beobachtet bezeichnet, nicht als physisch bestätigt, wenn keine Rückmeldung vorliegt. Eine während der Sequenz eintretende Sperre beendet ausstehende Aktionen; bereits gesendete Telegramme können nicht zurückgenommen werden.
- Solaranalyse liefert zunächst ausschließlich Vorschläge auf Basis konfigurierter Quellen, Fassadenwinkel, Temperatur und Tagmodus. Automatische Fahrten, Rückfahrten und zeitbasierte Übersteuerung sind bewusst noch nicht freigegeben.

## Alexa / Widget

Die fünf Aktionsvariablen `SceneOG`, `SceneEG`, `SceneKG`, `SceneALL`, `SceneLegacyShade` verwenden dieselben Werte: 1 Auf, 2 Zu, 3 Beschatten, 4 Schritt/Stop. In der alten Beschattungsgruppe sind nur 2, 3 und 4 vorgesehen; 1 ist dort kein allgemeiner Auf-Befehl. In deinem Skill vorhandene Widget-/VoiceRule-Zuordnungen können später auf diese Variablen umgestellt werden; Tag/Nacht bleibt bei der zentralen Hausmodus-Instanz. Keine Alexa-Berechtigungen oder produktive Skill-Konfiguration werden durch den Pilot geändert.
