<?php

declare(strict_types=1);

namespace Concilio;

final class Reports
{
    public const TYPES = ['registrations' => 'Conciliares inscritos','approved' => 'Inscripciones aprobadas','in_progress' => 'Inscripciones en proceso','pending' => 'Inscripciones pendientes','attendance' => 'Asistencia diaria','meals_conciliar' => 'Comidas de conciliares','meals_staff' => 'Comidas de staff','payments' => 'Pagos y abonos','payment_ledger' => 'Detalle de todos los pagos','staff' => 'Personal de apoyo','districts' => 'Inscritos por distrito','grades' => 'Inscritos por grado'];
    public function __construct(private Kernel $k)
    {
    }
    public function data(array $u, int $edition, array $filters): array
    {
        Auth::demand($u, 'registrations');
        $event = (new Events($this->k))->edition($edition);
        $type = (string)($filters['report'] ?? 'registrations');
        Kernel::require(isset(self::TYPES[$type]), 'Reporte no válido.');
        [$scope,$params] = Auth::scope($u, 'r');
        $params = array_merge([$edition], $params);
        $where = 'r.edition_id=?'.$scope;
        $date = (string)($filters['date'] ?? $event['starts_on']);
        $range = ($filters['period'] ?? 'day') === 'range';
        $from = $range ? (string)($filters['date_from'] ?? '') : $date;
        $to = $range ? (string)($filters['date_to'] ?? '') : $date;
        if ($range) {
            $date = $from;
        }
        foreach ([$from,$to] as $day) {
            Kernel::require(preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && date('Y-m-d', strtotime($day)) === $day, 'Período inválido.');
        }
        Kernel::require($from <= $to, 'La fecha inicial debe ser anterior o igual a la final.');
        $periodStart = Kernel::localDateTime($from.'T00:00')->setTimezone(new \DateTimeZone('UTC'));
        $periodEnd = Kernel::localDateTime($to.'T00:00')->modify('+1 day')->setTimezone(new \DateTimeZone('UTC'));
        Kernel::require(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && date('Y-m-d', strtotime($date)) === $date, 'Fecha no válida.');
        $base = ' FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id';
        $display = "COALESCE(m.com,p.clave_personal,'INVITADO') com,CONCAT_WS(' ',p.last_name,p.first_name) full_name,r.grade,r.district,p.country_name,CASE WHEN r.status='cancelled' THEN 'cancelled' WHEN (SELECT COUNT(*) FROM registration_reviews v WHERE v.registration_id=r.id AND v.approved=1)=1 THEN 'in_progress' ELSE r.status END status,r.participant_type";
        $heads = [];
        $rows = [];
        $status = static fn ($s) => ['approved' => 'APROBADO','in_progress' => 'EN PROCESO','pending' => 'PENDIENTE','cancelled' => 'CANCELADO','confirmed' => 'CONFIRMADO','rejected' => 'RECHAZADO'][$s] ?? $s;
        if ($type === 'payment_ledger') {
            Kernel::require(Auth::can($u, 'payments') || Auth::can($u, 'secretariat') || Auth::can($u, 'treasury'), 'No tienes permiso para reportes financieros.', 403);
            $heads = ['COM / clave','Nombre','Referencia','Importe MXN','Estado','Fecha de pago'];
            $timeFilter = ' AND pay.fecha_eliminacion IS NULL'.($range ? ' AND pay.created_at>=? AND pay.created_at<?' : '');
            foreach ($this->k->all('SELECT '.$display.',pay.reference,pay.amount_cents,pay.status payment_status,pay.created_at paid_at'.$base.' JOIN payments pay ON pay.registration_id=r.id WHERE '.$where.$timeFilter.' ORDER BY full_name,pay.id', $range ? array_merge($params, [$periodStart->format('Y-m-d H:i:s'),$periodEnd->format('Y-m-d H:i:s')]) : $params) as $r) {
                $rows[] = [$r['com'],$r['full_name'],$r['reference'],'$'.number_format($r['amount_cents'] / 100, 2),$status($r['payment_status']),Refinements::local($r['paid_at']).' CDMX'];
            }
        } elseif ($type === 'attendance') {
            $heads = ['COM / clave','Nombre','Grado','Distrito / país','Hora de ingreso'];
            if ($range) {
                array_unshift($heads, 'Fecha');
            }
            $data = $this->k->all('SELECT '.$display.',a.created_at access_at,a.attended_on attendance_day'.$base.' JOIN attendance a ON a.registration_id=r.id WHERE '.$where.' AND a.attended_on BETWEEN ? AND ? ORDER BY a.attended_on,a.created_at', array_merge($params, [$from,$to]));
            foreach ($data as $r) {
                $rows[] = [$r['com'],$r['full_name'],$r['participant_type'] === 'staff' ? 'Personal' : $r['grade'],$r['district'] ?? $r['country_name'],$this->local($r['access_at'])];
                if ($range) {
                    array_unshift($rows[array_key_last($rows)], $r['attendance_day']);
                }
            }
        } elseif (str_starts_with($type, 'meals_')) {
            $heads = ['COM / clave','Nombre','Servicio','Destinatario','Hora de entrega'];
            $audience = $type === 'meals_staff' ? 'staff' : 'conciliar';
            $begin = $periodStart;
            $end = $periodEnd;
            if ($range) {
                array_unshift($heads, 'Fecha');
            }
            $data = $this->k->all('SELECT '.$display.',s.title service,c.created_at access_at'.$base.' JOIN meal_claims c ON c.registration_id=r.id JOIN meal_services s ON s.id=c.service_id WHERE '.$where.' AND s.audience=? AND c.created_at>=? AND c.created_at<? ORDER BY full_name', array_merge($params, [$audience,$begin->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')]));
            foreach ($data as $r) {
                $rows[] = [$r['com'],$r['full_name'],$r['service'],$audience === 'staff' ? 'Personal' : 'Conciliares',$this->local($r['access_at'])];
                if ($range) {
                    array_unshift($rows[array_key_last($rows)], (new \DateTimeImmutable($r['access_at'], new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($this->k->config['timezone']))->format('Y-m-d'));
                }
            }
        } elseif ($type === 'districts' || $type === 'grades') {
            $column = $type === 'districts' ? 'r.district' : 'r.grade';
            $heads = [$type === 'districts' ? 'Distrito' : 'Grado','Inscritos'];
            $timeFilter = $range ? ' AND r.created_at>=? AND r.created_at<?' : '';
            foreach ($this->k->all('SELECT '.$column.' category,COUNT(*) total'.$base.' WHERE '.$where.$timeFilter." AND r.participant_type='conciliar' AND r.status<>'cancelled' GROUP BY ".$column.' ORDER BY '.$column, $range ? array_merge($params, [$periodStart->format('Y-m-d H:i:s'),$periodEnd->format('Y-m-d H:i:s')]) : $params) as $r) {
                $rows[] = [($r['category'] ?? 'Invitados'),$r['total']];
            }
        } else {
            $financial = $type === 'payments';
            if ($financial) {
                Kernel::require(Auth::can($u, 'payments') || Auth::can($u, 'secretariat') || Auth::can($u, 'treasury'), 'No tienes permiso para reportes financieros.', 403);
            }
            $heads = ['COM / clave','Nombre','Grado','Distrito / país','Asiento'];
            if ($financial) {
                $heads = array_merge($heads, ['Pago 1','Pago 2','Pago 3','Total']);
            }
            $heads = array_merge($heads, ['Estado','Fecha registro']);
            $sql = 'SELECT '.$display.',r.id,r.created_at,s.table_label,s.label,COALESCE(v.n,0) reviews'.$base.' LEFT JOIN seat_assignments sa ON sa.registration_id=r.id LEFT JOIN seats s ON s.id=sa.seat_id LEFT JOIN (SELECT registration_id,COUNT(*) n FROM registration_reviews WHERE approved=1 GROUP BY registration_id) v ON v.registration_id=r.id WHERE '.$where;
            $sql .= $type === 'staff' ? " AND r.participant_type='staff'" : " AND r.participant_type='conciliar'";
            if ($range) {
                $sql .= ' AND r.created_at>=? AND r.created_at<?';
                array_push($params, $periodStart->format('Y-m-d H:i:s'), $periodEnd->format('Y-m-d H:i:s'));
            }
            if (in_array($type, ['approved','in_progress','pending'], true)) {
                $sql .= ' AND COALESCE(v.n,0)='.(int)['approved' => 2,'in_progress' => 1,'pending' => 0][$type]." AND r.status<>'cancelled'";
            }
            foreach ($this->k->all($sql.' ORDER BY full_name', $params) as $r) {
                $row = [$r['com'],$r['full_name'],$r['grade'],$r['district'] ?? $r['country_name'],$r['table_label'] ? 'Mesa '.$r['table_label'].' / '.$r['label'] : '—'];
                if ($financial) {
                    $payments = $this->k->all("SELECT amount_cents FROM payments WHERE registration_id=? AND status='confirmed' AND fecha_eliminacion IS NULL ORDER BY id", [$r['id']]);
                    for ($i = 0;$i < 3;$i++) {
                        $row[] = '$'.number_format(($payments[$i]['amount_cents'] ?? 0) / 100, 2);
                    }$row[] = '$'.number_format(array_sum(array_column($payments, 'amount_cents')) / 100, 2);
                }
                $rows[] = array_merge($row, [$status($r['status']),substr($r['created_at'], 0, 10)]);
            }
        }
        $sort = max(0, min(count($heads) - 1, (int)($filters['sort'] ?? 1)));
        $descending = ($filters['direction'] ?? 'asc') === 'desc';
        usort($rows, static fn ($a, $b) => strnatcasecmp((string)$a[$sort], (string)$b[$sort]) * ($descending ? -1 : 1));
        return ['title' => $range && $type === 'attendance' ? 'Asistencia por período' : self::TYPES[$type],'event' => $event,'heads' => $heads,'rows' => $rows,'date' => $range ? ($from.' al '.$to) : (in_array($type, ['attendance','meals_conciliar','meals_staff'], true) ? $date : null)];
    }
    private function local(string $date): string
    {
        return (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($this->k->config['timezone']))->format('H:i:s');
    }
}
