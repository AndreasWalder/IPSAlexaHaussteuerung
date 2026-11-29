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
                        'color'=>'${ingredientChecked ? "' . self::CHECKED . '" : "' . self::ACCENT . '"}','fontSize'=>'21dp'],
                    ['type'=>'Text','text'=>'${data.text}','grow'=>1,'shrink'=>1,
                        'color'=>'${ingredientChecked ? "' . self::CHECKED . '" : "' . self::TEXT . '"}','fontSize'=>'18dp']
                ]]];
        return ['type'=>'Container','data'=>$source,'items'=>[
            ['type'=>'Text','when'=>'${data.heading}','text'=>'${data.text}',
                'paddingTop'=>'5dp','fontWeight'=>'bold','fontSize'=>'18dp','color'=>self::ACCENT],
            $ingredient
        ]];
    }

    private static function detail(): array
    {
        return ['type'=>'ScrollView', 'width'=>'100%', 'grow'=>1, 'shrink'=>1,
            'item'=>['type'=>'Container', 'width'=>'100%', 'items'=>[
                ['type'=>'Container', 'direction'=>'row', 'alignItems'=>'start', 'justifyContent'=>'spaceBetween',
                    'paddingTop'=>'8dp', 'paddingBottom'=>'12dp', 'items'=>[
                        ['type'=>'Frame', 'width'=>'27%', 'backgroundColor'=>self::PANEL,
                            'item'=>['type'=>'Image','source'=>'${payload.cooking.photo}','width'=>'100%',
                                'height'=>'${viewport.width >= 700 ? 168 : 112}', 'scale'=>'best-fit']],
                        ['type'=>'Container', 'width'=>'70%', 'items'=>[
                                ['type'=>'Text','text'=>'Zutaten','fontWeight'=>'bold',
                                    'fontSize'=>'23dp','color'=>self::ACCENT],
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
                    'fontSize'=>'24dp','paddingBottom'=>'6dp'],
                ['type'=>'Text','when'=>'${payload.cooking.steps.length == 0}',
                    'text'=>'Für dieses Rezept stehen keine Zubereitungsschritte in der Kochmappe.',
                    'color'=>self::TEXT,'fontSize'=>'19dp'],
                ['type'=>'Container','data'=>'${payload.cooking.steps}','items'=>[
                    ['type'=>'Frame','backgroundColor'=>self::PANEL,'borderRadius'=>'8dp','spacing'=>'5dp',
                        'item'=>['type'=>'Container','direction'=>'row','alignItems'=>'start','padding'=>'9dp','items'=>[
                            ['type'=>'Text','text'=>'${data.number}','width'=>'34dp','color'=>self::ACCENT,
                                'fontSize'=>'20dp','fontWeight'=>'bold'],
                            ['type'=>'Text','text'=>'${data.text}','color'=>self::TEXT,
                                'fontSize'=>'19dp','grow'=>1,'shrink'=>1]
                        ]]]
                ]]
            ]]];
    }

    public static function render(array $recipes, array $selection, string $base, string $token): array
    {
        $base = rtrim($base, '/');
        $items = [];
        $data = [];
        $navigation = [];
        if (isset($selection['recipe'])) {
            $recipe = $selection['recipe'];
            $title = $recipe['title'];
            $data['photo'] = self::imageUrl($recipe, $base, $token);
            $data['ingredients'] = self::ingredientRows($recipe['ingredients'] ?? []);
            [$data['leftIngredients'], $data['rightIngredients']] = self::ingredientColumns($data['ingredients']);
            $data['steps'] = [];
            foreach ($recipe['steps'] ?? [] as $index => $step) {
                $data['steps'][] = ['number'=>(string)($index + 1), 'text'=>self::escape($step)];
            }
            $recipeIndex = array_search($recipe['id'], array_column($recipes, 'id'), true);
            $navigation[] = self::button('Übersicht', 'page', intdiv((int)$recipeIndex, self::PAGE_SIZE));
            $items[] = self::detail();
        } else {
            $title = 'Kochen';
            $pageSize = self::PAGE_SIZE;
            $pages = max(1, (int)ceil(count($recipes) / $pageSize));
            $page = max(0, min($pages - 1, (int)($selection['page'] ?? 0)));
            $data['recipes'] = array_map(static fn(array $recipe): array => [
                'id'=>$recipe['id'], 'title'=>htmlspecialchars($recipe['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'photo'=>self::imageUrl($recipe, $base, $token)
            ], array_slice($recipes, $page * $pageSize, $pageSize));
            $items[] = ['type'=>'GridSequence', 'grow'=>1, 'width'=>'100%', 'scrollDirection'=>'vertical',
                'childWidth'=>'${viewport.width >= 900 ? "25%" : viewport.width >= 700 ? "33%" : "50%"}',
                'childHeight'=>'${viewport.width >= 700 ? 120 : 96}',
                'data'=>'${payload.cooking.recipes}', 'item'=>[
                    'type'=>'TouchWrapper', 'paddingLeft'=>'6dp', 'paddingRight'=>'6dp', 'paddingBottom'=>'8dp',
                    'onPress'=>['type'=>'SendEvent', 'arguments'=>['iahCooking','recipe','${data.id}']],
                    'item'=>['type'=>'Frame', 'width'=>'100%', 'height'=>'100%',
                        'backgroundColor'=>self::PANEL, 'item'=>['type'=>'Container','height'=>'100%', 'items'=>[
                            ['type'=>'Image','source'=>'${data.photo}','width'=>'100%','height'=>'100%','scale'=>'best-fill'],
                            ['type'=>'Frame', 'position'=>'absolute', 'left'=>0, 'bottom'=>0, 'width'=>'100%',
                                'backgroundColor'=>self::PANEL, 'item'=>[
                                    'type'=>'Text','text'=>'${data.title}','color'=>self::TEXT,'fontSize'=>'17dp',
                                    'maxLines'=>2,'padding'=>'5dp'
                                ]]
                        ]]
                    ]
                ]];
            $controls = [];
            if ($page > 0) $controls[] = self::button('‹ Zurück', 'page', $page - 1);
            $controls[] = ['type'=>'Text', 'text'=>($page + 1).' / '.$pages, 'color'=>self::TEXT,'fontSize'=>'19dp'];
            if ($page + 1 < $pages) $controls[] = self::button('Weiter ›', 'page', $page + 1);
            $items[] = ['type'=>'Container', 'direction'=>'row', 'alignItems'=>'center', 'justifyContent'=>'center', 'items'=>$controls];
        }
        $data['title'] = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        array_unshift($items, ['type'=>'Container','direction'=>'row','alignItems'=>'center','justifyContent'=>'spaceBetween',
            'items'=>[
                ['type'=>'Text','text'=>'${payload.cooking.title}','color'=>self::ACCENT,
                    'fontWeight'=>'bold','fontSize'=>'${viewport.width >= 700 ? 28 : 22}','grow'=>1,'shrink'=>1,'maxLines'=>2],
                ...$navigation,
                ['type'=>'TouchWrapper',
                    'onPress'=>['type'=>'SendEvent','arguments'=>['GetHaus','home']],
                    'item'=>['type'=>'Text','text'=>'Haus','color'=>self::ACCENT,'fontSize'=>'22dp']]
            ]]);
        return ['doc'=>['type'=>'APL','version'=>'1.4','theme'=>'dark',
            'mainTemplate'=>['parameters'=>['payload'],'items'=>[
                ['type'=>'Container','height'=>'100%','width'=>'100%','padding'=>'12dp',
                    'backgroundColor'=>self::BACKGROUND,'items'=>$items]
            ]]], 'ds'=>['cooking'=>$data], 'token'=>'iah-cooking'];
    }
}
