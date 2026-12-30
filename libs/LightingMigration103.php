<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';

/** The ETS export establishes these physical sources; no device actions or guessed sources. */
final class IAHLightingMigration103
{
    /** GA suffix => [expected variable, exact instance name]. The last two are quarantined. */
    public const SOURCES=[
        65=>[38*1000+603,'Wintergarten Deckenlicht Kreis vorne Status'],
        66=>[32*1000+245,'Wintergarten Deckenlicht Kreis hinten Status'],
        67=>[44*1000+92,'Außen Blumentrog links Status'],
        68=>[47*1000+645,'Außen Blumentrog Mitte Status'],
        69=>[34*1000+297,'Außen Blumentrog rechts Status'],
        70=>[14*1000+305,'EG Garderobe Steckdose Status'],
        71=>[38*1000+16,'EG Wohnzimmer Christbaum Status'],
        72=>[16*1000+292,'EG Wohnzimmer LED Schlange Versorgung Status'],
        73=>[10*1000+24,'OG Steckdose Gang Status'],
        74=>[13*1000+293,'Außen Deckenlicht I Status'],
        75=>[19*1000+699,'Außen Deckenlicht K Status'],
        76=>[51*1000+896,'Außen Deckenlicht L Status'],
        77=>[13*1000+533,'Außen Deckenlicht J Status'],
        78=>[13*1000+727,'EG Wohnzimmer Keyboard A Status'],
        79=>[24*1000+251,'EG Wohnzimmer Keyboard D Status'],
        80=>[56*1000+341,'OG Stiege LED E Versorgung Status'],
        81=>[47*1000+242,'OG Stiege LED F Versorgung Status'],
    ];

    public static function checkSource(int $id,string $ga,?string $name=null): bool
    {
        if(!IPS_VariableExists($id)||(IPS_GetVariable($id)['VariableType']??-1)!==0)return false;
        $p=IPS_GetParent($id);
        if(!IPS_InstanceExists($p)||strcasecmp((string)(IPS_GetInstance($p)['ModuleInfo']['ModuleID']??''),'{F3058AB2-AFDC-4479-A053-5F4599DF6F5B}')!==0||($name!==null&&IPS_GetName($p)!==$name))return false;
        $c=json_decode((string)IPS_GetConfiguration($p),true)?:[];
        return isset($c['Address1'],$c['Address2'],$c['Address3'])&&implode('/',[$c['Address1'],$c['Address2'],$c['Address3']])===$ga
            &&($c['CapabilityReceive']??false)===true;
    }

    /** Read actual archive configuration instead of trusting a static settings export. */
    public static function inventory(): array
    {
        $archives=IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
        $archive=count($archives)===1?(int)$archives[0]:0;$out=[];
        foreach(self::SOURCES as $suffix=>[$id,$name]){
            $ga='1/4/'.$suffix;$valid=self::checkSource($id,$ga,$name);
            $state=$valid?IAHLightingCatalog::value($id):[];
            $logging=null;
            if($valid&&$archive&&function_exists('AC_GetLoggingStatus'))try{$logging=@AC_GetLoggingStatus($archive,$id);}catch(Throwable $e){}
            $out[]=['ga'=>$ga,'id'=>$id,'name'=>$name,'verified'=>$valid,'archive'=>$logging===null?'Unbekannt':($logging?'Aktiv':'Fehlt'),
                'updated'=>(int)($state['updated']??0),'state'=>!IAHLightingCatalog::initialized($state)?'Noch keine Rückmeldung':($state['value']?'EIN':'AUS'),
                'note'=>$suffix>=80?'ETS falscher Aktor 1.1.62 – nicht verwenden':($valid?'ETS physisch zugeordnet; Busmeldung noch prüfen':'Symcon-Zuordnung abweichend')];
        }
        return $out;
    }

    /** Build the house-specific patch only against expected catalog keys, commands and old states.
      * Source validator supplied to keep fixture tests independent of Symcon. */
    public static function plan(array $catalog,callable $valid,callable $local): array
    {
        $root=&$catalog;if(isset($catalog['rooms']))$root=&$catalog['rooms'];
        $notes=[];$changed=[];
        $s=static fn(int $n):int=>self::SOURCES[$n][0];
        $direct=[
            ['wintergarten','deckenlicht_kreis_vorne',56*1000+807,56*1000+807,$s(65),'1/4/65'],
            ['wintergarten','deckenlicht_kreis_hinten',34*1000+411,34*1000+411,$s(66),'1/4/66'],
            ['Außen','blumentrog_links',38*1000+378,38*1000+378,$s(67),'1/4/67'],
            ['Außen','blumentrog_mitte',40*1000+854,40*1000+854,$s(68),'1/4/68'],
            ['Außen','blumentrog_rechts',54*1000+185,54*1000+185,$s(69),'1/4/69'],
            ['garderobe','steckdose',36*1000+268,36*1000+268,$s(70),'1/4/70'],
            ['kueche','schlange',53*1000+419,53*1000+419,52*1000+923,'1/4/25'],
        ];
        foreach($direct as [$room,$key,$cmd,$old,$id,$ga]){
            if(!isset($root[$room]['domains']['licht']['switches'][$key])){$notes[]=$room.'/'.$key.': fehlt';continue;}
            $node=&$root[$room]['domains']['licht']['switches'][$key];
            if(!is_array($node)||($node['toggle']??0)!==$cmd||!in_array($node['state']??0,[$old,$id],true)
                ||($node['ai']['variables']['control']??0)!==$cmd||!$valid($id,$ga)||!empty($node['lighting']['statusSources'])
                ||!in_array($node['lighting']['statusFeedbackId']??0,[0,$id],true)){
                unset($node);$notes[]=$room.'/'.$key.': nicht eindeutig, unverändert';continue;
            }
            $before=$node;
            $node['state']=$node['ai']['variables']['status']=$node['ai']['variables']['power']=$id;
            $node['ai']['stateMapping']=['on'=>true,'off'=>false];
            $node['lighting']['statusFeedbackId']=$id;
            if($node!==$before)$changed[]=$node['title'];
            unset($node);
        }
        // Keep the existing 1/4/41 publisher dedicated; Wohnzimmer ALL must use physical sources, not a publisher output.
        $living=$root['wohnzimmer']['domains']['licht']['switches']??[];
        $keyboard=$living['keyboard_deckenlicht']??null;$all=$living['decke_alle_status']??null;
        $oldKeyboard=35*1000+334;
        $oldSources=[55*1000+702,36*1000+213,23*1000+380,38*1000+930,56*1000+851,$oldKeyboard];
        $newSources=array_merge(array_slice($oldSources,0,5),[$s(78),$s(79)]);
        if(is_array($keyboard)&&is_array($all)&&($keyboard['toggle']??0)===24*1000+753&&($keyboard['state']??0)===$oldKeyboard
            &&($all['state']??0)===23*1000+381&&($all['lighting']['statusMode']??'')==='all_on'
            &&in_array(IAHLightingCatalog::statusSourceIds($all['lighting']),[$oldSources,$newSources],true)
            &&in_array($keyboard['lighting']['statusMode']??'direct',['direct','all_on'],true)
            &&in_array($keyboard['lighting']['statusSources']??'',['',implode(',',[$s(78),$s(79)])],true)
            &&$valid($oldKeyboard,'1/4/41')&&$valid($s(78),'1/4/78')&&$valid($s(79),'1/4/79')){
            $k=array_replace($keyboard['lighting']??[],['statusMode'=>'all_on','statusSources'=>implode(',',[$s(78),$s(79)]),'statusOutputId'=>$oldKeyboard,'statusPublishGA'=>'1/4/41','statusFeedbackId'=>0]);
            if(($keyboard['lighting']??[])!==$k){$living['keyboard_deckenlicht']['lighting']=$k;$changed[]=$keyboard['title'];}
            if($oldSources===IAHLightingCatalog::statusSourceIds($all['lighting'])){$living['decke_alle_status']['lighting']['statusSources']=implode(',',$newSources);$changed[]=$all['title'];}
        }else $notes[]='Keyboard / Wohnzimmer alle: Zuordnung prüfen, unverändert';
        if(isset($root['wohnzimmer']['domains']['licht']['switches']))$root['wohnzimmer']['domains']['licht']['switches']=$living;
        unset($living);
        // Group statuses that must not overwrite an existing command or a physical single feedback.
        $groups=[
            ['kueche','theke_und_schlange',14*1000+841,52*1000+923,[[16*1000+252,'1/4/26'],[52*1000+923,'1/4/25']],'KuecheThekeSchlangeStatus'],
            ['Außen','blumentrog_alle',33*1000+467,33*1000+467,[[$s(67),'1/4/67'],[$s(68),'1/4/68'],[$s(69),'1/4/69']],'AussenBlumentrogGesamtstatus'],
            ['Außen','deckenlicht_alle',13*1000+929,30*1000+271,[[$s(74),'1/4/74'],[$s(75),'1/4/75'],[$s(76),'1/4/76'],[$s(77),'1/4/77']],'AussenDeckenlichtGesamtstatus'],
        ];
        foreach($groups as [$room,$key,$command,$old,$sources,$ident]){
            if(!isset($root[$room]['domains']['licht']['switches'][$key])){$notes[]=$room.'/'.$key.': fehlt';continue;}
            $node=&$root[$room]['domains']['licht']['switches'][$key];
            $src=implode(',',array_column($sources,0));
            if(!is_array($node)||($node['toggle']??0)!==$command||($node['ai']['variables']['control']??0)!==$command
                ||!in_array($node['lighting']['statusMode']??'direct',['direct','all_on'],true)
                ||!in_array($node['lighting']['statusSources']??'',['',$src],true)
                ||!empty($node['lighting']['statusPublishGA'])||!empty($node['lighting']['statusFeedbackId'])
                ||(($node['state']??0)!==$old&&($node['state']??0)!==($node['lighting']['statusOutputId']??-1))){
                unset($node);$notes[]=$room.'/'.$key.': bestehende Regel prüfen';continue;
            }
            foreach($sources as [$id,$ga])if(!$valid($id,$ga)){unset($node);$notes[]=$room.'/'.$key.': Quelle fehlt';continue 2;}
            $out=$local($ident,$node['title'],(int)($node['lighting']['statusOutputId']??0));
            if(!$out){unset($node);$notes[]=$room.'/'.$key.': separaten lokalen Status anlegen';continue;}
            $before=$node;$node['state']=$node['ai']['variables']['status']=$node['ai']['variables']['power']=$out;
            $node['ai']['stateMapping']=['on'=>true,'off'=>false];
            $node['lighting']=array_replace($node['lighting']??[],['statusMode'=>'all_on','statusSources'=>$src,'statusOutputId'=>$out,'statusPublishGA'=>'']);
            if($node!==$before)$changed[]=$node['title'];unset($node);
        }
        unset($root);
        return ['catalog'=>$catalog,'changes'=>$changed,'notes'=>$notes];
    }
}
