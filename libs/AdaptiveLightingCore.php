<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';
require_once __DIR__.'/HuePowerTopology.php';
require_once __DIR__.'/SmartLightingStatus.php';
require_once __DIR__.'/LightingScenes.php';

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

    /** Unambiguous same-room candidates only; never auto-enable or change the catalog. */
    public static function sensorSuggestions(array $rows): array
    {
        $sensors=[];$out=[];
        foreach($rows as $ref=>$row)if(in_array($row['kind'],['motion','lux'],true)&&($row['ids'][$row['kind']]??0)>0)
            $sensors[$row['room']][$row['kind']][]=$ref;
        foreach($rows as $ref=>$row){
            if($row['kind']!=='light'||!empty($row['rule']['statusOnly'])||!empty($row['rule']['groupRef']))continue;
            foreach(['motion','lux'] as $kind){
                $field=$kind.'Ref';$c=$sensors[$row['room']][$kind]??[];
                if(!empty($row['effective'][$field])||count($c)!==1)continue;
                $target=$c[0];$sensor=$rows[$target];
                $out[]=['ref'=>$ref,'target'=>$target,'field'=>$field,'room'=>$row['roomLabel']??$row['room'],'title'=>$row['title'],
                    'source'=>$sensor['title'],'role'=>$kind==='motion'?'Bewegung':'Helligkeit','variableId'=>$sensor['ids'][$kind],'existingId'=>0,
                    'note'=>'Einziger Katalogsensor im gleichen Raum. Physische Abdeckung prüfen; keine automatische Freigabe.'];
            }
        }
        return $out;
    }

    /** New occupancy-cycle rotation is optional. Time mode preserves existing configuration. */
    public static function palette(string $raw): array
    {
        if(trim($raw)==='')return [];
        $colors=array_map('trim',explode(',',$raw));
        if(count($colors)>20)throw new RuntimeException('Höchstens 20 Palettenfarben.');
        foreach($colors as $color)if(!preg_match('/^#[a-fA-F0-9]{6}$/D',$color))throw new RuntimeException('Palettenfarben als #RRGGBB, kommagetrennt.');
        return $colors;
    }

    private static function profile(array $r,string $period): array
    {
        return ['allowed'=>(bool)($r[$period.'Allowed']??false),'brightness'=>max(0,min(100,(int)($r[$period.'Brightness']??($period==='night'?15:70)))),
            'color'=>(string)($r[$period.'Color']??''),'colors'=>self::palette((string)($r[$period.'Colors']??'')),
            'scenes'=>array_values(array_filter(array_map('trim',explode(',',(string)($r[$period.'Scenes']??''))),static fn($v)=>$v!==''))];
    }

    public static function evaluate(array $rows, callable $read, int $now, array $previous, ?array $houseMode=null): array
    {
        $items=[]; $next=[];
        $supplies=IAHHuePowerTopology::describe($rows);
        $smart=IAHSmartLightingStatus::evaluate($rows,$read,$now)['items'];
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
            if($houseMode!==null)$period=!empty($houseMode['known'])&&in_array($houseMode['mode']??'',['day','night'],true)?$houseMode['mode']:'unknown';
            $phase=$period==='night'?'night':($period==='day'?($minute<9*60?'morning':($minute<17*60?'day':'evening')):'unknown');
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
            $logical=$smart[$ref]??null;
            if($logical!==null&&($logical['protocol']??'')==='WLED')$power=$logical['supply']??$logical['value'];
            $hold=max(5,min(3600,(int)($r['holdSeconds']??120)));
            $last=(int)($previous[$ref]['lastMotion']??0);
            if (IAHLightingCatalog::initialized($motion) && $motion['value']===true) $last=$now;
            $allowed=$period!=='unknown' && (bool)($r[$period.'Allowed']??false);
            $profileError=false;
            try {$profiles=['day'=>self::profile($r,'day'),'night'=>self::profile($r,'night')];
                foreach(['day','night'] as $p)$profiles[$p]['sceneProfiles']=IAHLightingScenes::pool($r,$p,$profiles[$p],$p==='day'?($minute<9*60?'morning':($minute<17*60?'day':'evening')):'night');}
            catch(Throwable $e){$profiles=[];$profileError=true;}
            $profile=$profiles[$period]??['brightness'=>0,'color'=>'','colors'=>[],'scenes'=>[]];
            $brightness=$profile['brightness'];$color=$profile['color'];$pool=$profile['scenes'];
            $slot=max(15,min(240,(int)($r['sceneMinutes']??60)));
            $rotation=$r[$period.'Rotation']??'inherit';
            if($rotation==='inherit')$rotation=$r['sceneRotation']??'time';
            if(!in_array($rotation,['time','activation','shuffle_time','shuffle_activation'],true))$rotation='time';
            $indices=(array)($previous[$ref]['indices']??[]);
            $occupied=IAHLightingCatalog::initialized($motion)&&is_bool($motion['value']??null)&&($motion['value']||($last>0&&$now-$last<$hold));
            $manualUntil=max(0,(int)($previous[$ref]['manualUntil']??0));
            $manualHold=max(0,min(3600,(int)($r['manualHoldSeconds']??900)));
            if($occupied&&$power===false&&($previous[$ref]['power']??null)===true)$manualUntil=$now+$manualHold;
            $cycle=$occupied&&$allowed&&!empty($r['enabled'])&&!$profileError&&$period!=='unknown';
            if($cycle&&($previous[$ref]['cyclePeriod']??'')!==$period)$indices[$period]=isset($indices[$period])?(int)$indices[$period]+1:0;
            $choices=(array)($previous[$ref]['choices']??[]);
            $index=str_ends_with($rotation,'activation')?(int)($indices[$period]??0):(int)floor($now/($slot*60));
            $selection=IAHLightingScenes::choose($profile['sceneProfiles']??[],$rotation,$ref,$period,$index,$choices[$period]??[]);
            $sceneProfile=$selection['scene'];$choices[$period]=$selection['memory'];
            $next[$ref]=['lastMotion'=>$last,'indices'=>$indices,'cyclePeriod'=>$cycle?$period:'','choices'=>$choices,'power'=>$power,'manualUntil'=>$manualUntil];
            $scene=$sceneProfile['name']??($pool?$pool[$index%count($pool)]:'');
            if($profile['colors'])$color=$profile['colors'][$index%count($profile['colors'])];
            $brightness=$sceneProfile['brightness']??$brightness;$color=$sceneProfile['color']??$color;
            if(isset($sceneProfile['temperature'])||isset($sceneProfile['preset']))$color='';
            $protected=!empty($r['neverAutoOff'])||preg_match('/bad|dusche|whirlpool/i',($row['roomLabel']??$row['room']).' '.$row['title']);
            $action='unknown'; $reason='Unvollstaendige Daten';
            if (!empty($row['rule']['groupRef'])) {$action='unknown';$reason='Lichtgruppenzuordnung ungueltig; neu pruefen';}
            elseif (!empty($row['rule']['statusOnly'])) {$action='observe';$reason='Nur Statusgruppe; keine Automatikaktion';}
            elseif (empty($r['enabled'])) {$action='disabled';$reason='Noch nicht freigegeben';}
            elseif (($status['quality']??'')==='priority_feedback'&&($status['priority']??null)!==false) {$action='blocked';$reason=($status['priority']??null)===true?'KNX Zwangsführung aktiv':'KNX Priorität nicht eindeutig bestätigt';}
            elseif ($hue!==null&&(!$hue['valid']||!empty($hue['legacyMappings']))) {$reason='Hue-Stromversorgung oder vorhandene Katalogzuordnung prüfen';}
            elseif ($logical!==null&&(($logical['protocol']??'')==='conflict'||($logical['protocol']??'')==='WLED'&&empty($logical['devices']))) {$reason='Smart-Lichtzuordnung prüfen';}
            elseif ($period==='unknown') {$reason=$houseMode!==null?'Zentrale Hausbetriebsart nicht eindeutig':'Ungueltige Zeitgrenzen';}
            elseif ($profileError) {$reason='Ungültige Farbpalette';}
            elseif (!$allowed) {$action='blocked';$reason='Zeitprofil sperrt Automatik';}
            elseif (!IAHLightingCatalog::initialized($motion) || !is_bool($motion['value'])) {$reason='Keine eindeutige Bewegungsrueckmeldung';}
            elseif ($power===null) {$reason=(string)($status['reason']??'Kein eindeutig interpretierbarer Lichtstatus'); if(!empty($status['partial'])) $reason='Teilweise eingeschaltet; keine automatische Gruppenaktion';}
            elseif (!empty($r['luxLimit']) && (!IAHLightingCatalog::initialized($lux) || !is_numeric($lux['value']))) {$reason='Luxgrenze ohne lesbaren Sensor';}
            elseif (!empty($r['luxLimit']) && $lux['value']>(float)$r['luxLimit']) {$action='blocked';$reason='Ausreichend Tageslicht';}
            elseif ($power===false&&$manualUntil>$now) {$action='blocked';$reason='Beobachtetes AUS bei Belegung: vorsorglicher manueller Vorrang bis '.date('H:i:s',$manualUntil).'; Herkunft nicht belegt';}
            elseif ($motion['value'] || ($last>0 && $now-$last<$hold)) {
                $action=$power?'keep':'would_on';
                $reason='Bewegung/Nachlauf; nur Vorschlag, manueller Vorrang nicht nachweisbar';
                if($hue!==null&&$power) {$action='observe';$reason=IAHHuePowerTopology::label($hue['state']).'; keine Hue-Einstellung ohne belegte Automatik-Sitzung';}
            } else {
                // A manual or legacy script activation must never be treated as ours.
                $action='observe';$reason=$protected?'Ausschalten gesperrt: Dusch-/Belegungsschutz oder manuelle Vorgabe':'Keine Bewegung; Ausschalten erst nach Nachweis einer Automatik-Sitzung';
            }
            $items[]=['ref'=>$ref,'room'=>$row['room'],'roomLabel'=>$row['roomLabel']??$row['room'],'title'=>$row['title'],'period'=>$period,'scenePhase'=>$phase,'manualHoldUntil'=>$manualUntil,'periodSource'=>$houseMode!==null?'central_knx':'legacy_clock','proposal'=>$action,
                'reason'=>$reason,'brightness'=>$brightness,'color'=>$color,'scene'=>$scene,'power'=>$power,'motion'=>$motion,'lux'=>$lux,'status'=>$status,
                'profiles'=>$profiles,'sceneProfile'=>$sceneProfile,'neverAutoOff'=>(bool)$protected,'smartStatus'=>$logical,'statusOnly'=>!empty($row['rule']['statusOnly']),'enabled'=>!empty($r['enabled']),'rotation'=>$rotation,'motionRef'=>$motionRef,'luxRef'=>$luxRef,'holdSeconds'=>$hold,'sceneMinutes'=>$slot,'dayStart'=>$r['dayStart']??'05:00','nightStart'=>$r['nightStart']??'22:00'];
            if($logical!==null&&($logical['protocol']??'')==='WLED'&&$action==='would_on'){
                $wled=IAHSmartLightingStatus::wledTopology([$ref=>$row],IAHSmartLightingStatus::selectedWled([$ref=>$row]))[$ref]??[];
                if(!empty($wled['valid'])){
                    $steps=[];
                    if($wled['mode']==='knx'&&$logical['supply']===false)$steps[]=['step'=>'knx_on_then_confirm','commandId'=>$wled['commandId'],'statusId'=>$wled['statusId']];
                    $steps[]=['step'=>'wait_for_confirmed_wled_state','instance'=>$wled['instance']];
                    $steps[]=['step'=>'native_wled_scene_preview','instance'=>$wled['instance'],'availableRoles'=>array_keys($wled['ids']),
                        'sceneProfile'=>$sceneProfile,'brightnessPercent'=>$brightness,'color'=>$color];
                    $items[count($items)-1]['wledPlan']=['state'=>'analysis_only','steps'=>$steps,'note'=>'Preset/Effect und native Skala vor Ausführung prüfen. Keine Aktion.'];
                }
            }
            if($hue!==null) {
                $idx=count($items)-1;$items[$idx]['huePower']=$hue;
                if($action==='would_on') $items[$idx]['huePlan']=IAHHuePowerTopology::plan($hue,$period,$brightness,$color,$scene,$sceneProfile['temperature']??null);
            }
        }
        return ['items'=>$items,'memory'=>$next,'sensorSuggestions'=>self::sensorSuggestions($rows),'houseMode'=>$houseMode??['source'=>'legacy_clock'],'deviceActions'=>0];
    }
}


