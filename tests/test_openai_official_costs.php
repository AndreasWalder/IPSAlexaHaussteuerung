<?php
declare(strict_types=1);
require __DIR__.'/../IPSAlexaHaussteuerung/src/OpenAICosts.php';
require __DIR__.'/../IPSAlexaHaussteuerung/src/OpenAICostsTrait.php';

function officialCheck(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$now=(new DateTimeImmutable('2026-12-07T22:00:00Z'))->getTimestamp();
$day=(int)strtotime('2026-12-07 00:00:00 UTC');$month=(int)strtotime('2026-12-01 00:00:00 UTC');
$row=static fn(float $value,string $currency='usd'):array=>[
    'object'=>'organization.costs.result','amount'=>['value'=>$value,'currency'=>$currency]];
$bucket=static fn(int $at,array $rows):array=>['object'=>'bucket','start_time'=>$at,
    'end_time'=>$at+24*60*60,'results'=>$rows];
$page=static fn(array $buckets,bool $more=false,?string $next=null):array=>[
    'object'=>'page','data'=>$buckets,'has_more'=>$more,'next_page'=>$next];
$requests=[];
$get=static function(array $query,string $key)use(&$requests,$row,$bucket,$page,$day,$month):array{
    officialCheck($key==='private-admin-key','Only explicit admin credential reaches costs transport');
    $requests[]=$query;
    if(count($requests)===1)return $page([$bucket($month-24*60*60,[$row(2.0)])],true,'next');
    return $page([$bucket($month,[$row(1.0)]),$bucket($day,[$row(0.35),$row(-0.05)])]);
};
$result=IAHOpenAICosts::fetch('private-admin-key','2026-11-01',$now,$get);
officialCheck(abs($result['periodUSD']-3.3)<0.000001 && abs($result['monthUSD']-1.3)<0.000001
    && abs($result['todayUSD']-0.3)<0.000001,'Official provider amounts, including adjustments, summed across complete pages');
officialCheck(count($requests)===2 && $requests[1]['page']==='next'
    && array_diff_key($requests[1],['page'=>true])===$requests[0]
    && $requests[0]['bucket_width']==='1d' && !isset($requests[0]['group_by']),
    'Pagination preserves full UTC query and organization scope; no double grouped totals');
$period=IAHOpenAICosts::period('',$now);
officialCheck($period['start']===$month && $period['today']===$day,'Default reporting period uses UTC month/day');
$period=IAHOpenAICosts::period('2026-12-05',$now);
officialCheck($period['queryStart']===$month,'MTD remains complete when chosen report period starts later');
$zero=IAHOpenAICosts::fetch('key','',$now,static fn()=>$page([]));
officialCheck($zero['periodUSD']===0.0,'A genuine empty successful provider report can be zero');

$bad=[
    'missing pagination status'=>['object'=>'page','data'=>[]],
    'missing cursor'=>$page([],true),
    'foreign currency'=>$page([$bucket($day,[$row(1.0,'eur')])]),
    'non-numeric amount'=>$page([$bucket($day,[['object'=>'organization.costs.result','amount'=>['currency'=>'usd','value'=>'bad']]])]),
    'duplicate day'=>$page([$bucket($day,[$row(1.0)]),$bucket($day,[$row(1.0)])]),
];
foreach($bad as $name=>$data){
    try{IAHOpenAICosts::fetch('key','',$now,static fn()=>$data);throw new LogicException('Accepted '.$name);}
    catch(IAHOpenAICostsException $e){}
}
try{IAHOpenAICosts::fetch('key','',$now,static fn()=>$page([],true,'loop'));throw new LogicException('Accepted repeated cursor');}
catch(IAHOpenAICostsException $e){officialCheck($e->reason==='pagination','No partial or repeated-page sum');}
foreach(['2026-02-30','tomorrow','2027-01-01'] as $date){
    try{IAHOpenAICosts::period($date,$now);throw new LogicException('Accepted invalid/future date');}
    catch(IAHOpenAICostsException $e){officialCheck($e->reason==='config','Date validation is explicit');}
}

define('VARIABLETYPE_BOOLEAN',0);define('VARIABLETYPE_FLOAT',2);define('VARIABLETYPE_STRING',3);
$GLOBALS['officialIds']=['1:iahKICost'=>10,'10:iahKICostAlle'=>20,'20:costTotalEUR'=>30];
$GLOBALS['officialValues']=[30=>0.043320];$GLOBALS['officialHidden']=[];$GLOBALS['officialLogs']=[];
function IPS_GetObjectIDByIdent(string $ident,int $parent):int{return $GLOBALS['officialIds'][$parent.':'.$ident]??0;}
function IPS_VariableExists(int $id):bool{return in_array($id,$GLOBALS['officialIds'],true);}
function IPS_SetHidden(int $id,bool $hidden):void{$GLOBALS['officialHidden'][$id]=$hidden;}
function SetValueFloat(int $id,float $value):void{$GLOBALS['officialValues'][$id]=$value;}
function SetValueString(int $id,string $value):void{$GLOBALS['officialValues'][$id]=$value;}
function SetValueBoolean(int $id,bool $value):void{$GLOBALS['officialValues'][$id]=$value;}
function IPS_SemaphoreEnter(string $name,int $timeout):bool{return true;}
function IPS_SemaphoreLeave(string $name):void{}
function IPS_LogMessage(string $name,string $message):void{$GLOBALS['officialLogs'][]=$message;}
final class OfficialCostsFixture
{
    use \IAHKICost\OpenAICostsTrait;
    public int $InstanceID=1;
    public array $properties=['OpenAICostSyncEnabled'=>false,'OpenAICostAdminKey'=>'','OpenAICostSince'=>'','KIIntentApiKey'=>'app-key'];
    public array $attributes=[];public array $timers=[];public array $form=[];public mixed $failure=null;
    public function ReadPropertyString(string $name):string{return (string)($this->properties[$name]??'');}
    public function ReadPropertyBoolean(string $name):bool{return (bool)($this->properties[$name]??false);}
    public function ReadAttributeString(string $name):string{return $this->attributes[$name]??'';}
    public function WriteAttributeString(string $name,string $value):void{$this->attributes[$name]=$value;}
    public function SetTimerInterval(string $name,int $ms):void{$this->timers[$name]=$ms;}
    public function UpdateFormField(string $name,string $field,string $value):void{$this->form[$name]=$value;}
    private function ensureVar(int $parent,string $name,string $ident,int $type,string $profile,mixed $value):int{
        return $GLOBALS['officialIds'][$parent.':'.$ident]??=100+count($GLOBALS['officialIds']);
    }
    public function infrastructure():void{$this->EnsureOfficialOpenAICostVariables();}
    public function html():string{return $this->RenderOfficialOpenAICosts();}
    protected function FetchOfficialOpenAICosts(string $key,string $since,int $at):array{
        if($this->failure!==null)throw $this->failure;
        return ['todayUSD'=>0.25,'monthUSD'=>2.75,'periodUSD'=>7.0,
            'start'=>(int)strtotime('first day of this month 00:00 UTC'),'end'=>$at,'retrievedAt'=>$at];
    }
}
$fixture=new OfficialCostsFixture();$fixture->infrastructure();
$id=static fn(string $ident):int=>$GLOBALS['officialIds']['20:'.$ident];
$value=static fn(string $ident):mixed=>$GLOBALS['officialValues'][$id($ident)]??null;
officialCheck($GLOBALS['officialHidden'][$id('openaiOfficialPeriodUSD')]===true
    && str_contains($value('openaiCreditBalance'),'Kein dokumentierter'),'Unknown account costs/balance are never a fake zero');
$fixture->properties['OpenAICostSyncEnabled']=true;$fixture->properties['OpenAICostAdminKey']='private-admin-key';
officialCheck($fixture->RefreshOpenAICosts() && $value('openaiOfficialPeriodUSD')===7.0
    && $value('openaiOfficialAvailable')===true && !$GLOBALS['officialHidden'][$id('openaiOfficialPeriodUSD')],
    'Official fetched amounts and availability published in existing aggregate category');
officialCheck($GLOBALS['officialValues'][30]===0.043320 && $id('costTotalEUR')===30,
    'Local estimate, original IDs and histories are not overwritten with a different scope');
officialCheck(!str_contains(json_encode($fixture->attributes),'private-admin-key')
    && str_contains($fixture->html(),'7,000000') && str_contains($fixture->html(),'kein Kontostand'),
    'HTML shows official USD alongside clear balance limitation and stores no credential');
$saved=$fixture->attributes['OpenAICostSnapshot'];
$stale=json_decode($saved,true);$stale['data']['end']=(int)strtotime('yesterday 12:00 UTC');
$fixture->attributes['OpenAICostSnapshot']=json_encode($stale);
$fixture->infrastructure();
officialCheck(!$value('openaiOfficialAvailable') && str_contains($value('openaiOfficialStatus'),'veraltet'),
    'UTC day rollover invalidates old today/month labels even when a retrieval timestamp is recent');
$fixture->attributes['OpenAICostSnapshot']=$saved;
$fixture->failure=new IAHOpenAICostsException('auth',403);
officialCheck(!$fixture->RefreshOpenAICosts() && $value('openaiOfficialPeriodUSD')===7.0
    && $value('openaiOfficialAvailable')===false && str_contains($value('openaiOfficialStatus'),'letzte erfolgreiche'),
    'Permission failure preserves last values with an explicit stale/error status');
$fixture->properties['OpenAICostAdminKey']='different-admin';$fixture->failure=new RuntimeException('private-admin-key');
$fixture->RefreshOpenAICosts();
officialCheck($GLOBALS['officialHidden'][$id('openaiOfficialPeriodUSD')]
    && !str_contains(json_encode($fixture->attributes),'private-admin-key')
    && !str_contains(json_encode($GLOBALS['officialLogs']),'private-admin-key'),
    'A different account cannot inherit old costs, and raw exceptions cannot expose credentials');
$fixture->RecordOpenAIAccessStatus('{"errorKind":"api_quota","apiErrorCode":"credit_balance_exhausted","failureAnswer":"private-admin-key"}');
officialCheck(str_contains($value('openaiAccessStatus'),'Guthaben aufgebraucht')
    && $value('openaiAccessErrorCode')==='credit_balance_exhausted'
    && !str_contains(json_encode($fixture->attributes),'private-admin-key'),
    'Actual model-API error is visible without inventing a numeric balance');
$fixture->RecordOpenAIAccessStatus('{"ok":true}');
officialCheck(str_contains($value('openaiAccessStatus'),'API erreichbar') && $value('openaiAccessErrorCode')==='',
    'Successful model reply clears a previous exhausted-credit warning');
$fixture->properties['KIIntentApiKey']='changed-app-key';$fixture->infrastructure();
officialCheck(str_contains($value('openaiAccessStatus'),'Noch nicht geprüft'),'Changed model key invalidates the previous access state');
echo "PASS: official USD costs, UTC periods, complete pagination, adjustments, malformed data, no fake balance/zero, stale values, account isolation, access status and credential safety.\n";

// The real model backend publishes a quota error into these aggregate variables.
$GLOBALS['officialFixture']=$fixture;
function IAH_RecordOpenAIAccessStatus(int $instance,string $json):bool{
    officialCheck($instance===1,'Access status belongs to this Alexa instance');
    return $GLOBALS['officialFixture']->RecordOpenAIAccessStatus($json);
}
require __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/KIHouseController.php';
$fixture->properties['KIIntentApiKey']='model-key';
$call=0;
$quota=static function()use(&$call):never{
    $call++;throw IAHHouseQueryFailure::fromHttp(429,'{"error":{"code":"credit_balance_exhausted"}}');
};
$r=iah_rc_voice('Wie viele Lichter sind an?',[
    'api_key'=>'model-key','api_first'=>true,'ki_cost_instance_id'=>1
],[],$quota);
officialCheck($call===1 && $value('openaiAccessErrorCode')==='credit_balance_exhausted'
    && str_contains($value('openaiAccessStatus'),'Guthaben aufgebraucht'),
    'Actual API failure automatically updates the existing KI-Kosten gesamt tree');
echo "PASS: real house-query backend persists exhausted-credit state in aggregate cost variables.\n";
