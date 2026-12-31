<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/FormRefresh.php';
require_once __DIR__.'/../libs/AdaptiveLightingCore.php';
require_once __DIR__.'/../libs/HouseMode.php';
require_once __DIR__.'/../libs/LightingTransition.php';
require_once __DIR__.'/../libs/LightingMigration103.php';

class IPSAdaptiveLighting extends IPSModule
{
    use IAHFormRefresh;
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyBoolean('Active',false);
        $this->RegisterPropertyInteger('CatalogScriptID',0);
        $this->RegisterPropertyInteger('Interval',10);
        $this->RegisterPropertyString('ReportRoom','');
        $this->RegisterPropertyInteger('HandoverGraceSeconds',90);
        $this->RegisterPropertyString('SceneRecoveryRules','[]');
        $this->RegisterAttributeString('Memory','{}');
        $this->RegisterVariableString('Summary','Zusammenfassung','',0);
        $this->RegisterVariableString('Analysis','Lichtanalyse JSON','',1);
        $this->RegisterTimer('Analyse',0,'IAL_Tick($_IPS["TARGET"]);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->SetTimerInterval('Analyse',$this->ReadPropertyBoolean('Active')?max(5,min(60,$this->ReadPropertyInteger('Interval')))*1000:0);
        if (!$this->ReadPropertyBoolean('Active')) {
            $this->WriteAttributeString('Memory','{}');
            $this->SetValue('Summary','Analyse deaktiviert. Keine Geraeteaktionen.');
            $this->SetValue('Analysis','{}');
        }
    }

    public function Tick(): void
    {
        if (!$this->ReadPropertyBoolean('Active')) return;
        try {
            $id=IAHLightingCatalog::resolve($this->ReadPropertyInteger('CatalogScriptID'));
            [$catalog,$hash]=IAHLightingCatalog::read($id);
            $stored=json_decode($this->ReadAttributeString('Memory'),true)?:[];
            $rows=IAHLightingCatalog::rows($catalog);
            $houseMode=IAHHouseMode::current();
            $result=IAHAdaptiveLightingCore::evaluate($rows,
                [IAHLightingCatalog::class,'value'],time(),($stored['hash']??'')===$hash?($stored['memory']??[]):[],$houseMode);
            $previous=($stored['hash']??'')===$hash?($stored['transition']??[]):[];
            $diag=$this->transitionDiagnostics($rows,$houseMode??[],$previous);
            $this->WriteAttributeString('Memory',IAHLightingCatalog::json(['hash'=>$hash,'memory'=>$result['memory'],'transition'=>$diag['memory']]));
            unset($diag['memory']);
            $result['transitions']=$diag;
            unset($result['memory']);
            $counts=array_count_values(array_column($result['items'],'proposal'));
            $result+=['schema'=>1,'mode'=>'analysis_only','at'=>time(),'catalogId'=>$id,'catalogHash'=>$hash,'counts'=>$counts];
            $summary=(count($result['items'])-($counts['linked']??0)).' selbststaendige Lichtregeln, '.($counts['linked']??0).' verknuepfte Eintraege; '.($counts['would_on']??0).' Einschaltvorschlaege; '.($counts['disabled']??0).' noch nicht konfiguriert. Keine Geraeteaktionen.';
            $this->SetValue('Analysis',IAHLightingCatalog::json($result));
            $this->SetValue('Summary',$summary);
        } catch(Throwable $e) {
            $this->SetValue('Analysis','{}');
            $this->SetValue('Summary','Analyse nicht verfuegbar: '.$e->getMessage());
        }
    }

    private function transitionDiagnostics(array $rows,array $mode,array $previous): array
    {
        $now=time();$read=[IAHLightingCatalog::class,'value'];
        $lights=[];
        foreach(['OG Gang Deckenlicht'=>[55*1000+908,'1/4/10'],'Stiegenhaus Deckenlicht'=>[48*1000+275,'1/4/9']] as $name=>[$id,$ga])
            $lights[$name]=IAHLightingMigration103::checkSource($id,$ga)?$read($id):['available'=>false];
        $handover=IAHLightingTransition::handover($mode,$lights,$previous['handover']??[],$now,max(60,min(600,$this->ReadPropertyInteger('HandoverGraceSeconds'))));
        $memory=['handover'=>$handover['memory'],'scenes'=>[]];unset($handover['memory']);
        $rules=json_decode($this->ReadPropertyString('SceneRecoveryRules'),true);
        if(!is_array($rules)||!array_is_list($rules))$rules=[];
        // Default only for the existing verified OG Bad arrangement; other rooms can be configured freely.
        if(!$rules&&IAHLightingMigration103::checkSource(36*1000+449,'6/1/15')&&IPS_VariableExists(44*1000+270)
            &&IPS_GetName(44*1000+270)==='Bewegungsmelder sperren')
            $rules=[['name'=>'OG Bad','lock'=>44*1000+270,'motion'=>36*1000+449,'idle'=>20]];
        $scenes=[];
        foreach(array_slice($rules,0,30) as $rule){
            if(!is_array($rule))continue;
            $name=trim((string)($rule['name']??''));$lock=(int)($rule['lock']??0);$motion=(int)($rule['motion']??0);
            if($name===''||$lock<=0||$motion<=0||$lock===$motion)continue;
            $key=hash('sha256',json_encode($rule));$idle=max(5,min(180,(int)($rule['idle']??30)))*60;
            $result=IAHLightingTransition::scene($read($lock),$read($motion),$previous['scenes'][$key]??[],$now,$idle,max(15,3*$this->ReadPropertyInteger('Interval')));
            $memory['scenes'][$key]=$result['memory'];unset($result['memory']);
            $scenes[]=['name'=>$name,'lockId'=>$lock,'motionId'=>$motion]+$result;
        }
        return ['handover'=>$handover,'scenes'=>$scenes,'memory'=>$memory,'deviceActions'=>0];
    }

    public function GetReport(): string
    {
        return $this->ReadPropertyBoolean('Active')?(string)$this->GetValue('Analysis'):'{}';
    }

    public function GetConfigurationForm(): string
    {
        $report=json_decode((string)$this->GetValue('Analysis'),true)?:[];
        $values=[];$rooms=[];$selected=$this->ReadPropertyString('ReportRoom');
        foreach (($report['items']??[]) as $item) {
            $rooms[$item['room']]=$item['roomLabel']??$item['room'];
            if($selected!==''&&$selected!==$item['room']) continue;
            $value=array_intersect_key($item,array_flip(['room','title','period','scenePhase','proposal','reason','brightness','color','scene']));
            $value['room']=$rooms[$item['room']];
            $value['period']=['day'=>'Tag','night'=>'Nacht','linked'=>'Verknüpft','unknown'=>'Unbekannt'][$value['period']]??$value['period'];
            $value['proposal']=['disabled'=>'Nicht freigegeben','blocked'=>'Gesperrt','unknown'=>'Unklar','would_on'=>'Einschalten','keep'=>'Beibehalten','observe'=>'Beobachten','linked'=>'Siehe Haupteintrag'][$value['proposal']]??$value['proposal'];
            $value['day']=!empty($item['profiles']['day']['allowed'])?'Freigegeben':'Gesperrt';
            $value['night']=!empty($item['profiles']['night']['allowed'])?'Freigegeben':'Gesperrt';
            $value['rotation']=['activation'=>'Bewegungssitzung','time'=>'Zeitintervall','shuffle_time'=>'Zufällig nach Zeit','shuffle_activation'=>'Zufällig je Bewegung'][$item['rotation']??'']??'—';
            $smart=$item['smartStatus']??null;
            $value['smartStatus']=$smart===null?'—':(($smart['value']??null)===true?'EIN':(($smart['value']??null)===false?'AUS':'Unbekannt')).(!empty($smart['partial'])?' (teilweise)':'').(($smart['quality']??'')==='cached_feedback'?' (Cache)':'');
            if($smart!==null&&is_bool($smart['candidateValue']??null)&&!$smart['available'])$value['smartStatus'].=' (Hue meldet '.($smart['candidateValue']?'EIN':'AUS').', unbestätigt)';
            $value['protect']=!empty($item['neverAutoOff'])?'Nie automatisch AUS':'—';
            $value['temperature']=$item['sceneProfile']['temperature']??null;
            $value['effect']=$item['sceneProfile']['preset']??$item['sceneProfile']['effect']??null;
            $value['huePower']=isset($item['huePower'])?IAHHuePowerTopology::label($item['huePower']['state']):'—';
            $values[]=$value;
        }
        asort($rooms,SORT_NATURAL|SORT_FLAG_CASE);
        $options=[['caption'=>'Alle Räume','value'=>'']];
        foreach($rooms as $key=>$name) $options[]=['caption'=>$name,'value'=>(string)$key];
        $transitions=$report['transitions']??[];$transitionRows=[];
        foreach($transitions['scenes']??[] as $scene)$transitionRows[]=$scene;
        $columns=[];
        foreach (['room'=>'Raum','title'=>'Lampe','period'=>'Profil','scenePhase'=>'Szenenphase','day'=>'Tag','night'=>'Nacht','rotation'=>'Szenenwechsel','proposal'=>'Vorschlag','reason'=>'Begruendung','huePower'=>'Hue / Versorgung','smartStatus'=>'Hue/WLED Lichtstatus','protect'=>'Ausschaltung','brightness'=>'%','color'=>'Farbe','scene'=>'Szene','temperature'=>'Mired','effect'=>'Preset / Effekt'] as $name=>$caption)
            $columns[]=['name'=>$name,'caption'=>$caption,'width'=>$name==='reason'?'auto':'120px','save'=>false];
        return IAHLightingCatalog::json($this->withFormRefresh(['elements'=>[
            (require dirname(__DIR__).'/libs/ModuleVersion.php'),
            ['type'=>'Label','caption'=>'Ausschliesslich Analyse. Regeln werden nur im RoomsCatalog-Konfigurator (EDIT) gepflegt.'],
            ['type'=>'CheckBox','name'=>'Active','caption'=>'Analyse aktivieren'],
            ['type'=>'SelectScript','name'=>'CatalogScriptID','caption'=>'RoomsCatalog PROD (0 = automatisch)'],
            ['type'=>'NumberSpinner','name'=>'Interval','caption'=>'Intervall (Sekunden)','minimum'=>5,'maximum'=>60],
            ['type'=>'NumberSpinner','name'=>'HandoverGraceSeconds','caption'=>'Tag/Nacht: Nachlauf bis Diagnose (Sekunden)','minimum'=>60,'maximum'=>600],
            ['type'=>'Label','caption'=>'Empfohlene Ruhezeiten: Bad 20, WC 5, Küche 15, Büro 20, Wohnzimmer und Wintergarten 30 Minuten. Sperrwunsch und unabhängige Bewegung pro Raum auswählen. Keine automatische Sperraufhebung im Analysemodus.'],
            ['type'=>'List','name'=>'SceneRecoveryRules','caption'=>'Szenenrückkehr (nur Vorschau; leer = OG Bad automatisch)','rowCount'=>16,'add'=>true,'delete'=>true,'columns'=>[
                ['name'=>'name','caption'=>'Raum / Szene','width'=>'auto','add'=>'','edit'=>['type'=>'ValidationTextBox']],
                ['name'=>'lock','caption'=>'Sperrwunsch (Boolean)','width'=>'180px','add'=>0,'edit'=>['type'=>'SelectVariable']],
                ['name'=>'motion','caption'=>'Bewegung (Boolean)','width'=>'180px','add'=>0,'edit'=>['type'=>'SelectVariable']],
                ['name'=>'idle','caption'=>'Ruhezeit (Min.)','width'=>'120px','add'=>30,'edit'=>['type'=>'NumberSpinner','minimum'=>5,'maximum'=>180]]]],
            ['type'=>'Select','name'=>'ReportRoom','caption'=>'Raumfilter (Übernehmen)','options'=>$options],
        ],'actions'=>[
            ['type'=>'Button','caption'=>'Analyse jetzt aktualisieren','onClick'=>'IAL_Tick($id); IAL_RefreshConfigurationResults($id);'],
            ['type'=>'Label','caption'=>(string)$this->GetValue('Summary')],
            ['type'=>'Label','caption'=>'Hausbetriebsart: '.($report['houseMode']['mode']??'Zeitprofil (kein Zentralmodul)').' – '.($report['houseMode']['reason']??'')],
            ['type'=>'Label','caption'=>'Tag/Nacht-Übergang: '.($transitions['handover']['reason']??'Noch keine Messung')],
            ['type'=>'List','name'=>'SceneRecoveryResults','caption'=>'Szenenrückkehr (Analyse, keine Freigabe)','rowCount'=>16,'add'=>false,'delete'=>false,'values'=>$transitionRows,'columns'=>[
                ['name'=>'name','caption'=>'Raum','width'=>'180px','save'=>false],
                ['name'=>'state','caption'=>'Zustand','width'=>'150px','save'=>false],
                ['name'=>'quietSeconds','caption'=>'Ruhe s','width'=>'90px','save'=>false],
                ['name'=>'reason','caption'=>'Befund','width'=>'auto','save'=>false]]],
            ['type'=>'List','name'=>'LightingAnalysisRows','caption'=>'Lichtanalyse','rowCount'=>18,'add'=>false,'delete'=>false,'columns'=>$columns,'values'=>$values]
        ]],'IAL',true));
    }
}

