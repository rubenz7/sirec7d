<?php

declare(strict_types=1);

namespace Concilio;

final class Ledger
{
    public function __construct(private Kernel $k)
    {
    }
    public function pay(array $u, int $registration, array $d, bool $initial = false): int
    {
        $registry = new Registry($this->k);
        $registry->accessible($u, $registration);
        if ($u['role'] !== 'user') {
            Auth::demand($u, $initial ? 'registrations' : 'payments');
        }
        Kernel::require((bool)preg_match('/^\d+$/', (string)($d['amount'] ?? '')), 'Escribe pesos enteros, sin símbolos ni decimales.');
        $amount = Events::cents((string)$d['amount']);
        Kernel::require($amount > 0, 'El importe debe ser mayor que cero.');
        $method = (string)($d['payment_method'] ?? (!empty($d['receipt']) ? 'deposito' : 'efectivo'));
        Kernel::require(in_array($method, ['deposito','efectivo'], true), 'Forma de pago inválida.');
        $reference = $method === 'efectivo' ? (trim((string)($d['reference'] ?? '')) ?: 'EFECTIVO') : Kernel::text($d, 'reference', 120);
        $key = Kernel::text($d, 'request_key', 80);
        Kernel::require($method !== 'deposito' || !empty($d['receipt']), 'Adjunta el comprobante del depósito o transferencia.');
        return $this->k->tx(function () use ($u, $registration, $d, $amount, $method, $reference, $key) {
            $r = $this->k->one('SELECT * FROM registrations WHERE id=? FOR UPDATE', [$registration]);
            Kernel::require($r !== null && $r['participant_type'] !== 'staff' && $r['status'] !== 'cancelled' && (int)$r['cost_cents'] > 0, 'Esta inscripción no admite pagos.');
            $old = $this->k->one('SELECT * FROM payments WHERE registration_id=? AND idempotency_key=?', [$registration,$key]);
            if ($old) {
                Kernel::require($old['fecha_eliminacion'] === null && (int)$old['amount_cents'] === $amount && $old['reference'] === $reference && $old['metodo_pago'] === $method, 'Esta solicitud ya corresponde a un pago anterior.', 409);
                return(int)$old['id'];
            }
            $e = (new Events($this->k))->edition((int)$r['edition_id']);
            $totals = $this->k->one("SELECT COUNT(*) n,COALESCE(SUM(amount_cents),0) total FROM payments WHERE registration_id=? AND status<>'rejected' AND fecha_eliminacion IS NULL", [$registration]);
            Kernel::require((int)$totals['n'] < (int)$e['max_payments'], 'Se alcanzó el límite de pagos vigentes.');
            Kernel::require((int)$totals['total'] + $amount <= (int)$r['cost_cents'], 'El pago excede el saldo de la inscripción.');
            $file = $method === 'deposito' ? Upload::store($d['receipt'], false, 'comprobantes', 4194304) : null;
            if ($file) {
                $this->k->onRollback(static function () use ($file) {
                    $path = Storage::path($file);
                    if (is_file($path)) {
                        unlink($path);
                    }
                });
            }
            $this->k->run('INSERT INTO payments(registration_id,amount_cents,reference,receipt,idempotency_key,created_by,metodo_pago) VALUES(?,?,?,?,?,?,?)', [$registration,$amount,mb_substr($reference, 0, 120),$file,$key,$u['id'],$method]);
            $id = $this->k->id();
            if ($method === 'efectivo') {
                $bytes = PaymentReceipt::download($this->k, $u, $registration, $id, true);
                $file = bin2hex(random_bytes(24)).'.pdf';
                $path = Storage::directory('comprobantes').'/'.$file;
                Kernel::require(file_put_contents($path, $bytes, LOCK_EX) !== false, 'No se pudo crear el comprobante de efectivo.');
                $this->k->onRollback(static function () use ($path) {
                    if (is_file($path)) {
                        unlink($path);
                    }
                });
                $this->k->run('UPDATE payments SET receipt=? WHERE id=?', [$file,$id]);
            }
            $this->k->audit((int)$u['id'], 'payment.create', 'payment:'.$id, ['amount_cents' => $amount,'method' => $method]);
            return$id;
        });
    }
    public function remove(array $u, int $registration, int $payment): void
    {
        Auth::demand($u, 'payments');
        (new Registry($this->k))->accessible($u, $registration);
        $this->k->tx(function () use ($u, $registration, $payment) {
            $r = $this->k->one('SELECT * FROM registrations WHERE id=? FOR UPDATE', [$registration]);
            $p = $this->k->one('SELECT * FROM payments WHERE id=? AND registration_id=? FOR UPDATE', [$payment,$registration]);
            Kernel::require($p !== null && $p['fecha_eliminacion'] === null, 'Pago no encontrado.', 404);
            Kernel::require($p['status'] === 'pending' || $u['role'] === 'superadmin', 'Sólo el superadministrador puede eliminar un pago ya confirmado o rechazado.', 403);
            $this->k->run('UPDATE payments SET fecha_eliminacion=UTC_TIMESTAMP(),eliminado_por=?,receipt=NULL,version_estado=version_estado+1 WHERE id=?', [$u['id'],$payment]);
            $this->k->run("UPDATE correos_evento SET estado='cancelled' WHERE pago_id=? AND estado IN ('pending','failed')", [$payment]);
            if ($p['status'] === 'confirmed') {
                $this->reopenTreasury($u, $r);
            }
            $this->k->audit((int)$u['id'], 'payment.delete', 'payment:'.$payment, ['original' => $p,'irreversible' => true]);
        });
    }
    public function confirm(array $u, int $payment, string $status): void
    {
        Auth::demand($u, 'payments');
        Kernel::require(in_array($status, ['pending','confirmed','rejected'], true), 'Estado de pago inválido.');
        $p = $this->k->one('SELECT registration_id FROM payments WHERE id=? AND fecha_eliminacion IS NULL', [$payment]);
        Kernel::require($p !== null, 'Pago no encontrado.', 404);
        (new Registry($this->k))->accessible($u, (int)$p['registration_id']);
        $this->k->tx(function () use ($u, $payment, $status, $p) {
            $r = $this->k->one('SELECT * FROM registrations WHERE id=? FOR UPDATE', [$p['registration_id']]);
            $before = $this->k->one('SELECT * FROM payments WHERE id=? FOR UPDATE', [$payment]);
            Kernel::require($before['fecha_eliminacion'] === null, 'El pago fue eliminado.', 409);
            if ($before['status'] === $status) {
                return;
            }
            Kernel::require($u['role'] === 'superadmin' || $before['status'] === 'pending' && $status !== 'pending', 'El pago ya está revisado; sólo el superadministrador puede cambiarlo.', 403);
            $version = (int)$before['version_estado'] + 1;
            $this->k->run('UPDATE payments SET status=?,confirmed_by=?,version_estado=? WHERE id=?', [$status,$u['id'],$version,$payment]);
            $this->k->run("UPDATE correos_evento SET estado='cancelled' WHERE pago_id=? AND estado IN ('pending','failed')", [$payment]);
            if ($before['status'] === 'confirmed' && $status !== 'confirmed') {
                $this->reopenTreasury($u, $r);
            }
            $this->k->audit((int)$u['id'], 'payment.'.$status, 'payment:'.$payment, ['previous' => $before['status'],'version' => $version]);
            if ($status !== 'pending') {
                (new MailEvents($this->k))->enqueue($u, (int)$r['id'], $status === 'confirmed' ? 'payment_confirmed' : 'payment_rejected', $payment, (string)$version);
            }
        });
    }
    private function reopenTreasury(array $u, array $r): void
    {
        $this->k->run("UPDATE registration_reviews SET approved=0,reviewer_id=?,reviewed_at=UTC_TIMESTAMP(),version_revision=version_revision+1,evidence='Reabierta por modificación de un pago confirmado' WHERE registration_id=? AND area='treasury' AND approved=1", [$u['id'],$r['id']]);
        if ($r['status'] !== 'cancelled') {
            $this->k->run("UPDATE registrations SET status='pending' WHERE id=?", [$r['id']]);
        }
    }
    public function review(array $u, int $registration, array $d): void
    {
        $r = (new Registry($this->k))->accessible($u, $registration);
        Kernel::require($r['participant_type'] !== 'staff', 'El personal no requiere validaciones.');
        $area = $d['area'] ?? '';
        Kernel::require(in_array($area, ['secretariat','treasury'], true), 'Área inválida.');
        Auth::demand($u, $area);
        $this->k->tx(function () use ($u, $registration, $d, $area) {
            $r = $this->k->one('SELECT * FROM registrations WHERE id=? FOR UPDATE', [$registration]);
            Kernel::require($r['status'] !== 'cancelled', 'Inscripción cancelada.');
            $old = $this->k->one('SELECT * FROM registration_reviews WHERE registration_id=? AND area=?', [$registration,$area]);
            $approved = (int)!empty($d['approved']);
            if ($old && (int)$old['approved'] === $approved) {
                return;
            }
            Kernel::require(!$old || !$old['approved'] || $u['role'] === 'superadmin', 'Una aprobación sólo puede reabrirla el superadministrador.', 403);
            $before = (new Refinements($this->k))->state($r);
            $version = (int)($old['version_revision'] ?? 0) + 1;
            $evidence = mb_substr(trim((string)($d['evidence'] ?? '')) ?: 'Validación de '.($area === 'secretariat' ? 'SECRETARÍA' : 'TESORERÍA').' por cuenta '.$u['id'].' · '.date('d/m/Y H:i').' CDMX', 0, 500);
            $this->k->run('INSERT INTO registration_reviews(registration_id,area,approved,reviewer_id,evidence,version_revision) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE approved=?,reviewer_id=?,evidence=?,version_revision=?,reviewed_at=UTC_TIMESTAMP()', [$registration,$area,$approved,$u['id'],$evidence,$version,$approved,$u['id'],$evidence,$version]);
            $n = (int)$this->k->one('SELECT COUNT(*) n FROM registration_reviews WHERE registration_id=? AND approved=1', [$registration])['n'];
            $this->k->run('UPDATE registrations SET status=? WHERE id=?', [$n === 2 ? 'approved' : 'pending',$registration]);
            $this->k->audit((int)$u['id'], 'registration.review', 'registration:'.$registration, ['area' => $area,'approved' => $approved,'version' => $version]);
            $mail = new MailEvents($this->k);
            if ($approved) {
                $mail->enqueue($u, $registration, $area, null, (string)$version);
            }
            if ($n === 2 && $before !== 'approved') {
                $versions = $this->k->all('SELECT area,version_revision FROM registration_reviews WHERE registration_id=? ORDER BY area', [$registration]);
                $mail->enqueue($u, $registration, 'approved', null, hash('sha256', Kernel::json($versions)));
            }
        });
    }
}
