<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/FormRefresh.php';

require_once __DIR__.'/../IPSAlexaHaussteuerung/src/MusicSettings.php';
require_once __DIR__.'/../IPSAlexaHaussteuerung/src/MusicQueue.php';

/** Config, diagnostics and authenticated HTML-SDK surface. The shared skill remains the transport. */
class IPSHausmusik extends IPSModule
{
    use IAHFormRefresh;
    private const SOURCE_MODULE='{F528D4D0-5729-4315-AE88-9BBABDBD0392}';
    private const PATAMI_INTENT='{F14921A2-405D-4576-A389-95FB9A5CD730}';

    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyInteger('HaussteuerungID',0);
        $this->RegisterPropertyInteger('MusicVisualizationCategory',0);
        $this->RegisterAttributeBoolean('MusicVisualizationReady',false);
        $this->RegisterPropertyBoolean('MusicSettingsOwn',false);
        $this->RegisterPropertyInteger('MusicSettingsSourceID',0);
        foreach (IAHMusicSettings::DEFAULTS as $n=>$v) {
            if (is_bool($v)) $this->RegisterPropertyBoolean($n,$v);
            elseif (is_int($v)) $this->RegisterPropertyInteger($n,$v);
            else $this->RegisterPropertyString($n,$v);
        }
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
            $ready=$this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') : 1);
            $this->WriteAttributeBoolean('MusicVisualizationReady',$ready!==false);
            if ($id>0) {
                $this->RegisterReference($id);
                $this->ensureMusicLink($id);
                $category=$this->ReadPropertyInteger('MusicVisualizationCategory');
                if ($category>0 && IPS_CategoryExists($category)) $this->ensureMusicLink($category);
            }
            $this->SetStatus($id>0?102:104);
        } else $this->SetStatus(104);
    }

    /** Never move the original instance or alter unrelated existing links. */
    private function ensureMusicLink(int $parent): int
    {
        if ($parent<=0 || $parent===$this->InstanceID || !IPS_ObjectExists($parent)) return 0;
        if (IPS_GetParent($this->InstanceID)===$parent) return $this->InstanceID;
        // A link under our own subtree would recurse.
        for ($p=$parent;$p>0;$p=(int)IPS_GetParent($p)) if ($p===$this->InstanceID) return 0;
        foreach (IPS_GetChildrenIDs($parent) as $child)
            if (IPS_LinkExists($child) && (int)(IPS_GetLink($child)['TargetID']??0)===$this->InstanceID) return (int)$child;
        $link=0;
        try {
            $link=IPS_CreateLink();
            if ($link<=0 || !IPS_SetParent($link,$parent) || !IPS_SetName($link,'Hausmusik')
                || !IPS_SetLinkTargetID($link,$this->InstanceID)) throw new RuntimeException('link');
            IPS_SetHidden($link,false);
            return $link;
        } catch(Throwable $ignored) { if ($link>0 && IPS_LinkExists($link)) IPS_DeleteLink($link); return 0; }
    }

    public function CreateMusicLinks(): void
    {
        $id=$this->source(); $house=$id>0?$this->ensureMusicLink($id):0;
        $cat=$this->ReadPropertyInteger('MusicVisualizationCategory');
        $tile=$cat>0&&IPS_CategoryExists($cat)?$this->ensureMusicLink($cat):0;
        $text=$house>0?'Objektbaum der Haussteuerung: Hausmusik vorhanden (#'.$house.'). ':'Haussteuerung-Verknüpfung nicht erstellt. ';
        $text.=$tile>0?'Kachelziel: Hausmusik vorhanden (#'.$tile.').':'Für die tatsächliche Kachel-Visu ggf. die sichtbare Zielkategorie auswählen.';
        $this->UpdateFormField('MusicLinkStatus','caption',$text);
    }

    public function CreateAlexaMusicTile(): void
    {
        try {
            $source=$this->source();
            $text=$source>0 && function_exists('IAH_HausmusikStageAplTile')
                ? IAH_HausmusikStageAplTile($source) : 'Bitte Haussteuerung aktualisieren und verknüpfen.';
        } catch(Throwable $ignored) { $text='APL-Startkachel konnte nicht angelegt werden.'; }
        $this->UpdateFormField('AlexaMusicTileStatus','caption',$text);
    }

    /** Stage an explicit one-time import; the button calls IPS_ApplyChanges after successful staging. */
    public function ImportLegacyMusicSettings(): bool
    {
        $id=$this->source(); $owner=IAHMusicSettings::owner($id);
        if ($id<=0 || $owner!==0 || $this->ReadPropertyBoolean('MusicSettingsOwn') || IPS_HasChanges($this->InstanceID)) {
            $this->UpdateFormField('MusicMigrationStatus','caption','Übernahme nicht möglich: Haussteuerung speichern; keine offenen Änderungen oder bereits aktive Musikeinstellungen.');
            return false;
        }
        try {
            $props=IAHMusicSettings::legacy($id);
            foreach ($props as $n=>$v) if (!IPS_SetProperty($this->InstanceID,$n,$v)) throw new RuntimeException('stage');
            if (!IPS_SetProperty($this->InstanceID,'MusicSettingsSourceID',$id)
                || !IPS_SetProperty($this->InstanceID,'MusicSettingsOwn',true)) throw new RuntimeException('owner');
            $this->UpdateFormField('MusicMigrationStatus','caption','Alte Einstellungen kopiert. Nach Übernehmen wird die Anzeige aktualisiert.');
            return true;
        } catch(Throwable $ignored) {
            IPS_ResetChanges($this->InstanceID);
            $this->UpdateFormField('MusicMigrationStatus','caption','Übernahme fehlgeschlagen. Die bisherige Konfiguration bleibt unverändert.');
            return false;
        }
    }
    /** For a fresh installation with already-entered, saved settings. */
    public function ActivateLocalSettings(): bool
    {
        $id=$this->source(); $owner=IAHMusicSettings::owner($id);
        if ($id<=0 || ($owner!==0 && $owner!==$this->InstanceID) || IPS_HasChanges($this->InstanceID)) return false;
        if (IPS_SetProperty($this->InstanceID,'MusicSettingsSourceID',$id) && IPS_SetProperty($this->InstanceID,'MusicSettingsOwn',true)) return true;
        IPS_ResetChanges($this->InstanceID); return false;
    }

    private function migrationText(): string
    {
        $id=$this->source();$owner=IAHMusicSettings::owner($id);
        if ($owner===$this->InstanceID) return 'Aktiv: Diese Hausmusik-Instanz ist die einzige Quelle der Musik-Einstellungen. Alte Werte werden nicht mehr verwendet.';
        if ($owner<0 || ($owner>0 && $owner!==$this->InstanceID)) return 'Konflikt: Eine andere Hausmusik-Instanz ist aktiv. Nur eine Instanz darf diese Haussteuerung konfigurieren.';
        return 'Bisherige Musik-Einstellungen bleiben aktiv. Einmal „Bisherige Einstellungen übernehmen“ klicken (inklusive Zugangsdaten), die Anzeige aktualisiert sich automatisch.';
    }

    private function diagnostics(): array
    {
        if ($this->source()<=0) return ['error'=>'Haussteuerung fehlt','logs'=>[]];
        try {
            $data=json_decode(IAH_HausmusikDiagnosticData($this->source()),true);
            if (!is_array($data)) return ['error'=>'Diagnose fehlt','logs'=>[]];
            $data['musicInstance']=$this->InstanceID;
            $data['visualizationType']=$this->ReadAttributeBoolean('MusicVisualizationReady')
                && str_contains($this->GetVisualizationTile(),'id="allEchoes"');
            $data['houseLink']=$this->findMusicLink($this->source());
            $category=$this->ReadPropertyInteger('MusicVisualizationCategory');
            $data['tileCategory']=$category;
            $data['tileLink']=$category>0?$this->findMusicLink($category):0;
            return $data;
        } catch(Throwable $ignored) {return ['error'=>'Diagnose nicht verfügbar','logs'=>[]];}
    }

    private function findMusicLink(int $parent): int
    {
        if ($parent<=0 || !IPS_ObjectExists($parent)) return 0;
        if (IPS_GetParent($this->InstanceID)===$parent) return $this->InstanceID;
        foreach (IPS_GetChildrenIDs($parent) as $id)
            if (IPS_LinkExists($id) && (int)(IPS_GetLink($id)['TargetID']??0)===$this->InstanceID) return (int)$id;
        return 0;
    }

    private function diagText(array $d): string
    {
        if (isset($d['error'])) return (string)$d['error'];
        return 'Einstellungen: '.(($d['owner']??0)===$this->InstanceID?'Hausmusik':'Altbestand/Konflikt')
            .' | Action: '.(!empty($d['actionCurrent'])?'aktuell':'Update prüfen')
            .' | HTML-SDK: '.(!empty($d['visualizationType'])?'bereit':'nicht bestätigt')
            .' | Haussteuerung-Link: '.(($d['houseLink']??0)>0?'vorhanden':'fehlt')
            .' | Echo-Zuordnungen: '.(int)($d['mappedEchoes']??0);
    }

    private function systemFields(array $d): array
    {
        $h=$d['systemHealth']??[];$inv=$h['inventory']??null;
        $date=static fn($ts):string=>(int)$ts>0?date('d.m.Y H:i:s',(int)$ts):'–';
        $status=(int)($h['checkedAt']??0)>0?'Letzte Systemprüfung: '.$date($h['checkedAt']).'. Ergebnisse sind Momentaufnahme.':'Noch keine Systemprüfung durchgeführt.';
        $counts=[];$new=[];
        $reports=$h['reports']??[];
        if (!$reports&&is_array($inv)) $reports=['navidrome'=>['inventory'=>$inv]];
        foreach ($reports as $source=>$report) {
            $inv=$report['inventory']??null;if (!is_array($inv)) continue;
            $label=$source==='plex'?'Plex':'Navidrome';$parts=[];
            foreach (['artist'=>'Künstler','album'=>'Alben','song'=>'Titel'] as $k=>$caption) {
                $c=$inv['counts'][$k]??[];
                $parts[]=$caption.': '.(!empty($c['complete'])?'':'mind. ').(int)($c['count']??0);
            }
            $parts[]='Neue Titel (30 Tage): '.(!empty($inv['newComplete'])?'':'mind. ').(int)($inv['newCount']??0);
            $counts[]=$label.': '.implode(', ',$parts);
            foreach ($inv['newSongs']??[] as $r) {$r['source']=$label;$r['added']=$date($r['addedAt']??0);$new[]=$r;}
        }
        $names=[];$devices=[];
        $labels=['playing'=>'Spielt jetzt','uncertain'=>'Nicht bestätigt','interrupted'=>'Unterbrochen','paused'=>'Pausiert','sent'=>'Start angefordert',
            'transition'=>'Titelwechsel','failed'=>'Fehler','stopped'=>'Gestoppt','finished'=>'Beendet','ready'=>'Bereit','idle'=>'Keine Hausmusik','pausing'=>'Pause angefordert'];
        foreach ($d['deviceStatus']??[] as $r) {
            if (($r['id']??0)>0) $names[(int)$r['id']]=$r['name'];
            $s=$r['displayStatus']??'idle';
            $r['statusText']=($r['status']??'')==='unmapped'?'Nicht zugeordnet':($labels[$s]??'Unbekannt');
            if (($r['available']??null)===false) $r['statusText']='Echo offline · '.$r['statusText'];
            $r['providerText']=['plex'=>'Plex','navidrome'=>'Navidrome'][$r['provider']??'']??'–';
            $r['last']=$date($r['lastEventAt']??0);$devices[]=$r;
        }
        $events=[];
        foreach (array_reverse($d['transitions']??[]) as $r) {
            $r['providerText']=['plex'=>'Plex','navidrome'=>'Navidrome'][$r['provider']??'']??'–';
            $r['atText']=$date($r['at']??0);$r['echoText']=$names[(int)($r['echo']??0)]??'Nicht zugeordnet';$events[]=$r;
        }
        return ['MusicSystemStatus'=>['caption'=>$status],'MusicHealthRows'=>['values'=>$h['checks']??[]],
            'MusicInventoryStatus'=>['caption'=>$counts?implode(' | ',$counts):'Bibliotheksbestand noch nicht erfasst.'],
            'MusicNewRows'=>['values'=>$new],'MusicDeviceRows'=>['values'=>$devices],'MusicTransitionRows'=>['values'=>$events]];
    }

    public function RunMusicSystemCheck(): void
    {
        try {$r=json_decode(IAH_HausmusikSystemCheck($this->source()),true);}catch(Throwable $ignored){$r=[];}
        $this->RefreshMusicDiagnostics();
        if (empty($r['ok'])) $this->UpdateFormField('MusicSystemStatus','caption',$r['message']??'Systemprüfung nicht verfügbar.');
    }

    public function RefreshMusicDiagnostics(): void
    {
        $d=$this->diagnostics();
        foreach ($this->systemFields($d) as $name=>$fields) foreach ($fields as $key=>$value)
            $this->UpdateFormField($name,$key,$key==='values'?json_encode($value,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE):$value);
        $this->UpdateFormField('MusicMigrationStatus','caption',$this->migrationText());
        $this->UpdateFormField('MusicDiagStatus','caption',$this->diagText($d));
        $this->UpdateFormField('MusicDiagRows','values',json_encode(array_reverse($d['logs']??[]),JSON_UNESCAPED_UNICODE));
        $this->UpdateFormField('MusicDiagExport','value',json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function ClearMusicDiagnostics(): void
    {
        if ($this->source()>0) IAH_HausmusikClearDiagnostic($this->source());
        $this->RefreshMusicDiagnostics();
    }
    public function MusicTestPlex(): void
    {
        try {$d=json_decode(IAH_HausmusikTestPlex($this->source()),true);} catch(Throwable $ignored) {$d=[];}
        $this->UpdateFormField('PlexTestStatus','caption',$d['message']??'Plex-Verbindungstest fehlgeschlagen.');
        $this->UpdateFormField('PlexSections','values',json_encode($d['sections']??[],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function MusicTestConnection(): void
    {
        try {$d=json_decode(IAH_HausmusikTestConnection($this->source()),true);} catch(Throwable $ignored) {$d=[];}
        $this->UpdateFormField('NavTestStatus','caption',$d['message']??'Verbindungstest fehlgeschlagen.');
        $this->RefreshMusicDiagnostics();
    }
    public function MusicMapEcho(): void
    {
        try {$d=json_decode(IAH_HausmusikUiCommand($this->source(),$this->ReadPropertyInteger('OwnAudioTestEchoId'),'map','',''),true);}
        catch(Throwable $ignored) {$d=[];}
        $this->UpdateFormField('MusicMapStatus','caption',$d['message']??'Zuordnung fehlgeschlagen.');
        $this->RefreshMusicDiagnostics();
    }
    public function MusicTestEcho(): void
    {
        try {$d=json_decode(IAH_HausmusikTestEcho($this->source()),true);} catch(Throwable $ignored) {$d=[];}
        $this->UpdateFormField('MusicTestStatus','caption',$d['message']??'Echo-Test fehlgeschlagen.');
        $this->RefreshMusicDiagnostics();
    }

    private function musicSpec(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__).'/docs/Hausmusik_Intents_de-DE.json'),true,64,JSON_THROW_ON_ERROR);
    }
    public function PrepareMusicModel(string $raw): void
    {
        try {
            $r=IAHMusicModel::merge($raw,$this->musicSpec());
            $this->UpdateFormField('MusicModelJson','value',json_encode($r['model'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            $this->UpdateFormField('MusicIntentStatus','caption',count($r['added']).' Musik-Intents ergänzt, '.count($r['updated']) .' Musik-Samples aktualisiert. '.(count($r['conflicts']??[])>0?'Konflikt mit bestehendem Haus-Intent: '.implode(', ',array_keys($r['conflicts'])).'. Diese Samples nicht doppelt angelegt. ':'').'JSON im Alexa Developer Portal speichern und Modell neu bauen.');
        } catch(Throwable $ignored) {$this->UpdateFormField('MusicIntentStatus','caption','Vollständiges Alexa-JSON mit GetHaus einfügen. Nichts geändert.');}
    }
    public function SyncMusicIntents(int $reference,string $raw,bool $apply): void
    {
        try {
            $id=$this->source(); if ($id<=0) throw new RuntimeException('source');
            $subset=IAHMusicModel::subset($raw,$this->musicSpec());
            $r=json_decode($apply?IAH_ApplyAlexaIntentSync($id,$reference,$subset,false,false)
                :IAH_PreviewAlexaIntentSync($id,$reference,$subset,false,false),true);
            if (!is_array($r)) throw new RuntimeException('result');
            $this->UpdateFormField('MusicIntentStatus','caption',$r['caption']??'');
            $this->UpdateFormField('MusicIntentRows','values',json_encode($r['rows']??[],JSON_UNESCAPED_UNICODE));
        } catch(Throwable $ignored) {$this->UpdateFormField('MusicIntentStatus','caption','Synchronisierung nicht möglich. GetHaus und Modell prüfen.');}
    }

    public function GetConfigurationForm(): string
    {
        $form=json_decode((string)file_get_contents(__DIR__.'/form.json'),true);
        $d=$this->diagnostics();
        $reference=0;
        try {
            $action=(int)($d['actionId']??0);
            $refs=[];
            foreach (IPS_GetInstanceListByModuleID(self::PATAMI_INTENT) as $id) {
                if ((string)IPS_GetProperty($id,'IntentName')==='GetHaus'
                    && (int)IPS_GetProperty($id,'Patami_IPS_Services_Alexa_Skills_Custom_Intents_Custom_ScriptIntent_ScriptID')===$action) $refs[]=$id;
            }
            if (count($refs)===1) $reference=(int)$refs[0];
        } catch(Throwable $ignored) {}
        $values=['MusicMigrationStatus'=>['caption'=>$this->migrationText()],
            'MusicDiagStatus'=>['caption'=>$this->diagText($d)],'MusicDiagRows'=>['values'=>array_reverse($d['logs']??[])],
            'MusicDiagExport'=>['value'=>json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)],
            'MusicIntentReference'=>['value'=>$reference],
            'AlexaMusicTileStatus'=>['caption'=>match($d['alexaStartTile']??'missing') {
                'ready'=>'Alexa-Startkachel in PROD vorhanden.', 'conflict'=>'Kachelschlüssel hausmusik ist anders belegt.',
                default=>'Alexa-Startkachel fehlt in PROD. Über die Schaltfläche in EDIT anlegen.'}],
            'MusicImportButton'=>['enabled'=>$this->source()>0 && IAHMusicSettings::owner($this->source())===0 && !$this->ReadPropertyBoolean('MusicSettingsOwn')]];
        $values+=$this->systemFields($d);
        $fill=static function(array &$elements) use(&$fill,$values): void {
            foreach ($elements as &$e) {
                if (isset($values[$e['name']??''])) $e=array_replace($e,$values[$e['name']]);
                if (isset($e['items'])&&is_array($e['items'])) $fill($e['items']);
            }
            unset($e);
        };
        $fill($form['elements']);$fill($form['actions']);
        array_unshift($form['elements'], require dirname(__DIR__).'/libs/ModuleVersion.php');
        return json_encode($this->withFormRefresh($form,'IAHMUSIC'),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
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
