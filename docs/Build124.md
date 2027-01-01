# Build 124 – Wohnzimmer: Hue- und KNX-Gesamtstatus

Die sieben Rückmeldequellen des bestehenden Deckenlicht-Gesamtstatus (GA 1/4/64) werden unverändert übernommen. Die tatsächliche KNX-Versorgung und der native Hue-Leuchtzustand werden als getrennte Größen ausgewertet. Dies ist eine lesende Ergänzung der bestehenden Statusberechnung, keine neue Schaltfreigabe.

| Aktor/Kanal | Stromversorgung | Status-GA | Symcon-Variable |
| --- | --- | --- | --- |
| 1.1.7 | vorne, DPT 2 | 1/4/42 | 55702; Priorität 31106 |
| 1.1.62 A | Couch/Keyboard A | 1/4/78 | 13727 |
| 1.1.62 B | links | 1/4/37 | 36213 |
| 1.1.62 C | Mitte links | 1/4/38 | 23380 |
| 1.1.62 D | Couch/Keyboard D | 1/4/79 | 24251 |
| 1.1.62 E | rechts | 1/4/39 | 56851 |
| 1.1.62 F | Mitte rechts | 1/4/40 | 38930 |
| 1.1.60 F | separate LED-Schlange | 1/4/72 | 16292 |

- Native Gruppenstatusvariablen: Wohnzimmer #55957 (Instanz #57815), LED-Schlange #18318 (Instanz #10993).
- Gruppenzuordnung sowie Instanz-, GA-, Datentyp- und Ressourcenidentitäten werden zur Laufzeit geprüft. Abweichungen ergeben unbekannt.
- Nur wenn alle acht relevanten Versorgungsquellen AUS melden, überstimmt dies einen alten EIN-Wert der Wohnzimmer-Hue-Gruppe. Die separate Schlange wird bereits bei ihrer eigenen Rückmeldung AUS als AUS dargestellt. Bei teilweiser Versorgung entscheidet die ausreichend aktuelle native Gruppenmeldung; nach Relaisänderung muss eine neuere Meldung vorliegen. Nach fünf Minuten ohne native Aktualisierung wird der letzte Wert als nicht aktuell dargestellt.
- Der Ersatz für die alte Bestätigung „alle Hue über 1/4/72“ ist automatisch. Die alten Konfigurationsfelder bleiben nur technisch kompatibel registriert, sind nicht mehr sichtbar.
- Sechs Hue-Versorgungsabgänge werden nicht als sechs leuchtende Lampen gezählt; die native Gruppe und die separate Schlange werden als logische Gruppen dargestellt. Einzelne Hue-Leuchtzustände sind im vorliegenden Inventar nicht nachweisbar.
- KNX-Gruppenstatus, Glastaster-, Szenen- und Dimmwege bleiben unverändert. Keine Änderung an RoomsCatalog EDIT/PROD, keine neue Geräteaktion, keine zusätzlichen KNX-Leseabfragen.
- Ergebnis: IPSLightingStatus, Hausdiagnose, Alexa-Lichtvisualisierung und Widget. Vor-Ort-Test: alle AUS; einen einzelnen Deckenabgang EIN bei Hue AUS; native Gruppe EIN/AUS; separate Schlange; alle AUS; Glastaster-GA 1/4/64 und 1/4/41.
