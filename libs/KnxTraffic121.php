<?php
declare(strict_types=1);

/** No bus commands. Distinguishes observed cycles and gateway timeouts from confirmed causation. */
final class IAHKnxTraffic121
{
    public static function irrigation(array $irrigation):array
    {
        $rows=[];$byGa=[];
        foreach($irrigation['rows']??[] as $r)foreach(explode(', ',(string)($r['ga']??'')) as $ga)
            if($ga!=='')$byGa[$ga]=$r;
        $coverage=$irrigation['traffic']??[];
        foreach($coverage['recentPatterns']??[] as $p){
            $ga=(string)($p['ga']??'');$interval=(float)($p['intervalSeconds']??0);$count=(int)($p['count']??0);
            if($ga===''||$interval<=0||$interval>60||$count<5||($p['apci']??'')!=='write')continue;
            $r=$byGa[$ga]??[];
            $row=['ga'=>$ga,'pa'=>(string)($p['pa']??''),'payload'=>$p['payload']??'','interval'=>$interval,
                'count'=>$count,'retainedRows'=>(int)($coverage['topKeys']['knx:'.$ga]??0),'perDayProjection'=>(int)round(86400/$interval),
                'device'=>$r['device']??'','id'=>$r['id']??0,'note'=>'Regelmäßige Schreibsequenz; ETS-Statuszyklus prüfen. Hochrechnung, kein gemessener Tageswert.'];
            if($ga==='7/1/11'&&$row['pa']==='1.1.88'){
                $row['note']='MDT AKU-1616.03 Kanal K: Exportparameter Status zyklisch 10 s; 0 s prüfen, falls kein Verbraucher Zyklus benötigt.';
            }
            $rows[]=$row;
        }
        return $rows;
    }
    public static function timeouts(array $incidents):array
    {
        $routes=[41184=>['Wind – geschützt','5/1/5'],46420=>['Temperaturanzeige','5/1/1'],21549=>['Zeit/Datum','5/0/1; 5/6/0; 5/6/1'],36344=>['Gateway KeepAlive','unbekannt']];
        $groups=[];
        foreach($incidents as $i){
            $m=(string)($i['message']??'');$id=(int)($i['id']??0);
            if(preg_match('/Skript #(21549|46420) GA /',$m,$origin))$id=(int)$origin[1];
            if(!preg_match('/zeitüberschreitung|timeout|timed out/i',$m))continue;
            $route=$routes[$id]??['Andere Route','unbekannt'];$ga=$route[1];
            // Only explicit route markers from our own new script logs establish a destination.
            if(preg_match('/\bGA\s+(\d{1,2}\/\d\/\d{1,3})\b/',$m,$g)&&in_array($g[1],explode('; ',$ga),true))$ga=$g[1];
            $key=$id.'|'.$ga;
            if(!isset($groups[$key]))$groups[$key]=['id'=>$id,'route'=>$route[0],'ga'=>$ga,'count'=>0,'sinceBuild'=>0,'last'=>'','note'=>'Zuordnung aus Skriptzielen; bei mehreren Zielen keine sichere Telegrammzuordnung. Kein Ursachennachweis.'];
            $groups[$key]['count']++;
            if(!empty($i['sinceHouseBuildObserved']))$groups[$key]['sinceBuild']++;
            $groups[$key]['last']=$i['at']??'';
        }
        return array_values($groups);
    }
}
