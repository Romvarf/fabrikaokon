<?php
declare(strict_types=1);

/**
 * Сборка статической версии сайта в папку dist/.
 *
 *   php build.php             — обычная сборка (ссылки от корня сайта), можно выкладывать на любой хостинг
 *   php build.php --preview   — предпросмотр: относительные ссылки, сайт листается из одного файла dist/index.html
 *   php build.php --server    — пакет для хостинга с PHP: сайт с админкой (/admin/), страницы собираются на сервере
 *   php build.php --out=путь  — другая папка вместо dist/
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/src/lib.php';
require __DIR__ . '/src/render.php';

$preview = in_array('--preview', $argv, true);
$out = __DIR__ . '/dist';
foreach ($argv as $a) if (str_starts_with($a, '--out=')) $out = substr($a, 6);

fo_boot($preview ? 'preview' : 'web');

function rrmdir(string $d): void {
    if (!is_dir($d)) return;
    foreach (scandir($d) as $f) { if ($f === '.' || $f === '..') continue; $p = "$d/$f"; is_dir($p) && !is_link($p) ? rrmdir($p) : unlink($p); }
    rmdir($d);
}
function rcopy(string $from, string $to, array $skip = []): int {
    $n = 0;
    @mkdir($to, 0775, true);
    foreach (scandir($from) as $f) {
        if ($f === '.' || $f === '..' || in_array($f, $skip, true)) continue;
        if (is_dir("$from/$f")) $n += rcopy("$from/$f", "$to/$f", $skip); else { copy("$from/$f", "$to/$f"); $n++; }
    }
    return $n;
}

if (in_array('--server', $argv, true)) {
    // Пакет для хостинга с PHP: исходники сайта и админка без служебных файлов разработки.
    // Готовых страниц в нём нет: сайт собирает их сам и хранит в кэше вместе с правками из админки (src/store.php).
    rrmdir($out);
    mkdir($out, 0775, true);
    $n = 0;
    foreach (['index.php', '.htaccess', 'config.php'] as $f) { copy(__DIR__ . '/' . $f, $out . '/' . $f); $n++; }
    $n += rcopy(__DIR__ . '/src', $out . '/src');
    $n += rcopy(__DIR__ . '/assets', $out . '/assets', ['preview.js']);
    $n += rcopy(__DIR__ . '/admin', $out . '/admin');
    @mkdir($out . '/data'); foreach (['semantics.json', '.htaccess'] as $f) copy(__DIR__ . '/data/' . $f, $out . '/data/' . $f);
    @mkdir($out . '/api'); copy(__DIR__ . '/api/lead.php', $out . '/api/lead.php');
    echo "Готово: пакет для хостинга с админкой, файлов " . ($n + 3) . ", страниц на сайте " . count(pages()) . " → $out\n";
    exit;
}

rrmdir($out);
mkdir($out, 0775, true);
$count = 0;
$bundles = []; $bundle = []; $size = 0; $map = [];
foreach (pages() as $path => $p) {
    $html = render_page($path);
    $count++;
    if ($preview && $path !== '/') {
        // Предпросмотр: страницы складываются в несколько файлов-пакетов, чтобы не публиковать сотни отдельных файлов.
        $key = !empty($p['file']) ? $p['file'] : ltrim($path, '/') . 'index.html';
        preg_match('~<title>(.*?)</title>~su', $html, $mt);
        preg_match('~<body([^>]*)>(.*)</body>~su', $html, $mb);
        preg_match('~class="([^"]*)"~', $mb[1] ?? '', $mc);
        $body = preg_replace('~<script src="[^"]*preview\.js[^"]*"[^>]*></script>~', '', $mb[2] ?? '');
        $bundle[$key] = ['t' => html_entity_decode($mt[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'c' => $mc[1] ?? '', 'h' => $body];
        $size += strlen($body);
        if ($size > 600000) { $bundles[] = $bundle; $bundle = []; $size = 0; }
        continue;
    }
    $file = !empty($p['file']) ? $out . '/' . $p['file'] : $out . $path . 'index.html';
    @mkdir(dirname($file), 0775, true);
    file_put_contents($file, $html);
}
if ($preview) {
    if ($bundle) $bundles[] = $bundle;
    @mkdir($out . '/pages', 0775, true);
    foreach ($bundles as $i => $b) {
        $name = sprintf('b%02d.json', $i + 1);
        foreach (array_keys($b) as $k) $map[$k] = $name;
        file_put_contents($out . '/pages/' . $name, json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    file_put_contents($out . '/pages/map.json', json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
// в предпросмотре не нужны большие версии фото и служебные файлы
$skip = $preview ? ['OFL.txt', 'admin'] : ['admin'];      // админка есть только в пакете --server
$assets = rcopy(__DIR__ . '/assets', $out . '/assets', $skip);
if ($preview) { foreach (glob($out . '/assets/img/photo/*-1200.webp') as $f) { unlink($f); $assets--; } }
else {
    @unlink($out . '/assets/js/preview.js');
    file_put_contents($out . '/sitemap.xml', render_sitemap_xml());
    file_put_contents($out . '/robots.txt', render_robots());
    @mkdir($out . '/api');
    copy(__DIR__ . '/api/lead.php', $out . '/api/lead.php');
    copy(__DIR__ . '/config.php', $out . '/api/config.php');
    file_put_contents($out . '/.htaccess', "ErrorDocument 404 /404.html\nOptions -Indexes\n<FilesMatch \"^config\\.php$\">\n  Require all denied\n</FilesMatch>\n");
}
echo "Готово: страниц $count, файлов оформления $assets → $out\n";
