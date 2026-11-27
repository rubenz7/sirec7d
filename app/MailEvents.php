<?php

declare(strict_types=1);

namespace Concilio;

final class MailEvents
{
    public const LABELS = ['registration' => 'Inscripción recibida','secretariat' => 'Validación de Secretaría','treasury' => 'Validación de Tesorería','payment_confirmed' => 'Pago confirmado','payment_rejected' => 'Pago rechazado','approved' => 'Inscripción aprobada','receipt' => 'Envío de recibo','administration' => 'Mensaje de administración'];
    public const FIELDS = ['nombre' => 'María Elena Pérez López','com' => 'PELM7001011234','edicion' => 'Concilio Ministerial 2027','estado' => 'Aprobado','grado' => 'Ministro','distrito' => 'Distrito 4','asiento' => 'Mesa 5 / Asiento 63','pago' => '2','importe' => '$500.00 MXN','referencia' => 'DEPÓSITO 12345','fecha' => '28/10/2026 12:00 CDMX','correo' => 'conciliar@ejemplo.mx','telefono' => '777 000 0000'];
    public function __construct(private Kernel $k)
    {
    }
    public static function defaults(): array
    {
        $out = [];
        foreach (self::LABELS as $key => $label) {
            $out[$key] = ['subject' => $label.' — {edicion}','body' => match($key) {
                'registration' => "Hola {nombre}:\nRecibimos tu inscripción a {edicion}. Tu clave es {com}.\nPuedes consultar tu expediente y el avance de las validaciones en la plataforma.",'secretariat' => "Hola {nombre}:\nSecretaría ha aprobado tu inscripción a {edicion}.\nEstado actual: {estado}.",'treasury' => "Hola {nombre}:\nTesorería ha aprobado tu inscripción a {edicion}.\nEstado actual: {estado}.",'payment_confirmed' => "Hola {nombre}:\nConfirmamos tu pago {pago} por {importe}, referencia {referencia}, para {edicion}.\nAdjuntamos tu recibo.",'payment_rejected' => "Hola {nombre}:\nTu pago {pago} por {importe}, referencia {referencia}, fue rechazado. Contacta a administración para aclararlo.",'approved' => "Hola {nombre}:\nTu inscripción a {edicion} está APROBADA por Secretaría y Tesorería.\nClave: {com}\nAsiento: {asiento}",'receipt' => "Hola {nombre}:\nAdjuntamos el recibo de tu pago {pago} por {importe} para {edicion}.",default => "Hola {nombre}:\nMensaje de la administración de {edicion}."
            }];
        }return$out;
    }
    public static function templates(array $settings): array
    {
        $defaults = self::defaults();
        if (!empty($settings['confirmation_message'])) {
            $defaults['registration']['body'] = $settings['confirmation_message'];
        }
        return array_replace($defaults, $settings['email_templates'] ?? []);
    }
    public static function validate(string $json): array
    {
        $input = json_decode($json, true);
        Kernel::require(is_array($input), 'Las plantillas de correo no son válidas.');
        $out = [];
        foreach (self::LABELS as $key => $label) {
            $t = $input[$key] ?? self::defaults()[$key];
            $subject = trim((string)($t['subject'] ?? ''));
            $body = trim((string)($t['body'] ?? ''));
            Kernel::require(!preg_match('/[\r\n]/', $subject), 'El asunto del correo debe ocupar una sola línea.');
            Kernel::require($subject !== '' && mb_strlen($subject) <= 190 && $body !== '' && mb_strlen($body) <= 12000, 'Completa asunto y mensaje de '.$label.'.');
            preg_match_all('/\{([a-z_]+)\}/', $subject.' '.$body, $matches);
            foreach ($matches[1] as $field) {
                Kernel::require(isset(self::FIELDS[$field]), 'Campo dinámico no reconocido: {'.$field.'}.');
            }$out[$key] = ['subject' => $subject,'body' => $body];
        }return$out;
    }
    public function context(int $registration, ?int $payment = null): array
    {
        $r = $this->k->one("SELECT r.*,p.first_name,p.last_name,p.email,p.phone,p.country_name,COALESCE(m.com,p.clave_personal,'INVITADO') com FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id WHERE r.id=?", [$registration]);
        Kernel::require($r !== null, 'Inscripción no encontrada.', 404);
        $e = (new Events($this->k))->edition((int)$r['edition_id']);
        $seat = $this->k->one('SELECT s.table_label,s.label FROM seats s JOIN seat_assignments a ON a.seat_id=s.id WHERE a.registration_id=?', [$registration]);
        $p = $payment ? $this->k->one('SELECT * FROM payments WHERE id=? AND registration_id=? AND fecha_eliminacion IS NULL', [$payment,$registration]) : null;
        $number = $p ? (int)$this->k->one('SELECT COUNT(*) n FROM payments WHERE registration_id=? AND id<=?', [$registration,$payment])['n'] : 0;
        return ['record' => $r,'event' => $e,'payment' => $p,'values' => ['nombre' => trim($r['first_name'].' '.$r['last_name']),'com' => $r['com'],'edicion' => $e['title'],'estado' => View::status((new Refinements($this->k))->state($r)),'grado' => View::status($r['grade']),'distrito' => $r['district'] ? 'Distrito '.$r['district'] : $r['country_name'],'asiento' => $seat ? 'Mesa '.$seat['table_label'].' / Asiento '.$seat['label'] : 'Por asignar','pago' => (string)$number,'importe' => '$'.number_format(($p['amount_cents'] ?? 0) / 100, 2).' MXN','referencia' => $p['reference'] ?? 'No aplica','fecha' => Refinements::local($p['created_at'] ?? $r['created_at']).' CDMX','correo' => $r['email'] ?? '','telefono' => $r['phone'] ?? '']];
    }
    public static function substitute(string $text, array $values): string
    {
        $replace = [];
        foreach ($values as $key => $value) {
            $replace['{'.$key.'}'] = (string)$value;
        }return strtr($text, $replace);
    }
    public static function envelope(string $body, string $logo, bool $eventLogo): string
    {
        return '<!doctype html><html lang="es"><head><meta charset="utf-8"></head><body style="margin:0;background:#f2f5f9;font-family:Arial,sans-serif;color:#142134"><div style="max-width:620px;margin:24px auto;background:#fff;border-radius:10px;overflow:hidden"><div style="text-align:center;padding:24px;background:'.($eventLogo ? '#ffffff' : '#142134').'"><img src="'.htmlspecialchars($logo, ENT_QUOTES, 'UTF-8').'" alt="Logo del evento" style="max-width:260px;max-height:110px"></div><div style="padding:26px;line-height:1.65">'.nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</div><p style="padding:0 26px 24px;font-size:12px;color:#667b91">Administración · SIREC 7D</p></div></body></html>';
    }
    private function reviewSnapshot(int $registration, string $event): ?array
    {
        if (!in_array($event, ['approved','secretariat','treasury'], true)) {
            return null;
        }
        return $this->k->all('SELECT area,approved,version_revision FROM registration_reviews WHERE registration_id=?'.($event === 'approved' ? '' : ' AND area=?').' ORDER BY area', $event === 'approved' ? [$registration] : [$registration,$event]);
    }
    public function enqueue(?array $u, int $registration, string $event, ?int $payment = null, string $version = '1', ?array $custom = null): ?int
    {
        Kernel::require(isset(self::LABELS[$event]), 'Tipo de correo inválido.');
        $c = $this->context($registration, $payment);
        $r = $c['record'];
        $recipient = trim((string)$r['email']);
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL) || PlaceholderEmail::matches($recipient)) {
            return null;
        }
        $key = $event.':'.$registration.':'.($payment ?? 0).':'.$version;
        $prior = $this->k->one('SELECT id FROM correos_evento WHERE clave=?', [$key]);
        if ($prior) {
            return(int)$prior['id'];
        }
        $template = $custom ?? self::templates($c['event']['settings'])[$event];
        $subject = mb_substr(self::substitute($template['subject'], $c['values']), 0, 190);
        $body = self::substitute($template['body'], $c['values']);
        $settings = $c['event']['settings'];
        $logo = $settings['logo'] ?? null;
        $attachment = null;
        $filename = null;
        if ($payment && in_array($event, ['payment_confirmed','receipt'], true) && $c['payment']) {
            $actor = $u ?? ['role' => 'superadmin','district' => null,'id' => null];
            $pdf = PaymentReceipt::download($this->k, $actor, $registration, $payment);
            $attachment = bin2hex(random_bytes(24)).'.pdf';
            $attachmentPath = Storage::directory('correos/adjuntos').'/'.$attachment;
            Kernel::require(file_put_contents($attachmentPath, $pdf, LOCK_EX) !== false, 'No se pudo adjuntar el recibo.');
            $this->k->onRollback(static function () use ($attachmentPath) {
                if (is_file($attachmentPath)) {
                    unlink($attachmentPath);
                }
            });
            $filename = PaymentReceipt::filename($this->k, $registration, $payment);
        }
        $html = self::envelope($body, 'cid:sirec-event-logo', (bool)$logo);
        $data = ['values' => $c['values'],'payment_version' => $c['payment']['version_estado'] ?? null,'review_versions' => $this->reviewSnapshot($registration, $event)];
        $this->k->run('INSERT INTO correos_evento(clave,edicion_id,inscripcion_id,pago_id,evento,destinatario,asunto,mensaje_html,datos,logo,adjunto,nombre_adjunto,creado_por) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)', [$key,$r['edition_id'],$registration,$payment,$event,$recipient,$subject,$html,Kernel::json($data),$logo,$attachment,$filename,$u['id'] ?? null]);
        $id = $this->k->id();
        $this->k->audit($u['id'] ?? null, 'mail.queued', 'correo:'.$id, ['event' => $event,'registration' => $registration]);
        return$id;
    }
    public function manual(array $u, int $registration, ?int $payment = null, ?array $custom = null): int
    {
        Kernel::require($u['role'] !== 'user' && (Auth::can($u, 'registrations') || Auth::can($u, 'payments')), 'No puedes enviar correos administrativos.', 403);
        (new Registry($this->k))->accessible($u, $registration);
        if ($custom) {
            Kernel::require(!preg_match('/[\r\n]/', $custom['subject']), 'El asunto debe ocupar una sola línea.');
            self::validate(Kernel::json(['administration' => $custom]));
        }
        if ($payment) {
            Kernel::require($this->k->one('SELECT id FROM payments WHERE id=? AND registration_id=? AND fecha_eliminacion IS NULL', [$payment,$registration]) !== null, 'Pago no encontrado.', 404);
        }
        $id = $this->k->tx(fn () => $this->enqueue($u, $registration, $payment ? 'receipt' : 'administration', $payment, bin2hex(random_bytes(12)), $custom));
        Kernel::require($id !== null, 'El conciliar no tiene un correo electrónico válido.');
        return$id;
    }
    public function deliver(array $job): bool
    {
        $snapshot = json_decode($job['payload'], true);
        $current = $this->reviewSnapshot((int)$job['registration_id'], $job['evento']);
        if ($current !== null && ($current != ($snapshot['review_versions'] ?? null) || count(array_filter($current, static fn ($row) => !$row['approved'])))) {
            $this->k->run("UPDATE correos_evento SET estado='cancelled' WHERE id=?", [$job['id']]);
            return false;
        }
        if ($job['pago_id']) {
            $p = $this->k->one('SELECT fecha_eliminacion,version_estado FROM payments WHERE id=?', [$job['pago_id']]);
            $snapshot = json_decode($job['payload'], true);
            if (!$p || $p['fecha_eliminacion'] !== null || (int)$p['version_estado'] !== (int)$snapshot['payment_version']) {
                $this->k->run("UPDATE correos_evento SET estado='cancelled' WHERE id=?", [$job['id']]);
                return false;
            }
        }
        $event = (new Events($this->k))->edition((int)$job['edition_id']);
        $s = $event['settings'];
        Kernel::require(!empty($s['smtp_host']) && !empty($s['smtp_from']), 'SMTP no configurado.');
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->CharSet = 'UTF-8';
        $mail->Host = $s['smtp_host'];
        $mail->Port = (int)($s['smtp_port'] ?? 587);
        $mail->SMTPSecure = $s['smtp_encryption'] ?? 'tls';
        $mail->SMTPAuth = !empty($s['smtp_user']);
        $mail->Username = $s['smtp_user'] ?? '';
        $mail->Password = empty($s['smtp_secret']) ? '' : $this->k->unseal($s['smtp_secret']);
        $mail->Timeout = 15;
        $mail->setFrom($s['smtp_from'], 'Administración · SIREC 7D');
        $mail->addAddress($job['recipient']);
        $mail->Subject = $job['subject'];
        $mail->isHTML(true);
        $mail->Body = $job['mensaje_html'];
        $mail->AltBody = html_entity_decode(strip_tags(str_replace(['<br>','<br />'], "\n", $job['mensaje_html'])), ENT_QUOTES, 'UTF-8');
        $logo = $job['logo'] ? Storage::path($job['logo']) : dirname(__DIR__).'/public/assets/images/logos/institucion.png';
        if (is_file($logo)) {
            $mail->addEmbeddedImage($logo, 'sirec-event-logo', basename($logo));
        }
        if ($job['adjunto'] && is_file(Storage::path($job['adjunto']))) {
            $mail->addAttachment(Storage::path($job['adjunto']), $job['nombre_adjunto']);
        }
        $mail->MessageID = '<sirec-event-'.$job['id'].'@'.substr(strrchr($s['smtp_from'], '@'), 1).'>';
        $mail->send();
        $this->k->run("UPDATE correos_evento SET estado='sent',intentos=intentos+1,ultimo_error=NULL,enviado_el=UTC_TIMESTAMP() WHERE id=?", [$job['id']]);
        $this->k->audit(null, 'mail.sent', 'correo:'.$job['id']);
        return true;
    }
}
