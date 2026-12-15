<?php
declare(strict_types=1);

/** Админка: каркас страницы, меню, значки и мелкие помощники для форм. */

function adm_url(string $p = 'home', array $q = []): string
{
    return '/admin/?' . http_build_query(['p' => $p] + $q);
}

function adm_act(string $a, array $q = []): string
{
    return '/admin/?' . http_build_query(['a' => $a] + $q);
}

/** Значки админки в том же стиле, что и на сайте; если своего нет, берётся значок сайта. */
function adm_icon(string $name, string $class = ''): string
{
    static $I = [
        'search' => '<circle cx="11" cy="11" r="6.500"/><path d="m20 20-4.200-4.200"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.500 6.500 4 4"/>',
        'trash' => '<path d="M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13"/>',
        'eye' => '<path d="M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12z"/><circle cx="12" cy="12" r="2.800"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.500v3M12 18.500v3M2.500 12h3M18.500 12h3M5.300 5.300l2.100 2.100M16.600 16.600l2.100 2.100M5.300 18.700l2.100-2.100M16.600 7.400l2.100-2.100"/>',
        'chart' => '<path d="M4 20V4M4 20h16"/><path d="m7 15 4-5 3 3 5-7"/>',
        'image' => '<rect x="3.500" y="4.500" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.700"/><path d="m4 17 5-4.500 4 3.500 3-2.500 4.500 3.500"/>',
        'inbox' => '<path d="M4 13 6.500 5h11L20 13v6H4z"/><path d="M4 13h5l1 2.500h4l1-2.500h5"/>',
        'out' => '<path d="M10 4H5v16h5M14 8l4 4-4 4M18 12H9"/>',
        'up' => '<path d="m6 14 6-6 6 6"/>',
        'down' => '<path d="m6 10 6 6 6-6"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.700 0l3-3a4 4 0 0 0-5.700-5.700l-1 1"/><path d="M14 10a4 4 0 0 0-5.700 0l-3 3a4 4 0 0 0 5.700 5.700l1-1"/>',
        'turn' => '<path d="M4 7h11a5 5 0 0 1 0 10H8"/><path d="m11 14-3 3 3 3"/>',
        'undo' => '<path d="M5 9h9a5 5 0 0 1 0 10H9"/><path d="M8 5 4.500 9 8 13"/>',
        'load' => '<path d="M12 4v11M7.500 10.500 12 15l4.500-4.500M5 20h14"/>',
        'more' => '<circle cx="5" cy="12" r="1.600"/><circle cx="12" cy="12" r="1.600"/><circle cx="19" cy="12" r="1.600"/>',
        'pages' => '<path d="M7 3h8l4 4v12a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M15 3v4h4M9 12h6M9 16h4"/>',
        'dash' => '<rect x="4" y="4" width="7" height="8" rx="1.500"/><rect x="13" y="4" width="7" height="5" rx="1.500"/><rect x="13" y="11" width="7" height="9" rx="1.500"/><rect x="4" y="14" width="7" height="6" rx="1.500"/>',
        'warn' => '<path d="M12 4 2.500 20h19z"/><path d="M12 10v4.500M12 17.300v.2"/>',
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 8.500-8.500M16 7l2.500 2.500M19 4l1.500 1.500"/>',
        'bold' => '<path d="M7 5h6a3.500 3.500 0 0 1 0 7H7zM7 12h7a3.500 3.500 0 0 1 0 7H7z"/>',
        'list' => '<path d="M9 7h11M9 12h11M9 17h11"/><circle cx="4.500" cy="7" r="1"/><circle cx="4.500" cy="12" r="1"/><circle cx="4.500" cy="17" r="1"/>',
        'head' => '<path d="M5 5v14M13 5v14M5 12h8M17 10h3l-2 3a2.500 2.500 0 1 1-1.500 4.500"/>',
    ];
    if (!isset($I[$name])) return icon($name, $class);
    return '<svg class="ic' . ($class ? ' ' . $class : '') . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.700" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $I[$name] . '</svg>';
}

function adm_asset(string $file): string
{
    $f = fo_root() . '/assets/admin/' . $file;
    return '/assets/admin/' . $file . '?v=' . substr(md5((string)@filemtime($f)), 0, 8);
}

function adm_json(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function adm_redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

/** Сообщение, которое покажется на следующей странице. */
function adm_flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

/** Данные для скрипта страницы: JSON внутри script type="application/json". */
function adm_data(string $id, array $data): string
{
    return '<script type="application/json" id="' . e($id) . '">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PARTIAL_OUTPUT_ON_ERROR) . '</script>';
}

function adm_nav(): array
{
    return [
        'home' => ['Обзор', 'dash'],
        'pages' => ['Страницы', 'pages'],
        'seo' => ['SEO', 'chart'],
        'leads' => ['Заявки', 'inbox'],
        'media' => ['Фото', 'image'],
        'settings' => ['Настройки', 'gear'],
    ];
}

/**
 * Страница админки целиком. $cur — раздел меню, $o['back'] — ссылка «назад» в шапке на телефоне,
 * $o['wide'] — широкая область (таблицы), $o['bar'] — содержимое нижней панели с кнопкой «Сохранить».
 */
function adm_layout(string $title, string $body, string $cur = '', array $o = []): never
{
    $new = function_exists('adm_leads_new') ? adm_leads_new() : 0;
    $side = ''; $tabs = '';
    foreach (adm_nav() as $k => [$name, $ic]) {
        $badge = $k === 'leads' && $new > 0 ? '<b class="bdg">' . $new . '</b>' : '';
        $side .= '<a class="sn' . ($cur === $k ? ' is-cur' : '') . '" href="' . e(adm_url($k)) . '">' . adm_icon($ic) . '<span>' . e($name) . '</span>' . $badge . '</a>';
        if (in_array($k, ['home', 'pages', 'seo', 'leads'], true)) $tabs .= '<a class="tb' . ($cur === $k ? ' is-cur' : '') . '" href="' . e(adm_url($k)) . '">' . adm_icon($ic) . '<span>' . e($name) . '</span>' . $badge . '</a>';
    }
    $tabs .= '<a class="tb' . (in_array($cur, ['media', 'settings', 'more'], true) ? ' is-cur' : '') . '" href="' . e(adm_url('more')) . '">' . adm_icon('more') . '<span>Ещё</span></a>';
    $flash = '';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) $flash .= '<div class="fl fl-' . e($type) . '" role="status">' . adm_icon($type === 'ok' ? 'check' : 'warn') . '<span>' . $msg . '</span></div>';
    unset($_SESSION['flash']);
    $back = !empty($o['back']) ? '<a class="tp-b" href="' . e($o['back']) . '" aria-label="Назад">' . adm_icon('arrow') . '</a>' : '<span class="logo-m">' . icon('window') . '</span>';
    $logout = '<form method="post" action="' . e(adm_act('logout')) . '"><input type="hidden" name="_csrf" value="' . e(adm_csrf()) . '"><button class="sn sn-b" type="submit">' . adm_icon('out') . '<span>Выйти</span></button></form>';
    echo '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="#f1f2f4"><meta name="csrf" content="' . e(adm_csrf()) . '">'
        . '<title>' . e($title) . ' · Админка «' . e((string)cfg('brand', 'Фабрика окон')) . '»</title>'
        . '<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="' . e(adm_asset('admin.css')) . '"></head>'
        . '<body class="adm' . (!empty($o['bar']) ? ' has-bar' : '') . '">'
        . '<aside class="side"><a class="side-l" href="' . e(adm_url('home')) . '"><span class="logo-m">' . icon('window') . '</span><span><b>' . e((string)cfg('brand', 'Фабрика окон')) . '</b><small>Админка</small></span></a>'
        . '<nav class="side-n" aria-label="Разделы">' . $side . '</nav>'
        . '<div class="side-f"><a class="sn" href="/" target="_blank" rel="noopener">' . adm_icon('eye') . '<span>Открыть сайт</span></a>' . $logout . '</div></aside>'
        . '<header class="tp">' . $back . '<p class="tp-t">' . e($o['top'] ?? $title) . '</p><a class="tp-s" href="' . e($o['view'] ?? '/') . '" target="_blank" rel="noopener" aria-label="Открыть на сайте">' . adm_icon('eye') . '</a></header>'
        . '<main class="main' . (!empty($o['wide']) ? ' main-w' : '') . '">' . $flash . $body . '</main>'
        . (!empty($o['bar']) ? '<div class="bar"><div class="bar-in">' . $o['bar'] . '</div></div>' : '')
        . '<nav class="tabs" aria-label="Разделы">' . $tabs . '</nav>'
        . '<div class="toast" id="toast" role="status" aria-live="polite"></div>'
        . '<script src="' . e(adm_asset('admin.js')) . '" defer></script></body></html>';
    exit;
}

/** Простая страница без меню: вход, первая настройка, ошибка. */
function adm_plain(string $title, string $body): never
{
    echo '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="#f1f2f4"><title>' . e($title) . ' · Админка</title>'
        . '<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="' . e(adm_asset('admin.css')) . '"></head>'
        . '<body class="adm adm-in"><main class="in"><a class="in-l" href="/"><span class="logo-m">' . icon('window') . '</span><b>' . e((string)(fo_config()['brand'] ?? 'Фабрика окон')) . '</b></a>'
        . '<div class="card in-c">' . $body . '</div></main></body></html>';
    exit;
}

/** Заголовок страницы с пояснением и кнопками справа. */
function adm_head(string $h, string $sub = '', string $actions = ''): string
{
    return '<div class="hd"><div><h1>' . e($h) . '</h1>' . ($sub !== '' ? '<p class="sub">' . $sub . '</p>' : '') . '</div>' . ($actions !== '' ? '<div class="hd-a">' . $actions . '</div>' : '') . '</div>';
}

/** Вкладки раздела: [ключ => название]. */
function adm_tabs(array $tabs, string $cur, string $p): string
{
    $h = '';
    foreach ($tabs as $k => $name) $h .= '<a class="tab' . ($k === $cur ? ' is-cur' : '') . '" href="' . e(adm_url($p, ['t' => $k])) . '"' . ($k === $cur ? ' aria-current="page"' : '') . '>' . $name . '</a>';
    return '<nav class="tabs-h" aria-label="Подразделы">' . $h . '</nav>';
}

function adm_csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(adm_csrf()) . '">';
}

/** Поле формы: подпись, элемент, подсказка. */
function adm_field(string $label, string $control, string $hint = '', string $class = ''): string
{
    return '<label class="f' . ($class ? ' ' . $class : '') . '"><span class="f-l">' . $label . '</span>' . $control . ($hint !== '' ? '<span class="f-h">' . $hint . '</span>' : '') . '</label>';
}

function adm_input(string $name, ?string $value, array $a = []): string
{
    $attrs = '';
    foreach ($a + ['type' => 'text'] as $k => $v) { if ($v === false || $v === null) continue; $attrs .= ' ' . $k . ($v === true ? '' : '="' . e((string)$v) . '"'); }
    return '<input name="' . e($name) . '" value="' . e((string)$value) . '"' . $attrs . '>';
}

function adm_area(string $name, ?string $value, array $a = []): string
{
    $attrs = '';
    foreach ($a + ['rows' => 3] as $k => $v) { if ($v === false || $v === null) continue; $attrs .= ' ' . $k . ($v === true ? '' : '="' . e((string)$v) . '"'); }
    return '<textarea name="' . e($name) . '"' . $attrs . '>' . e((string)$value) . '</textarea>';
}

function adm_btn(string $text, string $class = 'btn-a', string $icon = '', array $a = []): string
{
    $attrs = '';
    foreach ($a + ['type' => 'submit'] as $k => $v) $attrs .= ' ' . $k . '="' . e((string)$v) . '"';
    return '<button class="btn ' . $class . '"' . $attrs . '>' . ($icon !== '' ? adm_icon($icon) : '') . '<span>' . $text . '</span></button>';
}

/** Дата и время по часам офиса. */
function adm_date(int $ts, bool $time = true): string
{
    if ($ts <= 0) return '';
    $off = (int)(fo_config()['utc_offset'] ?? 5);
    $t = $ts + $off * 3600;
    $today = gmdate('Y-m-d', time() + $off * 3600);
    $d = gmdate('Y-m-d', $t);
    $day = $d === $today ? 'сегодня' : ($d === gmdate('Y-m-d', time() + $off * 3600 - 86400) ? 'вчера' : gmdate('d.m.Y', $t));
    return $day . ($time ? ' в ' . gmdate('H:i', $t) : '');
}

/** Слово в нужной форме: adm_plural(5, 'страница', 'страницы', 'страниц'). */
function adm_plural(int $n, string $one, string $few, string $many): string
{
    $a = abs($n) % 100; $b = $a % 10;
    return $n . "\u{00A0}" . (($a > 10 && $a < 20) ? $many : ($b === 1 ? $one : (($b >= 2 && $b <= 4) ? $few : $many)));
}
