# Haustür und Wintergartentür in Alexa

Die beiden Shelly-BLU-Kontakte werden als lesbare Türkontakte in den bestehenden
RoomsCatalog aufgenommen. Vorhandene Kontakte bleiben erhalten.

| Tür | Raum | Shelly-Instanz | Kontaktvariable |
| --- | --- | --- | --- |
| Haustür | EG Garderobe | 27933 | 47964 |
| Wintergartentür | EG Wintergarten | 25417 | 24014 |

`true` bedeutet offen, `false` geschlossen. Der Import prüft die Modul-ID,
den Elternknoten, den Ident `Contact`, den Boolean-Typ und fehlende Schreibaktionen.
Er verwendet keine Gateway-, Winkel- oder Helligkeitsvariable als Türstatus.

## Aktivieren

1. Das Modul aus dem aktualisierten Repository laden und die Alexa-Modulinstanz
   einmal mit **Änderungen übernehmen** aktualisieren. Dabei wird der
   KIHouseController einschließlich der Tür-Archivabfrage neu erzeugt.
2. Im RoomsCatalog Configurator **IP-Symcon-Geräteinventur** aufklappen.
3. **HAUSTÜR + WINTERGARTENTÜR NACH EDIT** anklicken. Die beiden Räume müssen
   bereits mit Etage EG im EDIT-Katalog existieren. Es ist kein Baumsuchlauf nötig.
4. Die beiden Einträge unter **sensoren → tueren** prüfen und den bestehenden
   Ablauf **EDIT NACH PROD ÜBERNEHMEN** verwenden.
5. Beide Türen einmal öffnen und schließen und die Sprachfragen testen.

Vor einer Änderung wird die vorhandene Backup-Rotation benutzt. Ein erneuter
Import erzeugt keine doppelten Geräte und aktiviert eine zwischenzeitlich
entzogene KI-Freigabe nicht erneut. EDIT und PROD müssen getrennte Skripte sein.
Der bestehende andere Türkontakt im Wintergarten wird nicht ersetzt.

## Fragen

- „Wann war die Haustür offen?“
- „Wann war die Wintergartentür offen?“
- „Wann war die Tür im Wintergarten offen?“
- „Wann wurde die Haustür zuletzt geöffnet?“

Bei aktivierter Option **Hausfragen zuerst über API beantworten** erhält zuerst
die API die Frage. Über ein lesendes Werkzeug wird der letzte protokollierte
offene Zustand des ausgewählten Kontakts ermittelt. Bei API-Fehlern antwortet
die lokale Auswertung und nennt den API-Fehlergrund.
Eine spätere Schließmeldung wird nicht als Öffnungszeit ausgegeben.
Explizite Zustandszuordnungen und bestehende Türkontakte bleiben berücksichtigt.
Zeitangaben werden mit Datum und Uhrzeit in Europe/Vienna ausgegeben.

## Archiv

Der Import aktiviert im an der Alexa-Instanz konfigurierten Archive Control
die Aufzeichnung genau der beiden Kontaktvariablen und übernimmt die
Archivkonfiguration. Ohne ausgewähltes Archiv kann der Katalogimport erfolgen;
danach das Archiv auswählen und den Import wiederholen. Bereits erlaubte,
korrekt zugeordnete Kontakte werden dabei nicht dupliziert.

Neue Aufzeichnungen beginnen ab Aktivierung; frühere Öffnungen können nur mit
bereits vorhandenen Archivwerten beantwortet werden. Fehlende, mehrdeutige oder
unvollständig gelesene Historie führt zu einer entsprechenden Meldung und nicht
zu einer erfundenen Zeit. Die Sprachabfrage selbst schreibt keine Konfiguration
und steuert keine Tür.

## Prüfung

```sh
php tests/test_shelly_door_contacts.php
php tests/test_shelly_door_embedded.php
```

Die Tests decken Herkunftsprüfung, verlustfreien EDIT-Import, statisches
Katalogformat, Wiederholung, entzogene Freigaben, Archivaufzeichnung,
Sprachvarianten, weitere Türen im selben Raum, Archiv-Paginierung,
invertierte Kontakte und das tatsächlich erzeugte Symcon-Hilfsskript ab.
