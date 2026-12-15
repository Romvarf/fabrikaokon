<?php
declare(strict_types=1);

/** Внешний вид: шапка, подвал, блоки страниц, микроразметка. */

function logo_svg(): string
{
    return '<span class="logo-m">' . icon('window') . '</span>';
}

/** Логотип со ссылкой на главную. */
function logo_html(bool $label = true): string
{
    return '<a class="logo" href="' . e(u('/')) . '"' . ($label ? ' aria-label="' . e(cfg('brand')) . ' — на главную"' : '') . '>' . logo_svg() . '<span class="logo-t">Фабрика окон</span></a>';
}

function render_head(array $p): string
{
    global $FO;
    $path = $p['path'];
    $seo = $FO['mode'] === 'preview' ? [] : store_read('seo');
    $title = head_text($p['t'] ?? ($p['h1'] . ' — ' . cfg('brand')));
    $desc = head_text($p['d'] ?? '');
    $self = abs_url($path === '/404/' ? '/' : $path);
    // canonical: сама страница или адрес, заданный в SEO-настройках страницы (путь или полный адрес)
    $canon = trim((string)($p['canonical'] ?? ''));
    $canon = $canon === '' ? $self : (preg_match('~^https?://~i', $canon) ? $canon : abs_url(fo_norm_path($canon)));
    $ogt = trim((string)($p['og_t'] ?? '')) !== '' ? head_text($p['og_t']) : $title;
    $ogd = trim((string)($p['og_d'] ?? '')) !== '' ? head_text($p['og_d']) : $desc;
    $ogimg = og_image((string)($p['og_img'] ?? '')) ?? og_image((string)($seo['og_img'] ?? '')) ?? abs_url('/assets/img/og.png');
    $ym = counters_on() ? metrika_id($seo) : '';
    $h = '<!DOCTYPE html><html lang="' . e(cfg('lang')) . '"' . ($ym !== '' ? ' data-ym="' . $ym . '"' : '') . '><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . metrika_code($ym)
       . '<title>' . $title . '</title>';
    if ($desc !== '') $h .= '<meta name="description" content="' . $desc . '">';
    $noindex = !empty($p['noindex']); $nofollow = !empty($p['nofollow']);
    if ($noindex || $nofollow) $h .= '<meta name="robots" content="' . ($noindex ? 'noindex' : 'index') . ', ' . ($nofollow ? 'nofollow' : 'follow') . '">';
    if (!$noindex) $h .= '<link rel="canonical" href="' . e($canon) . '">';
    foreach (['google' => 'google-site-verification', 'yandex' => 'yandex-verification'] as $k => $name) {
        if (!empty($seo['verify'][$k])) $h .= '<meta name="' . $name . '" content="' . e((string)$seo['verify'][$k]) . '">';
    }
    if ($FO['mode'] === 'preview') {
        $depth = substr_count(trim($path, '/'), '/') + ($path === '/' ? 0 : 1);
        if (!empty($p['file'])) $depth = 0;
        if ($depth) $h .= '<base href="' . str_repeat('../', $depth) . '">';
        $h .= '<script>window.FO_PREVIEW=1</script>';
    }
    $h .= '<meta property="og:type" content="' . (($p['kind'] ?? '') === 'article' ? 'article' : 'website') . '">'
        . '<meta property="og:site_name" content="' . e(cfg('brand')) . '">'
        . '<meta property="og:title" content="' . $ogt . '">'
        . ($ogd !== '' ? '<meta property="og:description" content="' . $ogd . '">' : '')
        . '<meta property="og:url" content="' . e($noindex ? $self : $canon) . '">'
        . '<meta property="og:image" content="' . e($ogimg) . '">'
        . '<meta property="og:locale" content="ru_KZ">'
        . '<meta name="twitter:card" content="summary_large_image">'
        . '<meta name="theme-color" content="#f1f2f4">'
        . '<meta name="format-detection" content="telephone=no">'
        . '<link rel="icon" href="' . e(asset('img/favicon.svg')) . '" type="image/svg+xml">'
        . '<link rel="preload" href="' . e(asset('fonts/manrope-cyrillic-wght-normal.woff2')) . '" as="font" type="font/woff2" crossorigin>'
        . '<link rel="stylesheet" href="' . e(asset('css/main.css')) . '">';
    foreach (schema_for($p) as $ld) {
        $h .= '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
    }
    return $h . seo_codes($seo, 'head') . '</head>';
}

/** Текст для title и meta: подстановки выполнены, теги убраны, кавычки и амперсанды экранированы. */
function head_text(string $s): string
{
    return e(trim(html_entity_decode(strip_tags(tpl($s)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/** Картинка для соцсетей: "photo:имя" → адрес файла media/og/имя.jpg (его готовит админка) или null. */
function og_image(string $spec): ?string
{
    global $FO;
    if (!str_starts_with($spec, 'photo:')) return null;
    $name = preg_replace('~[^a-z0-9_-]~i', '', substr($spec, 6));
    $f = $FO['root'] . '/media/og/' . $name . '.jpg';
    return is_file($f) ? abs_url('/media/og/' . $name . '.jpg') . '?v=' . substr(md5((string)filemtime($f)), 0, 8) : null;
}

/**
 * Счётчики посещаемости ставятся только на настоящий сайт: их нет в предпросмотре (php build.php --preview)
 * и на страницах, которые админка собирает для проверки и предпросмотра правок (FO_NO_COUNTERS).
 */
function counters_on(): bool
{
    global $FO;
    return $FO['mode'] !== 'preview' && empty($GLOBALS['FO_NO_COUNTERS']);
}

/**
 * Код счётчика Яндекс Метрики в том виде, в каком его выдаёт кабинет Метрики (способ установки «HTML»).
 * Стоит в самом начале <head>, чтобы просмотр засчитался, даже если страницу сразу закрыли.
 * Номер берётся из metrika_id(). Часть <noscript> стоит отдельно, в начале <body> (metrika_noscript):
 * картинка внутри <head> недопустима и обрывает его разбор там, где скрипты не выполняются.
 */
function metrika_code(string $id): string
{
    if ($id === '') return '';
    return '<!-- Yandex.Metrika counter --><script type="text/javascript">'
        . '(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};m[i].l=1*new Date();'
        . 'for (var j = 0; j < document.scripts.length; j++) {if (document.scripts[j].src === r) { return; }}'
        . 'k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)'
        . "})(window, document,'script','https://mc.yandex.ru/metrika/tag.js?id=" . $id . "', 'ym');"
        . 'ym(' . $id . ", 'init', {ssr:true, webvisor:true, clickmap:true, ecommerce:\"dataLayer\", referrer: document.referrer, url: location.href, accurateTrackBounce:true, trackLinks:true});"
        . '</script>';
}

function metrika_noscript(string $id): string
{
    if ($id === '') return '';
    return '<noscript><div><img src="https://mc.yandex.ru/watch/' . $id . '" style="position:absolute; left:-9999px;" alt="" /></div></noscript><!-- /Yandex.Metrika counter -->';
}

/** Google Analytics и свои коды из SEO-настроек админки: $where = head или body. Метрика ставится отдельно, см. metrika_code(). */
function seo_codes(array $seo, string $where): string
{
    if (!$seo) return '';
    $h = '';
    if ($where === 'head') {
        $ga = counters_on() ? preg_replace('~[^A-Za-z0-9-]~', '', (string)($seo['ga'] ?? '')) : '';
        if ($ga !== '') $h .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . $ga . '"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag("js",new Date());gtag("config","' . $ga . '");</script>';
        $h .= (string)($seo['head'] ?? '');
    } else {
        $h .= (string)($seo['body'] ?? '');
    }
    return $h;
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
    $lines = price_lines($p);
    if ($lines) {
        // Цены в разметке — только те, что страница показывает сама (см. price_lines): нижняя, верхняя и число строк прайса.
        // Тип AggregateOffer оставлен намеренно: с обычным Offer Google ждёт от страницы данных интернет-магазина (фото, доставка) и пишет ошибки.
        $out[] = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['h1'], 'description' => strip_tags(tpl($p['d'] ?? $p['lead'] ?? '')),
            'brand' => ['@type' => 'Brand', 'name' => cfg('brand')],
            'offers' => ['@type' => 'AggregateOffer', 'priceCurrency' => 'KZT', 'lowPrice' => min($lines), 'highPrice' => max($lines), 'offerCount' => count($lines),
                'availability' => 'https://schema.org/InStock', 'url' => abs_url($path)]];
    } elseif ($kind === 'service' || $kind === 'city' || $kind === 'product') {
        $out[] = ['@context' => 'https://schema.org', '@type' => 'Service', 'name' => $p['h1'], 'description' => strip_tags(tpl($p['d'] ?? '')),
            'provider' => ['@id' => abs_url('/#org')], 'areaServed' => $p['area'] ?? cfg('city'), 'url' => abs_url($path)];
    } elseif ($kind === 'article') {
        $out[] = ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $p['h1'], 'description' => strip_tags(tpl($p['d'] ?? '')),
            'datePublished' => $p['date'] ?? '2026-12-05', 'dateModified' => $p['date'] ?? '2026-12-05', 'inLanguage' => 'ru',
            'author' => ['@type' => 'Organization', 'name' => cfg('brand')], 'publisher' => ['@type' => 'Organization', 'name' => cfg('brand')], 'mainEntityOfPage' => abs_url($path)];
    }
    return $out;
}

/** Ключи цен, упомянутые в тексте как {p:ключ}. */
function price_keys_in(string $s): array
{
    return preg_match_all('/\{p:([a-z0-9_\-]+)\}/', $s, $m) ? array_values(array_unique($m[1])) : [];
}

/**
 * Цены, которые страница товара сама показывает как цены этого товара, без строки «от», добавляемой автоматически.
 * Строкой прайса считается цена из config.php → prices:
 *  – в фактах под заголовком («от {p:alu-warm}»);
 *  – в характеристиках (блок specs);
 *  – в строке таблицы, если она в этой строке одна. Две цены в одной строке — сравнение с другим товаром, такую строку не берём;
 *  – в выборе профиля (picker): все системы ПВХ.
 * Возвращает [ключ => цена за м²]. Монтаж (install) — услуга за изделие, в цены товара не входит.
 */
function price_lines_shown(array $p): array
{
    if (($p['kind'] ?? '') !== 'product' || empty($p['price'])) return [];
    $row = fn($r): string => implode(' ', array_map('strval', array_filter((array)$r, 'is_scalar')));
    $keys = [];
    foreach ((array)($p['facts'] ?? []) as $f) foreach (price_keys_in($row($f)) as $k) $keys[] = $k;
    foreach ((array)($p['b'] ?? []) as $b) {
        $rows = ($b[0] ?? '') === 'specs' ? ($b[2] ?? []) : (($b[0] ?? '') === 'table' ? ($b[3] ?? []) : []);
        foreach ((array)$rows as $r) { $in = price_keys_in($row($r)); if (count($in) === 1) $keys[] = $in[0]; }
    }
    if (!empty($p['picker'])) foreach (pvc_systems() as $x) $keys[] = $x[0];
    $lines = [];
    foreach ($keys as $k) if ($k !== 'install' && price($k) > 0) $lines[$k] = price($k);
    // pvc — цена «от» на пластиковые окна, то есть строка Smart Pro 60: рядом с ней это не отдельное предложение
    if (isset($lines['pvc'], $lines['smart-pro-60']) && $lines['pvc'] === $lines['smart-pro-60']) unset($lines['pvc']);
    return $lines;
}

/**
 * Цены товара для разметки Product: lowPrice, highPrice и offerCount считаются по этому списку.
 * Если страница сама цену не показывает, остаётся одна строка — цена «от» из поля price; её выводит page_facts().
 * Так в разметке нет цен, которых посетитель не видит на странице.
 */
function price_lines(array $p): array
{
    if (($p['kind'] ?? '') !== 'product' || empty($p['price'])) return [];
    $lines = price_lines_shown($p);
    if (!$lines && price((string)$p['price']) > 0) $lines[(string)$p['price']] = price((string)$p['price']);
    return $lines;
}

/** Факты под заголовком. Странице товара, где цена нигде не названа, первой строкой добавляется цена «от» из поля price. */
function page_facts(array $p): array
{
    $facts = (array)($p['facts'] ?? []);
    if (($p['kind'] ?? '') !== 'product' || empty($p['price']) || price((string)$p['price']) <= 0 || price_lines_shown($p)) return $facts;
    $label = $p['price'] === 'alu-facade' ? 'за м² фасада' : 'за м² изделия';
    return array_merge([['от {p:' . $p['price'] . '}', $label]], $facts);
}

function render_header(array $p): string
{
    $cur = $p['path'];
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
    return '<a class="skip" href="#main">Перейти к содержанию</a>'
        . '<header class="hdr"><div class="wrap"><div class="hdr-in">' . logo_html()
        . '<nav class="nav" id="nav" aria-label="Основное меню"><ul class="nav-l">' . $nav . '</ul>'
        . '<div class="nav-m"><a class="btn btn-a" href="tel:' . e(cfg('phone_raw')) . '">' . icon('phone') . e(cfg('phone')) . '</a><a class="btn btn-o" href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . 'Написать в WhatsApp</a><p>г. ' . e(cfg('city')) . ', ' . e(cfg('address_short')) . ' · ' . e(cfg('hours')) . '</p></div></nav>'
        . '<div class="hdr-r"><a class="hdr-tel" href="tel:' . e(cfg('phone_raw')) . '">' . e(cfg('phone')) . '</a>'
        . '<button class="btn btn-a btn-s hdr-cta" type="button" data-open="lead"><span class="d">Вызвать замерщика</span><span class="m">Замер</span></button>'
        . '<button class="burger" type="button" aria-controls="nav" aria-expanded="false" aria-label="Меню"><span></span></button></div>'
        . '</div></div></header>';
}

function render_footer(): string
{
    $cols = '';
    foreach (cfg('footer', []) as $title => $links) {
        $cols .= '<div class="ft-c"><p class="ft-h">' . e($title) . '</p><ul>';
        foreach ($links as $l) if ($pg = page($l)) $cols .= '<li><a href="' . e(u($l)) . '">' . e($pg['n']) . '</a></li>';
        $cols .= '</ul></div>';
    }
    return '<footer class="ftr"><div class="wrap"><div class="ft-in">'
        . '<div class="ft-top"><div class="ft-b">' . logo_html(false)
        . '<p>Производство и монтаж окон, дверей и перегородок ' . e(cfg('city_in')) . ' и ' . 'Алматинской области.</p>'
        . '<p class="ft-ct"><a class="ft-tel" href="tel:' . e(cfg('phone_raw')) . '">' . e(cfg('phone')) . '</a><br>'
        . '<a href="mailto:' . e(cfg('email')) . '">' . e(cfg('email')) . '</a><br>г. ' . e(cfg('city')) . ', ' . e(cfg('address')) . '<br>' . e(cfg('hours')) . '</p>'
        . '<p><a class="btn btn-o btn-s" href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . 'WhatsApp</a></p></div>'
        . '<div class="ft-g">' . $cols . '</div></div>'
        . '<div class="ft-bot"><span>© ' . date('Y') . ' ' . e(cfg('brand')) . ' · г. ' . e(cfg('city')) . ', ' . e(cfg('address_short')) . '. Цены на сайте — ориентировочные и не являются публичной офертой.</span>'
        . '<span><a href="' . e(u('/politika-konfidencialnosti/')) . '">Политика конфиденциальности</a> · <a href="' . e(u('/karta-sajta/')) . '">Карта сайта</a></span></div>'
        . '</div></div></footer>'
        . '<div class="mbar"><a href="tel:' . e(cfg('phone_raw')) . '">' . icon('phone') . 'Позвонить</a><a href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . 'WhatsApp</a><button type="button" data-open="lead">' . icon('ruler') . 'Замер</button></div>'
        . '<dialog class="dlg" id="lead" aria-labelledby="lead-h"><button class="dlg-x" type="button" data-close aria-label="Закрыть">' . icon('x') . '</button>'
        . '<p class="dlg-h" id="lead-h">Вызвать замерщика</p><p class="dlg-p">Оставьте телефон — перезвоним в рабочее время, ответим на вопросы и согласуем удобное время замера. Замер бесплатный.</p>'
        . lead_form('dlg') . '</dialog>';
}

/**
 * Форма заявки. $note = false убирает поле комментария (короткая форма в тёмной карточке).
 * После отправки main.js прячет поля и показывает блок .lf-ok: «Заявка отправлена» и когда перезвоним.
 * Срок считается по графику (data-wh, data-tz) или берётся из config.php → callback (data-cb).
 * data-form — название формы, с которым заявка приходит в CRM. У окна заявки его заменяет data-form кнопки,
 * которой окно открыли (калькулятор, выбор профиля): см. main.js.
 */
function lead_form(string $id, string $btn = 'Жду звонка', bool $note = true): string
{
    $cb = trim((string)cfg('callback'));
    $form = ['dlg' => 'Вызвать замерщика', 'ct' => 'Контакты: напишите нам', 'end' => 'Перезвоним и посчитаем'][$id] ?? 'Заявка с сайта';
    return '<form class="lf" data-lead data-form="' . e($form) . '" data-wh="' . e(work_week()) . '" data-tz="' . e((string)cfg('utc_offset', 5)) . '"' . ($cb !== '' ? ' data-cb="' . e($cb) . '"' : '')
        . ' action="' . e(u('/api/lead.php')) . '" method="post" novalidate>'
        . '<label class="fld"><span>Ваше имя</span><input name="name" type="text" autocomplete="name" autocapitalize="words" autocorrect="off" spellcheck="false" enterkeyhint="next" required maxlength="80"></label>'
        // Для клавиатуры iPhone: имя с заглавной буквы и без автозамены, подпись клавиши ввода (enterkeyhint).
        // «+7 (» стоит перед полем и не редактируется, в самом поле только номер без кода страны.
        // maxlength не ставить: автозаполнение подставляет номер целиком («+7 701 …»), лишнее убирает main.js.
        . '<label class="fld"><span>Телефон</span><span class="tel"><span class="tel-p" aria-hidden="true">+7 (</span>'
        . '<input name="phone" type="tel" inputmode="tel" autocomplete="tel" enterkeyhint="send" placeholder="___) ___-__-__" aria-label="Телефон, код +7 уже указан" required></span></label>'
        . ($note ? '<label class="fld fld-w"><span>Комментарий <i>(необязательно)</i></span><input name="note" type="text" enterkeyhint="send" maxlength="300" placeholder="Например: 3 окна в квартиру, балкон"></label>' : '')
        . '<input class="hp" name="website" type="text" tabindex="-1" autocomplete="off" aria-hidden="true">'
        . '<button class="btn btn-a" type="submit">' . e($btn) . icon('arrow') . '</button>'
        . '<p class="lf-n">Нажимая кнопку, вы соглашаетесь с <a href="' . e(u('/politika-konfidencialnosti/')) . '">политикой конфиденциальности</a>.</p>'
        . '<p class="lf-msg" role="status" aria-live="polite"></p>'
        . '<div class="lf-ok" tabindex="-1" hidden><span class="lf-ok-i">' . icon('check') . '</span>'
        . '<p class="lf-ok-t">Заявка отправлена</p>'
        . '<p class="lf-ok-p">Перезвоним <span data-when>в рабочее время</span> на номер <span data-num></span>.</p>'
        . '<p class="lf-ok-s">Работаем: <span>' . e(cfg('hours_short')) . '.</span> Срочный вопрос: <a href="tel:' . e(cfg('phone_raw')) . '">' . e(cfg('phone')) . '</a></p>'
        . ($id === 'dlg' ? '<button class="btn btn-a" type="button" data-close>Хорошо</button>' : '<button class="lnk" type="button" data-again>Ошиблись в номере? Отправить ещё раз</button>')
        . '</div></form>';
}

function page_card(array $pg, string $tag = 'h3'): string
{
    $sum = tpl($pg['sum'] ?? '');
    if ($sum === '') { $sum = strip_tags(tpl($pg['lead'] ?? '')); if (mb_strlen($sum) > 130) $sum = rtrim(mb_substr($sum, 0, 128), " ,.;:—") . '…'; }
    $art = '';
    if (!empty($pg['art'])) { [$t, $n] = array_pad(explode(':', $pg['art'], 2), 2, ''); $art = '<span class="pc-a">' . ($t === 'photo' ? photo($n, '', '(min-width: 980px) 420px, 50vw') : win_svg($n)) . '</span>'; }
    else {   // у служебных страниц рисунка нет: ставим значок, чтобы карточка не была пустой рядом с соседними
        $ic = ['/kalkulyator/' => 'calc', '/akcii/' => 'spark', '/kontakty/' => 'pin', '/rekvizity/' => 'doc', '/politika-konfidencialnosti/' => 'lock', '/karta-sajta/' => 'grid'][$pg['path']] ?? 'window';
        $art = '<span class="pc-a pc-i">' . icon($ic) . '</span>';
    }
    $price = !empty($pg['price']) ? 'от ' . money(price($pg['price'])) . '/м²' : 'Подробнее';
    return '<a class="pc" href="' . e(u($pg['path'])) . '">' . $art . '<span class="pc-b"><' . $tag . ' class="pc-t">' . e($pg['n']) . '</' . $tag . '><span class="pc-s">' . $sum . '</span>' . more_row($price) . '</span></a>';
}

/** Нижняя строка карточки: подпись оранжевым и стрелка. */
function more_row(string $text = 'Подробнее'): string
{
    return '<span class="pc-f"><span class="pc-p">' . $text . '</span>' . icon('arrow') . '</span>';
}

/**
 * Секция страницы. Текст, характеристики, этапы, таблицы и карта сайта выводятся в белой карточке
 * с заголовком внутри; сетки карточек — с заголовком на сером фоне. $more — ссылка справа от заголовка.
 */
function sec(string $h, string $body, string $class = '', string $intro = '', string $more = ''): string
{
    global $FO;
    $FO['secn'] = ($FO['secn'] ?? 0) + 1;
    $id = 's' . $FO['secn'];
    $head = $h !== '' ? '<h2 id="' . $id . '">' . tpl($h) . '</h2>' : '';
    if ($intro !== '') $head .= '<p class="sec-i">' . tpl($intro) . '</p>';
    if ($head !== '') $head = $more !== '' ? '<div class="sec-h sec-hx"><div>' . $head . '</div>' . $more . '</div>' : '<div class="sec-h">' . $head . '</div>';
    $inner = $head . $body;
    if (preg_match('~\bsec-(p|s|st|t|map|split)\b~', $class)) {
        $two = $head !== '' && preg_match('~\bsec-p\b~', $class);
        $inner = '<div class="box' . ($two ? ' box-2' : '') . '">' . $inner . '</div>';
        $class .= ' sec-b';
    }
    return '<section class="sec ' . $class . '"' . ($h !== '' ? ' aria-labelledby="' . $id . '"' : '') . '><div class="wrap">' . $inner . '</div></section>';
}

/** Ссылка-стрелка оранжевым текстом. */
function lnk(string $text, string $href): string
{
    return '<a class="lnk" href="' . e(u($href)) . '">' . e($text) . icon('arrow') . '</a>';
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
                $h .= $url ? '<a class="fc fc-l" href="' . e(u($url)) . '">' . $in . more_row() . '</a>' : '<div class="fc">' . $in . '</div>';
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
            // data-l: подпись столбца. На телефоне строка таблицы становится карточкой «подпись — значение» (main.css).
            $lab = array_map(fn($th) => trim(strip_tags(tpl((string)$th))), array_values($b[2]));
            foreach ($b[3] as $row) { $h .= '<tr>'; foreach (array_values($row) as $i => $td) $h .= ($i === 0 ? '<th scope="row">' : '<td data-l="' . e($lab[$i] ?? '') . '">') . tpl((string)$td) . ($i === 0 ? '</th>' : '</td>'); $h .= '</tr>'; }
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
        case 'gallery':
            return sec($b[1], gallery_html($b[2], $b[1]), 'sec-g', $b[3] ?? '');
        case 'cta':
            return '<section class="sec sec-cta"><div class="wrap"><div class="cta"><div><h2>' . tpl($b[1]) . '</h2><p>' . tpl($b[2]) . '</p></div><div class="btns"><button class="btn btn-a" type="button" data-open="lead">Вызвать замерщика</button><a class="btn btn-w" href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . 'Написать в WhatsApp</a></div></div></div></section>';
        case 'prices':
            return str_replace('<section class="sec sec-pr"', '<section id="ceny" class="sec sec-pr"', sec($b[1], price_cards(), 'sec-pr', $b[2] ?? ''));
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

/** Лента фотографий с подписями. До трёх снимков стоят в ряд, больше — листаются. */
function gallery_html(array $items, string $label = 'Фотографии'): string
{
    $h = '';
    foreach ($items as [$n, $alt]) $h .= '<figure class="gl">' . photo($n, $alt, '(min-width: 980px) 420px, 78vw') . '<figcaption>' . e($alt) . '</figcaption></figure>';
    return '<div class="gal' . (count($items) <= 3 ? ' gal-g' : '') . '" tabindex="0" role="region" aria-label="' . e(strip_tags(tpl($label))) . '">' . $h . '</div>';
}

/** Типовые конструкции ПВХ: короткое имя, полное имя, размер, площадь в м², страница. */
function pvc_types(): array
{
    return [
        'w1' => ['Одностворчатое', 'Одностворчатое окно', '700 × 1300 мм', 0.91, '/plastikovye-okna/odnostvorchatye-okna/'],
        'w2' => ['Двухстворчатое', 'Двухстворчатое окно', '1300 × 1400 мм', 1.82, '/plastikovye-okna/dvukhstvorchatye-okna/'],
        'w3' => ['Трёхстворчатое', 'Трёхстворчатое окно', '2000 × 1400 мм', 2.8, '/plastikovye-okna/tryokhstvorchatye-okna/'],
        'bb' => ['Балконный блок', 'Балконный блок', 'дверь 700 × 2100 и окно 1300 × 1400 мм', 3.29, '/plastikovye-okna/balkonnye-bloki/'],
    ];
}

/** Профильные системы ПВХ: ключ цены в config.php, имя, монтажная ширина, стеклопакет, кому подойдёт, страница. */
function pvc_systems(): array
{
    return [
        ['smart-pro-60', 'Smart Pro 60', '60 мм', '24 или 32 мм', 'Квартиры, дачи, коммерческие помещения: когда важен разумный бюджет', '/brendy/okna-smart/smart-pro-60/'],
        ['rehau-blitz', 'Rehau Blitz', '60 мм', 'до 32 мм', 'Городские квартиры и новостройки, замена старых окон', '/rehau/rehau-blitz/'],
        ['smart-termo-70', 'Smart Termo 70', '70 мм', 'до 40 мм', 'Угловые квартиры, верхние этажи, частные дома', '/brendy/okna-smart/smart-termo-70/'],
        ['rehau-geneo', 'Rehau Geneo', '86 мм', 'до 53 мм', 'Энергоэффективные дома, панорамные проёмы, шумные улицы', '/rehau/rehau-geneo/'],
    ];
}

/** Ориентир цены изделия: площадь × ставка, округление до тысячи. Та же формула в assets/js/main.js. */
function pick_from(float $area, int $rate): int { return (int)(round($area * $rate / 1000) * 1000); }
function num(int $v): string { return number_format($v, 0, ',', "\u{00A0}"); }

/**
 * Карточка выбора. $mode = 'calc' — калькулятор первого экрана (конструкция и профиль, цена изделия),
 * 'profile' — выбор профильной системы на странице продукта. Выбор пересчитывает и карточки price_cards().
 */
function pick_html(string $mode): string
{
    $types = pvc_types(); $sys = pvc_systems();
    $data = ['types' => [], 'sys' => []];
    foreach ($types as $k => $t) $data['types'][$k] = [$t[0], $t[2], $t[3]];
    foreach ($sys as $x) $data['sys'][] = [$x[1], price($x[0]), $x[2], $x[3], $x[4], page($x[5]) ? u($x[5]) : ''];
    $chips = '';
    foreach ($sys as $i => $x) $chips .= '<button class="ps" type="button" data-pick-sys="' . $i . '" aria-pressed="' . ($i === 0 ? 'true' : 'false') . '"><b>' . e($x[1]) . '</b><span>от ' . num(price($x[0])) . "\u{00A0}₸/м²</span></button>";
    $attr = ' data-pick="' . e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"';
    $s0 = $sys[0];
    if ($mode === 'calc') {
        $tiles = '';
        foreach ($types as $k => $t) $tiles .= '<button class="pt" type="button" data-pick-type="' . $k . '" aria-pressed="' . ($k === 'w2' ? 'true' : 'false') . '"><span class="pt-a">' . win_svg($k) . '</span><span>' . e($t[0]) . '</span></button>';
        $t0 = $types['w2'];
        return '<div class="pick box"' . $attr . '>'
            . '<div class="pick-h"><h2>Рассчитайте окно за минуту</h2><span class="ti">' . icon('calc') . '</span></div>'
            . '<div><p class="pick-l" id="pk-t">1. Конструкция</p><div class="pick-t" role="group" aria-labelledby="pk-t">' . $tiles . '</div></div>'
            . '<div><p class="pick-l" id="pk-s">2. Профиль</p><div class="pick-s" role="group" aria-labelledby="pk-s">' . $chips . '</div></div>'
            . '<div class="pick-r"><div aria-live="polite"><p class="pick-k">Ориентир по цене</p><p class="pick-p">от <span data-out="total">' . num(pick_from($t0[3], price($s0[0]))) . "</span>\u{00A0}₸</p>"
            . '<p class="pick-d" data-out="desc">' . e($t0[0] . ' · ' . $t0[2] . ' · ' . $s0[1]) . '</p></div>'
            . '<button class="btn btn-a" type="button" data-open="lead" data-note="pick" data-form="Калькулятор окна">Вызвать замерщика' . icon('arrow') . '</button></div>'
            . '<p class="pick-n">Однокамерный стеклопакет, цена за изделие. Монтаж стандартного окна от ' . money(price('install')) . '. Точную стоимость считаем после бесплатного замера. <a href="/kalkulyator/">Подробный калькулятор</a></p></div>';
    }
    return '<div class="pick box"' . $attr . '>'
        . '<div><h2>Выберите профиль</h2><p class="pick-i">Цены на типовые окна ниже пересчитаются под выбранную систему.</p></div>'
        . '<div class="pick-s" role="group" aria-label="Профильная система">' . $chips . '</div>'
        . '<div class="pick-info" aria-live="polite"><p class="pick-name" data-out="sysName">' . e($s0[1]) . '</p><dl>'
        . '<div><dt>Монтажная ширина</dt><dd data-out="sysDepth">' . e($s0[2]) . '</dd></div>'
        . '<div><dt>Стеклопакет</dt><dd data-out="sysGlass">' . e($s0[3]) . '</dd></div>'
        . '<div><dt>Кому подойдёт</dt><dd data-out="sysWho">' . e($s0[4]) . '</dd></div></dl>'
        . (page($s0[5]) ? '<a class="lnk" data-out-href="sysUrl" href="' . e($s0[5]) . '">Подробнее о системе' . icon('arrow') . '</a>' : '') . '</div>'
        . '<div class="pick-r"><div><p class="pick-k">Цена за м² изделия</p><p class="pick-p">от <span data-out="sysPrice">' . num(price($s0[0])) . "</span>\u{00A0}₸</p></div>"
        . '<button class="btn btn-a" type="button" data-open="lead" data-note="pick" data-form="Выбор профиля: получить расчёт">Получить расчёт' . icon('arrow') . '</button></div></div>';
}

function price_cards(): string
{
    $s0 = pvc_systems()[0];
    $rate = price($s0[0]);
    $h = '';
    foreach (pvc_types() as $k => [$short, $name, $size, $area, $url]) {
        $h .= '<a class="prc" href="' . e(u($url)) . '"><span class="prc-a">' . win_svg($k) . '</span><h3>' . e($name) . '</h3><span class="prc-s">' . e($size) . '</span>'
            . '<span class="prc-p">от <span data-price-area="' . $area . '">' . num(pick_from($area, $rate)) . "</span>\u{00A0}₸</span>" . more_row('Комплектации') . '</a>';
    }
    return '<div class="grid g-4">' . $h . '</div><p class="note">Ориентир для профиля <span data-out="sysName">' . e($s0[1]) . '</span> с однокамерным стеклопакетом, из расчёта <span data-out="sysRate">' . money($rate) . '</span> за м² изделия. Точная цена зависит от профиля, стеклопакета, фурнитуры и условий монтажа — её считает инженер после замера.</p>';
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
        . '<fieldset><legend>2. Размеры проёма, см</legend><div class="row2"><label class="fld"><span>Ширина</span><input name="w" type="number" inputmode="numeric" enterkeyhint="done" min="40" max="600" value="130"></label><label class="fld"><span>Высота</span><input name="h" type="number" inputmode="numeric" enterkeyhint="done" min="40" max="300" value="140"></label></div></fieldset>'
        . '<fieldset><legend>3. Профиль</legend><div class="row2 row2-s"><label class="fld"><span>Система</span><select name="profile">'
        . '<option value="smart-pro-60">Smart Pro 60 — ПВХ, 60 мм</option><option value="rehau-blitz">Rehau Blitz — ПВХ, 60 мм</option><option value="smart-termo-70">Smart Termo 70 — ПВХ, 70 мм</option><option value="rehau-geneo">Rehau Geneo — ПВХ, 86 мм</option><option value="alu-cold">Алюминий холодный</option><option value="alu-warm">Алюминий тёплый</option></select></label>'
        . '<label class="fld"><span>Стеклопакет</span><select name="glass"><option value="1">Однокамерный (2 стекла)</option><option value="1.12">Двухкамерный (3 стекла)</option><option value="1.2">Двухкамерный энергосберегающий</option></select></label></div></fieldset>'
        . '<fieldset><legend>4. Дополнительно</legend><div class="chk"><label><input type="checkbox" name="install" checked><span>Монтаж</span></label><label><input type="checkbox" name="sill"><span>Подоконник</span></label><label><input type="checkbox" name="slopes"><span>Откосы</span></label><label><input type="checkbox" name="net"><span>Москитная сетка</span></label></div></fieldset>'
        . '</form><aside class="calc-r" aria-live="polite"><p class="calc-l">Предварительно</p><p class="calc-p">от <b data-out="price">—</b></p><p class="calc-a" data-out="area"></p>'
        . '<ul class="calc-u"><li>Это ориентир по базовым ставкам, а не окончательная цена.</li><li>Подоконник, откосы и сетку посчитает менеджер: их цена зависит от размеров проёма.</li><li>Точный расчёт — после бесплатного замера.</li></ul>'
        . '<a class="btn btn-a" data-out="wa" href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('wa') . 'Отправить расчёт в WhatsApp</a>'
        . '<button class="btn btn-o" type="button" data-open="lead" data-note="calc" data-form="Калькулятор стоимости">Вызвать замерщика</button></aside></div>';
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
    $html = render_head($p) . '<body class="' . ($path === '/' ? 'is-home' : 'is-inner') . '">'
          . metrika_noscript(counters_on() ? metrika_id() : '') . render_header($p) . '<main id="main">';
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
        foreach (page_facts($p) as [$v, $k]) $facts .= '<li><b>' . tpl($v) . '</b><span>' . tpl($k) . '</span></li>';
        $plain = !empty($p['plain']);
        $picker = !empty($p['picker']);
        $second = $picker ? '<a class="btn btn-o" href="#ceny">Цены на типовые окна</a>' : '<a class="btn btn-o" href="' . e(u('/kalkulyator/')) . '">' . icon('calc') . 'Рассчитать стоимость</a>';
        $btns = $plain ? '' : '<div class="btns"><button class="btn btn-a" type="button" data-open="lead">Вызвать замерщика' . icon('arrow') . '</button>' . $second . '</div>';
        $shot = '';
        if ($picker && !empty($p['shot'])) $shot = '<figure class="shot">' . photo($p['shot'][0], $p['shot'][1], '(min-width: 980px) 640px, 100vw', false) . '<figcaption>' . e($p['shot'][2] ?? $p['shot'][1]) . '</figcaption></figure>';
        $a = $picker ? pick_html('profile') : art($p['art'] ?? null, $p['h1'], false);
        $html .= '<section class="ph' . ($a === '' ? ' ph-n' : '') . '"><div class="wrap ph-g"><div class="ph-t"><nav class="bc" aria-label="Хлебные крошки"><ol>' . $bc . '</ol></nav>'
              . (!empty($p['date']) ? '<p class="badge"><i></i>' . e(date_ru($p['date'])) . ' · Полезное</p>' : '')
              . '<h1>' . tpl($p['h1']) . '</h1>' . (!empty($p['lead']) ? '<p class="lead">' . tpl($p['lead']) . '</p>' : '')
              . ($facts ? '<ul class="facts">' . $facts . '</ul>' : '') . $btns . $shot . '</div>' . ($a !== '' ? '<div class="ph-a">' . $a . '</div>' : '') . '</div></section>';
        foreach ($p['b'] ?? [] as $b) $html .= render_block($b, $p);
        if (!empty($p['rel'])) {
            $r = '';
            foreach ($p['rel'] as $l) if ($pg = page($l)) $r .= page_card($pg);
            $html .= sec('Смотрите также', '<div class="grid g-3">' . $r . '</div>', 'sec-k sec-rel');
        }
        $html .= end_block($p, !$plain);
    }
    $html .= '</main>' . render_footer() . '<script src="' . e(asset('js/main.js')) . '" defer></script>'
        . ($FO['mode'] === 'preview' ? '<script src="' . e(asset('js/preview.js')) . '" defer></script>' : seo_codes(store_read('seo'), 'body')) . '</body></html>';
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
        if (preg_match('~^/(assets|api|media|admin)/~', $path)) return $all;
        $path = $FO['moved'][$path] ?? $path;          // страница переехала: ссылка ведёт сразу на новый адрес
        if (!page($path)) {
            if (str_contains($pre . $post, 'class=')) { $FO['warn'][] = $path; return $all; }
            return $inner;
        }
        return '<a' . $pre . ' href="' . e(u($path . $hash)) . '"' . $post . '>' . $inner . '</a>';
    }, $html);
}

/**
 * Конец страницы: слева частые вопросы, справа тёмная карточка с формой и контактами.
 * Без вопросов карточка заявки занимает всю ширину; $form = false оставляет только вопросы.
 */
function end_block(array $p, bool $form = true, string $more = ''): string
{
    $fq = '';
    if (!empty($p['faq'])) {
        $f = '';
        foreach ($p['faq'] as [$q, $ans]) $f .= '<details class="qa"><summary><h3>' . tpl($q) . '</h3>' . icon('plus') . '</summary><div class="qa-a"><p>' . tpl($ans) . '</p></div></details>';
        $fq = '<div class="fq"><h2>' . tpl($p['faq_h'] ?? 'Частые вопросы') . '</h2><div class="faq">' . $f . '</div>' . ($more !== '' ? '<p class="more">' . $more . '</p>' : '') . '</div>';
    }
    $cb = '';
    if ($form) {
        $cb = '<div class="cb"><div class="cb-h"><h2>Перезвоним и посчитаем</h2><p class="cb-p">Оставьте телефон: менеджер уточнит задачу и назовёт ориентир по цене. Замер бесплатный, цена фиксируется в договоре.</p></div>'
            . lead_form('end', 'Вызвать замерщика', false)
            . '<ul class="cb-l"><li><a class="cb-tel" href="tel:' . e(cfg('phone_raw')) . '">' . icon('phone') . e(cfg('phone')) . '</a></li>'
            . '<li><a href="' . e(wa_link()) . '" target="_blank" rel="noopener">' . icon('chat') . 'Написать в WhatsApp</a></li>'
            . '<li class="cb-ad">' . icon('pin') . '<span>г. ' . e(cfg('city')) . ', ' . e(cfg('address_short')) . '<br>' . e(cfg('hours')) . '</span></li></ul></div>';
    }
    if ($fq === '' && $cb === '') return '';
    return '<section class="sec end' . ($fq === '' || $cb === '' ? ' end-1' : '') . '"' . ($form ? ' id="zayavka"' : '') . '><div class="wrap end-g">' . $fq . $cb . '</div></section>';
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
        if (!in_sitemap($p)) continue;
        $mod = !empty($p['edited']) ? date('Y-m-d', (int)$p['edited']) : (string)($p['date'] ?? '');
        $x .= '  <url><loc>' . e(abs_url($p['path'])) . '</loc>' . ($mod !== '' ? '<lastmod>' . e($mod) . '</lastmod>' : '') . '</url>' . "\n";
    }
    return $x . '</urlset>' . "\n";
}

/** Попадает ли страница в sitemap.xml: без noindex, без чужого canonical и без отметки «не включать». */
function in_sitemap(array $p): bool
{
    if (!empty($p['noindex']) || !empty($p['file']) || !empty($p['nositemap'])) return false;
    $c = trim((string)($p['canonical'] ?? ''));
    return $c === '' || $c === $p['path'] || $c === abs_url($p['path']);
}

function render_robots(): string
{
    $own = trim((string)(store_read('seo')['robots'] ?? ''));          // свой текст из админки (SEO → robots.txt)
    return $own !== '' ? $own . "\n" : robots_default();
}

function robots_default(): string
{
    return "User-agent: *\nAllow: /\nDisallow: /api/\nDisallow: /data/\nDisallow: /admin/\nDisallow: /*?utm_\n\n"
         . "User-agent: Yandex\nAllow: /\nDisallow: /api/\nDisallow: /data/\nDisallow: /admin/\nClean-param: utm_source&utm_medium&utm_campaign&utm_content&utm_term&yclid&gclid&fbclid\n\n"
         . "Sitemap: " . abs_url('/sitemap.xml') . "\n";
}
