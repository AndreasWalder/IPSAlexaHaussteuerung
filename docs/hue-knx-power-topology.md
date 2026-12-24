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
