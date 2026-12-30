<?php
declare(strict_types=1);

/** Sillian manual handover. The manifest contains IDs and normalized source digests only. */
trait IAHHouseTransfer
{
    // input => channel, controller, auto, original action, digest, set, feedback, slats, stop, link
    private const HOUSE_CHANNELS=[
        10*1000+412=>[1,36*1000+779,56*1000+988,39*1000+774,'0W4gLKT3ja439jPxeR2ZNGyHqBAdo0l1bf7z3Ks/kBU=',58*1000+504,24*1000+808,0,51*1000+366,54*1000+982],
        12*1000+353=>[23,37*1000+478,33*1000+420,13*1000+905,'IflWuIG/I+IVzNvdsVtKZt1zcnW4MKAYxnsApmUpj5s=',36*1000+7,48*1000+982,51*1000+992,36*1000+948,45*1000+191],
        13*1000+162=>[20,18*1000+187,54*1000+50,10*1000+898,'gunpM3Vr9Zd2V9N44Knix/oUu82nB7PzNhUQHLe13QY=',48*1000+668,14*1000+727,24*1000+585,39*1000+398,38*1000+106],
        18*1000+915=>[12,27*1000+96,30*1000+161,51*1000+89,'mlldZ/+wKbNBnTio0JcolKpMy7Z5TtXaXHwPi/rNlmg=',36*1000+664,24*1000+29,13*1000+858,55*1000+101,45*1000+887],
        19*1000+129=>[25,49*1000+760,11*1000+992,22*1000+719,'BpuGJZxP10IRIedVKr/YqvDCSzXD/2AW5u2nnoHJgvY=',49*1000+470,32*1000+211,34*1000+982,32*1000+244,47*1000+304],
        20*1000+90=>[17,55*1000+184,46*1000+195,33*1000+913,'/+si86y7sB7+QjGMjQEdfoq3IjYYOdbKwzdRkPr33Lg=',20*1000+659,16*1000+71,40*1000+778,48*1000+188,42*1000+640],
        22*1000+239=>[11,35*1000+822,27*1000+321,36*1000+166,'zhdwcmGeSH1uA+nxNhyitHONkGq9gLfg+l74fexva2U=',43*1000+905,23*1000+221,26*1000+843,26*1000+750,18*1000+15],
        25*1000+136=>[26,22*1000+846,45*1000+760,50*1000+887,'pWC/5TG0P7W9kwYFRHYHWDVxlP/9xEWyYcfM+ncx6cA=',11*1000+739,38*1000+527,42*1000+362,17*1000+848,24*1000+24],
        25*1000+770=>[22,27*1000+436,20*1000+148,31*1000+922,'R1VwInPKlpkFHdNp6cDGwk5mHc+AfS0UP55D50WqXco=',14*1000+641,27*1000+521,43*1000+143,16*1000+432,39*1000+513],
        28*1000+160=>[0,40*1000+42,24*1000+205,44*1000+513,'71XnD3bNiNfO3g8jWmz/k+DM1v73SwimWlIdJqbbl34=',21*1000+163,38*1000+429,0,10*1000+698,17*1000+756],
        28*1000+427=>[5,25*1000+963,32*1000+966,39*1000+977,'UuLBsPaExmNl3d3vNpWOpoGpgyGKlrDe+BDRk4aSj00=',35*1000+839,59*1000+256,50*1000+275,41*1000+409,22*1000+94],
        30*1000+210=>[7,54*1000+199,29*1000+49,32*1000+695,'790TqYRmQfZHUmEmw3UoyeSQESQCIH0LnBcYrQSGioc=',21*1000+293,39*1000+754,35*1000+328,45*1000+691,34*1000+259],
        32*1000+291=>[2,43*1000+658,35*1000+153,19*1000+93,'o8Oe1epZLVtGcew/dY0xM3H048c1lmXohBZ6T+i2irw=',22*1000+353,53*1000+20,0,13*1000+472,47*1000+750],
        35*1000+759=>[15,44*1000+65,44*1000+825,11*1000+943,'aGDZL1Sudm7Qm5U2c4V89Qd1WZJf7EHFf+c4lmMhml8=',19*1000+622,58*1000+277,40*1000+31,18*1000+992,50*1000+730],
        43*1000+222=>[4,31*1000+287,43*1000+384,58*1000+953,'tuAjGScSaL4OT3f/Odq3M9NH9EuZJ/tsQm5+r31jFEA=',28*1000+30,59*1000+422,0,30*1000+907,18*1000+900],
        44*1000+78=>[9,19*1000+383,48*1000+639,19*1000+207,'tx/upMdnK7McYfE+um/38BUkRsROYzfjrkOu70iK/dc=',12*1000+330,49*1000+180,48*1000+369,59*1000+629,53*1000+162],
        44*1000+357=>[21,38*1000+949,14*1000+965,30*1000+61,'rYCRGhIZ2p0cuLudYGcJVSOith0JKpn2Ym5nYlcY2Vw=',30*1000+587,41*1000+106,19*1000+301,21*1000+969,36*1000+66],
        45*1000+231=>[13,17*1000+521,31*1000+102,47*1000+640,'QKjte2bFJT5jn0D1ICioUu14tW9UoRFaP5dGG+XfcD8=',46*1000+749,11*1000+953,14*1000+700,52*1000+56,15*1000+889],
        45*1000+259=>[3,35*1000+747,30*1000+879,32*1000+385,'NXxFuDoOR/Q1MJ+Xg88Et5mA9l3UXHEiLFFBr9A7YNw=',36*1000+836,52*1000+428,0,33*1000+56,44*1000+988],
        46*1000+924=>[19,20*1000+255,15*1000+343,17*1000+62,'Ry8vKjcXgLcvJa5XtA1EWBpB6mZxSEH7Yc0k/KUYQnA=',15*1000+201,19*1000+738,14*1000+262,28*1000+776,41*1000+801],
        47*1000+623=>[10,26*1000+986,23*1000+439,19*1000+75,'56iH7lr9pMV5AZrdaIoLYccoKTvhhhCduVbl6anS9BM=',46*1000+476,55*1000+421,17*1000+281,52*1000+791,35*1000+998],
        48*1000+883=>[8,52*1000+410,55*1000+666,24*1000+211,'GBE+KGV8r9dF3XphSS02nrjIaIeuK/vQp2Viq3TCHUs=',53*1000+943,15*1000+550,35*1000+119,37*1000+182,54*1000+661],
        50*1000+929=>[6,18*1000+375,43*1000+135,46*1000+449,'cwenaqKm+gCDI7o8eas848Ukm0BD5RFv0bbTcabkCeA=',17*1000+250,40*1000+415,16*1000+473,41*1000+448,45*1000+413],
        51*1000+640=>[14,29*1000+16,41*1000+876,14*1000+479,'9XnFXOXy5ouf/HXdNDmD1fShsFG04T6FJ53X28faEME=',15*1000+41,47*1000+908,28*1000+156,41*1000+219,41*1000+124],
        58*1000+722=>[16,31*1000+172,17*1000+575,55*1000+735,'Pjbwz4JwduuD4toXqhZXcxE1GmQA+MNxRRyv7AIHJSQ=',13*1000+524,42*1000+100,59*1000+520,45*1000+488,15*1000+58],
        59*1000+620=>[24,27*1000+589,36*1000+140,25*1000+983,'pxASaTAqzCx7hH9mP2oUO5RTYX5BXIZXfEM/vn6iDKY=',21*1000+899,34*1000+692,42*1000+440,56*1000+587,16*1000+928],
    ];
    // event => display script, trigger, digest
    private const HOUSE_EVENTS=[
        14*1000+346=>[20*1000+773,50*1000+246,'s49G60AUu5lI0QOfR2qA1CckCh/MmnK9zC1925LpHxg='],
        14*1000+417=>[59*1000+474,12*1000+285,'+Ft1nNutSAcTMpTw70rUNRpM/ZULpMdBfa/zWCVhM+g='],
        14*1000+656=>[59*1000+464,18*1000+992,'QwLMyPDYUeRxnaO0nj79AKhhIl5Q/uCUtwIX1/R2IBg='],
        15*1000+531=>[38*1000+757,13*1000+472,'wNpMe37bnHFcW9z+yHE7Jj/IcBBgsSC9rs9gMoGuYec='],
        15*1000+567=>[52*1000+479,26*1000+533,'vXX4VszlUkp8mD4eFj0p3N/WdqlruNxWH3mHaWZSZf0='],
        16*1000+243=>[49*1000+838,36*1000+948,'mmslKsLh9956YKB14EK+U8XVOFX5SQKw1KrPF+FUgbE='],
        19*1000+493=>[24*1000+697,33*1000+56,'hZJDA3naE3ykpzWZfjKdgfH1ntycBeoewO3nWBbDlX8='],
        19*1000+728=>[51*1000+184,42*1000+99,'n/Bl8Q/zeC2cqW/RStadfWXIPK/1yOzvsaWHTP20aMs='],
        19*1000+729=>[10*1000+221,41*1000+219,'AjOHqJ3QSDlxXscWrCrfXGcnZwFfLPO5txwDh2ifLBY='],
        20*1000+5=>[44*1000+873,39*1000+272,'Dva25mQMyPYJc7QhKbNdKiLOiaxpDsfnIJr9PL5rR6w='],
        21*1000+235=>[53*1000+510,10*1000+698,'SlfNxIqiztenrDJlBGE9kerpUCoXmQ8FC6Mg6IpsoaI='],
        21*1000+433=>[43*1000+255,38*1000+33,'1S4PBntOfrlAyOGRUzVOwclifL1cmC85lUJugR3kvRs='],
        22*1000+141=>[26*1000+552,41*1000+535,'E4cOpnjRtU2mw/Ene+04v+D+2xDwJAOljhvWwPSrD1E='],
        23*1000+553=>[53*1000+491,19*1000+165,'2etbuPOqhu2Qavj8OCeP+CbQuYJBrZovgLmCz/YHKSM='],
        26*1000+152=>[16*1000+439,55*1000+101,'uqgzAdJVZKNZoejQGeVdFoHettY3fDZh8VvXtWHtyWo='],
        27*1000+91=>[20*1000+908,59*1000+629,'qqwO5tM0FnB+7Ae2h7eSUU3PvBAx73/DhXcZTH6vrnk='],
        27*1000+166=>[54*1000+234,13*1000+287,'OwwJiTm8rl3W693n7TchP9QiDSxazgn3aJP9mf14N1c='],
        27*1000+918=>[17*1000+750,30*1000+907,'xjMWgrgJkVm8CKxYKtALwekLFAGQefqttAjZbH2fEGc='],
        29*1000+913=>[58*1000+228,16*1000+432,'neoHasOczjXIQWGruSAxzts6Jg3SiWKEgkUkYIq6F/w='],
        30*1000+430=>[52*1000+458,30*1000+135,'HXqA9zMvdwCy5GQFar5C+Y4GgcokwLRtk5h+czv9KxU='],
        31*1000+972=>[52*1000+580,52*1000+56,'3qi1SahTNCjRojPngQXZLXhzGrGgu8Wu3rMGacKBW60='],
        32*1000+3=>[16*1000+869,22*1000+721,'2D3Jcbzd8wU2DxKUbCJbMoU2SDENmlxz1LYqqQ4vkzw='],
        32*1000+619=>[30*1000+714,41*1000+409,'Mdod4VkBbwjdpKohhrQhJRY3+0ccgSIvC9BzQj6bPpw='],
        33*1000+915=>[13*1000+96,58*1000+292,'BLRytARBEs/UTQDITNzX1ZaIjba0mgjupMStK3Siubw='],
        35*1000+256=>[12*1000+757,26*1000+750,'8Qbh4sOHnf9LrKyMRCMJkmdR6JRc1SDepS5WdlLvy40='],
        37*1000+327=>[59*1000+170,39*1000+102,'8fYv76GBlDs48NrI3ZFPCqyrc2e+FlaiHqEq62ro6+A='],
        37*1000+531=>[15*1000+830,41*1000+448,'lLMlapJQIhqSnoLibLaEPspzmCgO1QNLOBAN1cN189M='],
        38*1000+215=>[31*1000+233,56*1000+587,'fkkGR7V88hV24cyhkOdMiVY7o0/5eTiJ0t+RffT6tp0='],
        38*1000+886=>[59*1000+80,29*1000+626,'Sf0zUzxHTWMDDVO62nEYDwPgpQNb7S/o/3jhk5QUB6w='],
        39*1000+261=>[39*1000+719,17*1000+587,'9GgmEifGA4aLemRQha4nRYx/c5pgTw1B/Sqbt6kcUsQ='],
        41*1000+545=>[23*1000+109,58*1000+674,'1zLD9LHj4ZYnw26RI2m7/OhFaWrcrCm5v8zlWZQWCNA='],
        42*1000+536=>[49*1000+140,13*1000+326,'WDHxLHbIgIPePChC5oElR35Zyh8ZrMlSE6WCadWeKVE='],
        42*1000+724=>[27*1000+161,25*1000+579,'go5bed7y3665+hdNAEkiJVytyWd6XFLsmqxGwUm+J+A='],
        42*1000+777=>[46*1000+889,52*1000+791,'3Qky0g9vgDT+siMzqud+Y3MriPlYHDVd1kq9uAIP1to='],
        43*1000+164=>[49*1000+145,48*1000+188,'zUPB9bt2E3UT15T9OMJXJFh2PeTq7MHk1oBugFUjcEM='],
        43*1000+991=>[56*1000+141,29*1000+9,'pTZot6bJRxoJ131F37Abh8b9xhrBzMPFxEwtrlc8xZY='],
        44*1000+215=>[45*1000+347,28*1000+976,'5BUZOabnFBi45H4JIoOEaJiy8+e03wILSRqa+FGoo/Y='],
        44*1000+318=>[31*1000+118,33*1000+918,'qwozO0o4hBnFC24xiRBg+brFthwgn70kZMPgT1UYLV4='],
        44*1000+706=>[17*1000+800,17*1000+848,'0wUuwqo1tQF1kDMIKtDfQFgxnbYdsk3XWPXD9vf/kbs='],
        44*1000+986=>[28*1000+628,35*1000+491,'RK6XEoIMkdWYCyw66lV+bX7rarRFGYDzT4EhlmyUn6k='],
        45*1000+42=>[22*1000+377,32*1000+358,'+7yymtNPCc/a96jqyy0RBrKzmiwODeg+xf5T5rHos68='],
        45*1000+860=>[44*1000+999,32*1000+244,'AInSJWbFTB/c99I2yfQRVBipH1VOGe5hFnrIuPbXdiE='],
        46*1000+210=>[47*1000+591,25*1000+382,'o6gMdDJx7p3RP5+ICDrx68ZhQ090BipgQCykWUd9Fls='],
        46*1000+369=>[53*1000+519,19*1000+128,'YYvlcpKXycpghIfLe1qdDqn1KHgnohubXe22K0XCDCk='],
        47*1000+3=>[44*1000+251,45*1000+488,'k8iUxkPKqO/0EKmo4gmSws9QTaSSsdu60iPTLRLBQqk='],
        48*1000+408=>[43*1000+776,16*1000+360,'1zU3Yo3QIBsGwIISjmRHcPrIfHrlR0srGYq+y4VM7oA='],
        49*1000+348=>[23*1000+50,21*1000+969,'GshHMUCK0R21wEC6rQhgCzQLJk/aoAwrWXP7zECOQnM='],
        49*1000+497=>[16*1000+379,39*1000+398,'HnjE1wNk+DLgSWrF50e1i/E5TjrCQKhuU9xVrntN4IE='],
        50*1000+547=>[26*1000+758,28*1000+776,'p39Od/GuV7UIDnYH5CFKgiA73AV2569MaIm668+m9OM='],
        51*1000+305=>[59*1000+596,16*1000+280,'88obPT/fXA/TNVBJGb/iMIcqhok1jPd8g0FLzuF31z4='],
        53*1000+354=>[57*1000+852,55*1000+396,'A/7aVx4m6ofQWJ8Czmgo2P2Vd3MaKVQpEwUnbKW68is='],
        53*1000+431=>[38*1000+361,37*1000+408,'IsAXEo0+HzgTT+/fALLsHS5eJyy9BLCSCpv2SN6nDg4='],
        54*1000+909=>[33*1000+857,13*1000+950,'shjpbhOH5vb5ql5n1qrx+BM8SM8AiAp9Twx2o5sVpYA='],
        56*1000+295=>[18*1000+515,36*1000+749,'U/LZwmTfD9P5T94qmOM8ByMVB/Y2WQqtxA8ZoNHS+gA='],
        57*1000+197=>[43*1000+198,37*1000+182,'jf5d9yJf8a/DqcWLmP+ewqE1Fx/fXm+QV0QZnZsVF+0='],
        57*1000+388=>[32*1000+765,24*1000+693,'3gEmt6x6T2bRy4tQ+Mru55B8skmPRQzJT/M9z0eG7S4='],
        57*1000+409=>[47*1000+608,51*1000+366,'40NST8Bopt/zldDPcneTlkad5eEJgCtdHF7X1jVG1DQ='],
        59*1000+591=>[27*1000+959,45*1000+691,'A6i3pxeYauK4BMQ35lMDR4H4AL6+hwilwZnBm/il+Vw='],
    ];
    // ETS lock objects use contiguous suffixes even across the gap in position commands.
    private const HOUSE_LOCKS=IAHOfficeWind::LOCKS;
    private const HOUSE_DOORS=[
        17=>[12*1000+464=>20],6=>[17*1000+300=>0],8=>[14*1000+601=>6],
        20=>[36*1000+107=>24,22*1000+582=>25],23=>[36*1000+107=>24,22*1000+582=>25],
        24=>[36*1000+107=>24,22*1000+582=>25]
    ];

    private function houseSnapshot():array
    {
        return json_decode($this->ReadAttributeString('HouseBackup'),true,512,JSON_THROW_ON_ERROR);
    }

    private function houseModeState():string
    {
        return $this->ReadAttributeString('TransferStage');
    }

    private function houseBridgeCode():string
    {
        return IAHSymconScriptSource::normalize(<<<'SCRIPT'
<?php
if (!isset($_IPS['VARIABLE'],$_IPS['VALUE']) || !is_int($_IPS['VALUE'])) return;
if (!IJS_HouseInput(IPS_GetParent($_IPS['SELF']), (int)$_IPS['VARIABLE'], $_IPS['VALUE'])) {
    throw new RuntimeException('Jalousieauftrag abgelehnt. Aktuelle Diagnose prüfen.');
}
SCRIPT
        );
    }

    private function houseEvent(int $id):bool
    {
        [$script,$source,$digest]=self::HOUSE_EVENTS[$id];
        if(!IPS_EventExists($id)||IPS_GetParent($id)!==$script||!IPS_ScriptExists($script)||$this->officeHash($script)!==$digest)
            throw new RuntimeException('Anzeigeereignis oder Skript geändert #'.$id);
        $e=IPS_GetEvent($id);
        if(($e['EventType']??-1)!==0||($e['TriggerVariableID']??0)!==$source||!is_bool($e['EventActive']??null))
            throw new RuntimeException('Auslöser geändert #'.$id);
        return $e['EventActive'];
    }

    private const OLD_BLIND_MODULE='{538F6461-5410-4F4C-91D3-B39122152D56}';
    private const SLAT_ERRORS=[218,235,236,239,240];

    private static function oldStatusLabel(int $code):string
    {
        return [
            101=>'Wird erstellt',102=>'Aktiv',104=>'Inaktiv',200=>'Instanzfehler',
            201=>'Zeitplan-ID',202=>'Feiertagsanzeige',203=>'Positionsvariable oder Aktion',
            204=>'Helligkeit',205=>'Helligkeitsgrenze',206=>'Taganzeige',207=>'Manuelle Sperrzeit',
            208=>'Automatische Sperrzeit',209=>'Zeitplan',210=>'Kontakt 1',211=>'Kontakt 2',
            212=>'Notkontakt',213=>'Weckzeit',214=>'Schlafenszeit',215=>'Tagesbeginn',216=>'Tagesende',
            217=>'Position emuliert',218=>'Lamellenstatus emuliert',220=>'Freigabe Sonnenstand',
            221=>'Azimut',222=>'Sonnenhöhe',223=>'Helligkeit Sonnenstand',224=>'Grenze Sonnenstand',
            225=>'Raumtemperatur',230=>'Freigabe Helligkeit',231=>'Beschattungshelligkeit',
            232=>'Obere Helligkeitsgrenze',233=>'Untere Helligkeitsgrenze',234=>'Position außerhalb Bereich',
            235=>'Lamelle außerhalb Bereich',236=>'Lamellenvariable oder Aktion',
            237=>'Positionsprofil fehlt',238=>'Positionsprofil Min/Max',239=>'Lamellenprofil Min/Max',
            240=>'Lamellenprofil fehlt',242=>'Kontaktwerte',243=>'Wertebereich'
        ][$code]??'Status im alten Modul prüfen';
    }

    private function oldController(array $spec):array
    {
        [, $parent,$auto,,, $set,,$tilt]=$spec;
        if(!IPS_InstanceExists($parent))throw new RuntimeException('Instanz fehlt');
        $info=IPS_GetInstance($parent);
        if(strtoupper($info['ModuleInfo']['ModuleID']??'')!==self::OLD_BLIND_MODULE
            ||!IPS_VariableExists($auto)||IPS_GetParent($auto)!==$parent
            ||(IPS_GetObject($auto)['ObjectIdent']??'')!=='ACTIVATED'||!is_bool($enabled=GetValue($auto)))
            throw new RuntimeException('Modul oder Automatikvariable abweichend');
        $status=(int)($info['InstanceStatus']??0);
        $cfg=json_decode(IPS_GetConfiguration($parent),true,512,JSON_THROW_ON_ERROR);
        $slats=$cfg['SlatsLevelID']??null;
        $matches=($cfg['BlindLevelID']??null)===$set&&in_array($slats,[0,$tilt],true);
        return ['instance'=>$parent,'name'=>IPS_GetName($parent),'autoId'=>$auto,'enabled'=>$enabled,
            'automation'=>$enabled?'Ein':'Aus','status'=>$status,'detail'=>self::oldStatusLabel($status),
            'positionId'=>$cfg['BlindLevelID']??null,'slatsId'=>$slats,'matches'=>$matches,
            'state'=>!$matches?'unknown':($status>=200?'error':($enabled||$status===102?'active':($status===104?'inactive':'unknown')))];
    }

    private function oldControllerReport():array
    {
        $summary=['inactive'=>0,'active'=>0,'error'=>0,'unknown'=>0,'items'=>[]];
        $summary['removed']=0;
        foreach(self::HOUSE_CHANNELS as $spec){
            if($this->cleanupDone()||($this->cleanupStarted()&&!IPS_InstanceExists($spec[1]))){++$summary['removed'];continue;}
            try{$row=$this->oldController($spec);}
            catch(Throwable $e){$row=['instance'=>$spec[1],'name'=>'Unbekannt','autoId'=>$spec[2],'automation'=>'?','status'=>null,
                'state'=>'unknown','detail'=>'Instanz, Modul oder Automatikvariable prüfen'];}
            ++$summary[$row['state']];
            $summary['items'][]=$row;
        }
        return $summary;
    }

    private function oldBackups():array
    {
        $saved=json_decode($this->ReadAttributeString('LegacySlats'),true,512,JSON_THROW_ON_ERROR);
        if(!is_array($saved))throw new RuntimeException('Altsicherung ungültig.');
        foreach($saved as $input=>$tilt){
            if(!$tilt||$tilt!==(self::HOUSE_CHANNELS[$input][7]??null))throw new RuntimeException('Altsicherung prüfen.');
        }
        return $saved;
    }

    private function saveOldSlats(array $saved):void
    {
        $this->WriteAttributeString('LegacySlats',IAHLightingCatalog::json($saved));
        if($this->oldBackups()!==$saved)throw new RuntimeException('Altsicherung nicht gespeichert.');
    }

    private function changeOldSlats(int $input,bool $restore):void
    {
        $spec=self::HOUSE_CHANNELS[$input];
        $id=$spec[1];$tilt=$spec[7];
        $before=$this->oldController($spec);
        $target=$restore?$tilt:0;
        if(!$tilt||$before['enabled']||!$before['matches']||IPS_HasChanges($id)
            ||(!$restore&&(!in_array($before['status'],self::SLAT_ERRORS,true)||$before['slatsId']!==$tilt)))
            throw new RuntimeException('Altzuordnung prüfen #'.$id);
        if($before['slatsId']!==$target){
            IPS_SetProperty($id,'SlatsLevelID',$target);
            IPS_ApplyChanges($id);
        }
        $after=$this->oldController($spec);
        if($after['enabled']||$after['slatsId']!==$target||!$after['matches']||IPS_HasChanges($id)
            ||(!$restore&&$after['status']!==104))throw new RuntimeException('Altstatus prüfen #'.$id.' ('.$after['status'].')');
    }

    private function restoreOldSlats(array $only):void
    {
        $saved=$this->oldBackups();
        foreach($only as $input){
            if(!isset($saved[$input]))continue;
            $this->changeOldSlats($input,true);
            unset($saved[$input]);
            $this->saveOldSlats($saved);
        }
    }

    private function retireOldControllers():string
    {
        $audit=$this->auditHandover();
        if($this->houseModeState()!=='manual'||!$this->ReadPropertyBoolean('Active')
            ||!$this->ReadPropertyBoolean('ControlEnabled')||!$this->ReadPropertyBoolean('OwnershipConfirmed')
            ||($audit['actions']??0)!==26||$audit['links']!==26||$audit['paused']!==58)
            throw new RuntimeException('Vollständige manuelle Hausübernahme erforderlich.');
        foreach($audit['issues'] as $issue)if(!str_starts_with($issue,'Alte Automatik prüfen #'))throw new RuntimeException($issue);
        $saved=$this->oldBackups();
        foreach(self::HOUSE_CHANNELS as $spec){
            $row=$this->oldController($spec);
            if(!$row['matches']||IPS_HasChanges($spec[1]))throw new RuntimeException('Altinstanz prüfen #'.$spec[1]);
        }
        $changed=[];
        try{
            foreach(self::HOUSE_CHANNELS as $input=>$spec){
                $row=$this->oldController($spec);
                $id=$spec[1];
                if(!$row['matches']||IPS_HasChanges($id))throw new RuntimeException('Änderung an #'.$id);
                if($row['enabled']||$row['status']===102){
                    IPS_RequestAction($id,'ACTIVATED',false);
                    $row=$this->oldController($spec);
                    if($row['enabled'])throw new RuntimeException('Automatik noch aktiv #'.$id);
                }
                if(!$spec[7]||$row['slatsId']!==$spec[7]||!in_array($row['status'],self::SLAT_ERRORS,true))continue;
                $saved[$input]=$spec[7];
                $this->saveOldSlats($saved);
                $changed[]=$input;
                $this->changeOldSlats($input,false);
            }
        }catch(Throwable $e){
            $this->restoreOldSlats(array_reverse($changed));
            throw new RuntimeException('Lamellenänderungen zurückgenommen. Automatik bleibt aus. '.$e->getMessage());
        }
        $report=$this->oldControllerReport();
        return $report['inactive'].'/26 inaktiv, '.(26-$report['inactive']).' prüfen. '.count($changed).' alte Lamellenzuordnungen gesichert und gelöst. Diagnose aktualisieren.';
    }

    private function auditHandover():array
    {
        if($this->cleanupStarted())return $this->finalAudit();
        $stage=$this->houseModeState();
        if($stage!=='manual')return ['state'=>$stage?:'legacy'];
        $audit=['at'=>time(),'state'=>'ok','actions'=>0,'links'=>0,'paused'=>0,'issues'=>[]];
        try{
            $snapshot=$this->houseSnapshot();
            $links=$this->visualBindings();
            $bridge=(int)$this->ReadAttributeString('HouseBridge');
            if(!$bridge||($snapshot['bridge']??0)!==$bridge||!IPS_ScriptExists($bridge)||IPS_GetParent($bridge)!==$this->InstanceID
                ||trim(str_replace("\r","",IPS_GetScriptContent($bridge)))!==trim($this->houseBridgeCode()))
                $audit['issues'][]='Eingangsskript geändert oder nicht verfügbar';
            foreach(self::HOUSE_CHANNELS as $input=>[$n,$parent,$auto,$action,$digest,$set,$feedback,$tilt,$stop,$link]){
                $binding=$links[$snapshot['refs'][$input]??'']??[];
                if(IPS_VariableExists($input)&&IPS_GetParent($input)===$parent&&$bridge>0&&IPS_GetVariable($input)['VariableCustomAction']===$bridge)
                    ++$audit['actions'];
                else $audit['issues'][]='Altaktion oder fremde Aktion #'.$input;
                if(!IPS_ScriptExists($action)||$this->officeHash($action)!==$digest)$audit['issues'][]='Rücksicherung prüfen #'.$action;
                if(!IPS_VariableExists($auto)||IPS_GetParent($auto)!==$parent||GetValue($auto)!==false)$audit['issues'][]='Alte Automatik prüfen #'.$auto;
                if(($binding['link']??0)===$link&&($binding['input']??0)===$input&&IPS_LinkExists($link)
                    &&IPS_GetLink($link)['TargetID']===($binding['control']??-1))++$audit['links'];
                else $audit['issues'][]='Verknüpfung prüfen #'.$link;
            }
            foreach(self::HOUSE_EVENTS as $id=>$unused){
                try{
                    if(!isset($snapshot['events'][$id]))$audit['issues'][]='Ereignissicherung fehlt #'.$id;
                    if($this->houseEvent($id))$audit['issues'][]='Anzeigeereignis wieder aktiv #'.$id;
                    else ++$audit['paused'];
                }catch(Throwable $e){$audit['issues'][]='Anzeigeereignis geändert oder fehlt #'.$id;}
            }
        }catch(Throwable $e){$audit['issues'][]='Kontrolle unvollständig';}
        if($audit['issues'])$audit['state']='review';
        return $audit;
    }

    private function houseGuard(array $m):array
    {
        $input=$m['legacyAction']??0;
        if(!isset(self::HOUSE_CHANNELS[$input]))return ['unknown_house_channel'];
        [$n,$parent,$auto]=self::HOUSE_CHANNELS[$input];
        $issues=[];
        if($this->cleanupStarted()){
            if(!IPS_VariableExists($input)||IPS_GetParent($input)!==$this->InstanceID)$issues[]='input_not_migrated';
            if(!$this->cleanupDone()&&IPS_InstanceExists($parent)&&(!IPS_VariableExists($auto)||GetValue($auto)!==false||
                (IPS_GetInstance($parent)['InstanceStatus']??0)!==104))$issues[]='legacy_auto_active_or_unknown';
        }elseif(!IPS_VariableExists($auto)||IPS_GetParent($auto)!==$parent||GetValue($auto)!==false)$issues[]='legacy_auto_active_or_unknown';
        $suffix=$n>=19?$n-1:$n;
        $lock=self::HOUSE_LOCKS[$suffix];
        // An asserted command is a veto. False is not proof of physical release.
        if((IAHJalousieRuntime::metadata($lock)['ga']??'')!=='2/6/'.$suffix||GetValue($lock)!==false)$issues[]='Sperrbefehl aktiv oder unbekannt #'.$lock;
        foreach(self::HOUSE_DOORS[$n]??[] as $id=>$sub){
            $info=IAHJalousieRuntime::metadata($id);
            $state=IAHJalousieRuntime::read($id);
            if(!in_array('6/2/'.$sub,$info['addresses']??[],true)||empty($state['available'])||($state['value']??null)!==false)
                $issues[]='Tür offen oder unbekannt #'.$id;
        }
        return $issues;
    }

    private function prepareHouse():array
    {
        if(!$this->ReadPropertyBoolean('Active')||$this->ReadPropertyBoolean('ControlEnabled')||$this->ReadPropertyBoolean('WindOutput')
            ||$this->ReadPropertyBoolean('OwnershipConfirmed')||$this->officeBackup()||$this->kitchenBackup()||$this->visualBindings())
            throw new RuntimeException('Analyse aktivieren. Vorhandene Einzelübernahme und aktive Ausgaben zuerst prüfen.');
        if($this->ReadPropertyFloat('WindMax')<=0||$this->ReadPropertyFloat('GustMax')<=0
            ||$this->ReadPropertyInteger('WindID')!==52*1000+763||$this->ReadPropertyInteger('GustID')!==31*1000+520)
            throw new RuntimeException('Wetterstation und Grenzen prüfen.');
        foreach(IPS_GetInstanceListByModuleID(IAHJalousieCore::MODULE) as $other)
            if($other!==$this->InstanceID&&IPS_GetProperty($other,'Active'))throw new RuntimeException('Weitere Jalousiesteuerung aktiv.');
        [, $catalog]=$this->catalog();$live=IAHJalousieCore::catalogRows($catalog);
        $rows=$this->mappings();$meta=[IAHJalousieRuntime::class,'metadata'];
        if(count($rows)!==26||count($live)!==26)throw new RuntimeException('Genau 26 importierte Jalousien erforderlich.');
        $b=['at'=>date(DATE_ATOM),'events'=>[],'refs'=>[],'props'=>[],'approvals'=>$this->ReadAttributeString('Approvals')];
        foreach(['OfficeOnly','OfficeManualWidget','ControlEnabled','OwnershipConfirmed'] as $name)$b['props'][$name]=$this->ReadPropertyBoolean($name);
        $b['props']['Mappings']=$this->ReadPropertyString('Mappings');
        $sources=$this->tiltSources();
        foreach($rows as $ref=>&$m){
            $input=$m['legacyAction'];
            if(!isset(self::HOUSE_CHANNELS[$input])||isset($b['refs'][$input])||($live[$ref]['legacyAction']??0)!==$input
                ||$live[$ref]['room']!==$m['room'])throw new RuntimeException('Katalog geändert #'.$input);
            [$n,$parent,$auto,$action,$digest,$set,$feedback,$tilt,$stop,$link]=self::HOUSE_CHANNELS[$input];
            if(!IPS_VariableExists($input)||IPS_GetParent($input)!==$parent||IPS_GetVariable($input)['VariableCustomAction']!==$action
                ||!IPS_ScriptExists($action)||$this->officeHash($action)!==$digest||$m['positionSet']!==$set||$m['positionFeedback']!==$feedback
                ||$m['tiltSet']!==$tilt||!in_array($m['stop'],$n===21||$n===22?[16*1000+432,21*1000+969]:[$stop],true))
                throw new RuntimeException($m['title'].' – Altaktion oder Kanal geändert.');
            $m['stop']=$stop;
            foreach(['stop'=>2,'positionSet'=>5,'positionFeedback'=>4,'tiltSet'=>7] as $role=>$group){
                if($role==='tiltSet'&&!$tilt)continue;
                if(($meta($m[$role])['ga']??'')!=="2/$group/$n")throw new RuntimeException($m['title'].' – '.$role.' prüfen.');
            }
            $m=array_replace($m,array_intersect_key($live[$ref],array_flip(['catalogPosition','catalogTilt','catalogStatus'])));
            $audit=IAHJalousieCore::channelAudit($m,$meta);
            if(!in_array($audit['state'],['same_variable','same_channel'],true))throw new RuntimeException($m['title'].' – Kanal unklar.');
            $view=$this->visualSync($m,[],$live[$ref],false,false);
            if(($view['link']??0)!==$link||$view['state']!=='legacy')throw new RuntimeException($m['title'].' – Link prüfen.');
            if($tilt){
                $p=IAHJalousieCore::slatPlan("2/5/$n","2/7/$n",$sources);
                if(empty($p['source'])||($m['tiltFeedback']&&$m['tiltFeedback']!==$p['source']))throw new RuntimeException($m['title'].' – Lamellenquelle prüfen.');
                $m['tiltFeedback']=$p['source'];
            }
            if($issues=$this->houseGuard($m))throw new RuntimeException($m['title'].' – '.implode(', ',$issues));
            if(($m['doorPolicy']??'unknown')==='unknown'){
                $m['doorPolicy']=isset(self::HOUSE_DOORS[$n])?'contact':'not_door';
                if(isset(self::HOUSE_DOORS[$n])){$m['door']=array_key_first(self::HOUSE_DOORS[$n]);$m['doorClosed']=false;}
            }
            if(($m['lockPolicy']??'unknown')==='unknown')$m['lockPolicy']='hardware_verified';
            $m['reviewed']=$m['legacyRetired']=$m['safetyVerified']=true;
            $m['exterior']=true;
            if($m['middlePosition']===-1)$m['middlePosition']=$tilt?50:44;
            if($m['ventPosition']===-1)$m['ventPosition']=70;
            if($issues=IAHJalousieCore::mappingIssues($m,$meta))throw new RuntimeException($m['title'].' – '.implode(', ',$issues));
            $b['refs'][$input]=$ref;
        }
        unset($m);
        if(IAHJalousieRuntime::duplicates($rows,$meta))throw new RuntimeException('Doppelte Aktorzuordnung.');
        foreach(self::HOUSE_EVENTS as $id=>$unused)$b['events'][$id]=$this->houseEvent($id);
        return [$b,$rows,$live];
    }

    private function restoreHouse(array $b):void
    {
        if(count($b['refs']??[])!==26||count($b['events']??[])!==58||empty($b['bridge']))throw new RuntimeException('Keine vollständige Sicherung.');
        foreach(self::HOUSE_CHANNELS as $input=>$spec){
            if(!IPS_VariableExists($input)||!IPS_ScriptExists($spec[3])||$this->officeHash($spec[3])!==$spec[4]
                ||!in_array(IPS_GetVariable($input)['VariableCustomAction'],[$spec[3],$b['bridge']],true))
                throw new RuntimeException('Fremde Änderung #'.$input.' bleibt erhalten.');
        }
        foreach($b['events'] as $id=>$active)$this->houseEvent($id);
        $this->restoreOldSlats(array_keys($this->oldBackups()));
        $this->WriteAttributeString('TransferStage','restoring');
        $this->WriteAttributeString('Approvals','{}');
        foreach($b['refs'] as $input=>$ref){
            $this->visualRestore($ref);
            $old=self::HOUSE_CHANNELS[$input][3];
            if(IPS_GetVariable($input)['VariableCustomAction']!==$old)IPS_SetVariableCustomAction($input,$old);
            if(IPS_GetVariable($input)['VariableCustomAction']!==$old)throw new RuntimeException('Rücksicherung Aktion #'.$input);
        }
        foreach($b['events'] as $id=>$active){
            if($this->houseEvent($id)!==$active)IPS_SetEventActive($id,$active);
            if($this->houseEvent($id)!==$active)throw new RuntimeException('Rücksicherung Ereignis #'.$id);
        }
        foreach($b['props'] as $key=>$value)IPS_SetProperty($this->InstanceID,$key,$value);
        IPS_ApplyChanges($this->InstanceID);
        foreach($b['props'] as $key=>$value)if(IPS_GetProperty($this->InstanceID,$key)!==$value)throw new RuntimeException('Rücksicherung prüfen: '.$key);
        $this->WriteAttributeString('Approvals',$b['approvals']);
        $this->WriteAttributeString('TransferStage','');
        $this->WriteAttributeString('HouseBackup','[]');
    }

    public function HouseTransfer(string $operation):string
    {
        if($this->cleanupStarted())return 'Endgültige Migration. Rücknahme gesperrt.';
        if(!IPS_SemaphoreEnter(self::PREFIX.$this->InstanceID,1000))return 'Steuerung beschäftigt.';
        try{
            if(IPS_HasChanges($this->InstanceID)||json_decode($this->GetBuffer('Queue'),true))return 'Erst Änderungen speichern und Stillstand abwarten.';
            if($operation==='retireOld')return $this->retireOldControllers();
            if($operation==='restoreOld'){
                $this->restoreOldSlats(array_keys($this->oldBackups()));
                return 'Alte Lamellenzuordnungen wiederhergestellt. Automatik bleibt aus.';
            }
            if($operation==='restore'){
                $this->restoreHouse($this->houseSnapshot());
                return '26 bisherige Aktionen, Links und Ereigniszustände wiederhergestellt.';
            }
            if($this->houseSnapshot()||$this->houseModeState()!=='')return 'Haussicherung vorhanden. Keine erneute Übernahme.';
            [$b,$rows,$live]=$this->prepareHouse();
            if($operation!=='confirmedManual')return '26 Kanäle technisch zugeordnet. 58 Anzeigeereignisse geprüft. Keine Fahrt.';
            $bridge=(int)$this->ReadAttributeString('HouseBridge');
            if(!$bridge||!IPS_ScriptExists($bridge)){
                $bridge=IPS_CreateScript(0);
                if(!$bridge)throw new RuntimeException('Eingangsskript fehlt.');
                IPS_SetParent($bridge,$this->InstanceID);
                IPS_SetName($bridge,'Jalousien – bisherige Bedieneingänge');
                IPS_SetScriptContent($bridge,$this->houseBridgeCode());
                $this->WriteAttributeString('HouseBridge',(string)$bridge);
            }
            if(IPS_GetParent($bridge)!==$this->InstanceID||trim(str_replace("\r","",IPS_GetScriptContent($bridge)))!==trim($this->houseBridgeCode()))throw new RuntimeException('Eingangsskript geändert.');
            $b['bridge']=$bridge;
            $this->WriteAttributeString('HouseBackup',IAHLightingCatalog::json($b));
            if($this->houseSnapshot()!==$b)throw new RuntimeException('Sicherung prüfen.');
            try{
                $this->WriteAttributeString('TransferStage','installing');
                foreach($b['events'] as $id=>$active){
                    if($active)IPS_SetEventActive($id,false);
                    if($this->houseEvent($id))throw new RuntimeException('Ereignis noch aktiv #'.$id);
                }
                foreach($b['refs'] as $input=>$ref){
                    if(IPS_GetVariable($input)['VariableCustomAction']!==self::HOUSE_CHANNELS[$input][3])throw new RuntimeException('Aktion geändert #'.$input);
                    IPS_SetVariableCustomAction($input,$bridge);
                    if(IPS_GetVariable($input)['VariableCustomAction']!==$bridge)throw new RuntimeException('Aktion nicht übernommen #'.$input);
                    $view=$this->visualSync($rows[$ref],[], $live[$ref],false,true);
                    if($view['state']!=='linked')throw new RuntimeException('Link #'.$input.' – '.$view['state']);
                }
                IPS_SetProperty($this->InstanceID,'Mappings',IAHLightingCatalog::json(array_values($rows)));
                foreach(['OfficeOnly'=>false,'OfficeManualWidget'=>false,'OwnershipConfirmed'=>true,'ControlEnabled'=>true] as $key=>$value)
                    IPS_SetProperty($this->InstanceID,$key,$value);
                IPS_ApplyChanges($this->InstanceID);
                $stored=$this->mappings();$approved=[];$meta=[IAHJalousieRuntime::class,'metadata'];
                if(!$this->ReadPropertyBoolean('ControlEnabled')||!$this->ReadPropertyBoolean('OwnershipConfirmed')||$this->ReadPropertyBoolean('OfficeOnly'))
                    throw new RuntimeException('Modus nicht übernommen.');
                foreach($rows as $ref=>$m){
                    $seal=IAHJalousieCore::seal($m,$meta);
                    if(!isset($stored[$ref])||$seal!==IAHJalousieCore::seal($stored[$ref],$meta))throw new RuntimeException('Speicherung prüfen: '.$m['title']);
                    $approved[$ref]=$seal;
                }
                $this->WriteAttributeString('Approvals',IAHLightingCatalog::json($approved));
                $this->WriteAttributeString('TransferStage','manual');
            }catch(Throwable $e){
                try{$this->restoreHouse($b);}catch(Throwable $rollback){throw new RuntimeException($e->getMessage().' Rücksicherung erforderlich: '.$rollback->getMessage());}
                return 'Zurückgesetzt. '.$e->getMessage();
            }
            return '26 Jalousien manuell übernommen. Keine Fahrt. Windberuhigung abwarten; Diagnose aktualisieren.';
        }catch(Throwable $e){return 'Hausübernahme: '.$e->getMessage();}
        finally{IPS_SemaphoreLeave(self::PREFIX.$this->InstanceID);}
    }

    public function HouseInput(int $input,int $value):bool
    {
        if($this->houseModeState()!=='manual'||!isset(self::VIEW_COMMANDS[$value]))return false;
        $b=$this->houseSnapshot();$ref=$b['refs'][$input]??'';
        if($ref===''||IPS_GetVariable($input)['VariableCustomAction']!==$b['bridge'])return false;
        // A legacy script can fan a group out to individual inputs. Skip the door
        // without interrupting the rest. Direct controls use visualCommand or DEVICE.
        if(IAHJalousieCore::directOnly(['legacyAction'=>$input])){
            $this->SetValue('LastCommand','Wintergarten Tür übersprungen – nur direkt bedienbar.');
            return true;
        }
        return str_ends_with($this->ExecuteScene('DEVICE:'.$ref,self::VIEW_COMMANDS[$value]),'Aufträge vorgemerkt (noch nicht bestätigt).');
    }
}
