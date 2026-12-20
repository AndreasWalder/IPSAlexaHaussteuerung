<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/RoomsCatalogConfigurator/libs/MarkedDeletion.php';
function mdCheck(bool $condition,string $message):void {
    if(!$condition)throw new RuntimeException($message);
}
function mdRow(string $room,string $domain,string $group,string $key):array {
    return ['roomKey'=>$room,'domain'=>$domain,'group'=>$group,'key'=>$key];
}
function mdSource(string $source,string $key):array {
    return ['sourceKey'=>$source,'key'=>$key];
}

$rooms=[
    'office'=>['display'=>'Büro','aliases'=>['Arbeitszimmer'],'floor'=>'EG',
        'future'=>['keep'=>true],'domains'=>['licht'=>['switches'=>[
            'desk'=>['title'=>'Schreibtisch','state'=>1234]
        ]]]],
    'bath'=>['display'=>'Bad','domains'=>[
        'licht'=>['switches'=>['a'=>['state'=>1111],'b'=>['state'=>2222]]],
        'heizung'=>['floor'=>['ist'=>4444],'settings'=>'keep'],
        'jalousie'=>['blind'=>['status'=>3333],'open_close_var'=>5555]]]
];
$providers=[
    'household_devices'=>['provider'=>'HouseholdDevices','future'=>'keep','devices'=>[
        'a'=>['name'=>'Coffee'],'b'=>['name'=>'Oven']]],
    'weather_stations'=>['provider'=>'FroggitWeather','devices'=>['a'=>['name'=>'Weather']]],
    'xsense'=>['provider'=>'XSenseHomeAssistant','devices'=>['a'=>['name'=>'Smoke'],'b'=>['name'=>'Water']]],
    'ups_42'=>['provider'=>'IPSUSV','sourceInstanceId'=>42,'title'=>'USV'],
    'pv'=>['provider'=>'HuaweiPV','metrics'=>['a'=>['id'=>7777]]],
    'irrigation'=>['provider'=>'ObjectTreeIrrigation','sourceRootId'=>55],
    'other'=>['provider'=>'FutureProvider','future'=>['keep'=>1]]
];
foreach([false,true] as $wrapped){
    $original=($wrapped?['rooms'=>$rooms]:$rooms)+['dataSources'=>$providers,'schema'=>['keep'=>true]];
    $actual=RCCMarkedDeletion::apply($original,[
        mdRow('office','licht','switches','desk'),mdRow('bath','licht','switches','a'),
        mdRow('bath','heizung','heizung','floor'),mdRow('bath','jalousie','jalousie','blind')
    ],[
        mdSource('household_devices','household_a'),mdSource('weather_stations','weather_a'),
        mdSource('xsense','xsense_a'),mdSource('ups_42','ups_42'),mdSource('pv','pv'),
        mdSource('irrigation','irrigation')
    ]);
    $expected=$original;
    $target=&$expected;
    if($wrapped)$target=&$expected['rooms'];
    unset($target['office']['domains']['licht']['switches']['desk'],
        $target['bath']['domains']['licht']['switches']['a'],
        $target['bath']['domains']['heizung']['floor'],
        $target['bath']['domains']['jalousie']['blind']);
    unset($target);
    unset($expected['dataSources']['household_devices']['devices']['a'],
        $expected['dataSources']['weather_stations']['devices']['a'],
        $expected['dataSources']['xsense']['devices']['a'],
        $expected['dataSources']['ups_42'],$expected['dataSources']['pv'],$expected['dataSources']['irrigation']);
    mdCheck($actual['catalog']===$expected,'Removal must preserve exact unrelated configuration and empty rooms');
    mdCheck($actual['devices']===4&&$actual['sources']===6,'Incorrect deleted counts');
    foreach([[mdRow('office','licht','switches','missing')],[]] as $index=>$invalidRows){
        $thrown=false;
        try{
            RCCMarkedDeletion::apply($original,array_merge([mdRow('office','licht','switches','desk')],$invalidRows),
                $index===1?[mdSource('other','other')]:[]);
        }catch(RuntimeException $e){$thrown=true;}
        mdCheck($thrown,'Unknown/stale path must abort the complete operation');
        $unchangedRooms=$wrapped?$original['rooms']:$original;
        mdCheck(isset($unchangedRooms['office']['domains']['licht']['switches']['desk']),
            'Original catalog must not mutate on failure');
    }
}

// Exercise the actual public callback with simulated EDIT/PROD script storage.
class IPSModule {
    public array $properties=[];
    public array $updated=[];
    private array $attrs=[];
    public function ReadPropertyInteger(string $key):int{return (int)($this->properties[$key]??0);}
    public function ReadAttributeString(string $key):string{return (string)($this->attrs[$key]??'');}
    public function WriteAttributeString(string $key,string $value):void{$this->attrs[$key]=$value;}
    public function UpdateFormField(string $name,string $field,mixed $value):void{$this->updated[$name.'.'.$field]=$value;}
    public function ReloadForm():void{throw new RuntimeException('Unexpected form reload');}
}
$GLOBALS['mdScripts']=[];
$GLOBALS['mdNext']=1000;
function IPS_ScriptExists(int $id):bool{return isset($GLOBALS['mdScripts'][$id]);}
function IPS_GetScriptContent(int $id):string{return $GLOBALS['mdScripts'][$id]??'';}
function IPS_SetScriptContent(int $id,string $code):bool{$GLOBALS['mdScripts'][$id]=$code;return true;}
function IPS_CreateScript(int $type):int{$id=++$GLOBALS['mdNext'];$GLOBALS['mdScripts'][$id]='';return $id;}
function IPS_GetParent(int $id):int{return 10;}
function IPS_SetParent(int $id,int $parent):void{}
function IPS_SetName(int $id,string $name):void{}
function IPS_VariableExists(int $id):bool{return false;}
function IPS_InstanceExists(int $id):bool{return false;}
function IPS_ObjectExists(int $id):bool{return false;}
require dirname(__DIR__).'/RoomsCatalogConfigurator/module.php';
$original=['office'=>$rooms['office'],'dataSources'=>['ups_42'=>$providers['ups_42']]];
$code='<?php return '.var_export($original,true).';';
IPS_SetScriptContent(20,$code);IPS_SetScriptContent(21,$code);
$module=new RoomsCatalogConfigurator();
$module->properties=['RoomsCatalogScriptID'=>20,'RoomsCatalogEditScriptID'=>21];
(new ReflectionMethod($module,'reloadAllFromCatalog'))->invoke($module);
$entries=json_decode($module->ReadAttributeString('RuntimeEntries'),true,512,JSON_THROW_ON_ERROR);
mdCheck(count($entries)===1,'Actual runtime row missing');
$entries[0]['selected']=true;
$module->WriteAttributeString('RuntimeEntries',json_encode($entries,JSON_THROW_ON_ERROR));
$module->WriteAttributeString('OverviewSourceSelections',json_encode(['__energy_source__|energie|usv|ups_42'=>true],JSON_THROW_ON_ERROR));
ob_start();$module->DeleteSelectedEntries();$response=ob_get_clean();
mdCheck(str_contains($response,'1 Geraete und 1 Datenquellen-Eintraege')&&!str_contains($response,'ABGEBROCHEN'),'Callback failure: '.$response);
$expected=$original;
unset($expected['office']['domains']['licht']['switches']['desk'],$expected['dataSources']['ups_42']);
mdCheck(IAHVoiceRuleLiteralReader::read(IPS_GetScriptContent(21))===$expected,'EDIT callback result differs');
mdCheck(IPS_GetScriptContent(20)===$code,'PROD must never change');
mdCheck(count($GLOBALS['mdScripts'])===3&&IPS_GetScriptContent(1001)===$code,'Exact EDIT backup missing');
mdCheck($module->ReadAttributeString('OverviewSourceSelections')==='{}','Deleted source marks must clear');
mdCheck(json_decode($module->ReadAttributeString('RuntimeEntries'),true)===[],'Last device reappeared');
// Stale selection cannot delete from a newer EDIT catalog.
IPS_SetScriptContent(21,$code);
ob_start();$module->DeleteSelectedEntries();$response=ob_get_clean();
mdCheck(str_contains($response,'ABGEBROCHEN')&&IPS_GetScriptContent(21)===$code&&count($GLOBALS['mdScripts'])===3,
    'Externally changed EDIT must not be overwritten');
echo "Marked deletion: root/wrapped rooms, all source types, exact EDIT mutation, backup, PROD safety and stale selection OK\n";
