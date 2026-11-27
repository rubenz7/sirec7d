<?php

declare(strict_types=1);

namespace Concilio;

final class AccountProfile
{
    public function __construct(private Kernel $k)
    {
    }
    public function data(array $u): array
    {
        $p = $u['person_id'] ? $this->k->one('SELECT p.*,m.id member_key FROM persons p LEFT JOIN members m ON m.person_id=p.id WHERE p.id=?', [$u['person_id']]) : null;
        $address = '';
        if (!empty($p['member_key'])) {
            $s = $this->k->db->prepare('SELECT direccion_actual,colonia,ciudad,estado,codigo_postal FROM fichas_miembro WHERE miembro_id=?');
            $s->execute([$p['member_key']]);
            $a = $s->fetch();
            if ($a) {
                $address = implode(', ', array_filter(array_values($a)));
            }
        }
        return ['nombre' => $u['nombre_completo'] ?? ($p ? trim($p['first_name'].' '.$p['last_name']) : $u['username']),'direccion' => $u['direccion'] ?? $address,'telefono' => $u['role'] === 'user' && $p ? $p['phone'] : ($u['phone'] ?? $p['phone'] ?? ''),'correo' => $u['role'] === 'user' && $p ? $p['email'] : ($u['email'] ?? $p['email'] ?? ''),'cargo' => $u['cargo'] ?? ($u['role'] === 'superadmin' ? 'Superadministrador' : ucfirst(str_replace('_', ' ', Auth::profile($u))))];
    }
    public function save(array $u, array $d): void
    {
        $email = trim((string)($d['profile_email'] ?? ''));
        $phone = mb_substr(trim((string)($d['profile_phone'] ?? '')), 0, 40);
        Kernel::require($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) !== false, 'Correo electrónico inválido.');
        Kernel::require(mb_strlen($email) <= 190, 'El correo electrónico es demasiado largo.');
        $this->k->tx(function () use ($u, $d, $email, $phone) {
            $this->k->run('UPDATE accounts SET correo=?,telefono=? WHERE id=?', [$email,$phone,$u['id']]);
            if ($u['role'] === 'user' && !empty($u['person_id'])) {
                $this->k->run('UPDATE persons SET email=?,phone=? WHERE id=?', [$email,$phone,$u['person_id']]);
                $this->k->run('UPDATE persons SET correo_provisional=? WHERE id=?', [(int)PlaceholderEmail::matches($email),$u['person_id']]);
            }
            if ($u['role'] === 'superadmin') {
                $this->k->run('UPDATE accounts SET nombre_completo=?,direccion=?,cargo=? WHERE id=?', [mb_substr(trim((string)($d['profile_name'] ?? '')), 0, 240),mb_substr(trim((string)($d['profile_address'] ?? '')), 0, 400),mb_substr(trim((string)($d['profile_position'] ?? '')), 0, 150),$u['id']]);
            }$this->k->audit((int)$u['id'], 'account.profile', 'account:'.$u['id'], ['email' => $email,'phone' => $phone]);
        });
    }
}
