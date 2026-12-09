<?php
declare(strict_types=1);

/**
 * Проверка микроразметки товаров (Product) на всех страницах.
 *
 *   php tools/check_schema.php            итог и найденные проблемы
 *   php tools/check_schema.php --list     ещё и список страниц с ценами из разметки
 *
 * Для каждой страницы с разметкой Product проверяется:
 *  – разметка разбирается как JSON, в offers есть lowPrice, highPrice, offerCount и валюта;
 *  – lowPrice не больше highPrice, offerCount равен числу строк прайса на странице;
 *  – каждая цена из разметки видна в тексте самой страницы (карточки других страниц не в счёт);
 *  – в разметке нет отзывов и оценок: на сайте их нет, значит и в разметке быть не должно.
 * Папка данных берётся из FO_STORE. Чтобы проверить сайт без правок из админки, укажите пустую папку.
 */

$root = dirname(__DIR__);
require $root . '/src/lib.php';
require $root . '/src/render.php';
fo_boot('web');

$list = in_array('--list', $argv, true);
$bad = []; $n = 0; $byCount = []; $auto = 0;

foreach (pages() as $path => $p) {
    $html = render_page($path);
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~su', $html, $m);
    $product = null;
    foreach ($m[1] as $json) {
        $ld = json_decode($json, true);
        if (!is_array($ld)) { $bad[] = "$path: разметка не разбирается как JSON"; continue; }
        if (($ld['@type'] ?? '') === 'Product') {
            if ($product !== null) $bad[] = "$path: два блока Product";
            $product = $ld;
        }
    }
    $lines = price_lines($p);
    if ($product === null) {
        if ($lines) $bad[] = "$path: у страницы есть цены, а разметки Product нет";
        continue;
    }
    $n++;
    $o = $product['offers'] ?? [];
    foreach (['lowPrice', 'highPrice', 'offerCount', 'priceCurrency', 'url'] as $k) if (!isset($o[$k]) || $o[$k] === '') $bad[] = "$path: в offers нет поля $k";
    if (($o['@type'] ?? '') !== 'AggregateOffer') $bad[] = "$path: offers не AggregateOffer";
    if (isset($product['review']) || isset($product['aggregateRating'])) $bad[] = "$path: в разметке есть отзывы или оценка";
    if (trim((string)($product['name'] ?? '')) === '') $bad[] = "$path: у товара нет названия";
    $low = (int)($o['lowPrice'] ?? 0); $high = (int)($o['highPrice'] ?? 0); $cnt = (int)($o['offerCount'] ?? 0);
    if ($low <= 0 || $high < $low) $bad[] = "$path: цены в разметке не сходятся (от $low до $high)";
    if (!$lines || $low !== min($lines) || $high !== max($lines) || $cnt !== count($lines)) $bad[] = "$path: разметка расходится со строками прайса страницы";

    // Текст, который видит посетитель: основная часть страницы без карточек других страниц
    $main = preg_match('~<main id="main">(.*)</main>~su', $html, $mm) ? $mm[1] : '';
    $main = preg_replace('~<section class="sec sec-k[^"]*".*?</section>~su', ' ', $main);
    $main = preg_replace('~<(script|style)\b.*?</\1>~su', ' ', $main);
    $main = preg_replace('~<[^>]+>~u', ' ', $main);               // теги и их атрибуты (в data-pick лежат цены для скрипта) в видимый текст не входят
    $text = str_replace("\u{00A0}", ' ', html_entity_decode($main, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    foreach ($lines as $k => $v) {
        if (!preg_match('~(?<!\d)(?<!\d )' . preg_quote(number_format($v, 0, ',', ' '), '~') . '\s*₸~u', $text)) $bad[] = "$path: цена $v ₸ ($k) есть в разметке, но не видна на странице";
    }
    if (!price_lines_shown($p)) $auto++;
    $byCount[$cnt] = ($byCount[$cnt] ?? 0) + 1;
    if ($list) printf("%-78s от %s до %s, строк: %d%s\n", $path, number_format($low, 0, ',', ' '), number_format($high, 0, ',', ' '), $cnt, price_lines_shown($p) ? '' : '  (цена добавлена в факты)');
}

ksort($byCount);
echo "Страниц с разметкой Product: $n\n";
foreach ($byCount as $c => $k) echo "  строк прайса $c: $k стр.\n";
echo "Цена «от» добавлена в факты автоматически: $auto стр.\n";
if ($bad) { echo "\nПроблемы (" . count($bad) . "):\n  " . implode("\n  ", $bad) . "\n"; exit(1); }
echo "Проблем нет.\n";
