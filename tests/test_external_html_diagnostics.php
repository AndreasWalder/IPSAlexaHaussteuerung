<?php
declare(strict_types=1);
require dirname(__DIR__).'/IPSAlexaHaussteuerung/resources/helpers/ExternalHtmlProbe.php';
function hd(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$valid=iah_html_diag_uri('https://example.org/hook/icons?f=alexa-shell.html&token=MYSECRET');
hd($valid['https']&&$valid['hasQuery']&&$valid['valid'],'HTTPS shell parsed');
hd(!array_key_exists('host',$valid)&&!array_key_exists('query',$valid),'Sensitive URL components not disclosed');
hd(!iah_html_diag_uri('http://example.org/')['https'],'HTTP recognized as not Alexa-compatible');
$raw=tempnam(sys_get_temp_dir(),'iah-html-');
if($raw===false)throw new RuntimeException('temp unavailable');
file_put_contents($raw,'<!doctype html><html><head></head><body><iframe src="http://local"></iframe></body></html>');
try{
    $fake=static function(string $uri):array{
        $blocked=str_contains($uri,'target');
        return [
            'attempted'=>true,'status'=>$blocked?403:200,'curlCode'=>0,
            'contentType'=>$blocked?'text/html':'text/html',
            'xFrameOptions'=>$blocked?'SAMEORIGIN':'absent',
            'cspFrameAncestors'=>$blocked?'self_or_mixed':'absent',
            'cspFrameSrc'=>'absent','uri'=>iah_html_diag_uri($uri),
            'looksHtml'=>true
        ];
    };
    $data=iah_html_diag_analyse([
        'externalKey'=>'kamera','pageType'=>'wfc_item','instanceId'=>123,
        'baseUrl'=>'https://example.org?password=SECRET1',
        'shellUrl'=>'https://example.org/hook/icons?f=alexa-shell.html&token=SECRET2',
        'targetUrl'=>'https://webfront.example.net/target?password=SECRET3',
        'localShell'=>$raw,'aplSupported'=>true,'htmlSupported'=>false
    ],$fake);
    hd($data['localShellPresent'] && $data['localShellHasIframe'],'Local HTML shell scanned');
    hd($data['shellAndTargetSameOrigin']===false,'Cross-origin embed recognized without revealing host');
    hd(in_array('device_reports_no_html_support',$data['warnings'],true),'HTML support distinct from APL');
    hd(in_array('target_unauthorized',$data['warnings'],true),'HTTP 403 recognized');
    hd(in_array('target_iframe_restricted_by_xframe',$data['warnings'],true),'X-Frame-Options recognized');
    hd(in_array('target_iframe_possible_csp_frame_ancestors_block',$data['warnings'],true),'CSP recognized');
    hd($data['clientSideObserved']===false,'Do not claim Alexa browser was tested');
    $saved=json_encode($data,JSON_THROW_ON_ERROR);
    foreach(['SECRET1','SECRET2','SECRET3','example.org','password=','token='] as $secret)
        hd(!str_contains($saved,$secret),'Sensitive URL must not be logged: '.$secret);
    $noFile=iah_html_diag_analyse([
        'externalKey'=>'energie','localShell'=>'/path/does/not/exist.html',
        'baseUrl'=>'http://192.168.0.1/','shellUrl'=>'http://192.168.0.1/shell',
        'targetUrl'=>'http://192.168.0.1/target'
    ],static function(string $url):array{return [
        'attempted'=>false,'status'=>0,'curlCode'=>0,
        'xFrameOptions'=>'absent','cspFrameAncestors'=>'absent','cspFrameSrc'=>'absent','contentType'=>'missing'
    ];});
    hd(in_array('shell_requires_https',$noFile['warnings'],true),'HTTP shell flagged');
    hd(in_array('local_shell_file_not_found_at_user_icons',$noFile['warnings'],true),'Missing shell flagged');
    hd(iah_html_diag_same_origin('https://example.org/shell?a=secret',
        'https://example.org/frame?password=secret'),'Same origin ignores query');
    hd(!iah_html_diag_same_origin('https://example.org/shell',
        'https://other.example.org/frame'),'Different hosts are cross-origin');
    hd(!iah_html_diag_same_origin('https://example.org/shell',
        'http://example.org/frame'),'HTTP and HTTPS must differ');
    hd(iah_html_diag_analyse(['externalKey'=>'licht'])['error']==='invalid_external_key',
        'HTML probe is only for supported diagnostic routes');
    $tile=iah_html_diag_analyse([
        'externalKey'=>'kacheltest', 'pageType'=>'external_url',
        'baseUrl'=>'https://example.org', 'shellUrl'=>'https://example.org/diagnose',
        'targetUrl'=>'https://example.org/tile/',
        'localShell'=>$raw
    ], $fake);
    hd(($tile['key']??null)==='kacheltest', 'Server probe accepts Kacheltest');
    hd($tile['shellAndTargetSameOrigin']===true, 'Tile iframe same-origin shell');
} finally { @unlink($raw); }

$renderer=file_get_contents(dirname(__DIR__).'/IPSAlexaHaussteuerung/resources/renderers/Route_allRenderer.php');
$module=file_get_contents(dirname(__DIR__).'/IPSAlexaHaussteuerung/module.php');
$entry=file_get_contents(dirname(__DIR__).'/IPSAlexaHaussteuerung/resources/action_entry.php');
hd(str_contains($renderer,"ExternalHTML.probeQueued"),'Asynchronous renderer dispatch logged');
hd(str_contains($renderer,"IPS_RunScriptEx("),'Nonblocking probe (no Alexa-response latency)');
hd(str_contains($renderer,"ExternalHTML.directive"),'HTML.Start directive logged');
hd(str_contains($module,"'externalHtmlProbeScript'"),'Helper installed');
hd(str_contains($module,"'iahHtmlHistory'"),'Copyable HTML diagnostic history installed');
hd(str_contains($module,'patchActionScriptExternalHtmlMetadata((int) $id)'),'Legacy Action migrated');
hd(str_contains($entry,"'htmlSupported'   =>"),'HTML capability passed');
hd(str_contains($entry,"ExternalHTML.clientEvent"),'Sanitized HTML.Message telemetry');
hd(str_contains($renderer,"alexa-diagnostic-shell.html"),'Kamera/Energie diagnostic shell selected');
hd(str_contains($renderer,"/hook/iah-alexa-shell?"),'Isolated shell webhook used by renderer');
hd(str_contains($renderer,"'route' => " . '$externalKey'),'Route identity forwarded to shell');
hd(str_contains($module,"ensureExternalHtmlBrowserDiagnostics"),'Browser diagnostics auto-installed');
hd(str_contains($module,"'iahHtmlBrowserHistory'"),'Copyable browser event history created');
hd(str_contains($module,"/hook/iah-alexa-html-debug"),'Browser callback webhook configured automatically');
hd(str_contains($module,"/hook/iah-alexa-shell"),'Missing icons webhook configured automatically');
hd(str_contains($module,"hook_exists_external"),'Existing third-party hooks must not be overwritten');
$shell=file_get_contents(dirname(__DIR__).'/IPSAlexaHaussteuerung/resources/html/alexa-diagnostic-shell.html');
$receiver=file_get_contents(dirname(__DIR__).'/IPSAlexaHaussteuerung/resources/helpers/ExternalHtmlBrowserReceiver.php');
hd(str_contains($shell,"shell_boot") && str_contains($shell,"iframe_timeout"),'Browser bootstrap and timeout telemetry');
hd(str_contains($shell,"'/hook/iah-alexa-html-debug'"),'Client reports to local WebHook');
hd(str_contains($receiver,"hash_equals("),'Browser callback authenticates token');
foreach (token_get_all($receiver) as $token) {
    hd(!is_array($token) || $token[0] !== T_EXIT,
        'WebHook returns normally so Symcon does not mark successful callbacks as failed');
}
$icons=file_get_contents(dirname(__DIR__).'/IPSAlexaHaussteuerung/resources/helpers/WebHookIcons.php');
hd(str_contains($icons,"ExternalHTML.shellDelivery"),'Shell request delivery is logged without URLs');
hd(str_contains($receiver,'array_slice($rows, -100)'),'Browser event history bounded to 100');
hd(!str_contains($receiver, '$input[' . chr(39) . 'src' . chr(39) . ']'), 'Browser diagnostic cannot store iframe URL');
// Run the installed registration block against the reported stale WebHook targets.
function IPS_ObjectExists(int $id): bool
{
    return in_array($id, $GLOBALS['htmlHookLiveObjects'], true);
}
function IPS_SetProperty(int $id, string $property, string $value): void
{
    hd($id === 1 && $property === 'Hooks', 'Only WebHook Control hooks are written');
    $GLOBALS['htmlHookWrite'] = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
}
function IPS_ApplyChanges(int $id): void { $GLOBALS['htmlHookApplyCount']++; }
function IPS_LogMessage(string $sender, string $message): void { $GLOBALS['htmlTestLogs'][] = $message; }

$setupStart = strpos($module, 'private function ensureExternalHtmlBrowserDiagnostics(');
$registrationStart = strpos($module, '        $changed = false;', $setupStart);
$registrationEnd = strpos($module, "\n    }\n\n    /**", $registrationStart);
hd($setupStart !== false && $registrationStart !== false && $registrationEnd !== false,
    'Actual module WebHook registration found');
$registration = substr($module, $registrationStart, $registrationEnd - $registrationStart);
$runRegistration = function (array $hooks, array $live) use ($registration): array {
    $control = 1;
    $icons = 38595;
    $receiver = 21437;
    $tileCredential = 43370;
    $musicArtwork = 43371;
    $GLOBALS['htmlHookLiveObjects'] = array_merge([$icons, $receiver, $tileCredential, $musicArtwork, $this->InstanceID], $live);
    $GLOBALS['htmlHookWrite'] = null;
    $GLOBALS['htmlHookApplyCount'] = 0;
    eval($registration);
    return [$hooks, $GLOBALS['htmlHookApplyCount']];
};
$runRegistration = $runRegistration->bindTo((object)['InstanceID'=>45678]);
$broken = [
    ['Hook'=>'/hook/iah-alexa-icons', 'TargetID'=>18471],
    ['Hook'=>'/hook/iah-alexa-shell', 'TargetID'=>18471],
    ['Hook'=>'/hook/iah-alexa-html-debug', 'TargetID'=>21437],
    ['Hook'=>'/hook/iah-alexa-tile-credential', 'TargetID'=>43370],
    ['Hook'=>'/hook/icons', 'TargetID'=>18471],
    ['Hook'=>'/hook/iah-hausmusik-art.jpg', 'TargetID'=>43371],
    ['Hook'=>'/hook/iah-visu-45678', 'TargetID'=>45678],
];
[$fixed, $applied] = $runRegistration($broken, []);
$targets = array_column($fixed, 'TargetID', 'Hook');
hd($targets['/hook/iah-alexa-icons'] === 38595 && $targets['/hook/iah-alexa-shell'] === 38595
    && $targets['/hook/icons'] === 18471 && $targets['/hook/iah-hausmusik-art.jpg'] === 43371 && count($fixed) === count($broken) && $applied === 1,
    'Both deleted icon targets are repaired in place while the generic hook is preserved');
[$again, $applied] = $runRegistration($fixed, []);
hd($again === $fixed && $applied === 0, 'Repeated module apply does not duplicate or rewrite correct hooks');
[$foreign, $applied] = $runRegistration($broken, [18471]);
hd($foreign === $broken && $applied === 0, 'Existing targets owned by another handler are preserved');
[$new, $applied] = $runRegistration([], []);
hd(count($new) === 6 && array_column($new,'TargetID','Hook')['/hook/iah-visu-45678'] === 45678 && $applied === 1 && array_column($new,'TargetID','Hook')['/hook/iah-hausmusik-art.jpg'] === 43371,
    'Fresh setup registers all six dedicated hooks including Hausmusik artwork');
$invalid = $fixed;
$invalid[2]['TargetID'] = 0;
$invalid[3]['TargetID'] = 12345;
$invalid[5]['TargetID'] = 0;
[$fixedInvalid, $applied] = $runRegistration($invalid, []);
hd($fixedInvalid === $fixed && $applied === 1, 'Unset and deleted diagnostic, credential and artwork handlers are repaired too');


/** Exercise the installed Action stage after APL tile/voice route selection. */
function htmlActionBlock(string $source, string $marker): string
{
    $pattern = '/^[ \\t]*\\/\\/ ' . preg_quote($marker, '/') . '_BEGIN\\R.*?^[ \\t]*\\/\\/ ' .
        preg_quote($marker, '/') . '_END(?=\\r?$)/ms';
    hd(preg_match_all($pattern,$source,$matches) === 1, 'Unique Action marker: '.$marker);
    return $matches[0][0];
}
$normalizer=htmlActionBlock($entry,'IAH_EXTERNAL_ROUTE_V1');
$normalize=static function(?string $__route, ?string $selected, array $externalPages, array $rendererDomainMap=[]) use ($normalizer): array {
    eval($normalizer);
    return [$__route,$selected];
};
$externalPages=[
    'energie'=>['title'=>'Energie'], 'kamera'=>['title'=>'Kamera'],
    'pool'=>['title'=>'Pool'], 'licht'=>['title'=>'conflict'], 'main_launch'=>['title'=>'conflict'],
    'kacheltest'=>['title'=>'conflict'], 'sicherheit'=>['title'=>'conflict']
];
foreach(['energie','kamera','pool'] as $name){
    hd($normalize($name,null,$externalPages)===['external',$name], 'Late tile/voice route resolved: '.$name);
    hd($normalize($name,'kamera',$externalPages)===['external',$name], 'Late selection supersedes stale external key');
}
hd($normalize('external','kamera',$externalPages)===['external','kamera'],'Legacy explicit external route preserved');
hd($normalize('main_launch','kamera',$externalPages)[0]==='main_launch','Back/home keeps main route');
hd($normalize('licht',null,$externalPages)[0]==='licht','Static renderer not overwritten');
hd($normalize('kacheltest',null,$externalPages)[0]==='kacheltest','Special tile test not overwritten');
hd($normalize('sicherheit',null,$externalPages,['sicherheit'=>[]])[0]==='sicherheit','Dynamic internal renderer not overwritten');
hd($normalize('unconfigured',null,$externalPages)[0]==='unconfigured','Unknown route not redirected');

/** Run the real renderer with synthetic configuration and no live Symcon actions. */
function IPS_RunScriptWaitEx(int $id,array $args): mixed
{
    if (($GLOBALS['htmlStubOutput']??null) instanceof Throwable) throw $GLOBALS['htmlStubOutput'];
    return $GLOBALS['htmlStubOutput']??'{"speech":"internal"}';
}
$runRenderer=static function(array $payload):array {
    $_IPS=['payload'=>json_encode($payload,JSON_THROW_ON_ERROR)];
    ob_start();
    try {
        include dirname(__DIR__).'/IPSAlexaHaussteuerung/resources/renderers/Route_allRenderer.php';
        return json_decode((string)ob_get_contents(),true,512,JSON_THROW_ON_ERROR);
    } finally { ob_end_clean(); }
};
$basePayload=[
    'V'=>['pageMappings'=>[
        'energie'=>['type'=>'wfc_item','value'=>'item_energy'],
        'kamera'=>['type'=>'wfc_item','value'=>'item_camera'],
        'pool'=>['type'=>'external_url','value'=>'https://target.example.org/pool']
    ],'Passwort'=>'SECRETpass','StartPage'=>'','InstanceID'=>0,'WfcId'=>0],
    'externalPages'=>$externalPages,
    'baseUrl'=>'https://shell.example.org','token'=>'SECRETtoken','aplSupported'=>true
];
foreach(['energie','kamera','pool'] as $name) {
    $result=$runRenderer(array_replace($basePayload,['route'=>$name]));
    hd(($result['ok']??false)===true && $result['route']==='external','Real renderer accepts bare route: '.$name);
    $directive=$result['data']['directives'][0];
    hd($directive['type']==='Alexa.Presentation.HTML.Start','Actual HTML.Start returned: '.$name);
    parse_str((string)parse_url($directive['request']['uri'],PHP_URL_QUERY),$query);
    hd(($query['route']??'')===$name,'Shell receives correct page key');
    hd(($query['f']??'')===($name==='pool'?'alexa-shell.html':'alexa-diagnostic-shell.html'),'Correct shell type');
}
$legacy=$runRenderer(array_replace($basePayload,['route'=>'external','externalKey'=>'kamera']));
hd(($legacy['ok']??false)===true,'Explicit legacy external route still works');
$missing=$basePayload;$missing['V']['pageMappings']=[];
$missing['route']='energie';
hd(($runRenderer($missing)['err']??'')==='missing page mapping','Missing mapping remains distinguishable');
$unknown=$runRenderer(array_replace($basePayload,['route'=>'unconfigured']));
hd(($unknown['ok']??true)===false && $unknown['err']==='unknown route: unconfigured','Unconfigured route remains failure');
$internal=$runRenderer(array_replace($basePayload,['route'=>'licht','S'=>['RENDER_LICHT'=>7]]));
hd(($internal['ok']??false)===true && $internal['route']==='licht','Static internal renderer still used');
$dynamic=$runRenderer(array_replace($basePayload,['route'=>'sicherheit',
    'S'=>['RENDER_GERAETE'=>7],'CFG'=>['rendererDomains'=>[['route'=>'sicherheit','roomDomain'=>'devices']]]]));
hd(($dynamic['ok']??false)===true && $dynamic['route']==='sicherheit','Configured internal renderer fallback wins collision');
$fromMapping=$basePayload;unset($fromMapping['externalPages']);$fromMapping['route']='energie';
hd(($runRenderer($fromMapping)['ok']??false)===true,'Renderer reconstructs catalog from page mapping for older callers');

class TellResponse { public static function CreatePlainText(string $text): string {return $text;} }
$resultBlock=htmlActionBlock($entry,'IAH_EXTERNAL_RENDER_RESULT_V1');
$checkError=static function(mixed $output,string $reason) use ($resultBlock):void {
    $GLOBALS['htmlStubOutput']=$output;
    $GLOBALS['htmlTestLogs']=[];
    $S=['ROUTE_ALL'=>7];$payload=[];$JSON=JSON_UNESCAPED_SLASHES;
    $__route='external';$selected='kamera';
    $reply=eval($resultBlock);
    hd($reply==='Fehler beim Rendern.','User receives friendly error');
    $log=implode("\n",$GLOBALS['htmlTestLogs']);
    hd(str_contains($log,'Render.error') && str_contains($log,'"externalKey":"kamera"')
        && str_contains($log,'"reason":"'.$reason.'"'),'Exact safe reason and page key logged');
    hd(!str_contains($log,'SECRET'),'Renderer output not included in log');
    unset($GLOBALS['htmlStubOutput']);
};
$checkError('{"ok":false,"err":"missing page mapping"}','missing_page_mapping');
$checkError('{"ok":false,"err":"missing external config"}','missing_external_config');
$checkError('{"ok":false,"err":"unknown route: SECRET"}','unknown_route');
$checkError('Warning SECRET','invalid_json_result');
$checkError('', 'empty_or_nonstring_result');
$checkError(new RuntimeException('SECRET'),'renderer_script_exception');
$checkError('{"ok":false,"err":"https://SECRET"}','renderer_not_ok');
hd(str_contains($module,'patchActionScriptExternalRoute((int)$id)'),'Existing Action installation migrates late routing');

$start=strpos($module,'    private function patchActionScriptExternalRoute(');
$end=strpos($module,'    private function patchActionScriptAiStatusPage(',$start);
hd($start!==false && $end!==false,'Exact Action migration found');
$method=substr($module,$start,$end-$start);
$method=str_replace('__DIR__',var_export(dirname(__DIR__).'/IPSAlexaHaussteuerung',true),$method);
function IPS_SetScriptContent(int $id,string $content):void {
    $GLOBALS['htmlActionSource']=$content;
    $GLOBALS['htmlActionWrites']++;
}
eval('class HtmlActionMigrationTest {
    public function run():void {$this->patchActionScriptExternalRoute(7);}
    private function getScriptContent(int $id):string {return $GLOBALS["htmlActionSource"];}
    private function createNavigationCatalogBackup(int $id,string $reason,string $source):int {
        hd($source===$GLOBALS["htmlActionSource"],"Backup captures original customized Action");
        $GLOBALS["htmlActionBackups"]++;
        return 8;
    }
'.$method.'}');
$legacyAction= <<<'PHP'
<?php
function customAction() {
        // locally customised code must remain
        $__route = 'kamera';
        // --------- Lazy rooms nur wenn benötigt ---------
            $res = json_decode(IPS_RunScriptWaitEx($S['ROUTE_ALL'], ['payload'=>json_encode($payload, $JSON)]), true);

            if (!is_array($res) || empty($res['ok'])) {
                // IAH_LAST_ALEXA_RENDER_ERROR_BEGIN
                if (isset($iahLastOutcome)) $iahLastOutcome((string)$__route, 'Fehler beim Rendern.', 'Fehler');
                // IAH_LAST_ALEXA_RENDER_ERROR_END
                return TellResponse::CreatePlainText('Fehler beim Rendern.');
            }
}
PHP;
$GLOBALS['htmlActionSource']=$legacyAction;
$GLOBALS['htmlActionWrites']=0;$GLOBALS['htmlActionBackups']=0;
$migration=new HtmlActionMigrationTest();
$migration->run();
hd($GLOBALS['htmlActionWrites']===1 && $GLOBALS['htmlActionBackups']===1,
    'Legacy customized Action is actually migrated with a backup');
hd(str_contains($GLOBALS['htmlActionSource'],$normalizer)
    && str_contains($GLOBALS['htmlActionSource'],$resultBlock)
    && str_contains($GLOBALS['htmlActionSource'],'locally customised code must remain'),
    'Both exact new blocks inserted and custom code preserved');
$migration->run();
hd($GLOBALS['htmlActionWrites']===1 && $GLOBALS['htmlActionBackups']===1,
    'Action migration is idempotent');
$GLOBALS['htmlActionSource']=str_replace('Lazy rooms nur wenn benötigt','custom anchor',$legacyAction);
$migration->run();
hd($GLOBALS['htmlActionWrites']===1,'Unknown legacy anchor is not overwritten');


require_once dirname(__DIR__).'/libs/UnifiedHouseDiagnostics.php';
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'iah-render-'.bin2hex(random_bytes(6));
hd(mkdir($dir), 'Temporary log directory');
try {
    $logFile=$dir.DIRECTORY_SEPARATOR.'messages.log';
    file_put_contents($logFile,"28.12.2026 20:54:30 | Alexa | Render.error {\"route\":\"external\",\"externalKey\":\"kamera\",\"reason\":\"missing_page_mapping\"}\n"
        ."28.12.2026 20:54:31 | Alexa | ExternalHTML.directive {\"type\":\"Alexa.Presentation.HTML.Start\"}\n"
        ."28.12.2026 20:54:32 | Alexa | HueDim.ready {\"reason\":\"cached_connected_after_startup\"}\n"
        ."28.12.2026 20:54:33 | Alexa | HueDim.error {\"reason\":\"startup_wait\"}\n"
        .str_repeat("Other Warning\n",110));
    $report=IAHUnifiedHouseDiagnostics::systemWarnings($dir);
    $renderLog=implode("\n",$report['alexaRenderMessages']??[]);
    hd(str_contains($renderLog,'missing_page_mapping')&&str_contains($renderLog,'ExternalHTML.directive'),
        'Unified export retains render cause and directive despite warning flood');
    hd(str_contains($renderLog,'HueDim.ready')&&str_contains($renderLog,'HueDim.error'),'Unified export preserves manual Hue readiness and refusal');
    hd(count($report['messages'])===100,'General warning limit preserved');
} finally { @unlink($logFile); @rmdir($dir); }

echo "PASS: asynchronous HTML probes, HTTP/TLS/frame policy flags, missing shell, safe logs, Action migration\n";
