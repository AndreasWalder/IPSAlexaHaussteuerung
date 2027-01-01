<?php
declare(strict_types=1);
require_once __DIR__.'/DynamicScenes126.php';
require_once __DIR__.'/HouseMode.php';

trait IAHSceneRuntime126
{
    private function sceneLock126():string{return 'IAL.Scene126.'.$this->InstanceID;}
    private function sceneState126(string $hash):array
    {
        $state=json_decode($this->ReadAttributeString('SceneState126'),true)?:[];
        if(($state['hash']??'')!==$hash)$state=['hash'=>$hash,'history'=>$state['history']??[]];
        return $state+['previous'=>[],'history'=>[],'holds'=>[],'rotation'=>[],'pending'=>[],'verify'=>[]];
    }
    private function sceneEvent126(array &$state,string $name,string $source,string $result,array $data=[]):void
    {
        array_unshift($state['history'],['at'=>time(),'time'=>date('d.m. H:i:s'),'name'=>$name,'source'=>$source,'result'=>$result]+$data);
        $state['history']=array_slice($state['history'],0,30);
    }
    private function sceneButtons126(array $scenes,array $targets=[]):void
    {
        $old=json_decode($this->ReadAttributeString('SceneButtons126'),true)?:[];
        $oldPower=json_decode($this->ReadAttributeString('ScenePowerInputs128'),true)?:[];
        $next=[];$power=[];
        if($this->ReadPropertyBoolean('Active')&&$this->ReadPropertyBoolean('SceneActions126'))
            foreach($scenes as $key=>$s)if(!empty($s['enabled'])){
                if(!empty($s['button'])&&IPS_VariableExists($s['button']))$next[$s['button']]=$key;
                if($this->ReadPropertyBoolean('SceneAuto126')&&IAHDynamicScenes126::isPowerTrigger127($s))
                    foreach(IAHDynamicScenes126::powerGroups128($s,$targets) as $group)foreach($group as $id)
                        if(IPS_VariableExists($id))$power[$id]=true;
            }
        $before=$old+$oldPower;$after=$next+$power;
        foreach(array_diff_key($before,$after) as $id=>$k)$this->UnregisterMessage($id,VM_UPDATE);
        foreach(array_diff_key($after,$before) as $id=>$k)$this->RegisterMessage($id,VM_UPDATE);
        if($next!==$old)$this->WriteAttributeString('SceneButtons126',json_encode($next));
        if($power!==$oldPower)$this->WriteAttributeString('ScenePowerInputs128',json_encode($power));
    }

    private function scenePendingTimer128(array $state):void
    {
        $this->SetTimerInterval('ScenePending128',!empty($state['pending'])&&$this->ReadPropertyBoolean('Active')&&$this->ReadPropertyBoolean('SceneActions126')?1000:0);
    }

    /** Fast local scene-only cycle. Never sends KNX read requests and never
     * runs the expensive whole-house analysis. Periodic analysis remains the fallback. */
    public function SceneFast128():void
    {
        if(!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('SceneActions126')){
            $this->SetTimerInterval('ScenePending128',0);return;
        }
        try{
            $id=IAHLightingCatalog::resolve($this->ReadPropertyInteger('CatalogScriptID'));
            [$cat,$hash]=IAHLightingCatalog::read($id);
            $report=$this->sceneTick126($cat,IAHLightingCatalog::rows($cat),$hash,IAHHouseMode::current()??[],true);
            if(isset($report['reason'])&&$report['reason']!=='Szenensteuerung beschäftigt')
                $this->SetTimerInterval('ScenePending128',0);
        }catch(Throwable $e){
            // Stop the fast timer if the catalog/interface becomes unavailable.
            $this->SetTimerInterval('ScenePending128',0);
            $this->SendDebug('Szenen Schnellprüfung',$e->getMessage(),0);
        }
    }

    public function MessageSink($TimeStamp,$SenderID,$Message,$Data)
    {
        if($Message!==VM_UPDATE||empty($Data[1]))return;
        $keys=json_decode($this->ReadAttributeString('SceneButtons126'),true)?:[];
        if(isset($keys[$SenderID])&&($Data[0]??null)===true)$this->RunScene126($keys[$SenderID],'button:'.$SenderID);
        $power=json_decode($this->ReadAttributeString('ScenePowerInputs128'),true)?:[];
        if(isset($power[$SenderID])&&is_bool($Data[0]??null))$this->SceneFast128();
    }
    private function sceneSend126(int $id,$value,array &$sent):void
    {
        IAHDynamicScenes126::check(IAHDynamicScenes126::writable($id,is_bool($value)?0:1),'Ziel gesperrt #'.$id);
        if(RequestAction($id,$value)===false)throw new RuntimeException('Aktion abgelehnt #'.$id);
        $sent[$id]=$value;
    }
    private function sceneExecute126(string $key,array $scene,array $rows,array &$state,string $source,array $targets,bool $resume=false):string
    {
        $auto=$source==='Automatik';$sent=[];$now=time();$name=$scene['name'];$plan=[];
        try{
            IAHDynamicScenes126::header($scene,$rows);
            IAHDynamicScenes126::check($this->ReadPropertyBoolean('Active')&&$this->ReadPropertyBoolean('SceneActions126')&&$scene['enabled'],'Ausführung gesperrt');
            if($auto)IAHDynamicScenes126::check($this->ReadPropertyBoolean('SceneAuto126'),'Automatik gesperrt');
            $plan=IAHDynamicScenes126::plan($scene,$targets,$auto);
            $pending=$state['pending'][$key]??null;
            if(!$resume)IAHDynamicScenes126::check(!$pending,'Versorgungswechsel läuft bereits');
            $busy=array_filter(array_merge(array_keys($plan['writes']),array_keys($plan['feeds']),array_values($plan['feeds'])));
            foreach($state['pending'] as $other=>$job)if($other!==$key&&array_intersect($busy,$job['busy']))throw new RuntimeException('Andere Szene wartet auf diese Versorgung');
            if($auto)foreach($busy as $id)if($id&&($state['holds'][$id]??0)>$now)throw new RuntimeException('Manuelle Sperrzeit aktiv');
            $need=[];$ready=true;
            foreach($plan['feeds'] as $sid=>$cmd){
                $v=IAHLightingCatalog::value($sid);
                IAHDynamicScenes126::check(IAHSmartOff117::known($v,$now),'Versorgungsstatus fehlt #'.$sid);
                if($v['value']&&($v['changed']??0)>0&&$now-$v['changed']<$plan['wait'])$ready=false;
                if(!$v['value']){
                    IAHDynamicScenes126::check($cmd>0,'Gemeinsame Versorgung zuerst einschalten #'.$sid);
                    if($resume&&($v['changed']??0)>$pending['start'])throw new RuntimeException('Versorgung erneut ausgeschaltet');
                    $need[$cmd]=true;
                }
            }
            foreach($plan['online'] as $id){
                $v=IAHLightingCatalog::value($id);
                if(!IAHSmartOff117::known($v,$now)||!$v['value'])$ready=false;
            }
            if($resume){
                IAHDynamicScenes126::check($now<=$pending['deadline'],'Zeitüberschreitung bei Versorgung/Erreichbarkeit');
                if($need||!$ready||$now<$pending['after'])return 'Warten';
                unset($state['pending'][$key]);
            }elseif($need||!$ready){
                foreach($need as $cmd=>$on)$this->sceneSend126($cmd,true,$sent);
                $state['pending'][$key]=['source'=>$source,'start'=>$now,'after'=>$now+($need?$plan['wait']:0),'deadline'=>$now+$plan['wait']+90,'busy'=>$busy];
                $msg='Warte auf Versorgung und Erreichbarkeit';
                $this->sceneEvent126($state,$name,$source,$msg,['sent'=>$sent,'feeds'=>$plan['feeds']]);
                return $msg;
            }
            foreach($plan['writes'] as $id=>$v)$this->sceneSend126($id,$v,$sent);
            if(!$auto)foreach($busy as $id)if($id)$state['holds'][$id]=$now+$scene['hold']*60;
            $state['verify'][$key]=['at'=>$now,'checks'=>$plan['checks'],'writes'=>$plan['writes']];
            $msg=count($sent).' Aktionen angefordert';
        }catch(Throwable $e){
            if($resume)unset($state['pending'][$key]);
            $msg=($sent?'Teilweise ausgeführt · ':'Gesperrt · ').$e->getMessage();
        }
        $this->sceneEvent126($state,$name,$source,$msg,['sent'=>$sent,'targets'=>$plan['names']??[],'feeds'=>$plan['feeds']??[]]);
        return $msg;
    }
    public function RunScene126(string $key,string $source):string
    {
        if(!IPS_SemaphoreEnter($this->sceneLock126(),300))return 'Szenensteuerung beschäftigt';
        try{
            $id=IAHLightingCatalog::resolve($this->ReadPropertyInteger('CatalogScriptID'));
            [$cat,$hash]=IAHLightingCatalog::read($id);
            $s=IAHDynamicScenes126::scenes($cat)[$key]??null;
            if(!$s)return 'Szene fehlt in PROD';
            if($source==='Alexa'){if(empty($s['alexa']))return 'Alexa gesperrt';}
            elseif($source!=='Symcon'&&(!$s['button']||$source!=='button:'.$s['button']))return 'Unbekannter Auslöser';
            $rows=IAHLightingCatalog::rows($cat);$state=$this->sceneState126($hash);
            $msg=$this->sceneExecute126($key,$s,$rows,$state,$source,IAHDynamicScenes126::targets($rows));
            $this->WriteAttributeString('SceneState126',IAHLightingCatalog::json($state));
            $this->scenePendingTimer128($state);
            return $msg;
        }catch(Throwable $e){return 'Szenenfehler · '.$e->getMessage();}
        finally{IPS_SemaphoreLeave($this->sceneLock126());}
    }
    /** EDIT is only used for an explicit, confirmed test. Verify its owner and
     * source hash before every execution, including a delayed continuation. */
    private function editScene127(int $editor,int $prod,string $key,string $expected):array
    {
        IAHDynamicScenes126::check(in_array($editor,IPS_GetInstanceListByModuleID('{0AD6D448-0E89-4F15-AC66-2B6698E5AA60}'),true),'Konfigurator nicht gefunden');
        $edit=IAHLightingCatalog::configuratorProperty($editor,'RoomsCatalogEditScriptID');
        IAHDynamicScenes126::check($edit>0&&$edit!==$prod&&IAHLightingCatalog::configuratorProperty($editor,'RoomsCatalogScriptID')===$prod,'EDIT/PROD-Zuordnung abweichend');
        [$cat,$hash]=IAHLightingCatalog::read($edit);
        IAHDynamicScenes126::check(hash_equals($expected,$hash),'EDIT geändert – Test erneut starten');
        $scene=IAHDynamicScenes126::scenes($cat)[$key]??null;
        IAHDynamicScenes126::check(is_array($scene),'EDIT-Szene fehlt');
        $rows=IAHLightingCatalog::rows($cat);
        // Keep the stored scene untouched. Only this manual test is armed.
        $scene['enabled']=true;
        return [$scene,$rows,IAHDynamicScenes126::targets($rows)];
    }

    public function TestEditScene127(int $editor,string $key,string $hash):string
    {
        if(!IPS_SemaphoreEnter($this->sceneLock126(),300))return 'Szenensteuerung beschäftigt';
        try{
            IAHDynamicScenes126::check($this->ReadPropertyBoolean('Active')&&$this->ReadPropertyBoolean('SceneActions126'),'Analyse und Szenenausführung zuerst freigeben');
            $prod=IAHLightingCatalog::resolve($this->ReadPropertyInteger('CatalogScriptID'));
            [, $prodHash]=IAHLightingCatalog::read($prod);
            [$scene,$rows,$targets]=$this->editScene127($editor,$prod,$key,$hash);
            $state=$this->sceneState126($prodHash);
            $testKey='edit:'.$key;
            foreach($state['pending'] as $k=>$job)if(str_starts_with($k,'edit:'))throw new RuntimeException('Ein EDIT-Test wartet bereits auf die Versorgung');
            $msg=$this->sceneExecute126($testKey,$scene,$rows,$state,'EDIT-Test',$targets);
            if(isset($state['pending'][$testKey]))$state['pending'][$testKey]['editTest']=['editor'=>$editor,'key'=>$key,'hash'=>$hash,'name'=>$scene['name']];
            $this->WriteAttributeString('SceneState126',IAHLightingCatalog::json($state));
            $this->scenePendingTimer128($state);
            return 'EDIT-Test · '.$msg;
        }catch(Throwable $e){return 'EDIT-Test gesperrt · '.$e->getMessage();}
        finally{IPS_SemaphoreLeave($this->sceneLock126());}
    }

    private function continueEditTests127(array &$state,int $prod):int
    {
        $actions=0;
        foreach($state['pending'] as $k=>$job){
            if(!str_starts_with($k,'edit:'))continue;
            $test=$job['editTest']??[];
            try{
                IAHDynamicScenes126::check($this->ReadPropertyBoolean('Active')&&$this->ReadPropertyBoolean('SceneActions126'),'Ausführung gesperrt');
                IAHDynamicScenes126::check(time()<=$job['deadline'],'Zeitüberschreitung');
                [$scene,$rows,$targets]=$this->editScene127($test['editor'],$prod,$test['key'],$test['hash']);
                $result=$this->sceneExecute126($k,$scene,$rows,$state,'EDIT-Test',$targets,true);
                if($result!=='Warten')$actions+=count($state['history'][0]['sent']??[]);
            }catch(Throwable $e){
                unset($state['pending'][$k]);
                $this->sceneEvent126($state,$test['name']??$k,'EDIT-Test','Abgebrochen · '.$e->getMessage());
            }
        }
        return $actions;
    }

    private function sceneTick126(array $cat,array $rows,string $hash,array $mode,bool $allow):array
    {
        if(!IPS_SemaphoreEnter($this->sceneLock126(),100))return ['reason'=>'Szenensteuerung beschäftigt'];
        try{
            $scenes=IAHDynamicScenes126::scenes($cat);$state=$this->sceneState126($hash);
            $now=time();$items=[];$actions=0;$targets=$scenes?IAHDynamicScenes126::targets($rows):[];
            if($allow)$this->sceneButtons126($scenes,$targets);
            $armed=$this->ReadPropertyBoolean('SceneActions126');$auto=$armed&&$this->ReadPropertyBoolean('SceneAuto126');
            $groups=[];$feedback=[];
            if($allow&&array_filter(array_keys($state['pending']),static fn($k)=>str_starts_with($k,'edit:')))
                $actions+=$this->continueEditTests127($state,IAHLightingCatalog::resolve($this->ReadPropertyInteger('CatalogScriptID')));
            foreach($state['holds'] as $id=>$until)if($until<=$now)unset($state['holds'][$id]);
            foreach($state['verify'] as $key=>$check){
                if($now-$check['at']>300){unset($state['verify'][$key]);continue;}
                foreach($check['checks'] as $id=>[$name,$role,$sid]){
                    $v=IAHLightingCatalog::value((int)$sid);$expected=$check['writes'][$id];
                    $fresh=($v['updated']??0)>$check['at']&&$sid!==0;
                    $feedback[]=['name'=>$name,'role'=>$role,'id'=>$sid,'expected'=>$expected,'actual'=>$v['value']??null,'updated'=>$v['updated']??0,
                        'result'=>$role==='preset'?'Preset angefordert, keine unabhängige Rückmeldung':(!$fresh?'Keine neuere Meldung':(($v['value']??null)===$expected?'Wert stimmt überein':'Abweichung'))];
                }
            }
            foreach($scenes as $key=>$s){
                $item=['key'=>$key,'name'=>$s['name'],'trigger'=>$s['trigger'],'period'=>$s['period'],'enabled'=>$s['enabled'],'reason'=>'Manuell','count'=>count($s['lamps'])];
                try{
                    IAHDynamicScenes126::header($s,$rows);
                    $plan=IAHDynamicScenes126::plan($s,$targets,$s['trigger']!=='manual');
                    $item['plan']=$plan['writes'];$item['feeds']=$plan['feeds'];$item['targets']=$plan['names'];
                    $inputs=['mode'=>$mode['mode']??'unknown'];
                    foreach(['motion','lux'] as $k)if($s[$k]!==''){
                        $v=IAHLightingCatalog::value($rows[$s[$k]]['ids'][$k]);
                        IAHDynamicScenes126::check(IAHLightingCatalog::initialized($v)&&($k==='motion'?is_bool($v['value']):is_numeric($v['value'])),'Sensor unbekannt: '.$k);
                        $inputs[$k]=$v['value'];$item[$k.'Updated']=$v['updated'];
                    }
                    if(IAHDynamicScenes126::isPowerTrigger127($s))$inputs+=IAHDynamicScenes126::powerInputs127($s,$targets,[IAHLightingCatalog::class,'value']);
                    $item['inputs']=$inputs;
                    $item['rotation']=$s['rotation'];$item['shuffle']=$s['shuffle']??false;
                    $item['button']=$s['button'];$item['alexa']=$s['alexa'];
                    $item['supplyValues']=[];
                    foreach($plan['feeds'] as $sid=>$cmd)$item['supplyValues'][$sid]=IAHLightingCatalog::value($sid);
                    $item['holdUntil']=max(array_merge([0],array_intersect_key($state['holds'],$plan['feeds']+$plan['writes'])));
                    $item['condition']=$s['trigger']==='clock'?$s['clock']:($s['trigger']==='interval'?$s['minutes'].' min':($s['trigger']==='lux'?$s['limit'].' lx':$s['period']));
                    [$slot,$eligible]=IAHDynamicScenes126::trigger($s,$inputs,$now);
                    $prior=$state['previous'][$key]??null;
                    $powerTrigger=IAHDynamicScenes126::isPowerTrigger127($s);
                    // A falling edge must not re-trigger another still-powered feed.
                    if($powerTrigger)[$fire,$next]=IAHDynamicScenes126::powerEdge127($prior===null?null:(int)$prior,(int)$slot,$eligible);
                    else{$fire=$prior!==null&&$slot!==$prior&&$eligible;$next=$slot;}
                    if($allow)$state['previous'][$key]=$next;
                    $item['eligible']=$eligible;$item['wouldTrigger']=$fire;
                    $item['reason']=!$s['enabled']?'Entwurf':(!$armed?'Vorschau · Geräteaktionen gesperrt':($s['trigger']==='manual'?'Manuell':(!$auto?'Automatik gesperrt':(!$eligible?'Bedingung nicht erfüllt':($fire?'Auslösung':'Warte auf Wechsel')))));
                    if($fire&&(!$auto||!$s['enabled']))$item['reason'].=' · Auslöser erkannt';
                    if($item['holdUntil']>$now)$item['reason']='Manuelle Sperre bis '.date('H:i:s',$item['holdUntil']);
                    if(isset($state['pending'][$key])){
                        $job=$state['pending'][$key];$item['reason']='Warte auf Versorgung';
                        if($allow){
                            if($job['source']==='Automatik'&&!$eligible&&($s['trigger']!=='clock'||!IAHDynamicScenes126::trigger(array_replace($s,['trigger'=>'interval']),$inputs,$now)[1])){
                                unset($state['pending'][$key]);$item['reason']='Bedingung entfallen';
                                $this->sceneEvent126($state,$s['name'],'Automatik',$item['reason']);
                            }else{
                                $item['reason']=$this->sceneExecute126($key,$s,$rows,$state,$job['source'],$targets,true);
                                if($item['reason']!=='Warten')$actions+=count($state['history'][0]['sent']??[]);
                            }
                        }
                    }elseif($allow&&$auto&&$s['enabled']&&$fire){
                        $groups[$s['rotation']!==''?'group:'.$s['rotation']:$key][]=$key;
                    }
                }catch(Throwable $e){$item['reason']=$e->getMessage();if($allow)unset($state['pending'][$key]);}
                $items[$key]=$item;
            }
            $used=[];
            foreach($groups as $g=>$keys){
                $index=($state['rotation'][$g]??0)%count($keys);
                if(!empty($scenes[$keys[0]]['shuffle'])){
                    $choices=array_values(array_diff($keys,[$state['lastPick'][$g]??'']));
                    $key=$choices?$choices[random_int(0,count($choices)-1)]:$keys[0];
                }else $key=$keys[$index];
                $state['lastPick'][$g]=$key;$state['rotation'][$g]=$index+1;
                foreach($keys as $other)if($other!==$key)$items[$other]['reason']='Wechselgruppe · nächste Runde';
                $touched=array_filter(array_merge(array_keys($items[$key]['plan']),array_values($items[$key]['feeds'])));
                if(array_intersect($used,$touched)){$items[$key]['reason']='Gleichzeitige Belegung durch andere Szene';continue;}
                $used=array_merge($used,$touched);
                $items[$key]['reason']=$this->sceneExecute126($key,$scenes[$key],$rows,$state,'Automatik',$targets);
                $actions+=count($state['history'][0]['sent']??[]);
            }
            if($allow){$this->WriteAttributeString('SceneState126',IAHLightingCatalog::json($state));$this->scenePendingTimer128($state);}
            return ['items'=>array_values($items),'actionsEnabled'=>$armed,'autoEnabled'=>$auto,'deviceActions'=>$actions,
                'feedback'=>$feedback,'history'=>$state['history'],'holds'=>$state['holds'],'pending'=>$state['pending']];
        }catch(Throwable $e){return ['reason'=>$e->getMessage()];}
        finally{IPS_SemaphoreLeave($this->sceneLock126());}
    }

    private function sceneResults126(array $report):array
    {
        $list=static function(string $name,string $caption,array $labels,array $values):array{
            $cols=[];
            foreach($labels as $key=>$label)$cols[]=['name'=>$key,'caption'=>$label,'width'=>in_array($key,['reason','result'],true)?'auto':'145px','save'=>false];
            return ['type'=>'List','name'=>$name,'caption'=>$caption,'rowCount'=>7,'add'=>false,'delete'=>false,
                'columns'=>$cols,'values'=>array_map(static fn($v)=>array_intersect_key($v,$labels),$values)];
        };
        $feedback=$report['feedback']??[];
        foreach($feedback as &$v)foreach(['expected','actual'] as $k)$v[$k]=json_encode($v[$k]??null);
        unset($v);
        return [['type'=>'ExpansionPanel','caption'=>'Dynamische Lichtszenen · PROD','expanded'=>true,'items'=>[
            ['type'=>'Label','name'=>'SceneStatus126','caption'=>$report['reason']??('Szenen '.count($report['items']??[]).' · ausstehend '.count($report['pending']??[]).' · angeforderte Aktionen im Zyklus '.($report['deviceActions']??0))],
            $list('ScenePlans126','Auslöser und Sperren',['name'=>'Szene','period'=>'Profil','trigger'=>'Auslöser','count'=>'Lampen','reason'=>'Befund'],$report['items']??[]),
            $list('SceneEvents126','Letzte 30 Vorgänge',['time'=>'Zeit','name'=>'Szene','source'=>'Auslöser','result'=>'Ergebnis'],$report['history']??[]),
            $list('SceneFeedback126','Soll und letzte Rückmeldung',['name'=>'Lampe','role'=>'Funktion','id'=>'Variable','expected'=>'Soll','actual'=>'Ist','result'=>'Befund'],$feedback)
        ]]];
    }
}
