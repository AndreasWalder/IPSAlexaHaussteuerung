<?php
declare(strict_types=1);

// Vom Nutzer bestaetigte Zuordnungen; vor dem Import Typ und Herkunft pruefen.
return [
    'haustuer' => [
        'title'=>'Haustür', 'room'=>'Garderobe', 'floor'=>'EG',
        'instanceId'=>27 * 1000 + 933, 'contactId'=>47 * 1000 + 964,
        'synonyms'=>['Haustuer','Eingangstür','Eingangstuer','Tür im Eingangsbereich'],
    ],
    'wintergartentuer' => [
        'title'=>'Wintergartentür', 'room'=>'Wintergarten', 'floor'=>'EG',
        'instanceId'=>25 * 1000 + 417, 'contactId'=>24 * 1000 + 14,
        'synonyms'=>['Wintergartentuer','Wintergarten Tür','Wintergarten Tuer',
            'Tür im Wintergarten','Tuer im Wintergarten'],
    ],
];
