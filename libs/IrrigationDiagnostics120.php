<?php
declare(strict_types=1);
require_once __DIR__.'/IrrigationSeason120.php';

final class IAHIrrigationDiagnostics120
{
    private const ROLES=['zoneActuator','pumpActuator','zoneStatus','pumpStatus','zoneManual','pumpManual','automatic','winterMode'];
    public static function sources(array $catalog):array
    {
        return array_filter((array)($catalog['dataSources']??[]),static fn($s)=>is_array($s)&&($s['provider']??'')==='ObjectTreeIrrigation');
    }
    private static function valid(array $p):bool
    {
        $id=(int)($p['id']??0);
        if(!$id||!IPS_VariableExists($id))return false;
        try{
            $o=IPS_GetObject($id);$v=IPS_GetVariable($id);
            return (int)($o['ParentID']??0)===(int)($p['parent']??-1)
                &&($o['ObjectIdent']??'')===($p['ident']??null)&&(int)$v['VariableType']===(int)($p['type']??-1);
        }catch(Throwable $e){return false;}
    }
    public static function ids(array $catalog):array
    {
        $ids=[];
        foreach(self::sources($catalog) as $s)foreach($s['points']??[] as $p)
            if(is_array($p)&&in_array($p['role']??'',self::ROLES,true)&&self::valid($p))$ids[]=(int)$p['id'];
        return array_values(array_unique($ids));
    }
    private static function timer(int $id):array
    {
        try{
            if(!IPS_InstanceExists($id))return ['state'=>'missing'];
            $i=IPS_GetInstance($id);
            if(strcasecmp((string)($i['ModuleInfo']['ModuleID']??''),IAHIrrigationSeason120::CONTROLLER)!==0)return ['state'=>'wrong_module'];
            if((int)($i['InstanceStatus']??0)!==102)return ['state'=>'inactive','status'=>$i['InstanceStatus']??0];
            if(!function_exists('Bewaesserung_TimerDiagnostic'))return ['state'=>'diagnostic_unavailable'];
            // This API only reads the module's timer intervals and buffers.
            set_error_handler(static function($severity,$message){throw new RuntimeException($message);},E_WARNING);
            try{$diag=Bewaesserung_TimerDiagnostic($id);}finally{restore_error_handler();}
            return ['state'=>'read','text'=>(string)$diag,'locked'=>IAHIrrigationSeason120::locked($id)];
        }catch(Throwable $e){return ['state'=>'unavailable','error'=>$e->getMessage()];}
    }
    public static function collect(array $catalog,array $protocols,array $state,array $samples,int $now,bool $gap):array
    {
        $out=['deviceActions'=>0,'systems'=>[],'rows'=>[],'findings'=>[],'ga'=>[],'traffic'=>[]];
        $proto=array_column($protocols['instances']??[],null,'id');
        $dt=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Vienna'));
        $issue=static function($id,$note)use(&$out){$out['findings'][]=['kind'=>'review','code'=>'irrigation120','id'=>$id,'note'=>$note];};
        $keys=[];
        foreach(self::sources($catalog) as $key=>$s){
            $mode=IAHIrrigationSeason120::mode($s,$dt);
            $system=['title'=>$s['title']??$key,'calendarWinter'=>$mode['winter'],'winter'=>$mode['winter'],'controllers'=>[],'legacy'=>[]];
            foreach($s['controllers']??[] as $id){
                $id=(int)$id;$timer=self::timer($id);$system['controllers'][$id]=$timer;
                if(($timer['locked']??null)===true)$system['winter']=true;
                if($timer['state']==='read'){
                    $cfg=json_decode(IPS_GetConfiguration($id),true)?:[];
                    foreach(($s['actuators'][$id]??[]) as $ident=>$actor)
                        if((int)($cfg[$ident]??0)!==(int)$actor)$issue((int)$actor,'Bewässerung: Aktorzuordnung '.$ident.' stimmt nicht mit Modul überein.');
                }
                if($timer['state']!=='read')$issue($id,'Bewässerung: Timerdiagnose '.$timer['state']);
                elseif(preg_match('/Fehler|veraltet|gestoppt/i',$timer['text']))$issue($id,'Bewässerung: '.$timer['text']);
            }
            if(IAHIrrigationSeason120::target($s)&&array_replace($s,IAHIrrigationSeason120::FIELDS)!==$s)
                $issue((int)$s['sourceRootId'],'RoomsCatalog-Saison prüfen/synchronisieren.');
            // Check only known former timer and catalog-listed scripts/events. No deletion.
            $legacy=array_unique(array_merge(array_map('intval',array_keys((array)($s['scripts']??[]))),array_map('intval',array_keys((array)($s['events']??[]))),IAHIrrigationSeason120::target($s)?[14770,26621]:[]));
            foreach($legacy as $id){
                if(!IPS_ObjectExists($id))continue;
                $o=IPS_GetObject($id);$active=null;$children=[];
                if((int)$o['ObjectType']===4&&function_exists('IPS_GetEvent'))$active=(bool)(IPS_GetEvent($id)['EventActive']??false);
                if((int)$o['ObjectType']===3)foreach(IPS_GetChildrenIDs($id) as $child)
                    if(IPS_EventExists($child)&&!empty(IPS_GetEvent($child)['EventActive']))$children[]=$child;
                $system['legacy'][]=['id'=>$id,'name'=>$o['ObjectName']??'','active'=>$active,'activeChildEvents'=>$children];
                if($active||$children)$issue($id,'Bewässerung: aktives externes Ereignis/Altskript prüfen, nicht automatisch löschen.');
            }
            foreach($s['points']??[] as $p){
                if(!is_array($p)||!in_array($p['role']??'',self::ROLES,true))continue;
                $id=(int)$p['id'];$role=$p['role'];$valid=self::valid($p);
                $v=$valid?IAHLightingCatalog::value($id):[];
                $value=($v['available']??false)&&($v['updated']??0)>0&&is_bool($v['value']??null)?$v['value']:null;
                $g=$valid?($proto[$id]['ga']??[]):[];
                foreach($g as $ga){$keys['knx:'.$ga]=true;$out['ga'][$ga]=true;}
                $lastOn=null;$lastOff=null;$previous=null;$start=null;$duration=null;
                if(in_array($role,['zoneStatus','pumpStatus'],true)){
                    $events=array_values(array_filter($samples['variable']??[],static fn($e)=>(int)($e['id']??0)===$id&&is_bool($e['value']??null)));
                    usort($events,static fn($a,$b)=>$a['time']<=>$b['time']);
                    foreach($events as $e){
                        if($previous===false&&$e['value']===true){$start=$lastOn=(int)$e['time'];}
                        if($previous===true&&$e['value']===false){$lastOff=(int)$e['time'];if($start!==null)$duration=$lastOff-$start;$start=null;}
                        $previous=$e['value'];
                    }
                }
                $note=!$valid?'Zuordnung fehlt/geändert':($value===null?'Wert unbekannt':(str_ends_with($role,'Actuator')?'KNX-Schaltwert; kein physischer Rückmeldenachweis':'Lokaler Modulwert'));
                if($system['winter']&&$value===true&&!in_array($role,['winterMode'],true)){$note.=' – EIN trotz Wintersperre';$issue($id,$note);}
                if(!$valid)$issue($id,'Bewässerung: '.$note);
                $out['rows'][]=['id'=>$id,'system'=>$key,'device'=>$p['label']??$role,'role'=>$role,'zone'=>(int)($p['zone']??0),'ga'=>implode(', ',$g),'state'=>$value===null?'Unbekannt':($value?'EIN':'AUS'),'note'=>$note,'lastOn'=>$lastOn,'lastOff'=>$lastOff,'durationSeconds'=>$duration];
            }
            $out['systems'][$key]=$system;
        }
        $out['ga']=array_keys($out['ga']);
        $out['traffic']=IAHDiagnosticJournal::statistics($state,$now,$keys);
        $out['traffic']['loggerGap']=$gap;
        $out['traffic']['note']='Erfasste Journalzeilen der zugeordneten Bewässerungs-GAs; keine vollständige Busstatistik. Seit Scope-Wechsel neu gezählt.';
        $out['traffic']['recentPatterns']=IAHHomeDiagnosticsCore::recurringTelegrams(array_values(array_filter($samples['knx']??[],static fn($e)=>isset($keys['knx:'.($e['ga']??'')]))));
        return $out;
    }
}
