<?php
declare(strict_types=1);

/** Внешний вид: шапка, подвал, блоки страниц, микроразметка. */

function logo_svg(): string
{
    return '<svg class="logo-m" viewBox="0 0 40 40" aria-hidden="true"><rect x="2" y="2" width="36" height="36" rx="7" fill="currentColor"/><rect x="9" y="9" width="9.500" height="9.500" rx="1.500" fill="var(--amber)"/><rect x="21.500" y="9" width="9.500" height="9.500" rx="1.500" fill="var(--paper)"/><rect x="9" y="21.500" width="9.500" height="9.500" rx="1.500" fill="var(--paper)"/><rect x="21.500" y="21.500" width="9.500" height="9.500" rx="1.500" fill="var(--paper)"/></svg>';
}

function render_head(array $p): string
{
    global $FO;
    $path = $p['path'];
    $title = tpl($p['t'] ?? ($p['h1'] . ' — ' . cfg('brand')));
    $desc = tpl($p['d'] ?? '');
    $canon = abs_url($path === '/404/' ? '/' : $path);
    $ogimg = abs_url('/assets/img/og.png');
    $h = '<!DOCTYPE html><html lang="' . e(cfg('lang')) . '"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . strip_tags($title) . '</title>';
    if ($desc !== '') $h .= '<meta name="description" content="' . strip_tags($desc) . '">';
    if (!empty($p['noindex'])) $h .= '<meta name="robots" content="noindex, follow">';
    else $h .= '<link rel="canonical" href="' . e($canon) . '">';
    if ($FO['mode'] === 'preview') {
        $depth = substr_count(trim($path, '/'), '/') + ($path === '/' ? 0 : 1);
        if (!empty($p['file'])) $depth = 0;
        if ($depth) $h .= '<base href="' . str_repeat('../', $depth) . '">';
        $h .= '<script>window.FO_PREVIEW=1</script>';
    }
    $h .= '<meta property="og:type" content="' . (($p['kind'] ?? '') === 'article' ? 'article' : 'website') . '">'
        . '<meta property="og:site_name" content="' . e(cfg('brand')) . '">'
        . '<meta property="og:title" content="' . strip_tags($title) . '">'
        . ($desc !== '' ? '<meta property="og:description" content="' . strip_tags($desc) . '">' : '')
        . '<meta property="og:url" content="' . e($canon) . '">'
        . '<meta property="og:image" content="' . e($ogimg) . '">'
        . '<meta property="og:locale" content="ru_KZ">'
        . '<meta name="twitter:card" content="summary_large_image">'
        . '<meta name="theme-color" content="#23272e">'
        . '<meta name="format-detection" content="telephone=no">'
        . '<link rel="icon" href="' . e(asset('img/favicon.svg')) . '" type="image/svg+xml">'
        . '<link rel="preload" href="' . e(asset('fonts/onest-cyrillic-wght-normal.woff2')) . '" as="font" type="font/woff2" crossorigin>'
        . '<link rel="stylesheet" href="' . e(asset('css/main.css')) . '">';
    foreach (schema_for($p) as $ld) {
        $h .= '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
    }
    return $h . '</head>';
}

function schema_org(): array
{
    return [
        '@type' => 'HomeAndConstructionBusiness',
        '@id' => abs_url('/#org'),
        'name' => cfg('brand'),
        'url' => abs_url('/'),
        'telephone' => cfg('phone_raw'),
        'email' => cfg('email'),
        'image' => abs_url('/assets/img/og.png'),
        'priceRange' => '₸₸',
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => cfg('address_short'), 'addressLocality' => cfg('city'), 'addressCountry' => cfg('country')],
        'openingHours' => cfg('hours_schema', []),
        'areaServed' => [cfg('city'), cfg('region')],
    ];
}

function schema_for(array $p): array
{
    $out = [];
    $path = $p['path'];
    if ($path === '/' || $path === '/kontakty/') {
        $out[] = ['@context' => 'https://schema.org'] + schema_org();
    }
    if ($path === '/') {
        $out[] = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => cfg('brand'), 'url' => abs_url('/'), 'inLanguage' => 'ru'];
    }
    $tr = trail($path);
    if (count($tr) > 1) {
        $items = [];
        foreach ($tr as $i => $t) $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $t['path'] === '/' ? 'Главная' : $t['n'], 'item' => abs_url($t['path'])];
        $out[] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }
    if (!empty($p['faq'])) {
        $q = [];
        foreach ($p['faq'] as [$qq, $aa]) $q[] = ['@type' => 'Question', 'name' => strip_tags(tpl($qq)), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags(tpl($aa))]];
        $out[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $q];
    }
    $kind = $p['kind'] ?? '';
    if ($kind === 'product' && !empty($p['price'])) {
        $out[] = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['h1'], 'description' => strip_tags(tpl($p['d'] ?? $p['lead'] ?? '')),
            'brand' => ['@type' => 'Brand', 'name' => cfg('brand')],
            'offers' => ['@type' => 'AggregateOffer', 'priceCurrency' => 'KZT', 'lowPrice' => price($p['price']), 'availability' => 'https://schema.org/InStock', 'url' => abs_url($path)]];
    } elseif ($kind === 'service' || $kind === 'city') {
        $out[] = ['@context' => 'https://schema.org', '@type' => 'Service', 'name' => $p['h1'], 'description' => strip_tags(tpl($p['d'] ?? '')),
            'provider' => ['@id' => abs_url('/#org')], 'areaServed' => $p['area'] ?? cfg('city'), 'url' => abs_url($path)];
    } elseif ($kind === 'article') {
        $out[] = ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $p['h1'], 'description' => strip_tags(tpl($p['d'] ?? '')),
            'datePublished' => $p['date'] ?? '2026-12-05', 'dateModified' => $p['date'] ?? '2026-12-05', 'inLanguage' => 'ru',
            'author' => ['@type' => 'Organization', 'name' => cfg('brand')], 'publisher' => ['@type' => 'Organization', 'name' => cfg('brand')], 'mainEntityOfPage' => abs_url($path)];
    }
    return $out;
}

function render_header(array $p): string
{
    $cur = $p['path'];
    $top = '<div class="top"><div class="wrap top-in">'
         . '<a class="top-i" href="' . e(cfg('map_url')) . '" target="_blank" rel="noopener">' . icon('pin') . '<span>г. ' . e(cfg('city')) . ', ' . e(cfg('address_short')) . '</span></a>'
         . '<span class="top-i top-h">' . icon('clock') . '<span>' . e(cfg('hours_short')) . '</span></span>'
         . '<span class="top-sp"></span>'
         . '<a class="top-i" href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . '<span>WhatsApp</span></a>'
         . '<a class="top-tel" href="tel:' . e(cfg('phone_raw')) . '">' . e(cfg('phone')) . '</a>'
         . '</div></div>';
    $nav = '';
    foreach (cfg('menu', []) as [$name, $href, $sub]) {
        $sub = array_values(array_filter($sub, fn($x) => page($x[1])));
        if (!page($href)) { if (!$sub) continue; $href = $sub[0][1]; }
        $active = $href !== '/' && str_starts_with($cur, $href) ? ' is-cur' : '';
        foreach ($sub as $s) if ($s[1] === $cur) $active = ' is-cur';
        if (!$sub) { $nav .= '<li class="nav-i' . $active . '"><a class="nav-a" href="' . e(u($href)) . '">' . e($name) . '</a></li>'; continue; }
        $nav .= '<li class="nav-i has' . $active . '"><a class="nav-a" href="' . e(u($href)) . '" aria-haspopup="true">' . e($name) . icon('chev') . '</a><div class="nav-d"><ul>';
        foreach ($sub as [$sn, $sh, $ss]) {
            if (!page($sh)) continue;
            $nav .= '<li><a href="' . e(u($sh)) . '"' . ($sh === $cur ? ' aria-current="page"' : '') . '><b>' . e($sn) . '</b>' . ($ss !== '' ? '<small>' . e($ss) . '</small>' : '') . '</a></li>';
        }
        $nav .= '</ul></div></li>';
    }
    return '<a class="skip" href="#main">Перейти к содержанию</a>' . $top
        . '<header class="hdr"><div class="wrap hdr-in">'
        . '<a class="logo" href="' . e(u('/')) . '" aria-label="' . e(cfg('brand')) . ' — на главную">' . logo_svg() . '<span class="logo-t">Фабрика <b>окон</b></span></a>'
        . '<nav class="nav" id="nav" aria-label="Основное меню"><ul class="nav-l">' . $nav . '</ul>'
        . '<div class="nav-m"><a class="btn btn-a" href="tel:' . e(cfg('phone_raw')) . '">' . icon('phone') . e(cfg('phone')) . '</a><a class="btn btn-o" href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . 'Написать в WhatsApp</a><p>' . e(cfg('hours')) . '</p></div></nav>'
        . '<div class="hdr-r"><a class="hdr-tel" href="tel:' . e(cfg('phone_raw')) . '" aria-label="Позвонить: ' . e(cfg('phone')) . '">' . icon('phone') . '</a>'
        . '<button class="btn btn-a hdr-cta" type="button" data-open="lead">Вызвать замерщика</button>'
        . '<button class="burger" type="button" aria-controls="nav" aria-expanded="false" aria-label="Меню"><span></span></button></div>'
        . '</div></header>';
}

function render_footer(): string
{
    $cols = '';
    foreach (cfg('footer', []) as $title => $links) {
        $cols .= '<div class="ft-c"><p class="ft-h">' . e($title) . '</p><ul>';
        foreach ($links as $l) if ($pg = page($l)) $cols .= '<li><a href="' . e(u($l)) . '">' . e($pg['n']) . '</a></li>';
        $cols .= '</ul></div>';
    }
    return '<footer class="ftr"><div class="wrap">'
        . '<div class="ft-top"><div class="ft-b"><a class="logo" href="' . e(u('/')) . '">' . logo_svg() . '<span class="logo-t">Фабрика <b>окон</b></span></a>'
        . '<p>Производство и монтаж окон, дверей и перегородок ' . e(cfg('city_in')) . ' и ' . 'Алматинской области.</p>'
        . '<p class="ft-ct"><a class="ft-tel" href="tel:' . e(cfg('phone_raw')) . '">' . e(cfg('phone')) . '</a><br>'
        . '<a href="mailto:' . e(cfg('email')) . '">' . e(cfg('email')) . '</a><br>г. ' . e(cfg('city')) . ', ' . e(cfg('address')) . '<br>' . e(cfg('hours')) . '</p>'
        . '<p><a class="btn btn-o btn-s" href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . 'WhatsApp</a></p></div>'
        . '<div class="ft-g">' . $cols . '</div></div>'
        . '<div class="ft-bot"><span>© ' . date('Y') . ' ' . e(cfg('brand')) . '. Цены на сайте — ориентировочные и не являются публичной офертой.</span>'
        . '<span><a href="' . e(u('/politika-konfidencialnosti/')) . '">Политика конфиденциальности</a> · <a href="' . e(u('/karta-sajta/')) . '">Карта сайта</a></span></div>'
        . '</div></footer>'
        . '<div class="mbar"><a href="tel:' . e(cfg('phone_raw')) . '">' . icon('phone') . 'Позвонить</a><a href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . 'WhatsApp</a><button type="button" data-open="lead">' . icon('ruler') . 'Замер</button></div>'
        . '<dialog class="dlg" id="lead" aria-labelledby="lead-h"><button class="dlg-x" type="button" data-close aria-label="Закрыть">' . icon('x') . '</button>'
        . '<p class="dlg-h" id="lead-h">Вызвать замерщика</p><p class="dlg-p">Оставьте телефон — перезвоним в рабочее время, ответим на вопросы и согласуем удобное время замера. Замер бесплатный.</p>'
        . lead_form('dlg') . '</dialog>';
}

function lead_form(string $id, string $btn = 'Жду звонка'): string
{
    return '<form class="lf" data-lead action="' . e(u('/api/lead.php')) . '" method="post" novalidate>'
        . '<label class="fld"><span>Ваше имя</span><input name="name" type="text" autocomplete="name" required maxlength="80"></label>'
        . '<label class="fld"><span>Телефон</span><input name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="+7 (___) ___-__-__" required></label>'
        . '<label class="fld fld-w"><span>Комментарий <i>(необязательно)</i></span><input name="note" type="text" maxlength="300" placeholder="Например: 3 окна в квартиру, балкон"></label>'
        . '<input class="hp" name="website" type="text" tabindex="-1" autocomplete="off" aria-hidden="true">'
        . '<button class="btn btn-a" type="submit">' . e($btn) . icon('arrow') . '</button>'
        . '<p class="lf-n">Нажимая кнопку, вы соглашаетесь с <a href="' . e(u('/politika-konfidencialnosti/')) . '">политикой конфиденциальности</a>.</p>'
        . '<p class="lf-msg" role="status" aria-live="polite"></p></form>';
}

function page_card(array $pg, string $tag = 'h3'): string
{
    $sum = tpl($pg['sum'] ?? '');
    if ($sum === '') { $sum = strip_tags(tpl($pg['lead'] ?? '')); if (mb_strlen($sum) > 130) $sum = rtrim(mb_substr($sum, 0, 128), " ,.;:—") . '…'; }
    $art = '';
    if (!empty($pg['art'])) { [$t, $n] = array_pad(explode(':', $pg['art'], 2), 2, ''); $art = $t === 'photo' ? '<span class="pc-a pc-ph">' . photo($n, '', '(min-width: 900px) 300px, 50vw') . '</span>' : '<span class="pc-a">' . win_svg($n) . '</span>'; }
    $price = !empty($pg['price']) ? '<span class="pc-p">от ' . money(price($pg['price'])) . '/м²</span>' : '';
    return '<a class="pc" href="' . e(u($pg['path'])) . '">' . $art . '<span class="pc-b"><' . $tag . ' class="pc-t">' . e($pg['n']) . '</' . $tag . '><span class="pc-s">' . $sum . '</span>' . $price . '<span class="pc-m">Подробнее' . icon('arrow') . '</span></span></a>';
}

function sec(string $h, string $body, string $class = '', string $intro = ''): string
{
    global $FO;
    $FO['secn'] = ($FO['secn'] ?? 0) + 1;
    $id = 's' . $FO['secn'];
    $head = $h !== '' ? '<h2 id="' . $id . '">' . tpl($h) . '</h2>' : '';
    if ($intro !== '') $head .= '<p class="sec-i">' . tpl($intro) . '</p>';
    return '<section class="sec ' . $class . '"' . ($h !== '' ? ' aria-labelledby="' . $id . '"' : '') . '><div class="wrap">' . ($head !== '' ? '<div class="sec-h">' . $head . '</div>' : '') . $body . '</div></section>';
}

function render_block(array $b, array $p): string
{
    $type = $b[0];
    switch ($type) {
        case 'p':
            return sec($b[1], '<div class="prose">' . tpl($b[2]) . '</div>', 'sec-p');
        case 'split':   // текст + фото/рисунок
            return sec('', '<div class="split"><div class="prose"><h2>' . tpl($b[1]) . '</h2>' . tpl($b[2]) . '</div>' . art($b[3], $b[4] ?? $b[1]) . '</div>', 'sec-split');
        case 'cards': {
            $h = '';
            foreach ($b[2] as $c) {
                [$t, $x] = $c; $url = $c[2] ?? null; $ic = $c[3] ?? null;
                if ($url !== null && $url !== '' && $url[0] === '/' && !page($url)) $url = null;
                $in = ($ic ? '<span class="fc-i">' . icon($ic) . '</span>' : '') . '<h3>' . tpl($t) . '</h3><p>' . tpl($x) . '</p>';
                $h .= $url ? '<a class="fc fc-l" href="' . e(u($url)) . '">' . $in . '<span class="pc-m">Подробнее' . icon('arrow') . '</span></a>' : '<div class="fc">' . $in . '</div>';
            }
            return sec($b[1], '<div class="grid g-' . min(4, max(2, count($b[2]) % 3 === 0 ? 3 : (count($b[2]) % 4 === 0 ? 4 : 3))) . '">' . $h . '</div>', 'sec-c', $b[3] ?? '');
        }
        case 'specs': {
            $h = '';
            foreach ($b[2] as [$k, $v]) $h .= '<div class="sp"><dt>' . tpl($k) . '</dt><dd>' . tpl($v) . '</dd></div>';
            return sec($b[1], '<dl class="specs">' . $h . '</dl>', 'sec-s', $b[3] ?? '');
        }
        case 'steps': {
            $h = '';
            foreach ($b[2] as $i => [$t, $x]) $h .= '<li class="st"><span class="st-n">' . ($i + 1) . '</span><h3>' . tpl($t) . '</h3><p>' . tpl($x) . '</p></li>';
            return sec($b[1], '<ol class="steps">' . $h . '</ol>', 'sec-st', $b[3] ?? '');
        }
        case 'table': {
            $h = '<div class="tw"><table><thead><tr>';
            foreach ($b[2] as $th) $h .= '<th scope="col">' . tpl($th) . '</th>';
            $h .= '</tr></thead><tbody>';
            foreach ($b[3] as $row) { $h .= '<tr>'; foreach ($row as $i => $td) $h .= ($i === 0 ? '<th scope="row">' : '<td>') . tpl((string)$td) . ($i === 0 ? '</th>' : '</td>'); $h .= '</tr>'; }
            $h .= '</tbody></table></div>';
            if (!empty($b[4])) $h .= '<p class="note">' . tpl($b[4]) . '</p>';
            return sec($b[1], $h, 'sec-t');
        }
        case 'kids': {
            $kids = children($p['path']);
            if (!$kids) return '';
            return sec($b[1], '<div class="grid g-3">' . implode('', array_map('page_card', $kids)) . '</div>', 'sec-k', $b[2] ?? '');
        }
        case 'links': {
            $h = '';
            foreach ($b[2] as $l) if ($pg = page($l)) $h .= page_card($pg);
            return sec($b[1], '<div class="grid g-3">' . $h . '</div>', 'sec-k', $b[3] ?? '');
        }
        case 'gallery': {
            $h = '';
            foreach ($b[2] as [$n, $alt]) $h .= '<figure class="gl">' . photo($n, $alt, '(min-width: 900px) 380px, 100vw') . '<figcaption>' . e($alt) . '</figcaption></figure>';
            return sec($b[1], '<div class="gal">' . $h . '</div>', 'sec-g', $b[3] ?? '');
        }
        case 'cta':
            return '<section class="sec sec-cta"><div class="wrap"><div class="cta"><div><h2>' . tpl($b[1]) . '</h2><p>' . tpl($b[2]) . '</p></div><div class="btns"><button class="btn btn-a" type="button" data-open="lead">Вызвать замерщика</button><a class="btn btn-w" href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . 'Написать в WhatsApp</a></div></div></div></section>';
        case 'prices':
            return sec($b[1], price_cards(), 'sec-pr', $b[2] ?? '');
        case 'calc':
            return sec('', calc_html(), 'sec-calc');
        case 'contacts':
            return sec('', contacts_html(), 'sec-ct');
        case 'sitemap':
            return sec('', sitemap_html(), 'sec-map');
        case 'posts': {
            $h = '';
            foreach (children('/blog/') as $pg) $h .= page_card($pg);
            return sec($b[1] ?? '', '<div class="grid g-3">' . $h . '</div>', 'sec-k');
        }
        case 'html':
            return sec($b[1], tpl($b[2]), $b[3] ?? '');
    }
    return '';
}

function price_cards(): string
{
    $rate = price('pvc');
    $items = [
        ['Одностворчатое окно', 'w1', '700 × 1300 мм', 0.7 * 1.3, '/plastikovye-okna/odnostvorchatye-okna/'],
        ['Двухстворчатое окно', 'w2', '1300 × 1400 мм', 1.3 * 1.4, '/plastikovye-okna/dvukhstvorchatye-okna/'],
        ['Трёхстворчатое окно', 'w3', '2000 × 1400 мм', 2.0 * 1.4, '/plastikovye-okna/tryokhstvorchatye-okna/'],
        ['Балконный блок', 'bb', 'дверь 700 × 2100 + окно 1300 × 1400 мм', 0.7 * 2.1 + 1.3 * 1.4, '/plastikovye-okna/balkonnye-bloki/'],
    ];
    $h = '';
    foreach ($items as [$t, $k, $size, $area, $url]) {
        $from = (int)(round($area * $rate / 1000) * 1000);
        $h .= '<a class="prc" href="' . e(u($url)) . '"><span class="prc-a">' . win_svg($k) . '</span><h3>' . e($t) . '</h3><span class="prc-s">' . e($size) . '</span><span class="prc-p">от ' . money($from) . '</span><span class="pc-m">Комплектации' . icon('arrow') . '</span></a>';
    }
    return '<div class="grid g-4">' . $h . '</div><p class="note">Ориентир для профиля Smart Pro 60 с однокамерным стеклопакетом, из расчёта ' . money($rate) . ' за м² изделия. Точная цена зависит от профиля, стеклопакета, фурнитуры и условий монтажа — её считает инженер после замера.</p>';
}

function calc_html(): string
{
    $pr = cfg('prices', []);
    $data = json_encode(['rates' => ['smart-pro-60' => $pr['smart-pro-60'], 'rehau-blitz' => $pr['rehau-blitz'], 'smart-termo-70' => $pr['smart-termo-70'], 'rehau-geneo' => $pr['rehau-geneo'], 'alu-cold' => $pr['alu-cold'], 'alu-warm' => $pr['alu-warm']], 'install' => $pr['install'], 'wa' => cfg('whatsapp')], JSON_UNESCAPED_UNICODE);
    $types = [['w1', 'Одностворчатое', 70, 130], ['w2', 'Двухстворчатое', 130, 140], ['w3', 'Трёхстворчатое', 200, 140], ['bb', 'Балконный блок', 200, 210], ['slide', 'Раздвижная дверь', 240, 220]];
    $t = '';
    foreach ($types as $i => [$k, $n, $w, $hh]) $t .= '<label class="ct"><input type="radio" name="type" value="' . $k . '" data-w="' . $w . '" data-h="' . $hh . '" data-n="' . e($n) . '"' . ($i === 1 ? ' checked' : '') . '><span>' . win_svg($k) . '<b>' . e($n) . '</b></span></label>';
    return '<div class="calc" data-calc=\'' . e($data) . '\'><form class="calc-f" novalidate>'
        . '<fieldset><legend>1. Тип конструкции</legend><div class="ct-g">' . $t . '</div></fieldset>'
        . '<fieldset><legend>2. Размеры проёма, см</legend><div class="row2"><label class="fld"><span>Ширина</span><input name="w" type="number" inputmode="numeric" min="40" max="600" value="130"></label><label class="fld"><span>Высота</span><input name="h" type="number" inputmode="numeric" min="40" max="300" value="140"></label></div></fieldset>'
        . '<fieldset><legend>3. Профиль</legend><div class="row2"><label class="fld"><span>Система</span><select name="profile">'
        . '<option value="smart-pro-60">Smart Pro 60 — ПВХ, 60 мм</option><option value="rehau-blitz">Rehau Blitz — ПВХ, 60 мм</option><option value="smart-termo-70">Smart Termo 70 — ПВХ, 70 мм</option><option value="rehau-geneo">Rehau Geneo — ПВХ, 86 мм</option><option value="alu-cold">Алюминий холодный</option><option value="alu-warm">Алюминий тёплый</option></select></label>'
        . '<label class="fld"><span>Стеклопакет</span><select name="glass"><option value="1">Однокамерный (2 стекла)</option><option value="1.12">Двухкамерный (3 стекла)</option><option value="1.2">Двухкамерный энергосберегающий</option></select></label></div></fieldset>'
        . '<fieldset><legend>4. Дополнительно</legend><div class="chk"><label><input type="checkbox" name="install" checked><span>Монтаж</span></label><label><input type="checkbox" name="sill"><span>Подоконник</span></label><label><input type="checkbox" name="slopes"><span>Откосы</span></label><label><input type="checkbox" name="net"><span>Москитная сетка</span></label></div></fieldset>'
        . '</form><aside class="calc-r" aria-live="polite"><p class="calc-l">Предварительно</p><p class="calc-p">от <b data-out="price">—</b></p><p class="calc-a" data-out="area"></p>'
        . '<ul class="calc-u"><li>Это ориентир по базовым ставкам, а не окончательная цена.</li><li>Подоконник, откосы и сетку посчитает менеджер: их цена зависит от размеров проёма.</li><li>Точный расчёт — после бесплатного замера.</li></ul>'
        . '<a class="btn btn-a" data-out="wa" href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . 'Отправить расчёт в WhatsApp</a>'
        . '<button class="btn btn-o" type="button" data-open="lead">Вызвать замерщика</button></aside></div>';
}

function contacts_html(): string
{
    return '<div class="ctc"><div class="ctc-l">'
        . '<div class="ctc-i">' . icon('pin') . '<div><p class="ctc-k">Офис и шоурум</p><p class="ctc-v">г. ' . e(cfg('city')) . ', ' . e(cfg('address')) . '</p><p><a href="' . e(cfg('map_url')) . '" target="_blank" rel="noopener">Открыть в 2ГИС</a> · <a href="' . e(cfg('map_yandex')) . '" target="_blank" rel="noopener">Яндекс Карты</a></p></div></div>'
        . '<div class="ctc-i">' . icon('phone') . '<div><p class="ctc-k">Телефон</p><p class="ctc-v"><a href="tel:' . e(cfg('phone_raw')) . '">' . e(cfg('phone')) . '</a></p><p>Звонки и заявки на замер</p></div></div>'
        . '<div class="ctc-i">' . icon('wa') . '<div><p class="ctc-k">WhatsApp</p><p class="ctc-v"><a href="' . e(wa_link()) . '" target="_blank" rel="noopener">+' . e(preg_replace('/^(\d)(\d{3})(\d{3})(\d{2})(\d{2})$/', '$1 $2 $3-$4-$5', (string)cfg('whatsapp'))) . '</a></p><p>Пришлите размеры или фото проёма — посчитаем</p></div></div>'
        . '<div class="ctc-i">' . icon('mail') . '<div><p class="ctc-k">Почта</p><p class="ctc-v"><a href="mailto:' . e(cfg('email')) . '">' . e(cfg('email')) . '</a></p><p>Проекты, сметы, сотрудничество</p></div></div>'
        . '<div class="ctc-i">' . icon('clock') . '<div><p class="ctc-k">Режим работы</p><p class="ctc-v">' . e(cfg('hours')) . '</p></div></div>'
        . '</div><div class="ctc-f"><h2>Напишите нам</h2><p>Перезвоним в рабочее время и ответим на вопросы.</p>' . lead_form('ct', 'Отправить') . '</div></div>';
}

function sitemap_html(): string
{
    $walk = function (string $path) use (&$walk): string {
        $kids = children($path);
        if (!$kids) return '';
        $h = '<ul>';
        foreach ($kids as $k) $h .= '<li><a href="' . e(u($k['path'])) . '">' . e($k['n']) . '</a>' . $walk($k['path']) . '</li>';
        return $h . '</ul>';
    };
    return '<div class="smap"><ul><li><a href="' . e(u('/')) . '">Главная</a>' . $walk('/') . '</li></ul></div>';
}

function render_page(string $path): string
{
    global $FO;
    $p = page($path);
    if (!$p) throw new RuntimeException("Нет страницы $path");
    $FO['cur'] = $path;
    $FO['secn'] = 0;
    $html = render_head($p) . '<body class="' . ($path === '/' ? 'is-home' : 'is-inner') . '">' . render_header($p) . '<main id="main">';
    if ($path === '/') {
        require_once __DIR__ . '/home.php';
        $html .= render_home($p);
    } else {
        // шапка страницы
        $bc = '';
        $tr = trail($path);
        foreach ($tr as $i => $t) {
            $last = $i === count($tr) - 1;
            $name = $t['path'] === '/' ? 'Главная' : $t['n'];
            $bc .= '<li>' . ($last ? '<span aria-current="page">' . e($name) . '</span>' : '<a href="' . e(u($t['path'])) . '">' . e($name) . '</a>') . '</li>';
        }
        $facts = '';
        foreach ($p['facts'] ?? [] as [$v, $k]) $facts .= '<li><b>' . tpl($v) . '</b><span>' . tpl($k) . '</span></li>';
        $plain = !empty($p['plain']);
        $btns = $plain ? '' : '<div class="btns"><button class="btn btn-a" type="button" data-open="lead">Вызвать замерщика</button><a class="btn btn-o" href="' . e(u('/kalkulyator/')) . '">' . icon('calc') . 'Рассчитать стоимость</a></div>';
        $a = art($p['art'] ?? null, $p['h1'], false);
        $html .= '<section class="ph' . ($a === '' ? ' ph-n' : '') . '"><div class="wrap"><nav class="bc" aria-label="Хлебные крошки"><ol>' . $bc . '</ol></nav>'
              . '<div class="ph-g"><div class="ph-t">' . (!empty($p['date']) ? '<p class="eyebrow">' . e(date_ru($p['date'])) . ' · Полезное</p>' : '')
              . '<h1>' . tpl($p['h1']) . '</h1>' . (!empty($p['lead']) ? '<p class="lead">' . tpl($p['lead']) . '</p>' : '')
              . ($facts ? '<ul class="facts">' . $facts . '</ul>' : '') . $btns . '</div>' . $a . '</div></div></section>';
        foreach ($p['b'] ?? [] as $b) $html .= render_block($b, $p);
        if (!empty($p['faq'])) {
            $f = '';
            foreach ($p['faq'] as [$q, $ans]) $f .= '<details class="qa"><summary><h3>' . tpl($q) . '</h3>' . icon('chev') . '</summary><div class="qa-a"><p>' . tpl($ans) . '</p></div></details>';
            $html .= sec($p['faq_h'] ?? 'Частые вопросы', '<div class="faq">' . $f . '</div>', 'sec-f');
        }
        if (!empty($p['rel'])) {
            $r = '';
            foreach ($p['rel'] as $l) if ($pg = page($l)) $r .= page_card($pg);
            $html .= sec('Смотрите также', '<div class="grid g-3">' . $r . '</div>', 'sec-k sec-rel');
        }
        if (!$plain) $html .= lead_band();
    }
    $html .= '</main>' . render_footer() . '<script src="' . e(asset('js/main.js')) . '" defer></script>'
        . ($FO['mode'] === 'preview' ? '<script src="' . e(asset('js/preview.js')) . '" defer></script>' : '') . '</body></html>';
    return fix_links($html);
}

/**
 * Ссылки из текстов: на ещё не написанную страницу ссылка снимается (остаётся текст),
 * в предпросмотре адрес переводится в относительный. Так сайт можно публиковать по частям без битых ссылок.
 */
function fix_links(string $html): string
{
    global $FO;
    return preg_replace_callback('~<a\b([^>]*?)\shref="(/[^"#?]*)(#[^"]*)?"([^>]*)>(.*?)</a>~su', function ($m) use ($FO) {
        [$all, $pre, $path, $hash, $post, $inner] = $m + [3 => '', 4 => '', 5 => ''];
        if (preg_match('~^/(assets|api)/~', $path)) return $all;
        if (!page($path)) {
            if (str_contains($pre . $post, 'class=')) { $FO['warn'][] = $path; return $all; }
            return $inner;
        }
        return '<a' . $pre . ' href="' . e(u($path . $hash)) . '"' . $post . '>' . $inner . '</a>';
    }, $html);
}

function lead_band(): string
{
    return '<section class="sec band" id="zayavka"><div class="wrap band-g"><div><h2>Рассчитаем стоимость и приедем на замер</h2>'
        . '<p>Оставьте телефон: перезвоним в рабочее время, уточним задачу и подберём профиль, стеклопакет и фурнитуру под ваш бюджет. Замер — бесплатно.</p>'
        . '<ul class="band-l"><li>' . icon('check') . 'Договор и фиксированная цена после замера</li><li>' . icon('check') . 'Гарантия ' . e(term('warranty')) . '</li><li>' . icon('check') . 'Рассрочка 0% через банк-партнёр</li></ul>'
        . '<p class="band-t">Или позвоните: <a href="tel:' . e(cfg('phone_raw')) . '">' . e(cfg('phone')) . '</a></p></div>'
        . '<div class="band-f">' . lead_form('band', 'Получить расчёт') . '</div></div></section>';
}

function date_ru(string $ymd): string
{
    static $m = ['', 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
    [$y, $mo, $d] = array_map('intval', explode('-', $ymd));
    return $d . ' ' . $m[$mo] . ' ' . $y;
}

function render_sitemap_xml(): string
{
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach (pages() as $p) {
        if (!empty($p['noindex']) || !empty($p['file'])) continue;
        $x .= '  <url><loc>' . e(abs_url($p['path'])) . '</loc></url>' . "\n";
    }
    return $x . '</urlset>' . "\n";
}

function render_robots(): string
{
    return "User-agent: *\nAllow: /\nDisallow: /api/\nDisallow: /data/\nDisallow: /*?utm_\n\n"
         . "User-agent: Yandex\nAllow: /\nDisallow: /api/\nDisallow: /data/\nClean-param: utm_source&utm_medium&utm_campaign&utm_content&utm_term&yclid&gclid&fbclid\n\n"
         . "Sitemap: " . abs_url('/sitemap.xml') . "\n";
}
