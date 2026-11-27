<?php

declare(strict_types=1);

namespace Concilio;

final class Refinements
{
    public function __construct(private Kernel $k)
    {
    }
    public static function local(?string $utc, string $format = 'd/m/Y H:i'): string
    {
        if (!$utc) {
            return '—';
        }
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('America/Mexico_City'))->format($format);
    }
    public function state(array $r): string
    {
        if ($r['status'] === 'cancelled') {
            return 'cancelled';
        }
        $n = (int)$this->k->one('SELECT COUNT(*) n FROM registration_reviews WHERE registration_id=? AND approved=1', [$r['id']])['n'];
        return $n >= 2 ? 'approved' : ($n ? 'in_progress' : 'pending');
    }
    public function memberArchive(array $u, int $id): void
    {
        Auth::demand($u, 'members');
        $m = $this->k->one('SELECT p.district FROM members m JOIN persons p ON p.id=m.person_id WHERE m.id=?', [$id]);
        Kernel::require($m !== null && ($u['district'] === null || (int)$u['district'] === (int)$m['district']), 'Miembro fuera de alcance.', 403);
        $this->k->tx(function () use ($u, $id) {
            $before = $this->k->one('SELECT * FROM members WHERE id=? FOR UPDATE', [$id]);
            Kernel::require($before['eliminado_definitivo_el'] === null, 'Este miembro fue eliminado definitivamente.', 409);
            (new TrashBin($this->k))->remember($u, 'miembro', $id, $before);
            $this->k->run('UPDATE members SET active=0 WHERE id=?', [$id]);
            $this->k->audit((int)$u['id'], 'member.archive', 'member:'.$id);
        });
    }
    public function documentRemove(array $u, int $id, int $document): void
    {
        Auth::demand($u, 'registrations');
        (new Registry($this->k))->accessible($u, $id);
        $this->k->tx(function () use ($u, $id, $document) {
            $this->k->one('SELECT id FROM registrations WHERE id=? FOR UPDATE', [$id]);
            $d = $this->k->one('SELECT * FROM registration_documents WHERE id=? AND registration_id=? AND fecha_eliminacion IS NULL', [$document,$id]);
            Kernel::require($d !== null, 'Documento no encontrado.', 404);
            Kernel::require(!$d['approved'] || $u['role'] === 'superadmin', 'Sólo el superadministrador puede eliminar documentos validados.', 403);
            $this->k->run('UPDATE registration_documents SET fecha_eliminacion=UTC_TIMESTAMP(),eliminado_por=? WHERE id=?', [$u['id'],$document]);
            $this->k->audit((int)$u['id'], 'document.remove', 'document:'.$document, ['filename' => $d['filename']]);
        });
    }
    public function receiptRemove(array $u, int $id, int $payment): void
    {
        (new Ledger($this->k))->remove($u, $id, $payment);
    }
    public function bulkSeats(array $u, int $edition, array $d): int
    {
        Auth::demand($u, 'seats');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        return $this->k->tx(function () use ($u, $edition, $d) {
            $this->k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$edition]);
            $mode = $d['mode'] ?? 'range';
            $where = 'edition_id=? AND visible=1';
            $params = [$edition];
            if ($mode === 'table') {
                $where .= ' AND table_label=?';
                $params[] = (string)(int)($d['table'] ?? 0);
            } elseif ($mode === 'row') {
                $where .= ' AND y=?';
                $params[] = (int)($d['row'] ?? 0);
            } elseif ($mode === 'list') {
                $numbers = preg_split('/[\s,]+/', trim((string)($d['numbers'] ?? '')));
                Kernel::require(count($numbers) <= 500 && !array_filter($numbers, fn ($n) => !ctype_digit($n)), 'Indica números de silla separados por comas.');
                $where .= ' AND label IN ('.implode(',', array_fill(0, count($numbers), '?')).')';
                array_push($params, ...$numbers);
            } else {
                $from = (int)($d['from'] ?? 0);
                $to = (int)($d['to'] ?? 0);
                Kernel::require($from > 0 && $to >= $from && $to <= 9999, 'Rango de sillas inválido.');
                $where .= ' AND CAST(label AS UNSIGNED) BETWEEN ? AND ?';
                array_push($params, $from, $to);
            }
            $seats = $this->k->all('SELECT id FROM seats WHERE '.$where.' FOR UPDATE', $params);
            Kernel::require((bool)$seats, 'No hay sillas en esa selección.');
            $ids = array_column($seats, 'id');
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $disabled = (int)!empty($d['disabled']);
            if ($disabled) {
                Kernel::require(!$this->k->one('SELECT seat_id FROM seat_assignments WHERE seat_id IN ('.$marks.') LIMIT 1', $ids), 'La selección incluye sillas reservadas; no se hizo ningún cambio.', 409);
            }
            $this->k->run('UPDATE seats SET disabled=? WHERE id IN ('.$marks.')', array_merge([$disabled], $ids));
            $this->k->audit((int)$u['id'], 'seats.bulk', 'edition:'.$edition, ['ids' => $ids,'disabled' => $disabled]);
            return count($ids);
        });
    }
}
