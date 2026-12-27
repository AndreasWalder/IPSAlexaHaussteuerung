# Build 42 – VideoApp-Antwort korrigiert

Build 40 bereitete den signierten Video- bzw. HLS-Link korrekt vor, aber der
Action verwendete den Helfer für AudioPlayer-Callbacks. Patami erzeugt die
Sitzungsfelder erst beim Serialisieren, und sein Audio-Callback-Modus erlaubt
keine VideoApp-Direktive. Deshalb konnte eine Videoauswahl unmittelbar mit
„Hausmusik konnte nicht geöffnet werden“ abbrechen, bevor Alexa die URL abruft.

Der Action liefert jetzt einen eigenen, SDK-kompatiblen VideoApp-Antworttyp
ohne Speech, Reprompt oder shouldEndSession. Das gilt auch nach SetRequest
und bei der abschließenden GetText-Serialisierung; der Videolink gehört nicht
in den Wiederholungspuffer. Die übrigen Audio- und APL-Pfade bleiben unverändert.
Neue Diagnose: `Hausmusik.video response_ready` bedeutet nur, dass die
Antwort vorbereitet und geprüft wurde, noch keine bestätigte Wiedergabe.
Fehler enthalten nur die feste Verarbeitungsstufe und Exception-Klasse.

Update: nur IP-Symcon-Modul auf Build 42 oder neuer aktualisieren und die
vorhandene Action-Skript-Aktualisierung der Haussteuerung anwenden/prüfen.
Keine Änderung an Patami, Docker, Caddy oder der ENV erforderlich.
