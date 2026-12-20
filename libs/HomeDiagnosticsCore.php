<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';

final class IAHHomeDiagnosticsCore
{
    public static function inspect(array $rows, callable $read): array
    {
        $items=[];$findings=[];$variables=[];
        foreach ($rows as $ref=>$row) {
            $states=[];
            foreach ($row['ids'] as $role=>$id) {
                if ($id<=0) continue;
                $states[$role]=$read($id);
                $variables[$id]=$id;
                if (!($states[$role]['available']??false)) $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'variable_unavailable','role'=>$role,'id'=>$id];
            }
            if ($row['kind']==='light') {
                $status=(int)($row['ids']['status']??0);$command=(int)($row['ids']['command']??0);
                if (!$status) $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'status_missing'];
                elseif ($status===$command) $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'shared_status_command','note'=>'Kann bei bidirektionalen Geraeten korrekt sein.'];
                if (isset($states['online']['value']) && $states['online']['value']===false) $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'online_false'];
            }
            $items[]=['ref'=>$ref,'room'=>$row['room'],'title'=>$row['title'],'kind'=>$row['kind'],'ids'=>$row['ids'],'states'=>$states];
        }
        return ['items'=>$items,'findings'=>$findings,'variables'=>array_values($variables)];
    }

    public static function knx(array $ids): array
    {
        $result=[];$addresses=[];
        foreach ($ids as $id) {
            if (!IPS_VariableExists($id)) continue;
            $parent=IPS_GetParent($id);
            if (!IPS_InstanceExists($parent)) continue;
            $instance=IPS_GetInstance($parent);
            $module=(string)($instance['ModuleInfo']['ModuleName']??'');
            if (!preg_match('/KNX|EIB|Hue|WLED/i',$module)) continue;
            $cfg=json_decode((string)IPS_GetConfiguration($parent),true);
            $data=['id'=>$id,'instance'=>$parent,'module'=>$module,'ga'=>[],'emulated'=>null];
            if (is_array($cfg)) {
                foreach ($cfg as $key=>$value) {
                    if (!preg_match('/^(?:Group)?Address[0-9]*$/i',(string)$key) || !is_string($value)) continue;
                    if (preg_match('/^\d{1,2}\/\d\/\d{1,3}$/D',$value)) {$data['ga'][]=$value;$addresses[$value]=true;}
                }
                if (isset($cfg['Address1'],$cfg['Address2'],$cfg['Address3']) && is_int($cfg['Address1']) && is_int($cfg['Address2']) && is_int($cfg['Address3'])) {
                    $ga=$cfg['Address1'].'/'.$cfg['Address2'].'/'.$cfg['Address3'];
                    $data['ga'][]=$ga;$addresses[$ga]=true;
                }
                foreach (['CapabilityRead','CapabilityReceive','CapabilityTransmit','CapabilityWrite'] as $cap)
                    if(isset($cfg[$cap])) $data[$cap]=(bool)$cfg[$cap];
                if (isset($cfg['EmulateStatus'])) $data['emulated']=(bool)$cfg['EmulateStatus'];
            }
            $result[]=$data;
        }
        return ['instances'=>$result,'addresses'=>array_keys($addresses)];
    }

    public static function triggers(array $ids): array
    {
        $byId=[];$result=[];
        if (!function_exists('IPS_GetEventList')) return $result;
        $set=array_fill_keys($ids,true);
        foreach (IPS_GetEventList() as $eventId) {
            $event=IPS_GetEvent($eventId);
            $id=(int)($event['TriggerVariableID']??0);
            if (!isset($set[$id]) || empty($event['EventActive'])) continue;
            $byId[$id][]=['event'=>$eventId,'parent'=>IPS_GetParent($eventId),'trigger'=>(int)($event['TriggerType']??-1)];
        }
        foreach($byId as $id=>$events) if(count($events)>1) $result[]=['id'=>$id,'events'=>$events,'note'=>'Mehrere Ereignisse; kein Beweis einer Schleife.'];
        return $result;
    }

    /** Unassigned instances are suggestions, never inserted or subscribed. */
    public static function candidates(array $ids,int $mainGroup): array
    {
        $known=array_fill_keys($ids,true);$out=[];$addresses=[];
        foreach(IPS_GetInstanceList() as $instanceId) {
            $instance=IPS_GetInstance($instanceId);
            $module=(string)($instance['ModuleInfo']['ModuleName']??'');
            $isKnx=preg_match('/^KNX (?:DPT|EIS)/i',$module)===1;
            if(!$isKnx && !preg_match('/Hue|WLED/i',$module)) continue;
            $ga=[];
            if ($isKnx) {
                $cfg=json_decode((string)IPS_GetConfiguration($instanceId),true);
                if(!is_array($cfg)) continue;
                foreach($cfg as $key=>$v) {
                    if(!preg_match('/^(.*Address)1$/D',(string)$key,$m)) continue;
                    $parts=[];
                    foreach([1,2,3] as $n) {
                        $x=$cfg[$m[1].$n]??null;
                        if(!is_int($x)&&!(is_string($x)&&ctype_digit($x))) {$parts=[];break;}
                        $parts[]=(int)$x;
                    }
                    if(count($parts)!==3||$parts===[0,0,0]||$parts[0]!==$mainGroup) continue;
                    $address=implode('/',$parts);$ga[]=$address;$addresses[$address]=true;
                }
                if(!$ga) continue;
            }
            $children=[];
            foreach(IPS_GetChildrenIDs($instanceId) as $child) {
                if(!IPS_VariableExists($child)||isset($known[$child])) continue;
                $name=IPS_GetName($child);
                if(!$isKnx&&!preg_match('/status|power|on.?off|switch|schalt|brightness|helligkeit|color|farbe|reachable|online|ein.?aus|effect|effekt|preset|scene|szene/i',$name.' '.(string)(IPS_GetObject($child)['ObjectIdent']??''))) continue;
                $children[]=['id'=>$child,'name'=>$name];
            }
            if($children) $out[]=['instance'=>$instanceId,'name'=>IPS_GetName($instanceId),'module'=>$module,'ga'=>$ga,'unmappedVariables'=>$children];
        }
        return ['candidates'=>array_slice($out,0,300),'addresses'=>array_keys($addresses),'truncated'=>count($out)>300];
    }

    /** Compare observed variable changes only; a variable update is not a physical command. */
    public static function correlations(array $rows,array $events,int $now): array
    {
        $byId=[];$findings=[];
        foreach($events as $event) if(($event['kind']??'')==='variable') $byId[(int)($event['id']??0)][]=$event;
        foreach($rows as $ref=>$row) {
            if($row['kind']!=='light') continue;
            $command=(int)($row['ids']['command']??0);$status=(int)($row['ids']['status']??0);
            if(!$command||!$status||$command===$status) continue;
            $updates=$byId[$command]??[];$feedback=$byId[$status]??[];
            if(!$updates) continue;
            $latest=end($updates);$t=(float)$latest['time'];$wanted=$latest['value']??null;
            if(!is_bool($wanted)||$now-$t<5||$now-$t>3600) continue;
            $ack=false;$after=false;
            foreach($feedback as $f) if($f['time']>=$t) {$after=true;if(($f['value']??null)===$wanted){$ack=true;break;}}
            if(!$ack) $findings[]=['ref'=>$ref,'kind'=>'review','code'=>$after?'observed_status_mismatch':'no_observed_status_update',
                'commandId'=>$command,'statusId'=>$status,'observedAt'=>$t,'note'=>'Nur Variablenbeobachtung; kein nachgewiesener Schaltbefehl. Unveraenderter Status kann korrekt sein.'];
            $duplicates=0;
            foreach($updates as $u) if($u['time']>=$t-2&&($u['value']??null)===$wanted) $duplicates++;
            if($duplicates>1) $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'repeated_command_variable_update','count'=>$duplicates,'commandId'=>$command];
        }
        return $findings;
    }

    public static function telegram(array $row,array $addresses): ?array
    {
        $ga=$row['ga']??null;
        if (!is_string($ga) || !in_array($ga,$addresses,true)) return null;
        $unix=$row['unix']??null;
        if (!is_numeric($unix)) return null;
        $safe=['kind'=>'knx','time'=>(float)$unix,'ga'=>$ga,'precision'=>'seconds'];
        foreach (['pa','apci','payload','len'] as $key) {
            $v=$row[$key]??null;
            if (is_int($v)||is_bool($v)||(is_string($v)&&strlen($v)<=96&&preg_match('/^[a-zA-Z0-9 .:\/,_+\-\[\]]*$/D',$v))) $safe[$key]=$v;
        }
        return $safe;
    }
}
