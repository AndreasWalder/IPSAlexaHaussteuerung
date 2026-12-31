<?php
declare(strict_types=1);
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/SymconScriptSource.php';
require_once __DIR__.'/LightingRecovery106.php';

/** Exact-source patches. Never patch or execute a changed user script by name alone. */
final class IAHLegacyLightingPatch108
{
    public const BAD=17*1000+919;
    public const HEATING=18*1000+28;
    private const HASH_BAD='92db0f2609bfa510cbd3d1282d722fe120a348c7bca3a3da1b96f9e01da55340';
    private const HASH_HEAT='eb6f9418bc238dbc5c4726d56455b0fe55fe758cce59b248573225a28cf4bede';
    private const HASH_WRAPPER='146284efdae4087fca94e7806948ee0da000969f41f1cd5093505a1754bcfc79';
    public static function fingerprint(string $s):string{return hash('sha256',trim(str_replace("\r\n","\n",$s)));}

    private static function replaceOnce(string $s,string $anchor,string $replacement):string
    {
        if(substr_count($s,$anchor)!==1)throw new RuntimeException('Bestandsanker nicht eindeutig.');
        return str_replace($anchor,$replacement,$s);
    }

    /** Inject a dedicated, no-fallback automatic route. Manual actions remain untouched. */
    public static function patch(int $id,string $source): string
    {
        $s=str_replace("\r\n","\n",$source);$hash=self::fingerprint($s);
        if($id===self::HEATING&&$hash===self::HASH_HEAT){
            foreach([[44*1000+16,54*1000+435],[25*1000+353,10*1000+425]] as [$input,$target]){
                $block='$Stat3 = GetValue('.$input.');'."\n".'if ($Stat3 == 0)'."\n{\n   ".'RequestAction('.$target.', false);'."\n}";
                $s=self::replaceOnce($s,$block,'// IAH108: Statusanzeige liest nur; keine zyklische Aktoraktion.');
            }
            return $s;
        }
        if($id!==self::BAD||$hash!==self::HASH_BAD)throw new RuntimeException('Quellstand nicht verifiziert; keine Änderung.');
        // Existing closures and scene mutex are available at this exact point.
        $code=<<<'PATCH'
    // IAH108_BAD_RETURN_BEGIN – explicit automatic request, never run the old fallback.
    if (isset($_IPS['IAHBadReturn108'])) {
        $sceneId=(int)($_IPS['IAHBadReturn108']??0);
        $lockToken=(int)($_IPS['IAHBadLockToken']??0);
        $motionToken=(int)($_IPS['IAHBadMotionToken']??0);
        $safe=static function()use($sceneId,$lockToken,$motionToken,$scenes,$og54OrdinaryMode):bool{
            if (!isset($scenes[$sceneId]) || !$lockToken || !$motionToken || !$og54OrdinaryMode()) return false;
            if (!GetValueBoolean(44270) || !GetValueBoolean(10987) || GetValueBoolean(36449) ||
                GetValueBoolean(48160) || GetValueString(32252)!=='') return false;
            if ((int)IPS_GetVariable(44270)['VariableChanged']!==$lockToken ||
                (int)IPS_GetVariable(36449)['VariableChanged']!==$motionToken ||
                $motionToken<=$lockToken || time()-$motionToken<20*60 ||
                (int)IPS_GetVariable(36449)['VariableUpdated']<$motionToken) return false;
            foreach ($scenes as $id=>$configuration) if (GetValueBoolean($id)!==($id===$sceneId)) return false;
            $manualId=@IPS_GetObjectIDByIdent('ManualModeActive',42756);
            return $manualId===false || !GetValueBoolean($manualId);
        };
        if (!$safe()) return 'blocked: new movement, mode or scene';
        // Try the existing direct restoration only with its full reliable snapshot.
        // If absent, keep the current physical light state and release automation.
        $restored=false;
        try {
            $d=$og54Read();$snap=$d['snapshot']??null;
            $reliable=is_array($snap)&&GetValueBoolean(55110)&&$og54Fresh(55110)&&
                (int)IPS_GetVariable(55110)['VariableChanged']===(int)($snap['generalChanged']??-1)&&
                $og54Fresh(33558,(int)$snap['generalChanged'])&&$og54Fresh(26279,(int)$snap['generalChanged'])&&
                is_int($snap['color']??null)&&$snap['color']>0&&$snap['color']<=0xffffff&&
                $og54OtherState()===($snap['other']??null);
            if ($reliable&&$safe()) $restored=$og54Restore(true);
        } catch(Throwable $ignore) {}
        if (!$safe()) return 'blocked: new movement after restore';
        // Never invoke an unknown preset or scene which could switch a light off.
        // The next normal motion cycle uses the existing automation.
        IPS_SetEventActive(49466,false);
        SetValueBoolean($sceneId,false);
        if (RequestAction(44270,false)===false || GetValueBoolean(44270)) {
            SetValueBoolean($sceneId,true);
            return 'blocked: automatic release not accepted';
        }
        return $restored?'returned: direct restore and automatic':'returned: automatic; current light retained';
    }
    // IAH108_BAD_RETURN_END

PATCH;
        $code=substr(IAHSymconScriptSource::normalize("<?php\n".$code),6);
        // Existing variable validation would reject an IPS_RunScriptEx without VARIABLE.
        $anchor='$variableId = (int) ($_IPS[\'VARIABLE\'] ?? 0);';
        $s=self::replaceOnce($s,$anchor,$anchor."\n".'if (isset($_IPS[\'IAHBadReturn108\'])) $variableId=(int)$_IPS[\'IAHBadReturn108\'];');
        $anchor="try {\n    \$wasActive = GetValueBoolean(\$variableId);";
        return self::replaceOnce($s,$anchor,"try {\n".$code.'    $wasActive = GetValueBoolean($variableId);');
    }

    public static function status(int $id):array
    {
        if(!function_exists('IPS_ScriptExists')||!IPS_ScriptExists($id))return ['state'=>'missing','id'=>$id];
        $s=(string)IPS_GetScriptContent($id);$hash=self::fingerprint($s);
        $original=$id===self::BAD?self::HASH_BAD:self::HASH_HEAT;
        $patched=$id===self::BAD?self::PATCHED_BAD:self::PATCHED_HEAT;
        $state=$hash===$original?'ready':($hash===$patched?'installed':'changed');
        return ['state'=>$state,'id'=>$id,'fingerprint'=>$hash];
    }

    public const PATCHED_BAD='7b11eaa3af25fe7ed395faf3eb4f3c10de9b8851b46cc84100b306685901f124';
    public const PATCHED_HEAT='50711e36afa1b83a3ff78e242e0f4edcc17d28b9d85400eca3aa89a0377a7bca';

    /** Save one verified original file (immutable per source hash); apply only on explicit button. */
    public static function install(int $id):string
    {
        if(!in_array($id,[self::HEATING,self::BAD],true))return 'Unbekanntes Skript.';
        $lock='IAHLegacyPatch108-'.$id;
        if(!IPS_SemaphoreEnter($lock,0))return 'Änderung läuft bereits.';
        try{
            $status=self::status($id);if($status['state']==='installed')return 'Build-108-Korrektur bereits installiert.';
            if($status['state']!=='ready')throw new RuntimeException('Skript fehlt oder Quellstand geändert. Keine Änderung.');
            $raw=(string)IPS_GetScriptContent($id);$next=self::patch($id,$raw);
            $expected=$id===self::BAD?self::PATCHED_BAD:self::PATCHED_HEAT;
            if(self::fingerprint($next)!==$expected)throw new RuntimeException('Patch-Fingerprint stimmt nicht.');
            $dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'IAHLegacyBackups';
            if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Sicherungsordner nicht verfügbar.');
            $file=$dir.DIRECTORY_SEPARATOR.$id.'-'.self::fingerprint($raw).'.php.bak';
            if(!is_file($file)&&file_put_contents($file,$raw,LOCK_EX)!==strlen($raw))throw new RuntimeException('Sicherung fehlgeschlagen.');
            if(self::fingerprint((string)file_get_contents($file))!==self::fingerprint($raw)||IPS_GetScriptContent($id)!==$raw)throw new RuntimeException('Sicherung oder zwischenzeitliche Änderung prüfen.');
            if(IPS_SetScriptContent($id,$next)===false||self::status($id)['state']!=='installed')throw new RuntimeException('Schreibprüfung fehlgeschlagen; Sicherung erhalten.');
            return 'Korrektur installiert; Sicherung vorhanden. Keine Geräteaktion.';
        }catch(Throwable $e){return $e->getMessage();}
        finally{IPS_SemaphoreLeave($lock);}
    }

    /** The release event is an existing single-action KNX lock route, not a light command. */
    private static function verifiedLockRoute():bool
    {
        $lock=44*1000+270;$reported=10*1000+987;$action=28*1000+39;$release=29*1000+764;$event=27*1000+64;
        if(!IPS_VariableExists($lock)||!IPS_VariableExists($reported)||!IPS_ScriptExists($action)||!IPS_ScriptExists($release)||!IPS_EventExists($event))return false;
        if(!IAHLightingMigration106::checkBoolean($reported,'1/7/8',true)||(IPS_GetVariable($reported)['VariableAction']??0)!==IPS_GetParent($reported))return false;
        if((IPS_GetVariable($lock)['VariableCustomAction']??0)!==$action||self::fingerprint((string)IPS_GetScriptContent($action))!=='1ec7331678d82f5e7145097fafca5cf5e1eb8a234a68248f37e97280c34b20f5')return false;
        $e=IPS_GetEvent($event);
        if(IPS_GetParent($event)!==$release||empty($e['EventActive'])||($e['TriggerVariableID']??0)!==$lock||($e['TriggerType']??-1)!==4||($e['TriggerValue']??null)!==false)return false;
        foreach(IPS_GetEventList() as $id){$x=IPS_GetEvent($id);if(!empty($x['EventActive'])&&($x['TriggerVariableID']??0)===$lock&&$id!==$event&&$id!==20*1000+201)return false;}
        $file=IPS_GetScriptFile($release);
        if(basename($file)!==$file||!str_ends_with($file,'.ips.json'))return false;
        $raw=@file_get_contents(rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'scripts'.DIRECTORY_SEPARATOR.$file);
        $plan=is_string($raw)?json_decode($raw,true):null;
        $actions=$plan['actions']??[];
        return count($actions)===1&&($actions[0]['actionID']??'')==='{FCE37F48-DA3F-45DD-AC77-71343792CC2D}'&&($actions[0]['parameters']??null)===['VALUE'=>false,'TARGET'=>$reported];
    }

    /** Only the dedicated, patched route; verify the exact wrapper and live source. */
    public static function badScene():int
    {
        if(self::status(self::BAD)['state']!=='installed')return 0;
        $wrapper=45*1000+253;
        if(!IPS_ScriptExists($wrapper)||self::fingerprint((string)IPS_GetScriptContent($wrapper))!==self::HASH_WRAPPER)return 0;
        if(!IAHLightingMigration106::checkBoolean(36*1000+449,'6/1/15')||!self::verifiedLockRoute())return 0;
        $active=[];$sceneEvents=[55*1000+710=>29*1000+878,31*1000+422=>46*1000+888,49*1000+434=>41*1000+820];
        $eventHashes=[29*1000+878=>'a90bd297b801193767632bcd3117862a44dd92c43c5cf1813687424397773e8c',46*1000+888=>'76abd9af474a3bcf3576a549a3ee41d8ec8101d78f42595bfddc281e2025f792',41*1000+820=>'9539d0d428c602a1677334bc9a3edad0c8f669403b9574a514b490428521165e'];
        foreach(IPS_GetEventList() as $eid){
            $e=IPS_GetEvent($eid);$trigger=(int)($e['TriggerVariableID']??0);
            if(empty($e['EventActive'])||!isset($sceneEvents[$trigger]))continue;
            if($eid!==$sceneEvents[$trigger]||IPS_GetParent($eid)!==self::BAD||
                self::fingerprint((string)($e['EventActionParameters']['SCRIPT']??''))!==$eventHashes[$eid])return 0;
        }
        foreach(array_keys($sceneEvents) as $id){
            if(!IPS_VariableExists($id)||($v=IPS_GetVariable($id))['VariableType']!==0||($v['VariableCustomAction']??0)!==$wrapper)return 0;
            if(GetValue($id)===true)$active[]=$id;
        }
        return count($active)===1?$active[0]:0;
    }
}
