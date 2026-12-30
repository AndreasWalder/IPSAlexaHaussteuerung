# Build 99 – Untervariablen bei endgültiger Jalousie-Bereinigung

IP-Symcon verweigert IPS_DeleteInstance bei vorhandenen Unterobjekten.
Die zwei explizit geprüften Altvariablen (LAST_MESSAGE und ACTIVATED) werden
je Controller nach dem Verschieben der Nutzereingänge einzeln mit
IPS_DeleteVariable entfernt. Erst danach wird die leere, weiterhin
inaktive Instanz gelöscht. Keine unbekannten Kinder werden gelöscht.
Eine unterbrochene Build-98-Bereinigung verwendet weiter das ursprüngliche,
integritätsgeprüfte Backup. Bei einer erneuten Unterbrechung nach Löschen
beider Altvariablen darf eine leere Instanz nur bei Status 104, identischer
Konfiguration und archiviertem ACTIVATED=false entfernt werden.
Keine Geräteaktionen beim Update oder bei der Bereinigung.
