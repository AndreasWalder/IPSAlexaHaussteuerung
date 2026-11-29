<?php
declare(strict_types=1);

final class IAHCookingPresentation
{
    private const ACCENT = '#FFB878';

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

    public static function render(array $recipes, array $selection, string $base, string $token): array
    {
        $base = rtrim($base, '/');
        $back = self::button('Zur Übersicht', 'page', 0);
        $items = [];
        $data = [];
        if (isset($selection['recipe'])) {
            $recipe = $selection['recipe'];
            $title = $recipe['title'];
            $data['photo'] = self::imageUrl($recipe, $base, $token);
            $items[] = $back;
            $items[] = ['type'=>'Image', 'source'=>'${payload.cooking.photo}', 'width'=>'100%',
                'height'=>'100%', 'grow'=>1, 'shrink'=>1, 'scale'=>'best-fit'];
        } else {
            $title = 'Kochen';
            $pageSize = 24;
            $pages = max(1, (int)ceil(count($recipes) / $pageSize));
            $page = max(0, min($pages - 1, (int)($selection['page'] ?? 0)));
            $data['recipes'] = array_map(static fn(array $recipe): array => [
                'id'=>$recipe['id'], 'title'=>htmlspecialchars($recipe['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'photo'=>self::imageUrl($recipe, $base, $token)
            ], array_slice($recipes, $page * $pageSize, $pageSize));
            $items[] = ['type'=>'GridSequence', 'grow'=>1, 'width'=>'100%', 'scrollDirection'=>'vertical',
                'childWidth'=>'${viewport.width >= 900 ? "31%" : "46%"}', 'childHeight'=>'170dp',
                'data'=>'${payload.cooking.recipes}', 'item'=>[
                    'type'=>'TouchWrapper', 'paddingLeft'=>'6dp', 'paddingRight'=>'6dp', 'paddingBottom'=>'8dp',
                    'onPress'=>['type'=>'SendEvent', 'arguments'=>['iahCooking','recipe','${data.id}']],
                    'item'=>['type'=>'Frame', 'width'=>'100%', 'height'=>'100%', 'borderRadius'=>'14dp',
                        'backgroundColor'=>'#302A39', 'item'=>['type'=>'Container','height'=>'100%', 'items'=>[
                            ['type'=>'Image','source'=>'${data.photo}','width'=>'100%','height'=>'105dp','scale'=>'best-fill'],
                            ['type'=>'Text','text'=>'${data.title}','color'=>'#FFF4EB','fontSize'=>'19dp',
                                'maxLines'=>2,'paddingLeft'=>'10dp','paddingRight'=>'10dp']
                        ]]
                    ]
                ]];
            $controls = [];
            if ($page > 0) $controls[] = self::button('‹ Zurück', 'page', $page - 1);
            $controls[] = ['type'=>'Text', 'text'=>($page + 1).' / '.$pages, 'color'=>'#FFF4EB','fontSize'=>'19dp'];
            if ($page + 1 < $pages) $controls[] = self::button('Weiter ›', 'page', $page + 1);
            $items[] = ['type'=>'Container', 'direction'=>'row', 'alignItems'=>'center', 'justifyContent'=>'center', 'items'=>$controls];
        }
        $data['title'] = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        array_unshift($items, ['type'=>'Container','direction'=>'row','alignItems'=>'center','justifyContent'=>'spaceBetween',
            'items'=>[
                ['type'=>'Text','text'=>'${payload.cooking.title}','color'=>self::ACCENT,
                    'fontWeight'=>'bold','fontSize'=>'32dp','grow'=>1,'shrink'=>1,'maxLines'=>2],
                ['type'=>'TouchWrapper',
                    'onPress'=>['type'=>'SendEvent','arguments'=>['GetHaus','home']],
                    'item'=>['type'=>'Text','text'=>'Haus','color'=>self::ACCENT,'fontSize'=>'22dp']]
            ]]);
        return ['doc'=>['type'=>'APL','version'=>'1.4','theme'=>'dark',
            'mainTemplate'=>['parameters'=>['payload'],'items'=>[
                ['type'=>'Container','height'=>'100%','width'=>'100%','padding'=>'18dp',
                    'backgroundColor'=>'#201B27','items'=>$items]
            ]]], 'ds'=>['cooking'=>$data], 'token'=>'iah-cooking'];
    }
}
