<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/BlindVoice.php';
require_once __DIR__.'/../libs/JalousieCore.php';
function blindVoiceCheck($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$rows=[
 'a'=>['ref'=>'a','title'=>'Büro','roomLabel'=>'Büro','room'=>'buero','floor'=>'EG','legacyAction'=>28160,'openPosition'=>0,'closedPosition'=>100],
 'b'=>['ref'=>'b','title'=>'Küche Fenster','roomLabel'=>'Küche','room'=>'kueche','floor'=>'EG','openPosition'=>0,'closedPosition'=>100,'tiltSet'=>42],
 'c'=>['ref'=>'c','title'=>'Wintergarten Mitte links','roomLabel'=>'Wintergarten','room'=>'wintergarten','floor'=>'EG','openPosition'=>0,'closedPosition'=>100,'tiltSet'=>43],
 'd'=>['ref'=>'d','title'=>'Wintergarten Tür','roomLabel'=>'Wintergarten','room'=>'wintergarten','floor'=>'EG','legacyAction'=>20090,'openPosition'=>0,'closedPosition'=>100,'tiltSet'=>44],
 'e'=>['ref'=>'e','title'=>'Wohnzimmer Ost rechts','roomLabel'=>'Wohnzimmer','room'=>'wohnzimmer','floor'=>'EG','openPosition'=>0,'closedPosition'=>100,'tiltSet'=>45],
 'f'=>['ref'=>'f','title'=>'Kinderzimmer groß Tür','roomLabel'=>'Kinderzimmer groß','room'=>'kindergross','floor'=>'OG','openPosition'=>0,'closedPosition'=>100,'tiltSet'=>46],
];
$named=['NAMED:abc'=>['title'=>'Abend','refs'=>['b','d'],'targets'=>['b'=>['position'=>50,'tilt'=>10],'d'=>['position'=>100,'tilt'=>100]]]];
foreach([
 ['Bitte öffne alle Jalousien im Erdgeschoss','command','EG','open'],
 ['Jalousien schließen','command','ALL','close'],
 ['Fahre die Jalousie im Wohnzimmer Ost rechts auf dreißig Prozent','command','DEVICE:e','position:30'],
 ['Stelle die Jalousie Küche Fenster auf 32 Prozent und die Lamellen auf 0 Prozent','command','DEVICE:b','position:32:0'],
 ['Öffne die Jalousie Wintergarten Mitte links','command','DEVICE:c','open'],
 ['Wintergarten Tür Jalousie schließen','command','DEVICE:d','close'],
 ['Schließe alle Jalousien im Wintergarten','command','ROOM:wintergarten','close'],
 ['Jalousie im Büro auf Mitte','command','DEVICE:a','middle'],
 ['Jalousie Kinderzimmer groß Tür stoppe','command','DEVICE:f','stop'],
 ['Starte die Szene Abend','command','NAMED:abc','run'],
 ['Stoppe die Szene Abend','command','NAMED:abc','stop'],
 ['Welche Jalousien sind offen','query','ALL',null],
 ['Sind die Jalousien im Obergeschoss geschlossen','query','OG',null],
 ['Wie weit ist die Jalousie Wintergarten Tür geöffnet','query','DEVICE:d',null],
 ['Jalousien','none',null,null],
 ['Öffne die Kachel Jalousie','none',null,null],
 ['Schließe die Jalousie Wintergarten Mitte rechts','error',null,null],
 ['Öffne die Jalousie und schließe alle Jalousien','error',null,null],
 ['Öffne keine Jalousie','error',null,null],
 ['Schließe das Licht im Büro','none',null,null],
 ['Jalousien auf 110 Prozent','error',null,null],
 ['Öffne die Jalousie im Büro','command','DEVICE:a','open'],
 ['Öffnen Jalousie','error',null,null],
 ['Jalousien auf -10 Prozent','error',null,null],
 ['Jalousien auf 12,5 Prozent','error',null,null],
 ['Welche Jalousienszenen gibt es','scenes',null,null],
 ['Wie viele Jalousien sind geschlossen','query','ALL',null],
 ['Fahre alle Raffstores im Erdgeschoss runter','command','EG','close'],
 ['Stelle die Lamellen der Jalousie Küche Fenster auf 27 Prozent','command','DEVICE:b','tilt_only:27'],
 ['Aktiviere Abend','command','NAMED:abc','run'],
 ['Jalousie Küche Fenster auf 45','command','DEVICE:b','position:45'],
] as [$text,$kind,$group,$scene]){
 $r=IJSBlindSpeech::parse($text,$rows,$named);
 blindVoiceCheck(($r['kind']??'none')===$kind&&($group===null||($r['group']??null)===$group)&&($scene===null||($r['scene']??null)===$scene),$text.' => '.json_encode($r,JSON_UNESCAPED_UNICODE));
}
blindVoiceCheck(IAHJalousieCore::target($rows['d'],'ALL','position:30')===null,'direct only door excluded from percentages');
blindVoiceCheck(IAHJalousieCore::target($rows['d'],'DEVICE:d','position:32:0')===['position'=>32,'tilt'=>0],'exact door permitted');
blindVoiceCheck(IAHJalousieCore::target($rows['a'],'DEVICE:a','position:32:0')===null,'roller cannot tilt');
blindVoiceCheck(IAHJalousieCore::target($rows['b'],'DEVICE:b','position:101')===null,'out of range');
echo "Blind voice parser and guarded targets passed.\n";
