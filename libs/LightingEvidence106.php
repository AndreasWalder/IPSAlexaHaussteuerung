<?php
declare(strict_types=1);
require_once __DIR__.'/LightingMigration105.php';

/** Bounded, read-only evidence. Old observations are retained for 24h with their original timestamps. */
final class IAHLightingEvidence106
{
    public const EXTRA=['1/4/32'=>null,'1/4/41'=>null,'1/4/64'=>null,'1/4/21'=>null,'1/4/46'=>null,'1/4/10'=>'1.1.16','1/4/58'=>'1.1.16','1/4/9'=>'1.1.16','6/1/7'=>'1.1.55','6/1/30'=>'1.1.85',
        '1/1/11'=>null,'1/1/74'=>null,'1/1/66'=>null,'1/4/47'=>null];
    public static function addresses(): array
    {
        return array_values(array_unique(array_merge(array_column(IAHLightingMigration105::telegramReview([]),'ga'),array_keys(self::EXTRA))));
    }
    public static function collect(array $events,array $previous,int $now,bool $gap): array
    {
        $base=array_column(IAHLightingMigration105::telegramReview([]),null,'ga');$targets=[];
        foreach($base as $ga=>$row)$targets[$ga]=$row['expectedActor'];
        $targets=array_replace($targets,self::EXTRA);
        $out=[];$cut=$now-24*60*60;
        foreach($targets as $ga=>$actor){
            $old=$previous['rows'][$ga]??[];
            $row=['ga'=>$ga,'expectedActor'=>$actor,'onAt'=>0,'offAt'=>0,'lastAt'=>0,'lastActor'=>'','sampleCount'=>0];
            if(($old['expectedActor']??null)===$actor){
                foreach(['onAt','offAt','lastAt'] as $key){$t=(int)($old[$key]??0);if($t>=$cut&&$t<=$now)$row[$key]=$t;}
                if($row['lastAt'])$row['lastActor']=(string)($old['lastActor']??'');
            }
            $out[$ga]=$row;
        }
        foreach($events as $e){
            $ga=$e['ga']??'';$pa=$e['pa']??'';$at=(int)($e['time']??0);
            if(!isset($out[$ga])||($e['kind']??'')!=='knx'||!in_array($e['apci']??'',['read_response','response','write'],true)||!$pa||$at<$cut||$at>$now||($targets[$ga]!==null&&$targets[$ga]!==$pa))continue;
            $payload=strtoupper((string)($e['payload']??''));
            $dpt2=in_array($ga,['1/4/56','1/4/11','4/2/3','1/4/47'],true);
            if(!in_array($payload,$dpt2?['80','81','82','83','40','41','42','43']:['80','81','40','41'],true))continue;
            $key=(hexdec($payload)&1)?'onAt':'offAt';$out[$ga][$key]=max($at,$out[$ga][$key]);$out[$ga]['sampleCount']++;
            if($at>=$out[$ga]['lastAt']){$out[$ga]['lastAt']=$at;$out[$ga]['lastActor']=$pa;}
        }
        foreach($out as &$row)$row['result']=$row['onAt']&&$row['offAt']?'EIN/AUS beobachtet':($row['lastAt']?'Ein Zustand beobachtet':'Keine passende Meldung im 24h-Speicher');
        unset($row);
        return ['at'=>$now,'gapObservedAt'=>$gap?$now:(int)($previous['gapObservedAt']??0),'rows'=>$out,'note'=>'Zeitstempel aus beobachteten Telegrammen, max. 24 h; keine Vollständigkeitsgarantie. sampleCount bezieht sich nur auf den aktuellen Ausschnitt.'];
    }

    /** Exact candidate identities only; a matching name does not prove a relay or supply relationship. */
    public static function legacyReview(array $rows,array $inventory,callable $read): array
    {
        $smart=IAHLightingMigration104::smartReview($inventory,$read);
        $byId=[];foreach($rows as $row)if($row['kind']==='light')foreach(array_filter($row['ids']) as $id)$byId[$id][]=$row['title'];
        foreach($smart as &$s){
            $s['catalogOwners']=implode(', ',array_unique($byId[$s['nativeId']]??[]));
            $s['supplyOwners']=implode(', ',array_unique($byId[$s['supplyId']]??[]));
            $s['nativeAt']=(int)($read($s['nativeId'])['updated']??0);
            $s['supplyAt']=$s['supplyId']?(int)($read($s['supplyId'])['updated']??0):0;
        }unset($s);
        return $smart;
    }
    /** Publishing a matching KNX cache is not proof of the display on a glass keypad. */
    public static function keypadReview(array $status,array $evidence): array
    {
        $out=[];
        foreach($status['items']??[] as $i){
            $ga=$i['target']['ga']??'';
            if($ga==='')continue;
            $s=$i['status']??[];$actual=$i['actual']??[];
            $match=IAHLightingCatalog::initialized($s)&&IAHLightingCatalog::initialized($actual)&&($s['value']??null)===($actual['value']??null);
            $out[]=['title'=>$i['title'],'ga'=>$ga,'computed'=>$s['value']??null,'cache'=>$actual['value']??null,
                'statusMatch'=>$match,'bus'=>$evidence['rows'][$ga]??null,'publisher'=>$i['knx']??'','note'=>$match?'Berechnung und Symcon-KNX-Cache stimmen überein; Anzeige am Glastaster selbst nicht nachgewiesen':'Cache/Rückmeldung prüfen'];
        }
        return $out;
    }

    /** Identified legacy routes from the supplied configuration. No script is executed or disabled. */
    public static function scripts(): array
    {
        $names=[18*1000+28=>'Heizung Statusanzeige',41*1000+184=>'Wetterstation Glastaster',21*1000+549=>'Zeittelegramme',
            46*1000+420=>'Temperatur Glastaster',49*1000+365=>'Hausmodus Nacht',44*1000+677=>'Büro Dimm-Sammelwert',
            17*1000+919=>'OG Bad zentrale Szenen-/Statuslogik',42*1000+387=>'Küche Szenenlogik',33*1000+564=>'Alte Lichtstatus-Sammlung'];
        $out=[];
        foreach($names as $id=>$purpose)if(IPS_ScriptExists($id))$out[$id]=['id'=>$id,'name'=>IPS_GetName($id),'purpose'=>$purpose,'activeEvents'=>[],'status'=>'Bestand; keine automatische Deaktivierung'];
        foreach(IPS_GetEventList() as $id){
            $parent=IPS_GetParent($id);if(!isset($out[$parent]))continue;
            $e=IPS_GetEvent($id);
            if(!empty($e['EventActive']))$out[$parent]['activeEvents'][]=['id'=>$id,'trigger'=>$e['TriggerVariableID']??0];
        }
        return array_values($out);
    }

}
