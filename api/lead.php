<?php
declare(strict_types=1);

/**
 * Приём заявок с форм сайта. Заявка записывается в data/leads.csv и, если в config.php
 * указаны lead_email или Telegram, отправляется менеджеру.
 *
 * После этого заявка уходит в CRM prosale.kz (src/crm.php), если в настройках задан её адрес (crm_webhook).
 * CRM стоит последней и получает заявку уже после ответа посетителю: её задержка или ошибка
 * не мешают ни сохранению заявки, ни почте, ни Telegram, ни тексту «Заявка отправлена».
 */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function out(array $a, int $code = 200): never { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

/**
 * Отдать ответ посетителю и продолжить работу. Возвращает true, если соединение с посетителем уже закрыто
 * (PHP-FPM); на другом хостинге ответ уходит, как только сервер его отпустит.
 */
function reply(array $a): bool
{
    $json = (string)json_encode($a, JSON_UNESCAPED_UNICODE);
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) { echo $json; return fastcgi_finish_request(); }
    if (!headers_sent() && !ini_get('zlib.output_compression') && !array_diff(ob_list_handlers(), ['default output handler'])) {
        header('Content-Length: ' . strlen($json));
        header('Connection: close');
    }
    echo $json;
    while (ob_get_level() > 0 && @ob_end_flush());
    flush();
    return false;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(['ok' => false, 'error' => 'Метод не поддерживается'], 405);

// На хостинге с админкой рядом лежит src/store.php: настройки берутся с правками из админки, заявки пишутся в хранилище.
// В статической сборке (php build.php) его нет: работаем по-старому, с config.php и папкой data рядом.
$store = dirname(__DIR__) . '/src/store.php';
if (is_file($store)) { require_once $store; $cfg = fo_config(); }
else $cfg = require (is_file(__DIR__ . '/config.php') ? __DIR__ . '/config.php' : dirname(__DIR__) . '/config.php');

// Антиспам: скрытое поле и слишком быстрая отправка
if (!empty($_POST['website'])) out(['ok' => true, 'message' => 'Спасибо!']);
$t = (int)($_POST['_t'] ?? 0);
if ($t > 0 && (microtime(true) * 1000 - $t) < 1500) out(['ok' => false, 'error' => 'Слишком быстро. Повторите отправку.'], 429);

// Не чаще 5 заявок в час с одного адреса
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$rl = sys_get_temp_dir() . '/fo_rl_' . md5($ip);
$hits = array_filter(array_map('intval', is_file($rl) ? (file($rl, FILE_IGNORE_NEW_LINES) ?: []) : []), fn($x) => $x > time() - 3600);
if (count($hits) >= 5) out(['ok' => false, 'error' => 'Слишком много заявок. Позвоните нам, пожалуйста.'], 429);

$clean = fn(string $k, int $max) => trim(mb_substr(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($_POST[$k] ?? '')) ?? '', 0, $max));
$name  = $clean('name', 80);
$note  = $clean('note', 300);
$page  = $clean('page', 200);
$phone = preg_replace('/\D+/', '', (string)($_POST['phone'] ?? ''));
if (strlen($phone) === 10) $phone = '7' . $phone; // поле формы хранит номер без кода страны, «+7» стоит перед ним
if ($name === '' || strlen($phone) !== 11 || !in_array($phone[0], ['7', '8'], true)) {
    out(['ok' => false, 'error' => 'Проверьте имя и номер телефона.'], 422);
}
$phone = '+7' . substr($phone, 1);

// Для CRM: название формы, полный адрес страницы с метками, откуда пришёл посетитель (всё это присылает assets/js/main.js)
$form = $clean('form', 80);
$url  = $clean('url', 1000);
$src  = ['referrer' => $clean('referrer', 500)];
foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $k) $src[$k] = $clean($k, 200);

// Запись в CSV (защита от формул в таблицах)
$safe = fn(string $v) => preg_match('/^[=+\-@\t]/', $v) ? "'" . $v : $v;
$csv = function_exists('leads_file') ? leads_file() : null;
if ($csv === null) {
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    $csv = $dir . '/leads.csv';
}
// время заявки по часам офиса, а не сервера
$when = isset($cfg['utc_offset']) ? gmdate('Y-m-d H:i:s', time() + (int)$cfg['utc_offset'] * 3600) : date('Y-m-d H:i:s');
$fh = @fopen($csv, 'ab');
if ($fh) {
    if (flock($fh, LOCK_EX)) { fputcsv($fh, [$when, $safe($name), $phone, $safe($note), $safe($page), $ip], ';'); flock($fh, LOCK_UN); }
    fclose($fh);
}
$hits[] = time();
@file_put_contents($rl, implode("\n", $hits));

$msg = "Новая заявка с сайта «{$cfg['brand']}»\nИмя: $name\nТелефон: $phone" . ($note !== '' ? "\nКомментарий: $note" : '') . "\nСтраница: $page";
if (!empty($cfg['lead_email'])) {
    @mail($cfg['lead_email'], '=?UTF-8?B?' . base64_encode('Заявка с сайта ' . $cfg['brand']) . '?=', $msg, "Content-Type: text/plain; charset=utf-8\r\n");
}
if (!empty($cfg['telegram_token']) && !empty($cfg['telegram_chat'])) {
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 4,
        'header' => 'Content-Type: application/x-www-form-urlencoded',
        'content' => http_build_query(['chat_id' => $cfg['telegram_chat'], 'text' => $msg])]]);
    @file_get_contents('https://api.telegram.org/bot' . $cfg['telegram_token'] . '/sendMessage', false, $ctx);
}
$done = ['ok' => true, 'message' => 'Заявка отправлена. Перезвоним в рабочее время.'];

// CRM prosale.kz: ещё один получатель, после всех прежних
$crmLib = dirname(__DIR__) . '/src/crm.php';
if (!is_file($crmLib) || !function_exists('fo_config')) out($done);
try { require_once $crmLib; if (crm_import()) $cfg = fo_config(); }      // адрес CRM, положенный файлом в папку данных
catch (Throwable $e) { out($done); }
if (trim((string)($cfg['crm_webhook'] ?? '')) === '') out($done);
$released = reply($done);
try {
    if (($crmUrl = crm_url($cfg)) === '') { crm_log($when, 0, $form, 'ОШИБКА: адрес CRM в настройках записан неверно, заявка в CRM не отправлена'); exit; }
    // Адрес страницы: CRM по нему определяет сайт, поэтому чужой домен (переводчик, копия страницы) заменяется своим
    $base = rtrim((string)($cfg['base_url'] ?? ''), '/');
    $host = fn(string $u) => preg_replace('~^www\.~', '', strtolower((string)parse_url($u, PHP_URL_HOST)));
    if ($url === '' || !preg_match('~^https?://~i', $url) || ($base !== '' && $host($url) !== $host($base))) {
        $qs = (string)parse_url($url, PHP_URL_QUERY);
        $url = $base . ($page !== '' && $page[0] === '/' ? $page : '/') . ($qs !== '' ? '?' . $qs : '');
    }
    // Подпись сайта: в названии формы и последней строкой текста, у каждой заявки
    $label = trim((string)($cfg['crm_label'] ?? ''));
    $form = $form !== '' ? $form : 'Заявка с сайта';
    $text = $note;
    if ($label !== '') { $form = $label . ': ' . $form; $text = ltrim($note . "\n" . 'Заявка с сайта ' . $label); }
    @set_time_limit(40);
    crm_send($crmUrl, ['phone' => $phone, 'name' => $name, 'message' => $text, 'form' => $form, 'page' => $url] + $src, $when, $released);
} catch (Throwable $e) {
    if (function_exists('crm_log')) crm_log($when, 0, $form, 'ОШИБКА: ' . $e->getMessage());
}
exit;
