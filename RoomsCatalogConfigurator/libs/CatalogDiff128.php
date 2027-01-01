<?php
declare(strict_types=1);

/** Compare the stored catalog, not the flattened device-editor projection.
 * Report only paths and labels, never raw values (e.g. credentials). */
final class RCCCatalogDiff128
{
    private static function index(array $catalog):array
    {
        $out=[];
        $put=static function(string $area,array $path,mixed $value,string $title='')use(&$out):void{
            $key=json_encode($path,JSON_THROW_ON_ERROR);
            $out[$key]=['area'=>$area,'path'=>implode(' / ',$path),'title'=>$title!==''?$title:(string)end($path),'value'=>$value];
        };
        $domains=static function(array $path,mixed $value)use($put):void{
            if(!is_array($value)||!$value){$put('Geräte',$path,$value);return;}
            foreach($value as $domain=>$groups){
                if(!is_array($groups)||!$groups){$put('Geräte',[...$path,$domain],$groups);continue;}
                foreach($groups as $group=>$devices){
                    if(!is_array($devices)||!$devices){$put('Geräte',[...$path,$domain,$group],$devices);continue;}
                    foreach($devices as $key=>$v)$put('Geräte',[...$path,$domain,$group,$key],$v,is_array($v)?(string)($v['title']??$v['name']??$key):(string)$key);
                }
            }
        };
        $room=static function(array $path,array $v)use($put,$domains):void{
            $meta=$v;unset($meta['domains'],$meta['lighting']);
            // Include even an empty metadata map so adding an empty room is visible.
            $put('Räume',[...$path,'Metadaten'],$meta,(string)($v['display']??end($path)));
            if(array_key_exists('lighting',$v))$put('Lichtregeln',[...$path,'lighting'],$v['lighting'],(string)($v['display']??end($path)));
            if(array_key_exists('domains',$v))$domains([...$path,'domains'],$v['domains']);
        };
        foreach($catalog as $key=>$v){
            if($key==='global'&&is_array($v)){
                foreach($v as $k=>$w){
                    if($k==='domains'){$domains([$key,$k],$w);continue;}
                    if($k==='dynamicScenes126'&&is_array($w)&&$w){
                        foreach($w as $scene=>$s)$put('Lichtszenen',[$key,$k,$scene],$s,is_array($s)?(string)($s['name']??$scene):(string)$scene);
                    }elseif($k==='dynamicScenes126'&&$w===[]){/* no scenes */}
                    else $put($k==='lighting'?'Lichtregeln':'Global',[$key,$k],$w,$k==='lighting'?'Hausvorgaben Licht':'');
                }
            }elseif($key==='dataSources'&&is_array($v)&&$v){
                foreach($v as $k=>$source)$put('Datenquellen',[$key,$k],$source,(string)$k);
            }elseif($key==='rooms'&&is_array($v)){
                foreach($v as $k=>$r){
                    if($k!=='global'&&is_array($r)&&array_key_exists('domains',$r))$room([$key,$k],$r);
                    else $put('Weitere Einstellungen',[$key,$k],$r);
                }
            }elseif(is_array($v)&&array_key_exists('domains',$v))$room([$key],$v);
            else $put('Weitere Einstellungen',[$key],$v);
        }
        return $out;
    }

    private static function fields(mixed $a,mixed $b,string $prefix,array &$fields):void
    {
        if($a===$b||count($fields)>=24)return;
        if(!is_array($a)||!is_array($b)){$fields[]=$prefix?:'Wert';return;}
        foreach(array_unique(array_merge(array_keys($a),array_keys($b))) as $k){
            if(count($fields)>=24)break;
            $p=$prefix===''?(string)$k:$prefix.'.'.$k;
            if(!array_key_exists($k,$a)||!array_key_exists($k,$b))$fields[]=$p;
            else self::fields($a[$k],$b[$k],$p,$fields);
        }
        if(array_keys($a)!==array_keys($b)&&count($fields)<24)$fields[]=($prefix?:'Einträge').' (Reihenfolge/Struktur)';
    }

    public static function compare(array $prod,array $edit):array
    {
        if(!$prod||!$edit)return ['valid'=>false,'total'=>0,'counts'=>[],'rows'=>[]];
        $a=self::index($prod);$b=self::index($edit);$rows=[];
        foreach(array_unique(array_merge(array_keys($a),array_keys($b))) as $key){
            $old=$a[$key]??null;$new=$b[$key]??null;
            if($old&&$new&&$old['value']===$new['value'])continue;
            $row=$new??$old;unset($row['value']);
            $fields=[];
            if($old&&$new)self::fields($old['value'],$new['value'],'',$fields);
            $row['change']=$old===null?'Neu':($new===null?'Entfernt':'Geändert');
            $row['details']=$fields?implode(', ',$fields):($old&&$new?'Struktur geändert':($new?'In EDIT hinzugefügt':'In EDIT entfernt'));
            $rows[]=$row;
        }
        if(!$rows&&$prod!==$edit)$rows[]=['area'=>'Weitere Einstellungen','title'=>'Katalogstruktur','path'=>'RoomsCatalog','change'=>'Geändert','details'=>'Reihenfolge oder leere Container'];
        return ['valid'=>true,'total'=>count($rows),'counts'=>array_count_values(array_column($rows,'area')),'rows'=>$rows];
    }

    public static function title(array $diff):string
    {
        return 'Änderungen in EDIT vor PROD ('.($diff['valid']?$diff['total'].' Änderungen':'Vergleich nicht verfügbar').')';
    }

    public static function summary(array $diff):string
    {
        if(!$diff['valid'])return 'EDIT oder PROD nicht lesbar – keine Aussage zur Synchronität.';
        if(!$diff['total'])return 'EDIT und PROD sind inhaltlich synchron.';
        $parts=[];foreach($diff['counts'] as $area=>$n)$parts[]=$area.': '.$n;
        return implode(' · ',$parts).'. Alle Änderungen werden erst mit EDIT nach PROD übernommen.';
    }

    public static function list(array $diff):array
    {
        $columns=[];
        foreach(['area'=>'Bereich','title'=>'Eintrag','change'=>'Änderung','details'=>'Geänderte Felder','path'=>'Katalogpfad'] as $key=>$caption)
            $columns[]=['name'=>$key,'caption'=>$caption,'width'=>$key==='details'?'auto':($key==='path'?'260px':'140px'),'save'=>false,'quickFilter'=>true];
        return ['type'=>'List','name'=>'PendingAllChanges128','caption'=>'Alle noch offenen Katalogänderungen','rowCount'=>15,'add'=>false,'delete'=>false,'columns'=>$columns,'values'=>$diff['rows']];
    }
}
