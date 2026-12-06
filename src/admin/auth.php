<?php
declare(strict_types=1);

/**
 * Админка: вход, первая настройка пароля, защита от подбора и подделки запросов.
 *
 * Пароль в репозитории не хранится. При первом открытии админка создаёт в хранилище файл setup-code.txt
 * с одноразовым кодом: прочитать его может только тот, у кого есть доступ к хостингу. По коду задаются
 * логин и пароль, после чего файл удаляется. Забытый пароль сбрасывается удалением auth.json в хранилище.
 */

function adm_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function adm_session_start(): void
{
    $d = store_dir(true) . '/sessions';
    if (!is_dir($d)) @mkdir($d, 0700, true);
    if (is_dir($d) && is_writable($d)) ini_set('session.save_path', $d);
    ini_set('session.gc_maxlifetime', (string)(30 * 86400));
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '50');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('fo_admin');
    session_set_cookie_params(['lifetime' => 30 * 86400, 'path' => '/admin', 'httponly' => true, 'secure' => adm_https(), 'samesite' => 'Lax']);
    session_start();
}

function adm_csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(20));
    return $_SESSION['csrf'];
}

/** Каждый изменяющий запрос несёт ключ из сессии: в поле формы или в заголовке X-CSRF. */
function adm_csrf_check(): void
{
    $t = (string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '');
    if ($t === '' || !hash_equals(adm_csrf(), $t)) {
        if (str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) adm_json(['ok' => false, 'error' => 'Сессия устарела. Обновите страницу и повторите.'], 403);
        http_response_code(403);
        adm_plain('Сессия устарела', '<h1>Сессия устарела</h1><p>Вернитесь назад, обновите страницу и повторите действие.</p><p><a class="btn btn-a" href="/admin/">В админку</a></p>');
    }
}

function adm_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); }

/** Сколько секунд осталось ждать после неудачных попыток: 5 ошибок за 15 минут с адреса или 40 со всех. */
function adm_throttle_wait(string $kind): int
{
    $t = store_read('throttle');
    $now = time(); $ip = adm_ip();
    $mine = array_filter($t[$kind][$ip] ?? [], fn($x) => $x > $now - 900);
    $all = 0;
    foreach ($t[$kind] ?? [] as $hits) $all += count(array_filter($hits, fn($x) => $x > $now - 900));
    if (count($mine) >= 5) return max(1, min($mine) + 900 - $now);
    if ($all >= 40) return 300;
    return 0;
}

function adm_throttle_hit(string $kind): void
{
    $t = store_read('throttle');
    $now = time();
    $t[$kind][adm_ip()][] = $now;
    foreach ($t as $k => $ips) foreach ($ips as $ip => $hits) {
        $hits = array_values(array_filter($hits, fn($x) => $x > $now - 900));
        if ($hits) $t[$k][$ip] = $hits; else unset($t[$k][$ip]);
    }
    store_write('throttle', $t, false);
}

function adm_logged(): bool
{
    $auth = store_read('auth');
    return $auth && !empty($_SESSION['uid']) && hash_equals((string)$auth['login'], (string)$_SESSION['uid']) && hash_equals((string)($auth['epoch'] ?? ''), (string)($_SESSION['epoch'] ?? '-'));
}

function adm_wait_text(int $sec): string
{
    return 'Слишком много попыток. Повторите через ' . adm_plural((int)ceil($sec / 60), 'минуту', 'минуты', 'минут') . '.';
}

/**
 * Имя папки хранилища для страниц, открытых без входа. Папка внутри сайта называется случайно,
 * и её имя наружу не показывается: пишем только начало.
 */
function adm_store_label(): string
{
    $d = (string)store_dir();
    return dirname($d) === fo_root() ? 'store-…' : basename($d);
}

/** Первая настройка: одноразовый код из файла на хостинге, затем логин и пароль. */
function adm_setup(): never
{
    $d = store_dir(true);
    $cf = $d . '/setup-code.txt';
    if (!is_file($cf)) {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $c = '';
        for ($i = 0; $i < 12; $i++) $c .= $abc[random_int(0, strlen($abc) - 1)];
        @file_put_contents($cf, $c . "\n", LOCK_EX);
        @chmod($cf, 0600);
    }
    $code = trim((string)@file_get_contents($cf));
    $err = '';
    $login = trim((string)($_POST['login'] ?? ''));
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        adm_csrf_check();
        $wait = adm_throttle_wait('setup');
        $given = strtoupper(preg_replace('~[^A-Za-z0-9]~', '', (string)($_POST['code'] ?? '')));
        $p1 = (string)($_POST['pass'] ?? ''); $p2 = (string)($_POST['pass2'] ?? '');
        if ($wait > 0) $err = adm_wait_text($wait);
        elseif ($code === '' || !hash_equals($code, $given)) { adm_throttle_hit('setup'); $err = 'Код не подошёл. Проверьте его в файле setup-code.txt на хостинге.'; }
        elseif (!preg_match('~^[A-Za-z0-9._@-]{3,60}$~', $login)) $err = 'Логин: от 3 символов, латинские буквы, цифры, точка, дефис или адрес почты.';
        elseif (mb_strlen($p1) < 10) $err = 'Пароль должен быть не короче 10 символов.';
        elseif ($p1 !== $p2) $err = 'Пароли не совпадают.';
        else {
            $auth = ['login' => $login, 'hash' => password_hash($p1, PASSWORD_DEFAULT), 'epoch' => bin2hex(random_bytes(8)), 'created' => time()];
            if (!store_write('auth', $auth, false)) $err = 'Не удалось сохранить пароль: папка данных недоступна для записи.';
            else {
                @unlink($cf);
                session_regenerate_id(true);
                $_SESSION['uid'] = $login; $_SESSION['epoch'] = $auth['epoch'];
                adm_log('Создан вход в админку');
                adm_flash('Вход создан. Запомните логин и пароль: восстановить их можно только через хостинг.');
                adm_redirect(adm_url('home'));
            }
        }
    }
    $where = adm_store_label() . '/setup-code.txt';
    $place = dirname($d) === fo_root() ? 'в папке сайта (имя папки начинается на store-)' : 'рядом с папкой сайта (httpdocs)';
    $pre = strtoupper(preg_replace('~[^A-Za-z0-9]~', '', (string)($_GET['code'] ?? $_POST['code'] ?? '')));
    adm_plain('Первая настройка', '<h1>Создайте вход в админку</h1>'
        . '<p class="sub">Пароль ещё не задан. Чтобы его создал только владелец сайта, нужен код из файла на хостинге: <b>' . e($where) . '</b> ' . $place . '. Файл открывается в «Менеджере файлов» панели хостинга.</p>'
        . ($err !== '' ? '<div class="fl fl-err" role="alert">' . adm_icon('warn') . '<span>' . e($err) . '</span></div>' : '')
        . '<form method="post" class="fs" autocomplete="off">' . adm_csrf_field()
        . adm_field('Код из файла', adm_input('code', $pre, ['required' => true, 'autocapitalize' => 'characters', 'autocomplete' => 'one-time-code', 'spellcheck' => 'false']))
        . adm_field('Логин', adm_input('login', $login, ['required' => true, 'autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false']), 'Например, ваша почта или слово латиницей.')
        . adm_field('Пароль', adm_input('pass', '', ['type' => 'password', 'required' => true, 'minlength' => 10, 'autocomplete' => 'new-password']), 'Не короче 10 символов.')
        . adm_field('Пароль ещё раз', adm_input('pass2', '', ['type' => 'password', 'required' => true, 'minlength' => 10, 'autocomplete' => 'new-password']))
        . adm_btn('Создать вход', 'btn-a btn-w') . '</form>');
}

function adm_login(): never
{
    $err = '';
    $login = trim((string)($_POST['login'] ?? ''));
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        adm_csrf_check();
        $auth = store_read('auth');
        $wait = adm_throttle_wait('login');
        if ($wait > 0) $err = adm_wait_text($wait);
        else {
            $okLogin = hash_equals((string)$auth['login'], $login);
            $okPass = password_verify((string)($_POST['pass'] ?? ''), (string)$auth['hash']);
            if ($okLogin && $okPass) {
                if (password_needs_rehash((string)$auth['hash'], PASSWORD_DEFAULT)) { $auth['hash'] = password_hash((string)$_POST['pass'], PASSWORD_DEFAULT); store_write('auth', $auth, false); }
                session_regenerate_id(true);
                $_SESSION['uid'] = $auth['login']; $_SESSION['epoch'] = $auth['epoch'] ?? '';
                unset($_SESSION['csrf']);
                $next = (string)($_POST['next'] ?? '');
                adm_redirect(preg_match('~^/admin/\?[\w=&%./-]*$~', $next) ? $next : adm_url('home'));
            }
            adm_throttle_hit('login');
            usleep(400000);
            $err = 'Логин или пароль не подошли.';
        }
    }
    $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
    $next = (string)($_POST['next'] ?? ($qs !== '' && !str_contains($qs, 'a=') ? '/admin/?' . $qs : ''));
    http_response_code($err !== '' ? 401 : 200);
    adm_plain('Вход', '<h1>Вход в админку</h1>'
        . ($err !== '' ? '<div class="fl fl-err" role="alert">' . adm_icon('warn') . '<span>' . e($err) . '</span></div>' : '')
        . '<form method="post" class="fs">' . adm_csrf_field() . '<input type="hidden" name="next" value="' . e($next) . '">'
        . adm_field('Логин', adm_input('login', $login, ['required' => true, 'autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false']))
        . adm_field('Пароль', adm_input('pass', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']))
        . adm_btn('Войти', 'btn-a btn-w') . '</form>'
        . '<details class="hint"><summary>Забыли пароль?</summary><p>Откройте «Менеджер файлов» в панели хостинга и удалите файл <b>auth.json</b> в папке <b>' . e(adm_store_label()) . '</b>. После этого админка предложит создать вход заново. Правки сайта и заявки при этом сохранятся.</p></details>');
}

/** Журнал действий: последние 200 записей. */
function adm_log(string $what, string $path = ''): void
{
    $log = store_read('log');
    array_unshift($log, ['ts' => time(), 'what' => $what, 'path' => $path]);
    store_write('log', array_slice($log, 0, 200), false);
}
