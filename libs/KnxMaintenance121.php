<?php
declare(strict_types=1);
require_once __DIR__.'/TimeSync116.php';

/** Exact-source, explicit installation. Never executes legacy scripts; never changes wind/safety. */
final class IAHKnxMaintenance121
{
    private const TEMP=46420;
    private const TIME=21549;
    private const TEMP_OLD='6a6f75067095392eed4968d75b8dc69fd79afbaf9f3b6fd8b86877f515343d45';
    public static function temperatureSource():string
    {
        return <<<'SOURCE'
<?php
declare(strict_types=1);
// IAH Build 121: display only. Preserve every changed formatted value and shared text behavior.
$id=51*1000+356;
$desired=GetValueFormatted(44*1000+302);
$updated=(int)(IPS_GetVariable($id)['VariableUpdated']??0);
$now=time();
if($updated>=IPS_GetKernelStartTime()&&$updated<=$now&&$now-$updated<900&&GetValue($id)===$desired)return;
set_error_handler(static function($severity,$message){throw new RuntimeException($message);},E_WARNING);
try{
    if(RequestAction($id,$desired)===false)throw new RuntimeException('RequestAction abgelehnt');
}catch(Throwable $e){
    trigger_error('Skript #46420 GA 5/1/1: '.$e->getMessage(),E_USER_WARNING);
}finally{restore_error_handler();}
SOURCE;
    }
    public static function timeSource():string
    {
        return <<<'SOURCE'
<?php
declare(strict_types=1);
// IAH Build 121: retain clock cadence and distinct additional destinations. No instant retries.
$now=time();$minute=(int)date('i',$now);
// Each failed route is explicitly identified; another route is not skipped because of it.
$send=static function(string $ga,callable $call):void{
    set_error_handler(static function($severity,$message){throw new RuntimeException($message);},E_WARNING);
    try{
        if($call()===false)throw new RuntimeException('Schaltaufruf abgelehnt');
    }catch(Throwable $e){
        trigger_error('Skript #21549 GA '.$ga.': '.$e->getMessage(),E_USER_WARNING);
    }finally{restore_error_handler();}
};
$send('5/0/1',static fn()=>EIB_Time(47*1000+73,date('His',$now)));
if($minute%5===3)$send('5/6/0',static fn()=>RequestAction(51*1000+497,$now));
if($minute===1)$send('5/6/0',static fn()=>RequestAction(23*1000+948,(int)date('N',$now)));
$id=50*1000+390;
if($minute%5===2&&IPS_VariableExists($id)){
    $updated=(int)(IPS_GetVariable($id)['VariableUpdated']??0);
    if($updated<IPS_GetKernelStartTime()||date('Y-m-d',$updated)!==date('Y-m-d',$now)||
        date('Y-m-d',(int)GetValue($id))!==date('Y-m-d',$now))
        $send('5/6/1',static fn()=>RequestAction($id,$now));
}
SOURCE;
    }
    private static function fp(string $s):string{return IAHLegacyLightingPatch108::fingerprint($s);}
    private static function expected(int $id,string $raw):bool
    {
        $hash=self::fp($raw);
        return $id===self::TEMP?$hash===self::TEMP_OLD:
            ($hash===self::fp(IAHTimeSync116::replacement())||IAHTimeSync116::status()==='Optimierung verfügbar');
    }
    private static function validTemp():bool
    {
        if(!IPS_ScriptExists(self::TEMP)||IPS_GetParent(self::TEMP)!==44302||!IPS_EventExists(47440)||IPS_GetParent(47440)!==self::TEMP)return false;
        $event=IPS_GetEvent(47440);
        if(empty($event['EventActive'])||($event['EventType']??-1)!==0||($event['TriggerType']??-1)!==1||
            (int)($event['TriggerVariableID']??0)!==44302||strcasecmp((string)($event['EventActionID']??''),'{7938A5A2-0981-5FE0-BE6C-8AA610D654EB}')!==0||!empty($event['EventActionParameters']))return false;
        foreach([44302=>[44213,2],51356=>[16497,3]] as $id=>[$parent,$type]){
            if(!IPS_VariableExists($id)||IPS_GetParent($id)!==$parent||!IPS_InstanceExists($parent)||(IPS_GetObject($id)['ObjectIdent']??'')!=='Value')return false;
            $v=IPS_GetVariable($id);if((int)($v['VariableType']??-1)!==$type)return false;
            if($id===51356&&((int)($v['VariableAction']??0)!==$parent||!empty($v['VariableCustomAction'])))return false;
        }
        $i=IPS_GetInstance(16497);$source=IPS_GetInstance(44213);
        $c=json_decode(IPS_GetConfiguration(16497),true)?:[];$sc=json_decode(IPS_GetConfiguration(44213),true)?:[];
        return strcasecmp((string)($i['ModuleInfo']['ModuleID']??''),'{2146FF76-FAE6-46B6-9630-73E5F3FAE190}')===0
            &&!empty($c['CapabilityWrite'])&&implode('/',[$c['Address1']??0,$c['Address2']??0,$c['Address3']??0])==='5/1/1'
            &&strcasecmp((string)($source['ModuleInfo']['ModuleID']??''),'{D62B95D3-0C5E-406E-B1D9-8D102E50F64B}')===0
            &&implode('/',[$sc['GroupAddress1']??0,$sc['GroupAddress2']??0,$sc['GroupAddress3']??0])==='3/1/14';
    }
    private static function source(int $id):string{return $id===self::TEMP?self::temperatureSource():self::timeSource();}
    private static function valid(int $id):bool{return $id===self::TEMP?self::validTemp():IAHTimeSync116::valid();}
    public static function status(int $id):array
    {
        $r=['id'=>$id,'name'=>$id===self::TEMP?'Temperatur Glastaster':'KNX Uhrzeit/Datum'];
        try{
            if(!IPS_ScriptExists($id))return $r+['state'=>'fehlt'];
            $raw=IPS_GetScriptContent($id);
            if(self::fp($raw)===self::fp(self::source($id)))return $r+['state'=>'Build 121 installiert'];
            if(!self::expected($id,$raw))return $r+['state'=>'Quellstand abweichend – unverändert'];
            return $r+['state'=>self::valid($id)?'Bereit':'Zuordnung/Ereignis abweichend – unverändert'];
        }catch(Throwable $e){return $r+['state'=>'Prüfung nicht verfügbar'];}
    }
    public static function statuses():array{return [self::status(self::TEMP),self::status(self::TIME),
        ['id'=>41184,'name'=>'Windgeschwindigkeit / Schutzfunktion','state'=>'Geschützt – keine Änderung']];}
    public static function install():string
    {
        if(!IPS_SemaphoreEnter('IAHLegacyLight112',0))return 'Wartung läuft bereits.';
        $results=[];
        try{
            foreach([self::TEMP,self::TIME] as $id){
                try{
                    $status=self::status($id);if($status['state']!=='Bereit'){$results[]='#'.$id.' '.$status['state'];continue;}
                    $raw=IPS_GetScriptContent($id);if(!self::expected($id,$raw))throw new RuntimeException('Quellstand geändert');
                    $dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'IAHLegacyBackups';
                    if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Backupordner nicht verfügbar');
                    $path=$dir.DIRECTORY_SEPARATOR.$id.'-'.self::fp($raw).'.php.bak';
                    if(!is_file($path)&&file_put_contents($path,$raw,LOCK_EX)!==strlen($raw))throw new RuntimeException('Backup fehlgeschlagen');
                    if(file_get_contents($path)!==$raw||IPS_GetScriptContent($id)!==$raw||!self::valid($id))throw new RuntimeException('Quelle, Backup oder Zuordnung geändert');
                    $next=IAHSymconScriptSource::normalize(self::source($id));
                    if(self::fp($next)!==self::fp(self::source($id)))throw new RuntimeException('Normalisierung geändert');
                    try{
                        if(IPS_SetScriptContent($id,$next)===false||self::fp(IPS_GetScriptContent($id))!==self::fp($next))throw new RuntimeException('Schreibprüfung fehlgeschlagen');
                    }catch(Throwable $e){
                        if(IPS_GetScriptContent($id)===$next)IPS_SetScriptContent($id,$raw);
                        throw $e;
                    }
                    $results[]='#'.$id.' installiert; Original gesichert';
                }catch(Throwable $e){$results[]='#'.$id.': '.$e->getMessage();}
            }
        }finally{IPS_SemaphoreLeave('IAHLegacyLight112');}
        return implode(' | ',$results).'. Wind unverändert. Keine Skriptausführung und keine Geräteaktion.';
    }
}
