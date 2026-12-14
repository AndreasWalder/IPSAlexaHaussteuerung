<?php
declare(strict_types=1);

/** Local bounded memory. Stores query recipes, never live values or AI conclusions. */
final class IAHHouseMemory
{
    private const VERSION=2;
    private const MAX_ENTRIES=160;
    private const DAY=86400;

    public static function empty(): array
    {
        return ['version'=>self::VERSION,'catalogId'=>0,'signature'=>'','entries'=>[],'corrections'=>[],'insights'=>[],'scanCursor'=>0,'nextScan'=>0];
    }

    public static function questionKey(string $question): string
    {
        // Preserve numbers, punctuation and units; don't normalize distinct questions into one.
        return hash('sha256',trim(preg_replace('/\s+/u',' ',mb_strtolower($question,'UTF-8'))??$question));
    }

    public static function readQuestion(string $question): bool
    {
        return mb_strlen($question,'UTF-8')<=500
            && preg_match('/^\s*(?:wie|wo|wer|wann|warum|weshalb|wieso|welche[rsnm]?|was|wieviel|ist|sind|hat|haben|zeige|nenne|liste|vergleiche|analysiere|bewerte)\b/iu',$question)===1
            && preg_match('/\b(?:schalte|schalten|einschalten|ausschalten|starte|stoppe|aktiviere|deaktiviere|stelle|setze|oeffne|öffne|schliesse|schließe|dimme|fahre|mach)\b/iu',$question)!==1;
    }

    public static function reconcile(array $store,int $catalogId,string $signature,int $now): array
    {
        if(($store['version']??0)!==self::VERSION || ($store['catalogId']??0)!==$catalogId
            || ($store['signature']??'')!==$signature || $catalogId<=0 || !preg_match('/^[a-f0-9]{64}$/D',$signature)){
            $store=self::empty();
            if($catalogId>0 && preg_match('/^[a-f0-9]{64}$/D',$signature)){
                $store['catalogId']=$catalogId;$store['signature']=$signature;
            }
            return $store;
        }
        foreach(['entries','corrections','insights'] as $section){
            $store[$section]=array_filter((array)($store[$section]??[]),static fn($e):bool=>
                is_array($e) && (int)($e['expires']??0)>$now);
        }
        return $store;
    }

    /** Strict typed data, never a free-form instruction or a control action. */
    public static function recipe(array $recipe): ?array
    {
        $tool=$recipe['tool']??'';
        if(!in_array($tool,['query_house','query_archive'],true)||!is_array($recipe['args']??null))return null;
        $allowed=['property','operation','group_by','condition','value','type','domain','group','room','floor','name','deviceKey','rooms','limit','indoor_only','period','statistic'];
        $args=[];
        foreach($recipe['args'] as $k=>$val){
            if(!in_array($k,$allowed,true))return null;
            if($k==='rooms'){
                if(!is_array($val)||count($val)>12)return null;
                foreach($val as $room)if(!is_string($room)||!self::safeText($room))return null;
                $args[$k]=array_values($val);continue;
            }
            if($k==='limit'){
                if(!is_int($val)||$val<1||$val>50)return null;
            }elseif($k==='indoor_only'){
                if(!is_bool($val))return null;
            }elseif($k==='value'){
                if(!is_bool($val)&&!is_int($val)&&!is_float($val)&&(!is_string($val)||!self::safeText($val)))return null;
            }elseif(!is_string($val)||!self::safeText($val))return null;
            $args[$k]=$val;
        }
        if(empty($args['property'])||!in_array($args['operation']??'',
            $tool==='query_house'?['list','count','min','max','avg','sum']:['last_active','last_change','count_active','duration_active','history','stats'],true))return null;
        ksort($args);
        return ['tool'=>$tool,'args'=>$args];
    }

    private static function safeText(string $s): bool
    {
        return mb_strlen($s,'UTF-8')<=160 && preg_match('/^[\p{L}\p{N} _.,+%\/():-]+$/uD',$s)===1;
    }

    public static function hint(array $store,string $key): ?array
    {
        $e=$store['entries'][$key]??null;
        if(!is_array($e)||(int)($e['hits']??0)<2)return null;
        return self::recipe((array)($e['recipe']??[]));
    }

    /** Two separate matching successes; conflicting plans immediately replace old knowledge. */
    public static function observe(array $store,string $key,?array $recipe,int $now): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$key))return $store;
        $recipe=$recipe===null?null:self::recipe($recipe);
        if($recipe===null){
            unset($store['entries'][$key]);return $store;
        }
        $old=$store['entries'][$key]??[];
        $same=($old['recipe']??null)===$recipe;
        $hits=$same?min(1000,(int)($old['hits']??0)+1):1;
        unset($store['entries'][$key]);
        $store['entries'][$key]=['recipe'=>$recipe,'hits'=>$hits,'updated'=>$now,
            'expires'=>$now+($hits>=2?90:14)*self::DAY];
        $store['entries']=array_slice($store['entries'],-self::MAX_ENTRIES,null,true);
        return $store;
    }

    /** Only explicit administrator corrections; one-hop and only for exact read-only questions. */
    public static function correct(array $store,string $original,string $corrected,int $now): array
    {
        if(!self::readQuestion($original)||!self::readQuestion($corrected))
            throw new InvalidArgumentException('Bitte zwei vollständige lesende Hausfragen ohne Schaltbefehl eingeben.');
        $key=self::questionKey($original);
        if($key===self::questionKey($corrected))throw new InvalidArgumentException('Die Fragen sind identisch.');
        unset($store['entries'][$key],$store['corrections'][$key]);
        $store['corrections'][$key]=['original'=>trim($original),'corrected'=>trim($corrected),'expires'=>$now+180*self::DAY];
        $store['corrections']=array_slice($store['corrections'],-80,null,true);
        return $store;
    }

    public static function correction(array $store,string $question): ?string
    {
        if(!self::readQuestion($question))return null;
        $corrected=$store['corrections'][self::questionKey($question)]['corrected']??null;
        return is_string($corrected)&&self::readQuestion($corrected)?$corrected:null;
    }
}
