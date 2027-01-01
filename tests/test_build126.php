<?php
declare(strict_types=1);
require __DIR__.'/../libs/SceneRuntime126.php';
require __DIR__.'/../libs/UnifiedHouseDiagnostics.php';
function ok126(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);echo "OK $why\n";}
function reject126(callable $f,string $why):void{try{$f();}catch(RuntimeException $e){ok126(true,$why);return;}throw new RuntimeException($why);}
function IPS_VariableExists($id){return true;}
function IPS_GetParent($id){return 800;}
function IPS_GetVariable($id){return ['VariableType'=>in_array($id,[1,5,6,7])?0:1,'VariableAction'=>800,'VariableCustomAction'=>0,'VariableUpdated'=>time()-50,'VariableChanged'=>time()-50];}
function GetValue($id){return $GLOBALS['power'];}
function RequestAction($id,$v){$GLOBALS['calls'][$id]=$v;return true;}
class Mock126 {
    use IAHSceneRuntime126;
    public $enabled=true;
    public function ReadPropertyBoolean($n){return $this->enabled;}
    public function run($s,&$state,$t,$resume=false,$source='Symcon'){return $this->sceneExecute126('a',$s,[],$state,$source,$t,$resume);}
}
$t=['w'=>['name'=>'Streifen','signature'=>'sig','protect'=>false,'ids'=>['power'=>1,'preset'=>2,'dim'=>3,'rgb'=>4],'scale'=>255,'feeds'=>[5=>6],'wait'=>10]];
$l=['target'=>'w','signature'=>'sig','type'=>'preset','preset'=>7,'percent'=>0];
$s=['name'=>'Abend','enabled'=>true,'lamps'=>[$l]]+IAHDynamicScenes126::DEFAULTS;
$engine=new Mock126;$state=['pending'=>[],'history'=>[]];$calls=[];$power=false;
$engine->enabled=false;$engine->run($s,$state,$t);ok126(!$calls,'closed by default without execution permission');
$engine->enabled=true;$engine->run($s,$state,$t);
ok126($calls===[6=>true]&&isset($state['pending']['a']),'only supply command before feedback');
$calls=[];$engine->run($s,$state,$t,true);ok126(!$calls,'no repeated supply command');
$state['pending']['a']['after']=0;$power=true;$engine->run($s,$state,$t,true);
ok126($calls===[1=>true,2=>7]&&!$state['pending'],'preset after power confirmation');
$calls=[];$engine->run($s,$state,$t,false,'Automatik');ok126(!$calls,'manual hold blocks overlapping automation');
$cls=IAHDynamicScenes126::class;
$s['lamps'][0]['type']='rgb';$s['lamps'][0]['color']='#ff0033';$s['lamps'][0]['percent']=50;
ok126($cls::plan($s,$t,false)['writes']===[1=>true,3=>128,4=>0xff0033],'WLED scale and RGB');
$bad=$s;$bad['lamps'][]=$l;reject126(fn()=>$cls::plan($bad,$t,false),'duplicate target');
$bad=$s;$bad['lamps'][0]['signature']='changed';reject126(fn()=>$cls::plan($bad,$t,false),'changed mapping');
$bad=$s;$bad['lamps'][0]['type']='off';$t['w']['protect']=true;
reject126(fn()=>$cls::plan($bad,$t,true),'bathroom auto off blocked');
$bad['lamps'][0]=$l;reject126(fn()=>$cls::plan($bad,$t,true),'bathroom preset cannot bypass protection');
$s['trigger']='motion';$s['period']='night';
ok126($cls::trigger($s,['motion'=>true,'lux'=>15,'mode'=>'night'],1000)===[1,true],'motion at night');
ok126(!$cls::trigger($s,['motion'=>true,'lux'=>75,'mode'=>'night'],1000)[1],'lux threshold');
ok126(!$cls::trigger($s,['motion'=>true,'mode'=>'unknown'],1000)[1],'unknown period blocked');
$r=['catalogId'=>1,'catalogHash'=>'ok','at'=>1000,'deviceActions'=>3,'transitions'=>['deviceActions'=>1],'dynamicScenes126'=>['actionsEnabled'=>true,'deviceActions'=>2],'mode'=>'opt_in_scenes'];
$snapshot=static fn($r)=>IAHUnifiedHouseDiagnostics::snapshot([['instance'=>1,'active'=>true,'report'=>$r]],1,'ok',1000,60,false,true)['state'];
ok126($snapshot($r)==='current','diagnostic accepts accounted actions');
$r['deviceActions']=4;ok126($snapshot($r)==='unexpected_actions','unexpected actions still flagged');
