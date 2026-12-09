<?php

declare(strict_types=1);

namespace Concilio;

final class TrashBin
{
    public function __construct(private Kernel $k)
    {
    }
    public function remember(array $u, string $kind, int $id, array $before): void
    {
        Kernel::require(in_array($kind, ['miembro','inscripcion','iglesia'], true), 'Tipo de papelera inválido.');
        if ($this->k->one("SELECT id FROM papelera WHERE tipo=? AND objeto_id=? AND estado='pendiente'", [$kind,$id])) {
            return;
        }
        $this->k->run('INSERT INTO papelera(tipo,objeto_id,edicion_id,datos,responsable_id,eliminado_el,vence_el) VALUES(?,?,?,?,?,UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 DAY))', [$kind,$id,$kind === 'inscripcion' ? $before['edition_id'] : null,Kernel::json($before),$u['id']]);
    }
    private function accessible(array $u, array $item): array
    {
        if ($item['kind'] === 'miembro') {
            Auth::demand($u, 'members');
            $row = $this->k->one('SELECT m.*,p.district FROM members m JOIN persons p ON p.id=m.person_id WHERE m.id=?', [$item['objeto_id']]);
            Kernel::require($row !== null && ($u['district'] === null || (int)$u['district'] === (int)$row['district']), 'Miembro fuera de alcance.', 403);
            return$row;
        }
        if ($item['kind'] === 'iglesia') return (new PastoralDirectory($this->k))->church($u,(int)$item['objeto_id'],true);
        Auth::demand($u, 'registrations');
        return(new Registry($this->k))->accessible($u, (int)$item['objeto_id']);
    }
    public function restore(array $u, int $id): void
    {
        $this->k->tx(function () use ($u, $id) {
            $item = $this->k->one('SELECT * FROM papelera WHERE id=? FOR UPDATE', [$id]);
            Kernel::require($item !== null, 'Registro no encontrado.', 404);
            $this->accessible($u, $item);
            Kernel::require($item['status'] === 'pendiente' && strtotime($item['vence_el'].' UTC') > time(), 'El plazo de recuperación terminó o el registro ya fue resuelto.', 409);
            if ($item['kind'] === 'miembro') {
                $m = $this->k->one('SELECT id,eliminado_definitivo_el FROM members WHERE id=? FOR UPDATE', [$item['objeto_id']]);
                Kernel::require($m['eliminado_definitivo_el'] === null, 'El registro fue eliminado definitivamente.', 409);
                $this->k->run('UPDATE members SET active=1 WHERE id=?', [$m['id']]);
            } elseif ($item['kind'] === 'iglesia') {
                $before = json_decode($item['payload'],true,flags:JSON_THROW_ON_ERROR);
                $this->k->run('UPDATE iglesias SET activo=? WHERE id=? AND eliminado_definitivo_el IS NULL', [(int)$before['activo'],$item['objeto_id']]);
            } else {
                $r = $this->k->one('SELECT * FROM registrations WHERE id=? FOR UPDATE', [$item['objeto_id']]);
                Kernel::require($r['eliminado_definitivo_el'] === null, 'El registro fue eliminado definitivamente.', 409);
                $e = (new Events($this->k))->edition((int)$r['edition_id']);
                Kernel::require($e['estado_evento'] !== 'cancelado', 'Esta edición está cancelada; consulta su historial o crea una extraordinaria.');
                $n = (int)$this->k->one('SELECT COUNT(*) n FROM registration_reviews WHERE registration_id=? AND approved=1', [$r['id']])['n'];
                $this->k->run('UPDATE registrations SET status=? WHERE id=?', [$r['participant_type'] === 'staff' || $n === 2 ? 'approved' : 'pending',$r['id']]);
            }
            $this->k->run("UPDATE papelera SET estado='restaurado',resuelto_el=UTC_TIMESTAMP(),resuelto_por=? WHERE id=?", [$u['id'],$id]);
            $this->k->audit((int)$u['id'], 'trash.restore', $item['kind'].':'.$item['objeto_id'], ['trash' => $id,'seat_reassigned' => false]);
        });
    }
    private function finalize(int $id, ?int $actor, bool $expired): bool
    {
        return$this->k->tx(function () use ($id, $actor, $expired) {
            $item = $this->k->one('SELECT * FROM papelera WHERE id=? FOR UPDATE', [$id]);
            if (!$item || $item['status'] !== 'pendiente' || $expired && strtotime($item['vence_el'].' UTC') > time()) {
                return false;
            }
            $table = match ($item['kind']) { 'miembro'=>'members','iglesia'=>'iglesias',default=>'registrations' };
            $this->k->one('SELECT id FROM '.$table.' WHERE id=? FOR UPDATE', [$item['objeto_id']]);
            $this->k->run('UPDATE '.$table.' SET eliminado_definitivo_el=UTC_TIMESTAMP() WHERE id=?', [$item['objeto_id']]);
            $this->k->run("UPDATE papelera SET estado='definitivo',resuelto_el=UTC_TIMESTAMP(),resuelto_por=? WHERE id=?", [$actor,$id]);
            $this->k->audit($actor, $expired ? 'trash.expire' : 'trash.finalize', $item['kind'].':'.$item['objeto_id'], ['trash' => $id,'retains_financial_electoral_audit' => true]);
            return true;
        });
    }
    public function purge(array $u, int $id): void
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador puede eliminar definitivamente.', 403);
        $item = $this->k->one('SELECT * FROM papelera WHERE id=?', [$id]);
        Kernel::require($item !== null, 'Registro no encontrado.', 404);
        $this->accessible($u, $item);
        Kernel::require($this->finalize($id, (int)$u['id'], false), 'El registro ya fue resuelto.', 409);
    }
    public function expire(int $limit = 200): int
    {
        $count = 0;
        foreach ($this->k->all("SELECT id FROM papelera WHERE estado='pendiente' AND vence_el<=UTC_TIMESTAMP() ORDER BY id LIMIT ".max(1, min(1000, $limit))) as $item) {
            if ($this->finalize((int)$item['id'], null, true)) {
                $count++;
            }
        }return$count;
    }
    public function listing(array $u): array
    {
        $parts = [];
        $params = [];
        if (Auth::can($u, 'members')) {
            $parts[] = "(t.tipo='miembro'".($u['district'] !== null ? ' AND p.district=?' : '').')';
            if ($u['district'] !== null) {
                $params[] = $u['district'];
            }
            $parts[] = "(t.tipo='iglesia'".($u['district'] !== null ? ' AND i.distrito=?' : '').')';
            if ($u['district'] !== null) $params[] = $u['district'];
        }if (Auth::can($u, 'registrations')) {
            $parts[] = "(t.tipo='inscripcion'".($u['district'] !== null ? ' AND r.district=?' : '').')';
            if ($u['district'] !== null) {
                $params[] = $u['district'];
            }
        }Kernel::require((bool)$parts, 'Sin acceso a la papelera.', 403);
        return$this->k->all("SELECT t.*,COALESCE(m.com,rm.com,p.clave_personal,i.numero_iglesia) com,COALESCE(p.first_name,i.nombre) first_name,p.last_name,p.photo,e.title edition_title FROM papelera t LEFT JOIN members m ON t.tipo='miembro' AND m.id=t.objeto_id LEFT JOIN registrations r ON t.tipo='inscripcion' AND r.id=t.objeto_id LEFT JOIN members rm ON rm.person_id=r.person_id LEFT JOIN persons p ON p.id=COALESCE(m.person_id,r.person_id) LEFT JOIN iglesias i ON t.tipo='iglesia' AND i.id=t.objeto_id LEFT JOIN editions e ON e.id=t.edicion_id WHERE t.estado='pendiente' AND (".implode(' OR ', $parts).') ORDER BY t.eliminado_el DESC', $params);
    }
}
