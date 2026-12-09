<?php

declare(strict_types=1);

namespace Concilio;

final class PaymentReceipt extends \FPDF
{
    private function label(string $text): string
    {
        return iconv('UTF-8', 'Windows-1252//TRANSLIT', $text) ?: '';
    }
    public static function filename(Kernel $k, int $registration, int $payment, bool $cashProof = false): string
    {
        $r = $k->one('SELECT COALESCE(m.com,p.clave_personal) badge_key FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id WHERE r.id=?', [$registration]);
        $safe = preg_replace('/[^A-Za-z0-9_-]/', '_', (string)($r['badge_key'] ?? $registration));
        $number = $payment ? (int)$k->one('SELECT COUNT(*) n FROM payments WHERE registration_id=? AND id<=?', [$registration,$payment])['n'] : 0;
        return 'SIREC-7D '.($cashProof ? 'comprobante' : 'recibo').' '.$safe.'_'.$number.'.pdf';
    }
    public static function download(Kernel $k, array $u, int $id, int $payment, bool $cashProof = false): string
    {
        Kernel::require($u['role'] === 'user' || Auth::can($u, 'registrations') || Auth::can($u, 'payments'), 'No tienes permiso para consultar recibos.', 403);
        $r = (new Registry($k))->accessible($u, $id);
        Kernel::require($r['participant_type'] !== 'staff', 'El personal no tiene recibos de pago.');
        $e = (new Events($k))->edition((int)$r['edition_id']);
        $p = $payment ? $k->one('SELECT * FROM payments WHERE id=? AND registration_id=? AND fecha_eliminacion IS NULL', [$payment,$id]) : null;
        Kernel::require($payment ? $p !== null : (int)$r['cost_cents'] === 0, 'Pago no encontrado.', 404);
        $number = $p ? (int)$k->one('SELECT COUNT(*) n FROM payments WHERE registration_id=? AND id<=?', [$id,$payment])['n'] : 0;
        $single = $p && (int)$p['amount_cents'] === (int)$r['cost_cents'];
        $isGuest = $k->one("SELECT id FROM persons WHERE id=? AND tipo_persona='invitado'", [$r['person_id']]) !== null;
        $concept = $p ? ($single ? 'Inscripción al '.$e['title'] : 'Pago '.$number.' para la inscripción al '.$e['title']) : ($isGuest ? 'INVITADO - EXENTO DE PAGO' : 'CORTESÍA - EXENTO DE PAGO');
        $slot = $cashProof ? 'receipt_cash' : ($p ? 'receipt_payment' : 'receipt_exempt');
        if (isset($e['settings'][$slot])) {
            $context = BadgeLayouts::context($k, $u, (int)$r['edition_id'], $id);
            $context['images']['logo_institucional'] = ['url'=>PrintLayouts::RECEIPT_LOGO,'background'=>'transparent'];
            $context['values'] = array_replace($context['values'], ['titulo_recibo' => PrintLayouts::RECEIPTS[$slot],'folio' => 'S7D-'.$r['edition_id'].'-'.$id.'-'.($payment ?: 'EXENTO'),'fecha' => Refinements::local($p['created_at'] ?? $r['created_at']).' CDMX','concepto' => $concept,'referencia' => $p['reference'] ?? 'No aplica','importe' => '$'.number_format(($p['amount_cents'] ?? 0) / 100, 2).' MXN','pago' => (string)$number,'forma_pago' => $p ? (($p['metodo_pago'] ?? 'deposito') === 'efectivo' ? 'Efectivo' : 'Depósito / transferencia') : 'No aplica','estado_pago' => $p ? View::status($p['status']) : 'Exento de pago']);
            return PrintLayouts::pdf($e['settings'][$slot], $context);
        }
        $compact = mb_strlen($e['title']) > 90 || mb_strlen($r['first_name'].' '.$r['last_name']) > 90 || mb_strlen($p['reference'] ?? '') > 100;
        $pdf = new self('P', 'mm', [139.7,215.9]);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();
        $pdf->SetFillColor(16, 46, 78);
        $pdf->Rect(0, 0, 139.7, 31, 'F');
        $pdf->Image(dirname(__DIR__).'/public/'.PrintLayouts::RECEIPT_LOGO, 12, 8, 55);
        $pdf->SetXY(75, 10);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->SetTextColor(255);
        $pdf->MultiCell(53, 5, $pdf->label($cashProof ? 'COMPROBANTE DE PAGO' : 'RECIBO DE INSCRIPCIÓN'), 0, 'R');
        $pdf->SetTextColor(20, 33, 52);
        $pdf->SetXY(12, 39);
        $pdf->SetFont('Helvetica', 'B', $compact ? 11 : 13);
        $pdf->MultiCell(115, $compact ? 5 : 6, $pdf->label($e['title']));
        $pdf->Ln(3);
        $fields = ['Folio' => 'S7D-'.$r['edition_id'].'-'.$id.'-'.($payment ?: 'EXENTO'),'Fecha' => Refinements::local($p['created_at'] ?? $r['created_at']).' CDMX','Nombre' => $r['first_name'].' '.$r['last_name'],'Clave COM' => $r['com'],'Distrito / país' => ($r['district'] ? 'Distrito '.$r['district'].' · ' : '').$r['country_name'],'Concepto' => $concept,'Referencia' => $p['reference'] ?? 'No aplica','Importe' => '$'.number_format(($p['amount_cents'] ?? 0) / 100, 2).' MXN','Estado' => $p ? View::status($p['status']) : 'Exento de pago'];
        $fields['Forma de pago'] = ($p['metodo_pago'] ?? 'deposito') === 'efectivo' ? 'Efectivo' : 'Depósito / transferencia';
        foreach ($fields as $label => $value) {
            $pdf->SetFont('Helvetica', 'B', $compact ? 7.5 : 8);
            $pdf->SetTextColor(66, 87, 116);
            $pdf->Cell(115, $compact ? 3.5 : 4, $pdf->label(mb_strtoupper($label)), 0, 1);
            $pdf->SetFont('Helvetica', $label === 'Importe' || $label === 'Estado' ? 'B' : '', $label === 'Importe' ? ($compact ? 12 : 14) : ($compact ? 8.5 : 10));
            if ($label === 'Estado') {
                $pdf->SetTextColor(...match($p['status'] ?? 'confirmed') {
                    'confirmed' => [17,125,75],'rejected' => [186,46,62],default => [160,108,10]
                });
            } else {
                $pdf->SetTextColor(20, 33, 52);
            }
            $pdf->MultiCell(115, $label === 'Importe' ? ($compact ? 6 : 7) : ($compact ? 4 : 5), $pdf->label($value));
            $pdf->Ln(1.5);
        }
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', 'I', 8);
        $pdf->SetTextColor(90);
        $pdf->MultiCell(115, 4, $pdf->label('Comprobante interno, no fiscal. Los pagos pendientes requieren validación de Tesorería. Emitido: '.date('d/m/Y H:i').' CDMX.'));
        return $pdf->Output('S');
    }
}
