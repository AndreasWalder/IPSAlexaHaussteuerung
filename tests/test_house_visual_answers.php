<?php
declare(strict_types=1);

class AskResponse
{
    public array $apl=[];
    public array $card=[];
    public function __construct(public string $speech){}
    public static function CreatePlainText(string $text):self{return new self($text);}
    public function SetRepromptPlainText(string $text):self{return $this;}
    public function SetStandardCard(string ...$args):void{$this->card=$args;}
    public function AddAPLRenderDocument(array $doc,array $ds,string $token):void{$this->apl=['doc'=>$doc,'ds'=>$ds];}
}
function visualCheck(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$action=file_get_contents(__DIR__.'/../IPSAlexaHaussteuerung/resources/action_entry.php');
preg_match('/\/\/ IAH_HOUSE_SUMMARY_BEGIN\R(.*?)\R *\/\/ IAH_HOUSE_SUMMARY_END/s',$action,$block);
visualCheck(isset($block[1]),'Real Action display implementation exists');
$iahLastOutcome=static function():void{};
$applyApl=(require __DIR__.'/../IPSAlexaHaussteuerung/resources/helpers/CoreHelpers.php')['applyApl'];
$baseUrl='https://example.org';$token='test';$S=$V=$ROOMS=$CFG=$ACTIONS_ENABLED=[];
eval($block[1]);

foreach([
    ['Wann war die Haustür offen?','door_archive','Haustür · Archiv','door','Beantwortet','statusDoor'],
    ['Wie viele Lichter sind an?','ai','Lichter','light','Beantwortet','statusLight'],
    ['Wie viele Lichter sind an?','local_fallback','Lichter','light','Beantwortet','statusLight'],
    ['Wann war die Haustür offen?','api_error','','','Fehler','statusDoor'],
    ['Was ist los?','','','','Hinweis','statusDevice'],
] as [$question,$source,$title,$icon,$status,$graphic]){
    $r=$kiAlexaKeepOpen('Antwort < 5.',$status,$question,true,$source,
        [['label'=>'Messwert','value'=>'< 5']],$title,$icon);
    visualCheck($r->apl!==[] && $r->card!==[],'Every answer, including generic and failed requests, has a visual page and card');
    $json=json_encode($r->apl,JSON_THROW_ON_ERROR);
    visualCheck(str_contains($json,$graphic),'Page uses the matching category symbol: '.$graphic);
    visualCheck(!str_contains($json,'Antwort < 5.') && str_contains($json,'&lt; 5'),
        'Model text and measured values are escaped for APL');
    visualCheck($r->speech==='Antwort < 5.','Rendering does not change spoken facts');
}
$headless=$kiAlexaKeepOpen('2 Lichter sind an.','Beantwortet','Wie viele Lichter sind an?',false,
    'ai',[],'Lichter','light');
visualCheck($headless->apl===[] && $headless->card!==[],'Headless Echo keeps the app card without unsupported APL');
echo "PASS: actual Action renders door archive, API, local fallback, errors and generic answers with symbols, safe text and headless cards.\n";
