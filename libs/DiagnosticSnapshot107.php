<?php
declare(strict_types=1);
require_once __DIR__.'/LightingCatalog.php';

/** Symcon string variables have a 1 MiB ceiling. Keep oversized snapshots in two
 * private per-instance slots, referenced by a small, verified JSON manifest. */
final class IAHDiagnosticStorageUnavailable extends RuntimeException {}

final class IAHDiagnosticSnapshot107
{
    public const INLINE_LIMIT=900*1024;
    private const MAX_BYTES=16*1024*1024;
    private const KIND=['Report','RoomReport','Statistics'];
    private string $dir;

    public function __construct(int $id,?string $base=null)
    {
        if($id<=0)throw new RuntimeException('Ungültige Diagnoseinstanz');
        $this->dir=($base??rtrim(IPS_GetKernelDir(),'/\\').DIRECTORY_SEPARATOR.'logs'.DIRECTORY_SEPARATOR.'iah_diagnostics').DIRECTORY_SEPARATOR.$id;
    }
    private function path(string $kind,int $slot): string
    {
        if(!in_array($kind,self::KIND,true)||!in_array($slot,[0,1],true))throw new RuntimeException('Ungültiger Diagnosespeicher');
        return $this->dir.DIRECTORY_SEPARATOR.'snapshot-'.$kind.'-'.$slot.'.json';
    }
    /** The caller publishes this exact string only after the full snapshot has been written and checked. */
    public function encode(string $kind,array $data,string $previous): string
    {
        $json=IAHLightingCatalog::json($data);
        if(strlen($json)<=self::INLINE_LIMIT)return $json;
        if(strlen($json)>self::MAX_BYTES)throw new RuntimeException('Diagnosebericht überschreitet das Dateispeicherlimit (16 MiB).');
        if(!is_dir($this->dir)&&!@mkdir($this->dir,0700,true)&&!is_dir($this->dir))throw new RuntimeException('Diagnoseordner nicht verfügbar');
        $old=json_decode($previous,true);
        $slot=($old['snapshot107']['kind']??null)===$kind&&($old['snapshot107']['slot']??null)===0?1:0;
        $path=$this->path($kind,$slot);
        if(is_link($path))throw new RuntimeException('Ungültiger Diagnosedateipfad');
        // Replace only the *inactive* slot. On failure the published manifest still points to the previous snapshot.
        $tmp=$path.'.tmp';
        if(is_link($tmp))throw new RuntimeException('Ungültiger temporärer Diagnosedateipfad');
        try {
            if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json))throw new RuntimeException('Diagnosebericht nicht vollständig gespeichert');
            $hash=hash('sha256',$json);
            if(hash_file('sha256',$tmp)!==$hash)throw new RuntimeException('Diagnosedatei Schreibprüfung fehlgeschlagen');
            if(is_file($path)&&!unlink($path))throw new RuntimeException('Inaktiver Diagnosespeicher konnte nicht ersetzt werden');
            if(!rename($tmp,$path))throw new RuntimeException('Diagnosedatei konnte nicht übernommen werden');
        }finally{if(is_file($tmp))@unlink($tmp);}
        $meta=['kind'=>$kind,'slot'=>$slot,'sha256'=>$hash,'bytes'=>strlen($json),'at'=>(int)($data['at']??time())];
        // Preserve the most useful top-level fields for scripts inspecting the JSON variable directly.
        return IAHLightingCatalog::json(array_intersect_key($data,array_flip(['schema','mode','at','catalogId','catalogHash','deviceActions','findingCounts','moduleSnapshots','room','roomLabel','coverage']))+[
            'snapshot107'=>$meta,'note'=>'Vollständiger Bericht im lokalen Diagnosespeicher. Vollständigen Export über die Instanz erstellen.']);
    }
    public function decode(string $kind,string $raw): array
    {
        $data=json_decode($raw,true);
        if(!is_array($data))return [];
        if(!isset($data['snapshot107']))return $data;
        $m=$data['snapshot107'];
        if(!is_array($m)||($m['kind']??null)!==$kind||!is_int($m['slot']??null)||!is_int($m['bytes']??null)||$m['bytes']<=self::INLINE_LIMIT||$m['bytes']>self::MAX_BYTES
            ||!is_string($m['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$m['sha256']))throw new RuntimeException('Diagnosemanifest ungültig');
        $path=$this->path($kind,$m['slot']);
        if(is_link($path)||!is_file($path))throw new RuntimeException('Diagnosedatei fehlt');
        $json=file_get_contents($path,false,null,0,self::MAX_BYTES+1);
        if(!is_string($json)||strlen($json)!==$m['bytes']||hash('sha256',$json)!==$m['sha256'])throw new RuntimeException('Diagnosedatei passt nicht zum Manifest');
        $full=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($full))throw new RuntimeException('Diagnosedatei ungültig');
        return $full;
    }
}
