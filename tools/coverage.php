<?php
declare(strict_types=1);
/**
 * Сверка сайта с семантикой: сколько страниц из ТЗ уже написано и каких не хватает.
 *   php tools/coverage.php            — сводка по приоритетам и разделам
 *   php tools/coverage.php --missing  — список ненаписанных страниц (можно добавить P1, P2 или P3)
 */
require __DIR__ . '/../src/lib.php';
fo_boot('web');
global $FO;
$sem = $FO['sem']; $pages = pages(); $hold = array_flip($FO['hold']);
$by = []; $sec = []; $miss = [];
foreach ($sem as $path => $r) {
    $st = isset($pages[$path]) ? 'done' : (isset($hold[$path]) ? 'hold' : 'todo');
    $by[$r['prio']][$st] = ($by[$r['prio']][$st] ?? 0) + 1;
    $sec[$r['sec']][$st] = ($sec[$r['sec']][$st] ?? 0) + 1;
    if ($st !== 'done') $miss[] = [$r['prio'], $st, $path, $r['h1'], $r['id'], $r['plan'][1] ?? ''];
}
ksort($by);
$tot = ['done' => 0, 'hold' => 0, 'todo' => 0];
foreach ($by as $p => $c) { foreach ($c as $k => $v) $tot[$k] += $v; printf("%s: написано %d, ждут подтверждения %d, осталось %d\n", $p, $c['done'] ?? 0, $c['hold'] ?? 0, $c['todo'] ?? 0); }
printf("Всего по семантике: написано %d из %d, ждут подтверждения %d, осталось %d. Страниц на сайте: %d.\n", $tot['done'], count($sem), $tot['hold'], $tot['todo'], count($pages));
if (in_array('--sections', $argv, true)) foreach ($sec as $s => $c) printf("  %-45s %d / %d\n", $s, $c['done'] ?? 0, array_sum($c));
if (in_array('--missing', $argv, true)) {
    $only = array_values(array_intersect(['P1', 'P2', 'P3'], $argv));
    foreach ($miss as [$p, $st, $path, $h1, $id, $hint]) if (!$only || in_array($p, $only, true)) echo "$p $st $id $path | $h1 | $hint\n";
}
