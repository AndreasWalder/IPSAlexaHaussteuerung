<?php
declare(strict_types=1);

/** Sillian: allow only objects from the verified pre-handover topology. */
trait IJSBlindCleanup
{
    private const RETIRED_LINKS=[
        10*1000+298=>[58*1000+284,35*1000+821],
        10*1000+752=>[43*1000+194,51*1000+8],
        11*1000+876=>[38*1000+506,24*1000+205],
        12*1000+653=>[33*1000+350,34*1000+513],
        12*1000+863=>[38*1000+506,15*1000+343],
        14*1000+831=>[29*1000+179,52*1000+410],
        15*1000+609=>[33*1000+350,47*1000+529],
        15*1000+692=>[39*1000+277,51*1000+8],
        15*1000+769=>[29*1000+179,26*1000+986],
        15*1000+837=>[12*1000+472,27*1000+589],
        15*1000+910=>[39*1000+977,51*1000+8],
        16*1000+954=>[33*1000+350,56*1000+114],
        17*1000+333=>[58*1000+284,51*1000+149],
        17*1000+883=>[12*1000+472,40*1000+42],
        18*1000+85=>[12*1000+472,22*1000+846],
        18*1000+355=>[38*1000+506,45*1000+760],
        19*1000+108=>[33*1000+350,17*1000+474],
        19*1000+971=>[38*1000+506,11*1000+992],
        20*1000+476=>[58*1000+284,42*1000+722],
        20*1000+702=>[12*1000+472,37*1000+478],
        20*1000+796=>[58*1000+284,57*1000+420],
        21*1000+92=>[38*1000+506,30*1000+161],
        21*1000+102=>[29*1000+179,35*1000+822],
        21*1000+150=>[12*1000+472,18*1000+187],
        21*1000+194=>[29*1000+179,25*1000+963],
        21*1000+427=>[12*1000+472,49*1000+760],
        21*1000+479=>[29*1000+179,18*1000+375],
        22*1000+178=>[25*1000+983,51*1000+8],
        24*1000+314=>[29*1000+179,35*1000+747],
        25*1000+944=>[15*1000+910,51*1000+8],
        25*1000+969=>[38*1000+506,17*1000+575],
        26*1000+969=>[38*1000+506,41*1000+876],
        27*1000+80=>[32*1000+695,51*1000+8],
        28*1000+18=>[58*1000+284,49*1000+78],
        28*1000+419=>[12*1000+472,55*1000+184],
        28*1000+955=>[33*1000+350,46*1000+535],
        29*1000+263=>[38*1000+506,46*1000+195],
        29*1000+344=>[58*1000+284,47*1000+665],
        30*1000+133=>[38*1000+506,31*1000+102],
        30*1000+585=>[38*1000+506,44*1000+825],
        30*1000+610=>[38*1000+506,20*1000+148],
        30*1000+930=>[46*1000+449,51*1000+8],
        31*1000+305=>[12*1000+472,27*1000+436],
        31*1000+754=>[30*1000+930,51*1000+8],
        32*1000+129=>[12*1000+472,17*1000+521],
        32*1000+928=>[12*1000+472,38*1000+949],
        33*1000+257=>[12*1000+472,20*1000+255],
        33*1000+813=>[27*1000+80,51*1000+8],
        34*1000+332=>[38*1000+506,14*1000+965],
        34*1000+497=>[58*1000+284,42*1000+811],
        36*1000+192=>[58*1000+284,48*1000+693],
        37*1000+220=>[19*1000+207,51*1000+8],
        37*1000+255=>[38*1000+506,33*1000+420],
        37*1000+823=>[29*1000+179,54*1000+199],
        39*1000+277=>[36*1000+166,51*1000+8],
        41*1000+33=>[33*1000+350,17*1000+80],
        41*1000+847=>[38*1000+506,36*1000+140],
        41*1000+874=>[50*1000+764,51*1000+8],
        42*1000+906=>[38*1000+506,54*1000+50],
        42*1000+952=>[58*1000+284,12*1000+290],
        43*1000+194=>[24*1000+211,51*1000+8],
        43*1000+699=>[33*1000+350,19*1000+514],
        43*1000+754=>[58*1000+284,50*1000+790],
        44*1000+363=>[29*1000+179,31*1000+287],
        45*1000+585=>[38*1000+506,27*1000+321],
        45*1000+624=>[22*1000+178,51*1000+8],
        46*1000+13=>[38*1000+506,48*1000+639],
        46*1000+149=>[38*1000+506,55*1000+666],
        46*1000+881=>[58*1000+284,51*1000+8],
        47*1000+238=>[38*1000+506,29*1000+49],
        47*1000+502=>[38*1000+506,43*1000+135],
        47*1000+535=>[58*1000+284,52*1000+276],
        47*1000+575=>[58*1000+284,43*1000+175],
        47*1000+594=>[38*1000+506,56*1000+988],
        48*1000+321=>[58*1000+284,46*1000+68],
        48*1000+739=>[33*1000+350,33*1000+366],
        49*1000+689=>[29*1000+179,36*1000+779],
        50*1000+92=>[29*1000+179,43*1000+658],
        50*1000+179=>[38*1000+506,32*1000+966],
        50*1000+764=>[19*1000+75,51*1000+8],
        50*1000+980=>[33*1000+350,40*1000+518],
        51*1000+376=>[38*1000+506,35*1000+153],
        51*1000+644=>[29*1000+179,19*1000+383],
        52*1000+104=>[12*1000+472,44*1000+65],
        52*1000+464=>[38*1000+506,30*1000+879],
        52*1000+543=>[37*1000+220,51*1000+8],
        53*1000+54=>[38*1000+506,43*1000+384],
        53*1000+291=>[58*1000+284,41*1000+889],
        53*1000+645=>[12*1000+472,29*1000+16],
        53*1000+824=>[12*1000+472,27*1000+96],
        54*1000+184=>[38*1000+506,23*1000+439],
        54*1000+780=>[33*1000+350,53*1000+516],
        55*1000+413=>[57*1000+644,51*1000+8],
        55*1000+802=>[33*1000+350,49*1000+510],
        57*1000+596=>[12*1000+472,31*1000+172],
        57*1000+644=>[10*1000+898,51*1000+8],
    ];
    private const OLD_MESSAGES=[
        12*1000+290=>[29*1000+16],
        17*1000+80=>[25*1000+963],
        17*1000+474=>[36*1000+779],
        19*1000+514=>[18*1000+375],
        33*1000+366=>[31*1000+287],
        34*1000+513=>[19*1000+383],
        35*1000+821=>[27*1000+589],
        40*1000+518=>[35*1000+822],
        41*1000+889=>[27*1000+96],
        42*1000+722=>[49*1000+760],
        42*1000+811=>[20*1000+255],
        43*1000+175=>[55*1000+184],
        46*1000+68=>[18*1000+187],
        46*1000+535=>[54*1000+199],
        47*1000+529=>[35*1000+747],
        47*1000+665=>[37*1000+478],
        48*1000+693=>[31*1000+172],
        49*1000+78=>[38*1000+949],
        49*1000+510=>[43*1000+658],
        50*1000+790=>[17*1000+521],
        51*1000+8=>[44*1000+65],
        51*1000+149=>[22*1000+846],
        52*1000+276=>[40*1000+42],
        53*1000+516=>[26*1000+986],
        56*1000+114=>[52*1000+410],
        57*1000+420=>[27*1000+436],
    ];

    private function cleanupStarted():bool
    {
        return $this->ReadAttributeString('CleanupState')!=='';
    }

    private function cleanupDone():bool
    {
        return $this->ReadAttributeString('CleanupState')==='done';
    }

    private function finalAudit(bool $beforeMove=false):array
    {
        $a=['at'=>time(),'state'=>'ok','actions'=>0,'links'=>0,'paused'=>0,'issues'=>[]];
        try{
            $snapshot=$this->houseSnapshot();
            $links=$this->visualBindings();
            $bridge=(int)$this->ReadAttributeString('HouseBridge');
            if(!$bridge||!IPS_ScriptExists($bridge)||IPS_GetParent($bridge)!==$this->InstanceID
                ||$bridge!==($snapshot['bridge']??0)||trim(str_replace("\r","",IPS_GetScriptContent($bridge)))!==trim($this->houseBridgeCode()))
                throw new RuntimeException('Eingangsskript ungültig');
            [$catalogId,$catalog]=$this->catalog();
            $routes=json_decode($this->VisualRoutes($catalogId),true,512,JSON_THROW_ON_ERROR);
            $a['alexa']=count($routes);
            if(count($routes)!==26)$a['issues'][]='Alexa-Routen unvollständig';
            foreach([14*1000+505=>59*1000+828,21*1000+716=>54*1000+819] as $tile=>$floor){
                if(!IPS_LinkExists($tile)||IPS_GetParent($tile)!==17*1000+858||IPS_GetLink($tile)['TargetID']!==$floor)
                    $a['issues'][]='Kachelverknüpfung #'.$tile;
            }
            $live=IAHJalousieCore::catalogRows($catalog);
            $rows=$this->mappings();
            $approved=json_decode($this->ReadAttributeString('Approvals'),true,512,JSON_THROW_ON_ERROR);
            $this->namedGroups();
            foreach(self::HOUSE_CHANNELS as $input=>$spec){
                $ref=$snapshot['refs'][$input]??'';
                $b=$links[$ref]??[];
                $m=$rows[$ref]??[];
                if(($live[$ref]['legacyAction']??0)!==$input||($m['legacyAction']??0)!==$input||
                    !IPS_VariableExists($input)||(!$beforeMove&&IPS_GetParent($input)!==$this->InstanceID)||
                    IPS_GetVariable($input)['VariableCustomAction']!==$bridge||
                    ($approved[$ref]??'')!==IAHJalousieCore::seal($m,[IAHJalousieRuntime::class,'metadata'])||
                    !$this->upVariable($m))$a['issues'][]='Kanal #'.$input;
                else ++$a['actions'];
                if(($b['input']??0)===$input&&($routes[$input]['control']??0)===($b['control']??-1)&&($b['link']??0)===$spec[9]&&IPS_LinkExists($spec[9])
                    &&IPS_GetParent($spec[9])===$b['parent']&&IPS_VariableExists($b['control'])
                    &&$this->GetIDForIdent($b['ident'])===$b['control']&&IPS_GetLink($spec[9])['TargetID']===$b['control']
                    &&$b['feedback']===$spec[6])++$a['links'];
                else $a['issues'][]='Verknüpfung #'.$spec[9];
            }
        }catch(Throwable $e){$a['issues'][]=$e->getMessage();}
        if($a['issues'])$a['state']='review';
        return $a;
    }

    private static function retiredObjects():array
    {
        $list=[];
        foreach(self::RETIRED_LINKS as $id=>[$parent,$target])$list[$id]=[6,$parent,$target];
        foreach(self::HOUSE_EVENTS as $id=>[$script,$source,$digest]){
            $list[$id]=[4,$script,$source];
            $list[$script]=[3,0,$digest];
        }
        foreach(self::HOUSE_CHANNELS as $input=>[$n,$parent,$auto,$action,$digest]){
            $list[$action]=[3,$input,$digest];
            $list[$auto]=[2,$parent,'ACTIVATED'];
            $list[$parent]=[1,12*1000+490,self::OLD_BLIND_MODULE];
        }
        foreach(self::OLD_MESSAGES as $id=>[$parent])$list[$id]=[2,$parent,'LAST_MESSAGE'];
        return $list;
    }

    private function cleanupRecord(int $id,array $spec):array
    {
        [$type,$parent,$expected]=$spec;
        $o=IPS_GetObject($id);
        if($o['ObjectType']!==$type||($parent&&IPS_GetParent($id)!==$parent))throw new RuntimeException("Objekt geändert #$id");
        $data=['name'=>IPS_GetName($id),'type'=>$type,'parent'=>IPS_GetParent($id),'ident'=>$o['ObjectIdent'],
            'position'=>$o['ObjectPosition']??0,'hidden'=>$o['ObjectIsHidden']??false,'info'=>$o['ObjectInfo']??'','icon'=>$o['ObjectIcon']??''];
        switch($type){
            case 6:
                $data['target']=IPS_GetLink($id)['TargetID'];
                if($data['target']!==$expected)throw new RuntimeException("Anderes Linkziel #$id");
                break;
            case 4:
                $data['event']=IPS_GetEvent($id);
                if($this->houseEvent($id))throw new RuntimeException("Ereignis aktiv #$id");
                break;
            case 3:
                $script=IPS_GetScript($id);
                if($this->officeHash($id)!==$expected||($script['ScriptType']??-1)!==0||
                    ($script['ScriptFile']??'')!==$id.'.ips.php'||IPS_GetScriptTimer($id)>0)
                    throw new RuntimeException("Skript geändert, extern oder zeitgesteuert #$id");
                $data['source']=IPS_GetScriptContent($id);
                if(!is_string($data['source'])||$data['source']==='')throw new RuntimeException("Skriptinhalt fehlt #$id");
                break;
            case 2:
                if($o['ObjectIdent']!==$expected)throw new RuntimeException("Variable geändert #$id");
                $data['variable']=IPS_GetVariable($id);
                if(($data['variable']['VariableCustomAction']??0)>1)throw new RuntimeException("Eigene Aktion an Altvariable #$id");
                $data['value']=GetValue($id);
                break;
            case 1:
                if(IPS_HasChanges($id))throw new RuntimeException("Ungespeicherte Änderung #$id");
                $data['configuration']=IPS_GetConfiguration($id);
                $data['module']=$expected;
                break;
        }
        return $data;
    }

    private static function cleanupReferences(string $source,array $targets):array
    {
        // Ignore the unrelated query parameter in the old weather HTML.
        $source=preg_replace('/;anc_id=[0-9]+;countday=undefined;/',';countday=undefined;',$source);
        preg_match_all('/(?<![0-9])([1-9][0-9]{4})(?![0-9])/D',$source,$hits);
        return array_intersect_key($targets,array_flip($hits[1]));
    }

    private function cleanupSavedPlan():array
    {
        $file=$this->ReadAttributeString('CleanupArchive');
        if(!$file||!is_file($file)||!hash_equals($this->ReadAttributeString('CleanupDigest'),hash_file('sha256',$file)))
            throw new RuntimeException('Sicherungsdatei fehlt oder wurde geändert.');
        return json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR)['plan'];
    }

    private function cleanupControllerInactive(array $spec):bool
    {
        [, $parent,$auto]=$spec;
        if(IPS_VariableExists($auto))return $this->oldController($spec)['state']==='inactive';
        // A previous attempt may have removed the two leaf variables but failed
        // to delete the now empty controller. Only the verified original backup
        // and an unchanged, still inactive controller can authorize resuming.
        if(!$this->cleanupStarted()||IPS_ObjectExists($auto)||IPS_GetChildrenIDs($parent))return false;
        $old=IPS_GetInstance($parent);
        if(($old['InstanceStatus']??0)!==104||strtoupper($old['ModuleInfo']['ModuleID']??'')!==self::OLD_BLIND_MODULE)return false;
        $saved=$this->cleanupSavedPlan()['objects'];
        $a=$saved[$auto]??[];
        if(($a['type']??null)!==2||($a['parent']??null)!==$parent||($a['ident']??null)!=='ACTIVATED'||($a['value']??null)!==false
            ||!isset($saved[$parent]))return false;
        return self::cleanupFingerprint(['objects'=>[$this->cleanupRecord($parent,[1,12*1000+490,self::OLD_BLIND_MODULE])]])
            ===self::cleanupFingerprint(['objects'=>[$saved[$parent]]]);
    }

    private function cleanupScan():array
    {
        $targets=self::retiredObjects();
        $objects=[];$problems=[];$keep=[];$changes=[];
        $resume=$this->cleanupStarted();
        $snapshot=$this->houseSnapshot();
        $links=$this->visualBindings();
        $rows=$this->mappings();
        [$prod,$catalog]=$this->catalog();
        $live=IAHJalousieCore::catalogRows($catalog);
        $this->namedGroups();
        if(count($rows)!==26||count($links)!==26||count($live)!==26)throw new RuntimeException('26 eindeutige Bindungen erforderlich.');
        if(!$resume&&$this->auditHandover()['state']!=='ok')throw new RuntimeException('Hausübernahme zuerst prüfen.');
        foreach(self::HOUSE_CHANNELS as $input=>$spec){
            $ref=$snapshot['refs'][$input]??'';
            if(($live[$ref]['legacyAction']??0)!==$input||($rows[$ref]['legacyAction']??0)!==$input||!$this->upVariable($rows[$ref])
                ||!IPS_VariableExists($input)||IPS_GetObject($input)['ObjectIdent']!==''
                ||!in_array(IPS_GetParent($input),[$spec[1],$this->InstanceID],true)
                ||IPS_GetVariable($input)['VariableCustomAction']!==($snapshot['bridge']??0))
                throw new RuntimeException("Eingang oder KNX-Kanal prüfen #$input");
            $keep[$input]=['title'=>$rows[$ref]['title'],'parent'=>IPS_GetParent($input),'link'=>$spec[9],'control'=>$links[$ref]['control']];
            if(IPS_InstanceExists($spec[1])){
                if(!$this->cleanupControllerInactive($spec))throw new RuntimeException('Controller aktiv oder verändert #'.$spec[1]);
            }elseif(!$resume)throw new RuntimeException('Controller fehlt #'.$spec[1]);
        }
        $audit=$this->finalAudit(true);
        if($audit['issues'])throw new RuntimeException(implode(', ',$audit['issues']));
        foreach($targets as $id=>$spec){
            if(!IPS_ObjectExists($id)){
                if(!$resume&&$spec[0]!==6)$problems[]="Fehlt #$id";
                continue;
            }
            $objects[$id]=$this->cleanupRecord($id,$spec);
            foreach(IPS_GetChildrenIDs($id) as $child){
                if(!isset($targets[$child])&&!isset($keep[$child]))$problems[]="Fremdes Kind #$child unter #$id";
            }
        }
        $targets=array_intersect_key($targets,$objects);
        foreach(IPS_GetObjectList() as $id){
            if(!$id||isset($targets[$id])||$id===$this->InstanceID)continue;
            $o=IPS_GetObject($id);
            $refs=[];$scan='';
            switch($o['ObjectType']){
                case 1:
                    $refs=IPS_GetReferenceList($id);
                    if(!is_array($refs))throw new RuntimeException("Referenzen nicht lesbar #$id");
                    $cfg=IPS_GetConfiguration($id);
                    if($id===27*1000+452&&strtoupper(IPS_GetInstance($id)['ModuleInfo']['ModuleID'])==='{9BC98F5F-A5F1-7980-D9C9-11C29B64F288}'){
                        $data=json_decode($cfg,true,512,JSON_THROW_ON_ERROR);
                        $ignore=json_decode($data['ignore_objects']??'[]',true,512,JSON_THROW_ON_ERROR);
                        $next=array_values(array_filter($ignore,static fn($r)=>($targets[$r['ObjectID']??0][0]??null)!==1));
                        if(count($next)!==count($ignore)){
                            if(IPS_HasChanges($id))throw new RuntimeException("Integrity-Check ungespeichert #$id");
                            $changes[$id]=['old'=>$data['ignore_objects'],'new'=>IAHLightingCatalog::json($next)];
                            $data['ignore_objects']=$changes[$id]['new'];
                            $refs=array_diff($refs,array_diff(array_column($ignore,'ObjectID'),array_column($next,'ObjectID')));
                            $cfg=IAHLightingCatalog::json($data);
                        }
                    }
                    // Modbus register addresses are not Symcon object IDs. Only
                    // omit these documented numeric fields on the exact module.
                    // Registered references and all other configuration remain checked.
                    if(strtoupper(IPS_GetInstance($id)['ModuleInfo']['ModuleID'])==='{CB197E50-273D-4535-8C91-BB35273E3CA5}'){
                        $data=json_decode($cfg,true,512,JSON_THROW_ON_ERROR);
                        foreach(['ReadAddress','WriteAddress'] as $field){
                            if(is_int($data[$field]??null))unset($data[$field]);
                        }
                        $cfg=IAHLightingCatalog::json($data);
                    }
                    $scan=$cfg;
                    break;
                case 2:
                    $v=IPS_GetVariable($id);
                    $refs=[$v['VariableAction'],$v['VariableCustomAction']];
                    break;
                case 3:
                    $file=basename(str_replace('\\','/',IPS_GetScript($id)['ScriptFile']??''));
                    if(preg_match('/^([0-9]+)\.ips\.php$/iD',$file,$match)&&isset($targets[(int)$match[1]]))
                        $problems[]="Geteilte Skriptdatei #$id";
                    $scan=IPS_GetScriptContent($id);
                    if(!is_string($scan))throw new RuntimeException("Skript nicht lesbar #$id");
                    break;
                case 4:
                    $ev=IPS_GetEvent($id);
                    $refs=[$ev['TriggerVariableID']??0,$ev['TriggerInstanceID']??0];
                    $scan=IAHLightingCatalog::json(array_intersect_key($ev,array_flip(['EventScript','EventAction','EventConditions','EventScheduleActions','EventGroups','EventTrigger','EventActionParameters','ScheduleGroups','ScheduleActions','TriggerValue'])));
                    break;
                case 6:$refs=[IPS_GetLink($id)['TargetID']];break;
            }
            $hit=array_intersect_key($targets,array_flip($refs))+self::cleanupReferences($scan,$targets);
            if($hit)$problems[]='#'.$id.' '.IPS_GetName($id).' → #'.implode(', #',array_keys($hit));
        }
        ksort($objects);ksort($keep);
        return compact('objects','keep','changes','problems');
    }

    private static function cleanupFingerprint(array $plan):string
    {
        foreach($plan['objects'] as &$item){
            unset($item['value'],$item['variable']['VariableChanged'],$item['variable']['VariableUpdated'],
                $item['event']['LastRun'],$item['event']['NextRun']);
        }
        unset($item);
        return hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR));
    }

    private function cleanupBackup(array $plan):string
    {
        $dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'JalousieBackups';
        if(!is_dir($dir)&&!mkdir($dir,0700))throw new RuntimeException('Sicherungsverzeichnis nicht verfügbar.');
        $file=$dir.DIRECTORY_SEPARATOR.'migration-'.$this->InstanceID.'-'.date('Ymd-His').'-'.bin2hex(random_bytes(5)).'.json';
        $inputs=[];
        foreach($plan['keep'] as $id=>$row)$inputs[$id]=['object'=>IPS_GetObject($id),'variable'=>IPS_GetVariable($id),'value'=>GetValue($id),'link'=>IPS_GetLink($row['link'])];
        $backup=['at'=>time(),'instance'=>$this->InstanceID,'plan'=>$plan,'inputs'=>$inputs,
            'configuration'=>IPS_GetConfiguration($this->InstanceID),'bridge'=>IPS_GetScriptContent((int)$this->ReadAttributeString('HouseBridge'))];
        foreach(['Approvals','HouseBackup','VisualBindings','LegacySlats','StrokeTimes','SceneControls'] as $key)$backup[$key]=$this->ReadAttributeString($key);
        $json=json_encode($backup,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $fp=fopen($file,'xb');
        if(!$fp)throw new RuntimeException('Sicherung nicht angelegt.');
        try{
            if(fwrite($fp,$json)!==strlen($json)||!fflush($fp))throw new RuntimeException('Sicherung unvollständig.');
        }finally{fclose($fp);}
        if(file_get_contents($file)!==$json)throw new RuntimeException('Sicherung nicht lesbar.');
        $this->WriteAttributeString('CleanupArchive',$file);
        $this->WriteAttributeString('CleanupDigest',hash('sha256',$json));
        return $file;
    }

    private function cleanupValidateArchive(array $plan):void
    {
        $saved=$this->cleanupSavedPlan();
        foreach($plan['keep'] as $input=>$row){
            if(($saved['keep'][$input]['link']??null)!==$row['link']||($saved['keep'][$input]['control']??null)!==$row['control'])
                throw new RuntimeException("Steuerung seit Sicherung geändert #$input");
        }
        foreach($plan['objects'] as $id=>$row){
            if(!isset($saved['objects'][$id])||
                self::cleanupFingerprint(['objects'=>[$row]])!==self::cleanupFingerprint(['objects'=>[$saved['objects'][$id]]]))
                throw new RuntimeException("Objekt seit Sicherung geändert #$id");
        }
        if($plan['changes']&&$plan['changes']!==$saved['changes'])throw new RuntimeException('Integrity-Check seit Sicherung geändert.');
    }

    private function cleanupDelete(array $plan):void
    {
        $specs=self::retiredObjects();
        $objects=$plan['objects'];
        // Delete confirmed leaves explicitly: Symcon refuses to delete nonempty instances.
        foreach([6,6,4,3,1] as $type){
            foreach($objects as $id=>$row){
                if($row['type']!==$type)continue;
                $children=IPS_GetChildrenIDs($id);
                if($type===6&&$children)continue;
                if($type===1&&array_filter($objects,static fn($r)=>$r['type']===6))
                    throw new RuntimeException('Weitere Links unter Altobjekten prüfen.');
                if($type===1){
                    foreach($children as $child){
                        if(($objects[$child]['type']??0)!==2||IPS_GetChildrenIDs($child))throw new RuntimeException("Unerwartetes Kind #$child");
                        $currentChild=$this->cleanupRecord($child,$specs[$child]);
                        if(self::cleanupFingerprint(['objects'=>[$currentChild]])!==self::cleanupFingerprint(['objects'=>[$objects[$child]]]))
                            throw new RuntimeException("Untervariable geändert #$child");
                    }
                    $old=IPS_GetInstance($id);
                    if($old['InstanceStatus']!==104||strtoupper($old['ModuleInfo']['ModuleID'])!==self::OLD_BLIND_MODULE)
                        throw new RuntimeException("Instanz geändert #$id");
                    foreach(self::HOUSE_CHANNELS as $item)if($item[1]===$id&&!$this->cleanupControllerInactive($item))
                        throw new RuntimeException("Automatik prüfen #$id");
                }elseif($children)throw new RuntimeException("Objekt hat Kinder #$id");
                $current=$this->cleanupRecord($id,$specs[$id]);
                if(self::cleanupFingerprint(['objects'=>[$current]])!==self::cleanupFingerprint(['objects'=>[$row]]))
                    throw new RuntimeException("Geändert #$id");
                if($type===1){
                    // Remove the information variable first, then ACTIVATED.
                    // In case of interruption an existing ACTIVATED is still
                    // checked as before; an empty instance uses its saved proof.
                    usort($children,static fn($a,$b)=>($specs[$a][2]==='ACTIVATED')<=>($specs[$b][2]==='ACTIVATED'));
                    foreach($children as $child){
                        $childRow=$this->cleanupRecord($child,$specs[$child]);
                        if(self::cleanupFingerprint(['objects'=>[$childRow]])!==self::cleanupFingerprint(['objects'=>[$objects[$child]]])
                            ||($childRow['ident']==='ACTIVATED'&&$childRow['value']!==false)||IPS_GetChildrenIDs($child))
                            throw new RuntimeException("Untervariable geändert #$child");
                        if(!IPS_DeleteVariable($child)||IPS_ObjectExists($child))
                            throw new RuntimeException("Untervariable konnte nicht gelöscht werden #$child");
                        unset($objects[$child]);
                    }
                    $old=IPS_GetInstance($id);
                    if(IPS_GetChildrenIDs($id)||($old['InstanceStatus']??0)!==104||strtoupper($old['ModuleInfo']['ModuleID']??'')!==self::OLD_BLIND_MODULE)
                        throw new RuntimeException("Instanz nicht leer oder verändert #$id");
                }
                $ok=match($type){
                    6=>IPS_DeleteLink($id),4=>IPS_DeleteEvent($id),
                    3=>IPS_DeleteScript($id,true),1=>IPS_DeleteInstance($id)
                };
                if(!$ok||IPS_ObjectExists($id))throw new RuntimeException("Löschen fehlgeschlagen #$id");
                unset($objects[$id]);
            }
        }
        foreach($objects as $id=>$row)if(IPS_ObjectExists($id))throw new RuntimeException("Restobjekt prüfen #$id");
    }

    public function CleanLegacy(string $operation,string $token):string
    {
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            if($this->cleanupDone())return 'Bereinigung bereits abgeschlossen.';
            if(!in_array($operation,['preview','commit'],true)||$this->houseModeState()!=='manual'||IPS_HasChanges($this->InstanceID)
                ||!$this->ReadPropertyBoolean('Active')||!$this->ReadPropertyBoolean('ControlEnabled')
                ||json_decode($this->GetBuffer('Queue'),true)||json_decode($this->GetBuffer('EndChecks'),true))
                throw new RuntimeException('Manuelle Hausübernahme, gespeicherte Einstellungen und Stillstand erforderlich.');
            $plan=$this->cleanupScan();
            if($this->cleanupStarted())$this->cleanupValidateArchive($plan);
            $seal=self::cleanupFingerprint($plan);
            if($operation==='preview'){
                $list=[];
                $labels=[1=>'Controller',2=>'Instanzvariable',3=>'Skript',4=>'Ereignis',6=>'Altlink'];
                foreach($plan['objects'] as $id=>$row)$list[]=['id'=>$id,'name'=>$row['name'],'kind'=>$labels[$row['type']],'action'=>'Entfernen'];
                foreach($plan['keep'] as $id=>$row){
                    $list[]=['id'=>$id,'name'=>$row['title'],'kind'=>'Eingang','action'=>'ID behalten'];
                    $list[]=['id'=>$row['link'],'name'=>$row['title'],'kind'=>'Visualisierung','action'=>'Behalten'];
                }
                $this->SetBuffer('CleanupPreview',IAHLightingCatalog::json(['rows'=>$list,'at'=>time(),'token'=>$seal,
                    'issues'=>$plan['problems'],'count'=>count($plan['objects']),'integrity'=>array_keys($plan['changes'])]));
                return 'Vorschau gespeichert. '.count($plan['problems']).' Hindernisse.';
            }
            $preview=json_decode($this->GetBuffer('CleanupPreview'),true)?:[];
            if($plan['problems']||!$token||$token!==($preview['token']??'')||!hash_equals($seal,$token)||time()-($preview['at']??0)>900)
                throw new RuntimeException('Vorschau abgelaufen, geändert oder blockiert. Erneut prüfen.');
            $this->SetBuffer('CleanupPreview','');
            if(!$this->cleanupStarted())$this->cleanupBackup($plan);
            $this->cleanupValidateArchive($plan);
            $this->WriteAttributeString('CleanupState','migrating');
            if(!$this->cleanupStarted())throw new RuntimeException('Migrationsstatus nicht gespeichert.');
            foreach($plan['keep'] as $id=>$row){
                if(IPS_GetParent($id)!==$this->InstanceID&&!IPS_SetParent($id,$this->InstanceID))
                    throw new RuntimeException("Verschieben fehlgeschlagen #$id");
            }
            if($this->finalAudit()['state']!=='ok')throw new RuntimeException('Verknüpfungen nach Verschieben prüfen.');
            foreach($plan['changes'] as $id=>$change){
                if(IPS_HasChanges($id)||IPS_GetProperty($id,'ignore_objects')!==$change['old'])throw new RuntimeException('Ausnahmen geändert.');
                IPS_SetProperty($id,'ignore_objects',$change['new']);
                IPS_ApplyChanges($id);
                if(IPS_HasChanges($id)||IPS_GetProperty($id,'ignore_objects')!==$change['new'])throw new RuntimeException('Ausnahmen prüfen.');
            }
            $again=$this->cleanupScan();
            $this->cleanupValidateArchive($again);
            if($again['problems']||$again['changes']||array_keys($again['objects'])!==array_keys($plan['objects']))
                throw new RuntimeException('Abhängigkeiten vor dem Löschen geändert. Vorschau wiederholen.');
            if($this->finalAudit()['state']!=='ok')throw new RuntimeException('Steuerwege geändert.');
            $this->cleanupDelete($again);
            if($this->finalAudit()['state']!=='ok')throw new RuntimeException('Abschlusskontrolle fehlgeschlagen.');
            $snapshot=$this->houseSnapshot();
            $this->WriteAttributeString('HouseBackup',IAHLightingCatalog::json(array_intersect_key($snapshot,['refs'=>true,'bridge'=>true])));
            $this->WriteAttributeString('LegacySlats','[]');
            $this->WriteAttributeString('CleanupState','done');
            if(!$this->cleanupDone())throw new RuntimeException('Abschlussstatus nicht gespeichert.');
            return 'Abgeschlossen. 26 Eingänge und 26 aktive Verknüpfungen geprüft. Sicherung: '.$this->ReadAttributeString('CleanupArchive');
        }catch(Throwable $e){
            $this->SetBuffer('CleanupPreview','');
            return ($this->cleanupStarted()?'Migration unterbrochen. Vorschau wiederholen. ':'Abgebrochen. ').$e->getMessage();
        }finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    private function cleanupForm():array
    {
        $p=json_decode($this->GetBuffer('CleanupPreview'),true)?:[];
        $items=[['type'=>'Label','caption'=>'Die 26 Eingangs-IDs und aktiven Links bleiben erhalten. Keine Testfahrt.']];
        if($this->cleanupStarted())$items[]=['type'=>'Label','caption'=>($this->cleanupDone()?'Abgeschlossen':'Unterbrochen').' · Sicherung: '.$this->ReadAttributeString('CleanupArchive')];
        if(!$this->cleanupDone()){
            $items[]=['type'=>'Button','caption'=>'Abhängigkeiten und Löschliste prüfen','onClick'=>'echo IJS_CleanLegacy($id, "preview", ""); IJS_RefreshConfigurationForm($id);'];
            if($p){
                $items[]=['type'=>'Label','caption'=>$p['count'].' Altobjekte · '.count($p['issues']).' Hindernisse'.($p['integrity']?' · Ausnahmen der Altcontroller im Integrity-Check entfernen':'')];
                foreach(array_slice($p['issues'],0,30) as $issue)$items[]=['type'=>'Label','caption'=>$issue];
                $items[]=['type'=>'List','rowCount'=>10,'add'=>false,'delete'=>false,'columns'=>[
                    ['name'=>'id','caption'=>'ID','width'=>'85px'],['name'=>'kind','caption'=>'Typ','width'=>'145px'],
                    ['name'=>'name','caption'=>'Objekt','width'=>'auto'],['name'=>'action','caption'=>'Aktion','width'=>'140px']],'values'=>$p['rows']];
                $items[]=['type'=>'Button','caption'=>'Sichern und endgültig bereinigen','enabled'=>!$p['issues'],
                    'confirm'=>'Stillstand und geprüfte Liste bestätigen. Eingänge verschieben und die aufgeführten Altobjekte dauerhaft löschen? Keine automatische Rückkehr.',
                    'onClick'=>'echo IJS_CleanLegacy($id, "commit", "'.$p['token'].'"); IJS_RefreshConfigurationForm($id);'];
            }
        }
        return ['type'=>'ExpansionPanel','expanded'=>true,'caption'=>'Alte Jalousiesteuerung bereinigen','items'=>$items];
    }
}
