<?php
declare(strict_types=1);

/** Named, capability-neutral scene profiles. An optional effect/preset is only a preview
 * for a confirmed native WLED binding; a scene name alone is not a bridge command. */
final class IAHLightingScenes
{
    public const FIELDS=['daySceneSet'=>'custom','nightSceneSet'=>'custom','dayRotation'=>'inherit','nightRotation'=>'inherit',
        'daySceneProfiles'=>'','nightSceneProfiles'=>'','neverAutoOff'=>false,'manualHoldSeconds'=>900];

    public static function custom(string $raw): array
    {
        if(trim($raw)==='')return [];
        if(strlen($raw)>4096)throw new RuntimeException('Szenenliste zu lang.');
        $data=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
        if(!is_array($data)||!array_is_list($data)||count($data)>20)throw new RuntimeException('Szenen: JSON-Liste mit bis zu 20 Profilen.');
        $seen=[];
        foreach($data as $p){
            if(!is_array($p)||!is_string($p['name']??null)||trim($p['name'])===''||strlen($p['name'])>80||isset($seen[$p['name']]))
                throw new RuntimeException('Jede Szene benötigt einen eindeutigen Namen.');
            $seen[$p['name']]=true;
            foreach($p as $key=>$v){
                $valid=match($key){
                    'name'=>true,'brightness'=>is_int($v)&&$v>=1&&$v<=100,
                    'color'=>is_string($v)&&preg_match('/^#[a-fA-F0-9]{6}$/D',$v),
                    'temperature'=>is_int($v)&&$v>=153&&$v<=500,
                    'effect'=>is_int($v)&&$v>=0&&$v<=255,
                    'preset'=>is_int($v)&&$v>=1&&$v<=250,
                    default=>false
                };
                if(!$valid)throw new RuntimeException('Ungültiger Szenenwert: '.$key);
            }
            if(isset($p['preset'])&&count($p)>2)throw new RuntimeException('WLED-Preset nicht mit einzelnen Farbeffektwerten mischen.');
            if(isset($p['color'],$p['temperature']))throw new RuntimeException('Farbe oder Farbtemperatur wählen, nicht beides.');
        }
        return $data;
    }

    public static function pool(array $rule,string $period,array $legacy,string $phase='day'): array
    {
        $custom=self::custom((string)($rule[$period.'SceneProfiles']??''));
        if($custom)return $custom;
        $set=$rule[$period.'SceneSet']??'custom';
        $base=(int)$legacy['brightness'];
        $profile=static fn(string $name,string $color,int $scale)=>['name'=>$name,'brightness'=>max(1,min(100,(int)round($base*$scale/100))),'color'=>$color];
        return match($set){
            'daytime'=>match($phase){
                'morning'=>[$profile('Morgenlicht','#FFE0BB',70),$profile('Sonnenaufgang','#FFC28E',60),$profile('Sanfter Start','#FFEDD9',80)],
                'evening'=>[$profile('Abendgold','#FFB36B',65),$profile('Rosé','#DB779A',55),$profile('Lagune','#619FAD',55)],
                default=>[$profile('Tageslicht','#FFF4DD',100),$profile('Neutralweiß','#F7F9FF',100),$profile('Sonnenschein','#FFDDAD',90)]
            },
            'orientation'=>[$profile('Bernstein','#AC6033',60),$profile('Nachtwarm','#A74524',45),$profile('Gold','#E2A15F',70)],
            'varied'=>[$profile('Sonnenlicht','#FFF2D6',100),$profile('Goldener Tag','#FFDDAD',90),$profile('Neutralweiß','#F7F9FF',100),$profile('Sanfter Nachmittag','#FFD2AB',80)],
            'calm'=>[$profile('Warmweiß','#FFD8A8',100),$profile('Kerzenlicht','#FFB36B',70),$profile('Bernstein','#FF993D',60)],
            'colorful'=>[$profile('Pfirsich','#FFC0A0',90),$profile('Lagune','#76D7E8',85),$profile('Lavendel','#CAB8FF',85),$profile('Rosé','#FFB5CF',85),$profile('Gold','#FFD084',90)],
            'custom'=>!empty($legacy['scenes'])?array_map(static fn($name)=>['name'=>$name],array_values(array_unique($legacy['scenes']))):array_map(static fn($color)=>['name'=>$color,'color'=>$color],array_values(array_unique($legacy['colors']??[]))),
            default=>throw new RuntimeException('Unbekannter Szenensatz.')
        };
    }

    /** Preview selection stable inside the same slot/session, with no immediate repetition
     * for shuffle modes. Different lamps have independent deterministic sequences. */
    public static function choose(array $pool,string $rotation,string $ref,string $period,int $index,array $previous): array
    {
        if(!$pool)return ['scene'=>[],'memory'=>[]];
        $signature=hash('sha256',json_encode($pool));$old=$previous['signature']??'';
        $n=count($pool);$shuffle=str_starts_with($rotation,'shuffle_');
        if($shuffle){
            if($old===$signature&&($previous['slot']??null)===$index)$pick=(int)$previous['pick']%$n;
            else{
                $pick=hexdec(substr(hash('sha256',$ref.'|'.$period.'|'.$index.'|'.$signature),0,6))%$n;
                if($n>1&&$old===$signature&&$pick===($previous['pick']??null))$pick=($pick+1)%$n;
            }
        }else $pick=$index%$n;
        return ['scene'=>$pool[$pick],'memory'=>['signature'=>$signature,'slot'=>$index,'pick'=>$pick]];
    }
}
