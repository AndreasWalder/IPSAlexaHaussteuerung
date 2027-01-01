# Build 115 – Jalousie Observe-Timer bei Modul-Reload

Beim Update von Build 114 wurde TimerPool-Warnung „InstanceInterface is not available“ in BlindViews.php beim Zugriff auf den WindState-Puffer während der Jalousie-Beobachtung gemeldet. Die Diagnose ist konsistent mit einer parallel entladenen Modulinstanz; kein Beleg für einen KNX- oder Fahrfehler.

Observe-Timer bricht exakt bei dieser SDK-Warnung im Projektkontext ab und lässt den zuletzt vollständig gespeicherten Bericht erhalten. Lokale Fehlerbehandlung reicht den Abbruch bis zum Timer durch; kein weiterer SDK-Aufruf auf dem entladenen Objekt, der ursprüngliche PHP-Fehlerhandler wird wiederhergestellt. Andere Warnungen und Ausnahmen bleiben sichtbar. Der nächste reguläre Observe-Tick wird wie zuvor ausgeführt, keine zusätzlichen Timer oder Fahrbefehle. WindWatch, Dispatch, Türschutz, Windwartezeit, Handsteuerung und Lichtänderungen aus Build 114 unverändert.

Der tatsächliche Modul-Neuladeversuch auf IP-Symcon ist noch zu bestätigen.
