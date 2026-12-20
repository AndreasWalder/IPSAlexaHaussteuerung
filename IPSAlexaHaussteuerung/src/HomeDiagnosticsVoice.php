<?php
declare(strict_types=1);

final class IAHHomeDiagnosticsVoice
{
    /** Narrow, explicitly read-only voice routes. Never intercept switching commands. */
    public static function kind(string $question): ?string
    {
        $q=trim(str_replace(['ä','ö','ü','ß'],['ae','oe','ue','ss'],mb_strtolower($question,'UTF-8'))," \t\n\r?!."); 
        $q=preg_replace('/^(frage|frage die haussteuerung) /','',$q);
        if (preg_match('/^(?:gibt es (?:aktuell )?(?:probleme|fehler) (?:mit der |bei der )?(?:lichtsteuerung|beleuchtung)|wie ist der status der lichtdiagnose|wie sieht die lichtdiagnose aus|was meldet die lichtdiagnose|wie viele pruefhinweise gibt es beim licht)$/D',$q)) return 'diagnostics';
        if (preg_match('/^(?:wie funktioniert die lichtautomatik momentan|wie ist der status der lichtautomatik|was wuerde die lichtautomatik (?:jetzt )?machen|was meldet die lichtautomatik)$/D',$q)) return 'lighting';
        return null;
    }

    public static function answer(string $question,int $catalogId): ?array
    {
        $kind=self::kind($question);
        if ($kind===null||$catalogId<=0) return null;
        $summary=[];
        if (function_exists('IHD_GetVoiceSummary')&&function_exists('IPS_GetInstanceListByModuleID')) {
            $matches=[];
            foreach (IPS_GetInstanceListByModuleID('{42B3C9C9-59A7-4DBB-A412-301C06A09CC2}') as $id) {
                try {
                    $s=json_decode(IHD_GetVoiceSummary($id,$catalogId),true);
                    if (is_array($s)&&isset($s['at'],$s['findings'])) $matches[]=$s;
                } catch(Throwable $e) {continue;}
            }
            if(count($matches)===1) $summary=$matches[0];
        }
        $title=$kind==='lighting'?'Lichtautomatik':'Lichtdiagnose';
        $coverage=$summary['coverage']??[];
        $knxState=$coverage['knxObservation']??null;
        $knxPartial=($coverage['knx']??'')!=='filtered'||!empty($coverage['knxGap'])||($knxState!==null&&$knxState!=='recent_sample');
        if (!$summary) $answer='Es liegt keine aktuelle, freigegebene Lichtdiagnose vor.';
        elseif ($kind==='lighting') {
            $lighting=$summary['lighting']??null;
            $answer=is_array($lighting)?'Die Lichtautomatik ist im Analysemodus. '.(int)($lighting['would_on']??0).' Einschaltvorschlaege, '.(int)($lighting['disabled']??0).' noch nicht konfiguriert. Sie schaltet nichts.':'Es liegt keine aktuelle Lichtautomatik-Analyse vor.';
        } else {
            $answer='Die Lichtdiagnose meldet '.(int)$summary['findings'].' Pruefhinweise bei '.(int)$summary['count'].' Katalogeintraegen. Das ist kein Nachweis eines Defekts.';
            if ($knxState==='logger_max_lines_reached') $answer.=' Der KNX Traffic Logger hat sein Zeilenlimit erreicht. Die KNX-Aufzeichnung ist unterbrochen.';
            elseif ($knxPartial) $answer.=' Die KNX-Aufzeichnung ist unvollstaendig.';
        }
        return ['handled'=>true,'answer'=>$answer,'answerSource'=>'local','displayTitle'=>$title,
            'dataStatus'=>(!$summary||($kind==='lighting'&&!is_array($summary['lighting']??null))||($kind==='diagnostics'&&$knxPartial))?'partial':'observed'];
    }
}
