<?php
declare(strict_types=1);

/** Главная страница. Тексты и вопросы — в src/content/00-home.php. */
function render_home(array $p): string
{
    $city = e(cfg('city_in'));
    $h = '';

    // 1. Первый экран
    $facts = '';
    foreach ($p['facts'] as [$v, $k]) $facts .= '<li><b>' . tpl($v) . '</b><span>' . tpl($k) . '</span></li>';
    $h .= '<section class="hero"><div class="wrap hero-g"><div class="hero-t">'
        . '<p class="eyebrow">' . icon('factory') . 'Собственное производство ' . $city . '</p>'
        . '<h1>' . tpl($p['h1']) . '</h1><p class="lead">' . tpl($p['lead']) . '</p>'
        . '<div class="btns"><button class="btn btn-a btn-l" type="button" data-open="lead">Вызвать замерщика' . icon('arrow') . '</button><a class="btn btn-o btn-l" href="' . e(u('/kalkulyator/')) . '">' . icon('calc') . 'Рассчитать стоимость</a></div>'
        . '<ul class="facts">' . $facts . '</ul></div>'
        . '<div class="hero-a"><div class="hero-ph">' . photo('cottage', 'Загородный дом с окнами и балконными дверями нашего производства', '(min-width: 900px) 600px, 100vw', false) . '</div>'
        . '<div class="hero-c hero-c1">' . win_svg('w2') . '<p><b>Пластиковые окна</b><span>от ' . money(price('pvc')) . ' за м²</span></p></div>'
        . '<div class="hero-c hero-c2">' . icon('shield') . '<p><b>Гарантия ' . e(term('warranty')) . '</b><span>на изделия и монтаж</span></p></div>'
        . '</div></div></section>';

    // 2. Каталог
    $cat = '';
    foreach ($p['catalog'] as [$path, $art, $note]) {
        $pg = page($path);
        if (!$pg) continue;
        [$t, $n] = explode(':', $art, 2);
        $a = $t === 'photo' ? '<span class="tile-a tile-ph">' . photo($n, '', '(min-width: 900px) 300px, 50vw') . '</span>' : '<span class="tile-a">' . win_svg($n) . '</span>';
        $cat .= '<a class="tile" href="' . e(u($path)) . '">' . $a . '<span class="tile-b"><h3>' . e($pg['n']) . '</h3><span>' . tpl($note) . '</span></span>' . icon('arrow', 'tile-i') . '</a>';
    }
    $h .= sec('Что мы производим и устанавливаем', '<div class="tiles">' . $cat . '</div>', 'sec-cat', 'Окна, двери и светопрозрачные конструкции из ПВХ, алюминия и дерева — для квартиры, дома и бизнеса.');

    // 3. Преимущества
    $adv = '';
    foreach ($p['adv'] as [$ic, $t, $x]) $adv .= '<div class="fc"><span class="fc-i">' . icon($ic) . '</span><h3>' . tpl($t) . '</h3><p>' . tpl($x) . '</p></div>';
    $h .= sec('Почему окна заказывают у производителя', '<div class="grid g-3">' . $adv . '</div>', 'sec-c sec-tint');

    // 4. Цены
    $h .= sec('Цены на пластиковые окна', price_cards() . '<p class="more"><a class="btn btn-o" href="' . e(u('/ceny/')) . '">Все цены' . icon('arrow') . '</a></p>', 'sec-pr', 'Ориентиры для самых частых конструкций. Итог зависит от профиля, стеклопакета и комплектации.');

    // 5. Этапы
    $st = '';
    foreach ($p['steps'] as $i => [$t, $x]) $st .= '<li class="st"><span class="st-n">' . ($i + 1) . '</span><h3>' . tpl($t) . '</h3><p>' . tpl($x) . '</p></li>';
    $h .= sec('Как мы работаем', '<ol class="steps steps-5">' . $st . '</ol>', 'sec-st sec-dark', 'От заявки до готовых окон — пять понятных шагов и один ответственный менеджер.');

    // 6. Работы
    $gal = '';
    foreach ($p['works'] as [$n, $alt]) $gal .= '<figure class="gl">' . photo($n, $alt, '(min-width: 900px) 380px, 100vw') . '<figcaption>' . e($alt) . '</figcaption></figure>';
    $h .= sec('Наши работы', '<div class="gal">' . $gal . '</div><p class="more"><a class="btn btn-o" href="' . e(u('/proekty/')) . '">Смотреть проекты' . icon('arrow') . '</a></p>', 'sec-g', 'Частные дома, террасы, веранды и квартиры: что получается, когда остекление проектируют под объект.');

    // 7. Системы
    $br = '';
    foreach ($p['systems'] as [$name, $what, $path]) $br .= '<a class="sys" href="' . e(u($path)) . '"><b>' . e($name) . '</b><span>' . e($what) . '</span></a>';
    $h .= sec('Профильные системы, с которыми мы работаем', '<div class="syss">' . $br . '</div>', 'sec-sys sec-tint', 'Подбираем систему под задачу и бюджет: от практичного ПВХ до тёплого алюминия и дерева.');

    // 8. Сервис
    $sv = '';
    foreach ($p['service'] as [$ic, $path, $x]) { $pg = page($path); if ($pg) $sv .= '<a class="fc fc-l" href="' . e(u($path)) . '"><span class="fc-i">' . icon($ic) . '</span><h3>' . e($pg['n']) . '</h3><p>' . tpl($x) . '</p><span class="pc-m">Подробнее' . icon('arrow') . '</span></a>'; }
    $h .= sec('Сервис от замера до гарантии', '<div class="grid g-3">' . $sv . '</div>', 'sec-c');

    // 9. Текст
    $h .= sec('', '<div class="split"><div class="prose"><h2>' . tpl($p['about_h']) . '</h2>' . tpl($p['about']) . '</div><div class="art art-photo">' . photo('production', 'Производственная линия: обработка профиля для окон') . photo('consult', 'Менеджер показывает клиенту образец профиля в шоуруме') . '</div></div>', 'sec-split sec-about');

    // 10. Вопросы
    $f = '';
    foreach ($p['faq'] as [$q, $ans]) $f .= '<details class="qa"><summary><h3>' . tpl($q) . '</h3>' . icon('chev') . '</summary><div class="qa-a"><p>' . tpl($ans) . '</p></div></details>';
    $h .= sec('Ответы на вопросы', '<div class="faq">' . $f . '</div><p class="more"><a class="btn btn-o" href="' . e(u('/voprosy-i-otvety/')) . '">Все вопросы' . icon('arrow') . '</a></p>', 'sec-f sec-tint');

    // 11. География
    $geo = '';
    foreach (children('/goroda/') as $c) $geo .= '<a class="chip" href="' . e(u($c['path'])) . '">' . e($c['chip'] ?? $c['n']) . '</a>';
    $h .= sec('Работаем в Алматы и области', '<div class="chips">' . $geo . '</div>', 'sec-geo', 'Замер, доставка и монтаж — в городе, пригородах и районах Алматинской области.');

    // 12. Полезное
    $posts = array_slice(children('/blog/'), 0, 3);
    if ($posts) $h .= sec('Полезное', '<div class="grid g-3">' . implode('', array_map('page_card', $posts)) . '</div><p class="more"><a class="btn btn-o" href="' . e(u('/blog/')) . '">Все статьи' . icon('arrow') . '</a></p>', 'sec-k');

    return $h . lead_band();
}
