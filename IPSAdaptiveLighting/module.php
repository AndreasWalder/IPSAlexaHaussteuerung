<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/FormRefresh.php';
require_once __DIR__.'/../libs/AdaptiveLightingCore.php';
require_once __DIR__.'/../libs/HouseMode.php';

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
            $result=IAHAdaptiveLightingCore::evaluate(IAHLightingCatalog::rows($catalog),
                [IAHLightingCatalog::class,'value'],time(),($stored['hash']??'')===$hash?($stored['memory']??[]):[],IAHHouseMode::current());
            $this->WriteAttributeString('Memory',IAHLightingCatalog::json(['hash'=>$hash,'memory'=>$result['memory']]));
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
        $columns=[];
        foreach (['room'=>'Raum','title'=>'Lampe','period'=>'Profil','scenePhase'=>'Szenenphase','day'=>'Tag','night'=>'Nacht','rotation'=>'Szenenwechsel','proposal'=>'Vorschlag','reason'=>'Begruendung','huePower'=>'Hue / Versorgung','smartStatus'=>'Hue/WLED Lichtstatus','protect'=>'Ausschaltung','brightness'=>'%','color'=>'Farbe','scene'=>'Szene','temperature'=>'Mired','effect'=>'Preset / Effekt'] as $name=>$caption)
            $columns[]=['name'=>$name,'caption'=>$caption,'width'=>$name==='reason'?'auto':'120px','save'=>false];
        return IAHLightingCatalog::json($this->withFormRefresh(['elements'=>[
            (require dirname(__DIR__).'/libs/ModuleVersion.php'),
            ['type'=>'Label','caption'=>'Ausschliesslich Analyse. Regeln werden nur im RoomsCatalog-Konfigurator (EDIT) gepflegt.'],
            ['type'=>'CheckBox','name'=>'Active','caption'=>'Analyse aktivieren'],
            ['type'=>'SelectScript','name'=>'CatalogScriptID','caption'=>'RoomsCatalog PROD (0 = automatisch)'],
            ['type'=>'NumberSpinner','name'=>'Interval','caption'=>'Intervall (Sekunden)','minimum'=>5,'maximum'=>60],
            ['type'=>'Select','name'=>'ReportRoom','caption'=>'Raumfilter (Übernehmen)','options'=>$options],
        ],'actions'=>[
            ['type'=>'Button','caption'=>'Analyse jetzt aktualisieren','onClick'=>'IAL_Tick($id); IAL_RefreshConfigurationResults($id);'],
            ['type'=>'Label','caption'=>(string)$this->GetValue('Summary')],
            ['type'=>'Label','caption'=>'Hausbetriebsart: '.($report['houseMode']['mode']??'Zeitprofil (kein Zentralmodul)').' – '.($report['houseMode']['reason']??'')],
            ['type'=>'List','name'=>'LightingAnalysisRows','caption'=>'Lichtanalyse','rowCount'=>18,'add'=>false,'delete'=>false,'columns'=>$columns,'values'=>$values]
        ]],'IAL',true));
    }
}

