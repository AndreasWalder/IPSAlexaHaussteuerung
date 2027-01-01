<?php
declare(strict_types=1);

/** Only saved, explicit device memberships. No scripts, rooms or implicit expansion. */
final class IJSNamedScenes
{
    public static function option(array $m): string
    {
        return $m['ref'].':'.(int)$m['legacyAction'];
    }

    private static function rows(string $text):array
    {
        $rows=json_decode($text,true);
        if(!is_array($rows)||!array_is_list($rows))throw new InvalidArgumentException('Ungültige Szenenliste.');
        return $rows;
    }

    private static function title(array $row):string
    {
        $name=trim((string)($row['name']??''));
        if(!preg_match('/^[^<>\x00-\x1f]{1,60}$/uD',$name))throw new InvalidArgumentException('Namen mit 1 bis 60 Zeichen eingeben.');
        return $name;
    }

    private static function custom(array $row):array
    {
        $p=IAHJalousieCore::presetOverride($row['position']??null);
        $t=IAHJalousieCore::presetOverride($row['tilt']??-1);
        if($p<0||$t< -1)throw new InvalidArgumentException('Position 0 bis 100 und Lamelle -1 bis 100 eingeben.');
        return ['position'=>$p,'tilt'=>$t===-1?null:$t];
    }

    public static function profiles(string $text):array
    {
        $out=[];
        foreach(self::rows($text) as $row){
            $name=self::title($row);
            $id='profile:'.hash('sha256',$name);
            if(isset($out[$id]))throw new InvalidArgumentException('Profil doppelt: '.$name);
            $out[$id]=['name'=>$name,'target'=>self::custom($row)];
        }
        return $out;
    }

    public static function read(string $raw,array $mapped,string $programs='[]',string $profiles='[]'): array
    {
        $rows=json_decode($raw,true);
        $groups=[];$out=[];
        if(!is_array($rows)||!array_is_list($rows))throw new InvalidArgumentException('Ungültige Szenenliste.');
        foreach($rows as $i=>$row){
            $name=trim((string)($row['name']??''));
            $key=(string)($row['member']??'');
            $ref=explode(':',$key,2)[0];
            $m=$mapped[$ref]??null;
            $line='Szene, Zeile '.($i+1).' – ';
            if(!preg_match('/^[^<>\x00-\x1f]{1,60}$/uD',$name))throw new InvalidArgumentException($line.'Namen mit 1 bis 60 Zeichen eingeben.');
            if(!$m||empty($m['legacyAction'])||self::option($m)!==$key||!in_array($m['floor']??'',['EG','OG'],true))
                throw new InvalidArgumentException($line.'Jalousie erneut auswählen.');
            $id=substr(hash('sha256',$name),0,24);
            if(isset($groups[$id]['members'][$ref]))throw new InvalidArgumentException($line.'Jalousie doppelt zugeordnet.');
            $groups[$id]['title']=$name;
            $groups[$id]['members'][$ref]=$key;
        }
        foreach($groups as $id=>$item){
            ksort($item['members']);
            $group='NAMED:'.hash('sha256',serialize($item));
            $out[$group]=['title'=>$item['title'],'ident'=>'Named'.$id,'refs'=>array_keys($item['members'])];
        }
        $presets=self::profiles($profiles);
        $names=array_column($out,'title');
        foreach(self::rows($programs) as $row){
            $name=self::title($row);
            if(in_array($name,$names,true))throw new InvalidArgumentException('Szenenname doppelt: '.$name);
            $names[]=$name;
            $members=$row['members']??[];
            if(!is_array($members)||!array_is_list($members))throw new InvalidArgumentException('Zuordnung prüfen: '.$name);
            if(!$members)continue; // Draft: a name may be saved before assigning devices.
            $targets=[];$keys=[];
            foreach($members as $entry){
                $key=(string)($entry['member']??'');
                $ref=explode(':',$key,2)[0];
                $m=$mapped[$ref]??null;
                if(!$m||empty($m['legacyAction'])||self::option($m)!==$key||!in_array($m['floor']??'',['EG','OG'],true))
                    throw new InvalidArgumentException($name.' – Jalousie erneut auswählen.');
                $label=$name.' · '.($m['title']??$ref);
                if(isset($targets[$ref]))throw new InvalidArgumentException($label.' doppelt.');
                $mode=$entry['mode']??'';
                $target=match($mode){
                    'custom'=>self::custom($entry),
                    'open','close','middle','vent','shade'=>IAHJalousieCore::target($m,'DEVICE:'.$ref,$mode),
                    default=>$presets[$mode]['target']??null
                };
                if(!$target||($mode==='shade'&&($m['shadePolicy']??'none')!=='shade'))
                    throw new InvalidArgumentException($label.' – Ziel oder Profil nicht verfügbar.');
                $lo=IAHJalousieCore::percent($m['openPosition']??null);
                $hi=IAHJalousieCore::percent($m['closedPosition']??null);
                if($lo===null||$hi===null||$lo===$hi||$target['position']<min($lo,$hi)||$target['position']>max($lo,$hi))
                    throw new InvalidArgumentException($label.' – Position außerhalb des Fahrbereichs.');
                if($target['tilt']!==null&&empty($m['tiltSet']))throw new InvalidArgumentException($label.' – keine Lamelle, bitte -1 wählen.');
                $targets[$ref]=$target;$keys[$ref]=[$key,$mode];
            }
            // Program member list is execution order, included in the route hash.
            $group='NAMED:'.hash('sha256',serialize([$name,$keys,$targets]));
            $aliases=[];
            foreach(preg_split('/[,;]+/',(string)($row['aliases']??''))?:[] as $alias){
                $alias=trim($alias);
                if($alias==='')continue;
                if(!preg_match('/^[^<>\x00-\x1f]{1,60}$/uD',$alias))throw new InvalidArgumentException('Ungültiger Szenenalias: '.$name);
                $aliases[]=$alias;
            }
            $out[$group]=['title'=>$name,'aliases'=>array_values(array_unique($aliases)),'ident'=>'Named'.substr(hash('sha256','program:'.$name),0,24),
                'refs'=>array_keys($targets),'targets'=>$targets,'modes'=>array_map(static fn($v)=>$v[1],$keys)];
        }
        return $out;
    }

    /** Copy all members and specific targets in their original order. */
    public static function cloneProgram(string $programs,string $legacy,string $source,string $newName):array
    {
        $rows=self::rows($programs);
        $name=self::title(['name'=>$newName]);
        $sourceRow=null;
        foreach($rows as $row){
            if(mb_strtolower(self::title($row),'UTF-8')===mb_strtolower($name,'UTF-8'))
                throw new InvalidArgumentException('Szenenname bereits vorhanden: '.$name);
            if(self::title($row)===$source)$sourceRow=$row;
        }
        foreach(self::rows($legacy) as $row)
            if(mb_strtolower(self::title($row),'UTF-8')===mb_strtolower($name,'UTF-8'))
                throw new InvalidArgumentException('Szenenname bereits vorhanden: '.$name);
        if($sourceRow===null)throw new InvalidArgumentException('Gespeicherte Ursprungsszene auswählen.');
        $sourceRow['name']=$name;
        unset($sourceRow['aliases']);
        $rows[]=$sourceRow;
        return $rows;
    }

    public static function target(array $m,array $def,string $scene):?array
    {
        $ref=$m['ref']??'';
        if(!in_array($ref,$def['refs']??[],true))return null;
        if(isset($def['targets'])&&$scene!=='stop')return $scene==='run'?($def['targets'][$ref]??null):null;
        return IAHJalousieCore::target($m,'DEVICE:'.$ref,$scene);
    }
}
