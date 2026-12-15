<?php
declare(strict_types=1);

/**
 * Админка: фото. Загруженные снимки лежат в папке media/ рядом с сайтом (в репозиторий не входят,
 * выкладка их не трогает) в двух размерах: имя-1200.webp и имя-640.webp, как и фото из репозитория.
 */

function adm_gd_ok(): bool
{
    return function_exists('imagecreatefromstring') && function_exists('imagewebp');
}

/** Имя файла из названия снимка: латиница, цифры и дефисы. */
function adm_slug(string $s): string
{
    $map = ['а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r',
        'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya'];
    $s = strtr(mb_strtolower($s), $map);
    $s = trim((string)preg_replace('~[^a-z0-9]+~', '-', $s), '-');
    return substr($s, 0, 40);
}

/** Уменьшить изображение до ширины $w (если оно шире) и вернуть новое. */
function adm_img_fit(\GdImage $src, int $w): \GdImage
{
    $sw = imagesx($src); $sh = imagesy($src);
    if ($sw <= $w) return $src;
    $h = (int)round($sh * $w / $sw);
    $dst = imagecreatetruecolor($w, $h);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $sw, $sh);
    return $dst;
}

/**
 * Картинка для соцсетей из фото "photo:имя": JPEG 1200×630 в media/og/. Возвращает true, если файл готов.
 * JPEG, а не WebP: мессенджеры и соцсети понимают его надёжнее.
 */
function adm_og_make(string $spec): bool
{
    if (!str_starts_with($spec, 'photo:')) return $spec === '';
    $name = (string)preg_replace('~[^a-z0-9_-]~i', '', substr($spec, 6));
    $src = is_file(fo_root() . '/assets/img/photo/' . $name . '-1200.webp') ? fo_root() . '/assets/img/photo/' . $name . '-1200.webp' : media_dir() . '/' . $name . '-1200.webp';
    $dir = media_dir() . '/og';
    $out = $dir . '/' . $name . '.jpg';
    if (is_file($out) && filemtime($out) >= (int)@filemtime($src)) return true;
    if (!is_file($src) || !adm_gd_ok() || !function_exists('imagecreatefromwebp')) return false;
    $im = @imagecreatefromwebp($src);
    if (!$im) return false;
    adm_media_init();
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $sw = imagesx($im); $sh = imagesy($im);
    $ratio = 1200 / 630;
    $cw = $sw; $ch = (int)round($sw / $ratio);
    if ($ch > $sh) { $ch = $sh; $cw = (int)round($sh * $ratio); }
    $dst = imagecreatetruecolor(1200, 630);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $im, 0, 0, (int)(($sw - $cw) / 2), (int)(($sh - $ch) / 2), 1200, 630, $cw, $ch);
    return imagejpeg($dst, $out, 84);
}

/** Папка media/ и запрет выполнять в ней скрипты. */
function adm_media_init(): bool
{
    $d = media_dir();
    if (!is_dir($d) && !@mkdir($d, 0755, true)) return false;
    if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "<FilesMatch \"\\.(?i:php\\d?|phtml|phar|pht)$\">\n  Require all denied\n</FilesMatch>\nOptions -Indexes\n");
    return is_writable($d);
}

/** Где используется фото: адреса страниц, в данных которых встречается его имя. */
function adm_media_used(string $name): array
{
    global $FO;
    $out = [];
    foreach ($FO['raw'] as $path => $p) {
        $hit = false;
        array_walk_recursive($p, function ($v) use ($name, &$hit) { if (is_string($v) && ($v === $name || $v === 'photo:' . $name)) $hit = true; });
        if ($hit) $out[] = $path;
    }
    return $out;
}

function adm_p_media(): never
{
    $own = ''; $built = '';
    foreach (adm_lists()['photos'] as $ph) {
        $used = adm_media_used($ph['n']);
        $cap = '<figcaption><b>' . e($ph['n']) . '</b><small>' . ($used ? 'на страницах: ' . count($used) : 'не используется') . '</small></figcaption>';
        if ($ph['own']) {
            $own .= '<figure class="ph"><img src="' . e($ph['u']) . '" alt="" loading="lazy">' . $cap
                . '<form method="post" action="' . e(adm_act('media.delete')) . '" data-confirm="' . e($used ? 'Фото стоит на страницах (' . count($used) . '). Удалить его? На этих страницах останется пустое место.' : 'Удалить фото?') . '">' . adm_csrf_field() . '<input type="hidden" name="name" value="' . e($ph['n']) . '"><button class="ib" type="submit" aria-label="Удалить фото">' . adm_icon('trash') . '</button></form></figure>';
        } else $built .= '<figure class="ph"><img src="' . e($ph['u']) . '" alt="" loading="lazy">' . $cap . '</figure>';
    }
    $ok = adm_gd_ok();
    $body = adm_head('Фото', 'Снимки для страниц, галерей и карточек. В редакторе страницы фото выбирается из этого списка.')
        . '<section class="card"><h2>Загрузить фото</h2>'
        . ($ok ? '<form method="post" action="' . e(adm_act('media.upload')) . '" enctype="multipart/form-data" class="fs" id="media-up">' . adm_csrf_field()
            . '<label class="drop"><input type="file" name="photo[]" accept="image/jpeg,image/png,image/webp" multiple required>' . adm_icon('image') . '<b data-drop-t>Выбрать снимки</b><span data-drop-s>JPEG, PNG или WebP. Сайт сам уменьшит их и сохранит в двух размерах.</span></label>'
            . adm_field('Название (необязательно)', adm_input('name', '', ['maxlength' => 40, 'placeholder' => 'например: балкон на Абая']), 'По нему фото будет проще найти в списке.')
            . adm_btn('Загрузить', 'btn-a', 'load') . '<p class="sub" id="media-st" role="status"></p></form>'
            : '<p class="fl fl-err">' . adm_icon('warn') . '<span>На хостинге выключена обработка изображений (модуль GD с поддержкой WebP). Включите её в настройках PHP, и загрузка заработает.</span></p>')
        . '</section>'
        . '<section class="card"><h2>Загруженные</h2>' . ($own !== '' ? '<div class="phs">' . $own . '</div>' : '<p class="sub">Пока ничего не загружено.</p>') . '</section>'
        . '<section class="card"><h2>Фото сайта</h2><p class="sub">Эти снимки пришли вместе с сайтом. Удалить их отсюда нельзя, но можно заменить на странице своими.</p><div class="phs">' . $built . '</div></section>';
    adm_layout('Фото', $body, 'media', ['back' => adm_url('more')]);
}

function adm_a_media_upload(): never
{
    $json = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    $fail = function (string $msg) use ($json): never { if ($json) adm_json(['ok' => false, 'error' => $msg], 422); adm_flash(e($msg), 'err'); adm_redirect(adm_url('media')); };
    if (!adm_gd_ok()) $fail('На хостинге выключена обработка изображений.');
    if (!adm_media_init()) $fail('Не удалось создать папку media: нет прав на запись.');
    $files = $_FILES['photo'] ?? null;
    if (!$files || !is_array($files['tmp_name'])) $fail('Файл не получен. Возможно, он больше, чем разрешает хостинг (' . ini_get('upload_max_filesize') . ').');
    $base = adm_slug((string)($_POST['name'] ?? ''));
    $done = []; $errs = [];
    @ini_set('memory_limit', '512M');
    foreach ($files['tmp_name'] as $i => $tmp) {
        $orig = (string)$files['name'][$i];
        if ((int)$files['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) { $errs[] = $orig . ': файл не загрузился' . (in_array((int)$files['error'][$i], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? ' (больше ' . ini_get('upload_max_filesize') . ')' : ''); continue; }
        $info = @getimagesize($tmp);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) { $errs[] = $orig . ': это не JPEG, PNG или WebP'; continue; }
        if ($info[0] * $info[1] > 60000000) { $errs[] = $orig . ': слишком большое изображение'; continue; }
        $im = @imagecreatefromstring((string)file_get_contents($tmp));
        if (!$im) { $errs[] = $orig . ': не удалось прочитать изображение'; continue; }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {       // снимки с телефона: повернуть по метке камеры
            $o = (int)(@exif_read_data($tmp)['Orientation'] ?? 1);
            $deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($deg) $im = imagerotate($im, $deg, 0);
        }
        imagepalettetotruecolor($im);
        $name = $base !== '' ? $base : adm_slug(pathinfo($orig, PATHINFO_FILENAME));
        if ($name === '' || preg_match('~^(image|img|photo|foto)?[-_0-9]*$~', $name)) $name = 'foto-' . date('ymd-His');
        $try = $name; $n = 1;
        while (is_file(media_dir() . '/' . $try . '-1200.webp') || is_file(fo_root() . '/assets/img/photo/' . $try . '-1200.webp') || in_array($try, $done, true)) $try = $name . '-' . (++$n);
        $name = $try;
        $big = adm_img_fit($im, 1200); $small = adm_img_fit($im, 640);
        if (!imagewebp($big, media_dir() . '/' . $name . '-1200.webp', 82) || !imagewebp($small, media_dir() . '/' . $name . '-640.webp', 80)) { $errs[] = $orig . ': не удалось сохранить'; continue; }
        $done[] = $name;
    }
    if ($done) adm_log('Загружено фото: ' . implode(', ', $done));
    if ($json) adm_json(['ok' => (bool)$done, 'names' => $done, 'error' => implode('; ', $errs)]);
    if ($done) adm_flash('Загружено: ' . e(implode(', ', $done)) . '.');
    foreach ($errs as $e) adm_flash(e($e), 'err');
    adm_redirect(adm_url('media'));
}

function adm_a_media_delete(): never
{
    $name = (string)preg_replace('~[^a-z0-9-]~', '', (string)($_POST['name'] ?? ''));
    $n = 0;
    foreach (['-1200.webp', '-640.webp'] as $suf) { $f = media_dir() . '/' . $name . $suf; if ($name !== '' && is_file($f) && @unlink($f)) $n++; }
    @unlink(media_dir() . '/og/' . $name . '.jpg');
    if ($n) { store_bump(); cache_clear(); adm_log('Удалено фото: ' . $name); adm_flash('Фото удалено.'); }
    else adm_flash('Такого фото нет.', 'err');
    adm_redirect(adm_url('media'));
}
