<?php
declare(strict_types=1);
require_once __DIR__.'/LightingReview109.php';
require_once __DIR__.'/LightPresentation122.php';
require_once __DIR__.'/LivingRoomHue124.php';

/** Logical light circuits, not a count of physical bulbs. No action or bus write. */
final class IAHLightingOverview112
{
    // Exact candidates from ETS and live inventory; user confirms the actual wiring.
    public const PAIRS=[
        'ConfirmKitchenWled112'=>[12*1000+35,25*1000+996,52*1000+923,'1/4/25','WLed Küche Theke','EG Küche Theke unten Schlange Status','WLED','Wled_State'],
        'ConfirmShowerWled112'=>[13*1000+726,33*1000+558,43*1000+879,'1/4/48','WLed Bad Dusche','OG Dusche LED Status','WLED','Wled_State'],
        'ConfirmWhirlpoolWled112'=>[48*1000+819,51*1000+432,15*1000+83,'1/4/49','WLed Bad Whirlpool','OG Whirlpool LED Status','WLED','Wled_State'],
        'ConfirmLivingHue112'=>[10*1000+993,18*1000+318,16*1000+292,'1/4/72','Wohnzimmer Schlange Grouped Light','EG Wohnzimmer LED Schlange Versorgung Status','HUE Grouped Light','on'],
    ];

    public static function pairVerified(array $p):bool
    {
        [$instance,$native,$relay,$ga,$name,$relayName,$module,$ident]=$p;
        return IPS_InstanceExists($instance)&&IPS_GetName($instance)===$name&&
            strcasecmp((string)(IPS_GetInstance($instance)['ModuleInfo']['ModuleName']??''),$module)===0&&
            IPS_VariableExists($native)&&IPS_GetParent($native)===$instance&&
            (IPS_GetVariable($native)['VariableType']??-1)===0&&(IPS_GetObject($native)['ObjectIdent']??'')===$ident&&
            IAHLightingMigration103::checkSource($relay,$ga,$relayName)&&IAHLightingReview108::supply($relay)!==null;
    }

    /** Power off overrides stale native ON. After a power cycle, only a fresh native estimate is possible. */
    public static function pairState(array $p,callable $read,int $now,bool $confirmed,bool $verified):array
    {
        if(!$confirmed||!$verified)return ['available'=>false,'quality'=>'unknown','reason'=>$confirmed?'Live-Identität abweichend':'Physische Zuordnung bestätigen'];
        $state=IAHSmartLightingStatus::wled(['valid'=>true,'mode'=>'knx','instance'=>$p[0],'name'=>$p[4],'ids'=>['status'=>$p[1]],'statusId'=>$p[2],'maxAge'=>300],$read,$now);
        if($p[6]!=='WLED')$state['reason']=str_replace('WLED','Hue',$state['reason']);
        return $state;
    }

    public static function pairs(array $confirm,callable $read,int $now):array
    {
        $out=[];
        foreach(self::PAIRS as $key=>$p){
            $verified=self::pairVerified($p);$state=self::pairState($p,$read,$now,!empty($confirm[$key]),$verified);
            $out[$p[2]]=$state+['name'=>$p[4],'ga'=>$p[3],'nativeId'=>$p[1],'confirmed'=>!empty($confirm[$key]),'verified'=>$verified];
        }
        return $out;
    }

    public static function livingGroup(bool $confirmed,callable $read,int $now):array
    {
        $instance=57*1000+815;$native=55*1000+957;
        if(!$confirmed)return ['available'=>false,'reason'=>'Hue-Gruppenmitgliedschaft in Symcon bestätigen'];
        if(!IPS_InstanceExists($instance)||IPS_GetName($instance)!=='Wohnzimmer Grouped_light'||
            strcasecmp((string)(IPS_GetInstance($instance)['ModuleInfo']['ModuleName']??''),'HUE Grouped Light')!==0||
            !IPS_VariableExists($native)||IPS_GetParent($native)!==$instance||(IPS_GetObject($native)['ObjectIdent']??'')!=='on'||
            (IPS_GetVariable($native)['VariableType']??-1)!==0)return ['available'=>false,'reason'=>'Native Gruppenidentität abweichend'];
        $s=$read($native);
        if(!IAHLightingCatalog::initialized($s)||!is_bool($s['value']??null)||($s['updated']??0)>$now)return ['available'=>false,'reason'=>'Native Gruppenrückmeldung nicht initialisiert'];
        if($now-($s['updated']??0)>300)return ['available'=>false,'quality'=>'stale_feedback','lastValue'=>$s['value'],'reason'=>'Letzte native Gruppenmeldung; aktuelle Versorgung nicht bestätigt'];
        return array_replace($s,['quality'=>'cached_feedback','reason'=>'Native Gruppenrückmeldung; Stromversorgung der Mitglieder nicht vollständig bestätigt']);
    }

    public static function floor(string $s):string
    {
        return match(strtoupper(trim($s))){'KG','UG','KELLER','UNTERGESCHOSS'=>'KG','EG','ERDGESCHOSS'=>'EG','OG','OBERGESCHOSS'=>'OG','DG','DACHGESCHOSS'=>'DG','AUßEN','AUSSEN'=>'AUSSEN',default=>'SONSTIGE'};
    }

    private static function state(array $s):array
    {
        $value=!empty($s['available'])&&is_bool($s['value']??null)?$s['value']:null;
        $quality=$s['quality']??'feedback';
        if($value!==null&&isset($s['updated'])&&(int)$s['updated']<=0)$value=null;
        $estimate=null;
        if(in_array($quality,['command_estimate','value_estimate'],true)){$estimate=$value;$value=null;}
        $label=$value===null?'Unbekannt':(!empty($s['partial'])?'Teilweise EIN':($value?'EIN':'AUS'));
        if($value!==null&&$quality==='cached_feedback')$label.=' (nativ geschätzt)';
        if($estimate!==null)$label=($estimate?'EIN':'AUS').($quality==='value_estimate'?' (Dimmwert, berechnet)':' (Schaltwert, geschätzt)');
        if($quality==='stale_feedback'&&is_bool($s['lastValue']??null))$label='Zuletzt '.($s['lastValue']?'EIN':'AUS').' (nicht aktuell)';
        return ['value'=>$value,'state'=>$label,'estimateValue'=>$estimate,'quality'=>$value===null&&$estimate===null&&$quality!=='stale_feedback'?'unknown':$quality,'reason'=>$s['reason']??'Rückmeldevariable'];
    }

    /** Only explicit group sources are flattened, and their IDs are deduplicated.
     * Unresolved aggregate controls are listed separately, not counted as duplicate circuits. */
    public static function build(array $rows,array $smart,array $hall,array $pairs,callable $read,callable $sourceName,array $livingGroup=[],?array $special122=null,array $living124=[]):array
    {
        $units=[];$details=[];$groups=[];$hallAdded=false;
        $special122??=IAHLightPresentation122::report($rows,$read,time(),$livingGroup);
        $add=static function(string $key,array $row,array $s,string $type='Lichtkreis')use(&$units,&$details){
            $d=['key'=>$key,'floor'=>self::floor((string)($row['floor']??'')),'room'=>$row['roomLabel']??'','title'=>$row['title']??$key,'type'=>$type]+self::state($s);
            if(isset($units[$key])){
                // Duplicate status IDs cannot count twice; conflicting readings must fail closed.
                if($units[$key]['value']!==$d['value']||$units[$key]['floor']!==$d['floor']){
                    $units[$key]['value']=null;$units[$key]['state']='Unbekannt';$units[$key]['quality']='unknown';$units[$key]['reason']='Doppelte Quelle mit abweichender Zuordnung';
                }
                return;
            }
            $units[$key]=$d;
        };
        // Pass 1: individual circuits, smart consumers and unresolved individual controls.
        foreach($rows as $ref=>$r){
            if(($r['kind']??'')!=='light'||in_array($r['room']??'',['global','laptop'],true))continue;
            $rule=$r['rule']??[];$id=(int)($r['ids']['status']??0);$cmd=(int)($r['ids']['command']??0);
            if(in_array($id,[56*1000+790,23*1000+773],true))$r['floor']='EG';
            if(!empty($rule['groupRef'])){
                if(IAHLightingCatalog::groupTarget($rows,$ref)===null)$details[]=['floor'=>self::floor($r['floor']??''),'room'=>$r['roomLabel'],'title'=>$r['title'],'type'=>'Alias','state'=>'Unbekannt','reason'=>'Verknüpfung prüfen'];
                continue;
            }
            // KNX feeds of Hue lamps are separate from logical light states.
            if(($r['room']??'')==='wohnzimmer'&&!empty($living124)){
                $branch=IAHLivingRoomHue124::branch($living124,$id);
                if($branch!==null){
                    $src=$living124['sources'][$id];
                    $details[]=['floor'=>self::floor($r['floor']??''),'room'=>$r['roomLabel'],'title'=>$r['title'],'type'=>'Hue-Versorgung','state'=>$src['state'],'reason'=>$branch['reason']];
                    continue;
                }
                if($id===IAHLivingRoomHue124::STRIP){
                    $r['title']='Wohnzimmer LED Schlange';$add('v:'.$id,$r,$living124['strip']);continue;
                }
            }
            if(isset($special122[$cmd])){
                $v=$special122[$cmd];
                if($v['kind']==='balcony'){
                    // Estimated status stays outside the confirmed ON/OFF tally.
                    $s=['available'=>is_bool($v['estimateValue']??null),'value'=>$v['estimateValue']??null,'quality'=>$v['quality'],'reason'=>$v['reason']];
                    $add('v:'.$id,$r,$s);continue;
                }
                if(($v['kind']??'')==='hue'&&!empty($living124)){$add('hue-living',$r,$v,'Hue-Gruppe');continue;}
                $details[]=['floor'=>self::floor($r['floor']??''),'room'=>$r['roomLabel'],'title'=>$r['title'],'type'=>$v['type'],'state'=>$v['state'],'reason'=>$v['reason']];
                continue;
            }
            // If a later commissioning supplies separate feedback, still do not count
            // these aggregate controls as additional physical circuits.
            if(isset(IAHLightPresentation122::ROUTES[$cmd])&&IAHLightPresentation122::ROUTES[$cmd][3]!=='balcony'){
                $kind=IAHLightPresentation122::ROUTES[$cmd][3];
                $type=match($kind){'tv'=>'Szene','auto'=>'Automatik',default=>'Gruppe'};
                $v=$type==='Gruppe'?self::state(IAHLightingCatalog::status($r,$read)):['state'=>'Modus/Freigabe','reason'=>'Kein Lichtkreis'];
                $details[]=['floor'=>self::floor($r['floor']??''),'room'=>$r['roomLabel'],'title'=>$r['title'],'type'=>$type,'state'=>$v['state'],'reason'=>$v['reason']];
                continue;
            }
            // The confirmed kitchen all-ceiling control is a group, not an extra circuit.
            if($id===51*1000+838&&$cmd===41*1000+292){
                $v=self::state(IAHLightingCatalog::status($r,$read));
                $details[]=['floor'=>self::floor($r['floor']??''),'room'=>$r['roomLabel'],'title'=>$r['title'],'type'=>'Gruppe','state'=>$v['state'],'reason'=>'Separater Gruppenstatus; Einzelkreise nicht zusätzlich zählen'];
                continue;
            }
            if(isset(IAHLightingReview109::RELAYS[$id])){
                if(!$hallAdded){$r['floor']='OG';$r['roomLabel']='OG Gang';$r['title']='OG Gang WLED';$add('wled-hall',$r,$hall);$hallAdded=true;}
                continue;
            }
            if(isset($pairs[$id])){$r['title']=$pairs[$id]['name'];$add('v:'.$id,$r,$pairs[$id]);continue;}
            if(isset($smart[$ref])){$add('v:'.$id,$r,$smart[$ref]);continue;}
            if(!empty($rule['hueConsumers'])||!empty($rule['wledInstance'])){$add('v:'.$id,$r,['available'=>false,'reason'=>'Smart-Lichttopologie nicht verfügbar']);continue;}
            if(($rule['statusMode']??'direct')==='all_on'){$groups[$ref]=$r;continue;}
            if(preg_match('/Steckdose/iu',$r['title']??'')&&!preg_match('/Weihnacht|Christbaum|Vitrine/iu',$r['title']??'')){
                $details[]=['floor'=>self::floor($r['floor']??''),'room'=>$r['roomLabel'],'title'=>$r['title'],'type'=>'Steckdose','state'=>self::state(IAHLightingCatalog::status($r,$read))['state'],'reason'=>'Nicht als Lichtkreis gezählt'];continue;
            }
            $s=IAHLightingCatalog::status($r,$read);
            if($id===$cmd&&$id>0&&!in_array($s['quality']??'',['command_estimate','value_estimate'],true))$s=['available'=>false,'reason'=>'Keine unabhängige Rückmeldung'];
            // Deduplicate switch/dimmer with identical status ID, including old numeric dimmer aliases.
            if(isset($units['v:'.$id])&&$r['group']==='dimmers')continue;
            $add($id?'v:'.$id:'ref:'.$ref,$r,$s);
        }
        // Pass 2: group listing and missing independent component sources (e.g. keyboard A/D).
        foreach($groups as $ref=>$r){
            try{$ids=IAHLightingCatalog::statusSourceIds($r['rule']);}catch(Throwable $e){continue;}
            if(($r['room']??'')==='wohnzimmer'&&!empty($living124['catalogVerified'])&&$ids!==[]&&!array_diff($ids,array_keys($living124['sources']))){
                $p=IAHLivingRoomHue124::power(array_intersect_key($living124['sources'],array_flip($ids)));
                // Actual KNX group status is still independently published by the existing all_on rule.
                $details[]=['floor'=>self::floor($r['floor']??''),'room'=>$r['roomLabel'],'title'=>$r['title'],'type'=>'Gruppe','state'=>$p['state'],'reason'=>'KNX-Versorgung, kein Hue-Leuchtzustand'];
                // Preserve genuine non-Hue front output in the logical count if absent.
                if(in_array(IAHLivingRoomHue124::FRONT,$ids,true)&&!isset($units['v:'.IAHLivingRoomHue124::FRONT])){
                    $id=IAHLivingRoomHue124::FRONT;$child=$r;$child['title']=$sourceName($id)?:'Wohnzimmer vorne';
                    $add('v:'.$id,$child,$read($id));
                }
                continue;
            }
            foreach($ids as $id){
                if(isset($units['v:'.$id]))continue;
                if(isset(IAHLightingReview109::RELAYS[$id]))continue;
                if($id===($r['ids']['command']??0))continue;
                $child=$r;$child['title']=$sourceName($id)?:($r['title'].' – Quelle #'.$id);
                $s=(($r['room']??'')==='wohnzimmer'?IAHLivingRoomHue124::branch($living124,$id):null)??IAHLightingPriority::status($id,$read)??$read($id);
                $add('v:'.$id,$child,$s);
            }
            $states=[];$estimated=false;
            foreach($ids as $id){$u=$units['v:'.$id]??[];$states[]=$u['value']??null;$estimated=$estimated||($u['quality']??'')==='cached_feedback';}
            $known=$states!==[]&&!in_array(null,$states,true);
            $state=!$known?'Unbekannt':(!in_array(true,$states,true)?'AUS':(!in_array(false,$states,true)?'EIN':'Teilweise EIN'));
            if($known&&$estimated)$state.=' (nativ geschätzt)';
            $details[]=['floor'=>self::floor($r['floor']??''),'room'=>$r['roomLabel'],'title'=>$r['title'],'type'=>'Gruppe','state'=>$state,'reason'=>'Einzelne logische Statusquellen; Gruppe wird nicht zusätzlich gezählt'];
        }
        if(!empty($living124)){
            $details[]=['floor'=>'EG','room'=>'Wohnzimmer','title'=>'Wohnzimmer Hue gesamt inkl. LED-Schlange','type'=>'Gruppe','state'=>$living124['combined']['state'],'reason'=>$living124['combined']['reason']];
        }
        $items=array_values($units);$floors=[];
        foreach(['ALL','EG','OG','KG','DG','AUSSEN','SONSTIGE'] as $floor){
            $list=array_values(array_filter($items,static fn($r)=>$floor==='ALL'||$r['floor']===$floor));
            $on=array_values(array_filter($list,static fn($r)=>$r['value']===true));
            $unknown=count(array_filter($list,static fn($r)=>$r['value']===null));
            $estimated=count(array_filter($list,static fn($r)=>$r['quality']==='cached_feedback'));
            $unconfirmed=count(array_filter($list,static fn($r)=>is_bool($r['estimateValue']??null)));
            $open=count(array_filter($details,static fn($r)=>($floor==='ALL'||$r['floor']===$floor)&&$r['type']==='Gruppe'&&($r['state']==='Unbekannt'||str_contains($r['state'],'geschätzt')||str_contains($r['state'],'nicht aktuell')||str_contains($r['state'],'Gesamtstatus offen')||str_contains($r['reason'],'nicht alle Stromversorgungen bestätigt'))));
            $floors[$floor]=['on'=>count($on),'total'=>count($list),'unknown'=>$unknown,'estimated'=>$estimated,'unconfirmedEstimates'=>$unconfirmed,'openGroups'=>$open,
                'text'=>count($on).'/'.count($list).' an'.($unknown?' · '.$unknown.' unbestätigt'.($unconfirmed?' ('.$unconfirmed.' berechnet/geschätzt)':''):'').($estimated?' · '.$estimated.' geschätzt':'').($open?' · '.$open.' Gruppen offen':''),
                'onList'=>array_map(static fn($r)=>$r['room'].' / '.$r['title'].($r['quality']==='cached_feedback'?' (geschätzt)':''),$on)];
        }
        return ['items'=>$items,'details'=>$details,'floors'=>$floors,'special122'=>$special122,'livingRoom124'=>$living124,'deviceActions'=>0];
    }
}
