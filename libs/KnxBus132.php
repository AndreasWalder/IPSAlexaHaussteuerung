<?php
declare(strict_types=1);
require_once __DIR__.'/HomeDiagnosticsCore.php';

/** Bounded, passive counters of logger group-telegram rows, independent of
 * catalogue scope. Never reads the KNX bus; never sends actions. */
final class IAHKnxBus132
{
    static function pa(mixed $v):string
    {
        if(!is_string($v)||!preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{1,3})$/D',trim($v),$m))return 'unbekannt';
        return (int)$m[1]<=15&&(int)$m[2]<=15&&(int)$m[3]<=255?implode('.',[(int)$m[1],(int)$m[2],(int)$m[3]]):'unbekannt';
    }
    static function row(array $raw):?array
    {
        if(($raw['type']??'')==='system')return null;
        $ga=IAHHomeDiagnosticsCore::canonicalGA($raw['ga']??null);
        if($ga===null||!is_numeric($raw['unix']??null))return null;
        $r=IAHHomeDiagnosticsCore::telegram($raw,[$ga]);
        if(!$r)return null;
        $r['pa']=self::pa($r['pa']??null);
        return $r;
    }
    static function increment(array &$map,string $key,int $limit):bool
    {
        if(!isset($map[$key])&&count($map)>=$limit)return false;
        $map[$key]=($map[$key]??0)+1;return true;
    }
    static function observe(array $s,array $rows,int $now,bool $gap,bool $active,int $pending,int $unclassified=0):array
    {
        $s+=['startedAt'=>$now,'lastScan'=>0,'lastGapAt'=>0,'hours'=>[],'history'=>[],'cycles'=>[],'unclassified'=>0];
        $hour=intdiv($now,3600);$oldest=$hour-23;$last=(int)$s['lastScan'];
        if($last&&($now<$last||$now-$last>180))$gap=true;
        if(!$active||$pending>512*1024)$gap=true;
        // A missing interval is not a measured zero. First partial hour never
        // qualifies for before/after comparison.
        $from=$last>0&&$last<=$now?max($hour-167,intdiv($last,3600)):$hour;
        for($h=$from;$h<=$hour;$h++){
            $s['history'][$h]??=['count'=>0,'gap'=>false];
            if($gap||!$last&&$h===$hour)$s['history'][$h]['gap']=true;
        }
        foreach($rows as $r){
            $ts=(int)($r['time']??0);
            if($ts<$now-24*3600||$ts>$now+10)continue;
            $h=intdiv($ts,3600);if($h<$oldest||$h>$hour)continue;
            $pa=self::pa($r['pa']??null);$ga=IAHHomeDiagnosticsCore::canonicalGA($r['ga']??null);
            if($ga===null)continue;$pair=$pa.'|'.$ga;
            $s['history'][$h]??=['count'=>0,'gap'=>true];$s['history'][$h]['count']++;
            $s['hours'][$h]??=['total'=>0,'pa'=>[],'ga'=>[],'pairs'=>[],'dropped'=>0];
            $b=&$s['hours'][$h];$b['total']++;
            $ok=self::increment($b['pa'],$pa,512);
            $ok=self::increment($b['ga'],$ga,1200)&&$ok;
            $ok=self::increment($b['pairs'],$pair,1600)&&$ok;
            if(!$ok)$b['dropped']++;
            unset($b);
            if($pa==='unbekannt'||!in_array($r['apci']??null,['write','response'],true)||!isset($r['payload'])||!is_scalar($r['payload']))continue;
            // Keep only a fingerprint for detecting repeated unchanged payloads.
            $finger=hash('sha256',(string)$r['apci'].'|'.(string)$r['payload']);
            $c=$s['cycles'][$pair]??null;
            if(!$c&&count($s['cycles'])>=1800)continue;
            if($c&&$ts<=$c['at'])continue; // second precision, no invented intervals
            $delta=$c?$ts-$c['at']:0;$same=$c&&$c['finger']===$finger;
            $regular=$same&&$delta>0&&$delta<=3600&&(!$c['interval']||abs($delta-$c['interval'])<=max(2,$c['interval']*0.15));
            $s['cycles'][$pair]=['at'=>$ts,'finger'=>$finger,'interval'=>$regular?$delta:0,'run'=>$regular?$c['run']+1:1];
        }
        foreach($s['hours'] as $h=>$v)if($h<$oldest||$h>$hour)unset($s['hours'][$h]);
        foreach($s['history'] as $h=>$v)if($h<$hour-167||$h>$hour)unset($s['history'][$h]);
        foreach($s['cycles'] as $k=>$v)if($v['at']<$now-3600)unset($s['cycles'][$k]);
        $s['lastScan']=$now;$s['lastGapAt']=$gap?$now:$s['lastGapAt'];$s['pending']=$pending;$s['active']=$active;
        $s['unclassified']+=$unclassified;
        return $s;
    }
    static function pack(array $state):string
    {
        $raw=json_encode($state,JSON_THROW_ON_ERROR);
        // Keep the entire cursor and its counters in one atomic attribute.
        if(function_exists('gzcompress'))return 'z:'.base64_encode(gzcompress($raw,1));
        return 'j:'.$raw;
    }
    static function unpack(mixed $value):array
    {
        if(!is_string($value)||strlen($value)>4*1024*1024)return [];
        if(str_starts_with($value,'z:')&&function_exists('gzuncompress')){
            $compressed=base64_decode(substr($value,2),true);
            $raw=$compressed===false?false:@gzuncompress($compressed,5*1024*1024);
        }elseif(str_starts_with($value,'j:'))$raw=substr($value,2);
        else return [];
        return is_string($raw)?(json_decode($raw,true)?:[]):[];
    }
    /** Optional, private local ETS-derived names file. No topology or map is
     * needed for counts; only enrich names, never determine write permission. */
    static function names(string $encoded):array
    {
        $empty=['state'=>'not_configured','participants'=>[],'groups'=>[]];
        if($encoded==='')return $empty;
        if(strlen($encoded)>1024*1024)return array_replace($empty,['state'=>'too_large']);
        $raw=base64_decode(trim($encoded),true);
        $d=is_string($raw)?json_decode($raw,true):null;
        if(!is_array($d)||($d['schema']??'')!=='knx-names132'||!is_array($d['participants']??null)||!is_array($d['groups']??null))
            return array_replace($empty,['state'=>'invalid']);
        $p=[];$g=[];
        foreach(array_slice($d['participants'],0,1024,true) as $key=>$name)if(self::pa($key)===$key&&is_string($name)&&strlen($name)<=240)$p[$key]=$name;
        foreach(array_slice($d['groups'],0,4096,true) as $key=>$name)if(IAHHomeDiagnosticsCore::canonicalGA($key)===$key&&is_string($name)&&strlen($name)<=240)$g[$key]=$name;
        return ['state'=>'imported','participants'=>$p,'groups'=>$g];
    }
    static function completeWindow(array $history,int $end):?int
    {
        $n=0;for($h=$end-24;$h<$end;$h++){
            if(!isset($history[$h])||!empty($history[$h]['gap']))return null;
            $n+=$history[$h]['count'];
        }return $n;
    }
    static function report(array $s,int $now,array $names=[],array $baseline=[]):array
    {
        $hour=intdiv($now,3600);$pa=[];$ga=[];$pairs=[];$total=0;$dropped=0;
        foreach($s['hours']??[] as $h=>$b){
            if($h<$hour-23||$h>$hour)continue;
            $total+=$b['total'];$dropped+=$b['dropped'];
            foreach(['pa','ga','pairs'] as $key)foreach($b[$key] as $k=>$n){if($key==='pa')$pa[$k]=($pa[$k]??0)+$n;elseif($key==='ga')$ga[$k]=($ga[$k]??0)+$n;else $pairs[$k]=($pairs[$k]??0)+$n;}
        }
        arsort($pa,SORT_NUMERIC);arsort($ga,SORT_NUMERIC);arsort($pairs,SORT_NUMERIC);
        $sources=[];$groups=[];$routes=[];$cycles=[];$lastHour=$s['hours'][$hour-1]??[];$lastHourComplete=isset($s['history'][$hour-1])&&empty($s['history'][$hour-1]['gap']);
        // Report bounded lists. Total still includes unlisted keys and rows.
        foreach(array_slice($pa,0,512,true) as $id=>$n)$sources[]=['pa'=>$id,'name'=>$names['participants'][$id]??'Nicht benannt','count'=>$n,'lastHour'=>$lastHourComplete?($lastHour['pa'][$id]??0):'—','share'=>$total?round(100*$n/$total,2):0];
        foreach(array_slice($ga,0,1200,true) as $id=>$n)$groups[]=['ga'=>$id,'name'=>$names['groups'][$id]??'Nicht benannt','count'=>$n,'lastHour'=>$lastHourComplete?($lastHour['ga'][$id]??0):'—','share'=>$total?round(100*$n/$total,2):0];
        foreach(array_slice($pairs,0,200,true) as $k=>$n){
            [$src,$dest]=explode('|',$k,2);$routes[]=['pa'=>$src,'ga'=>$dest,'name'=>$names['groups'][$dest]??'Nicht benannt','count'=>$n,'note'=>'Sendeintervall und Wertänderung prüfen, wenn fachlich zulässig'];
        }
        foreach($s['cycles']??[] as $k=>$c)if($c['run']>=4&&$c['interval']>0&&$now-$c['at']<=max(60,3*$c['interval'])){
            [$src,$dest]=explode('|',$k,2);$cycles[]=['pa'=>$src,'ga'=>$dest,'name'=>$names['groups'][$dest]??'Nicht benannt','interval'=>$c['interval'],'run'=>$c['run'],'count'=>$pairs[$k]??0,'perDayProjection'=>round(24*3600/$c['interval']), 'note'=>'Unveränderter Wert in regelmäßiger Folge. Zyklisches Senden prüfen; Schutzfunktionen unverändert lassen.'];
        }
        usort($cycles,static fn($a,$b)=>$a['interval']<=>$b['interval']);
        $hist=[];foreach($s['history']??[] as $h=>$b)$hist[]=['hour'=>$h*3600,'count'=>$b['count'],'complete'=>$h<$hour&&empty($b['gap'])];
        usort($hist,static fn($a,$b)=>$a['hour']<=>$b['hour']);
        $current=self::completeWindow($s['history']??[],$hour);$previous=self::completeWindow($s['history']??[],$hour-24);
        $ref=$baseline['count']??null;
        $history=$s['history']??[];$matched=0;$matchedCurrent=0;$matchedPrevious=0;
        for($h=$hour-24;$h<$hour;$h++)if(isset($history[$h],$history[$h-24])&&empty($history[$h]['gap'])&&empty($history[$h-24]['gap'])){
            $matched++;$matchedCurrent+=$history[$h]['count'];$matchedPrevious+=$history[$h-24]['count'];
        }
        // Compare only windows with 24 completed, gap-free observation hours.
        $comparison=['current24Complete'=>$current,'previous24Complete'=>$previous,'changePct'=>$current!==null&&$previous>0?round(100*($current-$previous)/$previous,1):null,
            'matchedHours'=>$matched,'matchedCurrent'=>$matchedCurrent,'matchedPrevious'=>$matchedPrevious,'matchedChangePct'=>$matched&&$matchedPrevious>0?round(100*($matchedCurrent-$matchedPrevious)/$matchedPrevious,1):null,
            'baseline'=>$baseline,'baselineChangePct'=>$current!==null&&$ref>0?round(100*($current-$ref)/$ref,1):null];
        return ['schema'=>'knx-bus132','deviceActions'=>0,'at'=>$s['lastScan']??0,'startedAt'=>$s['startedAt']??0,'lastGapAt'=>$s['lastGapAt']??0,'loggerActive'=>$s['active']??false,'pendingBytes'=>$s['pending']??0,
            'total'=>$total,'unclassifiedSinceStart'=>$s['unclassified']??0,'droppedRankRows'=>$dropped,'namesState'=>$names['state']??'not_configured','hourly'=>$hist,
            'participants'=>$sources,'groups'=>$groups,'routes'=>$routes,'cycles'=>array_slice($cycles,0,100),'comparison'=>$comparison,
            'note'=>'Alle gültigen Gruppen-Telegrammzeilen des gewählten Loggers, ohne RoomsCatalog-Filter; 24 Stundenblöcke einschließlich aktueller Teilstunde. Keine gemessene physische Busauslastung in Prozent. Lücken, Loggerfilter und unbekannte Absender begrenzen die Aussage. Ranglisten sind begrenzt.'];
    }
}
