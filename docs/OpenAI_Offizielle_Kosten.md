# Von OpenAI gemeldete Kosten in IP-Symcon

Unter **KI-Kosten → KI-Kosten gesamt** stehen jetzt getrennte Datenquellen:

| Anzeige | Bedeutung |
| --- | --- |
| KI-Kosten … (EUR, lokale Schätzung) | Bisherige Erfassung dieses Moduls anhand seiner Tokens und Preisvorgaben |
| OpenAI – gemeldete Kosten … (USD) | Beträge aus der offiziellen Organisations-Kostenschnittstelle, einschließlich anderer Projekte dieser Organisation |
| OpenAI – Auswertungszeitraum / Kosten zuletzt abgerufen | Zeitraum des Berichts (UTC) und tatsächliche Abrufzeit |
| OpenAI – Kostenquelle / Abrufstatus | Quelle, Erfolg, fehlende Berechtigung oder veralteter Stand |
| OpenAI – letzter API-Zustand / Fehlercode / Zeitpunkt | Zuletzt erfolgreiche oder fehlgeschlagene Modellabfrage, beispielsweise `credit_balance_exhausted` |
| OpenAI – verbleibendes Guthaben | Ausdrücklicher Hinweis, dass kein automatisch bekannter Geldbetrag verfügbar ist |

## Grenzen

Die offizielle **Costs API** liefert API-Verbrauchskosten, keinen Prepaid-Kontostand.
Ein von OpenAI gemeldeter Kostenbetrag ist keine Aussage darüber, wie viele gekaufte
oder gewährte Credits noch verfügbar sind. In der geprüften öffentlichen
Dokumentation ist dafür kein Guthaben-Endpunkt beschrieben. Das Modul verwendet
keine internen Dashboard-Endpunkte, Browser-Cookies oder daraus abgeleitete
Guthabenschätzungen.

Die OpenAI-Meldedaten können nachlaufen. „Abgerufen“ bezeichnet den Zeitpunkt des
Abrufs, keine Zusicherung einer sekundengenauen Abrechnung. Die Beträge bleiben
in der vom Anbieter gelieferten Währung USD. Für den Vergleich mit OpenAI gelten
UTC-Tages- und Monatsgrenzen. Die lokale EUR-Schätzung wird nicht als offizielle
Abrechnung umetikettiert.

## Einrichten

1. Repository aktualisieren und die Alexa-Instanz mit **Änderungen übernehmen**
   aktualisieren.
2. Einmalig einen **API-Platform-Organisation-Admin-Schlüssel** der Organisation
   einrichten, zu der der Modellschlüssel gehört:
   https://platform.openai.com/settings/organization/admin-keys
   Ein normaler Projekt-/Modellschlüssel oder ein ChatGPT-Workspace-Admin-Schlüssel
   ist dafür nicht geeignet. Erforderlich ist die Berechtigung für Organisationskosten.
3. In IP-Symcon **KI-Kosten & Tokenverbrauch → Von OpenAI gemeldete Kosten – gesamte
   Organisation** öffnen und den Schlüssel im Passwortfeld hinterlegen.
4. **Offizielle Kosten alle 15 Minuten abrufen** aktivieren. Optional den
   Auswertungsbeginn als `YYYY-MM-DD` eintragen. Leer bedeutet Beginn des aktuellen
   UTC-Monats. Die Zeitraum-Summe ist ausdrücklich keine unbeschränkte Lebenszeitsumme.
5. **Änderungen übernehmen**, dann **OFFIZIELLE OPENAI-KOSTEN JETZT ABRUFEN**.
6. Im Objektbaum **KI-Kosten gesamt** prüfen. Für einen direkt festgestellten
   aktuellen Modell-API-Status kann zusätzlich **API-ZUGRIFF JETZT PRÜFEN** verwendet
   werden. Normale Modellanfragen aktualisieren diesen Status ebenfalls.

Der Admin-Schlüssel wird nur für `GET https://api.openai.com/v1/organization/costs`
verwendet. Er gelangt nicht in Modellanfragen, generierte Skripte oder die
Statistikdaten. HTTP-Fehler und interne Ausnahmen werden ohne rohe Antworten oder
Schlüssel protokolliert.

## Aktualisierung und Fehler

Nach Aktivierung ist der erste automatische Abruf nach wenigen Sekunden vorgesehen,
anschließend alle 15 Minuten. Der Kostenabruf läuft getrennt vom Alexa-Sprachaufruf.
Alle Seiten einer API-Antwort müssen vollständig und gültig vorliegen, bevor Summen
veröffentlicht werden. Negative Korrekturbeträge werden berücksichtigt.

Vor dem ersten erfolgreichen Abruf sind die offiziellen Zahlen ausgeblendet und
der Status meldet fehlende Daten, statt einen irreführenden Nullbetrag anzuzeigen.
Nach einem Fehler bleiben letzte erfolgreiche Werte erhalten und werden als
veraltet/fehlgeschlagen gekennzeichnet. Ein Wechsel des Admin-Schlüssels oder
Auswertungsbeginns macht den alten Bericht ungültig. Ein Wechsel des Modellschlüssels
macht den vorherigen API-Zustand ungültig. Vorhandene lokale Variablen-IDs und
Kostenhistorien werden nicht gelöscht oder überschrieben.

## Quellen

- Offizielle Costs API: https://developers.openai.com/api/reference/resources/admin/subresources/organization/subresources/usage/methods/costs
- Einrichtung des Admin-Schlüssels und Kostenbeispiel: https://developers.openai.com/cookbook/examples/completions_usage_api
- Berichtszeiten, Organisationen und Credit-Grants: https://help.openai.com/en/articles/10478918-reviewing-api-usage-and-costs

## Prüfung

`php tests/test_openai_official_costs.php` prüft offizielle Summen, UTC-Zeiträume,
vollständige Pagination, Korrekturbeträge, ungültige Daten, Ausfälle, unveränderte
lokale Werte, Kontowechsel, sichere Diagnose und die tatsächliche Weitergabe eines
Modell-API-Fehlers an den bestehenden Kosten-Objektbaum. Ein Live-Kostenabruf setzt
den lokal eingerichteten Admin-Schlüssel voraus.
