<?php
declare(strict_types=1);
require_once __DIR__.'/MusicPlex.php';

/** Bounded, read-only catalogue + per Echo playback state. No credentials or signed URLs in state. */
final class IAHMusicCatalogue
{
    public const MAX_TRACKS = 200;

    public static function clean($value): string
    {
        if (!is_string($value)) return '';
        $value = trim(preg_replace('/[\x00-\x1f\x7f<>]/u', '', $value) ?? '');
        return preg_match('/^.{0,150}/us', $value, $m) ? $m[0] : '';
    }

    private static function normal($value): string
    {
        $s = self::clean($value);
        return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower(strtr($s, ['Ä'=>'ä','Ö'=>'ö','Ü'=>'ü']));
    }

    public static function rows($items, string $kind): array
    {
        if (!is_array($items)) return [];
        if (isset($items['id'])) $items = [$items];
        $rows = [];
        foreach ($items as $r) {
            if (!is_array($r) || !is_string($r['id'] ?? null) || !IAHNavidrome::validId($r['id'])) continue;
            $name = self::clean($r['title'] ?? $r['name'] ?? '');
            if ($name === '' || ($kind === 'song' && ($r['isDir'] ?? false) === true)) continue;
            $rows[] = ['id'=>$r['id'], 'kind'=>$kind, 'title'=>$name,
                'artist'=>self::clean($r['artist'] ?? ''), 'album'=>self::clean($r['album'] ?? ''),
                'artistId'=>IAHNavidrome::validId((string)($r['artistId'] ?? '')) ? $r['artistId'] : '',
                'coverId'=>IAHNavidrome::validId((string)($r['coverArt']??$r['coverId']??'')) ? (string)($r['coverArt']??$r['coverId']) : '',
                'duration'=>max(0, min(12*60*60, (int)($r['duration'] ?? 0)))];
            if (($r['provider']??'')==='plex' && IAHMusicPlex::id($r['id'])!==null) {
                $rows[count($rows)-1]['provider']='plex';
                $rows[count($rows)-1]['plexFormat']=in_array($r['plexFormat']??'',['mp3','m4a','mp4'],true)?$r['plexFormat']:'';
                if ($kind==='video') foreach (['videoWidth','videoHeight','videoBitrate','videoCodec','videoAudioCodec','videoCandidate'] as $k)
                    if (isset($r[$k])) $rows[count($rows)-1][$k]=$r[$k];
            }
            if (count($rows) >= 5000) break;
        }
        return $rows;
    }

    public static function browse(callable $call, string $kind, string $query = '', string $id = '', int $offset = 0): array
    {
        $offset = max(0, min(5000, $offset)); $size = 50;
        $query = self::clean($query);
        if (!in_array($kind, ['artist','album','song','playlist','artistAlbums','albumSongs','playlistSongs'], true)) return [];
        if ($id !== '' && !IAHNavidrome::validId($id)) return [];
        $paged = false;
        switch ($kind) {
            case 'artistAlbums':
                $items = $id !== '' ? self::rows($call('getArtist',['id'=>$id])['artist']['album'] ?? [], 'album') : []; break;
            case 'albumSongs':
                $items = $id !== '' ? self::rows($call('getAlbum',['id'=>$id])['album']['song'] ?? [], 'song') : []; break;
            case 'playlistSongs':
                $items = $id !== '' ? self::rows($call('getPlaylist',['id'=>$id])['playlist']['entry'] ?? [], 'song') : []; break;
            case 'playlist':
                $items = self::rows($call('getPlaylists',[])['playlists']['playlist'] ?? [], 'playlist'); break;
            case 'artist':
                if ($query === '') {
                    $items = [];
                    foreach (($call('getArtists',[])['artists']['index'] ?? []) as $group) {
                        if (is_array($group)) $items = array_merge($items, self::rows($group['artist'] ?? [], 'artist'));
                        if (count($items) >= 5000) break;
                    }
                    break;
                }
                // fall through to scoped search
            default:
                if ($kind === 'album' && $query === '') {
                    $items = self::rows($call('getAlbumList2',['type'=>'alphabeticalByName','size'=>$size+1,'offset'=>$offset])['albumList2']['album'] ?? [], 'album');
                } else {
                    $params = ['query'=>$query, 'artistCount'=>0, 'albumCount'=>0, 'songCount'=>0];
                    $params[$kind.'Count']=$size+1; $params[$kind.'Offset']=$offset;
                    $items = self::rows($call('search3',$params)['searchResult3'][$kind] ?? [], $kind);
                }
                $paged = true;
        }
        if (!$paged && $query !== '' && $kind === 'playlist') {
            $items = array_values(array_filter($items, static fn($r)=>str_contains(self::normal($r['title']),self::normal($query))));
        }
        if (!$paged) $items = array_slice($items, $offset, $size+1);
        return ['rows'=>array_slice($items, 0, $size), 'more'=>count($items)>$size];
    }

    public static function byId(callable $call, string $kind, string $id): array
    {
        if ($kind === 'random') return array_slice(self::playable(self::rows($call('getRandomSongs',['size'=>100])['randomSongs']['song'] ?? [],'song')),0,self::MAX_TRACKS);
        if (!IAHNavidrome::validId($id)) return [];
        switch ($kind) {
            case 'song':
                $r = self::rows($call('getSong',['id'=>$id])['song'] ?? [],'song');
                return isset($r[0]) && $r[0]['id'] === $id ? self::playable([$r[0]]) : [];
            case 'album': $r = self::rows($call('getAlbum',['id'=>$id])['album']['song'] ?? [],'song'); break;
            case 'playlist': $r = self::rows($call('getPlaylist',['id'=>$id])['playlist']['entry'] ?? [],'song'); break;
            case 'artist':
                $a = $call('getArtist',['id'=>$id])['artist'] ?? [];
                $name = self::clean($a['name'] ?? '');
                if ($name === '' || ($a['id'] ?? '') !== $id) return [];
                if (($a['provider']??'')==='plex') {
                    $r=self::rows($call('getArtistTracks',['id'=>$id])['song']??[],'song');break;
                }
                $r = self::rows($call('search3',['query'=>$name,'artistCount'=>0,'albumCount'=>0,'songCount'=>self::MAX_TRACKS])['searchResult3']['song'] ?? [],'song');
                $r = array_values(array_filter($r, static fn($s)=>$s['artistId'] === $id || ($s['artistId'] === '' && self::normal($s['artist']) === self::normal($name))));
                break;
            default: return [];
        }
        return array_slice(self::playable($r), 0, self::MAX_TRACKS);
    }

    public static function playable(array $rows): array
    {
        return array_values(array_filter($rows,static fn($r)=>($r['provider']??'')!=='plex'||in_array($r['plexFormat']??'',['mp3','m4a'],true)));
    }

    /** Select a song in its original album/playlist, preserving the queue order.
     *  Use the absolute index to distinguish duplicate songs in playlists.
     *  If an entry moved, only a unique exact ID match can be recovered. */
    public static function fromList(callable $call,string $kind,string $id,string $songId,int $index): array
    {
        if (!in_array($kind,['album','playlist'],true)||!IAHNavidrome::validId($id)
            ||!IAHNavidrome::validId($songId)||$index<0||$index>=5000) return [];
        $rows=$kind==='album'
            ? self::rows($call('getAlbum',['id'=>$id])['album']['song']??[],'song')
            : self::rows($call('getPlaylist',['id'=>$id])['playlist']['entry']??[],'song');
        if (($rows[$index]['id']??'')!==$songId) {
            $matches=[];
            foreach ($rows as $j=>$r) if ($r['id']===$songId) $matches[]=$j;
            if (count($matches)!==1) return [];
            $index=$matches[0];
        }
        if (!self::playable([$rows[$index]])) return [];
        $index=count(self::playable(array_slice($rows,0,$index)));
        $rows=self::playable($rows);
        // Keep the entire album if small. For a large playlist select a bounded
        // window containing the requested song, earlier songs and following ones.
        $start=min(max(0,$index-50),max(0,count($rows)-self::MAX_TRACKS));
        return ['tracks'=>array_slice($rows,$start,self::MAX_TRACKS),'position'=>$index-$start];
    }

    public static function byVoice(callable $call, string $phrase): array
    {
        $q = self::normal($phrase);
        if ($q === '' || str_contains($q,'://')) return [];
        if (in_array($q,['zufall','zufällig','zufällige musik','zufallsmusik','random'],true)) return self::byId($call,'random','');
        $kind = '';
        if (preg_match('/^(?:meine?\s+)?(?:playlist|wiedergabeliste)\s+(.+)$/u',$q,$m)
            || preg_match('/^(?:meine?\s+)?(.+?)[\s-]+(?:playlist|wiedergabeliste)$/u',$q,$m)) {
            $kind='playlist'; $q=$m[1];
        } elseif (preg_match('/^(?:musik von|von|künstler)\s+(.+)$/u',$q,$m)) { $kind='artist'; $q=$m[1]; }
        elseif (preg_match('/^album\s+(.+)$/u',$q,$m)) { $kind='album'; $q=$m[1]; }
        elseif (preg_match('/^titel\s+(.+)$/u',$q,$m)) { $kind='song'; $q=$m[1]; }
        if ($kind === 'playlist') {
            $rows = self::rows($call('getPlaylists',[])['playlists']['playlist'] ?? [],'playlist');
            $m = array_values(array_filter($rows,static fn($r)=>self::normal($r['title']) === $q));
            return count($m)===1 ? self::byId($call,'playlist',$m[0]['id']) : [];
        }
        $r = $call('search3',['query'=>$q,'artistCount'=>25,'albumCount'=>25,'songCount'=>50])['searchResult3'] ?? [];
        // Exact names first. Ambiguous names must be selected by ID in the visualisation.
        foreach ($kind !== '' ? [$kind] : ['song','artist','album'] as $k) {
            $rows = self::rows($r[$k] ?? [],$k);
            $m = array_values(array_filter($rows,static fn($row)=>self::normal($row['title']) === $q));
            if (count($m)>1) return [];
            if (count($m)===1) return $k==='song' ? self::playable([$m[0]]) : self::byId($call,$k,$m[0]['id']);
        }
        return [];
    }
}

/** Shared, local favorites and confirmed listening history; never writes to the NAS. */
final class IAHMusicLibrary
{
    public const MAX_FAVORITES=100;
    public const MAX_RECENT=50;

    public static function list(array $library,string $kind,string $query='',int $offset=0): array
    {
        $rows=IAHMusicCatalogue::rows($library[$kind]??[],'song');
        $rows=array_slice($rows,0,$kind==='favorites'?self::MAX_FAVORITES:self::MAX_RECENT);
        if ($query!=='') {
            $lower=static fn(string $v):string=>function_exists('mb_strtolower')?mb_strtolower($v,'UTF-8'):strtolower($v);
            $needle=$lower(IAHMusicCatalogue::clean($query));
            $rows=array_values(array_filter($rows,static fn($r)=>str_contains($lower($r['title'].' '.$r['artist'].' '.$r['album']),$needle)));
        }
        $rows=array_slice($rows,max(0,$offset),51);
        return ['rows'=>array_slice($rows,0,50),'more'=>count($rows)>50];
    }

    public static function record(array &$library,array $track): void
    {
        $rows=IAHMusicCatalogue::rows([$track],'song');
        if (!$rows) return;
        $track=$rows[0];
        $recent=IAHMusicCatalogue::rows($library['recent']??[],'song');
        $recent=array_filter($recent,static fn($r)=>$r['id']!==$track['id']);
        $library['recent']=array_slice(array_merge([$track],array_values($recent)),0,self::MAX_RECENT);
    }

    public static function favorite(array &$library,array $track,bool $enabled): bool
    {
        $rows=IAHMusicCatalogue::rows([$track],'song');
        if (!$rows) return false;
        $track=$rows[0];
        $favorites=array_values(array_filter(IAHMusicCatalogue::rows($library['favorites']??[],'song'),
            static fn($r)=>$r['id']!==$track['id']));
        if ($enabled) array_unshift($favorites,$track);
        $library['favorites']=array_slice($favorites,0,self::MAX_FAVORITES);
        return true;
    }

    public static function favoriteIds(array $library): array
    {
        return array_column(array_slice(IAHMusicCatalogue::rows($library['favorites']??[],'song'),0,self::MAX_FAVORITES),'id');
    }
}

/** Merge only absent intents into the user's existing Alexa language model. */
final class IAHMusicModel
{
    public static function merge(string $raw, array $add): array
    {
        if (strlen($raw)>1024*1024) throw new RuntimeException('model_size');
        $model=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        $intents=$model['interactionModel']['languageModel']['intents']??null;
        if (!is_array($intents) || !array_is_list($intents)) throw new RuntimeException('model_intents');
        $names=[];
        foreach ($intents as $i) {
            if (!is_string($i['name']??null) || isset($names[strtolower($i['name'])])) throw new RuntimeException('model_names');
            $names[strtolower($i['name'])]=true;
        }
        if (!isset($names['gethaus'])) throw new RuntimeException('model_gethaus');
        $canonical=static fn(string $sample):string=>strtolower(trim(preg_replace('/\{[^}]+\}/','{}',$sample)??$sample));
        $occupied=[]; $conflicts=[];
        foreach ($intents as $i) {
            if (in_array($i['name']??'',['HausmusikPlayIntent','HausmusikArtistIntent'],true)) continue;
            foreach ($i['samples']??[] as $sample) if (is_string($sample)) $occupied[$canonical($sample)]=(string)$i['name'];
        }
        $allow=static function(string $sample) use($canonical,$occupied,&$conflicts):bool {
            if (!isset($occupied[$canonical($sample)])) return true;
            $conflicts[$sample]=$occupied[$canonical($sample)];return false;
        };
        $added=[]; $updated=[];
        foreach ($add as $i) {
            $name=$i['name'];
            if (isset($names[strtolower($name)])) continue;
            if (str_starts_with($name,'Hausmusik')) {
                $i['samples']=array_values(array_filter($i['samples']??[],$allow));
                if (!$i['samples']) continue;
            }
            $intents[]=$i; $names[strtolower($name)]=true; $added[]=$name;
        }
        // Migrate only the exact old generated carrier phrase; no edits to GetHaus or custom home intents.
        $artistCompatible=false;
        foreach ($intents as $i) if (($i['name']??'')==='HausmusikArtistIntent') {
            foreach ($i['slots']??[] as $slot) if (($slot['name']??'')==='artist' && ($slot['type']??'')==='AMAZON.SearchQuery') $artistCompatible=true;
        }
        foreach ($intents as &$i) {
            $name=$i['name']??'';
            if (!in_array($name,['HausmusikPlayIntent','HausmusikArtistIntent'],true)) continue;
            $slotName=$name==='HausmusikPlayIntent'?'stream':'artist';
            $compatible=false;
            foreach ($i['slots']??[] as $slot) if (($slot['name']??'')===$slotName && ($slot['type']??'')==='AMAZON.SearchQuery') $compatible=true;
            if (!$compatible) continue;
            $old=$i['samples']??[]; if (!is_array($old)) continue;
            $samples=$old;
            if ($name==='HausmusikPlayIntent') {
                if ($artistCompatible) $samples=array_values(array_filter($samples,static fn($v)=>$v!=='spiele musik von {stream}'));
                if (!in_array('spiele {stream} ab',$samples,true) && $allow('spiele {stream} ab')) $samples[]='spiele {stream} ab';
            } else {
                foreach (['spiele musik von {artist}','musik von {artist}','spiele lieder von {artist}'] as $sample)
                    if (!in_array($sample,$samples,true) && $allow($sample)) $samples[]=$sample;
            }
            // Avoid adding conflicting samples already assigned to other intents.
            if ($samples!==$old) { $i['samples']=$samples; $updated[]=$name; }
        }
        unset($i);
        $model['interactionModel']['languageModel']['intents']=$intents;
        return ['model'=>$model,'added'=>$added,'updated'=>$updated,'conflicts'=>$conflicts];
    }
    public static function subset(string $raw,array $spec): string
    {
        if (strlen($raw)>1024*1024) throw new RuntimeException('model_size');
        $model=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        $intents=$model['interactionModel']['languageModel']['intents']??null;
        if (!is_array($intents) || !array_is_list($intents)) throw new RuntimeException('model_intents');
        $names=array_merge(['GetHaus'],array_column($spec,'name'));
        $model['interactionModel']['languageModel']['intents']=array_values(array_filter($intents,static fn($i)=>in_array($i['name']??'',$names,true)));
        return json_encode($model,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
}

final class IAHMusicQueue
{
    public const CONTROLS = [
        'AMAZON.PauseIntent'=>'pause','AMAZON.ResumeIntent'=>'resume','AMAZON.NextIntent'=>'next',
        'AMAZON.PreviousIntent'=>'previous','AMAZON.StopIntent'=>'stop','AMAZON.CancelIntent'=>'stop',
        'AMAZON.ShuffleOnIntent'=>'shuffle_on','AMAZON.ShuffleOffIntent'=>'shuffle_off',
        'AMAZON.StartOverIntent'=>'restart','AMAZON.RepeatIntent'=>'restart',
        'AMAZON.LoopOnIntent'=>'loop_on','AMAZON.LoopOffIntent'=>'loop_off',
    ];
    public static function owned(string $token): bool { return preg_match('/^iah-audio-[a-f0-9]{32}$/D',$token) === 1; }
    private static function token(): string { return 'iah-audio-'.bin2hex(random_bytes(16)); }
    public static function deviceKey(string $id): string { return $id === '' || strlen($id)>2048 ? '' : hash('sha256',$id); }
    public static function start(array $tracks, int $echo = 0): array
    {
        $tracks = array_slice(IAHMusicCatalogue::rows($tracks,'song'),0,IAHMusicCatalogue::MAX_TRACKS);
        return ['tracks'=>$tracks,'order'=>$tracks ? range(0,count($tracks)-1) : [],'pos'=>0,
            'token'=>'','nextToken'=>'','nextPos'=>-1,'offset'=>0,'status'=>'ready','shuffle'=>false,
            'loop'=>false,'interrupted'=>false,'echo'=>$echo,'updated'=>time(),
            'requestedAt'=>0,'startedAt'=>0,'lastEventAt'=>0,'lastEvent'=>'','transitionAt'=>0];
    }
    public static function result(string $code, string $speech = '', ?array $directive = null): array
    {
        $r = ['handled'=>true,'code'=>$code,'speech'=>$speech];
        if ($directive !== null) $r['directive']=$directive;
        return $r;
    }
    public static function track(array $s, ?int $pos = null): ?array
    {
        $i = $s['order'][$pos ?? ($s['pos'] ?? 0)] ?? null;
        return is_int($i) ? ($s['tracks'][$i] ?? null) : null;
    }
    /** The playing track, not the catalogue tab or default library, identifies the provider. */
    public static function provider(?array $track): string
    {
        if (!$track) return '';
        return ($track['provider']??'')==='plex'?'plex':'navidrome';
    }
    private static function next(array $s): ?int
    {
        $p = (int)$s['pos']+1;
        return isset($s['order'][$p]) ? $p : (!empty($s['loop']) && !empty($s['order']) ? 0 : null);
    }
    public static function play(array &$s, array $props, int $pos, int $offset=0, bool $enqueue=false): array
    {
        $t = self::track($s,$pos);
        $url = $t ? IAHMusicPlex::trackUrl($props,$t) : null;
        if ($url === null) return self::result('queue_no_track','Kein Titel verfügbar.');
        $token = self::token();
        $stream = ['token'=>$token,'url'=>$url,'offsetInMilliseconds'=>max(0,$offset)];
        if ($enqueue) {
            $stream['expectedPreviousToken']=$s['token'];
            $s['nextToken']=$token; $s['nextPos']=$pos;
        } else {
            $s['pos']=$pos; $s['token']=$token; $s['offset']=$offset;
            $s['nextToken']=''; $s['nextPos']=-1; $s['status']='sent'; $s['interrupted']=false;
            $s['requestedAt']=time(); $s['startedAt']=0; $s['transitionAt']=0; unset($s['autoNext']);
        }
        $s['updated']=time();
        return self::result($enqueue ? 'queue_enqueued' : 'nav_play_sent', $enqueue ? '' : 'Ich starte '.$t['title'].'.',
            ['type'=>'AudioPlayer.Play','playBehavior'=>$enqueue?'ENQUEUE':'REPLACE_ALL',
             'audioItem'=>IAHOwnAudio::audioItem(IAHMusicPlex::artProps($props),$stream,$t['title'],IAHMusicCatalogue::clean(implode(' · ',array_filter([$t['artist'],$t['album']]))),(string)($t['coverId']??''))]) + ['provider'=>self::provider($t)];
    }
    /** Append without disturbing current or already enqueued tracks. */
    public static function append(array &$s,array $tracks): array
    {
        $tracks=IAHMusicCatalogue::rows($tracks,'song');
        $free=max(0,IAHMusicCatalogue::MAX_TRACKS-count($s['tracks']??[]));
        $tracks=array_slice($tracks,0,$free);
        if (!$tracks) return self::result('queue_append_empty',$free?'Keine Titel zum Hinzufügen gefunden.':'Die Warteschlange ist voll.');
        if (($s['status']??'')==='finished') {
            $s['pos']=count($s['order']); $s['token']=''; $s['nextToken']=''; $s['nextPos']=-1;
            $s['status']='ready'; $s['offset']=0; $s['interrupted']=false;
        }
        foreach ($tracks as $track) {
            $s['order'][]=count($s['tracks']);
            $s['tracks'][]=$track;
        }
        $s['updated']=time();
        return self::result('queue_appended',count($tracks).' Titel hinzugefügt.');
    }

    /** Re-check the displayed position and exact song (duplicates stay distinct). */
    public static function jump(array &$s,array $props,int $pos,string $id): array
    {
        if ($pos<0 || !IAHNavidrome::validId($id) || (self::track($s,$pos)['id']??'')!==$id)
            return self::result('queue_changed','Die Warteschlange hat sich geändert. Bitte neu auswählen.');
        return self::play($s,$props,$pos);
    }

    public static function control(array &$s,array $props,string $command): array
    {
        if (empty($s['tracks'])) return self::result('queue_empty','Keine Hausmusik-Wiedergabe vorhanden.');
        $s['updated']=time();
        $pos=(int)$s['pos'];
        switch ($command) {
            case 'pause': case 'stop':
                if (!self::owned((string)($s['token']??''))) return self::result('queue_idle','Keine laufende Hausmusik-Wiedergabe.');
                $s['status']=$command==='pause'?'pausing':'stopped'; $s['interrupted']=false;
                if ($command==='stop') $s['offset']=0;
                $s['nextToken']=''; $s['nextPos']=-1;
                return self::result('queue_'.$command,$command==='pause'?'Pausiert.':'Gestoppt.',['type'=>'AudioPlayer.Stop']);
            case 'resume': return self::play($s,$props,$pos,(int)$s['offset']);
            case 'restart': return self::play($s,$props,$pos);
            case 'previous': return self::play($s,$props,max(0,$pos-1));
            case 'next':
                $n=self::next($s);
                return $n===null ? self::result('queue_end','Das war der letzte Titel.') : self::play($s,$props,$n);
            case 'loop_on': case 'loop_off':
                $s['loop']=$command==='loop_on'; return self::result('queue_'.$command,$s['loop']?'Wiederholung ein.':'Wiederholung aus.');
            case 'shuffle_on': case 'shuffle_off':
                // Do not change the already enqueued track; reorder only the rest.
                $s['shuffle']=$command==='shuffle_on';
                $cut=$pos+1;
                if ($s['nextToken']!=='' && $s['nextPos']===$cut) ++$cut;
                $prefix=array_slice($s['order'],0,$cut); $rest=array_slice($s['order'],$cut);
                if ($s['shuffle']) shuffle($rest); else sort($rest,SORT_NUMERIC);
                $s['order']=array_merge($prefix,$rest);
                return self::result('queue_'.$command,$s['shuffle']?'Zufallswiedergabe ein.':'Zufallswiedergabe aus.');
        }
        return self::result('queue_unsupported','Dieser Musikbefehl wird nicht unterstützt.');
    }
    public static function event(array &$s,array $props,string $type,string $token,int $offset): array
    {
        if (!self::owned($token)) return self::result('queue_ignored');
        $current=($s['token']??'')===$token;
        $next=($s['nextToken']??'')===$token;
        if (!$current && !$next) return self::result('queue_stale');
        if ($type==='AudioPlayer.PlaybackStarted' && ($current||$next)) {
            if (in_array($s['status'],['stopped','pausing'],true) || ($s['status']==='paused' && empty($s['interrupted']))) return self::result('queue_stale');
            if ($next) {
                $s['pos']=$s['nextPos']; $s['token']=$token; $s['nextToken']=''; $s['nextPos']=-1;
            }
            $s['status']='playing'; $s['interrupted']=false; $s['offset']=max(0,$offset); $s['updated']=time();
            $s['startedAt']=time(); $s['transitionAt']=0;
            return self::result('queue_playing');
        }
        if ($next && $type==='AudioPlayer.PlaybackFailed') {
            $s['nextToken']=''; $s['nextPos']=-1;
            if ($s['status']==='transition') $s['status']='failed';
            $s['updated']=time(); return self::result('queue_next_failed');
        }
        if (!$current) return self::result('queue_stale');
        if ($type==='AudioPlayer.PlaybackStopped') {
            // Alexa interrupts playback for speech; it can resume the same
            // token after the voice interaction. Do not lose an already queued next item.
            $temporary=in_array($s['status'],['playing','sent','transition'],true)
                || ($s['status']==='paused'&&!empty($s['interrupted']));
            if ($s['status']!=='stopped') { $s['status']='paused'; $s['offset']=max(0,$offset); }
            $s['interrupted']=$temporary;
            if (!$temporary) { $s['nextToken']=''; $s['nextPos']=-1; }
            $s['updated']=time(); return self::result('queue_stopped');
        }
        if (in_array($s['status'],['stopped','paused','pausing','failed','finished'],true)) return self::result('queue_stale');
        if ($type==='AudioPlayer.PlaybackFailed') {
            $s['status']='failed'; $s['nextToken']=''; $s['nextPos']=-1; $s['updated']=time(); return self::result('queue_failed');
        }
        if ($type==='AudioPlayer.PlaybackNearlyFinished') {
            $n=self::next($s);
            if ($n===null || $s['nextToken']!=='') return self::result('queue_no_enqueue');
            return self::play($s,$props,$n,0,true);
        }
        if ($type==='AudioPlayer.PlaybackFinished') {
            if ($s['nextToken']!=='') { $s['status']='transition'; $s['updated']=time(); $s['transitionAt']=time(); return self::result('queue_transition'); }
            $n=self::next($s);
            if ($n!==null) return self::play($s,$props,$n);
            $s['status']='finished'; $s['offset']=0; $s['updated']=time(); return self::result('queue_finished');
        }
        return self::result('queue_ignored');
    }

    /** Display only: stale/missed callbacks must not falsely show continuous playback.
     *  Never change the queue or stop an Echo solely on a timer estimate. */
    public static function display(array $s,?int $now=null): array
    {
        $now=$now??time();$status=(string)($s['status']??'idle');$display=$status;$warning='';
        $t=self::track($s);$duration=(int)($t['duration']??0);
        $started=(int)($s['startedAt']??0);$offset=max(0,(int)($s['offset']??0));
        $last=(int)($s['lastEventAt']??0);
        $request=(int)($s['requestedAt']??$s['updated']??0);
        $transition=(int)($s['transitionAt']??$s['updated']??0);
        if ($status==='sent' && $request>0 && $now-$request>45) {
            $display='uncertain';$warning='PlaybackStarted fehlt seit über 45 Sekunden.';
        } elseif ($status==='transition' && $transition>0 && $now-$transition>45) {
            $display='uncertain';$warning='Bestätigung für automatischen Titelwechsel fehlt.';
        } elseif ($status==='playing' && $started>0 && $duration>0
                && $now-$started>max(0,$duration-(int)floor($offset/1000))+120) {
            $display='uncertain';$warning='Keine Rückmeldung nach erwartetem Titelende.';
        } elseif ($status==='playing' && $started===0) {
            $display='uncertain';$warning='Letzter gespeicherter Titel; neue Alexa-Rückmeldung abwarten.';
        } elseif ($status==='paused' && !empty($s['interrupted'])) {
            $display='interrupted';$warning='Alexa hat die Musik unterbrochen; Fortsetzung noch nicht bestätigt.';
        } elseif ($status==='failed') {
            $warning='Alexa hat die Wiedergabe als fehlgeschlagen gemeldet.';
        }
        $estimate=$display==='playing'&&$started>0&&$duration>0
            ? min($duration*1000,$offset+max(0,$now-$started)*1000):null;
        return ['displayStatus'=>$display,'warning'=>$warning,'lastEventAt'=>$last,
            'lastEvent'=>(string)($s['lastEvent']??''),'estimatedOffset'=>$estimate];
    }

    public static function publicState(array $s): array
    {
        return ['status'=>$s['status']??'idle','track'=>self::track($s),'position'=>(int)($s['pos']??0),
            'total'=>count($s['order']??[]),'queue'=>array_values(array_filter(array_map(static fn($i)=>$s['tracks'][$i]??null,$s['order']??[]))),
            'provider'=>self::provider(self::track($s)),
            'source'=>is_array($s['source']??null)?array_intersect_key($s['source'],['kind'=>true,'id'=>true]):[],
            'offset'=>(int)($s['offset']??0),'updated'=>(int)($s['updated']??0),'shuffle'=>(bool)($s['shuffle']??false),'loop'=>(bool)($s['loop']??false)]
            +self::display($s);
    }
}
