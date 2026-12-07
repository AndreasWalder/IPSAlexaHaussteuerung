<?php
declare(strict_types=1);

/** Fixed errors only: raw API messages, headers and credentials never leave the transport. */
final class IAHOpenAICostsException extends RuntimeException
{
    public function __construct(public readonly string $reason, int $status=0)
    {
        parent::__construct(match($reason){
            'auth'=>'Kostenabruf abgelehnt: Admin-Schlüssel und Berechtigung für Organisationskosten prüfen.',
            'rate'=>'OpenAI begrenzt den Kostenabruf momentan. Letzte erfolgreiche Werte bleiben erhalten.',
            'config'=>'Auswertungsbeginn muss ein gültiges Datum YYYY-MM-DD sein und darf nicht in der Zukunft liegen.',
            'timeout'=>'Zeitlimit beim Abruf der offiziellen Kosten erreicht.',
            'transport'=>'Die Verbindung zur OpenAI-Kostenschnittstelle konnte nicht hergestellt werden.',
            'pagination'=>'Die offiziellen Kosten wurden nicht vollständig geliefert. Es wird keine Teilsumme übernommen.',
            'http'=>'Offizielle Kosten konnten nicht abgerufen werden. HTTP '.$status.'.',
            default=>'OpenAI hat ungültige Kostendaten geliefert. Letzte erfolgreiche Werte bleiben erhalten.',
        },$status);
    }
}

/** Official organization costs, not token estimates and not a prepaid-credit balance. */
final class IAHOpenAICosts
{
    public static function period(string $since, int $now): array
    {
        $utc=new DateTimeZone('UTC');$at=(new DateTimeImmutable('@'.$now))->setTimezone($utc);
        $month=$at->modify('first day of this month')->setTime(0,0)->getTimestamp();
        if($since==='')$start=$month;
        else{
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',$since,$utc);
            if(!$date||$date->format('Y-m-d')!==$since||$date->getTimestamp()>$now)
                throw new IAHOpenAICostsException('config');
            $start=$date->getTimestamp();
        }
        return ['start'=>$start,'month'=>$month,'today'=>$at->setTime(0,0)->getTimestamp(),
            'queryStart'=>min($start,$month),'end'=>$now];
    }

    public static function fetch(string $key,string $since,int $now,?callable $get=null): array
    {
        $period=self::period($since,$now);$deadline=microtime(true)+10;
        $query=['start_time'=>$period['queryStart'],'end_time'=>$now,'bucket_width'=>'1d','limit'=>180];
        $seen=[];$buckets=[];$sum=['todayUSD'=>0.0,'monthUSD'=>0.0,'periodUSD'=>0.0];
        for($page=0;$page<20;$page++){
            if(microtime(true)>=$deadline)throw new IAHOpenAICostsException('timeout');
            $reply=($get??[self::class,'get'])($query,$key,$deadline);
            if(!is_array($reply)||($reply['object']??null)!=='page'||!is_array($reply['data']??null)
                ||!is_bool($reply['has_more']??null))throw new IAHOpenAICostsException('invalid');
            foreach($reply['data'] as $bucket){
                $start=$bucket['start_time']??null;$end=$bucket['end_time']??null;
                if(($bucket['object']??null)!=='bucket'||!is_int($start)||!is_int($end)||$end<=$start||$end-$start>24*60*60
                    ||$start<$period['queryStart']||$start>$now||$start%(24*60*60)!==0
                    ||!is_array($bucket['results']??null)||isset($buckets[$start]))
                    throw new IAHOpenAICostsException('invalid');
                $buckets[$start]=true;
                foreach($bucket['results'] as $row){
                    $value=$row['amount']['value']??null;
                    if(($row['object']??null)!=='organization.costs.result'
                        ||($row['amount']['currency']??null)!=='usd'
                        ||(!is_int($value)&&!is_float($value))||!is_finite((float)$value))
                        throw new IAHOpenAICostsException('invalid');
                    // Negative cost adjustments are valid. No rounding of provider values.
                    if($start>=$period['today'])$sum['todayUSD']+=$value;
                    if($start>=$period['month'])$sum['monthUSD']+=$value;
                    if($start>=$period['start'])$sum['periodUSD']+=$value;
                }
            }
            if(!$reply['has_more']){
                foreach($sum as $value)if(!is_finite($value))throw new IAHOpenAICostsException('invalid');
                return $sum+['start'=>$period['start'],'end'=>$now,'retrievedAt'=>$now,
                    'source'=>'OpenAI Costs API · gesamte Organisation · USD · UTC'];
            }
            $cursor=$reply['next_page']??null;
            if(!is_string($cursor)||$cursor===''||strlen($cursor)>512||isset($seen[$cursor]))
                throw new IAHOpenAICostsException('pagination');
            $seen[$cursor]=true;$query['page']=$cursor;
        }
        throw new IAHOpenAICostsException('pagination');
    }

    public static function get(array $query,string $key,float $deadline): array
    {
        if($key===''||str_contains($key,"\r")||str_contains($key,"\n"))throw new IAHOpenAICostsException('auth');
        if(!function_exists('curl_init'))throw new IAHOpenAICostsException('transport');
        $timeout=(int)(($deadline-microtime(true))*1000);
        if($timeout<100)throw new IAHOpenAICostsException('timeout');
        $h=curl_init('https://api.openai.com/v1/organization/costs?'.http_build_query($query,'','&',PHP_QUERY_RFC3986));
        if($h===false)throw new IAHOpenAICostsException('transport');
        try{
            curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_TIMEOUT_MS=>$timeout,CURLOPT_CONNECTTIMEOUT_MS=>min(2000,$timeout),
                CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Accept: application/json']]);
            $body=curl_exec($h);$status=(int)curl_getinfo($h,CURLINFO_HTTP_CODE);
            if(!is_string($body))throw new IAHOpenAICostsException(curl_errno($h)===CURLE_OPERATION_TIMEDOUT?'timeout':'transport');
            if($status!==200)throw new IAHOpenAICostsException(match($status){401,403=>'auth',429=>'rate',default=>'http'},$status);
            try{$data=json_decode($body,true,512,JSON_THROW_ON_ERROR);}
            catch(JsonException $e){throw new IAHOpenAICostsException('invalid');}
            if(!is_array($data))throw new IAHOpenAICostsException('invalid');
            return $data;
        }finally{unset($h);}
    }
}
