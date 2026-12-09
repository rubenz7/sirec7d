<?php

declare(strict_types=1);

namespace Concilio;

trait AccessViews
{
    private function platformNavigation(): void
    {
        $groups = [
          'Inicio' => [['dashboard','gauge-high','Vista general',null]],
          'Participantes' => [['registrations','clipboard-list','Conciliares','registrations'],['members','address-book','Miembros','members'],['personnel','user-group','Staff Concilio','national'],['guests','earth-americas','Invitados','national']],
          'Operación del evento' => [['quorum','people-group','Mesa conciliar','quorum'],['scanner','qrcode','Asistencia y comidas','scan'],['reports','chart-column','Reportes','registrations']],
          'Directorio pastoral' => [['churches','church','Iglesias y misiones','members'],['grades','certificate','Grados ministeriales','settings'],['directory_review','list-check','Revisión de importación','settings']],
          'Elecciones' => [['elections','check-to-slot','Procesos electorales','elections'],['positions','flag','Cargos','elections']],
          'Administración' => [['users','users-gear','Cuentas y permisos','users'],['settings','sliders','Ediciones y ajustes','settings'],['audit','shield-halved','Auditoría','settings']],
        ];
        $current = $_GET['page'] ?? 'dashboard';
        if ($this->u && $this->u['role'] !== 'user') {
            foreach ($groups as $title => $items) {
                $links = '';
                foreach ($items as [$page,$icon,$label,$cap]) {
                    $allowed = $cap === null || ($cap === 'settings' ? $this->u['role'] === 'superadmin' : ($cap === 'national' ? Auth::can($this->u, 'registrations') && $this->u['district'] === null : Auth::can($this->u, $cap)));
                    if (!$allowed) {
                        continue;
                    }
                    $active = $current === $page || $page === 'elections' && in_array($current, ['election','projection','participation'], true) || $page === 'personnel' && $current === 'areas' || $page === 'members' && $current === 'member_view';
                    $links .= '<a class="nav-item'.($active ? ' active' : '').'" '.($active ? 'aria-current="page" ' : '').'href="'.self::e($this->url($page)).'">'.Icons::html($icon).'<span>'.self::e($label).'</span></a>';
                }
                if ($links !== '') {
                    echo '<section class="nav-group"><h2>'.self::e($title).'</h2>'.$links.'</section>';
                }
            }
        }
        if ($this->u) {
            echo '<section class="nav-group nav-account"><h2>Mi cuenta</h2><a class="nav-item'.($current === 'portal' ? ' active' : '').'" href="'.self::e($this->url('portal')).'">'.Icons::html('id-card').'<span>Mi participación</span></a><a class="nav-item'.($current === 'account' ? ' active' : '').'" href="'.self::e($this->url('account')).'">'.Icons::html('user-shield').'<span>Mi cuenta y contraseña</span></a></section>';
            if (Auth::can($this->u, 'trash')) {
                echo '<section class="nav-group nav-trash"><a class="nav-item'.($current === 'trash' ? ' active' : '').'" href="'.self::e($this->url('trash')).'">'.Icons::html('trash-can').'<span>Papelera</span></a></section>';
            }
        }
    }
    private function participantAccessPanel(array $r): void
    {
        if ($r['participant_type'] !== 'conciliar') {
            return;
        }
        $credential = $_SESSION['participant_credential'] ?? null;
        if ($credential && (int)$credential['registration_id'] === (int)$r['id']) {
            unset($_SESSION['participant_credential']);
            if (time() - (int)$credential['issued_at'] < 300) {
                echo '<section class="card access-issued"><h2>'.Icons::html('key').' Acceso personal</h2><p>Entrega estos datos sólo al titular. La contraseña se muestra una vez.</p><dl class="detail-grid"><div class="detail-field"><dt>Usuario / clave</dt><dd>'.self::e($credential['username']).'</dd></div><div class="detail-field"><dt>Contraseña temporal</dt><dd><code>'.self::e($credential['password']).'</code></dd></div></dl><p>Deberá cambiarla al iniciar sesión por primera vez.</p></section>';
            }
        }
        if (!Auth::can($this->u, 'registrations') || $r['status'] === 'cancelled') {
            return;
        }
        $account = $this->k->one('SELECT username,active,must_reset,role FROM accounts WHERE person_id=?', [$r['person_id']]);
        if ($account && $account['role'] !== 'user') {
            return;
        }
        echo '<section class="card"><div class="section-heading"><div><h2>'.Icons::html('user-lock').' Acceso del conciliar</h2><p>Cuenta personal para consultar su inscripción y votar. El restablecimiento cierra las sesiones anteriores.</p></div></div><p>Usuario: <strong>'.self::e($account['username'] ?? $r['com']).'</strong> · '.(!$account || !$account['active'] ? 'Sin acceso activo' : ($account['must_reset'] ? 'Cambio de contraseña pendiente' : 'Cuenta activa')).'</p>';
        $this->form('participant_reset', 'registration', ['id' => $r['id']]);
        $this->field('temporary_password', 'Contraseña temporal (opcional; vacío genera 8 caracteres)', '', 'password');
        $this->submit('Restablecer acceso personal');
        echo '</section>';
    }
    private function accessRecoveryPage(): void
    {
        $this->start('Recuperar acceso');
        echo '<section class="card narrow login-card"><h2>'.(($_GET['page'] ?? '') === 'reset_access' ? 'Nueva contraseña' : 'Recuperar acceso personal').'</h2>';
        foreach (['flash' => 'success','form_error' => 'error'] as $key => $class) {
            if (isset($_SESSION[$key])) {
                echo '<p class="notice '.$class.'">'.self::e($_SESSION[$key]).'</p>';
                unset($_SESSION[$key]);
            }
        }
        if (($_GET['page'] ?? '') === 'reset_access') {
            if (isset($_GET['token'])) {
                $_SESSION['access_recovery_token'] = (string)$_GET['token'];
            }
            $this->form('recover_complete', 'reset_access');
            $this->field('password', 'Nueva contraseña (8 caracteres mínimo)', '', 'password', true);
            $this->field('password_confirm', 'Confirmar contraseña', '', 'password', true);
            $this->submit('Guardar nueva contraseña');
        } else {
            echo '<p>Escribe tu COM o clave de invitado y el correo registrado por administración. Si coinciden, recibirás un enlace válido por 30 minutos. Si no tienes acceso al correo, solicita un restablecimiento a administración de tu distrito.</p>';
            $this->form('recover_request', 'recover_access');
            $this->field('com', 'Clave COM o clave de invitado', '', required:true);
            $this->field('email', 'Correo registrado', '', 'email', true);
            $this->submit('Solicitar enlace');
        }
        $this->link('login', 'Volver a iniciar sesión');
        echo '</section>';
        $this->end();
    }
    private function webAccessPage(): void
    {
        Kernel::require(Auth::can($this->u, 'elections') || Auth::can($this->u, 'registrations'), 'Sin permiso.', 403);
        $url = WebAccess::url($_SERVER);
        $this->start('Acceso web para conciliares', 'La misma cuenta y votación desde Safari, Chrome o la aplicación.');
        echo '<section class="card web-access-card"><img class="access-qr" src="?page=web_access_qr" alt="QR para abrir el acceso web de conciliares"><div><h2>Escanea e inicia sesión</h2><p>Funciona en iPhone y Android, sin instalar una aplicación.</p><p><a href="'.self::e($url).'" target="_blank" rel="noopener">'.self::e($url).'</a></p><p>Durante las pruebas, conecta el teléfono a la misma red del servidor. Si cambia la IP del equipo, vuelve a abrir esta página para obtener el QR actualizado.</p><a class="button secondary" href="?page=web_access_qr" download="SIREC7D-acceso-web.png">'.Icons::html('download').' Descargar QR</a><p>El QR sólo abre la página. Cada conciliar debe identificarse con su cuenta personal; el servidor permite un voto por ronda.</p></div></section>';
        $this->end();
    }
    private function presentationDirectory(): void
    {
        $this->start('Candidatos y resultados', 'Elige el proceso cuya proyección deseas abrir. Los resultados se muestran después del cierre autorizado.');
        $preview = $this->u && Auth::can($this->u, 'elections');
        $items = $this->k->all("SELECT e.id,e.title,e.status,e.public_token,COALESCE(p.title,JSON_UNQUOTE(JSON_EXTRACT(e.rules,'$.subject')),'') position_title FROM elections e LEFT JOIN positions p ON p.id=e.position_id WHERE e.edition_id=?".($preview ? '' : ' AND e.public_enabled=1')." AND e.status<>'archived' ORDER BY e.id", [$this->edition]);
        echo '<section class="card projection-directory">';
        if (!$items) {
            echo '<p>No hay proyecciones públicas habilitadas para esta edición. Administración puede habilitarlas en Elecciones → abrir proceso → Reglas y publicación.</p>';
        }
        foreach ($items as $item) {
            echo '<a class="button secondary '.($item['status'] === 'closed' ? 'election-closed' : '').'" href="'.self::e($this->url($preview ? 'presentation' : 'projection', $preview ? ['id' => $item['id']] : ['id' => $item['id'],'token' => $item['public_token']])).'">'.Icons::html('display').' '.self::e($item['title'].' · '.$item['position_title']).($item['status'] === 'closed' ? ' · Cerrada' : '').'</a>';
        }
        echo '</section>';
        $this->end();
    }
}
