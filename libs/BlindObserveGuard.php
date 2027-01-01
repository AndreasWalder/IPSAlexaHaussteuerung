<?php
declare(strict_types=1);

/** Only the observer may abandon a detached instance without replacing its last complete report.
 * Keep actual PHP warnings visible and do not change wind protection or command dispatch. */
final class IJSObserveDetached extends RuntimeException {}

final class IAHBlindObserveGuard
{
    public static function matches(int $level,string $message,string $file,array $callers=[]):bool
    {
        if(!in_array($level,[E_WARNING,E_USER_WARNING],true)||!str_contains($message,'InstanceInterface is not available'))return false;
        $root=strtolower(str_replace('\\','/',dirname(__DIR__))).'/';
        foreach([$file,...$callers] as $path){
            if(is_string($path)&&str_starts_with(strtolower(str_replace('\\','/',$path)),$root))return true;
        }
        return false;
    }

    public static function isDetached(Throwable $e):bool
    {
        return $e instanceof IJSObserveDetached||
            (str_contains($e->getMessage(),'InstanceInterface is not available')&&self::matches(E_WARNING,$e->getMessage(),$e->getFile(),array_column($e->getTrace(),'file')));
    }

    public static function run(callable $observe):void
    {
        $prior=null;
        $prior=set_error_handler(static function(int $level,string $message,string $file,int $line)use(&$prior):bool{
            if(self::matches($level,$message,$file,array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,5),'file')))
                throw new IJSObserveDetached($message);
            return $prior?(bool)$prior($level,$message,$file,$line):false;
        });
        try{$observe();}
        catch(Throwable $e){if(!self::isDetached($e))throw $e;}
        finally{restore_error_handler();}
    }
}
