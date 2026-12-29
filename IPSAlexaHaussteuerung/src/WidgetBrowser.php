<?php
declare(strict_types=1);

/** Only the local Symcon configuration can provide a destination. */
final class IAHWidgetBrowser
{
    public static function url(string $base,string $target,int $id): ?string
    {
        if(!in_array($target,['webfront','tile'],true)||$id<1||$id>99999)return null;
        if(!preg_match('~^(https?)://([0-9.]+)(?::([1-9][0-9]{0,4}))?/?$~D',trim($base),$m))return null;
        if(!filter_var($m[2],FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)
            ||!preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)/D',$m[2])
            ||(int)($m[3]??0)>65535)return null;
        $origin=rtrim(trim($base),'/');
        return $origin.($target==='tile'?'/tile/#/':'/#').$id;
    }

    private static function event(string $target,string $feedback): array
    {
        return ['type'=>'SendEvent','arguments'=>['iahWidgetV1','general',$target,$feedback]];
    }

    public static function launch(string $target,string $token,bool $showAlexa=true,?string $fastUrl=null): array
    {
        $allowed=self::event($target,'allowed');
        $blocked=self::event($target,'blocked');
        $allowed['when']='${environment.allowOpenURL}';
        $blocked['when']='${!environment.allowOpenURL}';
        // Check the current APL environment even on a cache hit.
        $start=$allowed;
        if($fastUrl!==null)$start=['type'=>'OpenURL','when'=>$allowed['when'],'source'=>$fastUrl,
            'onFail'=>[self::event($target,'failed')]];
        $title=$target==='tile'?'Kachelvisu':'WebFront';
        $button=static function(string $label,array $press,string $color):array{
            return ['type'=>'TouchWrapper','width'=>'72vw','height'=>'16vh','spacing'=>'3vh','onPress'=>$press,
                'item'=>['type'=>'Frame','width'=>'100%','height'=>'100%','borderRadius'=>'14dp','backgroundColor'=>$color,
                'item'=>['type'=>'Text','text'=>$label,'width'=>'100%','height'=>'100%','textAlign'=>'center',
                'textAlignVertical'=>'center','fontSize'=>'4vh','color'=>'#FFFFFF']]];
        };
        $document=['type'=>'APL','version'=>'1.7','theme'=>'dark','onMount'=>[$start,$blocked],
            'mainTemplate'=>['parameters'=>[],'items'=>[['type'=>'Container','width'=>'100vw','height'=>'100vh',
                'alignItems'=>'center','justifyContent'=>'center','items'=>[
                ['type'=>'Text','text'=>$title,'fontSize'=>'7vh','color'=>'#FFFFFF'],
                ['type'=>'Text','id'=>'info','fontSize'=>'3.5vh','color'=>'#BED3E7','text'=>$fastUrl===null?'Browser wird geprüft …':'Lokaler Browser wird geöffnet …'],
                $button('Lokal öffnen',[$allowed,$blocked],'#126D66'),
                ...($showAlexa?[$button('In Alexa öffnen',self::event($target,'manual'),'#254569')]:[])
            ]]]]];
        return ['browser'=>['type'=>'Alexa.Presentation.APL.RenderDocument','token'=>$token,'document'=>$document]];
    }

    public static function execute(string $token,string $target,?string $url,string $message): array
    {
        $commands=[['type'=>'SetValue','componentId'=>'info','property'=>'text','value'=>$message]];
        if($url!==null)$commands[]=['type'=>'OpenURL','source'=>$url,'onFail'=>[self::event($target,'failed')]];
        return ['browser'=>['type'=>'Alexa.Presentation.APL.ExecuteCommands','token'=>$token,'commands'=>$commands]];
    }
}
