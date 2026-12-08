<?php
declare(strict_types=1);

require_once __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/KIHouseController.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/VoiceIntentRouter.php';
require_once __DIR__.'/../RoomsCatalogConfigurator/libs/UpsDataSource.php';

function upsCheck(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function IPS_InstanceExists(int $id): bool { return $id === 1234; }
function IPS_GetInstance(int $id): array { return ['ModuleInfo'=>['ModuleID'=>$GLOBALS['moduleId']]]; }
function IPS_GetChildrenIDs(int $id): array { return array_keys($GLOBALS['variables']); }
function IPS_VariableExists(int $id): bool { return isset($GLOBALS['variables'][$id]); }
function IPS_GetObject(int $id): array { return $GLOBALS['variables'][$id]['object']; }
function IPS_GetVariable(int $id): array { return ['VariableType'=>$GLOBALS['variables'][$id]['type']]; }
function USV_GetSnapshot(int $id): string { $GLOBALS['snapshotReads']++; return json_encode($GLOBALS['snapshot'], JSON_THROW_ON_ERROR); }
function IPS_LogMessage(string $channel,string $message):void {}
function RequestAction(...$args): void { throw new RuntimeException('USV must never actuate'); }

$GLOBALS['moduleId'] = IAHUps::MODULE_ID; $GLOBALS['snapshotReads'] = 0;
$values = ['StatusText'=>'Netzbetrieb', 'BatteryCharge'=>100.0, 'RuntimeMinutes'=>288.0,
    'LoadPercent'=>38.0, 'OutputVA'=>380.0, 'OnBattery'=>false, 'FaultActive'=>false,
    'BatteryLow'=>false, 'Bypass'=>false, 'InputVoltage'=>230.0, 'OutputVoltage'=>230.0];
$GLOBALS['snapshot'] = ['current'=>true, 'maxAgeSeconds'=>40, 'observedAt'=>time(), 'values'=>$values];
$index=2000;
foreach (IAHUps::schema() as $ident=>$definition) {
    $GLOBALS['variables'][++$index] = ['object'=>['ParentID'=>1234, 'ObjectIdent'=>$ident], 'type'=>$definition[0]];
}
$source = RCCUpsDataSource::scan(1234);
$catalog = ['dataSources'=>['ups_1234'=>$source]];
upsCheck(count($source['metrics']) === count(IAHUps::schema()), 'All intended module metrics are found');
$read = static function(string $text) use (&$catalog): array {
    return iah_rc_voice($text, ['api_key'=>'test', 'allow_writes'=>true], $catalog,
        static fn()=>throw new RuntimeException('USV answers must not require a cloud API'));
};
$apiCalls=0;
$apiOverview=iah_rc_voice('Wie geht es meiner U. S. V. Anlage?',[
    'api_key'=>'mock','api_first'=>true,'prefer_ai'=>true
],$catalog,static function(array $request)use(&$apiCalls):array{
    $apiCalls++;
    upsCheck(($request['tool_choice']['function']['name']??'')==='read_house_answer','USV uses the provider reader');
    return ['choices'=>[['message'=>['tool_calls'=>[['id'=>'ups','function'=>[
        'name'=>'read_house_answer','arguments'=>'{"readOnly":true}'
    ]]]]]]];
});
upsCheck($apiCalls===1 && $apiOverview['answerSource']==='ups' && str_contains($apiOverview['answer'],'288 min')
    && !preg_match('/\b(?:API|KI)\b/u',$apiOverview['answer']),'Complete USV report needs no second API call or technical speech');
$overview = $read('Wie geht es meiner USV?');
upsCheck($overview['answerSource']==='ups' && count($overview['displayRows'])===4, 'Controller delivers USV APL overview');
upsCheck(str_contains($overview['answer'],'288 min') && str_contains($overview['answer'],'Schätzung'), 'Runtime is explicitly an estimate');
upsCheck($read('Wie lange hält meine USV noch?')['displayRows'][0]['value']==='288 min', 'Runtime question');
upsCheck($read('Wie voll ist der Akku meiner USV?')['displayRows'][0]['value']==='100 %', 'Battery question');
upsCheck($read('Wie hoch ist die Auslastung meiner USV?')['displayRows'][1]['value']==='380 VA', 'VA keeps its unit');
upsCheck(str_contains($read('Wie viel Watt benötigt die USV?')['answer'], 'noch nicht'), 'No invented watts');
upsCheck(IAHUps::query($catalog,'Wie geht es meiner PV?')===null, 'PV routing unaffected');
upsCheck(str_contains($read('Wann ist die USV zuletzt ausgefallen?')['answer'], 'keine Archiv-Auswertung'), 'History must not be answered with current values');
foreach (['Wie geht es meiner USV?', 'USV Status', 'Wie lange hält die U S V?', 'Schalte die USV aus'] as $question) {
    upsCheck(iah_vir_classify(['text'=>$question,'intent'=>'GetHaus'])['reason']==='ups_question', 'Router: '.$question);
}
$before=$GLOBALS['snapshotReads'];
upsCheck(str_contains($read('Schalte die USV aus')['answer'], 'nur abgefragt'), 'Commands cannot shut down the USV');
upsCheck($before===$GLOBALS['snapshotReads'], 'Commands do not access the device');

// Current module snapshot, but metric grants and binding provenance still apply.
$catalog['dataSources']['ups_1234']['metrics']['RuntimeMinutes']['enabled']=false;
upsCheck(!str_contains($read('Wie lange hält die USV?')['answer'], '288'), 'Disabled runtime stays private');
$catalog['dataSources']['ups_1234']=$source;
$runtimeId=$source['metrics']['RuntimeMinutes']['id'];
$GLOBALS['variables'][$runtimeId]['object']['ParentID']=5678;
upsCheck(!str_contains($read('Wie lange hält die USV?')['answer'], '288'), 'Moved variables are not authorized');
$GLOBALS['variables'][$runtimeId]['object']['ParentID']=1234;
$GLOBALS['variables'][$runtimeId]['type']=3;
upsCheck(!str_contains($read('Wie lange hält die USV?')['answer'], '288'), 'Reused IDs with wrong type are refused');
$GLOBALS['variables'][$runtimeId]['type']=2;

foreach ([['current'=>false], ['observedAt'=>time()-900], ['observedAt'=>time()+100]] as $invalid) {
    $saved=$GLOBALS['snapshot']; $GLOBALS['snapshot']=array_replace($saved,$invalid);
    upsCheck(str_contains($read('Wie geht es meiner USV?')['answer'],'keine aktuellen Daten'), 'Stale or future-dated snapshot refused');
    $GLOBALS['snapshot']=$saved;
}
$GLOBALS['snapshot']['values']['RuntimeMinutes']=-1;
upsCheck(!str_contains($read('Wie lange hält die USV?')['answer'],'-1'), 'Unknown sentinel never becomes a runtime');
$GLOBALS['snapshot']['values']['RuntimeMinutes']=0;
upsCheck(str_contains($read('Wie lange hält die USV?')['answer'],'0 min'), 'Real zero minutes preserved');
$GLOBALS['snapshot']['values']['StatusText']='<script>secret</script>';
upsCheck(!str_contains($read('USV Status')['answer'],'script'), 'No arbitrary diagnostic text is spoken');
$GLOBALS['moduleId']='{00000000-0000-0000-0000-000000000000}';
$before=$GLOBALS['snapshotReads'];
upsCheck(str_contains($read('USV Status')['answer'],'keine lesbare USV'), 'Wrong module ID refused');
upsCheck($GLOBALS['snapshotReads']===$before, 'Wrong module is not queried');
$GLOBALS['moduleId']=IAHUps::MODULE_ID;
$catalog['dataSources']['ups_1234']['allowWrites']=true;
upsCheck(str_contains($read('USV Status')['answer'],'keine lesbare USV'), 'Read-only source grant required');

if (is_file(__DIR__.'/../../IPSUSV/USV/module.json')) {
    $schema=json_decode(file_get_contents(__DIR__.'/../../IPSUSV/USV/module.json'),true);
    upsCheck($schema['id']===IAHUps::MODULE_ID, 'Both repositories share a module identity');
}
echo "USV catalog, voice, APL and permission tests passed.\n";
