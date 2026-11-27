<?php

declare(strict_types=1);

namespace Concilio;

final class AccountAdministration
{
    public function __construct(private Kernel $k)
    {
    }
    public function remove(array $u, int $id): void
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador puede eliminar cuentas.', 403);
        Kernel::require($id !== (int)$u['id'], 'No puedes eliminar tu propia cuenta.');
        $this->k->tx(function () use ($u, $id) {
            $roots = $this->k->all("SELECT id FROM accounts WHERE role='superadmin' AND active=1 AND fecha_eliminacion IS NULL ORDER BY id FOR UPDATE");
            $a = $this->k->one('SELECT * FROM accounts WHERE id=? FOR UPDATE', [$id]);
            Kernel::require($a !== null && $a['role'] !== 'user' && $a['fecha_eliminacion'] === null, 'Cuenta no encontrada.', 404);
            Kernel::require($a['role'] !== 'superadmin' || !$a['active'] || count($roots) > 1, 'Debe conservarse un superadministrador activo.');
            $this->k->run('UPDATE accounts SET active=0,fecha_eliminacion=UTC_TIMESTAMP(),session_version=session_version+1 WHERE id=?', [$id]);
            $this->k->audit((int)$u['id'], 'account.remove', 'account:'.$id, ['username' => $a['username']]);
        });
    }
}
