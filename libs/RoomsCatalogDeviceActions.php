<?php
declare(strict_types=1);

/** RoomsCatalog capability adapter, independent of Alexa and the editor.
 * Only explicit PROD bindings and fixed provider methods can authorize writes.
 * Discovery and all description functions are side-effect free.
 */
final class IAHRoomsCatalogDeviceActions
{
    public const ROBO_MODULE='{631DA85B-5985-4C25-B222-E47FDD49E302}';
    public const ROBOT=[
        'start'=>['Starten','ROBO_Starten'],
        'pause'=>['Pausieren','ROBO_Anhalten'],
        'stop'=>['Stoppen','ROBO_Stoppen'],
        'home'=>['Zur Ladestation','ROBO_ZurStation'],
        'locate'=>['Orten','ROBO_Orten'],
        'empty'=>['Staubbehälter absaugen','ROBO_Absaugen'],
        'wash'=>['Mopp waschen','ROBO_MoppWaschen'],
        'dry'=>['Mopp trocknen','ROBO_MoppTrocknen'],
        'stationStop'=>['Stationsaufgabe beenden','ROBO_StationsaufgabeBeenden']
    ];

    public static function norm(string $s):string
    {
        $s=strtolower(strtr($s,['Ä'=>'ae','Ö'=>'oe','Ü'=>'ue','ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']));
        return trim(preg_replace('/[^a-z0-9]+/',' ',$s)??'');
    }

    public static function robotInstance(int $id):bool
    {
        try {
            return $id>0 && function_exists('IPS_InstanceExists') && IPS_InstanceExists($id)
                && strtoupper((string)(IPS_GetInstance($id)['ModuleInfo']['ModuleID']??''))===self::ROBO_MODULE;
        } catch(Throwable $e){return false;}
    }

    public static function robotClass(int $id):string
    {
        if(!self::robotInstance($id))return '';
        try{return self::norm((string)IPS_GetProperty($id,'Klasse'));}catch(Throwable $e){return '';}
    }

    public static function robotSource(array $entry):int
    {
        return (int)($entry['ai']['source']['instanceId']??$entry['discoverySourceId']??0);
    }

    /** Model-independent methods; the provider still checks device support. */
    public static function availableRobotActions(int $id):array
    {
        if(!self::robotInstance($id))return [];
        $class=self::robotClass($id);
        $vacuum=str_contains($class,'saug')||str_contains($class,'vacuum');
        return array_filter(self::ROBOT,static fn($def,$key)=>function_exists($def[1])
            && ($vacuum||in_array($key,['start','pause','stop','home','locate'],true)),ARRAY_FILTER_USE_BOTH);
    }

    public static function robotError(array $entry,string $action=''):string
    {
        $ai=(array)($entry['ai']??[]);
        $control=(array)($ai['robotControl']??[]);
        $id=self::robotSource($entry);
        if(($ai['type']??'')!=='robot'||!self::robotInstance($id))return 'RoboHub-Instanz fehlt oder ist ungültig.';
        if((int)($control['instanceId']??0)!==$id)return 'RoboHub-Zuordnung noch nicht bestätigt.';
        if(empty($entry['kiEnabled'])||($entry['kiReadOnly']??true)!==false)return 'Schalten ist im RoomsCatalog gesperrt.';
        if(($ai['review']['status']??'')!=='confirmed')return 'Gerät wurde noch nicht fachlich bestätigt.';
        $available=self::availableRobotActions($id);
        $allowed=array_filter((array)($control['actions']??[]),static fn($enabled)=>$enabled===true);
        if($action===''){
            $valid=array_intersect_key($available,$allowed);
            $class=self::robotClass($id);
            if(!str_contains($class,'saug')&&!str_contains($class,'vacuum')&&($control['outdoorStartConfirmed']??false)!==true)unset($valid['start']);
            return $valid?'':'Keine freigegebene RoboHub-Aktion.';
        }
        if(!isset($available[$action])||!isset($allowed[$action]))return 'Diese Roboteraktion ist nicht freigegeben oder nicht verfügbar.';
        $class=self::robotClass($id);
        if($action==='start' && !str_contains($class,'saug') && !str_contains($class,'vacuum')
            && ($control['outdoorStartConfirmed']??false)!==true)return 'Mähroboter-Start benötigt eine gesonderte Freigabe.';
        try {
            if(function_exists('IPS_GetProperty') && IPS_GetProperty($id,'Deaktiviert')===true)return 'Der Roboter ist deaktiviert.';
        }catch(Throwable $e){return 'Roboterstatus nicht überprüfbar.';}
        return '';
    }

    public static function robotExecute(array $entry,string $action,bool $globalEnabled):array
    {
        $title=(string)($entry['title']??'Roboter');
        $reply=static fn(string $status,string $answer):array=>['handled'=>true,'status'=>$status,'title'=>$title,'answer'=>$answer,'rows'=>[]];
        if(!$globalEnabled)return $reply('Gesperrt','Gerätesteuerung ist global gesperrt.');
        $error=self::robotError($entry,$action);
        if($error!=='')return $reply('Gesperrt',$title.': '.$error);
        try {
            $fn=self::ROBOT[$action][1];
            $result=$fn(self::robotSource($entry));
            // RoboHub distinguishes sent (📤) from rejected (⛔).
            if(!is_string($result)||!str_starts_with(trim($result),'📤'))
                return $reply('Prüfen',$title.': RoboHub hat den Auftrag nicht als gesendet bestätigt.');
            return $reply('Gesendet',$title.': Auftrag '.self::ROBOT[$action][0].' gesendet. Status wird separat aktualisiert.');
        }catch(Throwable $e){return $reply('Fehler',$title.': RoboHub-Auftrag nicht bestätigt.');}
    }

    public static function entries(array $catalog):array
    {
        $out=[];
        foreach((array)($catalog['rooms']??$catalog) as $roomKey=>$room){
            if($roomKey==='global'||!is_array($room)||str_starts_with(self::norm((string)$roomKey),'test'))continue;
            foreach((array)($room['domains']??[]) as $domain=>$groups){
                if(!is_array($groups))continue;
                $sets=in_array($domain,['heizung','jalousie'],true)?[$domain=>$groups]:$groups;
                foreach($sets as $group=>$items)foreach((array)$items as $key=>$entry){
                    if(!is_array($entry)||!is_array($entry['ai']??null))continue;
                    $out[]=['entry'=>$entry,'key'=>(string)$key,'room'=>(string)($room['display']??$roomKey)];
                }
            }
        }
        return $out;
    }

    private static function aliases(array $item,bool $robot=false):array
    {
        $entry=$item['entry'];
        $aliases=$entry['synonyms']??[];
        if(!is_array($aliases))$aliases=preg_split('/[,;]+/',(string)$aliases)?:[];
        $names=array_merge([(string)($entry['title']??$item['key']),(string)$item['key']],$aliases);
        if($robot){
            $id=self::robotSource($entry);
            $class=self::robotClass($id);
            if(str_contains($class,'maeher')||str_contains($class,'mower'))$names=array_merge($names,['Mähroboter','Rasenmäher','Rasenroboter']);
            elseif(str_contains($class,'saug')||str_contains($class,'vacuum'))$names=array_merge($names,['Saugroboter','Staubsauger']);
            $names[]='Roboter';
        }
        $out=[];
        foreach($names as $name){
            if(!is_scalar($name))continue;
            $n=self::norm((string)$name);
            if($n==='')continue;
            $out[]=$n;
            $out[]=$n.' '.self::norm($item['room']);
            $out[]=$n.' im '.self::norm($item['room']);
        }
        return array_values(array_unique($out));
    }

    /** Strict whole-target grammar: no free-text generated IDs, action chains or guessing. */
    public static function voice(array $catalog,string $text,bool $globalEnabled,bool $question=false):?array
    {
        $s=self::norm($text);
        if($s===''||strlen($s)>300)return null;
        $s=trim(preg_replace('/^(?:befehl )?(?:bitte )?/','',$s)??$s);
        $reply=static fn(string $answer):array=>['handled'=>true,'status'=>'Prüfen','title'=>'Geräte','answer'=>$answer,'rows'=>[]];
        $items=self::entries($catalog);
        // Additional explicitly published named measurements, never a command.
        $readMatches=[];
        foreach($items as $item){
            $entry=$item['entry'];
            if(empty($entry['kiEnabled']))continue;
            foreach((array)($entry['ai']['additionalReads']??[]) as $read){
                if(!is_array($read))continue;
                $label=self::norm((string)($read['label']??''));
                if($label==='')continue;
                foreach(self::aliases($item) as $name){
                    $phrases=['wie ist '.$label.' von '.$name,'wie hoch ist '.$label.' von '.$name,
                        $label.' von '.$name,$name.' '.$label,'was ist '.$label.' von '.$name];
                    if(in_array($s,$phrases,true))$readMatches[]=['item'=>$item,'read'=>$read];
                }
            }
        }
        if($readMatches){
            if(count($readMatches)!==1)return $reply('Die Abfrage ist nicht eindeutig.');
            $read=$readMatches[0]['read'];$entry=$readMatches[0]['item']['entry'];
            $id=(int)($read['id']??0);
            try{
                if($id<=0||!IPS_VariableExists($id))return $reply('Die Abfragevariable ist nicht mehr verfügbar.');
                $obj=IPS_GetObject($id);
                if((int)($obj['ObjectParentID']??$obj['ParentID']??0)!==(int)($read['parent']??-1)
                    ||(string)($obj['ObjectIdent']??'')!==($read['ident']??null))
                    return $reply('Die Abfragevariable wurde verändert. Zuordnung im RoomsCatalog prüfen.');
                $value=function_exists('GetValueFormatted')?GetValueFormatted($id):GetValue($id);
                if(!is_scalar($value))return $reply('Der Wert ist derzeit nicht verfügbar.');
                $value=is_bool($value)?($value?'Ja':'Nein'):mb_substr(strip_tags((string)$value),0,180);
                return ['handled'=>true,'status'=>'Abfrage','title'=>(string)($entry['title']??'Gerät'),
                    'answer'=>(string)$read['label'].': '.$value.'.','rows'=>[]];
            }catch(Throwable $e){return $reply('Die Abfragevariable ist nicht verfügbar.');}
        }
        if($question||preg_match('/^(?:wie|was|wann|wo|welche|warum|ist|hat|kann)\b/',$s))return null;
        $patterns=[
            'start'=>['(?:starte|start|reinige|maehe) (.+)','(.+) (?:starten|reinigen|reinigung|staubsaugen|maehen|einschalten)'],
            'pause'=>['(?:pausiere|halte) (.+?)(?: an)?','(.+) (?:pausieren|anhalten)'],
            'stop'=>['(?:stoppe|stopp|stop) (.+)','(.+) (?:stoppen|ausschalten)'],
            'home'=>['(?:schicke|sende|fahre) (.+) (?:zur ladestation|zur station|nach hause)','(.+) (?:zur ladestation|zur station|nach hause)'],
            'locate'=>['orte (.+)','(.+) orten'],
            'empty'=>['(.+) staubbehaelter absaugen'],
            'wash'=>['(.+) mopp waschen'],
            'dry'=>['(.+) mopp trocknen'],
            'stationStop'=>['(.+) stationsaufgabe beenden']
        ];
        $parsed=[];
        foreach($patterns as $action=>$variants)foreach($variants as $pattern)
            if(preg_match('/^'.$pattern.'$/D',$s,$m))$parsed[$action]=trim(preg_replace('/^(?:den|die|das) /','',$m[1])??$m[1]);
        $matches=[];$robotHint=false;
        // Exact per-action aliases are explicit configuration, not device-name guessing.
        foreach($items as $i=>$item){
            if(($item['entry']['ai']['type']??'')!=='robot')continue;
            foreach((array)($item['entry']['ai']['robotControl']['aliases']??[]) as $action=>$phrases){
                if(!isset(self::ROBOT[$action]))continue;
                foreach((array)$phrases as $phrase)if(self::norm((string)$phrase)===$s){
                    $matches[$i.':'.$action]=[$item['entry'],$action];$robotHint=true;
                }
            }
        }
        if(!$parsed&&!$matches){
            // Older custom rules were often only a text response on the bare robot name.
            foreach($items as $item)if(($item['entry']['ai']['type']??'')==='robot'
                && in_array($s,self::aliases($item,true),true))
                return $reply('Bitte eine Aktion für den Roboter nennen. Keine Aktion ausgeführt.');
            if(preg_match('/^(?:(?:oben|unten|garten) (?:staubsaugen|maehen|reinigen|reinigung)|(?:staubsaugen|reinigung) (?:oben|unten)|(?:staubsauger) (?:oben|unten)|(?:oben|unten) staubsauger|rasen maehen|maehe den rasen)$/D',$s))
                return $reply('Bitte den gewünschten Roboter ausdrücklich nennen oder den Sprachbefehl im RoomsCatalog zuordnen. Keine Aktion ausgeführt.');
            return null;
        }
        foreach($items as $i=>$item){
            if(($item['entry']['ai']['type']??'')!=='robot')continue;
            $aliases=self::aliases($item,true);
            foreach($parsed as $action=>$target){
                if(in_array($target,$aliases,true))$matches[$i.':'.$action]=[$item['entry'],$action];
                foreach($aliases as $alias)if(preg_match('/(?:^| )'.preg_quote($alias,'/').'(?:$| )/',$target))$robotHint=true;
            }
        }
        if($robotHint&&preg_match('/\b(?:nicht|kein|keine|oder|danach|ausser|und)\b/',$s))
            return $reply('Bitte einen eindeutigen Roboterauftrag nennen. Keine Aktion ausgeführt.');
        if(count($matches)>1||($robotHint&&(!$matches||count($parsed)>1)))return $reply('Bitte genau einen Roboter und eine Aktion nennen. Keine Aktion ausgeführt.');
        if(!$matches)return null;
        [$entry,$action]=reset($matches);
        // Reject multiple catalog entries pointing to the same physical instance.
        $id=self::robotSource($entry);$count=0;
        foreach($items as $item)if(($item['entry']['ai']['type']??'')==='robot'&&self::robotSource($item['entry'])===$id)$count++;
        if($count!==1)return $reply('Roboter-Zuordnung ist nicht eindeutig. Keine Aktion ausgeführt.');
        return self::robotExecute($entry,$action,$globalEnabled);
    }
}
