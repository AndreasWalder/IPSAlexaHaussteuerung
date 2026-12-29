<?php
declare(strict_types=1);

return (static function (): array {
    $path = dirname(__DIR__).'/library.json';
    $meta = is_readable($path) ? json_decode((string)file_get_contents($path), true) : [];
    return ['type'=>'Label', 'caption'=>'IPSAlexaHaussteuerung · Version '.($meta['version'] ?? 'unbekannt')
        .' · Build '.($meta['build'] ?? 'unbekannt')];
})();
