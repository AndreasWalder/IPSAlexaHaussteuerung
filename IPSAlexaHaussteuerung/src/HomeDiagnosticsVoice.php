<?php
declare(strict_types=1);

/** Read-only adapters for the published diagnostic reports, not a second device inventory. */
final class IAHHomeDiagnosticsVoice
{
    private static function norm(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/u',' ',strtr(mb_strtolower($text,'UTF-8'),
            ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']))??'');
    }

    /** Explicit questions only: no switches, plans to apply or other commands. */
    public static function kind(string $question): ?string
    {
        $q=self::norm($question);
        $q=preg_replace('/^frage(?: die haussteuerung)? /','',$q)??$q;
        if(!preg_match('/^(?:gibt es|wie|was|welche|wo|warum|ist|sind)\b/',$q))return null;
        if(preg_match('/^(?:welche hausbetriebsart ist aktiv|wie ist die hausbetriebsart|ist tag oder nacht|ist nachtmodus aktiv|ist tagmodus aktiv|was ist die hausbetriebsart)$/D',$q))return 'houseMode';
        if(preg_match('/\b(?:timerueberwachung|timerdiagnose|timerfehler|timerpool)\b/',$q)||preg_match('/\b(?:timer)\b.*\b(?:abgestuerzt|auffaellig|aktiv|fehler|probleme)\b/',$q)||preg_match('/\b(?:fehler|probleme|abgestuerzt)\b.*\btimer\b/',$q))return 'timers';
        if(preg_match('/\b(?:adaptive heizungsanalyse|heizungsanalyse|heizungsdiagnose|heizkurvenanalyse|heizkurvenempfehlung|heizkurvenstudie|danfoss analyse|danfoss diagnose)\b/',$q))return 'heating';
        // Narrow, observed Alexa DE transcription; never use fuzzy device/action matching.
        if(preg_match('/^was meldet (?:die )?(?:allergie fuer )?lichtsteuerung$/D',$q))return 'lighting';
        if(preg_match('/\b(?:lichtautomatik|adaptive lichtsteuerung|lichtanalyse)\b/',$q))return 'lighting';
        if(preg_match('/\b(?:lichtdiagnose|hausdiagnose|knx diagnose|hue diagnose|wled diagnose)\b/',$q)
            ||preg_match('/\b(?:probleme|fehler|pruefhinweise)\b.*\b(?:lichtsteuerung|beleuchtung|licht|knx|hue|wled)\b/',$q))return 'diagnostics';
        return null;
    }

    private static function reply(string $title,string $answer,array $rows,string $status='observed'): array
    {
        return ['handled'=>true,'answer'=>$answer,'answerSource'=>'local','displayTitle'=>$title,
            'displayIcon'=>$title==='Heizungsanalyse'?'temperature':'light','displayRows'=>$rows,
            'dataStatus'=>$status,'reportReady'=>true,'localHouseQuery'=>true];
    }

    /** The external heating module is optional. Exact module and variable ident, no tree scan. */
    private static function heating(string $question): array
    {
        $title='Heizungsanalyse';$reports=[];
        if(function_exists('IPS_GetInstanceListByModuleID')&&function_exists('IPS_GetObjectIDByIdent')&&function_exists('GetValue')){
            foreach(IPS_GetInstanceListByModuleID('{D3C9DDB1-3DC9-4517-A478-1049E405B4BB}') as $instance){
                try{
                    $id=@IPS_GetObjectIDByIdent('DiagnosticReport',$instance);
                    if(!$id||!IPS_VariableExists($id))continue;
                    $raw=GetValue($id);
                    if(!is_string($raw)||strlen($raw)>2*1024*1024)continue;
                    $r=json_decode($raw,true);
                    if(is_array($r)&&($r['Module']??'')==='IPSAdaptiveHeating'&&($r['SchemaVersion']??0)===1
                        &&($r['WriteEnabled']??null)===false&&is_array($r['Summary']??null))$reports[]=$r;
                }catch(Throwable $e){continue;}
            }
        }
        if(count($reports)!==1)return self::reply($title,'Es liegt keine eindeutig zugeordnete Heizungsanalyse vor.',[],'partial');
        $r=$reports[0];$summary=$r['Summary'];$a=$r['Analysis']??[];
        $at=strtotime((string)($r['GeneratedAt']??''));
        if($at===false||$at>time()+60||time()-$at>90*60)
            return self::reply($title,'Die letzte Heizungsanalyse ist nicht aktuell. Bitte im Heizungsmodul aktualisieren.',[],'partial');
        $comfort=$a['RoomComfortSummary']??[];
        $rows=[
            ['label'=>'Stand','value'=>(new DateTimeImmutable('@'.$at))->setTimezone(new DateTimeZone('Europe/Vienna'))->format('d.m. H:i')],
            ['label'=>'Modus','value'=>'Analyse, keine Schreibzugriffe'],
            ['label'=>'Analysierte Räume','value'=>(string)($summary['AnalyzedRooms']??'unbekannt')],
            ['label'=>'Priorisierte Hinweise','value'=>(string)($summary['PrioritizedIssueCount']??'unbekannt')],
            ['label'=>'Archivzuordnungen prüfen','value'=>(string)($summary['ArchiveChecklistCount']??'unbekannt')],
            ['label'=>'Wochenplan','value'=>'Entwurf, nicht angewendet']
        ];
        foreach(['WithinHalfK'=>'Im Entwurfsziel ±0,5 K','AboveHalfK'=>'Über Entwurfsziel','BelowHalfK'=>'Unter Entwurfsziel',
            'UnknownOrStale'=>'Messwerte unbekannt/veraltet','BelowMinimum'=>'Unter Mindestziel'] as $key=>$label)
            if(isset($comfort[$key])&&is_numeric($comfort[$key]))$rows[]=['label'=>$label,'value'=>(string)(int)$comfort[$key]];
        $return=(string)($summary['ReturnSensorState']??'Unknown');
        $returnText=match($return){
            'Disabled','DisabledByConfig','DisabledByConfiguration','NotConfigured','Excluded','Missing'=>'Nicht für die Analyse verfügbar',
            'KnownInvalidSource','InvalidReading','WrongCircuit','ConstantValueReview'=>'Sensorzuordnung oder Messwert prüfen',
            default=>$return==='Unknown'?'Unbekannt':'Status: '.$return
        };
        $rows[]=['label'=>'Rücklauf','value'=>$returnText];
        $rows[]=['label'=>'Fußbodentemperatur','value'=>'Nicht gemessen; keine direkte Aussage möglich'];
        $ext=$a['Danfoss']['ExtendedAnalysis']??[];
        if(isset($summary['PlantFlowEpisodes'])&&is_numeric($summary['PlantFlowEpisodes']))
            $rows[]=['label'=>'Vorlauf-Episoden (Archiv)','value'=>(string)(int)$summary['PlantFlowEpisodes']];
        if(isset($summary['StationEnergyWindowKWh'])&&is_numeric($summary['StationEnergyWindowKWh']))
            $rows[]=['label'=>'Stationsenergie (Analysefenster, nicht FBH allein)',
                'value'=>number_format((float)$summary['StationEnergyWindowKWh'],1,',','.').' kWh'];
        if(isset($summary['PlantIndependentWeeks']))
            $rows[]=['label'=>'Unabhängige belegte Wochen der Heizkurvenstudie','value'=>(string)(int)$summary['PlantIndependentWeeks']];
        foreach(array_slice((array)($a['PrioritizedIssues']??[]),0,5) as $issue){
            // Only the vetted issue category and room label, no raw configuration/IDs.
            if(!is_array($issue))continue;
            $label=match($issue['Code']??''){
                'MINIMUM_REVIEW'=>'Mindestziel prüfen','LIVE_DATA_REVIEW'=>'Messwerte prüfen',
                'SCHEDULE_REVIEW','CONSTANT_PLAN_REVIEW'=>'Zeitplan prüfen','CONSTANT_SENSOR'=>'Konstanten Sensor prüfen',
                'ARCHIVE_REVIEW'=>'Archivierung prüfen','RETURN_SOURCE_REVIEW','RETURN_REVIEW'=>'Rücklauf prüfen',
                'PUMP_EXPECTED_ON_REVIEW','PUMP_CONTINUOUS'=>'Pumpenstatus prüfen',default=>null};
            if($label!==null)$rows[]=['label'=>$label,'value'=>mb_substr((string)($issue['Scope']??''),0,60)];
        }
        $answer='Die Heizungsanalyse ist nur lesend. '.(int)($summary['AnalyzedRooms']??0).' Räume wurden ausgewertet, '
            .(int)($summary['PrioritizedIssueCount']??0).' priorisierte Prüfhinweise. Die Wochenpläne sind Entwürfe.';
        if(isset($comfort['AboveHalfK'],$comfort['BelowHalfK']))
            $answer.=' '.(int)$comfort['AboveHalfK'].' Räume über und '.(int)$comfort['BelowHalfK'].' unter dem Entwurfsziel.';
        $q=self::norm($question);
        if(preg_match('/\b(?:heizkurve|heizkurvenanalyse|heizkurvenempfehlung|heizkurvenstudie)\b/',$q)){
            $study=$ext['HeatingCurveStudy']??[];
            $recommendation=match($study['State']??''){
                'ManualReviewCandidate'=>'Eine vorsichtige Optimierung der Heizkurve kann fachlich geprüft werden. Keine automatische Änderung.',
                'ObserveMixedEvidence'=>'Die belegten Zeiträume zeigen gemischte Ergebnisse. Keine pauschale Heizkurvenänderung ableitbar.',
                'CollectIndependentWeeks'=>'Die Heizungsanalyse braucht mindestens zwei getrennte, ausreichend belegte Sieben-Tage-Fenster.',
                default=>'Es liegt keine belastbare Heizkurvenempfehlung vor.'};
            $answer=$recommendation;
            $rows[]=['label'=>'Heizkurvenstudie','value'=>$recommendation];
        }elseif(preg_match('/\b(?:danfoss|vorlauf|ruecklauf)\b/',$q)){
            $d=$a['Danfoss']??[];
            $demand=$d['RoomDemand']??[];
            $answer='Die Danfoss-Auswertung ist rein beobachtend.';
            if(isset($demand['FreshRooms'],$demand['ZeroDemandRooms']))
                $answer.=' '.(int)$demand['ZeroDemandRooms'].' von '.(int)$demand['FreshRooms'].' Räumen mit frischen Daten melden keine Heizanforderung.';
            if(isset($summary['PlantFlowEpisodes'])&&is_numeric($summary['PlantFlowEpisodes']))
                $answer.=' '.(int)$summary['PlantFlowEpisodes'].' Vorlauf-Episoden im Analysefenster.';
            if(($d['FloorCircuit']['MappingConfirmed']??false)!==true)$answer.=' Heizkreiszuordnung nicht bestätigt.';
            $rows[]=['label'=>'Führungskreis und Fußbodenheizkreis','value'=>'Getrennte Auswertung; keine Rückschlüsse auf FBH-Wärmeverbrauch ohne geeignete Messung'];
        }else{
            $matched=[];
            foreach($a['Rooms']??[] as $room){
                $label=(string)($room['Room']??'');$normalized=self::norm($label);
                if($normalized!==''&&preg_match('/\b'.preg_quote($normalized,'/').'\b/',$q))$matched[]=$room;
            }
            if(count($matched)===1){
                $room=$matched[0];$answer=(string)$room['Room'].': ';
                $temp=$room['CurrentTemperature']??null;$target=$room['AutomaticWeeklyPlan']['CurrentTarget']??null;
                if(!empty($room['Fresh'])&&is_numeric($temp)){
                    $answer.='Zum Analysezeitpunkt '.number_format((float)$temp,1,',','.').' Grad.';
                    $rows[]=['label'=>'Raumtemperatur im Analysebericht','value'=>number_format((float)$temp,1,',','.').' °C'];
                }else $answer.='Keine frische Raumtemperatur im Analysebericht.';
                if(is_numeric($target)){
                    $answer.=' Entwurfsziel '.number_format((float)$target,1,',','.').' Grad.';
                    $rows[]=['label'=>'Entwurfsziel','value'=>number_format((float)$target,1,',','.').' °C'];
                }
            }
        }
        $answer.=' Die Bodentemperatur wird nicht gemessen.';
        if(in_array($return,['KnownInvalidSource','Disabled','NotConfigured','WrongCircuit'],true))$answer.=' Kein nutzbarer Fußbodenheizungs-Rücklauf.';
        return self::reply($title,$answer,$rows,'observed');
    }

    public static function answer(string $question,int $catalogId): ?array
    {
        $kind=self::kind($question);
        if($kind===null||$catalogId<=0)return null;
        if($kind==='heating')return self::heating($question);
        if($kind==='houseMode'){
            $title='Hausbetriebsart';$instances=function_exists('IPS_GetInstanceListByModuleID')?IPS_GetInstanceListByModuleID('{94A75C96-A3C9-4FC9-93F8-99A407B7E6DE}'):[];
            if(count($instances)===1)try{
                $id=@IPS_GetObjectIDByIdent('Report',$instances[0]);
                $r=$id?json_decode((string)GetValue($id),true):null;
                if(is_array($r)&&!empty($r['known'])&&in_array($r['mode']??'',['day','night'],true)&&time()-(int)($r['at']??0)<=30&&($r['at']??0)<=time()+5){
                    $label=$r['mode']==='night'?'Nacht':'Tag';
                    return self::reply($title,'Die Hausbetriebsart ist '.$label.'.',[['label'=>'Hausbetriebsart','value'=>$label]]);
                }
            }catch(Throwable $e){}
            return self::reply($title,'Die zentrale Tag-Nacht-Rückmeldung ist nicht eindeutig oder nicht aktuell.',[],'partial');
        }
        $summary=[];
        if(function_exists('IHD_GetVoiceSummary')&&function_exists('IPS_GetInstanceListByModuleID')){
            $matches=[];
            foreach(IPS_GetInstanceListByModuleID('{42B3C9C9-59A7-4DBB-A412-301C06A09CC2}') as $id){
                try{
                    $s=json_decode(IHD_GetVoiceSummary($id,$catalogId),true);
                    if(is_array($s)&&isset($s['at'],$s['findings'])&&$s['at']<=time()+60&&time()-$s['at']<=180)$matches[]=$s;
                }catch(Throwable $e){continue;}
            }
            if(count($matches)===1)$summary=$matches[0];
        }
        if($kind==='timers'){
            $title='Timerüberwachung';$r=$summary['timerMonitoring']??[];
            if(!in_array($r['state']??'',['observed','partial'],true)||empty($r['at'])||time()-(int)$r['at']>15*60)
                return self::reply($title,'Es liegt keine aktuelle, freigegebene Timerdiagnose vor.',[],'partial');
            $c=$r['counts']??[];
            $answer=(int)($r['sampled']??0).' Timer wurden beobachtet. '.(int)($c['issues']??0).' aktuelle Prüfhinweise und '
                .(int)($c['logErrors']??0).' erfasste TimerPool-Meldungen in der begrenzten Historie. Keine Timer werden verändert.';
            if(empty($r['complete']))$answer.=' Die Stichprobe ist unvollständig.';
            if(($r['logState']??'')!=='bounded_local_log')$answer.=' Das lokale Fehlerprotokoll ist nicht verfügbar.';
            $rows=[];
            foreach(['active'=>'Aktive Timer','inactive'=>'Inaktive Timer','fast'=>'Intervall bis 10 Sekunden','issues'=>'Aktuelle Prüfhinweise','logErrors'=>'Erfasste TimerPool-Meldungen','removedActive'=>'Aktive Abgänge','replaced'=>'ID-Wechsel'] as $k=>$label)
                $rows[]=['label'=>$label,'value'=>(string)(int)($c[$k]??0)];
            return self::reply($title,$answer,$rows,empty($r['complete'])||($r['logState']??'')!=='bounded_local_log'?'partial':'observed');
        }
        $title=$kind==='lighting'?'Lichtautomatik':'Lichtdiagnose';
        if(!$summary)return self::reply($title,'Es liegt keine aktuelle, freigegebene Lichtdiagnose vor.',[],'partial');
        // If a room is explicitly named, use only that report's room entries.
        $q=self::norm($question);$rooms=[];
        foreach($summary['rooms']??[] as $room){
            $name=self::norm((string)($room['name']??''));
            if($name!==''&&(preg_match('/\b'.preg_quote($name,'/').'\b/',$q)||
                (str_contains($name,' ')&&preg_match('/\b'.preg_quote(str_replace(' ','',$name),'/').'\b/',$q))))$rooms[$name]=$room;
        }
        // Prefer a fully named room over the shorter name contained in it.
        if(count($rooms)>1) foreach(array_keys($rooms) as $short) foreach(array_keys($rooms) as $long)
            if($long!==$short&&preg_match('/\b'.preg_quote($short,'/').'\b/',$long)) {unset($rooms[$short]);break;}
        if(count($rooms)>1)return self::reply($title,'Welchen Raum meinst du?',[],'partial');
        $room=$rooms!==[]?reset($rooms):null;
        $scope=$room??$summary;
        $name=$room?(string)$room['name'].': ':'';
        $rows=[];
        $smart=$scope['smartStatus']??[];
        $smartText='';
        if($smart){
            $smartText=' Hue/WLED: '.(int)($smart['on']??0).' bestätigte Lichtgruppen ein, '.(int)($smart['off']??0).' aus, '.(int)($smart['unknown']??0).' unklar, '.(int)($smart['cached']??0).' nur aus lokalem Cache.';
            foreach(['on'=>'Hue/WLED EIN','off'=>'Hue/WLED AUS','unknown'=>'Hue/WLED unbekannt','cached'=>'WLED nur Cache'] as $k=>$label)
                $rows[]=['label'=>$label,'value'=>(string)(int)($smart[$k]??0)];
        }
        if($kind==='lighting'){
            $lighting=$scope['lighting']??null;
            if(!is_array($lighting)||($room&&$lighting===[]))
                return self::reply($title,'Es liegt keine aktuelle Lichtautomatik-Analyse für diesen Bereich vor.',[],'partial');
            $answer=$name.'Die Lichtautomatik ist im Analysemodus. '.(int)($lighting['would_on']??0).' Einschaltvorschläge, '
                .(int)($lighting['disabled']??0).' noch nicht konfiguriert. Sie schaltet nichts.';
            foreach(['would_on'=>'Einschaltvorschläge','blocked'=>'Gesperrt','keep'=>'Beibehalten','observe'=>'Beobachten',
                'unknown'=>'Unklar','disabled'=>'Nicht konfiguriert','linked'=>'Verknüpft'] as $key=>$label)
                $rows[]=['label'=>$label,'value'=>(string)(int)($lighting[$key]??0)];
            $ready=$scope['lightingReadiness']??null;
            if(is_array($ready)){
                $answer.=' '.(int)($ready['day']??0).' Lichtregeln sind tagsüber und '.(int)($ready['night']??0).' nachts für die Analyse freigegeben.';
                foreach(['day'=>'Tag freigegeben','night'=>'Nacht freigegeben','motionMissing'=>'Bewegungssensor fehlt','rotationActivation'=>'Szenenwechsel je Bewegung','sceneRules'=>'Szenen oder Farbpaletten'] as $key=>$label)
                    $rows[]=['label'=>$label,'value'=>(string)(int)($ready[$key]??0)];
            }
            return self::reply($title,$answer.$smartText,$rows);
        }
        $answer=$name.'Die Lichtdiagnose meldet '.(int)$scope['findings'].' Prüfhinweise bei '.(int)$scope['count'].' Katalogeinträgen. Das ist kein Nachweis eines Defekts.';
        $knxState=$summary['coverage']['knxObservation']??null;
        $partial=($summary['coverage']['knx']??'')!=='filtered'||!empty($summary['coverage']['knxGap'])
            ||($knxState!==null&&$knxState!=='recent_sample')
            ||in_array($summary['coverage']['variableObservation']??'',['registrations_missing','metadata_ahead_of_observations','callback_without_journal'],true);
        if($knxState==='logger_max_lines_reached')$answer.=' Der KNX Traffic Logger hat sein Zeilenlimit erreicht. Die KNX-Aufzeichnung ist unterbrochen.';
        elseif($partial)$answer.=' Die Beobachtung ist unvollständig.';
        foreach(['status_missing'=>'Rückmeldung fehlt','variable_unavailable'=>'Variable nicht verfügbar','status_never_updated'=>'Rückmeldung nie aktualisiert','derived_status_unknown'=>'Berechneter Status unbekannt',
            'observed_status_mismatch'=>'Abweichende Rückmeldung','no_observed_status_update'=>'Keine beobachtete Rückmeldungsänderung',
            'knx_dpt_mapping_conflict'=>'KNX-Datenpunkttyp-Konflikt','knx_emulated_status'=>'KNX-Status prüfen','hue_power_invalid'=>'Hue-Stromversorgung prüfen','hue_offline_powered'=>'Hue offline bei KNX EIN',
            'hue_power_legacy_mapping'=>'Hue-Katalogzuordnung prüfen','online_false'=>'Offline gemeldet'] as $key=>$label)
            if(!empty($scope['codes'][$key]))$rows[]=['label'=>$label,'value'=>(string)(int)$scope['codes'][$key]];
        if(isset($summary['registration']['active'],$summary['registration']['expected']))
            $rows[]=['label'=>'Registrierte Beobachtungsvariablen','value'=>(int)$summary['registration']['active'].' / '.(int)$summary['registration']['expected']];
        if(isset($summary['knxFilter']['accepted'],$summary['knxFilter']['read']))
            $rows[]=['label'=>'KNX-Filter: übernommen / gelesen','value'=>(int)$summary['knxFilter']['accepted'].' / '.(int)$summary['knxFilter']['read']];
        if(!empty($scope['huePower'])) {
            $h=$scope['huePower'];
            if(!empty($h['power_off'])) $answer.=' '.(int)$h['power_off'].' Hue-Lampen sind über KNX stromlos; das ist normal.';
            if(!empty($h['offline_powered'])) $answer.=' '.(int)$h['offline_powered'].' Hue-Lampen melden offline bei eingeschalteter Versorgung.';
            if(!empty($h['unknown_online'])) $answer.=' Bei '.(int)$h['unknown_online'].' Hue-Lampen ist die Erreichbarkeit nicht nachgewiesen.';
            foreach(['power_off'=>'KNX stromlos (normal)','starting'=>'Hue startet','online'=>'Hue erreichbar','offline_powered'=>'Hue offline bei KNX EIN',
                'unknown_online'=>'Hue-Erreichbarkeit unbekannt','supply_unknown'=>'Versorgung unbekannt','invalid'=>'Hue-Zuordnung prüfen'] as $key=>$label)
                if(!empty($h[$key])) $rows[]=['label'=>$label,'value'=>(string)(int)$h[$key]];
        }
        $q=$scope['statusQuality']??[];
        if(!empty($q['command_estimate'])) $answer.=' Bei '.(int)$q['command_estimate'].' Lichtgruppen ist nur der letzte Schaltwert bekannt, keine Aktorbestätigung.';
        if(!empty($q['value_estimate'])) $rows[]=['label'=>'Aus lokalem Dimmwert berechnet','value'=>(string)(int)$q['value_estimate']];
        if(!empty($q['derived_feedback'])) $rows[]=['label'=>'Aus Rückmeldungen berechnet','value'=>(string)(int)$q['derived_feedback']];
        if(!empty($q['command_estimate'])) $rows[]=['label'=>'Schaltwert (unbestätigt)','value'=>(string)(int)$q['command_estimate']];
        foreach(array_slice((array)($scope['statusDetails']??[]),0,8) as $detail) {
            $quality=$detail['quality']??'unknown';
            $value=($detail['value']??null)===true?'EIN':(($detail['value']??null)===false?'AUS':'Unbekannt');
            if(!empty($detail['partial']))$value='Teilweise EIN';
            if($quality==='value_estimate') $value.=' (aus Dimmwert, keine unabhängige Rückmeldung)';
            if($quality==='command_estimate') $value.=' (letzter Schaltwert, unbestätigt)';
            $rows[]=['label'=>(string)($detail['title']??'Licht'),'value'=>$value];
            if($room&&$quality==='command_estimate') $answer.=' '.(string)($detail['title']??'Licht').': letzter Schaltwert '.(($detail['value']??null)===true?'ein':'aus').', tatsächlicher Zustand unbekannt.';
        }
        $rows[]=['label'=>'Modus','value'=>'Passiv, keine Geräteaktionen'];
        return self::reply($title,$answer.$smartText,$rows,$partial?'partial':'observed');
    }
}

