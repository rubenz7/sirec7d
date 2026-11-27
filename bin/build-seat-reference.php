<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
$css = file_get_contents($root.'/../concilio25/css/style.css');
preg_match_all('/\.div(\d+)\s*\{[^}]*grid-area:\s*(\d+)\s*\/\s*(\d+)\s*\/\s*(\d+)\s*\/\s*(\d+)\s*;/s', $css, $matches, PREG_SET_ORDER);
$nodes = [];
foreach ($matches as $m) {
    if ((int)$m[1] <= 461) {
        $nodes[(int)$m[1]] = ['row' => (int)$m[2],'column' => (int)$m[3],'row_end' => (int)$m[4],'column_end' => (int)$m[5]];
    }
}
if (count($nodes) !== 461) {
    throw new RuntimeException('El plano requiere 430 asientos y 31 mesas.');
}
$tables = [];
for ($i = 431;$i <= 461;$i++) {
    $tables[$i - 430] = $nodes[$i];
}
$seats = [];
for ($i = 1;$i <= 430;$i++) {
    $node = $nodes[$i];
    $best = INF;
    $table = 0;
    foreach ($tables as $t => $position) {
        $distance = abs($node['row'] - $position['row']) * 3 + abs($node['column'] - ($position['column'] + $position['column_end'] - 1) / 2);
        if ($distance < $best) {
            $best = $distance;
            $table = $t;
        }
    }
    $seats[$i] = $node + ['table' => $table];
}
file_put_contents($root.'/config/seat-reference.json', json_encode(['tables' => $tables,'seats' => $seats], JSON_PRETTY_PRINT));
copy($root.'/../concilio25/img/concilio/asientos-bg.png', $root.'/public/assets/auditorio.png');
echo "Plano original copiado: 430 sillas y 31 mesas.\n";
