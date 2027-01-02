<?php
declare(strict_types=1);

final class RCCSceneForm128
{
    const HELP=[
        'room'=>'Ordnet die Szene einem Raum zu. Die Lampen dürfen auch aus anderen Räumen stammen. Raumübergreifend = keine feste Raumzuordnung.',
        'name'=>'Eindeutiger Name der Szene (maximal 90 Zeichen). Leer ist nicht zulässig.',
        'period'=>'Tag oder Nacht verwendet die zentrale KNX-Betriebsart. Immer erlaubt beide Betriebsarten.',
        'trigger'=>'Manuell: nur explizit starten. Bewegung: neue Bewegung. Uhrzeit: einmal zur Uhrzeit. Intervall: je Zeitfenster. Unter Lux-Grenze: beim Unterschreiten. Tag-/Nachtwechsel: beim Wechsel. Bei jedem Einschalten: bestätigtes AUS→EIN der Rückmeldung bzw. Versorgung.',
        'hold'=>'Minuten nach manuellem Szenenstart, in denen automatische überlappende Szenen gesperrt sind. 0 = keine Sperre. Standard 30.',
        'powerTrigger'=>'Nur für Bei jedem Einschalten: boolesche Rückmeldung, keine Schaltvariable auswählen. Keine/0 = automatisch Lampenstatus bzw. sämtliche KNX-Versorgungen einer Lampe.',
        'motion'=>'Optional als zusätzliche Bedingung; bei Neue Bewegung zwingend. Nicht zugeordnet = keine Bewegungsbedingung.',
        'lux'=>'Optional als zusätzliche Bedingung; bei Unter Lux-Grenze zwingend. Nicht zugeordnet = keine Helligkeitsbedingung.',
        'limit'=>'Bei zugeordnetem Luxsensor muss der Messwert unter dieser Grenze in Lux liegen. Bereich 1–200000, Standard 50. 0 nicht zulässig; zum Deaktivieren Luxsensor entfernen.',
        'clock'=>'Nur für Uhrzeit: lokale Uhrzeit im Format HH:MM (00:00–23:59). Standard 18:00.',
        'minutes'=>'Nur für Intervall: Abstand in Minuten, 1–1440, Standard 30. 0 ist nicht zulässig; anderen Auslöser wählen.',
        'rotation'=>'Gleicher nichtleerer Name fasst konkurrierende Szenen zu einer gemeinsamen Wechselgruppe zusammen. Leer = unabhängig.',
        'shuffle'=>'Bei Wechselgruppe: EIN = zufällig ohne direkte Wiederholung (wenn mehrere Szenen verfügbar); AUS = der Reihe nach. Ohne Gruppe nicht wirksam.',
        'button'=>'Optionale separate boolesche EIN-Impulsvariable des Glastasters. Keine/0 = kein direkter Taster-Auslöser. Nicht die Schalt- oder Statusvariable einer Ziellampe verwenden.',
        'alexa'=>'EIN = diese freigegebene PROD-Szene darf über Alexa gestartet werden. AUS = keine Alexa-Ausführung.',
        'enabled'=>'EIN = nach PROD-Übernahme ausführbar, sofern zentral freigegeben. AUS = Entwurf. EDIT-Livetest bleibt bewusst separat. Geänderte Lampen einer bereits freigegebenen Szene setzen die Freigabe zurück.',
        'instancePick'=>'Keine/0 = bisherige Kataloglampe verwenden. Andernfalls eine Symcon-Instanz aus dem Objektbaum auswählen. Unterstützte Lichtfunktionen werden aus den nativen Variablen und Profilen ermittelt. Vorhandene Katalog-Schaltwege haben Vorrang.',
        'supplyRef'=>'Nur neue direkte Instanzen: bestätigte separate KNX-Lichtstatus-Rückmeldung. Leer = dauerhaft versorgt oder extern eingeschaltet. Diese Auswahl schaltet keine KNX-Versorgung ein.',
        'instanceConfirmed'=>'Nur neue direkte Instanzen: bestätigen, dass die Instanz zur gewählten Versorgung gehört, alle betroffenen Verbraucher bekannt sind und keine unerkannte Bad-/Duschschutzgruppe betroffen ist. Aus = keine Freigabe.',
        'transitionMs'=>'Hue-Übergang in Millisekunden. 0 = vorgegebenen Übergang nicht ändern; 1–60000 = Übergang setzen, wenn die Instanz diese Funktion unterstützt.',
        'target'=>'Konkretes Ziel aus den geprüften Katalog-Schaltwegen. Lampen können aus unterschiedlichen Räumen stammen. Verfügbare Funktionen stehen im Namen.',
        'type'=>'Nur die gewählte Aktion ist wirksam. EIN/AUS schaltet; Dimmen setzt Prozent; Farbe/Weiß/Effekt ggf. zusätzlich Prozent; WLED-Preset übernimmt das Preset unverändert und sendet kein vorheriges EIN. Damit Licht angeht, muss EIN im WLED-Preset gespeichert sein. Bei ausgeschalteter KNX-Versorgung gelten bis zur Erreichbarkeit die Startwerte des Geräts.',
        'percent'=>'0 = unverändert bei Farbe, Farbtemperatur und Effekt; beim Dimmen 1–100 erforderlich. EIN/AUS und Preset ignorieren diesen Wert.',
        'color'=>'Nur bei Aktion Farbe. RGB-Farbe, Schwarz (0) ist eine echte Farbe, nicht AUS. Andere Aktionen ignorieren den Wert.',
        'ct'=>'Nur bei Farbtemperatur: 153–500 Mired; kleinere Werte kälter, größere wärmer. Standard 370, 0 nicht zulässig.',
        'preset'=>'Nur bei WLED-Preset: gespeicherte Presetnummer 1–250. Standard 1, 0 nicht zulässig. Helligkeit/Farbe werden nicht separat überschrieben.',
        'effect'=>'Nur bei WLED-Effekt: Effektindex 0–255. 0 = Effektindex 0, kein Deaktivieren der Szene.',
        'offAfter'=>'0 = kein automatisches AUS. 5–3600 Sekunden nach Ausführung bzw. bestätigtem Preset. Nur ungeschützte Hue/WLED-Ziele; keine gemeinsame KNX-Versorgung abschalten. Bei neuer Szene oder geänderter Rückmeldung wird abgebrochen.',
        'wledAddress'=>'Lokale IPv4 des exakt ausgewählten WLED-Controllers (z. B. aus der WLED-App); leer = keine echte Preset-Bestätigung, konservative Startwartezeit. Nur lesender Zugriff auf /json/state; bei Abweichung höchstens zwei Wiederholungen über Symcon.',
        'rebind'=>'Nur aktivieren, wenn die neue Zuordnung fachlich geprüft wurde. Übernimmt die aktuell ermittelte Zielsignatur beim Speichern.'
    ];
    /** Display only. The option value and the persisted catalog reference never change. */
    public static function objectCaption(string $name,int $id):string
    {
        return $id>0?'#'.$id.' · '.$name:$name.' · keine Objekt-ID';
    }
    public static function catalogOption(string $ref,array $row):array
    {
        $kind=$row['kind'];
        $id=(int)($row['ids'][$kind==='light'?'command':$kind]??0);
        if($kind==='light'&&!$id)$id=(int)($row['ids']['status']??0);
        return ['caption'=>self::objectCaption($row['roomLabel'].' / '.$row['title'],$id),'value'=>$ref];
    }
    public static function targetCaption(array $t):string
    {
        $id=(int)($t['instance']??$t['ids']['power']??$t['ids']['dim']??$t['ids']['hueScene']??0);
        return self::objectCaption($t['name'],$id).' · '.implode(', ',IAHSceneInstance130::capabilities($t));
    }
    public static function help(string $key,string $label):array
    {
        return ['type'=>'PopupButton','caption'=>'?','width'=>'36px','popup'=>['caption'=>$label,'items'=>[['type'=>'Label','caption'=>self::HELP[$key]]]]];
    }
    public static function field(string $key,string $label,array $edit):array
    {
        return ['type'=>'RowLayout','items'=>[$edit+['name'=>$key,'caption'=>$label,'width'=>'250px'],self::help($key,$label)]];
    }
    public static function rgb(mixed $value):int
    {
        if(is_int($value)&&$value>=0&&$value<=0xffffff)return $value;
        if(is_string($value)&&preg_match('/^#?[a-f0-9]{6}$/iD',$value))return (int)hexdec(ltrim($value,'#'));
        throw new RuntimeException('Farbe muss ein RGB-Wert sein');
    }
    public static function lampRows(array $lamps):array
    {
        $rows=[];
        foreach($lamps as $uid=>$l){
            $l['uid']=(string)$uid;$l['rebind']=false;$l['offAfter']??=0;$l['wledAddress']??='';$l['instancePick']??=0;$l['supplyRef']??='';$l['instanceConfirmed']??=false;$l['transitionMs']??=0;
            $l['color']=self::rgb($l['color']??0);
            unset($l['signature']);$rows[]=$l;
        }
        return $rows;
    }

    /** Normalize only the submitted settings; never accept an arbitrary
     * signature from the frontend or silently refresh an old binding. */
    public static function saveLamps(array $input,array $existing,array $targets,?array $catalogRows=null):array
    {
        $out=[];
        foreach($input as $l){
            IAHDynamicScenes126::check(is_array($l),'Lampenzeile ungültig');
            $uid=$l['uid']??'';
            if($uid==='')$uid='l'.bin2hex(random_bytes(5));
            else IAHDynamicScenes126::check(is_string($uid)&&isset($existing[$uid]),'Lampe nicht mehr vorhanden');
            IAHDynamicScenes126::check(!isset($out[$uid]),'Lampenzeile doppelt');
            $old=$existing[$uid]??[];
            $target=$l['target']??'';
            $instance=$l['instancePick']??0;$direct=[];
            if($instance!==0){
                IAHDynamicScenes126::check(is_int($instance)&&$instance>0&&$catalogRows!==null,'Instanzauswahl ungültig');
                $supply=$l['supplyRef']??'';$confirmed=$l['instanceConfirmed']??false;
                IAHDynamicScenes126::check(is_string($supply)&&is_bool($confirmed),'Instanzzuordnung ungültig');
                [$target,$resolved]=IAHSceneInstance130::target($instance,$supply,$confirmed,$catalogRows,$targets);
                $targets[$target]=$resolved;
                if(!empty($resolved['direct130']))$direct=['instancePick'=>$instance,'supplyRef'=>$supply,'instanceConfirmed'=>$confirmed];
            }
            $sameTarget=($old['target']??null)===$target&&!($l['rebind']??false);
            IAHDynamicScenes126::check(is_string($target)&&($sameTarget||isset($targets[$target])),'Ziel nicht verfügbar');
            $entry=['uid'=>$uid,'target'=>$target,'type'=>$l['type']??'on','percent'=>$l['percent']??0,
                'color'=>self::rgb($l['color']??0),'ct'=>$l['ct']??370,'preset'=>$l['preset']??1,'effect'=>$l['effect']??0];
            foreach(['offAfter'=>0,'wledAddress'=>'','transitionMs'=>0] as $k=>$default){
                $value=$l[$k]??$old[$k]??$default;
                if($value!==$default||array_key_exists($k,$old))$entry[$k]=$value;
            }
            $entry+=$direct;
            $entry['signature']=$sameTarget?($old['signature']??''):$targets[$target]['signature'];
            // Keep the existing representation when the numeric RGB value did
            // not change, except when correcting a legacy integer RGB action.
            $sameColor=$old&&self::rgb($old['color']??0)===$entry['color'];
            if($entry['type']==='rgb')$entry['color']=sprintf('#%06X',$entry['color']);
            elseif($sameColor)$entry['color']=$old['color'];
            $out[$uid]=$entry;
        }
        return $out;
    }

    public static function sceneState(array $scene,?array $prod):string
    {
        return $prod===null?'Neu in EDIT':($prod===$scene?'Synchron':'Geändert in EDIT');
    }
}
