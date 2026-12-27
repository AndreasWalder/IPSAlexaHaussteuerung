<?php
declare(strict_types=1);
require_once __DIR__.'/MusicPlex.php';

/** Single configuration schema. The old instance remains a fall-back until the one-time transfer. */
final class IAHMusicSettings
{
    public const MODULE = '{EF5CC847-2851-409C-ACB1-BADBDA672C00}';
    public const DEFAULTS = [
        'OwnAudioEnabled'=>false,'OwnAudioQueueEnabled'=>true,'OwnAudioAllowedHost'=>'',
        'OwnAudioTestAlias'=>'test','OwnAudioStreams'=>'[]','OwnAudioNavEnabled'=>false,
        'OwnAudioNavServer'=>'','OwnAudioNavUser'=>'','OwnAudioNavPassword'=>'','OwnAudioNavSigningKey'=>'',
        'OwnAudioEchoTestEnabled'=>false,'OwnAudioTestEchoId'=>0,'OwnAudioTestInvocation'=>'haussteuerung',
    ] + IAHMusicPlex::DEFAULTS;
    public static function typed(string $name,$value)
    {
        $default=self::DEFAULTS[$name];
        if (is_bool($default)) return is_bool($value)?$value:in_array($value,[1,'1','true'],true);
        return is_int($default)?(int)$value:(string)$value;
    }
    /** 0 = legacy, -1 = multiple active owners (fail closed). */
    public static function owner(int $source): int
    {
        if ($source<=0 || !function_exists('IPS_GetInstanceListByModuleID') || !function_exists('IPS_GetProperty')) return 0;
        $matches=[];
        try {
            foreach (IPS_GetInstanceListByModuleID(self::MODULE) as $id) {
                $id=(int)$id;
                if ((int)IPS_GetProperty($id,'HaussteuerungID')!==$source) continue;
                if ((int)IPS_GetProperty($id,'MusicSettingsSourceID')===$source
                    && in_array(IPS_GetProperty($id,'MusicSettingsOwn'),[true,1,'1','true'],true)) $matches[]=$id;
            }
        } catch(Throwable $ignored) { return -1; }
        return count($matches)>1?-1:($matches[0]??0);
    }
    public static function legacy(int $id): array
    {
        $p=[];
        foreach (self::DEFAULTS as $name=>$default) {
            try {$p[$name]=self::typed($name,IPS_GetProperty($id,$name));}
            catch(Throwable $e) {if (!array_key_exists($name,IAHMusicPlex::DEFAULTS)) throw $e; $p[$name]=$default;}
        }
        return $p;
    }
}
