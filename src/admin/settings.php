<?php
declare(strict_types=1);

/**
 * Админка: общие настройки сайта (контакты, график, цены, заявки, меню), пароль и сервис.
 * В settings.json хранилища попадают только значения, которые отличаются от config.php.
 */

function adm_price_labels(): array
{
    return ['pvc' => 'Пластиковые окна: цена «от»', 'smart-pro-60' => 'Smart Pro 60', 'rehau-blitz' => 'Rehau Blitz', 'smart-termo-70' => 'Smart Termo 70', 'rehau-geneo' => 'Rehau Geneo',
        'alu-cold' => 'Холодный алюминий', 'alu-warm' => 'Тёплый алюминий', 'alu-slide' => 'Раздвижные алюминиевые системы', 'alu-facade' => 'Фасадное остекление', 'woodalu' => 'Дерево-алюминиевые окна', 'install' => 'Монтаж стандартного окна, за изделие'];
}

function adm_term_labels(): array
{
    return ['warranty' => 'Гарантия', 'service' => 'Сервисное обслуживание', 'lead_pvc' => 'Срок изготовления: окна ПВХ', 'lead_alu' => 'Срок изготовления: алюминий', 'lead_wood' => 'Срок изготовления: дерево',
        'lead_woodalu' => 'Срок изготовления: дерево-алюминий', 'installment' => 'Рассрочка'];
}

function adm_base_cfg(): array
{
    static $c = null;
    return $c ??= require fo_root() . '/config.php';
}

/** Записать настройки: в хранилище остаются только отличия от config.php. */
function adm_settings_put(array $new): bool
{
    $base = adm_base_cfg();
    $ov = store_read('settings');
    foreach ($new as $k => $v) {
        if (in_array($k, ['prices', 'terms'], true)) {
            $d = [];
            foreach ((array)$v as $kk => $vv) if (!array_key_exists($kk, $base[$k] ?? []) || $base[$k][$kk] != $vv) $d[$kk] = $vv;
            if ($d) $ov[$k] = $d; else unset($ov[$k]);
        } elseif (array_key_exists($k, $base) && $base[$k] === $v) unset($ov[$k]);
        else $ov[$k] = $v;
    }
    if (!store_write('settings', $ov)) return false;
    cache_clear();
    return true;
}

/** График из семи строк формы → три записи для сайта: подробная, короткая и для микроразметки. */
function adm_hours_build(array $days): array
{
    $names = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс']; $codes = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
    $groups = [];
    foreach ($days as $i => $v) {
        if ($groups && $groups[count($groups) - 1][2] === $v) $groups[count($groups) - 1][1] = $i;
        else $groups[] = [$i, $i, $v];
    }
    $short = fn(string $t) => str_ends_with($t, ':00') ? (string)(int)$t : ltrim($t, '0');
    $long = fn(string $t) => ltrim($t, '0') === ':00' ? '0:00' : (string)preg_replace('~^0(\d)~', '$1', $t);
    $full = []; $brief = []; $schema = [];
    foreach ($groups as [$a, $b, $v]) {
        $range = fn(array $n) => $a === $b ? $n[$a] : $n[$a] . '–' . $n[$b];
        if (count($groups) === 1 && $v !== '') { [$f, $t] = explode('-', $v); $full[] = 'Ежедневно ' . $long($f) . '–' . $long($t); $brief[] = 'Ежедневно ' . $short($f) . '–' . $short($t); $schema[] = 'Mo-Su ' . $v; continue; }
        if ($v === '') { $full[] = $range($names) . ' — выходной'; continue; }
        [$f, $t] = explode('-', $v);
        $full[] = $range($names) . ' ' . $long($f) . '–' . $long($t);
        $brief[] = $range($names) . ' ' . $short($f) . '–' . $short($t);
        $schema[] = ($a === $b ? $codes[$a] : $codes[$a] . '-' . $codes[$b]) . ' ' . $v;
    }
    return ['hours' => implode(', ', $full), 'hours_short' => implode(', ', $brief), 'hours_schema' => $schema];
}

function adm_p_settings(): never
{
    $t = (string)($_GET['t'] ?? 'contacts');
    $tabs = ['contacts' => 'Контакты и график', 'prices' => 'Цены и сроки', 'leads' => 'Заявки', 'menu' => 'Меню и подвал', 'access' => 'Пароль', 'tools' => 'Сервис'];
    if (!isset($tabs[$t])) $t = 'contacts';
    $fn = 'adm_set_' . $t;
    adm_layout('Настройки', adm_head('Настройки', 'Общие данные сайта. Меняются сразу на всех страницах.') . adm_tabs($tabs, $t, 'settings') . $fn(), 'settings', ['back' => adm_url('more')]);
}

function adm_set_contacts(): string
{
    $c = fn(string $k) => (string)cfg($k);
    $week = explode(',', work_week());
    $names = ['Понедельник', 'Вторник', 'Среда', 'Четверг', 'Пятница', 'Суббота', 'Воскресенье'];
    $days = '';
    foreach ($names as $i => $name) {
        [$from, $to] = ($week[$i] ?? '') !== '' ? explode('-', $week[$i]) : ['09:00', '18:00'];
        $days .= '<div class="day"><label class="chk"><input type="checkbox" name="day_on[' . $i . ']" value="1"' . (($week[$i] ?? '') !== '' ? ' checked' : '') . '><span>' . $name . '</span></label>'
            . '<input type="time" name="day_from[' . $i . ']" value="' . e(str_pad($from, 5, '0', STR_PAD_LEFT)) . '" aria-label="' . $name . ': открытие"><span>–</span><input type="time" name="day_to[' . $i . ']" value="' . e(str_pad($to, 5, '0', STR_PAD_LEFT)) . '" aria-label="' . $name . ': закрытие"></div>';
    }
    return '<form method="post" action="' . e(adm_act('settings.save', ['t' => 'contacts'])) . '">' . adm_csrf_field()
        . '<section class="card fs fs-2"><h2>Телефон и мессенджеры</h2>'
        . adm_field('Телефон', adm_input('phone', $c('phone'), ['required' => true, 'inputmode' => 'tel', 'autocomplete' => 'off']), 'Показывается в шапке, подвале и формах. Пишите так, как хотите видеть: +7 (702) 010-27-27')
        . adm_field('WhatsApp: номер', adm_input('whatsapp', $c('whatsapp'), ['inputmode' => 'tel', 'autocomplete' => 'off']), 'Только цифры с кодом страны, например 77023252025.')
        . adm_field('WhatsApp: первое сообщение', adm_input('whatsapp_text', $c('whatsapp_text')), 'Этот текст уже набран, когда посетитель открывает чат.', 'f-w')
        . adm_field('Почта', adm_input('email', $c('email'), ['type' => 'email', 'autocomplete' => 'off'])) . '</section>'
        . '<section class="card fs fs-2"><h2>Адрес</h2>'
        . adm_field('Город', adm_input('city', $c('city'), ['required' => true]))
        . adm_field('Город: «в каком»', adm_input('city_in', $c('city_in')), 'Например: в Алматы.')
        . adm_field('Адрес полностью', adm_input('address', $c('address')), 'Например: ул. Габдуллина, 177 (угол ул. Нурлы жол)', 'f-w')
        . adm_field('Адрес коротко', adm_input('address_short', $c('address_short')), 'Для шапки и подвала.')
        . adm_field('Область или регион', adm_input('region', $c('region')))
        . adm_field('Ссылка на 2ГИС', adm_input('map_url', $c('map_url'), ['type' => 'url', 'spellcheck' => 'false']))
        . adm_field('Ссылка на Яндекс Карты', adm_input('map_yandex', $c('map_yandex'), ['type' => 'url', 'spellcheck' => 'false'])) . '</section>'
        . '<section class="card fs"><h2>График работы</h2><p class="sub">По нему же форма заявки считает, когда обещать обратный звонок.</p><div class="days">' . $days . '</div></section>'
        . '<section class="card fs fs-2"><h2>Компания</h2>'
        . adm_field('Название', adm_input('brand', $c('brand'), ['required' => true]), 'Подставляется в заголовки страниц и микроразметку.')
        . adm_field('Юридическое название', adm_input('brand_legal', $c('brand_legal')), 'ТОО или ИП: показывается на страницах «Реквизиты» и «Политика конфиденциальности».') . '</section>'
        . '<div class="save">' . adm_btn('Сохранить', 'btn-a', 'check') . '</div></form>';
}

function adm_set_prices(): string
{
    $pr = (array)cfg('prices', []); $tm = (array)cfg('terms', []);
    $p = '';
    foreach ($pr as $k => $v) $p .= adm_field(e(adm_price_labels()[$k] ?? $k), adm_input('prices[' . $k . ']', (string)$v, ['type' => 'number', 'inputmode' => 'numeric', 'min' => 0, 'step' => 1, 'required' => true]), 'В тексте: <code>{p:' . e((string)$k) . '}</code>');
    $t = '';
    foreach ($tm as $k => $v) $t .= adm_field(e(adm_term_labels()[$k] ?? $k), adm_input('terms[' . $k . ']', (string)$v, ['required' => true]), 'В тексте: <code>{t:' . e((string)$k) . '}</code>');
    return '<form method="post" action="' . e(adm_act('settings.save', ['t' => 'prices'])) . '">' . adm_csrf_field()
        . '<section class="card fs fs-2"><h2>Цены, ₸ за м²</h2><p class="sub f-w">От этих ставок считают калькулятор на главной, цены типовых окон и все «от … ₸» в текстах. Поменяли здесь — поменялось везде.</p>' . $p . '</section>'
        . '<section class="card fs fs-2"><h2>Сроки и условия</h2><p class="sub f-w">Пишите так, как фраза должна читаться в тексте: «от 5 рабочих дней», «до 10 лет».</p>' . $t . '</section>'
        . '<div class="save">' . adm_btn('Сохранить', 'btn-a', 'check') . '</div></form>';
}

function adm_set_leads(): string
{
    $tok = (string)cfg('telegram_token');
    $crm = (string)cfg('crm_webhook');
    $log = '';
    foreach (crm_log_tail(10) as [$when, $code, $form, $note]) {
        $bad = !((int)$code >= 200 && (int)$code < 300);
        $log .= '<li><span><b>' . e($form) . '</b><small>' . e(($bad ? (str_starts_with($form, 'Проверка') ? 'Не прошла. ' : 'Не дошла. ') : '') . adm_ucfirst((string)preg_replace('~^ОШИБКА:\s*~u', '', $note)) . ($bad && (int)$code > 0 ? ' (код ' . (int)$code . ')' : '')) . '</small></span><small>' . e($when) . '</small></li>';
    }
    $crmCard = '<section class="card"><h2>Проверка CRM</h2>'
        . ($crm === ''
            ? '<p class="sub">Адрес CRM не задан: заявки в CRM не отправляются. Впишите адрес выше и сохраните.</p>'
            : '<p class="sub">Проверка отправляет в CRM пробный запрос. Заявка при этом не создаётся, клиенту ничего не приходит.</p>'
              . '<form method="post" action="' . e(adm_act('settings.crm_test')) . '">' . adm_csrf_field() . adm_btn('Проверить связь с CRM', 'btn-o', 'turn') . '</form>')
        . ($log !== '' ? '<h3 class="mt">Последние отправки</h3><ul class="log log-b">' . $log . '</ul><p class="sub mt">Заявка, которая не дошла до CRM, не теряется: она есть в разделе «Заявки» с тем же временем. Полный журнал: файл ' . e(CRM_LOG) . ' в папке данных.</p>' : '')
        . '</section>';
    return '<form method="post" action="' . e(adm_act('settings.save', ['t' => 'leads'])) . '">' . adm_csrf_field()
        . '<section class="card fs"><h2>Куда приходят заявки</h2><p class="sub">Каждая заявка всегда сохраняется в разделе «Заявки». Дополнительно её можно получать на почту или в Telegram.</p>'
        . adm_field('Почта для заявок', adm_input('lead_email', (string)cfg('lead_email'), ['type' => 'email', 'autocomplete' => 'off', 'placeholder' => 'например, zakaz@fabrikaokon.kz']))
        . adm_field('Telegram: токен бота', adm_input('telegram_token', '', ['autocomplete' => 'off', 'spellcheck' => 'false', 'class' => 'mono', 'placeholder' => $tok !== '' ? 'задан, оканчивается на …' . substr($tok, -4) : '123456:ABC…']), $tok !== '' ? 'Оставьте пустым, чтобы не менять.' : 'Токен выдаёт @BotFather при создании бота.')
        . ($tok !== '' ? '<label class="chk"><input type="checkbox" name="telegram_clear" value="1"><span>Удалить токен и отключить Telegram</span></label>' : '')
        . adm_field('Telegram: номер чата', adm_input('telegram_chat', (string)cfg('telegram_chat'), ['autocomplete' => 'off', 'spellcheck' => 'false', 'class' => 'mono']), 'Число вида 123456789 или -1001234567890 для группы.') . '</section>'
        . '<section class="card fs"><h2>CRM prosale.kz</h2><p class="sub">Каждая заявка с любой формы сайта сразу уходит в CRM. Почта, Telegram и раздел «Заявки» работают как прежде.</p>'
        . adm_field('Адрес CRM для заявок', adm_input('crm_webhook', '', ['type' => 'url', 'autocomplete' => 'off', 'spellcheck' => 'false', 'class' => 'mono', 'placeholder' => $crm !== '' ? 'задан, оканчивается на …' . substr($crm, -4) : 'https://prosale.kz/webhooks/site-forms/…']),
            $crm !== '' ? 'Оставьте пустым, чтобы не менять. Если в CRM адрес сменили, вставьте сюда новый.' : 'Адрес выдаёт CRM. Держите его в секрете: по нему создаются заявки.')
        . ($crm !== '' ? '<label class="chk"><input type="checkbox" name="crm_clear" value="1"><span>Удалить адрес и не отправлять заявки в CRM</span></label>' : '') . '</section>'
        . '<section class="card fs"><h2>Текст после отправки заявки</h2>'
        . adm_field('Когда перезвоним в рабочее время', adm_input('callback', (string)cfg('callback'), ['placeholder' => 'например: в течение 15 минут']), 'Пусто — посетитель увидит «сегодня до 18:00» по графику работы. В нерабочее время срок считается сам: «завтра после 8:00».') . '</section>'
        . '<div class="save">' . adm_btn('Сохранить', 'btn-a', 'check') . '</div></form>' . $crmCard;
}

function adm_ucfirst(string $s): string { return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1); }

/** Проверка связи с CRM из админки: пробный запрос, заявка не создаётся. */
function adm_a_crm_test(): never
{
    $url = crm_url(fo_config());
    if ($url === '') adm_flash('Адрес CRM не задан.', 'err');
    else {
        $off = (int)cfg('utc_offset', 5);
        $r = crm_check($url, gmdate('Y-m-d H:i:s', time() + $off * 3600));
        if ($r['ok']) adm_flash('Связь с CRM есть: она ответила на пробный запрос. Заявка не создавалась.');
        else adm_flash('CRM не приняла пробный запрос: ' . e(adm_ucfirst((string)preg_replace('~^ОШИБКА:\s*~u', '', $r['note']))) . ($r['code'] > 0 ? ' (код ' . $r['code'] . ')' : '') . '.', 'err');
    }
    adm_redirect(adm_url('settings', ['t' => 'leads']));
}

function adm_set_menu(): string
{
    $pages = adm_lists()['pages'];
    return '<div id="menu-ed"><p class="load">Загружаю…</p></div>'
        . adm_data('menu-data', ['menu' => cfg('menu', []), 'footer' => cfg('footer', []), 'pages' => $pages]);
}

function adm_set_access(): string
{
    $auth = store_read('auth');
    return '<section class="card"><h2>Логин и пароль</h2><form method="post" action="' . e(adm_act('settings.password')) . '" class="fs" autocomplete="off">' . adm_csrf_field()
        . adm_field('Логин', adm_input('login', (string)$auth['login'], ['required' => true, 'autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false']))
        . adm_field('Текущий пароль', adm_input('cur', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']))
        . adm_field('Новый пароль', adm_input('pass', '', ['type' => 'password', 'minlength' => 10, 'autocomplete' => 'new-password']), 'Не короче 10 символов. Оставьте пустым, если меняете только логин.')
        . adm_field('Новый пароль ещё раз', adm_input('pass2', '', ['type' => 'password', 'minlength' => 10, 'autocomplete' => 'new-password']))
        . adm_btn('Сохранить', 'btn-a', 'check') . '</form></section>'
        . '<section class="card"><h2>Если пароль забыт</h2><p class="sub">Откройте «Менеджер файлов» в панели хостинга и удалите файл <b>auth.json</b> в папке <b>' . e(basename((string)store_dir())) . '</b>. Админка предложит создать вход заново по коду из файла. Правки сайта и заявки при этом сохранятся.</p></section>';
}

function adm_set_tools(): string
{
    global $FO;
    $d = (string)store_dir();
    $n = 0;
    foreach (glob($d . '/cache/' . fo_stamp() . '/*.html') ?: [] as $_) $n++;
    $inside = dirname($d) === fo_root();
    $info = [
        ['Версия PHP', PHP_VERSION],
        ['Папка данных', basename($d) . ($inside ? ' — внутри папки сайта, закрыта от посетителей' : ' — рядом с папкой сайта, снаружи недоступна')],
        ['Запись в папку данных', is_writable($d) ? 'работает' : 'НЕТ ПРАВ'],
        ['Обработка фото (GD, WebP)', adm_gd_ok() ? 'работает' : 'выключена: загрузка фото недоступна'],
        ['Самый большой файл для загрузки', (string)ini_get('upload_max_filesize')],
        ['Страниц на сайте', (string)count($FO['pages'])],
        ['Готовых страниц в кэше', (string)$n],
    ];
    $rows = '';
    foreach ($info as [$k, $v]) $rows .= '<div class="kv"><dt>' . e($k) . '</dt><dd>' . e($v) . '</dd></div>';
    return '<section class="card"><h2>Резервная копия правок</h2><p class="sub">В файл попадают правки страниц, настройки, SEO и переадресации. Пароль и заявки в него не входят (заявки скачиваются в разделе «Заявки»).</p>'
        . '<div class="btns"><form method="post" action="' . e(adm_act('tools.export')) . '">' . adm_csrf_field() . adm_btn('Скачать копию', 'btn-o', 'load') . '</form></div>'
        . '<form method="post" action="' . e(adm_act('tools.import')) . '" enctype="multipart/form-data" class="fs mt" data-confirm="Заменить текущие правки содержимым файла?">' . adm_csrf_field()
        . adm_field('Восстановить из файла', '<input type="file" name="file" accept="application/json,.json" required>', 'Текущие правки будут заменены теми, что в файле.') . adm_btn('Восстановить', 'btn-o', 'undo') . '</form></section>'
        . '<section class="card"><h2>Кэш страниц</h2><p class="sub">Сайт хранит готовые страницы и сам обновляет их после каждой правки. Сбрасывать кэш вручную нужно, только если что-то отображается по-старому.</p>'
        . '<form method="post" action="' . e(adm_act('tools.cache')) . '">' . adm_csrf_field() . adm_btn('Сбросить кэш', 'btn-o', 'undo') . '</form></section>'
        . '<section class="card"><h2>Сведения</h2><dl class="kvs">' . $rows . '</dl></section>';
}

function adm_a_settings_save(): never
{
    $t = (string)($_GET['t'] ?? '');
    $new = [];
    if ($t === 'contacts') {
        foreach (['phone', 'whatsapp_text', 'email', 'city', 'city_in', 'address', 'address_short', 'region', 'map_url', 'map_yandex', 'brand', 'brand_legal'] as $k) $new[$k] = adm_clean($_POST[$k] ?? '');
        $digits = (string)preg_replace('~\D~', '', $new['phone']);
        if (strlen($digits) === 11 && $digits[0] === '8') $digits = '7' . substr($digits, 1);
        if (strlen($digits) < 10 || $new['brand'] === '' || $new['city'] === '') { adm_flash('Проверьте телефон, название и город: они не могут быть пустыми.', 'err'); adm_redirect(adm_url('settings', ['t' => $t])); }
        $new['phone_raw'] = '+' . $digits;
        $new['whatsapp'] = (string)preg_replace('~\D~', '', (string)($_POST['whatsapp'] ?? ''));
        foreach (['map_url', 'map_yandex'] as $k) if ($new[$k] !== '' && !preg_match('~^https?://~i', $new[$k])) $new[$k] = '';
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $f = (string)($_POST['day_from'][$i] ?? ''); $to = (string)($_POST['day_to'][$i] ?? '');
            $days[$i] = !empty($_POST['day_on'][$i]) && preg_match('~^\d{2}:\d{2}$~', $f) && preg_match('~^\d{2}:\d{2}$~', $to) && $f < $to ? $f . '-' . $to : '';
        }
        if (!array_filter($days)) { adm_flash('В графике должен быть хотя бы один рабочий день.', 'err'); adm_redirect(adm_url('settings', ['t' => $t])); }
        // график не трогаем, если в форме он тот же, что и на сайте: так сохраняется ручная запись из config.php
        if (implode(',', $days) !== work_week()) $new += adm_hours_build($days);
    } elseif ($t === 'prices') {
        foreach ((array)cfg('prices', []) as $k => $v) $new['prices'][$k] = max(0, (int)($_POST['prices'][$k] ?? $v));
        foreach ((array)cfg('terms', []) as $k => $v) { $x = adm_clean($_POST['terms'][$k] ?? ''); $new['terms'][$k] = $x !== '' ? $x : $v; }
    } elseif ($t === 'leads') {
        $new['lead_email'] = filter_var(trim((string)($_POST['lead_email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: '';
        if (trim((string)($_POST['lead_email'] ?? '')) !== '' && $new['lead_email'] === '') adm_flash('Адрес почты записан с ошибкой и не сохранён.', 'err');
        $tok = trim((string)($_POST['telegram_token'] ?? ''));
        if (!empty($_POST['telegram_clear'])) $new['telegram_token'] = '';
        elseif ($tok !== '') { if (preg_match('~^\d{6,12}:[A-Za-z0-9_-]{30,50}$~', $tok)) $new['telegram_token'] = $tok; else adm_flash('Токен Telegram выглядит иначе: «цифры:буквы». Он не сохранён.', 'err'); }
        $new['telegram_chat'] = (string)preg_replace('~[^0-9@A-Za-z_-]~', '', (string)($_POST['telegram_chat'] ?? ''));
        $crm = trim((string)($_POST['crm_webhook'] ?? ''));
        if (!empty($_POST['crm_clear'])) $new['crm_webhook'] = '';
        elseif ($crm !== '') { if (preg_match('~^https://[a-z0-9.-]+\.[a-z]{2,}/[^\s<>"\']+$~i', $crm) && strlen($crm) <= 500) $new['crm_webhook'] = $crm; else adm_flash('Адрес CRM должен начинаться с https:// и не содержать пробелов. Он не сохранён.', 'err'); }
        $new['callback'] = mb_substr(adm_clean($_POST['callback'] ?? ''), 0, 60);
    } elseif ($t === 'menu') {
        $in = adm_body();
        $menu = [];
        foreach ((array)($in['menu'] ?? []) as $m) {
            $name = adm_clean($m[0] ?? ''); $href = adm_clean($m[1] ?? '');
            if ($name === '' || $href === '') continue;
            $sub = [];
            foreach ((array)($m[2] ?? []) as $s) { $sn = adm_clean($s[0] ?? ''); $sh = adm_clean($s[1] ?? ''); if ($sn !== '' && $sh !== '') $sub[] = [$sn, fo_norm_path($sh), adm_clean($s[2] ?? '')]; }
            $menu[] = [$name, fo_norm_path($href), $sub];
        }
        $footer = [];
        foreach ((array)($in['footer'] ?? []) as $col) {
            $title = adm_clean($col[0] ?? '');
            $links = array_values(array_filter(array_map(fn($x) => adm_clean($x) === '' ? '' : fo_norm_path(adm_clean($x)), (array)($col[1] ?? []))));
            if ($title !== '' && $links) $footer[$title] = $links;
        }
        if (!$menu) adm_json(['ok' => false, 'error' => 'В меню должен остаться хотя бы один пункт.'], 422);
        $ok = adm_settings_put(['menu' => $menu, 'footer' => $footer]);
        if ($ok) adm_log('Изменено меню сайта');
        adm_json($ok ? ['ok' => true] : ['ok' => false, 'error' => 'Не удалось записать настройки.'], $ok ? 200 : 500);
    } else adm_redirect(adm_url('settings'));

    try {                                    // настройки не должны ломать сборку страниц
        $GLOBALS['FO_MEMO']['settings'] = adm_settings_preview($new);
        fo_boot('web'); render_page('/');
        unset($GLOBALS['FO_MEMO']['settings']);
    } catch (Throwable $e) { unset($GLOBALS['FO_MEMO']['settings']); adm_flash('С такими настройками главная страница не собирается: ' . e($e->getMessage()), 'err'); adm_redirect(adm_url('settings', ['t' => $t])); }
    if (adm_settings_put($new)) { adm_log(['contacts' => 'Изменены контакты', 'prices' => 'Изменены цены и сроки', 'leads' => 'Изменены настройки заявок'][$t]); adm_flash('Сохранено. Изменения уже на сайте.'); }
    else adm_flash('Не удалось записать настройки: папка данных недоступна.', 'err');
    adm_redirect(adm_url('settings', ['t' => $t]));
}

/** Настройки хранилища, какими они станут после записи $new (для проверки сборки до записи). */
function adm_settings_preview(array $new): array
{
    $ov = store_read('settings');
    foreach ($new as $k => $v) $ov[$k] = $v;
    return $ov;
}

function adm_a_password(): never
{
    $auth = store_read('auth');
    $back = adm_url('settings', ['t' => 'access']);
    $login = trim((string)($_POST['login'] ?? ''));
    $p1 = (string)($_POST['pass'] ?? ''); $p2 = (string)($_POST['pass2'] ?? '');
    $wait = adm_throttle_wait('login');
    if ($wait > 0) { adm_flash(adm_wait_text($wait), 'err'); adm_redirect($back); }
    if (!password_verify((string)($_POST['cur'] ?? ''), (string)$auth['hash'])) { adm_throttle_hit('login'); adm_flash('Текущий пароль не подошёл.', 'err'); adm_redirect($back); }
    if (!preg_match('~^[A-Za-z0-9._@-]{3,60}$~', $login)) { adm_flash('Логин: от 3 символов, латинские буквы, цифры, точка, дефис или адрес почты.', 'err'); adm_redirect($back); }
    if ($p1 !== '' && mb_strlen($p1) < 10) { adm_flash('Пароль должен быть не короче 10 символов.', 'err'); adm_redirect($back); }
    if ($p1 !== $p2) { adm_flash('Новые пароли не совпадают.', 'err'); adm_redirect($back); }
    $auth['login'] = $login;
    if ($p1 !== '') $auth['hash'] = password_hash($p1, PASSWORD_DEFAULT);
    $auth['epoch'] = bin2hex(random_bytes(8));              // остальные устройства выйдут из админки
    $auth['changed'] = time();
    store_write('auth', $auth, false);
    session_regenerate_id(true);
    $_SESSION['uid'] = $login; $_SESSION['epoch'] = $auth['epoch'];
    adm_log('Изменён логин или пароль');
    adm_flash('Сохранено. На других устройствах нужно будет войти заново.');
    adm_redirect($back);
}

function adm_a_cache(): never
{
    $n = cache_clear(true);
    adm_flash('Кэш сброшен. Страницы соберутся заново при первом открытии.');
    adm_redirect(adm_url('settings', ['t' => 'tools']));
}

function adm_a_export(): never
{
    $data = ['v' => 1, 'site' => (string)cfg('base_url'), 'ts' => time()];
    foreach (['settings', 'pages', 'seo', 'redirects'] as $k) $data[$k] = store_read($k);
    foreach (['telegram_token', 'crm_webhook'] as $secret) unset($data['settings'][$secret]);            // ключи доступа в копию не попадают
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="fabrikaokon-pravki-' . date('Y-m-d') . '.json"');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

/**
 * Разбор файла копии перед восстановлением: в хранилище попадает только то, что могла записать сама админка.
 * Возвращает [данные по разделам, число пропущенных записей].
 */
function adm_import_clean(array $j): array
{
    global $FO;
    if (empty($FO['base'])) { $GLOBALS['FO_NO_OV'] = true; try { fo_boot('web'); } finally { unset($GLOBALS['FO_NO_OV']); } }   // сайт не собрался с текущими правками
    $bad = 0;
    $str = fn($v) => is_string($v) || is_int($v) || is_float($v);
    $pathRe = '~^/([a-z0-9]+(?:-[a-z0-9]+)*/)+$~';

    // настройки: известные ключи того же вида, что в config.php
    $base = adm_base_cfg();
    $set = [];
    foreach ((array)($j['settings'] ?? []) as $k => $v) {
        if (!is_string($k) || !array_key_exists($k, $base) || in_array($k, ['telegram_token', 'crm_webhook', 'base_url', 'lang', 'utc_offset', 'country'], true)) { $bad++; continue; }
        if ($k === 'prices' || $k === 'terms') {
            $d = [];
            foreach ((array)$v as $kk => $vv) if (array_key_exists($kk, $base[$k]) && $str($vv)) $d[$kk] = $k === 'prices' ? max(0, (int)$vv) : adm_clean($vv); else $bad++;
            if ($d) $set[$k] = $d;
        } elseif ($k === 'menu') {
            $menu = [];
            foreach (is_array($v) ? $v : [] as $m) {
                if (!is_array($m) || !$str($m[0] ?? null) || !$str($m[1] ?? null)) { $bad++; continue; }
                $sub = [];
                foreach ((array)($m[2] ?? []) as $x) if (is_array($x) && $str($x[0] ?? null) && $str($x[1] ?? null)) $sub[] = [adm_clean($x[0]), fo_norm_path(adm_clean($x[1])), adm_clean($x[2] ?? '')];
                $menu[] = [adm_clean($m[0]), fo_norm_path(adm_clean($m[1])), $sub];
            }
            if ($menu) $set[$k] = $menu; else $bad++;
        } elseif ($k === 'footer') {
            $footer = [];
            foreach (is_array($v) ? $v : [] as $title => $links) if (is_array($links)) $footer[adm_clean((string)$title)] = array_values(array_map(fn($x) => fo_norm_path(adm_clean($x)), array_filter($links, $str)));
            if ($footer) $set[$k] = $footer; else $bad++;
        } elseif (is_array($base[$k])) {
            if (is_array($v) && $v === array_values(array_filter($v, 'is_string'))) $set[$k] = $v; else $bad++;
        } elseif ($str($v)) $set[$k] = adm_clean($v);
        else $bad++;
    }

    // страницы: адрес из исходников или правильный новый, поля только известные и нужного вида
    $known = array_merge(ADM_PLAIN, ADM_FLAGS, ADM_INLINE, ['art', 'rel', 'b', 'about']);
    $pages = [];
    foreach ((array)($j['pages'] ?? []) as $path => $ov) {
        $path = (string)$path;
        $isBase = isset($FO['base'][$path]);
        if (!is_array($ov) || !is_array($ov['f'] ?? []) || (!$isBase && (empty($ov['new']) || !preg_match($pathRe, $path) || strlen($path) > 150 || preg_match('~^/(admin|api|assets|media|src|data|store|tools)/~', $path)))) { $bad++; continue; }
        $f = [];
        foreach ((array)($ov['f'] ?? []) as $k => $v) {
            $ok = in_array($k, $known, true) && match (true) {
                $v === null => true,
                in_array($k, ADM_FLAGS, true) => is_bool($v),
                in_array($k, ADM_PLAIN, true), $k === 'art', $k === 'about', $k === 'sum', $k === 'lead' => is_string($v),
                $k === 'rel' => is_array($v) && $v === array_values(array_filter($v, 'is_string')),
                $k === 'b' => is_array($v) && array_is_list($v) && !array_filter($v, fn($b) => !is_array($b) || !in_array($b[0] ?? '', ADM_BLOCKS, true)),
                default => is_array($v),
            };
            if ($ok) $f[$k] = $v; else $bad++;
        }
        $o = ['f' => $f, 'ts' => (int)($ov['ts'] ?? time())];
        if (!$isBase) $o['new'] = 1;
        $to = $ov['to'] ?? '';
        if (is_string($to) && $to !== '' && preg_match($pathRe, $to)) $o['to'] = $to; elseif ($to !== '') $bad++;
        $pages[$path] = $o;
    }

    // SEO
    $seo = [];
    $in = (array)($j['seo'] ?? []);
    foreach (['robots', 'head', 'body'] as $k) if (isset($in[$k]) && is_string($in[$k]) && trim($in[$k]) !== '') $seo[$k] = mb_substr($in[$k], 0, 20000);
    foreach (['google', 'yandex'] as $k) if (is_string($in['verify'][$k] ?? null) && ($x = (string)preg_replace('~[^A-Za-z0-9_\-=.]~', '', $in['verify'][$k])) !== '') $seo['verify'][$k] = $x;
    if ($str($in['metrika'] ?? null) && (($x = (string)preg_replace('~\D~', '', (string)$in['metrika'])) !== '' || $in['metrika'] === '')) $seo['metrika'] = $x;   // пустая строка: счётчик из config.php убран
    if (is_string($in['ga'] ?? null) && preg_match('~^(G|UA|AW)-[A-Z0-9-]{4,20}$~', $in['ga'])) $seo['ga'] = $in['ga'];
    if (is_string($in['og_img'] ?? null) && preg_match('~^photo:[a-z0-9-]+$~', $in['og_img'])) $seo['og_img'] = $in['og_img'];
    $bad += count(array_diff_key($in, $seo));

    // переадресации
    $red = [];
    foreach ((array)($j['redirects'] ?? []) as $r) {
        $from = is_array($r) && is_string($r['from'] ?? null) ? fo_norm_path($r['from']) : '';
        $to = is_array($r) && is_string($r['to'] ?? null) ? trim($r['to']) : '';
        if ($from === '' || $from === '/' || !preg_match('~^(/|https?://)~i', $to) || $from === $to || isset($red[$from]) || preg_match('~^/(admin|api|assets|media)(/|$)~', $from) || preg_match('~[\x00-\x20"<>]~', $from . $to)) { $bad++; continue; }
        $red[$from] = ['from' => $from, 'to' => $to, 'code' => (int)($r['code'] ?? 301) === 302 ? 302 : 301, 'ts' => (int)($r['ts'] ?? time())] + (!empty($r['auto']) ? ['auto' => 1] : []);
    }
    return [['settings' => $set, 'pages' => $pages, 'seo' => $seo, 'redirects' => array_values($red)], $bad];
}

function adm_a_import(): never
{
    global $FO;
    $back = adm_url('settings', ['t' => 'tools']);
    $f = $_FILES['file'] ?? null;
    $j = $f && is_uploaded_file($f['tmp_name']) && $f['size'] < 20000000 ? json_decode((string)file_get_contents($f['tmp_name']), true) : null;
    if (!is_array($j) || ($j['v'] ?? 0) !== 1 || !is_array($j['pages'] ?? null)) { adm_flash('Это не файл резервной копии правок.', 'err'); adm_redirect($back); }
    [$new, $bad] = adm_import_clean($j);
    $old = [];
    foreach (['settings', 'pages', 'seo', 'redirects'] as $k) $old[$k] = store_read($k);
    foreach (['telegram_token', 'crm_webhook'] as $secret) if (isset($old['settings'][$secret])) $new['settings'][$secret] = $old['settings'][$secret];   // ключей в копии нет, оставляем действующие
    // пробная сборка: любое предупреждение считается ошибкой, страница с ошибкой остаётся без правки
    set_error_handler(function (int $no, string $msg) { throw new ErrorException($msg, 0, $no); }, E_ALL & ~E_DEPRECATED);
    try {
        foreach ($new as $k => $v) $GLOBALS['FO_MEMO'][$k] = $v;
        fo_boot('web'); render_page('/');
        foreach (array_keys($new['pages']) as $orig) {
            $path = $FO['moved'][$orig] ?? $orig;
            try { if (isset($FO['pages'][$path])) render_page($path); }
            catch (Throwable $e) { unset($new['pages'][$orig]); $bad++; }
        }
    } catch (Throwable $e) {
        restore_error_handler();
        foreach ($old as $k => $v) $GLOBALS['FO_MEMO'][$k] = $v;
        adm_flash('С правками из этого файла сайт не собирается: ' . e($e->getMessage()) . '. Ничего не изменено.', 'err'); adm_redirect($back);
    }
    restore_error_handler();
    foreach ($new as $k => $v) store_write($k, $v);
    cache_clear();
    adm_log('Правки восстановлены из файла');
    adm_flash('Правки восстановлены из файла.' . ($bad ? ' Пропущено записей с ошибками: ' . $bad . '.' : ''), $bad ? 'err' : 'ok');
    adm_redirect($back);
}
