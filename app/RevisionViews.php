<?php

declare(strict_types=1);

namespace Concilio;

trait RevisionViews
{
    public function seatPickerFragment(int $id): string
    {
        Kernel::require($this->u !== null && Auth::assignSeats($this->u), 'Sin permiso.', 403);
        $r = $this->c->registry->accessible($this->u, $id);
        Kernel::require($r['participant_type'] === 'conciliar', 'El personal no tiene asiento.');
        $this->edition = (int)$r['edition_id'];
        $this->event = $this->c->events->edition($this->edition);
        ob_start();
        $this->referenceSeatMap($r, true);
        return ob_get_clean();
    }
    private function quorumPage(): void
    {
        Auth::demand($this->u, 'quorum');
        $this->requireEvent();
        $day = (string)($_GET['date'] ?? date('Y-m-d'));
        $state = (new Revisions($this->k))->quorum($this->u, $this->edition, $day);
        $this->start('Mesa conciliar', 'Asistencia diaria y quórum · actualización automática cada 2 segundos.');
        echo '<section class="card"><form method="get" class="filter-line"><input type="hidden" name="page" value="quorum"><input type="hidden" name="edition" value="'.$this->edition.'">';
        $this->field('date', 'Día a consultar', $day, 'date', true);
        echo '<button>Consultar</button></form></section>';
        echo '<div id="quorum-screen" data-edition="'.$this->edition.'" data-day="'.self::e($day).'"><div class="stats"><article class="stat"><span>Asistencia esperada</span><strong data-quorum-expected>'.$state['expected'].'</strong><small>Conciliares aprobados</small></article><article class="stat"><span>Asistentes para quórum</span><strong data-quorum-attended>'.$state['attended'].'</strong><small>Ministros'.(!empty($this->event['settings']['quorum_deacons']) ? ' y diáconos' : '').'</small></article><article class="stat"><span>Mínimo de quórum</span><strong data-quorum-minimum>'.$state['minimum'].'</strong><small>Configurable por edición</small></article></div><section class="quorum-signal '.self::e($state['signal']).'" data-quorum-signal role="status"><strong data-quorum-percentage>'.($state['percentage'] === null ? 'Configurar mínimo' : number_format($state['percentage'], 2).'%').'</strong><span data-quorum-label>'.self::e(['verde' => 'Quórum alcanzado','amarillo' => 'Cerca del quórum','rojo' => 'Quórum insuficiente','sin_configurar' => 'No se ha definido el quórum'][$state['signal']]).'</span></section><p data-quorum-updated>Última actualización: '.self::e($state['updated']).'</p><section class="card"><h2>Asistentes por hora de acceso</h2><div class="list-summary"><strong data-directory-total>Total de registros: …</strong></div><div class="table-wrap" data-server-list><table><thead><tr><th>Hora</th><th>COM / clave</th><th>Nombre</th><th>Grado</th><th>Distrito</th></tr></thead><tbody data-quorum-rows>';
        foreach ($state['rows'] as $r) {
            echo '<tr><td>'.self::e((new \DateTimeImmutable($r['created_at'], new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($this->k->config['timezone']))->format('H:i:s')).'</td><td>'.self::e($r['com']).'</td><td>'.self::e($r['first_name'].' '.$r['last_name']).'</td><td>'.self::status($r['grade']).'</td><td>'.self::e($r['district']).'</td></tr>';
        }
        echo '</tbody></table></div></section></div>';
        $this->end();
    }
    private function areaPage(): void
    {
        Auth::demand($this->u, 'registrations');
        Kernel::require($this->u['district'] === null, 'Requiere alcance nacional.', 403);
        $this->start('Áreas y funciones', 'Catálogo de responsabilidades del personal de apoyo.');
        $id = (int)($_GET['edit'] ?? 0);
        $edit = $id ? $this->k->one('SELECT * FROM areas_personal WHERE id=? AND fecha_eliminacion IS NULL', [$id]) : [];
        Kernel::require(!$id || $edit !== null, 'Área no encontrada.', 404);
        echo '<section class="card">';
        $this->form('area_personal', 'areas', ['id' => $id]);
        $this->field('nombre', 'Nombre del área', $edit['nombre'] ?? '', required:true);
        $this->field('descripcion', 'Descripción', $edit['description'] ?? '');
        $this->check('activo', 'Área activa', (bool)($edit['active'] ?? true));
        $this->submit();
        echo '</section>';
        $this->catalogPanel('areas');
        $this->end();
    }
    private function personnelPage(): void
    {
        Auth::demand($this->u, 'registrations');
        Kernel::require($this->u['district'] === null, 'Requiere alcance nacional.', 403);
        $this->requireEvent();
        $this->start('Personal', 'Voluntarios del evento · clave propia y QR permanente.');
        $this->link('areas', 'Administrar áreas y funciones');
        $this->link('personnel', isset($_GET['archived']) ? 'Ver equipo activo' : 'Ver personal retirado', isset($_GET['archived']) ? [] : ['archived' => 1]);
        $id = (int)($_GET['edit'] ?? 0);
        $edit = $id ? $this->c->registry->accessible($this->u, $id, true) : [];
        Kernel::require(!$id || $edit['participant_type'] === 'staff' && (int)$edit['edition_id'] === $this->edition, 'Personal fuera de alcance.', 403);
        $contact = $id ? $this->k->one('SELECT phone,email FROM persons WHERE id=?', [$edit['person_id']]) : [];
        echo '<section class="card"><h2>'.($id ? 'Editar personal' : 'Agregar personal').'</h2>';
        $this->form('personnel', 'personnel', ['id' => $id]);
        if (!$id) {
            $staffOptions = ['' => 'Nuevo voluntario'];
            foreach ($this->k->all("SELECT id,clave_personal,first_name,last_name FROM persons WHERE tipo_persona='personal' ORDER BY last_name") as $p) {
                $staffOptions[$p['id']] = $p['clave_personal'].' · '.$p['first_name'].' '.$p['last_name'];
            }$this->select('person_id', 'Reutilizar voluntario de otra edición (opcional)', $staffOptions);
        }
        foreach (['first_name' => 'Nombre(s)','last_name' => 'Apellidos','email' => 'Correo','phone' => 'Teléfono'] as $name => $label) {
            $this->field($name, $label, $edit[$name] ?? $contact[$name] ?? '', $name === 'email' ? 'email' : 'text', in_array($name, ['first_name','last_name'], true));
        }
        $areas = ['' => 'Seleccionar área'];
        foreach ($this->k->all('SELECT * FROM areas_personal WHERE activo=1 AND fecha_eliminacion IS NULL ORDER BY nombre') as $area) {
            $areas[$area['id']] = $area['nombre'];
        }$this->select('area_personal_id', 'Área o función', $areas, $edit['area_personal_id'] ?? '');
        $this->field('photo', 'Fotografía (opcional)', '', 'file');
        if ($this->u['role'] === 'superadmin') {
            echo '<div class="full"><h3>Cuenta de lector opcional</h3><p>La clave STAFF identifica al voluntario; el acceso al lector requiere además usuario y contraseña.</p></div>';
            $this->field('operator_username', 'Usuario del operador');
            $this->field('operator_password', 'Contraseña temporal (8 caracteres mínimo)', '', 'password');
            foreach (['scan_attendance' => 'Asistencia','scan_conciliar' => 'Comidas de conciliares','scan_staff' => 'Comidas de personal'] as $cap => $label) {
                $this->check($cap, $label);
            }
        }
        $this->submit();
        echo '</section>';
        $this->catalogPanel('personnel');
        $this->end();
    }
    private function staffRecord(array $r): void
    {
        $this->start($r['first_name'].' '.$r['last_name'], 'Expediente de personal · Clave '.$r['com']);
        echo '<section class="card staff-record"><div>';
        if ($r['photo']) {
            echo '<img class="portrait" alt="Fotografía del personal" src="?page=file&amp;name='.self::e($r['photo']).'">';
        }echo '<h2>'.self::e($r['com']).'</h2><p>'.self::e($this->event['title']).'</p>';
        $area = $this->k->one('SELECT nombre FROM areas_personal WHERE id=?', [$r['area_personal_id'] ?? 0]);
        echo '<p>Área: '.self::e($area['nombre'] ?? 'Sin área asignada').'</p></div><div><img class="qr-image" src="?page=qr&amp;id='.$r['id'].'" alt="QR permanente de personal"><p><strong>'.self::e($r['com']).'</strong></p></div></section>';
        if ($this->u['role'] === 'user' || Auth::can($this->u, 'registrations')) {
            echo '<section class="card">';
            $this->form('photo', 'registration', ['id' => $r['id']]);
            $this->field('photo', 'Agregar o cambiar fotografía', '', 'file', true);
            $this->submit('Actualizar fotografía');
            echo '</section>';
        }
        echo '<section class="card"><h2>Comidas y accesos registrados</h2>';
        $rows = [];
        foreach ($this->reads->all('registration_attendance', [$r['id']]) as $a) {
            $rows[] = [self::e($a['attended_on']),'Asistencia',self::e(Refinements::local($a['created_at']).' CDMX')];
        }foreach ($this->reads->all('registration_meals', [$r['id']]) as $m) {
            $rows[] = [self::e(substr($m['created_at'], 0, 10)),self::e($m['title']),self::e(Refinements::local($m['created_at']).' CDMX')];
        }$this->table(['Día','Servicio','Hora'], $rows);
        echo '</section>';
        if (!Badges::exists($r['com'])) {
            $this->form('qr', 'registration', ['id' => $r['id']]);
            $this->submit('Generar QR faltante');
        }
        $this->link('badge', 'Imprimir gafete', ['id' => $r['id']]);
        $this->end();
    }
    private function enrollmentForm(?array $member = null): void
    {
        echo '<div class="notice">Registra el primer pago. Para depósitos adjunta el comprobante (menos de 4 MB); para efectivo se genera un comprobante PDF. Carga por separado los documentos solicitados.</div>';
        $this->form('register', 'registration', ['request_key' => bin2hex(random_bytes(24)),'display_cost_cents' => $this->event['cost_cents'],'display_courtesy_cost_cents' => $this->event['settings']['courtesy_cost_cents'] ?? 0]);
        echo '<p class="full enrollment-price">Inscripción general: <strong>$'.number_format($this->event['cost_cents'] / 100, 2).'</strong></p>';
        if ($member) {
            echo '<input type="hidden" name="member_id" value="'.$member['id'].'"><p class="full">'.self::e($member['com'].' · '.$member['first_name'].' '.$member['last_name']).'</p>';
        } else {
            $this->memberSelect();
        }
        echo '<div class="full enrollment-contact-row"><label>Clave COM<input data-enrollment-com readonly value="'.self::e($member['com'] ?? '').'" placeholder="Selecciona un miembro"></label>';
        $this->field('contact_email', 'Correo electrónico', $member['email'] ?? '', 'email');
        $this->field('contact_phone', 'Teléfono', $member['phone'] ?? '', 'tel');
        echo '</div>';
        echo '<div class="full enrollment-preview" data-enrollment-preview hidden><div data-enrollment-details></div><img data-enrollment-photo class="portrait" alt="Foto del miembro" hidden></div><div class="full enrollment-grid">';
        $this->field('photo', 'Fotografía del conciliar (cargar o cambiar)', '', 'file');
        $this->select('payment_method', 'Forma del primer pago', ['deposito' => 'Depósito / transferencia','efectivo' => 'Efectivo']);
        $this->field('amount', 'Primer pago (MXN)', '', 'text', true);
        $this->field('reference', 'Referencia de depósito o transferencia', '', required:true);
        $this->field('receipt', 'Comprobante de pago · JPG, PNG o PDF', '', 'file', true);
        echo '<div class="full"><label class="button secondary">'.Icons::html('camera').' Tomar foto del comprobante<input class="camera-file" type="file" data-receipt-camera accept="image/*" capture="environment"></label><span data-receipt-name></span></div>';
        echo '<p class="full cash-payment-info" hidden>Se generará automáticamente un comprobante de pago en efectivo.</p>';
        foreach (DocumentRules::definitions($this->event['settings']) as $doc) {
            $this->field('doc_'.$doc['id'], $doc['title'], '', 'file');
        }
        if ($this->u['role'] === 'superadmin' || in_array(Auth::profile($this->u), ['administrador','secretaria','tesoreria'], true)) {
            $this->check('courtesy', $this->event['settings']['courtesy_label'] ?? 'Cortesía autorizada');
        }
        echo '</div>';
        $this->submit('Inscribir conciliar');
    }
    private function enrollPage(): void
    {
        $this->requireEvent();
        $this->start('Registro individual');
        $member = $this->k->one('SELECT id FROM members WHERE person_id=?', [$this->u['person_id']]);
        Kernel::require($member !== null, 'Tu cuenta requiere un miembro vinculado.');
        echo '<section class="card">';
        $this->enrollmentForm((new Revisions($this->k))->memberCard($this->u, (int)$member['id']));
        echo '</section>';
        $this->end();
    }
    private function registrationsPage(): void
    {
        $this->registrationsOctober();
    }
    private function profileFields(array $keys, array $profile, bool $new): void
    {
        foreach ($keys as $key) {
            [$label,$type] = MemberProfile::FIELDS[$key];
            if ($type === 'bool') {
                $this->check($key, $label, (bool)($profile[$key] ?? false));
            } elseif (is_array($type)) {
                $this->select($key, $label, ['' => 'Seleccionar…'] + array_combine($type, $type), $profile[$key] ?? '');
            } else {
                $this->field($key, $label, $profile[$key] ?? '', $type, $new && in_array($key, MemberProfile::REQUIRED, true));
            }
        }
    }
    private function membersPage(): void
    {
        Auth::demand($this->u, 'members');
        $this->start('Directorio de miembros', 'Registro de Pastores');
        $id = (int)($_GET['edit'] ?? 0);
        $edit = $id ? $this->reads->one('member_detail', array_merge([$id], Auth::scope($this->u)[1])) : [];
        Kernel::require(!$id || $edit !== null, 'Miembro fuera de alcance.', 403);
        $profile = [];
        if ($id) {
            $s = $this->k->db->prepare('SELECT * FROM fichas_miembro WHERE miembro_id=?');
            $s->execute([$id]);
            $profile = $s->fetch() ?: [];
            if (!$profile) {
                $profile['apellido_paterno'] = $edit['last_name'];
            }
        }
        $next = (int)$this->k->one("SELECT numero AS valor FROM consecutivos WHERE nombre='com'")['valor'] + 1;
        echo '<section class="card"><div class="registration-toolbar"><form class="filter-line" data-directory-filter>';
        $this->field('q', 'Nombre o clave COM', $_GET['q'] ?? '');
        $this->select('district', 'Distrito', ['' => 'Todos'] + array_combine(range(1, 17), range(1, 17)), $_GET['district'] ?? '');
        $this->select('grade', 'Grado', ['' => 'Todos'] + self::$gradeNames, $_GET['grade'] ?? '');
        echo '<button>Buscar</button><a class="button secondary" href="?page=members">Ver lista</a></form><button type="button" data-open-dialog="member-dialog">'.Icons::html('user-plus').' Agregar miembro</button></div><div class="table-wrap" data-server-list><table><thead><tr><th>COM</th><th>Nombre</th><th>Grado</th><th>Distrito</th><th>Correo</th><th>Consecutivo</th><th>Acciones</th></tr></thead><tbody data-directory-rows></tbody></table></div><div class="pagination" data-directory-pagination></div><p role="status" data-directory-status></p></section>';
        echo '<dialog id="member-dialog" class="wide-dialog member-dialog" '.($id || isset($_GET['new']) ? 'data-open-on-load' : '').'><header><h2>'.($id ? 'Editar miembro' : 'Agregar miembro').'</h2><button class="secondary" type="button" data-close-dialog aria-label="Cerrar">'.Icons::html('xmark').'</button></header>';
        $this->form('member', 'members', ['id' => $id]);
        echo '<label>Clave COM<input name="com" data-com-preview data-existing="'.$id.'" data-consecutive="'.$next.'" readonly value="'.self::e($edit['com'] ?? 'Se calculará automáticamente').'"><small>La clave definitiva se asigna al guardar; las claves existentes no cambian.</small></label>';
        $this->field('first_name', 'Nombre(s)', $edit['first_name'] ?? '', required:true);
        if ($id && !Badges::exists($edit['com'])) {
            echo '<button class="secondary" type="button" data-member-qr="'.$id.'">Generar QR faltante</button>';
        }
        $this->profileFields(['apellido_paterno','apellido_materno','fecha_nacimiento','lugar_nacimiento'], $profile, !$id);
        echo '<label>Consecutivo<input readonly value="'.self::e($edit['consecutivo'] ?? ($id ? 'Pendiente de verificar' : $next)).'"></label>';
        $options = (new PastoralDirectory($this->k))->grades();
        if (!empty($edit['grade']) && isset(self::$gradeNames[$edit['grade']])) $options += [$edit['grade']=>self::$gradeNames[$edit['grade']]];
        $this->select('grade', 'Grado ministerial', $options, $edit['grade'] ?? 'obrero');
        echo '<h3 class="full">Datos personales, familiares y contacto</h3>';
        $this->profileFields(['estado_civil','nombre_esposa'], $profile, !$id);
        $this->field('email', 'Correo electrónico', $edit['email'] ?? '', 'email');
        $this->field('phone', 'Teléfono', $edit['phone'] ?? '');
        $this->profileFields(['direccion_actual','colonia','ciudad','estado','codigo_postal'], $profile, !$id);
        $this->country($edit['country'] ?? 'MX', $edit['country_name'] ?? 'México');
        $this->select('district', 'Distrito', array_combine(range(1, 17), range(1, 17)), $edit['district'] ?? $this->u['district'] ?? 1);
        $this->profileFields(['sector'], $profile, !$id);
        $this->field('photo', 'Fotografía', '', 'file');
        echo '<h3 class="full">Bautismo y nombramientos ministeriales</h3>';
        $this->profileFields(['bautizado','fecha_bautismo','lugar_bautismo','certificado_bautismo','fecha_obrero','oficiante_obrero','certificado_obrero','fecha_diacono','oficiante_diacono','certificado_diacono','fecha_ministro','oficiante_ministro','certificado_ministro','fecha_misionero','certificado_misionero'], $profile, !$id);
        echo '<h3 class="full">Servicio ministerial e iglesias</h3>';
        $this->profileFields(['estatus'], $profile, !$id);
        $this->check('pastor', 'Es pastor', (bool)($edit['pastor'] ?? false));
        $this->profileFields(['numero_iglesia','nombre_iglesia','iglesia_asiste','finado','fecha_fallecimiento'], $profile, !$id);
        $this->check('active', 'Miembro activo', (bool)($edit['active'] ?? true));
        echo '<h3 class="full">Estudios, ocupación y datos adicionales</h3>';
        $this->profileFields(['grado_estudios','ocupacion','profesion','discapacidad','tipo_discapacidad','diezma','frecuencia_diezmo','numero_imss','observaciones'], $profile, !$id);
        $this->memberDocumentsEditor($id);
        $this->submit();
        echo '</dialog>';
        $this->end();
    }
    private function seatPlanPage(): void
    {
        Kernel::require(Auth::can($this->u, 'seats') || $this->u['role'] === 'superadmin', 'Sin permiso para administrar el plano.', 403);
        $this->requireEvent();
        $this->start('Mesas y asientos', 'El superadministrador modifica el recinto; Administración y Secretaría controlan los bloqueos.');
        echo '<div class="layout-workbench"><div class="layout-plan">';
        $this->referenceSeatMap();
        echo '</div><aside class="layout-tools"><section class="card"><h2>Bloqueos de sillas</h2>';
        $this->form('seats_bulk', 'seats');
        $this->select('mode', 'Seleccionar por', ['range' => 'Rango de números','list' => 'Lista de números','table' => 'Mesa completa','row' => 'Fila del plano']);
        $this->field('from', 'Silla inicial', 1, 'number');
        $this->field('to', 'Silla final', 10, 'number');
        $this->field('numbers', 'Números separados por comas');
        $this->field('table', 'Número de mesa', '', 'number');
        $this->field('row', 'Fila del plano (1–54)', '', 'number');
        $this->check('disabled', 'Bloquear selección', true);
        $this->submit('Aplicar a la selección');
        echo '<p>Para liberar la selección, desmarca Bloquear. No se bloquearán reservas activas.</p></section>';
        if ($this->u['role'] === 'superadmin') {
            echo '<section class="card"><h2>Editor del recinto</h2><p>Las mesas y sillas retiradas se conservan en el historial. No se pueden retirar lugares con reservas activas.</p>';
            $this->form('reference_layout', 'seats');
            $this->submit('Cargar distribución original (31 mesas)');
            $tables = Layout::tables($this->k, $this->edition);
            $options = ['' => 'Seleccionar mesa'];
            $max = 0;
            foreach ($tables as $t) {
                if ($t['is_active']) {
                    $options[$t['table_number']] = 'Mesa '.$t['table_number'];
                }$max = max($max, (int)$t['table_number']);
            }
            echo '<details><summary>Añadir mesa</summary>';
            $this->form('layout_change', 'seats', ['operation' => 'add_table']);
            $this->field('table', 'Número de mesa', $max + 1, 'number', true);
            $this->field('row', 'Fila del plano (1–54)', 45, 'number', true);
            $this->field('column', 'Columna (1–34)', 2, 'number', true);
            $this->field('width', 'Ancho en casillas', 6, 'number', true);
            $this->field('height', 'Alto en casillas', 1, 'number', true);
            $this->select('shape', 'Forma', ['rectangular' => 'Rectangular','cuadrada' => 'Cuadrada']);
            echo '<div class="full"><p>Dibuja arrastrando sobre la cuadrícula; la vista previa actualiza posición y tamaño antes de añadir la mesa.</p><svg class="table-drawing" data-table-draw viewBox="0 0 34 54" aria-label="Dibujar mesa sobre la cuadrícula"><defs><pattern id="table-grid" width="1" height="1" patternUnits="userSpaceOnUse"><path d="M 1 0 L 0 0 0 1" fill="none" stroke="#c7d7e8" stroke-width=".05"/></pattern></defs><path d="M0 0H34V54H0Z" fill="url(#table-grid)"/><rect x="1" y="44" width="6" height="1" fill="#2b9aad" fill-opacity=".6" stroke="#10334d" stroke-width=".1"/></svg></div>';
            $this->submit('Añadir mesa');
            echo '</details><details><summary>Añadir silla</summary>';
            $this->form('layout_change', 'seats', ['operation' => 'add_seat']);
            $this->select('table', 'Mesa', $options);
            $next = (int)$this->k->one('SELECT COALESCE(MAX(CAST(label AS UNSIGNED)),0)+1 n FROM seats WHERE edition_id=?', [$this->edition])['n'];
            $this->field('label', 'Número global de silla', $next, 'number', true);
            $this->field('row', 'Fila del plano', 45, 'number', true);
            $this->field('column', 'Columna', 1, 'number', true);
            echo '<p class="full">El grado depende del rango configurado en Ajustes. Una silla fuera de los rangos no se ofrece para reservar.</p>';
            $this->submit('Añadir silla');
            echo '</details><details><summary>Retirar mesa sin reservas</summary>';
            $this->form('layout_change', 'seats', ['operation' => 'remove_table']);
            $this->select('table', 'Mesa', $options);
            $this->submit('Retirar mesa y sus sillas');
            echo '</details><details><summary>Restaurar elementos retirados</summary><p>Primero restaura la mesa y después las sillas que quieras volver a ofrecer.</p>';
            $retiredTables = [];
            foreach ($tables as $table) {
                if (!$table['is_active']) {
                    $retiredTables[$table['table_number']] = 'Mesa '.$table['table_number'];
                }
            }
            if ($retiredTables) {
                $this->form('layout_change', 'seats', ['operation' => 'restore_table']);
                $this->select('table', 'Mesa retirada', $retiredTables);
                $this->submit('Restaurar mesa');
            }
            $retiredSeats = [];
            foreach ($this->k->all('SELECT id,label,table_label FROM seats WHERE edition_id=? AND visible=0 ORDER BY table_label,CAST(label AS UNSIGNED)', [$this->edition]) as $chair) {
                $retiredSeats[$chair['id']] = 'Mesa '.$chair['table_label'].' · Silla '.$chair['label'];
            }
            if ($retiredSeats) {
                $this->form('layout_change', 'seats', ['operation' => 'restore_seat']);
                $this->select('seat_id', 'Silla retirada', $retiredSeats);
                $this->submit('Restaurar silla');
            }
            if (!$retiredTables && !$retiredSeats) {
                echo '<p>No hay elementos retirados.</p>';
            }
            echo '</details><p>El fondo y los rangos/colores se modifican en Ajustes → Recinto y asientos.</p></section>';
        }
        echo '</aside></div>';
        $this->end();
    }
    private function qualificationPanel(): void
    {
        echo '<section class="card"><details><summary>Responsabilidades ministeriales vigentes para candidaturas</summary><p>Sobreveedor y Ministro asociado son responsabilidades, no grados ministeriales. Sólo registra una responsabilidad ya reconocida por la institución. El usuario y la fecha quedan auditados. Los cambios no alteran rondas abiertas.</p>';
        $this->form('qualification', 'positions');
        $this->memberSelect();
        $this->select('qualification_kind', 'Responsabilidad vigente', ['overseer' => 'Sobreveedor','associate' => 'Ministro asociado','' => 'Retirar acreditación vigente']);
        $this->submit('Registrar responsabilidad reconocida');
        echo '</details></section>';
    }
    private function electionResult(array $round): void
    {
        $result = json_decode($round['result'] ?? '{}', true);
        $rules = json_decode($round['rules_snapshot'] ?? '{}', true);
        $ratification = ($rules['method'] ?? '') === 'ratification';
        $outcomes = ['next_round' => 'Se requiere otra ronda: no se alcanzó el umbral.','ratified' => ($rules['ratification_scope'] ?? 'slate') === 'person' ? 'Candidatura ratificada.' : 'Planilla ratificada.','rejected' => ($rules['ratification_scope'] ?? 'slate') === 'person' ? 'Candidatura no ratificada.' : 'Planilla no ratificada.','elected' => 'Elección resuelta.','tie' => 'Hay un empate que requiere una ronda de desempate.'];
        echo '<p class="notice">'.self::e($outcomes[$result['outcome'] ?? ''] ?? 'Resultado de la ronda cerrada.').'</p>';
        echo '<div class="stats">';
        foreach (['cast' => 'Boletas emitidas','valid' => 'Votos válidos','null' => 'Votos nulos','abstain' => 'Abstenciones explícitas','abstain_implicit' => 'Abstenciones por no votar','not_cast' => 'Personas que no votaron','threshold' => 'Umbral calculado'] as $key => $label) {
            echo '<article class="stat"><span>'.self::e($label).'</span><strong>'.(int)($result[$key] ?? 0).'</strong></article>';
        }echo '</div>';
        if ($ratification) {
            echo '<p><strong>A favor: '.(int)($result['yes'] ?? 0).' · En contra: '.(int)($result['no'] ?? 0).'</strong></p>';
        }
        $rows = [];
        foreach (json_decode($round['candidates_snapshot'], true) as $candidate) {
            $rows[] = [self::e($candidate['first_name'].' '.$candidate['last_name']),$ratification ? (($rules['ratification_scope'] ?? 'slate') === 'person' ? 'Votación individual Sí/No' : 'Votación por planilla') : (int)($result['tally'][$candidate['id']] ?? 0),in_array($candidate['id'], $result['winners'] ?? [], false) ? ($ratification ? 'Ratificado' : 'Electo') : 'Sin declaración'];
        }$this->table(['Candidatura','Votos','Resultado'], $rows);
    }
}
