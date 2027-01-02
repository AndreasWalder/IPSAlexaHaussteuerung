<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';

/** One locally generated diagnostic export. No scripts, actions, bus reads or external requests. */
final class IAHUnifiedHouseDiagnostics
{
    /** Strictly select current, explicitly matched cached reports; never tick another module. */
    public static function snapshot(array $candidates,int $catalogId,string $hash,int $now,int $maxAge,bool $controller=false,bool $lightRecovery=false): array
    {
        $active=array_values(array_filter($candidates,static fn($c)=>($c['active']??false)===true));
        if(count($active)!==1)return ['state'=>!$candidates?'missing':(!$active?'disabled':'ambiguous'),'instances'=>array_column($candidates,'instance')];
        $candidate=$active[0];$r=$candidate['report']??[];$at=(int)($r['at']??0);
        $actions=$r['deviceActions']??-1;
        $allowedRecovery=$lightRecovery&&($r['mode']??'')==='analysis_with_opt_in_recovery'&&is_int($actions)&&$actions>=0&&$actions<=2
            &&($r['transitions']['deviceActions']??-1)===$actions;
        $sceneCount=$r['dynamicScenes126']['deviceActions']??0;
        $recoveryCount=$r['transitions']['deviceActions']??-1;
        if($lightRecovery&&($r['mode']??'')==='opt_in_scenes'&&($r['dynamicScenes126']['actionsEnabled']??false)===true
            &&is_int($sceneCount)&&$sceneCount>=0&&is_int($recoveryCount)&&$recoveryCount>=0&&$recoveryCount<=2
            &&$actions===$sceneCount+$recoveryCount)$allowedRecovery=true;
        $state=match(true){
            !$at=>'unavailable',
            ($r['catalogId']??0)!==$catalogId||($r['catalogHash']??'')!==$hash=>'catalog_mismatch',
            $at>$now+60||$now-$at>$maxAge=>'stale',
            ($r['deviceActions']??-1)!==0&&!$allowedRecovery&&(!$controller||($r['mode']??'')!=='manual'||!is_int($r['deviceActions']??null)||$r['deviceActions']<0)=>'unexpected_actions',
            default=>'current'
        };
        return ['state'=>$state,'instance'=>$candidate['instance'],'at'=>$at,'publishKNX'=>$candidate['publishKNX']??null,'report'=>$state==='current'?$r:null];
    }

    /** Stable review identity, not textual timestamps. A disappeared review is not proof of repair. */
    public static function observe(array $state,array $findings,int $now,string $hash): array
    {
        $current=[];$dropped=0;
        foreach($findings as $f) {
            if(($f['kind']??'')!=='review')continue;
            $refs=array_values(array_unique(array_filter(array_merge([$f['ref']??''],(array)($f['refs']??[])))));sort($refs);
            $key=hash('sha256',IAHLightingCatalog::json([$f['code']??'unknown',$f['id']??0,$refs,$f['ga']??'',$f['instance']??0]));
            if(!isset($current[$key])&&count($current)>=500){$dropped++;continue;}
            $current[$key]=array_intersect_key($f,array_flip(['code','ref','refs','id','instance','ga','note','kind']));
        }
        $baseline=(array)($state['baseline']??[]);
        $pending=(array)($state['pending']??[]);
        if(!empty($state['baselineAt']))foreach($current as $key=>$f) {
            if(isset($baseline[$key]))continue;
            if(!isset($pending[$key])&&count($pending)>=500){$dropped++;continue;}
            $pending[$key]=['firstSeen'=>$pending[$key]['firstSeen']??$now,'lastSeen'=>$now,'finding'=>$f];
        }
        $state['current']=$current;$state['pending']=$pending;$state['currentHash']=$hash;$state['at']=$now;
        $state['truncated']=!empty($state['truncated'])||$dropped>0;
        return $state;
    }

    public static function changes(array $state): array
    {
        $current=(array)($state['current']??[]);$baseline=(array)($state['baseline']??[]);
        $new=[];
        foreach($state['pending']??[] as $key=>$f)$new[]=$f+['observedNow'=>isset($current[$key])];
        return ['baselineAt'=>$state['baselineAt']??null,'catalogChanged'=>isset($state['baselineHash'])&&$state['baselineHash']!==($state['currentHash']??''),
            'currentReviews'=>count($current),'newSinceLastExport'=>$new,'noLongerObserved'=>array_values(array_diff_key($baseline,$current)),
            'truncated'=>!empty($state['truncated']),'note'=>'Erster Export ist die Vergleichsbasis. Nicht mehr beobachtet bedeutet nicht sicher behoben. Stichproben können Hinweise auslassen.'];
    }

    public static function exported(array $state): array
    {
        $state['baseline']=$state['current']??[];$state['baselineAt']=$state['at']??time();
        $state['baselineHash']=$state['currentHash']??'';$state['pending']=[];$state['truncated']=false;return $state;
    }

    /** Compare absolute DPT5.001 and relative DPT3.007 receiving mappings, not guessed payload types. */
    public static function dptConflicts(array $instances): array
    {
        $absolute=[];$relative=[];
        foreach($instances as $i) {
            foreach($i['addresses']??[] as $a) {
                if(($i['dpt']??'')==='5.001')$absolute[$a['ga']][]=$i['id'];
                if(($i['dpt']??'')==='3.007'&&!empty($i['receive']))$relative[]=[$i,$a];
            }
        }
        $out=[];
        foreach($relative as [$i,$a]) if(isset($absolute[$a['ga']]))$out[]=['kind'=>'review','code'=>'knx_dpt_mapping_conflict','id'=>$i['id'],'instance'=>$i['id'],'ga'=>$a['ga'],'role'=>$a['role'],'absoluteInstances'=>array_values(array_unique($absolute[$a['ga']])),
            'note'=>$i['name'].': DPT 3.007 empfängt auch die absolute DPT 5.001 GA '.$a['ga'].'. Zuordnung prüfen; keine automatische Änderung.'];
        return $out;
    }

    public static function dptInventory(): array
    {
        $out=[];
        foreach(['3.007'=>'{EB931B1A-3A4A-47E9-AC67-D2A0D285B60C}','5.001'=>'{EBD0EE8D-DFA5-449F-BBE4-49CFC5F0EEB4}'] as $dpt=>$module)
            foreach(IPS_GetInstanceListByModuleID($module) as $id) {
                try {
                    $c=json_decode(IPS_GetConfiguration($id),true,512,JSON_THROW_ON_ERROR);
                    if((int)($c['Dimension']??0)!==(int)substr($dpt,2))continue;
                    $mapping=$c['Mapping']??[];
                    $maps=is_array($mapping)?$mapping:json_decode((string)$mapping,true);
                    $addresses=[];
                    foreach(array_merge([$c],is_array($maps)?$maps:[]) as $index=>$m) {
                        if(!is_array($m)||!isset($m['Address1'],$m['Address2'],$m['Address3']))continue;
                        $ga=implode('/',[$m['Address1'],$m['Address2'],$m['Address3']]);
                        if(!preg_match('/^\d{1,2}\/\d\/\d{1,3}$/D',$ga))continue;
                        $addresses[]=['ga'=>$ga,'role'=>$index===0?'primary':'mapping'];
                    }
                    $out[]=['id'=>$id,'name'=>IPS_GetName($id),'dpt'=>$dpt,'receive'=>(bool)($c['CapabilityReceive']??false),'addresses'=>$addresses];
                }catch(Throwable $e){continue;}
            }
        return $out;
    }

    /** Redact credential fields and opaque values before writing a user-shareable file.
     * Raw request bodies, auth headers, transcripts and arbitrary string variable values are not exported. */
    public static function redactedKey(string $key): bool
    {
        return (bool)preg_match('/password|passwort|secret|token|api.?key|authorization|cookie|credential|signing.?key|private.?key|session.?id|raw.?request|raw.?response|transcript|(?:^|_)url$|(?:^|_)host$|webhook|email/i',$key);
    }

    public static function redact(mixed $v,string $key='',int $depth=0): mixed
    {
        if(self::redactedKey($key))return '[ausgeblendet]';
        if($depth>30)return '[Tiefenlimit]';
        if(is_array($v)){
            $out=[];foreach($v as $k=>$x)$out[$k]=self::redact($x,(string)$k,$depth+1);
            return $out;
        }
        if(!is_string($v))return $v;
        // Nested JSON strings are common in catalog rules; sanitize decoded contents too.
        if(strlen($v)<=256*1024&&preg_match('/^\s*[\[{]/',$v)){
            $decoded=json_decode($v,true);
            if(is_array($decoded))return self::redact($decoded,'',$depth+1);
        }
        // Never export credential-like log lines or endpoint details.
        if(preg_match('/(?:authorization|bearer|password|passwort|api.?key|access.?token|refresh.?token|secret|cookie)\s*[:=]|\bBearer\s+\S+/i',$v))return '[vertraulicher Inhalt ausgeblendet]';
        $v=preg_replace('~(?:https?|rtsp|smb|wss?)://[^\s"<>]+~i','[Adresse ausgeblendet]',$v)??'';
        $v=preg_replace('/\b(?:sk-[A-Za-z0-9_-]+|eyJ[A-Za-z0-9_.-]+)\b/','[Schlüssel ausgeblendet]',$v)??'';
        return mb_substr($v,0,8*1024);
    }

    public static function readCatalog(int $id,bool $redact=true): array
    {
        if($id<=0||!IPS_ScriptExists($id))return ['id'=>$id,'state'=>'missing'];
        try {
            [$catalog,$hash]=IAHLightingCatalog::read($id);
            return ['id'=>$id,'state'=>'available','hash'=>$hash,'catalog'=>$redact?self::redact($catalog):$catalog];
        }catch(Throwable $e){return ['id'=>$id,'state'=>'not_static_or_unavailable'];}
    }

    /** All catalog domains, not only lighting. Only explicit variable roles are inspected, no commands executed. */
    public static function catalogVariables(array $catalog): array
    {
        $ids=[];$rooms=$catalog['rooms']??$catalog;
        foreach($rooms as $room=>$r) foreach((array)($r['domains']??[]) as $domain=>$groups)
            foreach((array)$groups as $group=>$devices) foreach((array)$devices as $key=>$device) {
                if(!is_array($device))continue;
                $bindings=(array)($device['ai']['variables']??[]);
                foreach(['state','toggle','value','set','id'] as $role)if(isset($device[$role]))$bindings[$role]=$device[$role];
                foreach($bindings as $role=>$id)if((is_int($id)||(is_string($id)&&ctype_digit($id)))&&(int)$id>0)
                    $ids[(int)$id][]=['room'=>$room,'domain'=>$domain,'group'=>$group,'device'=>$key,'role'=>$role];
            }
        $result=[];
        foreach(array_slice($ids,0,1500,true) as $id=>$uses) {
            $entry=['id'=>$id,'uses'=>$uses,'exists'=>IPS_VariableExists($id)];
            if($entry['exists']){
                $m=IPS_GetVariable($id);$entry['type']=$m['VariableType']??null;$entry['updated']=$m['VariableUpdated']??null;
                $entry['action']=$m['VariableAction']??0;$entry['customAction']=$m['VariableCustomAction']??0;
                $value=GetValue($id);
                if(is_bool($value)||is_int($value)||is_float($value))$entry['value']=$value;
            }
            $result[]=$entry;
        }
        return ['total'=>count($ids),'truncated'=>count($ids)>count($result),'variables'=>$result,'note'=>'Nur explizite Katalogreferenzen; String-Messwerte werden aus Datenschutzgründen nicht exportiert.'];
    }

    public static function child(int $parent,string $ident): int
    {
        foreach(IPS_GetChildrenIDs($parent) as $id)if((IPS_GetObject($id)['ObjectIdent']??'')===$ident)return $id;
        return 0;
    }

    public static function variable(int $parent,string $ident): mixed
    {
        $id=self::child($parent,$ident);
        return $id&&IPS_VariableExists($id)?GetValue($id):null;
    }

    public static function recentLogs(string $raw,int $limit=100): array
    {
        $lines=preg_split('/\R/',substr($raw,-256*1024))?:[];
        $result=[];
        foreach(array_slice($lines,-$limit) as $line){
            if(trim($line)==='')continue;
            // Do not export arbitrary complete request bodies or authentication material.
            if(preg_match('/authorization|bearer|password|passwort|api.?key|token|secret|cookie|raw.?request|raw.?response/i',$line)){$result[]='[vertrauliche Meldung ausgeblendet]';continue;}
            $result[]=self::redact($line);
        }
        return $result;
    }

    /** Bounded 24-hour counts are historical, never a proof of a current loop. */
    public static function trafficHotspots(array $statistics,array $events,int $now): array
    {
        $recent=[];
        foreach($events as $e){
            if(($e['kind']??'')!=='knx'||!isset($e['ga'],$e['time'])||(float)$e['time']<$now-15*60||(float)$e['time']>$now+5)continue;
            $ga=(string)$e['ga'];$key=implode('|',[$e['pa']??'', $e['apci']??'', $e['payload']??'']);
            $recent[$ga][$key][]=(int)$e['time'];
        }
        $out=[];
        foreach($statistics['topKeys']??[] as $key=>$count){
            if(!str_starts_with($key,'knx:')||(int)$count<1000)continue;
            $ga=substr($key,4);$sources=[];$recentCount=0;
            foreach($recent[$ga]??[] as $k=>$times){
                [$pa,$apci,$payload]=explode('|',$k,3);
                sort($times,SORT_NUMERIC);$distinct=array_values(array_unique($times));$n=count($distinct);
                $sources[]=['pa'=>$pa,'apci'=>$apci,'payload'=>$payload,'rows'=>count($times),'distinctSeconds'=>$n,
                    'first'=>$times[0],'last'=>end($times),'meanIntervalSeconds'=>$n>1?($distinct[$n-1]-$distinct[0])/($n-1):null];
                $recentCount+=count($times);
            }
            usort($sources,static fn($a,$b)=>$b['rows']<=>$a['rows']);
            $out[]=['ga'=>$ga,'retained24hRows'=>(int)$count,'recentSampleRows'=>$recentCount,'sources'=>array_slice($sources,0,8),
                'state'=>$recentCount?'seen_in_recent_sample':'historical_only','note'=>'Häufige erfasste Zeilen, keine vollständige Busstatistik und kein Schleifennachweis.'];
        }
        return array_slice($out,0,30);
    }

    /** Retain log timestamps, including undated continuation lines, and distinguish baseline age. */
    public static function warningSummary(array $messages,int $baseline,int $now): array
    {
        $rows=[];$at=0;
        foreach($messages as $line){
            if(!is_string($line)||trim($line)==='')continue;
            if(preg_match('/^(\d{2}\.\d{2}\.\d{4})[ ,]+(\d{2}:\d{2}:\d{2})/',$line,$m)){
                $d=DateTimeImmutable::createFromFormat('!d.m.Y H:i:s',$m[1].' '.$m[2]);
                $at=$d?$d->getTimestamp():0;
            }else{
                // A line without its own timestamp may be an independent truncated entry.
                $at=0;
            }
            $signature=preg_replace('/^\d{2}\.\d{2}\.\d{4}[ ,]+\d{2}:\d{2}:\d{2}\s*/','',$line)??$line;
            $key=hash('sha256',$signature);
            $r=$rows[$key]??['message'=>$signature,'rows'=>0,'firstSeen'=>null,'lastSeen'=>null,'undatedRows'=>0,'sincePreviousExport'=>0];
            $r['rows']++;
            if(!$at||$at>$now+60)$r['undatedRows']++;
            else{$r['firstSeen']=$r['firstSeen']===null?$at:min($r['firstSeen'],$at);$r['lastSeen']=max($r['lastSeen']??0,$at);if($baseline>0&&$at>$baseline)$r['sincePreviousExport']++;}
            $rows[$key]=$r;
        }
        return ['baselineAt'=>$baseline?:null,'groups'=>array_values($rows),'note'=>'Zeilen aus begrenztem Logausschnitt; undatierte Meldungen nicht sicher neu, Dopplungen möglich.'];
    }

    public static function blindInventory(array $snapshot,array $expected):?array
    {
        $r=$snapshot['report']??[];
        if(($snapshot['state']??'')!=='current'||($r['houseTransfer']??'')!=='manual'||!$expected)return null;
        foreach(['items','variables','counts','findings'] as $field)if(!is_array($r[$field]??null))return null;
        $refs=array_column($r['items'],'ref');
        if(count($refs)!==count($expected)||array_diff(array_keys($expected),$refs))return null;
        foreach($r['items'] as $row){
            if(($row['ids']['legacyAction']??null)!==($expected[$row['ref']]['legacyAction']??0))return null;
        }
        return array_intersect_key($r,array_flip(['items','variables','counts','findings','at','handoverAudit','legacyControllers']))
            +['mode'=>'passive','deviceActions'=>0,'source'=>'jalousieController'];
    }

    public static function queueWarning(string $line):?array
    {
        if(!preg_match('/(?:Instanz|Instance)\s*#\s*(\d+)\b/iu',$line,$id))return null;
        if(!preg_match('/Warteschlange|MessageSink|message queue|verarbeitet ihre Nachrichten nicht/iu',$line))return null;
        preg_match('/(\d+)\s+(?:Nachrichten|messages)/iu',$line,$count);
        preg_match('/\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}:\d{2}/',$line,$at);
        return ['instance'=>(int)$id[1],'loggedAt'=>$at[0]??null,'queuedAtWarning'=>isset($count[1])?(int)$count[1]:null];
    }

    private static function queueOrigin(int $id):array
    {
        $origin=['resolved'=>false];
        try{
            if(function_exists('IPS_ScriptExists')&&IPS_ScriptExists($id)){
                return ['resolved'=>true,'scriptId'=>$id,'scriptName'=>self::redact(IPS_GetName($id))];
            }
            if(!IPS_InstanceExists($id))return $origin;
            $info=IPS_GetInstance($id)['ModuleInfo']??[];
            $origin['instanceName']=self::redact(IPS_GetName($id));
            $origin['moduleId']=$info['ModuleID']??'';
            $origin['moduleName']=$info['ModuleName']??'';
            if(!$origin['moduleId'])return $origin;
            $module=IPS_GetModule($origin['moduleId']);
            $origin['moduleName']=$module['ModuleName']??$origin['moduleName'];
            $origin['resolved']=$origin['moduleName']!=='';
            $library=$module['LibraryID']??'';
            if($library&&in_array($library,IPS_GetLibraryList(),true)){
                $origin['libraryId']=$library;
                $origin['libraryName']=IPS_GetLibrary($library)['Name']??null;
            }
        }catch(Throwable $e){}
        return $origin;
    }

    /** Report observed versions, never confuse library release date with installation. */
    public static function builds(array $before,int $now):array
    {
        if(!function_exists('IPS_GetLibraryList'))return $before;
        $out=[];
        foreach(IPS_GetLibraryList() as $id){
            try{
                $info=IPS_GetLibrary($id);
                $version=(string)($info['Version']??'');
                $build=$info['Build']??null;
                $old=$before[$id]??[];
                if($old&&$old['version']===$version&&$old['build']===$build){
                    $out[$id]=$old;
                    continue;
                }
                $out[$id]=['name'=>$info['Name']??'','version'=>$version,'build'=>$build,
                    'firstObservedAt'=>$now,'previousBuild'=>$old['build']??null,'previousVersion'=>$old['version']??null];
            }catch(Throwable $e){if(isset($before[$id]))$out[$id]=$before[$id];}
        }
        ksort($out);
        return $out;
    }

    public static function classify(array $log,array $builds,int $baseline,int $now,string $houseId):array
    {
        $since=$builds[$houseId]['firstObservedAt']??null;
        $counts=[];$new=[];$timeLines=[];$buildGroups=[];
        foreach($log['incidents']??[] as $idx=>$event){
            $stamp=strtotime($event['at']);
            $known=$stamp!==false&&$stamp>0&&$stamp<=$now;
            $lib=$event['origin']['libraryId']??'';
            $start=$builds[$lib]['firstObservedAt']??null;
            $age=match(true){
                !$known=>'undated',
                $baseline>0&&$stamp>$baseline=>'since_export',
                $baseline>0=>'earlier',
                default=>'first_export'
            };
            $counts[$age]=($counts[$age]??0)+1;
            $sinceBuild=$known&&$since?$stamp>=$since:null;
            if($sinceBuild)$new[]=$idx;
            $log['incidents'][$idx]+=['period'=>$age,'timestamp'=>$known?$stamp:null,
                'sinceHouseBuildObserved'=>$sinceBuild,'libraryBuild'=>$builds[$lib]['build']??null,
                'sinceLibraryBuildObserved'=>$known&&$start?$stamp>=$start:null];
            $signature='#'.$event['id'].' '.$event['source'].' '.($event['message']??'');
            $timeLines[]=$event['at'].' '.$signature;
            $key=hash('sha256',$signature);
            $g=$buildGroups[$key]??['message'=>$signature,'beforeObservedBuild'=>0,'sinceObservedBuild'=>0,'undatedOrUnknown'=>0,'lastSeen'=>null,'lastSinceBuild'=>null];
            $g[$sinceBuild===true?'sinceObservedBuild':($sinceBuild===false?'beforeObservedBuild':'undatedOrUnknown')]++;
            if($known)$g['lastSeen']=max($g['lastSeen']??0,$stamp);
            if($sinceBuild===true)$g['lastSinceBuild']=max($g['lastSinceBuild']??0,$stamp);
            $buildGroups[$key]=$g;
        }
        $log['timeline']=['previousExport'=>$baseline?:null,'counts'=>$counts,'houseBuildObservedAt'=>$since,
            'sinceHouseBuildIncidentIndexes'=>$new,'scope'=>'Begrenzter Logausschnitt. Erster beobachteter Build-Zeitpunkt, kein exakter Installationszeitpunkt. Neue Meldungen belegen keinen fortbestehenden Fehler.'];
        $log['incidentComparison']=self::warningSummary($timeLines,$baseline,$now);
        $log['buildComparison108']=['observedAt'=>$since,'groups'=>array_values($buildGroups),'note'=>'Vor/nach erster Build-Erkennung; undatierte Rohmeldungen nicht als neue Fehler zählen.'];
        return $log;
    }

    /** Preserve every incident, adding migration context only for exact retired instances. */
    public static function blindCleanupContext(array $log,array $controller):array
    {
        $ids=($controller['cleanup']['state']??'')==='done'?($controller['cleanup']['removedControllerIds']??[]):[];
        $matches=0;
        foreach($log['incidents']??[] as $i=>$event){
            $id=(int)($event['id']??0);$message=(string)($event['message']??'');
            if(in_array($id,$ids,true)&&($event['source']??'')==='Blind Controller'
                &&str_contains($message,'Objekt #'.$id.' existiert nicht')&&str_contains($message,'BlindController')){
                $log['incidents'][$i]['migrationContext']='Callback eines entfernten Altcontrollers; erneute Meldungen weiterhin prüfen.';
                ++$matches;
            }
        }
        $log['blindCleanupCallbacks']=$matches;
        return $log;
    }

    /** Compare actual ETS names and unused Symcon objects without guessing an address offset. */
    public static function lightReview(array $report):array
    {
        $items=array_column($report['items']??[],null,'ref');
        $inventory=$report['discovery']??[];
        $names=$inventory['ets']['names']??[];
        $normalize=static function(string $s):string{
            $s=str_replace(['ß','_'],['ss',' '],mb_strtolower($s));
            $s=preg_replace('~[^\pL\d]+~u',' ',$s);
            $s=preg_replace('~\b(status|rückmeldung|aktor|schalten|dimmen|wert|switch|lichtstatus)\b~u',' ',$s);
            return trim(preg_replace('/\s+/u',' ',$s));
        };
        $pool=[];
        foreach($inventory['candidates']??[] as $candidate){
            if(!str_starts_with($candidate['module']??'','KNX'))continue;
            foreach($candidate['ga']??[] as $address){
                $names[$address]??=$candidate['name'];
                foreach($candidate['unmappedVariables']??[] as $var)
                    $pool[$address][]=['variable'=>$var['id'],'module'=>$candidate['module']];
            }
        }
        $out=[];
        foreach($report['findings']??[] as $finding){
            if(($finding['code']??'')!=='knx_emulated_status'||$finding['kind']!=='review')continue;
            foreach($finding['refs']??[] as $ref){
                $item=$items[$ref]??[];
                if(($item['kind']??'')!=='light'||($item['ids']['command']??null)!==$finding['id']||
                    ($item['ids']['status']??null)!==$finding['id'])continue;
                $command=$finding['ga']??[];
                $keys=[$normalize($item['title'])];
                foreach($command as $ga)if(isset($names[$ga]))$keys[]=$normalize($names[$ga]);
                $matches=[];
                foreach($names as $ga=>$name){
                    if(in_array($ga,$command,true)||!preg_match('/status|rückmeldung/iu',$name))continue;
                    $key=$normalize($name);
                    if($key===''||!in_array($key,$keys,true))continue;
                    $sources=[];
                    foreach($pool[$ga]??[] as $source){
                        $id=(int)$source['variable'];
                        if($id===$finding['id'])continue;
                        $source['booleanDpt1']=$source['module']==='KNX DPT 1';
                        if(function_exists('IPS_VariableExists')&&!IPS_VariableExists($id))continue;
                        if(function_exists('IPS_VariableExists')&&IPS_VariableExists($id)){
                            $meta=IPS_GetVariable($id);
                            $source['updated']=$meta['VariableUpdated']??0;
                            $source['booleanDpt1']=$source['booleanDpt1']&&($meta['VariableType']??-1)===0;
                        }
                        $sources[]=$source;
                    }
                    $matches[]=['name'=>$name,'ga'=>$ga,'sources'=>$sources];
                }
                $smart=[];
                foreach($report['smartLighting']['unassigned']??[] as $device){
                    $key=$normalize(preg_replace('/\b(wled|hue|grouped|light)\b/iu',' ',$device['name']));
                    if($key!==''&&in_array($key,$keys,true)&&isset($device['properties']['status']))
                        $smart[]=['instance'=>$device['instance'],'name'=>$device['name'],'status'=>$device['properties']['status']];
                }
                $state=match(true){
                    count($matches)+count($smart)>1=>'ambiguous',
                    $smart!==[]=>'smart_review',
                    !$matches=>'no_exact_match',
                    count($matches[0]['sources'])!==1=>'check_ets',
                    !$matches[0]['sources'][0]['booleanDpt1']=>'check_dpt',
                    default=>'check_feedback'
                };
                $out[]=['title'=>$item['title'],'ref'=>$ref,'sharedId'=>$finding['id'],'ga'=>$command,
                    'state'=>$state,'knx'=>$matches,'smart'=>$smart];
            }
        }
        return ['checked'=>count($out),'counts'=>array_count_values(array_column($out,'state')),'items'=>$out,
            'note'=>'Namensabgleich. Rückmelderichtung und physische Funktion vor Übernahme prüfen. Keine Katalogänderung.'];
    }

    private static function incidentText(string $line):string
    {
        $safe=self::recentLogs(rtrim($line),1)[0]??'';
        return is_string($safe)?$safe:(string)json_encode($safe,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function systemWarnings(string $dir): array
    {
        $files=array_merge(glob(rtrim($dir,'/\\').DIRECTORY_SEPARATOR.'*.log')?:[],glob(rtrim($dir,'/\\').DIRECTORY_SEPARATOR.'*.txt')?:[]);
        usort($files,static fn($a,$b)=>(int)@filemtime($b)<=>(int)@filemtime($a));$result=[];$alexaRender=[];$queues=[];$seen=[];$events=[];$reloads=[];
        foreach(array_reverse(array_slice($files,0,3)) as $path){
            if(!is_file($path)||!is_readable($path))continue;
            $h=@fopen($path,'rb');if(!$h)continue;
            try {
                $offset=max(0,(int)filesize($path)-1024*1024);
                if(fseek($h,$offset)!==0)continue;
                if($offset)fgets($h);
                $context=null;$occurrences=[];
                while(($line=fgets($h))!==false){
                    if(preg_match('/^(\\d{2}\\.\\d{2}\\.\\d{4} \\d{2}:\\d{2}:\\d{2})\\s*\\|\\s*(\\d+)\\s*\\|\\s*(\\w+)\\s*\\|\\s*([^|]+)\\|\\s*(.*)$/u',$line,$parts)){
                        [, $stamp,$id,$level,$source,$message]=$parts;
                        $context=null;
                        if(trim($source)==='DataServer'&&preg_match('/(?:registriere|register).*?\\b(Patami|IAH|IJS|ACSWebHook|IHD)_/i',$message,$match)){
                            $reloads[$stamp][strtolower($match[1])]=true;
                            if(count($reloads)>100)array_shift($reloads);
                        }
                        if(in_array($level,['WARNING','ERROR','FATAL'],true)){
                            // Identical timer headers can precede different stack traces in one second.
                            $header=hash('sha256',trim($line));
                            $occurrences[$header]=($occurrences[$header]??0)+1;
                            $context=$header.'.'.$occurrences[$header];
                            if(isset($events[$context])){$context=null;continue;}
                            $events[$context]??=['at'=>$stamp,'id'=>(int)$id,'source'=>trim($source),'level'=>$level,
                                'message'=>self::incidentText($message),'truncated'=>mb_strlen($message)>8*1024,
                                'kind'=>match(true){
                                    str_contains($message,'RefreshSelectedProgram')=>'program_request',
                                    str_contains($message,'WidgetRefresh')=>'widget_refresh',
                                    str_contains($message,'Warteschlange')=>'queue',
                                    str_contains($message,'Verbindung verweigerte')=>'connection_refused',
                                    str_contains($message,'Remotehost geschlossen')=>'remote_closed',
                                    str_contains($message,'Zeitüberschreitung')=>'timeout',
                                    str_contains($message,'Patami_')=>'patami_signature',
                                    default=>'other'
                                }];
                            if(count($events)>100)array_shift($events);
                        }
                    }elseif($context!==null&&isset($events[$context])){
                        // Preserve the originating header for stack frames and multiline warnings.
                        if(trim($line)!==''&&!$events[$context]['truncated']){
                            $text=$events[$context]['message']."\n".self::incidentText($line);
                            $events[$context]['truncated']=mb_strlen($text)>8*1024||mb_strlen($line)>8*1024;
                            $events[$context]['message']=mb_substr($text,0,8*1024);
                        }
                        if(str_contains($line,'InstanceInterface is not available')){
                            $events[$context]['interfaceLost']=true;
                            if(preg_match('~modules[\\\\/]+([a-z0-9_-]+)[\\\\/]+~i',$line,$m))$events[$context]['pathModule']=$m[1];
                        }
                        if(str_contains($line,'Request cannot be performed in the current operation state'))
                            $events[$context]['stateRejected']=true;
                    }
                    // Overlapping log files can contain the same timestamped entry.
                    if(preg_match('/\\|\\s*MESSAGE\\s*\\|\\s*DataServer\\s*\\|.*(?:registriere|register)/i',$line))continue;
                    if(!preg_match('/warning|warnung|fatal|error|fehler|konnte daten nicht konvertieren|timerpool|Warteschlange|MessageSink|message queue|verarbeitet ihre Nachrichten nicht|HueDim\.|ROUTE_ALL|ExternalHTML\./i',$line))continue;
                    if(preg_match('/\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}:\d{2}/',$line)){
                        $key=hash('sha256',trim($line));
                        if(isset($seen[$key]))continue;
                        $seen[$key]=true;
                    }
                    if(($queue=self::queueWarning($line))!==null){
                        $queues[]=$queue;
                        if(count($queues)>50)array_shift($queues);
                    }
                    // Retain a separate bounded render trace even when other warnings fill the list.
                    // Only known diagnostics (not arbitrary request or renderer output).
                    if(preg_match('/\\b(?:Render\\.error |HueDim\\.(?:ready|error) |ROUTE_ALL\\[[a-f0-9]+\\] (?:unknown route:|external\\.error)|ExternalHTML\\.(?:prepare|directive|probeDispatchError) )/i',$line))
                        $alexaRender=array_slice(array_merge($alexaRender,self::recentLogs($line,2)),-50);
                    if(!preg_match('/warning|warnung|fatal|error|fehler|konnte daten nicht konvertieren|timerpool/i',$line))continue;
                    $result=array_slice(array_merge($result,self::recentLogs($line,2)),-100);
                }
            }finally{fclose($h);}
        }
        $origins=[];
        foreach($queues as &$entry){
            $id=$entry['instance'];
            $entry['origin']=$origins[$id]??=self::queueOrigin($id);
        }
        unset($entry);
        foreach($events as &$event){
            $id=$event['id'];
            if($id)$event['origin']=$origins[$id]??=self::queueOrigin($id);
            if(preg_match('~scripts[\\\\/]+(\d+)\.ips\.php~i',$event['message'],$match))$event['scriptId']=(int)$match[1];
            if($event['truncated'])$event['message']=mb_substr($event['message'],0,8*1024-12).' … gekürzt';
            $time=strtotime($event['at']);
            foreach($reloads as $stamp=>$families){
                $dt=$time-strtotime($stamp);
                if($dt<0&&$dt>=-5&&-$dt<($event['nextRegistrationSeconds']??6)){
                    $event['nextRegistrationSeconds']=-$dt;
                    $event['nextPrefixes']=array_keys($families);
                }
                if($dt>=0&&$dt<=30&&$dt<($event['registrationSecondsAgo']??31)){
                    $event['registrationSecondsAgo']=$dt;
                    $event['registeredPrefixes']=array_keys($families);
                }
            }
        }
        unset($event);
        return ['incidents'=>array_values($events),'registrationContext'=>'Zeitliche Nähe zu Funktionsregistrierungen, kein Nachweis einer Ursache.',
            'queueWarnings'=>$queues,'queueSource'=>'Protokollmeldungen, kein Live-Warteschlangenstand','state'=>$files?'bounded_local_log':'not_available','messages'=>$result,'alexaRenderMessages'=>array_values(array_unique($alexaRender)),'note'=>'Bis zu 100 relevante lokale Warnungen und separat bis zu 50 Alexa-Renderzeilen, zuletzt gelesene Dateien; keine vollständige Meldungshistorie.'];
    }
}
