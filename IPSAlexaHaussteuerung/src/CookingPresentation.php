<?php
declare(strict_types=1);

final class IAHCookingPresentation
{
    private const BACKGROUND = '#09182C';
    private const PANEL = '#142D4B';
    private const ACCENT = '#A9CFFF';
    private const TEXT = '#EFF6FF';
    private const CHECKED = '#76B7FF';
    private const TWO_COLUMNS = '${viewport.width >= 700}';
    private const PAGE_SIZE = 24;
    private const READING_TIME_MS = 15 * 60 * 1000;
    private const IDLE_TIMEOUT_MS = 2 * 60 * 1000;

    public static function imageUrl(array $recipe, string $base, string $token): string
    {
        if ($recipe['image'] !== '' && str_starts_with($base, 'https://') && $token !== '') {
            return $base . '/hook/iah-alexa-icons?f=' . rawurlencode($recipe['image']) . '&token=' . rawurlencode($token);
        }
        $name = IAHCookingCatalog::key($recipe['title']);
        if ($name === 'erdbeer tiramisu') {
            return 'https://img.chefkoch-cdn.de/rezepte/1033988711441/bilder/967399/crop-640x427/erdbeer-tiramisu.jpg';
        }
        if ($name === 'rahmcreme oma') {
            return 'https://www.magic-drinks.com/storage/app/uploads/public/60c/b68/a09/60cb68a09cacc668399281.jpg';
        }
        if (str_contains($name, 'marmelade') || $name === 'preiselbeeren') {
            return 'https://www.nist.gov/sites/default/files/styles/960_x_960_limit/public/images/2019/08/12/jam-jars.jpg?itok=tkN_1Inb';
        }
        return $base !== '' && $token !== ''
            ? $base . '/hook/iah-alexa-icons?f=Kochen.png&token=' . rawurlencode($token) : '';
    }

    private static function button(string $label, string $event, int|string $value = ''): array
    {
        return ['type'=>'TouchWrapper', 'paddingLeft'=>'12dp', 'paddingRight'=>'12dp',
            'onPress'=>['type'=>'SendEvent', 'arguments'=>['iahCooking', $event, $value]],
            'item'=>['type'=>'Text', 'text'=>$label, 'color'=>self::ACCENT, 'fontSize'=>'22dp']];
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function ingredientRows(array $ingredients): array
    {
        $rows = [];
        $group = '';
        foreach ($ingredients as $ingredient) {
            if ($ingredient['group'] !== '' && $ingredient['group'] !== $group) {
                $rows[] = ['heading'=>true, 'text'=>self::escape($ingredient['group'])];
            }
            $group = $ingredient['group'];
            $rows[] = ['heading'=>false, 'text'=>self::escape($ingredient['text'])];
        }
        return $rows;
    }

    private static function ingredientColumns(array $rows): array
    {
        $split = (int)ceil(count($rows) / 2);
        // Keep a group label with at least its first ingredient.
        if ($split > 0 && $rows[$split - 1]['heading']) $split--;
        return [array_slice($rows, 0, $split), array_slice($rows, $split)];
    }

    private static function ingredientList(string $source): array
    {
        $ingredient = ['type'=>'TouchWrapper', 'when'=>'${!data.heading}',
            'bind'=>[['name'=>'ingredientChecked', 'type'=>'boolean', 'value'=>false]],
            'onPress'=>['type'=>'SetValue', 'property'=>'ingredientChecked', 'value'=>'${!ingredientChecked}'],
            'accessibilityLabel'=>'${data.text}',
            'item'=>['type'=>'Container', 'direction'=>'row', 'alignItems'=>'center',
                'paddingTop'=>'4dp', 'paddingBottom'=>'4dp', 'items'=>[
                    ['type'=>'Text','width'=>'27dp','text'=>'${ingredientChecked ? "☑" : "☐"}',
                        'color'=>'${ingredientChecked ? "' . self::CHECKED . '" : "' . self::ACCENT . '"}','fontSize'=>'23dp'],
                    ['type'=>'Text','text'=>'${data.text}','grow'=>1,'shrink'=>1,
                        'color'=>'${ingredientChecked ? "' . self::CHECKED . '" : "' . self::TEXT . '"}',
                        'fontSize'=>'${payload.cooking.largeText && viewport.width >= 700 ? 23 : 20}']
                ]]];
        return ['type'=>'Container','data'=>$source,'items'=>[
            ['type'=>'Text','when'=>'${data.heading}','text'=>'${data.text}',
                'paddingTop'=>'5dp','fontWeight'=>'bold','fontSize'=>'21dp','color'=>self::ACCENT],
            $ingredient
        ]];
    }

    private static function detail(): array
    {
        return ['type'=>'ScrollView', 'width'=>'100%', 'grow'=>1, 'shrink'=>1,
            'item'=>['type'=>'Container', 'width'=>'100%', 'items'=>[
                ['type'=>'Container', 'direction'=>'row', 'alignItems'=>'start', 'justifyContent'=>'spaceBetween',
                    'paddingTop'=>'8dp', 'paddingBottom'=>'12dp', 'items'=>[
                        ['type'=>'Container', 'width'=>'28%', 'alignItems'=>'center', 'items'=>[
                            ['type'=>'Image','source'=>'${payload.cooking.photo}','width'=>'100%',
                                'height'=>'${Math.min(viewport.height * 0.42, (viewport.width - 24) * 0.28 / payload.cooking.imageRatio)}',
                                'scale'=>'best-fit','align'=>'top','borderRadius'=>'6dp']]],
                        ['type'=>'Container', 'width'=>'70%', 'items'=>[
                                ['type'=>'Text','text'=>'Zutaten','fontWeight'=>'bold',
                                    'fontSize'=>'26dp','color'=>self::ACCENT],
                                ['type'=>'Text','when'=>'${payload.cooking.ingredients.length == 0}',
                                    'text'=>'Keine Zutatenliste in der Kochmappe.','color'=>self::TEXT,'fontSize'=>'19dp'],
                                ['type'=>'Container', 'when'=>self::TWO_COLUMNS, 'direction'=>'row',
                                    'justifyContent'=>'spaceBetween', 'alignItems'=>'start', 'items'=>[
                                        self::ingredientList('${payload.cooking.leftIngredients}') + ['width'=>'48%'],
                                        self::ingredientList('${payload.cooking.rightIngredients}') + ['width'=>'48%']
                                    ]],
                                self::ingredientList('${payload.cooking.ingredients}') + ['when'=>'${viewport.width < 700}']
                            ]]
                    ]],
                ['type'=>'Text','text'=>'Zubereitung','fontWeight'=>'bold','color'=>self::ACCENT,
                    'fontSize'=>'27dp','paddingBottom'=>'6dp'],
                ['type'=>'Text','when'=>'${payload.cooking.steps.length == 0}',
                    'text'=>'Für dieses Rezept stehen keine Zubereitungsschritte in der Kochmappe.',
                    'color'=>self::TEXT,'fontSize'=>'19dp'],
                ['type'=>'Container','data'=>'${payload.cooking.steps}','items'=>[
                    ['type'=>'Frame','backgroundColor'=>self::PANEL,'borderRadius'=>'8dp','spacing'=>'5dp',
                        'item'=>['type'=>'Container','direction'=>'row','alignItems'=>'start','padding'=>'9dp','items'=>[
                            ['type'=>'Text','text'=>'${data.number}','width'=>'34dp','color'=>self::ACCENT,
                                'fontSize'=>'23dp','fontWeight'=>'bold'],
                            ['type'=>'Text','text'=>'${data.text}','color'=>self::TEXT,
                                'fontSize'=>'${payload.cooking.largeText && viewport.width >= 700 ? 24 : 21}',
                                'grow'=>1,'shrink'=>1]
                        ]]]
                ]],
                ['type'=>'Text','text'=>'${payload.cooking.recommendation}','color'=>self::ACCENT,
                    'fontWeight'=>'bold','fontSize'=>'21dp','paddingTop'=>'14dp','paddingBottom'=>'6dp']
            ]]];
    }

    private static function recipeCardLayout(): array
    {
        return ['parameters'=>['recipe'], 'item'=>[
            'type'=>'TouchWrapper', 'width'=>'100%', 'accessibilityLabel'=>'${recipe.title}',
            'onPress'=>['type'=>'SendEvent', 'arguments'=>['iahCooking','recipe','${recipe.id}']],
            'item'=>['type'=>'Frame', 'width'=>'100%', 'backgroundColor'=>self::PANEL, 'borderRadius'=>'8dp',
                'item'=>['type'=>'Container','padding'=>'6dp','width'=>'100%', 'items'=>[
                    ['type'=>'Image','source'=>'${recipe.photo}', 'width'=>'100%',
                        'height'=>'${viewport.width >= 700 ? 112 : 88}', 'scale'=>'best-fit'],
                    ['type'=>'Text','text'=>'${recipe.title}', 'color'=>self::TEXT,
                        'fontSize'=>'${viewport.width >= 700 ? 23 : 20}', 'fontWeight'=>'bold',
                        'maxLines'=>3, 'paddingTop'=>'5dp', 'paddingLeft'=>'3dp', 'paddingRight'=>'3dp']
                ]]]
        ]];
    }

    private static function overviewGrid(int $count, int $columns, string $when): array
    {
        $rows = [];
        $width = $columns === 3 ? '32%' : '49%';
        for ($first = 0; $first < $count; $first += $columns) {
            $tiles = [];
            for ($index = $first; $index < $first + $columns; $index++) {
                // Explicit indexes avoid relying on the nested GridSequence data context on Echo.
                $tiles[] = ['type'=>'Container', 'width'=>$width, 'items'=>$index < $count
                    ? [['type'=>'CookingRecipeCard', 'recipe'=>'${payload.cooking.recipes['.$index.']}']]
                    : []];
            }
            $rows[] = ['type'=>'Container','direction'=>'row','justifyContent'=>'spaceBetween',
                'alignItems'=>'start', 'paddingBottom'=>'8dp','items'=>$tiles];
        }
        return ['type'=>'ScrollView', 'width'=>'100%', 'grow'=>1, 'shrink'=>1, 'when'=>$when,
            'item'=>['type'=>'Container','width'=>'100%', 'items'=>$rows]];
    }

    public static function advice(array $plan): array
    {
        $data = ['title'=>self::escape(trim($plan['title']) ?: 'Kochvorschlag'),
            'subject'=>self::escape($plan['device'] !== '' ? $plan['device'].' · KI-Kochvorschlag' : 'KI-Kochvorschlag'),
            'summary'=>self::escape($plan['summary']),'note'=>self::escape($plan['note']), 'cards'=>[]];
        foreach ($plan['cards'] as $card) {
            $data['cards'][] = ['label'=>self::escape($card['label']),'value'=>self::escape($card['value'])];
        }
        $content = [];
        foreach (array_chunk(array_keys($data['cards']),2) as $indexes) {
            $tiles = [];
            foreach ($indexes as $index) {
                $source = 'payload.cooking.cards['.$index.']';
                $tiles[] = ['type'=>'Frame','width'=>'49%','backgroundColor'=>self::PANEL,
                    'borderRadius'=>'10dp','item'=>['type'=>'Container','padding'=>'12dp','items'=>[
                        ['type'=>'Text','text'=>'${'.$source.'.label}','color'=>self::ACCENT,'fontSize'=>'19dp'],
                        ['type'=>'Text','text'=>'${'.$source.'.value}','color'=>self::TEXT,'fontWeight'=>'bold',
                            'fontSize'=>'${viewport.width >= 700 ? 25 : 21}']
                    ]]];
            }
            $content[] = ['type'=>'Container','direction'=>'row','justifyContent'=>'spaceBetween',
                'alignItems'=>'stretch','paddingBottom'=>'8dp','items'=>$tiles];
        }
        $content[] = ['type'=>'Text','text'=>'${payload.cooking.summary}','color'=>self::TEXT,'fontSize'=>'23dp','paddingTop'=>'8dp'];
        $content[] = ['type'=>'Text','when'=>'${payload.cooking.note != ""}','text'=>'${payload.cooking.note}',
            'color'=>self::ACCENT,'fontSize'=>'19dp','paddingTop'=>'8dp'];
        $document = ['type'=>'APL','version'=>'1.4','theme'=>'dark','settings'=>['idleTimeout'=>self::IDLE_TIMEOUT_MS],
            'onMount'=>[['type'=>'Idle','sequencer'=>'CookingReading','screenLock'=>true,'delay'=>self::READING_TIME_MS]],
            'mainTemplate'=>['parameters'=>['payload'],'items'=>[
                ['type'=>'Container','height'=>'100%','width'=>'100%','padding'=>'12dp','backgroundColor'=>self::BACKGROUND,'items'=>[
                    ['type'=>'Container','direction'=>'row','alignItems'=>'center','justifyContent'=>'spaceBetween','items'=>[
                        ['type'=>'Text','text'=>'${payload.cooking.title}','color'=>self::ACCENT,
                            'fontSize'=>'${viewport.width >= 700 ? 32 : 25}','fontWeight'=>'bold','grow'=>1,'shrink'=>1],
                        self::button('Zurück','back','cooking'),
                        self::homeButton()
                    ]],
                    ['type'=>'Text','text'=>'${payload.cooking.subject}','color'=>self::ACCENT,'fontSize'=>'20dp','paddingBottom'=>'10dp'],
                    ['type'=>'ScrollView','width'=>'100%','grow'=>1,'shrink'=>1,
                        'item'=>['type'=>'Container','width'=>'100%','items'=>$content]]
                ]]
            ]]];
        return ['doc'=>$document,'ds'=>['cooking'=>$data],'token'=>'iah-cooking-advice'];
    }

    public static function pageForRecipe(array $recipes, string $recipeId): int
    {
        return intdiv((int)array_search($recipeId,array_column($recipes,'id'),true),self::PAGE_SIZE);
    }

    private static function homeButton(): array
    {
        return ['type'=>'TouchWrapper',
            'onPress'=>['type'=>'SendEvent','arguments'=>['GetHaus','home']],
            'item'=>['type'=>'Text','text'=>'Haus','color'=>self::ACCENT,'fontSize'=>'22dp']];
    }

    public static function render(array $recipes, array $selection, string $base, string $token): array
    {
        $base = rtrim($base, '/');
        $items = [];
        $data = [];
        $navigation = [];
        $numberedChoices = !empty($selection['choices']);
        if (isset($selection['recipe'])) {
            $recipe = $selection['recipe'];
            $title = $recipe['title'];
            $data['photo'] = self::imageUrl($recipe, $base, $token);
            $data['imageRatio'] = max(0.2, (float)($recipe['imageRatio'] ?? 1.25));
            $data['ingredients'] = self::ingredientRows($recipe['ingredients'] ?? []);
            [$data['leftIngredients'], $data['rightIngredients']] = self::ingredientColumns($data['ingredients']);
            $data['steps'] = [];
            foreach ($recipe['steps'] ?? [] as $index => $step) {
                $data['steps'][] = ['number'=>(string)($index + 1), 'text'=>self::escape($step)];
            }
            $data['largeText'] = count($data['ingredients']) <= 14 && count($data['steps']) <= 8;
            $devices = $selection['recommendation']['devices'] ?? [];
            $data['recommendation'] = self::escape('Empfohlene Geräte: '
                .($devices === [] ? 'Keine eindeutige Empfehlung aus dem Rezept.' : implode(', ', $devices)));
            $navigation[] = self::button('Zurück', 'back', 'cooking');
            $items[] = self::detail();
        } else {
            $search = $selection['search'] ?? null;
            $title = $numberedChoices ? 'Welches Rezept möchtest du?'
                : (is_array($search) ? 'Rezepte mit '.implode(', ', $search['terms']) : 'Kochen');
            $pageSize = self::PAGE_SIZE;
            $pages = max(1, (int)ceil(count($recipes) / $pageSize));
            $page = max(0, min($pages - 1, (int)($selection['page'] ?? 0)));
            $data['recipes'] = array_map(static fn(array $recipe): array => [
                'id'=>$recipe['id'], 'title'=>htmlspecialchars($recipe['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'photo'=>self::imageUrl($recipe, $base, $token)
            ], array_slice($recipes, $page * $pageSize, $pageSize));
            if ($numberedChoices) {
                foreach ($data['recipes'] as $index => &$card) $card['title'] = ($index + 1) . '. ' . $card['title'];
                unset($card);
            }
            $items[] = self::overviewGrid(count($data['recipes']), 3, self::TWO_COLUMNS);
            $items[] = self::overviewGrid(count($data['recipes']), 2, '${viewport.width < 700}');
            $controls = [];
            $pagingEvent = is_array($search) ? 'searchPage' : 'page';
            $pageValue = static fn(int $target): string|int => is_array($search)
                ? json_encode($search + ['page'=>$target], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : $target;
            if ($page > 0) $controls[] = self::button('‹ Zurück', $pagingEvent, $pageValue($page - 1));
            $controls[] = ['type'=>'Text', 'text'=>($page + 1).' / '.$pages, 'color'=>self::TEXT,'fontSize'=>'19dp'];
            if ($page + 1 < $pages) $controls[] = self::button('Weiter ›', $pagingEvent, $pageValue($page + 1));
            if (!$numberedChoices) {
                $items[] = ['type'=>'Container', 'direction'=>'row', 'alignItems'=>'center', 'justifyContent'=>'center', 'items'=>$controls];
            }
        }
        if (!$numberedChoices) $navigation[] = self::homeButton();
        $data['title'] = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        array_unshift($items, ['type'=>'Container','direction'=>'row','alignItems'=>'center','justifyContent'=>'spaceBetween',
            'items'=>[
                ['type'=>'Text','text'=>'${payload.cooking.title}','color'=>self::ACCENT,
                    'fontWeight'=>'bold','fontSize'=>'${viewport.width >= 700 ? 34 : 26}','grow'=>1,'shrink'=>1,'maxLines'=>2],
                ...$navigation
            ]]);
        $document = ['type'=>'APL','version'=>'1.4','theme'=>'dark',
            'settings'=>['idleTimeout'=>self::IDLE_TIMEOUT_MS],
            'layouts'=>['CookingRecipeCard'=>self::recipeCardLayout()],
            'mainTemplate'=>['parameters'=>['payload'],'items'=>[
                ['type'=>'Container','height'=>'100%','width'=>'100%','padding'=>'12dp',
                    'backgroundColor'=>self::BACKGROUND,'items'=>$items]
            ]]];
        if (isset($selection['recipe'])) {
            // A separate local sequencer keeps the timer independent of recipe taps and scrolling.
            $document['onMount'] = [['type'=>'Idle','sequencer'=>'CookingReading',
                'screenLock'=>true,'delay'=>self::READING_TIME_MS]];
        }
        return ['doc'=>$document, 'ds'=>['cooking'=>$data], 'token'=>'iah-cooking'];
    }
}
