<?php
declare(strict_types=1);
require_once __DIR__.'/LightingReview107.php';
require_once __DIR__.'/SmartLightingStatus.php';

/** Read-only correlations. A named candidate is not proof of electrical wiring. */
final class IAHLightingReview108
{
    public static function candidates(): array
    {
        return [
            28*1000+100=>[[59*1000+968,'1/4/54','OG Elternzimmer LED Bett Status']],
            57*1000+965=>[[56*1000+341,'1/4/80','OG Stiege LED E Versorgung Status'],[47*1000+242,'1/4/81','OG Stiege LED F Versorgung Status'],[10*1000+24,'1/4/73','OG Steckdose Gang Status'],[37*1000+942,'1/4/59','OG Gang Vitrine Steckdose Status']],
        ];
    }

    /** Owner explicitly confirmed the bedroom relay on 1/1/70 and 1/4/54.
     * Live check guards against recycled object IDs and changes to KNX configuration. */
    public static function bedroomVerified(): bool
    {
        $command=56*1000+533;$status=59*1000+968;$instance=28*1000+100;$native=25*1000+415;
        return IAHLightingMigration106::command($command,'1/1/70')&&
            IPS_GetName(IPS_GetParent($command))==='OG Elternzimmer LED Bett schalten'&&
            IAHLightingMigration103::checkSource($status,'1/4/54','OG Elternzimmer LED Bett Status')&&
            IPS_InstanceExists($instance)&&IPS_GetName($instance)==='WLed Elternzimmer'&&
            strcasecmp((string)(IPS_GetInstance($instance)['ModuleInfo']['ModuleName']??''),'WLED')===0&&
            IPS_VariableExists($native)&&IPS_GetParent($native)===$instance&&(IPS_GetVariable($native)['VariableType']??-1)===0&&
            (IPS_GetObject($native)['ObjectIdent']??'')==='Wled_State';
    }

    /** Existing confirmed switch stays command/status owner; only add WLED topology. */
    public static function bedroomPlan(array $plan):array
    {
        if(!self::bedroomVerified()){$plan['notes'][]='Elternzimmer WLED: Live-Zuordnung 1/1/70 + 1/4/54 abweichend; unverändert.';return $plan;}
        $rows=IAHLightingCatalog::rows($plan['catalog']);$matches=[];
        foreach($rows as $ref=>$row)if(($row['room']??'')==='eltern'&&($row['title']??'')==='Elternzimmer LED Bett'&&($row['group']??'')==='switches'
            &&($row['ids']['command']??0)===56*1000+533&&($row['ids']['status']??0)===59*1000+968)$matches[$ref]=$row;
        if(count($matches)!==1){$plan['notes'][]='Elternzimmer WLED: Katalogeintrag nicht eindeutig.';return $plan;}
        $ref=array_key_first($matches);$row=$matches[$ref];$rule=$row['rule']??[];
        if(!empty($rule['hueConsumers'])||!empty($rule['groupRef'])||!in_array((int)($rule['wledInstance']??0),[0,28*1000+100],true)){
            $plan['notes'][]='Elternzimmer WLED: bestehende Zuordnung widerspricht; unverändert.';return $plan;
        }
        $next=IAHLightingCatalog::setRule($plan['catalog'],$row['path'],['wledInstance'=>28*1000+100,'wledPowerMode'=>'knx']);
        $nextRows=IAHLightingCatalog::rows($next);
        $topology=IAHSmartLightingStatus::wledTopology($nextRows,IAHSmartLightingStatus::selectedWled($nextRows))[$ref]??[];
        if(empty($topology['valid'])||($topology['ids']['status']??0)!==25*1000+415){$plan['notes'][]='Elternzimmer WLED: native Zuordnung nicht eindeutig oder doppelt.';return $plan;}
        if($next!==$plan['catalog']){$plan['catalog']=$next;$plan['changes'][]=$row['title'];}
        $plan['notes'][]='Elternzimmer WLED: bestätigte Versorgung 1/1/70 / 1/4/54; keine zusätzliche Schaltaktion.';
        return $plan;
    }

    /** Only explicit, independently received KNX status objects may confirm a power source. */
    public static function supply(int $id): ?array
    {
        if(!$id||!IPS_VariableExists($id))return null;
        $p=IPS_GetParent($id);
        if(!IPS_InstanceExists($p))return null;
        $c=json_decode((string)IPS_GetConfiguration($p),true)?:[];
        $ga=implode('/',[$c['Address1']??-1,$c['Address2']??-1,$c['Address3']??-1]);
        if(!preg_match('~^1/4/(?:0|[1-9][0-9]{0,2})$~D',$ga)||(int)$c['Address3']>255||
            !IAHLightingMigration103::checkSource($id,$ga)||($c['Mapping']??'[]')!=='[]'&&($c['Mapping']??null)!==[]||
            (IPS_GetObject($id)['ObjectIdent']??'')!=='Value'||!preg_match('/status|rückmeldung/iu',IPS_GetName($p)))return null;
        return ['id'=>$id,'ga'=>$ga,'name'=>IPS_GetName($p)];
    }

    public static function switches(array $confirmed,int $now): array
    {
        $pairs=IAHLightingReview107::pairs($now);$candidates=self::candidates();
        // Both switched supplies were explicitly confirmed in conversation; the actual relay selection is not confirmed.
        foreach($pairs as &$row){
            $instance=$row['instance'];
            $row['logical']='Unbekannt';$row['candidateText']='';
            if(!isset($candidates[$instance]))continue;
            $row['topology']='Geschaltete Versorgung; Zuordnung erforderlich';
            $row['logical']='Unbekannt';$row['options']=[];
            foreach($candidates[$instance] as [$id,$ga,$name])
                if(IAHLightingMigration103::checkSource($id,$ga,$name))$row['options'][]=['id'=>$id,'ga'=>$ga,'name'=>$name];
            $row['candidateText']=implode('; ',array_map(static fn($v)=>$v['name'].' '.$v['ga'].' (#'.$v['id'].')',$row['options']));
            $id=(int)($confirmed[$instance]??0);
            $s=self::supply($id);
            if($instance===28*1000+100&&$id===59*1000+968&&!self::bedroomVerified())$s=null;
            if(!$s){$row['result']=$id?'Gewählte Statusquelle ungültig; keine Zuordnung':'Geschaltete Versorgung bestätigt, KNX-Ausgang noch wählen';continue;}
            if(count(array_filter($confirmed,static fn($v)=>(int)$v===$id))!==1){$row['result']='Doppelte Versorgungsauswahl; gemeinsame Versorgung nicht verifiziert';continue;}
            if($row['nativeAt']<=0){$row['result']='Native WLED-Identität oder Rückmeldung unbestätigt';continue;}
            $read=[IAHLightingCatalog::class,'value'];
            $relay=$read($id);
            $state=IAHSmartLightingStatus::wled(['valid'=>true,'mode'=>'knx','instance'=>$instance,'name'=>$row['name'],'ids'=>['status'=>$row['nativeId']],'statusId'=>$id,'maxAge'=>300],$read,$now);
            $row['relayId']=$id;$row['ga']=$s['ga'];$row['relay']=IAHLightingCatalog::initialized($relay)&&is_bool($relay['value']??null)?($relay['value']?'EIN':'AUS'):'Unbekannt';
            $row['relayAt']=$relay['updated']??0;$row['relayTime']=$row['relayAt']?date('d.m. H:i:s',$row['relayAt']):'Nie';
            $row['logical']=is_bool($state['value'])?($state['value']?'EIN':'AUS'):'Unbekannt';$row['quality']=$state['quality'];$row['result']=$state['reason'];$row['topology']='Bestätigte Statusquelle – keine Schaltfreigabe';
        }unset($row);
        return $pairs;
    }

    /** Candidate group memberships are intentionally not committed by a name match. */
    public static function groupState(array $sources,callable $read): array
    {
        if(count($sources)<2||count(array_unique($sources))!==count($sources))return ['state'=>'Unbekannt','on'=>0,'known'=>0,'total'=>count($sources)];
        $known=0;$on=0;
        foreach($sources as $id){$v=$read($id);if(!IAHLightingCatalog::initialized($v)||!is_bool($v['value']??null))continue;$known++;if($v['value'])$on++;}
        return ['state'=>$known!==count($sources)?'Unbekannt':($on===0?'AUS':($on===$known?'EIN':'Teilweise EIN')),'on'=>$on,'known'=>$known,'total'=>count($sources)];
    }
    public static function groups(array $rows): array
    {
        $byCmd=[];foreach($rows as $r)if(($r['kind']??'')==='light')$byCmd[$r['ids']['command']??0]=$r;
        $sets=[
            [51*1000+727,[55*1000+908,23*1000+215,48*1000+275,56*1000+341,47*1000+242]],
            [42*1000+565,[]],[20*1000+946,[]],[55*1000+752,[]],[34*1000+229,[]],[50*1000+694,[]],[37*1000+634,[]],
        ];
        $out=[];foreach($sets as [$cmd,$candidates]){
            $r=$byCmd[$cmd]??null;if(!$r)continue;
            $rule=$r['rule']??[];$sources=[];
            try{if(($rule['statusMode']??'')==='all_on')$sources=IAHLightingCatalog::statusSourceIds($rule);}catch(Throwable $e){}
            // Existing explicitly configured, independent sources only. Estimates are never group feedback.
            if($sources&&in_array($cmd,$sources,true))$sources=[];
            $valid=$sources&&count(array_filter($sources,static fn($id)=>self::supply($id)!==null))===count($sources);
            $out[]=['title'=>$r['title'],'command'=>$cmd,'sources'=>implode(', ',$sources),'candidates'=>implode(', ',$candidates),'state'=>$valid?self::groupState($sources,[IAHLightingCatalog::class,'value'])['state']:'Unbekannt',
                'result'=>$valid?'Berechnet aus bestätigten Einzelrückmeldungen':'Mitgliedschaft nicht vollständig nachgewiesen; keine falsche Gesamtanzeige'];
        }
        return $out;
    }

    /** Static references and active events are clues, not authorization to delete. */
    public static function legacyDependencies(): array
    {
        $targets=[33*1000+564,12*1000+398,43*1000+150,44*1000+677,47*1000+227];
        $found=[];foreach($targets as $id)$found[$id]=['id'=>$id,'name'=>IPS_ObjectExists($id)?IPS_GetName($id):'Fehlt','scriptRefs'=>[],'links'=>[],'events'=>[]];
        foreach(IPS_GetScriptList() as $id){
            if((IPS_GetScript($id)['ScriptType']??-1)!==0)continue;
            $source=(string)IPS_GetScriptContent($id);
            foreach($targets as $target)if($id!==$target&&preg_match('/(?<![0-9])'.preg_quote((string)$target,'/').'(?![0-9])/D',$source))$found[$target]['scriptRefs'][]=$id;
        }
        foreach(IPS_GetLinkList() as $id){$target=(int)(IPS_GetLink($id)['TargetID']??0);if(isset($found[$target]))$found[$target]['links'][]=$id;}
        foreach(IPS_GetEventList() as $id){$e=IPS_GetEvent($id);foreach(array_unique([IPS_GetParent($id),(int)($e['TriggerVariableID']??0)]) as $target)if(isset($found[$target]))$found[$target]['events'][]=['id'=>$id,'active'=>$e['EventActive']??false];}
        return array_values($found);
    }
}
