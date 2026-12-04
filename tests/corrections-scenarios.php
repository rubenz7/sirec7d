<?php

// Runs exclusively inside the isolated database created by run.php.
use Concilio\{MemberProfile,SeatPlan,Reports,ReportPdf};

$savedSession = $_SESSION ?? [];
$_SESSION = ['uid' => $u['id'],'version' => $u['session_version'],'seen' => time() - 3600];
check((new Concilio\Auth($k))->current() !== null, 'Sesión permanece abierta tras una hora de inactividad');
$_SESSION['seen'] = time() - 43201;
check((new Concilio\Auth($k))->current() === null, 'Sesión caduca después de 12 horas de inactividad');
$_SESSION = $savedSession;
check(MemberProfile::com('AGUILAR', 'BARRIOS', 'GUILLERMO', '1960-05-27', 250) === 'AUBG6005270250', 'COM reproduce el ejemplo aprobado');
check(MemberProfile::com('CRUZ', '', 'ANA', '2000-01-02', 1) === 'UXXA0001020001', 'COM usa X para apellido materno ausente y vocal faltante');
$profile = ['apellido_paterno' => 'AGUILAR','apellido_materno' => 'BARRIOS','first_name' => 'GUILLERMO','fecha_nacimiento' => '1960-05-27','estado_civil' => 'Casado','direccion_actual' => 'Calle 1','colonia' => 'Centro','ciudad' => 'México','estado'=>'Ciudad de México','sector'=>'1','estatus'=>'Voluntario','grado_estudios'=>'Sin especificar','numero_imss' => '12345678901','country' => 'MX','district' => 1,'grade' => 'ministro','active' => 1];
$jobs = [];
for ($i = 0;$i < 2;$i++) {
    $jobs[] = ['task' => 'member','user' => $u['id'],'data' => $profile];
}
$created = workers($jobs);
check(count(array_filter($created, static fn ($r) => $r['success'])) === 2, 'Altas simultáneas de miembros completadas');
$coms = array_map(static fn ($r) => $r['data']['com'], $created);
check(count(array_unique($coms)) === 2, 'COM consecutivo único ante concurrencia');
$newId = $created[0]['data']['id'];
$original = $k->one('SELECT com FROM members WHERE id=?', [$newId])['com'];
$reg->member($u, $profile + ['id' => $newId,'com' => 'CAMBIO-NO-PERMITIDO']);
check($k->one('SELECT com FROM members WHERE id=?', [$newId])['com'] === $original, 'La edición de un miembro conserva su COM');
rejects(fn () => $reg->member($u, array_replace($profile, ['district' => 18])), 'Servidor rechaza distrito fuera de 1 a 17');
$membersBefore = $k->one('SELECT COUNT(*) n FROM members')['n'];
$guest = $reg->specialPerson($u, $ed, ['first_name' => 'Invitado','last_name' => 'Prueba','country' => 'MX'], false);
check((int)$k->one('SELECT COUNT(*) n FROM members')['n'] === (int)$membersBefore, 'Invitado se registra sin crear miembro ni COM');
$staff = $reg->specialPerson($u, $ed, ['first_name' => 'Operador','last_name' => 'Asistencia','staff_role' => 'Acceso','operator_username' => 'lector-prueba','operator_password' => $pass,'scan_attendance' => 1], true);
$staffRecord = $reg->accessible($u, $staff);
$person = $k->one('SELECT clave_personal FROM persons WHERE id=?', [$staffRecord['person_id']]);
check((bool)preg_match('/^STAFF\d{4,}$/', $person['clave_personal']), 'Personal recibe clave STAFF independiente de COM');
$reg->status($u, $staff, 'approved');
$operator = $k->one("SELECT * FROM accounts WHERE username='lector-prueba'");
check($operator['role'] === 'admin' && Concilio\Auth::can($operator, 'scan') && !Concilio\Auth::can($operator, 'registrations'), 'Operador tiene únicamente permisos de lectores');
$scan = $reg->scan($operator, $ed, $staffRecord['qr_token'], null);
check(!$scan['duplicate'], 'Operador de asistencia registra ingreso');
$k->run("INSERT INTO meal_services(edition_id,title,audience,starts_at,ends_at) VALUES(?,'Cena','staff',?,?)", [$ed,gmdate('Y-m-d H:i:s', time() - 60),gmdate('Y-m-d H:i:s', time() + 60)]);
$staffMeal = $k->id();
rejects(fn () => $reg->scan($operator, $ed, $staffRecord['qr_token'], $staffMeal), 'Operador de asistencia no accede a comidas de staff', 403);
$planEdition = $events->save($u, ['title' => 'Plano de prueba','kind' => 'ordinario','starts_on' => date('Y-m-d'),'ends_on' => date('Y-m-d', time() + 86400),'registration_start' => date('Y-m-d\T00:00', time() - 86400),'registration_end' => date('Y-m-d\T23:59', time() + 86400),'registration_enabled' => 1,'cost' => '0','max_payments' => 3,'smtp_encryption' => 'tls']);
SeatPlan::create($k, $u, $planEdition, []);
$zones = $k->all('SELECT grado_permitido,COUNT(*) total FROM seats WHERE edition_id=? GROUP BY grado_permitido', [$planEdition]);
$zoneCounts = array_column($zones, 'total', 'grado_permitido');
check((int)$zoneCounts['ministro'] === 300 && (int)$zoneCounts['diacono'] === 60 && (int)$zoneCounts['obrero'] === 40, 'Plano original distribuye zonas 300 / 60 / 40');
$registration = $reg->registration($u, $planEdition, $newId);
$metricsRead = new Concilio\ReadModel($k, $u);
$metrics = $metricsRead->one('registration_stats', [$planEdition]);
check((int)$metrics['pending'] === 1 && (int)$metrics['approved'] === 0, 'Dashboard: sin validaciones es pendiente');
$reg->review($u, $registration, ['area' => 'secretariat','approved' => 1,'evidence' => 'Prueba secretaría']);
$metrics = $metricsRead->one('registration_stats', [$planEdition]);
check((int)$metrics['in_progress'] === 1 && (int)$metrics['pending'] === 0, 'Dashboard: una validación es en proceso');
$reg->review($u, $registration, ['area' => 'treasury','approved' => 1,'evidence' => 'Prueba tesorería']);
$metrics = $metricsRead->one('registration_stats', [$planEdition]);
check((int)$metrics['approved'] === 1 && (int)$metrics['in_progress'] === 0, 'Dashboard: ambas validaciones es aprobado');
$wrong = $k->one("SELECT id FROM seats WHERE edition_id=? AND grado_permitido='diacono' LIMIT 1", [$planEdition]);
rejects(fn () => $reg->seat($u, $registration, (int)$wrong['id']), 'Servidor rechaza silla de otro grado', 403);
$right = $k->one("SELECT id FROM seats WHERE edition_id=? AND grado_permitido='ministro' LIMIT 1", [$planEdition]);
$reg->seat($u, $registration, (int)$right['id']);
check((int)$k->one('SELECT seat_id FROM seat_assignments WHERE registration_id=?', [$registration])['seat_id'] === (int)$right['id'], 'Reserva de silla del grado correcto');
$first = $k->one('SELECT * FROM seats WHERE id=?', [$right['id']]);
rejects(fn () => SeatPlan::move($k, $u, $planEdition, ['seat_id' => $right['id'],'dx' => -34]), 'Movimiento fuera del auditorio rechazado');
$reg->editRegistration($u, $registration, ['first_name' => 'GUILLERMO EDITADO','last_name' => 'AGUILAR BARRIOS','email' => 'test@example.invalid','phone' => '123']);
check($reg->accessible($u, $registration)['first_name'] === 'GUILLERMO EDITADO', 'Edición AJAX persiste datos de la inscripción');
$reports = new Reports($k);
foreach (['attendance','meals_staff','meals_conciliar','payments','payment_ledger','districts','grades','pending','approved','in_progress'] as $report) {
    $data = $reports->data($u, $ed, ['report' => $report,'date' => date('Y-m-d')]);
    check(isset($data['heads'],$data['rows']), 'Reporte integrado: '.$report);
}
check(str_starts_with((new ReportPdf($reports->data($u, $planEdition, [])))->bytes(), '%PDF-'), 'Reporte genera PDF real');
