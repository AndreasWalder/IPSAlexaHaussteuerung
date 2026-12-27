<?php
declare(strict_types=1);

/** Read-only, bounded checks. No request URLs, secrets, raw server errors or file paths leave this helper. */
final class IAHMusicHealth
{
    /** A validated HTTPS HEAD only; no redirects, no audio downloads. */
    public static function head(string $url,bool $video=false,bool $hls=false): array
    {
        $r=['http'=>0,'tls'=>false,'expires'=>null,'mime'=>''];
        if (!function_exists('curl_init')) return $r;
        $h=curl_init($url);
        if ($h===false) return $r;
        try {
            $opts=[CURLOPT_NOBODY=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT_MS=>1200,CURLOPT_TIMEOUT_MS=>2500,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CERTINFO=>true];
            if (defined('CURLOPT_PROTOCOLS_STR')) $opts[constant('CURLOPT_PROTOCOLS_STR')]='HTTPS';
            else $opts[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
            if (!curl_setopt_array($h,$opts) || curl_exec($h)===false) return $r;
            $r['http']=(int)curl_getinfo($h,CURLINFO_RESPONSE_CODE);
            $r['tls']=$r['http']>0;
            $mime=strtolower(trim(explode(';',(string)curl_getinfo($h,CURLINFO_CONTENT_TYPE))[0]));
            $r['mime']=in_array($mime,$hls?['application/vnd.apple.mpegurl']:($video?['video/mp4']:['audio/mpeg','audio/mp3','audio/mp4','audio/x-m4a','audio/aac']),true)?$mime:'';
            $certs=curl_getinfo($h,CURLINFO_CERTINFO);
            $leaf=is_array($certs)?($certs[0]??[]):[];
            if (function_exists('openssl_x509_parse') && is_string($leaf['Cert']??null)) {
                $cert=@openssl_x509_parse($leaf['Cert']);
                if (is_int($cert['validTo_time_t']??null)) $r['expires']=$cert['validTo_time_t'];
            }
            if ($r['expires']===null && is_string($leaf['Expire date']??null)) {
                $expiry=strtotime($leaf['Expire date']);
                if ($expiry!==false) $r['expires']=$expiry;
            }
            return $r;
        } catch(Throwable $ignored) {return $r;}
        finally {curl_close($h);}
    }

    /** Empty search3 is the OpenSubsonic offline enumeration. Count unique IDs; never claim an incomplete total.
     *  'created' is the library's reported addition/creation date, not NAS file creation.
     */
    public static function inventory(callable $call,float $deadline,int $maxPages=40,int $size=250): array
    {
        $kinds=['artist','album','song'];$seen=['artist'=>[],'album'=>[],'song'=>[]];
        $done=array_fill_keys($kinds,false);$offset=array_fill_keys($kinds,0);
        $recent=[];$first='';$missingDates=0;$added=0;$now=time();$cut=$now-30*24*60*60;$why='';
        for ($page=0;$page<$maxPages && microtime(true)<$deadline;$page++) {
            $params=['query'=>''];
            foreach ($kinds as $k) {
                $params[$k.'Count']=$done[$k]?0:$size;$params[$k.'Offset']=$offset[$k];
            }
            try {$response=$call('search3',$params)['searchResult3']??null;}
            catch(Throwable $ignored) {$why='api_error';break;}
            if (!is_array($response)) {$why='api_error';break;}
            foreach ($kinds as $k) {
                if ($done[$k]) continue;
                $rows=$response[$k]??[];
                if (!is_array($rows)) {$why='invalid_response';break 2;}
                if (isset($rows['id'])) $rows=[$rows];
                if (!$rows) {$done[$k]=true;continue;}
                $offset[$k]+=count($rows);
                $new=0;
                foreach ($rows as $item) {
                    if (!is_array($item) || !is_string($item['id']??null)||!IAHNavidrome::validId($item['id'])) continue;
                    $id=$item['id'];
                    if (isset($seen[$k][$id])) continue;
                    $seen[$k][$id]=true;$new++;
                    if ($k!=='song') continue;
                    if ($first==='') $first=$id;
                    $created=$item['created']??null;
                    $t=is_string($created)&&strlen($created)<=64?strtotime($created):false;
                    if ($t===false||$t>$now+60) {++$missingDates;continue;}
                    if ($t<$cut) continue;
                    ++$added;
                    $track=IAHMusicCatalogue::rows([$item],'song')[0]??null;
                    if ($track!==null) $recent[]=['title'=>$track['title'],'artist'=>$track['artist'],'album'=>$track['album'],'addedAt'=>$t];
                }
                // Refuse to conclude a server repeating pages has been fully enumerated.
                if ($new===0 || $new!==count($rows)) {$why='duplicate_or_invalid_page';break 2;}
            }
            usort($recent,static fn($a,$b)=>$b['addedAt']<=>$a['addedAt']);
            $recent=array_slice($recent,0,30);
            if (!in_array(false,$done,true)) break;
        }
        usort($recent,static fn($a,$b)=>$b['addedAt']<=>$a['addedAt']);
        $counts=[];
        foreach ($kinds as $k) $counts[$k]=['count'=>count($seen[$k]),'complete'=>$done[$k]];
        return ['counts'=>$counts,'complete'=>!in_array(false,$done,true),
            'reason'=>$why!==''?$why:(!in_array(false,$done,true)?'':'limit'),
            'newSongs'=>array_slice($recent,0,30),'newCount'=>$added,'newComplete'=>$done['song']&&$missingDates===0,
            'missingDates'=>$missingDates,'sampleId'=>$first];
    }

    public static function run(array $p,callable $call,callable $head): array
    {
        $now=time();$checks=[];$put=static function(string $name,string $status,string $detail) use (&$checks):void {
            $checks[]=['check'=>$name,'status'=>$status,'detail'=>$detail];
        };
        $local=IAHNavidrome::localServer((string)($p['OwnAudioNavServer']??''));
        $template=IAHNavidrome::streamUrl($p,'config-check');
        $put('Lokaler Navidrome-Endpunkt',$local!==null?'OK':'Fehler',$local!==null?'Private IPv4-Adresse konfiguriert.':'Lokale Adresse ungültig.');
        $user=trim((string)($p['OwnAudioNavUser']??''));
        $creds=$user!==''&&($p['OwnAudioNavPassword']??'')!=='';
        $put('Navidrome-Konto',$creds?(strtolower($user)==='admin'?'Prüfen':'OK'):'Fehler',
            !$creds?'Zugangsdaten fehlen.':(strtolower($user)==='admin'?'Separates Konto ohne Administratorrechte empfohlen.':'Zugangsdaten vorhanden; tatsächliche Rechte manuell prüfen.'));
        $put('Signaturschlüssel / Host',$template!==null?'OK':'Fehler',$template!==null?'Format gültig; Signaturprüfung folgt.':'Proxy-Hostname oder Schlüssel ungültig.');
        $put('Firewall / Alexa-Signatur','Nicht geprüft','Router, NAS-Firewall und Patami-Signaturmodus separat prüfen.');
        $put('Bibliothek aktiviert',!empty($p['OwnAudioEnabled'])&&!empty($p['OwnAudioNavEnabled'])?'OK':'Prüfen','Keine Wiedergabe oder Konfigurationsänderung durch diese Prüfung.');
        $nav=false;$ping=[];$inventory=null;$cert=null;$negative=[];$positive=[];
        if ($local!==null && $creds) {
            try {$ping=$call('ping',[]);$nav=($ping['status']??'')==='ok';}
            catch(Throwable $ignored) {}
        }
        $version=is_string($ping['serverVersion']??null)?IAHMusicCatalogue::clean($ping['serverVersion']):'';
        $put('Navidrome erreichbar',$nav?'OK':'Fehler',$nav?'API-Anmeldung erfolgreich'.($version!==''?' · Version '.$version:'').'.':'Ping oder Anmeldung fehlgeschlagen.');
        if ($template!==null) {
            // Corrupt the signature, not the hostname/path/expiration. No signed URL is exported.
            $bad=preg_replace('/[a-f0-9]{64}\.mp3$/D',str_repeat('0',64).'.mp3',$template);
            try {$negative=$head($bad??'');}catch(Throwable $ignored){}
            $tls=!empty($negative['tls']);$http=(int)($negative['http']??0);
            $cert=is_int($negative['expires']??null)?$negative['expires']:null;
            $put('HTTPS / Zertifikat',$tls?'OK':'Fehler',$tls?'TLS und Hostname geprüft.':'HTTPS-Verbindung oder Zertifikatsprüfung fehlgeschlagen.');
            $days=$cert!==null?(int)floor(($cert-$now)/(24*60*60)):null;
            $put('Zertifikat gültig bis',$days===null?'Nicht geprüft':($days<0?'Fehler':($days<14?'Prüfen':'OK')),
                $days===null?'Laufzeit nicht vom TLS-Backend geliefert.':date('d.m.Y H:i',$cert).' · '.$days.' Tage');
            $put('Ungültige Streamsignatur',$tls&&$http===403?'OK':'Fehler',$http===403?'HTTP 403 – Zugriff abgewiesen.':'Erwartet HTTP 403; erhalten HTTP '.$http.'.');
        }
        if ($nav) {
            $inventory=self::inventory($call,microtime(true)+12);
            $id=$inventory['sampleId'];unset($inventory['sampleId']);
            $url=$id!==''?IAHNavidrome::streamUrl($p,$id):null;
            if ($url!==null) {
                try {$positive=$head($url);}catch(Throwable $ignored){}
                $ok=!empty($positive['tls'])&&in_array((int)($positive['http']??0),[200,206],true)&&!empty($positive['mime']);
                $put('Signierter Musikstream',$ok?'OK':'Fehler',$ok?'Signierte HEAD-Anfrage mit Audio-Content-Type erfolgreich.':'Stream-Kopf nicht bestätigt (HTTP '.(int)($positive['http']??0).').');
            } else $put('Signierter Musikstream','Nicht geprüft','Kein prüfbarer Titel oder Proxy fehlt.');
            $put('Bibliothekszählung',$inventory['complete']?'OK':'Prüfen',$inventory['complete']?'Alle Seiten erfasst.':'Teilzählung, API- oder Zeitlimit erreicht; Werte sind Mindestzahlen.');
            $put('Neue Titel (30 Tage)',$inventory['newComplete']?'OK':'Prüfen',$inventory['newComplete']?'Bibliotheksdatum vorhanden; vollständige Erfassung.':'Teilweise Erfassung oder fehlende Datumsangaben.');
        }
        return ['checkedAt'=>$now,'checks'=>$checks,'inventory'=>$inventory,'certificateExpires'=>$cert];
    }
}
