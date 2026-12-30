# Build 98 – Jalousien: Modbus-Register bei der Löschprüfung unterscheiden

Bei der Vorschau können Registeradressen von Modbus Address dieselbe Zahl wie alte
Symcon-Objekt-IDs haben. Beispielsweise PNU 15610 (ReadAddress 15609) und PNU 10753
(ReadAddress 10752). Die Prüflogik lässt ausschließlich die ganzzahligen Felder
ReadAddress und WriteAddress des exakten Modbus-Address-Moduls beim numerischen
Konfigurationsscan aus. Registrierte Referenzen, alle übrigen Konfigurationsfelder
und die übrigen Objektprüfungen bleiben wirksam. Die Modbus-Instanzen werden nicht
verändert. Kein Gerätekommando und keine automatische Löschung beim Update.

Nach Aktualisierung die Löschvorschau erneut erstellen, Formular neu laden und
nur bei null Hindernissen nach vollständigem Symcon-Backup bestätigen.
