<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
use Concilio\{Kernel,Events};

$options = getopt('', ['send','limit::','recovery-only']);
if (!isset($options['send'])) {
    echo 'Modo consulta: '.$k->one("SELECT COUNT(*) n FROM notifications WHERE status='pending'")['n'].' notificaciones; '.$k->one("SELECT COUNT(*) n FROM mail_outbox WHERE status='pending'")['n']." confirmaciones pendientes. Usa --send para enviar.\n";
    exit;
}
if (!$k->one("SELECT GET_LOCK('concilio_mail_worker',0) acquired")['acquired']) {
    exit("Otro proceso está enviando correo.\n");
}
try {
    foreach (['notifications','mail_outbox'] as $table) {
        if(isset($options['recovery-only'])&&$table!=='notifications')continue;
        $limit = max(1, min(100, (int)($options['limit'] ?? 25)));
        $sql = $table === 'notifications' ? "SELECT n.*,n.edition_id eid FROM notifications n WHERE n.status='pending' AND n.attempts<3 LIMIT $limit" : "SELECT n.*,r.edition_id eid FROM mail_outbox n JOIN registrations r ON r.id=n.registration_id WHERE n.status='pending' AND n.attempts<3 LIMIT $limit";
        if(isset($options['recovery-only']))$sql=str_replace("n.status='pending'", "n.status='pending' AND n.subject='Recuperación de acceso SIREC 7D'",$sql);
        foreach ($k->all($sql) as $n) {
            if(Concilio\PlaceholderEmail::matches($n['recipient'])){$k->run("UPDATE $table SET status='failed',last_error='Correo provisional; actualiza el contacto antes de enviar' WHERE id=?",[$n['id']]);continue;}
            if($n['subject']==='Recuperación de acceso SIREC 7D'){
                preg_match('/token=([a-f0-9]{64})/',$n['body'],$match);
                $valid=$k->one('SELECT t.huella FROM recuperaciones_acceso t JOIN accounts a ON a.id=t.cuenta_id JOIN persons p ON p.id=a.person_id WHERE t.huella=? AND t.consumido_el IS NULL AND t.vence_el>UTC_TIMESTAMP() AND a.active=1 AND a.role=\'user\' AND a.session_version=t.version_cuenta AND p.email=t.correo_destino',[hash('sha256',$match[1]??'')]);
                if(!$valid){$k->run("UPDATE notifications SET status='failed',last_error='Enlace vencido o invalidado; correo omitido' WHERE id=?",[$n['id']]);continue;}
            }
            $s = (new Events($k))->edition((int)$n['eid'])['settings'];
            if (empty($s['smtp_host']) || empty($s['smtp_from'])) {
                echo "SMTP no configurado para edición ".$n['eid'].". No se envió.\n";
                continue;
            }
            try {
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->CharSet = 'UTF-8';
                $mail->Host = $s['smtp_host'];
                $mail->Port = (int)$s['smtp_port'];
                $mail->SMTPSecure = $s['smtp_encryption'];
                $mail->SMTPAuth = !empty($s['smtp_user']);
                $mail->Username = $s['smtp_user'];
                $mail->Password = empty($s['smtp_secret']) ? '' : $k->unseal($s['smtp_secret']);
                $mail->setFrom($s['smtp_from'], 'Concilio Ministerial');
                $mail->addAddress($n['recipient']);
                $mail->Subject = $n['subject'];
                $mail->Body = $n['body'];
                $mail->Timeout = 15;
                $mail->MessageID = '<concilio-'.$table.'-'.$n['id'].'@'.substr(strrchr($s['smtp_from'], '@'), 1).'>';
                $mail->send();
                $k->run("UPDATE $table SET status='sent',attempts=attempts+1,last_error=NULL WHERE id=?", [$n['id']]);
                $k->audit(null, 'mail.sent', $table.':'.$n['id']);
            } catch (Throwable $e) {
                $k->run("UPDATE $table SET attempts=attempts+1,last_error='Fallo SMTP; revisar configuración y bitácora técnica' WHERE id=?", [$n['id']]);
                echo 'No se pudo enviar '.$table.':'.$n['id']."\n";
            }
        }
    }
} finally {
    $k->one("SELECT RELEASE_LOCK('concilio_mail_worker')");
}
