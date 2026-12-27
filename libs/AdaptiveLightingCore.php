<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';
require_once __DIR__.'/HuePowerTopology.php';

final class IAHAdaptiveLightingCore
{
    public static function minute(string $time): ?int
    {
        if (!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/D',$time,$m)) return null;
        return (int)$m[1]*60+(int)$m[2];
    }

    public static function power(array $row,array $status): ?bool
    {
        if (!IAHLightingCatalog::initialized($status)||in_array($status['quality']??'',['command_estimate','value_estimate'],true)||!empty($status['partial'])) return null;
        if(($status['quality']??'')==='derived_feedback') return is_bool($status['value']??null)?$status['value']:null;
        $value=$status['value'];
        $mapping=$row['stateMapping']??[];
        if (array_key_exists('on',$mapping)&&array_key_exists('off',$mapping)) {
            if ($value===$mapping['on']) return true;
            if ($value===$mapping['off']) return false;
            if (!is_bool($value)&&is_numeric($value)) {
                if (is_numeric($mapping['on'])&&(float)$value===(float)$mapping['on']) return true;
                if (is_numeric($mapping['off'])&&(float)$value===(float)$mapping['off']) return false;
            }
            if ($row['group']!=='dimmers') return null;
        }
        if (is_bool($value)) return $value;
        if ($row['group']==='dimmers'&&is_numeric($value)&&(float)$value>=0) return (float)$value>0;
        return null;
    }

    public static function evaluate(array $rows, callable $read, int $now, array $previous): array
    {
        $items=[]; $next=[];
        $supplies=IAHHuePowerTopology::describe($rows);
        $minute=(int)date('G',$now)*60+(int)date('i',$now);
        foreach ($rows as $ref=>$row) {
            if ($row['kind']!=='light') continue;
            $r=$row['effective'];
            $primary=IAHLightingCatalog::groupTarget($rows,$ref);
            if($primary!==null) {
                $items[]=['ref'=>$ref,'room'=>$row['room'],'roomLabel'=>$row['roomLabel']??$row['room'],'title'=>$row['title'],
                    'period'=>'linked','proposal'=>'linked','reason'=>'Gemeinsame Regel bei '.$rows[$primary]['title'],'groupRef'=>$primary,
                    'brightness'=>null,'color'=>'','scene'=>''];
                continue;
            }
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
            $status=IAHLightingCatalog::status($row,$read);
            $power=self::power($row,$status);
            $hue=isset($supplies[$ref])?IAHHuePowerTopology::observe($supplies[$ref],$read,$now):null;
            if($hue!==null) $power=isset($status['mode'])?null:$hue['power'];
            $hold=max(5,min(3600,(int)($r['holdSeconds']??120)));
            $last=(int)($previous[$ref]['lastMotion']??0);
            if (IAHLightingCatalog::initialized($motion) && $motion['value']===true) $last=$now;
            $next[$ref]=['lastMotion'=>$last];
            $allowed=$period!=='unknown' && (bool)($r[$period.'Allowed']??false);
            $brightness=max(0,min(100,(int)($r[$period.'Brightness']??($period==='night'?15:70))));
            $color=(string)($r[$period.'Color']??'');
            $pool=array_values(array_filter(array_map('trim',explode(',',(string)($r[$period.'Scenes']??'')))));
            $slot=max(15,min(240,(int)($r['sceneMinutes']??60)));
            $scene=$pool ? $pool[(int)(floor($now/($slot*60))%count($pool))] : '';
            $action='unknown'; $reason='Unvollstaendige Daten';
            if (!empty($row['rule']['groupRef'])) {$action='unknown';$reason='Lichtgruppenzuordnung ungueltig; neu pruefen';}
            elseif (!empty($row['rule']['statusOnly'])) {$action='observe';$reason='Nur Statusgruppe; keine Automatikaktion';}
            elseif (empty($r['enabled'])) {$action='disabled';$reason='Noch nicht freigegeben';}
            elseif ($hue!==null&&(!$hue['valid']||!empty($hue['legacyMappings']))) {$reason='Hue-Stromversorgung oder vorhandene Katalogzuordnung prüfen';}
            elseif ($period==='unknown') {$reason='Ungueltige Zeitgrenzen';}
            elseif (!$allowed) {$action='blocked';$reason='Zeitprofil sperrt Automatik';}
            elseif (!IAHLightingCatalog::initialized($motion) || !is_bool($motion['value'])) {$reason='Keine eindeutige Bewegungsrueckmeldung';}
            elseif ($power===null) {$reason=(string)($status['reason']??'Kein eindeutig interpretierbarer Lichtstatus'); if(!empty($status['partial'])) $reason='Teilweise eingeschaltet; keine automatische Gruppenaktion';}
            elseif (!empty($r['luxLimit']) && (!IAHLightingCatalog::initialized($lux) || !is_numeric($lux['value']))) {$reason='Luxgrenze ohne lesbaren Sensor';}
            elseif (!empty($r['luxLimit']) && $lux['value']>(float)$r['luxLimit']) {$action='blocked';$reason='Ausreichend Tageslicht';}
            elseif ($motion['value'] || ($last>0 && $now-$last<$hold)) {
                $action=$power?'keep':'would_on';
                $reason='Bewegung/Nachlauf; nur Vorschlag, manueller Vorrang nicht nachweisbar';
                if($hue!==null&&$power) {$action='observe';$reason=IAHHuePowerTopology::label($hue['state']).'; keine Hue-Einstellung ohne belegte Automatik-Sitzung';}
            } else {
                // A manual or legacy script activation must never be treated as ours.
                $action='observe';$reason='Keine Bewegung; Ausschalten erst nach Nachweis einer Automatik-Sitzung';
            }
            $items[]=['ref'=>$ref,'room'=>$row['room'],'roomLabel'=>$row['roomLabel']??$row['room'],'title'=>$row['title'],'period'=>$period,'proposal'=>$action,
                'reason'=>$reason,'brightness'=>$brightness,'color'=>$color,'scene'=>$scene,'power'=>$power,'motion'=>$motion,'lux'=>$lux,'status'=>$status];
            if($hue!==null) {
                $idx=count($items)-1;$items[$idx]['huePower']=$hue;
                if($action==='would_on') $items[$idx]['huePlan']=IAHHuePowerTopology::plan($hue,$period,$brightness,$color,$scene);
            }
        }
        return ['items'=>$items,'memory'=>$next,'deviceActions'=>0];
    }
}

