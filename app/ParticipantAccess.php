<?php

declare(strict_types=1);

namespace Concilio;

final class ParticipantAccess
{
    public function __construct(private Kernel $k)
    {
    }
    public static function temporary(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $value = '';
        for ($i = 0;$i < 8;$i++) {
            $value .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $value;
    }
    public function provision(int $person, ?array $actor = null, #[\SensitiveParameter] ?string $password = null): ?array
    {
        return $this->k->tx(function () use ($person, $actor, $password) {
            $p = $this->k->one("SELECT p.id,COALESCE(m.com,p.clave_personal) com FROM persons p LEFT JOIN members m ON m.person_id=p.id WHERE p.id=? AND (m.active=1 AND m.eliminado_definitivo_el IS NULL OR p.tipo_persona='invitado') FOR UPDATE", [$person]);
            Kernel::require($p !== null, 'Miembro no disponible.');
            $a = $this->k->one('SELECT * FROM accounts WHERE person_id=? FOR UPDATE', [$person]);
            // Registering a minister never replaces an administrative password.
            if ($a && $a['role'] !== 'user') {
                return null;
            }
            if ($a && $a['active'] && !$a['must_reset'] && $password === null) {
                return null;
            }
            Kernel::require(!$a || $a['fecha_eliminacion'] === null, 'La cuenta está retirada; requiere revisión de Superadministración.');
            $pass = $password ?? self::temporary();
            PasswordPolicy::validate($pass, null, 8);
            Kernel::require(!$this->k->one('SELECT id FROM accounts WHERE username=? AND (person_id IS NULL OR person_id<>?)', [$p['com'],$person]), 'La COM está vinculada a otra cuenta.');
            if ($a) {
                $this->k->run('UPDATE accounts SET username=?,password_hash=?,active=1,must_reset=1,session_version=session_version+1 WHERE id=?', [$p['com'],password_hash($pass, PASSWORD_DEFAULT),$a['id']]);
                $id = (int)$a['id'];
            } else {
                $this->k->run("INSERT INTO accounts(person_id,username,password_hash,role,capabilities,active,must_reset) VALUES(?,?,?,'user','[]',1,1)", [$person,$p['com'],password_hash($pass, PASSWORD_DEFAULT)]);
                $id = $this->k->id();
            }
            $this->invalidate($id);
            $this->k->audit($actor ? (int)$actor['id'] : null, 'participant.access_reset', 'account:'.$id, ['person' => $person,'temporary' => true,'must_reset' => true]);
            return ['account_id' => $id,'username' => $p['com'],'password' => $pass];
        });
    }
    public function invalidate(int $id): void
    {
        $this->k->run('UPDATE account_tokens SET consumed_at=UTC_TIMESTAMP() WHERE account_id=? AND consumed_at IS NULL', [$id]);
        $this->k->run('UPDATE recuperaciones_acceso SET consumido_el=UTC_TIMESTAMP() WHERE cuenta_id=? AND consumido_el IS NULL', [$id]);
        $this->k->run('UPDATE codigos_acceso SET consumido_el=UTC_TIMESTAMP() WHERE cuenta_id=? AND consumido_el IS NULL', [$id]);
    }
    public function reset(array $u, int $registration, #[\SensitiveParameter] ?string $password = null): array
    {
        $r = (new Registry($this->k))->accessible($u, $registration, true);
        Kernel::require($r['participant_type'] === 'conciliar' && $r['status'] !== 'cancelled', 'Se requiere una inscripción de conciliar activa.');
        $credential = $this->provision((int)$r['person_id'], $u, $password ?? self::temporary());
        Kernel::require($credential !== null, 'Esta persona usa una cuenta administrativa; su contraseña se administra en Cuentas y permisos.', 403);
        return $credential;
    }
    public function request(string $com, string $email): void
    {
        $this->k->tx(function () use ($com, $email) {
            $identity = hash('sha256', 'recover|'.($_SERVER['REMOTE_ADDR'] ?? 'cli'));
            $this->k->run('INSERT IGNORE INTO login_attempts(identity) VALUES(?)', [$identity]);
            $limit = $this->k->one('SELECT * FROM login_attempts WHERE identity=? FOR UPDATE', [$identity]);
            if (!empty($limit['blocked_until']) && strtotime($limit['blocked_until'].' UTC') > time()) {
                return;
            }
            $count = empty($limit['updated_at']) || strtotime($limit['updated_at'].' UTC') < time() - 3600 ? 1 : (int)$limit['failures'] + 1;
            $this->k->run('UPDATE login_attempts SET failures=?,blocked_until=?,updated_at=UTC_TIMESTAMP() WHERE identity=?', [$count,$count >= 5 ? gmdate('Y-m-d H:i:s', time() + 3600) : null,$identity]);
            $a = $this->k->one("SELECT a.*,p.email,(SELECT MAX(r.edition_id) FROM registrations r WHERE r.person_id=p.id AND r.participant_type='conciliar' AND r.status<>'cancelled' AND r.eliminado_definitivo_el IS NULL) recovery_edition FROM accounts a JOIN persons p ON p.id=a.person_id LEFT JOIN members m ON m.person_id=p.id WHERE COALESCE(m.com,p.clave_personal)=? AND (m.active=1 OR p.tipo_persona='invitado') AND a.role='user' AND a.active=1 AND a.fecha_eliminacion IS NULL", [trim($com)]);
            if (!$a || empty($a['recovery_edition']) || !filter_var($email, FILTER_VALIDATE_EMAIL) || PlaceholderEmail::matches($email) || mb_strtolower(trim($email)) !== mb_strtolower(trim((string)$a['email']))) {
                return;
            }
            $this->invalidate((int)$a['id']);
            $token = bin2hex(random_bytes(32));
            $this->k->run('INSERT INTO recuperaciones_acceso(huella,cuenta_id,edicion_id,correo_destino,version_cuenta,vence_el) VALUES(?,?,?,?,?,?)', [hash('sha256', $token),$a['id'],$a['recovery_edition'],$a['email'],$a['session_version'],gmdate('Y-m-d H:i:s', time() + 1800)]);
            $origin = $this->k->config['public_origin'] ?? 'http://localhost';
            if (in_array(parse_url($origin, PHP_URL_HOST), ['localhost','127.0.0.1','::1'], true) && filter_var($_SERVER['SERVER_ADDR'] ?? '', FILTER_VALIDATE_IP)) {
                $address = $_SERVER['SERVER_ADDR'];
                $origin = 'http://'.(str_contains($address, ':') ? '['.$address.']' : $address);
                if (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] !== 80) {
                    $origin .= ':'.(int)$_SERVER['SERVER_PORT'];
                }
            }
            $url = rtrim($origin, '/').$this->k->config['base_url'].'/?page=reset_access&token='.$token;
            $this->k->run('INSERT INTO notifications(edition_id,recipient,subject,body) VALUES(?,?,?,?)', [$a['recovery_edition'],$a['email'],'Recuperación de acceso SIREC 7D',"Solicitaste cambiar tu contraseña. El enlace vence en 30 minutos y sólo puede usarse una vez:\n".$url."\nSi no lo solicitaste, ignora este mensaje."]);
            $this->k->audit(null, 'participant.recovery_request', 'account:'.$a['id']);
        });
    }
    public function recover(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $confirmation): void
    {
        PasswordPolicy::validate($password, $confirmation);
        $this->k->tx(function () use ($token, $password) {
            $t = $this->k->one('SELECT * FROM recuperaciones_acceso WHERE huella=? FOR UPDATE', [hash('sha256', $token)]);
            Kernel::require($t !== null && !$t['consumido_el'] && strtotime($t['vence_el'].' UTC') > time(), 'Enlace vencido o ya utilizado.');
            $a = $this->k->one('SELECT a.*,p.email FROM accounts a JOIN persons p ON p.id=a.person_id WHERE a.id=? FOR UPDATE', [$t['account_id']]);
            Kernel::require($a && $a['role'] === 'user' && $a['active'] && $a['fecha_eliminacion'] === null && (int)$a['session_version'] === (int)$t['version_cuenta'] && mb_strtolower((string)$a['email']) === mb_strtolower($t['correo_destino']), 'Este enlace ya no es válido.');
            $this->k->run('UPDATE accounts SET password_hash=?,must_reset=0,session_version=session_version+1 WHERE id=?', [password_hash($password, PASSWORD_DEFAULT),$a['id']]);
            $this->invalidate((int)$a['id']);
            $this->k->audit(null, 'participant.recovered', 'account:'.$a['id']);
        });
    }
}
