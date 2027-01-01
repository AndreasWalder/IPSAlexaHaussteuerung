<?php
declare(strict_types=1);
require_once __DIR__.'/LightingReview108.php';

/** Owner-confirmed dual KNX supply of one WLED controller. Read only. */
final class IAHLightingReview109
{
    public const INSTANCE=57*1000+965;
    public const NATIVE=18*1000+812;
    public const RELAYS=[
        56*1000+341=>['1/4/80','OG Stiege LED E Versorgung Status','Links / E'],
        47*1000+242=>['1/4/81','OG Stiege LED F Versorgung Status','Rechts / F'],
    ];
    public const COMMANDS=[
        51*1000+727=>['1/1/66','OG Gang und Stiege Deckenlicht und LED oben'],
        29*1000+546=>['1/1/85','OG Stiege Seitenlicht und LED oben'],
    ];
    public const GROUPS=[
        51*1000+727=>['1/1/66','og_gang','OG Gang und Stiege Deckenlicht und LED oben'],
        42*1000+565=>['1/1/57','wohnzimmer','Wohnzimmer L Eingang'],
        20*1000+946=>['1/1/78','wohnzimmer','Wohnzimmer alle Hue'],
        55*1000+752=>['1/1/83','wohnzimmer','Wohnzimmer Fernsehen Licht'],
        34*1000+229=>['1/1/71','kinder_gross','Kinderzimmer_groß Balkonlicht'],
        50*1000+694=>['1/1/48','garderobe','Garderobe Zeitautomatik Dekolicht'],
        37*1000+634=>['1/1/20','Außen','Außen Tür Deckenlicht'],
    ];
    public static function lEntranceVerified():bool
    {
        return IAHLightingPriority::valid(55*1000+702,31*1000+106,'1/4/42')&&
            IPS_GetName(IPS_GetParent(55*1000+702))==='EG Wohnzimmer vorne Deckenlicht Aktor Status'&&
            IAHLightingMigration103::checkSource(56*1000+851,'1/4/39','EG Wohnzimmer Rechts Deckenlicht Status');
    }

    /** Evidence from the 31.12 ETS export and legacy Symcon settings (read only).
     * Missing separate feedback remains explicitly unknown. */
    public static function groupEvidence():array
    {
        return [
            51*1000+727=>['55908, 48275, 46538, 56341, 47242','1.1.16 A/G/B; 1.1.78 E/F; zusätzlich 1.1.58 Objekt 7 ohne eindeutigen Einzelstatus. OG Gang hinten (1/4/58) gehört laut ETS nicht zu 1/1/66.'],
            42*1000+565=>['55702, 56851','ETS: 1.1.7 Objekt 0 (DPT2 1/4/42), 1.1.62 Objekt 4 (DPT1 1/4/39).'],
            20*1000+946=>['55957','Symcon-Ereignisse an Wohnzimmer Grouped_light #57815; native Gruppenrückmeldung, Versorgung noch nicht bestätigt.'],
            55*1000+752=>['55957','Bestandsskripte #17838/#39451 steuern Hue-Gruppe invers (TV dunkel); kein konventioneller Licht-Gesamtstatus.'],
            34*1000+229=>['','ETS: 1.1.58 Objekt 1, keine separate Rückmeldung im Export.'],
            50*1000+694=>['','ETS: Glastaster 1.1.41; keine direkte Aktorzuordnung, Zeitautomatik separat prüfen.'],
            37*1000+634=>['31020','ETS: 1.1.5 Objekt 76 / 1/4/15 (gemeinsam Einfahrt), zusätzlich 1.1.58 Objekt 6 ohne Einzelstatus.'],
        ];
    }

    private static function nativeVariable(int $id,string $ident,int $type):bool
    {
        return IPS_VariableExists($id)&&IPS_GetParent($id)===self::INSTANCE&&
            (IPS_GetObject($id)['ObjectIdent']??'')===$ident&&(IPS_GetVariable($id)['VariableType']??-1)===$type;
    }
    public static function verified():bool
    {
        if(!IPS_InstanceExists(self::INSTANCE)||IPS_GetName(self::INSTANCE)!=='WLed Gang'||
            strcasecmp((string)(IPS_GetInstance(self::INSTANCE)['ModuleInfo']['ModuleName']??''),'WLED')!==0||
            !self::nativeVariable(self::NATIVE,'Wled_State',0))return false;
        foreach(self::RELAYS as $id=>[$ga,$name])
            if(!IAHLightingMigration103::checkSource($id,$ga,$name)||IAHLightingReview108::supply($id)===null)return false;
        foreach(self::COMMANDS as $id=>[$ga,$name])
            if(!IAHLightingMigration106::command($id,$ga)||IPS_GetName(IPS_GetParent($id))!==$name)return false;
        return true;
    }

    /** The preset activator is a command, not current preset feedback. Never report it as a measured value. */
    public static function controls():array
    {
        $items=[];
        foreach([
            ['Farbe',32*1000+187,'Primary_Color'],
            ['Helligkeit',50*1000+335,'Master_Brightness'],
            ['Effekt',59*1000+211,'Effect_index'],
            ['Preset aktivieren',20*1000+240,'Entire_Preset'],
        ] as [$role,$id,$ident]){
            $valid=self::nativeVariable($id,$ident,1);
            $m=$valid?IPS_GetVariable($id):[];
            // Only report the existing native route. No new action, no change of permissions.
            $action=$valid&&($m['VariableAction']??0)===self::INSTANCE&&in_array((int)($m['VariableCustomAction']??-1),[0,1],true);
            $items[]=['role'=>$role,'id'=>$valid?$id:0,'ident'=>$ident,'actionVerified'=>$action,
                'result'=>!$valid?'Variable fehlt / abweichend':($action?'Nativ steuerbar – bestehende WLED-Aktion':'Bestehende Aktion separat prüfen')];
        }
        return $items;
    }

    private static function known(array $v,int $now):bool
    {
        return IAHLightingCatalog::initialized($v)&&is_bool($v['value']??null)&&
            ($v['updated']??0)>0&&$v['updated']<=$now;
    }

    /** For a common controller, all-off is certain from the relays; any other
     * state needs both relay reports and a fresh native update after switching. */
    public static function dualState(array $relays,array $native,int $now,int $maxAge=300):array
    {
        $known=0;$on=0;$since=0;$validChanges=true;
        foreach($relays as $v)if(self::known($v,$now)){
            $known++;if($v['value'])$on++;
            $changed=(int)($v['changed']??0);
            if($changed<=0||$changed>$v['updated'])$validChanges=false;
            $since=max($since,$changed);
        }
        $total=count($relays);$complete=$total===2&&$known===2;
        $value=null;$quality='unknown';$reason='KNX-Rückmeldungen nicht vollständig bestätigt';
        if($complete&&$on===0){$value=false;$quality='derived_feedback';$reason='Beide KNX-Ausgänge AUS; WLED stromlos';}
        elseif($complete){
            if($validChanges&&self::known($native,$now)&&$native['updated']>=$since&&$now-$native['updated']<=$maxAge){
                $value=$native['value'];$quality='cached_feedback';$reason='Aktuelle native WLED-Rückmeldung nach Versorgungsschaltung; Erreichbarkeit nicht separat belegt';
            }else $reason='WLED-Rückmeldung nach Versorgungsschaltung fehlt oder ist veraltet';
        }
        return ['available'=>is_bool($value),'value'=>$value,'quality'=>$quality,'reason'=>$reason,
            'power'=>$total===2?($on>0?true:($complete?false:null)):null,'powerPartial'=>$complete&&$on===1,
            'partial'=>$value===true&&$complete&&$on===1,'powerOnCount'=>$on,'powerKnownCount'=>$known,
            'sourceCount'=>$total,'since'=>$since];
    }

    public static function hall(int $now):array
    {
        $verified=self::verified();$relays=[];$states=[];
        foreach(self::RELAYS as $id=>[$ga,$name,$label]){
            $v=$verified?IAHLightingCatalog::value($id):[];$relays[]=$v;
            $states[]=['id'=>$id,'ga'=>$ga,'name'=>$label,'value'=>self::known($v,$now)?$v['value']:null,'updated'=>$v['updated']??0,
                'state'=>self::known($v,$now)?($v['value']?'EIN':'AUS'):'Unbekannt'];
        }
        $native=$verified?IAHLightingCatalog::value(self::NATIVE):[];
        $s=self::dualState($relays,$native,$now);
        if(!$verified)$s['reason']='Live-Identität von WLED und beiden KNX-Quellen prüfen; keine Teilzuordnung';
        $s['verified']=$verified;$s['sources']=$states;$s['instance']=self::INSTANCE;$s['nativeId']=self::NATIVE;
        $s['nativeUpdated']=$native['updated']??0;$s['nativeValue']=self::known($native,$now)?$native['value']:null;
        $s['state']=$s['value']===null?'Unbekannt':($s['value']?($s['partial']?'Teilweise EIN':'EIN'):'AUS');
        $s['controls']=$verified?self::controls():[];
        $s['commandGAs']=array_column(self::COMMANDS,0);
        return $s;
    }

    public static function switches(array $confirmed,int $now,?array $hall=null):array
    {
        // Old single-relay selection intentionally ignored. It may never hide F or E.
        unset($confirmed[self::INSTANCE]);
        $rows=IAHLightingReview108::switches($confirmed,$now);$hall??=self::hall($now);
        foreach($rows as &$row)if($row['instance']===self::INSTANCE){
            $row['ga']='1/4/80 + 1/4/81';$row['options']=[];$row['relayId']=0;
            $row['relayIds']=array_keys(self::RELAYS);
            $row['relay']=implode(' / ',array_map(static fn($v)=>$v['name'].': '.$v['state'],$hall['sources']));
            $row['relayAt']=max(array_column($hall['sources'],'updated'));
            $row['relayTime']=$row['relayAt']?date('d.m. H:i:s',$row['relayAt']):'Nie';
            $row['logical']=$hall['state'];$row['quality']=$hall['quality'];$row['result']=$hall['reason'];
            $row['candidateText']='E und F bestätigt; gemeinsame Schaltadressen 1/1/66 + 1/1/85';
            $row['topology']='Ein WLED, zwei KNX-Ausgänge, keine Einzelschaltung';
        }unset($row);
        return $rows;
    }

    /** Keep group commands and permissions. If a command is also used as its
     * own status, flag that value as unconfirmed until membership is verified. */
    public static function plan(array $p,callable $command,callable $verified,?callable $local=null,?callable $lVerified=null):array
    {
        $rows=IAHLightingCatalog::rows($p['catalog']);
        foreach(self::GROUPS as $id=>[$ga,$room,$title]){
            $matches=array_filter($rows,static fn($r)=>$r['kind']==='light'&&$r['room']===$room&&$r['title']===$title&&($r['ids']['command']??0)===$id);
            if(count($matches)!==1||!$command($id,$ga)){$p['notes'][]=$title.': Live-Schaltzuordnung abweichend; unverändert.';continue;}
            $row=reset($matches);$rule=$row['rule'];
            if($id===42*1000+565&&$local&&$lVerified&&$lVerified()&&($row['ids']['status']??0)===$id&&
                empty($rule['statusSources'])&&empty($rule['statusFeedbackId'])&&empty($rule['statusOutputId'])&&
                empty($rule['hueConsumers'])&&empty($rule['wledInstance'])){
                try{
                    $output=$local('LivingRoomLEntrance109',$title,0);
                    if($output<=0)throw new RuntimeException('Statusvariable fehlt');
                    $node=&$p['catalog'];foreach($row['path'] as $segment)$node=&$node[$segment];
                    $node['state']=$node['ai']['variables']['power']=$node['ai']['variables']['status']=$output;
                    $node['ai']['stateMapping']=['on'=>true,'off'=>false];
                    $node['lighting']=array_replace($rule,['statusCommandReliable'=>false,'statusMode'=>'all_on',
                        'statusSources'=>implode(',',[55*1000+702,56*1000+851]),'statusOutputId'=>$output,'statusPublishGA'=>'']);
                    unset($node);
                    $p['changes'][]=$title;
                    $p['notes'][]='Wohnzimmer L Eingang: beide ETS-Ausgänge bestätigt; separater lokaler Gesamtstatus, kein KNX-Schreiben.';
                    continue;
                }catch(Throwable $e){$p['notes'][]=$title.': '.$e->getMessage();}
            }
            if(($row['ids']['status']??0)!==$id||!empty($rule['statusSources'])||!empty($rule['statusFeedbackId'])||
                !empty($rule['hueConsumers'])||!empty($rule['wledInstance'])||!empty($rule['statusOutputId']))continue;
            $next=IAHLightingCatalog::setRule($p['catalog'],$row['path'],['statusCommandReliable'=>false]);
            if($next!==$p['catalog']){$p['catalog']=$next;$p['changes'][]=$title;}
        }
        $p['notes'][]='Lichtgruppen: eigene Schaltwerte sind keine Rückmeldungen; fehlende Mitgliedschaft bleibt offen.';
        $p['notes'][]=$verified()?'OG Gang WLED: beide Statusquellen bestätigt, ein Controller; lokale Auswertung automatisch im Lichtstatus.':'OG Gang WLED: Live-Zuordnung abweichend; keine automatische Statusbestätigung.';
        return $p;
    }

    private static function groupStateForEntrance():array
    {
        return IAHLightingReview108::groupState([55*1000+702,56*1000+851],[IAHLightingCatalog::class,'value']);
    }

    public static function groups(array $rows,array $special122=[]):array
    {
        $out=IAHLightingReview108::groups($rows);
        $evidence=self::groupEvidence();
        foreach($out as &$g){
            $cmd=$g['command'];$g['ga']=self::GROUPS[$cmd][0]??'';
            [$g['candidates'],$g['evidence']]=$evidence[$cmd]??['',''];
            if($cmd===42*1000+565&&self::lEntranceVerified()&&$g['sources']===implode(', ',[55*1000+702,56*1000+851])){
                $g['state']=self::groupStateForEntrance()['state'];
                $g['result']='Berechnet aus beiden ETS-Ausgängen; DPT2-Funktionswert + DPT1.';
            }elseif(isset($special122[$cmd])){
                $v=$special122[$cmd];$g['state']=$v['state'];$g['result']=$v['reason'];
                $g['sources']=implode(', ',array_column(array_filter($v['sources']??[],static fn($s)=>$s['verified']??false),'id'));
            }elseif($g['state']==='Unbekannt')$g['result']='Mitgliedschaft bestätigen; kein Schaltwert als Gesamtstatus.';
        }unset($g);
        return $out;
    }
}
