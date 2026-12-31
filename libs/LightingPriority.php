<?php
declare(strict_types=1);

/** KNX DPT 2 contains a function value and a priority/control bit. Both are read-only here. */
final class IAHLightingPriority
{
    private const MODULE='{434A6354-235F-4484-8883-9FF30616E3FB}';
    public const SOURCES=[
        10*1000+517=>[16*1000+254,'1/4/56','OG Kinderzimmer klein Deckenlicht'],
        44*1000+17=>[47*1000+850,'1/4/11','OG Kinderzimmer groß Schreibtischlampe'],
        50*1000+93=>[57*1000+772,'4/2/3','EG WC Lüfter stark'],
        41*1000+827=>[28*1000+641,'1/4/47','OG WC Deckenlicht'],
    ];

    public static function valid(int $id,int $priority,string $ga): bool
    {
        if(!IPS_VariableExists($id)||!IPS_VariableExists($priority))return false;
        $p=IPS_GetParent($id);
        if(IPS_GetParent($priority)!==$p||!IPS_InstanceExists($p)||strcasecmp((string)(IPS_GetInstance($p)['ModuleInfo']['ModuleID']??''),self::MODULE)!==0)return false;
        if((IPS_GetVariable($id)['VariableType']??-1)!==0||(IPS_GetVariable($priority)['VariableType']??-1)!==0
            ||(IPS_GetObject($id)['ObjectIdent']??'')!=='Value1'||(IPS_GetObject($priority)['ObjectIdent']??'')!=='Value0')return false;
        $c=json_decode((string)IPS_GetConfiguration($p),true)?:[];
        return isset($c['Address1'],$c['Address2'],$c['Address3'])&&implode('/',[$c['Address1'],$c['Address2'],$c['Address3']])===$ga&&($c['CapabilityReceive']??false)===true;
    }

    /** Do not infer the physical state from the last command, even when priority is set. */
    public static function evaluate(array $function,array $priority): array
    {
        $known=($function['available']??false)&&is_bool($function['value']??null)&&(int)($function['updated']??0)>0;
        $pKnown=($priority['available']??false)&&is_bool($priority['value']??null)&&(int)($priority['updated']??0)>0;
        $coherent=$known&&$pKnown&&abs((int)$function['updated']-(int)$priority['updated'])<=2;
        $forced=$coherent?$priority['value']:null;
        $reason=$forced===null?'DPT2: Priorität nicht zeitgleich bestätigt':($forced?'DPT2: Zwangsführung aktiv':'DPT2: keine Zwangsführung');
        if(!$known)return ['available'=>false,'quality'=>'unknown','priority'=>null,'reason'=>'DPT2: Funktionswert noch nicht bestätigt'];
        return array_replace($function,['quality'=>'priority_feedback','priority'=>$forced,'reason'=>$reason]);
    }

    public static function status(int $id,callable $read): ?array
    {
        if(!isset(self::SOURCES[$id])||!function_exists('IPS_GetParent'))return null;
        [$p,$ga]=self::SOURCES[$id];
        if(!self::valid($id,$p,$ga))return ['available'=>false,'quality'=>'unknown','priority'=>null,'reason'=>'DPT2: Instanz/GA/Variablen prüfen'];
        return self::evaluate($read($id),$read($p))+['priorityId'=>$p,'ga'=>$ga];
    }

    public static function review(callable $read): array
    {
        $out=[];
        foreach(self::SOURCES as $id=>[$p,$ga,$title]){
            $status=self::status($id,$read)??[];
            $out[]=['title'=>$title,'ga'=>$ga,'statusId'=>$id,'priorityId'=>$p,'status'=>$status];
        }
        return $out;
    }
}
