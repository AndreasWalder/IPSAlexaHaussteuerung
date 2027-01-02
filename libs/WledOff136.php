<?php
declare(strict_types=1);
require_once __DIR__.'/SmartOff117.php';

/** Bounded observation of the native variable, not a physical acknowledgement.
 * No device writes, no retry and no wait after the KNX supply has gone OFF. */
final class IAHWledOff136
{
    public const MAX_MS=500;
    public static function powered(array $rule,array $covered,callable $read,int $now):bool
    {
        if(empty($rule['preOff136'])||$rule['module']!=='WLED'||!$covered)return false;
        foreach($rule['sources'] as $id=>$ga){
            $v=$read($id);
            if(in_array($id,$covered,true)&&IAHSmartOff117::known($v,$now)&&$v['value']===true)return true;
        }
        return false;
    }

    public static function wait(int $limit,array $before,int $requestedAt,callable $read,callable $stillPowered,?callable $clock=null,?callable $sleep=null):array
    {
        $limit=max(0,min(self::MAX_MS,$limit));
        $clock??=static fn()=>hrtime(true)/(1000*1000);
        $sleep??=static fn(int $ms)=>IPS_Sleep($ms);
        $start=$clock();$after=$before;$result='Wartezeit deaktiviert';
        if($limit>0){
            $result='Keine neue native AUS-Rückmeldung';
            for($i=0;$i<=ceil($limit/25);$i++){
                if(!$stillPowered()){$result='Versorgung bereits AUS / unbekannt';break;}
                $after=$read();
                if(($before['value']??null)===true&&IAHSmartOff117::known($after,time())&&$after['value']===false&&
                    $after['updated']>=max($requestedAt,(int)($before['updated']??0))&&
                    ($after['changed']??0)>=max($requestedAt,(int)($before['changed']??0))){
                    $result='Neue native AUS-Rückmeldung beobachtet';break;
                }
                $remaining=(int)floor($limit-($clock()-$start));
                if($remaining<=0||$i>=ceil($limit/25))break;
                $sleep(min(25,$remaining));
            }
        }
        return ['result'=>$result,'waitMs'=>(int)round(max(0,$clock()-$start)),'nativeAfter'=>$after];
    }
}
