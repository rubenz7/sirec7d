<?php

declare(strict_types=1);

namespace Concilio;

/** Short-lived, single-use codes. The plaintext code is only sent through SMTP. */
final class EmailCode
{
    public function __construct(private Kernel $k, private ?\Closure $sender = null)
    {
    }
    public function request(string $email): void
    {
        $email = mb_strtolower(trim($email));
        $event = (new Events($this->k))->current();
        Kernel::require($event !== null, 'No hay una edición en curso.', 503);
        $settings = (new Events($this->k))->edition((int)$event['id'])['settings'];
        Kernel::require($this->sender !== null || !empty($settings['smtp_host']) && !empty($settings['smtp_from']), 'El correo no está configurado. Usa tu contraseña o contacta a Administración.', 503);
        Kernel::require(filter_var($email, FILTER_VALIDATE_EMAIL) !== false, 'Escribe un correo electrónico válido.');
        $nonce = bin2hex(random_bytes(32));
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $sent = $this->k->tx(function () use ($email, $event, $nonce, $code) {
            $limits = [hash('sha256', 'otp-request-ip|'.($_SERVER['REMOTE_ADDR'] ?? 'cli')),hash('sha256', 'otp-request-email|'.$email)];
            sort($limits);
            foreach ($limits as $identity) {
                $this->k->run('INSERT IGNORE INTO login_attempts(identity) VALUES(?)', [$identity]);
                $row = $this->k->one('SELECT * FROM login_attempts WHERE identity=? FOR UPDATE', [$identity]);
                Kernel::require(empty($row['blocked_until']) || strtotime($row['blocked_until'].' UTC') <= time(), 'Demasiadas solicitudes. Intenta de nuevo más tarde.', 429);
                $count = empty($row['updated_at']) || strtotime($row['updated_at'].' UTC') < time() - 900 ? 1 : (int)$row['failures'] + 1;
                $this->k->run('UPDATE login_attempts SET failures=?,blocked_until=?,updated_at=UTC_TIMESTAMP() WHERE identity=?', [$count,$count >= 5 ? gmdate('Y-m-d H:i:s', time() + 900) : null,$identity]);
            }
            $users = $this->k->all("SELECT a.* FROM accounts a JOIN persons p ON p.id=a.person_id WHERE a.role='user' AND a.active=1 AND a.fecha_eliminacion IS NULL AND p.email=? AND p.correo_provisional=0 LIMIT 2", [$email]);
            if (count($users) !== 1 || (int)$this->k->one('SELECT COUNT(*) n FROM persons WHERE email=?', [$email])['n'] !== 1 || PlaceholderEmail::matches($email)) {
                return false;
            }
            $u = $users[0];
            $this->k->run('UPDATE codigos_acceso SET consumido_el=UTC_TIMESTAMP() WHERE cuenta_id=? AND consumido_el IS NULL', [$u['id']]);
            $this->k->run('INSERT INTO codigos_acceso(huella_sesion,cuenta_id,edicion_id,correo_destino,version_cuenta,huella_codigo,vence_el) VALUES(?,?,?,?,?,?,?)', [hash('sha256', $nonce),$u['id'],$event['id'],$email,$u['session_version'],hash_hmac('sha256', $nonce.'|'.$code, $this->k->key()),gmdate('Y-m-d H:i:s', time() + 300)]);
            $this->k->audit(null, 'access.code_requested', 'account:'.$u['id']);
            return true;
        });
        $_SESSION['otp_challenge'] = $nonce;
        if (!$sent) {
            return;
        }
        try {
            if ($this->sender) {
                ($this->sender)($email, $code, $settings);
            } else {
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->CharSet = 'UTF-8';
                $mail->Host = $settings['smtp_host'];
                $mail->Port = (int)($settings['smtp_port'] ?? 587);
                $mail->SMTPSecure = $settings['smtp_encryption'] ?? 'tls';
                $mail->SMTPAuth = !empty($settings['smtp_user']);
                $mail->Username = $settings['smtp_user'] ?? '';
                $mail->Password = empty($settings['smtp_secret']) ? '' : $this->k->unseal($settings['smtp_secret']);
                $mail->Timeout = 15;
                $mail->setFrom($settings['smtp_from'], 'SIREC 7D');
                $mail->addAddress($email);
                $mail->Subject = 'Código de acceso SIREC 7D';
                $mail->Body = "Tu código de acceso es: ".$code."\nVence en 5 minutos y sólo puede usarse una vez. Si no lo solicitaste, ignora este mensaje.";
                $mail->send();
            }
        } catch (\Throwable $e) {
            $this->k->run('UPDATE codigos_acceso SET consumido_el=UTC_TIMESTAMP() WHERE huella_sesion=? AND consumido_el IS NULL', [hash('sha256', $nonce)]);
            unset($_SESSION['otp_challenge']);
            throw new Problem('No se pudo enviar el código. Intenta más tarde o contacta a Administración.', 503);
        }
    }
    public function verify(#[\SensitiveParameter] string $code): void
    {
        $nonce = (string)($_SESSION['otp_challenge'] ?? '');
        Kernel::require((bool)preg_match('/^[0-9]{6}$/', $code) && strlen($nonce) === 64, 'Código inválido o vencido.', 403);
        $user = $this->k->tx(function () use ($nonce, $code) {
            $t = $this->k->one('SELECT * FROM codigos_acceso WHERE huella_sesion=? FOR UPDATE', [hash('sha256', $nonce)]);
            if (!$t || $t['consumido_el'] || strtotime($t['vence_el'].' UTC') <= time() || (int)$t['attempts'] >= 5) {
                return null;
            }
            $a = $this->k->one('SELECT a.*,p.email FROM accounts a JOIN persons p ON p.id=a.person_id WHERE a.id=? FOR UPDATE', [$t['account_id']]);
            if (!$a || $a['role'] !== 'user' || !$a['active'] || $a['fecha_eliminacion'] !== null || (int)$a['session_version'] !== (int)$t['version_cuenta'] || mb_strtolower((string)$a['email']) !== mb_strtolower($t['correo_destino']) || (int)$this->k->one('SELECT COUNT(*) n FROM persons WHERE email=?', [$t['correo_destino']])['n'] !== 1) {
                $this->k->run('UPDATE codigos_acceso SET consumido_el=UTC_TIMESTAMP() WHERE huella_sesion=?', [hash('sha256', $nonce)]);
                return null;
            }
            if (!hash_equals($t['huella_codigo'], hash_hmac('sha256', $nonce.'|'.$code, $this->k->key()))) {
                $this->k->run('UPDATE codigos_acceso SET intentos=intentos+1 WHERE huella_sesion=?', [hash('sha256', $nonce)]);
                return null;
            }
            $this->k->run('UPDATE codigos_acceso SET consumido_el=UTC_TIMESTAMP() WHERE huella_sesion=?', [hash('sha256', $nonce)]);
            $this->k->audit((int)$a['id'], 'access.code_login', 'account:'.$a['id']);
            return $a;
        });
        Kernel::require($user !== null, 'Código inválido, vencido o ya utilizado.', 403);
        (new Auth($this->k))->establish($user, true);
    }
}
