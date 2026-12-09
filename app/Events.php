<?php

declare(strict_types=1);

namespace Concilio;

final class Events
{
    public function __construct(private Kernel $k)
    {
    }
    public function edition(int $id): array
    {
        $e = $this->k->one('SELECT * FROM editions WHERE id=?', [$id]);
        Kernel::require($e !== null, 'Edición inexistente.', 404);
        $e['settings'] = json_decode($e['settings'], true);
        return $e;
    }
    /** The current event is determined in the installation timezone, never by client input. */
    public function current(): ?array
    {
        $day = date('Y-m-d');
        return $this->k->one("SELECT id,title,starts_on,ends_on FROM editions WHERE estado_evento<>'cancelado' AND ends_on>=? AND (starts_on<=? OR (registration_enabled=1 AND registration_start<=UTC_TIMESTAMP() AND registration_end>=UTC_TIMESTAMP())) ORDER BY (starts_on<=?) DESC,CASE WHEN starts_on<=? THEN starts_on END DESC,starts_on ASC,id DESC LIMIT 1", [$day,$day,$day,$day]);
    }
    public function requireCurrent(array $u, int $edition): void
    {
        if ($u['role'] === 'user') {
            Kernel::require((int)($this->current()['id'] ?? 0) === $edition && $edition > 0, 'Sólo puedes participar en la edición que está en curso.', 403);
        }
    }
    public function save(array $u, array $d): int
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador puede cambiar ajustes.', 403);
        $id = (int)($d['id'] ?? 0);
        $old = $id ? $this->edition($id) : null;
        $title = Kernel::text($d, 'title');
        $kind = $d['kind'] ?? '';
        Kernel::require(in_array($kind, ['ordinario','extraordinario'], true), 'Tipo de edición inválido.');
        if (!$id && $kind === 'extraordinario' && !empty($d['template_id']) && $this->edition((int)$d['template_id'])['estado_evento'] === 'cancelado') {
            return$this->k->tx(function () use ($u, $d) {
                $d['id'] = (new EditionCopy($this->k))->create($u, (int)$d['template_id'], (string)$d['title']);
                unset($d['template_id']);
                return$this->save($u, $d);
            });
        }
        foreach (['starts_on','ends_on'] as $f) {
            Kernel::require((bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($d[$f] ?? '')) && date('Y-m-d', strtotime($d[$f])) === $d[$f], 'Fecha inválida.');
        }
        $start = Kernel::localDateTime((string)($d['registration_start'] ?? ''));
        $end = Kernel::localDateTime((string)($d['registration_end'] ?? ''));
        Kernel::require($d['ends_on'] >= $d['starts_on'] && $end >= $start, 'Revisa el orden de las fechas.');
        $cost = self::cents((string)($d['cost'] ?? '0'));
        $max = (int)($d['max_payments'] ?? 3);
        Kernel::require($max >= 1 && $max <= 100, 'Cantidad de pagos inválida.');
        $template = !$old && !empty($d['template_id']) ? $this->edition((int)$d['template_id']) : null;
        $s = $old['settings'] ?? $template['settings'] ?? [];
        if (isset($d['document_definitions'])) {
            $s['documents'] = DocumentRules::validate((string)$d['document_definitions']);
        }
        if (isset($d['email_templates'])) {
            $s['email_templates'] = MailEvents::validate((string)$d['email_templates']);
        }
        if (isset($d['badge_layout'])) {
            $s['badge_layout'] = BadgeLayouts::validate((string)$d['badge_layout'], $s);
        }
        if (isset($d['badge_layout_staff'])) {
            $s['badge_layout_staff'] = BadgeLayouts::validate((string)$d['badge_layout_staff'], $s);
        }
        foreach (PrintLayouts::RECEIPTS as $slot => $label) {
            if (isset($d[$slot])) {
                $s[$slot] = BadgeLayouts::validate((string)$d[$slot], $s, PrintLayouts::fields());
            }
        }
        $s['quorum_minimum'] = max(0, min(100000, (int)($d['quorum_minimum'] ?? $s['quorum_minimum'] ?? 0)));
        $s['courtesy_cost_cents'] = isset($d['courtesy_cost']) ? self::cents((string)$d['courtesy_cost']) : (int)($s['courtesy_cost_cents'] ?? 0);
        Kernel::require($s['courtesy_cost_cents'] <= $cost, 'El costo de cortesía no puede superar la inscripción general.');
        $s['election_process_name'] = mb_substr(trim((string)($d['election_process_name'] ?? $s['election_process_name'] ?? ('Elección de Administradores '.substr($d['starts_on'], 0, 4)))), 0, 190);
        Kernel::require($s['election_process_name'] !== '', 'Indica el nombre común del proceso electoral.');
        $s['general_process_name'] = mb_substr(trim((string)($d['general_process_name'] ?? $s['general_process_name'] ?? ('Votación general '.substr($d['starts_on'], 0, 4)))), 0, 190);
        Kernel::require($s['general_process_name'] !== '', 'Indica el nombre común de las votaciones generales.');
        if (!empty($d['background_image'])) {
            $s['background_image'] = Upload::store($d['background_image'], true, 'fondos');
        }
        $s['seat_ranges'] = Layout::ranges($s);
        if (isset($d['range_ministro_from'])) {
            $used = [];
            foreach (Layout::GRADES as $grade => $label) {
                $a = (int)($d['range_'.$grade.'_from'] ?? 0);
                $b = (int)($d['range_'.$grade.'_to'] ?? 0);
                $color = (string)($d['range_'.$grade.'_color'] ?? '');
                Kernel::require($a >= 1 && $b >= $a && $b <= 9999 && preg_match('/^#[A-Fa-f0-9]{6}$/', $color), 'Rango o color inválido para '.$label.'.');
                foreach ($used as [$startRange,$endRange]) {
                    Kernel::require($b < $startRange || $a > $endRange, 'Los rangos de asientos no pueden solaparse.');
                }$used[] = [$a,$b];
                $s['seat_ranges'][$grade] = ['from' => $a,'to' => $b,'color' => $color];
            }
        }
        $s['show_income'] = !empty($d['show_income']);
        $s['participant_print_badge'] = !empty($d['participant_print_badge']);
        $s['participant_attendance_meals'] = !empty($d['participant_attendance_meals']);
        if (isset($d['reader_attendance_start'])) $s['reader_windows'] = EventReaders::settings($d);
        foreach (['presentation_all_style','presentation_single_style'] as $field) {
            $value = (string)($d[$field] ?? $s[$field] ?? '1');
            Kernel::require(in_array($value, ['1','2','3'], true), 'Diseño de presentación inválido.');
            $s[$field] = $value;
        }
        $privacy = trim((string)($d['privacy_url'] ?? ''));
        Kernel::require($privacy === '' || filter_var($privacy, FILTER_VALIDATE_URL) && in_array(parse_url($privacy, PHP_URL_SCHEME), ['http','https'], true), 'El aviso de privacidad necesita un vínculo http o https válido.');
        $s['privacy_url'] = $privacy;
        foreach (['venue','address','contact_phone','contact_email','footer_left','footer_right','courtesy_label','confirmation_message','slogan','smtp_host','smtp_user','smtp_from','smtp_encryption'] as $f) {
            $s[$f] = mb_substr(trim((string)($d[$f] ?? $s[$f] ?? '')), 0, $f === 'confirmation_message' ? 10000 : 500);
        }
        foreach (['primary_color','secondary_color'] as $f) {
            $v = $d[$f] ?? ($s[$f] ?? '#142134');
            Kernel::require((bool)preg_match('/^#[a-fA-F0-9]{6}$/', $v), 'Color inválido.');
            $s[$f] = $v;
        }
        foreach (['logo','institution_logo'] as $f) {
            if (!empty($d[$f])) {
                $s[$f] = Upload::store($d[$f], true, 'identidad/logos');
            }
        }
        if (!empty($d['smtp_password'])) {
            $s['smtp_secret'] = $this->k->seal((string)$d['smtp_password']);
        }
        $s['smtp_port'] = (int)($d['smtp_port'] ?? 587);
        Kernel::require(in_array($s['smtp_encryption'], ['tls','ssl',''], true), 'Cifrado SMTP inválido.');
        $s['allow_null'] = !empty($d['allow_null']);
        $policy = (string)($d['nonvoter_policy'] ?? $s['nonvoter_policy'] ?? 'exclude');
        Kernel::require(in_array($policy, ['exclude','include'], true), 'La regla de abstención por no votar es inválida.');
        $s['nonvoter_policy'] = $policy;
        $s['allow_deacons'] = !empty($d['allow_deacons']);
        $s['allow_workers'] = !empty($d['allow_workers']);
        $s['quorum_deacons'] = !empty($d['quorum_deacons']);
        $s['identity_report'] = !empty($d['identity_report']);
        $s['duration_seconds'] = max(30, min(86400, (int)($d['duration_seconds'] ?? 300)));
        $s['default_max_choices'] = max(1, min(100, (int)($d['default_max_choices'] ?? 1)));
        $defaultThreshold = (string)($d['default_threshold'] ?? $s['default_threshold'] ?? 'absolute');
        Kernel::require(in_array($defaultThreshold, ['absolute','two_thirds','three_quarters','percentage'], true), 'Umbral predeterminado inválido.');
        $defaultPercent = trim((string)($d['default_threshold_percentage'] ?? $s['default_threshold_percentage'] ?? '75'));
        Kernel::require((bool)preg_match('/^(?:[0-9]{1,2}(?:\.[0-9]{1,2})?|100(?:\.0{1,2})?)$/', $defaultPercent) && (float)$defaultPercent > 0, 'El porcentaje predeterminado debe estar entre 0.01 y 100.');
        $s['default_threshold'] = $defaultThreshold;
        $s['default_threshold_percentage'] = $defaultPercent;
        $s['capacities'] = [];
        foreach (['obrero','diacono','ministro'] as $g) {
            $s['capacities'][$g] = max(0, (int)($d['capacity_'.$g] ?? 0));
        }
        return $this->k->tx(function () use ($u, $d, $id, $old, $title, $kind, $start, $end, $cost, $max, $s) {
            $values = [$title,mb_substr((string)($d['slogan'] ?? ''), 0, 255),$kind,$d['starts_on'],$d['ends_on'],$start->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),$end->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),(int)(!empty($d['registration_enabled']) && ($old['estado_evento'] ?? 'programado') !== 'cancelado'),(int)!empty($d['self_registration']),$cost,$max,Kernel::json($s)];
            if ($old) {
                $values[] = $id;
                $this->k->run('UPDATE editions SET title=?,slogan=?,kind=?,starts_on=?,ends_on=?,registration_start=?,registration_end=?,registration_enabled=?,self_registration=?,cost_cents=?,max_payments=?,settings=? WHERE id=?', $values);
            } else {
                $values[] = $u['id'];
                $this->k->run('INSERT INTO editions(title,slogan,kind,starts_on,ends_on,registration_start,registration_end,registration_enabled,self_registration,cost_cents,max_payments,settings,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)', $values);
                $id = $this->k->id();
            }
            $this->k->audit((int)$u['id'], 'edition.save', 'edition:'.$id, ['title' => $title,'kind' => $kind,'quorum_before' => $old['settings']['quorum_minimum'] ?? null,'quorum_after' => $s['quorum_minimum'],'seat_ranges' => $s['seat_ranges'],'election_process_name' => $s['election_process_name']]);
            Layout::apply($this->k, $id, $s['seat_ranges']);
            $this->k->run("UPDATE elections SET title=? WHERE edition_id=? AND status='draft'", [$s['election_process_name'],$id]);
            if ($old && $old['kind'] !== $kind) {
                $this->k->run('INSERT INTO historial_edicion(edicion_id,accion,datos,cuenta_id) VALUES(?,?,?,?)', [$id,'cambio_tipo',Kernel::json(['anterior' => $old['kind'],'nuevo' => $kind]),$u['id']]);
            }
            return $id;
        });
    }
    public function cancel(array $u, int $id, string $reason): void
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador cancela ediciones.', 403);
        $this->k->tx(function () use ($u, $id, $reason) {
            $this->k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$id]);
            Kernel::require(!$this->k->one("SELECT r.id FROM rounds r JOIN elections e ON e.id=r.election_id WHERE e.edition_id=? AND r.status='open'", [$id]), 'Cierra las rondas antes de cancelar la edición.');
            $this->k->run("UPDATE editions SET estado_evento='cancelado',registration_enabled=0 WHERE id=?", [$id]);
            $this->k->run('INSERT INTO historial_edicion(edicion_id,accion,datos,cuenta_id) VALUES(?,?,?,?)', [$id,'cancelacion',Kernel::json(['motivo' => $reason]),$u['id']]);
            $this->k->audit((int)$u['id'], 'edition.cancel', 'edition:'.$id, ['reason' => $reason]);
        });
    }
    public static function registrationNotice(array $edition): ?string
    {
        if (time() < strtotime($edition['registration_start'].' UTC')) return 'El período de registro aún no está abierto.';
        if (time() > strtotime($edition['registration_end'].' UTC')) return 'El período de registro ya terminó.';
        if (empty($edition['registration_enabled'])) return 'El registro está deshabilitado para esta edición.';
        return null;
    }
    public static function cents(string $value): int
    {
        Kernel::require((bool)preg_match('/^\d{1,7}(\.\d{1,2})?$/', $value), 'Importe inválido.');
        return (int)round((float)$value * 100);
    }
    public function meal(array $u, int $edition, array $d): void
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador configura comidas.', 403);
        $e = $this->edition($edition);
        $s = Kernel::localDateTime((string)($d['starts_at'] ?? ''));
        $end = Kernel::localDateTime((string)($d['ends_at'] ?? ''));
        Kernel::require($s < $end && $s->format('Y-m-d') >= $e['starts_on'] && $end->format('Y-m-d') <= $e['ends_on'], 'Horario fuera del evento.');
        Kernel::require(in_array($d['audience'], ['staff','conciliar'], true), 'Público inválido.');
        $this->k->tx(function () use ($u, $edition, $d, $s, $end) {
            $this->k->run('INSERT INTO meal_services(edition_id,title,audience,starts_at,ends_at) VALUES(?,?,?,?,?)', [$edition,Kernel::text($d, 'title', 100),$d['audience'],$s->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),$end->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
            $this->k->audit((int)$u['id'], 'meal.create', 'edition:'.$edition);
        });
    }
}
