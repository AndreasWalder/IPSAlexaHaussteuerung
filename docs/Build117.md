# Build 117 – zentrale native Hue-/WLED-AUS-Synchronisierung

Im Modul **Lichtstatus (Symcon / KNX Rückmeldung)** ist die neue Einstellung
„Hue/WLED: bei bestätigtem KNX AUS betroffene native Lampen ausschalten“ standardmäßig
aktiv, solange die Lichtstatus-Instanz aktiv ist. Bestehende einzeln bestätigte
Versorgungszuordnungen bleiben erforderlich. Die Funktion erteilt keine
KNX-Schaltfreigabe und schaltet niemals automatisch EIN.

Die bei der letzten Hausanalyse/Settings offline geprüften Zuordnungen:
- Küche Hue Gruppe und zwei Einzelverbraucher: 1/4/26. Gruppe bevorzugt, Einzelverbraucher als begrenzter Rückfall.
- WLED Küche Theke: 1/4/25.
- Wohnzimmer Schlange Hue: 1/4/72.
- WLED Elternzimmer: 1/4/54 (Hue Elternzimmer sind ausdrücklich separate Lampen).
- WLED Gang: 1/4/80 + 1/4/81, nur beide AUS bedeuten gemeinsame Versorgung AUS.
- Hue Esszimmer (= Wintergarten laut Bestandsereignissen): 1/4/65 + 1/4/66.
- WLED Bad Dusche: 1/4/48, WLED Bad Whirlpool: 1/4/49, getrennt.
- Hue Bad: 1/4/43 + 1/4/44 + 1/4/45, nur alle AUS und ohne Schutz/Modus.
- Hue Wohnzimmer gesamt, Treppenhaus und separates Elternzimmer bleiben native
  Statusanzeige ohne ungesicherte KNX-Kopplung.

Nur initialisierte unabhängige KNX-Rückmeldungen, aktuelle Live-Typen und
native Boolean-Aktion (keine fremde CustomAction) werden verwendet. Das Bad
behält bestehende Sperren, Szenen, Farbsitzung, gemeinsamen Sperrmechanismus
und 20 Minuten Bewegungsruhe. Kein Erzwingen der Gruppenabschaltung bei
Teilbeleuchtung. Keine künstliche Änderung nativer Rückmeldevariablen.

Der getrennte Worker sendet nur bei Widerspruch AUS, je Zyklus höchstens zwei
Versuche (60 s Abstand); neue Versorgungszustände heben die alte Wartezeit
frühestens nach 3 s auf. Vor autorisierten direkten Alexa-Lichtaktionen
und Variablen-/Szenenaktionen aus der VoiceRuleEngine (auch Widget-Regeln)
wird bei verifizierter Zuordnung zuerst die native AUS-Aktion aufgerufen,
anschließend unverändert die eigentliche KNX-Aktion. Kein künstliches Warten
auf Netzwerkbestätigung. Direkte KNX-Taster, fremde Skripte und Alt-Szenen,
die ihre KNX-Aktionen selbst ausführen, werden nicht vorab abgefangen: die
nachgelagerte Status-Synchronisierung greift bei bestätigtem AUS. Ein
stromloser Controller kann keinen Befehl empfangen, der Status in der
Hue-App oder WLED-App ist daher nicht garantiert. Symcon/Alexa lösen den
logischen AUS-Status aus der bestätigten Stromversorgung ab.

Die Liste in der Lichtstatus-Instanz und der Hausanalyse zeigt native Werte,
KNX-Versorgung, Ergebnis und letzten Versuch. Die bestehenden ON-/Szenen-
Skripte bleiben bis zur gezielten Migration mit Abnahme erhalten. Keine
Änderungen an ETS, Wind-/Türschutz, Heizungssteuerung oder Büro-Feedback.
