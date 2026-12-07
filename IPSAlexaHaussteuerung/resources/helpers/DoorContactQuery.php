<?php
declare(strict_types=1);

/** Read the latest recorded OPEN feedback of one explicitly named, approved door. */
final class IAHDoorContactQuery
{
    public static function query(array $catalog,string $text,int $archive,float $deadline,?array $scope=null): ?array
    {
        $q=IAHHouseQuestionContext::normalize($text);
        $q=preg_replace('/\b(?:zum schluss|zu schluss|zu letzt|das letzte mal|zum letzten mal)\b/u','zuletzt',$q)??$q;
        if(!preg_match('/^wann (?:war|waren|ist|sind|wurde|wurden) (?:zuletzt )?(?:(?:die|der|das) )?(.+?) '
            .'(?:zuletzt )?(?:offen|auf|geoeffnet)(?: zuletzt)?(?: (heute|gestern))?$/D',$q,$m)
            || !str_contains($m[1],'tuer'))return null;
        $target=$m[1];$period=match($m[2]??''){'heute'=>'today','gestern'=>'yesterday',default=>'all'};
        $scope=$scope??IAHHouseQuestionContext::initialScope($text,$catalog);
        $devices=iah_rc_scope_devices(iah_rc_index_catalog($catalog),$scope);
        $doors=array_filter($devices,static fn(array $d):bool=>($d['type']??'')==='door');
        $named=array_filter($doors,static function(array $d)use($target):bool{
            foreach(array_merge([$d['name']],(array)$d['synonyms']) as $name)
                if(str_replace(' ','',IAHHouseQuestionContext::normalize((string)$name))===str_replace(' ','',$target))return true;
            return false;
        });
        if($named!==[])$doors=$named;
        elseif(!in_array(IAHHouseQuestionContext::normalize(IAHHouseQuestionContext::withoutLocation($target,$catalog)),
            ['tuer','tueren','tuerkontakt','tuerkontakte'],true))$doors=[];
        // Unknown appliance doors and ambiguous contacts keep their existing answer path.
        if(count($doors)!==1)return null;
        $door=reset($doors);$id=0;$role='open';
        foreach(['open','status'] as $candidate)if((int)($door['reads'][$candidate]??0)>0){
            $id=(int)$door['reads'][$candidate];$role=$candidate;break;
        }
        $name=(string)$door['name'];$timestamp=null;$partial=false;
        $inventory=iah_archive_inventory($archive);
        if(!iah_archive_valid($archive))$answer='Für '.$name.' ist kein Archive Control konfiguriert.';
        elseif($id<=0||!isset($inventory[$id]))$answer='Für '.$name.' sind noch keine Kontaktwerte im Archiv verfügbar.';
        else {
            [$start,$end]=iah_archive_period($period);$cursor=$end;$finished=false;
            try {
                for($page=0;$page<8;$page++) {
                    if(microtime(true)>=$deadline){$partial=true;break;}
                    $rows=AC_GetLoggedValues($archive,$id,$start,$cursor,250);
                    if(!is_array($rows)){$partial=true;break;}
                    if($rows===[]){$finished=true;break;}
                    $states=[];$oldest=$cursor;
                    foreach($rows as $row){
                        $at=(int)($row['TimeStamp']??0);
                        if($at<=0||$at<$start||$at>$cursor)continue;
                        $oldest=min($oldest,$at);
                        $state=IAHSecurityQuery::windowState($row['Value']??null,$door,$id,$role);
                        $states[$at][$state===null?'unknown':($state?'open':'closed')]=true;
                    }
                    krsort($states,SORT_NUMERIC);
                    foreach($states as $at=>$values) {
                        // The oldest full-page second may have more conflicting samples on the next page.
                        if(count($rows)===250&&$at===$oldest)continue;
                        if(isset($values['unknown'])||count($values)>1){$partial=true;break 2;}
                        if(isset($values['open'])){$timestamp=$at;$finished=true;break 2;}
                    }
                    if(count($rows)<250||$oldest<=max(1,$start)){$finished=true;break;}
                    if($oldest>=$cursor){$partial=true;break;}
                    $cursor=$oldest;
                }
                if(!$finished)$partial=true;
            }catch(Throwable $e){$partial=true;}
            if($timestamp!==null){
                $at=(new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone('Europe/Vienna'));
                $answer=$name.' wurde zuletzt am '.$at->format('d.m.Y').' um '.$at->format('H:i:s').' Uhr als offen protokolliert.';
            }elseif($partial)$answer='Das Archiv für '.$name.' konnte nicht vollständig ausgewertet werden. Den letzten offenen Zustand kann ich deshalb nicht sicher nennen.';
            else $answer='Im verfügbaren Archiv'.($period==='today'?' für heute':($period==='yesterday'?' für gestern':''))
                .' ist für '.$name.' kein offener Zustand protokolliert.';
        }
        return ['handled'=>true,'answer'=>$answer,'displayTitle'=>$name.' · Archiv','displayIcon'=>'door',
            'displayRows'=>[['label'=>'Zuletzt offen · Archiv','value'=>$answer]],
            'answerSource'=>'door_archive','readOnly'=>true,'contextEligible'=>true,
            'historyDiagnostics'=>['matchedDevices'=>1,'foundHistory'=>$timestamp!==null,'timestamp'=>$timestamp,'partial'=>$partial]];
    }
}
