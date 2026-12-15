<?php
declare(strict_types=1);

/**
 * Текстовый формат страниц: src/pages/*.txt. Один файл — несколько страниц.
 * Формат придуман, чтобы тексты можно было править без знания PHP.
 *
 *   @ /adres/stranicy/                 начало страницы
 *   d: Описание для поисковиков        поля: t, d, h1, n, sum, lead, art, price, kind, parent, date, area, chip
 *   facts: 0 ₸ = замер | 5 дней = срок    флаги: plain, noindex, hold (страница не публикуется)
 *   rel: /a/ /b/ /c/
 *
 *   # Заголовок раздела                обычный текст: абзацы, «- » список, «## » подзаголовок
 *   # cards | Заголовок | вводный текст        строки: Название :: Текст :: /ссылка/ :: иконка
 *   # specs | Заголовок                         строки: Параметр :: Значение
 *   # steps | Заголовок                         строки: Шаг :: Описание
 *   # table | Заголовок                         первая строка — шапка, ячейки через « :: », «> » — примечание
 *   # split | Заголовок | photo:имя | подпись   далее текст абзацами
 *   # gallery | Заголовок | вводный текст       строки: имяФото :: подпись
 *   # links | Заголовок                         строка с адресами через пробел
 *   # kids | Заголовок | вводный текст          карточки дочерних страниц
 *   # prices | Заголовок                        карточки цен на типовые окна
 *   # cta | Заголовок | Текст                   блок с кнопками заявки
 *
 *   ? Вопрос                           блок «Частые вопросы»; ответ — следующие строки
 *   Ответ
 *
 * В тексте: [слова](/adres/) — ссылка, **слова** — жирный, {p:pvc} {t:warranty} {phone} — подстановки из config.php.
 */

function pf_inline(string $s): string
{
    $s = preg_replace('~\[([^\]]+)\]\((/[^)\s]*|https?://[^)\s]+)\)~u', '<a href="$2">$1</a>', $s);
    $s = preg_replace('~\*\*(.+?)\*\*~u', '<strong>$1</strong>', $s);
    return $s;
}

/** Абзацы, списки и подзаголовки → HTML. */
function pf_prose(array $lines): string
{
    $h = ''; $list = [];
    $flush = function () use (&$h, &$list) { if ($list) { $h .= '<ul><li>' . implode('</li><li>', $list) . '</li></ul>'; $list = []; } };
    foreach ($lines as $l) {
        $l = trim($l);
        if ($l === '') { $flush(); continue; }
        if (str_starts_with($l, '- ')) { $list[] = pf_inline(substr($l, 2)); continue; }
        $flush();
        if (str_starts_with($l, '## ')) $h .= '<h3>' . pf_inline(substr($l, 3)) . '</h3>';
        elseif ($l[0] === '<') $h .= $l;
        else $h .= '<p>' . pf_inline($l) . '</p>';
    }
    $flush();
    return $h;
}

function pf_rows(array $lines): array
{
    $rows = [];
    foreach ($lines as $l) {
        $l = trim($l);
        if ($l === '' || $l[0] === '>') continue;
        $rows[] = array_map(fn($c) => pf_inline(trim($c)), explode(' :: ', $l));
    }
    return $rows;
}

function pf_block(string $head, array $lines): ?array
{
    $parts = array_map('trim', explode(' | ', $head));
    $types = ['cards', 'specs', 'steps', 'table', 'split', 'gallery', 'links', 'kids', 'prices', 'cta', 'posts', 'calc', 'contacts', 'sitemap'];
    $type = in_array($parts[0], $types, true) ? array_shift($parts) : 'p';
    $title = pf_inline($parts[0] ?? '');
    $a1 = $parts[1] ?? ''; $a2 = $parts[2] ?? '';
    switch ($type) {
        case 'p': return ['p', pf_inline($head), pf_prose($lines)];
        case 'cards':
            $rows = array_map(fn($r) => [$r[0], $r[1] ?? '', ($r[2] ?? '') !== '' ? $r[2] : null, ($r[3] ?? '') !== '' ? $r[3] : null], pf_rows($lines));
            return ['cards', $title, $rows, pf_inline($a1)];
        case 'specs': return ['specs', $title, array_map(fn($r) => [$r[0], $r[1] ?? ''], pf_rows($lines)), pf_inline($a1)];
        case 'steps': return ['steps', $title, array_map(fn($r) => [$r[0], $r[1] ?? ''], pf_rows($lines)), pf_inline($a1)];
        case 'table':
            $rows = pf_rows($lines);
            $note = '';
            foreach ($lines as $l) if (str_starts_with(trim($l), '> ')) $note = pf_inline(substr(trim($l), 2));
            return ['table', $title, array_shift($rows) ?? [], $rows, $note];
        case 'split': return ['split', $title, pf_prose($lines), $a1, $a2 !== '' ? $a2 : strip_tags($title)];
        case 'gallery': return ['gallery', $title, array_map(fn($r) => [$r[0], strip_tags($r[1] ?? '')], pf_rows($lines)), pf_inline($a1)];
        case 'links': return ['links', $title, preg_split('~\s+~', trim(implode(' ', $lines)), -1, PREG_SPLIT_NO_EMPTY), pf_inline($a1)];
        case 'kids': return ['kids', $title, pf_inline($a1)];
        case 'prices': return ['prices', $title, pf_inline($a1)];
        case 'cta': return ['cta', $title, pf_inline($a1 !== '' ? $a1 : trim(implode(' ', $lines)))];
        case 'posts': return ['posts', $title];
        default: return [$type];
    }
}

/** Разбор одного файла: [адрес => страница]. */
function pf_parse(string $text, string $file = ''): array
{
    $pages = []; $cur = null; $path = null;
    $mode = 'meta'; $head = null; $buf = []; $q = null;
    $close = function () use (&$cur, &$mode, &$head, &$buf, &$q) {
        if ($cur === null) return;
        if ($mode === 'block' && $head !== null) { $b = pf_block($head, $buf); if ($b) $cur['b'][] = $b; }
        if ($mode === 'faq' && $q !== null) $cur['faq'][] = [pf_inline($q), pf_inline(trim(implode(' ', array_map('trim', $buf))))];
        $head = null; $buf = []; $q = null;
    };
    foreach (preg_split('~\R~u', $text) as $n => $line) {
        $t = rtrim($line);
        if (str_starts_with($t, '@ ')) {
            $close();
            if ($cur !== null) $pages[$path] = $cur;
            $path = trim(substr($t, 2));
            if (isset($pages[$path])) throw new RuntimeException("Страница $path описана дважды ($file)");
            $cur = ['b' => []]; $mode = 'meta';
            continue;
        }
        if ($cur === null) continue;                                   // текст до первой страницы — комментарий
        if (str_starts_with($t, '# ')) { $close(); $mode = 'block'; $head = trim(substr($t, 2)); continue; }
        if (str_starts_with($t, '? ')) { $close(); $mode = 'faq'; $q = trim(substr($t, 2)); continue; }
        if ($mode === 'meta') {
            if (trim($t) === '') continue;
            if (!preg_match('~^([a-z0-9_]+):\s*(.*)$~u', $t, $m)) throw new RuntimeException("Не понимаю строку " . ($n + 1) . " в $file: $t");
            [$k, $v] = [$m[1], trim($m[2])];
            if ($k === 'facts') { $cur['facts'] = array_map(fn($x) => array_map('trim', explode(' = ', $x, 2)) + [1 => ''], explode(' | ', $v)); }
            elseif ($k === 'rel') $cur['rel'] = preg_split('~\s+~', $v, -1, PREG_SPLIT_NO_EMPTY);
            elseif (in_array($k, ['plain', 'noindex', 'hold', 'hidden'], true)) $cur[$k] = $v === '' ? true : $v;
            elseif (in_array($k, ['lead', 'sum'], true)) $cur[$k] = pf_inline($v);
            else $cur[$k] = $v;
            continue;
        }
        if (preg_match('~^rel:\s*(/.*)$~u', $t, $m)) { $cur['rel'] = preg_split('~\s+~', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY); continue; }   // rel: можно писать в конце страницы
        $buf[] = $t;
    }
    $close();
    if ($cur !== null) $pages[$path] = $cur;
    foreach ($pages as &$p) { if (empty($p['faq'])) unset($p['faq']); }
    return $pages;
}
