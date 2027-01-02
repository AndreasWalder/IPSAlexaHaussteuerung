<?php
declare(strict_types=1);
require_once __DIR__.'/UnifiedHouseDiagnostics.php';

/** File-backed compact JSON. Redact while walking, never copy or encode the whole report. */
final class IAHHouseDiagnosticsStream135
{
    private const FLAGS=JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR;
    private string $buffer='';
    private int $bytes=0;

    private function __construct(private $handle) {}

    private function flush(): void
    {
        $length=strlen($this->buffer);$offset=0;
        while($offset<$length){
            $written=fwrite($this->handle,substr($this->buffer,$offset));
            if($written===false||$written===0)throw new RuntimeException('Diagnosedatei konnte nicht vollständig geschrieben werden.');
            $offset+=$written;
        }
        $this->bytes+=$length;$this->buffer='';
    }

    private function put(string $value): void
    {
        $this->buffer.=$value;
        if(strlen($this->buffer)>=64*1024)$this->flush();
    }

    private function walk(mixed $value,string $key='',int $depth=0): void
    {
        if(!is_array($value)||$depth>30||IAHUnifiedHouseDiagnostics::redactedKey($key)){
            // Scalar redaction also sanitizes nested JSON strings, log lines and URLs.
            $this->put(json_encode(IAHUnifiedHouseDiagnostics::redact($value,$key,$depth),self::FLAGS));
            return;
        }
        $list=array_is_list($value);$first=true;
        $this->put($list?'[':'{');
        foreach($value as $k=>$v){
            if(!$first)$this->put(',');$first=false;
            if(!$list)$this->put(json_encode((string)$k,self::FLAGS).':');
            $this->walk($v,(string)$k,$depth+1);
        }
        $this->put($list?']':'}');
    }

    /** Existing export remains intact if encoding or writing fails. */
    public static function write(string $path,array $data): int
    {
        $dir=realpath(dirname($path));
        if($dir===false||!is_dir($dir)||is_link($path))throw new RuntimeException('Ungültiger lokaler Diagnosepfad.');
        $tmp=tempnam($dir,'.iah-export-');
        if($tmp===false)throw new RuntimeException('Temporäre Diagnosedatei konnte nicht erstellt werden.');
        $h=null;
        try{
            if(realpath(dirname($tmp))!==$dir)throw new RuntimeException('Temporäre Datei außerhalb des Medienordners.');
            $h=fopen($tmp,'wb');
            if($h===false)throw new RuntimeException('Diagnosedatei konnte nicht geöffnet werden.');
            $w=new self($h);$w->walk($data);$w->put("\n");$w->flush();
            if(!fflush($h))throw new RuntimeException('Diagnosedatei konnte nicht gespeichert werden.');
            fclose($h);$h=null;
            // Do not unlink the former export to work around a failed rename.
            if(!rename($tmp,$path))throw new RuntimeException('Austausch der Diagnosedatei fehlgeschlagen; bisherige Datei bleibt bestehen.');
            return $w->bytes;
        }finally{
            if(is_resource($h))fclose($h);
            if(is_file($tmp))unlink($tmp);
        }
    }
}
