<?php
declare(strict_types=1);
require_once __DIR__.'/HomeDiagnosticsCore.php';
require_once __DIR__.'/KnxBus132.php';

/** Bounded, local, per-instance JSONL ring. No raw script/trace/config dumps. */
final class IAHDiagnosticJournal
{
    private string $dir;
    public function __construct(int $id)
    {
        $this->dir=rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'logs'.DIRECTORY_SEPARATOR.'iah_diagnostics'.DIRECTORY_SEPARATOR.$id;
    }
    private function files(): array
    {
        $files=glob($this->dir.DIRECTORY_SEPARATOR.'diag-*.jsonl')?:[];
        $files=array_values(array_filter($files,static fn($p)=>preg_match('/^diag-[0-9]{8}-[0-9]{6}-[a-f0-9]{8}\.jsonl$/D',basename($p))&&!is_link($p)));
        sort($files,SORT_STRING);
        return $files;
    }
    public function append(array $rows): void
    {
        if (!$rows) return;
        if (!is_dir($this->dir) && !@mkdir($this->dir,0700,true) && !is_dir($this->dir)) throw new RuntimeException('Diagnoseordner nicht verfuegbar.');
        $lock=fopen($this->dir.DIRECTORY_SEPARATOR.'journal.lock','c');
        if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Journal nicht sperrbar.');
        try {
            $files=$this->files();$file=end($files);
            if (!$file || filesize($file)>=2*1024*1024 || strpos(basename($file),'diag-'.date('Ymd'))!==0) {
                $file=$this->dir.DIRECTORY_SEPARATOR.'diag-'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'.jsonl';
            }
            $lines=implode("\n",array_map([IAHLightingCatalog::class,'json'],$rows))."\n";
            if (file_put_contents($file,$lines,FILE_APPEND)===false) throw new RuntimeException('Journal konnte nicht geschrieben werden.');
            $files=$this->files();
            while(count($files)>5) { $old=array_shift($files); if (!unlink($old)) throw new RuntimeException('Journal-Rotation fehlgeschlagen.'); }
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
    /** Bounded scan by event time, not append order. Historic traces must not displace live rows. */
    public function recentByKind(array $limits,?callable $filter=null,bool $deep=false): array
    {
        $rows=[];foreach($limits as $kind=>$n) {$limits[$kind]=max(1,min(2000,(int)$n));$rows[$kind]=[];}
        $newest=static fn($a,$b)=>($b['time']??0)<=>($a['time']??0);
        foreach (array_reverse($this->files()) as $file) {
            $h=@fopen($file,'rb');if (!$h) continue;
            clearstatcache(true,$file);$size=filesize($file);
            if (!$deep&&$size>256*1024) {fseek($h,-256*1024,SEEK_END);fgets($h);}
            while (($line=fgets($h))!==false) {
                if(substr($line,-1)!=="\n") break;
                $row=json_decode($line,true);
                if(!is_array($row)||($filter!==null&&!$filter($row))) continue;
                $kind=isset($limits['*'])?'*':($row['kind']??'');
                if(!isset($limits[$kind])) continue;
                $rows[$kind][]=$row;
                if(count($rows[$kind])>2*$limits[$kind]) {usort($rows[$kind],$newest);$rows[$kind]=array_slice($rows[$kind],0,$limits[$kind]);}
            }
            fclose($h);
        }
        foreach($rows as $kind=>&$part) {usort($part,$newest);$part=array_reverse(array_slice($part,0,$limits[$kind]));}
        unset($part);
        return $rows;
    }

    public function recent(int $limit=500,?callable $filter=null,bool $deep=false): array
    {
        return $this->recentByKind(['*'=>$limit],$filter,$deep)['*'];
    }

    public static function exportByKind(array $samples,array $limits): array
    {
        $out=[];
        foreach($limits as $kind=>$n) $out=array_merge($out,array_slice($samples[$kind]??[],-$n));
        usort($out,static fn($a,$b)=>($a['time']??0)<=>($b['time']??0));
        return $out;
    }

    /** Incrementally aggregate retained JSONL rows. Cursor is per file and retained across rotations. */
    public function aggregate(array $state,int $now,bool $gap=false,int $budget=1024*1024,?callable $filter=null): array
    {
        $state+=['hours'=>[],'offsets'=>[],'startedAt'=>$now,'lastGapAt'=>0];
        $hours=$state['hours'];$offsets=$state['offsets'];$oldest=(int)floor(($now-24*3600)/3600);
        foreach($hours as $hour=>$data) if((int)$hour<$oldest||(int)$hour>(int)floor($now/3600)) unset($hours[$hour]);
        $files=$this->files();$active=[];
        foreach($files as $file) $active[basename($file)]=true;
        foreach($offsets as $name=>$position) if(!isset($active[$name])) {
            if(($position['offset']??0)<($position['size']??0)) $gap=true;
            unset($offsets[$name]);
        }
        $pending=false;
        foreach($files as $file) {
            $name=basename($file);clearstatcache(true,$file);$size=(int)filesize($file);
            $offset=(int)($offsets[$name]['offset']??0);
            if($offset>$size) {$gap=true;$offset=0;}
            $offsets[$name]=['offset'=>$offset,'size'=>$size];
            if($offset===$size) continue;
            if($budget<=0) {$pending=true;continue;}
            $h=@fopen($file,'rb');if(!$h) {$gap=true;$pending=true;continue;}
            fseek($h,$offset);
            while($budget>0&&($line=fgets($h,64*1024))!==false) {
                if(substr($line,-1)!=="\n") {
                    // Partial writes are retried; oversized records skipped with explicit coverage loss.
                    if(strlen($line)>=64*1024-1) {$offset=ftell($h);$gap=true;}
                    break;
                }
                $budget-=strlen($line);$offset=ftell($h);
                $row=json_decode($line,true);
                if(!is_array($row)||($filter!==null&&!$filter($row))) continue;
                $kind=$row['kind']??'';
                if(!in_array($kind,['knx','variable','trace'],true)) continue;
                // Count events by their original event time, not when a historic trace was fetched.
                $timestamp=(float)($row['time']??0);
                if($timestamp<$now-24*3600||$timestamp>$now+60) continue;
                $hour=(int)floor($timestamp/3600);
                if(!isset($hours[$hour])) $hours[$hour]=['counts'=>[],'keys'=>[],'first'=>$timestamp,'last'=>$timestamp];
                $b=&$hours[$hour];
                $b['counts'][$kind]=($b['counts'][$kind]??0)+1;
                $b['first']=min($b['first'],$timestamp);$b['last']=max($b['last'],$timestamp);
                $key=$kind==='knx'?'knx:'.($row['ga']??'') : ($kind==='variable'?'variable:'.(int)($row['id']??0):'');
                if($key!==''&&(isset($b['keys'][$key])||count($b['keys'])<1000)) $b['keys'][$key]=($b['keys'][$key]??0)+1;
                elseif($key!=='') $gap=true;
                unset($b);
            }
            fclose($h);
            $offsets[$name]=['offset'=>$offset,'size'=>$size];
            if($offset<$size) $pending=true;
        }
        ksort($hours,SORT_NUMERIC);
        return ['hours'=>$hours,'offsets'=>$offsets,'startedAt'=>$state['startedAt'],'lastGapAt'=>$gap?$now:$state['lastGapAt'],'pending'=>$pending];
    }

    public static function statistics(array $state,int $now,?array $keys=null): array
    {
        $hourly=[];$totals=[];$byKey=[];$first=null;$last=null;
        foreach($state['hours']??[] as $hour=>$b) {
            if((int)$hour<(int)floor(($now-24*3600)/3600)) continue;
            $counts=$keys===null?($b['counts']??[]):[];
            foreach($b['keys']??[] as $key=>$count) {
                if($keys!==null&&!isset($keys[$key])) continue;
                $byKey[$key]=($byKey[$key]??0)+$count;
                if($keys!==null) {
                    $kind=explode(':',$key,2)[0];
                    $counts[$kind]=($counts[$kind]??0)+$count;
                }
            }
            foreach($counts as $kind=>$n) $totals[$kind]=($totals[$kind]??0)+$n;
            $hourly[]=['hour'=>(int)$hour*3600,'counts'=>$counts];
            if($counts) {$first=$first===null?$b['first']:min($first,$b['first']);$last=$last===null?$b['last']:max($last,$b['last']);}
        }
        arsort($byKey,SORT_NUMERIC);
        return ['window'=>'24h_hour_buckets','startedAt'=>$state['startedAt']??$now,'firstEvent'=>$keys===null?$first:null,'lastEvent'=>$keys===null?$last:null,
            'lastGapAt'=>$state['lastGapAt']??0,'catchingUp'=>$state['pending']??false,
            'coverage'=>'best_effort_retained_journal','note'=>'Stundenblöcke (ältester Block ggf. teilweise außerhalb 24h); Zählung erfasster Zeilen nach Ereigniszeit (Trace-Zeilen sind keine eindeutigen Busereignisse), keine vollständige Busstatistik. Raumstatistik ohne Trace-Zählung.',
            'totals'=>$totals,'hourly'=>$hourly,'topKeys'=>array_slice($byKey,0,40,true)];
    }

    /** Latest logger file only, bounded reads; record gaps, partial lines and source freshness. */
    public static function readKnx(string $dir,array $cursor,array $addresses): array
    {
        $files=glob(rtrim($dir,'/\\').DIRECTORY_SEPARATOR.'*_KNXTrafficLog.jsonl')?:[];
        $files=array_values(array_filter($files,static fn($f)=>!is_link($f)&&preg_match('/^[0-9]{8}-[0-9]{6}_KNXTrafficLog\.jsonl$/D',basename($f))));
        sort($files,SORT_STRING);
        $file=end($files);$rows=[];$allRows=[];$unclassified=0;$gap=false;
        if (!$file) return ['rows'=>[],'cursor'=>$cursor,'coverage'=>'no_logger_file','gap'=>false];
        $name=basename($file);clearstatcache(true,$file);$size=(int)filesize($file);$mtime=(int)filemtime($file);
        $same=($cursor['file']??'')===$name;
        $offset=$same?(int)($cursor['offset']??0):0;
        $discarding=$same&&!empty($cursor['discarding']);
        $lastRaw=(float)($cursor['lastRawAt']??0);$lastAccepted=(float)($cursor['lastAcceptedAt']??0);
        $addressSet=array_fill_keys($addresses,true);$rejections=[];$outside=[];$forms=[];$normalized=0;
        // A logger can keep writing system rows after it stops collecting telegrams.
        // Persist the confirmed limit state only for this file, until a valid telegram resumes.
        $limit=$same?($cursor['activeLineLimit']??null):null;
        $lastTelegram=$same?(float)($cursor['lastTelegramAt']??0):0;
        $systemRows=0;$systemEvents=[];
        if (($cursor['file']??'')!=='' && !$same) $gap=true;
        if ($offset>$size||$offset<0) {$offset=0;$gap=true;$discarding=false;$limit=null;$lastTelegram=0;}
        $h=@fopen($file,'rb');
        if (!$h) return ['rows'=>[],'cursor'=>$cursor,'coverage'=>'unreadable','gap'=>true];
        if ($size-$offset>512*1024) {$offset=$size-512*1024;$gap=true;fseek($h,$offset);fgets($h);$offset=ftell($h);$discarding=false;}
        fseek($h,$offset);$count=0;$invalid=0;$incomplete=false;$budget=512*1024;
        while($count<2000&&$budget>0&&($line=fgets($h,8192))!==false) {
            $budget-=strlen($line);$complete=substr($line,-1)==="\n";
            if($discarding) {
                $offset=ftell($h);
                if($complete) {$discarding=false;$count++;}
                continue;
            }
            if(!$complete) {
                if(strlen($line)>=8191) {
                    // Oversized row: discard chunks safely until the newline, even over multiple ticks.
                    $discarding=true;$offset=ftell($h);$invalid++;$gap=true;
                    continue;
                }
                $incomplete=true;break; // Normal partially appended row: retry at unchanged offset.
            }
            $offset=ftell($h);$count++;
            $raw=json_decode($line,true);
            if (!is_array($raw)) {$invalid++;$gap=true;$rejections['invalid_json']=($rejections['invalid_json']??0)+1;continue;}
            if(is_numeric($raw['unix']??null)) $lastRaw=max($lastRaw,(float)$raw['unix']);
            if(($raw['type']??null)==='system') {
                $systemRows++;
                $event=($raw['event']??null)==='max_lines_reached'?'max_lines_reached':'other_system';
                $systemEvents[$event]=($systemEvents[$event]??0)+1;
                if($event==='max_lines_reached') {
                    $limit=['at'=>is_numeric($raw['unix']??null)?(float)$raw['unix']:null,
                        'lines'=>is_int($raw['lines']??null)&&$raw['lines']>=0?$raw['lines']:null];
                    $gap=true;
                }
                continue; // System entries are not bus events or malformed group addresses.
            }
            if(IAHHomeDiagnosticsCore::canonicalGA($raw['ga']??null)!==null&&is_numeric($raw['unix']??null)) {
                $lastTelegram=max($lastTelegram,(float)$raw['unix']);
                $limit=null; // Also valid for resumed traffic outside the light filter.
            }
            $all=IAHKnxBus132::row($raw);
            if($all!==null)$allRows[]=$all;else $unclassified++;
            $reason=IAHHomeDiagnosticsCore::telegramRejection($raw,$addressSet);
            if($reason!==null) {
                $rejections[$reason]=($rejections[$reason]??0)+1;
                $ga=IAHHomeDiagnosticsCore::canonicalGA($raw['ga']??null);
                if($reason==='ga_outside_scope'&&$ga!==null) $outside[$ga]=($outside[$ga]??0)+1;
                elseif($reason==='ga_not_string'||$reason==='ga_invalid_format') {
                    $v=$raw['ga']??null;
                    $form=is_string($v)&&strlen($v)<=24&&preg_match('/^[0-9 .\/+:xXa-fA-F-]+$/D',$v)?$v:('type:'.gettype($v));
                    if(count($forms)<40||isset($forms[$form])) $forms[$form]=($forms[$form]??0)+1;
                }
                continue;
            }
            $row=IAHHomeDiagnosticsCore::telegram($raw,$addresses);
            if($row!==null) {
                if($raw['ga']!==$row['ga']) $normalized++;
                $rows[]=$row;$lastAccepted=max($lastAccepted,(float)$row['time']);
            }
        }
        fclose($h);
        arsort($outside,SORT_NUMERIC);arsort($forms,SORT_NUMERIC);
        $filterRead=$same?($cursor['lastFilterRead']??[]):[];
        if($count>0||$invalid>0) $filterRead=['at'=>time(),'rawRowsRead'=>$count,'acceptedRows'=>count($rows),
            'systemRows'=>$systemRows,'systemEventCounts'=>$systemEvents,'normalizedAddresses'=>$normalized,'rejectedReasons'=>$rejections,'outsideScopeTop'=>array_slice($outside,0,30,true),
            'invalidGaFormsTop'=>array_slice($forms,0,20,true)];
        $cursor=['file'=>$name,'offset'=>$offset,'discarding'=>$discarding,'lastRawAt'=>$lastRaw,'lastAcceptedAt'=>$lastAccepted,'lastTelegramAt'=>$lastTelegram,'activeLineLimit'=>$limit,'lastFilterRead'=>$filterRead];
        return ['rows'=>$rows,'allRows'=>$allRows,'unclassified'=>$unclassified,'cursor'=>$cursor,'coverage'=>$addresses?'filtered':'no_mapped_addresses','gap'=>$gap||$limit!==null,
            'observation'=>['file'=>$name,'fileMtime'=>$mtime?:null,'fileBytes'=>$size,'offset'=>$offset,'pendingBytes'=>max(0,$size-$offset),
                'rawRowsRead'=>$count,'acceptedRows'=>count($rows),'invalidRows'=>$invalid,'incompleteTail'=>$incomplete,'discarding'=>$discarding,
                'lastRawAt'=>$lastRaw?:null,'lastAcceptedAt'=>$lastAccepted?:null,'lastTelegramAt'=>$lastTelegram?:null,'activeLineLimit'=>$limit,'addressFilterCount'=>count($addressSet),'lastFilterRead'=>$filterRead]];
    }
}
