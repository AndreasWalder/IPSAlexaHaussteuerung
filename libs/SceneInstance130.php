<?php
declare(strict_types=1);

/** Direct selection is opt-in. A profile identifies a capability, never a
 * permission: the provider GUID, ident, type, native action and source are
 * checked independently. Existing catalog targets always take precedence. */
final class IAHSceneInstance130
{
    const PROVIDERS=[
        '{87FA14D1-0ACA-4CBD-BE83-BA4DF8831876}'=>'hue',
        '{6324AC4A-330C-4CB2-9281-12EECB450024}'=>'group',
        '{53C7BFDF-C0CE-4837-82E3-654FAF7126FB}'=>'scene',
        '{8B982B79-C768-6A3F-194A-DE31B35A88CF}'=>'wled'
    ];
    static function profile(int $id):string
    {
        $v=IPS_GetVariable($id);
        return (string)(($v['VariableCustomProfile']??'')?:($v['VariableProfile']??''));
    }
    static function path(int $id):string
    {
        $names=[];$seen=[];
        while($id>0&&!isset($seen[$id])&&count($seen)<20){
            $seen[$id]=true;$names[]=IPS_GetName($id);$id=IPS_GetParent($id);
        }
        return implode(' / ',array_reverse($names));
    }
    static function known(int $instance,array $base):?string
    {
        if(isset($base['n'.$instance]))return 'n'.$instance;
        $matches=[];
        foreach($base as $key=>$t){
            if(isset($t['instance']))continue;
            foreach($t['ids'] as $id)if(IPS_GetParent($id)===$instance){$matches[]=$key;break;}
        }
        return count($matches)===1?$matches[0]:null;
    }
    static function supplyOptions(array $rows):array
    {
        $out=[''=>'Dauerhaft versorgt / extern eingeschaltet'];
        foreach($rows as $ref=>$r)if(($r['kind']??'')==='light'&&empty($r['rule']['groupRef'])&&empty($r['rule']['statusOnly'])&&
            IAHHuePowerTopology::knxPair($r)&&($r['rule']['statusMode']??'direct')==='direct')
            $out[$ref]='#'.$r['ids']['status'].' · '.$r['roomLabel'].' / '.$r['title'];
        return $out;
    }
    static function capabilities(array $t):array
    {
        $ids=$t['ids']??[];$out=[];
        if(isset($ids['power']))$out+=['on'=>'EIN','off'=>'AUS'];
        foreach(['dim'=>'dim','rgb'=>'rgb','ct'=>'ct','preset'=>'preset','effect'=>'effect','hueScene'=>'hueScene'] as $role=>$action)
            if(isset($ids[$role]))$out[$action]=IAHDynamicScenes126::TYPES[$action];
        return $out;
    }
    static function transition(int $instance):int
    {
        if(!IPS_InstanceExists($instance))return 0;
        $meta=IPS_GetInstance($instance);
        if(!in_array(self::PROVIDERS[strtoupper($meta['ModuleInfo']['ModuleID']??'')]??'',['hue','group'],true))return 0;
        foreach(IPS_GetChildrenIDs($instance) as $id)
            if(IAHDynamicScenes126::writable($id,1)&&(IPS_GetObject($id)['ObjectIdent']??'')==='transition'&&self::profile($id)==='PhilipsHUE.Transition')return $id;
        return 0;
    }
    static function inspect(int $instance):array
    {
        IAHDynamicScenes126::check($instance>0&&IPS_InstanceExists($instance),'Instanz auswählen');
        $meta=IPS_GetInstance($instance);$provider=self::PROVIDERS[strtoupper($meta['ModuleInfo']['ModuleID']??'')]??'';
        IAHDynamicScenes126::check($provider!==''&&($meta['ConnectionID']??0)>0,'Kein freigegebener Lichtadapter (andere Instanzen zuerst im RoomsCatalog zuordnen)');
        $map=$provider==='wled'?['Wled_State'=>'power','Master_Brightness'=>'dim','Primary_Color'=>'rgb','Entire_Preset'=>'preset','Effect_index'=>'effect']:
            ($provider==='scene'?['scene'=>'hueScene']:['on'=>'power','brightness'=>'dim','color'=>'rgb','color_temperature'=>'ct']);
        $ids=[];$profiles=[];$scale=0;
        foreach(IPS_GetChildrenIDs($instance) as $id){
            $role=$map[IPS_GetObject($id)['ObjectIdent']??'']??'';
            if(!$role||!IAHDynamicScenes126::writable($id,$role==='power'?0:($role==='hueScene'?3:1)))continue;
            $p=self::profile($id);
            if($role==='dim'&&!($scale=IAHDynamicScenes126::scale($id)))continue;
            if($role==='rgb'&&$p!=='~HexColor')continue;
            if($role==='ct'&&$p!=='PhilipsHUE.ColorTemperature')continue;
            if($role==='preset'&&$p!=='Wled.Preset')continue;
            if($role==='effect'&&$p!=='Wled.Effects')continue;
            if($role==='hueScene'&&($p!=='PhilipsHUE.Scene'||!IPS_VariableProfileExists($p)||!in_array('activate',array_column(IPS_GetVariableProfile($p)['Associations']??[],'Value'),true)))continue;
            IAHDynamicScenes126::check(!isset($ids[$role]),'Mehrdeutige Lichtfunktion');
            $ids[$role]=$id;$profiles[$role]=$p;
        }
        IAHDynamicScenes126::check(isset($ids['power'])||isset($ids['hueScene']),'Keine eindeutige native Lichtaktion');
        $name=self::path($instance);$wled=$provider==='wled';
        return compact('instance','provider','ids','profiles','scale','name','wled')+['transition'=>self::transition($instance),'protect'=>preg_match('/bad|dusche|whirlpool/iu',$name)===1,'noTimedOff130'=>$provider==='group'];
    }
    static function target(int $instance,string $supply,bool $confirmed,array $rows,array $base):array
    {
        if(($known=self::known($instance,$base))!==null)return [$known,$base[$known]];
        IAHDynamicScenes126::check($confirmed,'Direkte Instanz: Versorgung und Verbraucher ausdrücklich bestätigen');
        $t=self::inspect($instance);
        // Do not bypass missing/invalid existing links.
        foreach(IAHLightingOverview112::PAIRS as $p)IAHDynamicScenes126::check($p[0]!==$instance,'Vorhandene Lichtzuordnung zuerst prüfen');
        IAHDynamicScenes126::check(!in_array($instance,[IAHLightingReview109::INSTANCE,28*1000+100,41*1000+87,33*1000+341,21*1000+948,57*1000+815],true),'Vorhandene Lichtzuordnung zuerst prüfen');
        foreach($rows as $r){
            if(($r['kind']??'')!=='light')continue;
            $rule=$r['rule']??[];
            IAHDynamicScenes126::check((int)($rule['wledInstance']??0)!==$instance&&!preg_match('/(?:^|,)\s*'.preg_quote((string)$instance,'/').'\s*(?:[:,]|$)/',(string)($rule['hueConsumers']??'')),'Vorhandene Lichtzuordnung zuerst prüfen');
            foreach(array_filter($r['ids']??[]) as $id)
                if(IPS_VariableExists($id))IAHDynamicScenes126::check(IPS_GetParent($id)!==$instance,'Instanz bereits im Katalog – Zuordnung zuerst prüfen');
        }
        $feeds=[];$protect=preg_match('/bad|dusche|whirlpool/iu',$t['name'])===1;
        if($supply!==''){
            $r=$rows[$supply]??[];
            IAHDynamicScenes126::check(isset(self::supplyOptions($rows)[$supply]),'KNX-Versorgungsrückmeldung nicht eindeutig');
            $feeds[$r['ids']['status']]=0; // external: never energise an unverified circuit
            $protect=$protect||!empty($r['effective']['neverAutoOff'])||preg_match('/bad|dusche|whirlpool/iu',$r['room'].' '.$r['title'])===1;
        }
        // A selected Hue scene is a group-wide action. Protected areas must
        // never run it automatically. Timed OFF for new groups is disabled.
        $t['protect']=$protect;
        $t+=['feeds'=>$feeds,'protect'=>$protect,'wait'=>$feeds?15:0,'online'=>0,'direct130'=>true,'noTimedOff130'=>$t['provider']==='group'];
        $cfg=json_decode(IPS_GetConfiguration($instance),true)?:[];
        $identity=array_intersect_key($cfg,array_flip(['ResourceID','RoomZoneID','DeviceID','Topic']));
        $t['signature']=hash('sha256',json_encode([$instance,$t['provider'],$t['ids'],$t['profiles'],$t['scale'],$t['transition'],$identity,$feeds,$protect,IPS_GetInstance($instance)['ConnectionID']]));
        return ['i'.$instance.':'.($supply?:'external'),$t];
    }
}
