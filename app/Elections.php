<?php

declare(strict_types=1);

namespace Concilio;

final class Elections
{
    public function __construct(private Kernel $k)
    {
    }
    public function access(array $u, int $id): array
    {
        Auth::demand($u, 'elections');
        Kernel::require($u['district'] === null, 'Las elecciones requieren alcance nacional.', 403);
        $e = $this->k->one('SELECT * FROM elections WHERE id=?', [$id]);
        Kernel::require($e !== null, 'Elección inexistente.', 404);
        return $e;
    }
    public function restrictVoter(array $u, int $registration, bool $restricted, string $reason): void
    {
        Auth::demand($u, 'elections');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        $reason = trim($reason);
        Kernel::require(mb_strlen($reason) > 0 && mb_strlen($reason) <= 500, 'Indica el motivo de la restricción o de su levantamiento (máximo 500 caracteres).');
        $this->k->tx(function () use ($u, $registration, $restricted, $reason) {
            $r = $this->k->one('SELECT * FROM registrations WHERE id=? FOR UPDATE', [$registration]);
            Kernel::require($r !== null && $r['participant_type'] === 'conciliar' && $r['status'] !== 'cancelled', 'Inscripción activa no encontrada.', 404);
            $this->k->run('UPDATE registrations SET voto_prohibido=?,motivo_voto_prohibido=? WHERE id=?', [(int)$restricted,$restricted ? $reason : null,$registration]);
            $this->k->audit((int)$u['id'], 'voter.restriction', 'registration:'.$registration, ['restricted'=>$restricted,'reason'=>$reason,'edition'=>(int)$r['edition_id']]);
        });
    }
    public function create(array $u, int $edition, array $d): int
    {
        Auth::demand($u, 'elections');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        $processType = (string)($d['process_type'] ?? 'administradores');
        Kernel::require(in_array($processType, ['administradores','general'], true), 'Tipo de proceso inválido.');
        $method = $processType === 'general' ? 'ratification' : ($d['method'] ?? '');
        Kernel::require(in_array($method, ['majority','plurality','ratification'], true), 'Método inválido.');
        $event = (new Events($this->k))->edition($edition);
        Kernel::require($event['estado_evento'] !== 'cancelado', 'La edición está cancelada.');
        $settings = $event['settings'];
        $d['title'] = $processType === 'general' ? ($settings['general_process_name'] ?? ('Votación general '.substr($event['starts_on'], 0, 4))) : ($settings['election_process_name'] ?? ('Elección de Administradores '.substr($event['starts_on'], 0, 4)));
        $rules = ['approved' => false,'denominator' => 'cast','privacy' => 'identifiable','max_choices' => $method === 'plurality' ? (int)($settings['default_max_choices'] ?? 1) : 1,'seats' => 1,'total_winners' => 1,'district' => null,'attendance_date' => null,'threshold' => $settings['default_threshold'] ?? 'absolute','threshold_basis_points' => (int)round((float)($settings['default_threshold_percentage'] ?? 75) * 100),'tie' => 'runoff','ratification_scope' => 'slate'];
        $rules['process_type'] = $processType;
        if ($processType === 'general') {
            $rules['subject'] = Kernel::text($d, 'subject', 190);
            $rules['general_options'] = (string)($d['general_options'] ?? 'si_no');
            Kernel::require(in_array($rules['general_options'], ['si_no','favor_contra'], true), 'Opciones de votación inválidas.');
        }
        return $this->k->tx(function () use ($u, $edition, $d, $method, $rules, $processType) {
            $positionId = (int)($d['position_id'] ?? 0);
            $position = $processType === 'general' ? null : $this->k->one('SELECT id,title FROM positions WHERE id=? AND active=1 FOR UPDATE', [$positionId]);
            Kernel::require($processType === 'general' || $position !== null, 'Selecciona un cargo activo.');
            if ($position && preg_match('/sobreveedor.*(?:dto|distrito)/iu', $position['title'])) {
                Kernel::require(!$this->k->one("SELECT id FROM elections WHERE edition_id=? AND position_id=? AND status='closed' LIMIT 1", [$edition,$positionId]), 'Ya existe una elección cerrada para este cargo en la edición. Archiva la anterior con doble autorización antes de crear otra.', 409);
            }
            $this->k->run('INSERT INTO elections(edition_id,position_id,title,method,rules,public_token,created_by) VALUES(?,?,?,?,?,?,?)', [$edition,$processType === 'general' ? null : $positionId,Kernel::text($d, 'title'),$method,Kernel::json($rules),bin2hex(random_bytes(24)),$u['id']]);
            $id = $this->k->id();
            $this->k->audit((int)$u['id'], 'election.create', 'election:'.$id);
            return $id;
        });
    }
    public function rules(array $u, int $id, array $d): void
    {
        $e = $this->access($u, $id);
        Kernel::require($e['status'] !== 'archived', 'Elección archivada.');
        $base = $d['denominator'] ?? '';
        $privacy = $d['privacy'] ?? '';
        Kernel::require(in_array($base, ['eligible','cast','valid'], true), 'Selecciona la base de mayoría.');
        Kernel::require(in_array($privacy, ['secret','identifiable'], true), 'Selecciona la privacidad.');
        $max = (int)($d['max_choices'] ?? 1);
        $seats = (int)($d['seats'] ?? 1);
        Kernel::require($seats >= 1 && $seats <= 100 && $max >= 1 && $max <= 100, 'Número de puestos o selecciones inválido.');
        if ($e['method'] !== 'plurality') {
            Kernel::require($seats === 1 && $max === 1, 'Mayoría y ratificación resuelven un puesto/decisión por ronda.');
        }
        $automatic = !array_key_exists('attendance_date', $d);
        $day = $automatic ? null : $d['attendance_date'];
        $event = (new Events($this->k))->edition((int)$e['edition_id']);
        Kernel::require($automatic || ((bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && $day >= $event['starts_on'] && $day <= $event['ends_on']), 'Fecha de asistencia fuera del evento.');
        $threshold = $d['threshold'] ?? 'absolute';
        Kernel::require(in_array($threshold, ['absolute','fixed','two_thirds','three_quarters','percentage'], true), 'Umbral inválido.');
        $percentText = trim((string)($d['threshold_percentage'] ?? ''));
        Kernel::require($threshold !== 'percentage' || (bool)preg_match('/^(?:[0-9]{1,2}(?:\.[0-9]{1,2})?|100(?:\.0{1,2})?)$/', $percentText) && (float)$percentText > 0, 'Indica un porcentaje entre 0.01 y 100, con hasta dos decimales.');
        $percentBasis = $threshold === 'percentage' ? (int)round((float)$percentText * 100) : 0;
        $fixed = (int)($d['fixed_votes'] ?? 0);
        Kernel::require($threshold !== 'fixed' || $fixed >= 1, 'El umbral fijo debe ser positivo.');
        $district = empty($d['district']) ? null : (int)$d['district'];
        Kernel::require($district === null || $district >= 1 && $district <= Districts::MAX, 'Selecciona un distrito del 1 al 7.');
        $r = ['approved' => !empty($d['approved']),'approval_reference' => mb_substr(trim((string)($d['approval_reference'] ?? '')), 0, 500),'denominator' => $base,'privacy' => $privacy,'max_choices' => $max,'seats' => $seats,'district' => $district,'attendance_date' => $day,'threshold' => $threshold,'threshold_basis_points' => $percentBasis,'fixed_votes' => $fixed,'allow_abstain' => !empty($d['allow_abstain']),'tie' => 'no_declaration','ratification_scope' => $d['ratification_scope'] ?? 'person'];
        $previousRules = json_decode($e['rules'], true) ?: [];
        foreach (['process_type','subject','general_options'] as $key) if (isset($previousRules[$key])) $r[$key] = $previousRules[$key];
        Kernel::require(in_array($r['ratification_scope'], ['person','slate'], true), 'Modalidad de ratificación inválida.');
        $r['total_winners'] = $e['method'] === 'plurality' ? $seats : max(1, min(100, (int)($d['total_winners'] ?? 1)));
        $r['source_election'] = empty($d['source_election']) ? null : (int)$d['source_election'];
        $r['attendance_policy'] = $automatic ? 'opening_day' : 'legacy_explicit';
        if ($r['source_election']) {
            $src = $this->access($u, $r['source_election']);
            Kernel::require((int)$src['edition_id'] === (int)$e['edition_id'] && (int)$src['id'] !== $id, 'Proceso de origen inválido.');
        }
        $r['candidate_requirement'] = $d['candidate_requirement'] ?? '';
        Kernel::require(in_array($r['candidate_requirement'], ['','overseer','associate'], true), 'Requisito de candidatura inválido.');
        $this->k->tx(function () use ($u, $id, $r, $d) {
            $this->k->one('SELECT id FROM elections WHERE id=? FOR UPDATE', [$id]);
            Kernel::require(!$this->k->one("SELECT id FROM rounds WHERE election_id=? AND status='open'", [$id]), 'Cierra la ronda antes de modificar las reglas.');
            $this->k->run('UPDATE elections SET rules=?,public_enabled=? WHERE id=?', [Kernel::json($r),(int)!empty($d['public_enabled']),$id]);
            $this->k->audit((int)$u['id'], 'election.rules', 'election:'.$id, $r);
        });
    }
    public function candidate(array $u, int $id, array $d): void
    {
        $this->access($u, $id);
        $this->k->tx(function () use ($u, $id, $d) {
            $e = $this->k->one('SELECT * FROM elections WHERE id=? FOR UPDATE', [$id]);
            Kernel::require($e['status'] !== 'archived' && !$this->k->one("SELECT id FROM rounds WHERE election_id=? AND status='open'", [$id]), 'Candidaturas bloqueadas durante la ronda.');
            Kernel::require((json_decode($e['rules'], true)['process_type'] ?? '') !== 'general', 'Las votaciones generales no usan candidaturas.');
            $cid = (int)($d['candidate_id'] ?? 0);
            if ($cid) {
                $this->k->run('UPDATE candidates SET bio=?,active=? WHERE id=? AND election_id=?', [Kernel::text($d, 'bio', 10000),(int)!empty($d['active']),$cid,$id]);
            } else {
                $m = $this->k->one('SELECT m.id FROM members m JOIN registrations r ON r.person_id=m.person_id WHERE m.id=? AND m.active=1 AND r.edition_id=? AND r.status=\'approved\' AND r.participant_type=\'conciliar\'', [(int)$d['member_id'],$e['edition_id']]);
                Kernel::require($m !== null, 'El candidato debe estar inscrito y aprobado en esta edición.');
                $this->k->run('INSERT INTO candidates(election_id,member_id,bio) VALUES(?,?,?)', [$id,(int)$d['member_id'],Kernel::text($d, 'bio', 10000)]);
            }
            $this->k->audit((int)$u['id'], 'candidate.save', 'election:'.$id);
        });
    }
    public function decline(array $u, int $id, int $candidate, bool $enteredInError = false): void
    {
        $this->access($u, $id);
        $this->k->tx(function () use ($u, $id, $candidate, $enteredInError) {
            $e = $this->k->one('SELECT * FROM elections WHERE id=? FOR UPDATE', [$id]);
            Kernel::require($e && $e['status'] !== 'archived' && !$this->k->one("SELECT id FROM rounds WHERE election_id=? AND status='open'", [$id]), 'No se puede retirar una candidatura durante una ronda abierta.', 409);
            $c = $this->k->one('SELECT * FROM candidates WHERE id=? AND election_id=? FOR UPDATE', [$candidate,$id]);
            Kernel::require($c !== null && (bool)$c['active'], 'Candidatura no encontrada o ya retirada.', 404);
            $this->k->run('UPDATE candidates SET active=0 WHERE id=?', [$candidate]);
            $this->k->audit((int)$u['id'], $enteredInError ? 'candidate.remove' : 'candidate.decline', 'election:'.$id, ['candidate_id'=>$candidate]);
        });
    }
    public function open(array $u, int $id, array $selected): int
    {
        $this->access($u, $id);
        return $this->k->tx(function () use ($u, $id, $selected) {
            $e = $this->k->one('SELECT * FROM elections WHERE id=? FOR UPDATE', [$id]);
            Kernel::require($e['status'] !== 'archived', 'Elección archivada.');
            Kernel::require(!$this->k->one("SELECT id FROM rounds WHERE election_id=? AND status='open'", [$id]), 'Ya existe una ronda abierta.', 409);
            $rules = json_decode($e['rules'], true);
            Kernel::require(!empty($rules['approved']), 'Debes documentar y aprobar las reglas antes de abrir una ronda.');
            $event = (new Events($this->k))->edition((int)$e['edition_id']);
            Kernel::require($event['estado_evento'] !== 'cancelado', 'La edición está cancelada.');
            if (($rules['attendance_policy'] ?? '') === 'opening_day') {
                $rules['attendance_date'] = date('Y-m-d');
                Kernel::require($rules['attendance_date'] >= $event['starts_on'] && $rules['attendance_date'] <= $event['ends_on'], 'La ronda debe abrirse durante las fechas del evento.');
            }
            $rules['method'] = $e['method'];
            $rules['allow_null'] = (bool)($event['settings']['allow_null'] ?? false);
            $rules['nonvoter_policy'] = $event['settings']['nonvoter_policy'] ?? 'exclude';
            Kernel::require(in_array($rules['nonvoter_policy'], ['exclude','include'], true), 'La regla de abstención por no votar es inválida.');
            $rules['allow_deacons'] = (bool)($event['settings']['allow_deacons'] ?? false);
            $rules['allow_workers'] = (bool)($event['settings']['allow_workers'] ?? false);
            $rules['identity_report'] = (bool)($event['settings']['identity_report'] ?? false);
            $position = $this->k->one('SELECT duracion_meses FROM positions WHERE id=?', [(int)$e['position_id']]);
            $rules['duracion_cargo_meses'] = $position['duracion_meses'] ?? null;
            $quorumMinimum = (int)($event['settings']['quorum_minimum'] ?? 0);
            $quorumGrades = !empty($event['settings']['quorum_deacons']) ? ['ministro','diacono'] : ['ministro'];
            $quorumCount = (int)$this->k->one("SELECT COUNT(*) n FROM attendance a JOIN registrations r ON r.id=a.registration_id WHERE r.edition_id=? AND a.attended_on=? AND r.participant_type='conciliar' AND r.status='approved' AND r.grade IN (".implode(',', array_fill(0, count($quorumGrades), '?')).")", array_merge([(int)$e['edition_id'],$rules['attendance_date']], $quorumGrades))['n'];
            Kernel::require($quorumMinimum <= 0 || $quorumCount >= $quorumMinimum, 'No se alcanzó el quórum: '.$quorumCount.' de '.$quorumMinimum.' asistentes requeridos.', 409);
            $rules['quorum_minimum'] = $quorumMinimum;
            $rules['quorum_attendance'] = $quorumCount;
            $available = $this->k->all('SELECT c.id,c.member_id,c.bio,m.com,m.grade,p.first_name,p.last_name,p.photo,p.country,p.district FROM candidates c JOIN members m ON m.id=c.member_id JOIN persons p ON p.id=m.person_id WHERE c.election_id=? AND c.active=1 ORDER BY c.id', [$id]);
            $ids = array_values(array_unique(array_map('intval', $selected)));
            $general = ($rules['process_type'] ?? '') === 'general';
            if ($general) {
                $lastResult = $this->k->one("SELECT result FROM rounds WHERE election_id=? AND status='closed' ORDER BY number DESC LIMIT 1", [$id]);
                $previousOutcome = $lastResult ? (json_decode($lastResult['result'], true)['outcome'] ?? '') : '';
                Kernel::require(!in_array($previousOutcome, ['ratified','rejected'], true), 'Esta consulta ya fue resuelta; crea otra si necesitas una nueva votación.', 409);
            }
            Kernel::require($general ? count($ids) === 0 : count($ids) > 0, $general ? 'La consulta general no admite candidaturas.' : 'Selecciona las candidaturas de esta ronda.');
            $candidates = array_values(array_filter($available, fn ($c) => in_array((int)$c['id'], $ids, true)));
            Kernel::require(count($candidates) === count($ids), 'Candidatura ajena o inactiva.');
            if (!empty($rules['source_election'])) {
                $pool = array_map('intval', array_column($this->k->all('SELECT c.member_id FROM election_awards a JOIN candidates c ON c.id=a.candidate_id WHERE a.election_id=?', [$rules['source_election']]), 'member_id'));
                foreach ($candidates as $c) {
                    Kernel::require(in_array((int)$c['member_id'], $pool, true), 'La candidatura debe haber sido electa en el proceso de origen.');
                }
            }
            if (!empty($rules['candidate_requirement'])) {
                foreach ($candidates as $c) {
                    $qualification = $this->k->one('SELECT * FROM member_qualifications WHERE member_id=? AND kind=? AND active=1', [$c['member_id'],$rules['candidate_requirement']]);
                    Kernel::require($c['grade'] === 'ministro' && $qualification !== null, 'Falta acreditar a '.$c['first_name'].' '.$c['last_name'].' como '.($rules['candidate_requirement'] === 'overseer' ? 'Sobreveedor' : 'Ministro asociado').'. Registra su responsabilidad en Cargos o modifica y guarda las reglas aprobadas.');
                    $rules['qualification_evidence'][(int)$c['id']] = $qualification['evidence'];
                }
            }
            $awards = $this->k->all('SELECT candidate_id FROM election_awards WHERE election_id=?', [$id]);
            $awarded = array_map('intval', array_column($awards, 'candidate_id'));
            Kernel::require(count($awards) < (int)($rules['total_winners'] ?? 1), 'Ya se resolvieron todos los puestos de esta elección.');
            Kernel::require(!array_intersect($ids, $awarded), 'Una candidatura ya electa no participa de nuevo en el mismo proceso.');
            Kernel::require($general || $rules['max_choices'] <= count($candidates) && $rules['seats'] <= count($candidates), 'Puestos o selecciones exceden las candidaturas.');
            if (!$general && $e['method'] === 'ratification' && $rules['ratification_scope'] === 'person') {
                Kernel::require(count($candidates) === 1, 'La ratificación individual requiere una candidatura.');
            }
            $params = [$e['edition_id'],$rules['attendance_date']];
            $grades = ['ministro'];
            if ($rules['allow_deacons']) $grades[] = 'diacono';
            if ($rules['allow_workers']) $grades[] = 'obrero';
            $sql = "SELECT a.id account_id,r.id registration_id,r.grade,r.country,r.district,p.first_name,p.last_name,m.com FROM registrations r JOIN persons p ON p.id=r.person_id JOIN members m ON m.person_id=p.id JOIN accounts a ON a.person_id=p.id JOIN attendance atd ON atd.registration_id=r.id AND atd.attended_on=? WHERE r.edition_id=? AND r.status='approved' AND r.participant_type='conciliar' AND r.country='MX' AND p.tipo_persona='miembro' AND r.voto_prohibido=0 AND r.grade IN (".implode(',', array_fill(0, count($grades), '?')).")";
            $params = array_merge([$rules['attendance_date'],$e['edition_id']], $grades);
            if ($rules['district'] !== null) {
                $sql .= ' AND r.district=?';
                $params[] = $rules['district'];
            }$sql .= " AND a.active=1 AND (a.must_reset=0 OR (p.email IS NOT NULL AND p.email LIKE '%@%.%' AND p.correo_provisional=0)) AND m.active=1 ORDER BY a.id";
            $voters = $this->k->all($sql, $params);
            Kernel::require(count($voters) > 0, 'No hay votantes habilitados con cuenta y asistencia en la fecha seleccionada.');
            $rules['eligible_count'] = count($voters);
            $last = $this->k->one('SELECT COALESCE(MAX(number),0) n FROM rounds WHERE election_id=?', [$id]);
            $hash = hash('sha256', Kernel::json([$rules,$candidates,$voters]));
            $this->k->run('INSERT INTO rounds(election_id,number,rules_snapshot,candidates_snapshot,opened_at,closes_at,snapshot_hash) VALUES(?,?,?,?,?,?,?)', [$id,(int)$last['n'] + 1,Kernel::json($rules),Kernel::json($candidates),gmdate('Y-m-d H:i:s'),gmdate('Y-m-d H:i:s', time() + (int)($event['settings']['duration_seconds'] ?? 300)),$hash]);
            $rid = $this->k->id();
            foreach ($voters as $v) {
                $this->k->run('INSERT INTO round_voters(round_id,account_id,registration_id,snapshot) VALUES(?,?,?,?)', [$rid,$v['account_id'],$v['registration_id'],Kernel::json($v)]);
            }
            $this->k->run("UPDATE elections SET status='active' WHERE id=?", [$id]);
            $this->k->audit((int)$u['id'], 'round.open', 'round:'.$rid, ['snapshot_hash' => $hash,'voters' => count($voters),'rules' => $rules]);
            return $rid;
        });
    }
    public function runoff(array $u, int $id): int
    {
        $e = $this->access($u, $id);
        return $this->k->tx(function () use ($u, $id, $e) {
            $this->k->one('SELECT id FROM elections WHERE id=? FOR UPDATE', [$id]);
            $r = $this->k->one('SELECT * FROM rounds WHERE election_id=? ORDER BY number DESC LIMIT 1', [$id]);
            Kernel::require($r !== null && $r['status'] === 'closed', 'Se requiere una ronda cerrada.');
            $result = json_decode($r['result'], true);
            $rules = json_decode($e['rules'], true);
            $awards = (int)$this->k->one('SELECT COUNT(*) n FROM election_awards WHERE election_id=?', [$id])['n'];
            if ($e['method'] === 'majority' && $result['winners']) {
                Kernel::require($awards < (int)($rules['total_winners'] ?? 1), 'Ya fueron electos todos los integrantes.');
            }if ($e['method'] === 'plurality') {
                Kernel::require($result['outcome'] === 'tie', 'No existe un empate pendiente.');
            }$c = $result['runoff_candidates'] ?? [];
            Kernel::require(count($c) > 0, 'No hay candidaturas para desempate o siguiente puesto.');
            if ($e['method'] === 'plurality') {
                $rules['seats'] = $result['remaining_seats'];
                $rules['max_choices'] = min($rules['max_choices'], count($c));
                $this->k->run('UPDATE elections SET rules=? WHERE id=?', [Kernel::json($rules),$id]);
            }$this->k->audit((int)$u['id'], 'election.runoff', 'election:'.$id, ['candidates' => $c,'remaining_seats' => $result['remaining_seats']]);
            return $this->open($u, $id, $c);
        });
    }
    public function vote(array $u, int $id, string $kind, array $choices, string $key): array
    {
        Kernel::require(!$u['must_reset'], 'Debes cambiar tu contraseña antes de votar.', 403);
        Kernel::require(strlen($key) >= 16 && strlen($key) <= 80, 'Clave de reintento inválida.');
        $choices = array_values(array_unique(array_map('intval', $choices)));
        sort($choices);
        $payload = hash_hmac('sha256', Kernel::json([$id,$u['id'],$kind,$choices]), $this->k->key());
        return $this->k->tx(function () use ($u, $id, $kind, $choices, $key, $payload) {
            $r = $this->k->one('SELECT * FROM rounds WHERE id=? FOR UPDATE', [$id]);
            Kernel::require($r !== null, 'Ronda inexistente.', 404);
            $voter = $this->k->one('SELECT * FROM round_voters WHERE round_id=? AND account_id=? FOR UPDATE', [$id,$u['id']]);
            Kernel::require($voter !== null, 'No estás habilitado en el padrón de esta ronda.', 403);
            // The locked round serializes vote/retry/close. Receipts are append-only;
            // an additional locking read would require UPDATE privileges on MySQL 8.
            $receipt = $this->k->one('SELECT * FROM vote_receipts WHERE round_id=? AND account_id=?', [$id,$u['id']]);
            if ($receipt) {
                Kernel::require($receipt['request_key'] === $key && hash_equals($receipt['payload_hash'], $payload), 'Ya emitiste un voto en esta ronda.', 409);
                return ['receipt' => $receipt['receipt'],'replayed' => true];
            }
            Kernel::require($r['status'] === 'open' && time() < strtotime($r['closes_at'].' UTC'), 'La ronda está cerrada.', 409);
            $person = $this->k->one('SELECT p.tipo_persona FROM accounts a JOIN persons p ON p.id=a.person_id WHERE a.id=?', [$u['id']]);
            Kernel::require(($person['tipo_persona'] ?? null) !== 'invitado', 'Los invitados sólo pueden observar la votación.', 403);
            $rules = json_decode($r['rules_snapshot'], true);
            $c = json_decode($r['candidates_snapshot'], true);
            $ids = array_column($c, 'id');
            $validKinds = $rules['method'] === 'ratification' ? ['yes','no'] : ['valid'];
            if ($rules['allow_null']) {
                $validKinds[] = 'null';
            }if ($rules['allow_abstain']) {
                $validKinds[] = 'abstain';
            }Kernel::require(in_array($kind, $validKinds, true), 'Tipo de voto no permitido.');
            if ($kind === 'valid') {
                Kernel::require(count($choices) >= 1 && count($choices) <= $rules['max_choices'] && count(array_diff($choices, $ids)) === 0, 'Selección de candidaturas inválida.');
            } else {
                Kernel::require(count($choices) === 0, 'Este tipo de voto no admite candidaturas.');
            }
            $bid = bin2hex(random_bytes(24));
            $code = hash_hmac('sha256', $id.'|'.$u['id'].'|'.bin2hex(random_bytes(32)), $this->k->key());
            $this->k->run('INSERT INTO ballots(id,round_id,voter_id,kind,selections,request_hash) VALUES(?,?,?,?,?,?)', [$bid,$id,$rules['privacy'] === 'identifiable' ? $u['id'] : null,$kind,Kernel::json($choices),hash_hmac('sha256', $bid.'|'.$payload, $this->k->key())]);
            $this->k->run('INSERT INTO vote_receipts(round_id,account_id,request_key,payload_hash,receipt) VALUES(?,?,?,?,?)', [$id,$u['id'],$key,$payload,$code]);
            $this->k->run('UPDATE round_voters SET voted_at=UTC_TIMESTAMP() WHERE round_id=? AND account_id=?', [$id,$u['id']]);
            // La bitácora registra participación, jamás la selección ni un identificador de boleta.
            $this->k->audit((int)$u['id'], 'vote.accepted', 'round:'.$id);
            $remaining = $this->k->one('SELECT COUNT(*) n FROM round_voters WHERE round_id=? AND voted_at IS NULL', [$id]);
            if ((int)$remaining['n'] === 0) {
                $this->closeLocked($r, 'all_voted', null);
            }
            return ['receipt' => $code,'replayed' => false];
        });
    }
    public static function calculate(array $rules, array $candidates, array $ballots): array
    {
        $tally = [];
        foreach ($candidates as $c) {
            $tally[(int)$c['id']] = 0;
        }$valid = 0;
        $null = 0;
        $abstain = 0;
        $yes = 0;
        $no = 0;
        foreach ($ballots as $b) {
            if ($b['kind'] === 'null') {
                $null++;
                continue;
            }if ($b['kind'] === 'abstain') {
                $abstain++;
                continue;
            }$valid++;
            if ($b['kind'] === 'yes') {
                $yes++;
                continue;
            }if ($b['kind'] === 'no') {
                $no++;
                continue;
            }foreach (json_decode($b['selections'], true) as $cid) {
                $tally[(int)$cid]++;
            }
        }
        $cast = count($ballots);
        $notCast = max(0, (int)$rules['eligible_count'] - $cast);
        $policy = $rules['nonvoter_policy'] ?? 'legacy';
        $base = match($rules['denominator']) {
            'eligible' => (int)$rules['eligible_count'],'cast' => $cast + ($policy === 'include' ? $notCast : 0),'valid' => $valid
        };
        $threshold = match ($rules['threshold']) {
            'fixed' => (int)$rules['fixed_votes'],
            'two_thirds' => max(1, intdiv($base * 2 + 2, 3)),
            'three_quarters' => max(1, intdiv($base * 3 + 3, 4)),
            'percentage' => max(1, intdiv($base * (int)$rules['threshold_basis_points'] + 9999, 10000)),
            default => intdiv($base, 2) + 1,
        };
        arsort($tally, SORT_NUMERIC);
        $winners = [];
        $tie = false;
        $outcome = 'next_round';
        $runoff = [];
        $remaining = 0;
        if ($rules['method'] === 'ratification') {
            if ($yes >= $threshold && $no >= $threshold) {
                $outcome = 'tie';
                $tie = true;
            } elseif ($yes >= $threshold) {
                $winners = array_column($candidates, 'id');
                $outcome = 'ratified';
            } elseif ($no >= $threshold) {
                $outcome = 'rejected';
            }
        } elseif ($rules['method'] === 'plurality') {
            $rank = array_keys($tally);
            $seats = (int)$rules['seats'];
            $cut = $tally[$rank[$seats - 1]] ?? 0;
            $tie = isset($rank[$seats]) && $tally[$rank[$seats]] === $cut;
            if ($cut > 0 && !$tie) {
                $winners = array_slice($rank, 0, $seats);
                $outcome = 'elected';
            } elseif ($tie) {
                $outcome = 'tie';
                $winners = array_keys(array_filter($tally, fn ($v) => $v > $cut));
                $runoff = array_keys(array_filter($tally, fn ($v) => $v === $cut));
                $remaining = $seats - count($winners);
            }
        } else {
            $top = array_key_first($tally);
            $best = $tally[$top] ?? 0;
            $tie = $best > 0 && count(array_filter($tally, fn ($n) => $n === $best)) > 1;
            if ($best >= $threshold && !$tie) {
                $winners = [$top];
                $outcome = 'elected';
            } elseif ($tie) {
                $outcome = 'tie';
            }
        }
        if ($rules['method'] === 'majority') {
            $rank = array_keys($tally);
            $eligible = array_values(array_filter($rank, fn ($id) => !in_array($id, $winners, true)));
            $cut = $tally[$eligible[1] ?? $eligible[0] ?? 0] ?? 0;
            $runoff = array_values(array_filter($eligible, fn ($id) => $tally[$id] >= $cut));
            $remaining = 1;
        }
        return ['eligible' => (int)$rules['eligible_count'],'cast' => $cast,'valid' => $valid,'null' => $null,'abstain' => $abstain,'not_cast' => $notCast,'abstain_implicit' => $policy === 'legacy' ? 0 : $notCast,'abstain_total' => $abstain + ($policy === 'legacy' ? 0 : $notCast),'nonvoter_policy' => $policy,'base' => $base,'threshold' => $threshold,'yes' => $yes,'no' => $no,'tally' => $tally,'winners' => $winners,'tie' => $tie,'outcome' => $outcome,'runoff_candidates' => $runoff,'remaining_seats' => $remaining];
    }
    private function closeLocked(array $r, string $reason, ?int $actor): array
    {
        if ($r['status'] !== 'open') {
            return json_decode($r['result'] ?? '{}', true);
        }
        $result = self::calculate(json_decode($r['rules_snapshot'], true), json_decode($r['candidates_snapshot'], true), $this->k->all('SELECT kind,selections FROM ballots WHERE round_id=?', [$r['id']]));
        $snapshot = json_decode($r['candidates_snapshot'], true);
        foreach ($snapshot as $c) {
            if (in_array((int)$c['id'], array_map('intval', $result['winners']), true)) {
                $this->k->run('INSERT IGNORE INTO election_awards(election_id,candidate_id,round_id,snapshot) VALUES(?,?,?,?)', [$r['election_id'],$c['id'],$r['id'],Kernel::json($c)]);
            }
        }
        $this->k->run("UPDATE rounds SET status='closed',closed_at=UTC_TIMESTAMP(),close_reason=?,result=? WHERE id=?", [$reason,Kernel::json($result),$r['id']]);
        $this->k->run("UPDATE elections SET status='closed' WHERE id=?", [$r['election_id']]);
        $this->k->audit($actor, 'round.close', 'round:'.$r['id'], ['reason' => $reason,'result' => $result]);
        return $result;
    }
    public function close(array $u, int $id): array
    {
        $r = $this->k->one('SELECT election_id FROM rounds WHERE id=?', [$id]);
        Kernel::require($r !== null, 'Ronda inexistente.', 404);
        $this->access($u, (int)$r['election_id']);
        return $this->k->tx(fn () => $this->closeLocked($this->k->one('SELECT * FROM rounds WHERE id=? FOR UPDATE', [$id]), 'administrator', (int)$u['id']));
    }
    public function expire(): void
    {
        foreach ($this->k->all("SELECT id FROM rounds WHERE status='open' AND closes_at<=UTC_TIMESTAMP()") as $r) {
            $this->k->tx(fn () => $this->closeLocked($this->k->one('SELECT * FROM rounds WHERE id=? FOR UPDATE', [$r['id']]), 'deadline', null));
        }
    }
    public function state(int $id, ?array $u = null, ?string $publicToken = null): array
    {
        $this->expire();
        $e = $this->k->one('SELECT * FROM elections WHERE id=?', [$id]);
        Kernel::require($e !== null && $e['status'] !== 'archived', 'Elección no disponible.', 404);
        if ($publicToken !== null) {
            Kernel::require((bool)$e['public_enabled'] && hash_equals($e['public_token'], $publicToken), 'Proyección no autorizada.', 403);
        } else {
            Kernel::require($u !== null, 'Inicia sesión.', 401);
        }
        $r = $this->k->one('SELECT * FROM rounds WHERE election_id=? ORDER BY number DESC LIMIT 1', [$id]);
        $awards = [];
        foreach ($this->k->all('SELECT snapshot FROM election_awards WHERE election_id=?', [$id]) as $a) {
            $v = json_decode($a['snapshot'], true);
            unset($v['com'],$v['member_id'],$v['district'],$v['country']);
            $awards[] = $v;
        }$position = $this->k->one('SELECT title FROM positions WHERE id=?', [$e['position_id']]);
        $baseRules = json_decode($e['rules'], true) ?: [];
        $out = ['id' => $id,'title' => $e['title'],'position_title' => $position['title'] ?? ($baseRules['subject'] ?? ''),'process_type' => $baseRules['process_type'] ?? 'administradores','general_options' => $baseRules['general_options'] ?? 'si_no','method' => $e['method'],'elected' => $awards,'round' => null];
        if (!$r) {
            $preview = $this->k->all('SELECT c.id,c.bio,p.first_name,p.last_name,p.photo,m.grade FROM candidates c JOIN members m ON m.id=c.member_id JOIN persons p ON p.id=m.person_id WHERE c.election_id=? AND c.active=1 ORDER BY c.id', [$id]);
            $out['round'] = ['id' => 0,'number' => 0,'status' => 'presentation','closes_at' => null,'candidates' => $preview,'eligible' => 0,'voted' => 0,'can_vote' => false,'has_voted' => false,'max_choices' => 0,'allow_null' => false,'allow_abstain' => false,'privacy' => 'identifiable','snapshot_hash' => null,'result' => null];
            return $out;
        }
        $rules = json_decode($r['rules_snapshot'], true);
        if (($rules['process_type'] ?? '') === 'general') {
            $out['position_title'] = $rules['subject'];
            $out['general_options'] = $rules['general_options'] ?? 'si_no';
        }
        $c = json_decode($r['candidates_snapshot'], true);
        foreach ($c as &$candidate) {
            unset($candidate['member_id'],$candidate['com'],$candidate['country'],$candidate['district']);
        }unset($candidate);
        $v = $u ? $this->k->one("SELECT v.voted_at FROM round_voters v JOIN accounts a ON a.id=v.account_id JOIN persons p ON p.id=a.person_id WHERE v.round_id=? AND v.account_id=? AND p.tipo_persona<>'invitado'", [$r['id'],$u['id']]) : null;
        $count = $this->k->one('SELECT COUNT(*) total,COUNT(voted_at) voted FROM round_voters WHERE round_id=?', [$r['id']]);
        $out['round'] = ['id' => $r['id'],'number' => $r['number'],'status' => $r['status'],'closes_at' => $r['closes_at'].'Z','candidates' => $c,'eligible' => (int)$count['total'],'voted' => (int)$count['voted'],'can_vote' => $v !== null && !$v['voted_at'] && $r['status'] === 'open','has_voted' => $v !== null && (bool)$v['voted_at'],'max_choices' => $rules['max_choices'],'allow_null' => $rules['allow_null'],'allow_abstain' => $rules['allow_abstain'],'privacy' => $rules['privacy'],'snapshot_hash' => $r['snapshot_hash'],'result' => $r['status'] === 'closed' ? json_decode($r['result'], true) : null];
        if ($u && $v) {
            $out['round']['receipt'] = $this->k->one('SELECT receipt FROM vote_receipts WHERE round_id=? AND account_id=?', [$r['id'],$u['id']])['receipt'] ?? null;
        }
        return $out;
    }
    public function participation(array $u, int $id): array
    {
        $r = $this->k->one('SELECT election_id FROM rounds WHERE id=?', [$id]);
        Kernel::require($r !== null, 'Ronda inexistente.', 404);
        $this->access($u, (int)$r['election_id']);
        return $this->k->all('SELECT snapshot,voted_at FROM round_voters WHERE round_id=? ORDER BY account_id', [$id]);
    }
    public function identities(array $u, int $id): array
    {
        Auth::demand($u, 'vote_identity');
        $r = $this->k->one('SELECT * FROM rounds WHERE id=?', [$id]);
        Kernel::require($r !== null, 'Ronda inexistente.', 404);
        $e = $this->access($u, (int)$r['election_id']);
        $rules = json_decode($r['rules_snapshot'], true);
        $event = (new Events($this->k))->edition((int)$e['edition_id']);
        Kernel::require($r['status'] === 'closed' && $rules['privacy'] === 'identifiable' && $rules['identity_report'] && !empty($event['settings']['identity_report']), 'Consulta nominal no autorizada para esta ronda.', 403);
        $this->k->audit((int)$u['id'], 'vote.identity_report', 'round:'.$id);
        return $this->k->all('SELECT v.snapshot,b.kind,b.selections FROM ballots b JOIN round_voters v ON v.round_id=b.round_id AND v.account_id=b.voter_id WHERE b.round_id=?', [$id]);
    }
    public function archive(array $u, int $id, string $password, string $reason, ?int $approval = null): int
    {
        $this->access($u, $id);
        $this->expire();
        $fresh = $this->k->one('SELECT * FROM accounts WHERE id=?', [$u['id']]);
        Kernel::require(password_verify($password, $fresh['password_hash']), 'Contraseña incorrecta.', 403);
        Kernel::require(trim($reason) !== '', 'Documenta el motivo.');
        return $this->k->tx(function () use ($u, $id, $reason, $approval) {
            $e = $this->k->one('SELECT * FROM elections WHERE id=? FOR UPDATE', [$id]);
            Kernel::require($e !== null && $e['status'] !== 'archived', 'La elección ya fue archivada.', 409);
            $open = $this->k->one("SELECT * FROM rounds WHERE election_id=? AND status='open' FOR UPDATE", [$id]);
            Kernel::require($e['status'] === 'closed' && !$open, 'Sólo se puede archivar una elección cerrada, con autorización de dos administradores.', 409);
            if (!$approval) {
                $this->k->run('INSERT INTO archive_approvals(election_id,requested_by,reason) VALUES(?,?,?)', [$id,$u['id'],mb_substr($reason, 0, 500)]);
                $a = $this->k->id();
                $this->k->audit((int)$u['id'], 'archive.request', 'election:'.$id, ['approval' => $a,'reason' => $reason]);
                return $a;
            }
            $a = $this->k->one('SELECT * FROM archive_approvals WHERE id=? AND election_id=? FOR UPDATE', [$approval,$id]);
            Kernel::require($a !== null && $a['approved_by'] === null && (int)$a['requested_by'] !== (int)$u['id'], 'Debe autorizar otro administrador distinto.', 403);
            $requester = $this->k->one('SELECT * FROM accounts WHERE id=? AND active=1', [$a['requested_by']]);
            Kernel::require($requester !== null && Auth::can($requester, 'elections') && $requester['district'] === null, 'La persona solicitante ya no está autorizada.', 403);
            $this->k->run('UPDATE archive_approvals SET approved_by=?,approved_at=UTC_TIMESTAMP() WHERE id=?', [$u['id'],$approval]);
            $this->k->run("UPDATE elections SET status='archived',public_enabled=0 WHERE id=?", [$id]);
            $this->k->audit((int)$u['id'], 'archive.approve', 'election:'.$id, ['approval' => $approval,'reason' => $reason]);
            return $approval;
        });
    }
    public function archiveTogether(array $u, int $id, #[\SensitiveParameter] array $data): void
    {
        $this->access($u, $id);
        $reason = trim((string)($data['reason'] ?? ''));
        Kernel::require($reason !== '' && mb_strlen($reason) <= 500, 'Documenta el motivo (máximo 500 caracteres).');
        $verifier = new DualAuthorization($this->k);
        $first = $verifier->verify((string)($data['username_first'] ?? ''), (string)($data['password_first'] ?? ''), 'elections');
        $second = $verifier->verify((string)($data['username_second'] ?? ''), (string)($data['password_second'] ?? ''), 'elections');
        Kernel::require((int)$first['id'] !== (int)$second['id'], 'Se requieren dos administradores distintos.', 403);
        $this->expire();
        $this->k->tx(function () use ($u, $id, $reason, $first, $second) {
            $e = $this->k->one('SELECT * FROM elections WHERE id=? FOR UPDATE', [$id]);
            Kernel::require($e !== null && $e['status'] === 'closed' && !$this->k->one("SELECT id FROM rounds WHERE election_id=? AND status='open' FOR UPDATE", [$id]), 'Sólo se puede archivar una elección cerrada.', 409);
            $ids = [(int)$first['id'],(int)$second['id']]; sort($ids);
            foreach ($ids as $accountId) {
                $a = $this->k->one('SELECT * FROM accounts WHERE id=? FOR UPDATE', [$accountId]);
                $verified = $accountId === (int)$first['id'] ? $first : $second;
                Kernel::require($a && $a['active'] && !$a['must_reset'] && $a['district'] === null && Auth::can($a, 'elections') && hash_equals($verified['password_hash'], $a['password_hash']), 'La autorización cambió. Vuelve a verificar las credenciales.', 409);
            }
            $this->k->run('INSERT INTO archive_approvals(election_id,requested_by,approved_by,reason,approved_at) VALUES(?,?,?,?,UTC_TIMESTAMP())', [$id,$first['id'],$second['id'],$reason]);
            $approval = $this->k->id();
            $this->k->run("UPDATE elections SET status='archived',public_enabled=0 WHERE id=?", [$id]);
            $this->k->audit((int)$u['id'], 'archive.dual', 'election:'.$id, ['approval'=>$approval,'first'=>(int)$first['id'],'second'=>(int)$second['id'],'reason'=>$reason]);
        });
    }
}
