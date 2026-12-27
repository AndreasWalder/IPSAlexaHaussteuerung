<?php
declare(strict_types=1);

/** Optional local Plex adapter. No external API, credential-bearing URLs or arbitrary destinations. */
final class IAHMusicPlex
{
    public const DEFAULTS=[
        'OwnAudioSource'=>'navidrome', // obsolete selection, retained for settings compatibility
        'OwnAudioPlexEnabled'=>false,'OwnAudioPlexAllowedHost'=>'','OwnAudioPlexServer'=>'','OwnAudioPlexToken'=>'',
        'OwnAudioPlexMusicSection'=>0,'OwnAudioPlexSigningKey'=>'',
        'OwnAudioPlexVideoEnabled'=>false,'OwnAudioPlexVideoSection'=>0,
        'OwnAudioPlexVideoTranscodeEnabled'=>false,'OwnAudioPlexVideoQuality'=>720,
        'OwnAudioPlexVideoAplEnabled'=>false,
    ];
    /** Independent provider switches. The legacy selector does not gate either provider. */
    public static function sources(array $p): array
    {
        if (empty($p['OwnAudioEnabled'])) return [];
        $out=[];
        if (!empty($p['OwnAudioNavEnabled'])) $out[]='navidrome';
        if (!empty($p['OwnAudioPlexEnabled']) && !empty($p['OwnAudioQueueEnabled'])) $out[]='plex';
        return $out;
    }
    public static function enabled(array $p): bool { return self::sources($p)!==[]; }
    public static function defaultSource(array $p): string {return self::sources($p)[0]??'';}
    public static function selected(array $p): bool { return ($p['musicProvider']??self::defaultSource($p))==='plex'; }
    public static function baseKind(string $kind): string
    {
        return preg_replace('/^(?:plex|navidrome)_/D','',$kind)??$kind;
    }
    public static function sourceFor(array $p,string $kind='',string $id=''): string
    {
        if (str_starts_with($kind,'plex_')||$kind==='video') return 'plex';
        if (str_starts_with($kind,'navidrome_')) return 'navidrome';
        if ($id!=='') return self::id($id)!==null?'plex':'navidrome';
        return self::defaultSource($p);
    }
    public static function scope(array $p,string $source): array
    {
        if (!in_array($source,self::sources($p),true)) throw new RuntimeException('music_source_disabled');
        return array_replace($p,['musicProvider'=>$source]);
    }
    public static function videoEnabled(array $p): bool
    {
        return !empty($p['OwnAudioEnabled'])&&!empty($p['OwnAudioPlexEnabled'])&&!empty($p['OwnAudioPlexVideoEnabled'])&&(int)($p['OwnAudioPlexVideoSection']??0)>0;
    }
    public static function videoQuality(array $p): int
    {
        $quality=(int)($p['OwnAudioPlexVideoQuality']??720);
        return in_array($quality,[480,720,1080],true)?$quality:720;
    }
    public static function transcodeEnabled(array $p): bool
    {
        return self::videoEnabled($p)&&!empty($p['OwnAudioPlexVideoTranscodeEnabled']);
    }
    /** Explicit suffixes choose just one source; otherwise try Navidrome then Plex. */
    public static function voice(array $p,string $phrase,callable $search): array
    {
        $sources=self::sources($p);
        if (preg_match('/\s+(?:auf|aus|über)\s+(plex|navidrome)$/iu',trim($phrase),$m)) {
            $source=strtolower($m[1]);$phrase=trim(substr(trim($phrase),0,-strlen($m[0])));
            $sources=in_array($source,$sources,true)?[$source]:[];
        }
        foreach ($sources as $source) {
            try {$tracks=$search(self::scope($p,$source),$phrase);if ($tracks) return $tracks;}
            catch(Throwable $ignored) {}
        }
        return [];
    }
    public static function id(string $id): ?string
    {
        return preg_match('/^px-([1-9][0-9]{0,11})$/D',$id,$m)?$m[1]:null;
    }
    private static function rawId($id): ?string
    {
        return (is_int($id)||is_string($id))&&preg_match('/^[1-9][0-9]{0,11}$/D',(string)$id)?(string)$id:null;
    }
    public static function config(array $p): bool
    {
        return IAHNavidrome::localServer((string)($p['OwnAudioPlexServer']??''))!==null
            && preg_match('/^[A-Za-z0-9_-]{1,256}$/D',(string)($p['OwnAudioPlexToken']??''))===1;
    }
    /** Validated numeric endpoints only. No raw keys from Plex enter an HTTP URL. */
    private static function fetch(array $p,string $path,array $params=[],int $offset=0,int $size=201,bool $image=false): string
    {
        if (!self::config($p)||!function_exists('curl_init')
            || !preg_match('~^/(?:library/sections(?:/[1-9][0-9]{0,11}/all)?|library/metadata/[1-9][0-9]{0,11}(?:/children|/allLeaves|/thumb)?|playlists(?:/[1-9][0-9]{0,11}(?:/items)?)?)$~D',$path))
            throw new RuntimeException('plex_config');
        $url=IAHNavidrome::localServer($p['OwnAudioPlexServer']).$path;
        if ($params) $url.='?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
        $h=curl_init($url); if ($h===false) throw new RuntimeException('plex_transport');
        $body='';$limit=$image?768*1024:4*1024*1024;
        try {
            $opts=[CURLOPT_HTTPHEADER=>['Accept: '.($image?'image/jpeg,image/png,image/webp':'application/json'),
                    'X-Plex-Token: '.$p['OwnAudioPlexToken'],'X-Plex-Container-Start: '.max(0,$offset),
                    'X-Plex-Container-Size: '.max(1,min(501,$size)),'X-Plex-Client-Identifier: IAHHausmusik'],
                CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT_MS=>1000,CURLOPT_TIMEOUT_MS=>2200,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_WRITEFUNCTION=>static function($h,string $chunk) use(&$body,$limit):int {
                    if (strlen($body)+strlen($chunk)>$limit) return 0;
                    $body.=$chunk;return strlen($chunk);
                }];
            if (defined('CURLOPT_PROTOCOLS_STR')) $opts[constant('CURLOPT_PROTOCOLS_STR')]='HTTP,HTTPS';
            else $opts[CURLOPT_PROTOCOLS]=CURLPROTO_HTTP|CURLPROTO_HTTPS;
            if (!curl_setopt_array($h,$opts)||curl_exec($h)!==true||curl_getinfo($h,CURLINFO_RESPONSE_CODE)!==200)
                throw new RuntimeException('plex_transport');
        } finally {curl_close($h);}
        return $body;
    }
    private static function request(array $p,string $path,array $params=[],int $offset=0,int $size=201): array
    {
        $r=json_decode(self::fetch($p,$path,$params,$offset,$size),true,64,JSON_THROW_ON_ERROR);
        if (!is_array($r['MediaContainer']??null)) throw new RuntimeException('plex_response');
        return $r['MediaContainer'];
    }
    public static function sections(array $p): array
    {
        $r=self::request($p,'/library/sections',[],0,501);$out=[];
        foreach ($r['Directory']??[] as $d) {
            $id=self::rawId($d['key']??null);$type=$d['type']??'';
            if ($id!==null&&in_array($type,['artist','movie','show'],true))
                $out[]=['id'=>$id,'type'=>$type,'title'=>IAHMusicCatalogue::clean($d['title']??'')];
        }
        return $out;
    }
    /** Select only formats supported by the native Alexa player; bridge independently rechecks part and section. */
    public static function format(array $r,bool $video=false): string
    {
        foreach ($r['Media']??[] as $m) {
            if (!is_array($m)||!is_array($m['Part']??null)||count($m['Part'])!==1) continue;
            $container=strtolower((string)($m['container']??''));$codec=strtolower((string)($m['audioCodec']??''));
            if ($video) {
                if ($container==='mp4'&&$codec==='aac'&&strtolower((string)($m['videoCodec']??''))==='h264'
                    && (int)($m['width']??0)>0&&(int)$m['width']<=1280&&(int)($m['height']??0)>0&&(int)$m['height']<=720) return 'mp4';
            } elseif ($container==='mp3'&&in_array($codec,['','mp3'],true)) return 'mp3';
            elseif (in_array($container,['mp4','m4a'],true)&&$codec==='aac') return 'm4a';
        }
        return '';
    }
    /** Return a source type and actual size from metadata, not a claim that
     * Plex or a particular Echo has already played this file. */
    public static function videoDetails(array $row): array
    {
        $direct=null;$candidate=null;
        foreach (array_slice($row['Media']??[],0,16) as $m) {
            if (!is_array($m)||!is_array($m['Part']??null)||count($m['Part'])!==1||empty($m['videoCodec'])) continue;
            $part=$m['Part'][0]??null;
            if (!is_array($part)||in_array($part['accessible']??true,[false,0,'0'],true)||in_array($part['exists']??true,[false,0,'0'],true)) continue;
            $d=['videoWidth'=>max(0,min(16*1024,(int)($m['width']??0))),
                'videoHeight'=>max(0,min(16*1024,(int)($m['height']??0))),
                'videoCodec'=>self::codec((string)$m['videoCodec']),
                'videoAudioCodec'=>self::codec((string)($m['audioCodec']??'')),
                'videoBitrate'=>max(0,min(1024*1024,(int)($m['bitrate']??0))),
                'videoCandidate'=>true];
            $candidate=$candidate??$d;
            if (self::format(['Media'=>[$m]],true)==='mp4') {$direct=$d;break;}
        }
        return $direct??$candidate??['videoCandidate'=>false];
    }
    private static function codec(string $value): string
    {
        $value=strtolower($value);
        return preg_match('/^[a-z0-9._-]{1,24}$/D',$value)?$value:'';
    }
    /** Normalize only metadata. Unsupported songs stay visible, never become a playable queue entry. */
    public static function convert(array $container,string $kind,int $section=0): array
    {
        $types=['artist'=>['artist'],'album'=>['album'],'song'=>['track'],'playlist'=>['playlist'],'video'=>['movie','episode','clip']];
        $out=[];
        foreach ($container['Metadata']??[] as $r) {
            if (!is_array($r)||!in_array($r['type']??'', $types[$kind]??[],true)) continue;
            $id=self::rawId($r['ratingKey']??null);
            if ($id===null) continue;
            if ($kind==='playlist') { if (($r['playlistType']??'')!=='audio') continue; }
            elseif ($section<=0||(int)($r['librarySectionID']??$container['librarySectionID']??0)!==$section) continue;
            $artist=self::rawId($r['grandparentRatingKey']??$r['parentRatingKey']??null);
            $out[]=['id'=>'px-'.$id,'title'=>IAHMusicCatalogue::clean($r['title']??''),'name'=>IAHMusicCatalogue::clean($r['title']??''),
                'artist'=>IAHMusicCatalogue::clean($r['grandparentTitle']??$r['parentTitle']??''),'album'=>IAHMusicCatalogue::clean($r['parentTitle']??''),
                'artistId'=>$artist===null?'':'px-'.$artist,'coverArt'=>'px-'.$id,'duration'=>intdiv(max(0,(int)($r['duration']??0)),1000),
                'provider'=>'plex','plexFormat'=>self::format($r,$kind==='video'),
                'created'=>isset($r['addedAt'])&&is_numeric($r['addedAt'])?gmdate('c',(int)$r['addedAt']):'']
                + ($kind==='video'?self::videoDetails($r):[]);
        }
        return $out;
    }
    private static function list(array $p,string $kind,string $query='',int $offset=0,int $size=201,array $extra=[]): array
    {
        $section=(int)($p[$kind==='video'?'OwnAudioPlexVideoSection':'OwnAudioPlexMusicSection']??0);
        if ($section<=0) throw new RuntimeException('plex_section');
        $types=['artist'=>8,'album'=>9,'song'=>10,'video'=>($extra['type']??1)];
        $params=['type'=>$types[$kind]]+$extra;
        if ($query!=='') $params['title']=$query;
        return self::request($p,'/library/sections/'.$section.'/all',$params,$offset,$size)+['librarySectionID'=>$section];
    }
    private static function metadata(array $p,string $id): array
    {
        $raw=self::id($id);if ($raw===null) throw new RuntimeException('plex_id');
        return self::request($p,'/library/metadata/'.$raw,[],0,2);
    }
    private static function children(array $p,string $id,string $kind): array
    {
        $raw=self::id($id);if ($raw===null) return [];
        $section=(int)($p['OwnAudioPlexMusicSection']??0);
        $parentKind=['artistAlbums'=>'artist','artistSongs'=>'artist','albumSongs'=>'album','playlistSongs'=>'playlist'][$kind];
        $parent=$kind==='playlistSongs'?self::request($p,'/playlists/'.$raw,[],0,2):self::metadata($p,$id);
        $parentRow=self::convert($parent,$parentKind,$section)[0]??[];
        if (($parentRow['id']??'')!==$id) return [];
        $path=$kind==='playlistSongs'?'/playlists/'.$raw.'/items':'/library/metadata/'.$raw.($kind==='artistSongs'?'/allLeaves':'/children');
        $r=self::request($p,$path,[],0,501);
        if ($kind!=='playlistSongs') $r+=['librarySectionID'=>$section];
        return self::convert($r,$kind==='artistAlbums'?'album':'song',$section);
    }
    /** OpenSubsonic-shaped adapter, to retain existing exact voice matching and album/playlist navigation. */
    public static function call(array $p,string $method,array $a): array
    {
        $section=(int)($p['OwnAudioPlexMusicSection']??0);$id=(string)($a['id']??'');
        switch ($method) {
            case 'ping': self::sections($p);return ['status'=>'ok'];
            case 'getArtists':
                $rows=self::convert(self::list($p,'artist','',0,501),'artist',$section);
                return ['artists'=>['index'=>[['artist'=>$rows]]]];
            case 'getAlbumList2':
                return ['albumList2'=>['album'=>self::convert(self::list($p,'album','',(int)($a['offset']??0),(int)($a['size']??51),['sort'=>'titleSort']),'album',$section)]];
            case 'search3':
                $r=[];foreach (['artist','album','song'] as $k) {
                    $n=(int)($a[$k.'Count']??0);
                    $r[$k]=$n>0?self::convert(self::list($p,$k,IAHMusicCatalogue::clean($a['query']??''),(int)($a[$k.'Offset']??0),$n),$k,$section):[];
                }
                return ['searchResult3'=>$r];
            case 'getArtist':
                $r=self::convert(self::metadata($p,$id),'artist',$section)[0]??[];
                if ($r) $r['album']=self::children($p,$id,'artistAlbums');
                return ['artist'=>$r];
            case 'getArtistTracks': return ['song'=>self::children($p,$id,'artistSongs')];
            case 'getAlbum': return ['album'=>['song'=>self::children($p,$id,'albumSongs')]];
            case 'getPlaylist': return ['playlist'=>['entry'=>self::children($p,$id,'playlistSongs')]];
            case 'getPlaylists':
                return ['playlists'=>['playlist'=>self::convert(self::request($p,'/playlists',['playlistType'=>'audio'],0,501),'playlist')]];
            case 'getSong': return ['song'=>self::convert(self::metadata($p,$id),'song',$section)];
            case 'getRandomSongs':
                return ['randomSongs'=>['song'=>self::convert(self::list($p,'song','',0,(int)($a['size']??100),['sort'=>'random']),'song',$section)]];
            default: throw new RuntimeException('plex_method');
        }
    }
    public static function browse(array $p,string $kind,string $query,string $id,int $offset,int $size=50): array
    {
        if ($kind==='video') {
            if (!self::videoEnabled($p)||$id!=='') return ['rows'=>[],'more'=>false];
            // Movie libraries and TV libraries are isolated by their configured section.
            $section=(int)$p['OwnAudioPlexVideoSection'];$type=1;
            foreach (self::sections($p) as $s) if ((int)$s['id']===$section&&$s['type']==='show') $type=4;
            $raw=self::list($p,'video',IAHMusicCatalogue::clean($query),$offset,$size+1,['type'=>$type]);
            $rows=IAHMusicCatalogue::rows(self::convert($raw,'video',$section),'video');
            foreach ($rows as &$row) $row+=self::videoPlan($p,$row);
            unset($row);
        } elseif (in_array($kind,['artist','album','song'],true)&&$id==='') {
            $raw=self::list($p,$kind,IAHMusicCatalogue::clean($query),$offset,$size+1,['sort'=>'titleSort']);
            $rows=IAHMusicCatalogue::rows(self::convert($raw,$kind,(int)$p['OwnAudioPlexMusicSection']),$kind);
        } else {
            // Nested and playlist lists are bounded to 501 entries.
            $result=IAHMusicCatalogue::browse(static fn($m,$a)=>self::call($p,$m,$a),$kind,$query,$id,$offset);
            $rows=$result['rows']??[];
            return ['rows'=>array_slice($rows,0,$size),'more'=>count($rows)>$size||!empty($result['more'])];
        }
        return ['rows'=>array_slice($rows,0,$size),'more'=>count($raw['Metadata']??[])>$size||((int)($raw['totalSize']??0)>$offset+$size)];
    }
    public static function streamUrl(array $p,string $id,string $format,string $kind='audio',?int $now=null): ?string
    {
        $raw=self::id($id);$key=(string)($p['OwnAudioPlexSigningKey']??'');$host=strtolower(trim((string)(($p['OwnAudioPlexAllowedHost']??'')?:($p['OwnAudioAllowedHost']??''))));
        if ($raw===null||!preg_match('/^[a-fA-F0-9]{64}$/D',$key)
            || !($kind==='audio'&&in_array($format,['mp3','m4a'],true)||$kind==='video'&&$format==='mp4')) return null;
        $expires=($now??time())+($kind==='video'?3*60*60:30*60);
        $sig=hash_hmac('sha256',"v2\n".$kind."\n".$raw."\n".$format."\n".$expires,$key);
        $url='https://'.$host.'/hausmusik/v2/plex/'.$kind.'/'.$raw.'/'.$expires.'/'.$sig.'.'.$format;
        return IAHOwnAudio::validUrl($url,$host)?$url:null;
    }
    /** Direct first, then optional HLS. 1080p is an experimental maximum
     * for transcoding; direct playback keeps the proven 720p restriction. */
    public static function videoPlan(array $p,array $row): array
    {
        $quality=self::transcodeEnabled($p)?self::videoQuality($p):720;
        $maxWidth=[480=>854,720=>1280,1080=>1920][$quality];
        $width=(int)($row['videoWidth']??0);$height=(int)($row['videoHeight']??0);
        $mode='unsupported';
        if (self::videoEnabled($p)&&($row['plexFormat']??'')==='mp4'
            && (!$width||!$height||($width<=$maxWidth&&$height<=$quality))) $mode='direct';
        elseif (self::transcodeEnabled($p)&&!empty($row['videoCandidate'])) $mode='hls';
        return ['videoMode'=>$mode,'videoQuality'=>$mode==='hls'?$quality:0];
    }
    public static function hlsUrl(array $p,string $id,?int $now=null,?string $nonce=null): ?string
    {
        if (!self::transcodeEnabled($p)) return null;
        $raw=self::id($id);$key=(string)($p['OwnAudioPlexSigningKey']??'');
        $host=strtolower(trim((string)(($p['OwnAudioPlexAllowedHost']??'')?:($p['OwnAudioAllowedHost']??''))));
        if ($raw===null||!preg_match('/^[a-fA-F0-9]{64}$/D',$key)) return null;
        $nonce=$nonce??bin2hex(random_bytes(16));
        if (!preg_match('/^[a-f0-9]{32}$/D',$nonce)) return null;
        $quality=self::videoQuality($p);$expires=($now??time())+3*60*60;
        $sig=hash_hmac('sha256',"hls1\n".$raw."\n".$quality."\n".$expires."\n".$nonce,$key);
        $url='https://'.$host.'/hausmusik/v2/plex/hls/'.$raw.'/'.$quality.'/'.$expires.'/'.$nonce.'/'.$sig.'/index.m3u8';
        return IAHOwnAudio::validUrl($url,$host)?$url:null;
    }
    public static function videoUrl(array $p,array $row): ?string
    {
        $mode=self::videoPlan($p,$row)['videoMode'];
        return match($mode) {
            'direct'=>self::streamUrl($p,$row['id'],'mp4','video'),
            'hls'=>self::hlsUrl($p,$row['id']),
            default=>null,
        };
    }
    public static function trackUrl(array $p,array $t): ?string
    {
        if (($t['provider']??'')!=='plex') return ($p['OwnAudioNavEnabled']??true)?IAHNavidrome::streamUrl($p,$t['id']):null;
        if (empty($p['OwnAudioPlexEnabled'])||!self::config($p)||(int)($p['OwnAudioPlexMusicSection']??0)<=0) return null;
        return self::streamUrl($p,$t['id'],(string)($t['plexFormat']??''));
    }
    public static function artProps(array $p): array
    {
        if (!preg_match('/^[a-fA-F0-9]{64}$/D',(string)($p['OwnAudioNavSigningKey']??'')))
            $p['OwnAudioNavSigningKey']=$p['OwnAudioPlexSigningKey']??'';
        return $p;
    }
    public static function cover(array $p,string $id,int $size=180): ?array
    {
        if (self::id($id)===null) return !empty($p['OwnAudioNavEnabled'])?IAHNavidrome::cover($p,$id,$size):null;
        if (empty($p['OwnAudioPlexEnabled'])||!self::config($p)) return null;
        $r=self::metadata($p,$id);$section=(int)($p['OwnAudioPlexMusicSection']??0);
        if (!self::convert($r,'song',$section)&&!self::convert($r,'artist',$section)&&!self::convert($r,'album',$section)) return null;
        return IAHNavidrome::rasterCover(self::fetch($p,'/library/metadata/'.self::id($id).'/thumb',[],0,1,true),768*1024);
    }
    public static function video(array $p,string $id): array
    {
        if (!self::videoEnabled($p)) return IAHMusicQueue::result('video_disabled','Plex-Videotest ist deaktiviert.');
        $row=self::convert(self::metadata($p,$id),'video',(int)$p['OwnAudioPlexVideoSection'])[0]??null;
        $url=$row===null||$row['id']!==$id?null:self::videoUrl($p,$row);
        if ($url===null) return IAHMusicQueue::result('video_unsupported','Video nicht verfügbar oder Transcodierung deaktiviert.');
        $mode=self::videoPlan($p,$row);
        return IAHMusicQueue::result($mode['videoMode']==='hls'?'video_hls_launch_sent':'video_launch_sent','',
            ['type'=>'VideoApp.Launch','videoItem'=>['source'=>$url,'metadata'=>['title'=>$row['title']]]])
            + $mode;
    }
    public static function health(array $p): array
    {
        $checks=[];$put=static function($check,$status,$detail)use(&$checks){$checks[]=compact('check','status','detail');};
        $put('Plex-Zugang',self::config($p)?'OK':'Fehler','Private IPv4 und Tokenformat; Rechte separat prüfen.');
        $url=self::streamUrl($p,'px-1','mp3');$cert=null;$inventory=null;
        if ($url!==null) {
            $bad=preg_replace('/[a-f0-9]{64}\.mp3$/D',str_repeat('0',64).'.mp3',$url);
            $head=IAHMusicHealth::head($bad);$cert=$head['expires'];
            $put('HTTPS / Zertifikat',$head['tls']?'OK':'Fehler',$head['tls']?'TLS und Hostname geprüft.':'TLS-Verbindung fehlgeschlagen.');
            $days=$cert===null?null:(int)floor(($cert-time())/(24*60*60));
            $put('Zertifikat gültig bis',$days===null?'Nicht geprüft':($days<0?'Fehler':($days<14?'Prüfen':'OK')),$cert?date('d.m.Y H:i',$cert).' · '.$days.' Tage':'Gültigkeitsdatum nicht verfügbar.');
            $put('Ungültige Plex-Signatur',$head['http']===403?'OK':'Fehler','Erwartet HTTP 403; erhalten HTTP '.$head['http'].'.');
        } else $put('Plex-Proxy','Fehler','Hostname oder Signaturschlüssel ungültig.');
        try {
            $sections=self::sections($p);$music=(int)$p['OwnAudioPlexMusicSection'];$found=false;
            foreach ($sections as $s) if ((int)$s['id']===$music&&$s['type']==='artist') $found=true;
            $put('Plex erreichbar','OK','API-Anmeldung bestätigt.');
            $put('Musikbibliothek',$found?'OK':'Fehler',$found?'Musikbibliothek gefunden.':'Bibliotheks-ID prüfen.');
            if ($found) {
                $counts=[];$new=[];$recent=0;$complete=false;$sample=null;
                foreach (['artist','album','song'] as $kind) {
                    $r=self::list($p,$kind,'',0,$kind==='song'?100:1,$kind==='song'?['sort'=>'addedAt:desc']:[]);
                    $rows=$r['Metadata']??[];$counts[$kind]=['count'=>max(count($rows),(int)($r['totalSize']??0)),'complete'=>isset($r['totalSize'])||count($rows)<($kind==='song'?100:1)];
                    if ($kind!=='song') continue;
                    $min=time()-30*24*60*60;
                    foreach (self::convert($r,'song',$music) as $row) {
                        if ($sample===null&&$row['plexFormat']!=='') $sample=$row;
                        $t=strtotime($row['created']);if ($t===false||$t<$min) continue;
                        ++$recent;if(count($new)<30)$new[]=['title'=>$row['title'],'artist'=>$row['artist'],'album'=>$row['album'],'addedAt'=>$t];
                    }
                    $complete=$counts[$kind]['complete']&&$counts[$kind]['count']===count($rows)&&count($rows)===count(array_filter($rows,static fn($r)=>is_numeric($r['addedAt']??null)));
                }
                $inventory=['counts'=>$counts,'newSongs'=>$new,'newCount'=>$recent,'newComplete'=>$complete];
                if ($sample!==null&&($signed=self::trackUrl($p,$sample))!==null) {
                    $h=IAHMusicHealth::head($signed);$ok=$h['tls']&&in_array($h['http'],[200,206],true)&&$h['mime']!=='';
                    $put('Signierter Plex-Musikstream',$ok?'OK':'Fehler','HEAD HTTP '.$h['http'].'; keine Wiedergabe gestartet.');
                } else $put('Signierter Plex-Musikstream','Nicht geprüft','Kein kompatibler Beispieltitel oder Proxy fehlt.');
            }
        } catch(Throwable $ignored) { $put('Plex API / Bibliothek','Fehler','Anmeldung oder Bibliotheksabfrage fehlgeschlagen.'); }
        if (!empty($p['OwnAudioPlexVideoEnabled']) && !self::videoEnabled($p)) {
            $put('Video-Pilot','Fehler','Aktivierung und separate Video-Bibliotheks-ID prüfen.');
        } elseif (!self::videoEnabled($p)) {
            $put('Video-Pilot','Deaktiviert','VideoApp und echtes Echo Show separat prüfen.');
        } else {
            $put('Video-Pilot','Prüfen','Keine Wiedergabe gestartet. VideoApp am Echo Show separat testen.');
            try {
                $section=(int)$p['OwnAudioPlexVideoSection'];$type=null;
                foreach (self::sections($p) as $s) if ((int)$s['id']===$section)
                    $type=['movie'=>1,'show'=>4][$s['type']]??null;
                $put('Video-Bibliothek',$type===null?'Fehler':'OK',$type===null?'Film- oder Serienbibliotheks-ID prüfen.':'Konfigurierte Videobibliothek gefunden.');
                if ($type!==null) {
                    $raw=self::list($p,'video','',0,100,['type'=>$type]);
                    $samples=[];$counts=['direct'=>0,'hls'=>0,'unsupported'=>0];
                    foreach (self::convert($raw,'video',$section) as $row) {
                        $mode=self::videoPlan($p,$row)['videoMode'];++$counts[$mode];
                        if ($mode!=='unsupported'&&!isset($samples[$mode])) $samples[$mode]=$row;
                    }
                    $put('Videoformate (erste 100)','OK','Direkt: '.$counts['direct'].' · HLS-Kandidaten: '.$counts['hls'].' · Nicht kompatibel: '.$counts['unsupported']);
                    $sample=$samples['direct']??null;
                    $url=$sample===null?null:self::videoUrl($p,$sample);
                    if ($url===null) $put('Signierter Plex-Videostream','Nicht geprüft','Kein direkt kompatibles MP4 in der Stichprobe.');
                    else {
                        $h=IAHMusicHealth::head($url,true);
                        $ok=$h['tls']&&in_array($h['http'],[200,206],true)&&$h['mime']==='video/mp4';
                        $put('Signierter Plex-Videostream',$ok?'OK':'Fehler','HEAD HTTP '.$h['http'].'; keine Wiedergabe gestartet.');
                    }
                    if (self::transcodeEnabled($p)) {
                        $quality=self::videoQuality($p);
                        $put('HLS-Transcodierung','Prüfen','Ziel '.$quality.'p; Plex übernimmt H.264/AAC; eine Bridge-Sitzung gleichzeitig.');
                        $sample=$samples['hls']??$samples['direct']??null;
                        $url=$sample===null?null:self::hlsUrl($p,$sample['id']);
                        if ($url===null) $put('HLS-Freigabe','Nicht geprüft','Kein geeigneter Beispieltitel in der Stichprobe.');
                        else {
                            $h=IAHMusicHealth::head($url,true,true);
                            $ok=$h['tls']&&$h['http']===200&&$h['mime']==='application/vnd.apple.mpegurl';
                            $put('HLS-Freigabe',$ok?'OK':'Fehler','HEAD HTTP '.$h['http'].'; nur Freigabe und Metadaten, kein Transcoder gestartet.');
                        }
                    } else $put('HLS-Transcodierung','Deaktiviert','Direktwiedergabe bleibt verfügbar.');
                }
            } catch(Throwable $ignored) {$put('Plex Video-API','Fehler','Videobibliothek konnte nicht geprüft werden.');}
        }
        $put('Firewall / Alexa-Signatur','Nicht geprüft','Router, NAS-Firewall und Patami-Signaturmodus separat prüfen.');
        return ['checkedAt'=>time(),'source'=>'plex','checks'=>$checks,'inventory'=>$inventory,'certificateExpires'=>$cert];
    }
}
