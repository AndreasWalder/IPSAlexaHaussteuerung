<?php
declare(strict_types=1);

if (!class_exists('IAHUps', false)) {
    require_once dirname(__DIR__, 2) . '/IPSAlexaHaussteuerung/resources/helpers/Ups.php';
}

final class RCCUpsDataSource
{
    public static function scan(int $sourceId): array
    {
        if (!IAHUps::validInstance($sourceId)) throw new RuntimeException('Bitte eine IPSUSV-Instanz auswählen.');
        $metrics = [];
        foreach (IPS_GetChildrenIDs($sourceId) as $childId) {
            if (!IPS_VariableExists($childId)) continue;
            $object = IPS_GetObject($childId);
            $ident = (string)($object['ObjectIdent'] ?? '');
            $schema = IAHUps::schema()[$ident] ?? null;
            if ($schema === null) continue;
            $metric = ['id'=>(int)$childId, 'ident'=>$ident, 'label'=>$schema[1],
                'unit'=>$schema[2], 'valueType'=>$schema[0], 'topic'=>'ups',
                'kind'=>$schema[0] === 3 ? 'text' : 'gauge', 'enabled'=>true, 'readOnly'=>true];
            if (isset($metrics[$ident]) || !IAHUps::validMetric($sourceId, $ident, $metric)) {
                throw new RuntimeException('USV-Variable nicht eindeutig oder falscher Datentyp: ' . $ident);
            }
            $metrics[$ident] = $metric;
        }
        foreach (['CommunicationOK','LastSuccess','StatusText','BatteryCharge','RuntimeMinutes','LoadPercent'] as $required) {
            if (!isset($metrics[$required])) throw new RuntimeException('USV-Variable fehlt: ' . $required);
        }
        ksort($metrics, SORT_STRING);
        return ['version'=>1, 'provider'=>'IPSUSV', 'sourceInstanceId'=>$sourceId,
            'moduleId'=>IAHUps::MODULE_ID, 'title'=>'USV', 'domain'=>'energie',
            'kiEnabled'=>true, 'kiReadOnly'=>true, 'allowWrites'=>false, 'readOnly'=>true,
            'metrics'=>$metrics];
    }
}
