# Build 136 – zentrale WLED-Ausschaltreihenfolge

Für die bereits bestätigten PROD-Zuordnungen WLED Dusche und Elternzimmer:
Bei einer bereits freigegebenen zentralen KNX-AUS-Aktion wird wie bisher
die native WLED-AUS-Aktion angefordert. Nur bei noch bestätigter Versorgung
EIN wird anschließend in 25-ms-Schritten bis maximal 500 ms auf eine neue
native AUS-Rückmeldung gewartet. Die Wartezeit ist in IPSLightingStatus
einstellbar (0–500 ms, Standard 500; 0 = keine Wartezeit). Der ursprüngliche
KNX-AUS-Aufruf folgt auch bei fehlender Rückmeldung, Schutz oder Fehler.
Der Zeitrahmen begrenzt die Beobachtung, nicht die Laufzeit des WLED-Treibers.
Keine zusätzliche KNX-Aktion, keine Einschaltung, keine neue Wiederholung.
Die native Symcon-Rückmeldung ist keine unabhängige physische Bestätigung.
Bestehende Bad-Schutzbedingungen und Freigaben bleiben unverändert.

Alexa/Visualisierung und explizit geprüfte dynamische Szenen verwenden
den zentralen Vor-AUS-Hook. Direkte ETS/KNX-Taster werden nicht verzögert;
bei bereits ausgeschalteter Versorgung läuft der bestehende passive
Abgleich ohne Wartezeit. Die letzten 20 zentralen Versuche erscheinen
in IPSLightingStatus und im Diagnose-JSON unter smartOff117.preOff136.
