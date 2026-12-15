<?php
declare(strict_types=1);

/**
 * Админка: SEO-модуль. Мета-теги всех страниц, проверка, переадресации, robots.txt, sitemap.xml,
 * коды подтверждения и счётчики, журнал адресов «не найдено».
 * Настройки модуля лежат в seo.json и redirects.json хранилища.
 */

/** Текст так, как его увидит поисковик: подстановки выполнены, теги убраны. */
function adm_plain_text(string $s): string
{
    return trim(html_entity_decode(strip_tags(tpl($s)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** Все внутренние ссылки в полях страницы: адреса без якорей и параметров. */
function adm_links_of(array $p): array
{
    $out = [];
    $scan = ['lead' => $p['lead'] ?? '', 'b' => $p['b'] ?? [], 'faq' => $p['faq'] ?? [], 'rel' => $p['rel'] ?? [], 'about' => $p['about'] ?? ''];
    array_walk_recursive($scan, function ($v) use (&$out) {
        if (!is_string($v) || $v === '') return;
        if (preg_match('~^/[a-z0-9/_-]*/$~', $v)) { $out[$v] = 1; return; }
        if (str_contains($v, 'href="/') && preg_match_all('~href="(/[^"#?]*)~', $v, $m)) foreach ($m[1] as $h) $out[$h] = 1;
    });
    return array_keys($out);
}

/**
 * Проверка сайта. Возвращает группы замечаний: [key, level (err|warn|info), title, hint, items [[адрес, пояснение]]].
 */
function adm_seo_issues(): array
{
    global $FO;
    static $memo = null;
    if ($memo !== null) return $memo;
    $g = [];
    $add = function (string $key, string $level, string $title, string $hint, array $items) use (&$g) { if ($items) $g[] = compact('key', 'level', 'title', 'hint', 'items'); };
    $tl = []; $dl = []; $hl = [];
    $longT = []; $shortT = []; $noD = []; $longD = []; $shortD = []; $noidx = []; $broken = [];
    foreach ($FO['pages'] as $path => $p) {
        if (!empty($p['file'])) continue;
        if (!empty($p['noindex'])) { $noidx[] = [$path, (string)$p['n']]; continue; }
        $t = adm_plain_text((string)($p['t'] ?? '')); $d = adm_plain_text((string)($p['d'] ?? '')); $h = adm_plain_text((string)$p['h1']);
        $tl[mb_strtolower($t)][] = $path; $hl[mb_strtolower($h)][] = $path;
        if ($d !== '') $dl[mb_strtolower($d)][] = $path;
        $n = mb_strlen($t);
        if ($n > 75) $longT[] = [$path, $n . ' зн.: ' . $t]; elseif ($n < 25) $shortT[] = [$path, $n . ' зн.: ' . $t];
        $n = mb_strlen($d);
        if ($n === 0) $noD[] = [$path, (string)$p['n']]; elseif ($n > 200) $longD[] = [$path, $n . ' зн.']; elseif ($n < 70) $shortD[] = [$path, $n . ' зн.: ' . $d];
        foreach (adm_links_of($p) as $l) if (!page($l) && !preg_match('~^/(assets|api|media)/~', $l) && !fo_redirect($l)) $broken[] = [$path, 'ссылка на ' . $l];
    }
    $dups = function (array $map): array {
        $out = [];
        foreach ($map as $text => $paths) if (count($paths) > 1) foreach ($paths as $p) $out[] = [$p, 'как у ' . implode(', ', array_slice(array_diff($paths, [$p]), 0, 2))];
        return $out;
    };
    $add('dup-t', 'err', 'Одинаковый title у разных страниц', 'Поисковик не поймёт, какую из страниц показывать. Сделайте заголовки разными.', $dups($tl));
    $add('dup-d', 'warn', 'Одинаковое описание у разных страниц', 'Описание (description) должно быть своим у каждой страницы.', $dups($dl));
    $add('dup-h', 'warn', 'Одинаковый заголовок H1', 'Две страницы с одним H1 конкурируют между собой в поиске.', $dups($hl));
    $add('no-d', 'warn', 'Нет описания', 'Без description поисковик сам выберет кусок текста для сниппета.', $noD);
    $add('long-t', 'info', 'Длинный title', 'В выдаче помещается около 60–70 знаков, остальное обрежется.', $longT);
    $add('short-t', 'info', 'Короткий title', 'В заголовке есть место для уточнения: город, цена, срок.', $shortT);
    $add('long-d', 'info', 'Длинное описание', 'В сниппете видно около 160 знаков.', $longD);
    $add('short-d', 'info', 'Короткое описание', 'Опишите в 120–160 знаках, что человек получит на странице.', $shortD);
    $add('broken', 'warn', 'Ссылки на страницы, которых нет', 'На сайте такие ссылки показываются обычным текстом. Исправьте адрес или поставьте переадресацию.', $broken);

    // переадресации
    $rb = [];
    foreach (fo_redirects() as $r) {
        $to = (string)$r['to'];
        if (isset($FO['pages'][$r['from']])) $rb[] = [$r['from'], 'переадресация закрывает существующую страницу'];
        elseif ($to !== '' && $to[0] === '/' && !page(fo_norm_path($to)) && !preg_match('~^/(assets|media)/~', $to)) $rb[] = [$r['from'], 'ведёт на ' . $to . ', а такой страницы нет'];
        elseif ($to !== '' && $to[0] === '/' && fo_redirect($to)) $rb[] = [$r['from'], 'цепочка: ' . $to . ' тоже переадресуется'];
    }
    $add('redir', 'warn', 'Переадресации с ошибкой', 'Проверьте их в разделе «Переадресации».', $rb);

    $seo = store_read('seo');
    $robots = (string)($seo['robots'] ?? '');
    if ($robots !== '' && preg_match('~^\s*Disallow:\s*/\s*$~mi', $robots)) $add('robots', 'err', 'robots.txt закрывает весь сайт', 'В файле есть строка «Disallow: /». Поисковики не будут обходить сайт.', [['/robots.txt', 'проверьте раздел «robots.txt»']]);
    if (empty($seo['verify']['google']) && empty($seo['verify']['yandex'])) $add('verify', 'info', 'Сайт не подтверждён в поисковых кабинетах', 'Добавьте коды Google Search Console и Яндекс Вебмастера в разделе «Коды и счётчики».', [['/', 'нет кодов подтверждения']]);
    if (metrika_id($seo) === '' && empty($seo['ga']) && trim((string)($seo['head'] ?? '') . (string)($seo['body'] ?? '')) === '') $add('count', 'info', 'Нет счётчика посещаемости', 'Подключите Яндекс Метрику или Google Analytics в разделе «Коды и счётчики».', [['/', 'счётчик не подключён']]);
    $add('noindex', 'info', 'Закрыты от поиска (noindex)', 'Эти страницы не попадут в выдачу и в sitemap.xml. Обычно так и должно быть для служебных страниц.', $noidx);
    $held = [];
    foreach ($FO['hold'] as $path) $held[] = [$path, (string)($FO['raw'][$path]['h1'] ?? '')];
    $add('hold', 'info', 'Сняты с публикации', 'Посетители и поисковики видят «Страница не найдена».', $held);
    return $memo = $g;
}

function adm_p_seo(): never
{
    $t = (string)($_GET['t'] ?? 'meta');
    $tabs = ['meta' => 'Мета-теги', 'audit' => 'Проверка', 'redirects' => 'Переадресации', 'robots' => 'robots.txt', 'sitemap' => 'Sitemap', 'codes' => 'Коды и счётчики', '404' => 'Ошибки 404'];
    if (!isset($tabs[$t])) $t = 'meta';
    $fn = ['meta' => 'adm_seo_meta', 'audit' => 'adm_seo_audit', 'redirects' => 'adm_seo_redirects', 'robots' => 'adm_seo_robots', 'sitemap' => 'adm_seo_sitemap', 'codes' => 'adm_seo_codes', '404' => 'adm_seo_404'][$t];
    adm_layout('SEO', adm_head('SEO', 'Всё, что влияет на то, как сайт выглядит в Google и Яндексе.') . adm_tabs($tabs, $t, 'seo') . $fn(), 'seo', ['wide' => $t === 'meta']);
}

/** Таблица мета-тегов: title, description и H1 всех страниц, правка на месте. */
function adm_seo_meta(): string
{
    global $FO;
    $rows = []; $secs = [];
    $t = adm_tree();
    foreach ($t['order'] as $path) {                      // порядок как в структуре сайта: раздел, за ним его страницы
        $p = $FO['pages'][$path] ?? null;
        if ($p === null || !empty($p['file'])) continue;
        $raw = $FO['raw'][$path] ?? [];
        $top = adm_top($path);
        if ($top === $path && !empty($t['kids'][$path])) $secs[$path] = (string)$p['n'];
        // [адрес, название, свой title, своё описание, H1, title на сайте, описание на сайте, цепочка родителей, noindex, главный запрос, раздел]
        $rows[] = [$path, (string)$p['n'], (string)($raw['t'] ?? ''), (string)($raw['d'] ?? ''), (string)$p['h1'], (string)$p['t'], (string)($p['d'] ?? ''), implode(' › ', array_column(adm_chain($path), 1)), !empty($p['noindex']) ? 1 : 0, (string)($p['key'] ?? ''), $top];
    }
    $sopts = '<option value="">Весь сайт</option>';
    foreach ($secs as $sp => $sn) $sopts .= '<option value="' . e($sp) . '">' . e($sn) . '</option>';
    $tpl = adm_lists()['tpl'];
    return '<div class="card flt"><label class="srch">' . adm_icon('search') . '<input type="search" id="mt-q" placeholder="Страница, заголовок или адрес" autocomplete="off" aria-label="Поиск"></label>'
        . '<select id="mt-s" aria-label="Раздел">' . $sopts . '</select>'
        . '<select id="mt-f" aria-label="Что показать"><option value="">Все страницы</option><option value="bad">С замечаниями</option><option value="auto">Title подставлен автоматически</option><option value="nod">Описание не задано отдельно</option></select></div>'
        . '<div class="card"><p class="cnt" id="mt-n"></p><div id="mt-l" class="mt-l"></div><button class="btn btn-o btn-w" type="button" id="mt-m" hidden>Показать ещё</button>'
        . '<p class="sub mt">Title: лучше 45–65 знаков. Description: 120–160. Подстановки вида {p:pvc} и {t:warranty} заменяются ценами и сроками из настроек.</p></div>'
        . adm_data('meta-data', ['rows' => $rows, 'tpl' => $tpl]);
}

function adm_seo_audit(): string
{
    $groups = adm_seo_issues();
    if (!$groups) return '<div class="card"><p class="ok-big">' . adm_icon('check') . 'Замечаний нет.</p></div>';
    $names = ['err' => 'Важно', 'warn' => 'Стоит исправить', 'info' => 'К сведению'];
    $h = '';
    foreach ($groups as $g) {
        $items = '';
        foreach (array_slice($g['items'], 0, 60) as [$path, $text]) {
            $href = $path === '/robots.txt' ? adm_url('seo', ['t' => 'robots']) : ($g['key'] === 'redir' ? adm_url('seo', ['t' => 'redirects']) : (in_array($g['key'], ['verify', 'count'], true) ? adm_url('seo', ['t' => 'codes']) : adm_url('page', ['path' => $path, 'tab' => in_array($g['key'], ['broken', 'hold'], true) ? 'content' : 'seo'])));
            $items .= '<a class="row row-s" href="' . e($href) . '"><span class="row-t"><b class="mono">' . e($path) . '</b><small>' . e($text) . '</small></span>' . adm_icon('arrow', 'row-a') . '</a>';
        }
        if (count($g['items']) > 60) $items .= '<p class="sub">И ещё ' . (count($g['items']) - 60) . '.</p>';
        $h .= '<details class="card aud aud-' . $g['level'] . '"' . ($g['level'] === 'err' ? ' open' : '') . '><summary><span class="tag tag-' . $g['level'] . '">' . $names[$g['level']] . '</span><span class="aud-t"><b>' . e($g['title']) . '</b><small>' . e($g['hint']) . '</small></span><b class="aud-n">' . count($g['items']) . '</b></summary><div class="rows">' . $items . '</div></details>';
    }
    return $h;
}

function adm_seo_redirects(): string
{
    $list = fo_redirects();
    $rows = '';
    foreach ($list as $i => $r) {
        $rows .= '<li><span class="rd"><b class="mono">' . e($r['from']) . '</b>' . adm_icon('arrow') . '<span class="mono">' . e($r['to']) . '</span><small>' . (int)($r['code'] ?? 301) . (!empty($r['auto']) ? ' · после смены адреса' : '') . '</small></span>'
            . '<form method="post" action="' . e(adm_act('seo.redirect.del')) . '" data-confirm="Убрать переадресацию с ' . e($r['from']) . '?">' . adm_csrf_field() . '<input type="hidden" name="from" value="' . e($r['from']) . '"><button class="ib" type="submit" aria-label="Удалить">' . adm_icon('trash') . '</button></form></li>';
    }
    $from = (string)($_GET['from'] ?? '');
    return '<section class="card"><h2>Новая переадресация</h2><form method="post" action="' . e(adm_act('seo.redirect.add')) . '" class="fs fs-3">' . adm_csrf_field()
        . adm_field('Откуда', adm_input('from', $from, ['required' => true, 'placeholder' => '/staryj-adres/', 'spellcheck' => 'false', 'autocapitalize' => 'none', 'class' => 'mono']), 'Адрес на этом сайте, которого больше нет.')
        . adm_field('Куда', adm_input('to', '', ['required' => true, 'placeholder' => '/novyj-adres/', 'list' => 'dl-pages', 'spellcheck' => 'false', 'autocapitalize' => 'none', 'class' => 'mono']), 'Страница сайта или полный адрес https://…')
        . adm_field('Тип', '<select name="code"><option value="301">301 — навсегда</option><option value="302">302 — временно</option></select>')
        . adm_btn('Добавить', 'btn-a', 'plus') . '</form>' . adm_pages_datalist() . '</section>'
        . '<section class="card"><h2>Действующие переадресации</h2>' . ($rows !== '' ? '<ul class="log log-b">' . $rows . '</ul>' : '<p class="sub">Переадресаций пока нет. Они нужны, когда страница сменила адрес или удалена, а в поиске и на других сайтах остались старые ссылки.</p>') . '</section>'
        . '<details class="card"><summary><h2>Добавить списком</h2></summary><form method="post" action="' . e(adm_act('seo.redirect.add')) . '" class="fs">' . adm_csrf_field()
        . adm_field('Каждая пара с новой строки: откуда и куда через пробел', adm_area('bulk', '', ['rows' => 6, 'class' => 'mono', 'placeholder' => "/staryj-adres/ /novyj-adres/\n/eshche-odin/ /ceny/", 'spellcheck' => 'false']))
        . adm_btn('Добавить все', 'btn-o', 'plus') . '</form></details>';
}

function adm_pages_datalist(): string
{
    global $FO;
    $o = '';
    foreach ($FO['pages'] as $path => $p) if (empty($p['file'])) $o .= '<option value="' . e($path) . '">' . e((string)$p['n']) . '</option>';
    return '<datalist id="dl-pages">' . $o . '</datalist>';
}

function adm_a_redirect_add(): never
{
    global $FO;
    fo_boot('web');
    $pairs = [];
    if (trim((string)($_POST['bulk'] ?? '')) !== '') {
        foreach (preg_split('~\R~u', (string)$_POST['bulk']) as $line) { $x = preg_split('~[\s;,]+~', trim($line), -1, PREG_SPLIT_NO_EMPTY); if (count($x) >= 2) $pairs[] = [$x[0], $x[1], 301]; }
    } else $pairs[] = [(string)($_POST['from'] ?? ''), (string)($_POST['to'] ?? ''), (int)($_POST['code'] ?? 301)];
    $list = fo_redirects();
    $added = 0; $errs = [];
    foreach ($pairs as [$from, $to, $code]) {
        $from = fo_norm_path(adm_clean($from)); $to = adm_clean($to);
        if ($to === '' || !preg_match('~^(/|https?://)~i', $to)) { $errs[] = e($from) . ': адрес «куда» должен начинаться с / или https://'; continue; }
        $own = rtrim((string)cfg('base_url'), '/');
        if ($own !== '' && str_starts_with($to, $own . '/')) $to = substr($to, strlen($own));
        if ($to[0] === '/') $to = preg_match('~[?#]~', $to) ? $to : fo_norm_path($to);
        if ($from === '/' || preg_match('~^/(admin|api|assets|media)(/|$)~', $from)) { $errs[] = e($from) . ': с этого адреса переадресацию ставить нельзя'; continue; }
        if ($from === $to) { $errs[] = e($from) . ': адрес ведёт сам на себя'; continue; }
        // без цепочек: если «куда» само переадресуется, ведём сразу на конечный адрес; старые правила, что вели на «откуда», тоже
        $map = array_column($list, 'to', 'from');
        $seen = [$from => 1];
        for ($i = 0; $i < 10 && isset($map[$to]); $i++) {
            if (isset($seen[$map[$to]])) { $errs[] = e($from) . ': получится петля с уже существующей переадресацией'; continue 2; }
            $seen[$to] = 1;
            $to = (string)$map[$to];
        }
        $list = array_values(array_filter($list, fn($r) => $r['from'] !== $from));
        foreach ($list as &$r) if ($r['to'] === $from) $r['to'] = $to;
        unset($r);
        $list = array_values(array_filter($list, fn($r) => $r['from'] !== $r['to']));
        $list[] = ['from' => $from, 'to' => $to, 'code' => $code === 302 ? 302 : 301, 'ts' => time()];
        $added++;
        if (isset($FO['pages'][$from])) $errs[] = e($from) . ': по этому адресу есть страница, теперь её закрывает переадресация';
    }
    if ($added) { store_write('redirects', $list); cache_clear(); adm_log('Добавлена переадресация' . ($added > 1 ? ' (' . $added . ')' : '')); adm_flash('Добавлено: ' . $added . '.'); }
    foreach ($errs as $e) adm_flash($e, 'err');
    adm_redirect(adm_url('seo', ['t' => 'redirects']));
}

function adm_a_redirect_del(): never
{
    $from = (string)($_POST['from'] ?? '');
    store_write('redirects', array_values(array_filter(fo_redirects(), fn($r) => $r['from'] !== $from)));
    adm_log('Убрана переадресация');
    adm_flash('Переадресация убрана.');
    adm_redirect(adm_url('seo', ['t' => 'redirects']));
}

function adm_seo_robots(): string
{
    $own = trim((string)(store_read('seo')['robots'] ?? ''));
    return '<section class="card"><h2>robots.txt</h2><p class="sub">Файл подсказывает поисковым роботам, что обходить не нужно. ' . ($own === '' ? 'Сейчас работает стандартный вариант.' : 'Сейчас работает ваш вариант.') . ' <a href="/robots.txt" target="_blank" rel="noopener">Открыть файл</a></p>'
        . '<form method="post" action="' . e(adm_act('seo.robots')) . '" class="fs">' . adm_csrf_field()
        . adm_field('Содержимое', adm_area('robots', $own !== '' ? $own : rtrim(robots_default()), ['rows' => 14, 'class' => 'mono', 'spellcheck' => 'false']), 'Строка «Disallow: /» без продолжения закроет от поиска весь сайт.')
        . '<div class="btns">' . adm_btn('Сохранить', 'btn-a', 'check') . ($own !== '' ? adm_btn('Вернуть стандартный', 'btn-o', 'undo', ['name' => 'reset', 'value' => '1']) : '') . '</div></form></section>';
}

function adm_a_seo_robots(): never
{
    $seo = store_read('seo');
    $txt = trim(str_replace(["\r\n", "\r"], "\n", (string)($_POST['robots'] ?? '')));
    if (!empty($_POST['reset']) || $txt === trim(robots_default())) { unset($seo['robots']); adm_flash('Работает стандартный robots.txt.'); }
    else { $seo['robots'] = mb_substr($txt, 0, 20000); adm_flash('robots.txt сохранён.' . (preg_match('~^\s*Disallow:\s*/\s*$~mi', $txt) ? ' Внимание: строка «Disallow: /» закрывает весь сайт от поиска.' : '')); }
    store_write('seo', $seo);
    adm_log('Изменён robots.txt');
    adm_redirect(adm_url('seo', ['t' => 'robots']));
}

function adm_seo_sitemap(): string
{
    global $FO;
    $in = 0; $out = [];
    foreach ($FO['pages'] as $path => $p) {
        if (!empty($p['file'])) continue;
        if (in_sitemap($p)) { $in++; continue; }
        $out[] = [$path, !empty($p['noindex']) ? 'закрыта от поиска (noindex)' : (!empty($p['nositemap']) ? 'исключена вручную' : 'canonical ведёт на другой адрес')];
    }
    $ex = '';
    foreach ($out as [$path, $why]) $ex .= '<a class="row row-s" href="' . e(adm_url('page', ['path' => $path, 'tab' => 'seo'])) . '"><span class="row-t"><b class="mono">' . e($path) . '</b><small>' . e($why) . '</small></span>' . adm_icon('arrow', 'row-a') . '</a>';
    $url = abs_url('/sitemap.xml');
    return '<section class="card"><h2>sitemap.xml</h2><p class="sub">Карта сайта для поисковиков собирается сама: новые и изменённые страницы попадают в неё сразу, закрытые от поиска — исключаются.</p>'
        . '<div class="tiles tiles-2"><div class="tile"><b>' . $in . '</b><span>адресов в карте</span></div><div class="tile"><b>' . count($out) . '</b><span>исключено</span></div></div>'
        . '<p><a class="btn btn-o" href="/sitemap.xml" target="_blank" rel="noopener">' . adm_icon('eye') . '<span>Открыть sitemap.xml</span></a></p>'
        . '<p class="sub">Адрес для кабинетов поисковиков: <b class="mono">' . e($url) . '</b>. В Google Search Console его добавляют в разделе «Файлы Sitemap», в Яндекс Вебмастере — «Индексирование → Файлы Sitemap».</p></section>'
        . ($ex !== '' ? '<section class="card"><h2>Не входят в карту</h2><div class="rows">' . $ex . '</div><p class="sub mt">Исключить страницу вручную можно в её редакторе, на вкладке SEO.</p></section>' : '');
}

function adm_seo_codes(): string
{
    $s = store_read('seo');
    $photos = '<option value="">Стандартная картинка сайта</option>';
    foreach (adm_lists()['photos'] as $ph) $photos .= '<option value="photo:' . e($ph['n']) . '"' . (($s['og_img'] ?? '') === 'photo:' . $ph['n'] ? ' selected' : '') . '>' . e($ph['n']) . ($ph['own'] ? ' (загружено)' : '') . '</option>';
    return '<form method="post" action="' . e(adm_act('seo.codes')) . '">' . adm_csrf_field()
        . '<section class="card fs"><h2>Подтверждение прав на сайт</h2><p class="sub">Кабинеты поисковиков дают мета-тег для проверки. Вставьте сюда тег целиком или только код из него.</p>'
        . adm_field('Google Search Console', adm_input('google', (string)($s['verify']['google'] ?? ''), ['spellcheck' => 'false', 'class' => 'mono', 'placeholder' => 'код из тега google-site-verification']))
        . adm_field('Яндекс Вебмастер', adm_input('yandex', (string)($s['verify']['yandex'] ?? ''), ['spellcheck' => 'false', 'class' => 'mono', 'placeholder' => 'код из тега yandex-verification'])) . '</section>'
        . '<section class="card fs"><h2>Счётчики</h2>'
        . adm_field('Яндекс Метрика: номер счётчика', adm_input('metrika', metrika_id($s), ['inputmode' => 'numeric', 'class' => 'mono', 'placeholder' => 'например, 12345678']), 'Код счётчика стоит в начале всех страниц сайта, с вебвизором и картой кликов. Чтобы убрать счётчик, сотрите номер и сохраните.')
        . adm_field('Google Analytics 4: идентификатор', adm_input('ga', (string)($s['ga'] ?? ''), ['spellcheck' => 'false', 'class' => 'mono', 'placeholder' => 'G-XXXXXXXXXX'])) . '</section>'
        . '<section class="card fs"><h2>Картинка для соцсетей и мессенджеров</h2><p class="sub">Показывается, когда ссылкой на сайт делятся в WhatsApp, Telegram и соцсетях. У страницы может быть своя картинка: она задаётся в редакторе страницы, на вкладке SEO.</p>'
        . adm_field('Картинка по умолчанию', '<select name="og_img">' . $photos . '</select>', 'Свои снимки загружаются в разделе «Фото».') . '</section>'
        . '<details class="card fs"' . (trim((string)($s['head'] ?? '') . (string)($s['body'] ?? '')) !== '' ? ' open' : '') . '><summary><h2>Свой код на всех страницах</h2></summary><p class="sub">Для пикселей, чатов и других сервисов. Код вставляется как есть: ошибка в нём может сломать страницу, поэтому вставляйте только то, что дал сам сервис.</p>'
        . adm_field('В &lt;head&gt;', adm_area('head', (string)($s['head'] ?? ''), ['rows' => 5, 'class' => 'mono', 'spellcheck' => 'false']))
        . adm_field('Перед &lt;/body&gt;', adm_area('body', (string)($s['body'] ?? ''), ['rows' => 5, 'class' => 'mono', 'spellcheck' => 'false'])) . '</details>'
        . '<div class="save">' . adm_btn('Сохранить', 'btn-a', 'check') . '</div></form>';
}

function adm_a_seo_codes(): never
{
    $s = store_read('seo');
    // из вставленного мета-тега берём только значение content
    $code = function (string $v): string {
        $v = trim($v);
        if (preg_match('~content\s*=\s*["\']([^"\']+)~i', $v, $m)) $v = $m[1];
        return (string)preg_replace('~[^A-Za-z0-9_\-=.]~', '', $v);
    };
    $s['verify'] = array_filter(['google' => $code((string)($_POST['google'] ?? '')), 'yandex' => $code((string)($_POST['yandex'] ?? ''))]);
    // номер как в config.php отдельно не храним; свой номер или пустая строка («счётчик убран») перекрывают config.php
    $s['metrika'] = (string)preg_replace('~\D~', '', (string)($_POST['metrika'] ?? ''));
    if ($s['metrika'] === metrika_id([])) unset($s['metrika']);
    $ga = strtoupper(trim((string)($_POST['ga'] ?? '')));
    $s['ga'] = preg_match('~^(G|UA|AW)-[A-Z0-9-]{4,20}$~', $ga) ? $ga : '';
    $s['head'] = trim(str_replace("\r\n", "\n", (string)($_POST['head'] ?? '')));
    $s['body'] = trim(str_replace("\r\n", "\n", (string)($_POST['body'] ?? '')));
    $s['og_img'] = adm_clean($_POST['og_img'] ?? '');
    if ($s['og_img'] !== '' && !adm_og_make($s['og_img'])) { adm_flash('Картинку для соцсетей подготовить не удалось: на хостинге нет поддержки обработки изображений.', 'err'); $s['og_img'] = ''; }
    foreach (['ga', 'head', 'body', 'og_img'] as $k) if ($s[$k] === '') unset($s[$k]);
    if (!$s['verify']) unset($s['verify']);
    store_write('seo', $s);
    cache_clear();
    adm_log('Изменены коды и счётчики');
    if ($ga !== '' && empty($s['ga'])) adm_flash('Идентификатор Google Analytics должен выглядеть как G-XXXXXXXXXX. Он не сохранён.', 'err');
    adm_flash('Сохранено. Коды уже стоят на всех страницах.');
    adm_redirect(adm_url('seo', ['t' => 'codes']));
}

function adm_seo_404(): string
{
    $d = store_dir();
    $j = $d && is_file($d . '/notfound.json') ? (json_decode((string)file_get_contents($d . '/notfound.json'), true) ?: []) : [];
    uasort($j, fn($a, $b) => $b['n'] <=> $a['n'] ?: $b['ts'] <=> $a['ts']);
    $rows = '';
    foreach (array_slice($j, 0, 100, true) as $path => $r) {
        if (fo_redirect((string)$path) || page(fo_norm_path((string)$path))) continue;
        $rows .= '<li><span><b class="mono">' . e((string)$path) . '</b><small>' . adm_plural((int)$r['n'], 'заход', 'захода', 'заходов') . ', последний ' . e(adm_date((int)$r['ts'])) . ($r['ref'] !== '' ? ' · со страницы ' . e(mb_strimwidth((string)$r['ref'], 0, 70, '…')) : '') . '</small></span>'
            . '<a class="btn btn-o btn-s" href="' . e(adm_url('seo', ['t' => 'redirects', 'from' => $path])) . '">' . adm_icon('turn') . '<span>Переадресовать</span></a></li>';
    }
    return '<section class="card"><h2>Адреса, которых нет на сайте</h2><p class="sub">Сюда попадают адреса, по которым приходили люди или роботы и видели «Страница не найдена». Если адрес похож на настоящую страницу, поставьте с него переадресацию.</p>'
        . ($rows !== '' ? '<ul class="log log-b">' . $rows . '</ul><form method="post" action="' . e(adm_act('seo.404.clear')) . '" class="mt" data-confirm="Очистить журнал?">' . adm_csrf_field() . adm_btn('Очистить журнал', 'btn-o', 'trash') . '</form>' : '<p class="ok-big">' . adm_icon('check') . 'Пока таких адресов нет.</p>') . '</section>';
}

function adm_a_404_clear(): never
{
    $d = store_dir();
    if ($d) @unlink($d . '/notfound.json');
    adm_flash('Журнал очищен.');
    adm_redirect(adm_url('seo', ['t' => '404']));
}
