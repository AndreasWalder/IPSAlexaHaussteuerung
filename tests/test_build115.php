<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/BlindObserveGuard.php';
function check115(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
$path=dirname(__DIR__).'/libs/BlindViews.php';
check115(IAHBlindObserveGuard::matches(E_WARNING,'InstanceInterface is not available',$path),'reported trace');
check115(!IAHBlindObserveGuard::matches(E_WARNING,'Undefined array key',$path),'normal warnings visible');
check115(!IAHBlindObserveGuard::matches(E_NOTICE,'InstanceInterface is not available',$path),'only warnings');
check115(!IAHBlindObserveGuard::matches(E_WARNING,'InstanceInterface is not available','/different/module.php'),'outside project not hidden');
$previous=0;$continued=false;
set_error_handler(static function()use(&$previous){$previous++;return true;});
IAHBlindObserveGuard::run(static function()use(&$continued){
    trigger_error('InstanceInterface is not available',E_USER_WARNING);
    $continued=true;
});
check115(!$continued&&$previous===0,'detached observation aborts immediately without further writes');
IAHBlindObserveGuard::run(static function(){trigger_error('Undefined array key',E_USER_WARNING);});
check115($previous===1,'ordinary warnings delegated');
trigger_error('previous handler restored',E_USER_WARNING);
check115($previous===2,'prior handler restored');
try{IAHBlindObserveGuard::run(static function(){throw new LogicException('real failure');});throw new RuntimeException('unexpectedly swallowed');}catch(LogicException $e){}
restore_error_handler();
echo "Build115 observer reload guard, normal warnings and handler restoration passed.\n";
