<?php
declare(strict_types=1);

/** Read-only, bounded WLED feedback. The existing Symcon provider remains
 * the sole write path. No network discovery, hostnames or redirects. */
final class IAHSceneFollowup129
{
    static function privateAddress(string $address):bool
    {
        if(!filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))return false;
        $a=array_map('intval',explode('.',$address));
        return $a[0]===10||($a[0]===172&&$a[1]>=16&&$a[1]<=31)||($a[0]===192&&$a[1]===168);
    }
    static function decode(string $body):?array
    {
        $s=json_decode($body,true);
        if(!is_array($s)||!is_int($s['ps']??null)||$s['ps']< -1||$s['ps']>250||!is_bool($s['on']??null))return null;
        return ['ps'=>$s['ps'],'on'=>$s['on']];
    }
    static function read(string $address):?array
    {
        if(!self::privateAddress($address)||!function_exists('curl_init'))return null;
        $h=curl_init('http://'.$address.'/json/state');
        if($h===false)return null;
        try{
            $body='';
            curl_setopt_array($h,[CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT_MS=>250,
                CURLOPT_TIMEOUT_MS=>700,CURLOPT_WRITEFUNCTION=>static function($h,$chunk)use(&$body){
                    if(strlen($body)+strlen($chunk)>64*1024)return 0;
                    $body.=$chunk;return strlen($chunk);
                }]);
            if(curl_exec($h)===false||curl_getinfo($h,CURLINFO_HTTP_CODE)!==200)return null;
            return self::decode($body);
        }finally{curl_close($h);}
    }
    static function feedSnapshot(array $feeds,callable $read):?array
    {
        $out=[];
        foreach($feeds as $id=>$cmd){
            $v=$read($id);
            if(!($v['available']??false)||($v['value']??null)!==true||empty($v['changed']))return null;
            $out[$id]=$v['changed'];
        }
        return $out;
    }
    static function snapshot(array $ids,callable $read):?array
    {
        $out=[];
        foreach($ids as $id){
            $v=$read($id);
            if(!($v['available']??false))return null;
            $out[$id]=[$v['value'],$v['changed']??0];
        }
        return $out;
    }
    static function decision(?array $actual,int $expected,int $retries,int $now,int $deadline):string
    {
        if($now>$deadline)return 'timeout';
        if($actual===null)return 'wait';
        if($actual['ps']===$expected)return 'confirmed';
        return $retries<2?'retry':'failed';
    }
}
