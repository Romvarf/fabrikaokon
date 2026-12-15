<?php
declare(strict_types=1);

/** Главная страница. Тексты и вопросы — в src/content/00-home.php. */
function render_home(array $p): string
{
    $city = e(cfg('city_in'));
    $h = '';

    // 1. Первый экран: заголовок и доверие слева, калькулятор справа (на телефоне калькулятор сразу под заголовком)
    $trust = '';
    foreach ($p['trust'] as [$ic, $v, $k]) $trust .= '<li><span class="ti">' . icon($ic) . '</span><p><b>' . tpl($v) . '</b><span>' . tpl($k) . '</span></p></li>';
    $h .= '<section class="hero"><div class="wrap hero-g"><div class="hero-t">'
        . '<p class="badge"><i></i>Собственное производство ' . $city . '</p>'
        . '<h1>' . tpl($p['h1']) . '</h1><p class="lead">' . tpl($p['lead']) . '</p></div>'
        . pick_html('calc')
        . '<div class="hero-x"><ul class="trust">' . $trust . '</ul>'
        . '<figure class="shot">' . photo('consult', 'Менеджер показывает клиенту образец профиля в шоуруме', '(min-width: 980px) 660px, 100vw', false)
        . '<figcaption>' . icon('pin') . 'Шоурум: ' . e(cfg('address_short')) . '</figcaption></figure></div>'
        . '</div></section>';

    // 2. Каталог
    $cat = '';
    foreach ($p['catalog'] as [$path, $art, $note, $tag]) {
        $pg = page($path);
        if (!$pg) continue;
        [$t, $n] = explode(':', $art, 2);
        $a = '<span class="pc-a">' . ($t === 'photo' ? photo($n, '', '(min-width: 980px) 320px, 50vw') : win_svg($n)) . '</span>';
        $cat .= '<a class="pc" href="' . e(u($path)) . '">' . $a . '<span class="pc-b"><h3 class="pc-t">' . e($pg['n']) . '</h3><span class="pc-s">' . tpl($note) . '</span>' . more_row(tpl($tag)) . '</span></a>';
    }
    $h .= sec('Что производим и устанавливаем', '<div class="grid g-4">' . $cat . '</div>', 'sec-cat', 'Окна, двери и светопрозрачные конструкции из ПВХ, алюминия и дерева — для квартиры, дома и бизнеса.', lnk('Все цены', '/ceny/'));

    // 3. Три акцента: рассрочка, замер, гарантия
    $pr = $p['promo'];
    $h .= '<section class="sec sec-promo" aria-label="Условия"><div class="wrap promo">'
        . '<div class="promo-o"><p class="promo-n">0%</p><h3>' . tpl($pr['pay'][0]) . '</h3><p>' . tpl($pr['pay'][1]) . '</p>' . (page($pr['pay'][3]) ? lnk($pr['pay'][2], $pr['pay'][3]) : '') . '</div>'
        . '<div class="promo-w"><span class="ti">' . icon('ruler') . '</span><h3>' . tpl($pr['measure'][0]) . '</h3><p>' . tpl($pr['measure'][1]) . '</p><button class="lnk" type="button" data-open="lead">' . e($pr['measure'][2]) . icon('arrow') . '</button></div>'
        . '<div class="promo-d"><span class="ti">' . icon('shield') . '</span><h3>' . tpl($pr['warranty'][0]) . '</h3><p>' . tpl($pr['warranty'][1]) . '</p>' . (page($pr['warranty'][3]) ? lnk($pr['warranty'][2], $pr['warranty'][3]) : '') . '</div>'
        . '</div></section>';

    // 4. Этапы
    $st = '';
    foreach ($p['steps'] as $i => [$t, $x]) $st .= '<li class="st"><span class="st-n">' . ($i + 1) . '</span><h3>' . tpl($t) . '</h3><p>' . tpl($x) . '</p></li>';
    $h .= sec('Как мы работаем', '<ol class="steps steps-5">' . $st . '</ol>', 'sec-st', 'От заявки до готовых окон — пять понятных шагов и один ответственный менеджер.');

    // 5. Работы
    $h .= sec('Наши работы', gallery_html($p['works'], 'Наши работы'), 'sec-g', 'Частные дома, террасы, веранды и квартиры: что получается, когда остекление проектируют под объект.', lnk('Смотреть проекты', '/proekty/'));

    // 6. Цены на типовые окна: пересчитываются под профиль, выбранный в калькуляторе
    $h .= str_replace('<section class="sec sec-pr"', '<section id="ceny" class="sec sec-pr"',
        sec('Цены на типовые окна', price_cards(), 'sec-pr', 'Ориентиры для самых частых конструкций. Смените профиль в калькуляторе наверху — цены пересчитаются.', lnk('Все цены', '/ceny/')));

    // 7. Преимущества
    $adv = '';
    foreach ($p['adv'] as [$ic, $t, $x]) $adv .= '<div class="fc fc-r"><span class="fc-i">' . icon($ic) . '</span><div><h3>' . tpl($t) . '</h3><p>' . tpl($x) . '</p></div></div>';
    $h .= sec('Почему окна заказывают у производителя', '<div class="grid g-3">' . $adv . '</div>', 'sec-c');

    // 8. Системы
    $br = '';
    foreach ($p['systems'] as [$name, $what, $path]) $br .= '<a class="sys" href="' . e(u($path)) . '"><b>' . e($name) . '</b><span>' . e($what) . '</span></a>';
    $h .= sec('Профильные системы, с которыми мы работаем', '<div class="syss">' . $br . '</div>', 'sec-sys', 'Подбираем систему под задачу и бюджет: от практичного ПВХ до тёплого алюминия и дерева.');

    // 9. Сервис
    $sv = '';
    foreach ($p['service'] as [$ic, $path, $x]) { $pg = page($path); if ($pg) $sv .= '<a class="fc fc-l" href="' . e(u($path)) . '"><span class="fc-i">' . icon($ic) . '</span><h3>' . e($pg['n']) . '</h3><p>' . tpl($x) . '</p>' . more_row() . '</a>'; }
    $h .= sec('Сервис от замера до гарантии', '<div class="grid g-3">' . $sv . '</div>', 'sec-c');

    // 10. Текст о компании
    $h .= sec('', '<div class="split"><div class="prose"><h2>' . tpl($p['about_h']) . '</h2>' . tpl($p['about']) . '</div><div class="duo">' . photo('production', 'Производственная линия: обработка профиля для окон') . photo('pvc-brick', 'Двухстворчатое окно ПВХ в кирпичном доме') . '</div></div>', 'sec-split sec-about');

    // 11. География
    $geo = '';
    foreach (children('/goroda/') as $c) $geo .= '<a class="chip" href="' . e(u($c['path'])) . '">' . e($c['chip'] ?? $c['n']) . '</a>';
    $h .= sec('Работаем в Алматы и области', '<div class="chips">' . $geo . '</div>', 'sec-geo', 'Замер, доставка и монтаж — в городе, пригородах и районах Алматинской области.');

    // 12. Полезное
    $posts = array_slice(children('/blog/'), 0, 3);
    if ($posts) $h .= sec('Полезное', '<div class="grid g-3">' . implode('', array_map('page_card', $posts)) . '</div>', 'sec-k', '', lnk('Все статьи', '/blog/'));

    // 13. Вопросы и заявка
    return $h . end_block($p + ['faq_h' => 'Ответы на вопросы'], true, page('/voprosy-i-otvety/') ? lnk('Все вопросы', '/voprosy-i-otvety/') : '');
}
