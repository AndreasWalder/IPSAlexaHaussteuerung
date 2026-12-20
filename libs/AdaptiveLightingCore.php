<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';

final class IAHAdaptiveLightingCore
{
    public static function minute(string $time): ?int
    {
        if (!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/D',$time,$m)) return null;
        return (int)$m[1]*60+(int)$m[2];
    }

    public static function evaluate(array $rows, callable $read, int $now, array $previous): array
    {
        $items=[]; $next=[];
        $minute=(int)date('G',$now)*60+(int)date('i',$now);
        foreach ($rows as $ref=>$row) {
            if ($row['kind']!=='light') continue;
            $r=$row['effective'];
            $start=self::minute((string)($r['dayStart']??'05:00'));
            $end=self::minute((string)($r['nightStart']??'22:00'));
            $period=$start!==null && $end!==null && $start!==$end
                ? (($start<$end ? $minute >= $start && $minute < $end : $minute >= $start || $minute < $end) ? 'day':'night') : 'unknown';
            $motionRef=(string)($r['motionRef']??'');
            $sensor=$rows[$motionRef]??null;
            $motion=$sensor && $sensor['kind']==='motion' ? $read((int)$sensor['ids']['motion']) : ['available'=>false];
            $luxRef=(string)($r['luxRef']??'');
            $luxSensor=$rows[$luxRef]??null;
            $lux=$luxSensor && $luxSensor['kind']==='lux' ? $read((int)$luxSensor['ids']['lux']) : ['available'=>false];
            $status=$read((int)($row['ids']['status']??0));
            $hold=max(5,min(3600,(int)($r['holdSeconds']??120)));
            $last=(int)($previous[$ref]['lastMotion']??0);
            if (($motion['available']??false) && $motion['value']===true) $last=$now;
            $next[$ref]=['lastMotion'=>$last];
            $allowed=$period!=='unknown' && (bool)($r[$period.'Allowed']??false);
            $brightness=max(0,min(100,(int)($r[$period.'Brightness']??($period==='night'?15:70))));
            $color=(string)($r[$period.'Color']??'');
            $pool=array_values(array_filter(array_map('trim',explode(',',(string)($r[$period.'Scenes']??'')))));
            $slot=max(15,min(240,(int)($r['sceneMinutes']??60)));
            $scene=$pool ? $pool[(int)(floor($now/($slot*60))%count($pool))] : '';
            $action='unknown'; $reason='Unvollstaendige Daten';
            if (empty($r['enabled'])) {$action='disabled';$reason='Noch nicht freigegeben';}
            elseif ($period==='unknown') {$reason='Ungueltige Zeitgrenzen';}
            elseif (!$allowed) {$action='blocked';$reason='Zeitprofil sperrt Automatik';}
            elseif (!($motion['available']??false) || !is_bool($motion['value'])) {$reason='Keine eindeutige Bewegungsrueckmeldung';}
            elseif (!($status['available']??false)) {$reason='Kein lesbarer Lichtstatus';}
            elseif (!empty($r['luxLimit']) && (!($lux['available']??false) || !is_numeric($lux['value']))) {$reason='Luxgrenze ohne lesbaren Sensor';}
            elseif (!empty($r['luxLimit']) && $lux['value']>(float)$r['luxLimit']) {$action='blocked';$reason='Ausreichend Tageslicht';}
            elseif ($motion['value'] || ($last>0 && $now-$last<$hold)) {
                $action=($status['value']===true || $status['value']>0)?'keep':'would_on';
                $reason='Bewegung/Nachlauf; nur Vorschlag, manueller Vorrang nicht nachweisbar';
            } else {
                // A manual or legacy script activation must never be treated as ours.
                $action='observe';$reason='Keine Bewegung; Ausschalten erst nach Nachweis einer Automatik-Sitzung';
            }
            $items[]=['ref'=>$ref,'room'=>$row['room'],'title'=>$row['title'],'period'=>$period,'proposal'=>$action,
                'reason'=>$reason,'brightness'=>$brightness,'color'=>$color,'scene'=>$scene,'motion'=>$motion,'lux'=>$lux,'status'=>$status];
        }
        return ['items'=>$items,'memory'=>$next,'deviceActions'=>0];
    }
}
