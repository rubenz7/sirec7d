<?php
declare(strict_types=1);
namespace Concilio;

final class SmtpTest
{
    public function __construct(private Kernel $k) {}

    public function send(array $user, int $edition, string $recipient): void
    {
        Kernel::require($user['role'] === 'superadmin', 'Sólo el superadministrador puede probar la configuración SMTP.', 403);
        $recipient = trim($recipient);
        Kernel::require(strlen($recipient) <= 190 && (bool)filter_var($recipient, FILTER_VALIDATE_EMAIL), 'Escribe un correo de destino válido.');
        $event = (new Events($this->k))->edition($edition);
        $s = $event['settings'];
        Kernel::require(!empty($s['smtp_host']) && filter_var($s['smtp_from'] ?? '', FILTER_VALIDATE_EMAIL), 'Configura y guarda el servidor SMTP y un remitente válido.');
        $host = strtolower(trim((string)$s['smtp_host']));
        $port = (int)($s['smtp_port'] ?? 587);
        $encryption = $s['smtp_encryption'] ?? 'tls';
        Kernel::require($host !== 'smtp.hostinger.com' || !($port === 465 && $encryption !== 'ssl') && !($port === 587 && $encryption !== 'tls'), 'Para Hostinger usa puerto 465 con TLS implícito o puerto 587 con STARTTLS. Guarda los ajustes y vuelve a intentarlo.');
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->CharSet = 'UTF-8';
        $mail->Host = $s['smtp_host'];
        $mail->Port = (int)($s['smtp_port'] ?? 587);
        $mail->SMTPSecure = $s['smtp_encryption'] ?? 'tls';
        $mail->SMTPAuth = !empty($s['smtp_user']);
        $mail->Username = $s['smtp_user'] ?? '';
        $mail->Password = empty($s['smtp_secret']) ? '' : $this->k->unseal($s['smtp_secret']);
        $mail->Timeout = 8;
        $mail->getSMTPInstance()->Timelimit = 8;
        try {
            $mail->setFrom($s['smtp_from'], 'SIREC 7D');
            $mail->addAddress($recipient);
            $mail->Subject = 'Prueba de correo · SIREC 7D';
            $mail->Body = "El servidor SMTP aceptó este mensaje de prueba de SIREC 7D.\nEdición: ".$event['title'];
            $mail->send();
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            $error = strtolower($e->getMessage().' '.$mail->ErrorInfo);
            $message = match (true) {
                str_contains($error, 'authenticate') || str_contains($error, 'auth') => 'Falló la autenticación SMTP. Revisa el usuario, la contraseña o contraseña de aplicación y los permisos del proveedor.',
                str_contains($error, 'certificate') || str_contains($error, 'tls') || str_contains($error, 'ssl') => 'Falló la conexión cifrada SMTP. Revisa el cifrado, el puerto y el certificado del servidor.',
                str_contains($error, 'recipients failed') || str_contains($error, 'recipient') => 'El servidor rechazó el destinatario. Revisa la dirección y las políticas del proveedor.',
                str_contains($error, 'from failed') || str_contains($error, 'sender') => 'El servidor rechazó el remitente. Revisa que esté autorizado para la cuenta SMTP.',
                str_contains($error, 'connect') || str_contains($error, 'host') || str_contains($error, 'timeout') || str_contains($error, 'timed out') => 'No se pudo conectar al servidor SMTP o se agotó el tiempo. Revisa el servidor, el puerto, la red y el firewall.',
                default => 'El servidor SMTP no aceptó el mensaje. Revisa la configuración y las políticas del proveedor.',
            };
            $this->k->audit((int)$user['id'], 'smtp.test_failed', 'edition:'.$edition, ['category'=>$message]);
            throw new Problem($message, 422);
        }
        $this->k->audit((int)$user['id'], 'smtp.test_sent', 'edition:'.$edition, ['recipient_hash'=>hash_hmac('sha256', strtolower($recipient), $this->k->key())]);
    }
}
