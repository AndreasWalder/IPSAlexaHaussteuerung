<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/FormRefresh.php';
function check118(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function fields118(array $items):array{
    $result=[];
    foreach($items as $item){
        if(isset($item['name']))$result[$item['name']]=$item;
        if(isset($item['items']))$result+=fields118($item['items']);
    }
    return $result;
}
function buttons118(array $items):array{
    $result=[];
    foreach($items as $item){
        if(($item['type']??'')==='Button')$result[$item['caption']]=$item;
        if(isset($item['items']))$result+=buttons118($item['items']);
    }
    return $result;
}
function panel118(string $caption,array $items):array{return ['type'=>'ExpansionPanel','caption'=>$caption,'items'=>$items,'expanded'=>true];}
function btn118(string $caption,string $onClick='check();'):array{return ['type'=>'Button','caption'=>$caption,'onClick'=>$onClick,'confirm'=>'Guard'];}
function label118(string $caption,string $name=''):array{return ['type'=>'Label','caption'=>$caption]+($name!==''?['name'=>$name]:[]);}
$mapping=['type'=>'List','name'=>'Mappings','rowCount'=>12,'columns'=>[['name'=>'legacyAction','save'=>true],['name'=>'lock','edit'=>['type'=>'SelectVariable'],'save'=>true]],'values'=>array_fill(0,26,['legacyAction'=>42,'lock'=>43])];
$scene=['type'=>'List','name'=>'ScenePrograms','changeOrder'=>true,'columns'=>[['name'=>'members','edit'=>['type'=>'List','changeOrder'=>true]]]];
$final=panel118('RoomsCatalog – aktuelle Jalousierückmeldungen',[['type'=>'List','name'=>'IJSFinalCatalogRows','values'=>[]],btn118('Korrektur übernehmen','IJS_FinalCatalogFeedbackForm($id,"commit","exact-token");')]);
$cleanup=panel118('Alte Jalousiesteuerung bereinigen',[label118('Abgeschlossen · Sicherung: archive')]);
$prep=panel118('Hauskonfiguration automatisch vorbereiten',[label118('0 Wetter-/Sonnenwerte und 0 Raumzuordnungen ergänzbar.'),['type'=>'Button','caption'=>'Geprüfte Vorschläge übernehmen','enabled'=>false]]);
$form=['elements'=>[label118('Version'),panel118('Zentrale Jalousien-Szenen',[$scene]),$mapping,panel118('Aktive manuelle Steuerung – erst nach Übergabe',[['type'=>'CheckBox','name'=>'ControlEnabled'],['type'=>'CheckBox','name'=>'OfficeGuardWind']])],'actions'=>[$final,$cleanup,$prep,btn118('Analyse aktualisieren')]];
$after=IAHFormLayout118::apply($form,'IJS',true);
$fields=fields118($after['elements']);
check118($fields['Mappings']['columns']===$mapping['columns']&&$fields['Mappings']['values']===$mapping['values']&&$fields['Mappings']['rowCount']===26,'mapping schema and values preserved');
check118($fields['ScenePrograms']===$scene&&isset($fields['ControlEnabled'],$fields['OfficeGuardWind']),'scene order and safety settings unchanged');
check118(buttons118($after['actions'])['Korrektur übernehmen']===buttons118($form['actions'])['Korrektur übernehmen'],'transaction token unchanged');
check118(!isset(buttons118($after['actions'])['Geprüfte Vorschläge übernehmen']),'verified no-op setup gone after migration');
$pending=IAHFormLayout118::apply($form,'IJS',false);
check118(isset(buttons118($pending['actions'])['Geprüfte Vorschläge übernehmen']),'pending migration stays accessible');
$form['actions'][2]['items'][0]['caption']='Fehler beim Einlesen';
check118(isset(buttons118(IAHFormLayout118::apply($form,'IJS',true)['actions'])['Geprüfte Vorschläge übernehmen']),'error is not proof of completed setup');
$installed=['elements'=>[label118('Version')],'actions'=>[label118('OG Bad Rückkehrroute: installed','BadPatch108'),btn118('OG Bad – sichere Rückkehrroute installieren','IAL_RefreshConfigurationResults($id);')]];
check118(!isset(buttons118(IAHFormLayout118::apply($installed,'IAL')['actions'])['OG Bad – sichere Rückkehrroute installieren']),'installed button removed');
$installed['actions'][0]['caption']='OG Bad Rückkehrroute: changed';
check118(buttons118(IAHFormLayout118::apply($installed,'IAL')['actions'])['OG Bad – sichere Rückkehrroute installieren']['onClick']==='IAL_RefreshConfigurationForm($id);','unresolved repair remains with structural refresh');
foreach(['IJS','ILS','IAL','IHD','IHM','IAHMUSIC','IAH','RCC'] as $prefix){
    $generic=['elements'=>[label118('Version'),['type'=>'SelectVariable','name'=>'UnknownFutureProperty','value'=>42]],'actions'=>[btn118('Unknown future action')]];
    $actual=IAHFormLayout118::apply($generic,$prefix);
    check118(fields118($actual['elements'])===fields118($generic['elements'])&&buttons118($actual['actions'])===buttons118($generic['actions']),$prefix.' preserves unknown fields and actions');
    check118($actual['elements'][0]===$generic['elements'][0],$prefix.' version remains first');
}
echo "Build118 all eight layouts, scene preservation, completed and incomplete migration, transaction and safety controls passed.\n";
