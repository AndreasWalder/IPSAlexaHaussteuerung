<?php
declare(strict_types=1);

/** Passive snapshots. Read cached values only, never ask a device for an update. */
final class IAHHouseHealth
{
    private const CHECK='{9BC98F5F-A5F1-7980-D9C9-11C29B64F288}';
    private const ADDRESS='{CB197E50-273D-4535-8C91-BB35273E3CA5}';
    private const GATEWAY='{A5F663AB-C400-4FE5-B207-4D67CC030564}';
    private const SOCKET='{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}';
    private const HOME='{F29DF312-A62E-9989-1F1A-0D1E1D171AD3}';

    public static function overview(string $html):array
    {
        $text=preg_replace('~<(style|script)\\b[^>]*>.*?</\\1>~is','',$html);
        $text=preg_replace('~<br\\s*/?>|</tr>|</p>~i',"\n",str_ireplace('</td>',"\t",$text));
        $text=html_entity_decode(strip_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $lines=[];
        foreach(preg_split('/\\R/u',$text)?:[] as $line){
            $line=trim(str_replace("\xc2\xa0",' ',$line));
            if($line==='')continue;
            $lines[]=preg_match('/password|passwort|bearer|api.?key|authorization|cookie|secret|token|https?:\\/\\//i',$line)
                ?'[vertrauliche Zeile ausgeblendet]':IAHUnifiedHouseDiagnostics::redact($line);
        }
        return $lines;
    }

    public static function integrity():array
    {
        $checks=[];
        foreach(IPS_GetInstanceListByModuleID(self::CHECK) as $id){
            try{
                $read=static fn($ident)=>IAHUnifiedHouseDiagnostics::variable($id,$ident);
                $html=(string)$read('Overview');
                $checks[$id]=['at'=>$read('LastUpdate'),'errors'=>$read('ErrorCount'),'warnings'=>$read('WarnCount'),
                    'info'=>$read('InfoCount'),'moduleErrors'=>IPS_GetProperty($id,'modulstatus_as_error'),
                    'overview'=>self::overview($html),'available'=>$html!==''];
            }catch(Throwable $e){$checks[$id]=['available'=>false];}
        }
        return $checks;
    }

    public static function classification(int $status,bool $expectedOff):string
    {
        if($status>=200)return 'error';
        if($status===104)return $expectedOff?'expected_off':'inactive_review';
        if($status===102)return $expectedOff?'unexpected_active':'active';
        return 'transition_or_unknown';
    }

    public static function freshness(int $updated,int $pollMs,int $now):array
    {
        $age=$now-$updated;
        $limit=$pollMs>0?max(60,(int)ceil(3*$pollMs/1000)):null;
        $state=match(true){
            !$limit=>'not_polled',$updated<=0=>'never',$age<0=>'clock_error',$age>$limit=>'stale',default=>'recent'
        };
        return ['updated'=>$updated,'pollMs'=>$pollMs,'maxAge'=>$limit,'state'=>$state];
    }

    private static function version(string $module):array
    {
        $library=IPS_GetModule($module)['LibraryID']??'';
        if(!$library||!in_array($library,IPS_GetLibraryList(),true))return [];
        return array_intersect_key(IPS_GetLibrary($library),array_flip(['Name','Build','Version']));
    }

    public static function scan(array $controller,int $now):array
    {
        $off=[];$known=[];$rows=[];$counts=[];$missing=[];$meters=[];$sources=[];$devices=[];$versions=[];
        if(($controller['houseTransfer']??'')==='manual'){
            foreach($controller['legacyControllers']['items']??[] as $item)
                if(($item['matches']??false)&&($item['enabled']??null)===false)$off[$item['instance']]=true;
        }
        foreach(IPS_GetInstanceList() as $id){
            try{
                $info=IPS_GetInstance($id);
                $module=strtoupper($info['ModuleInfo']['ModuleID']??'');
                $name=$info['ModuleInfo']['ModuleName']??'';
                $status=(int)($info['InstanceStatus']??0);
                $parent=(int)($info['ConnectionID']??0);
                $expected=isset($off[$id])&&$module==='{538F6461-5410-4F4C-91D3-B39122152D56}';
                if($module===self::SOCKET&&IPS_GetProperty($id,'Open')===false)$expected=true;
                $state=self::classification($status,$expected);
                $counts[$state]=($counts[$state]??0)+1;
                $row=['id'=>$id,'module'=>$name,'status'=>$status,'state'=>$state,'connection'=>$parent];
                if($state!=='active'||in_array($module,[self::ADDRESS,self::GATEWAY,self::SOCKET,self::HOME],true)
                    ||preg_match('/patami|alexa|util control|integrity check/i',$name)){
                    $row['name']=IPS_GetName($id);
                    if($state!=='active')$rows[]=$row;
                    if($module===self::SOCKET||$module===self::GATEWAY)$known[$id]=$row;
                    if($module===self::ADDRESS){
                        $poll=(int)IPS_GetProperty($id,'Poller');
                        $values=[];
                        foreach(IPS_GetChildrenIDs($id) as $child){
                            if(!IPS_VariableExists($child))continue;
                            $values[$child]=self::freshness((int)IPS_GetVariable($child)['VariableUpdated'],$poll,$now);
                        }
                        $meters[$id]=$row+['values'=>$values];
                    }
                    if($module===self::HOME){
                        foreach(['OperationState','PowerState','RemoteControlActive','SelectedProgram'] as $ident){
                            $var=IAHUnifiedHouseDiagnostics::child($id,$ident);
                            if($var&&IPS_VariableExists($var))$row['values'][$ident]=['value'=>GetValue($var),'updated'=>IPS_GetVariable($var)['VariableUpdated']];
                        }
                        $devices[]=$row;
                    }
                    if(preg_match('/patami|alexa|util control|integrity check/i',$name)||$state==='error'){
                        $row['library']=$versions[$module]??=self::version($module);
                        $sources[]=$row;
                    }
                }
            }catch(Throwable $e){$missing[]=$id;}
        }
        $paths=[];
        foreach($meters as $id=>$row){
            $gateway=$row['connection'];
            $gw=$known[$gateway]??null;
            $io=$known[$gw['connection']??0]??null;
            $paths[$gateway]??=['gateway'=>$gw,'io'=>$io,'connectionState'=>!$gw||!$io?'unknown':
                ($gw['status']===102&&$io['status']===102?'active':'check_connection'),'addresses'=>[]];
            $paths[$gateway]['addresses'][$id]=$row;
            foreach($row['values'] as $var=>$value){
                $status=$value['state'];
                $paths[$gateway]['freshness'][$status]=($paths[$gateway]['freshness'][$status]??0)+1;
            }
        }
        return ['at'=>$now,'counts'=>$counts,'exceptions'=>$rows,'unreadable'=>$missing,'sources'=>$sources,
            'modbus'=>$paths,'homeConnect'=>$devices,'scope'=>'Momentaufnahme. Inaktiv erfordert Prüfung, Status 102 bestätigt keine erfolgreiche Abfrage.'];
    }
}
