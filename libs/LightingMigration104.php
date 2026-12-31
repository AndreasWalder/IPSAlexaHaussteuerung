<?php
declare(strict_types=1);
require_once __DIR__.'/LightingMigration103.php';
require_once __DIR__.'/LightingBindings.php';

/** Latest verified ETS associations. No writes to KNX or device actions. */
final class IAHLightingMigration104
{
    private const NEW=[
        80=>[56*1000+341,'OG Stiege LED E Versorgung Status'],
        81=>[47*1000+242,'OG Stiege LED F Versorgung Status'],
        82=>[56*1000+790,'EG Treppe unten Status'],
        83=>[23*1000+773,'EG Treppe oben Status'],
        84=>[52*1000+984,'OG Treppe unten Status'],
        85=>[56*1000+588,'OG Treppe oben Status'],
    ];

    public static function sources(): array {return array_replace(IAHLightingMigration103::SOURCES,self::NEW);}

    public static function valid(int $id,string $ga): bool
    {
        $suffix=(int)substr($ga,4);$expected=self::sources()[$suffix]??null;
        $name=str_starts_with($ga,'1/4/')&&$expected&&$expected[0]===$id?$expected[1]:null;
        return IAHLightingMigration103::checkSource($id,$ga,$name);
    }

    /** Commands are never generated from motion/status addresses. */
    public static function command(int $id,string $ga): bool
    {
        if(!str_starts_with($ga,'1/1/')||!self::valid($id,$ga))return false;
        $c=json_decode((string)IPS_GetConfiguration(IPS_GetParent($id)),true)?:[];
        return ($c['CapabilityWrite']??false)===true;
    }

    public static function inventory(): array
    {
        $archives=IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
        $archive=count($archives)===1?(int)$archives[0]:0;$out=[];
        foreach(self::sources() as $suffix=>[$id,$name]){
            $ga='1/4/'.$suffix;$valid=self::valid($id,$ga);$state=$valid?IAHLightingCatalog::value($id):[];
            $logging=null;
            if($valid&&$archive&&function_exists('AC_GetLoggingStatus'))try{$logging=@AC_GetLoggingStatus($archive,$id);}catch(Throwable $e){}
            $out[]=['ga'=>$ga,'id'=>$id,'name'=>$name,'verified'=>$valid,'archive'=>$logging===null?'Unbekannt':($logging?'Aktiv':'Fehlt'),
                'updated'=>(int)($state['updated']??0),'state'=>!IAHLightingCatalog::initialized($state)?'Noch keine Rückmeldung':($state['value']?'EIN':'AUS'),
                'note'=>$valid?($suffix>=80?'Aktor 1.1.78, ETS verifiziert; keine Bewegungsadresse als Schalter':'ETS zugeordnet; reale Rückmeldung prüfen'):'Symcon-Zuordnung abweichend'];
        }
        return $out;
    }

    public static function plan(array $catalog,callable $valid,callable $command,callable $local): array
    {
        $p=IAHLightingMigration103::plan($catalog,$valid,$local);
        $catalog=$p['catalog'];$changes=$p['changes'];$notes=$p['notes'];
        $root=&$catalog;if(isset($catalog['rooms']))$root=&$catalog['rooms'];
        $entries=[
            ['stiegenhaus','treppe_eg_unten','EG Treppe unten',56*1000+790,'1/4/82',0,''],
            ['stiegenhaus','treppe_eg_oben','EG Treppe oben',23*1000+773,'1/4/83',0,''],
            ['stiegenhaus','treppe_og_unten','OG Treppe unten',52*1000+984,'1/4/84',0,''],
            ['stiegenhaus','treppe_og_oben','OG Treppe oben',56*1000+588,'1/4/85',0,''],
            ['stiegenhaus','led_e_versorgung','OG Stiege LED E Versorgung',56*1000+341,'1/4/80',0,''],
            ['stiegenhaus','led_f_versorgung','OG Stiege LED F Versorgung',47*1000+242,'1/4/81',0,''],
            ['wohnzimmer','christbaum','Wohnzimmer Christbaum',38*1000+16,'1/4/71',0,''],
            ['wohnzimmer','led_schlange_versorgung','Wohnzimmer LED Schlange Versorgung',16*1000+292,'1/4/72',22*1000+660,'1/1/80'],
            ['og_gang','steckdose_gang','OG Steckdose Gang',10*1000+24,'1/4/73',0,''],
            ['bad','dusche_led_versorgung','Bad Dusche LED Versorgung',43*1000+879,'1/4/48',56*1000+705,'1/1/62'],
            ['bad','whirlpool_led_versorgung','Bad Whirlpool LED Versorgung',15*1000+83,'1/4/49',16*1000+998,'1/1/63'],
        ];
        foreach($entries as [$room,$key,$title,$id,$ga,$cmd,$cmdGa]){
            if(!isset($root[$room]['domains']['licht']['switches'])||!$valid($id,$ga)){$notes[]=$title.': Quelle/Raum prüfen';continue;}
            $devices=&$root[$room]['domains']['licht']['switches'];
            if(isset($devices[$key])){if(($devices[$key]['state']??0)!==$id)$notes[]=$title.': Schlüssel belegt';unset($devices);continue;}
            $collision=false;
            foreach(IAHLightingCatalog::rows($catalog) as $row){
                if(in_array($id,array_filter($row['ids']),true)||($cmd&&in_array($cmd,array_filter($row['ids']),true))){$collision=true;break;}
            }
            if($collision){$notes[]=$title.': Variable bereits zugeordnet';unset($devices);continue;}
            $control=$cmd&&$command($cmd,$cmdGa)?$cmd:0;
            // Do not expose new supply or bathroom switching by default: integrate as read-only first.
            $devices[$key]=['title'=>$title,'state'=>$id,'toggle'=>0,'entityId'=>'light.'.$room.'_'.$key,'order'=>90,'kiEnabled'=>true,'kiReadOnly'=>true,
                'iconOn'=>'bulb_on.png','iconOff'=>'bulb_off.png','ai'=>['version'=>1,'type'=>'light','variables'=>['power'=>$id,'status'=>$id],'stateMapping'=>['on'=>true,'off'=>false]],
                'lighting'=>['statusOnly'=>true,'enabled'=>false,'statusFeedbackId'=>$id]];
            $changes[]=$title;
            if($control)$notes[]=$title.': getrennte Schaltquelle #'.$control.' vorhanden, noch nicht für neue Sprachaktionen freigegeben';
            unset($devices);
        }
        // Bad group has exactly these three physical channels in the latest ETS.
        $cmd=50*1000+9;$ids=[[55*1000+110,'1/4/45'],[43*1000+879,'1/4/48'],[15*1000+83,'1/4/49']];
        foreach(($root['bad']['domains']['licht']['switches']??[]) as $key=>$node){
            if(($node['toggle']??0)!==$cmd||($node['ai']['variables']['control']??0)!==$cmd)continue;
            $rule=$node['lighting']??[];
            if(!empty($rule['statusSources'])||!empty($rule['statusFeedbackId'])||!empty($rule['statusOutputId'])||!empty($rule['hueConsumers'])||!empty($rule['wledInstance'])||($node['state']??0)!==$cmd)break;
            foreach($ids as [$id,$ga])if(!$valid($id,$ga))continue 2;
            $out=$local('BadLichtAlleGesamtstatus',$node['title'],0);if(!$out)break;
            $node['state']=$node['ai']['variables']['status']=$node['ai']['variables']['power']=$out;
            $node['ai']['stateMapping']=['on'=>true,'off'=>false];
            $node['lighting']=array_replace($rule,['statusMode'=>'all_on','statusSources'=>implode(',',array_column($ids,0)),'statusOutputId'=>$out,'statusPublishGA'=>'','statusFeedbackId'=>0]);
            $root['bad']['domains']['licht']['switches'][$key]=$node;$changes[]=$node['title'];break;
        }
        unset($root);
        $notes[]='OG Gang/Stiege und Außen Tür: gemeinsame Ausgänge ohne vollständige Einzelrückmeldung; keine falsche Gesamtanzeige.';
        $notes[]='Hobbyraum Tür, ABB DPT2, Hue/WLED, Wohnzimmer Glasschrank: physische Zuordnung bzw. Priorität prüfen.';
        return ['catalog'=>$catalog,'changes'=>$changes,'notes'=>$notes];
    }

    /** Exact identities from the inventory, only advisory: native and supply remain separate. */
    public static function smartReview(array $inventory,callable $read): array
    {
        $known=[
            10*1000+993=>['Wohnzimmer Schlange Grouped Light',16*1000+292,'1/4/72'],
            12*1000+35=>['WLed Küche Theke',52*1000+923,'1/4/25'],
            13*1000+726=>['WLed Bad Dusche',43*1000+879,'1/4/48'],
            48*1000+819=>['WLed Bad Whirlpool',15*1000+83,'1/4/49'],
        ];
        $out=[];
        foreach($inventory as $device){
            if(!in_array(strtolower($device['module']??''),['wled','hue light','hue grouped light'],true))continue;
            $instance=(int)$device['instance'];$status=$device['properties']['status']??[];
            if(count($status)!==1)continue;
            $native=$read((int)$status[0]['id']);
            $supply=$known[$instance]??null;
            $supplyId=$supply&&strcasecmp($device['name'],$supply[0])===0?$supply[1]:0;
            $local=$supplyId?$read($supplyId):[];
            $label=static fn(array $v):string=>!IAHLightingCatalog::initialized($v)?'Unbekannt':(($v['value']??null)===true?'EIN':(($v['value']??null)===false?'AUS':'Unbekannt'));
            $out[]=['instance'=>$instance,'name'=>$device['name'],'nativeId'=>$status[0]['id'],'native'=>$label($native),'supplyId'=>$supplyId,'supply'=>$label($local),
                'note'=>$supplyId?'Versorgungskandidat '.$supply[2].'; physische Versorgung prüfen':'Gruppenmitgliedschaft / Versorgung prüfen'];
        }
        return $out;
    }

    /** Report only. A stale/emulated command must not be reported as confirmed feedback. */
    public static function feedbackReview(array $rows,callable $read): array
    {
        $out=[];
        foreach($rows as $row){
            if(($row['kind']??'')!=='light')continue;
            $id=(int)($row['ids']['status']??0);$cmd=(int)($row['ids']['command']??0);
            $state=IAHLightingCatalog::status($row,$read);
            $known=IAHLightingCatalog::initialized($state);
            $derived=($state['quality']??'')==='derived_feedback';
            $value=$known?($state['value']??null):null;
            $note=!$known?'Keine initialisierte Rückmeldung':($id===$cmd&&!$derived?'Schaltwert, keine unabhängige Rückmeldung':(($state['quality']??'')==='command_estimate'?'Nur Schätzwert':'Rückmeldung vorhanden'));
            $c=$cmd?$read($cmd):[];$commandAt=(int)($c['updated']??0);$statusAt=(int)($state['updated']??0);
            if($known&&$cmd&&$id&&$cmd!==$id&&IAHLightingCatalog::initialized($c)&&is_bool($value)&&is_bool($c['value']??null)&&$c['value']!==$value){
                $note=($derived||($row['rule']['statusCommandReliable']??true)===false)
                    ?'Gruppen-/Schaltwert weicht ab; Teilzustand oder anderer Schaltweg möglich'
                    :($commandAt>$statusAt?'Schaltwert neuer als abweichende Rückmeldung – Aktor/Telegramm prüfen':'Schaltwert und Rückmeldung unterschiedlich – Ursache prüfen');
            }
            if(($state['quality']??'')==='priority_feedback'||isset($state['priorityId']))$note.=' · '.($state['reason']??'');
            $out[]=['room'=>$row['roomLabel'],'title'=>$row['title'],'statusId'=>$id,'commandId'=>$cmd,'value'=>!$known?'Unbekannt':(is_bool($value)?($value?'EIN':'AUS'):(string)$value),
                'statusAt'=>$statusAt,'commandAt'=>$commandAt,'statusTime'=>$statusAt?date('d.m. H:i:s',$statusAt):'Nie','commandTime'=>$commandAt?date('d.m. H:i:s',$commandAt):'Nie',
                'priority'=>($state['priority']??null)===true?'Zwang':((($state['priority']??null)===false)?'Normal':'–'),'result'=>$note];
        }
        return $out;
    }

    public static function archive(): array
    {
        $ids=IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
        if(count($ids)!==1||!function_exists('AC_SetLoggingStatus')||!function_exists('AC_GetLoggingStatus'))return ['enabled'=>0,'errors'=>['Archiv nicht eindeutig']];
        $archive=(int)$ids[0];$enabled=0;$errors=[];
        foreach(self::inventory() as $row){
            if(!$row['verified'])continue;
            try{if(!AC_GetLoggingStatus($archive,$row['id'])){
                if(!AC_SetLoggingStatus($archive,$row['id'],true)||!AC_GetLoggingStatus($archive,$row['id']))throw new RuntimeException('nicht bestätigt');
                $enabled++;
            }}catch(Throwable $e){$errors[]=$row['ga'].': '.$e->getMessage();}
        }
        return ['enabled'=>$enabled,'errors'=>$errors];
    }
}
