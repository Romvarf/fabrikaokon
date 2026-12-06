<?php
declare(strict_types=1);

/**
 * Ядро сайта «Фабрика окон»: загрузка страниц, адреса, иконки, рисунки окон.
 * Страницы описаны массивами в src/content/*.php и текстовыми файлами в src/pages/*.txt,
 * адреса и заголовки сверяются с семантикой (data/semantics.json), внешний вид — в src/render.php.
 */

require_once __DIR__ . '/store.php';

$FO = ['cfg' => [], 'pages' => [], 'mode' => 'web', 'cur' => '/', 'root' => dirname(__DIR__), 'moved' => [], 'base' => [], 'raw' => []];

function fo_boot(string $mode = 'web'): void
{
    global $FO;
    require_once __DIR__ . '/pagefile.php';
    $FO['cfg'] = fo_config();                  // config.php и поверх него настройки из админки
    $FO['mode'] = $mode;                       // web — обычный сайт, preview — относительные ссылки для предпросмотра

    // 1. Семантика: адреса, H1, ключи и приоритеты из файла ТЗ (data/semantics.json, см. tools/import_semantics.py)
    $sem = [];
    $sf = $FO['root'] . '/data/semantics.json';
    if (is_file($sf)) foreach (json_decode((string)file_get_contents($sf), true) ?: [] as $row) $sem[$row['path']] = $row;
    $FO['sem'] = $sem;

    // 2. Страницы: массивы PHP (src/content) и текстовые файлы (src/pages)
    $pages = [];
    $add = function (array $set, string $f) use (&$pages) {
        foreach ($set as $path => $p) {
            if (isset($pages[$path])) throw new RuntimeException("Страница $path описана дважды ($f)");
            $p['path'] = $path;
            $pages[$path] = $p;
        }
    };
    foreach (glob($FO['root'] . '/src/content/*.php') as $f) $add(require $f, $f);
    foreach (glob($FO['root'] . '/src/pages/*.txt') as $f) $add(pf_parse((string)file_get_contents($f), basename($f)), $f);

    // 2а. Правки из админки (см. src/store.php): изменённые поля, новые и переехавшие страницы.
    //     $FO['base'] — страницы как в репозитории, $FO['raw'] — они же с правками, до значений по умолчанию.
    $FO['base'] = $pages;
    $moved = [];
    $ovs = empty($GLOBALS['FO_NO_OV']) ? store_read('pages') : [];          // FO_NO_OV — аварийный режим index.php: сайт без правок страниц
    foreach ((array)($GLOBALS['FO_DRAFT'] ?? []) as $path => $ov) $ovs[$path] = $ov;      // черновик для предпросмотра из админки
    foreach ($ovs as $path => $ov) {
        $path = (string)$path;
        $base = $pages[$path] ?? null;
        if ($base === null && empty($ov['new'])) continue;                   // страницу убрали из исходников
        $p = $base ?? ['b' => [], 'path' => $path];
        foreach ((array)($ov['f'] ?? []) as $k => $v) { if ($v === null) unset($p[$k]); else $p[$k] = $v; }
        if (array_key_exists('h1', (array)($ov['f'] ?? []))) $p['h1_own'] = 1;
        $p['edited'] = (int)($ov['ts'] ?? 0);
        $to = (string)($ov['to'] ?? '');
        if ($to !== '' && $to !== $path && !isset($pages[$to])) {              // страница переехала на новый адрес
            unset($pages[$path]);
            $p['from'] = $path; $p['path'] = $to;
            $pages[$to] = $p; $moved[$path] = $to;
        } else $pages[$path] = $p;
    }
    $FO['moved'] = $moved;
    $FO['raw'] = $pages;

    // 3. Страницы с пометкой hold сняты с публикации и на сайт не попадают
    $FO['hold'] = array_keys(array_filter($pages, fn($p) => !empty($p['hold'])));
    $pages = array_filter($pages, fn($p) => empty($p['hold']));

    // 4. Значения по умолчанию: из семантики и из адреса
    $brand = (string)$FO['cfg']['brand'];
    $city = (string)$FO['cfg']['city'];
    $up = [   // родитель для «хлебных крошек», когда его нельзя вывести из адреса
        '/rehau/' => '/brendy/', '/salamander/' => '/brendy/', '/steklopakety/' => '/komplektuyushchie/', '/okonnaya-furnitura/' => '/komplektuyushchie/',
        '/moskitnye-setki/' => '/komplektuyushchie/', '/podokonniki/' => '/komplektuyushchie/', '/osteklenie-kottedzhey/' => '/osteklenie/',
        '/fasady/steklyannye-vkhodnye-gruppy/' => '/fasadnoe-osteklenie/', '/alyuminievye-vitrazhi/' => '/fasadnoe-osteklenie/',
    ];
    foreach ($pages as $path => &$p) {
        $row = $sem[$p['from'] ?? $path] ?? null;      // переехавшая страница сохраняет свою строку семантики
        if ($row) {
            $p['sem'] = $row['id'];
            $p['prio'] = $row['prio'];
            $p['key'] = $row['key'];
            if (empty($p['h1_own'])) $p['h1'] = $row['h1'];
            $p['kind'] ??= ['commercial' => 'service', 'article' => 'article', 'region' => 'city'][$row['type']] ?? 'info';
            if ($row['type'] === 'region') $p['parent'] ??= '/goroda/';
        }
        if (!isset($p['h1']) || trim((string)$p['h1']) === '') {
            $b = $FO['base'][$p['from'] ?? $path] ?? null;
            if ($b !== null && trim((string)($b['h1'] ?? '')) === '') throw new RuntimeException("У страницы $path нет заголовка h1");
            $p['h1'] = $b !== null ? $b['h1'] : 'Без названия';   // правка стёрла заголовок — берём исходный; новая страница из админки ещё не заполнена
        }
        $p['n'] ??= fo_auto_name($p['h1'], $city);
        $p['t'] ??= fo_auto_title($p['h1'], (string)($p['kind'] ?? ''), $brand);
        if (!isset($p['sum']) && !empty($p['lead'])) $p['sum'] = fo_auto_sum($p['lead']);
        if (!isset($p['d']) && !empty($p['lead'])) $p['d'] = strip_tags($p['lead']);
        if (!isset($p['art'])) $p['art'] = fo_default_art($path, $p);
        if (($p['kind'] ?? '') === 'service' && !empty($p['price'])) $p['kind'] = 'product';
    }
    unset($p);
    foreach ($pages as $path => &$p) {
        $orig = $p['from'] ?? $path;
        $want = $p['parent'] ?? ($sem[$orig]['parent'] ?? null) ?? ($up[$orig] ?? null);
        if ($want !== null) $want = $moved[$want] ?? $want;
        $p['parent'] = ($want !== null && $want !== $path && ($want === '/' || isset($pages[$want]))) ? $want : fo_guess_parent($path, $pages, $moved);
    }
    unset($p);
    $FO['pages'] = $pages;
}

/** Значения по умолчанию, когда поле страницы не заполнено. Ими же админка подсказывает, что получится «автоматически». */
function fo_auto_name(string $h1, string $city): string
{
    return (string)preg_replace('~\s+в\s+' . preg_quote($city, '~') . 'е?$~u', '', $h1);     // «Окна в Алматы» → «Окна»
}

function fo_auto_title(string $h1, string $kind, string $brand): string
{
    $tail = $kind === 'article' ? '' : ' — цены, заказ';
    return (mb_strlen($h1 . $tail . ' | ' . $brand) <= 68 ? $h1 . $tail : $h1) . ' | ' . $brand;
}

function fo_auto_sum(string $lead): string
{
    $x = strip_tags($lead);
    return preg_match('~^(.{20,150}?[.!?])(\s|$)~su', $x, $m) ? $m[1] : $x;
}

/** Рисунок в шапке страницы, если автор его не задал. */
function fo_default_art(string $path, array $p): ?string
{
    if (!empty($p['plain'])) return null;
    $map = [
        '/plastikovye-okna/' => 'win:w2', '/alyuminievye-okna/' => 'win:pano', '/alyuminievye-dveri/' => 'win:door', '/derevyannye-okna/' => 'win:w2',
        '/derevo-alyuminievye-okna/' => 'win:w2', '/alyumo-derevyannye-okna/' => 'win:pano', '/osteklenie/' => 'win:house', '/panoramnyye-okna/' => 'win:pano',
        '/nestandartnye-okna/' => 'win:arch', '/razdvizhnye-okna/' => 'win:slide', '/razdvizhnye-dveri/' => 'win:slide', '/bezramnoe-osteklenie/' => 'win:slide',
        '/rehau/' => 'win:tilt', '/salamander/' => 'win:tilt', '/brendy/' => 'win:tilt', '/ofisnye-peregorodki/' => 'win:loft', '/avtomaticheskie-dveri/' => 'win:door2',
        '/fasadnoe-osteklenie/' => 'win:facade', '/alyuminievye-vitrazhi/' => 'win:facade', '/fasady/' => 'win:facade', '/steklopakety/' => 'win:igu2',
        '/komplektuyushchie/' => 'win:sill', '/okonnaya-furnitura/' => 'win:tilt', '/moskitnye-setki/' => 'win:net', '/podokonniki/' => 'win:sill',
        '/uslugi/' => 'win:house', '/blog/' => 'win:igu2', '/goroda/' => 'win:house',
    ];
    foreach ($map as $pre => $art) if (str_starts_with($path, $pre)) return $art;
    return null;
}

/** Строка семантики для страницы (или null). */
function sem(string $path): ?array { global $FO; return $FO['sem'][$path] ?? null; }

function fo_guess_parent(string $path, array $pages, array $moved = []): ?string
{
    if ($path === '/') return null;
    $parts = explode('/', trim($path, '/'));
    while (array_pop($parts) !== null && $parts) {
        $up = '/' . implode('/', $parts) . '/';
        if (isset($pages[$up])) return $up;
        if (isset($moved[$up]) && $moved[$up] !== $path) return $moved[$up];
    }
    return '/';
}

function cfg(string $k, $def = '') { global $FO; return $FO['cfg'][$k] ?? $def; }
function term(string $k): string { global $FO; return (string)($FO['cfg']['terms'][$k] ?? ''); }
function price(string $k): int { global $FO; return (int)($FO['cfg']['prices'][$k] ?? 0); }
function money(int|float $v): string { return number_format((float)$v, 0, ',', "\u{00A0}") . "\u{00A0}₸"; }
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
/** Страница по адресу. Старый адрес переехавшей страницы тоже находит её: так живут ссылки в меню и текстах. */
function page(string $path): ?array { global $FO; return $FO['pages'][$path] ?? (isset($FO['moved'][$path]) ? ($FO['pages'][$FO['moved'][$path]] ?? null) : null); }
function pages(): array { global $FO; return $FO['pages']; }

function children(string $path): array
{
    return array_values(array_filter(pages(), fn($p) => ($p['parent'] ?? null) === $path && empty($p['hidden'])));
}

/** Цепочка «хлебных крошек» от главной до текущей страницы. */
function trail(string $path): array
{
    $out = [];
    $seen = [];
    while ($path !== null && ($p = page($path)) && !isset($seen[$path])) {
        $seen[$path] = 1;
        array_unshift($out, $p);
        $path = $p['parent'] ?? null;
    }
    return $out;
}

/** Адрес страницы или файла с учётом режима сборки. */
function u(string $path): string
{
    global $FO;
    if ($path === '' || $path[0] !== '/') return $path;          // внешние ссылки, tel:, mailto:
    if ($FO['mode'] !== 'preview') return $path;
    [$p, $hash] = array_pad(explode('#', $path, 2), 2, null);
    $t = ltrim($p, '/');
    if ($t === '' || str_ends_with($t, '/')) $t .= 'index.html';
    return $t . ($hash !== null ? '#' . $hash : '');
}

function asset(string $rel): string
{
    global $FO;
    $file = $FO['root'] . '/assets/' . $rel;
    $v = ($FO['mode'] === 'preview' || !is_file($file)) ? '' : '?v=' . substr(md5((string)filemtime($file)), 0, 8);
    return u('/assets/' . $rel) . $v;
}

function abs_url(string $path): string { return rtrim((string)cfg('base_url'), '/') . $path; }

/** График по дням из hours_schema: семь значений «08:00-18:00» с понедельника через запятую, пусто — выходной. */
function work_week(): string
{
    $days = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
    $w = array_fill(0, 7, '');
    foreach ((array)cfg('hours_schema', []) as $row) {
        if (!preg_match('/^(\S+)\s+(\d{1,2}:\d{2})-(\d{1,2}:\d{2})$/', trim((string)$row), $m)) continue;
        foreach (explode(',', $m[1]) as $part) {
            $r = explode('-', $part);
            $a = array_search($r[0], $days, true);
            $b = array_search($r[1] ?? $r[0], $days, true);
            if ($a === false || $b === false) continue;
            for ($i = $a; $i <= $b; $i++) $w[$i] = $m[2] . '-' . $m[3];
        }
    }
    return implode(',', $w);
}

/** Подстановки в текстах: {phone}, {city}, {warranty}, {p:pvc} (цена) и т. п. */
function tpl(string $s): string
{
    return preg_replace_callback('/\{([a-z_]+)(?::([a-z0-9_\-]+))?\}/', function ($m) {
        $k = $m[1];
        $a = $m[2] ?? '';
        if ($k === 'p') return money(price($a));
        if ($k === 't') return e(term($a));
        if ($k === 'tel') return '<a href="tel:' . e(cfg('phone_raw')) . '">' . e(cfg('phone')) . '</a>';
        if ($k === 'legal') return e(cfg('brand_legal') ?: 'компания «' . cfg('brand') . '»');
        $v = cfg($k, null);
        return is_string($v) ? e($v) : $m[0];
    }, $s);
}

// ───────────────────────── Иконки (контурные, 24×24) ─────────────────────────

function icon_set(): array
{
    static $I = [
        'phone' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
        'wa' => '<path d="M3.5 20.5 5 16a8.5 8.5 0 1 1 3.2 3.1z"/><path d="M9 8.5c0 3 2.5 5.500 5.500 6.500l1.300-1.500-2-1-0.800.800a4 4 0 0 1-2-2l.8-.8-1-2z"/>',
        'pin' => '<path d="M12 21s7-6.2 7-11.500a7 7 0 1 0-14 0C5 14.800 12 21 12 21z"/><circle cx="12" cy="9.500" r="2.500"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.500 7 8.500 6 8.500-6"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'check' => '<path d="m5 12.500 4.500 4.500L19 7.500"/>',
        'chev' => '<path d="m6 9 6 6 6-6"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'ruler' => '<path d="M3 16.500 16.500 3 21 7.500 7.500 21z"/><path d="m7 12.500 2 2M10 9.500l2 2M13 6.500l2 2"/>',
        'truck' => '<path d="M3 6h11v10H3zM14 9h4l3 3.500V16h-7z"/><circle cx="7" cy="17.500" r="1.800"/><circle cx="17.500" cy="17.500" r="1.800"/>',
        'shield' => '<path d="M12 3 5 6v5.500c0 4.300 2.900 7.700 7 9.500 4.100-1.800 7-5.200 7-9.500V6z"/><path d="m9 12 2.200 2.200L15.200 10"/>',
        'wallet' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M16 14.500h2"/>',
        'factory' => '<path d="M3 20V10l6 3.500V10l6 3.500V5h6v15z"/><path d="M7 17h2M12 17h2M17 17h1"/>',
        'wrench' => '<path d="M14.500 6a4 4 0 0 0 4.800 5.300L21 13l-8 8-3-3 1.700-1.700"/><path d="M14.500 6 12 3.500 8.500 7l2.500 2.500L3.500 17a2.100 2.100 0 0 0 3 3l7.500-7.500"/>',
        'home' => '<path d="M4 11.500 12 4l8 7.500V20h-5.500v-5h-5v5H4z"/>',
        'building' => '<rect x="5" y="3" width="14" height="18"/><path d="M9 7h2M13 7h2M9 11h2M13 11h2M9 15h2M13 15h2M10.500 21v-3h3v3"/>',
        'window' => '<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M12 3v18M4 12h16"/>',
        'door' => '<path d="M6 21V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v17M3 21h18"/><circle cx="14.500" cy="12.500" r=".8"/>',
        'layers' => '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>',
        'thermo' => '<path d="M10 14V5a2 2 0 1 1 4 0v9a4 4 0 1 1-4 0z"/><path d="M12 9v6.500"/>',
        'sound' => '<path d="M4 10v4h3l5 4V6l-5 4z"/><path d="M16 9a4 4 0 0 1 0 6M18.500 6.500a8 8 0 0 1 0 11"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2.500M12 19.500V22M2 12h2.500M19.500 12H22M4.900 4.900l1.800 1.800M17.300 17.300l1.800 1.800M4.900 19.100l1.800-1.800M17.300 6.700l1.800-1.800"/>',
        'leaf' => '<path d="M5 19c0-9 5-14 15-14 0 10-5 15-14 15"/><path d="M5 19c2-5 5-8 10-10"/>',
        'calc' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8.500 7.500h7M8.500 12h1M12 12h1M15.500 12h0M8.500 16h1M12 16h1M15.500 16h0"/>',
        'star' => '<path d="m12 3.500 2.600 5.300 5.900.9-4.300 4.100 1 5.800L12 16.900l-5.200 2.700 1-5.800L3.500 9.700l5.900-.9z"/>',
        'users' => '<circle cx="9" cy="8.500" r="3.500"/><path d="M2.500 20a6.500 6.500 0 0 1 13 0M16 5.300a3.500 3.500 0 0 1 0 6.400M18 14.200a6.500 6.500 0 0 1 3.500 5.800"/>',
        'doc' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>',
        'spark' => '<path d="M12 3v5M12 16v5M3 12h5M16 12h5M6 6l3 3M15 15l3 3M6 18l3-3M15 9l3-3"/>',
        'lock' => '<rect x="5" y="10.500" width="14" height="10" rx="2"/><path d="M8 10.500V8a4 4 0 0 1 8 0v2.500"/>',
        'drop' => '<path d="M12 3.500s6 6.300 6 10.500a6 6 0 0 1-12 0c0-4.200 6-10.500 6-10.500z"/>',
        'grid' => '<rect x="4" y="4" width="16" height="16" rx="1"/><path d="M4 9.500h16M4 15h16M9.500 4v16M15 4v16"/>',
        'chat' => '<path d="M4 5h16v11H9l-5 4z"/>',
    ];
    return $I;
}

function icon(string $name, string $class = ''): string
{
    $I = icon_set();
    $d = $I[$name] ?? $I['check'];
    return '<svg class="ic' . ($class ? ' ' . $class : '') . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.700" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

// ───────────────────────── Рисунки окон (собственная графика) ─────────────────────────

/** Одна створка: fix — глухая, l/r — поворотная (петли слева/справа), t — откидная, lt/rt — поворотно-откидная, sl/sr — сдвижная. */
function svg_sash(float $x, float $y, float $w, float $h, string $m = 'fix', float $in = 7): string
{
    $gx = $x + $in; $gy = $y + $in; $gw = $w - 2 * $in; $gh = $h - 2 * $in;
    $s = sprintf('<rect class="wf" x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="2"/><rect class="wg" x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="1"/>', $x, $y, $w, $h, $gx, $gy, $gw, $gh);
    $s .= sprintf('<path class="ws" d="M%.1f %.1f l%.1f -%.1f"/>', $gx + $gw * .18, $gy + $gh * .34, $gw * .2, $gh * .2);
    $l = $gx; $r = $gx + $gw; $t = $gy; $b = $gy + $gh; $cx = $gx + $gw / 2; $cy = $gy + $gh / 2;
    $o = '';
    if (str_contains($m, 'l') && $m !== 'sl') { $o .= sprintf('M%.1f %.1f L%.1f %.1f L%.1f %.1f', $r, $t, $l, $cy, $r, $b); }
    if (str_contains($m, 'r') && $m !== 'sr') { $o .= sprintf('M%.1f %.1f L%.1f %.1f L%.1f %.1f', $l, $t, $r, $cy, $l, $b); }
    if (str_contains($m, 't')) { $o .= sprintf('M%.1f %.1f L%.1f %.1f L%.1f %.1f', $l, $b, $cx, $t, $r, $b); }
    if ($o) $s .= '<path class="wo" d="' . $o . '"/>';
    if ($m === 'sl' || $m === 'sr') {
        $d = $m === 'sl' ? -1 : 1;
        $s .= sprintf('<path class="wa" d="M%.1f %.1f h%.1f m%.1f -6 l%.1f 6 l%.1f 6"/>', $cx - $d * 16, $cy, $d * 32, $d * -7, $d * 7, $d * -7);
    }
    // ручка со стороны, противоположной петлям
    if ($m === 'l' || $m === 'lt') $s .= sprintf('<rect class="wh" x="%.1f" y="%.1f" width="4" height="18" rx="2"/>', $x + $w - $in + 1.5, $cy - 9);
    if ($m === 'r' || $m === 'rt') $s .= sprintf('<rect class="wh" x="%.1f" y="%.1f" width="4" height="18" rx="2"/>', $x + $in - 5.5, $cy - 9);
    if ($m === 't') $s .= sprintf('<rect class="wh" x="%.1f" y="%.1f" width="18" height="4" rx="2"/>', $cx - 9, $y + $in - 5.5);
    return $s;
}

function win_svg(string $kind, string $label = ''): string
{
    $W = 320; $H = 240; $b = '';
    $row = function (float $x, float $y, float $w, float $h, array $modes) {
        $n = count($modes); $sw = $w / $n; $s = sprintf('<rect class="wb" x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="3"/>', $x - 5, $y - 5, $w + 10, $h + 10);
        foreach ($modes as $i => $m) $s .= svg_sash($x + $i * $sw + 1.5, $y, $sw - 3, $h, $m);
        return $s;
    };
    switch ($kind) {
        case 'w1': $b = $row(105, 40, 110, 160, ['lt']); break;
        case 'w2': $b = $row(70, 45, 180, 150, ['fix', 'rt']); break;
        case 'w3': $b = $row(35, 50, 250, 140, ['lt', 'fix', 'rt']); break;
        case 'fix': $b = $row(60, 40, 200, 160, ['fix']); break;
        case 'tilt': $b = $row(95, 60, 130, 120, ['t']); break;
        case 'bb': $b = $row(55, 25, 80, 195, ['lt']) . $row(150, 25, 115, 120, ['fix', 'rt']) . '<path class="wl" d="M145 155h125v65H145"/>'; break;
        case 'pano': $b = $row(25, 25, 270, 195, ['fix', 'sl', 'fix']); break;
        case 'slide': $b = $row(40, 30, 240, 185, ['sr', 'sl']); break;
        case 'fold':
            $b = '<rect class="wb" x="27" y="27" width="266" height="191" rx="3"/>';
            foreach ([[35, 0], [92, 1], [149, 0], [206, 1]] as [$x, $f]) {
                $b .= sprintf('<path class="wf" d="M%d %d l50 %d v%d l-50 %d z"/><path class="wg" d="M%d %d l38 %d v%d l-38 %d z"/>', $x, $f ? 40 : 32, $f ? -8 : 8, $f ? 186 : 170, $f ? -8 : 8, $x + 6, $f ? 46 : 40, $f ? -6 : 6, $f ? 172 : 160, $f ? -6 : 6);
            }
            $b .= '<path class="wa" d="M262 125h26m-7 -6l7 6l-7 6"/>';
            break;
        case 'door':
            $b = $row(110, 20, 100, 200, ['fix']) . '<rect class="wh" x="188" y="95" width="5" height="50" rx="2.5"/><path class="wl" d="M70 220h180"/>';
            break;
        case 'door2':
            $b = $row(70, 20, 180, 200, ['fix', 'fix']) . '<rect class="wh" x="150" y="95" width="5" height="50" rx="2.5"/><rect class="wh" x="165" y="95" width="5" height="50" rx="2.5"/><path class="wl" d="M40 220h240"/>';
            break;
        case 'arch':
            $b = '<path class="wb" d="M85 215V110a75 75 0 0 1 150 0v105z"/><path class="wf" d="M92 208V110a68 68 0 0 1 136 0v98z"/><path class="wg" d="M101 199V111a59 59 0 0 1 118 0v88z"/><path class="wl" d="M160 52v147M101 120h118"/><path class="ws" d="M118 105l18 -20"/>';
            break;
        case 'round':
            $b = '<circle class="wb" cx="160" cy="120" r="92"/><circle class="wf" cx="160" cy="120" r="85"/><circle class="wg" cx="160" cy="120" r="74"/><path class="wl" d="M160 46v148M86 120h148"/><path class="ws" d="M118 100l20 -20"/>';
            break;
        case 'facade':
            $b = '<rect class="wb" x="25" y="20" width="270" height="200" rx="3"/>';
            for ($r = 0; $r < 3; $r++) for ($c = 0; $c < 5; $c++) $b .= sprintf('<rect class="wg" x="%d" y="%d" width="46" height="58" rx="1"/>', 33 + $c * 51.5, 28 + $r * 63);
            $b .= '<rect class="wy" x="136" y="154" width="46" height="58" rx="1"/><path class="ws" d="M45 60l14 -14M96 124l14 -14M200 60l14 -14"/>';
            break;
        case 'loft':
            $b = '<rect class="wk" x="30" y="20" width="260" height="200" rx="2"/>';
            for ($c = 0; $c < 4; $c++) for ($r = 0; $r < 3; $r++) $b .= sprintf('<rect class="wg" x="%d" y="%d" width="56" height="%d"/>', 37 + $c * 63, 27 + $r * 64, $r < 2 ? 58 : 58);
            $b .= '<rect class="wy" x="233" y="118" width="5" height="34" rx="2.5"/><path class="ws" d="M48 62l16 -16M176 126l16 -16"/>';
            break;
        case 'balcony':
            $b = $row(35, 25, 250, 115, ['fix', 'sr', 'sl', 'fix']) . '<rect class="wb" x="30" y="148" width="260" height="72" rx="3"/><path class="wl" d="M45 166h230M45 184h230M45 202h230"/>';
            break;
        case 'igu1':
        case 'igu2':
        case 'igu3':
            $n = $kind === 'igu1' ? 2 : 3;
            $b = '<rect class="wb" x="60" y="30" width="200" height="180" rx="3" opacity=".35"/>';
            $gap = $n === 2 ? 70 : 46; $x0 = 160 - (($n - 1) * $gap) / 2;
            for ($i = 0; $i < $n; $i++) $b .= sprintf('<rect class="wg" x="%.1f" y="42" width="12" height="156" rx="2" style="stroke:var(--w-line);stroke-width:2"/>', $x0 + $i * $gap - 6);
            for ($i = 0; $i < $n - 1; $i++) $b .= sprintf('<rect class="wf" x="%.1f" y="184" width="%.1f" height="14" rx="2"/><rect class="wf" x="%.1f" y="42" width="%.1f" height="14" rx="2"/>', $x0 + $i * $gap + 6, $gap - 12, $x0 + $i * $gap + 6, $gap - 12);
            if ($kind === 'igu3') $b .= sprintf('<rect class="wy" x="%.1f" y="56" width="3" height="128"/>', $x0 + $gap - 9) . '<path class="wa" d="M36 90h40m-7 -6l7 6l-7 6M284 150h-34m7 -6l-7 6l7 6"/>';
            break;
        case 'house':
            $b = '<path class="wb" d="M40 215V105L160 30l120 75v110z"/><path class="wl" d="M22 116 160 28l138 88"/>'
               . svg_sash(62, 125, 60, 62, 'fix', 5) . svg_sash(198, 125, 60, 62, 'fix', 5) . svg_sash(138, 70, 44, 40, 'fix', 5)
               . '<rect class="wf" x="140" y="140" width="40" height="75" rx="2"/><rect class="wy" x="170" y="176" width="4" height="12" rx="2"/>';
            break;
        case 'shower':
            $b = '<path class="wl" d="M40 215h240M60 215V30h110"/><rect class="wg" x="64" y="34" width="104" height="178" rx="1" style="stroke:var(--w-line);stroke-width:2"/><rect class="wg" x="172" y="34" width="72" height="178" rx="1" style="stroke:var(--w-line);stroke-width:2"/><rect class="wy" x="178" y="105" width="5" height="40" rx="2.5"/><path class="ws" d="M80 80l22 -22M190 70l14 -14"/>';
            break;
        case 'sill':
            $b = $row(70, 25, 180, 130, ['fix', 'rt']) . '<rect class="wy" x="45" y="164" width="230" height="12" rx="3"/><path class="wl" d="M55 176v38M265 176v38M55 214h210"/>';
            break;
        case 'net':
            $b = '<rect class="wb" x="85" y="25" width="150" height="190" rx="3"/><rect class="wf" x="92" y="32" width="136" height="176" rx="2"/><g class="wn">';
            for ($i = 0; $i < 9; $i++) $b .= sprintf('<path d="M%d 40v160"/>', 106 + $i * 13.5);
            for ($i = 0; $i < 11; $i++) $b .= sprintf('<path d="M100 %dh120"/>', 48 + $i * 14.4);
            $b .= '</g>';
            break;
        default:
            $b = $row(70, 45, 180, 150, ['fix', 'rt']);
    }
    $title = $label !== '' ? '<title>' . e($label) . '</title>' : '';
    return '<svg class="win" viewBox="0 0 ' . $W . ' ' . $H . '" role="img"' . ($label === '' ? ' aria-hidden="true"' : '') . '>' . $title . $b . '</svg>';
}

// ───────────────────────── Фото ─────────────────────────

function photo(string $name, string $alt, string $sizes = '(min-width: 900px) 560px, 100vw', bool $lazy = true, string $class = ''): string
{
    global $FO;
    static $dim = [];
    $big = "img/photo/$name-1200.webp"; $small = "img/photo/$name-640.webp";
    // фото из репозитория лежат в assets/img/photo, загруженные через админку — в media/
    $up = !is_file($FO['root'] . '/assets/' . $big) && is_file($FO['root'] . '/media/' . $name . '-1200.webp');
    $url = $up ? fn(string $size) => u('/media/' . $name . '-' . $size . '.webp') . '?v=' . substr(md5((string)@filemtime($FO['root'] . '/media/' . $name . '-1200.webp')), 0, 8)
               : fn(string $size) => asset("img/photo/$name-$size.webp");
    if (!isset($dim[$name])) {
        $i = @getimagesize($up ? $FO['root'] . '/media/' . $name . '-1200.webp' : $FO['root'] . '/assets/' . $big);
        $dim[$name] = $i ? [$i[0], $i[1]] : [1200, 800];
    }
    [$w, $h] = $dim[$name];
    $srcset = $FO['mode'] === 'preview' ? '' : ' srcset="' . e($url('640')) . ' 640w, ' . e($url('1200')) . ' ' . $w . 'w" sizes="' . e($sizes) . '"';
    return '<img' . ($class ? ' class="' . e($class) . '"' : '') . ' src="' . e($url($FO['mode'] === 'preview' ? '640' : '1200')) . '"' . $srcset
        . ' width="' . $w . '" height="' . $h . '" alt="' . e($alt) . '"' . ($lazy ? ' loading="lazy" decoding="async"' : ' fetchpriority="high"') . '>';
}

/** Рисунок страницы по строке вида "win:w2" или "photo:cottage". */
function art(?string $spec, string $alt, bool $lazy = true): string
{
    if (!$spec) return '';
    [$type, $name] = array_pad(explode(':', $spec, 2), 2, '');
    if ($type === 'photo') return '<div class="art art-photo">' . photo($name, $alt, '(min-width: 900px) 560px, 100vw', $lazy) . '</div>';
    return '<div class="art art-win">' . win_svg($name, $alt) . '</div>';
}

function wa_link(string $text = ''): string
{
    $t = $text !== '' ? $text : (string)cfg('whatsapp_text');
    return 'https://wa.me/' . cfg('whatsapp') . '?text=' . rawurlencode($t);
}
