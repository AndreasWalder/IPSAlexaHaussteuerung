<?php
declare(strict_types=1);

/** Read-only evaluation. No queue mutations and no actuator access. */
final class IJSBlindProgress
{
    public static function timing(array $history,string $ref,string $seal,int $minimum):array
    {
        $samples=[];$up=0;$down=0;
        foreach(array_reverse($history) as $event){
            if($seal===''||($event['mappingSeal']??'')!==$seal||$event['ref']!==$ref)continue;
            $seconds=$event['travelSeconds']??null;
            if(!is_int($seconds)||$seconds<2||$seconds>300)continue;
            $samples[]=$seconds;
            $distance=($event['target']['position']??0)-($event['startPosition']??0);
            if($distance>=95)++$down;
            if($distance<=-95)++$up;
            if(count($samples)>=12)break;
        }
        // Reduce the conservative start value only after repeated full travel in both directions.
        $peak=$samples?max($samples):null;
        $ready=$up>=2&&$down>=2;
        $seconds=min(300,max($ready?60:120,$minimum,$peak===null?0:$peak+30));
        return ['calibrated'=>$ready,'samples'=>count($samples),'maxSeconds'=>$peak,'waitSeconds'=>$seconds];
    }

    public static function measured(array $p,int $updated):?int
    {
        $start=$p['startPosition']??null;
        if(!empty($p['positionReused'])||$start===null||abs($start-$p['target']['position'])<=2)return null;
        $seconds=$updated-$p['positionSent'];
        return $seconds>=2&&$seconds<=300?$seconds:null;
    }

    public static function matches(array $state,int $sent,int $now,int $target):bool
    {
        $v=IAHJalousieCore::percent($state['value']??null);
        $at=$state['updated']??0;
        return $v!==null&&abs($v-$target)<=2&&$at>$sent&&$at<=$now;
    }

    /** The caller drops watches on replacement, stop, restart and mapping changes. */
    public static function late(array $event,array $position,array $tilt,int $now):array
    {
        $target=$event['target'];
        $after=$event['positionSent']??max(($event['positionConfirmedAt']??0)-1,$now-301);
        $pos=self::matches($position,$after,$now,$target['position']);
        $angle=$target['tilt']??null;
        $slat=$angle!==null&&self::matches($tilt,$event['sentAt']??$after,$now,$angle);
        if($pos){
            $event['observed']['position']=['value'=>$position['value'],'updated'=>$position['updated']];
            $event['travelSeconds']??=self::measured($event,$position['updated']);
        }
        if($slat)$event['observed']['tilt']=['value'=>$tilt['value'],'updated'=>$tilt['updated']];
        $event['positionOK']=$pos;
        $event['tiltOK']=$angle===null?null:$slat;
        if($pos&&($angle===null||$slat)){
            $event['result']='feedback_late';
            $event['lateAt']=$now;
        }
        return $event;
    }

    public static function describe(array $event):array
    {
        $target=$event['target'];
        $state=$event['result']??'pending';
        $pos=!empty($event['positionOK']);
        $tilt=!empty($event['tiltOK']);
        $label=match($state){
            'pending'=>match($event['stage']){
                'send'=>isset($event['readAt'])?'KNX-Abfrage':'Wartet','wait_position'=>'Fahrt angefordert',default=>'Position erreicht · Lamelle angefordert'
            },
            'feedback_target_observed'=>'Ziel erreicht',
            'feedback_late'=>'Ziel verspätet',
            'feedback_timeout'=>$pos?'Lamelle · Zeit abgelaufen':'Position · Zeit abgelaufen',
            'stop_sent_not_confirmed'=>'Stopp gesendet',
            'tilt_sent_not_confirmed'=>'Lamelle unbestätigt',
            'replaced'=>'Ersetzt',
            default=>'Abgebrochen'
        };
        $format=static fn($value,$ok)=>$value===null?'–':$value.' % '.($ok?'✓':'offen');
        return ['group'=>$event['group'],'batch'=>$event['batch'],'title'=>$event['title'],
            'scene'=>$event['sceneTitle']??$event['scene'],'at'=>$event['lateAt']??$event['at']??$event['queued'],
            'state'=>$state,'label'=>$label,'position'=>$format($target['position']??null,$pos),
            'tilt'=>$format($target['tilt']??null,$tilt),'positionOK'=>$pos,'tiltOK'=>$event['tiltOK']??null];
    }

    public static function summary(array $history,array $queue,array $approved):array
    {
        $devices=[];$scenes=[];
        foreach(array_merge($history,array_values($queue)) as $event){
            $ref=$event['ref'];
            if(!isset($event['batch'])||($event['result']??'')==='command_sent')continue;
            if(($event['mappingSeal']??$event['seal']??'')!==($approved[$ref]??null))continue;
            $row=self::describe($event);
            $devices[$ref]=$row;
            $key=$row['group'];
            if(!str_starts_with($key,'NAMED:'))continue;
            if(($scenes[$key]['batch']??'')!==$row['batch'])
                $scenes[$key]=['batch'=>$row['batch'],'title'=>$row['scene'],'members'=>[]];
            $scenes[$key]['members'][$ref]=$row;
        }
        foreach($scenes as &$scene){
            $counts=array_count_values(array_column($scene['members'],'state'));
            $ok=($counts['feedback_target_observed']??0)+($counts['feedback_late']??0);
            $scene['label']=$ok.'/'.count($scene['members']).' erreicht';
            if(!empty($counts['pending']))$scene['label'].=' · läuft';
            elseif(!empty($counts['feedback_timeout']))$scene['label'].=' · Zeit abgelaufen';
            elseif(!empty($counts['stop_sent_not_confirmed']))$scene['label']='Stopp gesendet';
            elseif($ok<count($scene['members']))$scene['label'].=' · prüfen';
            elseif(!empty($counts['feedback_late']))$scene['label'].=' · verspätet';
        }
        unset($scene);
        return ['devices'=>$devices,'scenes'=>$scenes];
    }
}
