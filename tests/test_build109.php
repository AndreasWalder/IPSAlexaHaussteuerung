<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/LightingReview109.php';
function check109(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$state=static fn(bool $on,int $updated=100,int $changed=95)=>['available'=>true,'value'=>$on,'updated'=>$updated,'changed'=>$changed];
$on=$state(true);$off=$state(false);$old=$state(true,90,90);
$dual=static fn($a,$b,$n,$now=120)=>IAHLightingReview109::dualState([$a,$b],$n,$now);
check109($dual($off,$off,$old)['value']===false,'both off override stale on');
check109($dual($off,$off,[])['quality']==='derived_feedback','both off without native');
check109($dual($on,$off,$on)['partial']===true,'one side on, common fresh WLED on');
check109($dual($on,$off,$off)['value']===false&&!$dual($on,$off,$off)['partial'],'WLED off despite partial supply');
check109($dual($on,$off,$old)['value']===null,'one on with stale native');
check109($dual($on,$on,$on)['value']===true&&!$dual($on,$on,$on)['partial'],'both supplied fresh WLED on');
check109($dual($on,$on,$on,500)['value']===null,'over age');
check109($dual($on,[],$on)['value']===null,'one source unknown never assert on');
check109($dual($off,[],$on)['value']===null,'one supply off cannot assert all off');
check109($dual($on,$state(false,119,119),$on)['value']===null,'new change invalidates native');
check109($dual($on,$off,$state(true,121,119))['value']===null,'future feedback');
check109($dual($state(true,100,0),$off,$on)['value']===null,'uninitialized switch timestamp');
check109(IAHLightingReview109::dualState([$off],$old,120)['value']===null,'single selected relay cannot assert off');
$catalog=[];
foreach(IAHLightingReview109::GROUPS as $id=>[$ga,$room,$title])
  $catalog[$room]['domains']['licht']['switches']['a_'.$id]=['title'=>$title,'state'=>$id,'toggle'=>$id,'kiEnabled'=>true,'kiReadOnly'=>true,'ai'=>['variables'=>['power'=>$id,'status'=>$id,'control'=>$id]]];
$plan=['catalog'=>$catalog,'changes'=>[],'notes'=>[]];
$cmd=static fn($id,$ga)=>true;$verified=static fn()=>true;$local=static fn($ident,$title,$existing)=>900;
$p=IAHLightingReview109::plan($plan,$cmd,$verified,$local,$verified);
check109(count($p['changes'])===7,'seven targeted rows');
foreach(IAHLightingCatalog::rows($p['catalog']) as $row){
    $id=$row['ids']['command'];check109(isset(IAHLightingReview109::GROUPS[$id]),'command preserved');
    check109($row['rule']['statusCommandReliable']===false,'unconfirmed command flagged');
    if($id===42565){
        check109($row['ids']['status']===900&&$row['rule']['statusOutputId']===900&&$row['rule']['statusSources']==='55702,56851','L pair migrated to separate local output');
        check109($row['ids']['command']===42565&&$row['rule']['statusPublishGA']==='','no KNX status publish or command mutation');
    }else{
        check109($row['ids']['status']===$id,'other group still retains original variable');
        check109(IAHLightingCatalog::status($row,static fn($i)=>$on)['available']===false,'command cache no longer physical status');
    }
}
$q=IAHLightingReview109::plan(['catalog'=>$p['catalog'],'changes'=>[],'notes'=>[]],$cmd,$verified,$local,$verified);
check109($q['catalog']===$p['catalog']&&!$q['changes'],'idempotent');
$q=IAHLightingReview109::plan($plan,static fn($id,$ga)=>false,$verified,$local,$verified);
check109($q['catalog']===$catalog&&!$q['changes'],'live identity mismatch prevents all writes');
$q=IAHLightingReview109::plan($plan,$cmd,$verified,$local,static fn()=>false);
$l=array_values(array_filter(IAHLightingCatalog::rows($q['catalog']),static fn($r)=>$r['ids']['command']===42565))[0];
check109($l['ids']['status']===42565&&empty($l['rule']['statusSources']),'no L composition without source proof');
$source=file_get_contents(__DIR__.'/../libs/LightingReview109.php');
check109(!preg_match('/\b(?:RequestAction|IPS_RequestAction|KNX_Send\w*|SetValue|IPS_SetProperty|IPS_DeleteObject)\s*\(/',$source),'review has no device action');
echo "Build109 dual-supply, confirmed group migration, stale feedback and guards passed.\n";
