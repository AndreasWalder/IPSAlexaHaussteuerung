<?php
declare(strict_types=1);
require_once __DIR__.'/LegacyLight112.php';
require_once __DIR__.'/OfficeDim113.php';

/** Narrow, explicitly triggered retirement of the superseded global status scan. */
final class IAHLightCleanup113
{
    private const ROOT=57*1000+87;
    private const SCRIPT=33*1000+564;
    private const EVENT=28*1000+963;
    private const ANY=12*1000+398;
    private const LIST=43*1000+150;

    public static function references(string $source,int $id):bool
    {
        $parts=intdiv($id,1000).'\s*\*\s*1000\s*\+\s*'.($id%1000);
        return (bool)preg_match('/(?<![0-9])(?:'.$id.'|'.$parts.')(?![0-9])/', $source);
    }

    /** Existing scripts in the confirmed KNX/Licht branch, including action
     * and event-driven scripts. Inventory is not a deletion allowlist. */
    public static function inventory():array
    {
        $root=13*1000+438;
        if(!IPS_ObjectExists($root)||IPS_GetName($root)!=='Licht'||IPS_GetParent($root)!==17*1000+179)return [];
        $out=[];$events=[];$actions=[];
        foreach(IPS_GetEventList() as $id){$e=IPS_GetEvent($id);if(!empty($e['EventActive']))$events[IPS_GetParent($id)]=($events[IPS_GetParent($id)]??0)+1;}
        foreach(IPS_GetVariableList() as $id){$v=IPS_GetVariable($id);foreach(array_unique([$v['VariableAction']??0,$v['VariableCustomAction']??0]) as $action)if($action>1)$actions[$action]=($actions[$action]??0)+1;}
        foreach(IPS_GetScriptList() as $id){
            $parent=IPS_GetParent($id);$names=[IPS_GetName($id)];$guard=0;
            while($parent&&$parent!==$root&&$guard++<40){array_unshift($names,IPS_GetName($parent));$parent=IPS_GetParent($parent);}
            if($parent!==$root)continue;
            $result=match($id){
                self::SCRIPT=>'Globaler Lichtstatus: '.IAHLegacyLight112::status(),
                IAHOfficeDim113::SCRIPT=>'Büro: '.(IAHOfficeDim113::retired()?'ersetzt / Alt-Ereignisse deaktiviert':'Ersatz installieren'),
                17*1000+851,47*1000+382=>'Dimm-Rückkopplung prüfen; nicht löschen',
                default=>'Behalten – Funktion / Abhängigkeiten prüfen'
            };
            $out[]=['id'=>$id,'name'=>implode(' / ',$names),'events'=>$events[$id]??0,'actions'=>$actions[$id]??0,'result'=>$result];
        }
        usort($out,static fn($a,$b)=>strcmp($a['name'],$b['name']));
        return $out;
    }

    /** Archive metadata includes inactive logging and existing records. No
     * per-variable raw query: unregistered variables cause that API to warn. */
    public static function archiveInventory():?array
    {
        $archives=IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
        if(count($archives)!==1)return null;
        set_error_handler(static function(int $severity,string $message):bool{
            throw new ErrorException($message,0,$severity);
        },E_WARNING);
        try{
            $rows=AC_GetAggregationVariables(reset($archives),true);
            if(!is_array($rows))return null;
            $map=[];
            foreach($rows as $row){
                if(!is_array($row)||!isset($row['VariableID'])||!is_int($row['VariableID'])||$row['VariableID']<=0||isset($map[$row['VariableID']]))return null;
                $map[$row['VariableID']]=$row;
            }
            return $map;
        }catch(Throwable $e){return null;}
        finally{restore_error_handler();}
    }

    /** Fail closed if metadata is incomplete or there is any archive history. */
    public static function archiveProblems(int $id,?array $inventory):array
    {
        if($inventory===null)return ['Archiv nicht eindeutig oder nicht prüfbar #'.$id];
        set_error_handler(static function(int $severity,string $message):bool{
            throw new ErrorException($message,0,$severity);
        },E_WARNING);
        try{
            $archives=IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
            if(count($archives)!==1)return ['Archiv nicht eindeutig #'.$id];
            $active=AC_GetLoggingStatus(reset($archives),$id);
            if(!is_bool($active))return ['Archivstatus nicht prüfbar #'.$id];
            if($active)return ['Archivierung aktiv #'.$id];
            if(!isset($inventory[$id]))return [];
            $row=$inventory[$id];
            if(!isset($row['RecordCount'],$row['AggregationActive'])||!is_int($row['RecordCount'])||$row['RecordCount']<0||!is_bool($row['AggregationActive']))return ['Archivhistorie nicht prüfbar #'.$id];
            if($row['AggregationActive'])return ['Archivierung aktiv #'.$id];
            if($row['RecordCount']>0||!empty($row['FirstTime'])||!empty($row['LastTime'])||!empty($row['RecordSize']))return ['Archivhistorie vorhanden #'.$id];
            return [];
        }catch(Throwable $e){return ['Archivstatus nicht prüfbar #'.$id];}
        finally{restore_error_handler();}
    }

    public static function plan(string $overview,int $officeMirror=0):array
    {
        $objects=[];$problems=[];$rows=[];$archiveInventory=null;$archiveChecked=false;
        $all=json_decode($overview,true)['floors']['ALL']??[];
        if(empty($all['total']))$problems[]='Zentraler Lichtstatus nicht aktuell. Erst Status aktualisieren.';
        $ids=[self::EVENT=>4,self::SCRIPT=>3,self::ANY=>2,self::LIST=>2];
        $present=array_filter(array_keys($ids),'IPS_ObjectExists');
        if($present&&IAHLegacyLight112::status()!=='Kompatibilitätsbrücke installiert')$problems[]='Geprüfte Kompatibilitätsbrücke fehlt oder wurde verändert.';
        if($officeMirror>0&&IAHOfficeDim113::retired()&&IPS_LinkExists(IAHOfficeDim113::LINK)&&
            (IPS_GetLink(IAHOfficeDim113::LINK)['TargetID']??0)===$officeMirror&&IAHOfficeDim113::read()!==null){
            $ids[IAHOfficeDim113::SCRIPT]=3;
            foreach(IAHOfficeDim113::EVENTS as $event=>$input)$ids[$event]=4;
        }
        // Only hidden links to the exact two retired outputs, not active visualization links.
        foreach(IPS_GetLinkList() as $id){
            $link=IPS_GetLink($id);$obj=IPS_GetObject($id);
            if(IPS_GetParent($id)===self::ROOT&&!empty($obj['ObjectIsHidden'])&&in_array((int)$link['TargetID'],[self::ANY,self::LIST],true))$ids[$id]=6;
        }
        foreach($ids as $id=>$type){
            if(!IPS_ObjectExists($id))continue;
            $o=IPS_GetObject($id);$parent=$type===4?self::SCRIPT:self::ROOT;
            if($id===IAHOfficeDim113::SCRIPT)$parent=IAHOfficeDim113::COMMAND;
            if(isset(IAHOfficeDim113::EVENTS[$id]))$parent=IAHOfficeDim113::SCRIPT;
            $record=['object'=>$o,'type'=>$type];
            if($o['ObjectType']!==$type||IPS_GetParent($id)!==$parent){$problems[]='Typ oder Elternobjekt abweichend #'.$id;continue;}
            if(array_diff(IPS_GetChildrenIDs($id),array_keys($ids)))$problems[]='Fremde Unterobjekte #'.$id;
            if($type===2){
                $m=IPS_GetVariable($id);$ident=$id===self::ANY?'light_any_on':'light_on_list';
                if(($m['VariableType']??-1)!==($id===self::ANY?0:3)||($o['ObjectIdent']??'')!==$ident||($m['VariableAction']??-1)!==0||!in_array((int)($m['VariableCustomAction']??-1),[0,1],true))$problems[]='Variable abweichend oder mit Aktion #'.$id;
                $record['variable']=$m;$record['value']=GetValue($id);
                // A missing archive registration is not an error. Read the
                // archive inventory once, not raw values of unlogged variables.
                if(!$archiveChecked){$archiveInventory=self::archiveInventory();$archiveChecked=true;}
                foreach(self::archiveProblems($id,$archiveInventory) as $problem)$problems[]=$problem;
            }elseif($type===3){$record['script']=IPS_GetScript($id);$record['source']=IPS_GetScriptContent($id);}
            elseif($type===4){
                $e=IPS_GetEvent($id);
                if(($e['EventType']??-1)!==(isset(IAHOfficeDim113::EVENTS[$id])?0:1)||strcasecmp((string)($e['EventActionID']??''),'{7938A5A2-0981-5FE0-BE6C-8AA610D654EB}')!==0||!empty($e['EventActionParameters']))$problems[]='Zeitereignis abweichend #'.$id;
                $record['event']=$e;
            }else $record['link']=IPS_GetLink($id);
            $objects[$id]=$record;
            $rows[]=['id'=>$id,'name'=>IPS_GetName($id),'type'=>[2=>'Variable',3=>'Skript',4=>'Ereignis',6=>'Altlink'][$type],'result'=>'Entfernen, wenn Prüfung frei'];
        }
        foreach(IPS_GetObjectList() as $id){
            if(!$id||isset($objects[$id])||!$objects)continue;
            $o=IPS_GetObject($id);$scan='';$refs=[];
            switch($o['ObjectType']){
                case 1:
                    $refs=IPS_GetReferenceList($id);
                    if(!is_array($refs)||IPS_HasChanges($id)){$problems[]='Instanzreferenzen oder offene Änderungen #'.$id;continue 2;}
                    $scan=IPS_GetConfiguration($id);
                    break;
                case 2:
                    $m=IPS_GetVariable($id);$refs=[$m['VariableAction']??0,$m['VariableCustomAction']??0];break;
                case 3:
                    $scan=IPS_GetScriptContent($id);
                    $file=basename(str_replace('\\','/',IPS_GetScript($id)['ScriptFile']??''));
                    if($file===self::SCRIPT.'.ips.php')$problems[]='Geteilte Skriptdatei #'.$id;
                    // Ident-based access to either output must also be retained.
                    if(str_contains($scan,'light_any_on')||str_contains($scan,'light_on_list'))$problems[]='Zugriff per Ident #'.$id.' '.IPS_GetName($id);
                    break;
                case 4:
                    $e=IPS_GetEvent($id);$refs=[$e['TriggerVariableID']??0,$e['TriggerInstanceID']??0];
                    $scan=json_encode(array_intersect_key($e,array_flip(['EventScript','EventAction','EventConditions','EventScheduleActions','EventGroups','EventTrigger','EventActionParameters','ScheduleGroups','ScheduleActions','TriggerValue'])),JSON_THROW_ON_ERROR);
                    break;
                case 6:$refs=[IPS_GetLink($id)['TargetID']];break;
            }
            if(!is_string($scan))throw new RuntimeException('Referenzquelle nicht lesbar #'.$id);
            foreach($objects as $target=>$record)if(in_array($target,$refs,true)||self::references($scan,$target))$problems[]='#'.$id.' '.IPS_GetName($id).' → #'.$target;
        }
        // Undocumented/broken links are deliberately not inferred from their name.
        ksort($objects);sort($problems);
        $stable=$objects;
        foreach($stable as &$r){
            unset($r['value'],$r['variable']['VariableChanged'],$r['variable']['VariableUpdated'],$r['event']['LastRun'],$r['event']['NextRun'],$r['event']['EventLastRun'],$r['event']['EventNextRun'],$r['script']['ScriptExecuted'],$r['script']['ScriptLastExecute'],$r['script']['ScriptLastExecuted']);
        }unset($r);
        $hash=hash('sha256',json_encode([$stable,$problems],JSON_THROW_ON_ERROR));
        return compact('objects','problems','rows','hash');
    }

    public static function execute(string $overview,string $expected,int $officeMirror=0):string
    {
        $lock='IAHLegacyLight112';
        if(!IPS_SemaphoreEnter($lock,0))return 'Bereinigung läuft bereits.';
        try{
            $p=self::plan($overview,$officeMirror);
            if($expected===''||!hash_equals($expected,$p['hash'])||$p['problems'])return 'Bestand geändert oder Abhängigkeiten vorhanden. Vorschau erneut prüfen.';
            if(!$p['objects'])return 'Keine Altobjekte mehr vorhanden.';
            $dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'IAHLegacyBackups';
            if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Sicherung nicht verfügbar.');
            $file=$dir.DIRECTORY_SEPARATOR.'light-cleanup-'.date('Ymd-His').'-'.bin2hex(random_bytes(5)).'.json';
            $json=json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $fp=fopen($file,'xb');if(!$fp)throw new RuntimeException('Sicherung nicht angelegt.');
            try{if(fwrite($fp,$json)!==strlen($json)||!fflush($fp))throw new RuntimeException('Sicherung unvollständig.');}finally{fclose($fp);}
            if(file_get_contents($file)!==$json)throw new RuntimeException('Sicherung nicht verifiziert.');
            $again=self::plan($overview,$officeMirror);
            if(!hash_equals($expected,$again['hash'])||$again['problems'])return 'Bestand zwischenzeitlich geändert. Sicherung: '.$file;
            $deleted=0;
            foreach([6,4,3,2] as $type)foreach($again['objects'] as $id=>$r){
                if($r['type']!==$type)continue;
                if(IPS_GetChildrenIDs($id))throw new RuntimeException('Unterobjekte vorhanden #'.$id);
                $ok=match($type){6=>IPS_DeleteLink($id),4=>IPS_DeleteEvent($id),3=>IPS_DeleteScript($id),2=>IPS_DeleteVariable($id)};
                if(!$ok||IPS_ObjectExists($id))throw new RuntimeException('Löschen fehlgeschlagen #'.$id);
                $deleted++;
            }
            return 'Bereinigung abgeschlossen. '.$deleted.' Altobjekte entfernt. Sicherung: '.$file.'. Keine Geräteaktion.';
        }catch(Throwable $e){return 'Bereinigung gestoppt: '.$e->getMessage().'. Vor weiteren Schritten Sicherung und Bestand prüfen.';}
        finally{IPS_SemaphoreLeave($lock);}
    }
}
