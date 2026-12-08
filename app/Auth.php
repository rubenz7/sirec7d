<?php

declare(strict_types=1);

namespace Concilio;

final class Auth
{
    public function __construct(private Kernel $k)
    {
    }
    public function current(): ?array
    {
        if (empty($_SESSION['uid'])) {
            return null;
        }$u = $this->k->one('SELECT * FROM accounts WHERE id=? AND active=1', [$_SESSION['uid']]);
        if (!$u || (int)($_SESSION['version'] ?? 0) !== (int)$u['session_version']) {
            unset($_SESSION['uid']);
            return null;
        }if (time() - ($_SESSION['seen'] ?? 0) > 43200) {
            unset($_SESSION['uid']);
            return null;
        }$_SESSION['seen'] = time();
        if (!empty($_SESSION['otp_authenticated']) && (int)$_SESSION['otp_authenticated'] === (int)$u['id'] && (int)($_SESSION['otp_version'] ?? 0) === (int)$u['session_version']) {
            $contact = $this->k->one('SELECT email FROM persons WHERE id=?', [$u['person_id']]);
            if (!$contact || (int)$this->k->one('SELECT COUNT(*) n FROM persons WHERE email=?', [$contact['email']])['n'] !== 1 || !hash_equals((string)($_SESSION['otp_email_hash'] ?? ''), hash_hmac('sha256', mb_strtolower(trim((string)$contact['email'])), $this->k->key()))) {
                unset($_SESSION['uid'],$_SESSION['otp_authenticated'],$_SESSION['otp_version'],$_SESSION['otp_email_hash']);
                return null;
            }
            $u['must_reset'] = 0;
        }
        return $u;
    }
    public static function can(array $u, string $cap): bool
    {
        if ($u['role'] === 'superadmin') {
            return true;
        }
        if ($u['role'] !== 'admin') {
            return false;
        }
        $profile = self::profile($u);
        if ($cap === 'trash') {
            return self::can($u, 'members') || self::can($u, 'registrations');
        }
        if (in_array($cap, ['secretariat','treasury'], true)) {
            return $profile === ($cap === 'secretariat' ? 'secretaria' : 'tesoreria');
        }
        if ($cap === 'seats') {
            return in_array($profile, ['administrador','secretaria'], true);
        }
        if ($cap === 'quorum') {
            return $profile === 'mesa_conciliar';
        }
        if (in_array($cap, self::profileCaps($profile), true)) {
            return true;
        }
        return in_array($cap, json_decode($u['capabilities'], true), true);
    }
    public static function profile(array $u): string
    {
        if (!empty($u['tipo_administrador'])) {
            return $u['tipo_administrador'];
        }
        $caps = json_decode($u['capabilities'] ?? '[]', true);
        if (($u['district'] ?? null) !== null) {
            return 'sobreveedor';
        }
        if (in_array('quorum', $caps, true)) {
            return 'mesa_conciliar';
        }
        if (in_array('secretariat', $caps, true)) {
            return 'secretaria';
        }
        if (in_array('treasury', $caps, true)) {
            return 'tesoreria';
        }
        if (in_array('registrations', $caps, true) && in_array('seats', $caps, true)) {
            return 'administrador';
        }
        return 'personalizado';
    }
    public static function profileCaps(string $profile): array
    {
        return match($profile) {
            'administrador' => ['members','registrations','payments','seats','scan'], 'secretaria' => ['members','registrations','secretariat','seats'], 'tesoreria' => ['registrations','payments','treasury'], 'sobreveedor' => ['registrations'],'mesa_conciliar' => ['quorum'],'operador' => ['scan'],default => []
        };
    }
    public static function assignSeats(array $u): bool
    {
        return $u['role'] === 'user' || self::can($u, 'registrations') || self::can($u, 'seats');
    }
    public static function demand(array $u, string $cap): void
    {
        Kernel::require(self::can($u, $cap), 'No tienes permiso para esta operación.', 403);
    }
    public function resolve(string $identity): ?array
    {
        $name = trim($identity);
        $rows = $this->k->all("SELECT a.* FROM accounts a LEFT JOIN persons p ON p.id=a.person_id WHERE a.active=1 AND a.fecha_eliminacion IS NULL AND (a.username=? OR (a.role='user' AND p.email=?)) LIMIT 2", [$name,$name]);
        if (count($rows) === 1 && $rows[0]['role'] === 'user' && filter_var($name, FILTER_VALIDATE_EMAIL) && (int)$this->k->one('SELECT COUNT(*) n FROM persons WHERE email=?', [$name])['n'] > 1) {
            return null;
        }
        return count($rows) === 1 ? $rows[0] : null;
    }
    public function establish(array $u, bool $emailCode = false): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['otp_authenticated'],$_SESSION['otp_version'],$_SESSION['otp_email_hash'],$_SESSION['otp_challenge']);
        $_SESSION['uid'] = $u['id'];
        $_SESSION['version'] = (int)$u['session_version'];
        $_SESSION['seen'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        if ($emailCode) {
            $_SESSION['otp_authenticated'] = (int)$u['id'];
            $_SESSION['otp_version'] = (int)$u['session_version'];
            $_SESSION['otp_email_hash'] = hash_hmac('sha256', mb_strtolower(trim((string)$u['email'])), $this->k->key());
        }
    }
    public function login(string $name, #[\SensitiveParameter] string $password): array
    {
        $identity = hash('sha256', mb_strtolower(trim($name)).'|'.($_SERVER['REMOTE_ADDR'] ?? 'cli'));
        return $this->k->tx(function () use ($identity, $name, $password) {
            $this->k->run('INSERT IGNORE INTO login_attempts(identity) VALUES(?)', [$identity]);
            $limit = $this->k->one('SELECT * FROM login_attempts WHERE identity=? FOR UPDATE', [$identity]);
            Kernel::require(empty($limit['blocked_until']) || strtotime($limit['blocked_until'].' UTC') < time(), 'Espera 15 minutos antes de intentar nuevamente.', 429);
            $u = $this->resolve($name);
            $valid = password_verify($password, $u['password_hash'] ?? '$2y$12$G1RQNnlA.fT5Dy.dumMY1emO.tNLaPn6T9g.3DKSvQvbOYzZYqRzO');
            if (!$u || !$valid) {
                $n = (int)$limit['failures'] + 1;
                $this->k->run('UPDATE login_attempts SET failures=?,blocked_until=?,updated_at=UTC_TIMESTAMP() WHERE identity=?', [$n,$n >= 5 ? gmdate('Y-m-d H:i:s', time() + 900) : null,$identity]);
                return ['error' => true];
            }
            $this->k->run('DELETE FROM login_attempts WHERE identity=?', [$identity]);
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                $this->k->run('UPDATE accounts SET password_hash=? WHERE id=?', [password_hash($password, PASSWORD_DEFAULT),$u['id']]);
            }
            $this->establish($u);
            $this->k->audit((int)$u['id'], 'login', 'account:'.$u['id']);
            return $u;
        });
    }
    public static function scope(array $u, string $alias = 'p'): array
    {
        return $u['role'] === 'admin' && $u['district'] !== null ? [" AND $alias.district=?",[(int)$u['district']]] : ['',[]];
    }
    public function save(array $u, #[\SensitiveParameter] array $d): int
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador puede crear o editar cuentas.', 403);
        self::demand($u, 'users');
        $id = (int)($d['id'] ?? 0);
        $role = $d['role'] ?? 'user';
        Kernel::require(in_array($role, ['superadmin','admin','user'], true), 'Rol inválido.');
        Kernel::require($u['role'] === 'superadmin' || $role === 'user', 'Sólo el superadministrador asigna administradores.', 403);
        $old = $id ? $this->k->one('SELECT * FROM accounts WHERE id=?', [$id]) : null;
        Kernel::require(!$id || ($old && $old['fecha_eliminacion'] === null), 'Cuenta no encontrada.', 404);
        if ($old) {
            Kernel::require($u['role'] === 'superadmin' || $old['role'] === 'user', 'No puedes modificar esta cuenta.', 403);
        }
        Kernel::require(!$old || $old['role'] === 'user' || empty($d['password']), 'Para cambiar contraseñas administrativas usa Mi cuenta.');
        if ($id === (int)$u['id']) {
            $email = trim((string)($d['account_email'] ?? ''));
            Kernel::require($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) !== false, 'Correo de contacto inválido.');
            return $this->k->tx(function () use ($u, $id, $d, $email) {
                $this->k->run('UPDATE accounts SET nombre_completo=?,direccion=?,telefono=?,correo=?,cargo=? WHERE id=?', [mb_substr(trim((string)($d['account_fullname'] ?? '')), 0, 240),mb_substr(trim((string)($d['account_address'] ?? '')), 0, 400),mb_substr(trim((string)($d['account_phone'] ?? '')), 0, 40),$email,mb_substr(trim((string)($d['account_position'] ?? '')), 0, 150),$id]);
                $this->k->audit((int)$u['id'], 'account.profile', 'account:'.$id);
                return $id;
            });
        }
        $caps = array_values(array_intersect((array)($d['capabilities'] ?? []), ['members','registrations','payments','secretariat','treasury','seats','scan','elections','vote_identity','users','scan_attendance','scan_staff','scan_conciliar','quorum']));
        $profile = (string)($d['tipo_administrador'] ?? $old['tipo_administrador'] ?? 'personalizado');
        Kernel::require(in_array($profile, ['administrador','secretaria','tesoreria','sobreveedor','mesa_conciliar','operador','personalizado'], true), 'Tipo de administrador inválido.');
        $caps = array_values(array_unique(array_merge($caps, self::profileCaps($profile))));
        $district = empty($d['district']) ? null : (int)$d['district'];
        if ($profile === 'sobreveedor') {
            Kernel::require($district !== null && $district >= 1 && $district <= Districts::MAX, 'El sobreveedor requiere distrito del 1 al 7.');
        } elseif ($profile !== 'personalizado') {
            $district = null;
        }
        Kernel::require($district === null || $district >= 1 && $district <= Districts::MAX, 'Selecciona un distrito del 1 al 7.');
        if ($u['district'] !== null) {
            Kernel::require($district === $u['district'] || $district === (int)$u['district'], 'Distrito fuera de alcance.', 403);
        }
        $person = empty($d['person_id']) ? null : (int)$d['person_id'];
        if ($person) {
            $p = $this->k->one('SELECT * FROM persons WHERE id=?', [$person]);
            Kernel::require($p !== null, 'Persona inexistente.');
            if ($u['district'] !== null) {
                Kernel::require((int)$p['district'] === (int)$u['district'], 'Persona fuera de distrito.', 403);
            }
        }
        $name = Kernel::text($d, 'username');
        $pass = (string)($d['password'] ?? '');
        if (!$old || $pass !== '') {
            PasswordPolicy::validate($pass);
        }
        return $this->k->tx(function () use ($u, $id, $old, $role, $caps, $district, $person, $name, $pass, $d, $profile) {
            if ($old) {
                $this->k->run('UPDATE accounts SET username=?,person_id=?,role=?,district=?,capabilities=?,active=? WHERE id=?', [$name,$person,$role,$district,Kernel::json($caps),(int)!empty($d['active']),$id]);
            } else {
                $this->k->run('INSERT INTO accounts(username,person_id,password_hash,role,district,capabilities,must_reset) VALUES(?,?,?,?,?,?,1)', [$name,$person,password_hash($pass, PASSWORD_DEFAULT),$role,$district,Kernel::json($caps)]);
                $id = $this->k->id();
            }
            if ($old && $pass !== '') {
                $this->k->run('UPDATE accounts SET password_hash=?,must_reset=1 WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT),$id]);
            }
            $this->k->run('UPDATE accounts SET tipo_administrador=? WHERE id=?', [$profile,$id]);
            if ($old && (empty($d['active']) || $pass !== '')) {
                $this->k->run('UPDATE account_tokens SET consumed_at=UTC_TIMESTAMP() WHERE account_id=? AND consumed_at IS NULL', [$id]);
            }
            if ($old) {
                $this->k->run('UPDATE accounts SET session_version=session_version+1 WHERE id=?', [$id]);
            }
            $this->k->audit((int)$u['id'], 'account.save', 'account:'.$id, ['role' => $role,'district' => $district,'capabilities' => $caps]);
            if ($u['role'] === 'superadmin' && array_key_exists('account_fullname', $d)) {
                $contactEmail = trim((string)($d['account_email'] ?? ''));
                Kernel::require($contactEmail === '' || filter_var($contactEmail, FILTER_VALIDATE_EMAIL) !== false, 'Correo de contacto inválido.');
                $this->k->run('UPDATE accounts SET nombre_completo=?,direccion=?,telefono=?,correo=?,cargo=? WHERE id=?', [mb_substr(trim((string)$d['account_fullname']), 0, 240),mb_substr(trim((string)($d['account_address'] ?? '')), 0, 400),mb_substr(trim((string)($d['account_phone'] ?? '')), 0, 40),$contactEmail,mb_substr(trim((string)($d['account_position'] ?? '')), 0, 150),$id]);
            }
            return $id;
        });
    }
}
