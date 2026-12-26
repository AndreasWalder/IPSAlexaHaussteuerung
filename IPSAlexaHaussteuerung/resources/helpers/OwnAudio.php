<?php
declare(strict_types=1);

/** AudioPlayer policy for configured streams and optional private Navidrome lookups. */
if (!class_exists('IAHOwnAudio', false)) {
    final class IAHOwnAudio
    {
        public const INTENTS = ['HausmusikTestIntent', 'HausmusikPlayIntent', 'HausmusikStopIntent'];

        private static function alias(string $text): string
        {
            return strtolower(strtr(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), [
                'Ä'=>'ä', 'Ö'=>'ö', 'Ü'=>'ü', 'ẞ'=>'ß',
            ]));
        }

        /** Only the explicitly configured exact DNS host, public TLS on 443, no credentials. */
        public static function validUrl(string $url, string $allowedHost): bool
        {
            $host = strtolower(trim($allowedHost));
            if (strlen($host) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $host)
                || preg_match('/\.(?:local|localhost|internal|lan|home|test|invalid|example|onion)$/D', $host)
                || strlen($url) > 4096 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
                || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $url)) return false;
            $p = parse_url($url);
            return is_array($p) && strtolower((string)($p['scheme'] ?? '')) === 'https'
                && strtolower((string)($p['host'] ?? '')) === $host
                && (!isset($p['port']) || $p['port'] === 443)
                && !isset($p['user']) && !isset($p['pass'])
                && !isset($p['fragment'])
                && str_starts_with((string)($p['path'] ?? ''), '/')
                && strlen((string)($p['path'] ?? '')) > 1;
        }

        /** Separate, short-lived image capability. Never expose the global icon token or NAS credentials. */
        public static function artworkSignature(string $secret, int $source, string $kind, string $cover, int $expires): string
        {
            return hash_hmac('sha256', "iah-art-v1\n".$source."\n".$kind."\n".$cover."\n".$expires,$secret);
        }

        public static function artworkAuthorized(array $props, string $kind, string $cover, int $expires, string $signature, ?int $now=null): bool
        {
            $secret=(string)($props['OwnAudioNavSigningKey']??'');
            $source=(int)($props['musicArtworkSource']??0);
            $now=$now??time();
            if ($source<=0 || !preg_match('/^[a-fA-F0-9]{64}$/D',$secret)
                || !in_array($kind,['art','background'],true)
                || ($cover!=='' && !IAHNavidrome::validId($cover))
                || ($kind==='background' && $cover!=='')
                || $expires<=$now || $expires>$now+2*60*60+60
                || !preg_match('/^[a-f0-9]{64}$/D',$signature)) return false;
            return hash_equals(self::artworkSignature($secret,$source,$kind,$cover,$expires),$signature);
        }

        public static function artworkUrl(array $props, string $kind, string $cover='', ?int $now=null): ?string
        {
            $base=rtrim((string)($props['musicArtworkBase']??''),'/');
            $host=parse_url($base,PHP_URL_HOST);
            $parts=parse_url($base);
            if (!is_string($host) || !is_array($parts)
                || isset($parts['query']) || isset($parts['fragment'])) return null;
            $secret=(string)($props['OwnAudioNavSigningKey']??'');
            $source=(int)($props['musicArtworkSource']??0);
            $expires=($now??time())+2*60*60;
            if ($source<=0 || !preg_match('/^[a-fA-F0-9]{64}$/D',$secret)) return null;
            $signature=self::artworkSignature($secret,$source,$kind,$cover,$expires);
            if (!self::artworkAuthorized($props,$kind,$cover,$expires,$signature,$now)) return null;
            $url=$base.'/hook/iah-hausmusik-art.jpg?'.http_build_query(
                ['source'=>$source,'kind'=>$kind,'cover'=>$cover,'expires'=>$expires,'sig'=>$signature],'','&',PHP_QUERY_RFC3986);
            return self::validUrl($url,$host)?$url:null;
        }

        /** Alexa requires all four metadata fields or none. */
        public static function audioItem(array $props,array $stream,string $title,string $subtitle,string $cover=''): array
        {
            $item=['stream'=>$stream];
            if ($cover!=='' && !IAHNavidrome::validId($cover)) $cover='';
            $art=self::artworkUrl($props,'art',$cover);
            $background=self::artworkUrl($props,'background');
            if ($art!==null && $background!==null) {
                $item['metadata']=['title'=>$title,'subtitle'=>$subtitle?:'Hausmusik',
                    'art'=>['sources'=>[['url'=>$art]]],
                    'backgroundImage'=>['sources'=>[['url'=>$background]]]];
            }
            return $item;
        }

        /** Preserve the Patami SDK object; audio callbacks must not contain speech or session fields. */
        public static function silentEventResponse(object $answer, array $directive): ?object
        {
            $body = static function(array $v): array {
                return is_array($v['response'] ?? null) ? $v['response'] : $v;
            };
            $valid = static function() use ($answer,$directive,$body): bool {
                $v = json_decode(json_encode($answer, JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR);
                if (!is_array($v)) return false;
                $r=$body($v);
                if (($r['directives']??null)!==[$directive]) return false;
                foreach (['outputSpeech','reprompt','card','shouldEndSession','sessionAttributes'] as $field)
                    if (array_key_exists($field,$r) || array_key_exists($field,$v)) return false;
                return true;
            };
            try {
                if ($valid()) return $answer;
                $ref=new ReflectionObject($answer);
                do {
                    foreach ($ref->getProperties() as $property) {
                        if ($property->isStatic() || $property->isReadOnly() || !$property->isInitialized($answer)) continue;
                        $property->setAccessible(true);
                        $value=$property->getValue($answer);
                        if (!is_array($value)) continue;
                        $next=$value;
                        if (is_array($next['response']??null)) $r=&$next['response']; else $r=&$next;
                        if (($r['directives']??null)!==[$directive]) { unset($r); continue; }
                        foreach (['outputSpeech','reprompt','card','shouldEndSession','sessionAttributes'] as $f) unset($r[$f],$next[$f]);
                        unset($r);
                        $confirmed=false;
                        try {
                            $property->setValue($answer,$next);
                            $confirmed=$valid();
                            if ($confirmed) return $answer;
                        } finally {
                            if (!$confirmed) $property->setValue($answer,$value);
                        }
                    }
                    $ref=$ref->getParentClass();
                } while($ref!==false);
            } catch(Throwable $ignored) {}
            return null;
        }

        /** @return array{code:string,speech:string,directive?:array} */
        public static function decide(array $props, string $intent, string $alias, ?callable $transport = null): array
        {
            if (!in_array($intent, self::INTENTS, true)) return ['code'=>'unhandled', 'speech'=>''];
            if (($props['OwnAudioEnabled'] ?? false) !== true) {
                return ['code'=>'disabled', 'speech'=>'Hausmusik ist deaktiviert.'];
            }
            if ($intent === 'HausmusikStopIntent') {
                return ['code'=>'stop_sent', 'speech'=>'Ich stoppe die Hausmusik.',
                    'directive'=>['type'=>'AudioPlayer.Stop']];
            }
            $search = self::alias($intent === 'HausmusikTestIntent'
                ? (string)($props['OwnAudioTestAlias'] ?? 'test') : $alias);
            if ($search === '' || strlen($search) > 160) {
                return ['code'=>'missing_alias', 'speech'=>'Welchen eigenen Stream möchtest du hören?'];
            }
            $catalog = json_decode((string)($props['OwnAudioStreams'] ?? '[]'), true);
            if (!is_array($catalog) || !array_is_list($catalog) || count($catalog) > 100) {
                return ['code'=>'invalid_catalog', 'speech'=>'Die Hausmusik-Konfiguration ist ungültig.'];
            }
            $matches = [];
            foreach ($catalog as $row) {
                if (!is_array($row) || ($row['enabled'] ?? false) !== true) continue;
                $name = trim((string)($row['name'] ?? ''));
                $keys = array_map([self::class, 'alias'], explode(',', $name . ',' . (string)($row['aliases'] ?? '')));
                if (in_array($search, $keys, true)) $matches[] = $row;
            }
            if (count($matches) !== 1) {
                return count($matches) === 0
                    ? IAHNavidrome::decide($props, $search, $intent === 'HausmusikTestIntent', $transport)
                    : ['code'=>'duplicate_alias', 'speech'=>'Dieser Streamname ist mehrfach vergeben.'];
            }
            $row = $matches[0];
            $name = trim((string)($row['name'] ?? ''));
            $url = trim((string)($row['url'] ?? ''));
            if ($name === '' || strlen($name) > 160 || preg_match('/[\x00-\x1f\x7f<>]/', $name)
                || !self::validUrl($url, (string)($props['OwnAudioAllowedHost'] ?? ''))) {
                return ['code'=>'invalid_stream', 'speech'=>'Für diesen Stream ist keine gültige HTTPS-Adresse eingerichtet.'];
            }
            // Speech never includes the URL, bearer link, or other configuration.
            return ['code'=>'play_sent', 'speech'=>'Ich starte ' . $name . '.',
                'directive'=>[
                    'type'=>'AudioPlayer.Play',
                    'playBehavior'=>'REPLACE_ALL',
                    'audioItem'=>self::audioItem($props,
                        ['token'=>'iah-audio-' . bin2hex(random_bytes(16)), 'url'=>$url, 'offsetInMilliseconds'=>0],
                        $name,'Hausmusik'),
                ]];
        }
    }
}

/**
 * Private OpenSubsonic lookup. Only known read-only methods on a configured
 * RFC1918 IPv4 endpoint; signed media URLs contain no Subsonic credentials.
 */
if (!class_exists('IAHNavidrome', false)) {
    final class IAHNavidrome
    {
        private const METHODS = ['ping', 'search3', 'getRandomSongs', 'getPlaylists', 'getPlaylist', 'getArtists', 'getArtist', 'getAlbum', 'getAlbumList2', 'getSong'];
        public const STREAM_TTL = 30 * 60;

        public static function localServer(string $raw): ?string
        {
            $p = parse_url(trim($raw));
            if (!is_array($p) || !in_array(($p['scheme'] ?? ''), ['http','https'], true)
                || isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])
                || !in_array(($p['path'] ?? ''), ['', '/'], true)) return null;
            $ip = (string)($p['host'] ?? '');
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                || !preg_match('/^(?:10\.|192\.168\.|172\.(?:1[6-9]|2[0-9]|3[01])\.)/', $ip)) return null;
            $port = $p['port'] ?? null;
            if ($port !== null && ($port < 1 || $port > (256 * 256 - 1))) return null;
            return $p['scheme'] . '://' . $ip . ($port === null ? '' : ':' . $port);
        }

        public static function validId(string $id): bool
        {
            return preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $id) === 1;
        }

        public static function streamUrl(array $props, string $id, ?int $now = null): ?string
        {
            $host = strtolower(trim((string)($props['OwnAudioAllowedHost'] ?? '')));
            $secret = (string)($props['OwnAudioNavSigningKey'] ?? '');
            if (!self::validId($id) || !preg_match('/^[a-fA-F0-9]{64}$/D', $secret)) return null;
            $expires = ($now ?? time()) + self::STREAM_TTL;
            $signature = hash_hmac('sha256', "v1\n" . $id . "\n" . $expires, $secret);
            $url = 'https://' . $host . '/hausmusik/v1/audio/' . $id . '/' . $expires . '/' . $signature . '.mp3';
            return IAHOwnAudio::validUrl($url, $host) ? $url : null;
        }

        /** Call the exact private NAS IP via a bounded request, without redirects or proxies. */
        public static function request(array $props, string $method, array $parameters = []): array
        {
            if (!in_array($method, self::METHODS, true)) throw new RuntimeException('nav_method');
            $base = self::localServer((string)($props['OwnAudioNavServer'] ?? ''));
            $user = (string)($props['OwnAudioNavUser'] ?? '');
            $pass = (string)($props['OwnAudioNavPassword'] ?? '');
            if ($base === null || trim($user) === '' || $pass === '' || !function_exists('curl_init')) {
                throw new RuntimeException('nav_config');
            }
            $salt = bin2hex(random_bytes(16));
            $query = http_build_query(['u'=>$user,'t'=>md5($pass . $salt),'s'=>$salt,
                'v'=>'1.16.1','c'=>'IAHHausmusik','f'=>'json'] + $parameters, '', '&', PHP_QUERY_RFC3986);
            $handle = curl_init($base . '/rest/' . $method . '.view?' . $query);
            if ($handle === false) throw new RuntimeException('nav_connection');
            $body = '';
            try {
                $options = [
                    CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROXY=>'', CURLOPT_CONNECTTIMEOUT_MS=>1000,
                    CURLOPT_TIMEOUT_MS=>1800,
                    CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
                    CURLOPT_WRITEFUNCTION=>static function ($handle, string $chunk) use (&$body): int {
                        if (strlen($body) + strlen($chunk) > 2 * 1024 * 1024) return 0;
                        $body .= $chunk;
                        return strlen($chunk);
                    },
                ];
                if (defined('CURLOPT_PROTOCOLS_STR')) $options[constant('CURLOPT_PROTOCOLS_STR')] = 'HTTP,HTTPS';
                else $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
                if (!curl_setopt_array($handle, $options)) throw new RuntimeException('nav_connection');
                if (curl_exec($handle) !== true || curl_getinfo($handle, CURLINFO_RESPONSE_CODE) !== 200) {
                    throw new RuntimeException('nav_connection');
                }
            } finally { curl_close($handle); }
            $decoded = json_decode($body, true);
            $result = is_array($decoded) ? ($decoded['subsonic-response'] ?? null) : null;
            if (!is_array($result)) throw new RuntimeException('nav_response');
            if (($result['status'] ?? '') !== 'ok') throw new RuntimeException('nav_auth_or_api');
            return $result;
        }

        /** Small raster cover, requested only from the user's configured private NAS. */
        public static function cover(array $props, string $id, int $size=180): ?array
        {
            if (!self::validId($id) || !function_exists('curl_init')) return null;
            $base=self::localServer((string)($props['OwnAudioNavServer']??''));
            $user=(string)($props['OwnAudioNavUser']??''); $pass=(string)($props['OwnAudioNavPassword']??'');
            if ($base===null || $user==='' || $pass==='') return null;
            $salt=bin2hex(random_bytes(16));
            $query=http_build_query(['u'=>$user,'t'=>md5($pass.$salt),'s'=>$salt,'v'=>'1.16.1','c'=>'IAHHausmusik',
                'id'=>$id,'size'=>max(64,min(512,$size))],'','&',PHP_QUERY_RFC3986);
            $h=curl_init($base.'/rest/getCoverArt.view?'.$query);
            if ($h===false) return null;
            $body=''; $maxBytes=$size>180?768*1024:192*1024;
            try {
                $options=[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT_MS=>1000,
                    CURLOPT_TIMEOUT_MS=>1800,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                    CURLOPT_WRITEFUNCTION=>static function($h,string $chunk) use(&$body,$maxBytes): int {
                        if (strlen($body)+strlen($chunk)>$maxBytes) return 0;
                        $body.=$chunk; return strlen($chunk);
                    }];
                if (defined('CURLOPT_PROTOCOLS_STR')) $options[constant('CURLOPT_PROTOCOLS_STR')]='HTTP,HTTPS';
                else $options[CURLOPT_PROTOCOLS]=CURLPROTO_HTTP|CURLPROTO_HTTPS;
                if (!curl_setopt_array($h,$options) || curl_exec($h)!==true || curl_getinfo($h,CURLINFO_RESPONSE_CODE)!==200) return null;
            } finally {curl_close($h);}
            return self::rasterCover($body,$maxBytes);
        }

        public static function rasterCover(string $body,int $maxBytes=192*1024): ?array
        {
            if (strlen($body)<16 || strlen($body)>min(768*1024,$maxBytes) || !function_exists('getimagesizefromstring')) return null;
            $info=@getimagesizefromstring($body);
            $mime=is_array($info)?(string)($info['mime']??''):'';
            if (!in_array($mime,['image/png','image/jpeg','image/webp'],true) || $info[0]<1 || $info[1]<1
                || $info[0]>1024 || $info[1]>1024) return null;
            return ['mime'=>$mime,'data'=>base64_encode($body)];
        }

        private static function normal(string $s): string
        {
            $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
            return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8')
                : strtolower(strtr($s, ['Ä'=>'ä','Ö'=>'ö','Ü'=>'ü','ẞ'=>'ß']));
        }

        private static function text(string $s): string
        {
            $s = trim(preg_replace('/[\x00-\x1f\x7f<>]/u', '', $s) ?? '');
            return preg_match('/^.{0,100}/us', $s, $m) ? $m[0] : '';
        }

        private static function songs($items): array
        {
            if (!is_array($items)) return [];
            if (isset($items['id'])) $items = [$items];
            return array_values(array_filter($items, static function ($item): bool {
                return is_array($item) && is_string($item['id'] ?? null) && self::validId($item['id'])
                    && is_string($item['title'] ?? null) && self::text($item['title']) !== ''
                    && ($item['isDir'] ?? false) !== true;
            }));
        }

        /** Select one track. Automatic queue advancement requires a verified Alexa event gateway. */
        public static function select(string $phrase, bool $test, callable $call): ?array
        {
            $q = self::normal($phrase);
            if ($test || in_array($q, ['zufall','zufällig','zufällige musik','zufallsmusik','random'], true)) {
                $songs = self::songs($call('getRandomSongs', ['size'=>1])['randomSongs']['song'] ?? []);
                return $songs[0] ?? null;
            }
            if (preg_match('/^(?:meine?\s+)?(?:playlist|wiedergabeliste)\s+(.+)$/u', $q, $m)
                || preg_match('/^(?:meine?\s+)?(.+?)[\s-]+(?:playlist|wiedergabeliste)$/u', $q, $m)) {
                $name = trim($m[1]);
                $rows = $call('getPlaylists', [])['playlists']['playlist'] ?? [];
                if (!is_array($rows)) return null;
                if (isset($rows['id'])) $rows = [$rows];
                $matches = array_values(array_filter($rows, static fn($r): bool =>
                    is_array($r) && self::normal((string)($r['name'] ?? '')) === $name
                    && self::validId((string)($r['id'] ?? ''))));
                if (count($matches) !== 1) return null;
                $songs = self::songs($call('getPlaylist', ['id'=>$matches[0]['id']])['playlist']['entry'] ?? []);
                return $songs[0] ?? null;
            }
            $artistOnly = preg_match('/^(?:musik von|von|künstler)\s+(.+)$/u', $q, $m) === 1;
            if ($artistOnly) $q = trim($m[1]);
            if ($q === '' || strlen($q) > 160 || preg_match('/[\x00-\x1f\x7f<>]/', $q)) return null;
            // Do not turn arbitrary pasted URLs into a search or remote fetch.
            if (str_contains($q, '://')) return null;
            $songs = self::songs($call('search3', ['query'=>$q,'songCount'=>30,'albumCount'=>0,'artistCount'=>0])
                ['searchResult3']['song'] ?? []);
            $best = null;
            $score = 0;
            foreach ($songs as $song) {
                $title = self::normal((string)$song['title']);
                $artist = self::normal((string)($song['artist'] ?? ''));
                $album = self::normal((string)($song['album'] ?? ''));
                $rank = $artistOnly ? ($artist === $q ? 5 : 0)
                    : ($title === $q ? 6 : ($artist === $q ? 5 : ($album === $q ? 4 :
                        (str_contains($title . ' ' . $artist . ' ' . $album, $q) ? 2 : 1))));
                if ($rank > $score) { $score = $rank; $best = $song; }
            }
            return $best;
        }

        public static function decide(array $props, string $phrase, bool $test, ?callable $transport = null): array
        {
            if (($props['OwnAudioNavEnabled'] ?? false) !== true) return ['code'=>'not_found','speech'=>'Diesen eigenen Stream habe ich nicht gefunden.'];
            if (self::streamUrl($props, 'config-check') === null
                || self::localServer((string)($props['OwnAudioNavServer'] ?? '')) === null
                || trim((string)($props['OwnAudioNavUser'] ?? '')) === ''
                || (string)($props['OwnAudioNavPassword'] ?? '') === '') {
                return ['code'=>'nav_config','speech'=>'Navidrome oder der geschützte Musikzugang ist noch nicht eingerichtet.'];
            }
            try {
                $call = $transport ?? static fn(string $method, array $params): array => self::request($props, $method, $params);
                $song = self::select($phrase, $test, $call);
                if ($song === null) return ['code'=>'nav_no_match','speech'=>'Ich habe keinen passenden Titel in deiner Musikbibliothek gefunden.'];
                $url = self::streamUrl($props, (string)$song['id']);
                if ($url === null) return ['code'=>'nav_config','speech'=>'Der geschützte Musikzugang ist noch nicht eingerichtet.'];
                $title = self::text((string)$song['title']);
                $artist = self::text((string)($song['artist'] ?? ''));
                return ['code'=>'nav_play_sent','speech'=>'Ich starte ' . $title . ($artist !== '' ? ' von ' . $artist : '') . '.',
                    'directive'=>['type'=>'AudioPlayer.Play','playBehavior'=>'REPLACE_ALL',
                        'audioItem'=>IAHOwnAudio::audioItem($props,
                            ['token'=>'iah-audio-' . bin2hex(random_bytes(16)), 'url'=>$url, 'offsetInMilliseconds'=>0],
                            $title,$artist,(string)($song['coverArt']??''))]];
            } catch (Throwable $ignored) {
                return ['code'=>'nav_lookup_failed','speech'=>'Ich konnte Navidrome gerade nicht erreichen oder abfragen.'];
            }
        }
    }
}
