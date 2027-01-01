# Build 120 – passive irrigation diagnosis
- IPSBewaesserung #52811: exact Europe/Vienna calendar 15 October through 30 April inclusive. No Alexa activation in winter, also before the migration. Controller lock respected.
- On RoomsCatalogConfigurator ApplyChanges, migrate only four season fields in EDIT and PROD independently; verify literal, rotate backups, compare sources before writing. Manual repeat available in Anlage aus Objektbaum – Bewässerung.
- Observe catalog-bound irrigation status and actuator variables; no device commands or active KNX reads. Dedicated traffic totals are bounded retained journal counts (not whole bus). Scope change restarts aggregation. Status/history is local reported state, not independent physical feedback; duration requires observed complete edges. Missing timer API is reported rather than forcing execution.
- Check known removed Auto Timer #14770/event #26621 and catalog-listed script/event objects for active children, without removing anything.
