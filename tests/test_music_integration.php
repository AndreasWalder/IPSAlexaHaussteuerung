<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/MusicTrait.php';
$count=0;
function ck(bool $b,string $label):void{global $count;if(!$b)throw new RuntimeException($label);++$count;}
function IPS_SemaphoreEnter(string $s,int $t):bool{return true;}
function IPS_SemaphoreLeave(string $s):bool{return true;}
function IPS_InstanceExists(int $i):bool{return in_array($i,[11,12,13,22],true);}
function IPS_GetInstance(int $i):array{return ['ModuleInfo'=>['ModuleID'=>$i===22?'parent':'{496AB8B5-396A-40E4-AF41-32F4C48AC90D}'],'ConnectionID'=>22,'InstanceStatus'=>102];}
function IPS_GetInstanceListByModuleID(string $id):array{return [11,12];}
function IPS_GetName(int $id):string{return "Echo $id";}
function IPS_GetObjectIDByIdent(string $ident,int $id):false{return false;}
function ECHOREMOTE_TextCommand(int $id,string $cmd):bool{$GLOBALS['sent'][]=[$id,$cmd];return true;}
function ECHOREMOTE_SetVolume(int $id,int $v):bool{$GLOBALS['volume']=[$id,$v];return true;}
class FakeMusic {
    use IAHMusicTrait;
    const ECHO_REMOTE_DEVICE_MODULE='{496AB8B5-396A-40E4-AF41-32F4C48AC90D}';
    public int $InstanceID=1;
    public array $attrs=['HausmusikState'=>'{}'];
    public function ReadPropertyBoolean(string $n):bool{return true;}
    public function ReadPropertyString(string $n):string{return ['OwnAudioAllowedHost'=>'audio.example.org','OwnAudioNavSigningKey'=>str_repeat('a',64),'OwnAudioTestInvocation'=>'haussteuerung','OwnAudioStreams'=>'[]'][$n]??'dummy';}
    public function ReadPropertyInteger(string $n):int{return 11;}
    public function ReadAttributeString(string $n):string{return $this->attrs[$n];}
    public function WriteAttributeString(string $n,string $v):void{$this->attrs[$n]=$v;}
    private function musicCall(array $p):callable {return static fn($m,$a)=>match($m){
        'getAlbum'=>['album'=>['song'=>[['id'=>'a','title'=>'A'],['id'=>'b','title'=>'B']]]],
        default=>throw new RuntimeException('unsupported')
    };}
}
$m=new FakeMusic();$key=hash('sha256','device1');$other=hash('sha256','device2');
$ui=fn($id,$cmd,$kind='',$ref='')=>json_decode($m->HausmusikUiCommand($id,$cmd,$kind,$ref),true);
$dispatch=fn($k,$type,$intent,$token='',$offset=0)=>json_decode($m->HausmusikDispatch($k,$type,$intent,'',$token,$offset),true);
ck($ui(11,'play','album','alb')['ok'],'explicit UI start');
ck($sent===[[11,'sage haussteuerung befehl musikstart']],'single fixed targeted request');
ck(!$ui(12,'play','album','alb')['ok'],'overlapping request blocked');
$r=$dispatch($key,'IntentRequest','HausmusikUiIntent');$token=$r['directive']['audioItem']['stream']['token'];
ck($r['code']==='nav_play_sent','UI action consumes queue');
ck($dispatch($key,'IntentRequest','HausmusikUiIntent')['code']==='queue_no_pending','no replay');
ck($dispatch($other,'AudioPlayer.PlaybackStarted','',$token)['code']==='queue_event_unmatched','other device rejected');
ck($dispatch($key,'AudioPlayer.PlaybackStarted','',$token)['code']==='queue_playing','correct device callback');
$shot=json_decode($m->HausmusikSnapshot(11),true);
ck($shot['state']['status']==='playing'&&$shot['state']['total']===2,'UI sees confirmed queue');
ck(!$ui(12,'next')['ok'],'no control on unmapped device');
ck($ui(11,'next')['ok'],'next request accepted');
ck($dispatch($other,'IntentRequest','HausmusikUiIntent')['code']==='queue_wrong_echo','mapped request rejects wrong echo');
$r=$dispatch($key,'IntentRequest','HausmusikUiIntent');ck($r['directive']['audioItem']['metadata']['title']==='B','correct Echo next');
$t2=$r['directive']['audioItem']['stream']['token'];
ck($dispatch($key,'IntentRequest','AMAZON.StopIntent','other-token')['handled']===false,'non-owned house stop remains routed');
ck($dispatch($key,'IntentRequest','AMAZON.PauseIntent',$t2)['directive']['type']==='AudioPlayer.Stop','standard pause');
ck($dispatch($key,'AudioPlayer.PlaybackStopped','',$t2,987)['code']==='queue_stopped','paused event');
ck($dispatch($key,'IntentRequest','AMAZON.ResumeIntent')['directive']['audioItem']['stream']['offsetInMilliseconds']===987,'resume without context token');
ck(json_decode($m->HausmusikSetVolume(11,35),true)['ok']&&$volume===[11,35],'direct selected volume');
ck(!json_decode($m->HausmusikSetVolume(11,101),true)['ok'],'volume bounds');
ck(!str_contains($m->attrs['HausmusikState'],'https://')&&!str_contains($m->attrs['HausmusikState'],'device1'),'no URL or raw device ID stored');
echo "OK: $count integration checks\n";
