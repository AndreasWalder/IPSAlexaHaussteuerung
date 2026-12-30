<?php
declare(strict_types=1);

final class IAHBlindActionPatch
{
    /** No replacement of user code outside the exact marker pair. */
    public static function apply(string $current,string $template):string
    {
        $begin='        // IAH_CENTRAL_BLIND_VOICE_BEGIN';
        $end='        // IAH_CENTRAL_BLIND_VOICE_END';
        $anchor='        // Build safe, exact-match candidates from the spoken transcript';
        $extract=static function(string $source)use($begin,$end):array{
            if(substr_count($source,$begin)!==1||substr_count($source,$end)!==1)return [];
            $from=strpos($source,$begin);$to=strpos($source,$end);
            if($to<=$from)return [];
            return [$from,$to+strlen($end)-$from];
        };
        $source=$extract($template);
        if(!$source)throw new RuntimeException('Sprachvorlage unvollständig.');
        $block=substr($template,$source[0],$source[1]);
        $old=$extract($current);
        if($old)return substr_replace($current,$block,$old[0],$old[1]);
        if(str_contains($current,$begin)||str_contains($current,$end)||substr_count($current,$anchor)!==1)
            throw new RuntimeException('Action-Marker fehlen oder sind mehrdeutig.');
        // Verify all prerequisites are already installed. No guessed insertion.
        foreach(['$iahPendingHouseLocation = false;','$kiAlexaKeepOpen = static function','// IAH_VOICE_RULES_V37_BEGIN'] as $required)
            if(!str_contains($current,$required))throw new RuntimeException('Sprachbasis fehlt.');
        return str_replace($anchor,$block."\n".$anchor,$current);
    }
}
