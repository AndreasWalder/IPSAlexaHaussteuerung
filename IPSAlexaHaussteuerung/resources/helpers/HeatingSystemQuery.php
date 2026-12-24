<?php
declare(strict_types=1);

final class IAHHeatingSystemQuery
{
    public const PROVIDER = 'ObjectTreeHeating';
    public const KEY = 'heating_system';
    public const TITLES = [
        'anlage' => 'Heizungsanlage',
        'fernwaerme' => 'Fernwärme',
        'warmwasser' => 'Warmwasser',
        'solarheizung' => 'Solarheizung',
        'hausheizung' => 'Hausheizung',
        'dachrinnenheizung' => 'Dachrinnenheizung',
        'kachelofen' => 'Kachelofen',
    ];
    private const OVERVIEW = [
        'fern_status', 'fern_heute', 'haus_vorlauf', 'haus_pumpe',
        'warm_temp', 'solar_leistung', 'dach_ost_status', 'dach_west_status', 'dach_rinne_status', 'dach_rohr_status',
    ];

    private static function normalize(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/u', ' ', strtr(mb_strtolower($text, 'UTF-8'), [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        ])) ?? '');
    }

    public static function topic(string $text): ?string
    {
        if (self::stoveTopic($text)) return 'kachelofen';
        $q = self::normalize($text);
        if (!preg_match('/^(?:und )?(?:wie|wieviel|welche\w*|was|wo|wann|seit wann|warum|ist|sind|hat|'
            . 'laufen?|laeuft|status|details|uebersicht|zeige?|sage? mir|gibt es|zaehle|alle (?:werte|details))\b/', $q)
            && !preg_match('/^(?:heizung(?:sanlage)?|fernwaerme|warmwasser|solarheizung|hausheizung|'
                . 'dachrinnenheizung) (?:status|details|uebersicht)$/D', $q)) {
            return null;
        }
        // Dach-Rohrheizung muss ausdrücklich vom Bewässerungs-Heizband unterschieden werden.
        if (preg_match('/\b(?:bewaesser\w*|gartenpumpe|pumpenschacht|photovoltaik\w*|pv(?: anlage)?|pvanlage)\b/', $q)) {
            return null;
        }
        return match (true) {
            preg_match('/\b(?:dach ?rinnen? ?heizung|dach ?flaechen ?heizung|dach ?heizung|rohr ?begleit ?heizung (?:am|auf dem|vom) dach)\b/', $q) === 1 => 'dachrinnenheizung',
            preg_match('/\b(?:solar ?thermie|solar ?heizung|solar ?waerme|solar ?kreis\w*|solar ?pumpen?|solar ?ventil\w*|solar ?kollektor\w*|kollektor\w*)\b/', $q) === 1 => 'solarheizung',
            preg_match('/\b(?:warm ?wasser\w*|boiler\w*|speicher (?:oben|mitte|unten)|desinfektion)\b/', $q) === 1 => 'warmwasser',
            preg_match('/\b(?:fern ?waerme\w*|danfoss|fuehrungsregelkreis|fuehrungsvorlauf|sollwertuebermittlung|stb|sicherheitstemperaturbegrenzer|mischer)\b/', $q) === 1 => 'fernwaerme',
            preg_match('/\b(?:haus ?heizung|fussboden ?heizung|fussboden ?ventil\w*|fussboden ?pumpe\w*|fussboden ?vorlauf|heizkreis\w*|heizkoerper ?stellgroesse)\b/', $q) === 1 => 'hausheizung',
            preg_match('/\b(?:heizungs ?anlage|heizung|heizungswerte)\b/', $q) === 1
                && !preg_match('/\b(?:im|in|auf der|in der) [a-z]/', $q) => 'anlage',
            default => null,
        };
    }

    /** The user's plain "Ofen" means the AFD for status questions, never Backofen/HomeConnect. */
    public static function stoveTopic(string $text): bool
    {
        $q=self::normalize($text);
        if (preg_match('/\b(?:back ?ofen\w*|dampfgar\w*|mikrowelle|pizzaofen|backen|kochfeld)\b/',$q)) return false;
        $explicit=preg_match('/\b(?:kachel ?ofen\w*|hafnertec|afd|kamin ?ofen\w*|feuerraum)\b/',$q)===1;
        if (!$explicit&&!preg_match('/\bofen(?:s|status)?\b/',$q)) return false;
        if ($explicit&&preg_match('/^(?:schalt|schalte|starte|stoppe|heize|zuende|oeffne|schliesse|setze|stell|stelle)\b/',$q)) return true;
        return preg_match('/^(?:und )?(?:wie\w*|was|wann|seit wann|warum|ist|sind|hat|zeigt?|zeige|sage?|status|details|uebersicht|laeuft|brennt|glueht|welche\w*|gibt es|kannst du|pruefe|kontrolliere)\b/',$q)===1
            || preg_match('/^(?:mein(?:en|em|er)? )?(?:kachel ?ofen|ofen|hafnertec|afd)(?: (?:status|daten|details|uebersicht|temperatur|verlauf))?$/D',$q)===1;
    }

    private static function stoveStatus(): ?array
    {
        try {
            if (!function_exists('IPS_GetInstanceListByModuleID')||!function_exists('IPS_GetChildrenIDs')) return null;
            $instances=IPS_GetInstanceListByModuleID('{D3C9DDB1-3DC9-4517-A478-1049E405B4BB}');
            if (count($instances)!==1) return null;
            $id=(int)$instances[0];$matches=[];
            foreach (IPS_GetChildrenIDs($id) as $child) {
                if (!IPS_VariableExists($child)) continue;
                $o=IPS_GetObject($child);$v=IPS_GetVariable($child);
                if (($o['ParentID']??0)===$id&&($o['ObjectIdent']??'')==='AFDStatus'&&($v['VariableType']??-1)===3) $matches[]=$child;
            }
            if (count($matches)!==1) return null;
            $raw=GetValue($matches[0]);
            if (!is_string($raw)||strlen($raw)>512*1024) return null;
            $s=json_decode($raw,true);
            if (!is_array($s)||($s['Schema']??null)!==1||($s['WriteEnabled']??true)!==false) return null;
            $now=time();$at=$s['At']??null;$received=$s['ReceivedAt']??null;$sample=$s['SampleAt']??null;$poll=$s['Meta']['pollIntervalSeconds']??null;
            $fresh=($s['Valid']??false)===true&&is_int($at)&&$at<=$now&&$now-$at<=90
                &&is_int($received)&&$received<=$now&&$now-$received<=90&&is_int($sample)&&$sample<=$now
                &&is_int($poll)&&$poll>=60&&$poll<=3600&&$now-$sample<=$poll+90;
            $s['Valid']=$fresh;return $s;
        } catch(Throwable $ignored) {return null;}
    }

    public static function stoveQuery(array $catalog,string $text): array
    {
        $result=['handled'=>true,'localHouseQuery'=>true,'answerSource'=>'heating_kachelofen','displayTitle'=>'Kachelofen · Hafnertec AFD',
            'displayIcon'=>'heizung','displayRows'=>[],'contextEligible'=>false];
        $q=self::normalize($text);
        if (preg_match('/^(?:schalt|schalte|starte|stoppe|heize|zuende|oeffne|schliesse|setze|stell|stelle)\b/',$q))
            return $result+['answer'=>'Den Kachelofen kann ich ausschließlich auslesen, nicht steuern.'];
        $source=$catalog['dataSources'][self::KEY]??null;
        if (!is_array($source)||($source['provider']??'')!==self::PROVIDER||($source['domain']??'')!=='heizung'||($source['kiEnabled']??false)!==true)
            return $result+['answer'=>'Die Heizungsanlage ist im RoomsCatalog noch nicht für lesende Abfragen freigegeben.'];
        $s=self::stoveStatus();
        if ($s===null) return $result+['answer'=>'Die Kachelofenanalyse in IPSAdaptiveHeating ist noch nicht verfügbar oder nicht eindeutig zugeordnet.'];
        $current=$s['Valid']===true;$m=$s['Measurements']??[];$h=$s['History']??[];
        $archive=$s['ArchiveHistory']??[];
        if(!is_array($archive)||($archive['WriteEnabled']??true)!==false||!is_int($archive['End']??null)||$archive['End']>time())$archive=[];
        $lastStart=max((int)($h['LastIgnition']??0),(int)($archive['LastIgnition']??0));
        $lastEnd=max((int)($h['LastEnd']??0),(int)($archive['LastEnd']??0));
        $date=static fn($ts)=>is_int($ts)&&$ts>0?date('d.m.Y H:i',$ts):'Noch nicht beobachtet';
        $num=static fn($v,$unit='',$digits=1)=>is_numeric($v)&&is_finite((float)$v)?trim(number_format((float)$v,$digits,',','.').' '.$unit):'Nicht verfügbar';
        $safe=static fn($v)=>is_string($v)?mb_substr(trim(strip_tags($v)),0,100,'UTF-8'):'Nicht verfügbar';
        $rows=[];$add=static function(string $key,string $label,string $value)use(&$rows):void{$rows[$key]=['label'=>$label,'value'=>$value];};
        $temp=$current?$num($m['fireRoomTemperature']??null,'°C'):'Nicht aktuell';
        $phase=$current?$safe($m['burnOffState']??null):'Nicht aktuell';
        $add('quality','Datenstatus',$current?'Aktuell':'Nicht aktuell');
        $add('temperature','Feuerraum',$temp);
        $add('phase','Abbrandphase',$phase);
        $add('start','Letztes beobachtetes Einheizen',$date($lastStart));
        $add('end','Letztes beobachtetes Abbrandende',$date($lastEnd));
        $add('today','Heute beobachtete Heizstarts',isset($h['ObservedIgnitionsToday'])&&date('Y-m-d',(int)($s['At']??0))===date('Y-m-d')?(string)$h['ObservedIgnitionsToday']:'Nicht verfügbar');
        foreach (['Day'=>'Heute','Week'=>'Diese Kalenderwoche','Month'=>'Dieser Monat'] as $period=>$label){
            $p=$archive[$period]??[];
            if(!is_int($p['Start']??null)||!is_int($p['End']??null)||$p['End']!==$archive['End'])continue;
            $expected=match($period){'Day'=>strtotime('today'),'Week'=>strtotime('monday this week midnight'),'Month'=>strtotime('first day of this month midnight')};
            if($p['Start']!==$expected)continue;
            $value=isset($p['ObservedStarts'])?(string)$p['ObservedStarts']:'Nicht verfügbar';
            $add('archive_'.$period,$label.' beobachtete Archivstarts',$value.' · '.$num($p['CoveragePercent']??null,'%',1).' Abdeckung bis '.$date($p['End']));
        }
        if(isset($archive['PartialObservationCount']))$add('partial','Teilbeobachtungen ohne gesicherten Start',(string)$archive['PartialObservationCount'].' · keine zusätzlichen Heizstarts · Archiv bis '.$date($archive['End']));
        if(isset($archive['LatestActiveObservation']['FirstObservedAt']))$add('partial_latest','Letzte aktive Archivbeobachtung',$date($archive['LatestActiveObservation']['FirstObservedAt']).' · kein genauer Zündzeitpunkt');
        $episode=$h['Active']??$h['LastEpisode']??[];
        $add('active_duration','Aktuell beobachtete Abbranddauer',$current&&isset($h['Active']['StartAt'],$s['SampleAt'])?$num(max(0,$s['SampleAt']-$h['Active']['StartAt'])/60,'Min.',0):'Nicht verfügbar');
        $add('duration','Letzter vollständig beobachteter Abbrand',isset($h['LastEpisode']['DurationSeconds'])&&empty($h['LastEpisode']['Interrupted'])?$num($h['LastEpisode']['DurationSeconds']/60,'Min.',0):'Noch nicht verfügbar');
        $add('episode_peak','Beobachtete Spitzentemperatur',$num($episode['PeakC']??null,'°C'));
        $add('since','Beobachtung seit',$date($h['ObservedSince']??null));
        if ($current) {
            foreach (['operationCycles'=>['Betriebszyklen','',0],'maxFireRoomTemperature'=>['Max. Feuerraum laut AFD','°C',1],
                'maxBoardTemperature'=>['Max. Platine laut AFD','°C',1],'batteryPackVoltage'=>['Gesamtspannung','V',3],
                'batteryVoltageApp'=>['Spannung nach App-Skalierung','V',3],'burnOffStateRaw'=>['Statuscode','',0],
                'softwareRevision'=>['Softwareversion','',0],'hardwareRevision'=>['Platinenversion','',0],
                'statusFlags'=>['Statusflags','',0],'externalRelayFlags'=>['Relais-Rohwert','',0]] as $key=>[$label,$unit,$digits])
                $add($key,$label,$num($m[$key]??null,$unit,$digits));
            $add('critical','Batteriewarnflag',isset($m['batteryCritical'])?($m['batteryCritical']?'Aktiv':'Nicht aktiv'):'Nicht verfügbar');
            $add('fault','Reglerdiagnose',($m['burnOffStateRaw']??null)===127?'Thermoelementfehler laut AFD':'Kein Thermoelementfehlerstatus; übrige Rohflags nicht vollständig entschlüsselt');
            $add('age','Messwertalter',$num(time()-$s['SampleAt'],'s',0));
        }
        foreach ((array)($s['Rooms']??[]) as $room=>$r) {
            if (!in_array($room,['EG Gang','EG Wohnzimmer','EG Küche','EG Wintergarten'],true)) continue;
            $delta=$current?($h['Active']['RoomDelta'][$room]['DeltaK']??null):null;
            $value=$num($r['Temperature']??null,'°C');
            if (!$current||!isset($r['Updated'])||time()-$r['Updated']>1800) $value='Nicht aktuell';
            elseif ($delta!==null) $value.=' · Δ '.$num($delta,'K');
            $add('room_'.$room,$room,$value);
        }
        $select=match(true) {
            preg_match('/\b(?:alle|details|uebersicht|zeige|status)\b/',$q)===1&&!preg_match('/statuscode|batterie|spannung|temperatur|relai|software|maximal|platine/',$q) => [],
            preg_match('/spar|verbrauch|leistung|kilowatt|\bkwh\b/',$q)===1=>['unmeasured'],
            preg_match('/wann|seit wann|zuletzt|letztes/',$q)===1&&preg_match('/ende|beendet|ausgebrannt/',$q)===1=>['end'],
            preg_match('/teilabbrand|teilbeobacht|fragment|unvollstaendig/',$q)===1=>['partial','partial_latest'],
            preg_match('/wie oft|wie viele.*(?:heiz|abbrand)|woche|monat|heute.*(?:heiz|abbrand)/',$q)===1=>preg_match('/woche/',$q)?['archive_Week']:(preg_match('/monat/',$q)?['archive_Month']:(isset($rows['archive_Day'])?['archive_Day','today']:['today','since'])),
            preg_match('/wann|zuletzt|letztes|angeheizt|eingeheizt/',$q)===1=>['start','since'],
            preg_match('/dauer|wie lange/',$q)===1=>['active_duration','duration'],
            preg_match('/betrieb.*zykl|zyklen/',$q)===1=>['operationCycles'],
            preg_match('/platine|board/',$q)===1&&preg_match('/temperatur|warm|heiss|max/',$q)===1=>['maxBoardTemperature'],
            preg_match('/maximal|hoechst|rekord/',$q)===1=>['maxFireRoomTemperature'],
            preg_match('/spitze|spitzen/',$q)===1=>['episode_peak'],
            preg_match('/batterie|spannung|versorgung/',$q)===1=>['batteryPackVoltage','batteryVoltageApp','critical'],
            preg_match('/software|firmware|version/',$q)===1=>['softwareRevision','hardwareRevision'],
            preg_match('/statuscode|flags|relai|fehler|stoerung|alarm/',$q)===1=>['fault','burnOffStateRaw','statusFlags','externalRelayFlags','critical'],
            preg_match('/raeume|raum|wohnzimmer|wintergarten|kueche|gang|auswirk|erwaerm/',$q)===1=>(array_values(array_filter(array_keys($rows),static fn($k)=>str_starts_with($k,'room_')))?:['room_missing']),
            preg_match('/temperatur|wie warm|wie heiss|grad/',$q)===1=>['temperature'],
            default=>[]
        };
        if ($select===['unmeasured']) return $result+['answer'=>'Die AFD misst keine Heizleistung oder eingesparte Fernwärme. Raumtemperaturen und Abbrandphasen werden beobachtet, eine belastbare Einsparung ist noch nicht berechnet.'];
        $items=$select?array_intersect_key($rows,array_flip($select)):$rows;
        $result['displayRows']=array_values($items);
        if (!$select) {
            $answer=$current?'Der Kachelofen meldet '.$phase.'. Im Feuerraum werden '.$temp.' gemessen.':'Die aktuellen Kachelofendaten sind nicht verfügbar.';
            if ($current&&($m['burnOffStateRaw']??null)===127) $answer.=' Der AFD-Regler meldet einen Thermoelementfehler.';
            if ($current&&($m['batteryCritical']??false)===true) $answer.=' Das Batteriewarnflag ist gesetzt.';
            return $result+['answer'=>$answer.' Die Übersicht zeigt weitere Daten.'];
        }
        if (!$items) return $result+['answer'=>'Für diese Ofenfrage ist kein aktueller bzw. vollständig beobachteter Wert verfügbar.'];
        $spoken=[];foreach ($items as $r) $spoken[]=$r['label'].': '.$r['value'];
        $answer=implode('. ',array_slice($spoken,0,4)).'.';
        if (!$current) $answer='Die Live-Daten sind nicht aktuell. '.$answer;
        if (in_array('start',$select,true)||in_array('today',$select,true)) $answer.=' Gezählt werden beobachtete AFD-Phasenwechsel, keine vollständigen historischen Heizvorgänge.';
        return $result+['answer'=>$answer];
    }

    /** Same single verified adaptive module as AFD; no new catalog entries, no external writes. */
    private static function controlStatus(): ?array
    {
        try {
            $instances=IPS_GetInstanceListByModuleID('{D3C9DDB1-3DC9-4517-A478-1049E405B4BB}');
            if(count($instances)!==1)return null;
            $id=(int)$instances[0];$matches=[];
            foreach(IPS_GetChildrenIDs($id) as $child){
                if(!IPS_VariableExists($child))continue;
                $o=IPS_GetObject($child);$v=IPS_GetVariable($child);
                if(($o['ParentID']??0)===$id&&($o['ObjectIdent']??'')==='PlantSchemaData'&&($v['VariableType']??-1)===3)$matches[]=$child;
            }
            if(count($matches)!==1)return null;
            $raw=GetValue($matches[0]);if(!is_string($raw)||strlen($raw)>512*1024)return null;
            $state=json_decode($raw,true);
            $at=strtotime($state['At']??'')?:0;
            return is_array($state)&&($state['WriteEnabled']??true)===false&&$at>0&&$at<=time()&&time()-$at<=120?$state:null;
        }catch(Throwable $e){return null;}
    }
    private static function controlQuery(array $result,string $q):array
    {
        $state=self::controlStatus();
        if($state===null)return $result+['answer'=>'Die aktuelle Anlagenanalyse in IPSAdaptiveHeating ist nicht verfügbar.'];
        $c=$state['ControlStudy']??[];$l=$state['InstallationLive']??[];$rows=[];
        $number=static fn($v,$unit)=>is_numeric($v)&&is_finite((float)$v)?number_format((float)$v,1,',','.').' '.$unit:'Nicht verfügbar';
        $add=static function($label,$value)use(&$rows){$rows[]=['label'=>$label,'value'=>$value];};
        if(preg_match('/stb|sicherheitstemperaturbegrenzer/',$q)){
            $add('S4 Vorlauf',$number($l['S4C']??null,'°C'));
            $add('STB Aufschrift',$number($l['STBLabelC']??null,'°C'));
            $add('Auslöse-Rückmeldung','Nicht verfügbar; kein physischer Auslösenachweis');
        }elseif(str_contains($q,'mischer')){
            foreach(['m1_position'=>'M1','m2_position'=>'M2'] as $key=>$label){$sig=$state['Signals'][$key]??[];$add($label.' geschätzte Position',$number(!empty($sig['Fresh'])?($sig['Value']??null):null,'%'));}
            $add('Position','Reglerschätzung, keine mechanische Rückmeldung');
        }else{
            $add('Soll Fußbodenheizung',$number($c['FloorTargetC']??null,'°C'));$add('Soll Führungsregelkreis',$number($c['MasterTargetC']??null,'°C'));
            $v=$c['Settings']['HeatingSendTarget']['LiveValue']??null;
            $add('Sollwertübermittlung Heizkreis',$v===null?'Nicht aktuell':((float)$v===0.0?'Aus':'Ein'));
            if(($c['TargetGapObserved']??null)===true)$add('Prüfhinweis','Sollwertdifferenz beobachtet; keine bestätigte Ursache');
        }
        $result['displayRows']=$rows;$result['displayTitle']='Heizungsdiagnose';
        return $result+['answer'=>implode('. ',array_map(static fn($r)=>$r['label'].': '.$r['value'],$rows)).'. Nur lesende Diagnose.'];
    }

    public static function matchesVariable(array $metric): bool
    {
        $id = (int)($metric['id'] ?? 0);
        if ($id <= 0 || !IPS_VariableExists($id)) return false;
        $object = IPS_GetObject($id);
        $variable = IPS_GetVariable($id);
        return (int)($object['ParentID'] ?? -1) === ($metric['parent'] ?? null)
            && (string)($object['ObjectIdent'] ?? '') === ($metric['ident'] ?? null)
            && (int)($variable['VariableType'] ?? -1) === ($metric['type'] ?? null);
    }

    private static function number(float $value, int $digits = 1): string
    {
        $formatted = number_format($value, $digits, ',', '');
        return $digits > 0 ? rtrim(rtrim($formatted, '0'), ',') : $formatted;
    }

    private static function reading(array $metric): array
    {
        $missing = ['value' => 'Wert fehlt', 'valid' => false];
        try {
            if (!self::matchesVariable($metric)) return $missing;
            $id = $metric['id'];
            $raw = GetValue($id);
            if (is_bool($raw)) {
                $value = ($metric['key'] ?? '') === 'haus_pumpe_sperre'
                    ? ($raw ? 'Gesperrt' : 'Entriegelt') : ($raw ? 'An' : 'Aus');
                return ['value' => $value, 'valid' => true, 'raw' => $raw];
            }
            if ((!is_int($raw) && !is_float($raw)) || !is_finite((float)$raw)) return $missing;
            $unit = $metric['unit'];
            if ($unit === '°C' && ($raw < -60 || $raw > 180)) {
                return ['value' => 'Messwert unplausibel', 'valid' => false];
            }
            if ($unit === '%' && ($raw < 0 || $raw > 100)) {
                return ['value' => 'Messwert unplausibel', 'valid' => false];
            }
            $formatted = '';
            if ($unit === '' && function_exists('GetValueFormatted')) {
                $formatted = trim(strip_tags(html_entity_decode(GetValueFormatted($id), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                $formatted = mb_substr($formatted, 0, 90, 'UTF-8');
            }
            if ($unit === '') {
                $value = $formatted !== '' && !is_numeric($formatted) ? $formatted : 'Code ' . $raw;
            } elseif ($unit === 's') {
                $value = self::number($raw / 3600) . ' h';
            } else {
                $digits = in_array($unit, ['kWh', 'kW', '€', 'm³'], true) ? 2 : 1;
                $value = self::number((float)$raw, $digits) . ' ' . $unit;
            }
            return ['value' => $value, 'valid' => true, 'raw' => $raw];
        } catch (Throwable $e) {
            return $missing;
        }
    }

    /** A dimension-specific question selects its source before any values are read. */
    private static function selection(string $topic, string $q): array
    {
        $isStatus = preg_match('/\b(?:status|laeuft|laufen|aktiv|eingeschaltet|an|aus)\b/', $q) === 1;
        $target = match (true) {
            $topic === 'dachrinnenheizung' => match (true) {
                str_contains($q, 'rohr') => 'dach_rohr_',
                str_contains($q, 'dachflaechen') || str_contains($q, 'dach flaechen') => match (true) {
                    str_contains($q, 'ost') => 'dach_ost_',
                    str_contains($q, 'west') => 'dach_west_',
                    default => 'dach_',
                },
                str_contains($q, 'west') => 'dach_rinne_',
                default => 'dach_',
            },
            $topic === 'solarheizung' && str_contains($q, 'balkon') => 'balkon',
            $topic === 'solarheizung' && preg_match('/\b(?:ost|west|dach)\b/', $q, $part) === 1 => $part[0],
            default => '',
        };
        return match ($topic) {
            'fernwaerme' => match (true) {
                preg_match('/leistung|\bkw\b/', $q) === 1 => ['fern_leistung'],
                str_contains($q, 'gestern') => ['fern_gestern'],
                str_contains($q, 'heute') && preg_match('/verbrauch|bezug|\bkwh\b|wie viel|wieviel/', $q) => ['fern_heute'],
                preg_match('/verbrauch|energie|zaehler|bezug/', $q) === 1 => ['fern_heute', 'fern_gestern', 'fern_energie'],
                str_contains($q, 'volumen') => ['fern_volumen'],
                str_contains($q, 'vorlauf') => ['fern_vorlauf'],
                str_contains($q, 'ruecklauf') => ['fern_ruecklauf'],
                str_contains($q, 'aussen') => ['aussen', 'aussen_min', 'aussen_max'],
                preg_match('/betriebsart|modus/', $q) === 1 => ['fern_modus'],
                $isStatus => ['fern_status', 'fern_modus'],
                default => [],
            },
            'warmwasser' => match (true) {
                str_contains($q, 'desinfektion') => ['warm_des_*'],
                str_contains($q, 'oben') => ['warm_oben'],
                str_contains($q, 'mitte') => ['warm_mitte'],
                str_contains($q, 'unten') => ['warm_unten'],
                str_contains($q, 'komfort') => ['warm_komfort'],
                str_contains($q, 'absenk') => ['warm_absenkung'],
                preg_match('/betriebsart|modus/', $q) === 1 => ['warm_modus'],
                $isStatus => ['warm_status'],
                preg_match('/temperatur|wie warm|wie heiss/', $q) === 1 => ['warm_temp'],
                default => [],
            },
            'solarheizung' => match (true) {
                preg_match('/durchfluss|volumenstrom/', $q) === 1 => ['solar_durchfluss_stunde', 'solar_durchfluss'],
                str_contains($q, 'leistung') => ['solar_leistung'],
                preg_match('/euro|tagesertrag/', $q) === 1 => ['solar_euro'],
                preg_match('/energie|ertrag|\bkwh\b/', $q) === 1 => ['solar_energie'],
                preg_match('/vorlauf|ruecklauf/', $q, $direction) === 1 => [
                    'solar_' . ($target === '' ? '' : ($target === 'balkon' ? 'balkon_' : 'dach_')) . $direction[0],
                ],
                str_contains($q, 'pumpe') => match ($target) {
                    'balkon' => ['solar_balkon_pumpe'],
                    'dach', 'ost', 'west' => ['solar_dach_pumpe'],
                    default => ['solar_dach_pumpe', 'solar_balkon_pumpe'],
                },
                str_contains($q, 'ventil') => match ($target) {
                    'ost', 'west' => ['solar_' . $target . '_ventil'],
                    default => ['solar_ost_ventil', 'solar_west_ventil'],
                },
                str_contains($q, 'kollektor') => match ($target) {
                    'ost', 'west', 'balkon' => ['solar_' . $target],
                    default => ['solar_ost', 'solar_west', 'solar_balkon'],
                },
                $isStatus => ['solar_leistung', 'solar_dach_pumpe', 'solar_balkon_pumpe'],
                default => [],
            },
            'hausheizung' => match (true) {
                str_contains($q, 'ventil') => ['ventil_*'],
                str_contains($q, 'heizkoerper') => ['radiator_*'],
                str_contains($q, 'sperr') => ['haus_pumpe_sperre'],
                str_contains($q, 'pumpe') => ['haus_pumpe'],
                preg_match('/fussboden ?vorlauf/', $q) === 1 => ['haus_fussboden_vorlauf'],
                str_contains($q, 'vorlauf') => ['haus_vorlauf', 'haus_vorlauf_soll'],
                str_contains($q, 'ruecklauf') => ['haus_ruecklauf', 'haus_ruecklauf_soll'],
                str_contains($q, 'komfort') => ['haus_komfort'],
                str_contains($q, 'absenk') => ['haus_absenkung'],
                $isStatus => ['haus_pumpe', 'haus_vorlauf', 'ventil_*'],
                default => [],
            },
            'dachrinnenheizung' => match (true) {
                preg_match('/strom|\bma\b/', $q) === 1 => [$target . '*_strom'],
                preg_match('/betriebszaehler|betriebsstund|betriebszeit|laufzeit/', $q) === 1 => [$target . '*_zeit'],
                $isStatus => [$target . '*_status'],
                $target !== 'dach_' => [$target . '*'],
                default => [],
            },
            default => [],
        };
    }

    private static function matchesSelection(string $key, array $selection): bool
    {
        if ($selection === []) return true;
        foreach ($selection as $pattern) {
            if ($key === $pattern) return true;
            if (str_contains($pattern, '*')) {
                [$prefix, $suffix] = explode('*', $pattern, 2);
                if (str_starts_with($key, $prefix) && str_ends_with($key, $suffix)) return true;
            }
        }
        return false;
    }

    public static function query(array $catalog, string $text): ?array
    {
        $topic = self::topic($text);
        if ($topic === null) return null;
        if ($topic === 'kachelofen') return self::stoveQuery($catalog,$text);
        $source = $catalog['dataSources'][self::KEY] ?? null;
        $result = [
            'handled' => true, 'localHouseQuery' => true, 'answerSource' => 'heating_' . $topic,
            'displayRows' => [],
        ];
        if (!is_array($source) || ($source['provider'] ?? '') !== self::PROVIDER
            || ($source['domain'] ?? '') !== 'heizung' || ($source['kiEnabled'] ?? false) !== true) {
            return $result + ['answer' => 'Im RoomsCatalog ist noch keine lesbare Heizungsanlage veröffentlicht.'];
        }

        $q = self::normalize($text);
        if(preg_match('/fuehrungsregelkreis|fuehrungsvorlauf|sollwertuebermittlung|\bstb\b|sicherheitstemperaturbegrenzer|\bmischer\b/',$q)
            && !preg_match('/wann|zuletzt|wie oft|verlauf|historie|letzte/',$q))return self::controlQuery($result,$q);
        $historical = preg_match('/\b(?:wann|zuletzt|wie oft|seit wann|verlauf|historie|letzte\w*)\b/', $q) === 1;
        $allDetails = preg_match('/\b(?:alle (?:werte|details|messwerte)|detailansicht|details)\b/', $q) === 1;
        $openValves = $topic === 'hausheizung' && preg_match('/\b(?:fussboden ?)?ventil\w*\b/', $q) === 1
            && preg_match('/offen|geoeffnet/', $q) === 1;
        if ($historical && !str_contains($q, 'desinfektion')) {
            return $result + ['answer' => 'Für diese Heizungsfrage ist noch keine Archiv-Auswertung eingerichtet.'];
        }
        if (preg_match('/\b(?:stoerung\w*|fehlercode\w*|alarm\w*|kosten|heizzeit\w*|wochenplan|warum)\b/', $q)
            && !($topic === 'solarheizung' && str_contains($q, 'tagesertrag'))) {
            return $result + ['answer' => 'Diese Heizungsfrage ist noch keinem eindeutig zugeordneten Wert hinterlegt.'];
        }

        $selection = $allDetails ? [] : self::selection($topic, $q);
        if ($selection === ['fern_leistung']) {
            return $result + ['answer' => 'Für die momentane Fernwärmeleistung ist noch kein Messwert in Kilowatt zugeordnet.'];
        }
        if ($topic === 'solarheizung' && preg_match('/\b(?:heute|gestern|wochen|monat)\b/', $q)
            && preg_match('/waerme|energie|ertrag|\bkwh\b/', $q)
            && !in_array($selection, [['solar_euro'], ['solar_leistung']], true)
            && !$allDetails) {
            return $result + ['answer' => 'Für die Solarwärme ist der Bezugszeitraum des Kilowattstundenwerts noch ungeklärt.'];
        }
        if ($topic === 'anlage' && !$allDetails) $selection = self::OVERVIEW;
        $rows = [];
        $spoken = [];
        $ventils = [];
        $readableValveCount = 0;
        foreach ((array)($source['metrics'] ?? []) as $key => $metric) {
            if (!is_array($metric) || !isset(self::TITLES[$metric['group'] ?? ''])
                || ($metric['enabled'] ?? false) !== true) continue;
            if ($topic !== 'anlage' && $topic !== $metric['group']) continue;
            if (!self::matchesSelection($key, $selection)) continue;
            $reading = self::reading($metric + ['key' => $key]);
            if (str_starts_with($key, 'ventil_') && $reading['valid']) {
                $readableValveCount++;
                if ($reading['raw'] > 0) $ventils[] = $metric['label'];
            }
            if ($openValves && (!$reading['valid'] || $reading['raw'] <= 0)) continue;
            $label = $metric['label'];
            $rows[$key] = ['label' => $label, 'value' => $reading['value']];
            if ($reading['valid']) $spoken[$key] = $label . ' ' . $reading['value'];
        }
        if ($topic === 'anlage' && !$allDetails) {
            $rows = array_replace(array_intersect_key(array_fill_keys(self::OVERVIEW, null), $rows), $rows);
        }
        if ($topic==='anlage'&&($stove=self::stoveStatus())!==null) {
            $current=$stove['Valid']===true;
            $m=$stove['Measurements']??[];
            $label=$current&&is_numeric($m['fireRoomTemperature']??null)?self::number((float)$m['fireRoomTemperature']).' °C · '.(string)($m['burnOffState']??'Unbekannt'):'Nicht aktuell';
            $rows['afd']=['label'=>'Kachelofen','value'=>$label];
            if ($current) $spoken['afd']='Kachelofen '.$label;
        }
        $result['displayRows'] = array_values($rows);
        if ($openValves) {
            $count = count($ventils);
            $result['answer'] = $readableValveCount === 0 ? 'Die Stellgrößen der Fußbodenventile sind nicht verfügbar.'
                : ($count === 0 ? 'Alle lesbaren Fußbodenventile haben eine Stellgröße von null Prozent.'
                    : $count . ' Fußbodenventile werden angesteuert. ' . implode(', ', array_slice(
                        array_map(static fn(string $label): string => str_replace('Fußbodenventil ', '', $label), $ventils), 0, 4)) . '.');
            return $result;
        }
        $validCount = count($spoken);
        if ($rows === []) {
            return $result + ['answer' => 'Für diese Frage ist noch kein passender Heizungswert zugeordnet.'];
        }
        if ($validCount === 0) {
            $message = count($rows) === 1 ? reset($rows)['value'] : 'Die angefragten Messwerte sind nicht verfügbar';
            return $result + ['answer' => $message . '.'];
        }
        $summary = [];
        if ($topic === 'anlage') {
            foreach (['fern_status', 'warm_temp', 'haus_vorlauf', 'solar_leistung','afd'] as $key) {
                if (isset($spoken[$key])) $summary[] = $spoken[$key];
            }
        }
        if ($summary === []) $summary = array_slice(array_values($spoken), 0, 4);
        $answer = implode('. ', $summary) . '.';
        if ($validCount > count($summary) && ($allDetails || $topic !== 'anlage')) {
            $answer .= ' Die weiteren Werte stehen in der Übersicht.';
        }
        return $result + ['answer' => $answer];
    }
}
