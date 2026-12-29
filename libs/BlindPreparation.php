<?php
declare(strict_types=1);

/** Snapshot-based suggestions. Never execute legacy scripts or infer safety approvals. */
final class IAHBlindPreparation
{
    private const SOURCES=[
        'WindID'=>[52*1000+763,'Froggit','windspeedmph','~WindSpeed.kmh','Wind km/h'],
        'GustID'=>[31*1000+520,'Froggit','windgustmph','~WindSpeed.kmh','Böen km/h'],
        'SolarID'=>[48*1000+264,'Froggit','solarradiation','~Illumination','Sonneneinstrahlung (Profil Lux)'],
        'SunAzimuthID'=>[40*1000+994,'Location Control','Azimuth','~SunAzimuth.F','Sonnenazimut'],
        'SunElevationID'=>[53*1000+140,'Location Control','Altitude','~SunAltitude.F','Sonnenhöhe']
    ];
    // Selected primary sensors from the heating report, with independent object-tree validation.
    private const TEMP=[
        'buero'=>[28*1000+944,'EG Büro Isttemperatur'],
        'kueche'=>[21*1000+992,'EG Küche Isttemperatur'],
        'wintergarten'=>[54*1000+131,'EG Wintergarten Isttemperatur'],
        'wohnzimmer'=>[57*1000+12,'EG Wohnzimmer Isttemperatur Glastaster'],
        'bad'=>[47*1000+701,'OG Bad Isttemperatur'],
        'eltern'=>[45*1000+22,'OG Elternzimmer Isttemperatur'],
        'kinder_gross'=>[33*1000+371,'OG Kinderzimmer_groß Isttemperatur'],
        'kinder_klein'=>[12*1000+248,'OG Kinderzimmer_klein Isttemperatur'],
        'og_wc'=>[22*1000+950,'OG WC Isttepmeratur']
    ];

    public static function sensor(int $id):array
    {
        if(!IPS_VariableExists($id))return [];
        $parent=IPS_GetParent($id);
        if(!IPS_InstanceExists($parent)||IPS_GetInstance($parent)['InstanceStatus']!==102)return [];
        $v=IPS_GetVariable($id);
        if(!in_array($v['VariableType'],[1,2],true)||!empty(IPS_GetObject($id)['ObjectIsDisabled']))return [];
        return ['module'=>IPS_GetInstance($parent)['ModuleInfo']['ModuleName']??'',
            'ident'=>IPS_GetObject($id)['ObjectIdent']??'','parent'=>IPS_GetName($parent),
            'profile'=>($v['VariableCustomProfile']??'')?:($v['VariableProfile']??'')];
    }

    public static function plan(array $config,array $rows,array $live,callable $sensor,callable $inspect):array
    {
        $changes=[];$view=[];$added=0;
        foreach(self::SOURCES as $field=>[$id,$module,$ident,$profile,$title]){
            $v=$sensor($id);
            $valid=($v['module']??'')===$module&&$v['ident']===$ident&&$v['profile']===$profile;
            $existing=(int)($config[$field]??0);
            if(!$existing&&$valid)$changes[$field]=$id;
            $view[]=['target'=>$title,'source'=>'#'.($existing?:$id),'note'=>$existing?'Beibehalten':($valid?'Ergänzen':'Nicht bestätigt – bleibt leer')];
        }
        foreach($rows as &$m){
            $ref=$m['ref']??'';$row=$live[$ref]??[];
            $room=$row['room']??'';
            $notes=[];$current=(int)($m['temperature']??0);
            [$id,$name]=self::TEMP[$room]??[0,''];
            $v=$id?$sensor($id):[];
            if(!$row||($m['room']??'')!==$room||($row['legacyAction']??0)!==($m['legacyAction']??-1)){
                $notes[]='Katalog abweichend – übersprungen';
            }elseif($current)$notes[]='Fühler beibehalten';
            elseif(!empty($m['reviewed']))$notes[]='Geprüfte Zeile unverändert';
            elseif($id&&($v['parent']??'')===$name&&in_array($v['module'],['KNX DPT 9','KNX EIS Group'],true)){
                $m['temperature']=$id;$added++;$notes[]='Raumfühler ergänzen';
            }else $notes[]='Raumfühler offen';
            $title=(string)($m['title']??$room);
            if(($m['doorPolicy']??'unknown')==='unknown')$notes[]=preg_match('/tür|tuer/iu',$title)?'Türkontakt prüfen':(preg_match('/fenster/iu',$title)?'Fenster – Türbereich prüfen':'Türschutz offen');
            $notes=array_merge($notes,$inspect($m));
            $view[]=['target'=>$title,'source'=>empty($m['temperature'])?'–':'#'.$m['temperature'],'note'=>implode(' · ',$notes)];
        }
        unset($m);
        return ['changes'=>$changes,'rows'=>$rows,'added'=>$added,'view'=>$view];
    }

    public static function inspect(array $m):array
    {
        $notes=[];
        if(IAHJalousieCore::officeChannel($m,[IAHJalousieRuntime::class,'metadata'])){
            $notes[]='ETS Büro: Stop 1.001, Kanal A, Objekt 25';
            $window=24*1000+765;
            if((IAHJalousieRuntime::metadata($window)['parent']??0)===57*1000+542)$notes[]='Fensterkontakt #'.$window.' (Polarität offen)';
        }
        $script=(int)($m['legacyScript']??0);
        if($script&&IPS_ScriptExists($script)){
            $notes[]='Alt-Skript #'.$script;
            if(preg_match('/^\s*\$BlindController\s*=\s*(\d+)\s*;/m',IPS_GetScriptContent($script),$match)
                && IPS_InstanceExists((int)$match[1])&&(IPS_GetInstance((int)$match[1])['ModuleInfo']['ModuleName']??'')==='Blind Controller')
                $notes[]='Controller #'.$match[1];
        }
        $ga=IAHJalousieRuntime::metadata((int)($m['positionSet']??0))['ga']??'';
        if(empty($m['lock'])&&preg_match('~^2/5/(\d+)$~',$ga,$match)){
            static $locks=null;
            if($locks===null){
                $locks=[];
                foreach(IPS_GetInstanceListByModuleID(IAHJalousieCore::DPT1) as $inst){
                    if(!preg_match('/sperr/iu',IPS_GetName($inst)))continue;
                    foreach(IPS_GetChildrenIDs($inst) as $id){
                        if(!IPS_VariableExists($id))continue;
                        $address=IAHJalousieRuntime::metadata($id)['ga']??'';
                        if($address!=='')$locks[$address][]='#'.$id;
                    }
                }
            }
            $candidates=$locks['2/6/'.$match[1]]??[];
            $notes[]=$candidates?'Sperrobjekt '.implode(', ',$candidates).' nur Hinweis, keine bestätigte Rückmeldung':'Sperre prüfen';
        }
        return $notes;
    }
}
