<?php

declare(strict_types=1);

namespace Concilio;

trait SettingsOctoberViews
{
    private function readerSettingsFields(array $settings): void
    {
        echo '<section class="full settings-workshop" data-settings-target="Lectores QR"><h3>Horarios diarios de lectores</h3><p>Hora local de la instalación. Los lectores se habilitan en las fechas de esta edición y buscan el servicio del día automáticamente.</p>';
        $windows = $settings['reader_windows'] ?? EventReaders::DEFAULTS;
        foreach (EventReaders::DEFAULTS as $key=>$defaults) {
            $parts = explode('_',$key,2);
            $label = $key === 'attendance' ? EventReaders::MODES[$key] : EventReaders::MEALS[$parts[1]].' · '.($parts[0] === 'staff' ? 'Staff Concilio' : 'Conciliares');
            echo '<fieldset class="reader-window"><legend>'.self::e($label).'</legend>';
            $this->field('reader_'.$key.'_start','Desde',$windows[$key][0],'time',true);
            $this->field('reader_'.$key.'_end','Hasta',$windows[$key][1],'time',true);
            echo '</fieldset>';
        }
        echo '</section>';
    }
    private function settingsOctoberBlocks(array $s, array $e): void
    {
        echo '<section class="full settings-workshop" data-settings-target="Elecciones" data-election-previews><h3>Vista previa de la proyección</h3><p>Las dos vistas se actualizan al cambiar la opción. Se muestran candidaturas de ejemplo.</p><div class="election-preview"><h4>Todos los candidatos</h4><div data-election-preview="all"></div></div><div class="election-preview"><h4>Candidato individual</h4><div data-election-preview="single"></div></div></section>';
        echo '<section class="full settings-workshop" data-settings-target="Registro y pagos"><h3>Documentos solicitados</h3><p>Define cuántos documentos se solicitan y sus títulos. Los documentos anteriores permanecen en el historial.</p><input type="hidden" name="document_definitions" value="'.self::e(Kernel::json(DocumentRules::definitions($s))).'"><div data-document-editor></div><button type="button" class="secondary" data-add-document>'.Icons::html('plus').' Añadir documento</button></section>';
        $templates = MailEvents::templates($s);
        $examples = MailEvents::FIELDS;
        $examples['edicion'] = $e['title'] ?? 'Concilio Ministerial';
        $logo = !empty($s['logo']) ? '?page=file&name='.$s['logo'] : 'assets/images/logos/institucion.png';
        echo '<section class="full settings-workshop" data-settings-target="Correo"><h3>Mensajes automáticos y de administración</h3><p>El envío se realiza con la configuración SMTP de esta edición. Los recibos se adjuntan automáticamente al confirmar pagos.</p><input type="hidden" name="email_templates" value="'.self::e(Kernel::json($templates)).'"><div data-mail-editor data-examples="'.self::e(Kernel::json($examples)).'"><label>Mensaje a configurar<select data-mail-template>';
        foreach (MailEvents::LABELS as $key => $label) {
            echo '<option value="'.$key.'">'.self::e($label).'</option>';
        }echo '</select></label><div class="message-workbench"><div><label>Asunto<input data-mail-subject maxlength="190"></label><label>Mensaje<textarea data-mail-body rows="8"></textarea></label><details><summary>Campos dinámicos y ejemplos</summary><div class="mail-fields">';
        foreach ($examples as $key => $value) {
            echo '<button type="button" class="token-button" data-insert-mail-field="'.$key.'" title="'.self::e($value).'">{'.$key.'}</button>';
        }echo '</div><dl>';
        foreach ($examples as $key => $value) {
            echo '<dt>{'.$key.'}</dt><dd>'.self::e($value).'</dd>';
        }echo '</dl></details></div><div class="mail-live-preview"><div class="mail-preview-logo '.(empty($s['logo']) ? 'institution-background' : '').'"><img src="'.self::e($logo).'" alt="Logo del evento"></div><h4 data-mail-preview-subject></h4><div data-mail-preview-body></div><small>Administración · SIREC 7D</small></div></div></div></section>';
        $edition = (int)($e['id'] ?? 0);
        if ($edition) {
            $context = BadgeLayouts::context($this->k, $this->u, $edition);
            $samples = $this->k->all("SELECT r.id,p.first_name,p.last_name,COALESCE(m.com,p.clave_personal) com FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id WHERE r.edition_id=? AND r.status<>'cancelled' ORDER BY p.last_name LIMIT 2000", [$edition]);
        } else {
            $context = ['registration_id' => null,'values' => array_intersect_key($examples, BadgeLayouts::FIELDS) + ['pais' => 'México','lema' => $e['slogan'] ?? '','area' => 'Apoyo'],'images' => ['foto' => ['url' => 'assets/images/design/user-placeholder.svg','background' => 'transparent'],'qr' => ['url' => 'assets/images/design/qr-example.png','background' => '#fff'],'logo_evento' => ['url' => $logo,'background' => empty($s['logo']) ? '#142134' : 'transparent'],'logo_institucional' => ['url' => 'assets/images/logos/institucion.png','background' => '#142134']]];
            $samples = [];
        }
        $this->allPrintDesigners($s, $e, $context, $samples);
    }
}
