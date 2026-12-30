<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';

/** Passive handover/scene recovery diagnostics. No hardware commands, including no scene or BWM writes. */
final class IAHLightingTransition
{
    private static function boolean(array $s,int $now): bool
    {
        return IAHLightingCatalog::initialized($s)&&is_bool($s['value']??null)&&($s['updated']??0)>0&&$s['updated']<=$now;
    }

    /** Keep transition evidence even through briefly non-complementary house mode flags.
     * Do not interpret startup in night mode as a day→night transition. */
    public static function handover(array $mode,array $lights,array $previous,int $now,int $grace): array
    {
        $p=$previous;
        $known=!empty($mode['known'])&&in_array($mode['mode']??'', ['day','night'],true);
        if(!$known)return ['state'=>'unknown','memory'=>$p,'reason'=>'Hausmodus nicht eindeutig','lights'=>$lights];
        if(($p['lastMode']??'')==='day'&&$mode['mode']==='night'){$p['since']=$now;$p['cleared']=false;}
        if($mode['mode']==='day'){$p['since']=0;$p['cleared']=false;}
        $p['lastMode']=$mode['mode'];
        $on=[];$unknown=[];foreach($lights as $name=>$v){
            if(!self::boolean($v,$now))$unknown[]=$name;
            elseif($v['value'])$on[]=$name;
        }
        $since=(int)($p['since']??0);
        if($since&&$mode['mode']==='night'&&!$on&&!$unknown)$p['cleared']=true;
        $state=$mode['mode']!=='night'||!$since||!empty($p['cleared'])?'observe':($unknown?'feedback_missing':($now-$since<$grace?'waiting':'day_light_still_on'));
        return ['state'=>$state,'at'=>$since,'lights'=>$lights,'on'=>$on,'unknown'=>$unknown,'memory'=>$p,
            'reason'=>match($state){'day_light_still_on'=>'Taglicht nach Sperren noch EIN; Ausschalttelegramm am Melder prüfen. Kein Gruppen-AUS.','feedback_missing'=>'Einzelrückmeldung nicht initialisiert','waiting'=>'Nachlauf beim Wechsel abwarten',default=>'Kein offener beobachteter Tag/Nacht-Übergang'}];
    }

    /** Every motion update (even a short pulse missed by polling) postpones the preview.
     * No inference of actual absence from a stale sensor: always only a candidate, even after timeout. */
    public static function scene(array $lock,array $motion,array $previous,int $now,int $idle,int $maxGap): array
    {
        $p=['tick'=>$now,'since'=>0,'lastActivity'=>0];
        if(!self::boolean($lock,$now)||!self::boolean($motion,$now))
            return ['state'=>'unknown','reason'=>'Sperrwunsch oder Bewegungsmeldung nicht initialisiert','memory'=>$p];
        if(!$lock['value'])return ['state'=>'automatic','reason'=>'Keine manuelle Sperre','memory'=>$p];
        $continuous=($previous['since']??0)>0&&($previous['tick']??0)<=$now&&$now-($previous['tick']??0)<=$maxGap;
        $p['since']=$continuous?(int)$previous['since']:$now;
        $p['lastActivity']=max($p['since'],(int)($continuous?($previous['lastActivity']??0):0),(int)$motion['updated'],(int)($lock['changed']??0));
        if($motion['value'])$p['lastActivity']=$now;
        $elapsed=max(0,$now-$p['lastActivity']);
        $candidate=!$motion['value']&&$elapsed>=$idle;
        return ['state'=>$candidate?'return_candidate':'scene_hold','quietSeconds'=>$elapsed,'idleSeconds'=>$idle,
            'reason'=>$candidate?'Rückkehr zur Automatik prüfen; fehlende Bewegung ist kein Anwesenheitsbeweis. Kein Licht-AUS und keine Freigabe gesendet.':'Manuelle Sperre aktiv; jede Bewegung verlängert den Beobachtungszeitraum.',
            'memory'=>$p];
    }
}
