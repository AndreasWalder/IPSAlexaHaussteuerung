<?php
declare(strict_types=1);

/**
 * V3.5.3: Read-only Archive Control integration for the KI RoomsCatalog.
 * The configured archive is the only new setup input. Never activates
 * logging, writes variables, or exposes unrestricted IPS object lookup.
 *
 * This file is embedded in the generated KIHouseController script.
 */

/** Conservative Archive Control type check, including the actual IPS module GUID. */
function iah_archive_valid(int $archiveId): bool
{
    if ($archiveId <= 0 || !function_exists('IPS_InstanceExists')
        || !IPS_InstanceExists($archiveId) || !function_exists('AC_GetAggregationVariables'))
        return false;
    if (function_exists('IPS_GetInstance')) {
        try {
            $instance=IPS_GetInstance($archiveId);
            $moduleId=strtoupper((string)($instance['ModuleInfo']['ModuleID']??''));
            if ($moduleId!=='' && $moduleId!=='{43192F0B-135B-4CE7-A0A7-1475603F3060}')
                return false;
        } catch (Throwable $ignored) { return false; }
    }
    return true;
}

/** Inventory of archived variables, not just variables with currently active logging. */
function iah_archive_inventory(int $archiveId): array
{
    if (!iah_archive_valid($archiveId)) return [];
    try {
        $rows=AC_GetAggregationVariables($archiveId,false);
        if (!is_array($rows)) return [];
        $result=[];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $id=(int)($row['VariableID']??0);
            if ($id>0) $result[$id]=$row;
        }
        return $result;
    } catch (Throwable $ignored) { return []; }
}

/** Identify a single archived child of a known source node, never a global fuzzy match. */
function iah_archive_discover_source(int $sourceId,string $property,array $inventory): int
{
    if ($sourceId<=0 || !function_exists('IPS_ObjectExists')
        || !function_exists('IPS_GetChildrenIDs') || !IPS_ObjectExists($sourceId))
        return 0;
    // Source may itself be a variable rather than an instance.
    if (isset($inventory[$sourceId]) && function_exists('IPS_VariableExists')
        && IPS_VariableExists($sourceId)) return $sourceId;
    $queue=[[$sourceId,0]];
    $visited=[];$choices=[];
    while ($queue!==[] && count($visited)<35 && count($choices)<30) {
        [$parent,$depth]=array_shift($queue);
        if (isset($visited[$parent]))continue;
        $visited[$parent]=true;
        foreach ((array)IPS_GetChildrenIDs($parent) as $child) {
            $child=(int)$child;
            if ($child<=0 || !IPS_ObjectExists($child)) continue;
            $obj=IPS_GetObject($child);
            $objectType=(int)($obj['ObjectType']??-1);
            if (($objectType===0 || $objectType===1) && $depth<2) {
                $queue[]=[$child,$depth+1];continue;
            }
            if ($objectType!==2 || !isset($inventory[$child])
                || !function_exists('IPS_VariableExists') || !IPS_VariableExists($child)
                || !function_exists('IPS_GetVariable'))continue;
            $variable=IPS_GetVariable($child);
            $kind=(int)($variable['VariableType']??-1);
            if ($property==='motion' && $kind!==0) continue;
            $profile=(string)(($variable['VariableCustomProfile']??'')
                ?:($variable['VariableProfile']??''));
            $label=mb_strtolower((string)($obj['ObjectName']??'').' '
                .(string)($obj['ObjectIdent']??'').' '.$profile,'UTF-8');
            // Explicit motion/presence profile or name has priority over generic Value.
            $motionScore=preg_match('/bewegung|motion|praesenz|präsenz|presence|pir/u',$label)?2:0;
            $choices[$child]=['id'=>$child,'score'=>$property==='motion'?$motionScore:0];
        }
    }
    if ($choices===[]) return 0;
    usort($choices,static fn(array $a,array $b):int=>
        $b['score']<=>$a['score'] ?: $a['id']<=>$b['id']);
    $first=$choices[0];$second=$choices[1]['score']??0;
    if (count($choices)===1 || ($first['score']>=2 && $second<2))return (int)$first['id'];
    return 0; // Multiple plausible signals: do not guess.
}

function iah_archive_period(string $period): array
{
    $now=time();
    $local=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Vienna'));
    $midnight=$local->setTime(0,0);
    $start=match($period){
        'today'=>$midnight->getTimestamp(),
        'yesterday'=>$midnight->modify('-1 day')->getTimestamp(),
        'vorgestern'=>$midnight->modify('-2 days')->getTimestamp(),
        'this_week'=>$midnight->modify('monday this week')->getTimestamp(),
        'last_week'=>$midnight->modify('monday last week')->getTimestamp(),
        'this_month'=>$midnight->modify('first day of this month')->getTimestamp(),
        'last_month'=>$midnight->modify('first day of last month')->getTimestamp(),
        '7d'=>$now-7*(24 * 60 * 60),
        '30d'=>$now-30*(24 * 60 * 60),
        '90d'=>$now-90*(24 * 60 * 60),
        default=>0
    };
    $end=match($period){
        'yesterday'=>$midnight->getTimestamp()-1,
        'vorgestern'=>$midnight->modify('-1 day')->getTimestamp()-1,
        'last_week'=>$midnight->modify('monday this week')->getTimestamp()-1,
        'last_month'=>$midnight->modify('first day of this month')->getTimestamp()-1,
        default=>$now
    };
    return [$start,$end];
}

/** Common ASR-tolerant calendar recognition for the planner and the executor. */
function iah_archive_spoken_period(string $spoken): ?string
{
    $q=IAHHouseQuestionContext::normalize($spoken);
    foreach ([
        'vorgestern'=>'vorgestern','gestern'=>'gestern','heute'=>'heute',
        'last_week'=>'letzte[nr]? woche[n]?', 'this_week'=>'diese[nr]? woche[n]?',
        'last_month'=>'letzte[nr]? monat(?:e|en)?','this_month'=>'diese[nr]? monat(?:e|en)?',
        '7d'=>'letzten (?:7|sieben) tage[n]?', '30d'=>'letzten (?:30|dreissig) tage[n]?',
        '90d'=>'letzten (?:90|neunzig) tage[n]?'
    ] as $period=>$pattern) {
        if(preg_match('/\b'.$pattern.'\b/',$q))
            return ['gestern'=>'yesterday','heute'=>'today'][$period]??$period;
    }
    return null;
}

/** Only unambiguous archive questions bypass API planning; never a command. */
function iah_archive_local_plan(string $spoken,?array $scope): ?array
{
    $q=IAHHouseQuestionContext::normalize($spoken);
    if(!preg_match('/^(?:und )?(?:in welche[rsnm]?|welche[rsnm]?|wann|wie|was|gab es)\b/',$q))return null;
    $period=iah_archive_spoken_period($spoken);
    $duration=(bool)preg_match('/\bwie lang(?:e)?\b/',$q);
    $count=(bool)preg_match('/\bwie (?:oft|haeufig)\b/',$q);
    $highest=(bool)preg_match('/\b(?:hoechst\w*|waermst\w*)\b/',$q);
    $lowest=(bool)preg_match('/\b(?:tiefst\w*|niedrigst\w*|kaeltest\w*)\b/',$q);
    if(preg_match('/\b(?:stromausfall|stromausfaelle|netzausfall|netzausfaelle|strom ausgefallen)\b/',$q)
        && ($count||$duration||preg_match('/\b(?:wann|zuletzt|letzte[rsn]?)\b/',$q))) {
        return ['domain'=>'usv','name'=>'USV Netzausfall','property'=>'alarm',
            'operation'=>$count?'count_active':($duration?'duration_active':'last_active'),
            'period'=>$period??($count||$duration?'today':'all'),'powerFailure'=>true];
    }
    if($period===null)return null;
    if(!preg_match('/\b(?:aussen|draussen|vorlauf|ruecklauf|boiler|warmwasser|kollektor|solar|solltemperatur|zieltemperatur)\b/',$q)
        && preg_match('/\b(?:temperatur|raumtemperatur|warm|kalt|waermst\w*|kaeltest\w*)\b/',$q)
        && (preg_match('/\braum\b/',$q)||in_array($scope['type']??'',['room','floor'],true))
        && ($period!=='today'||$highest||$lowest||preg_match('/\b(?:war|waren|durchschnitt|minimum|maximum)\b/',$q))) {
        return ['property'=>'temperature','operation'=>'stats','period'=>$period,
            'statistic'=>$highest?'max':($lowest?'min':'range'),'roomTemperature'=>true];
    }
    if(($duration||$count)&&($scope['type']??'')==='room'
        && preg_match('/\b(?:licht|beleuchtung)\b/',$q)
        && !preg_match('/\b(?:vorne|hinten|links|rechts|decke|wand|theke|leselicht|einzeln)\b/',$q)
        && preg_match('/\b(?:eingeschaltet|eingeschalten|an|ein|aktiv|geleuchtet)\b/',$q)){
        return ['property'=>'power','operation'=>$count?'count_active':'duration_active','period'=>$period,
            'roomLighting'=>true,'roomLabel'=>(string)$scope['name']];
    }
    return null;
}

/** Room measurements must be published indoor feedback, not appliance or plant metrics. */
function iah_archive_room_temperature_devices(array $devices): array
{
    return array_filter($devices,static function(array $d):bool{
        if(empty($d['roomKey'])||($d['roomKey']??'')==='global'||($d['group']??'')==='archiv')return false;
        if(!in_array($d['type']??'',['heating','temperature','heizung'],true))return false;
        $location=IAHHouseQuestionContext::normalize((string)($d['floor']??'').' '.(string)($d['room']??'').' '.(string)($d['name']??''));
        return !preg_match('/\b(?:aussen\w*|garten|dach|wetterstation|terrasse|balkon|freigelaende|kollektor|vorlauf|ruecklauf|boiler|solltemperatur|backofen|gefrierschrank|kuehlschrank)\b/',$location);
    });
}

/** Merge overlapping ON intervals; concurrent luminaires must not multiply room time. */
function iah_archive_room_activity(array $rows,int $start): array
{
    $intervals=[];
    foreach($rows as $row) foreach($row['activeIntervals']??[] as $pair) $intervals[]=$pair;
    usort($intervals,static fn($a,$b)=>$a[0]<=>$b[0] ?: $a[1]<=>$b[1]);
    $merged=[];
    foreach($intervals as [$from,$to]){
        if($to<=$from)continue;
        $last=array_key_last($merged);
        if($last!==null&&$from<=$merged[$last][1])$merged[$last][1]=max($merged[$last][1],$to);
        else $merged[]=[$from,$to];
    }
    $seconds=0;$starts=0;
    $beforeActive=in_array(true,array_column($rows,'boundaryActive'),true);
    foreach($merged as [$from,$to]){$seconds+=$to-$from;if($from>$start||($from===$start&&!$beforeActive))$starts++;}
    return ['seconds'=>$seconds,'starts'=>$starts];
}

function iah_archive_safe_value(mixed $value): mixed
{
    if (is_bool($value)||is_int($value)||is_float($value)||$value===null)return $value;
    if (!is_string($value))return '[nicht darstellbar]';
    if (mb_strlen($value,'UTF-8')>60||preg_match('~[/:\\\\@{}]|https?~iu',$value))
        return '[Text ausgeblendet]';
    return $value;
}

function iah_archive_activity_state(mixed $value,array $dev,string $property): ?bool
{
    if(in_array($dev['type']??'',['door','window'],true) && in_array($property,['open','status'],true)
        && class_exists('IAHSecurityQuery')){
        $id=(int)($dev['reads'][$property]??0);
        if($id>0)return IAHSecurityQuery::windowState($value,$dev,$id,$property);
    }
    if ($property!=='motion' && !in_array($property,['power','open','online','alarm','waterLeak','armed'],true))
        return null;
    // An explicit feedback mapping also wins for an inverted Boolean.
    foreach (['on'=>true,'off'=>false] as $key=>$state) {
        $expected=$dev['stateMapping'][$key]??null;
        if ($expected!==null&&get_debug_type($expected)===get_debug_type($value)&&$expected===$value) return $state;
    }
    if (is_bool($value))return $value;
    $id=(int)($dev['reads'][$property]??0);
    if ($id>0&&function_exists('IPS_GetVariable')&&IPS_VariableExists($id)
        &&(IPS_GetVariable($id)['VariableType']??-1)===0) {
        return (is_int($value)||is_float($value))&&in_array((float)$value,[0.0,1.0],true)?(float)$value===1.0:null;
    }
    if($id>0&&function_exists('iah_ai_profile_feedback')) {
        $state=iah_ai_profile_feedback($id,$value);
        if($state!==null)return $state==='an';
    }
    return null;
}

function iah_archive_matches_active(mixed $value,array $dev,string $property): bool
{
    return iah_archive_activity_state($value,$dev,$property)===true;
}

/** Render only recorded archive facts after an API wording failure. */
/** Count and daily extrema are derived from actual archive data, never from model wording. */
function iah_archive_safe_answer(array $result): ?array
{
    $latest=iah_archive_safe_latest_answer($result);
    if($latest!==null)return $latest;
    if(empty($result['ok']))return null;
    if(in_array($result['operation']??'',['last_active','last_change'],true)&&empty($result['mostRecent'])){
        $searched=(int)($result['queriedVariables']??0);
        $partial=!empty($result['partial']);
        $answer=$searched===0?(!empty($result['powerFailure'])?'Für USV Netzausfall (UtilityFail) fehlt eine auswertbare Archivaufzeichnung. Bitte die Archivierung prüfen.':'Für die passende Rückmeldung fehlt eine auswertbare Archivaufzeichnung.'):
            ($partial?'Im geprüften Teil des Archivs ist kein passendes Ereignis belegt.':
                'Im angefragten Zeitraum ist kein passendes Ereignis aufgezeichnet.');
        if($searched>0&&!empty($result['powerFailure']))
            $answer='In den geprüften USV-Archivwerten ist kein Netzausfall belegt. Ausfälle außerhalb der Aufzeichnung sind damit nicht ausgeschlossen.';
        return ['handled'=>true,'answer'=>$answer,'answerSource'=>'archive_data',
            'dataStatus'=>$searched===0?'no_data':($partial?'partial':'read_completed'),
            'contextEligible'=>true,'displayTitle'=>'Archiv','displayIcon'=>'device',
            'displayRows'=>[['label'=>'Archivprüfung','value'=>$answer]],
            'historyDiagnostics'=>['partial'=>$partial,'queriedVariables'=>$searched,'missing'=>$result['missing']??[]]];
    }
    if(!in_array($result['operation']??'',['count_active','duration_active','stats'],true))return null;
    $rows=[];$partial=!empty($result['partial']);$total=0;$count=0;
    $operation=$result['operation'];
    $period=match($result['period']??''){
        'today'=>'Heute','yesterday'=>'Gestern','vorgestern'=>'Vorgestern','7d'=>'Letzte 7 Tage',
        '30d'=>'Letzte 30 Tage','90d'=>'Letzte 90 Tage','this_week'=>'Diese Woche','last_week'=>'Letzte Woche',
        'this_month'=>'Dieser Monat','last_month'=>'Letzter Monat',default=>'Aufgezeichneter Zeitraum'
    };
    if(is_array($result['roomActivity']??null)&&!empty($result['shown'])){
        $activity=$result['roomActivity'];$minutes=intdiv((int)$activity['seconds'],60);
        $duration=intdiv($minutes,60).' h '.($minutes%60).' min';
        $answer=$period.': '.$activity['label'].': ';
        if($operation==='count_active')$answer.=$partial?'Die Anzahl der Einschaltphasen ist nicht vollständig belegbar.':
            (int)$activity['starts'].((int)$activity['starts']===1?' Einschaltphase':' Einschaltphasen').' (mindestens eine Lampe an).';
        else $answer.=($partial?'mindestens ':'').$duration.' war mindestens eine Lampe eingeschaltet.';
        if($partial)$answer.=' Archivabdeckung unvollständig.';
        $rows=[];
        foreach($result['devices']??[] as $d){
            $sec=(int)($d['durationSeconds']??$d['durationLowerBoundSeconds']??0);
            $m=intdiv($sec,60);$rows[]=['label'=>$d['name'],'value'=>(!isset($d['durationSeconds'])?'Mindestens ':'').intdiv($m,60).' h '.($m%60).' min'];
        }
        array_unshift($rows,['label'=>'Raum gesamt','value'=>$operation==='count_active'?($partial?'Nicht vollständig belegbar':(string)$activity['starts']):($partial?'Mindestens ':'').$duration]);
        return ['handled'=>true,'answer'=>$answer,'answerSource'=>'archive_data','dataStatus'=>$partial?'partial':'read_completed',
            'contextEligible'=>true,'reportReady'=>true,'displayTitle'=>'Archiv · '.$period,'displayIcon'=>'light','displayRows'=>$rows,
            'historyDiagnostics'=>['period'=>$result['period'],'partial'=>$partial,'queriedVariables'=>$result['queriedVariables'],'missingCount'=>$result['missingCount']]];
    }
    $extrema=[];$statistic=$result['statistic']??'range';
    foreach((array)($result['devices']??[]) as $d){
        if(!is_array($d))continue;
        if($operation==='duration_active'){
            if(!isset($d['durationSeconds'])&&!isset($d['durationLowerBoundSeconds']))continue;
            $seconds=(int)($d['durationSeconds']??$d['durationLowerBoundSeconds']);
            $uncertain=!isset($d['durationSeconds']);$partial=$partial||$uncertain;
            $minutes=intdiv($seconds,60);
            $rows[]=['label'=>(string)$d['name'],'value'=>($uncertain?'Mindestens ':'').intdiv($minutes,60).' h '.($minutes%60).' min'];
        }elseif($operation==='count_active'){
            if(!isset($d['count'])&&!isset($d['countLowerBound']))continue;
            $n=(int)($d['count']??$d['countLowerBound']);
            $uncertain=!isset($d['count'])||!empty($d['incomplete']);
            $partial=$partial||$uncertain;$total+=$n;$count++;
            $label=!empty($result['powerFailure'])?'Netzausfall':'aktive Phase';
            $rows[]=['label'=>(string)$d['name'],'value'=>$uncertain&&$n===0
                ?'Kein Ereignis belegt · Archiv unvollständig'
                :($uncertain?'Mindestens ':'').$n.' '.($n===1?$label:(!empty($result['powerFailure'])?'Netzausfälle':'aktive Phasen'))];
        }else{
            $min=$d['range']['min']??null;$max=$d['range']['max']??null;
            if(!is_numeric($min)||!is_numeric($max))continue;
            $unit=(string)($d['unit']??'');
            $extrema[]=['name'=>(string)$d['name'],'unit'=>$unit,'min'=>(float)$min,'max'=>(float)$max];
            $rows[]=['label'=>(string)$d['name'],'value'=>number_format((float)$min,2,',','.')
                .' bis '.number_format((float)$max,2,',','.').' '.$unit];
        }
    }
    if($rows===[]){
        $answer=!empty($result['powerFailure'])?'Der USV-Netzausfall wird im ausgewählten Archiv nicht ausreichend aufgezeichnet. Bitte die Archivierung der Rückmeldung Netzausfall (UtilityFail) prüfen.': 'Für diesen Zeitraum sind keine auswertbaren Archivwerte vorhanden.';
        return ['handled'=>true,'answer'=>$answer,'answerSource'=>'archive_data','dataStatus'=>'no_data',
            'displayTitle'=>'Archiv · '.$period,'displayIcon'=>'device',
            'displayRows'=>[['label'=>'Archivprüfung','value'=>$answer]],
            'historyDiagnostics'=>['partial'=>$partial,'missingCount'=>$result['missingCount']??0,
                'queriedVariables'=>$result['queriedVariables']??0]];
    }
    if($operation==='count_active'){
        if($partial&&$total===0){
            $answer=$period.': In den verfügbaren Archivwerten ist '.(!empty($result['powerFailure'])?'kein USV-Netzausfall':'keine aktive Phase').' belegt. Eine verlässliche Gesamtzahl ist nicht möglich.';
        }else{
            $answer=$period.': '.($partial?'mindestens ':'').$total.(!empty($result['powerFailure'])
                ?($total===1?' protokollierter USV-Netzausfall.':' protokollierte USV-Netzausfälle.')
                :($total===1?' protokollierte aktive Phase':' protokollierte aktive Phasen').' bei '.$count.' ausgewerteten Rückmeldungen.');
        }
    }elseif($operation==='stats'&&in_array($statistic,['min','max'],true)&&$extrema!==[]
        &&$extrema[0]['unit']!==''&&count(array_unique(array_column($extrema,'unit')))===1){
        $values=array_column($extrema,$statistic);
        $extreme=$statistic==='min'?min($values):max($values);
        $winners=array_values(array_filter($extrema,static fn($r):bool=>$r[$statistic]===$extreme));
        $answer=$period.': '.($partial?'Unter den geprüften Werten: ':'')
            .($statistic==='min'?'Niedrigster':'Höchster').' Messwert '.number_format($extreme,2,',','.')
            .' '.$winners[0]['unit'].' bei '.implode(', ',array_slice(array_column($winners,'name'),0,3)).'.';
    }else{
        $first=$rows[0];$answer=$period.': '.$first['label'].', '.$first['value'].'.';
        if(count($rows)>1)$answer.=' Weitere ausgewertete Bereiche stehen auf dem Display.';
    }
    if($partial)$answer.=' Die Archiv-Auswertung ist unvollständig.';
    return ['handled'=>true,'answer'=>$answer,'answerSource'=>'archive_data',
        'dataStatus'=>$partial?'partial':'read_completed','contextEligible'=>true,'reportReady'=>true,
        'displayTitle'=>'Archiv · '.$period,'displayIcon'=>'device','displayRows'=>$rows,
        'historyDiagnostics'=>['partial'=>$partial,'queriedVariables'=>$result['queriedVariables']??0,
            'missingCount'=>$result['missingCount']??0,'period'=>$result['period']??'']];
}

function iah_archive_safe_latest_answer(array $result): ?array
{
    if(empty($result['ok']) || !in_array($result['operation']??'',['last_active','last_change'],true))return null;
    $event=$result['mostRecent']??null;
    if(!is_array($event)||empty($event['timestamp']))return null;
    $partial=!empty($result['partial']);
    $at=(new DateTimeImmutable('@'.(int)$event['timestamp']))->setTimezone(new DateTimeZone('Europe/Vienna'));
    $name=(string)($event['name']??'Gerät');
    $property=(string)($result['property']??'');
    $when='am '.$at->format('d.m.Y').' um '.$at->format('H:i:s').' Uhr';
    if(($result['operation']??'')==='last_change'){
        $answer='Die letzte protokollierte Wertänderung bei '.$name.' war '.$when.'.';
    }else{
        $answer=match($property){
            'open'=>$name.' wurde zuletzt '.$when.' als offen protokolliert.',
            'motion'=>'Bei '.$name.' wurde zuletzt '.$when.' Bewegung erkannt.',
            'power'=>$name.' wurde zuletzt '.$when.' als eingeschaltet protokolliert.',
            default=>!empty($result['powerFailure'])?'Der zuletzt protokollierte USV-Netzausfall war '.$when.'.':'Der letzte protokollierte aktive Zustand bei '.$name.' war '.$when.'.'
        };
    }
    $rows=[];
    foreach((array)($result['devices']??[]) as $device){
        if(!is_array($device))continue;
        $eventAt=(int)($device['events'][0]['timestamp']??0);
        if($eventAt<=0)continue;
        $date=(new DateTimeImmutable('@'.$eventAt))->setTimezone(new DateTimeZone('Europe/Vienna'));
        $rows[]=['label'=>(string)($device['name']??'Gerät'),'value'=>$date->format('d.m.Y H:i:s')];
    }
    if(count($rows)>1)$answer='Unter den ausgewerteten Geräten: '.$answer;
    if($partial)$answer.=' Die Auswertung ist unvollständig.';
    return ['handled'=>true,'answer'=>$answer,'answerSource'=>'archive_data',
        'dataStatus'=>$partial?'partial':'read_completed',
        'displayTitle'=>'Archiv','displayRows'=>$rows?:[['label'=>$name,'value'=>$at->format('d.m.Y H:i:s')]],
        'historyDiagnostics'=>['timestamp'=>(int)$event['timestamp'],'partial'=>$partial]];
}

/** Find the latest logged ON feedback across all eligible lights, not just the first 30. */
function iah_archive_latest_light_on(array $devices,int $archiveId,float $deadline): array
{
    return iah_archive_latest_activation($devices,$archiveId,$deadline,'power');
}

/** Find the latest recorded activation independently of model filters or catalog order. */
function iah_archive_latest_activation(array $devices,int $archiveId,float $deadline,string $property): array
{
    $motion=$property==='motion';
    $summary=['ok'=>true,'operation'=>$motion?'last_motion':'last_light_on','property'=>$property,'mostRecent'=>null,
        'matchedDevices'=>0,'archivedDevices'=>0,'queriedVariables'=>0,'partial'=>false];
    if (!iah_archive_valid($archiveId))
        return array_replace($summary,['ok'=>false,'error'=>'archive_not_configured']);
    $inventory=iah_archive_inventory($archiveId);
    $candidates=[];
    foreach ($devices as $device) {
        $type=$device['type']??'';
        if ($motion ? $type!=='motion' : (($device['domain']??'')!=='licht'
            || !in_array($type,['light','dimmer','switch','switches','dimmers'],true))) continue;
        $summary['matchedDevices']++;
        $reads=(array)($device['reads']??[]);
        if (empty($device['typed']) && ($device['group']??'')==='switches')
            $reads['power']=(int)($device['read']??0);
        if ($motion && (int)($reads['motion']??0)<=0)
            $reads['motion']=iah_archive_discover_source((int)($device['archiveSourceId']??0),'motion',$inventory);
        foreach ($motion?['motion']:['power','status'] as $role) {
            $id=(int)($reads[$role]??0);
            if ($id<=0 || !isset($inventory[$id])) continue;
            // A dimming value is not itself an ON/OFF transition.
            if ($id===($reads['brightness']??0)) {
                $type=(int)(IPS_GetVariable($id)['VariableType']??-1);
                if ($type!==0) continue;
            }
            $summary['archivedDevices']++;
            if (!isset($candidates[$id]) || strcmp((string)$device['id'],(string)$candidates[$id]['device']['id'])<0)
                $candidates[$id]=['device'=>$device,'upper'=>(int)($inventory[$id]['LastTime']??0)];
            break;
        }
    }
    // Unknown upper bounds first. Once the next archived value is older
    // than the winner, no later candidate can overtake it.
    uasort($candidates,static fn(array $a,array $b):int=>
        (($b['upper']?:PHP_INT_MAX)<=>($a['upper']?:PHP_INT_MAX))
        ?: strcmp((string)$a['device']['id'],(string)$b['device']['id']));
    $winnerKey=null;
    $queryEnd=time();
    foreach ($candidates as $id=>$candidate) {
        $winner=(int)($summary['mostRecent']['timestamp']??0);
        if ($winner>0 && $candidate['upper']>0 && $candidate['upper']<$winner) break;
        if (microtime(true)>=$deadline) {$summary['partial']=true;break;}
        $device=$candidate['device'];
        $summary['queriedVariables']++;
        try {
            $end=$queryEnd;
            for ($page=0;$page<4;$page++) {
                if (microtime(true)>=$deadline) {$summary['partial']=true;break;}
                $values=AC_GetLoggedValues($archiveId,$id,$winner,$end,100);
                if (!is_array($values)) {$summary['partial']=true;break;}
                if ($values===[]) break;
                foreach ($values as $row) {
                    $at=(int)($row['TimeStamp']??0);
                    if ($at<=0 || $at<$winner) continue;
                    $value=$row['Value']??null;
                    $mapping=(array)($device['stateMapping']??[]);
                    $onKey=$motion&&array_key_exists('motion',$mapping)?'motion':'on';
                    if (array_key_exists($onKey,$mapping)) {
                        $expected=$mapping[$onKey];
                        $on=$expected===$value || (is_numeric($expected) && is_numeric($value)
                            && (float)$expected===(float)$value);
                    } else {
                        $profile=iah_ai_profile_label($id,$value);
                        $normalized=iah_rc_norm((string)($profile??(is_string($value)?$value:'')));
                        $activeMotion=$motion && in_array($normalized,
                            ['bewegung','bewegung erkannt','praesenz','anwesend','motion','detected'],true);
                        $on=$activeMotion || ($profile!==null?iah_ai_binary_feedback($profile)
                            :iah_ai_binary_feedback($value,true))==='an';
                    }
                    if (!$on) continue;
                    $deviceKey=(string)$device['id'];
                    if ($at>$winner || $winnerKey===null || ($at===$winner && strcmp($deviceKey,$winnerKey)<0)) {
                        $winnerKey=$deviceKey;
                        $summary['mostRecent']=['name'=>$device['name'],'room'=>$device['room'],
                            'timestamp'=>$at,'at'=>date('c',$at)];
                    }
                    continue 3;
                }
                if (count($values)<100) break;
                $last=end($values);
                $earliest=(int)($last['TimeStamp']??0);
                if ($earliest<=$winner && $winner>0) break;
                if ($earliest<=0 || $earliest>=$end || $page===3) {
                    $summary['partial']=true;
                    break;
                }
                $end=$earliest-1;
            }
        } catch (Throwable $error) {$summary['partial']=true;}
    }
    return $summary;
}

/**
 * Uses only devices already authorized by the productive RoomsCatalog.
 * A motion device with an empty binding can resolve a uniquely archived
 * Boolean child beneath its own discoverySourceId without modifying EDIT/PROD.
 */
function iah_archive_query(array $devices,array $args,string $spoken,int $archiveId,?float $deadline=null): array
{
    if (!iah_archive_valid($archiveId))
        return ['ok'=>false,'error'=>'archive_not_configured',
            'message'=>'Archive Control in den Alexa-Modul-Einstellungen auswählen.'];
    $inventory=iah_archive_inventory($archiveId);
    if ($inventory===[])
        return ['ok'=>false,'error'=>'archive_empty',
            'message'=>'Im gewählten Archiv sind keine aufgezeichneten Variablen erkennbar.'];
    $op=(string)($args['operation']??'last_active');
    if (!in_array($op,['last_active','last_change','count_active','duration_active','history','stats'],true))
        return ['ok'=>false,'error'=>'invalid_operation'];
    $property=(string)($args['property']??'');
    if ($property!=='' && $property!=='activity'
        && !array_key_exists($property,RCCDeviceTypeRegistry::fields()))
        return ['ok'=>false,'error'=>'invalid_property'];
    $period=(string)($args['period']??'');
    if (!in_array($period,['all','today','yesterday','vorgestern','7d','30d','90d','this_week','last_week','this_month','last_month'],true))
        $period=in_array($op,['count_active','duration_active'],true)?'today':'all';
    $period=iah_archive_spoken_period($spoken)??$period;
    [$start,$end]=iah_archive_period($period);
    $statistic=(string)($args['statistic']??'range');
    if(!in_array($statistic,['min','max','range'],true))$statistic='range';
    $filters=[];
    foreach (['deviceKey','name','room','floor','domain','group','type'] as $field)
        if (isset($args[$field]) && is_scalar($args[$field]))
            $filters[$field]=(string)$args[$field];
    if ($property==='motion' || preg_match('/bewegung|bewegungsmelder|motion|praesenz|präsenz/ui',$spoken)) {
        // Never apply a motion event query to lights or blinds.
        $filters['type']='motion';
        if ($property==='')$property='motion';
    }
    if ($property==='') {
        if (preg_match('/temperatur|frost|kalt|warm/ui',$spoken))$property='temperature';
        elseif (preg_match('/licht|lampe|beleuchtung/ui',$spoken))$property='power';
        elseif (preg_match('/fenster|tür|tuer/ui',$spoken))$property='open';
    }
    if(!empty($args['roomTemperature'])) {
        $devices=iah_archive_room_temperature_devices($devices);
        // Keep only actual room values; the statistic is over published rooms.
    }
    if(!empty($args['roomLighting'])) {
        $devices=array_filter($devices,static fn($d)=>($d['domain']??'')==='licht'&&in_array($d['type']??'',['light','dimmer','switches','dimmers','status'],true));
    }
    $found=iah_rc_find($devices,$filters);
    $candidateCount=count($found);
    $resolveRole=static function(array $device)use($property):string{
        if($property==='activity')return ($device['type']??'')==='motion'?'motion':'power';
        if($property==='open' && in_array($device['type']??'',['door','window'],true)
            && empty($device['reads']['open']) && !empty($device['reads']['status']))return 'status';
        if($property!=='')return $property;
        if(($device['type']??'')==='motion')return 'motion';
        $roles=array_diff(array_keys((array)($device['reads']??[])),['action','control','commandValue','targetPosition','targetTemperature']);
        return count($roles)===1?(string)reset($roles):'';
    };
    // Filter actual archived read roles BEFORE deciding whether a question is too broad.
    $roles=[];$notArchived=[];
    foreach ($found as $key=>$device) {
        $role=$resolveRole($device);
        if ($role==='') {
            $notArchived[]=['name'=>$device['name'],'reason'=>'property_ambiguous_or_command'];
            unset($found[$key]);continue;
        }
        // A requested property must be a readable role, never a command/target.
        if(in_array($role,['action','control','commandValue','targetPosition','targetTemperature'],true)){
            unset($found[$key]);continue;
        }
        $id=(int)($device['reads'][$role]??0);
        if($id<=0&&$role==='power'&&!empty($args['roomLighting'])&&empty($device['typed'])
            && in_array($device['group']??'',['switches','status'],true))$id=(int)($device['read']??0);
        if ($id<=0&&$role==='temperature'&&!empty($device['legacyTemperatureRead']))$id=(int)($device['read']??0);
        if ($id<=0&&$role==='motion') $id=iah_archive_discover_source((int)($device['archiveSourceId']??0),$role,$inventory);
        if ($id<=0&&$role==='state')$id=(int)($device['read']??0);
        if ($id<=0&&$role==='status'&&($device['type']??'')==='motion')$id=(int)($device['reads']['motion']??0);
        if ($id<=0) {
            // Unrelated devices are not missing archive sources in a broad property query.
            if(!empty($args['roomLighting'])||!empty($args['roomTemperature'])||!empty($filters['name'])||!empty($filters['deviceKey'])||!empty($filters['type']))
                $notArchived[]=['name'=>$device['name'],'reason'=>'feedback_role_missing'];
            unset($found[$key]);continue;
        }
        if(isset($roles[$id])){unset($found[$key]);continue;}
        $roles[$id]=true;
        if (!isset($inventory[$id])) {
            $notArchived[]=['name'=>$device['name'],'reason'=>'no_archived_feedback'];
            unset($found[$key]);
        }
    }
    if ($found===[] && ($filters!==[]||!empty($args['roomTemperature'])||!empty($args['roomLighting'])))
        return ['ok'=>true,'operation'=>$op,'property'=>$property,'period'=>$period,
            'statistic'=>$statistic,'powerFailure'=>!empty($args['powerFailure']),'queriedVariables'=>0,'missingCount'=>count($notArchived),
            'candidateDevices'=>$candidateCount,'matchedDevices'=>0,'foundHistory'=>0,
            'missing'=>$notArchived,'partial'=>$notArchived!==[],
            'message'=>$notArchived!==[]?'Für passende freigegebene Geräte fehlt die Archivaufzeichnung.':'Kein entsprechend für KI-Lesezugriff freigegebenes Gerät im RoomsCatalog gefunden.'];
    if (count($found)>30 && $property==='' && empty($filters['name']) && empty($filters['deviceKey'])
        && empty($filters['room']) && empty($filters['type']))
        return ['ok'=>false,'error'=>'too_many_devices','matches'=>count($found),
            'message'=>'Bitte Raum oder Gerät eingrenzen.'];
    $maxDevices=count($found);
    $maxResult=max(1,min(10,(int)($args['limit']??5)));
    $rows=[];$missing=$notArchived;$searched=0;$partial=$notArchived!==[];$mostRecent=null;
    $started=microtime(true);$deadline=min($deadline??INF,$started+2.0);
    foreach (array_slice($found,0,$maxDevices) as $dev) {
        if (microtime(true)>=$deadline) {
            $partial=true;break;
        }
        $role=$resolveRole($dev);
        if ($role==='' || in_array($role,['action','control','commandValue'],true)) {
            $missing[]=['name'=>$dev['name'],'reason'=>'property_ambiguous_or_command'];
            continue;
        }
        $variableId=(int)($dev['reads'][$role]??0);
        if($variableId<=0&&$role==='power'&&!empty($args['roomLighting'])&&empty($dev['typed'])
            && in_array($dev['group']??'',['switches','status'],true))$variableId=(int)($dev['read']??0);
        if ($variableId<=0 && $role==='temperature'&&!empty($dev['legacyTemperatureRead']))$variableId=(int)($dev['read']??0);
        if ($variableId<=0 && $role==='motion')
            $variableId=iah_archive_discover_source(
                (int)($dev['archiveSourceId']??0),$role,$inventory);
        if ($variableId<=0 && $role==='status' && isset($dev['reads']['motion'])
            && ($dev['type']??'')==='motion')
            $variableId=(int)$dev['reads']['motion'];
        if ($variableId<=0 && $role==='state' && (int)($dev['read']??0)>0)
            $variableId=(int)$dev['read'];
        if ($variableId<=0 || !isset($inventory[$variableId])) {
            $missing[]=['name'=>$dev['name'],'reason'=>'no_archived_feedback',
                'sourceId'=>(int)($dev['archiveSourceId']??0)];
            continue;
        }
        $searched++;
        $dev['reads'][$role]=$variableId;
        $entry=['deviceKey'=>$dev['id'],'name'=>!empty($args['roomTemperature'])?$dev['room']:$dev['name'],'room'=>$dev['room'],
            'property'=>$role,'unit'=>(string)($dev['archiveUnit']??match($role){
                'temperature'=>'°C','humidity','batteryLevel','soilMoisture','brightness','position'=>'%',
                'powerWatts'=>'W','energy'=>'kWh','illuminance'=>'lx',default=>''
            }),'firstArchivedAt'=>isset($inventory[$variableId]['FirstTime'])
                ? date('c',(int)$inventory[$variableId]['FirstTime']):null,
            'lastArchivedAt'=>isset($inventory[$variableId]['LastTime'])
                ? date('c',(int)$inventory[$variableId]['LastTime']):null,
            'loggingActive'=>(bool)($inventory[$variableId]['AggregationActive']??false)];
        try {
            if ($op==='stats') {
                // Symcon counter aggregation is based on differences, not absolute readings.
                if(function_exists('AC_GetAggregationType')&&AC_GetAggregationType($archiveId,$variableId)===1){
                    $missing[]=['name'=>$dev['name'],'reason'=>'counter_requires_delta_query'];$partial=true;continue;
                }
                if (!function_exists('AC_GetAggregatedValues')) {
                    $missing[]=['name'=>$dev['name'],'reason'=>'aggregates_unavailable'];continue;
                }
                $agg=[];$pageEnd=$end;
                // Daily summaries are paginated; never silently truncate a month or a long interval.
                for($page=0;$page<12;$page++){
                    if(microtime(true)>=$deadline){$partial=true;$entry['incomplete']=true;break;}
                    $batch=AC_GetAggregatedValues($archiveId,$variableId,1,$start,$pageEnd,31);
                    if(!is_array($batch)||$batch===[])break;
                    usort($batch,static fn($a,$b):int=>(int)($b['TimeStamp']??0)<=>(int)($a['TimeStamp']??0));
                    foreach($batch as $day)if(is_array($day))$agg[(int)($day['TimeStamp']??0)]=$day;
                    if(count($batch)<31)break;
                    $earliest=(int)(end($batch)['TimeStamp']??0);
                    if($earliest<=max(1,$start))break;
                    if($earliest>=$pageEnd||$page===11){$partial=true;$entry['incomplete']=true;break;}
                    $pageEnd=$earliest-1;
                }
                $agg=array_values($agg);
                if(!empty($args['roomTemperature'])&&$start>0){
                    $days=[];$zone=new DateTimeZone('Europe/Vienna');
                    foreach($agg as $day)$days[(new DateTimeImmutable('@'.(int)$day['TimeStamp']))->setTimezone($zone)->format('Y-m-d')]=true;
                    for($date=(new DateTimeImmutable('@'.$start))->setTimezone($zone)->setTime(0,0);$date->getTimestamp()<=$end;$date=$date->modify('+1 day')){
                        if(!isset($days[$date->format('Y-m-d')])){$partial=true;$entry['incomplete']=true;break;}
                    }
                }
                if (!is_array($agg) || $agg===[]) {
                    $missing[]=['name'=>$dev['name'],'reason'=>'no_statistics'];continue;
                }
                $mins=[];$maxs=[];
                foreach($agg as $day){
                    if(!is_array($day))continue;
                    if(is_numeric($day['Min']??null))$mins[]=(float)$day['Min'];
                    if(is_numeric($day['Max']??null))$maxs[]=(float)$day['Max'];
                }
                if($mins!==[]&&$maxs!==[])$entry['range']=['min'=>min($mins),'max'=>max($maxs)];
                $entry['dailyAggregates']=array_slice(array_map(
                    static fn(array $v):array=>['date'=>date('Y-m-d',(int)($v['TimeStamp']??0)),
                        'avg'=>$v['Avg']??null,'min'=>$v['Min']??null,'max'=>$v['Max']??null],
                    array_filter($agg,'is_array')),0,$maxResult);
                $entry['note']='Voraggregierte Tageswerte; keine Einzelereignisse.';
            } else {
                $events=[];$endPage=$end;$scanLimit=$op==='history'?$maxResult:
                    (in_array($op,['count_active','duration_active'],true)?(10 * 1000):250);
                $pages=$op==='last_active'?4:1;
                $sawMatch=false;$rowsScanned=0;$countSamples=[];
                for ($page=0;$page<$pages;$page++) {
                    if(microtime(true)>=$deadline){$entry['incomplete']=true;$partial=true;break;}
                    $values=AC_GetLoggedValues($archiveId,$variableId,$start,$endPage,$scanLimit);
                    if (!is_array($values) || $values===[])break;
                    $rowsScanned+=count($values);
                    foreach ($values as $v) {
                        if (!is_array($v))continue;
                        $at=(int)($v['TimeStamp']??0);
                        if ($at<=0)continue;
                        $raw=$v['Value']??null;
                        $activeState=iah_archive_activity_state($raw,$dev,$role);
                        $active=$activeState===true;
                        if(in_array($op,['last_active','count_active','duration_active'],true)&&$activeState===null){
                            $entry['incomplete']=true;$partial=true;
                        }
                        if (in_array($op,['count_active','duration_active'],true)) $countSamples[$at][]=$raw;
                        if ($op==='duration_active')continue;
                        if (in_array($op,['last_active','count_active'],true) && !$active)
                            continue;
                        $sawMatch=true;
                        $events[]=['at'=>date('c',$at),'timestamp'=>$at,
                            'value'=>iah_archive_safe_value($raw)];
                        if ($op==='last_change'||$op==='last_active'||$op==='history'
                            && count($events)>=$maxResult)break;
                    }
                    if ($op!=='last_active' || $sawMatch || count($values)<$scanLimit)break;
                    $last=end($values);
                    $earliest=(int)($last['TimeStamp']??0);
                    if ($earliest<=max(1,$start)||$earliest>=$endPage)break;
                    $endPage=$earliest-1;
                }
                if ((in_array($op,['count_active','duration_active'],true) && $rowsScanned>=(10 * 1000))
                    || ($op==='last_active' && !$sawMatch && $rowsScanned>=1000)) {
                    $entry['incomplete']=true;$partial=true;
                }
                if ($op==='duration_active'||!empty($args['roomLighting'])) {
                    // Duration from archived transitions and a confirmed boundary state.
                    // Unknown coverage is not assumed to be inactive.
                    $before=$start>0?AC_GetLoggedValues($archiveId,$variableId,0,$start-1,1):[];
                    $previous=isset($before[0])?iah_archive_activity_state($before[0]['Value']??null,$dev,$role):null;
                    $entry['boundaryActive']=$previous;
                    $cursor=$start;$seconds=0;$activeIntervals=[];$incomplete=$start<=0||$previous===null
                        ||$rowsScanned>=(10 * 1000)||!empty($entry['incomplete']);
                    ksort($countSamples,SORT_NUMERIC);
                    if($rowsScanned>=(10 * 1000)&&$countSamples!==[]){
                        $cursor=max($start,(int)array_key_first($countSamples));$previous=null;
                    }
                    foreach($countSamples as $at=>$samples){
                        $at=(int)$at;
                        if($previous===true&&$cursor>0&&$at>$cursor){$seconds+=$at-$cursor;$activeIntervals[]=[$cursor,$at];}
                        $states=array_map(static fn($v)=>iah_archive_activity_state($v,$dev,$role),$samples);
                        $previous=in_array(null,$states,true)||count(array_unique($states,SORT_REGULAR))!==1?null:(bool)reset($states);
                        if($previous===null)$incomplete=true;
                        $cursor=$at;
                    }
                    $intervalEnd=in_array($period,['yesterday','vorgestern','last_week','last_month'],true)?$end+1:$end;
                    if($previous===true&&$cursor>0&&$intervalEnd>$cursor){$seconds+=$intervalEnd-$cursor;$activeIntervals[]=[$cursor,$intervalEnd];}
                    // A disabled logger or unknown initial state cannot establish complete duration.
                    if(empty($entry['loggingActive'])){$incomplete=true;$seconds=0;$activeIntervals=[];}
                    if(!empty($args['roomLighting']))$entry['activeIntervals']=$activeIntervals;
                    $entry['durationSeconds']=$incomplete?null:$seconds;
                    $entry['durationLowerBoundSeconds']=$seconds;
                    if($incomplete){$entry['incomplete']=true;$partial=true;}
                }elseif ($op==='count_active') {
                    // Count distinct documented active phases, never repeated active updates.
                    $before=$start>0?AC_GetLoggedValues($archiveId,$variableId,0,$start-1,1):[];
                    $previous=is_array($before)&&isset($before[0])?iah_archive_activity_state($before[0]['Value']??null,$dev,$role):null;
                    $incomplete=$rowsScanned>=(10 * 1000)||empty($entry['loggingActive'])||!empty($entry['incomplete'])||($start>0&&$previous===null);
                    $count=0;ksort($countSamples,SORT_NUMERIC);
                    foreach ($countSamples as $at=>$samples) {
                        $states=array_map(static fn($v)=>iah_archive_activity_state($v,$dev,$role),$samples);
                        if(in_array(null,$states,true)||count(array_unique($states,SORT_REGULAR))!==1){$previous=null;$incomplete=true;continue;}
                        $active=(bool)reset($states);
                        if($active&&($previous===false||($previous===null&&$start===0&&$count===0&&empty($args['powerFailure']))))$count++;
                        $previous=$active;
                    }
                    $entry['count']=$incomplete?null:$count;
                    $entry['countLowerBound']=$count;
                    if($incomplete){$entry['incomplete']=true;$partial=true;}
                } else {
                    $entry['events']=array_slice($events,0,$maxResult);
                    if ($events!==[] && ($mostRecent===null
                        || $events[0]['timestamp']>$mostRecent['timestamp']))
                        $mostRecent=['name'=>$dev['name'],'room'=>$dev['room'],
                            'timestamp'=>$events[0]['timestamp'],'at'=>$events[0]['at']];
                }
            }
            $rows[]=$entry;
        } catch(Throwable $err) {
            $partial=true;$missing[]=['name'=>$dev['name'],'reason'=>'archive_read_failed','errorType'=>get_class($err)];
        }
    }
    $roomActivity=null;
    if(!empty($args['roomLighting'])) {
        $roomActivity=iah_archive_room_activity($rows,$start);
        $roomActivity['label']=(string)($args['roomLabel']??'Raum');
        foreach($rows as &$row)unset($row['activeIntervals'],$row['boundaryActive']);
        unset($row);
    }
    // No IPS IDs or raw token-like strings are transmitted to OpenAI.
    return ['ok'=>true,'archiveConfigured'=>true,'operation'=>$op,
        'property'=>$property,'period'=>$period,'statistic'=>$statistic,
        'powerFailure'=>!empty($args['powerFailure']),'roomActivity'=>$roomActivity,
        'candidateDevices'=>$candidateCount,'matchedDevices'=>count($found),'queriedVariables'=>$searched,
        'shown'=>count($rows),'foundHistory'=>count(array_filter($rows,
            static fn(array $r):bool=>!empty($r['events']) || !empty($r['dailyAggregates'])
                || array_key_exists('count',$r) || array_key_exists('durationSeconds',$r))),
        'mostRecent'=>$mostRecent,
        'partial'=>$partial || $searched<count($found) || $missing!==[],
        'devices'=>array_slice($rows,0,$maxDevices),
        'missingCount'=>count($missing),'missing'=>array_slice($missing,0,15),
        'note'=>'Archiv protokolliert WERTAENDERUNGEN, nicht jede Bewegungsaktualisierung. '
            .'Bewegung erkannt nur aus explizitem aktivem Ereignis, nicht aus letzter Aenderung.'];
}
