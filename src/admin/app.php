<?php
declare(strict_types=1);

/**
 * Админка сайта «Фабрика окон»: точка сборки.
 *
 * Адреса: /admin/?p=раздел — страницы админки, /admin/?a=действие — изменяющие запросы (только POST с ключом сессии).
 * Все правки пишутся в хранилище (src/store.php), исходники сайта админка не меняет.
 */
require_once dirname(__DIR__) . '/lib.php';
require_once dirname(__DIR__) . '/render.php';
require_once dirname(__DIR__) . '/crm.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/pages.php';
require_once __DIR__ . '/seo.php';
require_once __DIR__ . '/leads.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/settings.php';

adm_main();

function adm_main(): void
{
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    header('Content-Type: text/html; charset=utf-8');

    if (store_dir(true) === null) {
        http_response_code(500);
        adm_plain('Нет доступа к папке данных', '<h1>Админке негде хранить правки</h1><p>Не удалось создать папку данных. Создайте в «Менеджере файлов» хостинга папку <b>fabrikaokon-data</b> рядом с папкой сайта (httpdocs) или папку <b>store</b> внутри неё и разрешите запись.</p>');
    }
    adm_session_start();

    if (!store_read('auth')) adm_setup();
    if (!adm_logged()) {
        if (($_GET['a'] ?? '') !== '' && str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) adm_json(['ok' => false, 'error' => 'Нужно войти заново. Обновите страницу.'], 401);
        adm_login();
    }

    $a = (string)($_GET['a'] ?? '');
    if ($a !== '' && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); adm_plain('Ошибка', '<h1>Так нельзя</h1><p>Это действие выполняется только из формы админки.</p>'); }
    if ($a !== '') adm_csrf_check();
    if ($a === 'logout') adm_a_logout();

    crm_import();                              // адрес CRM, положенный файлом в папку данных, переносится в настройки
    try { fo_boot('web'); }
    catch (Throwable $e) {
        // сайт не собирается: показываем причину и оставляем возможность скачать правки и сбросить их из файла
        if (!in_array($a, ['tools.export', 'tools.import'], true)) {
            http_response_code(500);
            adm_plain('Сайт не собирается', '<h1>Сайт не собирается</h1><p class="sub">' . e($e->getMessage()) . '</p><p class="sub">Обычно это значит, что после выкладки исходная страница изменилась и перестала сочетаться с правкой из админки. Сообщите об этом разработчику: правки и заявки в сохранности.</p>');
        }
    }
    if ($a !== '') adm_action($a);

    $p = (string)($_GET['p'] ?? 'home');
    $routes = [
        'home' => 'adm_p_home', 'more' => 'adm_p_more',
        'pages' => 'adm_p_pages', 'page' => 'adm_p_page',
        'seo' => 'adm_p_seo', 'leads' => 'adm_p_leads', 'media' => 'adm_p_media', 'settings' => 'adm_p_settings',
    ];
    if (!isset($routes[$p])) { http_response_code(404); $p = 'home'; }
    $routes[$p]();
}

/** Изменяющие действия. Каждое либо отвечает JSON (вызовы из скрипта), либо возвращает на страницу с сообщением. */
function adm_action(string $a): never
{
    $map = [
        'logout' => 'adm_a_logout',
        'page.save' => 'adm_a_page_save', 'page.preview' => 'adm_a_page_preview', 'page.reset' => 'adm_a_page_reset',
        'page.create' => 'adm_a_page_create', 'page.delete' => 'adm_a_page_delete', 'page.move' => 'adm_a_page_move',
        'page.publish' => 'adm_a_page_publish', 'page.revert' => 'adm_a_page_revert',
        'seo.redirect.add' => 'adm_a_redirect_add', 'seo.redirect.del' => 'adm_a_redirect_del',
        'seo.robots' => 'adm_a_seo_robots', 'seo.codes' => 'adm_a_seo_codes', 'seo.404.clear' => 'adm_a_404_clear',
        'leads.set' => 'adm_a_leads_set', 'leads.export' => 'adm_a_leads_export', 'leads.delete' => 'adm_a_leads_delete',
        'media.upload' => 'adm_a_media_upload', 'media.delete' => 'adm_a_media_delete',
        'settings.save' => 'adm_a_settings_save', 'settings.password' => 'adm_a_password', 'settings.crm_test' => 'adm_a_crm_test',
        'tools.cache' => 'adm_a_cache', 'tools.export' => 'adm_a_export', 'tools.import' => 'adm_a_import',
    ];
    if (!isset($map[$a])) adm_json(['ok' => false, 'error' => 'Неизвестное действие'], 404);
    $map[$a]();
    exit;
}

function adm_a_logout(): never
{
    $_SESSION = [];
    session_destroy();
    setcookie('fo_admin', '', ['expires' => 1, 'path' => '/admin']);
    adm_redirect('/admin/');
}

/** Тело запроса: JSON от скрипта или обычные поля формы. */
function adm_body(): array
{
    if (str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        $j = json_decode((string)file_get_contents('php://input'), true);
        return is_array($j) ? $j : [];
    }
    return $_POST;
}

// ───────────────────────── Обзор ─────────────────────────

function adm_p_home(): never
{
    global $FO;
    $ovs = store_read('pages');
    $issues = adm_seo_issues();
    $nIssues = 0;
    foreach ($issues as $g) if ($g['level'] !== 'info') $nIssues += count($g['items']);
    $new = adm_leads_new();
    $tiles = [
        [adm_url('leads'), 'inbox', (string)$new, $new > 0 ? 'новых заявок' : 'новых заявок нет', $new > 0],
        [adm_url('pages'), 'pages', (string)count($FO['pages']), 'страниц на сайте', false],
        [adm_url('pages', ['f' => 'edited']), 'edit', (string)count($ovs), 'изменено в админке', false],
        [adm_url('seo', ['t' => 'audit']), 'chart', (string)$nIssues, $nIssues > 0 ? 'замечаний по SEO' : 'замечаний по SEO нет', false],
    ];
    $t = '';
    foreach ($tiles as [$href, $ic, $n, $label, $hot]) $t .= '<a class="tile' . ($hot ? ' tile-a' : '') . '" href="' . e($href) . '"><span class="ti">' . adm_icon($ic) . '</span><b>' . $n . '</b><span>' . e($label) . '</span></a>';

    $quick = [
        [adm_url('page', ['path' => '/']), 'home', 'Главная страница', 'Заголовок, калькулятор, блоки, вопросы'],
        [adm_url('settings', ['t' => 'contacts']), 'phone', 'Телефон, адрес, график', 'Меняются сразу на всех страницах'],
        [adm_url('settings', ['t' => 'prices']), 'wallet', 'Цены и сроки', 'Ставки калькулятора и «от … ₸» в текстах'],
        [adm_url('seo', ['t' => 'meta']), 'chart', 'Заголовки и описания для поиска', 'Title, description и H1 всех страниц в одной таблице'],
        [adm_url('seo', ['t' => 'redirects']), 'turn', 'Переадресации', '301 со старых адресов на новые'],
        [adm_url('page', ['new' => 1]), 'plus', 'Новая страница', 'Услуга, статья или город'],
    ];
    $q = '';
    foreach ($quick as [$href, $ic, $name, $sub]) $q .= '<a class="row" href="' . e($href) . '"><span class="ti">' . adm_icon($ic) . '</span><span class="row-t"><b>' . e($name) . '</b><small>' . e($sub) . '</small></span>' . adm_icon('arrow', 'row-a') . '</a>';

    $log = '';
    foreach (array_slice(store_read('log'), 0, 8) as $r) {
        $name = $r['path'] !== '' ? (page($r['path'])['n'] ?? $r['path']) : '';
        $log .= '<li><span>' . e($r['what']) . ($name !== '' ? ': <a href="' . e(adm_url('page', ['path' => $r['path']])) . '">' . e($name) . '</a>' : '') . '</span><small>' . e(adm_date((int)$r['ts'])) . '</small></li>';
    }
    adm_layout('Обзор', adm_head('Обзор', 'Правки появляются на сайте сразу после сохранения.')
        . '<div class="tiles">' . $t . '</div>'
        . '<div class="cols"><section class="card"><h2>Частые действия</h2><div class="rows">' . $q . '</div></section>'
        . ($log !== '' ? '<section class="card"><h2>Последние изменения</h2><ul class="log">' . $log . '</ul></section>' : '') . '</div>', 'home');
}

function adm_p_more(): never
{
    $items = [
        [adm_url('media'), 'image', 'Фото', 'Загрузка снимков для страниц и галерей'],
        [adm_url('settings', ['t' => 'contacts']), 'phone', 'Контакты и график', 'Телефон, WhatsApp, адрес, часы работы'],
        [adm_url('settings', ['t' => 'prices']), 'wallet', 'Цены и сроки', 'Ставки и условия, которые подставляются в тексты'],
        [adm_url('settings', ['t' => 'leads']), 'mail', 'Куда слать заявки', 'Почта, Telegram, CRM, срок обратного звонка'],
        [adm_url('settings', ['t' => 'menu']), 'menu', 'Меню и подвал', 'Пункты шапки и колонки внизу сайта'],
        [adm_url('settings', ['t' => 'access']), 'key', 'Пароль', 'Сменить логин или пароль'],
        [adm_url('settings', ['t' => 'tools']), 'gear', 'Сервис', 'Резервная копия правок, кэш, сведения о хостинге'],
    ];
    $h = '';
    foreach ($items as [$href, $ic, $name, $sub]) $h .= '<a class="row" href="' . e($href) . '"><span class="ti">' . adm_icon($ic) . '</span><span class="row-t"><b>' . e($name) . '</b><small>' . e($sub) . '</small></span>' . adm_icon('arrow', 'row-a') . '</a>';
    $h .= '<a class="row" href="/" target="_blank" rel="noopener"><span class="ti">' . adm_icon('eye') . '</span><span class="row-t"><b>Открыть сайт</b><small>В новой вкладке</small></span>' . adm_icon('arrow', 'row-a') . '</a>';
    adm_layout('Ещё', adm_head('Ещё') . '<section class="card"><div class="rows">' . $h . '</div></section>'
        . '<form method="post" action="' . e(adm_act('logout')) . '" class="mt">' . adm_csrf_field() . adm_btn('Выйти из админки', 'btn-o btn-w', 'out') . '</form>', 'more');
}
