<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$source = new PDO('mysql:host=127.0.0.1;dbname=concilioserver;charset=utf8mb4', 'root', '', [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$current = [];
foreach ($source->query('SELECT * FROM conciliares')->fetchAll() as $row) {
    $current[$row['idConciliar']] = $row;
}
$changed = [];
foreach ($k->all("SELECT payload FROM legacy_records WHERE source_table='conciliares'") as $record) {
    $old = json_decode($record['payload'], true);
    $now = $current[$old['idConciliar']] ?? [];
    $fields = [];
    foreach ($old as $key => $value) {
        if (($now[$key] ?? null) != $value) {
            $fields[] = $key;
        }
    }if ($fields) {
        $changed[] = ['id' => $old['idConciliar'],'changed_fields' => $fields];
    }
}
echo json_encode(['changed_records' => count($changed),'changes' => $changed], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n";
