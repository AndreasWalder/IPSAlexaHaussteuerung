<?php
declare(strict_types=1);

/** Pure, non-executing migration and planning for the existing KNX installation. */
final class IAHJalousieCore
{
    public const MODULE = '{441A16EE-8215-43C5-B11A-6BAE0FCB1635}';
    public const DPT20 = '{C9304609-D1CD-4F07-BE7C-E5546A91A5DF}';
    public const DPT5 = '{EBD0EE8D-DFA5-449F-BBE4-49CFC5F0EEB4}';
    public const DPT1 = '{F3058AB2-AFDC-4479-A053-5F4599DF6F5B}';
    public const GROUPS = ['OG'=>'Obergeschoss','EG'=>'Erdgeschoss','KG'=>'Keller','ALL'=>'Ganzes Haus','LEGACY_SHADE'=>'Bisherige Beschattung'];
    public const SCENES = ['open'=>'Auf','close'=>'Zu','shade'=>'Beschatten','stop'=>'Stop','middle'=>'Mitte','vent'=>'Lüften'];
    private const ROLES = ['positionFeedback','positionSet','tiltFeedback','tiltSet','stop','lock','door'];

    public static function id(mixed $v): int
    {
        return (is_int($v)||(is_string($v)&&ctype_digit($v))) && (int)$v>0 ? (int)$v : 0;
    }

    /** The real catalog contains a flat jalousie domain; tolerate a named nested group too. */
    public static function catalogRows(array $catalog): array
    {
        $base=isset($catalog['rooms'])?['rooms']:[];
        $out=[];
        foreach((array)($catalog['rooms']??$catalog) as $room=>$r){
            if(!is_array($r)||!empty($r['aiTestRoom'])||in_array($room,['global','laptop'],true))continue;
            $domain=$r['domains']['jalousie']??[];
            if(!is_array($domain))continue;
            foreach($domain as $group=>$entry){
                if(!is_array($entry))continue;
                $direct=isset($entry['ai'])||isset($entry['wert'])||isset($entry['lesen'])||isset($entry['posRead']);
                $devices=$direct?[$group=>$entry]:$entry;
                foreach($devices as $key=>$v){
                    if(!is_array($v))continue;
                    $ai=(array)($v['ai']??[]);$vars=(array)($ai['variables']??[]);
                    $action=self::id($vars['action']??$v['wert']??0);
                    $pos=self::id($vars['position']??$v['lesen']??$v['posRead']??0);
                    if(!$action&&!$pos)continue;
                    $path=array_merge($base,[$room,'domains','jalousie'],$direct?[$key]:[$group,$key]);
                    $ref=hash('sha256',json_encode($path,JSON_THROW_ON_ERROR));
                    $floor=strtoupper(trim((string)($v['floor']??$r['floor']??'')));
                    $floor=match($floor){'OBERGESCHOSS'=>'OG','ERDGESCHOSS'=>'EG','KELLER','UG','UNTERGESCHOSS'=>'KG',default=>$floor};
                    $out[$ref]=['ref'=>$ref,'path'=>$path,'room'=>(string)$room,'roomLabel'=>(string)($r['display']??$r['label']??$room),
                        'floor'=>$floor,'title'=>(string)($v['title']??$v['name']??$v['label']??$key),
                        'legacyAction'=>$action,'catalogPosition'=>$pos,'catalogTilt'=>self::id($vars['tilt']??0),
                        'catalogStatus'=>self::id($vars['status']??0)];
                }
            }
        }
        return $out;
    }

    /** Strip comments, never include the script. Strings are kept so the literal VALUE branch can be recognized. */
    private static function clean(string $source): string
    {
        if(strlen($source)>128*1024)return '';
        $out='';
        foreach(token_get_all($source) as $t){
            if(is_array($t)&&in_array($t[0],[T_COMMENT,T_DOC_COMMENT],true)){$out.="\n";continue;}
            if(is_array($t)&&in_array($t[0],[T_OPEN_TAG,T_CLOSE_TAG],true))continue;
            $out.=is_array($t)?$t[1]:$t;
        }
        return $out;
    }

    /** Read literal initial variable assignments only; later assignments of actual values cannot overwrite a mapping. */
    public static function legacyRoles(string $source): array
    {
        $s=self::clean($source);$tokens=token_get_all('<?php '.$s);$names=['Position_lesen'=>'positionFeedback','Position_schreiben'=>'positionSet','Lamelle_schreiben'=>'tiltSet','SchrittStop'=>'stop'];
        $assign=[];
        $plain=[];
        foreach($tokens as $t)if(!is_array($t)||!in_array($t[0],[T_OPEN_TAG,T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))$plain[]=$t;
        for($i=0,$n=count($plain)-3;$i<$n;$i++){
            $t=$plain[$i];
            if(is_array($t)&&in_array($t[0],[T_IF,T_SWITCH,T_FUNCTION,T_FOREACH,T_FOR,T_WHILE],true))break;
            if(!is_array($t)||$t[0]!==T_VARIABLE)continue;
            $role=$names[substr($t[1],1)]??null;
            $value=$plain[$i+2];
            if($role&&$plain[$i+1]==='='&&is_array($value)&&$value[0]===T_LNUMBER&&ctype_digit($value[1])&&$plain[$i+3]===';')
                $assign[$role]??=(int)$value[1];
        }
        $shade=self::branch($s,888);$close=self::branch($s,100);$open=self::branch($s,0);
        return $assign+['shadePosition'=>self::literalTarget($shade,'Position_schreiben'),
            'shadeTilt'=>self::literalTarget($shade,'Lamelle_schreiben'),
            'closedPosition'=>self::literalTarget($close,'Position_schreiben'),
            'closedTilt'=>self::literalTarget($close,'Lamelle_schreiben'),
            'openPosition'=>self::literalTarget($open,'Position_schreiben')];
    }

    private static function branch(string $s,int $value): string
    {
        $pattern='/\b(?:if|elseif)\s*\(\s*\$_IPS\s*\[\s*[\'"]VALUE[\'"]\s*\]\s*==\s*'.preg_quote((string)$value,'/').'\s*\)\s*\{(.*?)(?=\}\s*(?:else\s*if|elseif|if)\b|\z)/s';
        return preg_match($pattern,$s,$m)?$m[1]:'';
    }

    private static function literalTarget(string $branch,string $symbol): ?int
    {
        if(!preg_match('/\bRequestAction\s*\(\s*\$'.preg_quote($symbol,'/').'\s*,\s*(\d{1,3})\s*\)\s*;/',$branch,$m))return null;
        return (int)$m[1]<=100?(int)$m[1]:null;
    }

    /** Exact legacy sun scene: explicit 888 and 0 calls only. No fallback to all devices. */
    public static function legacyShade(string $source): array
    {
        $branch=self::branch(self::clean($source),1);$result=[];
        preg_match_all('/\bRequestAction\s*\(\s*(\d+)\s*,\s*(888|0)\s*\)\s*;/',$branch,$matches,PREG_SET_ORDER);
        foreach($matches as $m)$result[(int)$m[1]]=$m[2]==='888'?'shade':'open';
        return $result;
    }

    public static function defaults(array $row,array $roles,array $members,int $script): array
    {
        $shade=$roles['shadePosition']??null;
        $mode=$members[$row['legacyAction']]??'none';
        return $row+[
            'legacyScript'=>$script,'positionFeedback'=>$roles['positionFeedback']??0,'positionSet'=>$roles['positionSet']??0,
            'tiltFeedback'=>0,'tiltSet'=>$roles['tiltSet']??0,'stop'=>$roles['stop']??0,'lock'=>0,'door'=>0,
            'lockPolicy'=>'unknown','lockClear'=>false,'doorPolicy'=>'unknown','doorClosed'=>false,
            'openPosition'=>$roles['openPosition']??-1,'closedPosition'=>$roles['closedPosition']??-1,
            'closedTilt'=>$roles['closedTilt']??-1,'shadePosition'=>$shade??-1,'shadeTilt'=>$roles['shadeTilt']??-1,
            'middlePosition'=>-1,'ventPosition'=>-1,
            'shadePolicy'=>$shade!==null?'shade':'none','legacyShadePolicy'=>$mode,
            'reviewed'=>false,'legacyRetired'=>false,'safetyVerified'=>false,'exterior'=>true,
            'auto'=>false,'azimuth'=>-1,'temperature'=>0,'manualPause'=>60
        ];
    }

    /** Merge only newly discovered devices; no overwrite of administrator mappings, including approvals. */
    public static function merge(array $old,array $discovered): array
    {
        $out=[];foreach($old as $row)if(is_array($row)&&is_string($row['ref']??null)&&$row['ref']!=='')$out[$row['ref']]=$row;
        foreach($discovered as $ref=>$row)if(!isset($out[$ref]))$out[$ref]=$row;
        return array_values($out);
    }

    public static function mode(mixed $day,mixed $night): string
    {
        if(!is_bool($day)||!is_bool($night)||$day===$night)return 'unknown';
        return $day?'day':'night';
    }

    public static function percent(mixed $v): ?int
    {
        if(!is_int($v)&&!is_float($v))return null;
        return is_finite((float)$v)&&$v>=0&&$v<=100?(int)round($v):null;
    }

    /** -1 means the relative preset; invalid explicit input is not a fallback. */
    public static function presetOverride(mixed $value): int
    {
        if(is_int($value))return $value>=-1&&$value<=100?$value:-2;
        if(is_string($value)&&preg_match('/^(?:-1|0|[1-9][0-9]?|100)$/D',$value))return (int)$value;
        return -2;
    }

    /** Relative opening range is already part of the confirmed mapping seal. */
    private static function presetPosition(array $m,string $scene): ?int
    {
        $key=$scene==='middle'?'middlePosition':'ventPosition';
        $override=self::presetOverride(array_key_exists($key,$m)?$m[$key]:-1);
        $open=self::percent($m['openPosition']??null);$closed=self::percent($m['closedPosition']??null);
        if($open===null||$closed===null||$open===$closed||$override===-2)return null;
        if($override>=0)return $override>=min($open,$closed)&&$override<=max($open,$closed)?$override:null;
        return (int)round($open+($closed-$open)*($scene==='middle'?0.50:0.20));
    }

    /** IDs/metadata captured in an explicit read-only verification step. */
    public static function seal(array $m,callable $metadata): string
    {
        $keys=['ref','room','floor','legacyAction','positionFeedback','positionSet','tiltFeedback','tiltSet','stop','lock','door',
            'lockPolicy','lockClear','doorPolicy','doorClosed','openPosition','closedPosition','closedTilt',
            'shadePosition','shadeTilt','shadePolicy','legacyShadePolicy','exterior','auto','azimuth','temperature','reviewed','legacyRetired','safetyVerified'];
        $data=[];foreach($keys as $k)$data[$k]=$m[$k]??null;
        // Missing / relative defaults keep old confirmed mappings valid after update.
        foreach(['middlePosition','ventPosition'] as $k){$override=self::presetOverride(array_key_exists($k,$m)?$m[$k]:-1);if($override!==-1)$data[$k]=$override;}
        foreach(self::ROLES as $role){$id=self::id($m[$role]??0);$data[$role.'_meta']=$id?$metadata($id):null;}
        return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
    }

    private static function direct(array $m,string $module,bool $write): bool
    {
        return ($m['module']??'')===$module&&($m['parent']??0)>0&&($m['ga']??'')!==''&&
            (!$write?($m['receive']??false)===true:($m['write']??false)===true&&($m['action']??0)===$m['parent']&&($m['customAction']??0)===0);
    }

    // ETS P-041F, 1.1.8 channel A, object 25 (Stop, DPST-1-1). Never generalize to switches.
    public static function officeChannel(array $m,callable $meta):bool
    {
        if(($m['room']??'')!=='buero'||($m['legacyAction']??0)!==28*1000+160||!empty($m['tiltSet']))return false;
        foreach(['stop'=>[10*1000+698,14*1000+588,'2/2/0'],'positionSet'=>[21*1000+163,35*1000+707,'2/5/0'],
            'positionFeedback'=>[38*1000+429,27*1000+789,'2/4/0']] as $role=>[$id,$parent,$ga]){
            if(($m[$role]??0)!==$id)return false;
            $v=$meta($id);
            if(($v['parent']??0)!==$parent||($v['ga']??'')!==$ga)return false;
        }
        return true;
    }

    // ETS P-041F MDT 1.1.12, dedicated Stop objects 25, 54, 83, 112.
    private static function rollerStop(array $m,callable $meta):bool
    {
        if(!empty($m['tiltSet']))return false;
        $channels=[
            1=>[10*1000+412,51*1000+366,43*1000+6,58*1000+504,45*1000+441,24*1000+808,59*1000+62],
            2=>[32*1000+291,13*1000+472,14*1000+875,22*1000+353,42*1000+253,53*1000+20,28*1000+173],
            3=>[45*1000+259,33*1000+56,13*1000+394,36*1000+836,11*1000+940,52*1000+428,50*1000+101],
            4=>[43*1000+222,30*1000+907,32*1000+826,28*1000+30,38*1000+282,59*1000+422,37*1000+190],
        ];
        foreach($channels as $n=>[$action,$stop,$sp,$set,$wp,$feedback,$fp]){
            if(($m['legacyAction']??0)!==$action)continue;
            foreach(['stop'=>[$stop,$sp,2],'positionSet'=>[$set,$wp,5],'positionFeedback'=>[$feedback,$fp,4]] as $role=>[$id,$parent,$group]){
                if(($m[$role]??0)!==$id)return false;
                $v=$meta($id);
                if(($v['parent']??0)!==$parent||($v['ga']??'')!=="2/$group/$n")return false;
            }
            return true;
        }
        return false;
    }

    // Confirmed by owner: 1.1.8 E, object 140. Never accept DPT 1.008 globally.
    private static function winterStop(array $m,callable $meta):bool
    {
        if(($m['legacyAction']??0)!==58*1000+722)return false;
        foreach(['stop'=>[45*1000+488,54*1000+930,2],'positionSet'=>[13*1000+524,41*1000+104,5],
            'positionFeedback'=>[42*1000+100,59*1000+816,4],'tiltSet'=>[59*1000+520,19*1000+328,7]] as $role=>[$id,$parent,$group]){
            if(($m[$role]??0)!==$id)return false;
            $v=$meta($id);
            if(($v['parent']??0)!==$parent||($v['ga']??'')!=="2/$group/16")return false;
        }
        return true;
    }

    // Only the eight owner-confirmed generic byte receivers, never arbitrary KNX enumerations.
    public static function slatEncoding(array $v):string
    {
        if(empty($v['receive'])||($v['type']??-1)!==1||!preg_match('~^2/4/(3[2-9]|4[0-46-9]|5[0-3])$~D',$v['ga']??''))return '';
        if($v['module']===self::DPT5&&$v['dimension']===1)return 'percent';
        $byte=[32=>49*1000+913,33=>29*1000+203,34=>16*1000+460,35=>10*1000+817,
            36=>16*1000+181,37=>27*1000+733,38=>22*1000+186,39=>25*1000+845];
        $id=$byte[(int)substr($v['ga'],4)]??0;
        return $id&&$v['parent']===$id&&$v['module']===self::DPT20?'byte':'';
    }

    public static function slatValue(array $sample,string $encoding):array
    {
        $raw=$sample['value']??null;
        $sample['encoding']=$encoding;
        if($encoding==='byte'){
            $sample['raw']=$raw;
            $sample['value']=is_int($raw)&&$raw>=0&&$raw<=255?(int)round($raw*100/255):null;
        }
        if(empty($sample['available'])||self::percent($sample['value']??null)===null){
            $sample['available']=false;$sample['value']=null;
        }
        return $sample;
    }

    public static function slatPlan(string $command,string $tilt,array $sources):array
    {
        // MDT individual feedback 2/4/32..53. Group 45 and rollers are excluded.
        $map=[5=>[11,236],6=>[11,33],7=>[11,149],8=>[11,178],9=>[11,207],10=>[11,91],11=>[11,62],12=>[12,149],
            13=>[8,62],14=>[8,91],15=>[8,120],16=>[8,149],17=>[8,178],19=>[19,33],20=>[19,62],21=>[19,91],
            22=>[19,120],23=>[19,149],24=>[19,178],25=>[8,207],26=>[8,236]];
        $n=(int)substr($command,4);
        if(!isset($map[$n])||$command!=="2/5/$n"||$tilt!=="2/7/$n")return [];
        [$device,$object]=$map[$n];$ga='2/4/'.(27+$n);
        $matches=array_values(array_filter($sources,static fn($s)=>$s['ga']===$ga));
        return ['actor'=>'1.1.'.$device,'object'=>$object,'command'=>$tilt,'plannedFeedback'=>$ga,
            'source'=>count($matches)===1&&($matches[0]['eligible']??true)?$matches[0]['id']:0,'matches'=>count($matches)];
    }

    private static function stopType(array $m,array $stop,callable $meta):bool
    {
        return in_array($stop['dimension']??0,[7,9],true)
            ||(($stop['dimension']??0)===8&&self::winterStop($m,$meta))
            ||(($stop['dimension']??0)===1&&(self::officeChannel($m,$meta)||self::rollerStop($m,$meta)));
    }

    public static function mappingIssues(array $m,callable $metadata): array
    {
        $out=[];
        $p=$metadata(self::id($m['positionFeedback']??0));$w=$metadata(self::id($m['positionSet']??0));
        if(!self::direct($p,self::DPT5,false)||($p['type']??-1)!==1||($p['dimension']??0)!==1)$out[]='position_feedback_unverified';
        if(!self::direct($w,self::DPT5,true)||($w['type']??-1)!==1||($w['dimension']??0)!==1)$out[]='position_command_unverified';
        if(($m['positionFeedback']??0)===($m['positionSet']??0)||(($p['ga']??'')!==''&&($p['ga']??'')===($w['ga']??'')))$out[]='feedback_command_same';
        $s=$metadata(self::id($m['stop']??0));
        if(!self::direct($s,self::DPT1,true)||($s['type']??-1)!==0||!self::stopType($m,$s,$metadata))$out[]='stop_unverified';
        $tilt=self::id($m['tiltSet']??0);
        if($tilt){
            $t=$metadata($tilt);
            if(!self::direct($t,self::DPT5,true)||($t['type']??-1)!==1||($t['dimension']??0)!==1||$tilt===($m['positionSet']??0)||($t['ga']??'')===($w['ga']??'')||($t['ga']??'')===($p['ga']??''))$out[]='tilt_command_unverified';
        }
        $tf=self::id($m['tiltFeedback']??0);
        if($tf){
            $t=$metadata($tf);$cmd=$metadata($tilt);
            $byte=self::slatEncoding($t)==='byte'&&($t['ga']??'')===(self::slatPlan($w['ga']??'',$cmd['ga']??'',[])['plannedFeedback']??null);
            if((!$byte&&(!self::direct($t,self::DPT5,false)||($t['type']??-1)!==1||($t['dimension']??0)!==1))||$tf===$tilt||($t['ga']??'')===($cmd['ga']??''))$out[]='tilt_feedback_unverified';
        }
        return $out;
    }

    /** Classify the catalog binding against live direct KNX metadata, not against value coincidence. */
    public static function channelAudit(array $m,callable $metadata): array
    {
        $p=$metadata(self::id($m['positionFeedback']??0));$w=$metadata(self::id($m['positionSet']??0));
        $catalogId=self::id($m['catalogPosition']??0);$c=$metadata($catalogId);
        $command=(string)($w['ga']??'');$feedback=(string)($p['ga']??'');
        $addresses=array_values(array_unique(array_filter(array_merge((array)($c['addresses']??[]),[$c['ga']??'']))));
        $prefix=substr($command,0,(int)strrpos($command,'/')+1);
        $comparable=$command!==''?array_values(array_filter($addresses,static fn($ga)=>str_starts_with($ga,$prefix))):[];
        $state=match(true){
            !$catalogId||!$command||!$feedback=>'unknown',
            $catalogId===self::id($m['positionFeedback']??0)=>'same_variable',
            ($c['ga']??'')===$feedback&&($c['module']??'')===self::DPT5=>'same_channel',
            count($comparable)===1&&$comparable[0]===$command=>'same_channel',
            count($comparable)===1&&$comparable[0]!==$command=>'channel_mismatch',
            default=>'unknown'
        };
        $stopId=self::id($m['stop']??0);$stop=$metadata($stopId);$stopReasons=[];
        if(!$stopId||!$stop)$stopReasons[]='Variable fehlt';
        else{
            if(($stop['module']??'')!==self::DPT1)$stopReasons[]='Kein KNX DPT 1';
            if(($stop['type']??-1)!==0)$stopReasons[]='Nicht Boolean';
            if(!self::stopType($m,$stop,$metadata))$stopReasons[]='DPT1-Untertyp (Dimension) '.($stop['dimension']??'unbekannt').' nicht als Schritt/Stop freigegeben';
            if(empty($stop['ga']))$stopReasons[]='Keine GA';
            if(empty($stop['write'])||($stop['action']??0)!==($stop['parent']??-1)||($stop['customAction']??0)!==0)$stopReasons[]='Kein direkter Schreibpfad';
        }
        return ['state'=>$state,'catalogPositionId'=>$catalogId,'feedbackGA'=>$feedback,'commandGA'=>$command,'catalogCommandGAs'=>$comparable,'catalogGAs'=>$addresses,
            'stop'=>['id'=>$stopId,'ga'=>$stop['ga']??'','dimension'=>$stop['dimension']??null,'reasons'=>$stopReasons]];
    }

    public static function report(array $rows,callable $metadata,callable $read): array
    {
        $items=[];$findings=[];$variables=[];
        foreach($rows as $m){
            $ref=(string)($m['ref']??'');$room=(string)($m['room']??'');$title=(string)($m['title']??'Jalousie');
            $ids=[];foreach(array_merge(self::ROLES,['legacyAction','catalogPosition','catalogTilt','catalogStatus','temperature']) as $role){
                $id=self::id($m[$role]??0);if($id){$ids[$role]=$id;$variables[$id]=$id;}
            }
            $states=[];foreach($ids as $role=>$id)$states[$role]=$read($id);
            if(isset($ids['tiltFeedback'])){
                $source=$metadata($ids['tiltFeedback']);
                $encoding=self::slatEncoding($source);
                if($encoding!==''){
                    $states['tiltFeedback']=self::slatValue($states['tiltFeedback'],$encoding);
                    $states['tiltFeedback']['emulationEnabled']=!empty($source['emulated']);
                }
            }
            $issues=self::mappingIssues($m,$metadata);
            $pos=self::percent($states['positionFeedback']['value']??null);
            $other=self::percent($states['catalogPosition']['value']??null);
            $audit=self::channelAudit($m,$metadata);
            if($audit['state']==='channel_mismatch')$issues[]='catalog_channel_mismatch';
            elseif($audit['state']==='unknown'&&($ids['positionFeedback']??0)!==($ids['catalogPosition']??0)&&!empty($ids['catalogPosition']))$issues[]='catalog_position_reference_differs';
            if($pos!==null&&$other!==null&&abs($pos-$other)>2)$issues[]='position_value_mismatch';
            if($pos===null)$issues[]='position_unknown';
            if(!empty($ids['tiltSet'])&&empty($ids['tiltFeedback']))$issues[]='tilt_feedback_missing';
            elseif(!empty($ids['tiltFeedback'])&&self::percent($states['tiltFeedback']['value']??null)===null)$issues[]='tilt_feedback_pending';
            foreach(array_unique($issues) as $code)$findings[]=['kind'=>'review','code'=>'jalousie_'.$code,'ref'=>$ref,'room'=>$room,'title'=>$title,
                'id'=>$ids['positionFeedback']??$ids['legacyAction']??0,'note'=>self::issueLabel($code)];
            $items[]=['ref'=>$ref,'directOnly'=>self::directOnly($m),'room'=>$room,'roomLabel'=>$m['roomLabel']??$room,'floor'=>$m['floor']??'','title'=>$title,'ids'=>$ids,'states'=>$states,
                'position'=>$pos,'catalogPosition'=>$other,'tilt'=>self::percent($states['tiltFeedback']['value']??null),
                'positionGA'=>$metadata($ids['positionFeedback']??0)['ga']??null,'commandGA'=>$metadata($ids['positionSet']??0)['ga']??null,
                'channelAudit'=>$audit,'tiltSetpoint'=>self::percent($states['tiltSet']['value']??null),'issues'=>array_values(array_unique($issues)),'legacyShadePolicy'=>$m['legacyShadePolicy']??'none',
                'reviewed'=>!empty($m['reviewed']),'legacyRetired'=>!empty($m['legacyRetired'])];
        }
        return ['items'=>$items,'findings'=>$findings,'variables'=>array_values($variables),'counts'=>['devices'=>count($items),'review'=>count($findings),'channels'=>array_count_values(array_map(static fn($i)=>$i['channelAudit']['state'],$items))]];
    }

    public static function issueLabel(string $code): string
    {
        return match($code){
            'position_feedback_unverified'=>'Positionsrückmeldung nicht eindeutig als separate KNX-DPT5-Quelle geprüft.',
            'position_command_unverified'=>'Positionsbefehl nicht als direkter KNX-DPT5-Befehl geprüft.',
            'feedback_command_same'=>'Soll- und Istwert verwenden dieselbe Variable oder primäre Gruppenadresse.',
            'stop_unverified'=>'Schritt/Stop-Zuordnung muss geprüft werden.',
            'tilt_command_unverified'=>'Lamellenbefehl nicht eindeutig separat geprüft.',
            'tilt_feedback_unverified'=>'Lamellenrückmeldung nicht eindeutig separat geprüft.',
            'catalog_channel_mismatch'=>'RoomsCatalog und bisheriger KNX-Befehl zeigen auf unterschiedliche Aktorkanäle. Zuordnung vor Übernahme prüfen.',
            'catalog_position_reference_differs'=>'RoomsCatalog nutzt eine andere Positionsvariable als das alte Aktionsskript.',
            'position_value_mismatch'=>'Gespeicherte Positionswerte weichen ab. Keine automatische Invertierung.',
            'position_unknown'=>'Keine verfügbare Positionsrückmeldung.',
            'tilt_feedback_pending'=>'Lamellenquelle vorhanden, noch kein gültiger Prozentwert.',
            'tilt_feedback_missing'=>'Keine separate Lamellenrückmeldung; Sollwert ist kein bestätigter Istwert.',
            'catalog_mapping_changed'=>'RoomsCatalog-Zuordnung geändert oder entfernt.',
            'shared_actuator_binding'=>'Aktorkanal oder Gruppenadresse mehrfach gebunden; keine Gruppenfahrt freigeben.',
            'mapping_not_confirmed_or_changed'=>'Zuordnung noch nicht bestätigt oder seit Bestätigung verändert.',
            'other_controller_active'=>'Eine weitere aktive Jalousie-Instanz ist vorhanden.',
            default=>$code
        };
    }

    /** EG Wintergarten Tür, KNX channel 17. Keep independent of the display name. */
    public static function directOnly(array $m): bool
    {
        $ids=$m+(array)($m['ids']??[]);
        return self::id($ids['legacyAction']??0)===20*1000+90
            ||self::id($ids['positionSet']??0)===20*1000+659;
    }

    public static function selected(array $m,string $group): bool
    {
        return match(true){
            self::directOnly($m)=>!empty($m['ref'])&&$group==='DEVICE:'.$m['ref'],
            $group==='ALL'=>true,
            $group==='LEGACY_SHADE'=>in_array($m['legacyShadePolicy']??'none',['open','shade'],true),
            str_starts_with($group,'ROOM:')=>($m['room']??'')===substr($group,5),
            str_starts_with($group,'DEVICE:')=>($m['ref']??'')===substr($group,7),
            default=>isset(self::GROUPS[$group])&&($m['floor']??'')===$group
        };
    }

    public static function customScene(string $scene):bool
    {
        return preg_match('/^(?:position:(?:0|[1-9][0-9]?|100)(?::(?:0|[1-9][0-9]?|100))?|tilt:(?:0|[1-9][0-9]?|100):(?:0|[1-9][0-9]?|100))$/D',$scene)===1;
    }

    /** Returns target only; cannot issue anything. Legacy subset is never widened. */
    public static function target(array $m,string $group,string $scene): ?array
    {
        if(!self::selected($m,$group))return null;
        if(self::customScene($scene)&&$group!=='LEGACY_SHADE'){
            if(str_starts_with($scene,'tilt:')&&!str_starts_with($group,'DEVICE:'))return null;
            $parts=explode(':',$scene);$position=(int)$parts[1];$tilt=isset($parts[2])?(int)$parts[2]:null;
            $lo=self::percent($m['openPosition']??null);$hi=self::percent($m['closedPosition']??null);
            if($lo===null||$hi===null||$lo===$hi||$position<min($lo,$hi)||$position>max($lo,$hi)||($tilt!==null&&!self::id($m['tiltSet']??0)))return null;
            return ['position'=>$position,'tilt'=>$tilt];
        }
        if(!isset(self::SCENES[$scene]))return null;
        if($group==='LEGACY_SHADE'&&!in_array($scene,['shade','close','stop'],true))return null;
        if($scene==='stop')return ['stop'=>true];
        if(in_array($scene,['middle','vent'],true)){
            $position=self::presetPosition($m,$scene);
            return $position===null?null:['position'=>$position,'tilt'=>null];
        }
        $policy=$group==='LEGACY_SHADE'?($m['legacyShadePolicy']??'none'):($m['shadePolicy']??'none');
        if($scene==='shade'){
            if($policy==='none')return null;
            if($policy==='open')$scene='open';
        }
        $position=self::percent($m[match($scene){'open'=>'openPosition','close'=>'closedPosition',default=>'shadePosition'}]??null);
        $tilt=$scene==='open'?null:self::percent($m[$scene==='close'?'closedTilt':'shadeTilt']??null);
        if($position===null)return null;
        if($scene==='shade'&&self::id($m['tiltSet']??0)&&$tilt===null)return null;
        return ['position'=>$position,'tilt'=>$tilt];
    }

    /** Fail closed; hardware safety remains authoritative. Never manipulate lock variables. */
    public static function safety(array $m,array $context,callable $read,int $now,bool $stop=false): array
    {
        if(empty($context['control'])||empty($context['ownership'])||empty($m['reviewed'])||empty($m['legacyRetired'])||empty($m['safetyVerified']))return ['activation_missing'];
        // Schritt/Stop can also move stationary slats; apply the same external safety gates.
        $out=[];
        $door=$m['doorPolicy']??'unknown';$lock=$m['lockPolicy']??'unknown';
        if($door==='contact'){
            $state=$read(self::id($m['door']??0));
            if(empty($state['available'])||($state['updated']??0)<=0||($state['updated']??0)>$now+60||!is_bool($state['value']??null)||$state['value']!==($m['doorClosed']??false))$out[]='door_open_or_unknown';
        }elseif($door!=='not_door')$out[]='door_review_missing';
        if($lock==='feedback'){
            $state=$read(self::id($m['lock']??0));
            if(empty($state['available'])||($state['updated']??0)<=0||($state['updated']??0)>$now+60||!is_bool($state['value']??null)||$state['value']!==($m['lockClear']??false))$out[]='lock_or_unknown';
        }elseif($lock!=='hardware_verified')$out[]='lock_review_missing';
        if(($m['exterior']??true)===true){
            $max=(float)($context['windMax']??0);$gustMax=(float)($context['gustMax']??0);
            foreach([['wind',$max],['gust',$gustMax]] as [$key,$limit]){
                $state=$read(self::id($context[$key.'Id']??0));$v=$state['value']??null;$age=$now-(int)($state['updated']??0);
                if($limit<=0||(!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0||$age<0||$age>max(5,(int)($context['weatherAge']??180))||$v>=$limit)$out[]=$key.'_unsafe_or_unknown';
            }
        }
        return $out;
    }

    /** Solar proposal only; configurable day mode is provided by the external central controller. */
    public static function solar(array $m,array $context,callable $read,int $now): string
    {
        if(self::directOnly($m))return 'hold';
        if(empty($context['auto'])||empty($m['auto'])||($context['mode']??'unknown')!=='day')return 'hold';
        $az=(float)($m['azimuth']??-1);
        if($az<0||$az>=360||($context['solarOn']??0)<=0||($context['solarOff']??0)<0||$context['solarOff']>=$context['solarOn'])return 'hold';
        $data=[];
        foreach(['sunAzimuthId','sunElevationId','solarId'] as $key){
            $v=$read(self::id($context[$key]??0));$x=$v['value']??null;$age=$now-(int)($v['updated']??0);
            if((!is_int($x)&&!is_float($x))||!is_finite((float)$x)||$age<0||$age>max(5,(int)($context['solarAge']??600)))return 'hold';
            $data[$key]=(float)$x;
        }
        $t=$read(self::id($m['temperature']??0));$temp=$t['value']??null;$age=$now-(int)($t['updated']??0);
        if((!is_int($temp)&&!is_float($temp))||!is_finite((float)$temp)||$age<0||$age>max(5,(int)($context['solarAge']??600)))return 'hold';
        $delta=abs(fmod($data['sunAzimuthId']-$az+540,360)-180);
        if($delta<=(float)($context['sunAngle']??70)&&$data['sunElevationId']>=(float)($context['minElevation']??5)&&$data['solarId']>=(float)$context['solarOn']&&$temp>=(float)($context['temperatureOn']??23))return 'shade';
        if($delta>(float)($context['sunAngle']??70)+10||$data['solarId']<=(float)$context['solarOff']||$temp<=(float)($context['temperatureOn']??23)-1)return 'release';
        return 'hold';
    }
}
