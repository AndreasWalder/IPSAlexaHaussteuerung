<?php
declare(strict_types=1);
require_once __DIR__.'/LightingMigration104.php';

/** Latest house-specific migration. Only existing verified status sources, never a new switch action. */
final class IAHLightingMigration105
{
    public static function plan(array $catalog,callable $valid,callable $command,callable $local): array
    {
        $blocked=[];
        $safeLocal=static function(string $ident,string $title,int $existing)use($local,&$blocked):int{
            try{return $local($ident,$title,$existing);}
            catch(Throwable $e){$blocked[]=$title.': '.$e->getMessage();return 0;}
        };
        $p=IAHLightingMigration104::plan($catalog,$valid,$command,$safeLocal);
        $root=&$p['catalog'];if(isset($root['rooms']))$root=&$root['rooms'];
        $cmd=51*1000+419;$id=37*1000+811;
        if(isset($root['hobbyraum']['domains']['licht']['switches']['tuer_decke'])){
            $node=&$root['hobbyraum']['domains']['licht']['switches']['tuer_decke'];
            if(($node['toggle']??0)===$cmd&&($node['ai']['variables']['control']??0)===$cmd&&in_array($node['state']??0,[$cmd,$id],true)
                &&($node['lighting']['statusMode']??'direct')==='direct'&&empty($node['lighting']['statusSources'])
                &&in_array($node['lighting']['statusFeedbackId']??0,[0,$id],true)&&$valid($id,'1/4/7')&&$command($cmd,'1/1/7')){
                $before=$node;
                $node['state']=$node['ai']['variables']['power']=$node['ai']['variables']['status']=$id;
                $node['ai']['stateMapping']=['on'=>true,'off'=>false];$node['lighting']['statusFeedbackId']=$id;
                if($before!==$node)$p['changes'][]=$node['title'];
            }else $p['notes'][]='Hobbyraum Tür: Live-Zuordnung abweichend, unverändert.';
            unset($node);
        }
        unset($root);
        $p['notes']=array_values(array_filter($p['notes'],static fn($n)=>!str_starts_with($n,'Hobbyraum Tür, ABB DPT2')));
        $p['notes']=array_merge($p['notes'],$blocked,['ABB DPT2: Funktionswert und Priorität lesend prüfen. Hue/WLED: Versorgung und Gruppenmitgliedschaft separat prüfen.']);
        return $p;
    }

    /** Evidence from the exported limited KNX window, not a physical test or a complete history. */
    public static function telegramReview(array $events): array
    {
        $expected=['1/4/7'=>'1.1.31','1/4/17'=>'1.1.32','1/4/78'=>'1.1.62','1/4/79'=>'1.1.62',
            '1/4/56'=>'1.1.40','1/4/11'=>'1.1.40','4/2/3'=>'1.1.40'];
        $targets=array_fill_keys(array_map(static fn($n)=>'1/4/'.$n,array_keys(IAHLightingMigration104::sources())),null);
        $targets=array_replace($targets,$expected);
        $out=[];
        foreach($targets as $ga=>$pa)$out[$ga]=['ga'=>$ga,'expectedActor'=>$pa,'onAt'=>0,'offAt'=>0,'lastActor'=>'','lastAt'=>0,'count'=>0];
        foreach($events as $e){
            $ga=$e['ga']??'';$pa=$e['pa']??'';$at=(int)($e['time']??0);
            if(!isset($out[$ga])||($e['kind']??'')!=='knx'||!in_array($e['apci']??'',['write','response'],true)||!$at||!$pa||(isset($expected[$ga])&&$expected[$ga]!==$pa))continue;
            $payload=strtoupper((string)($e['payload']??''));
            $dpt2=in_array($ga,['1/4/56','1/4/11','4/2/3'],true);
            if(!in_array($payload,$dpt2?['80','81','82','83','40','41','42','43']:['80','81','40','41'],true))continue;
            $key=(hexdec($payload)&1)?'onAt':'offAt';$out[$ga][$key]=max($at,$out[$ga][$key]);$out[$ga]['count']++;
            if($at>=$out[$ga]['lastAt']){$out[$ga]['lastAt']=$at;$out[$ga]['lastActor']=$pa;}
        }
        foreach($out as &$row)$row['result']=$row['onAt']&&$row['offAt']?($row['expectedActor']?'EIN/AUS des erwarteten Aktors beobachtet':'EIN/AUS auf GA beobachtet; Absender prüfen'):($row['count']?'Nur ein Zustand im Ausschnitt':'Keine passende Meldung im Ausschnitt');
        unset($row);
        return array_values($out);
    }

    public static function gatewayReview(array $incidents): array
    {
        $out=[];
        foreach($incidents as $i)if(stripos((string)($i['message']??''),'EIB Gateway (KeepAlive)')!==false)$out[]=['at'=>$i['at']??'','timestamp'=>$i['timestamp']??0,'message'=>$i['message']];
        return ['count'=>count($out),'incidents'=>$out,'note'=>'Gateway-KeepAlive getrennt vom Modulstatus; zeitliche Nähe ist kein Nachweis der Ursache.'];
    }
}
