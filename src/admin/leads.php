<?php
declare(strict_types=1);

/** Админка: заявки с форм сайта. Сами заявки лежат в leads.csv хранилища, статусы и заметки — в leads.json. */

const ADM_LEAD_ST = ['' => 'Новая', 'work' => 'В работе', 'done' => 'Завершена', 'lost' => 'Отказ'];

function adm_leads_new(): int
{
    static $n = null;
    if ($n !== null) return $n;
    $meta = store_read('leads');
    $n = 0;
    foreach (leads_all() as $l) if (($meta[$l['id']]['s'] ?? '') === '') $n++;
    return $n;
}

function adm_p_leads(): never
{
    $meta = store_read('leads');
    $all = leads_all();
    $f = (string)($_GET['f'] ?? '');
    $cnt = ['all' => count($all), '' => 0, 'work' => 0, 'done' => 0, 'lost' => 0];
    foreach ($all as $l) $cnt[$meta[$l['id']]['s'] ?? '']++;
    $tabs = '';
    foreach (['all' => 'Все', 'new' => 'Новые', 'work' => 'В работе', 'done' => 'Завершённые', 'lost' => 'Отказ'] as $k => $name) {
        $n = $cnt[$k === 'new' ? '' : $k];
        $tabs .= '<a class="tab' . (($f === '' ? 'all' : $f) === $k ? ' is-cur' : '') . '" href="' . e(adm_url('leads', $k === 'all' ? [] : ['f' => $k])) . '">' . $name . ' <small>' . $n . '</small></a>';
    }
    $h = '';
    foreach ($all as $l) {
        $s = (string)($meta[$l['id']]['s'] ?? '');
        if ($f !== '' && $f !== 'all' && $s !== ($f === 'new' ? '' : $f)) continue;
        $digits = preg_replace('~\D~', '', $l['phone']);
        $opts = '';
        foreach (ADM_LEAD_ST as $k => $name) $opts .= '<option value="' . $k . '"' . ($k === $s ? ' selected' : '') . '>' . $name . '</option>';
        $ts = strtotime($l['date']);
        $h .= '<article class="lead lead-' . ($s === '' ? 'new' : $s) . '" data-lead="' . e($l['id']) . '">'
            . '<div class="lead-h"><b>' . e($l['name']) . '</b><time>' . e($ts ? date('d.m.Y H:i', $ts) : $l['date']) . '</time></div>'
            . '<p class="lead-p"><a class="btn btn-a btn-s" href="tel:' . e($l['phone']) . '">' . icon('phone') . '<span>' . e((string)preg_replace('~^\+7(\d{3})(\d{3})(\d{2})(\d{2})$~', '+7 ($1) $2-$3-$4', $l['phone'])) . '</span></a>'
            . '<a class="btn btn-o btn-s" href="https://wa.me/' . e($digits) . '" target="_blank" rel="noopener">' . icon('wa') . '<span>WhatsApp</span></a></p>'
            . ($l['note'] !== '' ? '<p class="lead-n">' . e($l['note']) . '</p>' : '')
            . ($l['page'] !== '' ? '<p class="lead-s">Со страницы: ' . e(mb_strimwidth($l['page'], 0, 90, '…')) . '</p>' : '')
            . '<div class="lead-f"><label><span class="vh">Статус</span><select data-lead-s>' . $opts . '</select></label>'
            . '<label class="lead-c"><span class="vh">Заметка</span><input type="text" data-lead-c maxlength="300" placeholder="Заметка: когда перезвонить, что решили" value="' . e((string)($meta[$l['id']]['c'] ?? '')) . '"></label></div></article>';
    }
    $export = '<form method="post" action="' . e(adm_act('leads.export')) . '">' . adm_csrf_field() . adm_btn('Скачать таблицей', 'btn-o', 'load') . '</form>';
    adm_layout('Заявки', adm_head('Заявки', 'Заявки с форм сайта. Статус и заметка сохраняются сразу.', $all ? $export : '')
        . '<nav class="tabs-h">' . $tabs . '</nav>'
        . ($h !== '' ? '<div class="leads">' . $h . '</div>' : '<div class="card"><p class="sub">' . ($all ? 'В этом списке заявок нет.' : 'Заявок пока нет. Они появятся здесь, когда посетитель отправит форму на сайте.') . '</p></div>'), 'leads');
}

function adm_a_leads_set(): never
{
    $in = adm_body();
    $id = (string)($in['id'] ?? '');
    if (!preg_match('~^[a-f0-9]{12}$~', $id)) adm_json(['ok' => false, 'error' => 'Заявка не найдена'], 404);
    $meta = store_read('leads');
    $row = $meta[$id] ?? [];
    if (array_key_exists('s', $in) && isset(ADM_LEAD_ST[(string)$in['s']])) $row['s'] = (string)$in['s'];
    if (array_key_exists('c', $in)) $row['c'] = mb_substr(adm_clean($in['c']), 0, 300);
    $row['ts'] = time();
    $meta[$id] = $row;
    store_write('leads', $meta, false);
    adm_json(['ok' => true]);
}

/** Выгрузка заявок: CSV с разделителем «;» и меткой UTF-8, открывается в Excel двойным щелчком. */
function adm_a_leads_export(): never
{
    $meta = store_read('leads');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="zayavki-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    $safe = fn(string $v) => preg_match('/^[=+\-@\t]/', $v) ? "'" . $v : $v;
    fputcsv($out, ['Дата', 'Имя', 'Телефон', 'Комментарий', 'Страница', 'Статус', 'Заметка'], ';', '"', '\\');
    foreach (leads_all() as $l) {
        $m = $meta[$l['id']] ?? [];
        fputcsv($out, [$l['date'], $safe($l['name']), (string)preg_replace('~^\+7(\d{3})(\d{3})(\d{2})(\d{2})$~', '+7 ($1) $2-$3-$4', $l['phone']), $safe($l['note']), $safe($l['page']), ADM_LEAD_ST[$m['s'] ?? ''] ?? '', $safe((string)($m['c'] ?? ''))], ';', '"', '\\');
    }
    fclose($out);
    exit;
}
