<?php
declare(strict_types=1);

/**
 * Хранилище сайта на сервере: всё, что меняется через админку, и всё, что сайт накапливает сам.
 *
 * В репозитории этих файлов нет, и выкладка из Git их не трогает:
 *   settings.json   правки настроек (контакты, цены, меню, куда слать заявки)
 *   pages.json      правки страниц: только изменённые поля, новые и переехавшие страницы
 *   seo.json        robots.txt, коды подтверждения, счётчики, настройки sitemap
 *   redirects.json  переадресации
 *   leads.csv       заявки с форм, leads.json — их статусы
 *   auth.json       логин и хеш пароля админки
 *   cache/          готовые страницы; собираются заново после любой правки и после выкладки
 *
 * Папка хранилища ищется так: рядом с папкой сайта (../fabrikaokon-data, снаружи веб-доступа),
 * а если туда писать нельзя, то store-<случайные знаки>/ внутри сайта: она закрыта правилами .htaccess,
 * а случайное имя защищает её и там, где статические файлы отдаёт nginx в обход .htaccess.
 * Для тестов путь задаётся переменной окружения FO_STORE.
 */

function fo_root(): string { return dirname(__DIR__); }

function store_dir(bool $create = false): ?string
{
    static $dir = null;
    if ($dir !== null) return $dir;
    $env = getenv('FO_STORE');
    $env = $env === false ? '' : (string)$env;
    $out = $env !== '' ? $env : dirname(fo_root()) . DIRECTORY_SEPARATOR . 'fabrikaokon-data';
    if (@is_dir($out) && @is_writable($out)) return $dir = $out;
    $in = null;
    if ($env === '') foreach (@glob(fo_root() . DIRECTORY_SEPARATOR . 'store-*', GLOB_ONLYDIR) ?: [] as $d) if (@is_writable($d)) { $in = $d; break; }
    if ($in !== null) return $dir = $in;
    if (!$create) return null;
    $made = null;
    if (@mkdir($out, 0750, true) || (@is_dir($out) && @is_writable($out))) $made = $out;
    elseif ($env === '') {
        $in = fo_root() . DIRECTORY_SEPARATOR . 'store-' . bin2hex(random_bytes(8));
        if (@mkdir($in, 0750, true)) $made = $in;
    }
    if ($made === null) return null;
    @file_put_contents($made . '/.htaccess', "Require all denied\n");
    @file_put_contents($made . '/index.html', '');
    return $dir = $made;
}

/** Чтение файла хранилища. Результат запоминается на время запроса. */
function store_read(string $name, array $default = []): array
{
    global $FO_MEMO;
    if (isset($FO_MEMO[$name])) return $FO_MEMO[$name];
    $d = store_dir();
    if ($d === null) return $default;
    $f = $d . '/' . $name . '.json';
    if (!is_file($f)) return $default;
    $j = json_decode((string)@file_get_contents($f), true);
    return $FO_MEMO[$name] = is_array($j) ? $j : $default;
}

/** Запись файла хранилища целиком: во временный файл и переименованием, чтобы сайт не прочитал половину. */
function store_write(string $name, array $data, bool $bump = true): bool
{
    global $FO_MEMO;
    $d = store_dir(true);
    if ($d === null) return false;
    $f = $d . '/' . $name . '.json';
    $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    if (!@rename($tmp, $f)) { @unlink($tmp); return false; }
    $FO_MEMO[$name] = $data;
    if ($bump) store_bump();
    return true;
}

/** Номер правки: растёт при каждом изменении, от него зависит кэш страниц. */
function store_rev(): int
{
    $d = store_dir();
    return $d !== null && is_file($d . '/rev') ? (int)@file_get_contents($d . '/rev') : 0;
}

function store_bump(): void
{
    $d = store_dir(true);
    if ($d === null) return;
    @file_put_contents($d . '/rev', (string)(store_rev() + 1), LOCK_EX);
    clearstatcache();
}

/** Настройки сайта: config.php и поверх него правки из админки. */
function fo_config(): array
{
    $cfg = require fo_root() . '/config.php';
    foreach (store_read('settings') as $k => $v) {
        if (!array_key_exists($k, $cfg) || is_array($cfg[$k]) !== is_array($v)) continue;      // незнакомое или испорченное значение сайт не ломает
        if (in_array($k, ['prices', 'terms'], true)) $cfg[$k] = array_replace($cfg[$k], $v);
        else $cfg[$k] = $v;
    }
    return $cfg;
}

/**
 * Номер счётчика Яндекс Метрики, который стоит на сайте: из config.php, а если в админке
 * (SEO → «Коды и счётчики») задан свой, то он. Пустая строка в настройках админки значит «счётчик отключён».
 */
function metrika_id(?array $seo = null): string
{
    $seo ??= store_read('seo');
    $v = array_key_exists('metrika', $seo) ? $seo['metrika'] : (fo_config()['metrika'] ?? '');
    return (string)preg_replace('~\D~', '', is_scalar($v) ? (string)$v : '');
}

// ───────────────────────── Кэш готовых страниц ─────────────────────────

/** Метка версии: меняется, когда изменились исходники (выкладка) или что-то поправили в админке. */
function fo_stamp(): string
{
    static $s = null;
    if ($s !== null) return $s;
    $r = fo_root();
    $files = array_merge([$r . '/config.php', $r . '/data/semantics.json', $r . '/assets/css/main.css', $r . '/assets/js/main.js'],
        glob($r . '/src/*.php') ?: [], glob($r . '/src/content/*.php') ?: [], glob($r . '/src/pages/*.txt') ?: []);
    $x = date('Y') . '|' . store_rev();
    foreach ($files as $f) $x .= '|' . (int)@filemtime($f) . ':' . (int)@filesize($f);
    return $s = substr(md5($x), 0, 12);
}

function cache_file(string $key): ?string
{
    $d = store_dir();
    return $d === null ? null : $d . '/cache/' . fo_stamp() . '/' . md5($key) . '.html';
}

function cache_put(string $key, string $body): void
{
    $d = store_dir(true);
    if ($d === null) return;
    $f = $d . '/cache/' . fo_stamp() . '/' . md5($key) . '.html';
    if (!is_dir(dirname($f)) && !@mkdir(dirname($f), 0750, true) && !is_dir(dirname($f))) return;
    $tmp = $f . '.' . bin2hex(random_bytes(3)) . '.tmp';
    if (@file_put_contents($tmp, $body) !== false && !@rename($tmp, $f)) @unlink($tmp);
    if (random_int(1, 40) === 1) cache_clear();
}

/** Удалить устаревший кэш (всё, кроме текущей версии); $all — вместе с текущей. Возвращает число удалённых файлов. */
function cache_clear(bool $all = false): int
{
    $d = store_dir();
    if ($d === null || !is_dir($d . '/cache')) return 0;
    $n = 0;
    foreach (scandir($d . '/cache') ?: [] as $v) {
        if ($v === '.' || $v === '..' || (!$all && $v === fo_stamp())) continue;
        $p = $d . '/cache/' . $v;
        if (!is_dir($p)) { @unlink($p); continue; }
        foreach (scandir($p) ?: [] as $f) if ($f !== '.' && $f !== '..') { @unlink($p . '/' . $f); $n++; }
        @rmdir($p);
    }
    return $n;
}

// ───────────────────────── Переадресации и журнал 404 ─────────────────────────

/** Нормализация адреса для сравнения: без домена, без параметров, со слешем в конце (кроме файлов). */
function fo_norm_path(string $p): string
{
    $p = trim($p);
    $p = (string)preg_replace('~^https?://[^/]+~i', '', $p);
    $p = (string)preg_replace('~[?#].*$~', '', $p);
    if ($p === '' || $p[0] !== '/') $p = '/' . $p;
    $p = (string)preg_replace('~/{2,}~', '/', $p);
    if (!str_ends_with($p, '/') && !preg_match('~\.[a-z0-9]{2,5}$~i', $p)) $p .= '/';
    return $p;
}

/** Переадресация для адреса: [куда, код] или null. */
function fo_redirect(string $uri): ?array
{
    $list = fo_redirects();
    if (!$list) return null;
    $n = fo_norm_path($uri);
    foreach ($list as $r) {
        if ($r['from'] === $n) return [$r['to'], (int)($r['code'] ?? 301) === 302 ? 302 : 301];
    }
    return null;
}

/** Переадресации из хранилища: только записи правильного вида. */
function fo_redirects(): array
{
    return array_values(array_filter(store_read('redirects'), fn($r) => is_array($r) && is_string($r['from'] ?? null) && is_string($r['to'] ?? null) && preg_match('~^(/|https?://)[^\\x00-\\x20]*$~i', $r['to'])));
}

/** Запомнить адрес, которого нет на сайте, чтобы в админке можно было поставить переадресацию. */
function fo_log_404(string $uri, string $ref = ''): void
{
    if (strlen($uri) > 200 || preg_match('~\.(php\d?|env|git|sql|bak|zip|rar|gz|aspx?|jsp|cgi|ya?ml|ini|log|json|xml|txt|html?|js|css|map|png|jpe?g|gif|ico|svg|webp|woff2?)$|^/(wp-|\.|cgi-bin|vendor|phpmyadmin|admin|store|src|data|tools|api|assets|media)|[<>"\']~i', $uri)) return;
    $d = store_dir(true);
    if ($d === null) return;
    $f = $d . '/notfound.json';
    $fh = @fopen($f, 'c+');
    if (!$fh) return;
    if (flock($fh, LOCK_EX)) {
        $j = json_decode((string)stream_get_contents($fh), true);
        if (!is_array($j)) $j = [];
        $j[$uri] = ['n' => (int)($j[$uri]['n'] ?? 0) + 1, 'ts' => time(), 'ref' => mb_substr($ref, 0, 200) ?: ($j[$uri]['ref'] ?? '')];
        if (count($j) > 300) { uasort($j, fn($a, $b) => $b['ts'] <=> $a['ts']); $j = array_slice($j, 0, 250, true); }
        ftruncate($fh, 0); rewind($fh);
        fwrite($fh, json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        flock($fh, LOCK_UN);
    }
    fclose($fh);
}

// ───────────────────────── Заявки ─────────────────────────

/**
 * Файл с заявками. Раньше заявки писались в api/data/leads.csv (или data/leads.csv);
 * при первом обращении старые строки переносятся в хранилище, старый файл остаётся рядом под другим именем.
 */
function leads_file(): ?string
{
    $d = store_dir(true);
    if ($d === null) return null;
    $f = $d . '/leads.csv';
    foreach ([fo_root() . '/api/data/leads.csv', fo_root() . '/data/leads.csv'] as $old) {
        if (!is_file($old)) continue;
        $rows = (string)@file_get_contents($old);
        if ($rows !== '' && @file_put_contents($f, $rows, FILE_APPEND | LOCK_EX) === false) continue;   // не получилось — старый файл не трогаем
        @rename($old, dirname($old) . '/leads-perenesen-' . date('Ymd-His') . '.csv');
    }
    return $f;
}

/** Все заявки, новые сверху: [id, дата, имя, телефон, комментарий, страница]. */
function leads_all(): array
{
    $f = leads_file();
    if ($f === null || !is_file($f)) return [];
    $out = [];
    $fh = @fopen($f, 'rb');
    if (!$fh) return [];
    while (($r = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
        if (!$r || count($r) < 3 || $r[0] === null) continue;
        $r = array_map(fn($x) => (string)$x, $r) + [3 => '', 4 => '', 5 => ''];
        $unq = fn(string $v) => preg_match('/^\'[=+\-@\t]/', $v) ? substr($v, 1) : $v;       // обратно к тексту без защиты от формул
        $out[] = ['id' => substr(sha1($r[0] . '|' . $r[2] . '|' . $r[1] . '|' . $r[3]), 0, 12), 'date' => $r[0], 'name' => $unq($r[1]), 'phone' => $r[2], 'note' => $unq($r[3]), 'page' => $unq($r[4])];
    }
    fclose($fh);
    return array_reverse($out);
}

// ───────────────────────── Загруженные фото ─────────────────────────

function media_dir(): string { return fo_root() . '/media'; }

/** Имена загруженных фото (без размера и расширения). */
function media_list(): array
{
    $out = [];
    foreach (glob(media_dir() . '/*-1200.webp') ?: [] as $f) $out[] = substr(basename($f), 0, -10);
    sort($out);
    return $out;
}
