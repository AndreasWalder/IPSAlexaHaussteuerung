<?php
declare(strict_types=1);
require_once __DIR__.'/JalousieCore.php';
require_once __DIR__.'/LightingCatalog.php';

/** Read-only IP-Symcon adapter. No action or bus request is performed here. */
final class IAHJalousieRuntime
{
    public static function metadata(int $id): array
    {
        if($id<=0||!IPS_VariableExists($id))return [];
        try{
            $v=IPS_GetVariable($id);$parent=IPS_GetParent($id);
            $instance=IPS_InstanceExists($parent)?IPS_GetInstance($parent):[];
            $module=strtoupper((string)($instance['ModuleInfo']['ModuleID']??''));
            $c=$instance?(json_decode(IPS_GetConfiguration($parent),true)?:[]):[];
            $ga='';
            if(isset($c['Address1'],$c['Address2'],$c['Address3'])){
                $a=(int)$c['Address1'];$b=(int)$c['Address2'];$d=(int)$c['Address3'];
                if($a>=0&&$a<=31&&$b>=0&&$b<=7&&$d>=0&&$d<=255)$ga="$a/$b/$d";
            }
            // KNX Shutter holds several role-specific Address1/2/3 triplets.
            // Collect only valid configured GAs; never infer channels from names.
            $addresses=$ga!==''?[$ga]:[];
            foreach($c as $key=>$value){
                if(is_string($value)&&preg_match('/^(?:Group)?Address[0-9]*$/i',(string)$key)&&preg_match('/^\d{1,2}\/\d\/\d{1,3}$/D',$value))$addresses[]=$value;
                if(!preg_match('/^(.*Address)1$/D',(string)$key,$match))continue;
                $parts=[];foreach([1,2,3] as $n){$x=$c[$match[1].$n]??null;if(!is_int($x)&&!(is_string($x)&&ctype_digit($x))){$parts=[];break;}$parts[]=(int)$x;}
                if(count($parts)===3&&$parts!==[0,0,0]&&$parts[0]>=0&&$parts[0]<=31&&$parts[1]>=0&&$parts[1]<=7&&$parts[2]>=0&&$parts[2]<=255)$addresses[]=implode('/',$parts);
            }
            return ['addresses'=>array_values(array_unique($addresses)),'parent'=>$parent,'module'=>$module,'type'=>(int)($v['VariableType']??-1),
                'action'=>(int)($v['VariableAction']??0),'customAction'=>(int)($v['VariableCustomAction']??0),
                'dimension'=>(int)($c['Dimension']??0),'ga'=>$ga,'receive'=>($c['CapabilityReceive']??false)===true,
                'write'=>($c['CapabilityWrite']??false)===true,'emulated'=>($c['EmulateStatus']??false)===true];
        }catch(Throwable $e){return [];}
    }

    public static function read(int $id): array
    {
        if($id<=0||!IPS_VariableExists($id))return ['available'=>false];
        try{
            $v=IPS_GetVariable($id);$value=GetValue($id);$updated=(int)($v['VariableUpdated']??0);
            if((!is_bool($value)&&!is_int($value)&&!is_float($value))||$updated<=0||$updated>time()+60)return ['available'=>false,'updated'=>$updated];
            return ['available'=>true,'value'=>$value,'updated'=>$updated,'changed'=>(int)($v['VariableChanged']??0)];
        }catch(Throwable $e){return ['available'=>false];}
    }

    private static function script(int $id): int
    {
        if($id<=0||!IPS_VariableExists($id))return 0;
        $v=IPS_GetVariable($id);$script=(int)($v['VariableCustomAction']??0);
        return $script>0&&IPS_ScriptExists($script)?$script:0;
    }

    private static function floor(int $id): string
    {
        for($i=0;$id>0&&$i<12;$i++){
            $name=IPS_GetName($id);
            if(preg_match('/^(EG|OG|KG|UG)\b/i',$name,$m))return strtoupper($m[1])==='UG'?'KG':strtoupper($m[1]);
            if(preg_match('/^(Erdgeschoss|Obergeschoss|Keller|Untergeschoss)\b/iu',$name,$m))
                return match(strtolower($m[1])){'erdgeschoss'=>'EG','obergeschoss'=>'OG',default=>'KG'};
            $id=IPS_GetParent($id);
        }
        return '';
    }

    public static function discover(array $catalog,int $shadeVariable=0,bool $search=true): array
    {
        $base=IAHJalousieCore::catalogRows($catalog);
        $members=[];$choices=[];$actionIds=array_column($base,'legacyAction');
        if($search&&$shadeVariable===0){
            foreach(IPS_GetVariableList() as $var){
                if(!preg_match('/beschattung/i',IPS_GetName($var)))continue;
                $script=self::script($var);if(!$script)continue;
                $candidate=IAHJalousieCore::legacyShade(IPS_GetScriptContent($script));
                if(count($candidate)>0&&!array_diff(array_keys($candidate),$actionIds))$choices[]=$var;
                if(count($choices)>1)break;
            }
            if(count($choices)===1)$shadeVariable=$choices[0];
        }
        if($shadeVariable>0&&($script=self::script($shadeVariable))){
            $candidate=IAHJalousieCore::legacyShade(IPS_GetScriptContent($script));
            if($candidate&&!array_diff(array_keys($candidate),$actionIds))$members=$candidate;
        }
        $rows=[];
        foreach($base as $ref=>$row){
            $script=self::script($row['legacyAction']);
            $roles=$script?IAHJalousieCore::legacyRoles(IPS_GetScriptContent($script)):[];
            if($row['floor']==='')$row['floor']=self::floor($roles['positionSet']??$row['legacyAction']);
            $rows[$ref]=IAHJalousieCore::defaults($row,$roles,$members,$script);
        }
        return ['rows'=>$rows,'shadeVariable'=>$members?$shadeVariable:0,'legacyShadeCount'=>count($members)];
    }

    /** Reject shared actuator bindings; a group GA must not be sent once per device. */
    public static function duplicates(array $rows,callable $metadata): array
    {
        $seen=[];$bad=[];$feedback=[];
        foreach($rows as $m)foreach(['positionFeedback','tiltFeedback','door','lock'] as $role){
            $id=IAHJalousieCore::id($m[$role]??0);if(!$id)continue;
            $ga=$metadata($id)['ga']??'';
            foreach(array_filter(['id:'.$id,$ga!==''?'ga:'.$ga:'']) as $key)$feedback[$key][$m['ref']]=true;
        }
        foreach($rows as $m)foreach(['positionSet','tiltSet','stop'] as $role){
            $id=IAHJalousieCore::id($m[$role]??0);if(!$id)continue;
            $ga=$metadata($id)['ga']??'';
            foreach(array_filter(['id:'.$id,$ga!==''?'ga:'.$ga:'']) as $key){
                if(isset($feedback[$key])){$bad[$m['ref']]=true;foreach($feedback[$key] as $ref=>$unused)$bad[$ref]=true;}
                if(isset($seen[$key])){$bad[$m['ref']]=true;$bad[$seen[$key]]=true;}
                else $seen[$key]=$m['ref'];
            }
        }
        return $bad;
    }
}
