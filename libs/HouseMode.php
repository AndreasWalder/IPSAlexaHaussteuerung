<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';

/** One central house mode, only complementary, initialized values are authoritative. */
final class IAHHouseMode
{
    public const MODULE='{94A75C96-A3C9-4FC9-93F8-99A407B7E6DE}';
    public const NIGHT_ID=18*1000+303;
    public const DAY_ID=45*1000+510;
    public static function observe(array $night,array $day): array
    {
        $ready=IAHLightingCatalog::initialized($night)&&IAHLightingCatalog::initialized($day)
            &&is_bool($night['value']??null)&&is_bool($day['value']??null);
        $known=$ready&&$night['value']!==$day['value'];
        return ['mode'=>$known?($night['value']?'night':'day'):'unknown','known'=>$known,
            'reason'=>!$ready?'Rückmeldung fehlt oder wurde nie aktualisiert':($known?'Komplementäre KNX-Werte':'KNX-Werte widersprüchlich'),
            'night'=>$night,'day'=>$day,'source'=>'central_knx'];
    }

    /** Deactivate old flag first. Never send redundant telegrams; no rollback on partial failure. */
    public static function plan(string $mode,int $nightId,int $dayId,array $night,array $day): array
    {
        if(!in_array($mode,['day','night'],true)||$nightId<=0||$dayId<=0||$nightId===$dayId)
            throw new RuntimeException('Ungültige Tag/Nacht-Zuordnung.');
        $order=$mode==='night'?[[$dayId,false,$day],[$nightId,true,$night]]:[[$nightId,false,$night],[$dayId,true,$day]];
        $out=[];
        foreach($order as [$id,$target,$state])
            if(!IAHLightingCatalog::initialized($state)||($state['value']??null)!==$target)$out[]=['id'=>$id,'value'=>$target];
        return $out;
    }

    /** An explicit request always addresses both outputs, with the old flag off first. */
    public static function pairPlan(string $mode,int $nightId,int $dayId): array
    {
        return self::plan($mode,$nightId,$dayId,[],[]);
    }

    /** Cross-instance reads are not safe during kernel initialization / shutdown. */
    public static function kernelReady(): bool
    {
        return !function_exists('IPS_GetKernelRunlevel')||IPS_GetKernelRunlevel()===(defined('KR_READY')?KR_READY:10103);
    }

    /** Read an initialized instance only. Handle the race between status check and interface lookup
     * locally: a warning is an unavailable interface, never usable configuration. */
    public static function readReadyConfiguration(int $id): ?string
    {
        if($id<=0||!self::kernelReady()||!function_exists('IPS_GetInstance')||!function_exists('IPS_GetConfiguration'))return null;
        $warned=false;
        set_error_handler(static function(int $severity,string $message)use(&$warned):bool{
            $warned=true;return true;
        },E_WARNING|E_USER_WARNING);
        try{
            $instance=IPS_GetInstance($id);
            if($warned||($instance['InstanceStatus']??0)!==(defined('IS_ACTIVE')?IS_ACTIVE:102))return null;
            $raw=IPS_GetConfiguration($id);
            return !$warned&&is_string($raw)&&$raw!==''?$raw:null;
        }catch(Throwable $e){return null;}
        finally{restore_error_handler();}
    }

    /** Missing module preserves legacy clock only after initialization. An unavailable or invalid
     * central module never falls back to guessed time. */
    public static function current(): ?array
    {
        if(!function_exists('IPS_GetInstanceListByModuleID'))return null;
        if(!self::kernelReady())return ['mode'=>'unknown','known'=>false,'reason'=>'Symcon-Kernel noch nicht bereit','source'=>'central_knx'];
        $instances=IPS_GetInstanceListByModuleID(self::MODULE);
        if(!$instances)return null;
        if(count($instances)!==1)return ['mode'=>'unknown','known'=>false,'reason'=>'Mehrere Hausbetriebsart-Instanzen','source'=>'central_knx'];
        $id=(int)$instances[0];
        try{
            $raw=self::readReadyConfiguration($id);
            if($raw===null)return ['mode'=>'unknown','known'=>false,'reason'=>'Hausbetriebsart-Schnittstelle noch nicht verfügbar','source'=>'central_knx','instance'=>$id];
            $cfg=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
            $n=(int)($cfg['NightVariableID']??0);$d=(int)($cfg['DayVariableID']??0);
            if(empty($cfg['Active'])||!$n||!$d||$n===$d)
                return ['mode'=>'unknown','known'=>false,'reason'=>'Hausbetriebsart deaktiviert oder ungültig','source'=>'central_knx','instance'=>$id];
            $r=self::observe(IAHLightingCatalog::value($n),IAHLightingCatalog::value($d))+['instance'=>$id,'nightId'=>$n,'dayId'=>$d];
            $reportId=@IPS_GetObjectIDByIdent('Report',$id);
            $report=$reportId?json_decode((string)GetValue($reportId),true):null;
            if(!is_array($report)||empty($report['known'])||($report['mode']??null)!==$r['mode']||
                ($report['ids']??[])!==[$n,$d]||time()-(int)($report['at']??0)>30||($report['at']??0)>time()+5){
                $r['mode']='unknown';$r['known']=false;$r['reason']='Zentrale Rückmeldung noch nicht stabil/aktuell';
            }
            return $r;
        }catch(Throwable $e){return ['mode'=>'unknown','known'=>false,'reason'=>'Hausbetriebsart nicht lesbar','source'=>'central_knx','instance'=>$id];}
    }

    /** Explicit rules: no expression evaluation, only JSON scalars matched to variable type. */
    public static function typedValue(string $raw,int $type): mixed
    {
        $v=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        $valid=match($type){0=>is_bool($v),1=>is_int($v),2=>(is_int($v)||is_float($v))&&is_finite((float)$v),3=>is_string($v)&&strlen($v)<=1024,default=>false};
        if(!$valid)throw new RuntimeException('JSON-Wert passt nicht zum Variablentyp.');
        return $type===2?(float)$v:$v;
    }

    /** Stable observed change, never execute a rule on first start or while flags disagree. */
    public static function transition(string $previous,array $mode): ?string
    {
        if(empty($mode['known'])||!in_array($previous,['day','night'],true)||$previous===$mode['mode'])return null;
        return in_array($mode['mode'],['day','night'],true)?$mode['mode']:null;
    }
}
