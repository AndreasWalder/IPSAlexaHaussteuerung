<?php
declare(strict_types=1);

final class IAHCookingCatalog
{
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
            foreach ($document->xpath('//w:body/w:p') ?: [] as $paragraph) {
                $paragraph->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $paragraph->registerXPathNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
                $parts = array_map(static fn(SimpleXMLElement $part): string => (string)$part,
                    $paragraph->xpath('./w:r/w:t | ./w:hyperlink/w:r/w:t') ?: []);
                $title = trim(preg_replace('/\s+/u', ' ', implode('', $parts)) ?? '');
                $key = self::key($title);
                if ($key === 'inhaltsverzeichnis') break;
                if (in_array($key, $sections, true)) {
                    $current = null;
                    continue;
                }
                $heading = $paragraph->xpath('./w:pPr/w:pStyle[starts-with(@w:val,"Heading") or starts-with(@w:val,"berschrift") or starts-with(@w:val,"Überschrift")]');
                $large = $paragraph->xpath('./w:r[w:t]/w:rPr/w:sz[number(@w:val) >= 36 or (number(@w:val) >= 32 and ../w:b and ../w:color)]');
                if ($key !== '' && ($heading || $large)) {
                    $current = count($recipes);
                    $recipes[] = ['id'=>substr(hash('sha256', $key . ':' . $current), 0, 20),
                        'title'=>$title, 'image'=>''];
                }
                if ($imageDirectory === null || $current === null || $recipes[$current]['image'] !== '') continue;
                foreach ($paragraph->xpath('.//a:blip') ?: [] as $image) {
                    $relation = $image->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $entry = $media[(string)$relation['embed']] ?? '';
                    if ($entry === '') continue;
                    $bytes = self::readEntry($zip, $entry);
                    if ($bytes === null) continue;
                    $mime = (@getimagesizefromstring($bytes) ?: [])['mime'] ?? '';
                    $extension = ['image/jpeg'=>'jpg', 'image/png'=>'png'][$mime] ?? '';
                    if ($extension === '') continue;
                    $name = 'kochen-' . hash('sha256', $bytes) . '.' . $extension;
                    $file = $imageDirectory . DIRECTORY_SEPARATOR . $name;
                    if (is_file($file) || @file_put_contents($file, $bytes, LOCK_EX) === strlen($bytes)) {
                        $recipes[$current]['image'] = $name;
                        break;
                    }
                }
            }
            return $recipes;
        } finally {
            $zip->close();
        }
    }

    public static function find(array $recipes, string $spoken): array
    {
        $key = self::key($spoken);
        $explicit = preg_match('/^(?:oeffne |zeige (?:mir )?)?(?:das )?rezept (?:fuer |von )?/', $key) === 1;
        $key = preg_replace('/^(?:oeffne |zeige (?:mir )?)?(?:das )?rezept (?:fuer |von )?|^(?:oeffne |zeige (?:mir )?)/', '', $key) ?? '';
        if (in_array($key, ['kochen', 'kochmappe', 'rezepte', 'braten und backen'], true)) {
            return ['page'=>0];
        }
        if ($key === '') return [];
        $exact = $aliases = [];
        foreach ($recipes as $recipe) {
            if (self::key($recipe['title']) === $key) $exact[] = $recipe;
            elseif (self::key(preg_replace('/\([^)]*\)/u', '', $recipe['title']) ?? '') === $key) $aliases[] = $recipe;
        }
        $matches = $exact ?: $aliases;
        if (count($matches) === 1) return ['recipe'=>$matches[0]];
        if ($matches !== []) return ['choices'=>$matches];
        return $explicit ? ['missing'=>true] : [];
    }
}
