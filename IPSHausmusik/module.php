<?php
declare(strict_types=1);

/** Authenticated Symcon HTML-SDK surface. No new external webhooks or client-side credentials. */
class IPSHausmusik extends IPSModule
{
    private const SOURCE_MODULE='{F528D4D0-5729-4315-AE88-9BBABDBD0392}';

    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyInteger('HaussteuerungID',0);
    }
    private function source(): int
    {
        $id=$this->ReadPropertyInteger('HaussteuerungID');
        if ($id<=0 || !IPS_InstanceExists($id)) return 0;
        $module=IPS_GetInstance($id)['ModuleInfo']['ModuleID']??'';
        return strcasecmp((string)$module,self::SOURCE_MODULE)===0?$id:0;
    }
    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $id=$this->source();
        if (method_exists($this,'SetVisualizationType')) {
            $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') : 1);
            if ($id>0) $this->RegisterReference($id);
            $this->SetStatus($id>0?102:104);
        } else $this->SetStatus(104);
    }

    public function GetVisualizationTile(): string
    {
        $html=file_get_contents(__DIR__.'/music.html');
        return is_string($html)?$html:'<p>Hausmusik-Visualisierung nicht verfügbar.</p>';
    }

    public function RequestAction($Ident,$Value)
    {
        if ($Ident!=='Music' || !is_string($Value) || strlen($Value)>4096) return;
        $r=json_decode($Value,true);
        if (!is_array($r) || !is_string($r['client']??null) || !preg_match('/^[a-zA-Z0-9_-]{1,60}$/D',$r['client'])) return;
        $client=$r['client']; $seq=(int)($r['seq']??0);
        $op=(string)($r['op']??''); $id=$this->source();
        try {
            if ($id<=0) throw new RuntimeException('source');
            $echo=max(0,(int)($r['echo']??0));
            $kind=(string)($r['kind']??'');
            $ref=(string)($r['id']??'');
            if ($ref!=='' && !preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$ref)) throw new RuntimeException('id');
            switch ($op) {
                case 'snapshot': $raw=IAH_HausmusikSnapshot($id,$echo); break;
                case 'browse': $raw=IAH_HausmusikBrowse($id,$kind,(string)($r['query']??''),$ref,max(0,(int)($r['offset']??0))); break;
                case 'cover': $raw=IAH_HausmusikCover($id,$ref); break;
                case 'volume': $raw=IAH_HausmusikSetVolume($id,$echo,(int)($r['volume']??-1)); break;
                case 'command': $raw=IAH_HausmusikUiCommand($id,$echo,(string)($r['command']??''),$kind,$ref); break;
                default: return;
            }
            $data=json_decode($raw,true);
            if (!is_array($data)) throw new RuntimeException('response');
        } catch(Throwable $ignored) { $data=['ok'=>false,'message'=>'Haussteuerungsinstanz oder Musikverbindung prüfen.']; }
        $this->UpdateVisualizationValue(json_encode(['client'=>$client,'seq'=>$seq,'op'=>$op,'data'=>$data],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
