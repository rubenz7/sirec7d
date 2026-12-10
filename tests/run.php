<?php

declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Concilio\{Kernel,Auth,Registry,Events,Elections,Problem};

$root = dirname(__DIR__);
$name = 'concilioid7_test_'.date('YmdHis');
$admin = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (glob($root.'/database/*.sql') as $file) {
    $admin->exec(str_replace('concilioid7', $name, file_get_contents($file)));
}
$config = ['base_url' => '/concilio/public','dsn' => 'mysql:host=127.0.0.1;dbname='.$name.';charset=utf8mb4','db_user' => 'root','db_password' => '','timezone' => 'America/Mexico_City','key' => base64_encode(random_bytes(32))];
$k = new Kernel($config);
$configPath = $root.'/storage/'.$name.'.php';
file_put_contents($configPath, '<?php return '.var_export($config, true).';');
$checks = [];
function check(bool $v, string $label): void
{
    global $checks;
    if (!$v) {
        throw new RuntimeException('FAIL: '.$label);
    }$checks[] = $label;
    echo 'OK '.$label."\n";
}
function rejects(callable $f, string $label, ?int $status = null): void
{
    try {
        $f();
    } catch (Problem $e) {
        check($status === null || $e->status === $status, $label);
        return;
    }throw new RuntimeException('FAIL expected rejection: '.$label);
}
function workers(array $jobs): array
{
    global $configPath;
    $processes = [];
    foreach ($jobs as $d) {
        $pipes = [];
        $p = proc_open([PHP_BINARY,__DIR__.'/worker.php',$configPath,base64_encode(json_encode($d))], [0 => ['pipe','r'],1 => ['pipe','w'],2 => ['pipe','w']], $pipes);
        fclose($pipes[0]);
        $processes[] = [$p,$pipes];
    }$out = [];
    foreach ($processes as [$p,$pipes]) {
        $text = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($p);
        $r = json_decode($text, true);
        if (!$r) {
            throw new RuntimeException('Worker error '.$text.$err);
        }$out[] = $r;
    }return $out;
}
try {
    check(Concilio\LegacyEncoding::repair("MARTÃ\u{008D}NEZ GARCÃ\u{008D}A")==='MARTÍNEZ GARCÍA','Repara vocales con codificación Latin-1 incorrecta');
    check(Concilio\LegacyEncoding::repair('JOSÃ‰ NÃšÃ‘EZ')==='JOSÉ NÚÑEZ','Recupera acentos y eñes de Windows-1252');
    check(Concilio\LegacyEncoding::repair('ÁNGEL JIMÃƒâ€°NEZ MUÑOZ')==='ÁNGEL JIMÉNEZ MUÑOZ','Corrige codificación repetida y conserva los caracteres correctos');
    $rulesNoVote = ['eligible_count'=>7,'denominator'=>'cast','threshold'=>'absolute','method'=>'majority','seats'=>1,'nonvoter_policy'=>'exclude'];
    $candidateNoVote = [['id'=>1],['id'=>2]];
    $ballotsNoVote = [['kind'=>'valid','selections'=>'[1]'],['kind'=>'valid','selections'=>'[1]'],['kind'=>'abstain','selections'=>'[]']];
    $excluded = Elections::calculate($rulesNoVote,$candidateNoVote,$ballotsNoVote);
    $rulesNoVote['nonvoter_policy']='include';
    $included = Elections::calculate($rulesNoVote,$candidateNoVote,$ballotsNoVote);
    check($excluded['cast']===3 && $excluded['not_cast']===4 && $excluded['abstain_total']===5 && $excluded['base']===3 && $excluded['threshold']===2 && $excluded['winners']===[1], 'Abstención por no votar excluida de la base conserva las boletas reales');
    check($included['cast']===3 && $included['not_cast']===4 && $included['abstain_total']===5 && $included['base']===7 && $included['threshold']===4 && $included['winners']===[], 'Abstención por no votar incluida modifica la base y el umbral sin crear boletas');
    unset($rulesNoVote['nonvoter_policy']);
    $legacy = Elections::calculate($rulesNoVote,$candidateNoVote,$ballotsNoVote);
    check($legacy['base']===3 && $legacy['abstain_total']===1, 'Rondas anteriores conservan sus reglas históricas');
    $porcentaje = ['eligible_count'=>25,'denominator'=>'eligible','threshold'=>'two_thirds','method'=>'majority','seats'=>1];
    $conteo = Elections::calculate($porcentaje, [['id'=>1]], []);
    check($conteo['threshold'] === 17, 'Dos tercios se redondea hacia arriba');
    $porcentaje['threshold'] = 'three_quarters';
    check(Elections::calculate($porcentaje, [['id'=>1]], [])['threshold'] === 19, 'Tres cuartos se redondea hacia arriba');
    $porcentaje['threshold'] = 'percentage'; $porcentaje['threshold_basis_points'] = 6000;
    check(Elections::calculate($porcentaje, [['id'=>1]], [])['threshold'] === 15, 'Porcentaje exacto se alcanza sin exigir un voto adicional');
    $porcentaje['eligible_count'] = 0;
    check(Elections::calculate($porcentaje, [['id'=>1]], [])['winners'] === [], 'No declara ganador con cero votos y umbral porcentual');
    Concilio\PasswordPolicy::validate('Abcdef12', 'Abcdef12');
    check(true, 'Contraseña de ocho caracteres aceptada');
    rejects(fn()=>Concilio\PasswordPolicy::validate('Abcde12', 'Abcde12'), 'Contraseña de siete caracteres rechazada');
    rejects(fn()=>Concilio\PasswordPolicy::validate('Abcdef12', 'Abcdef13'), 'Confirmación de contraseña distinta rechazada');
    $pass = 'Prueba-transacciones-2026!';
    $k->run("INSERT INTO accounts(username,password_hash,role,capabilities) VALUES(?,?,'superadmin','[]')", ['test-admin',password_hash($pass, PASSWORD_DEFAULT)]);
    $u = $k->one('SELECT * FROM accounts WHERE id=1');
    $events = new Events($k);
    $reg = new Registry($k);
    $elect = new Elections($k);
    $day = date('Y-m-d');
    $ed = $events->save($u, ['title' => 'Prueba','kind' => 'ordinario','starts_on' => $day,'ends_on' => date('Y-m-d', time() + 86400),'registration_start' => date('Y-m-d\T00:00', time() - 86400),'registration_end' => date('Y-m-d\T23:59', time() + 86400),'registration_enabled' => 1,'self_registration' => 1,'cost' => '100','max_payments' => 3,'primary_color' => '#142134','secondary_color' => '#425774','allow_null' => 1,'identity_report' => 1,'smtp_encryption' => 'tls','duration_seconds' => 600]);
    $ed2 = $events->save($u, ['title' => 'Otra edición','kind' => 'extraordinario','starts_on' => $day,'ends_on' => $day,'registration_start' => date('Y-m-d\T00:00', time() - 86400),'registration_end' => date('Y-m-d\T23:59', time() + 86400),'registration_enabled' => 1,'cost' => '100','max_payments' => 3,'primary_color' => '#142134','secondary_color' => '#425774','smtp_encryption' => 'tls']);
    $members = [];
    $regs = [];
    $users = [];
    for ($i = 1;$i <= 6;$i++) {
        $mid = $reg->member($u, ['com' => 'TEST-'.$i,'first_name' => 'Persona '.$i,'last_name' => 'Prueba','country' => $i === 5 ? 'US' : 'MX','country_name' => $i === 5 ? 'Estados Unidos' : 'México','district' => $i === 5 ? null : ($i === 6 ? 2 : 1),'grade' => $i === 4 ? 'diacono' : 'ministro','active' => 1,'email' => 'test'.$i.'@example.invalid']);
        $members[] = $mid;
        $pid = $k->one('SELECT person_id FROM members WHERE id=?', [$mid])['person_id'];
        $k->run("INSERT INTO accounts(person_id,username,password_hash,role,capabilities) VALUES(?,?,?,'user','[]')", [$pid,'voter-'.$i,password_hash($pass, PASSWORD_DEFAULT)]);
        $users[] = $k->one('SELECT * FROM accounts WHERE person_id=?', [$pid]);
        $rid = $reg->registration($u, $ed, $mid);
        $regs[] = $rid;
        $reg->status($u, $rid, 'approved');
        if ($i !== 3) {
            $reg->scan($u, $ed, $k->one('SELECT qr_token FROM registrations WHERE id=?', [$rid])['qr_token'], null);
        }
    }
    check($reg->registration($u, $ed, $members[0]) === $regs[0], 'Inscripción repetida devuelve la misma inscripción');
    $rid2 = $reg->registration($u, $ed2, $members[0]);
    check($rid2 !== $regs[0], 'Una persona mantiene inscripciones independientes por edición');
    $district = $u;
    $district['role'] = 'admin';
    $district['district'] = 2;
    $district['capabilities'] = '["members","registrations","payments","seats","elections"]';
    rejects(fn () => $reg->accessible($district, $regs[0]), 'Distrito ajeno denegado', 403);
    rejects(fn () => $events->save($district, []), 'Administrador no modifica ajustes', 403);
    rejects(fn () => $elect->create($district, $ed, []), 'Elecciones denegadas a administradores con alcance distrital', 403);
    rejects(fn () => $reg->member($users[0], []), 'Usuario no modifica directorio', 403);
    $payment = $reg->pay($u, $regs[0], ['amount' => '40','reference' => 'REF','request_key' => 'payment-retry-0001']);
    check($reg->pay($u, $regs[0], ['amount' => '40','reference' => 'REF','request_key' => 'payment-retry-0001']) === $payment, 'Pago idempotente');
    rejects(fn () => $reg->pay($u, $regs[0], ['amount' => '41','reference' => 'REF','request_key' => 'payment-retry-0001']), 'Reintento de pago con contenido diferente rechazado', 409);
    $reg->confirm($u, $payment, 'confirmed');
    $cashier=array_replace($u,['role'=>'admin','tipo_administrador'=>'tesoreria','capabilities'=>'["payments"]']);
    rejects(fn () => $reg->confirm($cashier, $payment, 'rejected'), 'Pago revisado no se modifica por un administrador ordinario', 403);
    rejects(fn () => $reg->pay($u, $regs[0], ['amount' => '61','reference' => 'EXCESS','request_key' => 'payment-retry-0002']), 'Pago excedente rechazado');
    $reg->layout($u, $ed, ['tables' => 1,'chairs' => 2]);
    $reg->layout($u, $ed2, ['tables' => 1,'chairs' => 1]);
    $seats = $k->all('SELECT * FROM seats WHERE edition_id=? ORDER BY id', [$ed]);
    $other = $k->one('SELECT id FROM seats WHERE edition_id=?', [$ed2]);
    rejects(fn () => $reg->seat($u, $regs[0], (int)$other['id']), 'Asiento de otra edición rechazado');
    $out = workers([['task' => 'seat','user' => 1,'reg' => $regs[0],'seat' => $seats[0]['id']],['task' => 'seat','user' => 1,'reg' => $regs[1],'seat' => $seats[0]['id']]]);
    check(count(array_filter($out, fn ($r) => $r['success'])) === 1, 'Dos reservas simultáneas: sólo una gana');
    $token = $k->one('SELECT qr_token FROM registrations WHERE id=?', [$regs[0]])['qr_token'];
    check($reg->scan($u, $ed, $token, null)['duplicate'], 'Escaneo repetido no duplica asistencia');
    rejects(fn () => $reg->scan($u, $ed2, $token, null), 'QR no cruza ediciones', 404);
    $k->run('INSERT INTO meal_services(edition_id,title,audience,starts_at,ends_at) VALUES(?,?,?,?,?)', [$ed,'Comida','conciliar',gmdate('Y-m-d H:i:s', time() - 60),gmdate('Y-m-d H:i:s', time() + 3600)]);
    $service = $k->id();
    check(!$reg->scan($u, $ed, $token, $service)['duplicate'], 'Comida registrada');
    check($reg->scan($u, $ed, $token, $service)['duplicate'], 'Comida duplicada no se entrega dos veces');
    $k->run("INSERT INTO positions(title) VALUES('Cargo de prueba')");
    $pos = $k->id();
    $e = $elect->create($u, $ed, ['title' => 'Sobreveedor','position_id' => $pos,'method' => 'majority']);
    foreach (array_slice($members, 0, 2) as $m) {
        $elect->candidate($u, $e, ['member_id' => $m,'bio' => 'Reseña']);
    }$candidates = array_map('intval', array_column($k->all('SELECT id FROM candidates WHERE election_id=?', [$e]), 'id'));
    rejects(fn () => $elect->open($u, $e, $candidates), 'No abre una ronda sin reglas aprobadas');
    $rules = ['denominator' => 'cast','privacy' => 'identifiable','max_choices' => 1,'seats' => 1,'total_winners' => 1,'attendance_date' => $day,'threshold' => 'absolute','approved' => 1,'allow_abstain' => 1,'approval_reference' => 'Acta de prueba','public_enabled' => 1,'ratification_scope' => 'slate'];
    $elect->rules($u, $e, $rules);
    $round = $elect->open($u, $e, $candidates);
    $snapshot = $k->one('SELECT * FROM rounds WHERE id=?', [$round]);
    check(json_decode($snapshot['rules_snapshot'], true)['eligible_count'] === 3, 'Padrón: México, ministros, asistencia; incluye todos los distritos');
    $hash = $snapshot['snapshot_hash'];
    $k->run("UPDATE persons SET tipo_persona='invitado' WHERE id=?",[$users[0]['person_id']]);
    check(!$elect->state($e,$users[0])['round']['can_vote'],'Invitados sólo observan incluso si figuraban en el padrón');
    rejects(fn()=>$elect->vote($users[0],$round,'valid',[$candidates[0]],'guest-vote-attempt-0001'),'El servidor impide el voto de un invitado',403);
    $k->run("UPDATE persons SET tipo_persona='miembro' WHERE id=?",[$users[0]['person_id']]);
    $k->run("UPDATE persons SET country='US' WHERE id=?", [$users[0]['person_id']]);
    check($k->one('SELECT snapshot_hash FROM rounds WHERE id=?', [$round])['snapshot_hash'] === $hash, 'Cambios posteriores no alteran la fotografía');
    rejects(fn () => $elect->rules($u, $e, $rules), 'Reglas bloqueadas durante ronda');
    rejects(fn () => $elect->vote($users[4], $round, 'valid', [$candidates[0]], 'invalid-voter-key-0001'), 'Extranjero no vota', 403);
    rejects(fn () => $elect->vote($users[3], $round, 'valid', [$candidates[0]], 'invalid-voter-key-0002'), 'Diácono no habilitado no vota', 403);
    rejects(fn () => $elect->vote($users[2], $round, 'valid', [$candidates[0]], 'invalid-voter-key-0003'), 'Ausente no vota', 403);
    rejects(fn () => $elect->vote($users[0], $round, 'valid', $candidates, 'too-many-candidates-1'), 'Selecciones excedentes rechazadas');
    $state = $elect->state($e, $users[0]);
    check($state['round']['result'] === null, 'Resultados ocultos mientras está abierta la ronda');
    rejects(fn () => $elect->identities($u, $round), 'Consulta nominal bloqueada antes del cierre', 403);
    $job = ['task' => 'vote','user' => $users[0]['id'],'round' => $round,'candidate' => $candidates[0],'key' => 'concurrent-same-request-1'];
    $out = workers([$job,$job]);
    file_put_contents($root.'/storage/concurrency-debug.json', Kernel::json($out));
    check($out[0]['success'] && $out[1]['success'] && $out[0]['data']['receipt'] === $out[1]['data']['receipt'], 'Votos concurrentes del mismo reintento tienen un comprobante único');
    check((int)$k->one('SELECT COUNT(*) n FROM ballots WHERE round_id=?', [$round])['n'] === 1, 'Una sola boleta tras solicitudes simultáneas');
    rejects(fn () => $elect->vote($users[0], $round, 'valid', [$candidates[1]], 'different-request-0001'), 'Doble voto rechazado', 409);
    $elect->vote($users[1], $round, 'null', [], 'vote-null-00000001');
    $elect->vote($users[5], $round, 'abstain', [], 'vote-abstain-000001');
    $closed = $elect->state($e, $users[0]);
    check($closed['round']['status'] === 'closed', 'Cierre automático cuando todos votan');
    $result = $closed['round']['result'];
    check($result['cast'] === 3 && $result['threshold'] === 2 && $result['null'] === 1 && $result['abstain'] === 1 && $result['not_cast'] === 0, 'Mayoría sobre emitidos incluye nulos y abstenciones');
    check($result['winners'] === [], 'Sin mayoría no declara ganador');
    check(count($elect->identities($u, $round)) === 3, 'Consulta nominal autorizada después del cierre');
    $r = ['method' => 'plurality','eligible_count' => 6,'denominator' => 'cast','threshold' => 'absolute','seats' => 2];
    $cs = [['id' => 1],['id' => 2],['id' => 3]];
    $bs = [];
    foreach ([1,1,1,2,3] as $c) {
        $bs[] = ['kind' => 'valid','selections' => json_encode([$c])];
    }$calc = Elections::calculate($r, $cs, $bs);
    check($calc['tie'] && $calc['winners'] === [1] && $calc['runoff_candidates'] === [2,3] && $calc['remaining_seats'] === 1, 'Empate en último puesto: conserva electo y desempata sólo empatados');
    $r['method'] = 'majority';
    $r['seats'] = 1;
    $bs = [['kind' => 'valid','selections' => '[1]'],['kind' => 'valid','selections' => '[2]']];
    $calc = Elections::calculate($r, $cs, $bs);
    check($calc['tie'] && $calc['winners'] === [], 'Empate de mayoría no declara ganador');
    $r['method'] = 'ratification';
    $bs = [['kind' => 'yes','selections' => '[]'],['kind' => 'yes','selections' => '[]'],['kind' => 'no','selections' => '[]']];
    $calc = Elections::calculate($r, $cs, $bs);
    check($calc['threshold'] === 2 && count($calc['winners']) === 3, 'Ratificación de planilla con mayoría sobre emitidos');
    $r['threshold'] = 'fixed';
    $r['fixed_votes'] = 3;
    $calc = Elections::calculate($r, $cs, $bs);
    check($calc['winners'] === [], 'Umbral fijo respeta acta aprobada');
    $k->run("UPDATE persons SET country='MX' WHERE id=?", [$users[0]['person_id']]);
    $round2 = $elect->open($u, $e, $candidates);
    $k->run('UPDATE rounds SET closes_at=? WHERE id=?', [gmdate('Y-m-d H:i:s', time() - 1),$round2]);
    $expired = $elect->state($e, $users[0]);
    check($expired['round']['status'] === 'closed' && $expired['round']['result']['not_cast'] === 3, 'Cierre por tiempo registra quienes no votaron');
    rejects(fn () => $elect->vote($users[0], $round2, 'valid', [$candidates[0]], 'late-request-0000001'), 'Voto tardío rechazado', 409);
    $round3 = $elect->open($u, $e, $candidates);
    $out = workers([['task' => 'vote','user' => $users[0]['id'],'round' => $round3,'candidate' => $candidates[0],'key' => 'race-close-vote-0001'],['task' => 'close','user' => 1,'round' => $round3]]);
    $actual = $k->one('SELECT result,status FROM rounds WHERE id=?', [$round3]);
    $tally = json_decode($actual['result'], true);
    $count = (int)$k->one('SELECT COUNT(*) n FROM ballots WHERE round_id=?', [$round3])['n'];
    check($actual['status'] === 'closed' && $tally['cast'] === $count && $count <= 1, 'Carrera entre cierre y voto conserva un resultado consistente');
    $approval = $elect->archive($u, $e, $pass, 'Prueba de archivo');
    rejects(fn () => $elect->archive($u, $e, $pass, 'Misma cuenta', $approval), 'Doble autorización exige otro administrador', 403);
    $k->run("INSERT INTO accounts(username,password_hash,role,capabilities) VALUES(?,?,'admin',?)", ['second-admin',password_hash($pass, PASSWORD_DEFAULT),'["elections"]']);
    $u2 = $k->one('SELECT * FROM accounts WHERE username=?', ['second-admin']);
    $elect->archive($u2, $e, $pass, 'Autorizado', $approval);
    check($k->one('SELECT status FROM elections WHERE id=?', [$e])['status'] === 'archived', 'Segundo administrador archiva sin eliminar boletas');
    require __DIR__.'/election-scenarios.php';
    require __DIR__.'/account-scenarios.php';
    require __DIR__.'/corrections-scenarios.php';
    require __DIR__.'/upload-transparency.php';
    require __DIR__.'/revision-octubre-scenarios.php';
    require __DIR__.'/observaciones-scenarios.php';
    require __DIR__.'/operacion-scenarios.php';
    require __DIR__.'/octubre30-scenarios.php';
    require __DIR__.'/continuidad-scenarios.php';
    require __DIR__.'/access-scenarios.php';
    require __DIR__.'/screen-scenarios.php';
    require __DIR__.'/dual-minutas-scenarios.php';
    require __DIR__.'/personal-scenarios.php';
    require __DIR__.'/code-scenarios.php';
    $prev = str_repeat('0', 64);
    foreach ($k->all('SELECT * FROM audit_log ORDER BY id') as $a) {
        check($a['previous_hash'] === $prev, 'Cadena auditoría #'.$a['id']);
        $json = $a['payload_bytes'];
        $expected = hash_hmac('sha256', implode('|', [$prev,$a['actor_id'] ?? '',$a['action'],$a['entity'],$json,$a['created_at']]), $k->key());
        if (!hash_equals($expected, $a['entry_hash'])) {
            throw new RuntimeException('HMAC inválido #'.$a['id']);
        }$prev = $a['entry_hash'];
    }
    $report = ['passed' => count($checks),'checks' => $checks,'database' => $name,'completed_at' => gmdate('c')];
    file_put_contents($root.'/storage/test-report.json', Kernel::json($report));
    echo 'PASS '.count($checks).' verificaciones; base aislada '.$name."\n";
} catch (Throwable $e) {
    echo (string)$e;
    exit(1);
} finally {
    if (is_file($configPath)) {
        unlink($configPath);
    }
}
