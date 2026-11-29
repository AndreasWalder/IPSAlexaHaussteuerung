<?php
declare(strict_types=1);

final class IAHCookingCatalog
{
    public const FORMAT_VERSION = 3;

    public static function key(string $value): string
    {
        $value = strtr(mb_strtolower($value, 'UTF-8'), ['ä'=>'ae', 'ö'=>'oe', 'ü'=>'ue', 'ß'=>'ss']);
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? '');
    }

    private static function readEntry(ZipArchive $zip, string $entry): ?string
    {
        $stat = $zip->statName($entry);
        $size = (int)($stat['size'] ?? 0);
        if ($stat === false || $size <= 0 || $size > 8 * 1024 * 1024) {
            return null;
        }
        // A fixed length makes PHP reserve that buffer even for tiny ZIP entries.
        $contents = $zip->getFromIndex($stat['index'], $size);
        return is_string($contents) && strlen($contents) === $size ? $contents : null;
    }

    private static function xml(ZipArchive $zip, string $entry): SimpleXMLElement
    {
        $xml = self::readEntry($zip, $entry);
        if ($xml === null || stripos($xml, '<!DOCTYPE') !== false) {
            throw new RuntimeException('Die Word-Datei ist unvollständig.');
        }
        $document = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if (!$document instanceof SimpleXMLElement) {
            throw new RuntimeException('Die Word-Datei ist nicht lesbar.');
        }
        $document->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $document->registerXPathNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        return $document;
    }

    public static function read(string $path, ?string $imageDirectory): array
    {
        if (!class_exists(ZipArchive::class) || !function_exists('simplexml_load_string')) {
            throw new RuntimeException('PHP benötigt ZipArchive und SimpleXML für die Kochmappe.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Die Kochmappe lässt sich nicht öffnen.');
        }
        try {
            $media = [];
            $relationships = self::xml($zip, 'word/_rels/document.xml.rels');
            foreach ($relationships->children('http://schemas.openxmlformats.org/package/2006/relationships') as $relation) {
                $attributes = $relation->attributes();
                $target = (string)$attributes['Target'];
                if (preg_match('~^media/[a-z0-9_.-]+\.(?:jpe?g|png)$~iD', $target)) {
                    $media[(string)$attributes['Id']] = 'word/' . $target;
                }
            }
            $recipes = [];
            $current = null;
            $sections = ['gebaeck','kekse','vorspeisen','suppen','hauptspeisen','nachspeisen',
                'getraenke','saefte und sirupe','marmeladen'];
            $document = self::xml($zip, 'word/document.xml');
            $paragraphs = $document->xpath('//w:body/w:p') ?: [];
            $tableOfContents = [];
            $styledTitles = [];
            $inTableOfContents = false;
            foreach ($paragraphs as $paragraph) {
                $paragraph->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $title = implode(' ', self::paragraphLines($paragraph));
                if (self::key($title) === 'inhaltsverzeichnis') {
                    $inTableOfContents = true;
                } elseif ($inTableOfContents && $title !== '') {
                    $tableOfContents[self::titleKey($title)] = true;
                } elseif ($title !== '' && self::isRecipeHeading($paragraph)) {
                    $styledTitles[self::titleKey($title)] = true;
                }
            }
            $body = [];
            foreach ($paragraphs as $paragraph) {
                $paragraph->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $paragraph->registerXPathNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
                $lines = self::paragraphLines($paragraph);
                $title = implode(' ', $lines);
                $key = self::key($title);
                if ($key === 'inhaltsverzeichnis') break;
                if (in_array($key, $sections, true)) {
                    $current = null;
                    continue;
                }
                $titleKey = self::titleKey($title);
                $boldTitle = isset($tableOfContents[$titleKey]) && !isset($styledTitles[$titleKey])
                    && $paragraph->xpath('./w:r[w:t]/w:rPr/w:b[not(@w:val="0" or @w:val="false")]');
                if ($key !== '' && (self::isRecipeHeading($paragraph) || $boldTitle)) {
                    $current = count($recipes);
                    $recipes[] = ['id'=>substr(hash('sha256', $key . ':' . $current), 0, 20),
                        'title'=>$title, 'image'=>''];
                } elseif ($current !== null && $imageDirectory !== null) {
                    foreach ($lines ?: [''] as $line) $body[$current][] = $line;
                }
                if ($imageDirectory === null || $current === null || $recipes[$current]['image'] !== '') continue;
                foreach ($paragraph->xpath('.//a:blip') ?: [] as $image) {
                    $relation = $image->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $entry = $media[(string)$relation['embed']] ?? '';
                    if ($entry === '') continue;
                    $bytes = self::readEntry($zip, $entry);
                    if ($bytes === null) continue;
                    $imageSize = @getimagesizefromstring($bytes) ?: [];
                    $mime = $imageSize['mime'] ?? '';
                    $extension = ['image/jpeg'=>'jpg', 'image/png'=>'png'][$mime] ?? '';
                    if ($extension === '') continue;
                    $name = 'kochen-' . hash('sha256', $bytes) . '.' . $extension;
                    $file = $imageDirectory . DIRECTORY_SEPARATOR . $name;
                    if (is_file($file) || @file_put_contents($file, $bytes, LOCK_EX) === strlen($bytes)) {
                        $recipes[$current]['image'] = $name;
                        $recipes[$current]['imageRatio'] = round($imageSize[0] / max(1, $imageSize[1]), 4);
                        break;
                    }
                }
            }
            foreach ($body as $index => $lines) {
                $recipes[$index] += self::details($lines);
            }
            return $recipes;
        } finally {
            $zip->close();
        }
    }

    private static function paragraphLines(SimpleXMLElement $paragraph): array
    {
        $text = '';
        foreach ($paragraph->xpath('./w:r/* | ./w:hyperlink/w:r/*') ?: [] as $part) {
            $text .= match ($part->getName()) {
                't' => (string)$part,
                'br', 'cr' => "\n",
                'tab' => ' ',
                default => ''
            };
        }
        $lines = array_map(static fn(string $line): string => trim(preg_replace('/\s+/u', ' ', $line) ?? ''),
            explode("\n", $text));
        return array_values(array_filter($lines, static fn(string $line): bool => $line !== ''));
    }

    private static function isRecipeHeading(SimpleXMLElement $paragraph): bool
    {
        return (bool)$paragraph->xpath('./w:pPr/w:pStyle[starts-with(@w:val,"Heading") or starts-with(@w:val,"berschrift") or starts-with(@w:val,"Überschrift")]')
            || (bool)$paragraph->xpath('./w:r[w:t]/w:rPr/w:sz[number(@w:val) >= 36 or (number(@w:val) >= 32 and ../w:b and ../w:color)]');
    }

    private static function titleKey(string $title): string
    {
        return self::key(preg_replace('/\s*\([^)]*(?:port\.?|portionen|personen|stück)[^)]*\)\s*$/iu', '', $title) ?? $title);
    }

    private static function details(array $lines): array
    {
        $ingredients = [];
        $steps = [];
        $mode = 'ingredients';
        $group = '';
        $previousBlank = false;
        $explicitPreparation = false;
        foreach ($lines as $index => $line) {
            if ($line === '') {
                $previousBlank = true;
                continue;
            }
            if (preg_match('/^(?:(?:weitere\s+)?zubereitung|anleitung|arbeitsschritte)(?:\s*:\s*(.*))?$/iu', $line, $heading)) {
                $mode = 'steps';
                $explicitPreparation = true;
                $line = $heading[1] ?? '';
            } elseif (preg_match('/^zutaten\b/i', $line)) {
                $mode = 'ingredients';
                $explicitPreparation = false;
                $group = '';
                $line = trim(explode(':', $line, 2)[1] ?? '');
                if (preg_match('/^\([^()]*\)$/u', $line)) $line = '';
            } elseif (preg_match('/^(teig|mürbteig|fülle|füllung|belag|creme|glasur|schokoladeglasur|guss|sauce|tomatensauce|soße|marinade|mohnfülle|topfenmasse|spätzle|apfelmus)(?:\s*:\s*(.*))?$/iu', $line, $heading)) {
                $mode = 'ingredients';
                $explicitPreparation = false;
                $group = $heading[1];
                $line = $heading[2] ?? '';
            }
            if ($line === '') continue;

            $numbered = preg_match('/^(?:schritt\s+)?[1-9]\d?[.)]\s+/iu', $line) === 1;
            $quantity = self::startsWithQuantity($line);
            $nextQuantity = self::startsWithQuantity($lines[$index + 1] ?? '');
            if ($quantity && preg_match('/^(.+?)(?:\s+[–—]\s+|,\s+(?=weitere\s+\d))(.+)$/u', $line, $parts)
                && !self::isInstruction($parts[1]) && self::isInstruction($parts[2])) {
                $ingredients[] = ['text'=>trim($parts[1]), 'group'=>$group];
                $line = trim($parts[2]);
            } elseif ($mode === 'ingredients' && !$previousBlank && !$numbered && !$quantity
                && $ingredients !== []) {
                $lastIngredient = array_key_last($ingredients);
                $previous = $ingredients[$lastIngredient]['text'];
                if ((!self::isInstruction($line) && preg_match('/\b(?:und|mit)$/u', $previous))
                    || ($nextQuantity && preg_match('/^\p{Ll}/u', $line) && preg_match('/[,\-]$/u', $previous))
                    || ($nextQuantity && preg_match('/^wenn\b/iu', $line) && !self::isInstruction($line))) {
                    $ingredients[$lastIngredient]['text'] .= ' ' . $line;
                    continue;
                }
            }
            $instruction = self::isInstruction($line);
            if ($numbered || $instruction) {
                $mode = 'steps';
            } elseif (!$explicitPreparation && $mode === 'steps' && $previousBlank && $quantity
                && $nextQuantity) {
                // Word recipes can alternate between ingredient blocks and instructions.
                $mode = 'ingredients';
                $group = '';
            }
            if ($mode === 'steps') {
                $text = $numbered ? preg_replace('/^(?:schritt\s+)?[1-9]\d?[.)]\s+/iu', '', $line) : $line;
                $last = array_key_last($steps);
                if (!$numbered && !$previousBlank && $last !== null && preg_match('/^\p{Ll}/u', $text)
                    && !preg_match('/[.!?]$/u', $steps[$last])) {
                    $steps[$last] .= ' ' . $text;
                } else {
                    $steps[] = $text;
                }
            } else {
                $ingredients[] = ['text'=>$line, 'group'=>$group];
            }
            $previousBlank = false;
        }
        return ['ingredients'=>$ingredients, 'steps'=>$steps];
    }

    private static function startsWithQuantity(string $line): bool
    {
        return preg_match('/^(?:(?:ca\.|etwa|gut)\s+)?(?:\d|[¼½¾⅓⅔⅛])/iu', $line) === 1;
    }

    private static function isInstruction(string $line): bool
    {
        // Parentheses in a shopping-list row often contain a short preparation note.
        $plain = preg_replace('/\([^)]*\)|\bzum\s+\p{L}+/iu', '', $line) ?? $line;
        return preg_match('/\b(?:abkühlen|abschmecken|abschöpfen|abtropfen|abwaschen|anbraten|ansch[w]itzen|antauen|aufgießen|aufkochen|auflösen|aufschlagen|auskühlen|ausrollen|auswalken|backen|befetten|bestreichen|bestreuen|dazugeben|durchziehen|einkochen|einrühren|einschlagen|entsteinen|erhitzen|formen|füllen|glasieren|halbieren|herausbacken|herausdrücken|hineingeben|hinzugeben|kneten|kochen|marinieren|mischen|mixen|pürieren|raspeln|rasten|reiben|rollen|rösten|ruhen|rühren|schälen|schlagen|schmelzen|schneiden|schütteln|servieren|sieben|stürzen|teilen|überbacken|übergießen|unterheben|unterziehen|verfeinern|verrühren|vermischen|verteilen|vorheizen|wickeln|wenden|ziehen lassen|zubereiten|zugeben)\b/iu', $plain) === 1
            || preg_match('/^(?:backzeit|kochzeit|ziehzeit|ruhedauer|im vorgeheizten|in den kühlschrank|bei \d+°|tipp\b)/iu', $plain) === 1;
    }

    public static function find(array $recipes, string $spoken): array
    {
        $key = self::key($spoken);
        $explicit = preg_match('/^(?:oeffne |zeige (?:mir )?)?(?:das )?rezept (?:fuer |von )?/', $key) === 1;
        $key = preg_replace('/^(?:oeffne |zeige (?:mir )?)?(?:das )?rezept (?:fuer |von )?|^(?:oeffne |zeige (?:mir )?)/', '', $key) ?? '';
        if (in_array($key, ['kochen', 'kochmappe', 'rezepte', 'braten und backen',
            'kochmenue','koch menue','kuechenmenue','kuechen menue'], true)) {
            return ['page'=>0];
        }
        if ($key === '') return [];
        $exact = $variants = [];
        foreach ($recipes as $recipe) {
            if (self::key($recipe['title']) === $key) $exact[] = $recipe;
            $shortTitle = self::key(preg_replace('/\([^)]*\)/u', '', $recipe['title']) ?? '');
            if ($shortTitle === $key || (mb_strlen($key, 'UTF-8') >= 5 && str_starts_with($shortTitle, $key . ' '))) {
                $variants[] = $recipe;
            }
        }
        $matches = $exact ?: $variants;
        if (count($matches) === 1) return ['recipe'=>$matches[0]];
        if ($matches !== []) return ['choices'=>$matches];
        return $explicit ? ['missing'=>true] : [];
    }

    public static function choiceNumber(string $spoken): int
    {
        $key = self::key($spoken);
        $key = preg_replace('/^(?:nummer|auswahl|option)\s+/', '', $key) ?? '';
        if (preg_match('/^[1-9]\d?$/D', $key)) return (int)$key;
        return ['eins'=>1, 'ein'=>1, 'zwei'=>2, 'zwo'=>2, 'drei'=>3, 'vier'=>4, 'fuenf'=>5,
            'sechs'=>6, 'sieben'=>7, 'acht'=>8, 'neun'=>9, 'zehn'=>10, 'elf'=>11, 'zwoelf'=>12][$key] ?? 0;
    }
}
