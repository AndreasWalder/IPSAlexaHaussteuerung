<?php
declare(strict_types=1);
require_once __DIR__.'/JalousieRuntime.php';

/** A migration is a permutation of complete, existing catalog feedback bundles.
 * A matching GA is a proposal, not proof of physical identity. No scripts or actuators executed. */
final class IAHJalousieMigration
{
    private const ROLES=['position'=>'catalogPosition','tilt'=>'catalogTilt','status'=>'catalogStatus'];
    private static function entry(array $catalog,array $path): array
    {
        foreach($path as $key){if(!is_array($catalog[$key]??null))return [];$catalog=$catalog[$key];}
        return $catalog;
    }
    private static function bundle(array $row): array
    {
        $out=[];foreach(self::ROLES as $role=>$key)$out[$role]=(int)($row[$key]??0);return $out;
    }
    private static function validBundle(array $row,callable $meta): bool
    {
        $b=self::bundle($row);$parent=$meta($b['position'])['parent']??0;
        if(!$parent||(!$b['position']))return false;
        // Only existing typed AI bindings are supported by this automatic permutation.
        foreach($b as $id)if($id&&($meta($id)['parent']??0)!==$parent)return false;
        return count(array_filter($b))===count(array_unique(array_filter($b)));
    }
    public static function preview(array $catalog,array $rows,callable $meta): array
    {
        $index=[];$audits=[];$candidates=[];$items=[];
        foreach($rows as $ref=>$r){
            $a=IAHJalousieCore::channelAudit($r,$meta);$audits[$ref]=$a;
            if(count($a['catalogCommandGAs'])===1)$index[$a['catalogCommandGAs'][0]][]=$ref;
        }
        foreach($rows as $ref=>$r){
            $a=$audits[$ref];if($a['state']!=='channel_mismatch')continue;
            $donors=$index[$a['commandGA']]??[];$donor=count($donors)===1?$donors[0]:null;
            $entry=self::entry($catalog,$r['path']??[]);
            $items[$ref]=['ref'=>$ref,'title'=>$r['title'],'room'=>$r['room'],'expected'=>$a['commandGA'],'actual'=>implode(', ',$a['catalogCommandGAs']),
                'old'=>self::bundle($r),'new'=>$donor!==null?self::bundle($rows[$donor]):null,'directPosition'=>(int)($r['positionFeedback']??0),'state'=>'manual','note'=>'Kein eindeutiger vollständiger geschlossener Zuordnungstausch'];
            if($donor===null||$donor===$ref||!self::validBundle($r,$meta)||!self::validBundle($rows[$donor],$meta)||!is_array($entry['ai']['variables']??null))continue;
            // Refuse conflicting legacy aliases instead of silently changing other routing fields.
            foreach(['lesen','posRead','statusId','tiltId'] as $alias)if(!empty($entry[$alias]))continue 2;
            $old=self::bundle($r);$new=self::bundle($rows[$donor]);
            if(array_keys(array_filter($old))!==array_keys(array_filter($new)))continue;
            foreach($old as $role=>$id)if($id&&IAHJalousieCore::id($entry['ai']['variables'][$role]??0)!==$id)continue 2;
            $candidates[$ref]=$donor;
        }
        // Only closed cycles: no orphan, duplicate or incomplete winter-garden chain.
        $accepted=[];
        foreach($candidates as $ref=>$next){
            $seen=[];$node=$ref;
            while(isset($candidates[$node])&&!isset($seen[$node])){$seen[$node]=true;$node=$candidates[$node];}
            if($node!==$ref||count($seen)<2)continue;
            foreach($seen as $key=>$unused)$accepted[$key]=$candidates[$key];
        }
        // All affected IDs must be unique in the current inventory, including outside of the cycle.
        $counts=[];foreach($rows as $row)foreach(self::bundle($row) as $id)if($id)$counts[$id]=($counts[$id]??0)+1;
        foreach($accepted as $ref=>$donor)foreach(self::bundle($rows[$ref]) as $id)if($id&&($counts[$id]??0)!==1){$accepted=[];break 2;}
        $changes=[];
        foreach($accepted as $ref=>$donor){
            $items[$ref]['state']='proposal';$items[$ref]['note']='Geschlossener KNX-Kanaltausch; Position, Lamelle und Status gemeinsam';
            $changes[$ref]=['path'=>$rows[$ref]['path'],'old'=>self::bundle($rows[$ref]),'new'=>self::bundle($rows[$donor])];
        }
        // ETS West 1 is an unused external bundle, West together (18) is not an individual channel.
        $garden=self::garden($catalog,$rows,$meta,$counts,$audits);
        foreach($garden as $ref=>$change){
            $items[$ref]['state']='proposal';$items[$ref]['new']=$change['new'];
            $items[$ref]['note']='ETS Wintergarten: vier Einzelkanäle gemeinsam, Sammeladresse 18 entfällt';
            $changes[$ref]=$change;
        }
        return ['items'=>array_values($items),'changes'=>$changes,'deviceActions'=>0];
    }
    private static function garden(array $catalog,array $rows,callable $meta,array $counts,array $audits):array
    {
        $expected=[13=>[45*1000+231,16],14=>[51*1000+640,15],15=>[35*1000+759,18],16=>[58*1000+722,14]];
        $pool=[13=>['position'=>41*1000+121,'tilt'=>24*1000+280,'status'=>37*1000+722]];
        foreach($pool[13] as $id)if(isset($counts[$id])||($meta($id)['parent']??0)!==56*1000+330)return [];
        $targets=[];
        foreach($rows as $ref=>$r){
            $audit=$audits[$ref];
            $n=array_search($audit['commandGA'],[13=>'2/5/13',14=>'2/5/14',15=>'2/5/15',16=>'2/5/16'],true);
            if($n===false)continue;
            [$action,$old]=$expected[$n];
            if(isset($targets[$n])||($r['room']??'')!=='wintergarten'||$r['legacyAction']!==$action
                ||$audit['state']!=='channel_mismatch'||$audit['feedbackGA']!=='2/4/'.$n||$audit['catalogCommandGAs']!==['2/5/'.$old]
                ||!self::validBundle($r,$meta))return [];
            $entry=self::entry($catalog,$r['path']??[]);
            foreach(['lesen','posRead','statusId','tiltId'] as $alias)if(!empty($entry[$alias]))return [];
            $pool[$old]=self::bundle($r);
            foreach($pool[$old] as $role=>$id)if(!$id||($counts[$id]??0)!==1||IAHJalousieCore::id($entry['ai']['variables'][$role]??0)!==$id)return [];
            $targets[$n]=$ref;
        }
        if(count($targets)!==4)return [];
        $out=[];
        foreach($targets as $n=>$ref){
            $addresses=$meta($pool[$n]['position'])['addresses']??[];
            foreach([1,2,5,7] as $group)if(!in_array('2/'.$group.'/'.$n,$addresses,true))return [];
            $out[$ref]=['path'=>$rows[$ref]['path'],'old'=>self::bundle($rows[$ref]),'new'=>$pool[$n]];
        }
        return $out;
    }

    public static function apply(array $catalog,array $changes): array
    {
        foreach($changes as $change){
            $e=&$catalog;foreach($change['path'] as $key){if(!is_array($e[$key]??null))throw new RuntimeException('Katalogpfad geändert');$e=&$e[$key];}
            foreach($change['old'] as $role=>$id){
                if(IAHJalousieCore::id($e['ai']['variables'][$role]??0)!==$id)throw new RuntimeException('Katalogbindung geändert');
                if($id)$e['ai']['variables'][$role]=$change['new'][$role];
            }
            unset($e);
        }
        return $catalog;
    }
}
