<?php
declare(strict_types=1);

/** Local, read-only IPSUSV answers. Catalog grants access; the module supplies a coherent snapshot. */
final class IAHUps
{
    public const MODULE_ID = '{428AF0BE-71A4-4957-B17F-72BCAC2AF08C}';

    public static function schema(): array
    {
        return [
            'CommunicationOK'=>[0, 'Daten aktuell', ''],
            'LastSuccess'=>[1, 'Letzter Abruf', ''],
            'StatusText'=>[3, 'USV-Status', ''],
            'OnBattery'=>[0, 'Akkubetrieb', ''],
            'UtilityFail'=>[0, 'Netzausfall', ''],
            'BatteryLow'=>[0, 'Batterie schwach', ''],
            'Bypass'=>[0, 'Bypass aktiv', ''],
            'FaultActive'=>[0, 'USV-Störung', ''],
            'TestActive'=>[0, 'Batterietest aktiv', ''],
            'ShutdownActive'=>[0, 'Abschaltung aktiv', ''],
            'BatteryCharge'=>[2, 'Batterieladung', '%'],
            'RuntimeMinutes'=>[2, 'Geschätzte Restlaufzeit', 'min'],
            'LoadPercent'=>[2, 'Auslastung', '%'],
            'OutputVA'=>[2, 'Scheinleistung (aus U × I)', 'VA'],
            'OutputCurrent'=>[2, 'Ausgangsstrom', 'A'],
            'InputVoltage'=>[2, 'Eingangsspannung', 'V'],
            'OutputVoltage'=>[2, 'Ausgangsspannung', 'V'],
            'InputFrequency'=>[2, 'Eingangsfrequenz', 'Hz'],
            'OutputFrequency'=>[2, 'Ausgangsfrequenz', 'Hz'],
            'Temperature'=>[2, 'USV-Temperatur', '°C'],
        ];
    }

    private static function norm(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/u', ' ', strtr(mb_strtolower($text, 'UTF-8'),
            ['ä'=>'ae', 'ö'=>'oe', 'ü'=>'ue', 'ß'=>'ss'])) ?? '');
    }

    public static function topic(string $text): ?string
    {
        $q = self::norm($text);
        if (preg_match('/\b(?:stromausfall|stromausfaelle|netzausfall|netzausfaelle|strom ausgefallen)\b/',$q)
            && preg_match('/\b(?:wann|zuletzt|wie oft|wie haeufig|gestern|vorgestern|letzte\w*|historie|verlauf)\b/',$q))return 'history';
        // Alexa DE recorded "u. s. a. station" for the USV status question.
        // Do not match the ordinary country name USA, or an arbitrary 'Station'.
        if (!preg_match('/\b(?:usv|u s v|ups|u s a station|unterbrechungsfreie[nr]? stromversorgung)\b/', $q)) return null;
        if (preg_match('/^(?:schalt\w*|mach\w*|starte?|stop\w*|setze|stell\w*|aktiviere|deaktiviere|fahre)\b/', $q)) return 'command';
        if (preg_match('/\b(?:gestern|zuletzt|wann|wie oft|verlauf|historie|letzte\w*)\b/', $q)) return 'history';
        return match (true) {
            preg_match('/\b(?:wie lange|wie lang|laufzeit|restlaufzeit|haelt|ueberbrueck\w*)\b/', $q) === 1 => 'runtime',
            preg_match('/\b(?:watt|wirkleistung)\b/', $q) === 1 => 'watts',
            preg_match('/\b(?:last|auslastung|belast\w*|scheinleistung|leistung|verbrauch\w*)\b/', $q) === 1 => 'load',
            preg_match('/\b(?:batterie\w*|akku\w*|geladen|ladestand|ladezustand)\b/', $q) === 1 => 'battery',
            preg_match('/\b(?:spannung\w*|volt|frequenz\w*)\b/', $q) === 1 => 'voltage',
            preg_match('/\b(?:fehler\w*|stoer\w*|alarm\w*)\b/', $q) === 1 => 'fault',
            default => 'status',
        };
    }

    public static function validInstance(int $id): bool
    {
        if ($id <= 0 || !function_exists('IPS_InstanceExists') || !IPS_InstanceExists($id)) return false;
        try {
            return strtoupper((string)(IPS_GetInstance($id)['ModuleInfo']['ModuleID'] ?? '')) === self::MODULE_ID;
        } catch (Throwable $ignored) { return false; }
    }

    public static function validMetric(int $sourceId, string $ident, array $metric): bool
    {
        $schema = self::schema()[$ident] ?? null;
        $id = (int)($metric['id'] ?? 0);
        if ($schema === null || $id <= 0 || !IPS_VariableExists($id)) return false;
        try {
            $object = IPS_GetObject($id);
            return (int)($object['ParentID'] ?? $object['ObjectParentID'] ?? 0) === $sourceId
                && (string)($object['ObjectIdent'] ?? '') === $ident
                && (int)(IPS_GetVariable($id)['VariableType'] ?? -1) === $schema[0];
        } catch (Throwable $ignored) { return false; }
    }

    private static function format(mixed $value, string $unit): string
    {
        if (is_bool($value)) return $value ? 'Ja' : 'Nein';
        if (is_string($value)) return $value;
        $number = rtrim(rtrim(number_format((float)$value, 1, ',', ''), '0'), ',');
        return $number . ($unit !== '' ? ' ' . $unit : '');
    }

    public static function query(array $catalog, string $text): ?array
    {
        $topic = self::topic($text);
        if ($topic === null) return null;
        $result = ['handled'=>true, 'localHouseQuery'=>true, 'answerSource'=>'ups', 'displayRows'=>[]];
        if ($topic === 'command') return $result + ['answer'=>'Die USV kann über die Haussteuerung nur abgefragt werden.'];
        if ($topic === 'history') return $result + ['answer'=>'Für die USV ist noch keine Archiv-Auswertung eingerichtet.'];
        $sources = [];
        foreach ((array)($catalog['dataSources'] ?? []) as $source) {
            if (!is_array($source) || ($source['provider'] ?? '') !== 'IPSUSV'
                || empty($source['kiEnabled']) || empty($source['kiReadOnly'])
                || empty($source['readOnly']) || !empty($source['allowWrites'])
                || !self::validInstance((int)($source['sourceInstanceId'] ?? 0))) continue;
            $sources[] = $source;
        }
        if ($sources === []) return $result + ['answer'=>'Im RoomsCatalog ist noch keine lesbare USV freigegeben.'];
        if (count($sources) > 1) return $result + ['answer'=>'Es sind mehrere USV-Anlagen freigegeben. Bitte zunächst eine USV als Datenquelle auswählen.'];
        $source = $sources[0]; $id = (int)$source['sourceInstanceId'];
        $result['displayTitle'] = (string)($source['title'] ?? 'USV');
        $result['displayIcon'] = 'battery';
        try {
            if (!function_exists('USV_GetSnapshot')) throw new RuntimeException('Modul fehlt');
            $snapshot = json_decode(USV_GetSnapshot($id), true, 32, JSON_THROW_ON_ERROR);
            $age = time() - (int)($snapshot['observedAt'] ?? 0);
            if (($snapshot['current'] ?? false) !== true || $age < -5
                || $age > max(1, min(600, (int)($snapshot['maxAgeSeconds'] ?? 0)))) {
                return $result + ['answer'=>'Die USV liefert gerade keine aktuellen Daten. USB-Verbindung und Modulstatus prüfen.'];
            }
        } catch (Throwable $ignored) {
            return $result + ['answer'=>'Die USV-Daten sind gerade nicht verfügbar.'];
        }
        $values = [];
        foreach ((array)($source['metrics'] ?? []) as $ident=>$metric) {
            if (!is_string($ident) || !is_array($metric) || empty($metric['enabled'])
                || empty($metric['readOnly']) || !self::validMetric($id, $ident, $metric)) continue;
            $raw = $snapshot['values'][$ident] ?? null;
            $schema = self::schema()[$ident];
            if ($schema[0] === 0 && !is_bool($raw)) continue;
            if ($schema[0] === 2 && ((!is_int($raw) && !is_float($raw)) || !is_finite((float)$raw) || $raw < 0)) continue;
            if ($ident === 'BatteryCharge' && $raw > 100) continue;
            if ($schema[0] === 3 && (!is_string($raw) || !in_array($raw, [
                'Stoerung','Abschaltung laeuft','Batterie schwach','Batterietest','Akkubetrieb',
                'Bypass','Standby','Netzbetrieb','ECO-Betrieb','Frequenzumrichterbetrieb','Startvorgang',
            ], true))) continue;
            if (in_array($ident, ['LastSuccess', 'CommunicationOK'], true)) continue;
            $values[$ident] = $raw;
        }
        $idents = match ($topic) {
            'runtime'=>['RuntimeMinutes', 'LoadPercent'],
            'battery'=>['BatteryCharge', 'OnBattery', 'BatteryLow'],
            'load','watts'=>['LoadPercent', 'OutputVA'],
            'voltage'=>['InputVoltage', 'OutputVoltage', 'InputFrequency', 'OutputFrequency'],
            'fault'=>['StatusText', 'FaultActive', 'BatteryLow', 'Bypass'],
            default=>['StatusText', 'BatteryCharge', 'RuntimeMinutes', 'LoadPercent', 'FaultActive'],
        };
        $answer = [];
        if ($topic === 'watts') $answer[] = 'Eine gemessene Leistung in Watt liefert diese Anbindung noch nicht.';
        foreach ($idents as $ident) {
            if (!array_key_exists($ident, $values)) continue;
            if ($topic === 'status' && $ident === 'FaultActive' && !$values[$ident]) continue;
            [, $label, $unit] = self::schema()[$ident];
            $value = self::format($values[$ident], $unit);
            $result['displayRows'][] = ['label'=>$label, 'value'=>$value];
            $answer[] = $label . ': ' . $value . '.';
        }
        if ($result['displayRows'] === []) return $result + ['answer'=>'Für diese USV-Frage sind keine gültigen Messwerte freigegeben.'];
        if (array_key_exists('RuntimeMinutes', $values) && in_array('RuntimeMinutes', $idents, true)) {
            $answer[] = 'Die Laufzeit ist eine Schätzung bei der aktuellen Last.';
        }
        return $result + ['answer'=>implode(' ', $answer)];
    }
}
