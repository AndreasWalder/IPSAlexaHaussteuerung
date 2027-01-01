<?php
declare(strict_types=1);
require_once __DIR__.'/LightingMigration106.php';
require_once __DIR__.'/LightingPriority.php';

/** Exact independent ETS power feedback, never the switch telegram or derived group GA.
 * Six eibDUO outputs are identified as Hue; the front row and separate strip are
 * included conservatively in the power envelope for a room-wide OFF decision. */
final class IAHLivingRoomHue124
{
    public const GROUP=57*1000+815;
    public const NATIVE=55*1000+957;
    public const STRIP_GROUP=10*1000+993;
    public const STRIP_NATIVE=18*1000+318;
    public const STRIP=16*1000+292;
    public const FRONT=55*1000+702;
    public const PRIORITY=31*1000+106;
    public const CEILING_OUTPUT=23*1000+381;
    public const SOURCES=[
        self::FRONT=>['1/4/42','EG Wohnzimmer vorne Deckenlicht Aktor Status','Vorne (DPT2)','1.1.7'],
        13*1000+727=>['1/4/78','EG Wohnzimmer Keyboard A Status','Couch/Keyboard A','1.1.62 A'],
        36*1000+213=>['1/4/37','EG Wohnzimmer Links Deckenlicht Status','Links','1.1.62 B'],
        23*1000+380=>['1/4/38','EG Wohnzimmer Mitte Links Deckenlicht Status','Mitte links','1.1.62 C'],
        24*1000+251=>['1/4/79','EG Wohnzimmer Keyboard D Status','Couch/Keyboard D','1.1.62 D'],
        56*1000+851=>['1/4/39','EG Wohnzimmer Rechts Deckenlicht Status','Rechts','1.1.62 E'],
        38*1000+930=>['1/4/40','EG Wohnzimmer Mitte Rechts Deckenlicht Status','Mitte rechts','1.1.62 F'],
        self::STRIP=>['1/4/72','EG Wohnzimmer LED Schlange Versorgung Status','LED-Schlange','1.1.60 F'],
    ];

    /** Verify the current PROD ceiling group and separate strip without changing the catalog. */
    public static function catalogVerified(array $rows):bool
    {
        $ceiling=[];$strip=[];
        foreach($rows as $r){
            if(($r['kind']??'')!=='light'||($r['room']??'')!=='wohnzimmer')continue;
            if(($r['ids']['status']??0)===self::CEILING_OUTPUT)$ceiling[]=$r;
            if(($r['ids']['status']??0)===self::STRIP)$strip[]=$r;
        }
        if(count($ceiling)!==1||count($strip)!==1)return false;
        $r=$ceiling[0];$rule=$r['rule']??[];
        if(($r['title']??'')!=='Wohnzimmer Deckenlicht alle'||($rule['statusOutputId']??0)!==self::CEILING_OUTPUT||
            ($rule['statusPublishGA']??'')!=='1/4/64'||($rule['statusMode']??'')!=='all_on')return false;
        try{$ids=IAHLightingCatalog::statusSourceIds($rule);}catch(Throwable $e){return false;}
        $expected=array_keys(self::SOURCES);array_pop($expected);sort($expected);sort($ids);
        return $ids===$expected&&($strip[0]['title']??'')==='Wohnzimmer LED Schlange Versorgung';
    }

    public static function sourceVerified(int $id,array $p):bool
    {
        try{
            if($id===self::FRONT)return IAHLightingPriority::valid($id,self::PRIORITY,$p[0])&&IPS_GetName(IPS_GetParent($id))===$p[1];
            return IAHLightingMigration103::checkSource($id,$p[0],$p[1])&&(IPS_GetObject($id)['ObjectIdent']??'')==='Value';
        }catch(Throwable $e){return false;}
    }

    public static function nativeVerified(bool $strip=false):bool
    {
        $instance=$strip?self::STRIP_GROUP:self::GROUP;$id=$strip?self::STRIP_NATIVE:self::NATIVE;
        $name=$strip?'Wohnzimmer Schlange Grouped Light':'Wohnzimmer Grouped_light';
        $resource=$strip?['fe2b426f-8b53-4c1e-8904-92e8ee6449c7','bb963ac3-c2ed-45ee-8ef2-b39dcd76237c']:['d17becbf-7c1d-4398-8748-bb31b71b1731','435a123a-9344-4049-bcdd-b553bde05698'];
        try{
            if(!IPS_InstanceExists($instance)||IPS_GetName($instance)!==$name||
                strcasecmp((string)(IPS_GetInstance($instance)['ModuleInfo']['ModuleID']??''),'{6324AC4A-330C-4CB2-9281-12EECB450024}')!==0||
                !IPS_VariableExists($id)||IPS_GetParent($id)!==$instance||(IPS_GetObject($id)['ObjectIdent']??'')!=='on'||
                (IPS_GetVariable($id)['VariableType']??-1)!==0)return false;
            $config=json_decode((string)IPS_GetConfiguration($instance),true)?:[];
            return [$config['ResourceID']??'', $config['RoomZoneID']??'']===$resource;
        }catch(Throwable $e){return false;}
    }

    private static function known(array $v,int $now):?bool
    {
        return !empty($v['available'])&&is_bool($v['value']??null)&&($v['updated']??0)>0&&$v['updated']<=$now?$v['value']:null;
    }

    public static function power(array $sources):array
    {
        $total=count($sources);$known=count(array_filter($sources,static fn($r)=>is_bool($r['value']??null)));
        $on=count(array_filter($sources,static fn($r)=>($r['value']??null)===true));
        $complete=$total>0&&$known===$total;
        $any=$on>0?true:($complete?false:null);
        $all=$known-$on>0?false:($complete?true:null);
        $text=$on.'/'.$total.' Versorgung EIN'.($known<$total?' · '.($total-$known).' unbekannt':'');
        return ['known'=>$known,'on'=>$on,'total'=>$total,'complete'=>$complete,'anyOn'=>$any,'allOn'=>$all,
            'allOff'=>$complete&&$on===0,'state'=>$text,'latestChange'=>max(array_merge([0],array_column($sources,'changed')))];
    }

    /** Logical group status. A fresh Hue native value cannot be confused with supply.
     * Never infer individual powered channels from an aggregate on bit. */
    public static function logical(array $power,array $native,int $now,bool $verified):array
    {
        $n=self::known($native,$now);
        $base=['type'=>'Gruppe','available'=>false,'value'=>null,'quality'=>'unknown','state'=>'Unbekannt','complete'=>false,
            'power'=>$power,'nativeValue'=>$n,'nativeUpdated'=>$native['updated']??0];
        if(!$verified)return $base+['reason'=>'Hue-Gruppenidentität oder PROD-Zuordnung abweichend'];
        if(!empty($power['allOff']))return array_replace($base,['available'=>true,'value'=>false,'quality'=>'knx_power_off',
            'state'=>'AUS (KNX-Versorgung AUS)','reason'=>$power['state'].' · native Altwerte sind kein Leuchtzustand','complete'=>true]);
        if(!$power['complete'])return $base+['reason'=>$power['state'].' · Versorgung nicht vollständig bekannt'];
        // Same-second updates are not evidence of order after a relay transition.
        if($n===null||($native['updated']??0)<=$power['latestChange']||$now-($native['updated']??0)>300){
            $base['quality']=$n===null?'unknown':'stale_feedback';
            $base['state']=$n===null?'Unbekannt':'Zuletzt '.($n?'EIN':'AUS').' (Hue nicht aktuell)';
            if($n!==null)$base['lastValue']=$n;
            return $base+['reason'=>$power['state'].' · nach Versorgungsänderung neue Hue-Rückmeldung abwarten'];
        }
        return array_replace($base,['available'=>true,'value'=>$n,'quality'=>'cached_feedback','updated'=>$native['updated'],
            'state'=>($n?'EIN':'AUS').' (Hue-Gruppe)','reason'=>$power['state'].' · native Gruppenmeldung, keine Einzellichtbestätigung','complete'=>true]);
    }

    public static function collect(array $rows,callable $read,int $now,?callable $sourceCheck=null,?callable $nativeCheck=null):array
    {
        $sourceCheck??=[self::class,'sourceVerified'];$nativeCheck??=[self::class,'nativeVerified'];
        $verified=self::catalogVerified($rows);$sources=[];
        set_error_handler(static function($level,$message){throw new RuntimeException($message);},E_WARNING|E_USER_WARNING);
        try{
            foreach(self::SOURCES as $id=>$p){
                $ok=false;$v=[];
                try{$ok=$verified&&$sourceCheck($id,$p);if($ok)$v=$read($id);}catch(Throwable $e){$ok=false;}
                $value=$ok?self::known($v,$now):null;
                $priority=null;
                if($ok&&$id===self::FRONT){
                    $pv=$read(self::PRIORITY);$priority=self::known($pv,$now);
                    if($priority===null||$value===null||abs((int)$v['updated']-(int)$pv['updated'])>2)$value=null;
                }
                $updated=$value===null?0:(int)$v['updated'];
                $changed=$value===null?0:(int)($v['changed']??0);
                if(!$changed||$changed>$updated)$changed=$updated;
                $sources[$id]=['id'=>$id,'ga'=>$p[0],'name'=>$p[2],'actor'=>$p[3],'verified'=>$ok,'value'=>$value,
                    'state'=>$value===null?'Unbekannt':($value?'EIN':'AUS'),'updated'=>$updated,'changed'=>$changed,'priority'=>$priority];
            }
            $ceiling=$sources;unset($ceiling[self::STRIP]);
            $cp=self::power($ceiling);$all=self::power($sources);$sp=self::power([$sources[self::STRIP]]);
            $mainOK=$verified&&$nativeCheck(false);$stripOK=$verified&&$nativeCheck(true);
            $main=self::logical($all,$mainOK?$read(self::NATIVE):[],$now,$mainOK);
            $main['sources']=array_values($sources);
            $strip=self::logical($sp,$stripOK?$read(self::STRIP_NATIVE):[],$now,$stripOK);
            return ['catalogVerified'=>$verified,'sources'=>$sources,'ceiling'=>$cp,'power'=>$all,'hue'=>$main,'strip'=>$strip,'combined'=>self::combined($main,$strip),
                'deviceActions'=>0];
        }catch(Throwable $e){return ['catalogVerified'=>false,'sources'=>$sources,'ceiling'=>self::power([]),'power'=>self::power([]),
            'hue'=>self::logical(self::power([]),[],$now,false),'strip'=>self::logical(self::power([]),[],$now,false),'combined'=>self::combined([],[]),'deviceActions'=>0];}
        finally{restore_error_handler();}
    }

    /** Any known luminous group ON is enough; both groups must be OFF for combined OFF. */
    public static function combined(array $main,array $strip):array
    {
        $v=[$main['value']??null,$strip['value']??null];
        $on=in_array(true,$v,true)?true:($v===[false,false]?false:null);
        return ['value'=>$on,'available'=>$on!==null,'state'=>$on===null?'Unbekannt':($on?'EIN':'AUS'),
            'reason'=>'Hue-Gruppenstatus Wohnzimmer und separate LED-Schlange; keine Einzellichtbestätigung'];
    }

    /** Diagnostic snapshots retain original KNX data, but do not label it as Hue ON. */
    public static function diagnosticItems(array $items,array $snapshot):array
    {
        foreach($items as &$item){
            if(($item['room']??'')!=='wohnzimmer')continue;
            $id=(int)($item['ids']['status']??0);
            $state=$id===self::STRIP?($snapshot['strip']??null):self::branch($snapshot,$id);
            if($state===null)continue;
            $item['states']['knxSupply124']=$item['states']['status']??[];
            $item['states']['status']=$state;
            $item['presentationType124']=$id===self::STRIP?'Hue-Gruppe':'Hue-Versorgung';
        }unset($item);
        return $items;
    }

    /** Only the six explicitly named Hue supply branches must not be counted as
     * known ON merely because their KNX relay is ON. */
    public static function branch(array $snapshot,int $id):?array
    {
        if($id===self::FRONT||$id===self::STRIP||!isset($snapshot['sources'][$id]))return null;
        $s=$snapshot['sources'][$id];
        if($s['value']===false)return ['available'=>true,'value'=>false,'quality'=>'knx_power_off','updated'=>$s['updated'],'reason'=>'KNX-Versorgung AUS'];
        return ['available'=>false,'quality'=>'unknown','reason'=>$s['value']===true?'KNX-Versorgung EIN; Hue-Einzellichtstatus nicht vorhanden':'KNX-Versorgung unbekannt'];
    }
}
