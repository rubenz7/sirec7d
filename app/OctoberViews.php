<?php

declare(strict_types=1);

namespace Concilio;

trait OctoberViews
{
    private function iconAction(string $action, int $id, array $extra, string $icon, string $title, bool $disabled = false, bool $danger = false): void
    {
        $this->form($action, 'registration', array_merge(['id' => $id], $extra));
        echo '<button type="submit" class="icon-button '.($danger ? 'danger' : 'secondary').'" title="'.self::e($title).'" aria-label="'.self::e($title).'" '.($disabled ? 'disabled' : '').'>'.Icons::html($icon).($action === 'document_approve' ? ' Validar' : '').'</button></form>';
    }
    public function registrationResults(): array
    {
        $data = (new RegistrationSearch($this->k))->list($this->u, $this->edition, $_GET);
        $rows = [];
        foreach ($data['rows'] as $r) {
            $guest = $r['tipo_persona'] === 'invitado' || $r['country'] !== 'MX';
            $state = $r['status'] === 'cancelled' ? 'cancelled' : ((int)$r['reviewed_count'] === 2 ? 'approved' : ((int)$r['reviewed_count'] ? 'in_progress' : 'pending'));
            $seat = $r['table_label'] ? '<span class="seat-value">'.Icons::html('chair').' Mesa '.self::e($r['table_label']).' / '.self::e($r['label']).'</span>' : '<button type="button" class="secondary seat-link" data-seat-picker="'.$r['id'].'">'.Icons::html('chair').' Elegir</button> <button type="button" class="secondary icon-button" data-random-seat="'.$r['id'].'" title="Asignar al azar">'.Icons::html('shuffle').'</button>';
            if ($state === 'cancelled') {
                $seat = '<span class="muted">Sin asiento · cancelado</span>';
            }
            $rows[] = ['<a class="'.(Badges::exists($r['com']) ? 'green' : 'red').'" href="?page=qr&amp;id='.$r['id'].'" title="Ver QR">'.Icons::html('qrcode').'</a> '.self::e($r['com']),'<span class="'.($r['photo'] ? 'green' : 'red').'">'.Icons::html('image').'</span> <strong>'.self::e($r['first_name'].' '.$r['last_name']).'</strong>',self::status($r['grade']),self::e($guest ? 'Invitado · '.$r['country_name'] : $r['district']),$seat,$this->stateTag($state),'$'.number_format($r['paid_total'] / 100, 2).'<br><span class="green">'.str_repeat(Icons::html('check').' ', (int)$r['paid_count']).'</span>',self::e(Refinements::local($r['created_at'], 'd/m/Y')),'<div class="row-actions"><a class="button secondary" href="'.self::e($this->url('registration', ['id' => $r['id']])).'" title="Abrir expediente">'.Icons::html('folder-open').'</a><button type="button" class="secondary" data-registration-edit="'.$r['id'].'" title="Editar">'.Icons::html('pen-to-square').'</button><button type="button" class="secondary danger" data-registration-cancel="'.$r['id'].'" title="Eliminar inscripción">'.Icons::html('trash-can').'</button></div>'];
        }
        ob_start();
        $this->table(['COM / QR','Nombre','Grado','Distrito / país','Asiento','Estado','Pago / abonos','Fecha','Acciones'], $rows, false);
        $data['html'] = ob_get_clean();
        unset($data['rows']);
        return$data;
    }
    private function registrationsOctober(): void
    {
        Auth::demand($this->u, 'registrations');
        $this->requireEvent();
        $this->start('Conciliares', 'Registro de participantes en esta edición del Concilio Ministerial.');
        if (Auth::can($this->u, 'seats')) {
            echo '<div class="section-action">';
            $this->link('seats', 'Administrar bloqueo de asientos', [], 'button secondary');
            echo '</div>';
        }
        $registrationNotice = Events::registrationNotice($this->event);
        echo '<section class="card"><div class="registration-toolbar"><form class="filter-line" method="get" data-registrations-filter><input type="hidden" name="page" value="registrations"><input type="hidden" name="edition" value="'.$this->edition.'">';
        $this->field('q', 'Nombre o COM', $_GET['q'] ?? '');
        $this->select('grade', 'Grado', ['' => 'Todos','invitado' => 'Invitado'] + self::$gradeNames, $_GET['grade'] ?? '');
        $this->select('district', 'Distrito', ['' => 'Todos'] + Districts::options(), $_GET['district'] ?? '');
        $this->select('participation_kind', 'Tipo', ['' => 'Todos','general' => 'General','courtesy' => 'Cortesía','guest' => 'Invitado'], $_GET['participation_kind'] ?? '');
        echo '<button type="button" class="secondary" data-clear-registrations>Ver lista</button></form><button type="button" class="new-conciliar" data-open-dialog="enrollment-dialog" '.($registrationNotice !== null ? 'disabled aria-describedby="registration-window"' : '').'>'.Icons::html('user-plus').' Nuevo conciliar</button></div>';
        if ($registrationNotice !== null) echo '<p id="registration-window" class="notice">'.self::e($registrationNotice).'</p>';
        $data = $this->registrationResults();
        echo '<div class="list-summary"><strong data-registration-total>Total de registros: '.$data['total'].'</strong><label>Filas<select data-registration-size><option>25</option><option>50</option><option>100</option></select></label></div><div data-registration-results>'.$data['html'].'</div><nav class="pagination" data-registration-pages data-page="'.$data['page'].'" data-pages="'.$data['pages'].'"></nav><p data-registration-error role="alert" class="notice error" hidden></p></section>';
        echo '<dialog id="enrollment-dialog" class="wide-dialog"><header><h2>Nuevo conciliar</h2><button type="button" class="secondary" data-close-dialog aria-label="Cerrar">'.Icons::html('xmark').'</button></header>';
        if ($registrationNotice === null) $this->enrollmentForm();
        echo '</dialog>';
        $this->seatDialog();
        $this->end();
    }
    private function seatDialog(): void
    {
        echo '<dialog id="seat-picker-dialog" class="wide-dialog"><header><h2>Seleccionar asiento</h2><button type="button" class="secondary" data-close-dialog>Cerrar</button></header><div data-seat-content></div></dialog>';
    }
    private function recordOctober(): void
    {
        Kernel::require($this->u['role'] === 'user' || Auth::can($this->u, 'registrations') || Auth::can($this->u, 'payments'), 'Sin permiso para expedientes.', 403);
        $r = $this->c->registry->accessible($this->u, (int)($_GET['id'] ?? 0));
        $this->edition = (int)$r['edition_id'];
        $this->event = $this->c->events->edition($this->edition);
        if ($r['participant_type'] === 'staff') {
            $this->staffRecord($r);
            return;
        }
        $contact = $this->k->one('SELECT email,phone,tipo_persona FROM persons WHERE id=?', [$r['person_id']]);
        $state = (new Refinements($this->k))->state($r);
        $guest = $contact['tipo_persona'] === 'invitado';
        $manage = $this->u['role'] === 'user' || Auth::can($this->u, 'registrations');
        $photo = $r['photo'] ? '?page=file&name='.$r['photo'] : 'assets/images/design/user-placeholder.svg';
        $this->start($r['first_name'].' '.$r['last_name'], 'Expediente · '.$r['com']);
        $this->participantAccessPanel($r);
        if (Auth::can($this->u, 'elections') && $this->u['district'] === null && !$guest) {
            echo '<section class="card"><h2>Derecho de voto</h2><p>Esta decisión afecta únicamente a las rondas que se abran después del cambio. Las rondas existentes conservan su padrón.</p>';
            $this->form('voter_restriction', 'registration', ['id'=>$r['id']]);
            $this->check('restricted', 'No permitir voto en esta edición', (bool)($r['voto_prohibido'] ?? false));
            $this->field('reason', 'Motivo de la restricción o de su levantamiento', $r['motivo_voto_prohibido'] ?? '', 'textarea', true);
            $this->submit('Guardar derecho de voto');
            echo '</section>';
        }
        if (!empty(json_decode($r['snapshot'], true)['prueba_votacion'])) {
            echo '<p class="notice">Inscripción creada para pruebas de votación. La aprobación fue autorizada para pruebas; no acredita pago ni asistencia.</p>';
        }
        echo '<section class="card record-header" data-record-id="'.$r['id'].'" data-record-name="'.self::e($r['first_name'].' '.$r['last_name']).'" data-record-com="'.self::e($r['com']).'" data-record-photo="'.self::e($photo).'"><div class="record-person"><div class="record-photo-wrap status-'.$state.'"><img class="record-photo" src="'.self::e($photo).'" alt="Fotografía del conciliar">';
        if ($manage) {
            echo '<button type="button" class="text-action" data-open-dialog="photo-dialog">Actualizar fotografía</button>';
        }echo '</div><div class="record-overview"><h2>'.self::status($r['grade']).'</h2>'.$this->stateTag($state).'<p>'.self::e(($r['district'] ? 'Distrito '.$r['district'].' · ' : '').$r['country_name']).'</p><p>'.Icons::html('envelope').' '.self::e($contact['email'] ?: 'Sin correo').'<br>'.Icons::html('phone').' '.self::e($contact['phone'] ?: 'Sin teléfono').'</p><p>Tipo: <strong>'.($guest ? 'Invitado' : ($r['courtesy'] ? 'Cortesía' : 'General')).'</strong> · Inscripción: <strong>$'.number_format($r['cost_cents'] / 100, 2).'</strong></p>';
        $seat = $this->reads->one('assigned_seat', [$r['id']]);
        if ($seat) {
            echo '<span class="seat-value">'.Icons::html('chair').' Mesa '.self::e($seat['table_label']).' / Asiento '.self::e($seat['label']).'</span>';
        } elseif (Auth::assignSeats($this->u)) {
            echo '<button type="button" class="secondary seat-link" data-seat-picker="'.$r['id'].'">'.Icons::html('chair').' Elegir asiento</button> <button type="button" class="secondary seat-link" data-random-seat="'.$r['id'].'">'.Icons::html('shuffle').' Al azar</button>';
        }
        echo '</div></div><div class="record-qr"><a href="?page=qr&amp;id='.$r['id'].'"><img class="qr-image" src="?page=qr&amp;id='.$r['id'].'" alt="QR de acreditación"></a><strong>'.self::e($r['com']).'</strong>';
        if (!Badges::exists($r['com'])) {
            $this->form('qr', 'registration', ['id' => $r['id']]);
            $this->submit('Generar QR faltante');
        }echo '</div></section>';
        if (Auth::can($this->u, 'registrations')) {
            echo '<details class="card admin-change"><summary>Cambio administrativo</summary><div class="admin-toolbar">';
            $this->form('status', 'registration', ['id' => $r['id']]);
            $states = ['pending' => 'Pendiente','approved' => 'Aprobado','cancelled' => 'Cancelado'];
            if ($state === 'in_progress') {
                $states = ['in_progress' => 'En proceso'] + $states;
            }$this->select('status', 'Estado', $states, $state);
            $this->submit('Actualizar estado');
            $this->form('registration_refresh', 'registration', ['id' => $r['id']]);
            echo '<div class="form-actions"><button type="submit" class="secondary">Actualizar datos desde directorio</button></div></form></div><small>En proceso y Aprobado se determinan por las validaciones. Administración nacional puede reabrirlas; los sobreveedores no.</small></details>';
        }
        echo '<section class="card"><div class="section-heading"><h2>Pagos</h2>';
        if ((int)$r['cost_cents'] > 0 && ($this->u['role'] === 'user' || Auth::can($this->u, 'payments'))) {
            echo '<button type="button" class="small-action" data-open-dialog="payment-dialog">'.Icons::html('plus').' Registrar nuevo pago</button>';
        }echo '</div>';
        if (!(int)$r['cost_cents']) {
            echo '<p class="notice success"><strong>'.($guest ? 'INVITADO — EXENTO DE PAGO' : 'PARTICIPACIÓN EXENTA DE PAGO').'</strong></p><a class="button secondary" href="?page=payment_receipt&amp;id='.$r['id'].'&amp;payment_id=0">'.Icons::html('file-pdf').' Recibo de exención</a>';
        }
        $rows = [];
        foreach ($this->reads->all('registration_payments', [$r['id']]) as $p) {
            $number = (int)$p['payment_number'];
            ob_start();
            if (Auth::can($this->u, 'payments') && ($p['status'] === 'pending' || $this->u['role'] === 'superadmin')) {
                $this->form('confirm', 'registration', ['id' => $r['id'],'payment_id' => $p['id'],'_payment_number' => $number,'_payment_amount' => number_format($p['amount_cents'] / 100, 2)]);
                $options = ['confirmed' => 'Confirmar','rejected' => 'Rechazar'];
                if ($this->u['role'] === 'superadmin') {
                    $options['pending'] = 'Volver a pendiente';
                }$this->select('status', 'Revisión', $options, $p['status'] === 'pending' ? 'confirmed' : $p['status']);
                echo '<button type="submit" class="small-action">Aplicar</button></form>';
            }$review = ob_get_clean();
            $proof = $p['receipt'] ? '<a href="?page=file&amp;name='.self::e($p['receipt']).'" target="_blank" rel="noopener">'.Icons::html('eye').' Ver comprobante</a>' : 'Sin comprobante';
            ob_start();
            echo '<a href="?page=payment_receipt&amp;id='.$r['id'].'&amp;payment_id='.$p['id'].'" class="icon-button secondary" title="Descargar recibo">'.Icons::html('file-pdf').'</a>';
            if (Auth::can($this->u, 'payments') || Auth::can($this->u, 'registrations')) {
                $this->iconAction('mail_receipt', (int)$r['id'], ['payment_id' => $p['id']], 'envelope', 'Enviar recibo por correo', !filter_var($contact['email'], FILTER_VALIDATE_EMAIL));
            }$receipt = ob_get_clean();
            ob_start();
            if (Auth::can($this->u, 'payments')) {
                $this->iconAction('receipt_remove', (int)$r['id'], ['payment_id' => $p['id'],'_payment_number' => $number,'_payment_amount' => number_format($p['amount_cents'] / 100, 2)], 'trash-can', 'Eliminar pago y comprobante', $p['status'] !== 'pending' && $this->u['role'] !== 'superadmin', true);
            }$remove = ob_get_clean();
            $rows[] = [(string)$number,self::e(Refinements::local($p['created_at'])),'$'.number_format($p['amount_cents'] / 100, 2),self::e($p['reference']),$this->stateTag($p['status']),$proof,$review,'<div class="row-actions">'.$receipt.'</div>',$remove];
        }
        $this->table(['Pago','Fecha CDMX','Importe','Referencia','Estado','Comprobante','Revisar','Recibo','Eliminar'], $rows);
        echo '</section>';
        $this->documentsOctober($r);
        $this->reviewsOctober($r);
        if ($this->u['role'] !== 'user' || !empty($this->event['settings']['participant_attendance_meals'])) {
            echo '<section class="card"><h2>Asistencia y comidas</h2>';
            $rows = [];
            foreach ($this->reads->all('registration_attendance', [$r['id']]) as $a) {
                $rows[] = [self::e($a['attended_on']),'Asistencia',self::e(Refinements::local($a['created_at']))];
            }foreach ($this->reads->all('registration_meals', [$r['id']]) as $a) {
                $rows[] = [self::e(Refinements::local($a['created_at'], 'd/m/Y')),self::e($a['title']),self::e(Refinements::local($a['created_at']))];
            }$this->table(['Día','Registro','Hora CDMX'], $rows);
            echo '</section>';
        }
        echo '<div class="record-bottom-actions">';
        if ($this->u['role'] !== 'user' || !empty($this->event['settings']['participant_print_badge'])) {
            $this->link('badge', 'Imprimir acreditación', ['id' => $r['id']]);
        }
        if ($this->u['role'] !== 'user' && (Auth::can($this->u, 'registrations') || Auth::can($this->u, 'payments'))) {
            echo '<button type="button" class="secondary" data-open-dialog="message-dialog">'.Icons::html('envelope').' Enviar mensaje</button>';
        }echo '</div>';
        if ($manage) {
            echo '<dialog id="photo-dialog" class="operation-dialog" data-photo-editor><header><h2>Actualizar fotografía</h2></header>';
            $this->form('photo', 'registration', ['id' => $r['id']]);
            echo '<img data-profile-photo-preview data-original-src="'.self::e($photo).'" class="photo-preview full" src="'.self::e($photo).'" alt="Vista previa">';
            $this->field('photo', 'Cargar nueva fotografía', '', 'file', true);
            echo '<div class="form-actions"><button type="submit">Guardar fotografía</button><button type="button" class="secondary" data-close-dialog>Cancelar</button></div></form></dialog>';
        }
        if ((int)$r['cost_cents'] > 0 && ($this->u['role'] === 'user' || Auth::can($this->u, 'payments'))) {
            echo '<dialog id="payment-dialog" class="operation-dialog"><header><h2>Registrar nuevo pago</h2></header>';
            $this->form('pay', 'registration', ['id' => $r['id'],'request_key' => bin2hex(random_bytes(20))]);
            $this->select('payment_method', 'Forma de pago', ['deposito' => 'Depósito / transferencia','efectivo' => 'Efectivo']);
            $this->field('amount', 'Importe (pesos enteros)', '', required:true);
            $this->field('reference', 'Referencia', '', required:true);
            $this->field('receipt', 'Comprobante JPG, PNG o PDF · menos de 4 MB', '', 'file');
            echo '<p class="full cash-payment-info" hidden>Se generará un comprobante PDF de pago en efectivo. Tesorería deberá validarlo.</p><div class="form-actions"><button type="submit">Registrar pago</button><button type="button" class="secondary" data-close-dialog>Cancelar</button></div></form></dialog>';
        }
        if ($this->u['role'] !== 'user') {
            echo '<dialog id="message-dialog" class="operation-dialog"><header><h2>Mensaje de administración</h2></header>';
            $this->form('admin_message', 'registration', ['id' => $r['id']]);
            $t = MailEvents::templates($this->event['settings'])['administration'];
            $this->field('mail_subject', 'Asunto', $t['subject'], required:true);
            $this->field('mail_body', 'Mensaje', $t['body'], 'textarea', true);
            $ctx = (new MailEvents($this->k))->context((int)$r['id']);
            $logo = $this->event['settings']['logo'] ?? null;
            echo '<section class="full" data-manual-mail-preview data-examples="'.self::e(Kernel::json($ctx['values'])).'"><details><summary>Campos dinámicos y ejemplos</summary><dl>';
            foreach ($ctx['values'] as $key => $example) {
                echo '<dt>{'.$key.'}</dt><dd>'.self::e($example).'</dd>';
            }echo '</dl></details><div class="mail-live-preview"><div class="mail-preview-logo '.(!$logo ? 'institution-background' : '').'"><img alt="Logo del evento" src="'.self::e($logo ? '?page=file&name='.$logo : 'assets/images/logos/institucion.png').'"></div><h4 data-mail-preview-subject></h4><div data-mail-preview-body></div></div></section>';
            echo '<p class="full">Destinatario: '.self::e($contact['email'] ?: 'Sin correo registrado').'</p><div class="form-actions"><button type="submit">Enviar mensaje</button><button type="button" class="secondary" data-close-dialog>Cancelar</button></div></form></dialog>';
        }
        $this->seatDialog();
        $this->end();
    }
    private function documentsOctober(array $r): void
    {
        echo '<section class="card"><h2>Documentos de inscripción</h2>';
        $rows = [];
        $modals = '';
        $manage = $this->u['role'] === 'user' || Auth::can($this->u, 'registrations');
        foreach (DocumentRules::definitions($this->event['settings']) as $def) {
            $d = $this->k->one('SELECT * FROM registration_documents WHERE registration_id=? AND kind=? AND fecha_eliminacion IS NULL', [$r['id'],$def['id']]);
            ob_start();
            if ($d) {
                echo '<a class="secondary" href="?page=file&amp;name='.self::e($d['filename']).'" target="_blank" rel="noopener" title="Abrir documento">'.Icons::html('eye').' Abrir documento</a>';
                if (Auth::can($this->u, 'registrations')) {
                    $this->iconAction('document_approve', (int)$r['id'], ['document_id' => $d['id'],'_document_title' => $def['title']], 'circle-check', $d['approved'] ? 'Documento validado' : 'Validar documento', (bool)$d['approved']);
                }
                if (Auth::can($this->u, 'registrations')) {
                    $this->iconAction('document_remove', (int)$r['id'], ['document_id' => $d['id'],'_document_title' => $def['title']], 'trash-can', 'Eliminar documento', (bool)$d['approved'] && $this->u['role'] !== 'superadmin', true);
                }
            } elseif ($manage) {
                echo '<button type="button" class="secondary" data-open-dialog="upload-'.$def['id'].'" title="Cargar documento">'.Icons::html('upload').' Cargar documento</button>';
                ob_start();
                echo '<dialog class="operation-dialog" id="upload-'.$def['id'].'"><h2>'.self::e($def['title']).'</h2>';
                $this->form('document', 'registration', ['id' => $r['id'],'kind' => $def['id']]);
                $this->field('document', 'Seleccionar archivo', '', 'file', true);
                echo '<div class="form-actions"><button type="submit">Cargar documento</button><button type="button" class="secondary" data-close-dialog>Cancelar</button></div></form></dialog>';
                $modals .= ob_get_clean();
            }$actions = ob_get_clean();
            $name = $d ? ($d['nombre_original'] ?: $def['title'].'.'.pathinfo($d['filename'], PATHINFO_EXTENSION)) : 'Pendiente de carga';
            $status = $d ? ($d['approved'] ? 'approved' : 'in_progress') : 'pending';
            $nameHtml = $d ? '<a href="?page=file&amp;name='.self::e($d['filename']).'" target="_blank" rel="noopener">'.self::e($name).'</a>' : self::e($name);
            $rows[] = ['<strong>'.self::e($def['title']).'</strong><small class="document-file">'.$nameHtml.'</small>'.$this->stateTag($status),'<div class="row-actions">'.$actions.'</div>'];
        }
        $this->table(['Documento','Acciones'], $rows, false);
        echo '</section>'.$modals;
    }
    private function reviewsOctober(array $r): void
    {
        echo '<section class="card"><h2>Validaciones de Secretaría y Tesorería</h2><div class="review-panels">';
        foreach (['secretariat' => 'SECRETARÍA','treasury' => 'TESORERÍA'] as $area => $label) {
            $v = $this->k->one('SELECT * FROM registration_reviews WHERE registration_id=? AND area=?', [$r['id'],$area]);
            echo '<article><h3>'.$label.'</h3><p>'.($v && $v['approved'] ? '<strong class="approved-text">APROBADA</strong>' : '<strong class="progress-text">EN PROCESO</strong>').'</p>';
            if ($v) {
                echo '<small>'.self::e(Refinements::local($v['reviewed_at'])).' CDMX</small>';
            }if (Auth::can($this->u, $area)) {
                $this->form('review', 'registration', ['id' => $r['id'],'area' => $area]);
                $approved = $v && (bool)$v['approved'];
                echo '<input type="hidden" name="approved" value="'.($approved ? '0' : '1').'"><div class="form-actions"><button type="submit" '.($approved && $this->u['role'] !== 'superadmin' ? 'disabled title="Sólo el superadministrador puede reabrir una validación"' : '').'>'.($approved ? 'Volver a En proceso' : 'Validar').'</button></div></form>';
            }echo '</article>';
        }echo '</div></section>';
    }
    private function accountOctober(): void
    {
        $p = (new AccountProfile($this->k))->data($this->u);
        $this->start('Mi cuenta', 'Datos personales y seguridad de acceso.');
        echo '<section class="card account-profile">';
        $this->form('profile', 'account');
        if ($this->u['role'] === 'superadmin') {
            $this->field('profile_name', 'Nombre completo', $p['nombre']);
            $this->field('profile_address', 'Dirección', $p['direccion']);
            $this->field('profile_position', 'Cargo', $p['cargo']);
        } else {
            echo '<div class="full profile-details"><h2>'.self::e($p['nombre']).'</h2><p>'.self::e($p['direccion'] ?: 'Dirección no registrada').'</p><strong>'.self::e($p['cargo']).'</strong></div>';
        }$this->field('profile_phone', 'Teléfono', $p['telefono']);
        $this->field('profile_email', 'Correo electrónico', $p['correo'], 'email');
        $this->submit('Guardar datos de contacto');
        echo '<div class="account-security"><button type="button" class="secondary" data-open-dialog="password-dialog">'.Icons::html('key').' Cambiar contraseña</button>';
        $this->form('logout', 'login');
        $this->submit('Cerrar sesión');
        echo '</div></section><dialog id="password-dialog" class="operation-dialog" '.(!empty($this->u['must_reset']) ? 'data-open-on-load' : '').'><h2>Cambiar contraseña</h2>';
        $this->form('password', 'account');
        $this->field('current', 'Contraseña actual', '', 'password', true);
        $this->field('password', 'Nueva contraseña (mínimo 8 caracteres)', '', 'password', true);
        $this->field('password_confirm', 'Confirmar contraseña', '', 'password', true);
        echo '<div class="form-actions"><button type="submit">Guardar contraseña</button><button type="button" class="secondary" data-close-dialog>Cancelar</button></div></form></dialog>';
        $this->end();
    }
    private function badgeOctober(): void
    {
        $r = $this->c->registry->accessible($this->u, (int)($_GET['id'] ?? 0));
        $this->edition = (int)$r['edition_id'];
        $this->event = $this->c->events->edition($this->edition);
        Kernel::require($this->u['role'] !== 'user' || !empty($this->event['settings']['participant_print_badge']), 'La impresión de acreditaciones no está habilitada para conciliares.', 403);
        $slot = $r['participant_type'] === 'staff' ? 'badge_layout_staff' : 'badge_layout';
        $layout = BadgeLayouts::layout($this->event['settings'], $slot);
        $data = BadgeLayouts::context($this->k, $this->u, $this->edition, (int)$r['id']);
        $this->start('Acreditación', $this->event['title']);
        echo '<button type="button" data-print>Imprimir acreditación</button><section class="badge-print-sheet">'.BadgeLayouts::html($layout, $data).'</section><link rel="stylesheet" href="?page=badge_style&amp;edition='.$this->edition.'&amp;slot='.$slot.'">';
        $this->end();
    }
}
