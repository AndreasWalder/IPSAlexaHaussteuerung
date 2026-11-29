<?php
declare(strict_types=1);

final class IAHCookingAssistant
{
    public static function command(string $spoken): array
    {
        $text = preg_replace('/^(?:(?:bitte|kannst du|frage|sage? mir|zeige? mir|lies mir|lies) )+/', '',
            IAHCookingCatalog::key($spoken)) ?? '';
        if (preg_match('/^(?:wie|was|welche|bei welcher|kann ich|gaere?|dampfgare?)\b/', $text)
            && preg_match('/\b(?:machen|mache|zubereiten|zubereitung|gar(?:en|e|t|zeit)|dampfgaren|kochen|koche|reis|backen|backe|aufswaermen|aufwaermen|einschub|lochblech|garbehaelter|blech|einstellungen|programm)\b/', $text)) {
            $role = match (true) {
                preg_match('/\bdampf ?(?:garer|back ?ofen|ofen)\b/', $text) === 1 => 'steam',
                preg_match('/\b(?:mikrowelle|mi[ck]ro ?back ?ofen)\b/', $text) === 1 => 'microwave',
                preg_match('/\b(?:koch ?feld|induktionsfeld|herd)\b/', $text) === 1 => 'hob',
                preg_match('/\b(?:back ?ofen|backrohr|ofen)\b/', $text) === 1 => 'oven',
                default => ''
            };
            if ($role !== '') return ['kind'=>'deviceAdvice','role'=>$role];
        }
        if (preg_match('/^was kann ich mit (.+) (?:kochen|backen|machen)$/', $text, $match)) {
            $terms = preg_split('/\s+(?:und|sowie|plus)\s+/u', preg_replace('/^(?:nur|noch) /', '', $match[1]) ?? '');
            return ['kind'=>'search','terms'=>$terms ?: [], 'few'=>true];
        }
        if (preg_match('/^(?:suche |finde |zeige? |welche |gibt es |was kann ich (?:kochen|backen) )?(?:rezepte? (?:mit|aus)|mit) (.+)$/', $text, $match)) {
            $terms = preg_split('/\s+(?:und|sowie|plus)\s+|,\s*/u', self::searchText($spoken, $match[1]));
            return ['kind'=>'search','terms'=>$terms ?: [], 'few'=>str_starts_with($match[1], 'nur ')];
        }
        if (preg_match('/^(?:(?:die|meine|rezept) )?(?:einstellungen|geraeteeinstellungen|werte)(?: aus dem rezept)? (?:uebernehmen|anwenden|zeigen)\b|^(?:uebernimm|verwende) (?:bitte )?(?:die )?(?:rezept )?einstellungen\b/', $text)) {
            return ['kind'=>'settings'];
        }
        if (preg_match('/^(?:welche |was fuer |die |alle )?zutaten\b|^was (?:fuer zutaten )?brauche ich dafuer\b/', $text)) {
            return ['kind'=>'ingredients'];
        }
        if (in_array($text, ['vorlesen','weiter vorlesen','noch einmal','wiederholen'], true)) {
            return ['kind'=>'step','step'=>'current','contextOnly'=>true];
        }
        if (preg_match('/^(?:alle |die ganze |die |ganze |komplette )?(?:kochschritte|schritte|zubereitung|rezept)(?: (?:vorlesen|vor|lesen))+$/', $text)
            || in_array($text, ['alle schritte','ganze zubereitung','komplette zubereitung'], true)) return ['kind'=>'steps'];
        if (preg_match('/^(?:(?:wiederhole|was ist|wie lautet) )?(?:(?:der|den|die|das) )?(?:((?:erste|zweite|dritte|vierte|fuenfte|sechste|siebte|achte|neunte|zehnte|letzte|naechste|vorherige|aktuelle)[nr]?) )?(?:schritt|zubereitungsschritt|zubereitung)(?: (?:nummer )?(\d+|eins|zwei|drei|vier|fuenf|sechs|sieben|acht|neun|zehn))?(?: (?:vorlesen|vor|lesen|zeigen|wiederholen))*$/', $text, $match)) {
            $word = rtrim($match[1] ?? '', 'nr');
            $ordinals = ['erste'=>1,'zweite'=>2,'dritte'=>3,'vierte'=>4,'fuenfte'=>5,'sechste'=>6,
                'siebte'=>7,'achte'=>8,'neunte'=>9,'zehnte'=>10];
            $step = $ordinals[$word] ?? IAHCookingCatalog::choiceNumber($match[2] ?? '');
            return ['kind'=>'step','step'=>$step ?: match ($word) {
                'letzte'=>'last','naechste'=>'next','vorherige'=>'previous', default=>'current'
            }];
        }
        if (preg_match('/^(?:naechster|weiter|mach weiter)(?: schritt)?$|^wie geht es weiter$|^(?:und )?dann$/', $text)) return ['kind'=>'step','step'=>'next','contextOnly'=>true];
        if (preg_match('/^(?:geraeteempfehlung|empfohlene geraete)$|^(?:welche geraete|welches geraet)\b.*\b(?:brauche|dafuer|rezept|kochen|verwenden)\b/', $text)) return ['kind'=>'devices'];
        if (preg_match('/^(?:wie (?:lange|lang|heiss|warm)|bei welcher temperatur|wie viel grad|welche temperatur)\b.*\b(?:dafuer|rezept|backen|ofen|kochen|garen|braten|heissluft)\b|^wie lang(?:e)? dauert (?:das|es)$/', $text)) {
            return ['kind'=>'cookingSettings','contextOnly'=>true];
        }
        if (preg_match('/\b(?:fuers rezept|zum rezept|beim kochen|in diesem rezept|in der kochmappe|dafuer|dabei|dazu|statt|stattdessen|alternativ|ersetzen|weglassen|als ersatz|kann ich auch|brauche ich|zutaten|portionen|garzeit|vorbereiten|aufbewahren|einfrieren|haltbar|haelt das)\b/', $text)
            && preg_match('/^(?:was|wie|welche[rsn]?|kann|koennte|darf|muss|geht|womit|warum|wann|brauche|soll|sollte|ich)\b/', $text)) {
            return ['kind'=>'question','contextOnly'=>!preg_match('/\b(?:rezept|kochmappe)\b/', $text)];
        }
        return [];
    }

    public static function isOpenCookingQuestion(string $spoken): bool
    {
        $text = IAHCookingCatalog::key($spoken);
        if (preg_match('/\b(?:wohnzimmer|technikraum|heizung|rollladen|jalousie|garten|stromverbrauch)\b/', $text)) return false;
        return preg_match('/^(?:(?:bitte|frage|sag mir|sage mir|kannst du mir sagen|zeige mir|zeig mir) )*(?:wie|was|welche[rsn]?|womit|wodurch|warum|wann|wieviel|wie viel|kann ich|darf ich|soll ich|muss ich|gibt es|brauche ich|bei welcher|rezept fuer)\b/', $text) === 1;
    }

    public static function adviceCards(array $advice): array
    {
        $labels = ['mode'=>'Betriebsart','temperature'=>'Temperatur','duration'=>'Garzeit',
            'tray'=>'Blech oder Einsatz','level'=>'Einschub','liquid'=>'Flüssigkeit'];
        $cards = [];
        foreach ($labels as $field=>$label) {
            if (!is_string($advice[$field] ?? null)) continue;
            $value = trim(strip_tags($advice[$field]));
            if ($value !== '') $cards[] = ['label'=>$label,'value'=>mb_substr($value,0,110)];
        }
        return $cards;
    }

    private static function searchText(string $spoken, string $fallback): string
    {
        // Preserve explicitly spoken comma separators before normalizing terms.
        $tail = preg_split('/\b(?:rezepte?\s+(?:mit|aus)|mit)\s+/iu', $spoken, 2);
        return preg_replace('/^(?:nur|noch)\s+/iu', '', trim($tail[1] ?? $fallback)) ?? $fallback;
    }

    public static function terms(array $terms): array
    {
        $clean = [];
        foreach (array_slice($terms, 0, 8) as $term) {
            if (!is_string($term)) continue;
            $key = IAHCookingCatalog::key($term);
            if ($key !== '' && mb_strlen($key) <= 48) $clean[$key] = true;
        }
        return array_keys($clean);
    }

    public static function search(array $recipes, array $terms, bool $few): array
    {
        if ($terms === []) return [];
        $forms = [
            'ei'=>['ei','eier','eiern'],'eier'=>['ei','eier','eiern'],'eiern'=>['ei','eier','eiern'],
            'apfel'=>['apfel','aepfel','aepfeln'],'aepfel'=>['apfel','aepfel','aepfeln'],
            'kartoffel'=>['kartoffel','kartoffeln','erdaepfel'],'kartoffeln'=>['kartoffel','kartoffeln','erdaepfel'],
            'sahne'=>['sahne','schlagobers','schlagrahm','rahm'], 'schlagobers'=>['sahne','schlagobers','schlagrahm','rahm'],
            'zwiebel'=>['zwiebel','zwiebeln'], 'zwiebeln'=>['zwiebel','zwiebeln']
        ];
        $results = [];
        foreach ($recipes as $recipe) {
            $lines = array_map(static fn(string $line): string => ' '.IAHCookingCatalog::key($line).' ',
                array_column($recipe['ingredients'] ?? [], 'text'));
            $matched = [];
            foreach ($terms as $term) {
                $found = false;
                foreach ($lines as $index=>$line) {
                    foreach ($forms[$term] ?? [$term] as $word) {
                        if (str_contains($line, ' '.$word.' ')) {
                            $found = true;
                            $matched[$index] = true;
                            break;
                        }
                    }
                }
                if (!$found) continue 2;
            }
            $results[] = ['recipe'=>$recipe,'extra'=>count($lines)-count($matched)];
        }
        if ($few) usort($results, static fn(array $a,array $b): int => $a['extra'] <=> $b['extra']);
        return array_column($results, 'recipe');
    }

    /** Suggestions describe the recipe. They carry no device command or writable variable ID. */
    public static function recommendations(array $recipe, array $devices): array
    {
        $matches = [];
        $settings = [];
        foreach ($recipe['steps'] ?? [] as $index=>$step) {
            $key = IAHCookingCatalog::key($step);
            $role = match (true) {
                preg_match('/\bmikrowelle\b|\bmikrowellenmodus\b/', $key) === 1 => 'microwave',
                preg_match('/\b(?:dampfgar\w*|dampfbackofen)\b/', $key) === 1 => 'steam',
                preg_match('/\b(?:backofen|backrohr|heissluft|umluft|unterhitze)\b/', $key) === 1 => 'oven',
                default => ''
            };
            if ($role !== '') {
                $matches[$role] = true;
                $mode = match (true) {
                    $role === 'microwave' => 'Mikrowelle',
                    $role === 'steam' => 'Dampfgaren',
                    str_contains($key,'unterhitze') && str_contains($key,'ober') => 'Ober-/Unterhitze',
                    str_contains($key,'heissluft') => 'Heißluft',
                    str_contains($key,'umluft') => 'Umluft',
                    default => ''
                };
                preg_match_all('/(?<![\d,])(\d{2,3})\s*(?:(?:°\s*)?[-–]\s*\d{2,3}\s*)?(?:°\s*C?|Grad\b)/iu', $step, $temperatures);
                preg_match_all('/\b(?:\d+\s*[-–]\s*)?\d+\s*(?:Min(?:\.|uten\b)|Std(?:\.|unden\b)|Stunden?\b|Sek(?:\.|unden\b))/iu', $step, $durations);
                preg_match_all('/\b\d+\s*(?:Watt\b|W\b)/iu', $step, $powers);
                if ($mode !== '' || !empty($temperatures[0]) || !empty($durations[0]) || !empty($powers[0])) {
                    $settings[] = ['step'=>$index+1,'role'=>$role,'deviceId'=>$devices[$role]['id']??null,
                        'device'=>$devices[$role]['name']??self::deviceLabel($role), 'mode'=>$mode,
                        'temperatures'=>array_values(array_unique(array_map('trim',$temperatures[0]))),
                        'times'=>array_values(array_unique($durations[0])), 'powers'=>array_values(array_unique($powers[0])),
                        'sourceText'=>$step, 'status'=>'preview_only'];
                }
            }
            if (preg_match('/\b(?:kochfeld|herd|pfanne|topf|aufkochen|salzwasser|kochtopf|anbraten|frittieren|kochen)\b/', $key)) $matches['hob']=true;
            if (preg_match('/\bkuehlschrank\b/', $key)) $matches['fridge']=true;
            if (preg_match('/\bwaffeleisen\b/', $key)) $matches['waffle']=true;
            if (preg_match('/\b(?:stabmixer|puerierstab|pueriergeraet)\b/', $key)) $matches['blender']=true;
            if (preg_match('/\bmultixer\b/', $key)) $matches['multixer']=true;
        }
        $labels = [];
        foreach (array_keys($matches) as $role) $labels[] = $devices[$role]['name'] ?? self::deviceLabel($role);
        return ['devices'=>array_values(array_unique($labels)), 'settings'=>$settings];
    }

    private static function deviceLabel(string $role): string
    {
        return ['oven'=>'Backofen','steam'=>'Dampfgarer','microwave'=>'Mikrowelle','hob'=>'Kochfeld',
            'fridge'=>'Kühlschrank','waffle'=>'Waffeleisen','blender'=>'Stabmixer','multixer'=>'Multixer'][$role];
    }

    public static function settingsSpeech(array $settings): string
    {
        $lines = [];
        foreach (array_slice($settings, 0, 8) as $setting) {
            $values = array_merge([$setting['mode']], $setting['temperatures'], $setting['powers'], $setting['times']);
            $lines[] = 'Schritt '.$setting['step'].', '.$setting['device'].': '
                .implode(', ', array_filter($values, static fn(string $part):bool=>$part!==''));
        }
        return implode('. ', $lines);
    }
}
