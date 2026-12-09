<?php

declare(strict_types=1);

namespace Concilio;

final class Layout
{
    public const GRADES = ['ministro' => 'Ministros','diacono' => 'Diáconos','obrero' => 'Obreros'];
    public static function defaults(): array
    {
        return ['ministro' => ['from' => 1,'to' => 300,'color' => '#164B88'],'diacono' => ['from' => 301,'to' => 360,'color' => '#C09329'],'obrero' => ['from' => 361,'to' => 400,'color' => '#20886A']];
    }
    public static function ranges(array $settings): array
    {
        return $settings['seat_ranges'] ?? self::defaults();
    }
    public static function apply(Kernel $k, int $edition, array $ranges): void
    {
        foreach ($k->all('SELECT id,label FROM seats WHERE edition_id=?', [$edition]) as $s) {
            $grade = null;
            $number = ctype_digit((string)$s['label']) ? (int)$s['label'] : 0;
            foreach ($ranges as $g => $r) {
                if ($number > 0 && $number >= $r['from'] && $number <= $r['to']) {
                    $grade = $g;
                }
            }
            $k->run('UPDATE seats SET grado_permitido=?,bloqueo_fuera_rango=? WHERE id=?', [$grade,(int)($grade === null),$s['id']]);
        }
    }
    public static function tables(Kernel $k, int $edition): array
    {
        $tables = $k->all('SELECT mesa AS table_number,fila,columna,ancho,alto,forma,activo AS is_active FROM mesas_evento WHERE edicion_id=? ORDER BY CAST(mesa AS UNSIGNED)', [$edition]);
        if ($tables) {
            return $tables;
        }
        $reference = SeatPlan::reference();
        foreach ($k->all('SELECT DISTINCT table_label FROM seats WHERE edition_id=?', [$edition]) as $row) {
            $label = $row['table_label'];
            $point = $reference['tables'][(int)$label] ?? ['row' => 45,'column' => 2,'column_end' => 8];
            $delta = $k->one('SELECT desplazamiento_x,desplazamiento_y FROM posiciones_mesa WHERE edicion_id=? AND mesa=?', [$edition,$label]);
            $k->run('INSERT IGNORE INTO mesas_evento(edicion_id,mesa,fila,columna,ancho) VALUES(?,?,?,?,?)', [$edition,$label,$point['row'] + (int)($delta['desplazamiento_y'] ?? 0),$point['column'] + (int)($delta['desplazamiento_x'] ?? 0),$point['column_end'] - $point['column']]);
        }
        return $k->all('SELECT mesa AS table_number,fila,columna,ancho,alto,forma,activo AS is_active FROM mesas_evento WHERE edicion_id=? ORDER BY CAST(mesa AS UNSIGNED)', [$edition]);
    }
    public static function change(Kernel $k, array $u, int $edition, array $d): void
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador modifica la distribución.', 403);
        $k->tx(function () use ($k, $u, $edition, $d) {
            $k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$edition]);
            self::tables($k, $edition);
            $kind = $d['operation'] ?? '';
            $table = (string)(int)($d['table'] ?? 0);
            $seat = (int)($d['seat_id'] ?? 0);
            if ($kind === 'add_table') {
                $number = (int)($d['table'] ?? 0);
                $x = (int)($d['column'] ?? 2);
                $y = (int)($d['row'] ?? 45);
                $width = (int)($d['width'] ?? 6);
                $shape = ($d['shape'] ?? 'rectangular') === 'cuadrada' ? 'cuadrada' : 'rectangular';
                $height = $shape === 'cuadrada' ? $width : (int)($d['height'] ?? 1);
                Kernel::require($number > 0 && $x >= 1 && $y >= 1 && $height >= 1 && $y + $height <= 55 && $width >= 1 && $x + $width <= 35, 'Mesa fuera del plano.');
                Kernel::require(!$k->one('SELECT mesa FROM mesas_evento WHERE edicion_id=? AND mesa=?', [$edition,$table]), 'Ese número de mesa ya existe.');
                Kernel::require(!$k->one('SELECT mesa FROM mesas_evento WHERE edicion_id=? AND activo=1 AND columna<? AND columna+ancho>? AND fila<? AND fila+alto>?', [$edition,$x + $width,$x,$y + $height,$y]), 'El área de la mesa coincide con otra mesa.', 409);
                Kernel::require(!$k->one('SELECT id FROM seats WHERE edition_id=? AND visible=1 AND x>=? AND x<? AND y>=? AND y<?', [$edition,$x,$x + $width,$y,$y + $height]), 'El área de la mesa contiene sillas. Mueve esas sillas primero.', 409);
                $k->run('INSERT INTO mesas_evento(edicion_id,mesa,fila,columna,ancho,alto,forma) VALUES(?,?,?,?,?,?,?)', [$edition,$table,$y,$x,$width,$height,$shape]);
                if (!empty($d['with_chairs'])) {
                    $points = [[$x-1,$y+intdiv($height-1,2)],[$x+$width,$y+intdiv($height-1,2)]];
                    for ($column=$x;$column<$x+$width;$column++) {
                        $points[] = [$column,$y-1];
                        $points[] = [$column,$y+$height];
                    }
                    $number = (int)$k->one('SELECT COALESCE(MAX(CAST(label AS UNSIGNED)),0) n FROM seats WHERE edition_id=?',[$edition])['n'];
                    foreach ($points as [$column,$row]) {
                        Kernel::require($column>=1 && $column<=34 && $row>=1 && $row<=54,'La mesa necesita espacio alrededor para las sillas.');
                        Kernel::require(!$k->one('SELECT id FROM seats WHERE edition_id=? AND visible=1 AND x=? AND y=?',[$edition,$column,$row])
                            && !$k->one('SELECT mesa FROM mesas_evento WHERE edicion_id=? AND activo=1 AND columna<=? AND columna+ancho>? AND fila<=? AND fila+alto>?',[$edition,$column,$column,$row,$row]),
                            'Una de las sillas caería en una casilla ocupada.',409);
                        $k->run('INSERT INTO seats(edition_id,table_label,label,x,y) VALUES(?,?,?,?,?)',[$edition,$table,(string)++$number,$column,$row]);
                    }
                    self::apply($k,$edition,self::ranges((new Events($k))->edition($edition)['settings']));
                }
            } elseif ($kind === 'resize_table') {
                $position = $k->one('SELECT fila,columna FROM mesas_evento WHERE edicion_id=? AND mesa=? AND activo=1',[$edition,$table]);
                Kernel::require($position !== null,'Mesa no encontrada.',404);
                $width = (int)($d['width']??0);
                $height = (int)($d['height']??0);
                $x = (int)$position['columna'];
                $y = (int)$position['fila'];
                Kernel::require($width>=1 && $height>=1 && $x+$width<=35 && $y+$height<=55,'Mesa fuera del plano.');
                Kernel::require(!$k->one('SELECT mesa FROM mesas_evento WHERE edicion_id=? AND activo=1 AND mesa<>? AND columna<? AND columna+ancho>? AND fila<? AND fila+alto>?',[$edition,$table,$x+$width,$x,$y+$height,$y])
                    && !$k->one('SELECT id FROM seats WHERE edition_id=? AND visible=1 AND x>=? AND x<? AND y>=? AND y<?',[$edition,$x,$x+$width,$y,$y+$height]),
                    'La mesa cubriría otro elemento. Mueve las sillas o mesas que estén en el área.',409);
                $k->run('UPDATE mesas_evento SET ancho=?,alto=?,forma=? WHERE edicion_id=? AND mesa=?',[$width,$height,$width===$height?'cuadrada':'rectangular',$edition,$table]);
            } elseif ($kind === 'add_seat') {
                $label = (int)($d['label'] ?? 0);
                $x = (int)($d['column'] ?? 1);
                $y = (int)($d['row'] ?? 45);
                Kernel::require($label > 0 && $x >= 1 && $x <= 34 && $y >= 1 && $y <= 54, 'Número o posición de silla inválidos.');
                Kernel::require($k->one('SELECT mesa FROM mesas_evento WHERE edicion_id=? AND mesa=? AND activo=1', [$edition,$table]) !== null, 'Selecciona una mesa activa.');
                Kernel::require(!$k->one('SELECT mesa FROM mesas_evento WHERE edicion_id=? AND activo=1 AND columna<=? AND columna+ancho>? AND fila<=? AND fila+alto>?', [$edition,$x,$x,$y,$y]), 'La silla queda dentro de una mesa. Selecciona otra casilla.', 409);
                Kernel::require(!$k->one('SELECT id FROM seats WHERE edition_id=? AND (label=? OR (x=? AND y=? AND visible=1))', [$edition,(string)$label,$x,$y]), 'El número o posición de silla ya existe.', 409);
                $k->run('INSERT INTO seats(edition_id,table_label,label,x,y) VALUES(?,?,?,?,?)', [$edition,$table,(string)$label,$x,$y]);
                self::apply($k, $edition, self::ranges((new Events($k))->edition($edition)['settings']));
            } elseif (in_array($kind, ['remove_seat','restore_seat'], true)) {
                $point = $k->one('SELECT * FROM seats WHERE id=? AND edition_id=? FOR UPDATE', [$seat,$edition]);
                Kernel::require($point !== null, 'Silla ajena.', 403);
                Kernel::require(!$k->one('SELECT seat_id FROM seat_assignments WHERE seat_id=?', [$seat]), 'Reasigna la reserva antes de retirar esta silla.', 409);
                if ($kind === 'restore_seat') {
                    Kernel::require($k->one('SELECT mesa FROM mesas_evento WHERE edicion_id=? AND mesa=? AND activo=1', [$edition,$point['table_label']]) !== null, 'Restaura primero la mesa.');
                    Kernel::require(!$k->one('SELECT id FROM seats WHERE edition_id=? AND x=? AND y=? AND visible=1 AND id<>?', [$edition,$point['x'],$point['y'],$seat]), 'La posición está ocupada.', 409);
                }
                $k->run('UPDATE seats SET visible=? WHERE id=?', [(int)($kind === 'restore_seat'),$seat]);
            } elseif (in_array($kind, ['remove_table','restore_table'], true)) {
                $metadata = $k->one('SELECT * FROM mesas_evento WHERE edicion_id=? AND mesa=?', [$edition,$table]);
                Kernel::require($metadata !== null, 'Mesa no encontrada.', 404);
                if ($kind === 'restore_table') {
                    Kernel::require(!$k->one('SELECT mesa FROM mesas_evento WHERE edicion_id=? AND activo=1 AND mesa<>? AND columna<? AND columna+ancho>? AND fila<? AND fila+alto>?', [$edition,$table,$metadata['columna'] + $metadata['ancho'],$metadata['columna'],$metadata['fila'] + $metadata['alto'],$metadata['fila']]), 'La posición de la mesa está ocupada. Mueve la otra mesa antes de restaurarla.', 409);
                }
                Kernel::require(!$k->one('SELECT a.seat_id FROM seat_assignments a JOIN seats s ON s.id=a.seat_id WHERE s.edition_id=? AND s.table_label=?', [$edition,$table]), 'Reasigna las reservas antes de retirar esta mesa.', 409);
                $k->run('UPDATE mesas_evento SET activo=? WHERE edicion_id=? AND mesa=?', [(int)($kind === 'restore_table'),$edition,$table]);
                if ($kind === 'remove_table') {
                    $k->run('UPDATE seats SET visible=0 WHERE edition_id=? AND table_label=?', [$edition,$table]);
                }
            } else {
                throw new Problem('Operación de plano inválida.');
            }
            $k->audit((int)$u['id'], 'layout.'.$kind, 'edition:'.$edition, ['table' => $table,'seat' => $seat]);
        });
    }
}
