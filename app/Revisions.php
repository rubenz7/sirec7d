<?php

declare(strict_types=1);

namespace Concilio;

final class Revisions
{
    public function __construct(private Kernel $k)
    {
    }
    public function quorum(array $u, int $edition, string $day): array
    {
        Auth::demand($u, 'quorum');
        Kernel::require((bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && date('Y-m-d', strtotime($day)) === $day, 'Fecha inválida.');
        $event = (new Events($this->k))->edition($edition);
        $expected = (int)$this->k->one("SELECT COUNT(*) n FROM registrations WHERE edition_id=? AND participant_type='conciliar' AND status='approved'", [$edition])['n'];
        $rows = $this->k->all("SELECT r.id,p.first_name,p.last_name,p.photo,r.grade,r.district,COALESCE(m.com,'INVITADO') com,a.created_at FROM attendance a JOIN registrations r ON r.id=a.registration_id JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id WHERE r.edition_id=? AND r.participant_type='conciliar' AND r.status='approved' AND a.attended_on=? ORDER BY a.created_at,a.id", [$edition,$day]);
        $minimum = (int)($event['settings']['quorum_minimum'] ?? 0);
        $grades = !empty($event['settings']['quorum_deacons']) ? ['ministro','diacono'] : ['ministro'];
        $total = count(array_filter($rows, static fn ($r) => in_array($r['grade'], $grades, true)));
        $signal = self::quorumSignal($total, $minimum);
        return ['expected' => $expected,'attended' => $total,'minimum' => $minimum,'percentage' => $minimum > 0 ? round($total * 100 / $minimum, 2) : null,'signal' => $signal,'rows' => $rows,'date' => $day,'updated' => date('H:i:s')];
    }
    public static function quorumSignal(int $total, int $minimum): string
    {
        return $minimum <= 0 ? 'sin_configurar' : ($total >= $minimum ? 'verde' : ($total * 100 >= $minimum * 75 ? 'amarillo' : 'rojo'));
    }
    public function areas(array $u, array $d): int
    {
        Auth::demand($u, 'registrations');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        return $this->k->tx(function () use ($u, $d) {
            $id = (int)($d['id'] ?? 0);
            $name = Kernel::text($d, 'nombre', 100);
            $description = mb_substr(trim((string)($d['descripcion'] ?? '')), 0, 300);
            if ($id) {
                Kernel::require($this->k->one('SELECT id FROM areas_personal WHERE id=? AND fecha_eliminacion IS NULL FOR UPDATE', [$id]) !== null, 'Área no encontrada o eliminada.', 404);
                $this->k->run('UPDATE areas_personal SET nombre=?,descripcion=?,activo=? WHERE id=?', [$name,$description,(int)!empty($d['activo']),$id]);
            } else {
                $this->k->run('INSERT INTO areas_personal(nombre,descripcion) VALUES(?,?)', [$name,$description]);
                $id = $this->k->id();
            }
            $this->k->audit((int)$u['id'], 'staff.area', 'area:'.$id);
            return $id;
        });
    }
    public function personnel(array $u, int $edition, array $d): int
    {
        Auth::demand($u, 'registrations');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        $area = $this->k->one('SELECT * FROM areas_personal WHERE id=? AND activo=1 AND fecha_eliminacion IS NULL', [(int)($d['area_personal_id'] ?? 0)]);
        Kernel::require($area !== null, 'Selecciona un área o función activa.');
        $d['staff_role'] = $area['nombre'];
        return $this->k->tx(function () use ($u, $edition, $d, $area) {
            $registry = new Registry($this->k);
            if (empty($d['id'])) {
                $event = $this->k->one('SELECT estado_evento FROM editions WHERE id=? FOR UPDATE', [$edition]);
                Kernel::require($event !== null && $event['estado_evento'] !== 'cancelado', 'La edición no está disponible para asignar personal.');
            }
            if (empty($d['id']) && !empty($d['person_id'])) {
                $p = $this->staffCard($u, (int)$d['person_id']);
                $this->k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$edition]);
                Kernel::require(!$this->k->one('SELECT id FROM registrations WHERE edition_id=? AND person_id=?', [$edition,$p['id']]), 'Este voluntario ya está asignado a la edición.', 409);
                $this->k->run("INSERT INTO registrations(edition_id,person_id,participant_type,status,grade,country,courtesy,cost_cents,qr_token,snapshot,created_by,area_personal_id) VALUES(?,?,'staff','approved','obrero',?,1,0,?,?,?,?)", [$edition,$p['id'],$p['country'],bin2hex(random_bytes(24)),Kernel::json(['staff_role' => $area['nombre']]),$u['id'],$area['id']]);
                $d['id'] = $this->k->id();
                foreach (['first_name','last_name','email','phone'] as $field) {
                    if (empty($d[$field])) {
                        $d[$field] = $p[$field];
                    }
                }
            }
            $id = $registry->specialPerson($u, $edition, $d, true);
            $this->k->run("UPDATE registrations SET area_personal_id=?,status='approved',cost_cents=0,courtesy=1 WHERE id=? AND status<>'cancelled'", [$area['id'],$id]);
            if (!empty($d['photo'])) {
                $registry->photo($u, $id, $d['photo']);
            }return $id;
        });
    }
    public function staffCard(array $u, int $person): array
    {
        Auth::demand($u, 'registrations');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        $p = $this->k->one("SELECT * FROM persons WHERE id=? AND tipo_persona='personal'", [$person]);
        Kernel::require($p !== null, 'Personal no encontrado.', 404);
        return $p;
    }
    public function retireStaff(array $u, int $id, bool $restore = false): void
    {
        $r = (new Registry($this->k))->accessible($u, $id, true);
        Kernel::require($u['district'] === null && $r['participant_type'] === 'staff', 'Personal fuera de alcance.', 403);
        $this->k->tx(function () use ($u, $id, $restore) {
            $this->k->run('UPDATE registrations SET status=? WHERE id=?', [$restore ? 'approved' : 'cancelled',$id]);
            $this->k->audit((int)$u['id'], $restore ? 'staff.restore' : 'staff.retire', 'registration:'.$id);
        });
    }
    public function qualification(array $u, array $d): void
    {
        Auth::demand($u, 'elections');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        $id = (int)($d['member_id'] ?? 0);
        $kind = (string)($d['qualification_kind'] ?? '');
        Kernel::require(in_array($kind, ['overseer','associate',''], true), 'Responsabilidad inválida.');
        $this->k->tx(function () use ($u, $id, $kind) {
            $m = $this->k->one('SELECT id,grade FROM members WHERE id=? AND active=1 FOR UPDATE', [$id]);
            Kernel::require($m !== null && $m['grade'] === 'ministro', 'La responsabilidad requiere un miembro activo con grado Ministro.');
            $this->k->run('UPDATE member_qualifications SET active=0 WHERE member_id=?', [$id]);
            if ($kind !== '') {
                $reference = 'Responsabilidad vigente registrada por cuenta '.$u['id'].' el '.gmdate('Y-m-d H:i:s').' UTC';
                $this->k->run('INSERT INTO member_qualifications(member_id,kind,evidence,approved_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE evidence=?,active=1,approved_by=?', [$id,$kind,$reference,$u['id'],$reference,$u['id']]);
            }
            $this->k->audit((int)$u['id'], 'qualification.assign', 'member:'.$id, ['kind' => $kind]);
        });
    }
    public function directory(array $u, array $d): array
    {
        Auth::demand($u, 'members');
        [$scope,$params] = Auth::scope($u, 'p');
        $where = "p.tipo_persona='miembro' AND m.eliminado_definitivo_el IS NULL
            AND NOT EXISTS (SELECT 1 FROM papelera t WHERE t.tipo='miembro' AND t.objeto_id=m.id AND t.estado='pendiente')".$scope;
        $status = (string)($d['member_status']??'');
        $from = ' FROM members m JOIN persons p ON p.id=m.person_id LEFT JOIN datos_pastorales dp ON dp.miembro_id=m.id LEFT JOIN estatus_ministeriales em ON em.numero=dp.estatus_id LEFT JOIN fichas_miembro fm ON fm.miembro_id=m.id';
        $memberStatus = "COALESCE(em.nombre,NULLIF(fm.estatus,''))";
        if (in_array($status,['active','inactive'],true)) {
            $where .= ' AND m.active=?';
            $params[] = (int)($status==='active');
        } elseif ($status !== '') {
            $where .= ' AND '.$memberStatus.'=?';
            $params[] = $status;
        }
        $q = mb_substr(trim((string)($d['q'] ?? '')), 0, 100);
        if ($q !== '') {
            $where .= " AND (m.com LIKE ? OR CONCAT_WS(' ',p.first_name,p.last_name) LIKE ?)";
            array_push($params, '%'.$q.'%', '%'.$q.'%');
        }
        if (!empty($d['district'])) {
            $where .= ' AND p.district=?';
            $params[] = (int)$d['district'];
        }
        if (!empty($d['grade'])) {
            $where .= ' AND m.grade=?';
            $params[] = (string)$d['grade'];
        }
        $total = (int)$this->k->one('SELECT COUNT(*) n'.$from.' WHERE '.$where, $params)['n'];
        $limit = (int)($d['page_size']??25);
        if (!in_array($limit,[25,50,100,200],true)) $limit = 25;
        $pages = max(1,(int)ceil($total/$limit));
        $page = max(1,min($pages,(int)($d['list_page']??1)));
        $offset = ($page-1)*$limit;
        $orders = ['com' => 'm.com','name' => "CONCAT_WS(' ',p.first_name,p.last_name)",'grade' => 'm.grade','district' => 'p.district','email' => 'p.email','consecutivo' => 'm.consecutivo'];
        $sort = (string)($d['sort'] ?? '');
        $order = $orders[$sort] ?? 'p.created_at';
        $direction = strtolower((string)($d['direction'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $rows = $this->k->all('SELECT m.id,m.com,m.grade,m.consecutivo,m.active,p.first_name,p.last_name,p.district,p.country,p.photo,p.email,'.$memberStatus.' estatus_miembro'.$from.' WHERE '.$where.' ORDER BY '.$order.' '.$direction.',m.id '.$direction.' LIMIT '.$limit.' OFFSET '.$offset, $params);
        $gradeLabels = (new PastoralDirectory($this->k))->grades(true);
        foreach ($rows as &$row) {
            $row['grade_label'] = $gradeLabels[$row['grade']] ?? $row['grade'];
            $row['has_qr'] = Badges::exists($row['com']);
        }unset($row);
        return ['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages];
    }
    public function memberCard(array $u, int $id): array
    {
        Kernel::require(Auth::can($u, 'registrations') || Auth::can($u, 'members') || $u['role'] === 'user', 'Sin permiso.', 403);
        [$scope,$params] = Auth::scope($u, 'p');
        $member = $this->k->one('SELECT m.id,m.com,m.grade,m.consecutivo,p.id person_id,p.first_name,p.last_name,p.district,p.country,p.phone,p.email,p.photo FROM members m JOIN persons p ON p.id=m.person_id WHERE m.id=? AND m.active=1'.$scope, array_merge([$id], $params));
        Kernel::require($member !== null, 'Miembro fuera de alcance.', 403);
        if ($u['role'] === 'user') {
            Kernel::require((int)$member['person_id'] === (int)$u['person_id'], 'Miembro ajeno.', 403);
        }
        return $member;
    }
    public function register(array $u, int $edition, array $d): int
    {
        return (new Enrollment($this->k))->submit($u, $edition, $d);
    }
    public function randomSeat(array $u, int $id): int
    {
        Kernel::require(Auth::assignSeats($u), 'Sin permiso.', 403);
        $registry = new Registry($this->k);
        $r = $registry->accessible($u, $id);
        Kernel::require($r['participant_type'] === 'conciliar', 'El personal no tiene asiento.');
        return $this->k->tx(function () use ($u, $id, $r, $registry) {
            $this->k->one('SELECT id FROM registrations WHERE id=? FOR UPDATE', [$id]);
            $prior = $this->k->one('SELECT s.id,s.grado_permitido,s.disabled,s.bloqueo_fuera_rango FROM seats s JOIN seat_assignments a ON a.seat_id=s.id WHERE a.registration_id=?', [$id]);
            if ($prior && $prior['grado_permitido'] === $r['grade'] && !$prior['disabled'] && !$prior['bloqueo_fuera_rango']) {
                return (int)$prior['id'];
            }
            $this->k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$r['edition_id']]);
            $seat = $this->k->one('SELECT s.id FROM seats s LEFT JOIN seat_assignments a ON a.seat_id=s.id WHERE s.edition_id=? AND s.visible=1 AND s.disabled=0 AND s.bloqueo_fuera_rango=0 AND s.grado_permitido=? AND a.seat_id IS NULL ORDER BY RAND() LIMIT 1 FOR UPDATE', [$r['edition_id'],$r['grade']]);
            Kernel::require($seat !== null, 'No hay asientos disponibles para este grado.', 409);
            $registry->seat($u, $id, (int)$seat['id']);
            return (int)$seat['id'];
        });
    }
}
