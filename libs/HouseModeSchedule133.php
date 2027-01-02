<?php
declare(strict_types=1);

/** Pure schedule and override policy. No device I/O. */
final class IAHHouseModeSchedule133
{
    public const DEFAULTS = [
        'AutoModeEnabled'=>false,'AutoDayStart'=>'05:00','AutoNightStart'=>'22:00',
        'AutoSunriseID'=>0,'AutoSunsetID'=>0,'AutoLuxID'=>0,
        'AutoLuxDay'=>100,'AutoLuxNight'=>50,'AutoLuxDelay'=>5,'AutoLuxMaxAge'=>30,
        'AutoManualMinutes'=>0
    ];

    private static function minute(string $value): ?int
    {
        if(!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/D',$value,$m))return null;
        return (int)$m[1]*60+(int)$m[2];
    }

    private static function solar(array $v,DateTimeImmutable $now): ?int
    {
        if(empty($v['available'])||empty($v['updated'])||!is_int($v['value']??null)||$v['value']<=0)return null;
        $date=$now->setTimestamp($v['value']);
        return $date->format('Y-m-d')===$now->format('Y-m-d')?self::minute($date->format('H:i')):null;
    }

    public static function evaluate(array $cfg,array $inputs,DateTimeImmutable $now,array $state): array
    {
        $cfg+=self::DEFAULTS;
        $r=['desired'=>null,'reason'=>'','dayFrom'=>null,'nightFrom'=>null,'lux'=>null,'state'=>$state];
        $day=self::minute($cfg['AutoDayStart']);$night=self::minute($cfg['AutoNightStart']);
        if($day===null||$night===null||$day>=$night){$r['reason']='Ungültige Uhrzeiten: Tagbeginn muss vor Nachtbeginn liegen (HH:MM).';return $r;}
        foreach(['AutoSunriseID'=>'sunrise','AutoSunsetID'=>'sunset'] as $key=>$name){
            if($cfg[$key]===0)continue;
            $t=self::solar($inputs[$name]??[],$now);
            if($t===null){$r['reason']='Sonnenzeit fehlt oder ist nicht vom heutigen Tag: '.$name;return $r;}
            if($name==='sunrise')$day=max($day,$t);else $night=min($night,$t);
        }
        $r['dayFrom']=sprintf('%02d:%02d',intdiv($day,60),$day%60);
        $r['nightFrom']=sprintf('%02d:%02d',intdiv($night,60),$night%60);
        if($day>=$night){$r['reason']='Sonnenzeiten ergeben kein Tagesfenster; keine automatische Aktion.';return $r;}
        $m=self::minute($now->format('H:i'));$at=$now->getTimestamp();
        if($m<$day||$m>=$night){
            unset($state['luxCandidate'],$state['luxSince']);
            $state['luxMode']='night';$r['desired']='night';$r['reason']='Außerhalb des Tagesfensters.';$r['state']=$state;return $r;
        }
        if($cfg['AutoLuxID']===0){$r['desired']='day';$r['reason']='Innerhalb des Tagesfensters.';return $r;}
        $hi=$cfg['AutoLuxDay'];$lo=$cfg['AutoLuxNight'];$delay=$cfg['AutoLuxDelay'];$maxAge=$cfg['AutoLuxMaxAge'];
        if($lo<0||$hi<=$lo||$delay<0||$delay>60||$maxAge<0||$maxAge>1440){$r['reason']='Ungültige Lux-Grenzen, Verzögerung oder Gültigkeit.';return $r;}
        $v=$inputs['lux']??[];$lux=$v['value']??null;$updated=(int)($v['updated']??0);
        if(empty($v['available'])||(!is_int($lux)&&!is_float($lux))||!is_finite((float)$lux)||$lux<0||$updated<=0||$updated>$at+5||($maxAge>0&&$at-$updated>$maxAge*60)){
            unset($state['luxCandidate'],$state['luxSince']);$r['state']=$state;
            $r['reason']='Außenhelligkeit fehlt, ist ungültig oder zu alt.';return $r;
        }
        $r['lux']=$lux;
        $previous=$state['luxMode']??null;
        $candidate=$lux>=$hi?'day':($lux<=$lo?'night':$previous);
        if($candidate===null){$r['reason']='Lux im Hysteresebereich; noch kein eindeutiger Wert.';return $r;}
        if($candidate!==$previous){
            if(($state['luxCandidate']??null)!==$candidate||($state['luxSince']??0)>$at){
                $state['luxCandidate']=$candidate;$state['luxSince']=$at;
            }
            if($at-$state['luxSince']<$delay*60){
                $r['desired']=$previous;$r['reason']='Lux-Grenze muss stabil bleiben.';$r['state']=$state;return $r;
            }
        }
        $state['luxMode']=$candidate;unset($state['luxCandidate'],$state['luxSince']);
        $r['state']=$state;$r['desired']=$candidate;$r['reason']='Tagesfenster und Lux-Hysterese.';return $r;
    }

    public static function hold(array $state,int $now,int $minutes): array
    {
        $state['manualAt']=$now;$state['manualUntil']=$minutes>0?$now+$minutes*60:0;
        $state['manualPhase']=$state['phase']??null;
        unset($state['attempted']);
        return $state;
    }

    /** At most one attempt per effective phase; an external/manual change holds the override. */
    public static function decide(array $state,?string $desired,?string $observed,int $now,bool $allowed): array
    {
        $out=['state'=>$state,'action'=>null,'reason'=>''];
        if(!$allowed){$out['reason']='Automatik oder KNX-Schreibfreigabe gesperrt.';return $out;}
        if($desired===null){$out['reason']='Kein eindeutiges Automatikziel.';return $out;}
        if(($state['phase']??null)!==$desired){$state['phase']=$desired;unset($state['attempted']);}
        if(isset($state['manualAt'])){
            $until=(int)($state['manualUntil']??0);
            if(($state['manualPhase']??null)===null)$state['manualPhase']=$desired;
            $hold=$until>0?$now<$until:$state['manualPhase']===$desired;
            if($hold){$out['state']=$state;$out['reason']='Manuelle Sperre aktiv.';return $out;}
            unset($state['manualAt'],$state['manualUntil'],$state['manualPhase'],$state['attempted']);
        }
        $out['state']=$state;
        if(!in_array($observed,['day','night'],true)){$out['reason']='KNX-Status noch nicht stabil.';return $out;}
        if($observed===$desired){$out['reason']='Sollzustand bereits erreicht.';return $out;}
        if(!empty($state['attempted'])){$out['reason']='Bereits angefordert; kein zyklisches Wiederholen.';return $out;}
        $state['attempted']=true;$out['state']=$state;$out['action']=$desired;$out['reason']='Automatischer Moduswechsel erforderlich.';return $out;
    }
}
