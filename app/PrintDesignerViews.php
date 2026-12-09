<?php

declare(strict_types=1);

namespace Concilio;

trait PrintDesignerViews
{
    private function renderPrintDesigner(array $s, array $e, array $context, array $samples, string $slot, string $title, array $fields): void
    {
        $edition = (int)($e['id'] ?? 0);
        $layout = $s[$slot] ?? (isset(PrintLayouts::RECEIPTS[$slot]) ? PrintLayouts::defaults($slot) : BadgeLayouts::layout($s, $slot));
        $assets = $s['badge_assets'] ?? [];
        echo '<section class="full settings-workshop" data-settings-target="'.(isset(PrintLayouts::RECEIPTS[$slot]) ? 'Recibos' : 'Acreditación').'"><h3>'.self::e($title).'</h3><p>Arrastra los elementos sobre la vista previa. Ajusta medidas, textos, imágenes y campos dinámicos; guarda los ajustes para aplicar el diseño a esta edición.</p><input type="hidden" name="'.$slot.'" data-print-layout value="'.self::e(Kernel::json($layout)).'"><div data-badge-designer data-slot="'.$slot.'" data-edition="'.$edition.'" data-context="'.self::e(Kernel::json($context)).'" data-assets="'.self::e(Kernel::json($assets)).'"><div class="badge-designer-options"><label>Ancho (mm)<input type="number" min="50" max="210" step="any" data-badge-width value="'.$layout['width'].'"></label><label>Alto (mm)<input type="number" min="60" max="297" step="any" data-badge-height value="'.$layout['height'].'"></label><label>Fondo<input type="color" data-badge-background value="'.$layout['background'].'"></label><label>Participante para vista previa<select data-badge-sample>';
        if (!$samples) {
            echo '<option value="">Datos de ejemplo (sin participantes)</option>';
        }foreach ($samples as $r) {
            echo '<option value="'.$r['id'].'" '.((int)$context['registration_id'] === (int)$r['id'] ? 'selected' : '').'>'.self::e($r['com'].' · '.$r['first_name'].' '.$r['last_name']).'</option>';
        }echo '</select></label></div><div class="badge-design-workbench"><div class="badge-stage-wrap" data-badge-stage></div><aside class="badge-design-tools"><div class="design-add"><button type="button" class="secondary" data-add-badge="field">Campo dinámico</button><button type="button" class="secondary" data-add-badge="text">Texto</button><button type="button" class="secondary" data-add-badge="image">Imagen / QR</button><button type="button" class="secondary" data-add-badge="background">Imagen de fondo</button></div><label>Elementos<select data-badge-items size="7"></select></label><div data-badge-properties hidden><label data-property-text>Texto<textarea data-badge-prop="text" rows="2"></textarea></label><label data-property-field>Campo<select data-badge-prop="field">';
        foreach ($fields as $key => $label) {
            echo '<option value="'.$key.'">'.$label.'</option>';
        }echo '</select></label><label data-property-image>Imagen<select data-badge-prop="image">';
        foreach (BadgeLayouts::IMAGES as $key => $label) {
            echo '<option value="'.$key.'">'.$label.'</option>';
        }foreach ($assets as $a) {
            echo '<option value="'.self::e($a['file']).'">'.self::e($a['title']).'</option>';
        }echo '</select></label><div class="design-coordinates">';
        foreach (['x' => 'Izquierda (%)','y' => 'Arriba (%)','w' => 'Ancho (%)','h' => 'Alto (%)','font' => 'Tamaño de letra'] as $key => $label) {
            echo '<label>'.$label.'<input type="number" step="any" data-badge-prop="'.$key.'"></label>';
        }echo '<label>Color<input type="color" data-badge-prop="color"></label></div><label>Ajuste de imagen<select data-badge-prop="fit"><option value="contain">Contener</option><option value="fill">Estirar</option></select></label><label>Alineación<select data-badge-prop="align"><option value="left">Izquierda</option><option value="center">Centro</option><option value="right">Derecha</option></select></label><label class="check"><input type="checkbox" data-badge-prop="bold">Negritas</label><div class="row-actions"><button type="button" class="secondary" data-badge-up>Subir capa</button><button type="button" class="secondary" data-badge-back>Enviar al fondo</button><button type="button" class="danger secondary" data-badge-remove>Quitar elemento</button></div></div><label>Subir imagen del diseño<input type="file" data-badge-upload accept="image/jpeg,image/png,image/webp" '.(!$edition ? 'disabled' : '').'></label><small>'.(!$edition ? 'Crea primero la edición para cargar imágenes.' : 'La imagen se guarda como recurso de esta edición.').'</small><p class="notice error" data-badge-error hidden></p></aside></div></div></section>';

    }
    private function allPrintDesigners(array $s, array $e, array $context, array $samples): void
    {
        foreach (['badge_layout' => 'Acreditación de conciliares','badge_layout_staff' => 'Gafete de personal'] + PrintLayouts::RECEIPTS as $slot => $title) {
            $list = $samples;
            $ctx = $context;
            if (!empty($e['id'])) {
                if ($slot === 'badge_layout_staff') {
                    $list = $this->k->all("SELECT r.id,p.first_name,p.last_name,p.clave_personal com FROM registrations r JOIN persons p ON p.id=r.person_id WHERE r.edition_id=? AND r.participant_type='staff' AND r.status<>'cancelled' ORDER BY p.last_name", [$e['id']]);
                }$ctx = PrintLayouts::preview($this->k, $this->u, (int)$e['id'], $slot);
            } else {
                $ctx['values'] += ['titulo_recibo' => $title,'folio' => 'S7D-EJEMPLO','fecha' => date('d/m/Y'),'concepto' => 'Inscripción al Concilio','referencia' => 'DEPÓSITO 12345','importe' => '$500.00 MXN','pago' => '1','forma_pago' => 'Efectivo','estado_pago' => 'Pendiente'];
                if ($slot === 'badge_layout_staff') {
                    $ctx['values']['grado'] = 'Personal';
                }
            }
            if (isset(PrintLayouts::RECEIPTS[$slot])) $ctx['images']['logo_institucional'] = ['url'=>PrintLayouts::RECEIPT_LOGO,'background'=>'transparent'];
            $this->renderPrintDesigner($s, $e, $ctx, $list, $slot, $title, isset(PrintLayouts::RECEIPTS[$slot]) ? PrintLayouts::fields() : BadgeLayouts::FIELDS);
        }
    }
}
