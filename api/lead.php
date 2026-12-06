<?php
declare(strict_types=1);

/**
 * Приём заявок с форм сайта. Заявка записывается в data/leads.csv и, если в config.php
 * указаны lead_email или Telegram, отправляется менеджеру.
 */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function out(array $a, int $code = 200): never { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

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
out(['ok' => true, 'message' => 'Заявка отправлена. Перезвоним в рабочее время.']);
