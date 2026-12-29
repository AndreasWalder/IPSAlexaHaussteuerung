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

## Build 51 – KNX-Kanalabgleich und kontrollierte Migration

Build 51 enthält die bereits veröffentlichten Builds 49 (Küchen-Hue-Dimmen) und 50 (Steuerungsreiter nach Alexa-Aktionen). Die Analyse klassifiziert vorhandene Rückmeldevariablen als gleiche Variable, gleichen KNX-Kanal, abweichenden Kanal oder unbekannt. Unterschiedliche Objekt-IDs allein sind kein Fehler. Für Schritt/Stop werden GA, konfigurierte Dimension und konkrete Gründe angezeigt; der vorhandene direkte DPT1-Schutz bleibt unverändert. Separate Lamellen-Soll- und Istwerte werden ausgewiesen.

1. In IPSJalousieSteuerung Analyse aktualisieren und Formular neu öffnen. Der KNX-Kanalabgleich im passiven Diagnosebericht bezieht sich auf PROD; die Zuordnungsvorschläge beziehen sich auf das eindeutig konfigurierte RoomsCatalog **EDIT**. Bereits vorhandene EDIT-Änderungen werden nicht pauschal verworfen.
2. Physisch prüfen, ob der bisherige Skriptkanal tatsächlich zur benannten Jalousie gehört. Ein GA-Abgleich ist kein Vor-Ort-Nachweis. Ausschließlich geschlossene, eindeutige Tausche kompletter AI-Rückmeldepakete (Position/Lamelle/Status) werden als automatische Vorschläge angeboten. Bei fehlendem Kanal, Rollenmix, doppelter ID, geänderten Aliasfeldern oder unvollständiger Kette bleibt der Vorschlag manuell. Keine pauschale ID-Ersetzung oder künstliche Lamellenrückmeldung.
3. Bei deaktivierter manueller Jalousiesteuerung auf **Geprüfte geschlossene Tausche gemeinsam nach EDIT übernehmen** drücken. Die Vorschau ist an die aktuellen EDIT-/PROD-Quellen und die live gelesenen Zuordnungen gebunden. Exaktes EDIT-Backup über die gemeinsame Rotation (max. 5); danach verifizierter, statischer Katalog. Im RoomsCatalogConfigurator die Änderungen kontrollieren und nur die gewünschten Einträge separat nach PROD übernehmen. PROD wird niemals automatisch geschrieben.
4. Neue PROD-Rückmeldezuordnungen erscheinen automatisch im Diagnosebericht. Abweichende Kanalbindung blockiert eine Fahrt im neuen Modul. Mappingsicherung wiederherstellen setzt die Steuerung und Freigaben zurück; die alten Skripte und ETS-Konfiguration werden nicht verändert. Vor Freigabe weiterhin Tür-/Wind-/Sperrschutz vor Ort bestätigen und die bisherige Automatik bewusst ablösen. Änderungen an der KNX-Metadatenstruktur können frühere technische Freigaben ungültig machen; erneut prüfen.

Die passive Hausdiagnose enthält den Kanalabgleich, die konkreten Stop-Prüfgründe und weiterhin die getrennten Controllerdaten. Keine Geräteaktion durch Diagnose oder Katalogmigration.

## Build 65 – manuelle Übernahme im Büro

Der Pilot gilt ausschließlich für das Büro. Die übrigen Kanäle behalten ihre bisherige Steuerung. Eine Sicherung der Symcon-Installation vor dem Wechsel erleichtert die Wiederherstellung bei einem Serverausfall.

1. Bei ruhendem Rollladen und freiem Fahrweg die bisherige Büro-Automatik ausgeschaltet lassen. Analyse, Büro-Test und manuelle Einzelbedienung im Widget bleiben aktiv. Globale Übernahme, neue Modulsteuerung und KNX-Windalarmausgabe bleiben aus.
2. Unter „Büro – bisherige Steuerung ablösen“ zuerst „Übernahme prüfen“. Die Prüfung liest das bisherige Aktionsskript, die beiden Anzeigeereignisse, die KNX-Adressen und die bekannte Sperrvariable. Der Sperrbefehl ist keine unabhängige Rückmeldung.
3. „Büro übernehmen“ speichert die bisherige Aktion und die Ereigniszustände, pausiert die beiden Anzeigeereignisse und verbindet die vorhandene Eingabe mit dem Modul. Es werden keine Geräte angesteuert. Die alten Skripte und der bisherige Controller bleiben installiert. Büro Auto darf während der Übernahme nicht eingeschaltet werden.
4. Status im Widget aktualisieren. Unter Sicht die Einzelbefehle testen. Mitte bleibt 44 Prozent. Als Rückmeldung gilt die KNX-Istposition im Modul und Widget. Die bisherige Eingabe dient als Befehlsweg für bestehende Gruppen. Gruppen können weiterhin weitere Geräte bewegen.
5. „Alte Steuerung wiederherstellen“ verbindet die Originalaktion wieder und stellt die vorherigen Ereigniszustände her. Das inaktive Eingangsskript bleibt zur Wiederverwendung bestehen. Vor Modulwechsel, Deinstallation oder Abschalten der manuellen Einzelbedienung zuerst wiederherstellen.

Die optionalen Wind- und Kontaktprüfungen sperren nach Übernahme neue Fahrbefehle. Sie lösen keine Schutzfahrt aus und halten laufende Fahrten nicht selbst an. Stop bleibt von diesen beiden Prüfungen ausgenommen. Der Kontakt benötigt eine bestätigte Polarität, geprüften Schutz und frische Daten. Ohne diese Prüfungen nur bei freiem Fahrweg und unter Sicht bedienen.

## Build 66 – Visualisierung nach der Übernahme

WebFront und Tile Home verwenden die gemeinsamen EG-/OG-Verknüpfungen. Beim nächsten Analyselauf nach der manuellen Büro-Übernahme oder der geprüften Einzelfreigabe im regulären Modul wird das eindeutige Linkziel gesichert und auf den jeweiligen Modulbefehl umgestellt. Die bestehende Struktur und die alten Gruppeneingänge bleiben erhalten. Bei fremdem Ziel oder fehlender Zuordnung die Hausanalyse unter views prüfen. Die Rückkehr zur vorherigen Büro-Steuerung stellt den Link wieder her.

Die Positionsanzeige kommt vom KNX-Rückmeldeobjekt. Für die übernommene Büro-Einzelbedienung gelten Auf 0 %, Mitte 44 %, Lüften 70 %, Zu 100 % sowie Stop. Der Alexa-Renderer nutzt die Einzelroute und die direkte KNX-Rückmeldung. Für beliebige Zwischenwerte steht über diese Einzelroute kein freier Prozentbefehl zur Verfügung. Beim Büro ist Beschatten nicht eingerichtet. Das Widget danach über „Status jetzt aktualisieren“ neu laden.

Die Froggit-Vorwarnung löst bei Wind ab 20 km/h oder Böen ab 25 km/h eine Zustandsänderung aus. Sie löst keine Fahrt aus und ändert weder KNX-Alarm noch Schutzgrenzen. Wieder scharf nach zehn Minuten mit beiden Messwerten mindestens 5 km/h unter ihrer Warnschwelle. In „Automatische Durchsagen“ die Vorlagen aktualisieren, Echo auswählen und „Windvorwarnung Raffstores“ aktivieren. Vor Freigabe mit der Testfunktion prüfen. Keine Sicherheitsfunktion.
