<?php
declare(strict_types=1);
require_once __DIR__.'/OfficeDim113.php';
require_once __DIR__.'/LightingStatusPublisher.php';
require_once __DIR__.'/LightingMigration103.php';

/** Narrow exception for a legacy GA whose ETS links prove it is display feedback.
 * The user explicitly confirms this topology; never publish to individual dimmer or switching GAs. */
final class IAHOfficeFeedback114
{
    public const SWITCH_ID=38*1000+988;
    public const SWITCH_INSTANCE=25*1000+121;
    public const DIM_INSTANCE=58*1000+799;
    public const SOURCE_IDS=[14*1000+141,47*1000+188,22*1000+717];

    public static function desired(array $switches,array $dims):?array
    {
        if(count($switches)!==3||count($dims)!==3)return null;
        foreach($switches as $s)if(!is_bool($s))return null;
        foreach($dims as $d)if(!is_int($d)||$d<0||$d>100)return null;
        $all=!in_array(false,$switches,true);
        // Keep the installed middle-value convention for unequal nonzero levels.
        // Confirmed OFF wins over a remembered last dim level for a switched-off circuit.
        $dim=$all?IAHOfficeDim113::calculate($dims):0;
        if($dim===null||($all&&$dim===0))return null;
        return ['switch'=>$all,'dim'=>$dim,'mixed'=>count(array_unique($dims))>1];
    }

    /** Validate exact live bindings and that the legacy three events cannot still send. */
    public static function snapshot(array $target,array $status,array $triggers,int $mirror):array
    {
        if($target!==['id'=>self::SWITCH_ID,'ga'=>'1/4/32','instance'=>self::SWITCH_INSTANCE]||
            ($status['quality']??'')!=='derived_feedback'||($status['mode']??'')!=='all_on'||
            ($status['sourceIds']??[])!==self::SOURCE_IDS||isset($triggers[IAHOfficeDim113::COMMAND])||isset($triggers[self::SWITCH_ID]))
            return ['available'=>false,'reason'=>'Büro-Schaltstatus oder ein aktives Zielereignis weicht ab'];
        if(!IAHOfficeDim113::commandValid()||!IPS_VariableExists($mirror)||!IPS_LinkExists(IAHOfficeDim113::LINK)||
            (IPS_GetLink(IAHOfficeDim113::LINK)['TargetID']??0)!==$mirror)
            return ['available'=>false,'reason'=>'Büro-Dimmer-Migration oder Live-GA 1/3/5 fehlt'];
        if(IPS_ObjectExists(IAHOfficeDim113::SCRIPT)){
            if(!IAHOfficeDim113::retired())return ['available'=>false,'reason'=>'Alte Dimmereignisse nicht vollständig deaktiviert'];
        }else foreach(array_keys(IAHOfficeDim113::EVENTS) as $event)if(IPS_ObjectExists($event))
            return ['available'=>false,'reason'=>'Verbliebenes Dimmereignis prüfen'];
        $cfg=json_decode(IPS_GetConfiguration(self::DIM_INSTANCE),true)?:[];
        if((int)($cfg['Dimension']??-1)!==1||!in_array($cfg['Mapping']??'[]',['[]',[],''],true))
            return ['available'=>false,'reason'=>'DPT 5.001 / Mapping von 1/3/5 abweichend'];
        $switch=[];$dims=[];
        foreach([[14*1000+141,'1/4/33',13*1000+73,19*1000+101,'1/3/6'],
                 [47*1000+188,'1/4/34',29*1000+962,11*1000+777,'1/3/7'],
                 [22*1000+717,'1/4/35',33*1000+326,43*1000+108,'1/3/8']] as [$sw,$sga,$di,$instance,$ga]){
            if(!IAHLightingMigration103::checkSource($sw,$sga)||!IAHOfficeDim113::valid($di,$instance,$ga))
                return ['available'=>false,'reason'=>'Einzelrückmeldung nicht mehr eindeutig: '.$sga.' / '.$ga];
            $a=IAHLightingCatalog::value($sw);$b=IAHLightingCatalog::value($di);
            if(!IAHLightingCatalog::initialized($a)||!IAHLightingCatalog::initialized($b))
                return ['available'=>false,'reason'=>'Einzelwerte noch nicht initialisiert'];
            $switch[]=$a['value'];$dims[]=$b['value'];
        }
        $desired=self::desired($switch,$dims);
        if($desired===null||$desired['switch']!==($status['value']??null))return ['available'=>false,'reason'=>'Widersprüchliche Ein-/Dimmerwerte; nur normaler Schaltstatus'];
        return ['available'=>true,'reason'=>'ETS: 1/3/5 ausschließlich MDT 1.1.70 Status Dimmwert; 1/4/32 Status EIN/AUS',
            'switches'=>$switch,'dims'=>$dims,'actualDim'=>GetValue(IAHOfficeDim113::COMMAND),
            'actualSwitch'=>GetValue(self::SWITCH_ID)]+$desired;
    }

    /** One telegram at a time: dim display FIRST, then boolean status.
     * Always re-assert switch status after dim change so display remains consistent.
     * Persistent failures are rate limited even when desired values change. */
    public static function queue(array $desired,array $state,int $now):array
    {
        $key=($desired['switch']?'1':'0').':'.$desired['dim'];
        if(($state['key']??'')!==$key){
            $state['key']=$key;$state['step']='dim';
        }
        $step=$state['step']??'dim';
        if($step==='done')return ['step'=>null,'state'=>$state];
        $last=$state['last'][$step]??[];
        $delay=empty($last)?0:(!empty($last['ok'])?2:30*(2**min(3,max(0,(int)($last['failures']??1)-1))));
        if($now-(int)($last['at']??0)<$delay)return ['step'=>null,'state'=>$state];
        return ['step'=>$step,'state'=>$state];
    }

    /** Fast path: preserve dim-before-switch, but skip a dim telegram already
     * sent for the current desired level. A changed dim still reasserts switch. */
    public static function queueFast(array $desired,array $state,float $now):array
    {
        $key=($desired['switch']?'1':'0').':'.$desired['dim'];
        if(($state['key']??'')!==$key){
            $oldKey=explode(':',(string)($state['key']??''));
            $sameDim=isset($oldKey[1])&&(int)$oldKey[1]===$desired['dim']&&
                in_array($state['step']??'',['switch','done'],true)&&!empty($state['last']['dim']['ok']);
            $state['key']=$key;$state['step']=$sameDim?'switch':'dim';
        }
        $step=$state['step']??'dim';
        if($step==='done')return ['step'=>null,'state'=>$state];
        $last=$state['last'][$step]??[];
        $delay=empty($last)?0:(!empty($last['ok'])?0.25:30*(2**min(3,max(0,(int)($last['failures']??1)-1))));
        if($now-(float)($last['preciseAt']??$last['at']??0)<$delay)return ['step'=>null,'state'=>$state];
        return ['step'=>$step,'state'=>$state];
    }

    public static function started(array $state,string $step,int $now):array
    {
        $previous=$state['last'][$step]??[];
        $state['last'][$step]=['at'=>$now,'ok'=>false,'failures'=>empty($previous['ok'])?min(4,(int)($previous['failures']??0)+1):1];
        return $state;
    }

    public static function completed(array $state,string $step):array
    {
        $state['last'][$step]['ok']=true;$state['last'][$step]['failures']=0;
        $state['step']=$step==='dim'?'switch':'done';
        return $state;
    }

    public static function sendDim(int $value,?callable $action=null):void
    {
        if($value<0||$value>100)throw new RuntimeException('Ungültiger Dimmstatus');
        set_error_handler(static function(int $level,string $message):bool{
            if(str_contains($message,'InstanceInterface is not available')&&class_exists('ILSInterfaceUnavailable',false))throw new ILSInterfaceUnavailable();
            throw new RuntimeException('KNX Dimmstatus: '.$message);
        },E_WARNING|E_USER_WARNING);
        try{
            $action??=static fn(int $instance,int $dim)=>IPS_RequestAction($instance,'Value',$dim);
            if(!$action(self::DIM_INSTANCE,$value))throw new RuntimeException('Dimmstatus nicht akzeptiert');
        }finally{restore_error_handler();}
    }
}
