<?php

declare(strict_types=1);

namespace Concilio;

final class EventReaders
{
    public const MODES = ['attendance'=>'Asistencia de conciliares','conciliar'=>'Comidas de conciliares','staff'=>'Comidas de Staff Concilio'];
    public const MEALS = ['breakfast'=>'Desayuno','lunch'=>'Comida','dinner'=>'Cena'];
    public const DEFAULTS = [
        'attendance'=>['08:45','13:00'],
        'conciliar_breakfast'=>['07:00','08:30'], 'conciliar_lunch'=>['14:00','15:30'], 'conciliar_dinner'=>['18:30','20:00'],
        'staff_breakfast'=>['07:00','10:00'], 'staff_lunch'=>['13:00','16:00'], 'staff_dinner'=>['18:00','21:00'],
    ];

    public static function allowed(array $user, string $mode): bool
    {
        if (!isset(self::MODES[$mode]) || !Auth::can($user, 'scan')) return false;
        $caps = json_decode($user['capabilities'] ?? '[]', true) ?: [];
        return $user['role'] === 'superadmin'
            || !array_intersect($caps, ['scan_attendance','scan_staff','scan_conciliar'])
            || in_array('scan_'.$mode, $caps, true);
    }

    public static function settings(array $input): array
    {
        $windows = [];
        foreach (self::DEFAULTS as $key => $_) {
            $start = (string)($input['reader_'.$key.'_start'] ?? '');
            $end = (string)($input['reader_'.$key.'_end'] ?? '');
            Kernel::require(preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $start)
                && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $end) && $start < $end, 'Cada lector necesita un horario válido dentro del mismo día.');
            $windows[$key] = [$start,$end];
        }
        foreach (['conciliar','staff'] as $audience) {
            Kernel::require($windows[$audience.'_breakfast'][1] <= $windows[$audience.'_lunch'][0]
                && $windows[$audience.'_lunch'][1] <= $windows[$audience.'_dinner'][0], 'Los horarios de los alimentos del mismo grupo deben estar en orden y sin traslapes.');
        }
        return $windows;
    }

    public static function resolve(Kernel $k, array $user, array $event, string $mode, \DateTimeImmutable $now): ?int
    {
        Kernel::require(self::allowed($user,$mode), 'Tu cuenta no tiene acceso a este lector.', 403);
        $windows = $event['settings']['reader_windows'] ?? self::DEFAULTS;
        $clock = $now->format('H:i');
        $date = $now->format('Y-m-d');
        if ($mode === 'attendance') {
            [$start,$end] = $windows['attendance'];
            Kernel::require($clock >= $start && $clock < $end, 'La asistencia está disponible de '.$start.' a '.$end.'.');
            return null;
        }
        $next = null;
        foreach (self::MEALS as $key => $label) {
            [$start,$end] = $windows[$mode.'_'.$key];
            if ($clock >= $start && $clock < $end) {
                $utc = static fn(string $time) => (new \DateTimeImmutable($date.' '.$time,$now->getTimezone()))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                $from = $utc($start);
                $to = $utc($end);
                $edition = (int)$event['id'];
                $existing = $k->one('SELECT id FROM meal_services WHERE edition_id=? AND audience=? AND title=? AND starts_at>=? AND starts_at<? ORDER BY id LIMIT 1',
                    [$edition,$mode,$label,$utc('00:00'),$now->modify('tomorrow')->setTime(0,0)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
                if ($existing) return (int)$existing['id'];
                $k->run('INSERT INTO meal_services(edition_id,title,audience,starts_at,ends_at) VALUES(?,?,?,?,?)', [$edition,$label,$mode,$from,$to]);
                return $k->id();
            }
            if ($clock < $start && $next === null) $next = $label.' inicia a las '.$start.'.';
        }
        throw new Problem($next === null ? 'El horario de Cena ha terminado.' : 'Fuera del horario de alimentos. '.$next);
    }
}
