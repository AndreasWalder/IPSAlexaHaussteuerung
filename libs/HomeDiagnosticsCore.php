<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';
require_once __DIR__.'/AdaptiveLightingCore.php';
require_once __DIR__.'/LightingBindings.php';

final class IAHHomeDiagnosticsCore
{
    public static function inspect(array $rows, callable $read): array
    {
        $items=[];$findings=[];$variables=[];
        $supplies=IAHHuePowerTopology::describe($rows);$observed=[];
        foreach($supplies as $ref=>$supply) $observed[$ref]=IAHHuePowerTopology::observe($supply,$read,time());
        foreach ($rows as $ref=>$row) {
            $states=[];$ids=$row['ids'];$hue=$observed[$ref]??null;
            foreach ($row['ids'] as $role=>$id) {
                if ($id<=0) continue;
                $states[$role]=$read($id);
                $variables[$id]=$id;
                if (!($states[$role]['available']??false)) $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'variable_unavailable','role'=>$role,'id'=>$id];
            }
            if ($row['kind']==='light') {
                $status=(int)($row['ids']['status']??0);$command=(int)($row['ids']['command']??0);
                $derived=($row['rule']['statusMode']??'direct')!=='direct'||trim((string)($row['rule']['statusSources']??''))!=='';
                if($derived) {
                    if($status>0) {
                        $ids['legacyPhysicalStatus']=$status;
                        $states['legacyPhysicalStatus']=$states['status']??['available'=>false];
                    }
                    unset($ids['status']);
                    $states['status']=IAHLightingCatalog::status($row,$read);
                    try {
                        foreach(IAHLightingCatalog::statusSourceIds($row['rule']) as $n=>$id) {
                            $role='statusSource'.($n+1);$ids[$role]=$id;$states[$role]=$read($id);$variables[$id]=$id;
                        }
                    } catch(Throwable $e) {}
                    $quality=$states['status']['quality']??'unknown';
                    $findings[]=['ref'=>$ref,'kind'=>$quality==='unknown'?'review':'info',
                        'code'=>match($quality){'derived_feedback'=>'derived_light_status','value_estimate'=>'derived_value_status','command_estimate'=>'command_estimate_status',default=>'derived_status_unknown'},
                        'id'=>$status,'note'=>$states['status']['reason']??'Statusquelle prüfen'];
                }
                if (!$derived&&!$status) $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'status_missing'];
                elseif (!$derived&&($states['status']['available']??false) && !IAHLightingCatalog::initialized($states['status']))
                    $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'status_never_updated','id'=>$status,'note'=>'Kein Aktualisierungszeitstempel; der Initialwert ist kein bestätigter Zustand.'];
                if (!$derived&&$status>0&&$status===$command) $findings[]=['ref'=>$ref,'kind'=>'info','code'=>'shared_status_command','id'=>$status,'note'=>'Bei bidirektionalen Geräten korrekt möglich. Unabhängige Rückmeldung anhand des Protokolls prüfen.'];
                if(!empty($row['rule']['groupRef'])&&IAHLightingCatalog::groupTarget($rows,$ref)===null)
                    $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'invalid_group_link'];
                if (isset($states['online']['value']) && IAHLightingCatalog::initialized($states['online']) && $states['online']['value']===false) {
                    $owner=$hue??($observed[IAHLightingCatalog::groupTarget($rows,$ref)??'']??null);
                    $handled=false;
                    if(($owner['valid']??false)) foreach($owner['devices'] as $consumer)
                        if(($consumer['ids']['online']??-1)===($row['ids']['online']??0)) $handled=true;
                    if(!$handled) $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'online_false'];
                }
                if($hue!==null) {
                    if(!$hue['valid']) $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'hue_power_invalid','note'=>$hue['error']];
                    else {
                        foreach($hue['devices'] as $consumer) {
                            foreach($consumer['ids'] as $role=>$id) {
                                $key='hue_'.$consumer['instance'].'_'.$role;
                                $ids[$key]=$id;$states[$key]=$consumer['states'][$role];$variables[$id]=$id;
                            }
                            if($consumer['state']==='offline_powered') $findings[]=['ref'=>$ref,'kind'=>'review','code'=>'hue_offline_powered',
                                'id'=>$consumer['ids']['online'],'note'=>$consumer['name'].': Offline-Rückmeldung nach Einschaltphase bei KNX EIN.'];
                        }
                        foreach($hue['legacyMappings'] as $mapping) $findings[]=['ref'=>$ref,'refs'=>[$ref,$mapping['ref']],'kind'=>'review','code'=>'hue_power_legacy_mapping',
                            'note'=>'Hue-Verbraucher ist auch in '.$mapping['title'].' hinterlegt; Zuordnung prüfen. Keine alte Steuerung verändert.'];
                    }
                }
            }
            $items[]=['ref'=>$ref,'room'=>$row['room'],'roomLabel'=>$row['roomLabel']??$row['room'],'title'=>$row['title'],'group'=>$row['group'],'groupRef'=>IAHLightingCatalog::groupTarget($rows,$ref),'kind'=>$row['kind'],'ids'=>$ids,'states'=>$states];
            if($hue!==null) $items[count($items)-1]['huePower']=$hue;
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
                foreach($cfg as $key=>$v) {
                    if(!preg_match('/^(.*Address)1$/D',(string)$key,$m)) continue;
                    $parts=[];
                    foreach([1,2,3] as $n) {
                        $x=$cfg[$m[1].$n]??null;
                        if(!is_int($x)&&!(is_string($x)&&ctype_digit($x))) {$parts=[];break;}
                        $parts[]=(int)$x;
                    }
                    if(count($parts)!==3||$parts===[0,0,0]) continue;
                    $ga=implode('/',$parts);
                    $data['ga'][]=$ga;$addresses[$ga]=true;
                }
                foreach (['CapabilityRead','CapabilityReceive','CapabilityTransmit','CapabilityWrite'] as $cap)
                    if(isset($cfg[$cap])||isset($cfg['Group'.$cap])) $data[$cap]=(bool)($cfg[$cap]??$cfg['Group'.$cap]);
                if (isset($cfg['EmulateStatus'])||isset($cfg['GroupEmulateStatus'])) $data['emulated']=(bool)($cfg['EmulateStatus']??$cfg['GroupEmulateStatus']);
                $data['ga']=array_values(array_unique($data['ga']));
            }
            $result[]=$data;
        }
        return ['instances'=>$result,'addresses'=>array_keys($addresses)];
    }

    /** Enrich existing proposed bindings using passive snapshots and already scoped bus evidence.
     * A recent telegram or matching name is not proof of the physical association. */
    public static function bindingEvidence(array $proposals,array $protocols,array $sample,array $scope,callable $read): array
    {
        $byId=array_column($protocols,null,'id');
        $inScope=array_fill_keys($scope,true);$latest=[];
        foreach($sample as $e) {
            if(($e['kind']??'')!=='knx'||!in_array($e['apci']??null,['write','response'],true)||!isset($e['ga'],$e['time'])) continue;
            $ga=$e['ga'];
            if(!isset($inScope[$ga])) continue;
            if(!isset($latest[$ga])||$e['time']>$latest[$ga]['time']) $latest[$ga]=[
                'time'=>$e['time'],'ga'=>$ga,'pa'=>$e['pa']??null,'apci'=>$e['apci'],'payload'=>$e['payload']??null];
        }
        foreach($proposals as &$p) {
            if(($p['role']??'')!=='status') continue;
            $id=(int)($p['variableId']??0);
            $state=$id>0?$read($id,(int)($p['instance']??0)):['available'=>false];
            $protocol=$byId[$id]??[];
            if((int)($protocol['instance']??0)!==(int)($p['instance']??0)) $protocol=[];
            $addresses=$protocol['ga']??[];$hits=[];
            foreach($addresses as $ga) if(isset($latest[$ga])) $hits[]=$latest[$ga];
            usort($hits,static fn($a,$b)=>$b['time']<=>$a['time']);
            $p['observation']=['state'=>$state,'initialized'=>IAHLightingCatalog::initialized($state),
                'ga'=>$addresses,'filteredGA'=>array_values(array_intersect($addresses,$scope)),
                'lastValueTelegram'=>$hits[0]??null,
                'note'=>'Passiver Variablenstand und jüngste passende Schreib-/Antworttelegramme der Stichprobe; keine Bestätigung der physischen Zuordnung.'];
        }
        unset($p);
        return $proposals;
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
            $value=$event['TriggerValue']??null;
            $byId[$id][]=['event'=>$eventId,'parent'=>IPS_GetParent($eventId),'trigger'=>(int)($event['TriggerType']??-1),
                'value'=>(is_numeric($value)||is_bool($value))?$value:null,
                'hasConditions'=>!empty($event['Conditions']??[]),
                'subsequent'=>(bool)($event['TriggerSubsequentExecution']??false)];
        }
        foreach($byId as $id=>$events) if(count($events)>1) {
            $overlap=false;$uncertain=false;
            for($i=0;$i<count($events);$i++) for($j=$i+1;$j<count($events);$j++) {
                $rel=self::triggerRelation($events[$i],$events[$j]);
                if($rel==='overlap') $overlap=true;
                if($rel==='unknown') $uncertain=true;
            }
            $classification=$overlap?'potential_overlap':($uncertain?'conditions_or_trigger_unknown':'disjoint_values');
            $result[]=['id'=>$id,'events'=>$events,'classification'=>$classification,'note'=>match($classification) {
                'disjoint_values'=>'Unterschiedliche exakte Auslösewerte, z.B. EIN/AUS. Keine Doppelaktion für denselben Wert.',
                'potential_overlap'=>'Auslöser können gleichzeitig zutreffen; weitere Bedingungen und Aktionen prüfen.',
                default=>'Bedingungen oder Triggerkombination nicht sicher vergleichbar; manuell prüfen.'
            }];
        }
        return $result;
    }

    public static function triggerRelation(array $a,array $b): string
    {
        if(($a['trigger']??-1)===4&&($b['trigger']??-1)===4&&array_key_exists('value',$a)&&array_key_exists('value',$b)
            &&$a['value']!==null&&$b['value']!==null) {
            if((is_bool($a['value'])&&is_bool($b['value'])&&$a['value']!==$b['value'])||
                (is_numeric($a['value'])&&is_numeric($b['value'])&&(float)$a['value']!==(float)$b['value'])) return 'disjoint';
            if(!empty($a['hasConditions'])||!empty($b['hasConditions'])) return 'unknown';
            if($a['value']===$b['value']||(is_numeric($a['value'])&&is_numeric($b['value'])&&(float)$a['value']===(float)$b['value'])) return 'overlap';
        }
        // Identical unconditional updates/changes can overlap. Do not infer different event types.
        if(empty($a['hasConditions'])&&empty($b['hasConditions'])&&in_array($a['trigger']??-1,[0,1],true)&&($a['trigger']??-1)===($b['trigger']??-2)) return 'overlap';
        return 'unknown';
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

    public static function ets(int $catalogId,int $mainGroup,array $configured): array
    {
        if($mainGroup<0) return ['coverage'=>'disabled','addresses'=>[],'missing'=>[]];
        if(!class_exists(XMLReader::class)) return ['coverage'=>'xmlreader_unavailable','addresses'=>[],'missing'=>[]];
        $owners=[];
        foreach(IPS_GetInstanceListByModuleID('{0AD6D448-0E89-4F15-AC66-2B6698E5AA60}') as $instance)
            if(IAHLightingCatalog::configuratorProperty($instance,'RoomsCatalogScriptID')===$catalogId) $owners[]=$instance;
        if(count($owners)!==1) return ['coverage'=>'catalog_configurator_ambiguous','addresses'=>[],'missing'=>[]];
        $xml='';
        try {
            $encoded=(string)IPS_GetProperty($owners[0],'KnxGroupAddressExportFile');
            if(strlen($encoded)>14*1024*1024) return ['coverage'=>'export_too_large','addresses'=>[],'missing'=>[]];
            if($encoded!=='') $xml=base64_decode($encoded,true);
            else {
                $path=(string)IPS_GetProperty($owners[0],'KnxGroupAddressExportPath');
                if($path!==''&&is_file($path)&&is_readable($path)&&filesize($path)<=10*1024*1024) $xml=file_get_contents($path);
            }
        } catch(Throwable $e) {return ['coverage'=>'export_unavailable','addresses'=>[],'missing'=>[]];}
        if(!is_string($xml)||$xml===''||strlen($xml)>10*1024*1024||stripos($xml,'<!DOCTYPE')!==false)
            return ['coverage'=>'no_supported_ets_export','addresses'=>[],'missing'=>[]];
        $reader=new XMLReader();$addresses=[];$missing=[];$names=[];$root=false;
        try {
            if(!@$reader->XML($xml,null,LIBXML_NONET|LIBXML_NOBLANKS)) throw new RuntimeException('XML');
            while(@$reader->read()) {
                if($reader->nodeType!==XMLReader::ELEMENT) continue;
                if(!$root) {
                    if($reader->localName!=='GroupAddress-Export'||!str_contains($reader->namespaceURI,'knx.org/xml/ga-export/')) throw new RuntimeException('XML root');
                    $root=true;
                }
                if($reader->localName!=='GroupAddress') continue;
                $ga=(string)$reader->getAttribute('Address');
                if(!preg_match('/^(\d{1,2})\/(\d)\/(\d{1,3})$/D',$ga,$m)||(int)$m[1]!==$mainGroup||(int)$m[2]>7||(int)$m[3]>255) continue;
                $addresses[$ga]=true;
                $entry=['ga'=>$ga,'name'=>mb_substr((string)$reader->getAttribute('Name'),0,100),'dpt'=>mb_substr((string)$reader->getAttribute('DPTs'),0,40)];
                $names[$ga]=$entry['name'];
                if(!in_array($ga,$configured,true)) $missing[$ga]=$entry;
            }
        } catch(Throwable $e) {return ['coverage'=>'invalid_xml','addresses'=>[],'missing'=>[]];}
        finally {$reader->close();}
        return ['coverage'=>$root?'ets_xml':'invalid_xml','addresses'=>array_keys($addresses),'missing'=>array_values($missing),'names'=>$names];
    }

    /** Include already recorded, name-associated KNX addresses in a room export.
     * These are search candidates, not verified bindings; never expand the logger scope. */
    public static function roomKnxCandidates(string $room,array $items,array $inventory,array $protocols): array
    {
        $normalize=static function(string $name):string {
            $name=trim((string)preg_replace('/[^\p{L}\p{N}]+/u',' ',mb_strtolower($name,'UTF-8')));
            return (string)preg_replace('/^(?:eg|erdgeschoss|og|obergeschoss|kg|ug|keller|dg|dachgeschoss) +/u','',$name);
        };
        $labels=[];$idRooms=[];
        foreach($items as $item) {
            $key=(string)($item['room']??'');
            $label=$normalize((string)($item['roomLabel']??$key));
            if($key!==''&&$label!=='') $labels[$label][$key]=true;
            foreach($item['ids']??[] as $id) if($id>0) $idRooms[$id][$key]=true;
        }
        $owner=static function(string $name)use($normalize,$labels):?string {
            $name=$normalize($name);$best='';$keys=[];
            foreach($labels as $label=>$rooms) {
                if($name!==$label&&!str_starts_with($name,$label.' ')) continue;
                if(strlen($label)>strlen($best)) {$best=$label;$keys=$rooms;}
            }
            return count($keys)===1?(string)array_key_first($keys):null;
        };
        // Do not infer a new association for GAs known to belong to any catalog room.
        $mapped=[];
        foreach($protocols as $p) if(isset($idRooms[$p['id']??0]))
            foreach($p['ga']??[] as $ga) $mapped[$ga]=true;
        $scope=array_fill_keys(array_merge($inventory['addresses']??[],$inventory['ets']['addresses']??[]),true);
        $names=[];
        foreach($inventory['ets']['names']??[] as $ga=>$name)
            if(is_string($name)&&$name!=='') $names[$ga][]=['source'=>'ets','name'=>$name];
        foreach($inventory['candidates']??[] as $candidate)
            foreach($candidate['ga']??[] as $ga)
                if(!empty($candidate['name'])) $names[$ga][]=['source'=>'symcon','name'=>$candidate['name']];
        $out=[];
        foreach($names as $ga=>$entries) {
            if(!isset($scope[$ga])||isset($mapped[$ga])||self::canonicalGA($ga)!==$ga) continue;
            $matches=[];$conflicting=false;
            foreach($entries as $entry) {
                $key=$owner((string)$entry['name']);
                if($key===$room) $matches[]=$entry;
                elseif($key!==null) $conflicting=true;
            }
            if($matches&&!$conflicting) $out[]=['ga'=>$ga,'matches'=>$matches,'classification'=>'name_candidate'];
        }
        return $out;
    }

    /** Report configured emulation separately from physical telegram evidence. */
    public static function feedback(array $items,array $protocols,array $events): array
    {
        $byId=[];$gaObserved=[];
        foreach($protocols as $p) $byId[$p['id']]=$p;
        foreach($events as $e) if(($e['kind']??'')==='knx'&&in_array(strtolower((string)($e['apci']??'')),['write','response','groupvaluewrite','groupvalueresponse'],true))
            $gaObserved[$e['ga']]=max($gaObserved[$e['ga']]??0,(float)$e['time']);
        $out=[];$findings=[];$seen=[];
        foreach($items as $item) {
            $sid=(int)($item['ids']['status']??0);$cid=(int)($item['ids']['command']??0);
            if($item['kind']==='light') {
                $p=$byId[$sid]??[];$cp=$byId[$cid]??[];
                $ga=$p['ga']??[];$commandGa=$cp['ga']??[];
                $last=0;
                foreach($ga as $address) if(!in_array($address,$commandGa,true)) $last=max($last,$gaObserved[$address]??0);
                $type=!$sid?'missing':($cid===$sid?'shared_variable':(($ga&&array_intersect($ga,$commandGa))?'shared_ga':($last>0?'separate_ga_observed':($ga?'separate_ga_unobserved':'variable_only'))));
                $calculated=$item['states']['status']['mode']??null;
                $sourceGa=[];
                if($calculated!==null) {
                    $type=$item['states']['status']['quality']??'unknown';
                    foreach($item['ids'] as $role=>$id) if(str_starts_with($role,'statusSource'))
                        $sourceGa=array_merge($sourceGa,$byId[$id]['ga']??[]);
                }
                $out[$item['ref']]=['classification'=>$type,'statusId'=>$sid,'commandId'=>$cid,'statusGA'=>$ga,'sourceGA'=>array_values(array_unique($sourceGa)),'commandGA'=>$commandGa,
                    'emulated'=>$p['emulated']??null,'initialized'=>IAHLightingCatalog::initialized($item['states']['status']??[]),'derivedStatus'=>isset($item['states']['status']['mode'])?$item['states']['status']:null,'lastSeparateGaTelegram'=>$last?:null];
            }
            foreach($item['ids'] as $role=>$id) {
                if(!$id||empty($byId[$id]['emulated'])) continue;
                $seen[$id]['roles'][$role]=true;
                $seen[$id]['refs'][$item['ref']]=true;
                if($item['kind']==='light'&&$role==='status'&&$id===$cid) $seen[$id]['shared']=true;
            }
        }
        foreach($seen as $id=>$entry) {
            $roles=array_keys($entry['roles']);
            $findings[]=['kind'=>!empty($entry['shared'])?'review':'info','code'=>'knx_emulated_status','id'=>$id,'refs'=>array_keys($entry['refs']),
                'roles'=>$roles,'ga'=>$byId[$id]['ga']??[],
                'note'=>!empty($entry['shared'])?'KNX-Emulation mit gemeinsamer Befehls-/Statusvariable; keine unabhängige Bestätigung.':
                    'KNX-Emulation konfiguriert. Allein daraus folgt kein Rückmeldefehler.'];
        }
        return ['byRef'=>$out,'findings'=>$findings];
    }

    /** Reconcile actual kernel registrations, not a persisted list of intended IDs. */
    public static function subscriptionPlan(array $ids,array $messages,int $message): array
    {
        $expected=array_values(array_unique(array_map('intval',$ids)));$active=[];
        foreach($messages as $sender=>$registered) if(is_array($registered)&&in_array($message,array_map('intval',$registered),true))
            $active[]=(int)$sender;
        return ['expected'=>$expected,'active'=>$active,'add'=>array_values(array_diff($expected,$active)),'remove'=>array_values(array_diff($active,$expected))];
    }

    /** Variable metadata is independent of the diagnostic journal, so stale collection is distinguishable from silence. */
    public static function variableCoverage(array $items,array $events,int $now,int $interval,array $subscription=[],array $sink=[]): array
    {
        $latest=0;$latestById=[];
        foreach($items as $item) foreach($item['states']??[] as $role=>$value) {
            $id=(int)($item['ids'][$role]??0);
            if($id<=0||!($value['available']??false)) continue;
            $updated=(int)($value['updated']??0);
            $latestById[$id]=max($latestById[$id]??0,$updated);$latest=max($latest,$updated);
        }
        $lastEvent=0;
        foreach($events as $event) if(($event['kind']??'')==='variable') $lastEvent=max($lastEvent,(float)($event['time']??0));
        $grace=max(60,$interval*3);
        // Use the callback receipt time if it is newer than the bounded journal sample.
        $lastReceived=(int)($sink['lastReceivedAt']??0);$lastWritten=(int)($sink['lastWrittenAt']??0);
        $lastObserved=max($lastEvent,$lastWritten);
        $ahead=[];
        foreach($latestById as $id=>$updated) if($updated>$lastObserved+$grace&&$updated>$now-3600) $ahead[]=$id;
        $missing=(int)($subscription['missing']??0);
        $state=$missing>0?'registrations_missing':(($ahead&&$now-$lastObserved>$grace)?
            ($lastReceived>$lastWritten&&$lastReceived>$now-$grace?'callback_without_journal':'metadata_ahead_of_observations'):
            ($lastObserved>=$now-$grace?'recent_observation':'no_recent_observation'));
        return ['state'=>$state,'lastMetadataUpdate'=>$latest?:null,'lastJournalEvent'=>$lastEvent?:null,'lastWrittenAt'=>$lastWritten?:null,
            'lastReceivedAt'=>$lastReceived?:null,'metadataAheadCount'=>count($ahead),'metadataAheadIds'=>array_slice($ahead,0,50),
            'graceSeconds'=>$grace,'subscription'=>$subscription,'receivedSinceModuleStart'=>(int)($sink['received']??0),
            'writeErrorsSinceModuleStart'=>(int)($sink['errors']??0)];
    }

    /** Source freshness differs from the bounded diagnostic sample and from variable callbacks. */
    public static function knxCoverage(array $items,array $protocols,array $sample,array $data,int $now,int $interval): array
    {
        $health=$data['observation']??[];$grace=max(120,$interval*4);
        $ids=[];foreach($protocols as $p) if(preg_match('/^KNX /i',(string)($p['module']??''))) $ids[$p['id']]=true;
        $lastMetadata=0;
        foreach($items as $item) foreach($item['states']??[] as $role=>$value) {
            if(isset($ids[$item['ids'][$role]??0])&&($value['available']??false))
                $lastMetadata=max($lastMetadata,(int)($value['updated']??0));
        }
        $lastSample=0;
        foreach($sample as $e) if(($e['kind']??'')==='knx') $lastSample=max($lastSample,(float)($e['time']??0));
        $lastRaw=(float)($health['lastRawAt']??0);
        $lastAccepted=max($lastSample,(float)($health['lastAcceptedAt']??0));
        $mtime=(int)($health['fileMtime']??0);
        $coverage=$data['coverage']??'unknown';
        if(($data['loggerActive']??null)===false) $state='logger_inactive';
        elseif(!empty($health['activeLineLimit'])) $state='logger_max_lines_reached';
        elseif($coverage!=='filtered') $state=$coverage;
        elseif(!empty($health['discarding'])||!empty($health['incompleteTail'])) $state='incomplete_or_oversized_line';
        elseif(($health['pendingBytes']??0)>0) $state='pending_input';
        elseif($lastAccepted>=$now-$grace&&$lastSample<$now-$grace) $state='journal_sample_lagging';
        elseif($lastSample>=$now-$grace) $state='recent_sample';
        elseif($lastRaw>=$now-$grace) $state='no_recent_filtered_telegrams';
        elseif($mtime>0&&$mtime<$now-$grace) $state='logger_file_not_recent';
        elseif($lastMetadata>$lastAccepted+$grace&&$lastMetadata>=$now-$grace) $state='knx_metadata_ahead_of_sample';
        else $state='no_recent_sample';
        return $health+['state'=>$state,'lastSampleAt'=>$lastSample?:null,'lastKnxMetadataUpdate'=>$lastMetadata?:null,
            'metadataAhead'=>($lastMetadata>$lastAccepted+$grace&&$lastMetadata>=$now-$grace),
            'graceSeconds'=>$grace,'note'=>'KNX-Instanzmetadaten können lokale Emulation enthalten; Abweichung ist kein Beweis eines Busausfalls.'];
    }

    /** Compare actual variable observations; distinguish repeats, default values and unobserved feedback. */
    public static function correlations(array $rows,array $events,int $now,array $snapshots=[]): array
    {
        $byId=[];$findings=[];$stateByRef=array_column($snapshots,'states','ref');
        foreach($events as $event) if(($event['kind']??'')==='variable') $byId[(int)($event['id']??0)][]=$event;
        foreach($byId as &$updates) usort($updates,static fn($a,$b)=>($a['time']??0)<=>($b['time']??0));
        unset($updates);
        foreach($rows as $ref=>$row) {
            if($row['kind']!=='light'||($row['rule']['statusMode']??'direct')!=='direct'||trim((string)($row['rule']['statusSources']??''))!=='') continue;
            $command=(int)($row['ids']['command']??0);$status=(int)($row['ids']['status']??0);
            if(!$command||!$status||$command===$status) continue;
            $updates=$byId[$command]??[];$feedback=$byId[$status]??[];
            if(!$updates) continue;
            $latest=end($updates);$t=(float)$latest['time'];$wanted=$latest['value']??null;
            // A newer command update in the live metadata proves this journal sample is stale.
            $commandSnapshot=$stateByRef[$ref]['command']??[];
            if((int)($commandSnapshot['updated']??0)>max($t,(float)($latest['updated']??0))+2) continue;
            if(!is_bool($wanted)||$now-$t<5||$now-$t>3600) continue;
            // A later matching update is evidence of a compatible value, not necessarily acknowledgement of our command.
            $ack=false;$after=false;
            foreach($feedback as $f) if($f['time']>=$t) {
                $after=true;
                if(IAHAdaptiveLightingCore::power($row,['available'=>true,'value'=>$f['value']??null])===$wanted) {$ack=true;break;}
            }
            $snapshot=$stateByRef[$ref]['status']??[];
            $current=IAHAdaptiveLightingCore::power($row,$snapshot);
            // The status callback can precede the command-variable callback in the same bus cycle.
            // Accept only a directly observed matching value within 200ms, with current compatible status
            // and no later conflicting observation; this is temporal compatibility, not causal proof.
            $nearPrior=null;
            foreach($feedback as $f) if($f['time']<$t) $nearPrior=$f;
            $sameCycle=!$after&&$nearPrior!==null&&($t-$nearPrior['time'])<=0.2&&$current===$wanted
                &&IAHAdaptiveLightingCore::power($row,['available'=>true,'value'=>$nearPrior['value']??null])===$wanted;
            $alreadyMatches=($latest['changed']??null)===false&&IAHLightingCatalog::initialized($snapshot)&&$current===$wanted
                &&(int)($snapshot['updated']??0)>0&&(float)$snapshot['updated']<=$t;
            // A current matching status updated later is not a missing-feedback case; timing/causality remain unknown.
            $laterMatching=IAHLightingCatalog::initialized($snapshot)&&$current===$wanted&&(int)($snapshot['updated']??0)>$t;
            $commandUnreliable=($row['rule']['statusCommandReliable']??true)===false&&$current!==null;
            if(!$ack&&!$alreadyMatches&&!$laterMatching&&!$sameCycle) $findings[]=['ref'=>$ref,'kind'=>$commandUnreliable?'info':'review','code'=>$commandUnreliable?'status_authoritative':($after?'observed_status_mismatch':'no_observed_status_update'),
                'commandId'=>$command,'statusId'=>$status,'observedAt'=>$t,'currentPower'=>$current,'commandChanged'=>$latest['changed']??null,
                'note'=>$commandUnreliable?'Rückmeldung ist maßgeblich; lokaler Befehlswert nicht zuverlässig.':'Nur Variablenbeobachtung; kein nachgewiesener Schaltbefehl. Fehlende Beobachtung ist kein Defektbeweis.'];
            $duplicates=0;
            foreach($updates as $u) if($u['time']>=$t-2&&($u['value']??null)===$wanted) $duplicates++;
            if($duplicates>1) $findings[]=['ref'=>$ref,'kind'=>'info','code'=>'repeated_command_variable_update','count'=>$duplicates,'commandId'=>$command,
                'note'=>'Mehrfache Aktualisierung, nicht zwingend mehrfache Schaltung.'];
        }
        return $findings;
    }

    public static function recurringTelegrams(array $events): array
    {
        $groups=[];$out=[];
        foreach($events as $e) {
            if(($e['kind']??'')!=='knx'||!isset($e['ga'],$e['pa'],$e['payload'],$e['time'])) continue;
            $key=implode('|',[$e['ga'],$e['pa'],$e['apci']??'',$e['payload']]);
            if(!isset($groups[$key])) $groups[$key]=['ga'=>$e['ga'],'pa'=>$e['pa'],'apci'=>$e['apci']??'','payload'=>$e['payload'],'times'=>[]];
            $groups[$key]['times'][]=(float)$e['time'];
        }
        foreach($groups as $g) {
            // Same-second writes have insufficient temporal resolution for recurrence.
            $times=array_values(array_unique($g['times'],SORT_REGULAR));sort($times,SORT_NUMERIC);$n=count($times);
            if($n<3) continue;
            $runStart=0;$bestStart=0;$bestEnd=0;$reference=0.0;
            for($i=1;$i<$n;$i++) {
                $delta=$times[$i]-$times[$i-1];
                if($delta<2||$delta>300) {$runStart=$i;$reference=0.0;continue;}
                if($reference<=0) {$runStart=$i-1;$reference=$delta;}
                elseif(abs($delta-$reference)>max(2,$reference*0.15)) {$runStart=$i-1;$reference=$delta;}
                if(($i-$runStart)>($bestEnd-$bestStart)) {$bestStart=$runStart;$bestEnd=$i;}
            }
            $count=$bestEnd-$bestStart+1;
            if($count<3) continue;
            $delta=[];for($i=$bestStart+1;$i<=$bestEnd;$i++) $delta[]=$times[$i]-$times[$i-1];
            sort($delta,SORT_NUMERIC);$median=$delta[(int)floor(count($delta)/2)];
            unset($g['times']);
            $out[]=$g+['count'=>$count,'intervalSeconds'=>$median,'first'=>$times[$bestStart],'last'=>$times[$bestEnd],'totalDistinctTimes'=>$n,
                'note'=>'Regelmäßige Sequenz beobachtet; kann zyklisch konfiguriert sein.'];
        }
        return $out;
    }

    public static function findingLabel(string $code): string
    {
        return [
            'variable_unavailable'=>'Variable nicht verfügbar','status_missing'=>'Status fehlt','status_never_updated'=>'Status noch nie aktualisiert',
            'derived_value_status'=>'Aus lokalem Dimmwert berechnet','status_authoritative'=>'Rückmeldung maßgeblich','derived_light_status'=>'Aus Rückmeldungen berechnet','command_estimate_status'=>'Letzter Schaltwert (unbestätigt)','derived_status_unknown'=>'Berechneter Status unbekannt',
            'shared_status_command'=>'Befehl und Status identisch','knx_emulated_status'=>'KNX-Status-Emulation',
            'hue_power_invalid'=>'Hue-Stromversorgung ungültig','hue_offline_powered'=>'Hue offline bei KNX EIN','hue_power_legacy_mapping'=>'Hue in anderem Kataloggerät zugeordnet',
            'online_false'=>'Erreichbarkeit meldet AUS','no_observed_status_update'=>'Keine Statusaktualisierung beobachtet',
            'observed_status_mismatch'=>'Abweichender Status beobachtet','repeated_command_variable_update'=>'Wiederholte Variablenaktualisierung',
            'invalid_group_link'=>'Ungültige Lichtverknüpfung','binding_name_conflict'=>'Abweichender Gerätename bei Zuordnung'
        ][$code]??$code;
    }

    /** Only unambiguous three-level group address strings; normalize whitespace and leading zeros. */
    public static function canonicalGA(mixed $value): ?string
    {
        if(!is_string($value)||!preg_match('/^([0-9]{1,2})\/([0-9])\/([0-9]{1,3})$/D',trim($value),$m)) return null;
        $a=(int)$m[1];$b=(int)$m[2];$c=(int)$m[3];
        return $a<=31&&$b<=7&&$c<=255?implode('/',[$a,$b,$c]):null;
    }

    /** Explain rejected records without exporting unrelated payloads or arbitrary raw fields. */
    public static function telegramRejection(array $row,array $addressSet): ?string
    {
        if(!array_key_exists('ga',$row)||$row['ga']===null) return 'ga_missing';
        if(!is_string($row['ga'])) return 'ga_not_string';
        $ga=self::canonicalGA($row['ga']);
        if($ga===null) return 'ga_invalid_format';
        if(!is_numeric($row['unix']??null)) return 'timestamp_missing_or_invalid';
        if(!isset($addressSet[$ga])) return 'ga_outside_scope';
        return null;
    }

    public static function telegram(array $row,array $addresses): ?array
    {
        $ga=self::canonicalGA($row['ga']??null);
        if ($ga===null || !in_array($ga,$addresses,true)) return null;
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

