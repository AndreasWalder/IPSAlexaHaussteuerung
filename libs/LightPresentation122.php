<?php
declare(strict_types=1);
require_once __DIR__.'/LightingMigration106.php';

/** Read-only presentation of the six owner-confirmed ETS routes.
 * Never writes a catalog, variable, scene, KNX or Hue command. */
final class IAHLightPresentation122
{
    public const ROUTES=[
        51*1000+727=>['1/1/66','og_gang','OG Gang und Stiege Deckenlicht und LED oben','hall'],
        20*1000+946=>['1/1/78','wohnzimmer','Wohnzimmer alle Hue','hue'],
        55*1000+752=>['1/1/83','wohnzimmer','Wohnzimmer Fernsehen Licht','tv'],
        34*1000+229=>['1/1/71','kinder_gross','Kinderzimmer_groß Balkonlicht','balcony'],
        50*1000+694=>['1/1/48','garderobe','Garderobe Zeitautomatik Dekolicht','auto'],
        37*1000+634=>['1/1/20','Außen','Außen Tür Deckenlicht','door'],
    ];
    public const HALL=[
        55*1000+908=>['1/4/10','OG Gang Deckenlicht Status','Gang'],
        48*1000+275=>['1/4/9','OG Stiegenhaus Deckenlicht Status','Stiege Decke'],
        46*1000+538=>['1/4/22','OG Stiegenhaus Seitenlicht Status','Stiege Seite'],
        56*1000+341=>['1/4/80','OG Stiege LED E Versorgung Status','WLED E Versorgung'],
        47*1000+242=>['1/4/81','OG Stiege LED F Versorgung Status','WLED F Versorgung'],
    ];
    public const DOOR=[31*1000+20=>['1/4/15','Aussen Einfahrtlicht Status','Gemeinsamer Ausgang Einfahrt/Tür']];
    public const DECO=[14*1000+305=>['1/4/70','EG Garderobe Steckdose Status','Dekolicht-Steckdose']];
    public const RELAY=16*1000+292;

    public static function known(array $s,int $now):?bool
    {
        return !empty($s['available'])&&is_bool($s['value']??null)&&($s['updated']??0)>0&&$s['updated']<=$now?$s['value']:null;
    }
    private static function label(?bool $value):string{return $value===null?'Unbekannt':($value?'EIN':'AUS');}
    public static function sourceValid(int $id,array $p):bool
    {
        try{
            if(!IPS_VariableExists($id)||IPS_GetName(IPS_GetParent($id))!==$p[1])return false;
            return IAHLightingMigration106::checkBoolean($id,$p[0]);
        }catch(Throwable $e){return false;}
    }
    public static function sources(array $points,callable $read,callable $verify,int $now):array
    {
        $out=[];
        foreach($points as $id=>$p){
            $ok=$verify($id,$p);
            $s=$ok?$read($id):[];
            $out[]=['id'=>$id,'ga'=>$p[0],'name'=>$p[2],'verified'=>$ok,'value'=>self::known($s,$now),
                'state'=>self::label(self::known($s,$now)),'updated'=>(int)($s['updated']??0)];
        }
        return $out;
    }
    public static function partial(array $sources,string $missing):array
    {
        $known=count(array_filter($sources,static fn($s)=>is_bool($s['value'])));
        $on=count(array_filter($sources,static fn($s)=>$s['value']===true));
        $state=$known?($on?$on.' von '.$known.' bekannten Ausgängen EIN':$known.($known===1?' bekannter Ausgang AUS':' bekannte Ausgänge AUS')):'Keine bestätigte Rückmeldung';
        return ['available'=>false,'value'=>null,'quality'=>'partial_feedback','state'=>$state.' · Gesamtstatus offen',
            'type'=>'Gruppe','reason'=>'ETS-Rückmeldequellen (lokaler Stand): '.implode(' · ',array_map(static fn($v)=>$v['name'].': '.$v['state'],$sources)).' · '.$missing,
            'sources'=>$sources,'knownCount'=>$known,'onCount'=>$on,'expectedCount'=>count($sources)+1,'complete'=>false];
    }
    /** The living-room subgroup relay is not the whole Hue room unless explicitly confirmed. */
    public static function hue(array $native,array $power,int $now,bool $complete):array
    {
        $pv=self::known($power,$now);$nv=self::known($native,$now);
        $base=['type'=>'Gruppe','available'=>false,'value'=>null,'quality'=>'unknown','state'=>'Unbekannt',
            'reason'=>'Hue-Gruppenmitgliedschaft oder Gruppenrückmeldung nicht bestätigt','complete'=>false];
        $supply=' · LED-Schlange Versorgung: '.self::label($pv);
        if($complete&&$pv===false)return array_replace($base,['available'=>true,'value'=>false,'quality'=>'knx_power_off',
            'state'=>'AUS (Versorgung AUS)','reason'=>'Vollständige Gruppenversorgung ausdrücklich bestätigt; KNX-Rückmeldung AUS','complete'=>true]);
        if($complete&&($pv!==true||($native['updated']??0)<($power['changed']??$power['updated']??0)))
            return array_replace($base,['reason'=>'Versorgung unbekannt oder nach Einschalten noch keine neue Hue-Gruppenmeldung'.$supply]);
        if($nv!==null&&($native['quality']??'')==='cached_feedback'){
            return array_replace($base,['available'=>true,'value'=>$nv,'quality'=>'cached_feedback','state'=>self::label($nv).' (Hue-Gruppe, nativ)',
                'reason'=>($complete?'Native Gruppenmeldung nach KNX-Versorgung':'Native Gruppenmeldung; nicht alle Stromversorgungen bestätigt').$supply,'complete'=>$complete]);
        }
        if(is_bool($native['lastValue']??null))$base['state']='Zuletzt '.self::label($native['lastValue']).' (nicht aktuell)';
        $base['reason']=($native['reason']??$base['reason']).$supply;
        return $base;
    }
    public static function report(array $rows,callable $read,int $now,array $living=[],?callable $verify=null,?callable $command=null):array
    {
        $verify??=[self::class,'sourceValid'];$command??=[IAHLightingMigration106::class,'command'];$out=[];
        foreach(self::ROUTES as $id=>[$ga,$room,$title,$kind]){
            $matches=array_values(array_filter($rows,static fn($r)=>($r['kind']??'')==='light'&&($r['ids']['command']??0)===$id));
            if(count($matches)!==1)continue;
            $r=$matches[0];
            // Do not override a newly commissioned separate feedback configuration.
            if(!in_array($kind,['tv','auto'],true)&&(($r['ids']['status']??0)!==$id||!empty($r['rule']['statusSources'])||!empty($r['rule']['statusFeedbackId'])||!empty($r['rule']['statusOutputId'])))continue;
            $type=match($kind){'auto'=>'Automatik','tv'=>'Szene','balcony'=>'Lichtkreis',default=>'Gruppe'};
            $row=['command'=>$id,'ga'=>$ga,'room'=>$r['roomLabel']??$room,'title'=>$title,'kind'=>$kind,'type'=>$type,'value'=>null,'available'=>false,
                'quality'=>'unknown','state'=>'Unbekannt','reason'=>'Live-Schaltzuordnung abweichend','complete'=>false];
            set_error_handler(static function($level,$message){throw new RuntimeException($message);},E_WARNING|E_USER_WARNING);
            try{
                if(($r['room']??'')!==$room||($r['title']??'')!==$title||!$command($id,$ga)){$out[$id]=$row;continue;}
                $last=self::known($read($id),$now);
                $row['lastCommand']=$last;
                if($kind==='hall'||$kind==='door'){
                    $s=self::sources($kind==='hall'?self::HALL:self::DOOR,$read,$verify,$now);
                    $result=self::partial($s,$kind==='hall'?'Berker 1.1.58 Ausgang 8 ohne eigene Rückmeldung':'Berker 1.1.58 Ausgang 7 ohne eigene Rückmeldung');
                }elseif($kind==='hue'){
                    $result=$living?:['type'=>'Gruppe','state'=>'Unbekannt','reason'=>'Hue-Gruppenzustand im Lichtstatus prüfen'];
                }elseif($kind==='balcony'){
                    $result=['state'=>$last===null?'Unbekannt':self::label($last).' (Schaltwert, geschätzt)','reason'=>'Berker 1.1.58 Ausgang 2 ohne separate Rückmeldung',
                        'quality'=>$last===null?'unknown':'command_estimate','estimateValue'=>$last];
                }elseif($kind==='tv'){
                    $result=['state'=>$last===null?'Fernsehmodus unbekannt':'Fernsehmodus '.($last?'aktiv':'inaktiv').' (Befehl)',
                        'reason'=>'Inverser Hue-Szenenbefehl; manuell ausgeschaltetes Hue ist kein bestätigter Fernsehmodus','quality'=>'mode_command'];
                }else{
                    $s=self::sources(self::DECO,$read,$verify,$now);
                    $result=['state'=>'Automatik '.($last===null?'unbekannt':($last?'freigegeben':'gesperrt')).' · Steckdose '.$s[0]['state'],
                        'reason'=>'Automatikfreigabe (lokaler Befehlswert) getrennt von tatsächlicher Steckdosenrückmeldung','quality'=>'automation_command','sources'=>$s];
                }
                $out[$id]=array_replace($row,$result);
            }catch(Throwable $e){$out[$id]=$row;}finally{restore_error_handler();}
        }
        return $out;
    }
    /** Apply only to the passive diagnostic representation; keep the actual raw command
     * for evidence and do not alter any catalog or action routing. */
    public static function diagnosticItems(array $items,array $report):array
    {
        foreach($items as &$item){
            $id=(int)($item['ids']['command']??0);$r=$report[$id]??null;
            if(!is_array($r)||($item['title']??'')!==($r['title']??''))continue;
            $item['states']['legacyCommandStatus122']??=$item['states']['status']??[];
            $item['states']['status']=array_intersect_key($r,array_flip(['available','value','quality','state','reason','complete','estimateValue','sources','knownCount','onCount','expectedCount','lastCommand']));
            $item['states']['status']['partial']=($r['quality']??'')==='partial_feedback';
            $item['presentationType122']=$r['type'];
        }unset($item);
        return $items;
    }

}
