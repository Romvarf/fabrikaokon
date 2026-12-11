<?php
declare(strict_types=1);

/**
 * Вход для PHP-хостинга и локального запуска: php -S 127.0.0.1:8200 index.php
 * Отдаёт страницы по адресам из src/content, а также sitemap.xml и robots.txt.
 * Для хостинга без PHP соберите статическую версию: php build.php
 */
require __DIR__ . '/src/lib.php';
require __DIR__ . '/src/render.php';

$uri = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri = rawurldecode($uri);

// встроенный сервер PHP: существующие файлы (стили, картинки, api) отдаём как есть
if (PHP_SAPI === 'cli-server') {
    $file = realpath(__DIR__ . $uri);
    if ($file && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && is_file($file) && $file !== __FILE__) {
        if (preg_match('~^/(src|data)/|^/(config|build)\.php$~', $uri)) { http_response_code(404); exit; }
        return false;
    }
}

fo_boot('web');

if ($uri === '/sitemap.xml') { header('Content-Type: application/xml; charset=utf-8'); echo render_sitemap_xml(); exit; }
if ($uri === '/robots.txt')  { header('Content-Type: text/plain; charset=utf-8'); echo render_robots(); exit; }

if ($uri === '/index.php' || $uri === '/index.html') { header('Location: /', true, 301); exit; }
if ($uri !== '/' && !str_ends_with($uri, '/') && page($uri . '/')) { header('Location: ' . $uri . '/', true, 301); exit; }

header('Content-Type: text/html; charset=utf-8');
if (page($uri) && empty(page($uri)['file'])) { echo render_page($uri); exit; }

http_response_code(404);
echo render_page('/404/');
