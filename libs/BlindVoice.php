<?php
declare(strict_types=1);

/** Natural German phrases resolved only against the live, explicitly approved inventory.
 * Unknown/ambiguous scopes never become a group command. No AI-selected object IDs. */
final class IJSBlindSpeech
{
    public static function norm(string $s):string
    {
        $s=strtr(strtolower(strtr($s,['Ä'=>'ä','Ö'=>'ö','Ü'=>'ü','ẞ'=>'ß'])),['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss','%'=>' prozent ']);
        return trim(preg_replace('/[^a-z0-9]+/',' ',strtr($s,['jalousienszenen'=>'jalousien szenen','jalousienszene'=>'jalousien szene','jalousieszene'=>'jalousie szene','rolllaeden'=>'rollladen','rollaeden'=>'rolladen']))??'');
    }
    private static function clean(string $s):string
    {
        return trim(preg_replace('/ +/',' ',preg_replace('/\b(?:bitte|doch|mal|jetzt|mir|du|kannst|koenntest|wuerdest|moechte|ich|die|der|das|den|dem|des|eine|einen|ein|im|in|am|an|vom|von|zum|zur|und|auf|zu|mit|fuer|ist|sind|stehen|steht|hat|haben|wie|weit|viel|viele|es|gibt|welche|welcher|welches|wieviele|wieviel|alle|aller|allen|gesamt|jalousie[n]?|raffstore[ns]?|rollladen|rolladen|rollos?|beschattung|position|lamellen?|prozent|geoeffnet|geschlossen|offen|unten|oben|rauf|hoch|runter|herunter|oeffne[n]?|schliesse[n]?|schliess|fahre[n]?|fahr|mache[n]?|mach|stelle[n]?|stell|setze[n]?|stoppe[n]?|stopp?|halte[n]?|beschatte[n]?|beschatten|luefte[n]?|lueften|halb|aktivier[en]*|starte[n]?|ausfuehren|ausfuehre|aus|anzeigen|zeige[n]?|zeig|status|zustand|sperre|gesperrt|warum|wieso|wind|boeen|szene[n]?|programm|profile?|schatten)\b/',' ',$s)??'')??'');
    }
    private static function numeric(string $s):?int
    {
        if(preg_match('/^(?:0|[1-9][0-9]?|100)$/D',$s))return (int)$s;
        $one=['null'=>0,'ein'=>1,'eins'=>1,'zwei'=>2,'drei'=>3,'vier'=>4,'fuenf'=>5,'sechs'=>6,'sieben'=>7,'acht'=>8,'neun'=>9,'zehn'=>10,'elf'=>11,'zwoelf'=>12,'dreizehn'=>13,'vierzehn'=>14,'fuenfzehn'=>15,'sechzehn'=>16,'siebzehn'=>17,'achtzehn'=>18,'neunzehn'=>19,'hundert'=>100,'einhundert'=>100];
        $tens=['zwanzig'=>20,'dreissig'=>30,'vierzig'=>40,'fuenfzig'=>50,'sechzig'=>60,'siebzig'=>70,'achtzig'=>80,'neunzig'=>90];
        if(isset($one[$s]))return $one[$s];
        if(isset($tens[$s]))return $tens[$s];
        if(preg_match('/^([a-z]+)und([a-z]+)$/D',$s,$m)&&isset($one[$m[1]],$tens[$m[2]])&&$one[$m[1]]>0&&$one[$m[1]]<10)return $one[$m[1]]+$tens[$m[2]];
        return null;
    }
    public static function parse(string $text,array $rows,array $named,bool $questionIntent=false):array
    {
        $s=self::norm($text);
        if($s===''||strlen($s)>380)return [];
        $has=static fn($pattern)=>preg_match('/\b(?:'.$pattern.')\b/',$s)===1;
        $blind=$has('jalousien?|raffstores?|rollladen|rolladen|rollos?|beschattung|lamellen?');
        $sceneWord=$has('szenen?|programm');
        $question=$questionIntent||preg_match('/^(?:wie|welche[rsnm]?|wieviel[e]?|sind|ist|was|warum|wieso|stehen|steht|hat|haben|gibt)\b/',$s)===1;
        $nav=preg_match('/^(?:(?:oeffne|zeige|zeig) (?:die )?(?:kachel|ansicht|menue) )?(?:jalousien?|raffstores?|rollladen|rolladen|rollos?)$/D',$s);
        if($nav&&!$question)return [];
        $command=$has('oeffne[n]?|schliesse[n]?|schliess|fahre[n]?|fahr|mache[n]?|mach|stelle[n]?|stell|setze[n]?|stoppe[n]?|stopp?|halte[n]?|beschatte[n]?|luefte[n]?|aktivier[en]*|starte[n]?|ausfuehren|ausfuehre');
        $query=$question||$has('status|zustand|anzeigen|zeige[n]?|zeig');
        $owned=$blind||$sceneWord;
        $reject=static fn($msg)=>['kind'=>'error','message'=>$msg];
        $name=self::clean($s);
        // Keep scene names intact even if they contain words such as "Mitte".
        $sceneCandidates=[];
        foreach($named as $group=>$def){
            $titles=array_map(static fn($v)=>self::norm((string)$v),array_merge([(string)$def['title']],(array)($def['aliases']??[])));
            foreach($titles as $title){
            $titlesAuto=['morgen'=>'morgens','morgens'=>'morgen','abend'=>'abends','abends'=>'abend'];
            $variants=[$title,$titlesAuto[$title]??$title];
            foreach(array_unique($variants) as $title){
            if($title!==''&&($title===$name||preg_match('/(?:^| )'.preg_quote($title,'/').'(?:$| )/',$s)===1)){
                $stripped=trim(preg_replace('/\b(?:bitte|die|der|das|szene[n]?|jalousie[n]?|raffstore[ns]?|programm|aktiviere[n]?|starte[n]?|ausfuehren|ausfuehre|fahre[n]?|fahr|stoppe[n]?|stopp?|oeffne[n]?|schliesse[n]?|auf|zu|beschatten|beschatte|lueften|luefte|mitte|welche|wie|ist|sind|status|zeige[n]?|anzeigen|jetzt)\b/',' ',$s)??'');
                $stripped=trim(preg_replace('/ +/',' ',$stripped)??'');
                if($title===$stripped||$title===$name)$sceneCandidates[$group]=$def;
            }
            }
            }
        }
        if($sceneCandidates&&($sceneWord||$blind||$has('aktiviere|starte|ausfuehre|ausfuehren'))){
            if(count($sceneCandidates)!==1)return $reject('Welche Jalousienszene meinst du?');
            if($has('nicht|kein[e]?|ausser|ohne|oder|statt|danach|anschliessend'))return $reject('Bitte nenne einen eindeutigen Szenenauftrag.');
            $group=array_key_first($sceneCandidates);$def=$sceneCandidates[$group];
            $mode=$has('stoppe[n]?|stopp?')?'stop':($has('oeffne[n]?|auf')?'open':($has('schliesse[n]?|zu')?'close':($has('beschatte[n]?|beschattung')?'shade':($has('luefte[n]?|lueften')?'vent':($has('mitte|halb')?'middle':'run')))));
            if($query)return ['kind'=>'query','group'=>$group,'filter'=>'','title'=>$def['title'],'refs'=>$def['refs']];
            if(!$command&&!$sceneWord)return [];
            if(isset($def['targets'])&&$mode!=='stop')$mode='run';
            if(!isset($def['targets'])&&$mode==='run')return $reject('Diese Gruppe braucht eine Aktion: öffnen, schließen oder beschatten.');
            return ['kind'=>'command','group'=>$group,'scene'=>$mode,'title'=>$def['title']];
        }
        if($sceneWord&&$query&&($blind||$name===''||$name==='verfuegbar'))return ['kind'=>'scenes'];
        if(!$blind)return []; // Other kinds of scenes and devices stay in existing voice rules.
        if(!$query&&preg_match('/(?:[-−]\s*\d|\d[,.]\d)/u',$text))return $reject('Bitte eine ganze Position zwischen 0 und 100 Prozent angeben.');
        if(!$query&&$has('nicht|kein[e]?|ausser|ohne|oder|statt|danach|anschliessend'))return $reject('Bitte nenne genau einen Jalousieauftrag ohne Ausnahmen.');
        // Extract explicit percentage phrases. Only position first and optional lamella second.
        $percent=[];$raw=preg_replace_callback('/\b([a-z]+|[0-9]+) prozent\b/',static function($m)use(&$percent){$percent[]=self::numeric($m[1]);return ' ';},$s);
        if(!$percent&&preg_match('/\bauf ([0-9]+)$/D',$s,$num)){ $percent[] = self::numeric($num[1]); $raw=preg_replace('/\bauf [0-9]+$/D',' ',$s); }
        if(in_array(null,$percent,true)||count($percent)>2)return $reject('Bitte eine Position zwischen 0 und 100 Prozent angeben.');
        $scope=self::clean($raw??$s);
        // Mitte can be a location (Wintergarten/Stiegenhaus), not a preset.

        $scope=trim(preg_replace('/\b(?:ganz|ganze[nrs]?|hauses|haus|etage|stockwerk|erster|erste|zweiter|zweite|stock|welche|sind|wieviel[e]?|denn|nicht|aktuell|gerade|schon|noch|verfuegbar|wird|werden|angekommen|fertig)\b/',' ',$scope)??'');
        $scope=trim(preg_replace('/ +/',' ',$scope)??'');
        $groups=[];$devices=[];$rooms=[];$deviceAliases=[];
        foreach($rows as $ref=>$m){
            $room=self::norm((string)($m['roomLabel']??$m['room']));
            $title=self::norm((string)$m['title']);
            if($room!=='')$rooms[$room]='ROOM:'.$m['room'];
            if($room!==''&&$room!==$title)$rooms[self::norm((string)$m['room'])]='ROOM:'.$m['room'];
            $aliases=[$title,trim(self::norm((string)($m['floor']??'')).' '.$title)];
            foreach((array)($m['voiceAliases']??[]) as $a)$aliases[]=self::norm((string)$a);
            foreach(array_unique($aliases) as $alias)if($alias!=='')$deviceAliases[$alias][$ref]=$m;
        }
        $floors=['eg'=>'EG','erdgeschoss'=>'EG','og'=>'OG','obergeschoss'=>'OG','keller'=>'KG','kg'=>'KG'];
        if(!isset($deviceAliases[$scope])&&!isset($rooms[$scope])&&!isset($floors[$scope])){
            $without=trim(preg_replace('/ +/',' ',preg_replace('/\bmitte\b/',' ',$scope)??'')??'');
            if($without===''||isset($deviceAliases[$without])||isset($rooms[$without])||isset($floors[$without]))$scope=$without;
        }
        $devices=$deviceAliases[$scope]??[];
        // Explicit plural or "alle" selects the room, not its first matching device.
        if(isset($floors[$scope]))$group=$floors[$scope];
        elseif(count($devices)===1&&(!isset($rooms[$scope])||!$has('alle|jalousien|raffstores|rollos')))$group='DEVICE:'.array_key_first($devices);
        elseif(isset($rooms[$scope]))$group=$rooms[$scope];
        elseif(count($devices)>1)return $reject('Mehrere Jalousien passen. Bitte nenne den Raum und die genaue Jalousie.');
        elseif($scope===''&&($query||$has('alle|jalousien|raffstores|rollos|haus')))$group='ALL';
        else return $reject('Welche Jalousie oder welchen Raum meinst du?');
        $title=str_starts_with($group,'DEVICE:')?($devices[substr($group,7)]['title']??$scope):($group==='ALL'?'Ganzes Haus':($scope?:$group));
        if($query){
            $filter=$has('welche|wieviel[e]?|wie viele')?($has('offen|geoeffnet|oben')?'open':($has('geschlossen|zu|unten')?'closed':'')):'';
            return ['kind'=>'query','group'=>$group,'title'=>$title,'filter'=>$filter,'wind'=>$has('wind|boeen|gesperrt|warum|wieso')];
        }
        $modes=[];
        foreach(['stop'=>'stoppe[n]?|stopp?|halte[n]?','open'=>'oeffne[n]?|oben|rauf|hoch','close'=>'schliesse[n]?|schliess|geschlossen|unten|runter|herunter','shade'=>'beschatte[n]?|beschattung|schatten','vent'=>'luefte[n]?|lueften','middle'=>'mitte|halb'] as $mode=>$pattern)if($has($pattern)&&!($mode==='middle'&&str_contains($scope,'mitte')&&!$has('halb')))$modes[]=$mode;
        if($percent){
            if($modes)return $reject('Bitte eine eindeutige Sollposition angeben.');
            if(count($percent)===2&&!$has('lamellen?'))return $reject('Bitte die Lamellenposition ausdrücklich nennen.');
            if(count($percent)===1&&$has('lamellen?')){
                if(!str_starts_with($group,'DEVICE:'))return $reject('Bitte für reine Lamellenverstellung eine einzelne Jalousie nennen.');
                $mode='tilt_only:'.$percent[0];
            }else if(count($percent)===1&&in_array($percent[0],[0,100],true))$mode=$percent[0]===0?'open':'close';
            else $mode='position:'.$percent[0].(count($percent)===2?':'.$percent[1]:'');
        }else{
            if(!$modes&&$has('auf')&&!$has('zu'))$modes[]='open';
            if(!$modes&&$has('zu')&&!$has('auf'))$modes[]='close';
            if(count($modes)!==1)return $reject('Soll ich öffnen, schließen, stoppen, beschatten oder eine Position anfahren?');
            $mode=$modes[0];
        }
        return ['kind'=>'command','group'=>$group,'scene'=>$mode,'title'=>$title];
    }
}

trait IJSBlindVoice
{
    /** Invoked only by the authenticated Alexa action template; central motion guards remain authoritative. */
    public function VoiceCommand(int $catalogId,string $text,bool $allowActions,bool $questionIntent):string
    {
        try{
            [$id,$catalog]=$this->catalog();
            if($id!==$catalogId||!$this->ReadPropertyBoolean('Active')||$this->houseModeState()!=='manual')return '{}';
            $rows=$this->mappings();$live=IAHJalousieCore::catalogRows($catalog);
            foreach($rows as $ref=>&$m){
                if(!isset($live[$ref])||$live[$ref]['legacyAction']!==$m['legacyAction'])throw new RuntimeException('Katalogzuordnung geändert.');
                $leaf=$catalog;foreach($live[$ref]['path'] as $part)$leaf=$leaf[$part];
                $aliases=$leaf['synonyms']??[];
                $m['roomLabel']=$live[$ref]['roomLabel'];
                $m['voiceAliases']=is_string($aliases)?preg_split('/[,;\n]+/',$aliases,-1,PREG_SPLIT_NO_EMPTY):(is_array($aliases)?array_filter($aliases,'is_string'):[]);
            }unset($m);
            $named=$this->namedGroups();$p=IJSBlindSpeech::parse($text,$rows,$named,$questionIntent);
            if(!$p)return '{}';
            $out=['handled'=>true,'status'=>'Hinweis','title'=>$p['title']??'Jalousien','rows'=>[]];
            if($p['kind']==='error')return IAHLightingCatalog::json($out+['answer'=>$p['message']]);
            if($p['kind']==='scenes'){
                foreach($named as $n)$out['rows'][]=['label'=>$n['title'],'value'=>count($n['refs']).' Jalousien'];
                $out['answer']=$named?'Verfügbare Jalousienszenen: '.implode(', ',array_column($named,'title')).'.':'Es sind noch keine Jalousienszenen gespeichert.';
                return IAHLightingCatalog::json($out);
            }
            $group=$p['group'];
            if($p['kind']==='command'){
                if(!$allowActions)return IAHLightingCatalog::json($out+['answer'=>'Die Alexa-Jalousiesteuerung ist nicht freigegeben.']);
                if(str_starts_with($p['scene'],'tilt_only:')){
                    $ref=substr($group,7);$m=$rows[$ref]??[];
                    $q=json_decode($this->GetBuffer('Queue'),true)?:[];
                    $state=IAHJalousieRuntime::read($m['positionFeedback']??0);
                    $pos=IAHJalousieCore::percent($state['value']??null);
                    if(isset($q[$ref])||$pos===null||empty($m['tiltSet'])||!$this->currentTarget($state,$m['positionSet'],$pos,time()))
                        return IAHLightingCatalog::json($out+['answer'=>'Lamellenverstellung benötigt eine aktuelle bestätigte Position im Stillstand. Bitte Position und Lamelle gemeinsam angeben.']);
                    $p['scene']='tilt:'.$pos.':'.substr($p['scene'],10);
                }
                $plan=json_decode($this->PlanScene($group,$p['scene']),true);
                if(!isset($plan['plan']))return IAHLightingCatalog::json($out+['answer'=>'Der Auftrag kann nicht geprüft werden.']);
                foreach($plan['plan'] as $item){
                    $target=$item['target'];$out['rows'][]=['label'=>$item['title'],'value'=>$item['blockers']?'Gesperrt: '.implode(', ',$item['blockers']):(!empty($target['stop'])?'Stopp':('Soll '.$target['position'].' %'.(isset($target['tilt'])?' · Lamelle '.$target['tilt'].' %':'')))];
                }
                $answer=$this->ExecuteScene($group,$p['scene']);
                $out['status']=str_ends_with($answer,'Aufträge vorgemerkt (noch nicht bestätigt).')?'Auftrag vorgemerkt':'Hinweis';
                $out['answer']=$out['title'].': '.$answer;
                return IAHLightingCatalog::json($out);
            }
            $selected=[];$unknown=0;$open=0;$closed=0;$partial=0;$queue=json_decode($this->GetBuffer('Queue'),true)?:[];
            foreach($rows as $ref=>$m){
                // Read-only whole-house questions include the direct-only door, unlike group commands.
                $yes=isset($p['refs'])?in_array($ref,$p['refs'],true):($group==='ALL'||($group==='ROOM:'.$m['room'])||($group===$m['floor'])||($group==='DEVICE:'.$ref));
                if(!$yes)continue;
                $state=IAHJalousieRuntime::read($m['positionFeedback']);$pos=IAHJalousieCore::percent($state['value']??null);
                $angle=$m['tiltFeedback']?IAHJalousieCore::slatValue(IAHJalousieRuntime::read($m['tiltFeedback']),IAHJalousieCore::slatEncoding(IAHJalousieRuntime::metadata($m['tiltFeedback']))):[];
                $tilt=IAHJalousieCore::percent($angle['value']??null);
                $kind=$pos===null?'unknown':($pos===($m['openPosition']??0)?'open':($pos===($m['closedPosition']??100)?'closed':'partial'));
                if($kind==='open')++$open;elseif($kind==='closed')++$closed;elseif($kind==='partial')++$partial;else ++$unknown;
                if(($p['filter']??'')!==''&&$p['filter']!==$kind)continue;
                $value=$pos===null?'Keine Rückmeldung':$pos.' %'.($kind==='open'?' geöffnet':($kind==='closed'?' geschlossen':''));
                if($tilt!==null)$value.=' · Lamelle '.$tilt.' %';
                if(isset($queue[$ref]))$value.=' · Auftrag läuft';
                $out['rows'][]=['label'=>$m['title'],'value'=>$value];$selected[]=$m['title'].' '.$value;
            }
            $out['status']='Rückmeldung';
            $out['answer']=count($selected)<=3&&$selected?implode(', ',$selected).'.':$out['title'].': '.$open.' geöffnet, '.$closed.' geschlossen, '.$partial.' in Zwischenposition, '.$unknown.' ohne Rückmeldung.';
            if(($p['filter']??'')!==''&&!$selected)$out['answer']='Keine passenden Jalousien mit bestätigter Rückmeldung gefunden.';
            if(!empty($p['wind'])){
                $w=json_decode($this->GetBuffer('WindState'),true)?:[];
                $valid=time()-($w['at']??0)<=25&&($w['at']??0)<=time();
                $out['answer'].=$valid?(($w['alarm']??true)?' Windschutz aktiv.':' Kein Windalarm.').' Windsperre am Bus: '.($w['output']??'unbekannt').'.':' Winddaten fehlen oder sind veraltet.';
                $plan=json_decode($this->PlanScene($group,'open'),true);
                $blocked=array_values(array_filter($plan['plan']??[],static fn($r)=>!empty($r['blockers'])));
                if($blocked)$out['answer'].=' '.count($blocked).' Fahrtfreigaben fehlen.';
                foreach($blocked as $row)$out['rows'][]=['label'=>$row['title'].' · Sperre','value'=>implode(', ',$row['blockers'])];
            }
            return IAHLightingCatalog::json($out);
        }catch(Throwable $e){if(!preg_match('/\b(?:jalousien?|jalousien?szenen?|rollladen|rolladen|rollos?|raffstores?|lamellen?|beschattung)\b/',IJSBlindSpeech::norm($text)))return '{}';return IAHLightingCatalog::json(['handled'=>true,'status'=>'Fehler','title'=>'Jalousien','answer'=>'Jalousiesteuerung derzeit nicht verfügbar.','rows'=>[]]);}
    }
}
