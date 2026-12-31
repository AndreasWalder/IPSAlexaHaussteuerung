<?php
declare(strict_types=1);
require_once __DIR__.'/LightingMigration106.php';

/** Bounded decision logic; callbacks execute only for separately enabled, verified legacy routes. */
final class IAHLightingRecovery106
{
    private static function known(array $s,int $now): bool
    {
        return IAHLightingCatalog::initialized($s)&&is_bool($s['value']??null)&&(int)($s['updated']??0)>0&&(int)$s['updated']<=$now;
    }
    /** For scene return, require every sensor initialized, a post-lock falling edge,
     * and uninterrupted observation. A constant, stale false cannot release a scene. */
    public static function quiet(array $lock,array $sensors,array $previous,int $now,int $idle,int $maxGap): array
    {
        $p=['tick'=>$now,'since'=>0,'activity'=>0,'fall'=>false,'token'=>0];
        if(!self::known($lock,$now)||!$sensors)return ['state'=>'unknown','memory'=>$p,'reason'=>'Sperre/Bewegung nicht eindeutig'];
        if(!$lock['value'])return ['state'=>'automatic','memory'=>$p,'reason'=>'Automatik bereits aktiv'];
        $token=(int)($lock['changed']??0);if(!$token||$token>$now)return ['state'=>'unknown','memory'=>$p,'reason'=>'Sperrzeit unbekannt'];
        $continuous=($previous['token']??0)===$token&&($previous['since']??0)>0&&($previous['tick']??0)<=$now&&$now-($previous['tick']??0)<=$maxGap;
        $p['token']=$token;$p['since']=$continuous?(int)$previous['since']:$now;
        $p['activity']=max($p['since'],$token,(int)($continuous?($previous['activity']??0):0));
        $p['fall']=$continuous&&!empty($previous['fall']);
        $occupied=false;$fresh=true;
        foreach($sensors as $s){
            if(!self::known($s,$now))return ['state'=>'unknown','memory'=>['tick'=>$now,'since'=>0,'activity'=>0,'fall'=>false,'token'=>0],'reason'=>'Mindestens ein Bewegungsmelder unbestätigt'];
            $changed=(int)($s['changed']??0);if($s['updated']<$token)$fresh=false;
            if($s['value']){$occupied=true;$p['activity']=$now;}
            elseif($changed>$token&&$changed>=$p['since']&&$changed<=$now){$p['fall']=true;$p['activity']=max($p['activity'],$changed);}
        }
        $age=max(0,$now-$p['activity']);
        $ready=!$occupied&&$fresh&&$p['fall']&&$age>=$idle;
        return ['state'=>$ready?'return_candidate':'scene_hold','quietSeconds'=>$age,'idleSeconds'=>$idle,'memory'=>$p,
            'reason'=>$ready?'Alle Melder AUS, Ruhezeit erreicht; Rückkehr möglich':(!$fresh||!$p['fall']?'Warte auf frische Bewegungsmeldungen nach Szenenbeginn':'Bewegung oder Ruhezeit läuft')];
    }
    /** Single front corridor output only. No fallback at process startup or after a later manual command. */
    public static function corridor(array $handover,array $mode,array $status,array $command,array $motions,int $now): array
    {
        $since=(int)($handover['at']??0);
        if(($handover['state']??'')!=='day_light_still_on'||($mode['mode']??'')!=='night'||empty($mode['known'])||!$since)
            return ['state'=>'observe','reason'=>'Kein bestätigter Tag/Nacht-Übergang mit Restlicht'];
        if(!self::known($status,$now)||!$status['value']||!self::known($command,$now)||empty($status['changed'])||($status['changed']??0)>=$since||$command['updated']>=$since)
            return ['state'=>'blocked','reason'=>'Kein eindeutig vom Tag verbliebenes Ganglicht oder neuer Schaltwert'];
        if(!$motions)return ['state'=>'blocked','reason'=>'Bewegung fehlt'];
        foreach($motions as $m)if(!self::known($m,$now)||$m['value']||$m['updated']<$since||$now-(int)($m['changed']??$now)<60)
            return ['state'=>'blocked','reason'=>'Bewegung oder noch kein frischer AUS-Nachweis seit dem Wechsel'];
        return ['state'=>'ready','token'=>$since,'reason'=>'Einzellicht OG Gang verblieb vom Tag; beide Melder melden AUS'];
    }
    public static function corridorCommandValid(int $id): bool
    {
        if(!IAHLightingMigration106::command($id,'1/1/11'))return false;
        $meta=IPS_GetVariable($id);
        return ($meta['VariableAction']??0)===IPS_GetParent($id)&&($meta['VariableCustomAction']??-1)===0;
    }
    public static function kitchenAction(): int
    {
        // Confirm exact known script and unchanged action routes. Any local modification blocks automatic execution.
        $script=42*1000+387;$lockScript=56*1000+817;
        foreach([$script=>'1ffe681bab569a5c78bcf9ca98929fc69928d2ab8e8bc35c79fe19457f4aedd1',$lockScript=>'e8ebb430a3e326b057a625673b45436485976714a0bed4bc1d5af260e2f27423'] as $id=>$hash){
            if(!IPS_ScriptExists($id)||hash('sha256',trim(str_replace("\r\n","\n",IPS_GetScriptContent($id))))!==$hash)return 0;
        }
        $lock=35*1000+189;$mode=23*1000+724;
        if(!IPS_VariableExists($lock)||!IPS_VariableExists($mode)||(IPS_GetVariable($lock)['VariableCustomAction']??0)!==$lockScript||GetValue($lock)!==true||GetValue($mode)!=='Aus')return 0;
        $active=[];
        foreach([41*1000+775,47*1000+751,26*1000+242] as $id){
            if(!IPS_VariableExists($id)||(IPS_GetVariable($id)['VariableType']??-1)!==0||(IPS_GetVariable($id)['VariableCustomAction']??0)!==$script)return 0;
            if(GetValue($id)===true)$active[]=$id;
        }
        return count($active)===1?$active[0]:0;
    }
}
