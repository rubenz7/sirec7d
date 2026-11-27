<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$source = new PDO('mysql:host=127.0.0.1;dbname=concilioserver;charset=utf8mb4', 'root', '', [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$copied = 0;
$anomalies = 0;
$k->tx(function () use ($k, $source, &$copied, &$anomalies) {
    $k->one("SELECT numero AS valor FROM consecutivos WHERE nombre='com' FOR UPDATE");
    foreach ($source->query('SELECT id_miembro,com,consecutivo FROM miembros ORDER BY id_miembro') as $old) {
        $link = $k->one("SELECT target_id FROM legacy_links WHERE source_table='miembros' AND source_id=? ORDER BY import_id LIMIT 1", [(string)$old['id_miembro']]);
        if (!$link) {
            continue;
        }
        $m = $k->one('SELECT id,consecutivo FROM members WHERE person_id=?', [$link['target_id']]);
        if (!$m) {
            continue;
        }
        if ($m['consecutivo'] === null) {
            $k->run('UPDATE members SET consecutivo=?,consecutivo_origen=? WHERE id=?', [(int)$old['consecutivo'],(int)$old['consecutivo'],$m['id']]);
            $copied++;
        }
        if ((int)$old['consecutivo'] < 1 || (int)$old['consecutivo'] > 9999) {
            $anomalies++;
        }
    }
    $k->run('UPDATE persons p JOIN members m ON m.person_id=p.id SET p.consecutivo_miembro=m.consecutivo');
    $k->run('UPDATE registrations r JOIN members m ON m.person_id=r.person_id SET r.consecutivo_miembro=m.consecutivo');
    $max = (int)$k->one('SELECT COALESCE(MAX(consecutivo),0) valor FROM members WHERE consecutivo BETWEEN 1 AND 9999')['valor'];
    $k->run("UPDATE consecutivos SET numero=GREATEST(numero,?) WHERE nombre='com'", [$max]);
    foreach ($k->all('SELECT id,settings FROM editions') as $e) {
        $settings = json_decode($e['settings'], true);
        $settings['seat_ranges'] ??= Concilio\Layout::defaults();
        $k->run('UPDATE editions SET settings=? WHERE id=?', [Concilio\Kernel::json($settings),$e['id']]);
        Concilio\Layout::tables($k, (int)$e['id']);
        Concilio\Layout::apply($k, (int)$e['id'], $settings['seat_ranges']);
        foreach ($k->all('SELECT id FROM seats WHERE edition_id=? AND (x<1 OR y<1)', [$e['id']]) as $seat) {
            $placed = false;
            for ($row = 44;$row <= 54 && !$placed;$row++) {
                for ($column = 1;$column <= 34 && !$placed;$column++) {
                    if (!$k->one('SELECT id FROM seats WHERE edition_id=? AND x=? AND y=?', [$e['id'],$column,$row])) {
                        $k->run('UPDATE seats SET x=?,y=? WHERE id=?', [$column,$row,$seat['id']]);
                        $placed = true;
                    }
                }
            }
        }
    }
    $k->audit(null, 'revision.consecutives', 'system', ['copied' => $copied,'out_of_four_digits' => $anomalies,'existing_com_preserved' => true]);
});
foreach (Concilio\Storage::CATEGORIES as $category) {
    Concilio\Storage::directory($category);
}
$root = realpath(dirname(__DIR__).'/storage/uploads');
$categories = [];
foreach ($k->all('SELECT photo FROM persons WHERE photo IS NOT NULL') as $row) {
    $categories[$row['photo']] = 'fotografias';
}
foreach ($k->all('SELECT receipt FROM payments WHERE receipt IS NOT NULL') as $row) {
    $categories[$row['receipt']] = 'comprobantes';
}
foreach ($k->all('SELECT filename,kind FROM registration_documents') as $row) {
    $categories[$row['filename']] = $row['kind'] === 'solicitud' ? 'documentos/solicitudes' : 'documentos/recomendaciones';
}
foreach ($k->all('SELECT settings FROM editions') as $row) {
    $s = json_decode($row['settings'], true);
    foreach (['logo','institution_logo'] as $key) {
        if (!empty($s[$key])) {
            $categories[$s[$key]] = 'identidad/logos';
        }
    }if (!empty($s['background_image'])) {
        $categories[$s['background_image']] = 'fondos';
    }
}
$moved = 0;
foreach (new DirectoryIterator($root) as $file) {
    if (!$file->isFile()) {
        continue;
    }$name = $file->getFilename();
    if (!preg_match('/^[a-f0-9]{48}\.(jpg|png|webp|pdf)$/', $name)) {
        continue;
    }$from = $file->getRealPath();
    $directory = Concilio\Storage::directory($categories[$name] ?? 'archivo');
    $resolved = realpath($directory);
    Concilio\Kernel::require(str_starts_with($from, $root.DIRECTORY_SEPARATOR) && str_starts_with($resolved, $root.DIRECTORY_SEPARATOR), 'La operación sale del almacén privado.');
    $to = $resolved.DIRECTORY_SEPARATOR.$name;
    if (is_file($to)) {
        Concilio\Kernel::require(hash_file('sha256', $from) === hash_file('sha256', $to), 'Archivo destino diferente.');
        continue;
    }
    $hash = hash_file('sha256', $from);
    Concilio\Kernel::require(rename($from, $to) && hash_equals($hash, hash_file('sha256', $to)), 'No se pudo organizar el archivo.');
    $moved++;
}
$k->audit(null, 'storage.organize', 'system', ['moved' => $moved]);
echo "Consecutivos copiados: $copied; heredados fuera de cuatro cifras: $anomalies; archivos organizados: $moved.\n";
