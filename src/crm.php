<?php
declare(strict_types=1);

/**
 * Отправка заявок в CRM prosale.kz.
 *
 * Адрес CRM задан в одном месте: config.php → crm_webhook. По этому адресу в CRM создаются заявки,
 * поэтому он секретный. Репозиторий публичный, в config.php значение пустое, а настоящее вписано
 * в админке («Настройки → Заявки») и лежит на сервере в settings.json папки данных.
 *
 * Заявку сюда передаёт api/lead.php после того, как сохранил её и отправил всем прежним получателям.
 * Любая ошибка CRM остаётся здесь: посетитель и остальные получатели её не замечают.
 * Каждая попытка записывается в prosale-forms.log папки данных: время, код ответа, форма, итог.
 */

const CRM_LOG = 'prosale-forms.log';
const CRM_UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

/** Адрес CRM из настроек: только https (и http для локальной проверки), иначе пусто — отправка выключена. */
function crm_url(array $cfg): string
{
    $u = trim((string)($cfg['crm_webhook'] ?? ''));
    return preg_match('~^https?://[^\s<>"\']+$~i', $u) ? $u : '';
}

/**
 * Первая настройка без входа в админку. Если в папке данных лежит файл crm-webhook.txt с адресом CRM,
 * адрес переносится в настройки (settings.json), а файл удаляется. Дальше адрес меняют в админке.
 * Файл с неверным адресом остаётся на месте, чтобы его можно было поправить.
 */
function crm_import(): bool
{
    $d = function_exists('store_dir') ? store_dir() : null;
    if ($d === null || !is_file($f = $d . '/crm-webhook.txt')) return false;
    $u = trim((string)preg_replace('~^\xEF\xBB\xBF~', '', (string)@file_get_contents($f)));
    if (!preg_match('~^https://[a-z0-9.-]+\.[a-z]{2,}/[^\s<>"\']+$~i', $u) || strlen($u) > 500) return false;
    $s = store_read('settings');
    $s['crm_webhook'] = $u;
    if (!store_write('settings', $s)) return false;
    @unlink($f);
    return true;
}

function crm_log_file(): ?string
{
    $d = function_exists('store_dir') ? store_dir(true) : null;
    return $d === null ? null : $d . '/' . CRM_LOG;
}

/** Строка журнала. Имени и телефона в журнале нет: заявка находится по времени в разделе «Заявки». */
function crm_log(string $when, int $code, string $form, string $note, float $sec = 0.0): void
{
    $f = crm_log_file();
    if ($f === null) return;
    $one = fn(string $s) => trim((string)preg_replace('~[\x00-\x1F\x7F|]+~u', ' ', $s));
    $line = implode(' | ', [$when, (string)$code, $one($form) !== '' ? $one($form) : 'без названия', mb_substr($one($note), 0, 300), number_format($sec, 1, ',', '') . ' с']) . "\n";
    if (@filesize($f) > 300000) {                       // журнал не растёт без конца: остаётся свежая треть
        $old = (string)@file_get_contents($f);
        $old = substr($old, -100000);
        @file_put_contents($f, substr($old, (int)strpos($old, "\n") + 1), LOCK_EX);
    }
    @file_put_contents($f, $line, FILE_APPEND | LOCK_EX);
}

/** Последние строки журнала, новые сверху: [время, код, форма, итог, длительность]. */
function crm_log_tail(int $n = 10): array
{
    $f = crm_log_file();
    if ($f === null || !is_file($f)) return [];
    $rows = [];
    foreach (array_slice(array_reverse(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []), 0, $n) as $l) {
        $p = array_map('trim', explode(' | ', $l));
        if (count($p) >= 4) $rows[] = $p + [4 => ''];
    }
    return $rows;
}

/**
 * POST в CRM. Возвращает код ответа (0 — ответа нет), тело, текст ошибки связи и длительность.
 * Исключений не бросает.
 */
function crm_post(string $url, array $data, int $timeout = 8): array
{
    $json = (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $t = microtime(true);
    $code = 0; $body = ''; $err = '';
    try {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => $timeout, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_USERAGENT => 'site-forms/1.0',
            ]);
            $r = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($r === false) $err = curl_error($ch) ?: 'ошибка curl ' . curl_errno($ch);
            else $body = (string)$r;
            curl_close($ch);
        } else {                                        // хостинг без curl: тот же запрос средствами PHP
            $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => $timeout, 'ignore_errors' => true, 'follow_location' => 0,
                'header' => "Content-Type: application/json\r\nAccept: application/json\r\nUser-Agent: site-forms/1.0", 'content' => $json]]);
            $r = @file_get_contents($url, false, $ctx);
            foreach ($http_response_header ?? [] as $h) if (preg_match('~^HTTP/\S+\s+(\d{3})~', $h, $m)) $code = (int)$m[1];
            if ($r === false) $err = (string)(error_get_last()['message'] ?? 'нет ответа');
            else $body = (string)$r;
        }
    } catch (Throwable $e) { $err = $e->getMessage(); }
    return ['code' => $code, 'body' => $body, 'err' => $err, 'sec' => microtime(true) - $t];
}

/** Что ответила CRM, одной строкой для журнала и админки. */
function crm_note(array $r): string
{
    $j = json_decode($r['body'], true);
    if ($r['code'] >= 200 && $r['code'] < 300) {
        if (is_array($j) && !empty($j['check'])) return 'связь есть, заявка не создавалась';
        return 'заявка создана' . (is_array($j) && isset($j['lead']) && is_scalar($j['lead']) ? ', номер в CRM ' . $j['lead'] : '');
    }
    if ($r['code'] === 0) return 'ОШИБКА: CRM не ответила' . ($r['err'] !== '' ? ' (' . $r['err'] . ')' : '');
    $why = is_array($j) && is_string($j['error'] ?? null) ? $j['error'] : trim(mb_substr(strip_tags($r['body']), 0, 120));
    if ($r['code'] === 403) $why = 'неверный адрес CRM' . ($why !== '' ? ': ' . $why : '');
    return 'ОШИБКА: ' . ($why !== '' ? $why : 'код ' . $r['code']);
}

/**
 * Отправить заявку. $lead: phone, name, message, form, page, referrer и метки utm_*; пустые поля не передаются.
 * $retry — повторить один раз, если CRM не ответила или ответила ошибкой сервера (когда посетитель уже не ждёт).
 */
function crm_send(string $url, array $lead, string $when, bool $retry = false): bool
{
    $data = [];
    foreach (array_merge(['phone', 'name', 'message', 'form', 'page'], CRM_UTM, ['referrer']) as $k) {
        $v = trim((string)($lead[$k] ?? ''));
        if ($v !== '') $data[$k] = $v;
    }
    $form = (string)($data['form'] ?? '');
    for ($try = 1; ; $try++) {
        $r = crm_post($url, $data);
        $ok = $r['code'] >= 200 && $r['code'] < 300;
        crm_log($when, $r['code'], $form, crm_note($r) . ($try > 1 ? ' (повторная отправка)' : ''), $r['sec']);
        if ($ok || !$retry || $try >= 2 || ($r['code'] !== 0 && $r['code'] < 500)) return $ok;
        sleep(2);
    }
}

/** Проверка связи без создания заявки: CRM отвечает {"ok":true,"check":true}. */
function crm_check(string $url, string $when): array
{
    $r = crm_post($url, ['test' => 1]);
    $j = json_decode($r['body'], true);
    $ok = $r['code'] >= 200 && $r['code'] < 300 && is_array($j) && !empty($j['ok']);
    crm_log($when, $r['code'], 'Проверка связи из админки', crm_note($r), $r['sec']);
    return ['ok' => $ok, 'code' => $r['code'], 'note' => crm_note($r)];
}
