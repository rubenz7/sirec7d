<?php
declare(strict_types=1);
namespace Concilio;

/** Verificación independiente de dos credenciales, sin cambiar la sesión activa. */
final class DualAuthorization
{
    public function __construct(private Kernel $k) {}
    public function eligibleCount(string $capability): int
    {
        $accounts = $this->k->all("SELECT a.* FROM accounts a WHERE a.active=1 AND a.fecha_eliminacion IS NULL AND a.role IN ('admin','superadmin') AND a.district IS NULL AND a.must_reset=0");
        return count(array_filter($accounts, static fn ($a) => Auth::can($a, $capability)));
    }
    public function verify(string $username, #[\SensitiveParameter] string $password, string $capability): array
    {
        $username = trim($username);
        Kernel::require($username !== '' && mb_strlen($username) <= 100, 'Introduce el usuario del administrador.');
        $identity = hash('sha256', 'dual|'.mb_strtolower($username).'|'.($_SERVER['REMOTE_ADDR'] ?? 'cli'));
        $result = $this->k->tx(function () use ($identity, $username, $password, $capability) {
            $this->k->run('INSERT IGNORE INTO login_attempts(identity) VALUES(?)', [$identity]);
            $limit = $this->k->one('SELECT * FROM login_attempts WHERE identity=? FOR UPDATE', [$identity]);
            if (!empty($limit['blocked_until']) && strtotime($limit['blocked_until'].' UTC') >= time()) return ['blocked'=>true];
            $account = $this->k->one("SELECT a.* FROM accounts a WHERE a.username=? AND a.active=1 AND a.fecha_eliminacion IS NULL AND a.role IN ('admin','superadmin')", [$username]);
            $valid = password_verify($password, $account['password_hash'] ?? '$2y$12$G1RQNnlA.fT5Dy.dumMY1emO.tNLaPn6T9g.3DKSvQvbOYzZYqRzO');
            if (!$account || !$valid || !empty($account['must_reset']) || $account['district'] !== null || !Auth::can($account, $capability)) {
                $n = (int)$limit['failures'] + 1;
                $this->k->run('UPDATE login_attempts SET failures=?,blocked_until=?,updated_at=UTC_TIMESTAMP() WHERE identity=?', [$n,$n >= 5 ? gmdate('Y-m-d H:i:s', time()+900) : null,$identity]);
                return ['invalid'=>true];
            }
            $this->k->run('DELETE FROM login_attempts WHERE identity=?', [$identity]);
            return ['account'=>$account];
        });
        Kernel::require(empty($result['blocked']), 'Demasiados intentos. Espera 15 minutos.', 429);
        Kernel::require(empty($result['invalid']), 'No se pudo verificar una de las credenciales o sus permisos.', 403);
        return $result['account'];
    }
}
