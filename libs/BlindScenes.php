<?php
declare(strict_types=1);

/** Only saved, explicit device memberships. No scripts, rooms or implicit expansion. */
final class IJSNamedScenes
{
    public static function option(array $m): string
    {
        return $m['ref'].':'.(int)$m['legacyAction'];
    }

    public static function read(string $raw,array $mapped): array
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
        return $out;
    }
}
