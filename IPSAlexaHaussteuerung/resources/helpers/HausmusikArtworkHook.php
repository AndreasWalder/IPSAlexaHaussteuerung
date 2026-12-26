<?php
declare(strict_types=1);
// Only signed, small JPEG responses. No file paths or URLs from the request.
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');
$reject=static function(int $code): void { http_response_code($code); };
$method=(string)($_SERVER['REQUEST_METHOD']??'');
if (!in_array($method,['GET','HEAD'],true)) { $reject(405); return; }
$source=$_GET['source']??null;
$kind=$_GET['kind']??null;
$cover=$_GET['cover']??null;
$expires=$_GET['expires']??null;
$sig=$_GET['sig']??null;
if (!is_string($source)||!preg_match('/^[1-9][0-9]{0,9}$/D',$source)
    || !is_string($kind)||!in_array($kind,['art','background'],true)
    || !is_string($cover)||!preg_match('/^[A-Za-z0-9_-]{0,128}$/D',$cover)
    || !is_string($expires)||!preg_match('/^[1-9][0-9]{0,11}$/D',$expires)
    || !is_string($sig)||!preg_match('/^[a-f0-9]{64}$/D',$sig)) { $reject(403); return; }
try {
    // Bind to the owning house-control instance; never dispatch to an arbitrary object.
    $self=(int)($_IPS['SELF']??0);
    $parent=$self>0?IPS_GetParent($self):0;
    $owner=$parent>0?IPS_GetParent($parent):0;
    if ($owner<=0 || (string)$owner!==$source || !IPS_InstanceExists($owner)
        || strcasecmp((string)(IPS_GetInstance($owner)['ModuleInfo']['ModuleID']??''),'{F528D4D0-5729-4315-AE88-9BBABDBD0392}')!==0
        || !function_exists('IAH_HausmusikArtworkRequest')) { $reject(403); return; }
    $result=json_decode(IAH_HausmusikArtworkRequest($owner,$kind,$cover,(int)$expires,$sig),true);
    $bytes=($result['ok']??false)===true?base64_decode((string)($result['data']??''),true):false;
    if (!is_string($bytes)||strlen($bytes)>768*1024||substr($bytes,0,2)!=="\xFF\xD8") { $reject(403); return; }
    header('Content-Type: image/jpeg');
    header('Content-Length: '.strlen($bytes));
    if ($method==='GET') echo $bytes;
} catch(Throwable $ignored) { $reject(403); }
