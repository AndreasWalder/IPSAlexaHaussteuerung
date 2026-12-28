# KNX-gespeiste Hue-Lampen (Build 21)

Die Geräteverkabelung gehört zum vorhandenen KNX-Schalteintrag im RoomsCatalog EDIT, nicht in eine zweite Lampenliste. PROD ist wie bisher die einzige gelesene Grundlage für Hausdiagnose und Adaptive Lighting. Kein Gerätekommando und keine Änderung bestehender Alexa-Aktionen durch dieses Update.

## Konfigurieren

RoomsCatalog-Konfigurator → Adaptive Lichtsteuerung (RoomsCatalog EDIT) → vorhandener KNX-Schalteintrag. Er benötigt eine eigene boolesche KNX-Rückmeldung und Befehlsvariable. Beide müssen unterschiedliche KNX-Instanzen sein und dürfen nicht dieselbe Gruppenadresse haben. Einschalten entspricht true.

- **Hue-Instanzen / Online-ID**: kommagetrennte IDs der tatsächlich von diesem Aktor versorgten HUE Light-Instanzen. Optional Instanz-ID:Online-Variable (Validierung der Quelle).
- **Hue Start s**: 5–300 Sekunden, Standard 45. Erst nach gültiger Online-Bestätigung kann die hypothetische Hue-Einstellung folgen.
- **Hue Einzelprofile (JSON)**: optionales JSON-Objekt mit Instanz-IDs als Schlüsseln. Zulässige individuelle Eigenschaften: dayBrightness/nightBrightness (1–100), dayColor/nightColor (#RRGGBB). Alle anderen Werte bleiben gemeinsame Tag-/Nachtprofile.
- Keine automatische Zuordnung aufgrund des Namens. Eine Hue-Instanz darf nur einer Versorgung zugeordnet sein. Bereits anderweitig verwendete Hue-Variablen werden als Prüfhilfe ausgewiesen, nicht umgeschrieben.

Alternativ stellt der Konfigurator die Methode RCC_ConfigureHuePower(Instanz-ID des Konfigurators, bestätigte KNX-Befehlsvariable, Hue-Instanzliste, Startzeit) bereit. Sie sucht einen eindeutigen vorhandenen Schaltgeräte-Eintrag, prüft die Objektzuordnung und legt ausschließlich im EDIT ein gesichertes Update an. PROD wie gehabt erst nach manueller Prüfung übernehmen. Das Modul installiert keine Geräte-Mappings automatisch.

## Erreichbarkeit

Hue Light und HUE Zigbee Connectivity werden anhand derselben Bridge (ConnectionID) und Hue DeviceID eindeutig zugeordnet. Im Connectivity-Modul muss die Statusvariable (Ident State) aktiviert werden. Nur die bekannten Zustände connected, disconnected, connectivity_issue und unidirectional_incoming werden ausgewertet; fremde String-Inhalte werden nicht protokolliert. Boolesche Erreichbarkeit ist auch möglich. Lampen-Status (on) ist **keine** Erreichbarkeit.

| Befund | Auswertung |
|---|---|
| KNX-Rückmeldung AUS | Erwartungsgemäß ohne Versorgung, kein Offline-Fehler |
| KNX-Rückmeldung EIN, Hochlauf | Startphase |
| KNX-Rückmeldung EIN, seit Einschalten beobachtete vollständige Verbindung | Online beobachtet |
| KNX-Rückmeldung EIN, nach Hochlauf seit Einschalten gemeldete unterbrochene/unvollständige Verbindung | Prüfhinweis |
| Keine passende oder zu alte Erreichbarkeitsmeldung | Unbekannt, kein Defektbeweis |

Die getrennte KNX-Rückmeldung ist ein Aktorstatus, keine Messung der tatsächlichen Netzspannung. Passive Statusdaten können veraltet sein. Im Zweifel keine Freigabe. Die Hausdiagnose und Alexa-Lichtdiagnose zeigen diese Befunde; bei fehlender Statusvariable wird die Connectivity-Instanz im Diagnoseformular angezeigt.

## Analyse und späterer Betrieb

Bei Bewegungsanforderung und ausgeschalteter bestätigter Versorgung wird ausschließlich ein Plan erzeugt: KNX EIN → Rückmeldung abwarten → je Hue-Lampe bestätigte Erreichbarkeit abwarten → Einstellungen des Profils. Bei fehlender Online-Bestätigung nicht fortfahren. Bei anderweitiger Katalogzuordnung den Konflikt zuerst prüfen. Bei bereits eingeschalteter Versorgung wird beobachtet, da manuelle Bedienung nicht nachweisbar ausgeschlossen ist.

Ein realer Aktoraufruf, Hue-Steuerung, eine automatische Abschaltung oder eine Änderung des bestehenden Alexa-Schaltpfads sind in diesem Build ausdrücklich **nicht aktiv**.

## Build 22: vorhandenen falsch zugeordneten Dimmer auf eine bestätigte Hue-Gruppe korrigieren

`RCC_ConfigureHueGroupDimmer(ConfiguratorID, KNXCommandID, HueGroupInstanceID, OldHueBrightnessID, OldWrongStatusID, Consumers, StartupSeconds, Apply)` verwendet die bereits vorhandenen Schalter-/Dimmer-Katalogeinträge. Standardmäßig ist dies nur eine Vorschau (Apply=false). Erst bei Apply=true erfolgt ein gesichertes EDIT-Update. Keine Geräteschaltung, keine automatische PROD-Übernahme. Eine anderswo referenzierte alte Entity, eine eigene alte Lichtregel, abweichende Stromversorgung oder mehrdeutige Zuordnung blockiert die Korrektur. Die tatsächliche Gruppenmitgliedschaft muss der Betreiber bestätigen; die Methode prüft den Typ und die gemeinsame Bridge.

Der alte falsche Dimmeintrag wird ersetzt, der tatsächliche Schalter bleibt unverändert. Die neue Dimmer-Entity gehört zum existierenden Versorgungsschalter. Der Dimmer erhält die native Gruppenhelligkeit; der KNX-Status ist der Versorgungszustand, die Hue-Gruppenrückmeldung wird getrennt diagnostiziert. Die vorhandenen Einzelprofile bleiben am Stromkreis. KI-Freigaben werden nicht erweitert. Keine zweite Liste.

Nach dem Update des Moduls den durch das Modul installierten Licht-Renderer aktualisieren (bestehende Installations-/Updatefunktion). Alexa-Lichtsteuerung: Bei einem explizit gekennzeichneten Hue-Gruppendimmer muss die KNX-Rückmeldung EIN und jede Hue-Erreichbarkeit seit dem Einschalten bestätigt sein. Ist das nicht der Fall, fordert Alexa zum Einschalten bzw. Warten auf. Der Dimmbefehl selbst schaltet nicht zusätzlich KNX ein, wartet nicht blockierend und dimmt nicht bei fehlender Rückmeldung. 0 % schaltet die Versorgung nicht aus; der Versorgungsstatus kann auch nicht von einem alten Helligkeitswert überschrieben werden. Andere Dimmer und die KI-Schreibfreigaben bleiben unverändert. Das gilt für den Alexa-Licht-Renderer, nicht für direkt extern ausgelöste Hue-Befehle oder eigene Altskripte.


## Build 49: manuelles Hue-Dimmen nach KNX-Hochlauf

Die Hue-Bridge muss dieselbe positive Verbindungsinformation nicht mit jedem KNX-Einschalten erneut an Symcon liefern. Deshalb wird beim expliziten Alexa-Dimmbefehl unterschieden:

- Bei eindeutigem KNX-EIN, validierter Gruppe, nativer Helligkeitsaktion und positivem Verbindungswert jedes Verbrauchers darf die Helligkeit unmittelbar angefordert werden, wenn Erreichbarkeit seit dem Einschalten gemeldet wurde.
- Bei älterem positivem Verbindungswert darf derselbe manuelle Befehl auch bei einer seit dem Einschalten tatsächlich geänderten nativen Eigenschaft des jeweiligen Hue-Verbrauchers angefordert werden. Ohne solche Aktivität wird seine konfigurierte Hochlaufzeit abgewartet (Standard 45 Sekunden). Nach dem Hochlauf darf bei weiterhin positivem gecachtem Verbindungswert ein einzelner nativer Hue-Helligkeitsbefehl versucht werden.
- Ein alter positiver Wert und lokale Eigenschaftsaktivität sind **kein physischer Erreichbarkeitsnachweis**. Explizit negative, unbekannte oder nicht initialisierte Erreichbarkeit, ungültige Zuordnungen und ausgeschaltete/unklare KNX-Versorgung bleiben gesperrt. Kein KNX-Schaltbefehl, keine Warte-Schleife oder Wiederholung. Die streng lesende automatische Planung bleibt unverändert.
- `HueDim.ready` und `HueDim.error` enthalten die Freigabe-/Abbruchursache samt Objekt-IDs in der einheitlichen Hausanalyse. Eine angenommene Anforderung ist keine physische Rückmeldung. 0 % dimmt Hue; der KNX-Aktor bleibt unverändert.
