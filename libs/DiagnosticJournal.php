<?php
declare(strict_types=1);
require_once __DIR__.'/HomeDiagnosticsCore.php';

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
    public function recent(int $limit=500): array
    {
        $rows=[];
        foreach (array_reverse($this->files()) as $file) {
            $h=fopen($file,'rb');if (!$h) continue;
            $size=filesize($file);
            if ($size>256*1024) {fseek($h,-256*1024,SEEK_END);fgets($h);}
            $part=[];
            while (($line=fgets($h))!==false) {
                $row=json_decode($line,true);
                if (is_array($row)) $part[]=$row;
            }
            fclose($h);
            $rows=array_merge(array_reverse($part),$rows);
            if(count($rows)>=$limit) break;
        }
        usort($rows,static fn($a,$b)=>($b['time']??0)<=>($a['time']??0));
        return array_reverse(array_slice($rows,0,$limit));
    }

    /** Latest logger file only, bounded reads; record gaps explicitly. */
    public static function readKnx(string $dir,array $cursor,array $addresses): array
    {
        $files=glob(rtrim($dir,'/\\').DIRECTORY_SEPARATOR.'*_KNXTrafficLog.jsonl')?:[];
        $files=array_values(array_filter($files,static fn($f)=>!is_link($f)&&preg_match('/^[0-9]{8}-[0-9]{6}_KNXTrafficLog\.jsonl$/D',basename($f))));
        sort($files,SORT_STRING);
        $file=end($files);$rows=[];$gap=false;
        if (!$file) return ['rows'=>[],'cursor'=>$cursor,'coverage'=>'no_logger_file','gap'=>false];
        $name=basename($file);$size=filesize($file);
        $offset=($cursor['file']??'')===$name?(int)($cursor['offset']??0):0;
        if (($cursor['file']??'')!=='' && ($cursor['file']??'')!==$name) $gap=true;
        if ($offset>$size) {$offset=0;$gap=true;}
        $h=fopen($file,'rb');
        if (!$h) return ['rows'=>[],'cursor'=>$cursor,'coverage'=>'unreadable','gap'=>true];
        if ($size-$offset>512*1024) {$offset=$size-512*1024;$gap=true;fseek($h,$offset);fgets($h);$offset=ftell($h);}
        fseek($h,$offset);$count=0;
        while($count<2000 && ($line=fgets($h,8192))!==false) {
            if (substr($line,-1)!=="\n") break;
            $offset=ftell($h);$count++;
            $raw=json_decode($line,true);
            if (is_array($raw)) {$row=IAHHomeDiagnosticsCore::telegram($raw,$addresses);if ($row!==null) $rows[]=$row;}
        }
        fclose($h);
        return ['rows'=>$rows,'cursor'=>['file'=>$name,'offset'=>$offset],'coverage'=>$addresses?'filtered':'no_mapped_addresses','gap'=>$gap];
    }
}
