<?php

// Completa archivos privados y serializaciones de la migración inicial. Idempotente.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
use Concilio\Kernel;

$root = dirname(__DIR__);
$report = json_decode(file_get_contents($root.'/storage/import-report.json'), true);
$import = $report['import_id'];
$actor = (int)$k->one("SELECT id FROM accounts WHERE role='superadmin' ORDER BY id LIMIT 1")['id'];
$copy = function (string $folder, ?string $name): ?string {
    if (!$name || $name === '0') {
        return null;
    }$file = dirname(__DIR__, 2).'/concilio25/img/'.$folder.'/'.basename($name);
    if (!is_file($file)) {
        return null;
    }$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
    $ext = match($mime) {
        'application/pdf' => 'pdf','image/jpeg' => 'jpg','image/png' => 'png','image/webp' => 'webp',default => null
    };
    if (!$ext) {
        return null;
    }$new = bin2hex(random_bytes(24)).'.'.$ext;
    $dest = dirname(__DIR__).'/storage/uploads/'.$new;
    if ($ext === 'pdf') {
        copy($file, $dest);
    } else {
        $sz = @getimagesize($file);
        if (!$sz || $sz[0] * $sz[1] > 24000000) {
            return null;
        }$img = @imagecreatefromstring(file_get_contents($file));
        if (!$img) {
            return null;
        }match($ext) {
            'jpg' => imagejpeg($img, $dest, 88),'png' => imagepng($img, $dest),'webp' => imagewebp($img, $dest, 88)
        };
        imagedestroy($img);
    }return $new;
};
$missing = [];
$copied = 0;
foreach ($k->all("SELECT l.source_id,l.target_id,r.snapshot FROM legacy_links l JOIN registrations r ON r.id=l.target_id WHERE l.import_id=? AND l.source_table='conciliares'", [$import]) as $l) {
    $s = json_decode($l['snapshot'], true);
    foreach (['solicitud' => 'solicitudes','recomendacion' => 'recomendaciones'] as $kind => $folder) {
        if ($k->one('SELECT id FROM registration_documents WHERE registration_id=? AND kind=?', [$l['target_id'],$kind])) {
            continue;
        }$file = $copy($folder, $s[$kind] ?? null);
        if ($file) {
            $k->run('INSERT INTO registration_documents(registration_id,kind,filename,uploaded_by) VALUES(?,?,?,?)', [$l['target_id'],$kind,$file,$actor]);
            $copied++;
        } elseif (!empty($s[$kind]) && $s[$kind] !== '0') {
            $missing[] = ['registration' => $l['target_id'],'kind' => $kind];
        }
    }
}
foreach ($k->all("SELECT payload FROM legacy_records WHERE import_id=? AND source_table='pagos'", [$import]) as $r) {
    $p = json_decode($r['payload'], true);
    for ($i = 1;$i <= 3;$i++) {
        $pay = $k->one('SELECT id,receipt FROM payments WHERE idempotency_key=?', ['legacy-'.$p['idPago'].'-'.$i]);
        if (!$pay || $pay['receipt']) {
            continue;
        }$file = $copy('comprobantes', $p['comprobante'.$i] ?? null);
        if ($file) {
            $k->run('UPDATE payments SET receipt=? WHERE id=?', [$file,$pay['id']]);
            $copied++;
        } elseif (!empty($p['comprobante'.$i]) && $p['comprobante'.$i] !== '0') {
            $missing[] = ['payment' => $pay['id'],'kind' => 'receipt'];
        }
    }
}
// MySQL normaliza el orden de las claves JSON. Se recuperan los bytes originales
// sólo si reproducen EXACTAMENTE la firma existente; jamás se modifica una firma.
$admin = new PDO('mysql:host=127.0.0.1;dbname=concilioid7;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach ($k->all('SELECT * FROM audit_log WHERE payload_bytes IS NULL ORDER BY id') as $a) {
    $p = json_decode($a['payload'], true);
    $original = match($a['action']) {
        'installation' => ['schema' => $p['schema']],'edition.save' => ['title' => $p['title']],'legacy.import' => ['source' => $p['source'],'edition' => $p['edition'],'manifest' => $report['manifest'],'issues' => $p['issues']],default => null
    };
    if (!$original) {
        throw new RuntimeException('No se pudo recuperar la serialización original #'.$a['id']);
    }$bytes = Kernel::json($original);
    $hash = hash_hmac('sha256', implode('|', [$a['previous_hash'],$a['actor_id'] ?? '',$a['action'],$a['entity'],$bytes,$a['created_at']]), $k->key());
    if (!hash_equals($hash, $a['entry_hash'])) {
        throw new RuntimeException('Firma previa inválida #'.$a['id']);
    }$q = $admin->prepare(Concilio\Schema::sql('UPDATE audit_log SET payload_bytes=? WHERE id=? AND payload_bytes IS NULL'));
    $q->execute([$bytes,$a['id']]);
}
$k->audit($actor, 'legacy.files', 'import:'.$import, ['copied' => $copied,'missing' => count($missing)]);
file_put_contents($root.'/storage/import-files-report.json', Kernel::json(['copied' => $copied,'missing' => $missing]));
echo "Archivos incorporados: $copied; faltantes documentados: ".count($missing)."\n";
