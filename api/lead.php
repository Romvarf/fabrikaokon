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

$cfgFile = is_file(__DIR__ . '/config.php') ? __DIR__ . '/config.php' : dirname(__DIR__) . '/config.php';
$cfg = require $cfgFile;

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
$dir = is_dir(dirname(__DIR__) . '/data') ? dirname(__DIR__) . '/data' : __DIR__ . '/data';
if (!is_dir($dir)) @mkdir($dir, 0775, true);
if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
$fh = @fopen($dir . '/leads.csv', 'ab');
if ($fh) {
    if (flock($fh, LOCK_EX)) { fputcsv($fh, [date('Y-m-d H:i:s'), $safe($name), $phone, $safe($note), $safe($page), $ip], ';'); flock($fh, LOCK_UN); }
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
