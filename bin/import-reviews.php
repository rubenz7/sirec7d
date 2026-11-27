<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$import = $k->one("SELECT id FROM legacy_imports WHERE source_db='concilioserver' ORDER BY id LIMIT 1");
if (!$import) {
    exit("No existe la importación de concilioserver.\n");
}
$actor = (int)$k->one("SELECT id FROM accounts WHERE role='superadmin' ORDER BY id LIMIT 1")['id'];
$count = 0;
$k->tx(function () use ($k, $import, $actor, &$count) {
    foreach ($k->all("SELECT payload FROM legacy_records WHERE import_id=? AND source_table='validacionregistro'", [$import['id']]) as $r) {
        $v = json_decode($r['payload'], true);
        $link = $k->one("SELECT target_id FROM legacy_links WHERE import_id=? AND source_table='conciliares' AND source_id=?", [$import['id'],(string)$v['idConciliar']]);
        if (!$link) {
            continue;
        }
        foreach (['secretariat' => 'valSecretaria','treasury' => 'valTeso'] as $area => $key) {
            $count += $k->run('INSERT IGNORE INTO registration_reviews(registration_id,area,approved,reviewer_id,evidence) VALUES(?,?,?,?,?)', [$link['target_id'],$area,(int)!empty($v[$key]),$actor,'Importación histórica, validación '.$v['idValidacion'].'. Actor de importación; validador original conservado en archivo.']);
        }
        if (!empty($v['valSecretaria'])) {
            $k->run('UPDATE registration_documents SET approved=1 WHERE registration_id=?', [$link['target_id']]);
        }
    }
    $k->audit($actor, 'legacy.reviews', 'import:'.$import['id'], ['reviews_added' => $count]);
});
echo "Validaciones históricas incorporadas: $count\n";
