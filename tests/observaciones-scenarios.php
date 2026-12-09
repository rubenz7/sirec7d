<?php

use Concilio\{Badges,Refinements,RuntimePrivileges,PaymentReceipt};

$refine = new Refinements($k);
RuntimePrivileges::apply($admin, $name);
$runtimeLocal = require $root.'/config/local.php';
$runtimeConfig = array_replace($config, ['db_user' => $runtimeLocal['db_user'],'db_password' => $runtimeLocal['db_password']]);
$runtime = new Concilio\Kernel($runtimeConfig);
$runtimeRevisions = new Concilio\Revisions($runtime);
$obsDay = date('Y-m-d');
$obsEd = $events->save($u, ['title' => 'Pruebas observaciones','kind' => 'ordinario','starts_on' => $obsDay,'ends_on' => $obsDay,'registration_start' => date('Y-m-d\T00:00', time() - 86400),'registration_end' => date('Y-m-d\T23:59', time() + 86400),'registration_enabled' => 1,'cost' => '100','courtesy_cost' => '30','max_payments' => 3,'smtp_encryption' => 'tls']);
$obsMember = $reg->member($u, ['com' => 'OBS-REGISTRO','first_name' => 'Prueba','last_name' => 'Operación','country' => 'MX','district' => 1,'grade' => 'ministro','active' => 1]);
$fixture = $root.'/storage/observaciones-upload-'.bin2hex(random_bytes(8)).'.png';
$image = imagecreatetruecolor(3, 3);
imagepng($image, $fixture);
imagedestroy($image);
$GLOBALS['sirecUploadFixture'] = $fixture;
$upload = ['tmp_name' => $fixture,'size' => filesize($fixture),'error' => UPLOAD_ERR_OK];
$cleanup = [];
try {
    $data = ['member_id' => $obsMember,'request_key' => 'obs-runtime-registration','amount' => '10','reference' => 'PRUEBA','receipt' => $upload,'solicitud' => $upload];
    $obsReg = $runtimeRevisions->register($u, $obsEd, $data);
    check($obsReg > 0, 'Inscripción completa funciona con privilegios reales de ejecución');
    check($runtimeRevisions->register($u, $obsEd, $data) === $obsReg, 'Reintento real no necesita modificar tabla de solicitudes');
    $payment = $k->one('SELECT * FROM payments WHERE registration_id=?', [$obsReg]);
    $cleanup[] = $payment['receipt'];
    $doc = $k->one('SELECT * FROM registration_documents WHERE registration_id=? AND fecha_eliminacion IS NULL', [$obsReg]);
    $cleanup[] = $doc['filename'];
    rejects(fn () => $reg->document($u, $obsReg, ['kind' => 'solicitud','document' => $upload]), 'No duplica el documento vigente', 409);
    $ownAccount = $k->one('SELECT a.* FROM accounts a JOIN registrations r ON r.person_id=a.person_id WHERE r.id=?', [$obsReg]);
    rejects(fn () => (new Refinements($runtime))->documentRemove($ownAccount, $obsReg, (int)$doc['id']), 'Conciliar no elimina su documento aunque no esté validado', 403);
    rejects(fn () => (new Refinements($runtime))->receiptRemove($ownAccount, $obsReg, (int)$payment['id']), 'Conciliar no elimina su pago ni comprobante', 403);
    check($k->one('SELECT fecha_eliminacion FROM registration_documents WHERE id=?', [$doc['id']])['fecha_eliminacion'] === null, 'Documento del conciliar permanece después de un intento de eliminación');
    (new Refinements($runtime))->documentRemove($u, $obsReg, (int)$doc['id']);
    check($k->one('SELECT fecha_eliminacion FROM registration_documents WHERE id=?', [$doc['id']])['fecha_eliminacion'] !== null, 'Eliminar documento conserva trazabilidad con privilegios reales');
    $reg->document($u, $obsReg, ['kind' => 'solicitud','document' => $upload]);
    $cleanup[] = $k->one('SELECT filename FROM registration_documents WHERE registration_id=? AND fecha_eliminacion IS NULL', [$obsReg])['filename'];
    check((int)$k->one('SELECT COUNT(*) n FROM registration_documents WHERE registration_id=? AND fecha_eliminacion IS NULL', [$obsReg])['n'] === 1, 'Permite sustituir documento después de retirar el anterior');
    (new Refinements($runtime))->receiptRemove($u, $obsReg, (int)$payment['id']);
    check($k->one('SELECT receipt FROM payments WHERE id=?', [$payment['id']])['receipt'] === null, 'Eliminar pago retira el comprobante operativo y conserva auditoría');
    rejects(fn () => $reg->pay($u, $obsReg, ['amount' => '10.50','reference' => 'PRUEBA','request_key' => 'decimal']), 'Pago rechaza decimales en el servidor');
    rejects(fn () => $reg->pay($u, $obsReg, ['amount' => '$10','reference' => 'PRUEBA','request_key' => 'symbol']), 'Pago rechaza signo de pesos en el servidor');
    $discountMember = $reg->member($u, ['com' => 'OBS-CORTESIA','first_name' => 'Prueba','last_name' => 'Cortesía','country' => 'MX','district' => 1,'grade' => 'ministro','active' => 1]);
    $discount = $runtimeRevisions->register($u, $obsEd, ['member_id' => $discountMember,'request_key' => 'obs-discount','courtesy' => 1,'amount' => '15','reference' => 'PRUEBA','receipt' => $upload]);
    $cleanup[] = $k->one('SELECT receipt FROM payments WHERE registration_id=?', [$discount])['receipt'];
    check((int)$reg->accessible($u, $discount)['cost_cents'] === 3000, 'Cortesía toma tarifa reducida configurada y exige primer pago');
    $reg->review($u, $obsReg, ['area' => 'secretariat','approved' => 1,'evidence' => 'Prueba']);
    check($refine->state($reg->accessible($u, $obsReg)) === 'in_progress', 'Una validación muestra En proceso');
    $reg->review($u, $obsReg, ['area' => 'treasury','approved' => 1,'evidence' => 'Prueba']);
    check($refine->state($reg->accessible($u, $obsReg)) === 'approved', 'Dos validaciones muestran Aprobada');
    $payment['id'] = $reg->pay($u, $obsReg, ['amount' => '10','payment_method' => 'efectivo','request_key' => 'obs-cash-replacement']);
    $pdf = PaymentReceipt::download($runtime, $u, $obsReg, (int)$payment['id']);
    check(str_starts_with($pdf, '%PDF-') && str_contains($pdf, '/MediaBox [0 0 396.00 612.00]'), 'Recibo real tiene tamaño media carta');
    rejects(fn () => PaymentReceipt::download($k, $users[0], $obsReg, (int)$payment['id']), 'Recibo de otra persona no es accesible', 403);
    rejects(fn () => PaymentReceipt::download($k, $mesa, $obsReg, (int)$payment['id']), 'Mesa conciliar no consulta recibos financieros', 403);
    $foreign1 = $reg->specialPerson($u, $obsEd, ['first_name' => 'Juan','last_name' => 'Prueba','country' => 'US','grade' => 'ministro'], false);
    $foreign2 = $reg->specialPerson($u, $obsEd, ['first_name' => 'Juan','last_name' => 'Prueba','country' => 'US','grade' => 'ministro'], false);
    $key1 = $reg->accessible($u, $foreign1)['com'];
    $key2 = $reg->accessible($u, $foreign2)['com'];
    check((bool)preg_match('/^PUJ0101XX[A-Z]{2}\d$/', $key1) && $key1 !== $key2, 'Invitados del mismo país e iniciales reciben claves aleatorias distintas');
    rejects(fn () => $reg->pay($u, $foreign1, ['amount' => '10','reference' => 'PRUEBA','request_key' => 'guest-pay']), 'Invitado exento no admite pagos');
    $key = $reg->accessible($u, $obsReg)['qr_token'];
    check($key === 'OBS-REGISTRO', 'QR del conciliar contiene sólo su COM');
    $path = Badges::ensure($key);
    $hash = hash_file('sha256', $path);
    $mtime = filemtime($path);
    Badges::ensure($key);
    check(hash_file('sha256', $path) === $hash && filemtime($path) === $mtime, 'Consultar QR reutiliza el PNG sin regenerarlo');
    file_put_contents($path, substr(file_get_contents($path), 0, 32));
    check(!Badges::exists($key), 'QR incompleto se detecta como pendiente');
    Badges::ensure($key);
    check(hash_file('sha256', $path) === $hash, 'Reparar PNG conserva exactamente el contenido COM');
    check(Refinements::local('2026-10-27 18:00:00') === '27/10/2026 12:00', 'Todas las horas visibles se convierten a CDMX');
    $refine->memberArchive($u, $discountMember);
    check(!(bool)$k->one('SELECT active FROM members WHERE id=?', [$discountMember])['active'] && $reg->accessible($u, $discount) !== null, 'Eliminar miembro conserva inscripción e historial');
    Concilio\SeatPlan::create($k, $u, $obsEd, []);
    check($refine->bulkSeats($u, $obsEd, ['mode' => 'range','from' => 1,'to' => 3,'disabled' => 1]) === 3, 'Bloqueo masivo aplica a un rango');
    check($refine->bulkSeats($u, $obsEd, ['mode' => 'list','numbers' => '1,2,3','disabled' => 0]) === 3, 'Liberación masiva aplica a lista de sillas');
    $s1 = (int)$k->one("SELECT id FROM seats WHERE edition_id=? AND label='1'", [$obsEd])['id'];
    $reg->seat($u, $obsReg, $s1);
    rejects(fn () => $refine->bulkSeats($u, $obsEd, ['mode' => 'table','table' => 1,'disabled' => 1]), 'No bloquea una mesa con reservas activas', 409);
    check(!(bool)$k->one('SELECT disabled FROM seats WHERE id=?', [$s1])['disabled'], 'Bloqueo rechazado no deja cambios parciales');
    Concilio\Layout::change($k, $u, $obsEd, ['operation' => 'add_table','table' => 98,'row' => 50,'column' => 25,'width' => 2,'shape' => 'cuadrada']);
    check((int)$k->one('SELECT alto FROM mesas_evento WHERE edicion_id=? AND mesa=?', [$obsEd,'98'])['alto'] === 2, 'Mesa cuadrada conserva alto y ancho en el plano');
    Concilio\Layout::change($k,$u,$obsEd,['operation'=>'resize_table','table'=>98,'width'=>1,'height'=>2]);
    check((int)$k->one('SELECT ancho FROM mesas_evento WHERE edicion_id=? AND mesa=?',[$obsEd,'98'])['ancho']===1,'El editor guarda el ancho de una mesa redimensionada');
    Concilio\Layout::change($k,$u,$obsEd,['operation'=>'resize_table','table'=>98,'width'=>2,'height'=>2]);
    Concilio\Layout::change($k,$u,$ed2,['operation'=>'add_table','table'=>99,'row'=>50,'column'=>20,'with_chairs'=>1]);
    check((int)$k->one('SELECT COUNT(*) n FROM seats WHERE edition_id=? AND table_label=?',[$ed2,'99'])['n']===14,'Una mesa estándar se puede crear con sus 14 sillas');
    rejects(fn()=>Concilio\Layout::change($k,$u,$ed2,['operation'=>'resize_table','table'=>99,'width'=>7,'height'=>1]),'Una mesa redimensionada no cubre una silla',409);
    $cover = $k->one('SELECT s.x,s.y FROM seats s WHERE s.edition_id=? AND s.visible=1 AND s.x<=33 AND s.y<=53 AND NOT EXISTS(SELECT 1 FROM mesas_evento t WHERE t.edicion_id=s.edition_id AND t.activo=1 AND t.columna<s.x+2 AND t.columna+t.ancho>s.x AND t.fila<s.y+2 AND t.fila+t.alto>s.y) LIMIT 1', [$obsEd]);
    check($cover !== null, 'Existe un área de prueba con silla fuera de la superficie de mesas');
    rejects(fn () => Concilio\SeatPlan::move($k, $u, $obsEd, ['table' => 98,'dx' => (int)$cover['x'] - 25,'dy' => (int)$cover['y'] - 50]), 'No mueve una mesa sobre sillas de otra mesa', 409);
    $person = $reg->accessible($u, $obsReg)['person_id'];
    $k->run('UPDATE persons SET first_name=?,last_name=? WHERE id=?', [str_repeat('A', 100),str_repeat('B', 140),$person]);
    $k->run('UPDATE editions SET title=? WHERE id=?', [str_repeat('Concilio ', 21).'X',$obsEd]);
    $k->run('UPDATE payments SET reference=? WHERE id=?', [str_repeat('R', 120),$payment['id']]);
    $longReceipt = PaymentReceipt::download($k, $u, $obsReg, (int)$payment['id']);
    check(preg_match_all('/\/Type \/Page\b/', $longReceipt) === 1, 'Recibo mantiene una media carta con campos de longitud máxima');
} finally {
    unset($GLOBALS['sirecUploadFixture']);
    if (is_file($fixture)) {
        unlink($fixture);
    }foreach ($cleanup as $file) {
        if ($file && is_file(Concilio\Storage::path($file))) {
            unlink(Concilio\Storage::path($file));
        }
    }
}
