<?php
declare(strict_types=1);

/**
 * Админка: список страниц и редактор страницы.
 *
 * Правка страницы хранится как набор изменённых полей (pages.json в хранилище): {адрес: {f: поля, ts, new, to}}.
 * Поля, которые не трогали, продолжают браться из репозитория, поэтому новые тексты из выкладок не теряются.
 * Форма редактора строится скриптом assets/admin/admin.js из данных, которые готовит adm_page_data().
 */

/** Поля страницы, которые можно менять из админки. */
const ADM_PLAIN = ['t', 'd', 'h1', 'n', 'price', 'kind', 'parent', 'date', 'area', 'chip', 'faq_h', 'canonical', 'og_t', 'og_d', 'og_img', 'about_h'];
const ADM_FLAGS = ['plain', 'noindex', 'nofollow', 'nositemap', 'hidden', 'hold'];
const ADM_INLINE = ['sum', 'lead', 'facts', 'faq', 'trust', 'catalog', 'promo', 'adv', 'steps', 'works', 'systems', 'service'];
const ADM_HOME = ['trust', 'catalog', 'promo', 'adv', 'steps', 'works', 'systems', 'service', 'about_h', 'about'];
const ADM_BLOCKS = ['p', 'cards', 'specs', 'steps', 'table', 'split', 'gallery', 'links', 'kids', 'prices', 'cta', 'posts', 'calc', 'contacts', 'sitemap', 'html'];

// ───────────────────────── Преобразования текста ─────────────────────────

/** HTML короткого поля → запись для редактирования: [слова](/adres/) и **жирный**. Если туда-обратно не сходится, остаётся HTML. */
function adm_unline(string $h): string
{
    if (!str_contains($h, '<')) return $h;
    $md = (string)preg_replace('~<a href="((?:/|https?://)[^"\s)]*)">([^<\]\[]+)</a>~u', '[$2]($1)', $h);
    $md = (string)preg_replace('~<strong>((?:(?!</?strong>).)+?)</strong>~u', '**$1**', $md);
    return pf_inline($md) === $h ? $md : $h;
}

function adm_deep(mixed $v, callable $fn): mixed
{
    if (is_string($v)) return $fn($v);
    if (is_array($v)) return array_map(fn($x) => adm_deep($x, $fn), $v);
    return $v;
}

/** Блоки страницы: короткие поля преобразуются функцией $fn, текст с вёрсткой (абзацы) — функцией $rich. */
function adm_blocks_conv(array $blocks, callable $fn, ?callable $rich = null): array
{
    $out = [];
    foreach ($blocks as $b) {
        if (!is_array($b) || !isset($b[0]) || !is_string($b[0])) continue;
        $b = array_values($b);
        $type = $b[0];
        foreach ($b as $i => $v) {
            if ($i === 0 || $type === 'html') continue;
            if ($i === 2 && in_array($type, ['p', 'split'], true)) { if ($rich && is_string($v)) $b[$i] = $rich($v); continue; }
            if ($i === 3 && $type === 'split') continue;                                     // рисунок: photo:имя или win:вид
            $b[$i] = adm_deep($v, $fn);
        }
        $out[] = $b;
    }
    return $out;
}

/** Строка из формы: без управляющих символов, с обычными переводами строк. */
function adm_clean(mixed $v, bool $multiline = false): string
{
    $s = is_scalar($v) ? (string)$v : '';
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = (string)preg_replace($multiline ? '/[\x00-\x09\x0B-\x1F\x7F]+/u' : '/[\x00-\x1F\x7F]+/u', ' ', $s);
    return trim($s);
}

/** Текст из визуального редактора: остаются абзацы, подзаголовки, списки, ссылки, жирный и курсив. */
function adm_rich(string $h): string
{
    $h = str_replace(["\r\n", "\r"], "\n", $h);
    $h = (string)preg_replace('~<(script|style|iframe|object|embed|form)\b.*?</\1\s*>~is', '', $h);
    $h = (string)preg_replace(['~<div\b[^>]*>~i', '~</div\s*>~i', '~<b\b[^>]*>~i', '~</b\s*>~i', '~<i\b[^>]*>~i', '~</i\s*>~i', '~<h[12]\b[^>]*>~i', '~</h[12]\s*>~i'],
        ['<p>', '</p>', '<strong>', '</strong>', '<em>', '</em>', '<h3>', '</h3>'], $h);
    $h = strip_tags($h, '<p><h3><h4><ul><ol><li><a><strong><em><br><blockquote>');
    $h = (string)preg_replace_callback('~<([a-z0-9]+)\b([^>]*)>~i', function ($m) {
        $tag = strtolower($m[1]);
        if ($tag !== 'a') return '<' . $tag . '>';
        if (!preg_match('~\bhref\s*=\s*"([^"]*)"|\bhref\s*=\s*\'([^\']*)\'~i', $m[2], $x)) return '<a>';
        $href = trim(html_entity_decode($x[1] !== '' ? $x[1] : ($x[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (!preg_match('~^(/|#|https?://|mailto:|tel:|\{[a-z_]+\}$)~i', $href)) return '<a>';      // {map_url} — подстановка из настроек
        // ссылки на свой сайт приводятся к виду от корня, внешние открываются в новой вкладке
        $own = rtrim((string)cfg('base_url'), '/');
        if ($own !== '' && str_starts_with($href, $own . '/')) $href = substr($href, strlen($own));
        return '<a href="' . e($href) . '"' . (preg_match('~^(https?://|\{)~i', $href) ? ' target="_blank" rel="noopener"' : '') . '>';
    }, $h);
    $h = (string)preg_replace(['~<a>(.*?)</a>~s', '~<p>(?:\s|&nbsp;|\x{00A0}|<br>)*</p>~u', '~<(strong|em)>\s*</\1>~'], ['$1', '', ''], $h);
    return trim($h);
}

/** Приведение к виду для сравнения: null и пустые хвосты массивов не считаются отличием. */
function adm_canon(mixed $v): mixed
{
    if ($v === null || $v === false) return '';
    if ($v === true) return '1';
    if (is_int($v) || is_float($v)) return (string)$v;
    if (!is_array($v)) return $v;
    $v = array_map('adm_canon', $v);
    if (array_is_list($v)) { while ($v && end($v) === '') array_pop($v); }
    return $v === [] ? '' : $v;
}

function adm_same(mixed $a, mixed $b): bool
{
    return json_encode(adm_canon($a)) === json_encode(adm_canon($b));
}

// ───────────────────────── Данные страницы ─────────────────────────

/** Заголовок H1 страницы, каким он был бы без правок: из семантики или из исходника. */
function adm_base_h1(string $orig): string
{
    global $FO;
    $base = $FO['base'][$orig] ?? [];
    $row = $FO['sem'][$orig] ?? null;
    return (string)($row && empty($base['h1_own']) ? $row['h1'] : ($base['h1'] ?? ''));
}

/** Поля страницы в виде для редактора. */
function adm_fields_out(array $raw): array
{
    $f = [];
    foreach (ADM_PLAIN as $k) $f[$k] = (string)($raw[$k] ?? '');
    foreach (ADM_FLAGS as $k) $f[$k] = !empty($raw[$k]);
    foreach (ADM_INLINE as $k) if (isset($raw[$k]) || in_array($k, ['sum', 'lead', 'facts', 'faq'], true)) $f[$k] = adm_deep($raw[$k] ?? (in_array($k, ['sum', 'lead'], true) ? '' : []), 'adm_unline');
    $f['art'] = array_key_exists('art', $raw) ? (string)$raw['art'] : null;       // null — подобрать автоматически, '' — без рисунка
    $f['rel'] = array_values((array)($raw['rel'] ?? []));
    $f['b'] = adm_blocks_conv((array)($raw['b'] ?? []), 'adm_unline');
    if (isset($raw['about'])) $f['about'] = (string)$raw['about'];
    return $f;
}

/** Поля из редактора → вид, в котором они хранятся и выводятся на сайте. Лишние ключи отбрасываются. */
function adm_fields_in(array $in): array
{
    $f = [];
    foreach (ADM_PLAIN as $k) if (array_key_exists($k, $in)) $f[$k] = adm_clean($in[$k]);
    foreach (ADM_FLAGS as $k) if (array_key_exists($k, $in)) $f[$k] = !empty($in[$k]);
    $inline = fn(string $s) => pf_inline(adm_clean($s, true));
    foreach (ADM_INLINE as $k) if (array_key_exists($k, $in)) $f[$k] = adm_deep($in[$k], $inline);
    foreach (['facts', 'faq'] as $k) {
        if (!isset($f[$k])) continue;
        $rows = [];
        foreach ((array)$f[$k] as $r) { $r = array_values((array)$r) + ['', '']; if (trim((string)$r[0]) !== '' || trim((string)$r[1]) !== '') $rows[] = [(string)$r[0], (string)$r[1]]; }
        $f[$k] = $rows;
    }
    if (array_key_exists('art', $in)) $f['art'] = $in['art'] === null ? null : adm_clean($in['art']);
    if (array_key_exists('rel', $in)) {
        $rel = [];
        foreach ((array)$in['rel'] as $r) { $r = adm_clean($r); if ($r !== '') $rel[] = fo_norm_path($r); }
        $f['rel'] = array_values(array_unique($rel));
    }
    if (array_key_exists('b', $in)) {
        $blocks = array_values(array_filter((array)$in['b'], fn($b) => is_array($b) && in_array($b[0] ?? '', ADM_BLOCKS, true)));
        $f['b'] = adm_blocks_conv($blocks, $inline, 'adm_rich');
        foreach ($f['b'] as &$b) {                      // пустые строки таблиц и карточек не нужны
            if (in_array($b[0], ['cards', 'specs', 'steps', 'gallery'], true)) $b[2] = array_values(array_filter((array)($b[2] ?? []), fn($r) => trim(implode('', array_map('strval', (array)$r))) !== ''));
            if ($b[0] === 'table') $b[3] = array_values(array_filter((array)($b[3] ?? []), fn($r) => trim(implode('', array_map('strval', (array)$r))) !== ''));
            if ($b[0] === 'links') $b[2] = array_values(array_filter(array_map(fn($x) => trim((string)$x) === '' ? '' : fo_norm_path((string)$x), (array)($b[2] ?? []))));
        }
        unset($b);
    }
    if (array_key_exists('about', $in)) $f['about'] = adm_rich((string)$in['about']);
    return $f;
}

/** Сравнить поля из редактора с исходной страницей и вернуть только отличия (null — поле убрано). */
function adm_fields_diff(array $f, array $base, string $orig): array
{
    $ov = [];
    foreach ($f as $k => $v) {
        if ($k === 'art') {
            if ($v === null) { if (array_key_exists('art', $base)) $ov['art'] = null; }
            elseif (!array_key_exists('art', $base) || (string)$base['art'] !== $v) $ov['art'] = $v;
            continue;
        }
        $b = $k === 'h1' ? adm_base_h1($orig) : ($base[$k] ?? null);
        if (adm_same($v, $b)) continue;
        $ov[$k] = adm_canon($v) === '' ? null : $v;
    }
    return $ov;
}

/** Раздел сайта, к которому относится страница (для фильтра в списке). */
/**
 * Дерево сайта: главная, разделы первого уровня, вложенные страницы.
 * Возвращает order (адреса в порядке обхода, первая — главная), par, kids, depth и total (сколько страниц вложено).
 * Снятые с публикации страницы остаются на своём месте. Разделы идут в том порядке, в каком стоят в меню сайта.
 */
function adm_tree(): array
{
    global $FO;
    static $t = null;
    if ($t !== null) return $t;
    $pages = $FO['pages'];
    $par = [];
    foreach ($FO['raw'] as $path => $p) {
        $path = (string)$path;
        if ($path === '/') continue;
        if (isset($pages[$path])) $up = $pages[$path]['parent'] ?? null;
        else { $want = $p['parent'] ?? null; $up = (is_string($want) && isset($pages[$want])) ? $want : fo_guess_parent($path, $pages, $FO['moved']); }
        $par[$path] = (is_string($up) && $up !== $path && isset($FO['raw'][$up])) ? $up : '/';
    }
    $kids = [];
    foreach ($par as $path => $up) $kids[$up][] = $path;
    // первый уровень: сначала разделы из меню сайта в его порядке, потом остальные разделы, потом одиночные и служебные страницы
    $rank = [];
    foreach ((array)cfg('menu', []) as $m) {
        if (!is_array($m)) continue;
        $hrefs = [(string)($m[1] ?? '')];
        foreach ((array)($m[2] ?? []) as $sub) if (is_array($sub)) $hrefs[] = (string)($sub[1] ?? '');
        foreach ($hrefs as $href) $rank[$href] ??= count($rank);
    }
    $top = $kids['/'] ?? [];
    $pos = array_flip($top);
    $grp = fn(string $a): int => isset($rank[$a]) ? 0 : (!empty($pages[$a]['file']) ? 3 : (isset($kids[$a]) ? 1 : 2));
    usort($top, fn($a, $b) => [$grp($a), $rank[$a] ?? $pos[$a]] <=> [$grp($b), $rank[$b] ?? $pos[$b]]);
    if ($top) $kids['/'] = $top;
    $order = ['/']; $depth = ['/' => 0]; $total = []; $seen = ['/' => 1];
    $walk = function (string $path, int $d) use (&$walk, &$order, &$depth, &$total, &$seen, &$kids): int {
        $n = 0;
        foreach ($kids[$path] ?? [] as $k) {
            if (isset($seen[$k])) continue;
            $seen[$k] = 1; $order[] = $k; $depth[$k] = $d + 1;
            $n += 1 + $walk($k, $d + 1);
        }
        return $total[$path] = $n;
    };
    $walk('/', 0);
    foreach ($par as $path => $up) {                    // страницы, у которых родители замкнулись в кольцо, показываем на первом уровне
        if (isset($seen[$path])) continue;
        $par[$path] = '/'; $kids['/'][] = $path;
        $seen[$path] = 1; $order[] = $path; $depth[$path] = 1;
        $total['/'] += 1 + $walk($path, 1);
    }
    return $t = compact('order', 'par', 'kids', 'depth', 'total');
}

/** Цепочка родителей страницы от главной: [[адрес, название], …], сама страница в неё не входит. */
function adm_chain(string $path): array
{
    global $FO;
    $t = adm_tree();
    $out = [];
    for ($up = $t['par'][$path] ?? null, $i = 0; $up !== null && $i < 12; $up = $t['par'][$up] ?? null, $i++) {
        $p = $FO['pages'][$up] ?? $FO['raw'][$up] ?? [];
        array_unshift($out, [$up, $up === '/' ? 'Главная' : (string)($p['n'] ?? $p['h1'] ?? $up)]);
    }
    return $out;
}

/** Раздел первого уровня, в котором лежит страница (его адрес), для главной — пустая строка. */
function adm_top(string $path): string
{
    $c = adm_chain($path);
    return $path === '/' ? '' : ($c[1][0] ?? $path);
}

/** Списки для полей выбора в редакторе: значки, рисунки, фото, страницы, цены, подстановки. */
function adm_lists(): array
{
    global $FO;
    $icons = [];
    foreach (array_keys(icon_set()) as $k) $icons[$k] = icon($k);
    $wins = [];
    foreach (['w1' => 'Одностворчатое', 'w2' => 'Двухстворчатое', 'w3' => 'Трёхстворчатое', 'fix' => 'Глухое', 'tilt' => 'Откидное', 'bb' => 'Балконный блок', 'pano' => 'Панорамное', 'slide' => 'Раздвижное',
        'fold' => 'Гармошка', 'door' => 'Дверь', 'door2' => 'Двойная дверь', 'arch' => 'Арка', 'round' => 'Круглое', 'facade' => 'Фасад', 'loft' => 'LOFT-перегородка', 'balcony' => 'Балкон',
        'igu1' => 'Стеклопакет, 2 стекла', 'igu2' => 'Стеклопакет, 3 стекла', 'igu3' => 'Стеклопакет с покрытием', 'house' => 'Дом', 'shower' => 'Душевая', 'sill' => 'Подоконник', 'net' => 'Сетка'] as $k => $name) $wins[$k] = [$name, win_svg($k)];
    $photos = [];
    foreach (glob($FO['root'] . '/assets/img/photo/*-640.webp') ?: [] as $f) { $n = substr(basename($f), 0, -9); $photos[] = ['n' => $n, 'u' => '/assets/img/photo/' . $n . '-640.webp', 'own' => false]; }
    foreach (media_list() as $n) $photos[] = ['n' => $n, 'u' => '/media/' . $n . '-640.webp', 'own' => true];
    $pages = [];
    foreach ($FO['pages'] as $path => $p) if (empty($p['file'])) $pages[] = [$path, (string)$p['n']];
    $tpl = [];
    foreach ((array)cfg('prices', []) as $k => $v) $tpl['{p:' . $k . '}'] = money((int)$v);
    foreach ((array)cfg('terms', []) as $k => $v) $tpl['{t:' . $k . '}'] = (string)$v;
    foreach (['phone', 'city', 'city_in', 'address', 'address_short', 'hours', 'hours_short', 'brand', 'email', 'region'] as $k) $tpl['{' . $k . '}'] = (string)cfg($k);
    $prices = [];
    foreach ((array)cfg('prices', []) as $k => $v) $prices[$k] = (adm_price_labels()[$k] ?? $k) . ' — ' . money((int)$v);
    return ['icons' => $icons, 'wins' => $wins, 'photos' => $photos, 'pages' => $pages, 'tpl' => $tpl, 'prices' => $prices,
        'kinds' => ['service' => 'Услуга', 'product' => 'Товар с ценой', 'article' => 'Статья', 'city' => 'Город', 'info' => 'Информационная'],
        'base' => rtrim((string)cfg('base_url'), '/'), 'brand' => (string)cfg('brand')];
}

/** Всё, что нужно редактору одной страницы. */
function adm_page_data(string $path): ?array
{
    global $FO;
    $raw = $FO['raw'][$path] ?? null;
    if ($raw === null) return null;
    $orig = (string)($raw['from'] ?? $path);
    $ov = store_read('pages')[$orig] ?? null;
    $eff = $FO['pages'][$path] ?? null;                     // null — страница снята с публикации
    $h1 = (string)($eff['h1'] ?? (($FO['sem'][$orig] ?? null) && empty($raw['h1_own']) ? $FO['sem'][$orig]['h1'] : ($raw['h1'] ?? '')));
    $kind = (string)($eff['kind'] ?? $raw['kind'] ?? 'info');
    $f = adm_fields_out($raw);
    $f['h1'] = $h1;
    $sem = $FO['sem'][$orig] ?? null;
    $hist = [];
    foreach (adm_hist($orig) as $i => $hrow) $hist[] = ['i' => $i, 'ts' => adm_date((int)$hrow['ts']), 'keys' => array_keys((array)($hrow['f'] ?? []))];
    return [
        'path' => $path, 'orig' => $orig, 'isHome' => $path === '/', 'is404' => !empty($raw['file']),
        'isNew' => !isset($FO['base'][$orig]), 'held' => !empty($raw['hold']),
        'edited' => array_keys((array)($ov['f'] ?? [])), 'ts' => $ov ? adm_date((int)($ov['ts'] ?? 0)) : '',
        'f' => $f,
        'auto' => [
            'n' => fo_auto_name($h1, (string)cfg('city')), 't' => fo_auto_title($h1, $kind, (string)cfg('brand')),
            'd' => strip_tags((string)($raw['lead'] ?? '')), 'sum' => fo_auto_sum((string)($raw['lead'] ?? '')),
            'art' => (string)(fo_default_art($path, $raw) ?? ''), 'parent' => (string)($eff['parent'] ?? adm_tree()['par'][$path] ?? '/'),
            'kind' => $kind,
        ],
        'sem' => $sem ? ['key' => $sem['key'] ?? '', 'keys' => array_slice((array)($sem['keys'] ?? []), 0, 12), 'prio' => $sem['prio'] ?? '', 'h1' => $sem['h1'] ?? ''] : null,
        'hist' => $hist,
    ];
}

// ───────────────────────── Запись правок и история ─────────────────────────

function adm_hist_file(string $orig): string
{
    $d = store_dir(true) . '/hist';
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return $d . '/' . sha1($orig) . '.json';
}

function adm_hist(string $orig): array
{
    $f = adm_hist_file($orig);
    $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : [];
    return is_array($j) ? $j : [];
}

/** Записать правку страницы; прежнее состояние уходит в историю (15 последних). $ov === null — правка удаляется. */
function adm_ov_put(string $orig, ?array $ov, string $what): bool
{
    $all = store_read('pages');
    $prev = $all[$orig] ?? null;
    $h = adm_hist($orig);
    array_unshift($h, ['ts' => time(), 'f' => $prev['f'] ?? [], 'to' => $prev['to'] ?? '']);
    @file_put_contents(adm_hist_file($orig), json_encode(array_slice($h, 0, 15), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    if ($ov === null) unset($all[$orig]); else $all[$orig] = $ov;
    if (!store_write('pages', $all)) return false;
    cache_clear();
    adm_log($what, (string)($ov['to'] ?? $orig));
    return true;
}

/** Собрать запись правки из полей редактора. */
function adm_ov_make(string $orig, array $fields, ?array $prev): ?array
{
    global $FO;
    $base = $FO['base'][$orig] ?? null;
    $diff = adm_fields_diff($fields, $base ?? [], $orig);
    if ($base === null) $diff = array_filter($diff, fn($v) => $v !== null);          // у новой страницы нечего «убирать»
    $ov = ['f' => $diff, 'ts' => time()];
    if ($base === null) $ov['new'] = 1;
    if (!empty($prev['to'])) $ov['to'] = $prev['to'];
    if (!$diff && $base !== null && empty($ov['to'])) return null;                    // всё как в исходнике — правка не нужна
    return $ov;
}

// ───────────────────────── Действия ─────────────────────────

function adm_a_page_save(): never
{
    global $FO;
    $in = adm_body();
    fo_boot('web');
    $path = (string)($in['path'] ?? '');
    $raw = $FO['raw'][$path] ?? null;
    if ($raw === null) adm_json(['ok' => false, 'error' => 'Страница не найдена. Возможно, её удалили в другой вкладке.'], 404);
    $orig = (string)($raw['from'] ?? $path);
    $fields = adm_fields_in((array)($in['f'] ?? []));
    if (isset($fields['h1']) && $fields['h1'] === '') adm_json(['ok' => false, 'error' => 'Заголовок H1 не может быть пустым.'], 422);
    if ($path !== '/') foreach (ADM_HOME as $k) unset($fields[$k]);
    if (($fields['parent'] ?? '') !== '' ) { $fields['parent'] = fo_norm_path($fields['parent']); if ($fields['parent'] === $path) $fields['parent'] = ''; }
    $prev = store_read('pages')[$orig] ?? null;
    // поля, которых нет в запросе (частичное сохранение из таблицы SEO), остаются как были
    $keep = array_diff_key((array)($prev['f'] ?? []), $fields);
    $ov = adm_ov_make($orig, $fields, $prev);
    if ($keep) { $ov ??= ['f' => [], 'ts' => time()] + (isset($FO['base'][$orig]) ? [] : ['new' => 1]) + (!empty($prev['to']) ? ['to' => $prev['to']] : []); $ov['f'] += $keep; }
    if (isset($fields['og_img'])) adm_og_make($fields['og_img']);
    try { adm_try_render($orig, $ov); }
    catch (Throwable $e) { adm_json(['ok' => false, 'error' => 'Не получилось собрать страницу с этими правками: ' . $e->getMessage()], 422); }
    if (!adm_ov_put($orig, $ov, 'Изменена страница')) adm_json(['ok' => false, 'error' => 'Не удалось записать правку: папка данных недоступна.'], 500);
    $eff = $FO['pages'][$path] ?? [];                // страница уже с новой правкой: adm_try_render собрал сайт заново
    adm_json(['ok' => true, 'edited' => array_keys((array)($ov['f'] ?? [])), 'url' => $path, 'held' => !isset($FO['pages'][$path]),
        't' => (string)($eff['t'] ?? ''), 'd' => (string)($eff['d'] ?? ''), 'h1' => (string)($eff['h1'] ?? '')]);
}

/** Проверка перед записью: страница с правкой должна собираться без ошибок. */
function adm_try_render(string $orig, ?array $ov): string
{
    global $FO;
    $all = store_read('pages');
    $GLOBALS['FO_DRAFT'] = [$orig => $ov ?? ['f' => [], 'ts' => 0]];
    if ($ov === null) { $GLOBALS['FO_DRAFT'] = []; $GLOBALS['FO_MEMO']['pages'] = array_diff_key($all, [$orig => 1]); }
    $GLOBALS['FO_NO_COUNTERS'] = true;          // предпросмотр правок не должен попадать в статистику Метрики
    try {
        fo_boot('web');
        $path = $FO['moved'][$orig] ?? $orig;
        return isset($FO['pages'][$path]) ? render_page($path) : '';
    } finally {
        $GLOBALS['FO_NO_COUNTERS'] = false;
        $GLOBALS['FO_DRAFT'] = [];
        $GLOBALS['FO_MEMO']['pages'] = $all;
    }
}

/** Предпросмотр: страница с несохранёнными правками, в новой вкладке. На сайте при этом ничего не меняется. */
function adm_a_page_preview(): never
{
    global $FO;
    $in = json_decode((string)($_POST['json'] ?? ''), true) ?: [];
    fo_boot('web');
    $path = (string)($in['path'] ?? '');
    $raw = $FO['raw'][$path] ?? null;
    if ($raw === null) { http_response_code(404); adm_plain('Нет страницы', '<h1>Страница не найдена</h1>'); }
    $orig = (string)($raw['from'] ?? $path);
    $fields = adm_fields_in((array)($in['f'] ?? []));
    $fields['hold'] = false;
    if ($path !== '/') foreach (ADM_HOME as $k) unset($fields[$k]);
    $prev = store_read('pages')[$orig] ?? null;
    try { $html = adm_try_render($orig, adm_ov_make($orig, $fields, $prev) ?? ['f' => [], 'ts' => 0]); }
    catch (Throwable $e) { http_response_code(422); adm_plain('Ошибка', '<h1>Страница не собирается</h1><p>' . e($e->getMessage()) . '</p>'); }
    header_remove('Content-Security-Policy');
    echo str_replace('<body class="', '<body data-preview class="', $html);
    exit;
}

function adm_a_page_reset(): never
{
    global $FO;
    fo_boot('web');
    $path = (string)($_POST['path'] ?? '');
    $orig = (string)($FO['raw'][$path]['from'] ?? $path);
    $all = store_read('pages');
    if (!isset($all[$orig]) || !isset($FO['base'][$orig])) { adm_flash('У этой страницы нет правок.', 'err'); adm_redirect(adm_url('page', ['path' => $path])); }
    $to = (string)($all[$orig]['to'] ?? '');
    adm_ov_put($orig, $to !== '' ? ['f' => [], 'ts' => time(), 'to' => $to] : null, 'Возвращена исходная версия');
    adm_flash('Страница возвращена к исходной версии. Прежние правки остались в истории.');
    adm_redirect(adm_url('page', ['path' => $path]));
}

/** Вернуть состояние из истории. */
function adm_a_page_revert(): never
{
    global $FO;
    fo_boot('web');
    $path = (string)($_POST['path'] ?? '');
    $orig = (string)($FO['raw'][$path]['from'] ?? $path);
    $h = adm_hist($orig)[(int)($_POST['i'] ?? -1)] ?? null;
    if ($h === null || !isset($FO['raw'][$path])) { adm_flash('Такой записи в истории нет.', 'err'); adm_redirect(adm_url('page', ['path' => $path])); }
    $prev = store_read('pages')[$orig] ?? null;
    $ov = ['f' => (array)$h['f'], 'ts' => time()] + (isset($FO['base'][$orig]) ? [] : ['new' => 1]) + (!empty($prev['to']) ? ['to' => $prev['to']] : []);
    if (!$ov['f'] && isset($FO['base'][$orig]) && empty($ov['to'])) $ov = null;
    try { adm_try_render($orig, $ov); } catch (Throwable $e) { adm_flash('Эта версия больше не собирается: ' . e($e->getMessage()), 'err'); adm_redirect(adm_url('page', ['path' => $path])); }
    adm_ov_put($orig, $ov, 'Возвращена версия из истории');
    adm_flash('Версия из истории возвращена.');
    adm_redirect(adm_url('page', ['path' => $path]));
}

/** Проверка адреса новой страницы. Возвращает текст ошибки или пустую строку. */
function adm_path_error(string $path): string
{
    global $FO;
    if (!preg_match('~^/([a-z0-9]+(?:-[a-z0-9]+)*/)+$~', $path)) return 'Адрес пишется латиницей: строчные буквы, цифры и дефисы, в начале и в конце косая черта. Например: /uslugi/remont-okon/';
    if (strlen($path) > 150) return 'Адрес слишком длинный.';
    if (preg_match('~^/(admin|api|assets|media|src|data|store|tools)/~', $path)) return 'Этот адрес занят служебной папкой сайта.';
    if (isset($FO['raw'][$path]) || isset($FO['base'][$path])) return 'Страница с таким адресом уже есть.';
    return '';
}

function adm_a_page_create(): never
{
    global $FO;
    fo_boot('web');
    $path = fo_norm_path(mb_strtolower(adm_clean($_POST['path'] ?? '')));
    $h1 = adm_clean($_POST['h1'] ?? '');
    $err = $h1 === '' ? 'Укажите заголовок страницы.' : adm_path_error($path);
    if ($err === '' && isset(store_read('pages')[$path])) $err = 'Этот адрес уже занят страницей, которая переехала. Сначала верните её адрес.';
    if ($err !== '') { adm_flash(e($err), 'err'); adm_redirect(adm_url('page', ['new' => 1, 'path' => $path, 'h1' => $h1])); }
    $kind = in_array($_POST['kind'] ?? '', ['service', 'article', 'city', 'info'], true) ? (string)$_POST['kind'] : 'service';
    $f = ['h1' => $h1, 'kind' => $kind, 'hold' => true, 'lead' => '', 'b' => [['p', '', '']]];
    if ($kind === 'article') { $f['date'] = gmdate('Y-m-d', time() + 5 * 3600); $f['parent'] = '/blog/'; }
    if ($kind === 'city') $f['parent'] = '/goroda/';
    adm_ov_put($path, ['f' => $f, 'ts' => time(), 'new' => 1], 'Создана страница');
    adm_flash('Страница создана как черновик: на сайте её пока не видно. Заполните её и нажмите «Опубликовать».');
    adm_redirect(adm_url('page', ['path' => $path]));
}

/** Удалить страницу, созданную в админке. Страницы из репозитория не удаляются, а снимаются с публикации. */
function adm_a_page_delete(): never
{
    global $FO;
    fo_boot('web');
    $path = (string)($_POST['path'] ?? '');
    $orig = (string)($FO['raw'][$path]['from'] ?? $path);
    if (!isset($FO['raw'][$path]) || isset($FO['base'][$orig])) { adm_flash('Удалить можно только страницу, созданную в админке. Остальные снимаются с публикации.', 'err'); adm_redirect(adm_url('page', ['path' => $path])); }
    adm_ov_put($orig, null, 'Удалена страница');
    adm_flash('Страница удалена. Если на неё вели ссылки из поиска, поставьте переадресацию в разделе SEO.');
    adm_redirect(adm_url('pages'));
}

/** Снять с публикации или вернуть на сайт. */
function adm_a_page_publish(): never
{
    global $FO;
    fo_boot('web');
    $path = (string)($_POST['path'] ?? '');
    $raw = $FO['raw'][$path] ?? null;
    if ($raw === null || $path === '/' || !empty($raw['file'])) { adm_flash('Эту страницу нельзя снять с публикации.', 'err'); adm_redirect(adm_url('pages')); }
    $orig = (string)($raw['from'] ?? $path);
    $on = !empty($_POST['on']);
    $prev = store_read('pages')[$orig] ?? ['f' => []];
    $f = (array)($prev['f'] ?? []);
    $baseHold = !empty($FO['base'][$orig]['hold']);
    if ($on === !$baseHold) unset($f['hold']); else $f['hold'] = $on ? null : true;
    $ov = ['f' => $f, 'ts' => time()] + (isset($FO['base'][$orig]) ? [] : ['new' => 1]) + (!empty($prev['to']) ? ['to' => $prev['to']] : []);
    if (!$f && isset($FO['base'][$orig]) && empty($ov['to'])) $ov = null;
    adm_ov_put($orig, $ov, $on ? 'Страница опубликована' : 'Страница снята с публикации');
    adm_flash($on ? 'Страница опубликована.' : 'Страница снята с публикации: посетители увидят «Страница не найдена». Ссылки на неё с других страниц стали обычным текстом.');
    adm_redirect(adm_url('page', ['path' => $path]));
}

/** Сменить адрес страницы. Старый адрес по желанию получает переадресацию 301. */
function adm_a_page_move(): never
{
    global $FO;
    fo_boot('web');
    $path = (string)($_POST['path'] ?? '');
    $raw = $FO['raw'][$path] ?? null;
    $to = fo_norm_path(mb_strtolower(adm_clean($_POST['to'] ?? '')));
    $back = adm_url('page', ['path' => $path]);
    if ($raw === null || $path === '/' || !empty($raw['file'])) { adm_flash('У этой страницы адрес не меняется.', 'err'); adm_redirect($back); }
    $orig = (string)($raw['from'] ?? $path);
    $all = store_read('pages');
    $prev = $all[$orig] ?? ['f' => []];
    if ($to === $path) adm_redirect($back);
    if ($to !== $orig && ($err = adm_path_error($to)) !== '') { adm_flash(e($err), 'err'); adm_redirect($back); }
    $isNew = !isset($FO['base'][$orig]);
    if ($isNew) {                                   // страница из админки просто получает новый ключ
        unset($all[$orig]);
        $all[$to] = ['f' => (array)($prev['f'] ?? []), 'ts' => time(), 'new' => 1];
        store_write('pages', $all);
        @rename(adm_hist_file($orig), adm_hist_file($to));
        cache_clear();
        adm_log('Изменён адрес страницы', $to);
    } else {
        $ov = ['f' => (array)($prev['f'] ?? []), 'ts' => time()];
        if ($to !== $orig) $ov['to'] = $to;
        if (!$ov['f'] && empty($ov['to'])) $ov = null;
        adm_ov_put($orig, $ov, 'Изменён адрес страницы');
    }
    // переадресации: со старого адреса на новый; прежние, которые вели на старый адрес, переводятся на новый
    $red = array_values(array_filter(fo_redirects(), fn($r) => $r['from'] !== $to));
    foreach ($red as &$r) if ($r['to'] === $path) $r['to'] = $to;
    unset($r);
    if (!empty($_POST['redirect']) && empty($raw['hold'])) $red[] = ['from' => $path, 'to' => $to, 'code' => 301, 'ts' => time(), 'auto' => 1];
    store_write('redirects', $red);
    adm_flash('Адрес изменён: <b>' . e($to) . '</b>.' . (!empty($_POST['redirect']) ? ' Со старого адреса стоит переадресация 301.' : ''));
    adm_redirect(adm_url('page', ['path' => $to]));
}

// ───────────────────────── Страницы админки ─────────────────────────

function adm_p_pages(): never
{
    global $FO;
    $ovs = store_read('pages');
    $t = adm_tree();
    $rows = []; $secs = [];
    foreach ($t['order'] as $path) {
        $p = $FO['raw'][$path];
        $orig = (string)($p['from'] ?? $path);
        $eff = $FO['pages'][$path] ?? null;
        $fl = '';
        if (isset($ovs[$orig])) $fl .= isset($FO['base'][$orig]) ? 'e' : 'n';
        if (!$eff) $fl .= 'h';
        if (!empty($p['noindex'])) $fl .= 'x';
        if (!empty($p['file'])) $fl .= 's';
        $name = $path === '/' ? 'Главная страница' : (string)($eff['n'] ?? $p['n'] ?? $p['h1'] ?? $path);
        $top = adm_top($path);
        // [адрес, название, H1, раздел первого уровня, пометки, приоритет, родитель, уровень, вложенных страниц]
        $rows[] = [$path, $name, (string)($eff['h1'] ?? $p['h1'] ?? ''), $top, $fl, (string)($eff['prio'] ?? ''), (string)($t['par'][$path] ?? ''), (int)$t['depth'][$path], (int)($t['total'][$path] ?? 0)];
        if ($top === $path && !empty($t['kids'][$path])) $secs[$path] = [$name, (int)$t['total'][$path]];
    }
    $opts = '<option value="">Весь сайт</option>';
    foreach ($secs as $path => [$name, $n]) $opts .= '<option value="' . e($path) . '">' . e($name) . ' (' . $n . ')</option>';
    $f = (string)($_GET['f'] ?? '');
    $sec = (string)($_GET['s'] ?? '');
    $body = adm_head('Страницы', 'Сверху главная, под ней разделы, в разделах вложенные страницы. Нажмите на раздел, чтобы раскрыть его, на страницу, чтобы изменить. Карандаш открывает страницу самого раздела.',
            '<a class="btn btn-a" href="' . e(adm_url('page', ['new' => 1])) . '">' . adm_icon('plus') . '<span>Новая страница</span></a>')
        . '<div class="card flt"><label class="srch">' . adm_icon('search') . '<input type="search" id="pg-q" placeholder="Название, заголовок или адрес" autocomplete="off" aria-label="Поиск страницы"></label>'
        . '<select id="pg-s" aria-label="Раздел" data-v="' . e($sec) . '">' . $opts . '</select>'
        . '<select id="pg-f" aria-label="Состояние"><option value="">Все</option><option value="e"' . ($f === 'edited' ? ' selected' : '') . '>Изменённые в админке</option><option value="n">Созданные в админке</option><option value="h">Сняты с публикации</option><option value="x">Закрыты от поиска</option></select></div>'
        . '<div class="card"><div class="tr-h"><p class="cnt" id="pg-n"></p><button class="btn btn-o btn-s" type="button" id="pg-x" hidden></button></div>'
        . '<div class="tree" id="pg-l" data-at="' . e((string)($_GET['at'] ?? '')) . '"></div><button class="btn btn-o btn-w" type="button" id="pg-m" hidden>Показать ещё</button></div>'
        . adm_data('pages-data', ['rows' => $rows]);
    adm_layout('Страницы', $body, 'pages');
}

function adm_p_page(): never
{
    global $FO;
    if (!empty($_GET['new'])) adm_p_page_new();
    $path = (string)($_GET['path'] ?? '');
    if (isset($FO['moved'][$path])) adm_redirect(adm_url('page', ['path' => $FO['moved'][$path]]));
    $d = adm_page_data($path);
    if ($d === null) { http_response_code(404); adm_flash('Страницы ' . e($path) . ' нет.', 'err'); adm_redirect(adm_url('pages')); }
    $d['lists'] = adm_lists();
    $name = $path === '/' ? 'Главная страница' : (string)(($FO['pages'][$path] ?? $FO['raw'][$path])['n'] ?? $d['f']['h1']);

    $state = '';
    if ($d['held']) $state .= '<span class="tag tag-w">Снята с публикации</span>';
    if ($d['isNew']) $state .= '<span class="tag">Создана в админке</span>';
    elseif ($d['edited']) $state .= '<span class="tag tag-a">Изменена ' . e($d['ts']) . '</span>';
    $post = fn(string $a, array $fields, string $btn, string $confirm = '') => '<form method="post" action="' . e(adm_act($a)) . '"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . adm_csrf_field()
        . implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">', array_keys($fields), $fields)) . $btn . '</form>';
    $side = '';
    if ($path !== '/' && !$d['is404']) {
        $side .= $d['held']
            ? $post('page.publish', ['path' => $path, 'on' => 1], adm_btn('Опубликовать', 'btn-a btn-w', 'check'))
            : $post('page.publish', ['path' => $path, 'on' => ''], adm_btn('Снять с публикации', 'btn-o btn-w', 'x'), 'Снять страницу с публикации? Посетители увидят «Страница не найдена», пока вы её не вернёте.');
    }
    if (!$d['isNew'] && $d['edited']) $side .= $post('page.reset', ['path' => $path], adm_btn('Вернуть исходную версию', 'btn-o btn-w', 'undo'), 'Убрать все правки этой страницы и вернуть текст из исходной версии? Правки останутся в истории.');
    if ($d['isNew']) $side .= $post('page.delete', ['path' => $path], adm_btn('Удалить страницу', 'btn-o btn-w btn-d', 'trash'), 'Удалить страницу безвозвратно?');
    $hist = '';
    foreach ($d['hist'] as $hrow) $hist .= '<li><span>' . e($hrow['ts']) . '<small>' . ($hrow['keys'] ? 'изменённых полей: ' . count($hrow['keys']) : 'без правок, как в исходной версии') . '</small></span>'
        . $post('page.revert', ['path' => $path, 'i' => $hrow['i']], adm_btn('Вернуть', 'btn-o btn-s', 'undo'), 'Вернуть страницу к состоянию на ' . $hrow['ts'] . '?') . '</li>';
    $move = ($path !== '/' && !$d['is404'])
        ? '<form method="post" action="' . e(adm_act('page.move')) . '" class="fs" data-confirm="Сменить адрес страницы? Ссылки на сайте обновятся сами.">' . adm_csrf_field() . '<input type="hidden" name="path" value="' . e($path) . '">'
            . adm_field('Новый адрес', adm_input('to', $path, ['required' => true, 'spellcheck' => 'false', 'autocapitalize' => 'none', 'class' => 'mono']), 'Латиница, цифры и дефисы, косая черта в начале и в конце.')
            . '<label class="chk"><input type="checkbox" name="redirect" value="1" checked><span>Поставить переадресацию 301 со старого адреса</span></label>'
            . adm_btn('Сменить адрес', 'btn-o', 'turn') . '</form>'
        : '';

    // место страницы в структуре: цепочка родителей в шапке, родитель и вложенные страницы на вкладке «Адрес и история»
    $tree = adm_tree();
    $chain = adm_chain($path);
    $crumb = '<a href="' . e(adm_url('pages')) . '">Страницы</a>';
    foreach ($chain as [$cp, $cn]) $crumb .= '<i aria-hidden="true">›</i><a href="' . e(adm_url('page', ['path' => $cp])) . '">' . e($cn) . '</a>';
    $kidRows = '';
    $kidList = $tree['kids'][$path] ?? [];
    foreach ($kidList as $kp) {
        $kpg = $FO['pages'][$kp] ?? $FO['raw'][$kp];
        $kidRows .= '<a class="row row-s" href="' . e(adm_url('page', ['path' => $kp])) . '"><span class="row-t"><b>' . e((string)($kpg['n'] ?? $kpg['h1'] ?? $kp)) . '</b><small class="mono">' . e($kp) . '</small></span>' . adm_icon('arrow', 'row-a') . '</a>';
    }
    $top = adm_top($path);
    $where = $path === '/' ? 'Это главная страница, вершина структуры. Под ней ' . adm_plural(count($kidList), 'раздел', 'раздела', 'разделов') . ' первого уровня, всего на сайте ' . adm_plural((int)$tree['total']['/'] + 1, 'страница', 'страницы', 'страниц') . '.'
        : implode(' › ', array_map(fn($c) => e($c[1]), $chain)) . ' › <b>' . e($name) . '</b>';
    $struct = '<section class="card"><h2>Место в структуре сайта</h2><p class="sub">' . $where . '</p>'
        . ($path !== '/' ? '<p class="sub">Уровень вложенности: ' . (int)$tree['depth'][$path] . '. Родительская страница меняется на вкладке «Параметры», в блоке «Место на сайте».</p>' : '')
        // длинный список вложенных страниц свёрнут, чтобы адрес и история не уезжали далеко вниз
        . ($kidRows !== '' ? '<details class="fold"' . (count($kidList) <= 6 ? ' open' : '') . '><summary><span>' . ($path === '/' ? 'Разделы первого уровня' : 'Вложенные страницы') . ' · ' . count($kidList) . '</span></summary><div class="rows">' . $kidRows . '</div></details>' : ($path !== '/' ? '<p class="sub">Вложенных страниц нет.</p>' : ''))
        . '<p class="mt"><a class="btn btn-o btn-s" href="' . e(adm_url('pages', ($top !== '' && !empty($tree['kids'][$top]) ? ['s' => $top] : []) + ['at' => $path])) . '">' . adm_icon('list') . '<span>Показать в структуре сайта</span></a></p></section>';

    $body = '<div class="hd"><div><p class="crumb">' . $crumb . '</p><h1>' . e($name) . '</h1>'
        . '<p class="sub"><a class="mono" href="' . e($path) . '" target="_blank" rel="noopener">' . e($path) . '</a> ' . $state . '</p></div></div>'
        . '<nav class="tabs-h" id="ed-tabs" role="tablist"><button class="tab is-cur" type="button" data-tab="content" role="tab">Содержание</button><button class="tab" type="button" data-tab="seo" role="tab">SEO</button><button class="tab" type="button" data-tab="opts" role="tab">Параметры</button><button class="tab" type="button" data-tab="more" role="tab">Адрес и история</button></nav>'
        . '<div id="ed" class="ed"><p class="load">Загружаю редактор…</p></div>'
        . '<div id="ed-more" class="ed" hidden>'
        . $struct
        . ($move !== '' ? '<section class="card"><h2>Адрес страницы</h2><p class="sub">Сейчас: <b class="mono">' . e($path) . '</b>' . ($d['orig'] !== $path ? ' (раньше: ' . e($d['orig']) . ')' : '') . '</p>' . $move . '</section>' : '')
        . ($side !== '' ? '<section class="card"><h2>Публикация</h2><div class="stack">' . $side . '</div></section>' : '')
        . '<section class="card"><h2>История правок</h2>' . ($hist !== '' ? '<ul class="log log-b">' . $hist . '</ul>' : '<p class="sub">Правок пока не было.</p>') . '</section></div>'
        . '<form id="pv" method="post" action="' . e(adm_act('page.preview')) . '" target="_blank" hidden>' . adm_csrf_field() . '<input type="hidden" name="json"></form>'
        . adm_data('page-data', $d);
    $bar = '<button class="btn btn-o" type="button" id="ed-pv">' . adm_icon('eye') . '<span>Предпросмотр</span></button><button class="btn btn-a" type="button" id="ed-save">' . adm_icon('check') . '<span>Сохранить</span></button>';
    adm_layout($name, $body, 'pages', ['back' => adm_url('pages'), 'view' => $path, 'bar' => $bar, 'top' => $name]);
}

function adm_p_page_new(): never
{
    $path = (string)($_GET['path'] ?? '');
    $body = '<div class="hd"><div><p class="crumb"><a href="' . e(adm_url('pages')) . '">Страницы</a></p><h1>Новая страница</h1><p class="sub">Страница создаётся как черновик. На сайте она появится, когда вы нажмёте «Опубликовать».</p></div></div>'
        . '<section class="card"><form method="post" action="' . e(adm_act('page.create')) . '" class="fs">' . adm_csrf_field()
        . adm_field('Заголовок страницы (H1)', adm_input('h1', (string)($_GET['h1'] ?? ''), ['required' => true, 'maxlength' => 150, 'id' => 'np-h1']), 'Например: Ремонт пластиковых окон в Алматы')
        . adm_field('Адрес', adm_input('path', $path, ['required' => true, 'spellcheck' => 'false', 'autocapitalize' => 'none', 'class' => 'mono', 'id' => 'np-path', 'placeholder' => '/uslugi/remont-okon/']), 'Латиницей, через дефис. Раздел задаётся первой частью адреса: /uslugi/…, /blog/…, /goroda/…')
        . adm_field('Тип страницы', '<select name="kind"><option value="service">Услуга или товар</option><option value="article">Статья в «Полезное»</option><option value="city">Город</option><option value="info">Информационная</option></select>')
        . adm_btn('Создать черновик', 'btn-a', 'plus') . '</form></section>';
    adm_layout('Новая страница', $body, 'pages', ['back' => adm_url('pages')]);
}
