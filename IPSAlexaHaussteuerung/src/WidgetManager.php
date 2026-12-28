<?php
declare(strict_types=1);

/** Pure normalization, status projection and authorization for the APL widgets. */
final class IAHWidgetManager
{
    public const NAMESPACE = 'iah.home.widgets';
    public const PACKAGES = ['IAHJalousien'=>'blinds','IAHLicht'=>'lights','IAHHausmusik'=>'music'];
    public const FLOORS = ['OG'=>'Obergeschoss','EG'=>'Erdgeschoss','KG'=>'Keller','ALL'=>'Ganzes Haus'];
    public const ACTIONS = ['blinds'=>['Auf','Zu','Beschatten'],'lights'=>['Ein','Aus']];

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
    public static function controllerSummary(array $report,string $floor): string
    {
        if(!$report)return 'Status nicht aktuell';
        $values=[];$unknown=0;$candidate=false;
        foreach($report['items'] as $item){
            if(!is_array($item)||($floor!=='ALL'&&self::floor((string)($item['floor']??''))!==$floor))continue;
            $value=$item['position']??null;$id=$item['ids']['positionFeedback']??0;
            if(!is_int($id)||$id<=0||(!is_int($value)&&!is_float($value))||$value<0||$value>100
                ||in_array('position_feedback_unverified',$item['issues']??[],true)
                ||in_array('feedback_command_same',$item['issues']??[],true)){++$unknown;continue;}
            if(isset($values[$id]))continue;
            $values[$id]=$value;
            if(empty($item['reviewed'])||in_array('mapping_not_confirmed_or_changed',$item['activationBlockers']??[],true))$candidate=true;
        }
        if(!$values)return $unknown?'Status unbekannt':'Keine Rückmeldung';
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

    public static function summary(array $ids,string $kind,string $floor,callable $read): string
    {
        $values=[];$unknown=0;
        foreach($ids[$kind]??[] as $id=>$f) {
            if($floor!=='ALL' && $f!==$floor)continue;
            $v=$read((int)$id);
            if($kind==='lights' && is_bool($v))$values[]=$v;
            elseif($kind==='blinds' && (is_int($v)||is_float($v)) && $v>=0 && $v<=100)$values[]=(float)$v;
            else ++$unknown;
        }
        if(!$values)return $unknown?'Status unbekannt':'Keine Rückmeldung';
        if($kind==='lights')$label=count(array_filter($values)).'/'.count($values).' an';
        else $label=round(array_sum($values)/count($values)).' % Ø Position';
        return $label.($unknown?' · '.$unknown.' unbekannt':'');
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

    public static function rows(string $kind,array $ids,array $config,array $rules,bool $allow,callable $read): array
    {
        $rows=[];
        foreach(self::FLOORS as $floor=>$title) {
            $row=['id'=>$floor,'title'=>$title,'status'=>self::summary($ids,$kind,$floor,$read)];
            foreach(array_keys(self::ACTIONS[$kind]??[]) as $i) {
                $r=$allow?self::rule($rules,(string)($config['WidgetRule_'.$kind.'_'.$floor.'_'.$i]??'')):null;
                $row['action'.$i]=$r!==null;
                $row['hash'.$i]=$r['hash']??'';
            }
            $rows[]=$row;
        }
        return $rows;
    }
}
