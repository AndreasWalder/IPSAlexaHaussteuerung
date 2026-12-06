# USV-Erweiterung – Prüfstand 06.12.2026

Basis der Alexa-Erweiterung: `b70ca9196c7b71c7f0b868700b088e5c07c15a66`.

Bestanden unter PHP 8.4:

- `IPSUSV/tests/test_usv.php`: Lese-Whitelist, Protokollprüfung, Plausibilität, fragmentierte Antworten, vollständige Zyklen, Netzausfall, Timeout, USB-Abbruch und veraltete Snapshots; zusätzlich Start-/Shutdown-Verhalten des Timers.
- `tests/test_ups.php`: Sprachrouter und KIHouseController ohne Cloud-Aufruf, Statuszeilen für APL, Laufzeit/Einheiten, Befehlsablehnung, deaktivierte Freigaben, veränderte Variablen und veraltete Daten.
- `tests/test_ups_embedded.php`: eingebetteter USV-Helfer und Konfigurator ohne Klassendoppelung.
- `tests/test_ups_import.php`: schreibfreie Vorschau, Änderungserkennung, EDIT-Import mit Backup-Aufruf, Erhalt vorhandener Räume und deaktivierter Freigaben, unverändertes PROD.
- Vorhandene Tests `test_huaweipv_energy_v36.php`, `test_heating_system.php` und `test_voice_intent_router.php`.
- PHP-Syntax der neuen und geänderten PHP-Dateien.

Vier zusätzlich geprüfte Bestandstests schlagen auch auf dem unveränderten Basis-Commit fehl:

| Test | Bereits vorhandener Befund |
|---|---|
| `test_embedded_helper_load_guards.php` | Erwartet einen alten Irrigation-Marker |
| `test_symcon_script_numbers.php` | Meldet ein Zahlenliteral in der unveränderten `VoiceRuleStreamingLiteralReader.php` |
| `test_catalog_backup_rotation.php` | Namensprüfung der vorhandenen Backups schlägt fehl |
| `test_ai_tile_presentation.php` | Syntaxfehler im bestehenden Test, Zeile 36 |

Diese Befunde wurden mit einem sauberen Archiv des Basis-Commits reproduziert; die USV-Erweiterung verändert die betroffenen Bestandsfunktionen und Tests nicht. Der neue USV-Workflow prüft die drei spezifischen Alexa-Tests unabhängig davon.

Noch offen: USB-Treiber/COM-Port, tatsächliche PI01-Antworten der SRVPM1KIL-E und Anzeige auf dem echten Echo-Gerät. Die Verwandtschaft zur dokumentierten SRV2KI-E-Serie ist kein Ersatz für diesen Hardwaretest. Die erste Version wird deshalb ausdrücklich als noch nicht an dieser USV getestet gekennzeichnet.
