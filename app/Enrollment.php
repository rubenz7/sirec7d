<?php

declare(strict_types=1);

namespace Concilio;

final class Enrollment
{
    public function __construct(private Kernel $k)
    {
    }
    public function submit(array $u, int $edition, array $d): int
    {
        $member = (new Revisions($this->k))->memberCard($u, (int)($d['member_id'] ?? 0));
        if ($u['role'] !== 'user') {
            Auth::demand($u, 'registrations');
        }
        $key = Kernel::text($d, 'request_key', 80);
        $email = trim((string)($d['contact_email'] ?? $member['email'] ?? ''));
        $phone = trim((string)($d['contact_phone'] ?? $member['phone'] ?? ''));
        Kernel::require($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) !== false, 'Correo electrónico inválido.');
        Kernel::require(mb_strlen($email) <= 190 && mb_strlen($phone) <= 40, 'Correo o teléfono demasiado largo.');
        $courtesy = !empty($d['courtesy']);
        if ($courtesy) {
            Kernel::require($u['role'] === 'superadmin' || in_array(Auth::profile($u), ['administrador','secretaria','tesoreria'], true), 'No puedes conceder cortesías.', 403);
        }
        $method = (string)($d['payment_method'] ?? 'deposito');
        Kernel::require(in_array($method, ['deposito','efectivo'], true), 'Forma de pago inválida.');
        $fingerprint = ['edition' => $edition,'member' => $member['id'],'courtesy' => $courtesy,'method' => $method,'amount' => (string)($d['amount'] ?? 0),'reference' => trim((string)($d['reference'] ?? ''))];
        $fingerprint['contact_email'] = $email;
        $fingerprint['contact_phone'] = $phone;
        foreach ($d as $field => $file) {
            if (is_array($file) && isset($file['tmp_name'])) {
                Kernel::require(is_uploaded_file($file['tmp_name']), 'Archivo inválido.');
                $fingerprint[$field] = hash_file('sha256', $file['tmp_name']);
            }
        }
        $hash = hash('sha256', Kernel::json($fingerprint));
        return $this->k->tx(function () use ($u, $edition, $d, $member, $key, $courtesy, $method, $hash, $email, $phone) {
            $row = $this->k->one('SELECT * FROM editions WHERE id=? FOR UPDATE', [$edition]);
            Kernel::require($row !== null && $row['estado_evento'] !== 'cancelado', 'Edición no disponible.');
            $prior = $this->k->one('SELECT cuenta_id AS owner_account,inscripcion_id AS enrolled_id,huella FROM solicitudes_inscripcion WHERE clave=?', [$key]);
            if ($prior) {
                Kernel::require((int)$prior['owner_account'] === (int)$u['id'] && hash_equals($prior['huella'], $hash), 'La solicitud corresponde a otro registro o a datos distintos.', 409);
                return(int)$prior['enrolled_id'];
            }
            Kernel::require(!$this->k->one('SELECT id FROM registrations WHERE edition_id=? AND person_id=?', [$edition,$member['person_id']]), 'Esta persona ya está inscrita.', 409);
            $settings = json_decode($row['settings'], true);
            $cost = $courtesy ? (int)($settings['courtesy_cost_cents'] ?? 0) : (int)$row['cost_cents'];
            Kernel::require((bool)preg_match('/^\d+$/', (string)($d['amount'] ?? '0')), 'Escribe el importe en pesos enteros.');
            if ($cost > 0) {
                Kernel::require((int)($d['amount'] ?? 0) > 0, 'Para inscribir, registra el primer pago.');
                if ($method === 'deposito') {
                    Kernel::require(!empty($d['receipt']) && trim((string)($d['reference'] ?? '')) !== '', 'Adjunta el comprobante y la referencia del primer pago.');
                }
            } else {
                Kernel::require((int)($d['amount'] ?? 0) === 0, 'Esta inscripción está exenta de pago.');
            }
            $registry = new Registry($this->k);
            $this->k->run('UPDATE persons SET email=?,phone=? WHERE id=?', [$email,$phone,$member['person_id']]);
            $this->k->run('UPDATE persons SET correo_provisional=? WHERE id=?', [(int)PlaceholderEmail::matches($email),$member['person_id']]);
            $this->k->audit((int)$u['id'], 'member.contact_updated', 'member:'.$member['id'], ['during_enrollment' => true]);
            $id = $registry->registration($u, $edition, (int)$member['id'], $courtesy);
            $this->k->run('UPDATE registrations SET consecutivo_miembro=? WHERE id=?', [$member['consecutivo'],$id]);
            if (!empty($d['photo'])) {
                $registry->photo($u, $id, $d['photo']);
            }
            if ($cost > 0) {
                $pay = $d;
                $pay['request_key'] = $key;
                $pay['payment_method'] = $method;
                (new Ledger($this->k))->pay($u, $id, $pay, true);
            }
            foreach (DocumentRules::definitions($settings) as $definition) {
                $kind = $definition['id'];
                $file = $d['doc_'.$kind] ?? $d[$kind] ?? null;
                if ($file) {
                    $registry->document($u, $id, ['kind' => $kind,'document' => $file]);
                }
            }
            $this->k->run('INSERT INTO solicitudes_inscripcion(clave,cuenta_id,edicion_id,miembro_id,inscripcion_id,huella) VALUES(?,?,?,?,?,?)', [$key,$u['id'],$edition,$member['id'],$id,$hash]);
            return$id;
        });
    }
}
