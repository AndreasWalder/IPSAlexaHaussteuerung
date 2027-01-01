<?php
declare(strict_types=1);
require_once __DIR__.'/LegacyLightingPatch108.php';
require_once __DIR__.'/LightingReview108.php';
require_once __DIR__.'/LegacyLight112.php';
require_once __DIR__.'/OfficeDim113.php';

/** Exact-source repairs. No installation script or device action is executed. */
final class IAHLegacyMaintenance110
{
    private const ENERGY=19*1000+447;
    private const HASHES=[
        self::ENERGY=>'f54e0d8c6447a019e893d428833283e8eb9e06e286c0453be2acff80342e60f0',
        12*1000+805=>'c56425372519f6791f0f9bc8449990f92333d627e74c8e716ce3f1bac1123c23',
        35*1000+147=>'c1f183151a6beea696cbe70a7aac0954cb8de3f3238c81c6b3f53e65c35939f9',
    ];
    private const PATCHED=[
        self::ENERGY=>'16bb7bc4e141026857c8961449db78db2e2ded091b9e6d11b924e304b7c65efb',
        12*1000+805=>'bfc992132338198626071a8a85ad959b85e4cd05b5a157b7881962574dfcdabd',
        35*1000+147=>'2b0eb31ec47bee3193c5a3b32b4291400ad45c37495fae38b3713a06d5b1585e',
    ];
    public static function patch(int $id,string $raw):string
    {
        if(IAHLegacyLightingPatch108::fingerprint($raw)!==(self::HASHES[$id]??null))throw new RuntimeException('Bestand weicht ab.');
        $s=str_replace("\r\n","\n",$raw);
        if($id!==self::ENERGY){
            // JavaScript concatenation preserves the exact external URL, not a Symcon ID.
            $s=str_replace('anc_id=178'.'00;','anc_id=178"+"00;',$s,$n);
            if($n!==1)throw new RuntimeException('Wetterwidget-Anker nicht eindeutig.');
            return $s;
        }
        $s=str_replace('strftime("%Y")','(int)date("Y")',$s);
        // Keep all tariffs, periods and arithmetic unchanged; missing data is not zero.
        $s=preg_replace_callback('/foreach\((\$\w+) as (\$\w+)\) \{\n([^}]+)\}/',static function(array $m):string{
            preg_match_all('/^\s*(\$\w+)\s*=/m',$m[3],$vars);
            if(count($vars[1])!==2)throw new RuntimeException('Archivblock abweichend.');
            $list=$m[1];$row=$m[2];
            $out=$vars[1][0]." = '—';\n".$vars[1][1]." = '—';\n".$row." = [];\n";
            $out.='foreach (is_array('.$list.') ? '.$list.' : [] as $iah110Sample) {'."\n".
                '    if (!is_array($iah110Sample) || !is_numeric($iah110Sample[\'Avg\'] ?? null) || !is_finite((float)$iah110Sample[\'Avg\'])) continue;'."\n".
                '    '.$row.' = $iah110Sample;'."\n".$m[3].'}';
            return $out;
        },$s,-1,$n);
        if($n!==40)throw new RuntimeException('Archivblöcke abweichend: '.$n);
        $s=preg_replace_callback('/^(\s*)(\$vergleich[^\s]+)\s*=\s*(sprintf\([^\n]+);/m',static function(array $m):string{
            preg_match_all('/(\$\w+_end)\[\'Avg\'\]/',$m[3],$matches);
            $vars=array_unique($matches[1]);
            if(count($vars)!==2)throw new RuntimeException('Vergleich abweichend.');
            $checks=array_map(static fn($v)=>'isset('.$v."['Avg'])",$vars);
            return $m[1].$m[2].' = ('.implode(' && ',$checks).') ? '.$m[3]." : '—';";
        },$s,-1,$n);
        if($n!==6)throw new RuntimeException('Jahresvergleiche abweichend.');
        // Existing empty-month placeholders become explicit missing-data markers.
        return preg_replace('/(\$\w+\s*=\s*)\'\';/',"$1'—';",$s);
    }

    public static function status(int $id):array
    {
        if(!IPS_ScriptExists($id))return ['id'=>$id,'name'=>'Fehlt','state'=>'missing'];
        $hash=IAHLegacyLightingPatch108::fingerprint((string)IPS_GetScriptContent($id));
        return ['id'=>$id,'name'=>IPS_GetName($id),'state'=>$hash===(self::HASHES[$id]??null)?'ready':($hash===(self::PATCHED[$id]??null)?'installed':'changed')];
    }

    public static function statuses():array
    {
        return array_map([self::class,'status'],array_keys(self::HASHES));
    }

    public static function install():string
    {
        $lock='IAHLegacyMaintenance110';
        if(!IPS_SemaphoreEnter($lock,0))return 'Korrektur läuft bereits.';
        $results=[];
        try{
            foreach(array_keys(self::HASHES) as $id){
                try{
                    $status=self::status($id);
                    if($status['state']!=='ready'){$results[]='#'.$id.': '.$status['state'].' – unverändert';continue;}
                    $raw=(string)IPS_GetScriptContent($id);$next=self::patch($id,$raw);
                    if(IAHLegacyLightingPatch108::fingerprint($next)!==self::PATCHED[$id])throw new RuntimeException('Patch-Fingerprint stimmt nicht.');
                    $dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'IAHLegacyBackups';
                    if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Sicherungsordner nicht verfügbar.');
                    $file=$dir.DIRECTORY_SEPARATOR.$id.'-'.self::HASHES[$id].'.php.bak';
                    if(!is_file($file)&&file_put_contents($file,$raw,LOCK_EX)!==strlen($raw))throw new RuntimeException('Sicherung fehlgeschlagen.');
                    if(IAHLegacyLightingPatch108::fingerprint((string)file_get_contents($file))!==self::HASHES[$id]||IPS_GetScriptContent($id)!==$raw)throw new RuntimeException('Sicherung oder zwischenzeitliche Änderung prüfen.');
                    if(IPS_SetScriptContent($id,$next)===false||self::status($id)['state']!=='installed')throw new RuntimeException('Schreibprüfung fehlgeschlagen; Sicherung erhalten.');
                    $results[]='#'.$id.': installiert, Original gesichert';
                }catch(Throwable $e){$results[]='#'.$id.': '.$e->getMessage();}
            }
        }finally{IPS_SemaphoreLeave($lock);}
        return implode(' | ',$results).'. Keine Skriptausführung und keine Geräteaktion.';
    }

    /** Evidence from the exact installed ETS application (not inferred from a switch value). */
    public static function actor158():array
    {
        $rows=[];
        foreach(['1/6/27 Elternzimmer Bettlicht','1/1/71 Kinderzimmer Balkon','1/1/2 + 1/1/30 Keller Stiege','1/1/45 + 1/1/30 EG Gang','1/1/81 Wohnzimmer Glasschrank','6/5/0 Türöffner – geschützt','1/1/20 Außen Tür','1/1/12 + 1/1/66 + 1/1/85 OG Stiegenhaus','Nicht belegt','Nicht belegt','Nicht belegt','Nicht belegt'] as $i=>$ga)
            $rows[]=['channel'=>$i+1,'ga'=>$ga,'result'=>'Nur Schalten; keine separate Aktorrückmeldung'];
        return $rows;
    }

    public static function gateway(array $incidents):array
    {
        $routes=[21*1000+549=>'Glastaster-Zeit/Datum (zyklisch)',41*1000+184=>'Wind (Sicherheitsfunktion nicht verändern)',46*1000+420=>'Temperaturanzeige',36*1000+344=>'EIB Gateway KeepAlive'];
        $rows=[];
        foreach($routes as $id=>$name){
            $matches=[];$since=0;
            foreach($incidents as $i){
                $message=(string)($i['message']??'');
                if(!preg_match('/timeout|zeitüberschreitung|timed out|keepalive/i',$message))continue;
                if((int)($i['origin']['scriptId']??$i['scriptId']??$i['id']??0)===$id||preg_match('/(?<![0-9])'.(string)$id.'(?![0-9])/',$message)||($id===36*1000+344&&stripos($message,'EIB Gateway (KeepAlive)')!==false))
                    {$matches[]=['at'=>$i['at']??'','message'=>$message];if(!empty($i['sinceHouseBuildObserved']))$since++;}
            }
            $rows[]=['id'=>$id,'route'=>$name,'count'=>count($matches),'sinceCurrentBuild'=>$since,'lastAt'=>$matches?end($matches)['at']:'','incidents'=>array_slice($matches,-10)];
        }
        return ['routes'=>$rows,'timeScript'=>['script'=>21*1000+549,'event'=>54*1000+855,'intervalSeconds'=>60,'lines'=>[2=>'EIB_Time 5/0/1',3=>'KNX Uhrzeit',4=>'KNX Wochentag',5=>'KNX Datum'],'note'=>'Vier Aktionen; Zeitüberschreitung in Zeile 5 betrifft Datum, nicht automatisch Glastaster selbst.'],'note'=>'Zeitliche Korrelation, kein Ursachennachweis. Keine Änderung der Sendefrequenz oder Sicherheit.'];
    }

    public static function cleanup():array
    {
        $rows=IAHLightingReview108::legacyDependencies();
        foreach($rows as &$row){
            $row['result']='Behalten – Ersatz und externe Abhängigkeiten prüfen';
            if($row['id']===44*1000+677)$row['result']=!IPS_ScriptExists($row['id'])?'Alt-Dimmerskript entfernt':(IAHOfficeDim113::retired()?'Alt-Ereignisse deaktiviert – Bereinigung im Lichtstatus prüfen':'Aktive Dimmereignisse – erst Ersatz installieren');
            if($row['id']===33*1000+564)$row['result']=IPS_ScriptExists($row['id'])?('Globaler Lichtstatus: '.IAHLegacyLight112::status().' – endgültige Bereinigung im Lichtstatus prüfen'):'Alte Sammlung entfernt';
            foreach(IPS_GetVariableList() as $id){
                $var=IPS_GetVariable($id);
                if(in_array($row['id'],[(int)($var['VariableAction']??0),(int)($var['VariableCustomAction']??0)],true))$row['actions'][]=$id;
            }
        }
        unset($row);
        return $rows;
    }
}
