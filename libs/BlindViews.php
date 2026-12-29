<?php
declare(strict_types=1);

trait IAHBlindViews
{
    // One link per device. Both the category-based WebFront and Tile Home use these floor instances.

    private function visualBindings():array
    {
        return json_decode($this->ReadAttributeString('VisualBindings'),true,512,JSON_THROW_ON_ERROR);
    }

    private function saveBindings(array $bindings):void
    {
        $this->WriteAttributeString('VisualBindings',IAHLightingCatalog::json($bindings));
    }

    private function visualRestore(string $ref):void
    {
        $bindings=$this->visualBindings();
        if(!isset($bindings[$ref]))return;
        $b=$bindings[$ref];
        if(!IPS_LinkExists($b['link'])||IPS_GetParent($b['link'])!==$b['parent']||!IPS_VariableExists($b['input']))
            throw new RuntimeException('Gesicherte Visualisierungsverknüpfung prüfen.');
        $current=IPS_GetLink($b['link'])['TargetID'];
        if($current===$b['control'])IPS_SetLinkTargetID($b['link'],$b['input']);
        if(IPS_GetLink($b['link'])['TargetID']!==$b['input'])throw new RuntimeException('Geändertes Linkziel bleibt erhalten.');
        unset($bindings[$ref]);
        $this->saveBindings($bindings);
    }

    private function visualSync(array $m,array $item,array $live,bool $office,bool $native):array
    {
        $ref=$m['ref'];$all=$this->visualBindings();$b=$all[$ref]??null;
        $parent=self::VIEW_PARENTS[$m['floor']??'']??0;
        $input=$m['legacyAction'];$ident='Blind'.substr($ref,0,20);
        $info=['input'=>$input,'feedback'=>$m['positionFeedback'],'floorParent'=>$parent];
        if(!$parent||!$input||!IPS_VariableExists($input)||!IPS_InstanceExists($parent)
            ||IPS_GetParent($parent)!==14*1000+818||($live['legacyAction']??0)!==$input||($live['floor']??'')!==$m['floor'])
            return $info+['state'=>'source_mismatch'];
        if($b&&($b['parent']!==$parent||$b['input']!==$input))return $info+['state'=>'binding_changed'];
        $links=[];
        foreach(IPS_GetChildrenIDs($parent) as $id){
            if(!IPS_LinkExists($id))continue;
            $target=IPS_GetLink($id)['TargetID'];
            if($target===$input||($b&&$target===$b['control']))$links[]=$id;
        }
        if(count($links)!==1||($b&&$b['link']!==$links[0]))return $info+['state'=>'link_missing_or_ambiguous'];
        $info['link']=$links[0];
        // Keep existing linked controls informative while the command path stays blocked.
        if(!$office&&!$native&&$b&&isset($item['windHoldLabel'])&&$this->GetIDForIdent($ident)===$b['control']
            &&IPS_GetLink($b['link'])['TargetID']===$b['control']){
            $label=preg_replace_callback('/Windwartezeit (\d+):(\d+)/',static fn($m)=>'Windwartezeit ca. '.((int)$m[1]+((int)$m[2]>0?1:0)).' Min.',$item['windHoldLabel']?:'Gesperrt');
            $name=$m['title'].' · '.$label;
            if(IPS_GetName($b['control'])!==$name)IPS_SetName($b['control'],$name);
        }
        if(!$office&&!$native)return $info+['state'=>$b?'blocked':'legacy'];
        $profile=!empty($m['tiltSet'])?'Jalousie_Steuerung':'Rolladen_Steuerung';
        if(!IPS_VariableProfileExists($profile))return $info+['state'=>'profile_missing'];
        $name=$m['title'].' · '.(is_int($item['position']??null)?$item['position'].' %':'unbekannt');
        if(!$b){
            $this->RegisterVariableInteger($ident,$name,$profile,100+$m['legacyAction']%1000);
            $this->EnableAction($ident);
            $control=$this->GetIDForIdent($ident);
            if(!$control)return $info+['state'=>'control_missing'];
            $b=['input'=>$input,'feedback'=>$m['positionFeedback'],'parent'=>$parent,'link'=>$links[0],'control'=>$control,'ident'=>$ident,'office'=>$office];
            $all[$ref]=$b;$this->saveBindings($all);
        }
        if($b['office']!==$office||$this->GetIDForIdent($ident)!==$b['control'])return $info+['state'=>'control_changed'];
        if(IPS_GetLink($b['link'])['TargetID']===$input)IPS_SetLinkTargetID($b['link'],$b['control']);
        if(IPS_GetLink($b['link'])['TargetID']!==$b['control'])return $info+['state'=>'link_changed'];
        if(IPS_GetName($b['control'])!==$name)IPS_SetName($b['control'],$name);
        $pos=$item['position']??null;
        if(is_int($pos)&&$this->GetValue($ident)!==$pos)$this->SetValue($ident,$pos);
        return $info+['state'=>'linked','control'=>$b['control'],'ident'=>$ident,'office'=>$office];
    }

    public function VisualRoutes(int $catalogId):string
    {
        $routes=[];
        $all=$this->visualBindings();
        if(!$all)return '[]';
        [$id,$catalog]=$this->catalog();
        if($id!==$catalogId)return '[]';
        $live=IAHJalousieCore::catalogRows($catalog);
        $wind=json_decode($this->GetBuffer('WindState'),true)?:[];
        $now=time();
        $stale=$now-($wind['at']??0)>25||($wind['at']??0)>$now;
        $house=$this->houseModeState()==='manual';
        foreach($all as $ref=>$b){
            if(($live[$ref]['legacyAction']??0)!==$b['input'])continue;
            $routes[$b['input']]=['control'=>$b['control'],'feedback'=>$b['feedback'],'office'=>$b['office']];
            if(($house||$b['office'])&&($stale||($wind['alarm']??true))){
                $routes[$b['input']]['windHold']=$stale?'Winddaten fehlen oder sind veraltet.':
                    (in_array('calm_wait',$wind['reason']??[],true)?'Die Windwartezeit läuft noch.':'Der Windschutz ist aktiv.');
            }
        }
        return IAHLightingCatalog::json($routes);
    }

    private function visualCommand(string $ident,int $value):void
    {
        foreach($this->visualBindings() as $ref=>$b){
            if($b['ident']!==$ident)continue;
            if(!$this->ReadPropertyBoolean('Active')||!isset(self::VIEW_COMMANDS[$value])||!IPS_LinkExists($b['link'])
                ||IPS_GetLink($b['link'])['TargetID']!==$b['control']||$this->GetIDForIdent($ident)!==$b['control'])
                throw new RuntimeException('Jalousieverknüpfung oder Befehl ungültig.');
            if($b['office']){
                if(($this->officeBackup()['ref']??'')!==$ref||!$this->OfficeInput($value))throw new RuntimeException('Büro-Befehl abgelehnt.');
                return;
            }
            $result=$this->ExecuteScene('DEVICE:'.$ref,self::VIEW_COMMANDS[$value]);
            if(!str_ends_with($result,'Aufträge vorgemerkt (noch nicht bestätigt).'))throw new RuntimeException($result);
            return;
        }
        throw new RuntimeException('Keine aktive Einzelübernahme.');
    }
}
