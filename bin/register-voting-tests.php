<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
use Concilio\{Kernel,Auth,Badges};

$options = getopt('', ['edition:','actor:','output:','batch:']);
$edition = (int)($options['edition'] ?? 0);
$actor = (int)($options['actor'] ?? 0);
$batch = (string)($options['batch'] ?? '');
$output = (string)($options['output'] ?? '');
Kernel::require($batch !== '' && strlen($batch) <= 100 && $edition > 0 && $actor > 0, 'Indica --edition, --actor, --batch y --output.');
$directory = realpath(dirname($output));
$webroot = realpath(dirname(__DIR__, 2));
Kernel::require($directory !== false && !str_starts_with(strtolower(str_replace('\\', '/', $directory)).'/', strtolower(str_replace('\\', '/', $webroot)).'/'), 'La lista de accesos debe guardarse fuera de la raíz web.');
$user = $k->one("SELECT * FROM accounts WHERE id=? AND role='superadmin' AND active=1", [$actor]);
Kernel::require($user !== null, 'Se requiere una cuenta superadministradora activa.');
$report = $k->tx(function () use ($k, $edition, $user, $batch, $output) {
    $event = $k->one('SELECT * FROM editions WHERE id=? FOR UPDATE', [$edition]);
    Kernel::require($event !== null && $event['estado_evento'] === 'programado', 'La edición debe estar programada.');
    $previous = $k->one("SELECT id FROM audit_log WHERE action='test.registration_batch' AND entity=? AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.batch'))=?", ['edition:'.$edition,$batch]);
    Kernel::require(!$previous, 'Este lote ya se ejecutó. No se crearán otras 25 inscripciones.', 409);
    Kernel::require(!file_exists($output), 'El archivo de salida ya existe.');
    $members = $k->all("SELECT m.*,p.first_name,p.last_name,p.country,p.country_name,p.district,p.email,p.photo FROM members m JOIN persons p ON p.id=m.person_id LEFT JOIN fichas_miembro f ON f.miembro_id=m.id WHERE m.active=1 AND m.grade='ministro' AND p.country='MX' AND m.eliminado_definitivo_el IS NULL AND COALESCE(f.finado,0)=0 AND NOT EXISTS(SELECT 1 FROM registrations r WHERE r.person_id=p.id AND r.edition_id=?) AND NOT EXISTS(SELECT 1 FROM accounts a WHERE a.person_id=p.id OR a.username=m.com) ORDER BY RAND() LIMIT 25", [$edition]);
    Kernel::require(count($members) === 25, 'No hay 25 ministros mexicanos disponibles sin inscripción ni cuenta previa.');
    $csv = fopen('php://temp', 'w+');
    fwrite($csv, "\xEF\xBB\xBF");
    fputcsv($csv, ['Edición','Inscripción','COM / usuario','Nombre','Distrito','Contraseña temporal','Estado','Nota'], ',', '"', '');
    $ids = [];
    foreach ($members as $m) {
        $k->one('SELECT id FROM members WHERE id=? FOR UPDATE', [$m['id']]);
        $password = bin2hex(random_bytes(12));
        $account = (new Auth($k))->save($user, ['username' => $m['com'],'person_id' => $m['person_id'],'role' => 'user','password' => $password]);
        $snapshot = $m;
        $snapshot['prueba_votacion'] = true;
        $snapshot['lote_prueba'] = $batch;
        $k->run("INSERT INTO registrations(edition_id,person_id,participant_type,grade,district,country,courtesy,cost_cents,qr_token,snapshot,created_by,consecutivo_miembro) VALUES(?,?,'conciliar',?,?,?,0,?,?,?,?,?)", [$edition,$m['person_id'],$m['grade'],$m['district'],$m['country'],$event['cost_cents'],bin2hex(random_bytes(24)),Kernel::json($snapshot),$user['id'],$m['consecutivo']]);
        $id = $k->id();
        foreach (['secretariat','treasury'] as $area) {
            $k->run('INSERT INTO registration_reviews(registration_id,area,approved,reviewer_id,evidence,version_revision) VALUES(?,?,1,?,?,1)', [$id,$area,$user['id'],'PRUEBA AUTORIZADA: aprobación para pruebas de votación. No acredita pago ni asistencia. Lote '.$batch]);
            $k->audit((int)$user['id'], 'registration.review', 'registration:'.$id, ['area' => $area,'approved' => 1,'test_batch' => $batch,'no_payment_recorded' => true]);
        }
        $k->run("UPDATE registrations SET status='approved' WHERE id=?", [$id]);
        Badges::ensure($m['com']);
        $k->audit((int)$user['id'], 'registration.create', 'registration:'.$id, ['edition' => $edition,'test_batch' => $batch,'registration_window_exception' => true,'no_payment_recorded' => true,'no_attendance_recorded' => true]);
        $a = $k->one('SELECT password_hash,active,must_reset FROM accounts WHERE id=?', [$account]);
        Kernel::require((bool)$a['active'] && (bool)$a['must_reset'] && password_verify($password, $a['password_hash']), 'No se pudo verificar el acceso individual.');
        fputcsv($csv, [$event['title'],$id,$m['com'],$m['first_name'].' '.$m['last_name'],$m['district'],$password,'Aprobado','Prueba; cambiar contraseña y registrar asistencia antes de abrir ronda'], ',', '"', '');
        $ids[] = $id;
    }
    rewind($csv);
    $contents = stream_get_contents($csv);
    fclose($csv);
    $stream = fopen($output, 'x');
    Kernel::require($stream !== false, 'No se pudo crear el archivo privado.');
    $k->onRollback(static function () use ($output) {
        if (is_file($output)) {
            unlink($output);
        }
    });
    $written = fwrite($stream, $contents);
    fclose($stream);
    Kernel::require($written === strlen($contents), 'La lista de accesos no se escribió completa.');
    $k->audit((int)$user['id'], 'test.registration_batch', 'edition:'.$edition, ['batch' => $batch,'registrations' => $ids,'count' => 25,'credentials_file' => $output,'emails_sent' => false,'payments_created' => false,'attendance_created' => false,'window_unchanged' => true]);
    return ['edition' => $edition,'created' => count($ids),'registration_ids' => $ids,'credentials_file' => $output,'accounts_verified' => 25,'must_change_password' => true,'attendance_required' => true];
});
echo Kernel::json($report).PHP_EOL;
