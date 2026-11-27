<?php

declare(strict_types=1);

namespace Concilio;

final class SeatPlan
{
    public static function reference(): array
    {
        return json_decode(file_get_contents(dirname(__DIR__).'/config/seat-reference.json'), true, 512, JSON_THROW_ON_ERROR);
    }
    public static function move(Kernel $k, array $u, int $edition, array $data): void
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador cambia la distribución.', 403);
        Auth::demand($u, 'seats');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        $dx = (int)($data['dx'] ?? 0);
        $dy = (int)($data['dy'] ?? 0);
        $table = (string)($data['table'] ?? '');
        $seat = (int)($data['seat_id'] ?? 0);
        Kernel::require(abs($dx) <= 34 && abs($dy) <= 55, 'Movimiento fuera del auditorio.');
        $k->tx(function () use ($k, $u, $edition, $table, $seat, $dx, $dy) {
            $k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$edition]);
            $moving = $k->all('SELECT * FROM seats WHERE edition_id=? AND '.($seat ? 'id=?' : 'table_label=?').' FOR UPDATE', [$edition,$seat ?: $table]);
            $metadata = $seat ? null : $k->one('SELECT fila,columna,ancho,alto FROM mesas_evento WHERE edicion_id=? AND mesa=? AND activo=1', [$edition,$table]);
            Kernel::require((bool)$moving || $metadata !== null, 'No se encontró la mesa o silla.');
            if ($metadata) {
                $mx = (int)$metadata['columna'] + $dx;
                $my = (int)$metadata['fila'] + $dy;
                Kernel::require(!$k->one('SELECT mesa FROM mesas_evento WHERE edicion_id=? AND activo=1 AND mesa<>? AND columna<? AND columna+ancho>? AND fila<? AND fila+alto>?', [$edition,$table,$mx + $metadata['ancho'],$mx,$my + $metadata['alto'],$my]), 'La mesa coincide con otra mesa.', 409);
                Kernel::require($metadata['fila'] + $dy >= 1 && $metadata['fila'] + $dy + $metadata['alto'] <= 55 && $metadata['columna'] + $dx >= 1 && $metadata['columna'] + $dx + $metadata['ancho'] <= 35, 'La mesa sale de los límites del plano.');
            }
            $ids = array_column($moving, 'id');
            if ($metadata) {
                foreach ($k->all('SELECT id FROM seats WHERE edition_id=? AND visible=1 AND x>=? AND x<? AND y>=? AND y<?', [$edition,$mx,$mx + $metadata['ancho'],$my,$my + $metadata['alto']]) as $covered) {
                    Kernel::require(in_array($covered['id'], $ids, true), 'La mesa cubre una silla de otra mesa. Selecciona un espacio libre.', 409);
                }
            }
            foreach ($moving as $point) {
                $x = (int)$point['x'] + $dx;
                $y = (int)$point['y'] + $dy;
                Kernel::require($x >= 1 && $x <= 34 && $y >= 1 && $y <= 54, 'El movimiento sale de los límites del auditorio.');
                if ($seat && $point['visible']) {
                    Kernel::require(!$k->one('SELECT mesa FROM mesas_evento WHERE edicion_id=? AND activo=1 AND columna<=? AND columna+ancho>? AND fila<=? AND fila+alto>?', [$edition,$x,$x,$y,$y]), 'La silla queda dentro de una mesa.', 409);
                }
                $collision = $point['visible'] ? $k->all('SELECT id FROM seats WHERE edition_id=? AND x=? AND y=? AND visible=1', [$edition,$x,$y]) : [];
                foreach ($collision as $other) {
                    Kernel::require(in_array($other['id'], $ids, true), 'El espacio está ocupado por otra silla.', 409);
                }
            }
            foreach ($moving as $point) {
                $k->run('UPDATE seats SET x=x+?,y=y+? WHERE id=?', [$dx,$dy,$point['id']]);
            }
            if (!$seat) {
                $k->run('INSERT INTO posiciones_mesa(edicion_id,mesa,desplazamiento_x,desplazamiento_y) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE desplazamiento_x=desplazamiento_x+?,desplazamiento_y=desplazamiento_y+?', [$edition,$table,$dx,$dy,$dx,$dy]);
                $k->run('UPDATE mesas_evento SET fila=fila+?,columna=columna+? WHERE edicion_id=? AND mesa=?', [$dy,$dx,$edition,$table]);
            }
            $k->audit((int)$u['id'], 'seats.move', 'edition:'.$edition, ['table' => $table,'seat' => $seat,'dx' => $dx,'dy' => $dy]);
        });
    }
    public static function create(Kernel $k, array $u, int $edition, array $d): void
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador crea planos.', 403);
        Auth::demand($u, 'seats');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        $k->tx(function () use ($k, $u, $edition, $d) {
            $k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$edition]);
            $seats = $k->all('SELECT * FROM seats WHERE edition_id=?', [$edition]);
            $legacy = $seats && count(array_filter($seats, static fn ($s) => $s['table_label'] !== 'Legado')) === 0;
            if (!$legacy && $seats) {
                Kernel::require(!$k->one('SELECT seat_id FROM seat_assignments WHERE edition_id=? LIMIT 1', [$edition]), 'La distribución tiene reservas; conserva el plano o crea una nueva edición.');
                $k->run('DELETE FROM seats WHERE edition_id=?', [$edition]);
                $seats = [];
            }
            $existing = array_column($seats, null, 'label');
            $k->run('DELETE FROM mesas_evento WHERE edicion_id=?', [$edition]);
            $plan = self::reference();
            $k->run('DELETE FROM posiciones_mesa WHERE edicion_id=?', [$edition]);
            $ministers = max(0, (int)($d['ministro_seats'] ?? 300));
            $deacons = max(0, (int)($d['diacono_seats'] ?? 60));
            $workers = max(0, (int)($d['obrero_seats'] ?? 40));
            Kernel::require($ministers + $deacons + $workers <= 430, 'El plano original admite 430 asientos.');
            $ordered = $plan['seats'];
            uasort($ordered, static fn ($a, $b) => [$a['row'],$a['column']] <=> [$b['row'],$b['column']]);
            $index = 0;
            foreach ($ordered as $number => $position) {
                $grade = $index < $ministers ? 'ministro' : ($index < $ministers + $deacons ? 'diacono' : ($index < $ministers + $deacons + $workers ? 'obrero' : null));
                $index++;
                if (isset($existing[(string)$number])) {
                    $k->run('UPDATE seats SET table_label=?,x=?,y=?,grado_permitido=? WHERE id=?', [(string)$position['table'],$position['column'],$position['row'],$grade,$existing[(string)$number]['id']]);
                } else {
                    $k->run('INSERT INTO seats(edition_id,table_label,label,x,y,grado_permitido) VALUES(?,?,?,?,?,?)', [$edition,(string)$position['table'],(string)$number,$position['column'],$position['row'],$grade]);
                }
            }
            $k->audit((int)$u['id'], 'seats.reference', 'edition:'.$edition, ['seats' => 430,'tables' => 31]);
            Layout::tables($k, $edition);
            Layout::apply($k, $edition, Layout::ranges((new Events($k))->edition($edition)['settings']));
        });
    }
}
