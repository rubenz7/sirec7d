<?php

declare(strict_types=1);

namespace Concilio;

final class PrintLayouts
{
    private static function lines(\FPDF $pdf, string $text, float $width): array
    {
        $lines = [];
        foreach (explode("\n", str_replace("\r", '', $text)) as $paragraph) {
            $line = '';
            foreach (preg_split('/ +/', $paragraph) as $word) {
                while ($word !== '' && $pdf->GetStringWidth($word) > $width) {
                    if ($line !== '') {
                        $lines[] = $line;
                        $line = '';
                    }$piece = '';
                    while ($word !== '' && $pdf->GetStringWidth($piece.$word[0]) <= $width) {
                        $piece .= $word[0];
                        $word = substr($word, 1);
                    }if ($piece === '') {
                        $piece = $word[0];
                        $word = substr($word, 1);
                    }$lines[] = $piece;
                }if ($word === '') {
                    continue;
                }$try = $line === '' ? $word : $line.' '.$word;
                if ($line !== '' && $pdf->GetStringWidth($try) > $width) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }$lines[] = $line;
        }return$lines;
    }
    public const RECEIPT_LOGO = 'assets/images/logos/institucion.png';
    public const RECEIPTS = ['receipt_payment' => 'Recibo de pago','receipt_cash' => 'Comprobante de efectivo','receipt_exempt' => 'Recibo de exención'];
    public const FIELDS = ['titulo_recibo' => 'Tipo de recibo','folio' => 'Folio','fecha' => 'Fecha de pago','concepto' => 'Concepto','referencia' => 'Referencia','importe' => 'Importe','pago' => 'Número de pago','forma_pago' => 'Forma de pago','estado_pago' => 'Estado del pago'];
    public static function fields(): array
    {
        return BadgeLayouts::FIELDS + self::FIELDS;
    }
    public static function defaults(string $slot): array
    {
        $base = ['x' => 7,'y' => 0,'w' => 86,'h' => 4,'font' => 13,'color' => '#142134','background' => 'transparent','align' => 'left','bold' => false];
        $items = [];
        $push = static function (array $item) use (&$items, $base) {
            $items[] = array_replace($base, $item);
        };
        $push(['id' => 'cabecera','kind' => 'text','text' => '','x' => 0,'y' => 0,'w' => 100,'h' => 15,'background' => '#142134']);
        $push(['id' => 'logo','kind' => 'image','image' => 'logo_institucional','x' => 7,'y' => 3,'w' => 43,'h' => 9]);
        $push(['id' => 'titulo','kind' => 'field','field' => 'titulo_recibo','x' => 56,'y' => 3,'w' => 38,'h' => 10,'font' => 14,'bold' => true,'align' => 'right','color' => '#ffffff']);
        $push(['id' => 'evento','kind' => 'field','field' => 'edicion','y' => 18,'h' => 8,'font' => 19,'bold' => true]);
        $y = 28;
        foreach (['folio' => 'FOLIO','fecha' => 'FECHA','nombre' => 'NOMBRE','com' => 'CLAVE','distrito' => 'DISTRITO / PAÍS','concepto' => 'CONCEPTO','referencia' => 'REFERENCIA','importe' => 'IMPORTE','estado_pago' => 'ESTADO','forma_pago' => 'FORMA DE PAGO'] as $field => $label) {
            $push(['id' => 'etiqueta_'.$field,'kind' => 'text','text' => $label,'y' => $y,'h' => 2.5,'font' => 10,'bold' => true,'color' => '#425774']);
            $push(['id' => $field,'kind' => 'field','field' => $field,'y' => $y + 2.8,'h' => $field === 'concepto' ? 5 : 3.8,'font' => $field === 'importe' ? 18 : 13,'bold' => $field === 'importe']);
            $y += 6.6;
        }
        $push(['id' => 'nota','kind' => 'text','text' => 'Comprobante interno, no fiscal. Los pagos pendientes requieren validación de Tesorería.','y' => 95,'h' => 4,'font' => 9,'color' => '#68788a']);
        return['width' => 139.7,'height' => 215.9,'background' => '#ffffff','items' => $items];
    }
    public static function preview(Kernel $k, array $u, int $edition, string $slot, ?int $id = null): array
    {
        Kernel::require(in_array($slot, array_merge(['badge_layout','badge_layout_staff'], array_keys(self::RECEIPTS)), true), 'Tipo de diseño inválido.');
        if (!$id) {
            $r = $k->one("SELECT id FROM registrations WHERE edition_id=? AND participant_type=? AND status<>'cancelled' ORDER BY id LIMIT 1", [$edition,$slot === 'badge_layout_staff' ? 'staff' : 'conciliar']);
            $id = $r ? (int)$r['id'] : null;
        }
        $ctx = BadgeLayouts::context($k, $u, $edition, $id);
        if ($slot === 'badge_layout_staff') {
            if ($id) {
                Kernel::require((new Registry($k))->accessible($u, $id)['participant_type'] === 'staff', 'Selecciona personal para este gafete.');
            }$ctx['values']['grado'] = 'Personal';
            $ctx['values']['asiento'] = 'No aplica';
            if (!$id) {
                $ctx['registration_id'] = null;
                $ctx['values'] = array_replace($ctx['values'], ['nombre' => 'Personal de apoyo','com' => 'STAFF0001','area' => 'Logística']);
                $ctx['images']['foto']['url'] = 'assets/images/design/user-placeholder.svg';
                $ctx['images']['qr']['url'] = 'assets/images/design/qr-example.png';
            }
        }
        if (isset(self::RECEIPTS[$slot])) {
            $ctx['images']['logo_institucional'] = ['url'=>self::RECEIPT_LOGO,'background'=>'transparent'];
            $ctx['values'] += ['titulo_recibo' => self::RECEIPTS[$slot],'folio' => 'S7D-'.$edition.'-'.($id ?? 'EJEMPLO'),'fecha' => date('d/m/Y H:i').' CDMX','concepto' => 'Inscripción al '.$ctx['values']['edicion'],'referencia' => 'DEPÓSITO 12345','importe' => '$500.00 MXN','pago' => '1','forma_pago' => $slot === 'receipt_cash' ? 'Efectivo' : 'Depósito / transferencia','estado_pago' => 'Pendiente'];
            if ($id) {
                $p = $k->one('SELECT id FROM payments WHERE registration_id=? AND fecha_eliminacion IS NULL ORDER BY id DESC LIMIT 1', [$id]);
                $mail = (new MailEvents($k))->context($id, $p ? (int)$p['id'] : null);
                $ctx['values'] = array_replace($ctx['values'], $mail['values']);
                $ctx['values']['estado_pago'] = $mail['payment'] ? View::status($mail['payment']['status']) : 'Pendiente';
                if ($mail['payment']) {
                    $ctx['values']['folio'] = 'S7D-'.$edition.'-'.$id.'-'.$mail['payment']['id'];
                    if ($slot !== 'receipt_cash') {
                        $ctx['values']['forma_pago'] = ($mail['payment']['metodo_pago'] ?? 'deposito') === 'efectivo' ? 'Efectivo' : 'Depósito / transferencia';
                    }
                }
            }if ($slot === 'receipt_exempt') {
                $ctx['values']['importe'] = '$0.00 MXN';
                $ctx['values']['estado_pago'] = 'Exento de pago';
                $ctx['values']['forma_pago'] = 'No aplica';
                $ctx['values']['referencia'] = 'No aplica';
            }
        }
        return$ctx;
    }
    public static function pdf(array $layout, array $context): string
    {
        $pdf = new \FPDF($layout['width'] > $layout['height'] ? 'L' : 'P', 'mm', [$layout['width'],$layout['height']]);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->AddPage();
        $rgb = static fn ($c) => [hexdec(substr($c, 1, 2)),hexdec(substr($c, 3, 2)),hexdec(substr($c, 5, 2))];
        $pdf->SetFillColor(...$rgb($layout['background']));
        $pdf->Rect(0, 0, $layout['width'], $layout['height'], 'F');
        foreach ($layout['items'] as $item) {
            $x = $item['x'] * $layout['width'] / 100;
            $y = $item['y'] * $layout['height'] / 100;
            $w = $item['w'] * $layout['width'] / 100;
            $h = $item['h'] * $layout['height'] / 100;
            if ($item['background'] !== 'transparent') {
                $pdf->SetFillColor(...$rgb($item['background']));
                $pdf->Rect($x, $y, $w, $h, 'F');
            }
            if ($item['kind'] === 'image') {
                $image = $context['images'][$item['image']] ?? null;
                if (!$image) {
                    continue;
                }$url = $image['url'];
                $path = null;
                if (str_starts_with($url, '?page=file&name=')) {
                    $path = Storage::path(rawurldecode(substr($url, 16)));
                } elseif (str_starts_with($url, 'assets/')) {
                    $path = dirname(__DIR__).'/public/'.$url;
                } elseif (str_starts_with($url, '?page=qr') && !empty($context['values']['com'])) {
                    $path = Badges::ensure($context['values']['com']);
                }
                if ($path && is_file($path)) {
                    if (str_ends_with($path, '.svg')) {
                        $pdf->SetFillColor(238, 242, 247);
                        $pdf->Rect($x, $y, $w, $h, 'F');
                        $pdf->SetFont('Helvetica', '', 8);
                        $pdf->SetTextColor(100, 115, 135);
                        $pdf->SetXY($x, $y + $h / 2);
                        $pdf->Cell($w, 4, 'Sin fotografia', 0, 0, 'C');
                        continue;
                    }
                    if ($image['background'] === '#142134') {
                        $pdf->SetFillColor(20, 33, 52);
                        $pdf->Rect($x, $y, $w, $h, 'F');
                    }$size = getimagesize($path);
                    if (!$size) {
                        continue;
                    }$scale = min($w / $size[0], $h / $size[1]);
                    $temporary = null;
                    $type = ($size['mime'] ?? '') === 'image/png' ? 'PNG' : 'JPG';
                    if (($size['mime'] ?? '') === 'image/webp') {
                        $temporary = tempnam(sys_get_temp_dir(), 'sirec_pdf_');
                        $gd = imagecreatefromwebp($path);
                        Kernel::require($gd !== false, 'No se pudo leer una imagen del diseño.');
                        imagealphablending($gd, false);
                        imagesavealpha($gd, true);
                        imagepng($gd, $temporary);
                        imagedestroy($gd);
                        $path = $temporary;
                        $type = 'PNG';
                    }
                    try {
                        if (($item['fit'] ?? 'contain') === 'fill') {
                            $pdf->Image($path, $x, $y, $w, $h, $type);
                        } else {
                            $pdf->Image($path, $x + ($w - $size[0] * $scale) / 2, $y + ($h - $size[1] * $scale) / 2, $size[0] * $scale, $size[1] * $scale, $type);
                        }
                    } finally {
                        if ($temporary && is_file($temporary)) {
                            unlink($temporary);
                        }
                    }
                }continue;
            }
            $value = $item['kind'] === 'field' ? ($context['values'][$item['field']] ?? '') : $item['text'];
            $text = iconv('UTF-8', 'Windows-1252//TRANSLIT', $value) ?: '';
            $font = (float)$item['font'] * .75;
            $pdf->SetFont('Helvetica', $item['bold'] ? 'B' : '', $font);
            while ($font > 6 && count(self::lines($pdf, $text, max(.5, $w - 1))) * $font * .3528 * 1.2 > $h) {
                $font -= .5;
                $pdf->SetFont('Helvetica', $item['bold'] ? 'B' : '', $font);
            }
            $pdf->SetTextColor(...$rgb($item['color']));
            $lines = self::lines($pdf, $text, max(.5, $w - 1));
            $lineHeight = $font * .3528 * 1.2;
            $maxLines = max(1, (int)floor($h / $lineHeight));
            if (count($lines) > $maxLines) {
                $lines = array_slice($lines, 0, $maxLines);
                $last = count($lines) - 1;
                while ($lines[$last] !== '' && $pdf->GetStringWidth($lines[$last].'...') > $w - 1) {
                    $lines[$last] = substr($lines[$last], 0, -1);
                }$lines[$last] .= '...';
            }
            $pdf->SetXY($x, $y + max(0, ($h - count($lines) * $lineHeight) / 2));
            $pdf->MultiCell($w, $lineHeight, implode("\n", $lines), 0, ['left' => 'L','center' => 'C','right' => 'R'][$item['align']]);
        }return$pdf->Output('S');
    }
}
