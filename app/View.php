<?php

declare(strict_types=1);

namespace Concilio;

final class View
{
    use RevisionViews;
    use RefinementViews;
    use OctoberViews;
    use SettingsOctoberViews;
    use October30Views;
    use PrintDesignerViews;
    use CatalogViews;
    use ProfileViews;
    use AccessViews;
    use ScreenViews;
    use PastoralViews;
    private static array $gradeNames = [];
    private Kernel $k;
    private ReadModel $reads;
    private int $edition;
    private ?array $event = null;
    public function __construct(private Controller $c, private ?array $u)
    {
        $this->k = $c->k;
        self::$gradeNames = (new PastoralDirectory($this->k))->grades(true);
        $this->reads = new ReadModel($this->k, $this->u);
        $this->edition = (int)($_GET['edition'] ?? $_SESSION['edition'] ?? 0);
        if ($this->u && $this->u['role'] === 'user') {
            $this->edition = (int)($this->c->events->current()['id'] ?? 0);
        }
        if (!$this->edition && !isset($_GET['new']) && (!$this->u || $this->u['role'] !== 'user')) {
            $this->edition = (int)($this->reads->one('latest_edition')['id'] ?? 0);
        }
        if ($this->edition) {
            if ($this->reads->one('edition_exists', [$this->edition])) {
                $this->event = $this->c->events->edition($this->edition);
                $_SESSION['edition'] = $this->edition;
            } else {
                $this->edition = 0;
                unset($_SESSION['edition']);
            }
        }
    }
    public static function e(mixed $v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    private function url(string $page, array $q = []): string
    {
        return '?'.http_build_query(array_merge(['page' => $page,'edition' => $this->edition], $q));
    }
    private function link(string $page, string $label, array $q = [], string $class = 'button secondary'): void
    {
        echo '<a class="'.self::e($class).'" href="'.self::e($this->url($page, $q)).'">'.self::e($label).'</a>';
    }
    private function start(string $title, string $sub = ''): void
    {
        $s = $this->event['settings'] ?? [];
        if (!$this->u && !in_array($_GET['page'] ?? '', ['projection','presentations'], true)) {
            echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="'.self::e($_SESSION['csrf']).'"><title>SIREC 7D · Acceso</title><link rel="stylesheet" href="assets/app.css?v=20261210-2"><link rel="stylesheet" href="assets/corrections.css?v=20261029"><link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css"><link rel="stylesheet" href="assets/revision-20261026.css?v=20261029"><link rel="stylesheet" href="assets/observaciones-20261027.css?v=20261112-1"><link rel="stylesheet" href="assets/vista-general-20261123.css?v=4"><link rel="stylesheet" href="assets/operacion-20261028.css?v=20261102-3"><script src="assets/app.js?v=20261209" defer></script><script src="assets/admin-ux.js?v=20261209-2" defer></script><script src="assets/revision-20261026.js?v=20261210-2" defer></script><script src="assets/observaciones-20261027.js?v=20261102-3" defer></script><script src="assets/operacion-20261028.js?v=20261102-3" defer></script><script src="assets/revision-20261030.js?v=20261102-3" defer></script><link rel="stylesheet" href="assets/revision-20261030.css?v=20261102-3"><script src="assets/continuidad.js?v=20261102-3" defer></script><link rel="stylesheet" href="assets/continuidad.css?v=20261102-3"><link rel="stylesheet" href="assets/accesos-20261102.css?v=2"><link rel="stylesheet" href="assets/personal-20261104.css?v=1"><link rel="stylesheet" href="assets/pantalla-20261103.css?v=20261209-2"><script src="assets/pantalla-20261103.js?v=20261209-2" defer></script></head><body class="login-page"><div class="shell"><div class="workspace"><main><header class="login-brand"><div class="system-logo-window"><img src="assets/images/logos/sirec-7d.png" alt="SIREC 7D · Sistema de Registro y Elecciones del Concilio"></div></header>';
            return;
        }
        $title = self::e($title);
        $brand = $this->event['title'] ?? 'Concilio Ministerial';
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="'.self::e($_SESSION['csrf']).'"><title>'.$title.' · SIREC 7D</title><link rel="stylesheet" href="assets/app.css?v=20261210-2"><link rel="stylesheet" href="assets/corrections.css?v=20261029"><link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css"><link rel="stylesheet" href="assets/revision-20261026.css?v=20261029"><link rel="stylesheet" href="assets/observaciones-20261027.css?v=20261112-1"><link rel="stylesheet" href="assets/vista-general-20261123.css?v=4"><link rel="stylesheet" href="assets/operacion-20261028.css?v=20261102-3"><link rel="stylesheet" href="?page=theme&amp;edition='.$this->edition.'"><script src="assets/zxing.min.js" defer></script><script src="assets/app.js?v=20261209" defer></script><script src="assets/admin-ux.js?v=20261209-2" defer></script><script src="assets/revision-20261026.js?v=20261210-2" defer></script><script src="assets/observaciones-20261027.js?v=20261102-3" defer></script><script src="assets/operacion-20261028.js?v=20261102-3" defer></script><script src="assets/revision-20261030.js?v=20261102-3" defer></script><link rel="stylesheet" href="assets/revision-20261030.css?v=20261102-3"><script src="assets/continuidad.js?v=20261102-3" defer></script><link rel="stylesheet" href="assets/continuidad.css?v=20261102-3"><link rel="stylesheet" href="assets/accesos-20261102.css?v=2"><link rel="stylesheet" href="assets/personal-20261104.css?v=1"><link rel="stylesheet" href="assets/pantalla-20261103.css?v=20261209-2"><script src="assets/pantalla-20261103.js?v=20261209-2" defer></script></head><body class="'.(in_array($_GET['page'] ?? '', ['projection','presentation','participation','presentations'], true) ? 'projection-mode ' : '').(($_GET['page'] ?? '') === 'participation' ? 'participation-mode' : '').'"><div class="shell"><aside class="sidebar"><a class="brand" href="?page=home"><img src="assets/images/logos/institucion.png" alt="Iglesia de Dios"><span>SIREC 7D<small>Sistema de Registro y Elecciones del Concilio Ministerial</small></span></a><div class="nav-caption">PLATAFORMA INSTITUCIONAL</div><button type="button" class="mobile-nav-toggle" aria-expanded="false" aria-controls="sidebar-navigation"><i class="fa-solid fa-bars" aria-hidden="true"></i> Menú</button><nav id="sidebar-navigation" aria-label="Navegación principal">';
        $this->platformNavigation();
        echo '</nav><div class="sidebar-bottom"><span class="status-dot"></span> Historial por edición<small>Una plataforma. Cada encuentro.</small></div></aside><div class="workspace"><header class="topbar"><a class="top-system-logo system-logo-window" href="?page=dashboard"><img src="assets/images/logos/sirec-7d.png" alt="SIREC 7D"></a><div class="top-actions">';
        if ($this->u) {
            if ($this->u['role'] !== 'user') {
                echo '<form method="get" class="edition-switch"><input type="hidden" name="page" value="dashboard"><select aria-label="Edición" name="edition" data-auto-submit><option value="0">Seleccionar edición</option>';
                foreach ($this->reads->all('edition_menu') as $e) {
                    echo '<option value="'.$e['id'].'" '.($this->edition === $e['id'] ? 'selected' : '').'>'.self::e($e['title']).'</option>';
                }echo '</select></form>';
            }
            $this->link('account', $this->u['username'], [], 'account-link');
            $this->form('logout', 'login');
            echo '<button type="submit" class="top-logout secondary">'.Icons::html('right-from-bracket').' Cerrar sesión</button></form>';
        } else {
            $this->link('login', 'Iniciar sesión', [], 'button');
        }
        $eventLogo = !empty($s['logo']) ? '<img class="event-logo" src="?page=file&amp;name='.self::e($s['logo']).'" alt="Logo del evento">' : '';
        echo '</div></header><main><div class="page-heading"><div><div class="eyebrow">'.self::e($brand).'</div><h1>'.$title.'</h1><p>'.self::e($sub).'</p></div><div class="event-mark">'.$eventLogo.'<span class="edition-pill">'.self::e($this->event ? $this->event['kind'] : 'Gestión integral').'</span></div></div>';
        if (isset($_SESSION['flash'])) {
            echo '<div class="notice success" role="status">'.self::e($_SESSION['flash']).'</div>';
            unset($_SESSION['flash']);
        }
        if (isset($_SESSION['form_error'])) {
            echo '<div class="notice error" role="alert">'.self::e($_SESSION['form_error']).'</div>';
            unset($_SESSION['form_error']);
        }
        if (($this->event['estado_evento'] ?? '') === 'cancelado') {
            echo '<div class="notice warning">Esta edición fue cancelada. El historial se conserva; las nuevas actividades deben realizarse en una edición extraordinaria.</div>';
        }
        if ($this->u && !empty($this->u['must_reset'])) {
            echo '<div class="notice warning">Debes actualizar tu contraseña desde Mi cuenta.</div>';
        }
    }
    private function end(): void
    {
        unset($_SESSION['failed_values']);
        $s = $this->event['settings'] ?? [];
        $left = str_replace('{year}', date('Y'), $s['footer_left'] ?? '© {year} · SIREC 7D. Derechos reservados.');
        $right = self::e($s['footer_right'] ?? 'Aviso de privacidad');
        if (!empty($s['privacy_url']) && filter_var($s['privacy_url'], FILTER_VALIDATE_URL) && in_array(parse_url($s['privacy_url'], PHP_URL_SCHEME), ['http','https'], true)) {
            $right = '<a href="'.self::e($s['privacy_url']).'" target="_blank" rel="noopener noreferrer">'.$right.'</a>';
        }
        echo '</main><footer><span>'.self::e($left).'</span><span class="footer-institution"><img src="'.self::e(!empty($s['institution_logo']) ? '?page=file&name='.$s['institution_logo'] : 'assets/images/logos/institucion.png').'" alt="Iglesia de Dios"></span><span>'.$right.'</span></footer></div></div></body></html>';
    }
    public function error(string $message): void
    {
        $this->start('No se pudo completar la operación');
        $back = '?';
        if (($_GET['page'] ?? '') === 'identities' && $this->u && Auth::can($this->u, 'elections')) {
            $round = $this->k->one('SELECT election_id FROM rounds WHERE id=?', [(int)($_GET['round_id'] ?? 0)]);
            if ($round) $back = $this->url('election', ['id'=>(int)$round['election_id']]);
        }
        echo '<section class="card"><p>'.self::e($message).'</p><a class="button" href="'.self::e($back).'">'.($back === '?' ? 'Volver al inicio' : 'Regresar').'</a></section>';
        $this->end();
    }
    private function form(string $action, string $return, array $hidden = []): void
    {
        echo '<form method="post" enctype="multipart/form-data" class="form-grid">';
        foreach (array_merge(['csrf' => $_SESSION['csrf'],'action' => $action,'edition' => $this->edition,'return_page' => $return], $hidden) as $k => $v) {
            echo '<input type="hidden" name="'.self::e($k).'" value="'.self::e($v).'">';
        }
    }
    private function field(string $name, string $label, mixed $value = '', string $type = 'text', bool $required = false): void
    {
        if (isset($_SESSION['failed_values'][$name]) && !in_array($type, ['file','password'], true) && is_scalar($_SESSION['failed_values'][$name])) {
            $value = $_SESSION['failed_values'][$name];
        }
        echo '<label><span>'.self::e($label).($required?' <span class="required-mark" aria-hidden="true">*</span>':'').'</span>';
        if ($type === 'textarea') {
            echo '<textarea name="'.self::e($name).'" rows="4" '.($required ? 'required' : '').'>'.self::e($value).'</textarea>';
        } else {
            echo '<input name="'.self::e($name).'" type="'.$type.'" '.(in_array($name, ['threshold_percentage','default_threshold_percentage'], true) ? 'min="0.01" max="100" step="0.01" ' : '').($type === 'file' ? 'accept="image/jpeg,image/png,image/webp,application/pdf"' : 'value="'.self::e($value).'"').' '.($required ? 'required' : '').'>';
        }echo Help::html($name).'</label>';
    }
    private function select(string $name, string $label, array $options, mixed $value = '', bool $required = false): void
    {
        if (isset($_SESSION['failed_values'][$name]) && is_scalar($_SESSION['failed_values'][$name])) {
            $value = $_SESSION['failed_values'][$name];
        }
        echo '<label><span>'.self::e($label).($required?' <span class="required-mark" aria-hidden="true">*</span>':'').'</span><select name="'.self::e($name).'"'.($required?' required':'').'>';
        foreach ($options as $k => $v) {
            echo '<option value="'.self::e($k).'" '.((string)$k === (string)$value ? 'selected' : '').'>'.self::e($v).'</option>';
        }echo '</select>'.Help::html($name).'</label>';
    }
    private function check(string $name, string $label, bool $checked = false, string $value = '1'): void
    {
        echo '<label class="check"><input type="checkbox" name="'.self::e($name).'" value="'.self::e($value).'" '.($checked ? 'checked' : '').'><span>'.self::e($label).'</span></label>';
        if (Help::text($name) !== '') {
            echo '<div class="full">'.Help::html($name).'</div>';
        }
    }
    private function submit(string $label = 'Guardar cambios'): void
    {
        echo '<div class="form-actions"><button>'.$label.'</button></div></form>';
    }
    private function requireEvent(): void
    {
        Kernel::require($this->event !== null, 'Selecciona una edición en la barra superior.');
    }
    private function table(array $heads, array $rows, bool $paginate = true, int $pageSize = 25): void
    {
        echo '<div class="table-wrap"'.($paginate ? ' data-page-size="'.$pageSize.'"' : ' data-no-pagination').'><table><thead><tr>';
        foreach ($heads as $h) {
            echo '<th>'.self::e($h).'</th>';
        }echo '</tr></thead><tbody>';
        if (!$rows) {
            echo '<tr><td colspan="'.count($heads).'"><div class="empty-state">Todavía no hay registros en esta vista.</div></td></tr>';
        }foreach ($rows as $row) {
            echo '<tr>';
            foreach ($row as $cell) {
                echo '<td>'.$cell.'</td>';
            }echo '</tr>';
        }echo '</tbody></table></div>';
    }
    private function documents(array $r): void
    {
        $this->modernDocuments($r);
    }
    private function reviews(array $r): void
    {
        $this->modernReviews($r);
    }
    private function printable(string $page): void
    {
        Kernel::require($this->u['role'] === 'user' || Auth::can($this->u, 'registrations') || Auth::can($this->u, 'payments'), 'Sin permiso para imprimir expedientes.', 403);
        $id = (int)($_GET['id'] ?? 0);
        $r = $this->c->registry->accessible($this->u, $id);
        Kernel::require($page !== 'receipt' || $r['participant_type'] !== 'staff', 'El personal no tiene comprobantes de pago.');
        $this->event = $this->c->events->edition((int)$r['edition_id']);
        $this->start($page === 'badge' ? 'Acreditación' : 'Comprobante de participación', $this->event['title']);
        $identity = $r['participant_type'] === 'staff' ? $r['com'].' · Personal de apoyo' : $r['com'].' · '.$r['grade'].' · '.($r['country'] === 'MX' ? 'Distrito '.$r['district'] : 'Invitado · '.$r['country_name']);
        echo '<button type="button" data-print>Imprimir / guardar PDF</button><section class="card narrow"><h2>'.self::e($this->event['title']).'</h2><h2>'.self::e($r['first_name'].' '.$r['last_name']).'</h2><p>'.self::e($identity).'</p>';
        if ($page === 'badge') {
            if ($r['photo']) {
                echo '<img class="portrait" alt="Fotografía" src="?page=file&name='.self::e($r['photo']).'">';
            }echo '<img class="qr-image" alt="QR de acreditación" src="?page=qr&id='.$id.'">';
            if ($r['participant_type'] !== 'staff') {
                $seat = $this->reads->one('assigned_seat', [$id]);
                echo '<p>'.self::e($seat ? 'Mesa '.$seat['table_label'].' · Asiento '.$seat['label'] : 'Asiento por seleccionar').'</p>';
            }
        } else {
            $rows = [];
            foreach ($this->reads->all('confirmed_payments', [$id]) as $p) {
                $rows[] = [self::e($p['id']),self::e($p['reference']),'$'.number_format($p['amount_cents'] / 100, 2),self::e(Refinements::local($p['created_at']).' CDMX')];
            }$this->table(['Pago','Referencia','MXN','Fecha'], $rows);
            echo '<p>Comprobante interno de pagos confirmados. No es un comprobante fiscal.</p>';
        }echo '</section>';
        $this->end();
    }
    private function reports(): void
    {
        $this->completeReports();
    }
    private function completeReports(): void
    {
        Auth::demand($this->u, 'registrations');
        $this->requireEvent();
        $data = (new Reports($this->k))->data($this->u, $this->edition, $_GET);
        $this->start('Reportes', 'Filtros por día, listado completo y descargas con encabezado institucional.');
        if ($this->u['district'] === null && in_array($this->u['role'], ['admin','superadmin'], true)) {
            echo '<section class="card"><h2>Minutas del concilio</h2><p>Una minuta por día del evento. Para sustituirla, dos administradores nacionales autorizan primero su retiro.</p>';
            if ((new DualAuthorization($this->k))->eligibleCount('registrations') < 2) echo '<p class="notice warning">Para retirar una minuta se requieren dos cuentas administrativas nacionales, activas, con usuario propio, con permiso de inscripción y contraseña personal vigente.</p>';
            $this->form('minutes_upload', 'reports');
            $this->field('minute_date', 'Fecha de la minuta', $this->event['starts_on'], 'date', true);
            $this->field('minute_file', 'Archivo de la minuta (PDF o imagen, menos de 5 MB)', '', 'file', true);
            $this->submit('Cargar minuta');
            $minuteRows = $this->k->all('SELECT * FROM minutas_concilio WHERE edicion_id=? AND retirado_el IS NULL ORDER BY fecha', [$this->edition]);
            foreach ($minuteRows as $minute) {
                echo '<div class="row-actions"><strong>'.self::e($minute['fecha']).'</strong><a class="button secondary" target="_blank" rel="noopener" href="?page=file&amp;name='.self::e($minute['filename']).'">Abrir minuta</a><button type="button" class="secondary" data-open-dialog="minute-remove-'.$minute['id'].'">Retirar minuta</button></div>';
                echo '<dialog id="minute-remove-'.$minute['id'].'" class="operation-dialog"><h2>Retirar minuta del '.self::e($minute['fecha']).'</h2><p>Dos administradores distintos deben autorizar el retiro.</p>';
                $this->form('minutes_remove', 'reports', ['id'=>$minute['id']]);
                $this->field('reason', 'Motivo', '', 'textarea', true);
                $this->field('username_first', 'Usuario del primer administrador', '', 'text', true);
                $this->field('password_first', 'Contraseña del primer administrador', '', 'password', true);
                $this->field('username_second', 'Usuario del segundo administrador', '', 'text', true);
                $this->field('password_second', 'Contraseña del segundo administrador', '', 'password', true);
                echo '<div class="form-actions"><button type="submit">Retirar minuta</button><button type="button" class="secondary" data-close-dialog>Cancelar</button></div></form></dialog>';
            }
            if (!$minuteRows) echo '<p class="muted">No hay minutas cargadas para esta edición.</p>';
            echo '</section>';
        }
        echo '<section class="card"><form method="get" class="form-grid"><input type="hidden" name="page" value="reports"><input type="hidden" name="edition" value="'.$this->edition.'">';
        $this->select('report', 'Tipo de reporte', Reports::TYPES, $_GET['report'] ?? 'registrations');
        $this->select('period', 'Consulta', ['day' => 'Un día','range' => 'Un período'], $_GET['period'] ?? 'day');
        $this->field('date', 'Día a consultar', $_GET['date'] ?? $this->event['starts_on'], 'date');
        $this->field('date_from', 'Desde', $_GET['date_from'] ?? $this->event['starts_on'], 'date');
        $this->field('date_to', 'Hasta', $_GET['date_to'] ?? $this->event['ends_on'], 'date');
        $this->select('sort', 'Ordenar por', array_combine(range(0, count($data['heads']) - 1), $data['heads']), $_GET['sort'] ?? 1);
        $this->select('direction', 'Orden', ['asc' => 'Ascendente','desc' => 'Descendente'], $_GET['direction'] ?? 'asc');
        echo '<div class="form-actions"><button>Consultar reporte</button></div></form><div class="form-actions">';
        $query = array_intersect_key($_GET, array_flip(['report','date','sort','direction','period','date_from','date_to']));
        $this->link('report_pdf', 'Descargar PDF', $query);
        $this->link('report_csv', 'Descargar CSV', $query);
        echo '</div></section><section class="card"><h2>'.self::e($data['title']).'</h2><p>'.count($data['rows']).' registros'.($data['date'] ? ' · '.self::e($data['date']) : '').'</p>';
        $rows = array_map(static fn ($row) => array_map(self::e(...), $row), $data['rows']);
        $this->table($data['heads'], $rows);
        echo '</section>';
        $this->end();
    }
    private function specialPeople(bool $staff): void
    {
        if ($staff) {
            $this->personnelPage();
            return;
        }
        Auth::demand($this->u, 'registrations');
        Kernel::require($this->u['district'] === null, 'Requiere alcance nacional.', 403);
        $this->requireEvent();
        $page = $staff ? 'personnel' : 'guests';
        $this->start($staff ? 'Staff Concilio' : 'Invitados', $staff ? 'Equipo de apoyo y cuentas de lectores QR.' : 'Invitados con clave temporal y exención de pago.');
        $list = $this->k->all("SELECT r.*,p.first_name,p.last_name,p.email,p.phone,p.country_name,p.clave_personal FROM registrations r JOIN persons p ON p.id=r.person_id WHERE r.edition_id=? AND ".($staff ? "r.participant_type='staff'" : "p.tipo_persona='invitado'").' ORDER BY r.created_at DESC,r.id DESC', [$this->edition]);
        $id = (int)($_GET['edit'] ?? 0);
        $edit = [];
        foreach ($list as $person) {
            if ((int)$person['id'] === $id) {
                $edit = $person;
            }
        }
        Kernel::require(!$id || $edit, 'Participante fuera de alcance.', 403);
        echo '<section class="card"><h2>'.($id ? 'Editar' : 'Agregar').($staff ? ' personal' : ' invitado').'</h2>';
        $this->form($staff ? 'personnel' : 'guest', $page, ['id' => $id]);
        foreach (['first_name' => 'Nombre(s)','last_name' => 'Apellidos','email' => 'Correo electrónico','phone' => 'Teléfono'] as $f => $label) {
            $this->field($f, $label, $edit[$f] ?? '', $f === 'email' ? 'email' : 'text', in_array($f, ['first_name','last_name'], true));
        }
        if ($staff) {
            $snapshot = json_decode($edit['snapshot'] ?? '{}', true);
            $this->field('staff_role', 'Área / función', $snapshot['staff_role'] ?? '', required:true);
            if ($this->u['role'] === 'superadmin') {
                echo '<div class="full section-title"><h3>Cuenta para lectores (opcional)</h3><p>Una cuenta individual por operador permite identificar quién realizó cada lectura.</p></div>';
                $this->field('operator_username', 'Usuario del operador (vacío conserva la cuenta)');
                $this->field('operator_password', 'Contraseña temporal (8 caracteres mínimo)', '', 'password');
                foreach (['scan_attendance' => 'Asistencia','scan_conciliar' => 'Comidas de conciliares','scan_staff' => 'Comidas de staff'] as $cap => $label) {
                    $this->check($cap, $label);
                }
            }
        } else {
            $this->country($edit['country'] ?? 'MX', $edit['country_name'] ?? 'México');
            $grades = (new PastoralDirectory($this->k))->grades();
            $current = $edit['grade'] ?? null;
            if ($current !== null && isset(self::$gradeNames[$current])) $grades += [$current=>self::$gradeNames[$current]];
            $this->select('grade', 'Grado ministerial', $grades, $current ?? (isset($grades['ministro']) ? 'ministro' : array_key_first($grades)));
        }
        $this->submit();
        echo '</section>';
        $this->catalogPanel('guests');
        $this->end();
    }
    private function seatConfigForm(): void
    {
        if ($this->u['district'] !== null) {
            return;
        }echo '<section class="card"><details><summary>Agregar o ajustar un asiento individual</summary>';
        $this->form('seat_config', 'seats');
        $this->field('seat_id', 'ID de asiento existente (vacío = nuevo)', '', 'number');
        $this->field('table_label', 'Mesa / sección', '', required:true);
        $this->field('label', 'Etiqueta de silla', '', required:true);
        $this->select('grado_permitido', 'Grado permitido', ['' => 'Cualquier grado'] + (new PastoralDirectory($this->k))->grades());
        $this->check('disabled', 'Deshabilitar asiento');
        $this->submit('Guardar asiento');
        $rows = [];
        foreach ($this->reads->all('seat_catalog', [$this->edition]) as $s) {
            $rows[] = array_map(self::e(...), [$s['id'],$s['table_label'],$s['label'],$s['disabled'] ? 'Deshabilitado' : 'Disponible en plano']);
        }$this->table(['ID','Mesa / sección','Silla','Configuración'], $rows);
        echo '</details></section>';
    }
    private function personSelect(mixed $selected): void
    {
        [$scope,$params] = Auth::scope($this->u);
        $options = ['' => 'Sin vínculo personal'];
        foreach ($this->reads->all('person_picker', $params) as $p) {
            $options[$p['id']] = ($p['com'] ?? 'Staff').' · '.$p['first_name'].' '.$p['last_name'];
        }$this->select('person_id', 'Persona vinculada a esta cuenta', $options, $selected);
    }
    private function sourceSelect(mixed $selected, int $id): void
    {
        $options = ['' => 'Sin proceso de origen'];
        foreach ($this->reads->all('election_origins', [$this->edition,$id]) as $e) {
            $options[$e['id']] = $e['title'];
        }$this->select('source_election', 'Integrantes electos del proceso', $options, $selected);
    }
    public static function status(string $v): string
    {
        if (isset(self::$gradeNames[$v])) return self::e(self::$gradeNames[$v]);
        if ($v === 'in_progress') {
            return 'En proceso';
        }
        if ($v === 'misionero') {
            return 'Misionero';
        }
        return self::e(['pending' => 'Pendiente','approved' => 'Aprobada','cancelled' => 'Cancelada','confirmed' => 'Confirmado','rejected' => 'Rechazado','draft' => 'Borrador','active' => 'En curso','closed' => 'Cerrada','archived' => 'Archivada','open' => 'Abierta','void' => 'Anulada','valid' => 'Válido','null' => 'Nulo','abstain' => 'Abstención','yes' => 'Sí','no' => 'No','majority' => 'Mayoría','plurality' => 'Pluralidad','ratification' => 'Ratificación','ministro' => 'Ministro','diacono' => 'Diácono','obrero' => 'Obrero','conciliar' => 'Conciliar','staff' => 'Personal'][$v] ?? $v);
    }
    public function render(string $page): void
    {
        switch ($page) {
            case 'churches': $this->churches();
                break;
            case 'grades': $this->gradesPage();
                break;
            case 'pastoral_credential': $this->pastoralCredential();
                break;
            case 'directory_review': $this->directoryReview();
                break;
            case 'mobile_access':$this->webAccessPage();
                break;
            case 'trash':$this->trashPage();
                break;
            case 'quorum':$this->quorumPage();
                break;
            case 'areas':$this->areaPage();
                break;
            case 'enroll':$this->enrollPage();
                break;
            case 'personnel':case 'guests':$this->specialPeople($page === 'personnel');
                break;
            case 'home':$this->home();
                break;
            case 'login':case 'signup':case 'verify':$this->login($page);
                break;
            case 'screen':$this->screenPage();
                break;
            case 'recover_access':case 'reset_access':$this->accessRecoveryPage();
                break;
            case 'presentations':$this->presentationDirectory();
                break;
            case 'dashboard':$this->dashboard();
                break;
            case 'settings':$this->settings();
                break;
            case 'member_view':$this->memberReadOnly();
                break;
            case 'members':$this->members();
                break;
            case 'users':$this->users();
                break;
            case 'registrations':$this->registrations();
                break;
            case 'registration':$this->registration();
                break;
            case 'seats':$this->seats();
                break;
            case 'scanner':$this->scanner();
                break;
            case 'positions':$this->positions();
                break;
            case 'elections':$this->elections();
                break;
            case 'election':$this->election();
                break;
            case 'projection':case 'presentation':case 'participation':case 'identities':$this->projection($page);
                break;
            case 'round_snapshot':$this->roundSnapshot();
                break;
            case 'portal':$this->portal();
                break;
            case 'account':$this->account();
                break;
            case 'audit':$this->audit();
                break;
            case 'badge':$this->badgeOctober();
                break;
            case 'receipt':$this->printable($page);
                break;
            case 'reports':$this->reports();
                break;
            default:throw new Problem('Página no encontrada.', 404);
        }
    }
    private function home(): void
    {
        $this->login('login');
    }
    private function login(string $page): void
    {
        $this->start($page === 'signup' ? 'Crea tu cuenta' : 'Acceso a la plataforma');
        echo '<section class="card narrow login-card"><h2>'.($page === 'signup' ? 'Crea tu cuenta' : 'Iniciar sesión').'</h2>';
        if (isset($_SESSION['flash'])) {
            echo '<p class="notice success">'.self::e($_SESSION['flash']).'</p>';
            unset($_SESSION['flash']);
        }
        if (isset($_SESSION['login_error'])) {
            echo '<div class="notice warning" role="alert">'.self::e($_SESSION['login_error']).'</div>';
            unset($_SESSION['login_error']);
        }
        if ($page === 'verify') {
            echo '<h2>Confirmar cuenta</h2><p>Confirma únicamente si solicitaste esta cuenta.</p>';
            $this->form('verify', 'login');
            $this->submit('Confirmar mi correo');
        } else {
            $this->form($page === 'signup' ? 'signup' : 'login', 'dashboard');
            if ($page === 'signup') {
                $this->requireEvent();
                echo '<p class="full">Usa tu COM y el correo que administración tiene registrado. Recibirás un enlace de verificación.</p>';
                $this->field('com', 'Clave COM', '', required:true);
                $this->field('email', 'Correo registrado', '', 'email', true);
            } else {
                $this->field('username', 'Usuario o correo', $_SESSION['login_username'] ?? '', required:true);
                unset($_SESSION['login_username']);
            }$this->field('password', 'Contraseña', '', 'password', true);
            echo '<label class="check"><input type="checkbox" data-password-toggle><span>Mostrar contraseña</span></label>';
            $this->submit($page === 'signup' ? 'Enviar verificación' : 'Iniciar sesión');
        }
        if ($page === 'login') {
            $s = $this->event['settings'] ?? [];
            echo '<details class="password-help"><summary>¿Olvidaste tu contraseña?</summary><a class="button secondary" href="?page=recover_access">Recuperar acceso de conciliar</a><p>Comunícate a Iglesia7d para solicitar una contraseña de administración temporal. Por seguridad, deberás cambiarla al ingresar.</p>';
            if (!empty($s['contact_email']) && filter_var($s['contact_email'], FILTER_VALIDATE_EMAIL)) {
                echo '<a href="mailto:'.self::e($s['contact_email']).'?subject=Solicitud%20de%20restablecimiento%20SIREC%207D">Contactar a administración</a>';
            }
            echo '</details>';
        }
        echo '</section>';
        $this->end();
    }
    private function dashboard(): void
    {
        $this->modernOverview();
    }
    private function settings(): void
    {
        Kernel::require($this->u['role'] === 'superadmin', 'Acceso exclusivo del superadministrador.', 403);
        $new = isset($_GET['new']) || !$this->event;
        $e = $new ? [] : $this->event;
        $templateId = 0;
        if ($new) {
            $template = $this->event;
            if (!$template) {
                $latest = $this->reads->one('latest_edition');
                $template = $latest ? $this->c->events->edition((int)$latest['id']) : null;
            }
            if ($template) {
                $templateId = (int)$template['id'];
                $e = $template;
                unset($e['id']);
                foreach (['starts_on','ends_on','registration_start','registration_end'] as $dateField) {
                    $date = new \DateTimeImmutable($e[$dateField], new \DateTimeZone('UTC'));
                    $e[$dateField] = $date->modify('+2 years')->format(strlen($e[$dateField]) > 10 ? 'Y-m-d H:i:s' : 'Y-m-d');
                }
                $e['title'] = 'Concilio Ministerial '.substr($e['starts_on'], 0, 4);
                $e['kind'] = 'ordinario';
                $e['registration_enabled'] = false;
            }
        }
        if ($new && isset($_GET['extraordinary'])) {
            $e['kind'] = 'extraordinario';
            $e['starts_on'] = max(date('Y-m-d'), $template['starts_on'] ?? date('Y-m-d'));
            $e['ends_on'] = max($e['starts_on'], $template['ends_on'] ?? $e['starts_on']);
            $e['title'] = 'Concilio Ministerial Extraordinario '.substr($e['starts_on'], 0, 4);
            $e['registration_start'] = gmdate('Y-m-d H:i:s');
            $e['registration_end'] = (new \DateTimeImmutable($e['ends_on'].' 23:59:59', new \DateTimeZone($this->k->config['timezone'])))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        $s = $e['settings'] ?? [];
        $this->start($new ? 'Nueva edición' : 'Configuración de la edición', 'La identidad y las reglas operativas del encuentro, en un solo lugar.');
        echo '<div class="section-action">';
        $this->link('settings', 'Nueva edición', ['new' => 1]);
        echo '</div>';
        echo '<section class="card">';
        $this->form('edition', 'settings', ['id' => $e['id'] ?? 0,'template_id' => $templateId]);
        $this->field('title', 'Título', $e['title'] ?? '', required:true);
        $this->field('slogan', 'Slogan', $e['slogan'] ?? '');
        $this->field('quorum_minimum', 'Mínimo de quórum (asistentes)', $s['quorum_minimum'] ?? 0, 'number');
        $this->field('election_process_name', 'Nombre común del proceso electoral', $s['election_process_name'] ?? ('Elección de Administradores '.substr($e['starts_on'] ?? date('Y-m-d'), 0, 4)));
        $this->select('presentation_all_style', 'Vista de todos los candidatos', ['1'=>'Cuadrícula','2'=>'Tarjetas horizontales','3'=>'Retratos compactos'], $s['presentation_all_style'] ?? '1');
        $this->select('presentation_single_style', 'Vista de candidato individual', ['1'=>'Fotografía a la izquierda','2'=>'Fotografía a la derecha','3'=>'Presentación centrada'], $s['presentation_single_style'] ?? '1');
        $this->field('background_image', 'Fondo del recinto (opcional)', '', 'file');
        if (!$new) echo '<div class="full" data-settings-seat-link><a class="button secondary" href="'.self::e($this->url('seats')).'">'.Icons::html('chair').' Abrir editor de mesas y asientos</a></div>';
        foreach (Layout::ranges($s) as $grade => $range) {
            $this->field('range_'.$grade.'_from', Layout::GRADES[$grade].' · Desde', $range['from'], 'number');
            $this->field('range_'.$grade.'_to', Layout::GRADES[$grade].' · Hasta', $range['to'], 'number');
            $this->field('range_'.$grade.'_color', Layout::GRADES[$grade].' · Color', $range['color'], 'color');
        }
        $this->select('kind', 'Tipo', ['ordinario' => 'Ordinario','extraordinario' => 'Extraordinario'], $e['kind'] ?? 'ordinario');
        $this->field('cost', 'Costo en MXN', isset($e['cost_cents']) ? number_format($e['cost_cents'] / 100, 2, '.', '') : '0.00');
        $this->field('starts_on', 'Inicio del evento', $e['starts_on'] ?? '', 'date', true);
        $this->field('ends_on', 'Fin del evento', $e['ends_on'] ?? '', 'date', true);
        foreach (['registration_start' => 'Inicio de registro','registration_end' => 'Fin de registro'] as $f => $l) {
            $this->field($f, $l, isset($e[$f]) ? (new \DateTimeImmutable($e[$f], new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($this->k->config['timezone']))->format('Y-m-d\TH:i') : '', 'datetime-local', true);
        }
        $this->field('courtesy_cost', 'Costo de inscripción con cortesía (MXN)', number_format((int)($s['courtesy_cost_cents'] ?? 0) / 100, 2, '.', ''));
        $this->field('max_payments', 'Pagos permitidos', $e['max_payments'] ?? 3, 'number');
        $this->field('courtesy_label', 'Etiqueta de cortesía', $s['courtesy_label'] ?? 'Cortesía');
        foreach (['obrero' => 'Obreros','diacono' => 'Diáconos','ministro' => 'Ministros'] as $g => $l) {
            $this->field('capacity_'.$g, 'Cupo: '.$l.' (0 = sin límite)', $s['capacities'][$g] ?? 0, 'number');
        }
        foreach (['registration_enabled' => 'Activar registro','self_registration' => 'Permitir registro individual','allow_deacons' => 'Elecciones: permitir voto a diáconos mexicanos','allow_workers' => 'Elecciones: permitir voto a obreros mexicanos','quorum_deacons' => 'Quórum: incluir diáconos','allow_null' => 'Elecciones: permitir voto nulo','identity_report' => 'Autorizar consulta nominal en rondas identificables'] as $f => $l) {
            $this->check($f, $l, (bool)($e[$f] ?? $s[$f] ?? false));
        }
        $this->field('default_max_choices', 'Elecciones: selecciones por defecto en pluralidad', $s['default_max_choices'] ?? 1, 'number');
        $this->field('general_process_name', 'Elecciones: nombre de las votaciones generales', $s['general_process_name'] ?? ('Votación general '.substr($e['starts_on'] ?? date('Y-m-d'), 0, 4)));
        $this->select('default_threshold', 'Elecciones: umbral predeterminado', ['absolute'=>'Mayoría absoluta','two_thirds'=>'Dos tercios','three_quarters'=>'75 %','percentage'=>'Porcentaje personalizado'], $s['default_threshold'] ?? 'absolute');
        $this->field('default_threshold_percentage', 'Elecciones: porcentaje predeterminado', $s['default_threshold_percentage'] ?? 75, 'number');
        $this->field('duration_seconds', 'Tiempo de votación (segundos)', $s['duration_seconds'] ?? 300, 'number');
        $this->select('nonvoter_policy', 'Personas habilitadas que no emiten voto', ['exclude'=>'Abstención por no votar: no sumar a la base de votos emitidos','include'=>'Abstención por no votar: sumar a la base de votos emitidos'], $s['nonvoter_policy'] ?? 'exclude');
        $this->field('primary_color', 'Color principal', $s['primary_color'] ?? '#142134', 'color');
        $this->field('secondary_color', 'Color secundario', $s['secondary_color'] ?? '#425774', 'color');
        $this->field('logo', 'Logo del evento', '', 'file');
        if (!empty($s['logo'])) {
            echo '<div hidden data-current-logo="logo" data-current-logo-src="?page=file&amp;name='.self::e($s['logo']).'"></div>';
        }
        $this->field('institution_logo', 'Logo institucional', '', 'file');
        if (!empty($s['institution_logo'])) {
            echo '<div hidden data-current-logo="institution_logo" data-current-logo-src="?page=file&amp;name='.self::e($s['institution_logo']).'"></div>';
        }
        $this->check('show_income', 'Mostrar ingresos a Secretaría y Tesorería', (bool)($s['show_income'] ?? true));
        $this->check('participant_print_badge', 'Permitir que el conciliar imprima su acreditación', (bool)($s['participant_print_badge'] ?? false));
        $this->check('participant_attendance_meals', 'Mostrar asistencia y comidas en el expediente del conciliar', (bool)($s['participant_attendance_meals'] ?? false));
        $this->field('privacy_url', 'Vínculo del aviso de privacidad', $s['privacy_url'] ?? '', 'url');
        echo '<p class="full muted">En el pie izquierdo puedes usar {year} para actualizar el año automáticamente.</p>';
        foreach (['venue' => 'Lugar','address' => 'Dirección','contact_phone' => 'Teléfono de contacto','contact_email' => 'Correo de contacto','footer_left' => 'Pie izquierdo','footer_right' => 'Pie derecho'] as $f => $l) {
            $this->field($f, $l, $s[$f] ?? '');
        }
        echo '<div class="full section-title"><h2>Confirmación por correo</h2><p>Editor de texto seguro. Variables disponibles: {nombre}, {edicion}.</p></div>';
        $this->field('confirmation_message', 'Mensaje', $s['confirmation_message'] ?? 'Hola {nombre}, recibimos tu inscripción a {edicion}.', 'textarea');
        foreach (['smtp_host' => 'Servidor SMTP','smtp_user' => 'Usuario SMTP','smtp_from' => 'Correo remitente'] as $f => $l) {
            $this->field($f, $l, $s[$f] ?? '');
        }$this->field('smtp_port', 'Puerto SMTP', $s['smtp_port'] ?? 587, 'number');
        $this->select('smtp_encryption', 'Cifrado SMTP', ['tls' => 'STARTTLS','ssl' => 'TLS implícito','' => 'Sin cifrado (sólo desarrollo)'], $s['smtp_encryption'] ?? 'tls');
        $this->field('smtp_password', 'Nueva contraseña SMTP (vacío conserva la actual)', '', 'password');
        if (!$new) {
            echo '<div class="full" data-smtp-test><h3>Probar correo SMTP</h3><p>Guarda primero los ajustes. Se enviará un mensaje de prueba con la configuración guardada de esta edición.</p><label>Correo de destino<input type="email" data-smtp-recipient autocomplete="email" placeholder="correo@ejemplo.com"></label><button type="button" class="secondary" data-smtp-send>Enviar correo de prueba</button><p data-smtp-status role="status" aria-live="polite"></p></div>';
        }
        $this->readerSettingsFields($s);
        $this->settingsOctoberBlocks($s, $e);
        $this->submit($new ? 'Crear edición' : 'Guardar ajustes');
        echo '</section>';
        if (!$new) {
            echo '<section class="card"><h2>Cancelación y edición extraordinaria</h2><p>No se cancela automáticamente por el semáforo. La decisión queda registrada y los datos anteriores se conservan.</p>';
            if (($e['estado_evento'] ?? '') === 'cancelado') {
                $this->form('clone_extra', 'settings');
                $this->field('extra_title', 'Título de la edición extraordinaria', $e['title'].' — Extraordinario');
                $this->submit('Crear extraordinaria como copia completa');
            } else {
                $this->form('cancel_edition', 'settings');
                $this->field('reason', 'Motivo de cancelación', '', required:true);
                $this->submit('Cancelar esta edición');
            }
            echo '</section>';
        }$this->end();
    }
    private function members(): void
    {
        $this->membersPage();
    }
    private function country(string $code, string $name): void
    {
        $countries = ['MX' => 'México'];
        $bundle = \ResourceBundle::create('es', 'ICUDATA-region');
        $all = [];
        if ($bundle) {
            foreach ($bundle->get('Countries') as $c => $label) {
                if (preg_match('/^[A-Z]{2}$/', (string)$c) && $c !== 'ZZ') {
                    $all[$c] = $label;
                }
            }
        }asort($all, SORT_LOCALE_STRING);
        $countries += $all;
        if (!isset($countries[$code])) {
            $countries[$code] = $name;
        }$this->select('country', 'País (México por defecto)', $countries, $code);
    }
    private function users(): void
    {
        Auth::demand($this->u, 'users');
        $this->start('Cuentas y permisos', 'Permisos explícitos, alcance por distrito y cuentas vinculadas a personas.');
        $id = (int)($_GET['edit'] ?? 0);
        $edit = $id ? $this->reads->one('account_detail', [$id]) : [];
        if ($id) {
            Kernel::require($edit !== null && ($this->u['role'] === 'superadmin' || $edit['role'] === 'user'), 'Cuenta fuera de alcance.', 403);
        }if ($id && $this->u['district'] !== null) {
            Kernel::require((int)$edit['district'] === (int)$this->u['district'], 'Cuenta fuera de distrito.', 403);
        }if ($this->u['role'] === 'superadmin') {
            echo '<section class="card">';
            $this->form('user', 'users', ['id' => $id]);
            $this->field('username', 'Usuario / correo', $edit['username'] ?? '', required:true);
            if ($this->u['role'] === 'superadmin') {
                foreach (['account_fullname' => ['Nombre completo','nombre_completo'],'account_address' => ['Dirección','direccion'],'account_phone' => ['Teléfono de contacto','phone'],'account_email' => ['Correo de contacto','email'],'account_position' => ['Cargo','cargo']] as $field => [$label,$key]) {
                    $this->field($field, $label, $edit[$key] ?? '', $field === 'account_email' ? 'email' : 'text');
                }
            }
            if (!$id) {
                $this->field('password', 'Contraseña (8 caracteres mínimo)', '', 'password', true);
            }
            $this->select('role', 'Rol', ['admin' => 'Administrador','superadmin' => 'Superadministrador'], $edit['role'] ?? 'admin');
            $this->select('tipo_administrador', 'Tipo de administrador', ['personalizado' => 'Permisos personalizados','administrador' => 'Administrador','secretaria' => 'Secretaría','tesoreria' => 'Tesorería','sobreveedor' => 'Sobreveedor','mesa_conciliar' => 'Mesa conciliar','operador' => 'Operador de lectores'], $edit['tipo_administrador'] ?? 'personalizado');
            $this->personSelect($edit['person_id'] ?? null);
            $this->select('district', 'Distrito de alcance', ['' => 'Nacional'] + Districts::options(), $edit['district'] ?? $this->u['district'] ?? '');
            $caps = json_decode($edit['capabilities'] ?? '[]', true);
            foreach (['members' => 'Miembros','registrations' => 'Inscripciones','payments' => 'Pagos','secretariat' => 'Validación de secretaría','treasury' => 'Validación de tesorería','seats' => 'Asientos','scan' => 'Lectores QR','elections' => 'Elecciones','vote_identity' => 'Consulta nominal de votos','users' => 'Cuentas','scan_attendance' => 'Lector de asistencia','scan_conciliar' => 'Lector comidas de conciliares','scan_staff' => 'Lector comidas de staff'] as $c => $l) {
                $this->check('capabilities[]', $l, in_array($c, $caps, true), $c);
            }$this->check('active', 'Cuenta activa', (bool)($edit['active'] ?? true));
            $this->submit();
            echo '</section>';
        } echo '<section class="card">';
        [$scope,$p] = Auth::scope($this->u, 'a');
        $rows = [];
        foreach ($this->reads->all('account_list', $p) as $a) {
            if ($a['role'] === 'user') {
                continue;
            }
            $rows[] = [self::e($a['id']),self::e($a['username']),self::e($a['person_id'] ?? 'Sin vínculo'),self::e($a['role'] === 'superadmin' ? 'Superadministrador' : ($a['tipo_administrador'] ?? 'Administrador')),self::e($a['district'] ?? 'Nacional'),self::e($a['active'] ? 'Activa' : 'Inactiva'),$this->accountActions($a)];
        }$this->table(['ID','Cuenta','Persona','Rol','Alcance','Estado','Acción'], $rows);
        echo '</section>';
        $this->end();
    }
    private function registrations(): void
    {
        $this->registrationsPage();
    }
    private function memberSelect(): void
    {
        echo '<div class="full member-search"><label>Miembro · nombre o clave COM<input type="search" data-member-search autocomplete="off" placeholder="Escribe al menos dos caracteres" aria-label="Buscar miembro por nombre o clave COM"></label><input type="hidden" name="member_id" required><div data-member-results role="list" aria-live="polite"></div><p data-member-selected class="muted"></p></div>';
    }
    private function registration(): void
    {
        $this->modernRecord();
    }
    private function seats(): void
    {
        $this->seatPlanPage();
    }
    private function seatMap(?array $r = null): void
    {
        $this->referenceSeatMap($r);
    }
    private function referenceSeatMap(?array $r = null, bool $inline = false): void
    {
        $all = array_values(array_filter($this->reads->all('seat_map', [$this->edition]), static fn ($s) => (bool)$s['visible']));
        $tables = Layout::tables($this->k, $this->edition);
        $original = count($all) && count(array_filter($all, static fn ($s) => $s['table_label'] === 'Legado')) > 0;
        $reference = SeatPlan::reference();
        $referenceMode = $original || count(array_filter($all, static fn ($s) => $s['x'] > 5)) > 0;
        $modal = $r !== null && !$inline;
        echo '<section class="card" data-layout-editor="'.($this->u['role'] === 'superadmin' ? 'superadmin' : 'readonly').'"><h2>Mesas y asientos</h2><p>Colores por grado · gris: ocupado, bloqueado o fuera de rango · borde verde: tu asiento.</p><div class="grade-key"><span class="ministro">'.Icons::html('chair').' Ministros</span><span class="diacono">'.Icons::html('chair').' Diáconos</span><span class="obrero">'.Icons::html('chair').' Obreros</span></div>';
        if (!$r && $this->u['role'] === 'superadmin') {
            echo '<p class="notice">Arrastra una mesa o silla para moverla. Haz doble clic en una silla para bloquearla o retirarla; los grados se asignan por rangos en Ajustes.</p>';
        }
        if ($modal) {
            echo '<button type="button" data-open-seats>Seleccionar asiento</button><dialog class="seat-dialog"><button type="button" data-close-seats class="secondary">Cerrar plano</button>';
        }
        echo '<div class="auditorium-scroll"><div class="auditorium '.(!empty($this->event['settings']['background_image']) ? 'custom-background' : '').'"><header class="auditorium-title"><strong>'.self::e($this->event['title']).'</strong><span>'.self::e($this->event['slogan']).'</span></header><div class="auditorium-grid">';
        echo '<div class="seat-row-ruler" data-row-ruler aria-label="Filas del plano">';
        foreach (range(1, 54) as $row) {
            echo '<span>'.$row.'</span>';
        }echo '</div>';
        $coordinates = [];
        foreach ($all as $s) {
            $number = (int)$s['label'];
            $coordinates[(int)$s['id']] = $referenceMode ? ($reference['seats'][$number] ?? ['row' => 1,'column' => 1]) : ['row' => 1 + (int)$s['y'] * 4,'column' => 4 + (int)$s['x'] * 10];
            $mine = $r && (int)$s['registration_id'] === (int)$r['id'];
            $allowed = !$r || empty($s['grado_permitido']) || $s['grado_permitido'] === $r['grade'];
            $taken = $s['registration_id'] || $s['disabled'] || $s['bloqueo_fuera_rango'];
            $title = 'Mesa '.$s['table_label'].' · Asiento '.$s['label'].' · '.($s['grado_permitido'] ?? 'Cualquier grado');
            $class = 'auditorium-seat grade-'.($s['grado_permitido'] ?? 'unassigned').' seat-table-'.(int)$s['table_label'].' seat-id-'.(int)$s['id'].' '.($mine ? 'mine' : ($taken || !$allowed ? 'taken' : 'available'));
            if ($r && (!$taken || $mine) && $allowed) {
                echo '<form data-plan-row="'.(int)$s['y'].'" class="'.$class.'" method="post"><input type="hidden" name="csrf" value="'.self::e($_SESSION['csrf']).'"><input type="hidden" name="action" value="seat"><input type="hidden" name="return_page" value="registration"><input type="hidden" name="edition" value="'.$this->edition.'"><input type="hidden" name="id" value="'.$r['id'].'"><button name="seat_id" value="'.$s['id'].'" title="'.self::e($title).'" aria-label="'.self::e($title).'">'.Icons::html('chair').'<small>'.self::e($s['label']).'</small></button></form>';
            } else {
                echo '<span data-config-seat="'.(int)$s['id'].'" data-plan-row="'.(int)$s['y'].'" class="'.$class.'" '.(!$r && $this->u['role'] === 'superadmin' ? 'draggable="true" data-drag-seat="'.(int)$s['id'].'" data-edition="'.$this->edition.'"' : '').' title="'.self::e($title).'">'.Icons::html('chair').'<small>'.self::e($s['label']).'</small></span>';
            }
        }
        foreach ($tables as $position) {
            if (!$position['is_active']) {
                continue;
            }$number = $position['table_number'];
            echo '<div class="auditorium-table table-id-'.$number.'" '.(!$r && $this->u['role'] === 'superadmin' ? 'draggable="true" data-drag-table="'.$number.'" data-edition="'.$this->edition.'"' : '').'>MESA '.$number.'</div>';
        }
        echo '</div></div></div><link rel="stylesheet" href="?page=seatstyle&amp;edition='.$this->edition.'">';
        if ($modal) {
            echo '</dialog>';
        }
        echo '</section>';
    }
    private function scanner(): void
    {
        Auth::demand($this->u, 'scan');
        $this->requireEvent();
        $this->start('Lector de acreditaciones', 'Asistencia y comidas · cada registro se valida en el servidor.');
        $mode = (string)($_GET['reader'] ?? '');
        echo '<section class="card"><div class="row-actions">';
        foreach (EventReaders::MODES as $key=>$label) {
            if (EventReaders::allowed($this->u,$key)) $this->link('scanner',$label,['reader'=>$key],$key === $mode ? 'button' : 'button secondary');
        }
        echo '</div></section>';
        if ($mode === '') { $this->end(); return; }
        Kernel::require(EventReaders::allowed($this->u,$mode), 'Tu cuenta no tiene acceso a este lector.',403);
        echo '<section class="card narrow"><div class="scanner-view"><video id="qr-video" muted playsinline></video><span>'.Icons::html('qrcode').'</span></div><button type="button" id="start-camera">Activar cámara</button><p class="muted">La cámara requiere HTTPS o localhost. También puedes usar un lector USB.</p>';
        $this->form('scan', 'scanner', ['reader_mode'=>$mode]);
        $this->field('token', 'Código QR', '', required:true);
        $this->submit('Validar acreditación');
        echo '<div id="scan-feedback" role="status"></div></section>';
        $this->end();
    }
    private function positions(): void
    {
        Auth::demand($this->u, 'elections');
        Kernel::require($this->u['district'] === null, 'Requiere alcance nacional.', 403);
        $this->start('Cargos', 'Catálogo flexible de responsabilidades a elegir.');
        $id = (int)($_GET['edit'] ?? 0);
        $e = $id ? $this->reads->one('position_detail', [$id]) : [];
        echo '<section class="card">';
        $this->form('position', 'positions', ['id' => $id]);
        $this->field('title', 'Nombre del cargo', $e['title'] ?? '', required:true);
        $this->field('description', 'Descripción', $e['description'] ?? '', 'textarea');
        $this->field('duracion_meses', 'Duración del cargo en meses (opcional)', $e['duracion_meses'] ?? '', 'number');
        $this->check('active', 'Cargo activo', (bool)($e['active'] ?? true));
        $this->submit();
        echo '</section><section class="card">';
        $rows = [];
        foreach ($this->reads->all('position_list') as $p) {
            ob_start();
            if ($p['active']) { $this->form('position_remove', 'positions', ['id'=>$p['id']]); echo '<button class="button secondary action-button" type="submit"><span class="red">'.Icons::html('trash-can').'</span> Eliminar</button></form>'; }
            $remove = ob_get_clean();
            $rows[] = [self::e($p['title']),self::e($p['duracion_meses'] === null ? 'Sin definir' : $p['duracion_meses'].' meses'),self::e($p['active'] ? 'Activo' : 'Archivado'),'<div class="row-actions"><a class="button secondary action-button" href="'.self::e($this->url('positions', ['edit' => $p['id']])).'">'.Icons::html('pen-to-square').' Editar</a> '.$remove.'</div>'];
        }$this->table(['Cargo','Duración','Estado','Acción'], $rows);
        echo '</section>';
        $this->qualificationPanel();
        $this->end();
    }
    private function elections(): void
    {
        Auth::demand($this->u, 'elections');
        Kernel::require($this->u['district'] === null, 'Requiere alcance nacional.', 403);
        $this->requireEvent();
        $this->c->elections->expire();
        $this->start('Procesos electorales', 'Cada ronda conserva su padrón, candidaturas y reglas aprobadas.');
        $this->link('presentations', 'Control de candidatos y resultados', [], 'button secondary');
        $this->link('mobile_access', 'Acceso web y QR', [], 'button secondary');
        echo '<button type="button" class="secondary" data-new-election-screen="'.$this->edition.'">Iniciar nueva elección · logo del evento</button>';
        echo '<p class="muted">Prepara la pantalla con el logo; después crea o selecciona la siguiente elección. Las rondas y los resultados anteriores se conservan.</p>';
        echo '<section class="card"><h2>Crear elección</h2>';
        $this->form('election', 'elections', ['general_title_preview'=>$this->event['settings']['general_process_name'] ?? ('Votación general '.substr($this->event['starts_on'], 0, 4)),'admin_title_preview'=>$this->event['settings']['election_process_name'] ?? ('Elección de Administradores '.substr($this->event['starts_on'], 0, 4))]);
        $this->select('process_type', 'Tipo de proceso', ['administradores'=>'Elección de administradores','general'=>'Votación general'], 'administradores');
        $this->field('subject', 'Asunto o propuesta de la votación general');
        $this->select('general_options', 'Opciones de la votación general', ['si_no'=>'Sí / No','favor_contra'=>'A favor / En contra']);
        $this->field('title', 'Nombre del proceso', $this->event['settings']['election_process_name'] ?? ('Elección de Administradores '.substr($this->event['starts_on'], 0, 4)));
        echo '<p class="full muted">El nombre común se configura en Ajustes → Elecciones. El cargo o el asunto distingue cada proceso.</p>';
        $positions = [];
        foreach ($this->reads->all('position_picker') as $p) {
            $positions[$p['id']] = $p['title'];
        }$this->select('position_id', 'Cargo', $positions);
        $this->select('method', 'Método', ['majority' => 'Mayoría','plurality' => 'Pluralidad','ratification' => 'Ratificación']);
        $this->submit('Crear borrador');
        echo '</section><section class="card">';
        $rows = [];
        foreach ($this->reads->all('election_list', [$this->edition]) as $e) {
            $erules = json_decode($e['rules'], true) ?: [];
            $rows[] = [self::e($e['title'].' · '.($e['position_title'] ?? $erules['subject'] ?? '')),self::status($e['method']),'<span class="tag '.($e['status'] === 'closed' ? 'election-closed' : '').'">'.self::status($e['status']).'</span>','<a href="'.self::e($this->url('election', ['id' => $e['id']])).'">Administrar →</a>'];
        }$this->table(['Proceso','Método','Estado','Acción'], $rows);
        echo '</section>';
        $this->end();
    }
    private function election(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $e = $this->c->elections->access($this->u, $id);
        $this->edition = (int)$e['edition_id'];
        $this->event = $this->c->events->edition($this->edition);
        $this->c->elections->expire();
        $r = json_decode($e['rules'], true);
        $this->start($e['title'], 'Administración del proceso · '.self::status($e['method']));
        if ($e['status'] === 'archived') {
            echo '<div class="notice">Elección archivada. La trazabilidad se conserva.</div>';
            $this->end();
            return;
        }
        $savedRequirement = ['' => 'Sin requisito adicional','overseer' => 'Ministro sobreveedor acreditado','associate' => 'Ministro asociado acreditado'][$r['candidate_requirement'] ?? ''] ?? 'No reconocido';
        echo '<section class="card"><h2>Reglas y publicación</h2><p class="muted">Abrir una ronda exige reglas aprobadas. Un empate no declara ganador: requiere una nueva decisión documentada.</p>';
        if (!empty($r['candidate_requirement'])) echo '<p class="notice">Esta elección conserva el requisito anterior: '.self::e($savedRequirement).'. Guarda las reglas para retirarlo de las próximas rondas; las anteriores conservan su fotografía.</p>';
        $this->form('rules', 'election', ['id' => $id,'method_info' => $e['method']]);
        $this->select('denominator', 'Base de mayoría', ['' => 'Seleccionar','eligible' => 'Padrón habilitado con asistencia','cast' => 'Votos emitidos (incluye nulos y abstenciones)','valid' => 'Votos válidos (excluye nulos y abstenciones)'], $r['denominator']);
        $this->select('privacy', 'Privacidad', ['' => 'Seleccionar','secret' => 'Sin vínculo nominal consultable (ver límites en documentación)','identifiable' => 'Identificable: consulta nominal restringida'], $r['privacy']);
        echo '<p class="full notice">El padrón se obtiene automáticamente de la asistencia del día en que se abre cada ronda. Se conserva una fotografía para que cambios posteriores no alteren el resultado.</p>';
        $this->select('district', 'Distrito que vota', ['' => 'Nacional'] + Districts::options(), $r['district'] ?? '');
        $this->field('max_choices', 'Máximo de selecciones por votante', $r['max_choices'] ?? 1, 'number');
        $this->field('seats', 'Puestos a elegir en esta ronda', $r['seats'] ?? 1, 'number');
        $this->select('threshold', 'Umbral', ['absolute' => 'Mayoría absoluta: ⌊N/2⌋ + 1','two_thirds' => 'Al menos dos tercios','three_quarters' => 'Al menos 75 %','percentage' => 'Porcentaje personalizado','fixed' => 'Número fijo aprobado'], $r['threshold'] ?? 'absolute');
        $this->field('threshold_percentage', 'Porcentaje personalizado (0.01 a 100)', isset($r['threshold_basis_points']) && $r['threshold_basis_points'] ? number_format($r['threshold_basis_points'] / 100, 2, '.', '') : '', 'number');
        $this->field('total_winners', 'Integrantes a elegir en rondas sucesivas (CEG: 2)', $r['total_winners'] ?? 1, 'number');
        $this->sourceSelect($r['source_election'] ?? null, $id);
        $this->field('fixed_votes', 'Votos para umbral fijo', $r['fixed_votes'] ?? 0, 'number');
        $this->select('ratification_scope', 'Ratificación (sólo para ese método)', ['person' => 'Individual (1 candidatura)','slate' => 'Planilla completa'], $r['ratification_scope'] ?? 'slate');
        $this->field('approval_reference', 'Acta o referencia de aprobación (opcional)', $r['approval_reference'] ?? '', 'textarea');
        $this->check('allow_abstain', 'Permitir abstención explícita', (bool)($r['allow_abstain'] ?? false));
        $this->check('approved', 'Confirmo que las reglas fueron aprobadas', (bool)$r['approved']);
        $this->check('public_enabled', 'Autorizar proyección pública', (bool)$e['public_enabled']);
        $this->submit('Guardar reglas');
        $general = ($r['process_type'] ?? '') === 'general';
        echo '</section>';
        if (!$general) {
        echo '<section class="card"><h2>Candidaturas</h2>';
        $this->form('candidate', 'election', ['id' => $id]);
        $this->memberSelect();
        $this->field('bio', 'Reseña o currículum', '', 'textarea', true);
        $this->submit('Agregar candidatura');
        $candidates = $this->reads->all('candidate_list', [$id]);
        foreach ($candidates as $ca) {
            echo '<details><summary>'.self::e($ca['first_name'].' '.$ca['last_name'].' · '.$ca['com'].' · '.self::status($ca['grade'])).($ca['active'] ? '' : ' · Retirada').'</summary>';
            $this->form('candidate', 'election', ['id' => $id,'candidate_id' => $ca['id']]);
            $this->field('bio', 'Reseña', $ca['bio'], 'textarea', true);
            $this->check('active', 'Candidatura activa', (bool)$ca['active']);
            $this->submit();
            if ($ca['active']) {
                $this->form('candidate_decline', 'election', ['id'=>$id,'candidate_id'=>$ca['id']]);
                $this->submit('Declinar candidatura');
                $this->form('candidate_remove', 'election', ['id'=>$id,'candidate_id'=>$ca['id']]);
                $this->submit('Eliminar candidatura agregada por error');
            }
            echo '</details>';
        }echo '</section>';
        } else {
            $candidates = [];
            echo '<section class="card"><h2>Asunto sometido a votación</h2><p>'.self::e($r['subject'] ?? '').'</p><p>Opciones: '.self::e(($r['general_options'] ?? '') === 'favor_contra' ? 'A favor / En contra' : 'Sí / No').'.</p></section>';
        }
        echo '<section class="card"><h2>Iniciar elección / siguiente ronda</h2><p>'.($general ? 'Se abrirá la votación sobre el asunto indicado.' : 'Selecciona expresamente quiénes participan en esta ronda. El sistema no inventa eliminatorias ni resuelve empates por orden alfabético.').'</p>';
        $this->form('open', 'election', ['id' => $id]);
        foreach ($candidates as $ca) {
            if ($ca['active']) {
                $this->check('candidates[]', $ca['first_name'].' '.$ca['last_name'], false, (string)$ca['id']);
            }
        }echo '<div class="form-actions"><span data-open-rules-hint'.(!empty($r['approved']) ? ' hidden' : '').'>Guarda y aprueba las reglas antes de iniciar la elección.</span><button type="submit"'.(empty($r['approved']) ? ' disabled' : '').'>INICIAR ELECCIÓN</button></div></form>';
        echo '</section>';
        $rounds = $this->reads->all('round_list', [$id]);
        $previous = $rounds[0] ?? null;
        $previousResult = $previous && $previous['status'] === 'closed' ? json_decode($previous['result'] ?? '{}', true) : [];
        $canRunoff = !empty($previousResult['runoff_candidates']) && (($e['method'] === 'plurality' && ($previousResult['outcome'] ?? '') === 'tie') || ($e['method'] === 'majority' && (($previousResult['outcome'] ?? '') !== 'elected' || count($this->k->all('SELECT candidate_id FROM election_awards WHERE election_id=?', [$id])) < (int)($r['total_winners'] ?? 1))));
        if ($canRunoff) {
            $this->form('runoff', 'election', ['id' => $id]);
            $this->submit('Iniciar desempate / siguiente integrante según resultados');
        } else {
            echo '<p class="muted">El desempate o siguiente integrante se habilita después de una ronda cerrada cuyo resultado requiera otra votación.</p>';
        }
        echo '<section class="card"><h2>Rondas e historial</h2>';
        $this->link('presentation', 'Presentar candidatos y resultados', ['id' => $id]);
        $this->audienceLink((int)$e['edition_id']);
        foreach ($rounds as $round) {
            echo '<details open><summary>Ronda '.$round['number'].' · '.self::status($round['status']).'</summary><p class="hash">Fotografía: '.self::e($round['snapshot_hash']).'</p>';
            $this->link('round_snapshot', 'Ver fotografía de la ronda', ['round_id' => $round['id']]);
            $this->link('participation', 'Participación', ['round_id' => $round['id']]);
            $this->link('identities', 'Consulta nominal autorizada', ['round_id' => $round['id']]);
            if ($round['status'] === 'open') {
                $this->form('close', 'election', ['id' => $id,'round_id' => $round['id']]);
                $this->submit('Cerrar votación ahora');
            } else {
                $this->electionResult($round);
            }echo '</details>';
        }echo '</section><section class="card"><h2>Archivar elección</h2><p>Sólo se puede archivar una elección cerrada. Dos administradores nacionales con permiso de elecciones autorizan con su COM y contraseña; los votos y resultados se conservan.</p>';
        if ((new DualAuthorization($this->k))->eligibleCount('elections') < 2) echo '<p class="notice warning">Se necesitan dos cuentas administrativas nacionales, activas, con usuario propio, con permiso de elecciones y contraseña personal vigente.</p>';
        if ($e['status'] === 'closed') {
            echo '<button type="button" class="secondary" data-open-dialog="archive-dual">Archivar con dos autorizaciones</button><dialog id="archive-dual" class="operation-dialog"><h2>Autorización de archivo</h2>';
            $this->form('archive_together', 'election', ['id'=>$id]);
            $this->field('reason', 'Motivo', '', 'textarea', true);
            $this->field('username_first', 'Usuario del primer administrador', '', 'text', true);
            $this->field('password_first', 'Contraseña del primer administrador', '', 'password', true);
            $this->field('username_second', 'Usuario del segundo administrador', '', 'text', true);
            $this->field('password_second', 'Contraseña del segundo administrador', '', 'password', true);
            echo '<div class="form-actions"><button type="submit">Archivar elección</button><button type="button" class="secondary" data-close-dialog>Cancelar</button></div></form></dialog>';
        } else echo '<p class="muted">Cierra la elección antes de solicitar su archivo.</p>';
        $rows = [];
        foreach ($this->reads->all('archive_requests', [$id]) as $a) {
            $rows[] = array_map(self::e(...), array_values($a));
        }$this->table(['Solicitud','Solicitante','Autoriza','Motivo'], $rows);
        echo '</section>';
        $this->end();
    }
    private function roundSnapshot(): void
    {
        Auth::demand($this->u, 'elections');
        $round = $this->k->one('SELECT * FROM rounds WHERE id=?', [(int)($_GET['round_id'] ?? 0)]);
        Kernel::require($round !== null, 'Ronda inexistente.', 404);
        $election = $this->c->elections->access($this->u, (int)$round['election_id']);
        $this->edition = (int)$election['edition_id'];
        $this->event = $this->c->events->edition($this->edition);
        $this->k->audit((int)$this->u['id'], 'round.snapshot_view', 'round:'.$round['id']);
        $this->start('Fotografía de la ronda', 'Datos conservados al abrir la votación.');
        echo '<section class="card"><h2>Reglas y huella</h2><p class="hash">'.self::e($round['snapshot_hash']).'</p><pre>'.self::e(json_encode(json_decode($round['rules_snapshot'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'</pre></section>';
        $candidates = json_decode($round['candidates_snapshot'], true) ?: [];
        $rows = [];
        foreach ($candidates as $candidate) $rows[] = [self::e(($candidate['first_name'] ?? '').' '.($candidate['last_name'] ?? '')),self::e($candidate['com'] ?? ''),self::e($candidate['grade'] ?? '')];
        echo '<section class="card"><h2>Candidaturas congeladas</h2>'; $this->table(['Nombre','COM','Grado'], $rows, false); echo '</section>';
        $rows = [];
        foreach ($this->k->all('SELECT snapshot FROM round_voters WHERE round_id=? ORDER BY account_id', [(int)$round['id']]) as $voter) {
            $person = json_decode($voter['snapshot'], true) ?: [];
            $rows[] = [self::e(($person['first_name'] ?? '').' '.($person['last_name'] ?? '')),self::e($person['com'] ?? ''),self::e($person['grade'] ?? '')];
        }
        echo '<section class="card"><h2>Padrón congelado</h2>'; $this->table(['Nombre','COM','Grado'], $rows); $this->link('election', 'Regresar', ['id'=>(int)$election['id']]); echo '</section>';
        $this->end();
    }
    private function projection(string $page): void
    {
        if ($page === 'projection' || $page === 'presentation') {
            $this->presentationScreen($page);
            return;
        } else {
            $rid = (int)($_GET['round_id'] ?? 0);
            $data = $page === 'identities' ? $this->c->elections->identities($this->u, $rid) : $this->c->elections->participation($this->u, $rid);
            $this->start($page === 'identities' ? 'Consulta nominal de votos' : 'Participación del padrón', 'Consulta controlada del proceso electoral.');
            echo '<button type="button" data-print>Imprimir</button>';
            $rows = [];
            foreach ($data as $v) {
                $p = json_decode($v['snapshot'], true);
                $rows[] = [self::e($p['first_name'].' '.$p['last_name']),self::e($p['com']),$page === 'identities' ? self::status($v['kind']).self::e(' · candidaturas: '.$v['selections']) : '<span class="'.($v['voted_at'] ? 'green' : 'red').'">'.Icons::html('circle').' '.($v['voted_at'] ? 'Ya votó' : 'No ha votado').'</span>'];
            }$this->table(['Nombre','COM',$page === 'identities' ? 'Voto identificable' : 'Participación'], $rows);
            if ($page === 'participation') {
                echo '<div data-participation="'.$rid.'"></div>';
            }
        }
        $this->end();
    }
    private function portal(): void
    {
        $this->start('Mi participación', 'Tus encuentros, acreditaciones y procesos electorales.');
        if ($this->u['person_id']) {
            $m = $this->reads->one('person_member', [$this->u['person_id']]);
            if ($m && $this->event && !$this->k->one('SELECT id FROM registrations WHERE person_id=? AND edition_id=?', [$this->u['person_id'],$this->edition])) {
                echo '<section class="card"><h2>Confirmar mis datos para esta edición</h2><p>'.self::e($m['com'].' · '.$m['first_name'].' '.$m['last_name'].' · '.$m['grade']).'</p><p>Si necesitas corregirlos, contacta a administración antes de confirmar.</p>';
                $this->link('enroll', 'Continuar registro con primer pago');
                echo '</section>';
            }$rows = [];
            foreach ($this->reads->all('person_history', [$this->u['person_id']]) as $r) {
                $rows[] = [self::e($r['title']),self::status($r['status']),'<a href="'.self::e($this->url('registration', ['id' => $r['id']])).'">Mi expediente y asiento</a>'];
            }$this->table(['Edición','Estado','Acceso'], $rows, count($rows) > 5, 5);
        } else {
            echo '<div class="notice">Tu cuenta no está vinculada a una persona. Administración puede vincularla desde Cuentas y permisos.</div>';
        }if ($this->event) {
            echo '<section class="card"><h2>Elecciones disponibles</h2><div id="voter-elections" data-edition="'.$this->edition.'"></div><div id="election-screen" data-account="'.$this->u['id'].'"></div></section>';
        } else {
            echo '<p class="notice">No hay una edición de Concilio en curso.</p>';
        }$this->end();
    }
    private function account(): void
    {
        $this->accountOctober();
    }
    private function audit(): void
    {
        Kernel::require($this->u['role'] === 'superadmin', 'Acceso restringido.', 403);
        $this->start('Auditoría', 'La huella HMAC permite detectar alteraciones y verificar el orden de las acciones; no cifra sus datos.');
        $rows = [];
        foreach ($this->reads->all('audit_recent') as $a) {
            $rows[] = [self::e($a['id']),self::e(Refinements::local($a['created_at'])),self::e(($a['actor_id'] ?? 'Sistema').(!empty($a['actor_username']) ? ' · '.$a['actor_username'] : '')),self::e($a['action']),self::e($a['entity']),'<code>'.self::e($a['entry_hash']).'</code>'];
        }$this->table(['#','Fecha','Cuenta','Acción','Entidad','Huella'], $rows);
        $this->end();
    }
}
