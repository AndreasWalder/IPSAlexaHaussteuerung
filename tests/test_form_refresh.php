<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/FormRefresh.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/BlindActionPatch.php';
require_once __DIR__.'/../libs/BlindVoice.php';
function formCheck(bool $ok,string $description):void{if(!$ok)throw new RuntimeException($description);}
final class FormProbe
{
    use IAHFormRefresh;
    public array $updates=[];
    public int $reloads=0;
    public function ReloadForm():bool{++$this->reloads;return true;}
    public function UpdateFormField($name,$key,$value):bool{$this->updates[]=[$name,$key,$value];return true;}
    public function GetConfigurationForm():string{
        return json_encode($this->withFormRefresh([
            'elements'=>[['type'=>'Label','caption'=>'Version'],['type'=>'ValidationTextBox','name'=>'PrivateDraft']],
            'actions'=>[['type'=>'Label','caption'=>'Ergebnis'],['type'=>'List','name'=>'Rows','add'=>false,'delete'=>false,'columns'=>[['name'=>'x']],'values'=>[['x'=>2]]],
                ['type'=>'List','name'=>'Editable','add'=>false,'delete'=>false,'columns'=>[['name'=>'x','edit'=>['type'=>'CheckBox']]],'values'=>[]]]
        ],'TEST',true));
    }
}
$probe=new FormProbe();$form=json_decode($probe->GetConfigurationForm(),true);
formCheck($form['elements'][0]['caption']==='Version'&&$form['elements'][1]['caption']==='Formular aktualisieren','common header order');
$probe->RefreshConfigurationResults();
formCheck(count($probe->updates)===2&&$probe->updates[1]===['Rows','values','[{"x":2}]']&&$probe->reloads===0,'live only read-only results');
$probe->RefreshConfigurationForm();formCheck($probe->reloads===1,'native reload');
$template=file_get_contents(__DIR__.'/../IPSAlexaHaussteuerung/resources/action_entry.php');
$begin='        // IAH_CENTRAL_BLIND_VOICE_BEGIN';$end='        // IAH_CENTRAL_BLIND_VOICE_END';
$i=strpos($template,$begin);$j=strpos($template,$end)+strlen($end);
$hook=substr($template,$i,$j-$i);
$old=substr_replace($template,'',$i,$j-$i);
$old=str_replace('// IAH_COOKING_END','// User custom marker'."\n        // IAH_COOKING_END",$old);
$patched=IAHBlindActionPatch::apply($old,$template);
formCheck(str_contains($patched,'// User custom marker')&&substr_count($patched,$begin)===1,'existing Action patched preserving custom code');
formCheck(IAHBlindActionPatch::apply($patched,$template)===$patched,'idempotent');
try{IAHBlindActionPatch::apply($old.$begin,$template);throw new LogicException('invalid marker accepted');}catch(RuntimeException $expected){}
echo "Common module form refresh and installed voice patch passed.\n";
function IPS_GetInstanceListByModuleID($id){return [800];}
function IPS_GetProperty($id,$name){return true;}
function IJS_VoiceCommand($instance,$catalog,$text,$allowed,$question){
    $GLOBALS['voiceCalls'][]=[$instance,$catalog,$text,$allowed,$question];
    $r=IJSBlindSpeech::parse($text,['a'=>['ref'=>'a','title'=>'Büro','roomLabel'=>'Büro','room'=>'buero','floor'=>'EG']],[],$question);
    if(!$r)return '{}';
    return json_encode(['handled'=>true,'status'=>'Test','answer'=>$r['kind'],'title'=>'Büro','rows'=>[]]);
}
function runBlindHook($hook,$spoken,$slots,$requestType='IntentRequest',$pending=false,$apl=[]){
    $iahCurrentRequest=['type'=>$requestType,'intent'=>['name'=>'GetHaus']];$intentName='SDK fallback';
    $iahVoiceRequestType=$requestType;$iahVoiceIsAplEvent=$requestType==='Alexa.Presentation.APL.UserEvent';
    $iahVoiceSpoken=$spoken;$rawSlotValues=$slots;$APL=['args'=>$apl];
    $iahPendingHouseLocation=$pending;$IS_LAUNCH=$IS_BACK=$wantsExit=$iahDedicatedSearchIntent=false;
    $iahQuestionPrefix='';$S=['ROOMS_CATALOG'=>500];$ACTIONS_ENABLED=['jalousie'=>['steuern'=>true]];
    $log=static fn(...$args)=>null;$iahVoiceHasScreen=true;$iahLastInteraction=[];
    $iahLastOutcome=static fn(...$args)=>null;$kiAlexaKeepOpen=static fn($answer)=>$answer;
    return eval($hook);
}
$GLOBALS['voiceCalls']=[];
formCheck(runBlindHook($hook,'Öffne die Jalousie im Büro',[])==='command','full transcript drives exact device');
formCheck(runBlindHook($hook,'Jalousie',['a'=>'öffnen','d'=>'Jalousie','r'=>'Büro'])==='command','legacy slot reconstruction before navigation');
formCheck(end($GLOBALS['voiceCalls'])[2]==='öffnen Jalousie Büro','actual slots preserved');
formCheck(runBlindHook($hook,'Jalousie',['d'=>'Jalousie'])===null,'bare tile navigation remains');
formCheck(runBlindHook($hook,'Öffne die Jalousie im Büro',[],'Alexa.Presentation.APL.UserEvent')===null,'APL is not voice');
formCheck(runBlindHook($hook,'Jalousie',['a'=>'öffnen','d'=>'Jalousie','r'=>'Büro'],'IntentRequest',true,['stale'])==='command','explicit current command beats pending location and stale APL');
echo "Voice routing integration passed.\n";
require_once __DIR__.'/../libs/BlindFinalCatalog.php';
require_once __DIR__.'/../libs/LightingCatalog.php';
final class CatalogPreviewProbe
{
    use IJSBlindFinalCatalog;
    public array $buffer=[],$updates=[];
    public int $reloads=0;
    public function SetBuffer($key,$value){$this->buffer[$key]=$value;}
    public function GetBuffer($key){return $this->buffer[$key]??'';}
    public function UpdateFormField($name,$key,$value){$this->updates[$name][$key]=$value;return true;}
    public function RefreshConfigurationForm(){$this->reloads++;return true;}
    public function FinalCatalogFeedback(string $operation,string $token):string{
        if($operation==='preview'){
            $this->SetBuffer('FinalCatalogPreview',json_encode(['at'=>time(),'token'=>'exact-preview-token','changes'=>[['title'=>'Büro','role'=>'position','old'=>10,'new'=>11]],'skipped'=>[]]));
            return '1 Rückmeldung zur Korrektur.';
        }
        formCheck($token==='exact-preview-token','exact preview token remains bound');
        $this->SetBuffer('FinalCatalogPreview','');return 'Abgeschlossen.';
    }
}
$preview=new CatalogPreviewProbe();$preview->FinalCatalogFeedbackForm('preview','');
formCheck($preview->reloads===0&&$preview->updates['IJSFinalCatalogCommit']['enabled']&&str_contains($preview->updates['IJSFinalCatalogCommit']['onClick'],'exact-preview-token'),'preview updates rows and commit immediately');
$preview->FinalCatalogFeedbackForm('commit','exact-preview-token');
formCheck(!$preview->updates['IJSFinalCatalogCommit']['enabled']&&$preview->updates['IJSFinalCatalogRows']['values']==='[]'&&$preview->reloads===0,'commit clears preview inline');
echo "Jalousie feedback preview / commit live fields passed.\n";
