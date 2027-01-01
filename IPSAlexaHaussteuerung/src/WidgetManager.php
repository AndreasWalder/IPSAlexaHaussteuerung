<?php
declare(strict_types=1);
require_once __DIR__.'/../../libs/JalousieCore.php';
require_once __DIR__.'/../../libs/BlindScenes.php';

/** Pure normalization, status projection and authorization for the APL widgets. */
final class IAHWidgetManager
{
    public const NAMESPACE = 'iah.home.widgets';
    public const PACKAGES = ['IAHJalousien'=>'blinds','IAHLicht'=>'lights','IAHHausmusik'=>'music','IAHAllgemein'=>'general'];
    public const FLOORS = ['OG'=>'Obergeschoss','EG'=>'Erdgeschoss','KG'=>'Keller','ALL'=>'Ganzes Haus'];
    public const ACTIONS = ['blinds'=>['Auf','Zu','Beschatten','Mitte','Lüften','Stop'],'lights'=>['Ein','Aus']];

    public const BLIND_SCENES = ['open','close','shade','middle','vent','stop'];
    public static function extendedBlindActionsAvailable(): bool
    {
        return function_exists('ACSWebHook_GetWidgetActionContractVersion');
    }
    public static function layout(mixed $value): string
    {
        return in_array($value,['auto','compact','normal','large'],true)?$value:'auto';
    }

    public static function blindFloorVisible(string $floor): bool
    {
        return in_array($floor,['OG','EG','ALL','MODE'],true);
    }

    public static function slots(): array
    {
        $slots=[];
        foreach(self::ACTIONS as $kind=>$actions)
            foreach(self::FLOORS as $floor=>$label)
                foreach($actions as $i=>$action)
                    $slots['WidgetRule_'.$kind.'_'.$floor.'_'.$i]=[$kind,$floor,$label,$action];
        // House mode is available in the blinds widget, separate from floor commands.
        $slots['WidgetRule_blinds_MODE_0']=['blinds','MODE','Hausmodus','Tag'];
        $slots['WidgetRule_blinds_MODE_1']=['blinds','MODE','Hausmodus','Nacht'];
        return $slots;
    }

    /** A mode status must match a deliberately selected, typed actual value. */
    public static function modeStatus(mixed $actual,string $dayJson,string $nightJson): string
    {
        if(!is_bool($actual)&&!is_int($actual)&&!is_string($actual))return 'unknown';
        try {
            $day=json_decode($dayJson,true,8,JSON_THROW_ON_ERROR);
            $night=json_decode($nightJson,true,8,JSON_THROW_ON_ERROR);
        } catch(Throwable $e){return 'unknown';}
        if(gettype($day)!==gettype($night)||$day===$night||gettype($actual)!==gettype($day))return 'unknown';
        return $actual===$day?'day':($actual===$night?'night':'unknown');
    }

    public static function mode(array $config,array $rules,bool $allow,mixed $actual,string $dayJson,string $nightJson): array
    {
        $result=['status'=>self::modeStatus($actual,$dayJson,$nightJson)];
        foreach([0,1] as $i) {
            $r=$allow?self::rule($rules,(string)($config['WidgetRule_blinds_MODE_'.$i]??'')):null;
            $result['action'.$i]=$r!==null;
            $result['hash'.$i]=$r['hash']??'';
        }
        return $result;
    }

    /** Central HouseMode is authoritative even when unknown; never fall back to a
     * pilot controller or legacy variable while a central instance exists. */
    public static function effectiveMode(array $config,array $rules,bool $allow,?array $central,mixed $legacy,string $dayJson,string $nightJson): array
    {
        if($central===null)return self::mode($config,$rules,$allow,$legacy,$dayJson,$nightJson);
        $actual=!empty($central['known'])&&in_array($central['mode']??null,['day','night'],true)?$central['mode']:null;
        return self::mode($config,$rules,$allow,$actual,'"day"','"night"');
    }

    /** Only a fresh controller snapshot matching this exact PROD catalog is consumed. */
    public static function controllerReport(mixed $raw,int $catalogId,string $hash,int $now): array
    {
        if(!is_string($raw)||strlen($raw)>2*1024*1024||$catalogId<=0||$hash==='')return [];
        $report=json_decode($raw,true);
        if(!is_array($report)||($report['schema']??0)!==1||($report['catalogId']??0)!==$catalogId
            ||($report['catalogHash']??'')!==$hash||!is_int($report['at']??null)
            ||$report['at']>$now+60||$now-$report['at']>180
            ||!in_array($report['mode']??'', ['analysis_only','manual'],true)||!is_array($report['items']??null))return [];
        return $report;
    }

    /** Use the new controller's KNX position feedback, never its position command or old catalog reference. */
    private static function closeLabel(array $item,int $position,int $now):string
    {
        if(!is_int($item['closedPosition']??null)||abs($position-$item['closedPosition'])>2)return '';
        $age=$now-($item['states']['positionFeedback']['updated']??0);
        $tiltAge=$now-($item['states']['tiltFeedback']['updated']??0);
        $angle=IAHJalousieCore::percent($item['tilt']??null);
        $hasSlats=!empty($item['ids']['tiltSet']);
        if($age<0||$age>300)return 'Stand alt · '.$position.' %'.($hasSlats&&$angle!==null?' / '.$angle.' %':'');
        if(!$hasSlats)return 'Position erreicht';
        if(!is_int($item['closedTilt']??null)||$angle===null||$tiltAge<0||$tiltAge>300)return 'Position erreicht · Lamellen prüfen';
        return abs($angle-$item['closedTilt'])>2?'Lamellen offen · '.$angle.' %':'Vollständig geschlossen';
    }

    private static function closeSummary(array $labels):string
    {
        if(!$labels)return '';
        $open=$full=$old=0;
        foreach($labels as $label){
            if(str_starts_with($label,'Lamellen offen'))++$open;
            if(str_starts_with($label,'Stand alt'))++$old;
            if(in_array($label,['Vollständig geschlossen','Position erreicht'],true))++$full;
        }
        if($open)return 'Lamellen offen · '.$open.($old?' · '.$old.' alt':'');
        if($old)return 'Stand alt · '.$old;
        if(in_array('',$labels,true))return '';
        return $full===count($labels)?'Vollständig geschlossen':'Position erreicht · Lamellen prüfen';
    }

    public static function controllerSummary(array $report,string $floor): string
    {
        if(!$report)return 'Status nicht aktuell';
        $values=[];$unknown=0;$candidate=false;$labels=[];
        foreach($report['items'] as $item){
            if(!is_array($item)||($floor!=='ALL'&&self::floor((string)($item['floor']??''))!==$floor))continue;
            if(IAHJalousieCore::directOnly($item))continue;
            $value=$item['position']??null;$id=$item['ids']['positionFeedback']??0;
            if(!is_int($id)||$id<=0||(!is_int($value)&&!is_float($value))||$value<0||$value>100
                ||in_array('position_feedback_unverified',$item['issues']??[],true)
                ||in_array('feedback_command_same',$item['issues']??[],true)){++$unknown;continue;}
            if(isset($values[$id]))continue;
            $values[$id]=$value;
            $labels[]=self::closeLabel($item,(int)round($value),time());
            if(empty($item['reviewed'])||in_array('mapping_not_confirmed_or_changed',$item['activationBlockers']??[],true))$candidate=true;
        }
        if(!$values)return $unknown?'Status unbekannt':'Keine Rückmeldung';
        if(!$unknown&&!$candidate&&($summary=self::closeSummary($labels))!=='')return $summary;
        return round(array_sum($values)/count($values)).' % Ø Position'.($candidate?' (ungeprüft)':'').($unknown?' · '.$unknown.' unbekannt':'');
    }

    public static function floor(string $s): string
    {
        return match(strtoupper(trim($s))) {
            'OG','OBERGESCHOSS'=>'OG','EG','ERDGESCHOSS'=>'EG','KG','UG','KELLER','UNTERGESCHOSS'=>'KG',
            default=>strtoupper(trim($s))
        };
    }

    /** Only explicit status roles; never a control variable as fallback for blind position. */
    public static function statusIds(array $catalog): array
    {
        $ids=['blinds'=>[],'lights'=>[]];
        foreach((array)($catalog['rooms']??$catalog) as $key=>$room) {
            if(!is_array($room)||in_array($key,['global','laptop'],true)||!empty($room['aiTestRoom']))continue;
            $domains=(array)($room['domains']??[]);
            foreach(['blinds'=>'jalousie','lights'=>'licht'] as $kind=>$domain) {
                $d=(array)($domains[$domain]??[]);
                $groups=$kind==='blinds'?[$d]:[(array)($d['switches']??[]),(array)($d['dimmers']??[])];
                foreach($groups as $group) foreach($group as $entry) {
                    if(!is_array($entry))continue;
                    $floor=self::floor((string)($entry['floor']??$room['floor']??''));
                    $ai=(array)($entry['ai']??[]);
                    $v=(array)($ai['variables']??[]);
                    $typed=(int)($ai['version']??0)===1;
                    if($kind==='blinds') {
                        $id=(int)(($typed?($v['position']??null):null)??$entry['lesen']??$entry['posRead']??0);
                        if(in_array($id,[(int)($v['targetPosition']??0),(int)($v['action']??0),(int)($entry['wert']??0)],true))$id=0;
                    } else {
                        $id=(int)(($typed?($v['power']??null):null)??$entry['state']??$entry['stateRead']??0);
                        if(in_array($id,[(int)($v['control']??0),(int)($entry['toggle']??0)],true))$id=0;
                    }
                    if($id<=0)continue;
                    // Identical status references (Hue/KNX group) count only once.
                    if(!isset($ids[$kind][$id]))$ids[$kind][$id]=$floor;
                    elseif($ids[$kind][$id]!==$floor)$ids[$kind][$id]='';
                }
            }
        }
        return $ids;
    }

    public static function hallText110(): ?string
    {
        if(!function_exists('ILS_HallPresentation110')||!function_exists('IPS_GetInstanceListByModuleID'))return null;
        try{
            $ids=IPS_GetInstanceListByModuleID('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}');
            return count($ids)===1?(string)ILS_HallPresentation110($ids[0]):null;
        }catch(Throwable $e){return 'Unbekannt';}
    }

    public static function overview112(string $catalogHash):?array
    {
        if(!function_exists('ILS_OverviewPresentation112')||!function_exists('IPS_GetInstanceListByModuleID'))return null;
        try{
            $ids=IPS_GetInstanceListByModuleID('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}');
            if(count($ids)!==1||$catalogHash==='')return [];
            return json_decode(ILS_OverviewPresentation112($ids[0],$catalogHash),true)?:[];
        }catch(Throwable $e){return [];}
    }

    public static function summary(array $ids,string $kind,string $floor,callable $read): string
    {
        if($kind==='lights'&&array_key_exists('overview112',$ids)&&is_array($ids['overview112'])){
            $v=$ids['overview112']['floors'][$floor]['text']??'Lichtstatus nicht aktuell';
            if(in_array($floor,['ALL','OG'],true))foreach($ids['overview112']['items']??[] as $item)
                if(($item['key']??'')==='wled-hall'){$v.=' · WLED Gang: '.$item['state'];break;}
            if(in_array($floor,['ALL','EG'],true)&&isset($ids['overview112']['livingRoom124']['combined'])){
                $l=$ids['overview112']['livingRoom124'];
                $v.=' · Wohnzimmer Hue: '.$l['combined']['state'].' · KNX Decke: '.$l['ceiling']['state'];
            }elseif($floor==='EG')foreach($ids['overview112']['special122']??[] as $special){
                if(($special['kind']??'')!=='hue')continue;
                $value=$special['value']??null;
                $v.=' · Hue: '.(!is_bool($value)?'offen':($value?'EIN':'AUS').(($special['quality']??'')==='knx_power_off'?' (KNX)':' (nativ)'));
                break;
            }
            return $v;
        }
        $values=[];$unknown=0;
        foreach($ids[$kind]??[] as $id=>$f) {
            if($floor!=='ALL' && $f!==$floor)continue;
            $v=$read((int)$id);
            if($kind==='lights' && is_bool($v))$values[]=$v;
            elseif($kind==='blinds' && (is_int($v)||is_float($v)) && $v>=0 && $v<=100)$values[]=(float)$v;
            else ++$unknown;
        }
        $hall=$kind==='lights'&&in_array($floor,['ALL','OG'],true)?self::hallText110():null;
        $extra=$hall!==null?' · WLED Gang: '.$hall:'';
        if(!$values)return ($unknown?'Status unbekannt':'Keine Rückmeldung').$extra;
        if($kind==='lights')$label=count(array_filter($values)).'/'.count($values).' an';
        else $label=round(array_sum($values)/count($values)).' % Ø Position';
        return $label.($unknown?' · '.$unknown.' unbekannt':'').$extra;
    }

    /** Project only real PROD blind entries. Fixed navigation pages carry no actuator IDs.
     * Hashes bind the exact current native controller config, floor, scope and scene.
     * Commands are retained server-side and independently reconstructed on each tap. */
    public static function blindDetails(array $catalog,array $report,bool $controllerSelected,callable $read,
        int $controllerId=0,string $rawConfig='',string $catalogHash='',bool $extended=false): array
    {
        $live=IAHJalousieCore::catalogRows($catalog);
        $items=[];foreach($report['items']??[] as $item)if(is_array($item)&&is_string($item['ref']??null))$items[$item['ref']]=$item;
        $cfg=json_decode($rawConfig,true)?:[];$mappings=[];
        foreach(json_decode((string)($cfg['Mappings']??'[]'),true)?:[] as $m)
            if(is_array($m)&&is_string($m['ref']??null))$mappings[$m['ref']]=$m;
        $ready=$controllerSelected&&$controllerId>0&&$catalogHash!==''&&($report['mode']??'')==='manual'
            &&!empty($cfg['Active'])&&!empty($cfg['ControlEnabled'])&&!empty($cfg['OwnershipConfirmed']);
        $pages=[];$commands=[];$byFloor=[];
        foreach($live as $ref=>$entry){
            if(!in_array($entry['floor'],['EG','OG'],true))continue;
            $byFloor[$entry['floor']][$entry['room']][$ref]=$entry;
        }
        $office=$controllerSelected&&$controllerId>0&&$catalogHash!==''&&($report['mode']??'')==='analysis_only'
            &&!empty($cfg['Active'])&&!empty($cfg['OfficeOnly'])&&!empty($cfg['OfficeManualWidget'])
            &&empty($cfg['ControlEnabled'])&&empty($cfg['OwnershipConfirmed'])&&empty($cfg['WindOutput']);
        $actions=static function(string $floor,string $group,array $refs,array $definition=[])use($office,$ready,$mappings,$items,$live,$controllerId,$rawConfig,$catalogHash,$extended,&$commands):array{
            $result=[];$named=str_starts_with($group,'NAMED:');
            $program=isset($definition['targets']);
            foreach($program?[0=>'run',5=>'stop']:self::BLIND_SCENES as $i=>$scene){
                $ok=$ready&&$refs!==[]&&($i<3||$extended);$count=0;
                // ROOM uses exact catalog room key. Guard mixed floors / stale mappings explicitly.
                foreach([$live,$mappings,$items] as $source)foreach($source as $ref=>$entry)
                    if(IAHJalousieCore::selected($entry,$group)&&!in_array($ref,$refs,true))$ok=false;
                foreach($refs as $ref){
                    $m=$mappings[$ref]??null;$item=$items[$ref]??null;$entry=$live[$ref]??null;
                    $expected=$named?($entry['floor']??''):$floor;
                    if(!$m||!$item||!$entry||($m['room']??null)!==$entry['room']||($m['floor']??null)!==$expected
                        ||($m['legacyAction']??null)!==$entry['legacyAction']||($item['room']??null)!==$entry['room']
                        ||($item['floor']??null)!==$expected||empty($item['imported'])||($item['activationBlockers']??null)!==[]){$ok=false;continue;}
                    // Match controller scene semantics: non-shading rollers are skipped for room shade.
                    if($scene==='shade'&&($m['shadePolicy']??'none')==='none')continue;
                    $target=$named?IJSNamedScenes::target($m,$definition,$scene):IAHJalousieCore::target($m,$group,$scene);
                    if($target===null||($scene==='stop'&&empty($m['stop']))||($target['tilt']??null)!==null&&empty($m['tiltSet'])){$ok=false;continue;}
                    ++$count;
                }
                $hash=$ok&&$count?hash('sha256',serialize(['widget-blind-detail-v1',$controllerId,$rawConfig,$catalogHash,$floor,$group,$scene])):'';
                $key=false;
                if($office&&$extended&&$floor==='EG'&&count($refs)===1&&$group==='DEVICE:'.$refs[0]
                    &&(in_array($scene,['open','close','middle','stop'],true)||($scene==='vent'&&!empty($items[$refs[0]]['views']['office'])&&($items[$refs[0]]['views']['state']??'')==='linked'))){
                    $ref=$refs[0];
                    if(($live[$ref]['room']??'')==='buero'&&($items[$ref]['officeKey']??'')==='bereit'
                        &&($mappings[$ref]['legacyAction']??0)===28*1000+160&&($live[$ref]['legacyAction']??0)===28*1000+160){
                        $hash=hash('sha256',serialize(['office-key-v1',$controllerId,$rawConfig,$catalogHash,$group,$scene]));
                        $key=true;
                    }
                }
                $suffix=$scene==='run'?'Run':$i;
                $result['action'.$suffix]=$hash!=='';$result['hash'.$suffix]=$hash;
                if($hash!=='')$commands[$hash]=['label'=>$definition['title']??(str_starts_with($group,'ROOM:')?($live[$refs[0]]['roomLabel']??$group):($live[$refs[0]]['title']??$group)),'instance'=>$controllerId,'floor'=>$floor,'index'=>$i,'group'=>$group,'scene'=>$scene]+($key?['officeKey'=>true]:[]);
            }
            return $result;
        };
        foreach(['OG','EG'] as $floor){
            $rooms=$byFloor[$floor]??[];$floorRows=[];
            uasort($rooms,static fn($a,$b)=>strnatcasecmp((string)reset($a)['roomLabel'],(string)reset($b)['roomLabel']));
            foreach($rooms as $room=>$entries){
                $room=(string)$room;$title=(string)reset($entries)['roomLabel'];$page='R'.hash('sha256',$floor.'|'.$room);
                uasort($entries,static fn($a,$b)=>strnatcasecmp($a['title'],$b['title']));
                $devices=[];$positions=[];$groupRefs=[];$roomLabels=[];
                foreach($entries as $ref=>$entry){
                    $item=$items[$ref]??[];$value=null;$status='Keine Rückmeldung';
                    if($controllerSelected){
                        $status=$report?'Status unbekannt':'Status nicht aktuell';
                        $feedback=(int)($item['ids']['positionFeedback']??0);
                        if($feedback>0&&$feedback!==(int)($item['ids']['positionSet']??0)
                            &&($item['room']??null)===$entry['room']&&($item['floor']??null)===$floor
                            &&!in_array('position_feedback_unverified',$item['issues']??[],true)&&!in_array('feedback_command_same',$item['issues']??[],true))
                            $value=IAHJalousieCore::percent($item['position']??null);
                    }elseif($entry['catalogPosition']>0&&$entry['catalogPosition']!==$entry['legacyAction']){
                        $leaf=$catalog;foreach($entry['path'] as $segment)$leaf=is_array($leaf)?($leaf[$segment]??[]):[];
                        $vars=(array)($leaf['ai']['variables']??[]);
                        if(!in_array($entry['catalogPosition'],[(int)($vars['targetPosition']??0),(int)($vars['action']??0),(int)($leaf['wert']??0)],true))
                            $value=IAHJalousieCore::percent($read($entry['catalogPosition']));
                    }
                    $single=IAHJalousieCore::directOnly($entry);
                    if(!$single)$groupRefs[]=$ref;
                    if($value!==null){if(!$single)$positions[]=$value;$status=$value.' % Position'.($controllerSelected&&empty($item['reviewed'])?' (ungeprüft)':'');}
                    $name=preg_replace('/\s+\d+%\s*(?:\(B\))?$/u','',$entry['title'])??$entry['title'];
                    $short=preg_replace('/^'.preg_quote($title,'/').'\s+/iu','',$name);
                    if(is_string($short)&&trim($short)!=='')$name=$short;
                    $progress=$report['progress']['devices'][$ref]??null;
                    if($controllerSelected&&$progress&&($progress['at']??0)>=($report['at']??time())-15*60){
                        $status=$progress['label'].($value!==null?' · '.$value.' %':'');
                    }
                    $now=time();
                    $closed=$controllerSelected&&$value!==null?self::closeLabel($item,$value,$now):'';
                    if(!$single)$roomLabels[]=$closed;
                    if($closed!==''){
                        $status=$closed;
                        $moving=($progress['state']??'')==='pending';
                        if($moving)$status=$progress['label'].' · '.$status;
                        elseif(($progress['state']??'')==='feedback_timeout'&&($progress['at']??0)>=$now-900)$status.=' · Timeout';
                    }
                    if($single)$status.=' · Einzeln / eigene Szene';
                    $devices[]=['title'=>$name,'status'=>$status,'next'=>'','floor'=>$floor]
                        +$actions($floor,'DEVICE:'.$ref,[$ref]);
                }
                $summary=count($groupRefs).(count($groupRefs)<count($devices)?' in Gruppe':' Jalousien').($positions?' · '.round(array_sum($positions)/count($positions)).' % Ø':'');
                if(count($positions)<count($groupRefs))$summary.=' · '.(count($groupRefs)-count($positions)).' ohne Status';
                if(count($positions)===count($groupRefs)&&($closed=self::closeSummary($roomLabels))!=='')$summary=$closed;
                if(count($groupRefs)<count($devices))$summary.=' · Tür separat';
                $floorRows[]=['title'=>$title,'status'=>$summary,'next'=>$page,'floor'=>$floor]
                    +$actions($floor,'ROOM:'.$room,$groupRefs);
                $pages[$page]=['title'=>$title,'parent'=>$floor,'rows'=>$devices];
            }
            $pages[$floor]=['title'=>self::FLOORS[$floor],'parent'=>'home','rows'=>$floorRows];
        }
        $scenes=[];$hint='Keine Szenen konfiguriert';
        try{
            foreach(IJSNamedScenes::read((string)($cfg['NamedScenes']??'[]'),$mappings,
                (string)($cfg['ScenePrograms']??'[]'),(string)($cfg['SceneProfiles']??'[]')) as $group=>$def){
                $buttons=$actions('ALL',$group,$def['refs'],$def);
                // Programs expose Run and Stop only. Stop alone cannot start a program.
                $program=isset($def['targets']);
                $active=$program?!empty($buttons['actionRun']):in_array(true,$buttons,true);
                $scenes[]=['program'=>$program,'title'=>$def['title'],'status'=>($report['progress']['scenes'][$group]['label']??(count($def['refs']).' zugeordnet')).($active?'':' · gesperrt'),
                    'floor'=>'ALL','next'=>'','scope'=>'scene']+$buttons;
            }
        }catch(InvalidArgumentException $e){$hint='Szenenliste prüfen';}
        if($rawConfig==='')$hint='Detailfreigabe prüfen';
        $pages['SCENES']=['title'=>'Szene','parent'=>'home','rows'=>$scenes,'hint'=>$hint];
        return ['pages'=>$pages,'commands'=>$commands];
    }

    /** A selector is effective only against the currently enabled, confirmed PROD rule.
     * Hash includes the exact rule content so cached widget buttons cannot launch a changed rule.
     */
    public static function rule(array $configuration,string $key): ?array
    {
        if($key==='')return null;
        $raw=IAHVoiceRuleEngine::rules($configuration)[$key]??null;
        if(!is_array($raw)||empty($raw['enabled'])||empty($raw['confirmed'])
            ||!in_array($raw['kind']??'',['script','scene','variable'],true))return null;
        try {
            $r=IAHVoiceRuleEngine::validateRule($raw);
            $alias=IAHVoiceRuleEngine::phrases($r['aliases']??[])[0]??'';
            if($alias==='')return null;
            $match=IAHVoiceRuleEngine::matching($configuration,$alias);
            if(($match['key']??null)!==$key)return null;
            return ['key'=>$key,'alias'=>$alias,'hash'=>hash('sha256',serialize([$key,$raw])),'title'=>$r['title']];
        } catch(Throwable $e){return null;}
    }

    public static function isEvent(array $event): bool
    {
        $type=$event['type']??'';
        return (is_string($type) && (str_starts_with($type,'Alexa.DataStore.PackageManager.')
            ||str_starts_with($type,'Alexa.DataStore.')))
            ||($type==='Alexa.Presentation.APL.RuntimeError'&&is_string($event['presentationUri']??null)&&$event['presentationUri']!=='')
            ||($type==='Alexa.Presentation.APL.UserEvent' && ($event['arguments'][0]??null)==='iahWidgetV1');
    }

    public static function identity(array $envelope,string $expectedSkill): ?array
    {
        $sys=(array)($envelope['context']['System']??[]);
        $skill=$sys['application']['applicationId']??'';
        $device=$sys['device']['deviceId']??'';
        $user=$sys['user']['userId']??'';
        if(!is_string($skill)||$expectedSkill===''||!hash_equals($expectedSkill,$skill)
            ||!is_string($device)||!str_starts_with($device,'amzn1.ask.device.')||strlen($device)>2048
            ||!is_string($user)||!str_starts_with($user,'amzn1.ask.account.')||strlen($user)>2048)return null;
        return ['key'=>hash('sha256',$skill.'|'.$device.'|'.$user),'device'=>$device,
            'musicKey'=>hash('sha256',$device),'skill'=>$skill];
    }

    public static function requestFresh(array $event,int $now): bool
    {
        $id=$event['requestId']??null;$ts=$event['timestamp']??null;
        if(!is_string($id)||$id===''||strlen($id)>512||!is_string($ts))return false;
        $t=strtotime($ts);
        return $t!==false&&abs($now-$t)<=150;
    }

    public static function command(string $kind,array $content): array
    {
        if(!in_array($kind,self::PACKAGES,true))throw new InvalidArgumentException('Widgettyp');
        return ['type'=>'PUT_OBJECT','namespace'=>self::NAMESPACE,'key'=>$kind,'content'=>$content];
    }

    public static function delivered(array $response,string $device): bool
    {
        foreach((array)($response['results']??[]) as $result)
            if(($result['deviceId']??null)===$device&&($result['type']??null)==='SUCCESS')return true;
        return false;
    }

    public static function rows(string $kind,array $ids,array $config,array $rules,bool $allow,callable $read,bool $extended=false): array
    {
        $rows=[];
        foreach(self::FLOORS as $floor=>$title) {
            $row=['id'=>$floor,'title'=>$title,'status'=>$kind==='blinds'&&$floor==='KG'?'Nicht vorhanden':self::summary($ids,$kind,$floor,$read)];
            foreach(array_keys(self::ACTIONS[$kind]??[]) as $i) {
                $r=$allow&&($kind!=='blinds'||(self::blindFloorVisible($floor)&&($i<3||$extended)))?self::rule($rules,(string)($config['WidgetRule_'.$kind.'_'.$floor.'_'.$i]??'')):null;
                $row['action'.$i]=$r!==null;
                $row['hash'.$i]=$r['hash']??'';
            }
            $rows[]=$row;
        }
        return $rows;
    }
}
