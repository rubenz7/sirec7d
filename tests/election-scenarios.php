<?php

use Concilio\Kernel;

// Incluido por run.php dentro de su base aislada.
$accessElection=$elect->create($u,$ed,['title'=>'Padrón con accesos habilitados','position_id'=>$pos,'method'=>'majority']);
foreach(array_slice($members,0,2)as$memberId)$elect->candidate($u,$accessElection,['member_id'=>$memberId,'bio'=>'Prueba de cuentas habilitadas']);
$elect->rules($u,$accessElection,$rules);
$accessCandidates=array_map('intval',array_column($k->all('SELECT id FROM candidates WHERE election_id=?',[$accessElection]),'id'));
$k->run('UPDATE accounts SET active=0 WHERE id=?',[$users[0]['id']]);
$k->run('UPDATE accounts SET must_reset=1 WHERE id=?',[$users[1]['id']]);
$accessRound=$elect->open($u,$accessElection,$accessCandidates);
$accessVoters=array_map('intval',array_column($k->all('SELECT account_id FROM round_voters WHERE round_id=?',[$accessRound]),'account_id'));
check(!in_array((int)$users[0]['id'],$accessVoters,true)&&in_array((int)$users[1]['id'],$accessVoters,true)&&count($accessVoters)===2,'Padrón excluye cuentas inactivas y admite cuenta temporal con correo personal para acceso por código');
$k->run('UPDATE accounts SET active=1,must_reset=0 WHERE id IN (?,?)',[$users[0]['id'],$users[1]['id']]);
check(count($k->all('SELECT account_id FROM round_voters WHERE round_id=?',[$accessRound]))===2,'Activar cuentas después de abrir no cambia el padrón congelado');
$elect->close($u,$accessRound);
$p2 = $elect->create($u, $ed, ['title' => 'CEG: dos integrantes','position_id' => $pos,'method' => 'majority']);
foreach (array_slice($members, 0, 3) as $m) {
    $elect->candidate($u, $p2, ['member_id' => $m,'bio' => 'Candidato CEG']);
}$ids = array_map('intval', array_column($k->all('SELECT id FROM candidates WHERE election_id=?', [$p2]), 'id'));
$cegRules = $rules;
$cegRules['total_winners'] = 2;
$elect->rules($u, $p2, $cegRules);
$r1 = $elect->open($u, $p2, $ids);
foreach ([$users[0],$users[1],$users[5]] as $i => $v) {
    $elect->vote($v, $r1, 'valid', [$ids[$i === 2 ? 1 : 0]], 'ceg-first-'.$i.'-000000000');
}check((int)$k->one('SELECT COUNT(*) n FROM election_awards WHERE election_id=?', [$p2])['n'] === 1, 'CEG: primer integrante electo por mayoría');
$r2 = $elect->runoff($u, $p2);
$ss = json_decode($k->one('SELECT candidates_snapshot FROM rounds WHERE id=?', [$r2])['candidates_snapshot'], true);
check(count($ss) === 2 && !in_array($ids[0], array_column($ss, 'id')), 'CEG: segunda ronda excluye electo y conserva siguientes dos');
foreach ([$users[0],$users[1],$users[5]] as $i => $v) {
    $elect->vote($v, $r2, 'valid', [$ids[1]], 'ceg-second-'.$i.'-0000000');
}check((int)$k->one('SELECT COUNT(*) n FROM election_awards WHERE election_id=?', [$p2])['n'] === 2, 'CEG: conserva dos electos entre rondas');
rejects(fn () => $elect->runoff($u, $p2), 'CEG: no abre un tercer puesto no autorizado');
$internal = $elect->create($u, $ed, ['title' => 'Cargo interno CEG','position_id' => $pos,'method' => 'majority']);
foreach (array_slice($members, 0, 3) as $m) {
    $elect->candidate($u, $internal, ['member_id' => $m,'bio' => 'Cargo interno']);
}$internalRules = $rules;
$internalRules['source_election'] = $p2;
$elect->rules($u, $internal, $internalRules);
$internalIds = array_map('intval', array_column($k->all('SELECT id FROM candidates WHERE election_id=?', [$internal]), 'id'));
rejects(fn () => $elect->open($u, $internal, $internalIds), 'Cargo interno limita las candidaturas a integrantes electos');
$ir = $elect->open($u, $internal, array_slice($internalIds, 0, 2));
$elect->close($u, $ir);
$ca = $elect->create($u, $ed, ['title' => 'CA: sobreveedores','position_id' => $pos,'method' => 'plurality']);
foreach (array_slice($members, 0, 3) as $m) {
    $elect->candidate($u, $ca, ['member_id' => $m,'bio' => 'CA']);
}$caIds = array_map('intval', array_column($k->all('SELECT id FROM candidates WHERE election_id=?', [$ca]), 'id'));
$caRules = $rules;
$caRules['candidate_requirement'] = 'overseer';
$caRules['seats'] = 2;
$caRules['max_choices'] = 2;
$elect->rules($u, $ca, $caRules);
rejects(fn () => $elect->open($u, $ca, $caIds), 'CA exige evidencia de calidad de sobreveedor');
foreach (array_slice($members, 0, 3) as $m) {
    $k->run('INSERT INTO member_qualifications(member_id,kind,evidence,approved_by) VALUES(?,\'overseer\',\'Acta de nombramiento\',1)', [$m]);
}$cr = $elect->open($u, $ca, $caIds);
$elect->vote($users[0], $cr, 'valid', [$caIds[0],$caIds[1]], 'plural-00000000001');
$elect->vote($users[1], $cr, 'valid', [$caIds[0],$caIds[2]], 'plural-00000000002');
$elect->vote($users[5], $cr, 'valid', [$caIds[0]], 'plural-00000000003');
$state = $elect->state($ca, $users[0]);
check($state['round']['result']['tie'] && count($state['elected']) === 1, 'Pluralidad: electo firme se conserva durante empate');
$runoff = $elect->runoff($u, $ca);
$runoffState = $elect->state($ca, $users[0]);
check(count($runoffState['round']['candidates']) === 2 && json_decode($k->one('SELECT rules_snapshot FROM rounds WHERE id=?', [$runoff])['rules_snapshot'], true)['seats'] === 1, 'Pluralidad: ronda sólo entre empatados por el puesto pendiente');
$elect->close($u, $runoff);
$private = $elect->create($u, $ed, ['title' => 'Publicación controlada','position_id' => $pos,'method' => 'majority']);
foreach (array_slice($members, 0, 2) as $m) {
    $elect->candidate($u, $private, ['member_id' => $m,'bio' => 'Prueba de publicación']);
}$privateRules = $rules;
$privateRules['public_enabled'] = 0;
$elect->rules($u, $private, $privateRules);
$token = $k->one('SELECT public_token FROM elections WHERE id=?', [$private])['public_token'];
rejects(fn () => $elect->state($private, null, $token), 'Proyección desactivada no publica resultados', 403);
$privateRules['public_enabled'] = 1;
$elect->rules($u, $private, $privateRules);
check($elect->state($private, null, $token)['round']['status'] === 'presentation' && !$elect->state($private, null, $token)['round']['can_vote'], 'Presentación pública previa muestra candidatos sin habilitar votos');
$pids = array_column($k->all('SELECT id FROM candidates WHERE election_id=?', [$private]), 'id');
$pr = $elect->open($u, $private, $pids);
$pub = $elect->state($private, null, $token);
check($pub['round']['result'] === null && !array_key_exists('com', $pub['round']['candidates'][0]), 'Proyección pública no revela votos anticipados ni COM');
$elect->close($u, $pr);
$settings = json_decode($k->one('SELECT settings FROM editions WHERE id=?', [$ed])['settings'], true);
$settings['allow_null'] = false;
$settings['allow_deacons'] = true;
$k->run('UPDATE editions SET settings=? WHERE id=?', [Kernel::json($settings),$ed]);
$dr = $elect->open($u, $private, $pids);
check(json_decode($k->one('SELECT rules_snapshot FROM rounds WHERE id=?', [$dr])['rules_snapshot'], true)['eligible_count'] === 4, 'Opción de diáconos aumenta el padrón con asistencia');
rejects(fn () => $elect->vote($users[0], $dr, 'null', [], 'disabled-null-0000001'), 'Servidor rechaza voto nulo deshabilitado');
$elect->vote($users[3], $dr, 'valid', [$pids[0]], 'deacon-allowed-0000001');
check((int)$k->one('SELECT COUNT(*) n FROM ballots WHERE round_id=?', [$dr])['n'] === 1, 'Diácono mexicano habilitado sí puede votar');
$elect->close($u, $dr);
$privateRules['threshold'] = 'fixed';
$privateRules['fixed_votes'] = 100;
$privateRules['total_winners'] = 100;
$elect->rules($u, $private, $privateRules);
$pids = array_slice($pids, 1);
for ($i = 0;$i < 6;$i++) {
    $rr = $elect->open($u, $private, $pids);
    $job = ['task' => 'vote','user' => $users[0]['id'],'round' => $rr,'candidate' => (int)$pids[0],'key' => 'stress-request-'.$i.'-0000000'];
    $rs = workers([$job,$job,$job]);
    check(count(array_filter($rs, fn ($a) => $a['success'])) === 3 && count(array_unique(array_column(array_column($rs, 'data'), 'receipt'))) === 1, 'Reintentos concurrentes repetidos #'.($i + 1));
    $elect->close($u, $rr);
}

$k->run("INSERT INTO positions(title,description) VALUES('Sobreveedor distrito 99 prueba','Prueba aislada')");
$overseerPosition=$k->id();
$overseer=$elect->create($u,$ed,['position_id'=>$overseerPosition,'method'=>'majority']);
$elect->candidate($u,$overseer,['member_id'=>$members[0],'bio'=>'Prueba']);
$overseerCandidate=(int)$k->one('SELECT id FROM candidates WHERE election_id=?',[$overseer])['id'];
$elect->rules($u,$overseer,$rules);
$overseerRound=$elect->open($u,$overseer,[$overseerCandidate]);
rejects(fn()=>$elect->decline($u,$overseer,$overseerCandidate),'No retira candidaturas durante una ronda abierta',409);
rejects(fn()=>$elect->archive($u,$overseer,$pass,'Anulación de prueba'),'No se archiva una elección abierta',409);
$elect->close($u,$overseerRound);
$archiveRequest=$elect->archive($u,$overseer,$pass,'Prueba de archivo');
$elect->archive($u2,$overseer,$pass,'Autoriza archivo',$archiveRequest);
check($k->one('SELECT status FROM elections WHERE id=?',[$overseer])['status']==='archived' && $k->one('SELECT status FROM rounds WHERE id=?',[$overseerRound])['status']==='closed','Dos administradores archivan una elección cerrada y conservan su ronda');
$overseer2=$elect->create($u,$ed,['position_id'=>$overseerPosition,'method'=>'majority']);
$elect->candidate($u,$overseer2,['member_id'=>$members[0],'bio'=>'Prueba']);
$overseerCandidate2=(int)$k->one('SELECT id FROM candidates WHERE election_id=?',[$overseer2])['id'];
$elect->rules($u,$overseer2,$rules);$overseerRound2=$elect->open($u,$overseer2,[$overseerCandidate2]);$elect->close($u,$overseerRound2);
rejects(fn()=>$elect->create($u,$ed,['position_id'=>$overseerPosition,'method'=>'majority']),'Sobreveedor no se repite mientras exista una elección cerrada',409);
$elect->decline($u,$overseer2,$overseerCandidate2);
check(!(bool)$k->one('SELECT active FROM candidates WHERE id=?',[$overseerCandidate2])['active'],'Declinación retira la candidatura sin borrar la fotografía de la ronda');
