<?php
declare(strict_types=1);

/** Native Alexa APL; no browser, remote Echo commands or exposed streaming URLs. */
final class IAHMusicApl
{
    public const TOKEN='iah-hausmusik';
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
        if ($token!==self::TOKEN) return ['command'=>'invalid'];
        if (count($args)===5 && ($args[1]??null)==='browse' && is_string($args[2]) && is_string($args[3])
            && (is_int($args[4]) || (is_string($args[4]) && ctype_digit($args[4])))) {
            $kind=$args[2];$id=$args[3];$offset=(int)$args[4];
            $nested=in_array($kind,['artistAlbums','albumSongs','playlistSongs'],true);
            if (in_array($kind,['artist','album','playlist','artistAlbums','albumSongs','playlistSongs'],true)
                && ($nested?IAHNavidrome::validId($id):$id==='') && $offset>=0 && $offset<=5000 && $offset%self::PAGE_SIZE===0)
                return ['command'=>'browse','kind'=>$kind,'id'=>$id,'offset'=>$offset];
        }
        if (count($args)===4 && ($args[1]??null)==='play' && is_string($args[2]) && is_string($args[3])
            && in_array($args[2],['artist','album','song','playlist','random'],true)
            && ($args[2]==='random'?$args[3]==='':IAHNavidrome::validId($args[3])))
            return ['command'=>'play','kind'=>$args[2],'id'=>$args[3]];
        if (count($args)===6 && ($args[1]??null)==='playFrom'
            && in_array($args[2],['album','playlist'],true) && is_string($args[3]) && is_string($args[4])
            && IAHNavidrome::validId($args[3]) && IAHNavidrome::validId($args[4])
            && (is_int($args[5]) || (is_string($args[5])&&ctype_digit($args[5])))
            && (int)$args[5]>=0 && (int)$args[5]<5000)
            return ['command'=>'playFrom','kind'=>$args[2],'id'=>$args[3],'songId'=>$args[4],'index'=>(int)$args[5]];
        if (count($args)===3 && ($args[1]??null)==='control' && in_array($args[2],['pause','resume','stop','next','previous'],true))
            return ['command'=>'control','control'=>$args[2]];
        return ['command'=>'invalid'];
    }

    private static function button(string $label,array $args,string $color='#245B66',string $when=''): array
    {
        $b=['type'=>'TouchWrapper','spacing'=>'6dp','accessibilityLabel'=>$label,
            'onPress'=>['type'=>'SendEvent','arguments'=>$args],
            'item'=>['type'=>'Frame','backgroundColor'=>$color,'borderRadius'=>'8dp',
                'item'=>['type'=>'Text','text'=>$label,'fontSize'=>'${viewport.width >= 700 ? 20 : 16}',
                    'color'=>'#FFFFFF','padding'=>'10dp','maxLines'=>1]]];
        if ($when!=='') $b['when']=$when;
        return $b;
    }

    public static function page(array $event,array $rows,array $state,string $error=''): array
    {
        $kind=$event['kind'];$id=$event['id'];$offset=$event['offset'];
        $parentKind=['artistAlbums'=>'artist','albumSongs'=>'album','playlistSongs'=>'playlist'][$kind]??'';
        $heading=['artist'=>'Künstler','album'=>'Alben','playlist'=>'Playlists','artistAlbums'=>'Alben des Künstlers',
            'albumSongs'=>'Titel des Albums','playlistSongs'=>'Titel der Playlist'][$kind]??'Musikbibliothek';
        $buttons=[];
        foreach (['artist'=>'Künstler','album'=>'Alben','playlist'=>'Playlists'] as $k=>$label)
            $buttons[]=self::button($label,['iahHausmusik','browse',$k,'',0],$k===$kind?'#087E80':'#284252');
        $buttons[]=self::button('Zufall',['iahHausmusik','play','random','']);
        $list=[];
        foreach (array_slice($rows['rows']??[],0,self::PAGE_SIZE) as $rowIndex=>$r) {
            $rkind=(string)($r['kind']??'');$rid=(string)($r['id']??'');
            if (!IAHNavidrome::validId($rid) || !in_array($rkind,['artist','album','playlist','song'],true)) continue;
            $nested=['artist'=>'artistAlbums','album'=>'albumSongs','playlist'=>'playlistSongs'][$rkind]??'';
            $list[]=['title'=>IAHMusicCatalogue::clean($r['title']??''),'subtitle'=>IAHMusicCatalogue::clean($r['artist']??''),
                'kind'=>$rkind,'id'=>$rid,'nested'=>$nested,'index'=>$offset+$rowIndex];
        }
        $playArgs=in_array($kind,['albumSongs','playlistSongs'],true)
            ? ['iahHausmusik','playFrom',$parentKind,$id,'${data.id}','${data.index}']
            : ['iahHausmusik','play','${data.kind}','${data.id}'];
        $track=$state['track']??[];
        $status=['idle'=>'Keine Wiedergabe','playing'=>'Wiedergabe bestätigt','sent'=>'Wiedergabe angefordert',
            'paused'=>'Pausiert','stopped'=>'Gestoppt','finished'=>'Beendet','failed'=>'Wiedergabefehler'][$state['status']??'idle']??'Status unbekannt';
        $text=['type'=>'Text','text'=>'${data.title}','color'=>'#F4F7FA','fontSize'=>'${viewport.width >= 700 ? 23 : 18}',
            'maxLines'=>1,'fontWeight'=>'bold'];
        $row=['type'=>'Frame','width'=>'100%','backgroundColor'=>'#20303D','borderRadius'=>'8dp','spacing'=>'5dp',
            'item'=>['type'=>'Container','direction'=>'row','alignItems'=>'center','padding'=>'6dp','items'=>[
                ['type'=>'TouchWrapper','grow'=>1,'shrink'=>1,'accessibilityLabel'=>'${data.title}',
                    'onPress'=>['type'=>'SendEvent','arguments'=>['iahHausmusik','${data.nested != "" ? "browse" : "play"}',
                        '${data.nested != "" ? data.nested : data.kind}','${data.id}',0]],
                    'item'=>['type'=>'Container','items'=>[$text,['type'=>'Text','text'=>'${data.subtitle}','color'=>'#A9BED0','fontSize'=>'16dp','maxLines'=>1]]]],
                self::button('Abspielen',$playArgs)
            ]]];
        // Exact 4-argument play events; separate wrappers for playable single songs.
        $row['item']['items'][0]['when']='${data.nested != ""}';
        $row['item']['items'][0]['onPress']['arguments']=['iahHausmusik','browse','${data.nested}','${data.id}',0];
        array_splice($row['item']['items'],1,0,[['type'=>'TouchWrapper','when'=>'${data.nested == ""}','grow'=>1,'shrink'=>1,
            'accessibilityLabel'=>'${data.title}','onPress'=>['type'=>'SendEvent','arguments'=>$playArgs],
            'item'=>['type'=>'Container','items'=>[$text,['type'=>'Text','text'=>'${data.subtitle}','color'=>'#A9BED0','fontSize'=>'16dp','maxLines'=>1]]]]]);
        $header=['type'=>'Container','direction'=>'row','alignItems'=>'center','items'=>[
            ['type'=>'Text','text'=>'Hausmusik','fontWeight'=>'bold','fontSize'=>'${viewport.width >= 700 ? 34 : 24}',
                'color'=>'#50DBD0','grow'=>1], self::button('Haus',['GetHaus','home'],'#364B5C')]];
        $controls=[];
        foreach (['previous'=>'Zurück','pause'=>'Pause','resume'=>'Weiter','next'=>'Nächster','stop'=>'Stopp'] as $cmd=>$label)
            $controls[]=self::button($label,['iahHausmusik','control',$cmd],'#364B5C');
        $nav=[];
        if ($parentKind!=='') {
            $nav[]=self::button('Übersicht',['iahHausmusik','browse',$parentKind,'',0],'#364B5C');
            $nav[]=self::button('Alle spielen',['iahHausmusik','play',$parentKind,$id]);
        }
        if ($offset>0) $nav[]=self::button('Vorherige',['iahHausmusik','browse',$kind,$id,max(0,$offset-self::PAGE_SIZE)]);
        if ((count($rows['rows']??[])>self::PAGE_SIZE||!empty($rows['more'])) && $offset<5000) $nav[]=self::button('Weitere',['iahHausmusik','browse',$kind,$id,$offset+self::PAGE_SIZE]);
        $items=[$header,['type'=>'Container','direction'=>'row','items'=>$buttons],
            ['type'=>'Text','text'=>$heading,'color'=>'#DDE9EF','fontSize'=>'22dp','fontWeight'=>'bold','paddingTop'=>'8dp'],
            ['type'=>'Text','when'=>'${payload.music.message != ""}','text'=>'${payload.music.message}','color'=>'#F9CA85','fontSize'=>'18dp'],
            ['type'=>'Sequence','grow'=>1,'shrink'=>1,'width'=>'100%','data'=>'${payload.music.rows}','items'=>[$row]],
            ['type'=>'Container','when'=>count($nav)>0,'direction'=>'row','items'=>$nav],
            ['type'=>'Text','text'=>'${payload.music.status}','color'=>'#A9BED0','fontSize'=>'16dp','maxLines'=>1],
            ['type'=>'Text','when'=>'${payload.music.track != ""}','text'=>'${payload.music.track}','color'=>'#F4F7FA','fontSize'=>'20dp','maxLines'=>1]];
        if (!empty($state['track'])) $items[]=['type'=>'Container','direction'=>'row','items'=>$controls];
        return ['token'=>self::TOKEN,'doc'=>['type'=>'APL','version'=>'1.4','theme'=>'dark','mainTemplate'=>[
            'parameters'=>['payload'],'items'=>[['type'=>'Container','width'=>'100%','height'=>'100%','padding'=>'12dp',
                'backgroundColor'=>'#13232F','items'=>$items]]]],
            'ds'=>['music'=>['rows'=>$list,'message'=>$error!==''?$error:($list===[]?'Keine Einträge gefunden.':''),
                'status'=>$status.(!empty($state['total'])?' · Titel '.((int)$state['position']+1).' / '.(int)$state['total']:''),'track'=>IAHMusicCatalogue::clean($track['title']??'')]]];
    }
}
