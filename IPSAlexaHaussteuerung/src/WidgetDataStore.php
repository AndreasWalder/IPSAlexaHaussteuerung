<?php
declare(strict_types=1);

/** LWA client-credentials + device-scoped Data Store API. No URLs or secrets in diagnostics. */
final class IAHWidgetDataStore
{
    public static function http(string $url,string $body,array $headers): array
    {
        if(!function_exists('curl_init'))return ['status'=>0,'body'=>[],'curl'=>0];
        $h=curl_init($url);
        curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>3,
            CURLOPT_TIMEOUT=>6,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
        try {
            $raw=curl_exec($h);$status=(int)curl_getinfo($h,CURLINFO_HTTP_CODE);
            $errno=curl_errno($h);
            $decoded=is_string($raw)&&strlen($raw)<=256*1024?json_decode($raw,true):null;
            return ['status'=>$status,'body'=>is_array($decoded)?$decoded:[],'curl'=>$errno];
        } finally {curl_close($h);}
    }

    public static function token(string $client,string $secret,callable $http): array
    {
        $res=$http('https://api.amazon.com/auth/o2/token',http_build_query([
            'grant_type'=>'client_credentials','client_id'=>$client,'client_secret'=>$secret,'scope'=>'alexa::datastore'
        ]),['Content-Type: application/x-www-form-urlencoded']);
        $token=$res['body']['access_token']??null;
        if(($res['status']??0)!==200||!is_string($token)||$token===''||preg_match('/[\r\n]/',$token))return ['http'=>(int)($res['status']??0),'curl'=>(int)($res['curl']??0)];
        return ['http'=>200,'curl'=>(int)($res['curl']??0),'token'=>$token,'expires'=>time()+max(30,min(3600,(int)($res['body']['expires_in']??300))-30)];
    }

    public static function push(string $token,string $device,array $commands,callable $http): array
    {
        $body=json_encode(['commands'=>$commands,'target'=>['type'=>'DEVICES','items'=>[$device]]],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        // No offline queue: never deliver a superseded snapshot later.
        return $http('https://api.eu.amazonalexa.com/v1/datastore/commands',$body,
            ['Content-Type: application/json','Authorization: Bearer '.$token]);
    }
}
