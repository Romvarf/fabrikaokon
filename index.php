<?php
declare(strict_types=1);

/**
 * Вход сайта на хостинге и при локальном запуске: php -S 127.0.0.1:8200 index.php
 *
 * Порядок работы: переадресации из админки → готовая страница из кэша → сборка страницы.
 * Кэш лежит в хранилище (src/store.php) и сам обновляется после выкладки и после любой правки в админке.
 * Для хостинга без PHP соберите статическую версию: php build.php
 */
require __DIR__ . '/src/lib.php';
require __DIR__ . '/src/render.php';

$uri = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri = rawurldecode($uri);

// встроенный сервер PHP: существующие файлы (стили, картинки, api) отдаём как есть, админку запускаем сами
if (PHP_SAPI === 'cli-server') {
    if (preg_match('~^/admin/?$~', $uri)) { require __DIR__ . '/admin/index.php'; exit; }
    $file = realpath(__DIR__ . $uri);
    if ($file && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && is_file($file) && $file !== __FILE__) {
        if (preg_match('~^/(src|data|store(-[a-f0-9]+)?|tools)/|^/(config|build)\.php$|^/media/.*\.ph~i', $uri)) { http_response_code(404); exit; }
        return false;
    }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$send = function (string $body, string $type = 'text/html', int $code = 200) use ($method): never {
    $etag = '"' . fo_stamp() . '-' . substr(md5($body), 0, 10) . '"';
    header('Content-Type: ' . $type . '; charset=utf-8');
    header('Cache-Control: no-cache');
    header('ETag: ' . $etag);
    if ($code === 200 && trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }
    http_response_code($code);
    if ($method !== 'HEAD') echo $body;
    exit;
};
$types = ['/sitemap.xml' => 'application/xml', '/robots.txt' => 'text/plain'];

// адреса вида /razdel/index.html и /index.php ведут на саму страницу
if (preg_match('~^(.*/)index\.(?:php|html?)$~', $uri, $m)) { header('Location: ' . $m[1], true, 301); exit; }

// 1. Переадресации, заданные в админке
if ($r = fo_redirect($uri)) {
    $to = $r[0];
    $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
    if ($qs !== '' && !str_contains($to, '?')) $to .= '?' . $qs;
    header('Location: ' . $to, true, $r[1]);
    exit;
}

// 2. Готовая страница из кэша. Адрес /404/ сюда не попадает: страница ошибки всегда отдаётся с кодом 404 (шаг 4)
$cf = $uri === '/404/' ? null : cache_file($uri);
if ($cf !== null && is_file($cf)) $send((string)file_get_contents($cf), $types[$uri] ?? 'text/html');

// 3. Сборка. Если правки из админки перестали сочетаться с исходниками (например, после выкладки),
//    сайт собирается без правок страниц и в кэш не попадает: посетитель видит исходный текст, а не ошибку.
$safe = false;
try { fo_boot('web'); }
catch (Throwable $e) { fo_fail($e); $GLOBALS['FO_NO_OV'] = true; $safe = true; fo_boot('web'); }

function fo_fail(Throwable $e): void
{
    $d = store_dir();
    if ($d !== null) @file_put_contents($d . '/errors.log', date('c') . ' ' . ($_SERVER['REQUEST_URI'] ?? '') . ' ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n", FILE_APPEND | LOCK_EX);
}

if ($uri === '/sitemap.xml') { $x = render_sitemap_xml(); if (!$safe) cache_put($uri, $x); $send($x, 'application/xml'); }
if ($uri === '/robots.txt')  { $x = render_robots(); if (!$safe) cache_put($uri, $x); $send($x, 'text/plain'); }

if (isset($FO['moved'][$uri])) { header('Location: ' . $FO['moved'][$uri], true, 301); exit; }
if ($uri !== '/' && !str_ends_with($uri, '/') && ($pg = page($uri . '/')) && empty($pg['file'])) { header('Location: ' . $pg['path'], true, 301); exit; }

if (isset($FO['pages'][$uri]) && empty($FO['pages'][$uri]['file'])) {
    try { $html = render_page($uri); }
    catch (Throwable $e) {
        fo_fail($e);
        if ($safe) throw $e;
        $GLOBALS['FO_NO_OV'] = true; $safe = true;
        fo_boot('web');
        if (!isset($FO['pages'][$uri])) { header('Location: /', true, 302); exit; }
        $html = render_page($uri);
    }
    if (!$safe) cache_put($uri, $html);
    $send($html);
}

// 4. Такой страницы нет: запоминаем адрес для раздела «Ошибки 404» в админке
fo_log_404($uri, (string)($_SERVER['HTTP_REFERER'] ?? ''));
$cf = cache_file('/404/');
if ($cf !== null && is_file($cf)) $send((string)file_get_contents($cf), 'text/html', 404);
$html = render_page('/404/');
if (!$safe) cache_put('/404/', $html);
$send($html, 'text/html', 404);
