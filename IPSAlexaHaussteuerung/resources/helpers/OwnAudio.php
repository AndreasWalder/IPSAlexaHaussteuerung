<?php
declare(strict_types=1);

/** Pure, local AudioPlayer response policy. No HTTP, device actions or catalog AI. */
if (!class_exists('IAHOwnAudio', false)) {
    final class IAHOwnAudio
    {
        public const INTENTS = ['HausmusikTestIntent', 'HausmusikPlayIntent', 'HausmusikStopIntent'];

        private static function alias(string $text): string
        {
            return strtolower(strtr(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), [
                'Ä'=>'ä', 'Ö'=>'ö', 'Ü'=>'ü', 'ẞ'=>'ß',
            ]));
        }

        /** Only the explicitly configured exact DNS host, public TLS on 443, no credentials. */
        public static function validUrl(string $url, string $allowedHost): bool
        {
            $host = strtolower(trim($allowedHost));
            if (strlen($host) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $host)
                || preg_match('/\.(?:local|localhost|internal|lan|home|test|invalid|example|onion)$/D', $host)
                || strlen($url) > 4096 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
                || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $url)) return false;
            $p = parse_url($url);
            return is_array($p) && strtolower((string)($p['scheme'] ?? '')) === 'https'
                && strtolower((string)($p['host'] ?? '')) === $host
                && (!isset($p['port']) || $p['port'] === 443)
                && !isset($p['user']) && !isset($p['pass'])
                && !isset($p['fragment'])
                && str_starts_with((string)($p['path'] ?? ''), '/')
                && strlen((string)($p['path'] ?? '')) > 1;
        }

        /** @return array{code:string,speech:string,directive?:array} */
        public static function decide(array $props, string $intent, string $alias): array
        {
            if (!in_array($intent, self::INTENTS, true)) return ['code'=>'unhandled', 'speech'=>''];
            if (($props['OwnAudioEnabled'] ?? false) !== true) {
                return ['code'=>'disabled', 'speech'=>'Hausmusik ist deaktiviert.'];
            }
            if ($intent === 'HausmusikStopIntent') {
                return ['code'=>'stop_sent', 'speech'=>'Ich stoppe die Hausmusik.',
                    'directive'=>['type'=>'AudioPlayer.Stop']];
            }
            $search = self::alias($intent === 'HausmusikTestIntent'
                ? (string)($props['OwnAudioTestAlias'] ?? 'test') : $alias);
            if ($search === '' || strlen($search) > 160) {
                return ['code'=>'missing_alias', 'speech'=>'Welchen eigenen Stream möchtest du hören?'];
            }
            $catalog = json_decode((string)($props['OwnAudioStreams'] ?? '[]'), true);
            if (!is_array($catalog) || !array_is_list($catalog) || count($catalog) > 100) {
                return ['code'=>'invalid_catalog', 'speech'=>'Die Hausmusik-Konfiguration ist ungültig.'];
            }
            $matches = [];
            foreach ($catalog as $row) {
                if (!is_array($row) || ($row['enabled'] ?? false) !== true) continue;
                $name = trim((string)($row['name'] ?? ''));
                $keys = array_map([self::class, 'alias'], explode(',', $name . ',' . (string)($row['aliases'] ?? '')));
                if (in_array($search, $keys, true)) $matches[] = $row;
            }
            if (count($matches) !== 1) {
                return count($matches) === 0
                    ? ['code'=>'not_found', 'speech'=>'Diesen eigenen Stream habe ich nicht gefunden.']
                    : ['code'=>'duplicate_alias', 'speech'=>'Dieser Streamname ist mehrfach vergeben.'];
            }
            $row = $matches[0];
            $name = trim((string)($row['name'] ?? ''));
            $url = trim((string)($row['url'] ?? ''));
            if ($name === '' || strlen($name) > 160 || preg_match('/[\x00-\x1f\x7f<>]/', $name)
                || !self::validUrl($url, (string)($props['OwnAudioAllowedHost'] ?? ''))) {
                return ['code'=>'invalid_stream', 'speech'=>'Für diesen Stream ist keine gültige HTTPS-Adresse eingerichtet.'];
            }
            // Speech never includes the URL, bearer link, or other configuration.
            return ['code'=>'play_sent', 'speech'=>'Ich starte ' . $name . '.',
                'directive'=>[
                    'type'=>'AudioPlayer.Play',
                    'playBehavior'=>'REPLACE_ALL',
                    'audioItem'=>[
                        'stream'=>['token'=>'iah-audio-' . bin2hex(random_bytes(16)), 'url'=>$url, 'offsetInMilliseconds'=>0],
                        'metadata'=>['title'=>$name, 'subtitle'=>'Hausmusik'],
                    ],
                ]];
        }
    }
}
