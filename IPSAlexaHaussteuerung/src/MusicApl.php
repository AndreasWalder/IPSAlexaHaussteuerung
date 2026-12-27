<?php
declare(strict_types=1);

/** Native Alexa APL; no browser, remote Echo commands or exposed streaming URLs. */
final class IAHMusicApl
{
    public const TOKEN='iah-hausmusik';
    public const VIDEO_TOKEN='iah-hausmusik-video';
    public const PAGE_SIZE=20;
    public const TILE=['id'=>'hausmusik','title'=>'Hausmusik','subtitle'=>'Künstler · Alben · Titel',
        'icon'=>'Geraete.png','color'=>'#49C5B6','actionType'=>'route','target'=>'hausmusik'];
    public static function tileStatus(array $tiles): string
    {
        $matches=array_values(array_filter($tiles,static fn($t)=>is_array($t)
            && strtolower(trim((string)($t['id']??'')))==='hausmusik'));
        if (!$matches) return 'missing';
        if (count($matches)!==1) return 'conflict';
        $t=$matches[0];
        return ($t['actionType']??'')==='route' && ($t['target']??'')==='hausmusik'?'ready':'conflict';
    }

    /** Exact, scoped events. Home is deliberately routed by the existing house code. */
    public static function event(array $args,string $token): ?array
    {
        if (!array_is_list($args)) return null;
        if ($args===['GetHaus','hausmusik'] || $args===['GetHaus','home','hausmusik'])
            return ['command'=>'browse','kind'=>'artist','id'=>'','offset'=>0];
        if (($args[0]??null)!=='iahHausmusik') return null;
        if ($token===self::VIDEO_TOKEN && count($args)===2 && in_array($args[1],['videoBack','videoEnded','videoError'],true))
            return ['command'=>$args[1]];
        if ($token!==self::TOKEN) return ['command'=>'invalid'];
        if ($args===['iahHausmusik','videoList']) return ['command'=>'videoList'];
        if (in_array(count($args),[5,6],true) && ($args[1]??null)==='browse' && is_string($args[2]) && is_string($args[3])
            && (is_int($args[4]) || (is_string($args[4]) && ctype_digit($args[4])))) {
            $scopedKind=$args[2];$kind=IAHMusicPlex::baseKind($scopedKind);$id=$args[3];$offset=(int)$args[4];
            $nested=in_array($kind,['artistAlbums','albumSongs','playlistSongs'],true);
            $query=$args[5]??'';
            if (in_array($kind,['artist','album','song','playlist','artistAlbums','albumSongs','playlistSongs','favorites','recent','queue','video'],true)
                && ($nested?IAHNavidrome::validId($id):$id==='') && $offset>=0 && $offset<=5000 && $offset%self::PAGE_SIZE===0
                && is_string($query) && strlen($query)<=600 && (!$nested||$query==='') && ($kind!=='queue'||$query==='')) {
                $event=['command'=>'browse','kind'=>$scopedKind,'id'=>$id,'offset'=>$offset];
                if ($query!=='') $event['query']=IAHMusicCatalogue::clean($query);
                return $event;
            }
        }
        if (count($args)===3 && in_array($args[1]??null,['videoPlay','videoNative'],true) && is_string($args[2]) && IAHMusicPlex::id($args[2])!==null)
            return ['command'=>$args[1],'id'=>$args[2]];
        if (count($args)===4 && ($args[1]??null)==='play' && is_string($args[2]) && is_string($args[3])
            && in_array(IAHMusicPlex::baseKind($args[2]),['artist','album','song','playlist','random'],true)
            && (IAHMusicPlex::baseKind($args[2])==='random'?$args[3]==='':IAHNavidrome::validId($args[3])))
            return ['command'=>'play','kind'=>$args[2],'id'=>$args[3]];
        if (count($args)===6 && ($args[1]??null)==='playFrom'
            && is_string($args[2]) && in_array(IAHMusicPlex::baseKind($args[2]),['album','playlist'],true) && is_string($args[3]) && is_string($args[4])
            && IAHNavidrome::validId($args[3]) && IAHNavidrome::validId($args[4])
            && (is_int($args[5]) || (is_string($args[5])&&ctype_digit($args[5])))
            && (int)$args[5]>=0 && (int)$args[5]<5000)
            return ['command'=>'playFrom','kind'=>$args[2],'id'=>$args[3],'songId'=>$args[4],'index'=>(int)$args[5]];
        if (count($args)===4 && ($args[1]??null)==='append' && is_string($args[2]) && in_array(IAHMusicPlex::baseKind($args[2]),['artist','album','song','playlist'],true)
            && is_string($args[3]) && IAHNavidrome::validId($args[3]))
            return ['command'=>'append','kind'=>$args[2],'id'=>$args[3]];
        if (in_array(count($args),[4,5],true) && ($args[1]??null)==='favorite' && is_string($args[2]) && IAHNavidrome::validId($args[2])
            && in_array($args[3],[0,1,'0','1'],true) && in_array($args[4]??'song',['song','navidrome_song','plex_song'],true))
            return ['command'=>'favorite','id'=>$args[2],'enabled'=>(bool)(int)$args[3],'kind'=>$args[4]??'song'];
        if (count($args)===4 && ($args[1]??null)==='jump' && (is_int($args[2])||is_string($args[2])&&ctype_digit($args[2]))
            && (int)$args[2]>=0 && (int)$args[2]<IAHMusicCatalogue::MAX_TRACKS
            && is_string($args[3]) && IAHNavidrome::validId($args[3]))
            return ['command'=>'jump','position'=>(int)$args[2],'id'=>$args[3]];
        if (count($args)===3 && ($args[1]??null)==='volume' && in_array($args[2],[-5,5,'-5','5'],true))
            return ['command'=>'volume','delta'=>(int)$args[2]];
        if (count($args)===3 && ($args[1]??null)==='control' && in_array($args[2],['pause','resume','stop','next','previous','restart','shuffle_on','shuffle_off','loop_on','loop_off'],true))
            return ['command'=>'control','control'=>$args[2]];
        return ['command'=>'invalid'];
    }

    private static function button(string $label,array $args,string $color='#245B66',string $when=''): array
    {
        $b=['type'=>'TouchWrapper','spacing'=>'6dp','accessibilityLabel'=>$label,
            'onPress'=>['type'=>'SendEvent','arguments'=>$args],
            'item'=>['type'=>'Frame','backgroundColor'=>$color,'borderRadius'=>'8dp',
                'item'=>['type'=>'Text','text'=>$label,'fontSize'=>'${viewport.width >= 700 ? 20 : 14}',
                    'color'=>'#FFFFFF','padding'=>'${viewport.height < 400 ? 5 : 8}','maxLines'=>1]]];
        if ($when!=='') $b['when']=$when;
        return $b;
    }

    /** APL-only player; the signed capability is not included in events or state. */
    public static function videoPage(array $directive): array
    {
        $video=$directive['videoItem'];
        $control=static function(string $label,string $command):array {
            $b=self::button($label,[]);
            $b['onPress']=['type'=>'ControlMedia','componentId'=>'iahPlexVideo','command'=>$command];
            return $b;
        };
        $back=self::button('Zurück zu Plex-Videos',['iahHausmusik','videoBack']);
        // The explicit button always re-renders the remembered page, even on
        // devices where the extension is unavailable. System Back uses the extension.
        $back['onPress']=[
            ['type'=>'ControlMedia','componentId'=>'iahPlexVideo','command'=>'pause'],
            ['type'=>'SendEvent','arguments'=>['iahHausmusik','videoBack']]
        ];
        return ['token'=>self::VIDEO_TOKEN,'doc'=>['type'=>'APL','version'=>'1.4','theme'=>'dark',
            'extensions'=>[['name'=>'Back','uri'=>'aplext:backstack:10']],
            'mainTemplate'=>['parameters'=>['payload'],'items'=>[['type'=>'Container','width'=>'100%','height'=>'100%',
                'backgroundColor'=>'#13232F','padding'=>'8dp','items'=>[
                    ['type'=>'Container','direction'=>'row','alignItems'=>'center','items'=>[
                        $back,['type'=>'Text','text'=>'${payload.video.title}','grow'=>1,'shrink'=>1,'maxLines'=>1,'fontSize'=>'20dp','color'=>'#FFFFFF']
                    ]],
                    ['type'=>'Video','id'=>'iahPlexVideo','width'=>'100%','grow'=>1,'shrink'=>1,'autoplay'=>true,
                        'audioTrack'=>'foreground','scale'=>'best-fit','source'=>'${payload.video.url}','screenLock'=>true,
                        'onEnd'=>['type'=>'SendEvent','arguments'=>['iahHausmusik','videoEnded']],
                        'onTrackFail'=>['type'=>'SendEvent','arguments'=>['iahHausmusik','videoError']]],
                    ['type'=>'Container','direction'=>'row','alignItems'=>'center','justifyContent'=>'center',
                        'items'=>[$control('Pause','pause'),$control('Fortsetzen','play')]]
                ]]]]],
            'ds'=>['video'=>['title'=>IAHMusicCatalogue::clean($video['metadata']['title']??''),'url'=>$video['source']]]];
    }

    /** Restore only a scoped, previously validated video page (no device guessing). */
    public static function videoView(array $view): array
    {
        if (($view['kind']??'')==='video') {
            $event=self::event(['iahHausmusik','browse','video','',$view['offset']??0,$view['query']??''],self::TOKEN);
            if (($event['command']??'')==='browse') return $event;
        }
        return ['command'=>'browse','kind'=>'video','id'=>'','offset'=>0];
    }

    public static function page(array $event,array $rows,array $state,string $error=''): array
    {
        $scopedKind=$event['kind'];$kind=IAHMusicPlex::baseKind($scopedKind);$id=$event['id'];$offset=$event['offset'];$query=$event['query']??'';
        $sources=$state['sources']??[];$source=$state['source']??'';
        $scope=static fn(string $k):string=>in_array($k,['video','queue'],true)||!in_array($source,['plex','navidrome'],true)?$k:$source.'_'.$k;
        $sourceButtons=[];
        foreach ($sources as $provider) {
            $sourceButtons[]=self::button($provider==='plex'?'Plex':'Navidrome',['iahHausmusik','browse',$provider.'_artist','',0],$provider===$source?'#087E80':'#284252');
        }
        $parentKind=['artistAlbums'=>'artist','albumSongs'=>'album','playlistSongs'=>'playlist'][$kind]??'';
        $heading=['artist'=>'Künstler','album'=>'Alben','playlist'=>'Playlists','artistAlbums'=>'Alben des Künstlers',
            'albumSongs'=>'Titel des Albums','playlistSongs'=>'Titel der Playlist','song'=>'Titel','favorites'=>'Favoriten','recent'=>'Zuletzt gehört','queue'=>'Warteschlange','video'=>'Plex-Videos'][$kind]??'Musikbibliothek';
        $buttons=[];
        foreach (['artist'=>'Künstler','album'=>'Alben','song'=>'Titel','playlist'=>'Playlists'] as $k=>$label)
            $buttons[]=self::button($label,['iahHausmusik','browse',$scope($k),'',0],$k===$kind?'#087E80':'#284252');
        $buttons[]=self::button('Zufall',['iahHausmusik','play',$scope('random'),'']);
        $secondary=[];
        foreach (['favorites'=>'Favoriten','recent'=>'Zuletzt gehört','queue'=>'Warteschlange'] as $k=>$label)
            $secondary[]=self::button($label,['iahHausmusik','browse',$scope($k),'',0],$k===$kind?'#087E80':'#284252');
        if (!empty($state['videoEnabled'])) $secondary[]=self::button('Videos',['iahHausmusik','browse','video','',0],$kind==='video'?'#087E80':'#284252');
        $list=[];
        foreach (array_slice($rows['rows']??[],0,self::PAGE_SIZE) as $rowIndex=>$r) {
            $rkind=(string)($r['kind']??'');$rid=(string)($r['id']??'');
            if (!IAHNavidrome::validId($rid) || !in_array($rkind,['artist','album','playlist','song','video'],true)) continue;
            $nested=['artist'=>'artistAlbums','album'=>'albumSongs','playlist'=>'playlistSongs'][$rkind]??'';
            $mode=$r['videoMode']??(($r['plexFormat']??'')==='mp4'?'direct':'unsupported');
            $videoLabel=$mode==='hls'?'HLS · '.(int)($r['videoQuality']??720).'p (Ziel)':($mode==='direct'?'Direkt':'Nicht kompatibel');
            if (!empty($r['videoWidth'])&&!empty($r['videoHeight'])) $videoLabel.=' · '.$r['videoWidth'].' × '.$r['videoHeight'];
            $list[]=['title'=>IAHMusicCatalogue::clean($r['title']??''),'subtitle'=>IAHMusicCatalogue::clean($rkind==='video'?$videoLabel:($r['artist']??'')),
                'playable'=>$rkind!=='video'||in_array($mode,['direct','hls'],true),
                'kind'=>$rkind,'scopedKind'=>in_array($rkind,['song','artist','album','playlist'],true)?(($r['provider']??'')==='plex'?'plex_':'navidrome_').$rkind:$rkind,'id'=>$rid,'nested'=>$nested!==''?$scope($nested):'','index'=>$offset+$rowIndex,
                'favorite'=>in_array($rid,$state['favoriteIds']??[],true),
                'current'=>$kind==='queue'&&$offset+$rowIndex===(int)($state['position']??-1)];
        }
        $playArgs=$kind==='video'?['iahHausmusik','videoPlay','${data.id}']:($kind==='queue'?['iahHausmusik','jump','${data.index}','${data.id}']:(in_array($kind,['albumSongs','playlistSongs'],true)
            ? ['iahHausmusik','playFrom',$scope($parentKind),$id,'${data.id}','${data.index}']
            : ['iahHausmusik','play','${data.scopedKind}','${data.id}']));
        $track=$state['track']??[];
        $status=['idle'=>'Keine Wiedergabe','playing'=>'Spielt jetzt','uncertain'=>'Status nicht bestätigt','interrupted'=>'Von Alexa unterbrochen','sent'=>'Wiedergabe angefordert',
            'paused'=>'Pausiert','ready'=>'Bereit','pausing'=>'Pause angefordert','transition'=>'Titelwechsel','stopped'=>'Gestoppt','finished'=>'Beendet','failed'=>'Wiedergabefehler'][$state['displayStatus']??$state['status']??'idle']??'Status unbekannt';
        $text=['type'=>'Text','text'=>'${data.title}','color'=>'#F4F7FA','fontSize'=>'${viewport.width >= 700 ? 23 : 18}',
            'maxLines'=>1,'fontWeight'=>'bold'];
        $row=['type'=>'Frame','width'=>'100%','backgroundColor'=>'${data.current ? "#245B66" : "#20303D"}','borderRadius'=>'8dp','spacing'=>'5dp',
            'item'=>['type'=>'Container','direction'=>'row','alignItems'=>'center','padding'=>'6dp','items'=>[
                ['type'=>'TouchWrapper','grow'=>1,'shrink'=>1,'accessibilityLabel'=>'${data.title}',
                    'onPress'=>['type'=>'SendEvent','arguments'=>['iahHausmusik','${data.nested != "" ? "browse" : "play"}',
                        '${data.nested != "" ? data.nested : data.kind}','${data.id}',0]],
                    'item'=>['type'=>'Container','items'=>[$text,['type'=>'Text','text'=>'${data.subtitle}','color'=>'#A9BED0','fontSize'=>'16dp','maxLines'=>1]]]],
                self::button('+', ['iahHausmusik','append','${data.scopedKind}','${data.id}'],'#364B5C',in_array($kind,['queue','video'],true)?'${false}':'${true}'),
                self::button('☆',['iahHausmusik','favorite','${data.id}',1,'${data.scopedKind}'],'#364B5C','${data.kind == "song" && !data.favorite}'),
                self::button('★',['iahHausmusik','favorite','${data.id}',0,'${data.scopedKind}'],'#087E80','${data.kind == "song" && data.favorite}'),
                self::button('VideoApp',['iahHausmusik','videoNative','${data.id}'],'#364B5C',$kind==='video'&&!empty($state['videoAplEnabled'])?'${data.playable}':'${false}'),
                self::button('▶',$playArgs,'#087E80','${data.playable}')
            ]]];
        // Exact 4-argument play events; separate wrappers for playable single songs.
        $row['item']['items'][0]['when']='${data.nested != ""}';
        $row['item']['items'][0]['onPress']['arguments']=['iahHausmusik','browse','${data.nested}','${data.id}',0];
        array_splice($row['item']['items'],1,0,[['type'=>'TouchWrapper','when'=>'${data.nested == "" && data.playable}','grow'=>1,'shrink'=>1,
            'accessibilityLabel'=>'${data.title}','onPress'=>['type'=>'SendEvent','arguments'=>$playArgs],
            'item'=>['type'=>'Container','items'=>[$text,['type'=>'Text','text'=>'${data.subtitle}','color'=>'#A9BED0','fontSize'=>'16dp','maxLines'=>1]]]]]);
        // Unsupported video remains visible but cannot launch even by tapping its title.
        array_splice($row['item']['items'],2,0,[['type'=>'Container','when'=>'${!data.playable}','grow'=>1,'items'=>[
            $text,['type'=>'Text','text'=>'${data.subtitle}','color'=>'#A9BED0','fontSize'=>'16dp','maxLines'=>1]]]]);
        $header=['type'=>'Container','direction'=>'row','alignItems'=>'center','items'=>[
            ['type'=>'Text','text'=>'Hausmusik','fontWeight'=>'bold','fontSize'=>'${viewport.width >= 700 ? 34 : 24}',
                'color'=>'#50DBD0','grow'=>1], self::button('Haussteuerung',['GetHaus','home'],'#364B5C')]];
        $controls=[];
        foreach (['previous'=>'Vorheriger','pause'=>'Pause','resume'=>'Fortsetzen','next'=>'Nächster','stop'=>'Stopp'] as $cmd=>$label)
            $controls[]=self::button($label,['iahHausmusik','control',$cmd],'#364B5C');
        $modes=[
            self::button(!empty($state['shuffle'])?'Zufall an':'Zufall aus',['iahHausmusik','control',!empty($state['shuffle'])?'shuffle_off':'shuffle_on'],!empty($state['shuffle'])?'#087E80':'#364B5C'),
            self::button(!empty($state['loop'])?'Wiederholung an':'Wiederholung aus',['iahHausmusik','control',!empty($state['loop'])?'loop_off':'loop_on'],!empty($state['loop'])?'#087E80':'#364B5C'),
        ];
        if (isset($state['volume'])) {
            $modes[]=self::button('−',['iahHausmusik','volume',-5],'#364B5C');
            $modes[]=['type'=>'Text','text'=>(string)$state['volume'].' %','color'=>'#A9BED0','fontSize'=>'16dp','alignSelf'=>'center'];
            $modes[]=self::button('+',['iahHausmusik','volume',5],'#364B5C');
        }
        $nav=[];
        if ($parentKind!=='') {
            $nav[]=self::button('Übersicht',['iahHausmusik','browse',$scope($parentKind),'',0],'#364B5C');
            $nav[]=self::button('Alle spielen',['iahHausmusik','play',$scope($parentKind),$id]);
        }
        if ($offset>0) $nav[]=self::button('Vorherige',['iahHausmusik','browse',$scope($kind),$id,max(0,$offset-self::PAGE_SIZE),$query]);
        if ((count($rows['rows']??[])>self::PAGE_SIZE||!empty($rows['more'])) && $offset<5000) $nav[]=self::button('Weitere',['iahHausmusik','browse',$scope($kind),$id,$offset+self::PAGE_SIZE,$query]);
        $nowPlaying=['type'=>'Frame','when'=>'${payload.music.track != ""}','backgroundColor'=>'#203D48','borderRadius'=>'8dp',
            'width'=>'100%','item'=>['type'=>'Container','direction'=>'row','alignItems'=>'center','padding'=>'6dp','items'=>[
                ['type'=>'Image','when'=>'${payload.music.cover != ""}','source'=>'${payload.music.cover}','width'=>'${viewport.height < 400 ? 40 : 60}','height'=>'${viewport.height < 400 ? 40 : 60}','scale'=>'best-fill'],
                ['type'=>'Container','grow'=>1,'items'=>[
                    ['type'=>'Text','text'=>'${payload.music.status}','color'=>'#50DBD0','fontSize'=>'15dp','maxLines'=>1],
                    ['type'=>'Text','text'=>'${payload.music.track}','color'=>'#F4F7FA','fontSize'=>'${viewport.width >= 700 ? 25 : 19}','fontWeight'=>'bold','maxLines'=>1],
                    ['type'=>'Text','text'=>'${payload.music.subtitle}','color'=>'#BFD0DB','fontSize'=>'15dp','maxLines'=>1],
                    ['type'=>'Text','when'=>'${payload.music.warning != ""}','text'=>'${payload.music.warning}','color'=>'#F9CA85','fontSize'=>'14dp','maxLines'=>1]
                ]],
                self::button('Aktualisieren',['iahHausmusik','browse',$scope($kind),$id,$offset,$query],'#364B5C')
            ]]];
        $items=[$header,$nowPlaying,['type'=>'Container','when'=>count($sourceButtons)>0,'direction'=>'row','items'=>$sourceButtons],['type'=>'Container','direction'=>'row','items'=>$buttons],
            ['type'=>'Container','direction'=>'row','items'=>$secondary],
            ['type'=>'Text','text'=>$heading.($query!==''?' · '.$query:''),'color'=>'#DDE9EF','fontSize'=>'18dp','fontWeight'=>'bold'],
            ['type'=>'EditText','when'=>in_array($kind,['artist','album','song','playlist','favorites','recent','video'],true),
                'width'=>'100%','height'=>'${viewport.height < 400 ? 32 : 42}','hint'=>'Suchen','text'=>$query,'fontSize'=>'18dp','maxLength'=>120,
                'submitKeyType'=>'search','color'=>'#F4F7FA','onSubmit'=>['type'=>'SendEvent',
                    'arguments'=>['iahHausmusik','browse',$scope($kind),'',0,'${event.source.value}']]],
            ['type'=>'Text','when'=>'${payload.music.message != ""}','text'=>'${payload.music.message}','color'=>'#F9CA85','fontSize'=>'18dp'],
            ['type'=>'Sequence','grow'=>1,'shrink'=>1,'width'=>'100%','data'=>'${payload.music.rows}','items'=>[$row]],
            ['type'=>'Container','when'=>count($nav)>0,'direction'=>'row','items'=>$nav]];
        if (!empty($state['track'])) {
            $items[]=['type'=>'Container','direction'=>'row','items'=>$controls];
            $items[]=['type'=>'Container','when'=>$kind==='queue'?'${true}':'${viewport.height >= 400}','direction'=>'row','items'=>$modes];
        }
        $page=['token'=>self::TOKEN,'doc'=>['type'=>'APL','version'=>'1.4','theme'=>'dark','mainTemplate'=>[
            'parameters'=>['payload'],'items'=>[['type'=>'Container','width'=>'100%','height'=>'100%','padding'=>'12dp',
                'backgroundColor'=>'#13232F','items'=>$items]]]],
            'ds'=>['music'=>['rows'=>$list,'message'=>$error!==''?$error:($list===[]?'Keine Einträge gefunden.':''),
                'status'=>$status.($track?(' · '.(IAHMusicQueue::provider($track)==='plex'?'Plex':'Navidrome')):'').(!empty($state['total'])?' · Titel '.((int)$state['position']+1).' / '.(int)$state['total']:''),'track'=>IAHMusicCatalogue::clean($track['title']??''),'subtitle'=>IAHMusicCatalogue::clean(implode(' · ',array_filter([$track['artist']??'',$track['album']??'']))),'cover'=>(string)($state['cover']??''),'warning'=>(string)($state['warning']??'')]]];
        if ($kind==='video'&&!empty($state['videoAplEnabled'])) {
            $page['doc']['extensions']=[['name'=>'Back','uri'=>'aplext:backstack:10']];
            $page['doc']['settings']=['Back'=>['backstackId'=>'iah-plex-videos']];
        }
        return $page;
    }
}
