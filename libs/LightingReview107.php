<?php
declare(strict_types=1);
require_once __DIR__.'/LightingMigration104.php';
require_once __DIR__.'/LightingRecovery106.php';

/** Read-only, exact candidates from the house inventory. No inferred actuator routes. */
final class IAHLightingReview107
{
    public static function comparison(array $native,array $relay,int $now): string
    {
        foreach([$native,$relay] as $v)if(!IAHLightingCatalog::initialized($v)||!is_bool($v['value']??null)||($v['updated']??0)<=0||$v['updated']>$now)return 'Rückmeldung nicht bestätigt';
        if($native['value']===$relay['value'])return 'Caches stimmen überein; kein physischer Nachweis';
        if($native['updated']<$relay['updated'])return 'Abweichung: Native Rückmeldung älter als KNX';
        return 'Abweichung: Versorgung und Lichtzustand getrennt prüfen';
    }

    public static function pairs(int $now): array
    {
        $known=[
            [10*1000+993,'Wohnzimmer Schlange Grouped Light','HUE Grouped Light',18*1000+318,16*1000+292,'1/4/72'],
            [12*1000+35,'WLed Küche Theke','WLED',25*1000+996,52*1000+923,'1/4/25'],
            [13*1000+726,'WLed Bad Dusche','WLED',33*1000+558,43*1000+879,'1/4/48'],
            [48*1000+819,'WLed Bad Whirlpool','WLED',51*1000+432,15*1000+83,'1/4/49'],
            [28*1000+100,'WLed Elternzimmer','WLED',25*1000+415,0,''],
            [57*1000+965,'WLed Gang','WLED',18*1000+812,0,''],
        ];
        $out=[];
        foreach($known as [$instance,$name,$module,$nativeId,$relayId,$ga]){
            $valid=IPS_InstanceExists($instance)&&strcasecmp(IPS_GetName($instance),$name)===0&&strcasecmp((string)(IPS_GetInstance($instance)['ModuleInfo']['ModuleName']??''),$module)===0
                &&IPS_VariableExists($nativeId)&&IPS_GetParent($nativeId)===$instance&&(IPS_GetVariable($nativeId)['VariableType']??-1)===0
                &&IAHLightingBindings::role(IPS_GetName($nativeId),(string)(IPS_GetObject($nativeId)['ObjectIdent']??''),0)==='status';
            $native=$valid?IAHLightingCatalog::value($nativeId):[];
            $relay=$relayId&&IAHLightingMigration104::valid($relayId,$ga)?IAHLightingCatalog::value($relayId):[];
            $label=static fn(array $v):string=>!IAHLightingCatalog::initialized($v)||!is_bool($v['value']??null)?'Unbekannt':($v['value']?'EIN':'AUS');
            $out[]=['name'=>$name,'instance'=>$instance,'nativeId'=>$nativeId,'native'=>$label($native),'nativeAt'=>$native['updated']??0,'relayId'=>$relayId,'ga'=>$ga,'relay'=>$label($relay),'relayAt'=>$relay['updated']??0,
                'result'=>!$valid?'Native Identität geändert/fehlt':(!$relayId?'Keine bestätigte Versorgung zugeordnet':self::comparison($native,$relay,$now)),
                'nativeTime'=>empty($native['updated'])?'Nie':date('d.m. H:i:s',$native['updated']),'relayTime'=>empty($relay['updated'])?'Nie':date('d.m. H:i:s',$relay['updated']),
                'topology'=>'Kandidat – keine Schaltfreigabe'];
        }
        return $out;
    }

    /** Preview only: never invoke the old scene action, which can power-cycle the shared output. */
    public static function bad(array $lock,array $sensors,array $previous,int $now,int $maxGap): array
    {
        $result=IAHLightingRecovery106::quiet($lock,$sensors,$previous,$now,20*60,$maxGap);
        $result['name']='OG Bad (sichere Rückkehr)';$result['enabled']=false;
        $result['result']='Nur Vorschau; keine Rückkehraktion, kein AUS/EIN';
        if($result['state']==='return_candidate')$result['reason']='Ruhezeit erreicht. Rückkehr gesperrt: Bestandsaktion kann Versorgung AUS/EIN schalten.';
        return $result;
    }

    public static function badRoute(): array
    {
        $script=17*1000+919;$wrapper=45*1000+253;
        $source=IPS_ScriptExists($script)?(string)IPS_GetScriptContent($script):'';
        $route=IPS_ScriptExists($wrapper)?(string)IPS_GetScriptContent($wrapper):'';
        $cycle=preg_match('/RequestAction\s*\(\s*'.(50*1000+9).'\s*,\s*false\s*\)/i',$source)===1&&preg_match('/RequestAction\s*\(\s*'.(50*1000+9).'\s*,\s*true\s*\)/i',$source)===1;
        $scenes=[];foreach([55*1000+710,31*1000+422,49*1000+434] as $id){
            $v=IAHLightingCatalog::value($id);
            $scenes[]=['id'=>$id,'active'=>$v['value']??null,'routeVerified'=>IPS_VariableExists($id)&&(IPS_GetVariable($id)['VariableCustomAction']??0)===$wrapper];
        }
        return ['script'=>$script,'wrapper'=>$wrapper,'fingerprint'=>$source===''?null:hash('sha256',trim(str_replace("\r\n","\n",$source))),
            'wrapperReferencesSource'=>str_contains($route,(string)$script),'powerCycleDetected'=>$cycle,'scenes'=>$scenes,'automaticReturn'=>false,
            'required'=>'Rückkehr ohne Netz-Aus/Ein separat implementieren und testen; Bewegung, Sperre und Szenenzustand unmittelbar erneut prüfen. Kein automatisches Ausschalten im Bad.'];
    }

    public static function legacy(): array
    {
        $out=[];
        foreach([33*1000+564=>'Alte Status-Sammlung (Verbraucher prüfen; nicht löschen)',44*1000+677=>'Büro Dimm-Sammelwert (separat von Boolean-Status)',17*1000+919=>'OG Bad (Bestandssteuerung, erhalten)',42*1000+387=>'Küche (Bestandssteuerung, erhalten)'] as $id=>$purpose){
            if(!IPS_ScriptExists($id))continue;
            $code=(string)IPS_GetScriptContent($id);
            $actions=preg_match('/\b(?:RequestAction|IPS_RequestAction|KNX_Send\w*|IPS_RunScript\w*)\s*\(/i',$code)===1;
            $out[]=['id'=>$id,'name'=>IPS_GetName($id),'purpose'=>$purpose,'actionCallsDetected'=>$actions,'result'=>'Nur statische Prüfung; keine Deaktivierung','sha256'=>hash('sha256',$code)];
        }
        return $out;
    }
}
