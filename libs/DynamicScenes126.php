<?php
declare(strict_types=1);
require_once __DIR__.'/SmartOff117.php';
require_once __DIR__.'/SmartLightingStatus.php';
require_once __DIR__.'/LivingRoomHue124.php';
require_once __DIR__.'/SceneFollowup129.php';
require_once __DIR__.'/SceneInstance130.php';

final class IAHDynamicScenes126
{
    const MODULE='{E7FC80FB-7CB6-48C4-AD53-8F5680C072B6}';
    const MODES=['manual'=>'Manuell','motion'=>'Neue Bewegung','clock'=>'Uhrzeit','interval'=>'Intervall','lux'=>'Unter Lux-Grenze','mode'=>'Tag-/Nachtwechsel','power'=>'Bei jedem Einschalten'];
    const PERIODS=['any'=>'Immer','day'=>'Tag','night'=>'Nacht'];
    const TYPES=['on'=>'EIN','off'=>'AUS','dim'=>'Dimmen','rgb'=>'Farbe','ct'=>'Farbtemperatur','preset'=>'WLED-Preset','effect'=>'WLED-Effekt','hueScene'=>'Hue-Szene aktivieren'];
    const DEFAULTS=['room'=>'all','name'=>'','period'=>'any','trigger'=>'manual','motion'=>'','lux'=>'','limit'=>50,'clock'=>'18:00','minutes'=>30,'hold'=>30,'button'=>0,'enabled'=>false,'alexa'=>false,'rotation'=>'','shuffle'=>false,'powerTrigger'=>0];
    static function scenes(array $c):array{return $c['global']['dynamicScenes126']??[];}
    static function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
    static function writable(int $id,int $type):bool
    {
        if(!$id||!IPS_VariableExists($id))return false;
        $m=IPS_GetVariable($id);
        return $m['VariableType']===$type&&($m['VariableCustomAction']??1)===0&&($m['VariableAction']??0)>1&&$m['VariableAction']===IPS_GetParent($id);
    }
    static function scale(int $id):int
    {
        $m=IPS_GetVariable($id);
        $p=($m['VariableCustomProfile']??'')?:($m['VariableProfile']??'');
        if($p==='~Intensity.255')return 255;
        if($p==='~Intensity.100')return 100;
        if($p!==''&&IPS_VariableProfileExists($p)){
            $v=IPS_GetVariableProfile($p);
            if($v['MinValue']==0&&in_array((int)$v['MaxValue'],[100,255],true))return (int)$v['MaxValue'];
        }
        return 0;
    }
    static function native(int $instance,string $name,array $feeds,bool $protect,int $wait=10,int $online=0):array
    {
        $module=IPS_GetInstance($instance)['ModuleInfo']['ModuleName'];
        $wled=strcasecmp($module,'WLED')===0;
        $map=$wled?['Wled_State'=>'power','Master_Brightness'=>'dim','Primary_Color'=>'rgb','Entire_Preset'=>'preset','Effect_index'=>'effect']:
            ['on'=>'power','brightness'=>'dim','color'=>'rgb','color_temperature'=>'ct'];
        $ids=[];$scale=0;
        foreach(IPS_GetChildrenIDs($instance) as $id){
            $role=$map[IPS_GetObject($id)['ObjectIdent']??'']??'';
            if(!$role||!self::writable($id,$role==='power'?0:1))continue;
            if($role==='dim'&&!($scale=self::scale($id)))continue;
            $ids[$role]=$id;
        }
        return compact('name','ids','feeds','protect','wait','online','scale','instance','wled');
    }
    static function targets(array $rows,array $scenes=[]):array
    {
        $out=[];$owners=[];$byCommand=[];
        foreach($rows as $ref=>$r){
            if($r['kind']!=='light'||in_array($r['room'],['global','laptop'],true))continue;
            $id=$r['ids']['command'];$sid=$r['ids']['status'];
            $protect=!empty($r['effective']['neverAutoOff'])||preg_match('/bad|dusche|whirlpool/iu',$r['room'].' '.$r['title'])===1;
            if($sid)$owners[$sid]=$r;
            if($id)$byCommand[$id]=$r;
            if(!$id||!empty($r['rule']['statusOnly'])||!empty($r['rule']['groupRef'])||!empty($r['rule']['hueConsumers'])||!empty($r['rule']['wledInstance']))continue;
            $name=$r['roomLabel'].' / '.$r['title'];$ids=[];$scale=0;
            if(!IPS_VariableExists($id))continue;
            $parent=IPS_GetParent($id);
            if(!IPS_InstanceExists($parent))continue;
            $module=IPS_GetInstance($parent)['ModuleInfo']['ModuleName'];
            if(!str_starts_with($module,'KNX '))continue;
            $cfg=json_decode(IPS_GetConfiguration($parent),true);
            if($module==='KNX EIS Group'){
                if(($cfg['GroupFunction']??'')!=='Switch'||($cfg['GroupInterpretation']??'')!=='Standard')continue;
                foreach(['Address1','Address2','CapabilityWrite'] as $k)$cfg[$k]=$cfg['Group'.$k]??null;
            }
            if(($cfg['Address1']??0)!==1||!in_array($cfg['Address2']??0,[1,3,5],true)||empty($cfg['CapabilityWrite']))continue;
            if($r['group']==='switches'&&$cfg['Address2']===1&&self::writable($id,0)&&$sid!==$id)$ids=['power'=>$id];
            if($r['group']==='dimmers'&&$id!==47227&&self::writable($id,1)&&($scale=self::scale($id)))$ids=['dim'=>$id];
            if($ids&&isset($ids['dim']))$sid=$id;
            if($ids)$out[$ref]=compact('name','ids','scale','protect')+['feeds'=>[],'status'=>$sid];
        }
        $confirmed=[];
        $instances=IPS_GetInstanceListByModuleID('{9DA74B88-6C84-4C5A-B9D1-45B6A598DA1A}');
        if(count($instances)===1)$confirmed=json_decode(IPS_GetConfiguration($instances[0]),true)?:[];
        $rules=IAHSmartOff117::rules($rows,$confirmed);
        // The separate strip was verified in build 124. Existing OFF-sync opt-in is independent.
        if(isset($owners[16292])&&IAHLivingRoomHue124::nativeVerified(true)&&IAHLivingRoomHue124::sourceVerified(16292,IAHLivingRoomHue124::SOURCES[16292])&&IAHSmartOff117::commandSafe(22660,'1/1/80'))
            $out['n10993']=self::native(10993,'Wohnzimmer / LED-Schlange',[16292=>22660],false,15);
        foreach($rules as $rule){
            $feeds=[];
            foreach($rule['sources'] as $sid=>$ga){
                if(!isset($owners[$sid]))continue 2;
                $feeds[$sid]=0;
            }
            foreach($rule['commands'] as $cmd=>[$ga,$sources]){
                if(!IAHSmartOff117::commandSafe($cmd,$ga))continue;
                foreach($sources as $sid)if(isset($feeds[$sid])&&$rule['instance']!==IAHLightingReview109::INSTANCE)$feeds[$sid]=$cmd;
            }
            $i=$rule['instance'];
            $out['n'.$i]=self::native($i,$rule['name'],$feeds,$rule['bad']??false,$i===IAHLightingReview109::INSTANCE?4:15);
        }
        // An unconfirmed power switch must never be driven implicitly. Only offer the
        // native controller when this exact source exists and is already powered.
        foreach(IAHLightingOverview112::PAIRS as $key=>$pair){
            if($pair[6]!=='WLED'||isset($out['n'.$pair[0]])||!isset($owners[$pair[2]])||!IAHLightingOverview112::pairVerified($pair))continue;
            $out['n'.$pair[0]]=self::native($pair[0],$pair[4].' (Versorgung extern)',[$pair[2]=>0],$key!=='ConfirmKitchenWled112');
        }
        foreach(IAHHuePowerTopology::describe($rows) as $ref=>$t)if($t['valid']&&!$t['legacyMappings']){
            foreach($t['devices'] as $d){
                $i=$d['instance'];
                $out['n'.$i]=self::native($i,$d['name'],[$t['statusId']=>$t['commandId']],!empty($rows[$ref]['effective']['neverAutoOff'])||$rows[$ref]['room']==='bad',$t['startupSeconds'],$d['ids']['online']??0);
            }
        }
        foreach(IAHSmartLightingStatus::wledTopology($rows,IAHSmartLightingStatus::selectedWled($rows)) as $ref=>$t)if($t['valid']){
            $i=$t['instance'];
            if($i===IAHLightingReview109::INSTANCE&&isset($out['n'.$i]))continue;
            $out['n'.$i]=self::native($i,$t['name'],$t['mode']==='knx'?[$t['statusId']=>$t['commandId']]:[],!empty($rows[$ref]['effective']['neverAutoOff'])||$rows[$ref]['room']==='bad');
        }
        if(isset($byCommand[20946])&&IAHLivingRoomHue124::catalogVerified($rows)&&IAHLivingRoomHue124::nativeVerified()){
            $feeds=[];
            foreach(IAHLivingRoomHue124::SOURCES as $sid=>$p){
                if(in_array($sid,[55702,16292],true))continue;
                if(!IAHLivingRoomHue124::sourceVerified($sid,$p)){$feeds=[];break;}
                $cmd=in_array($sid,[13727,24251],true)?24753:($owners[$sid]['ids']['command']??0);
                $feeds[$sid]=isset($byCommand[$cmd])&&$byCommand[$cmd]['room']==='wohnzimmer'?$cmd:0;
            }
            if($feeds)$out['n57815']=self::native(57815,'Wohnzimmer / Hue Decke',$feeds,false,15);
        }
        foreach($out as $key=>&$t){
            if(isset($t['instance'])&&!isset($t['ids']['power'])){unset($out[$key]);continue;}
            foreach($t['feeds'] as $sid=>$cmd){
                if(!empty($owners[$sid]['effective']['neverAutoOff']))$t['protect']=true;
                if($cmd&&!self::writable($cmd,0))$t['feeds'][$sid]=0;
            }
            if(isset($t['instance'])&&$t['instance']===41087)$t['wait']=45;
            $identity=[];
            foreach(array_unique(array_filter(array_merge(array_values($t['ids']),array_values($t['feeds'])))) as $id){
                $parent=IPS_GetParent($id);
                $cfg=json_decode(IPS_GetConfiguration($parent),true)?:[];
                $identity[$id]=[$parent,IPS_GetObject($id)['ObjectIdent']??'',array_intersect_key($cfg,array_flip(['Address1','Address2','Address3','GroupAddress1','GroupAddress2','GroupAddress3','Topic','ResourceID','RoomZoneID','DeviceID']))];
            }
            $t['signature']=hash('sha256',json_encode([$t['ids'],$t['feeds'],$t['scale'],$t['instance']??0,$identity]));
        }unset($t);
        foreach($out as &$t)if(isset($t['instance']))$t['transition']=IAHSceneInstance130::transition($t['instance']);
        unset($t);
        $base=$out;$directKeys=[];
        foreach($scenes as $s)foreach($s['lamps']??[] as $l)if(!empty($l['instancePick'])){
            try{
                [$key,$t]=IAHSceneInstance130::target((int)$l['instancePick'],(string)($l['supplyRef']??''),($l['instanceConfirmed']??false)===true,$rows,$base);
                if($key===($l['target']??'')){
                    $out[$key]=$t;
                    if(!empty($t['direct130']))$directKeys[$t['instance']][$key]=true;
                }
            }catch(Throwable $e){}
        }
        foreach($directKeys as $keys)if(count($keys)>1)foreach($keys as $key=>$_)unset($out[$key]);
        return $out;
    }
    static function header(array $s,array $rows):void
    {
        self::check(trim($s['name'])!==''&&strlen($s['name'])<=90,'Szenennamen prüfen');
        self::check(isset(self::MODES[$s['trigger']],self::PERIODS[$s['period']]),'Auslöser prüfen');
        self::check(preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$s['clock'])===1,'Uhrzeit HH:MM');
        foreach(['minutes'=>[1,1440],'limit'=>[1,200000],'hold'=>[0,1440]] as $k=>[$lo,$hi])
            self::check(is_int($s[$k])&&$s[$k]>=$lo&&$s[$k]<=$hi,'Wertebereich '.$k);
        foreach(['motion','lux'] as $k)if($s['trigger']===$k||$s[$k]!=='')
            self::check(($rows[$s[$k]]['kind']??'')===$k,'Sensor fehlt: '.$k);
        if(self::isPowerTrigger127($s)&&!empty($s['powerTrigger']))self::check(IPS_VariableExists($s['powerTrigger'])&&IPS_GetVariable($s['powerTrigger'])['VariableType']===0,'Einschalt-Rückmeldung muss boolesch sein');
        if($s['button'])self::check(IPS_VariableExists($s['button'])&&IPS_GetVariable($s['button'])['VariableType']===0,'Taster benötigt eine boolesche Eingangsvariable');
    }
    static function plan(array $s,array $targets,bool $auto):array
    {
        self::check(!empty($s['lamps']),'Keine Lampen in der Szene');
        $writes=[];$feeds=[];$names=[];$checks=[];$wait=0;$online=[];$members=[];$follow=[];$touched=[];
        foreach($s['lamps'] as $l){
            $key=$l['target'];$t=$targets[$key]??null;
            self::check($t&&$t['signature']===($l['signature']??''),'Zuordnung geändert – Lampe erneut auswählen');
            $m=$l['type'];$ids=$t['ids'];$name=$t['name'];$names[]=$name;
            self::check(isset(IAHSceneInstance130::capabilities($t)[$m])&&!isset($members[$key]),$name.' doppelt oder ungültig');
            $members[$key]=true;
            if(!empty($t['instance'])){self::check(!isset($members['instance:'.$t['instance']]),$name.' · Instanz doppelt');$members['instance:'.$t['instance']]=true;}
            $off=$l['offAfter']??0;$address=$l['wledAddress']??'';
            self::check(is_int($off)&&($off===0||($off>=5&&$off<=3600)),'Automatisch AUS: 0 oder 5–3600 Sekunden');
            self::check(is_string($address)&&($address===''||(!empty($t['wled'])&&IAHSceneFollowup129::privateAddress($address))),$name.' · lokale WLED-IPv4 prüfen');
            self::check(!$off||($m!=='off'&&!$t['protect']&&empty($t['noTimedOff130'])&&!empty($t['instance'])&&!empty($ids['power'])),$name.' · automatisches AUS nur bei ungeschütztem Hue/WLED-Ziel');
            // The address is opt-in and specific to the selected native target.
            // No fallback to a guessed IP or to the MQTT command value.
            if($m==='preset'&&!empty($t['wled'])&&$address===''&&$t['feeds'])$wait=max($wait,15);
            if($off||$m==='preset'&&!empty($t['wled']))$follow[$key]=['target'=>$key,'signature'=>$t['signature'],'name'=>$name,
                'ids'=>$ids,'feeds'=>$t['feeds'],'address'=>$address,'preset'=>$m==='preset'?$l['preset']:null,'offAfter'=>$off];

            self::check(!$auto||!$t['protect']||!in_array($m,['off','preset','effect','hueScene'],true),$name.' · Ausschalt-/Badschutz');
            $v=$l['percent'];self::check(is_int($v)&&$v>=0&&$v<=100,'Helligkeit 0–100');
            $steps=[];
            $transition=$l['transitionMs']??0;
            self::check(is_int($transition)&&$transition>=0&&$transition<=60*1000,'Übergang 0–60000 ms');
            if($transition){
                self::check(!empty($t['transition'])&&$m!=='hueScene','Übergang nicht verfügbar');
                $ids['transition']=$t['transition'];$steps['transition']=$transition;
            }
            if($m==='hueScene')$steps['hueScene']='activate';
            if($m!=='off'){
                foreach($t['feeds'] as $sid=>$cmd)$feeds[$sid]=$cmd;
                $wait=max($wait,$t['wait']??0);
                if(!empty($t['online']))$online[]=$t['online'];
            }
            if(isset($ids['power']))$steps['power']=$m!=='off';
            if(in_array($m,['on','off'],true))self::check(isset($ids['power']),$name.' · Dimmer benötigt Prozentwert');
            if($m==='dim'||($v>0&&in_array($m,['rgb','ct','effect'],true))){
                self::check($v>0&&isset($ids['dim'])&&$t['scale']>0,$name.' · Dimmen nicht verfügbar oder 0 %');
                $steps['dim']=max(1,(int)round($v*$t['scale']/100));
            }
            if($m==='rgb'){
                self::check(preg_match('/^#?[a-f0-9]{6}$/iD',$l['color'])===1,'RGB-Farbe wählen');
                $steps['rgb']=hexdec(ltrim($l['color'],'#'));
            }
            foreach(['ct'=>[153,500],'effect'=>[0,255],'preset'=>[1,250]] as $k=>[$lo,$hi])if($m===$k){
                self::check(is_int($l[$k])&&$l[$k]>=$lo&&$l[$k]<=$hi,'Bereich '.$k);
                $steps[$k]=$l[$k];
            }
            // A native WLED preset owns its complete state. Sending ON first
            // would restore the previous brightness/preset and visibly flash.
            if($m==='preset'&&!empty($t['wled']))unset($steps['power']);
            elseif(!empty($t['instance'])&&empty($t['wled'])&&in_array($m,['dim','rgb','ct'],true)&&isset($steps['power'])){
                unset($steps['power']);$steps['power']=true;
            }
            if(!empty($ids['power']))$touched[]=$ids['power'];
            foreach($steps as $role=>$value){
                $id=$ids[$role]??0;
                self::check($id&&!isset($writes[$id]),$name.' · Funktion fehlt oder Ziel doppelt: '.$role);
                $writes[$id]=$value;$touched[]=$id;
                $checks[$id]=[$name,$role,$role==='power'?($t['status']??$id):($role==='hueScene'?0:$id)];
            }
        }
        if(!empty($s['button']))foreach($checks as $check)self::check($check[2]!==$s['button'],'Taster darf keine Zielrückmeldung sein');
        foreach($feeds as $cmd)self::check(!$cmd||!isset($writes[$cmd]),'Versorgung nicht zusätzlich als Lampe schalten');
        self::check(!isset($members['n41087'])||(!isset($members['n31672'])&&!isset($members['n42353'])),'Küche: Gruppe und Einzellicht überlappen');
        self::check(empty($s['button'])||(!isset($writes[$s['button']])&&!isset($feeds[$s['button']])&&!in_array($s['button'],$feeds,true)),'Taster ist zugleich Ziel');
        $touched=array_values(array_unique($touched));
        self::check(empty($s['button'])||!in_array($s['button'],$touched,true),'Taster ist zugleich Ziel');
        return compact('writes','feeds','names','checks','wait','online','follow','touched');
    }

    static function isPowerTrigger127(array $s):bool
    {
        return ($s['trigger']??'')==='power';
    }

    /** For smart lamps prefer the independent KNX feed. A user can select
     * an explicit boolean input instead. No commands or bus reads here. */
    static function powerGroups128(array $s,array $targets):array
    {
        $groups=[];
        if(!empty($s['powerTrigger']))$groups[]=[(int)$s['powerTrigger']];
        else foreach($s['lamps'] as $l){
            $t=$targets[$l['target']]??[];
            if(!empty($t['feeds']))$groups[]=array_keys($t['feeds']);
            elseif(!empty($t['status'])&&$t['status']!==($t['ids']['power']??0))$groups[]=[$t['status']];
            elseif(!empty($t['instance'])&&!empty($t['ids']['power']))$groups[]=[$t['ids']['power']];
        }
        return $groups;
    }

    static function powerInputs127(array $s,array $targets,callable $read):array
    {
        $groups=self::powerGroups128($s,$targets);
        self::check((bool)$groups,'Keine EIN-Rückmeldung; Einschaltquelle auswählen');
        $token=0;$values=[];
        foreach($groups as $ids){
            $on=true;$last=0;
            foreach($ids as $id){
                $v=$values[$id]??=$read($id);
                self::check(IAHLightingCatalog::initialized($v)&&is_bool($v['value']??null)&&(!$v['value']||($v['changed']??0)>0),'Einschalt-Rückmeldung unbekannt #'.$id);
                $on=$on&&$v['value'];
                $last=max($last,(int)($v['changed']??0));
            }
            // Multiple supplies belonging to one lamp must all be on.
            if($on)$token=max($token,$last);
        }
        return ['powerToken'=>$token,'powerSources'=>$values,'powerGroups'=>$groups];
    }

    static function powerEdge127(?int $previous,int $slot,bool $eligible):array
    {
        return [$previous!==null&&$slot>$previous&&$eligible,max($previous??0,$slot)];
    }

    static function trigger(array $s,array $inputs,int $now):array
    {
        $mode=$inputs['mode'];$dark=isset($inputs['lux'])&&$inputs['lux']<$s['limit'];
        $period=$s['period'];
        $allowed=($period==='any'||$period===$mode)&&(!isset($inputs['lux'])||$dark)&&($inputs['motion']??true);
        return match($s['trigger']){
            'power'=>[(int)($inputs['powerToken']??0),$allowed&&($inputs['powerToken']??0)>0],
            'motion'=>[(int)$inputs['motion'],$allowed&&$inputs['motion']],
            'lux'=>[(int)$dark,$allowed&&$dark],
            'clock'=>[date('Y-m-d H:i',$now),$allowed&&date('H:i',$now)===$s['clock']],
            'interval'=>[intdiv($now,60*$s['minutes']),$allowed],
            'mode'=>[$mode,$allowed&&in_array($mode,['day','night'],true)],
            default=>[0,false]
        };
    }
}
