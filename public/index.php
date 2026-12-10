<?php

declare(strict_types=1);
use Concilio\{Controller,Kernel,Problem,View,Auth};

require dirname(__DIR__).'/app/bootstrap.php';
$controller = new Controller($k);
$user = $controller->auth->current();
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') ? json_decode(file_get_contents('php://input'), true, 64, JSON_THROW_ON_ERROR) : $_POST;
        Kernel::require(is_array($data), 'Solicitud inválida.');
        $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $data['csrf'] ?? '';
        Kernel::require(is_string($csrf) && hash_equals($_SESSION['csrf'], $csrf), 'Tu sesión cambió. Recarga la página.', 403);
        foreach ($_FILES as $key => $file) {
            if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
                $data[$key] = $file;
            }
        }
        // La prueba SMTP puede esperar a un servidor externo: no retener el bloqueo
        // del archivo de sesión durante la conexión de red.
        if (($data['action'] ?? '') === 'smtp_test' && isset($_GET['api'])) {
            session_write_close();
        }
        $result = $controller->action((string)($data['action'] ?? ''), $user, $data);
        if (isset($_GET['api'])) {
            header('Content-Type: application/json');
            echo Kernel::json($result);
            exit;
        }
        if (!empty($result['message'])) {
            $_SESSION['flash'] = $result['message'];
        }
        unset($result['message']);
        header('Location: ?'.http_build_query($result));
        exit;
    }
    if (isset($_GET['api'])) {
        header('Content-Type: application/json');
        $api = $_GET['api'];
        if ($api === 'session') {
            $current = $controller->events->current();
            $available = $user && $user['role'] !== 'user' ? $k->all('SELECT id,title,starts_on,ends_on FROM editions ORDER BY starts_on DESC') : ($current ? [$current] : []);
            echo Kernel::json(['user' => $user ? ['id' => $user['id'],'role' => $user['role'],'username' => $user['username'],'must_reset' => (bool)$user['must_reset']] : null,'csrf' => $_SESSION['csrf'],'editions' => $available,'current_edition' => $current]);
            exit;
        }
        if ($api === 'public') {
            echo Kernel::json((new Concilio\ScreenDisplay($k))->legacyState((int)($_GET['id'] ?? 0), (string)($_GET['token'] ?? '')));
            exit;
        }
        if($api==='screen'){echo Kernel::json((new Concilio\ScreenDisplay($k))->publicState((int)($_GET['edition']??0),(string)($_GET['token']??'')));exit;}
        Kernel::require($user !== null, 'Inicia sesión.', 401);
        if($api==='screen_console'){echo Kernel::json((new Concilio\ScreenDisplay($k))->console($user,(int)($_GET['id']??0)));exit;}
        if($api==='catalog'){echo Kernel::json((new View($controller,$user))->catalogResults((string)($_GET['kind']??'')));exit;}
        if($api==='registrations'){echo Kernel::json((new View($controller,$user))->registrationResults());exit;}
        if($api==='badge_preview'){Kernel::require($user['role']==='superadmin','Sin permiso para diseñar acreditaciones.',403);echo Kernel::json(Concilio\PrintLayouts::preview($k,$user,(int)($_GET['edition']??0),(string)($_GET['slot']??'badge_layout'),empty($_GET['id'])?null:(int)$_GET['id']));exit;}
        if ($api === 'quorum') {
            echo Kernel::json((new Concilio\Revisions($k))->quorum($user, (int)($_GET['edition'] ?? 0), (string)($_GET['date'] ?? date('Y-m-d'))));
            exit;
        }
        if ($api === 'directory') {
            echo Kernel::json((new Concilio\Revisions($k))->directory($user, $_GET));
            exit;
        }
        if ($api === 'church_search') {
            Kernel::require(!$user['must_reset'],'Cambia tu contraseña antes de continuar.',403);
            echo Kernel::json((new Concilio\PastoralDirectory($k))->findChurches($user,(string)($_GET['q']??'')));
            exit;
        }
        if ($api === 'pastor_search') {
            Kernel::require(!$user['must_reset'],'Cambia tu contraseña antes de continuar.',403);
            echo Kernel::json((new Concilio\PastoralDirectory($k))->findPastors($user,(string)($_GET['q']??'')));
            exit;
        }
        if ($api === 'member_card') {
            echo Kernel::json((new Concilio\Revisions($k))->memberCard($user, (int)($_GET['id'] ?? 0)));
            exit;
        }
        if ($api === 'staff_card') {
            echo Kernel::json((new Concilio\Revisions($k))->staffCard($user, (int)($_GET['id'] ?? 0)));
            exit;
        }
        if ($api === 'seat_map') {
            echo Kernel::json(['html' => (new View($controller, $user))->seatPickerFragment((int)($_GET['id'] ?? 0))]);
            exit;
        }
        if ($api === 'seat_assignment') {
            Kernel::require(Auth::assignSeats($user), 'Sin permiso.', 403);
            $controller->registry->accessible($user, (int)($_GET['id'] ?? 0));
            $assigned = $k->one('SELECT s.table_label,s.label FROM seat_assignments a JOIN seats s ON s.id=a.seat_id WHERE a.registration_id=?', [(int)$_GET['id']]);
            Kernel::require($assigned !== null, 'Sin asiento asignado.', 404);
            echo Kernel::json($assigned);
            exit;
        }
        if ($api === 'seat') {
            Auth::demand($user, 'seats');
            Kernel::require($user['district'] === null, 'Requiere alcance nacional.', 403);
            $seat = $k->one('SELECT id,edition_id,table_label,label,disabled,grado_permitido,bloqueo_fuera_rango,(SELECT COUNT(*) FROM seat_assignments a WHERE a.seat_id=s.id) occupied FROM seats s WHERE id=?', [(int)($_GET['id'] ?? 0)]);
            Kernel::require($seat !== null, 'Asiento no encontrado.', 404);
            echo Kernel::json($seat);
            exit;
        }
        if ($api === 'registration') {
            $r = $controller->registry->accessible($user, (int)($_GET['id'] ?? 0), true);
            $contact = $k->one('SELECT email,phone FROM persons WHERE id=?', [$r['person_id']]);
            echo Kernel::json(['id' => $r['id'],'first_name' => $r['first_name'],'last_name' => $r['last_name'],'email' => $contact['email'],'phone' => $contact['phone'],'com'=>$r['com'],'photo'=>$r['photo'],'state'=>(new Concilio\Refinements($k))->state($r),'grade'=>$r['grade']]);
            exit;
        }
        if ($api === 'members') {
            Kernel::require(Auth::can($user, 'registrations') || Auth::can($user, 'members') || Auth::can($user, 'elections'), 'Consulta no autorizada.', 403);
            $q = trim((string)($_GET['q'] ?? ''));
            Kernel::require(mb_strlen($q) >= 2 && mb_strlen($q) <= 100, 'Escribe al menos dos caracteres.');
            [$scope,$params] = Auth::scope($user, 'p');
            $edition = max(0, (int)($_GET['edition'] ?? 0));
            echo Kernel::json($k->all("SELECT m.id,m.com,m.grade,p.first_name,p.last_name,p.district,EXISTS(SELECT 1 FROM registrations r WHERE r.person_id=m.person_id AND r.edition_id=?) inscrito_edicion FROM members m JOIN persons p ON p.id=m.person_id WHERE m.active=1 AND p.tipo_persona='miembro'".$scope." AND (m.com LIKE ? OR CONCAT_WS(' ',p.first_name,p.last_name) LIKE ?) ORDER BY p.last_name LIMIT 20", array_merge([$edition], $params, ['%'.$q.'%','%'.$q.'%'])));
            exit;
        }
        if ($api === 'archive_admin') {
            $capability = ($_GET['purpose'] ?? '') === 'minutes' ? 'registrations' : 'elections';
            Auth::demand($user, $capability);
            Kernel::require($user['district'] === null, 'Requiere alcance nacional.', 403);
            $username = trim((string)($_GET['username'] ?? ''));
            Kernel::require($username !== '' && mb_strlen($username) <= 100, 'Usuario inválido.');
            $account = $k->one("SELECT a.*,p.first_name,p.last_name FROM accounts a LEFT JOIN persons p ON p.id=a.person_id WHERE a.username=? AND a.active=1 AND a.fecha_eliminacion IS NULL AND a.must_reset=0 AND a.role IN ('admin','superadmin')", [$username]);
            $name = $account && $account['district'] === null && Auth::can($account, $capability) ? (trim(($account['first_name'] ?? '').' '.($account['last_name'] ?? '')) ?: $account['username']) : '';
            echo Kernel::json(['name'=>$name]);
            exit;
        }
        if ($api === 'elections') {
            $ed = (int)($_GET['edition'] ?? 0);
            $controller->events->requireCurrent($user, $ed);
            $controller->elections->expire();
            echo Kernel::json($k->all("SELECT e.id,CONCAT(e.title,' · ',COALESCE(p.title,JSON_UNQUOTE(JSON_EXTRACT(e.rules,'$.subject')),'')) title,e.method,e.status FROM elections e LEFT JOIN positions p ON p.id=e.position_id WHERE e.edition_id=? AND e.status='active' AND EXISTS (SELECT 1 FROM rounds r WHERE r.election_id=e.id AND r.status='open' AND r.closes_at>UTC_TIMESTAMP()) ORDER BY e.id DESC", [$ed]));
            exit;
        }
        if ($api === 'state') {
            $e = $k->one('SELECT edition_id FROM elections WHERE id=?', [(int)($_GET['id'] ?? 0)]);
            Kernel::require($e !== null, 'Elección inexistente.', 404);
            $controller->events->requireCurrent($user, (int)$e['edition_id']);
            $state = $controller->elections->state((int)($_GET['id'] ?? 0), $user);
            if ($user['role'] === 'user') {
                $state['elected'] = [];
                if ($state['round']) { $state['round']['result'] = null; }
            }
            echo Kernel::json($state);
            exit;
        }
        if ($api === 'participation') {
            echo Kernel::json($controller->elections->participation($user, (int)$_GET['round_id']));
            exit;
        }
        throw new Problem('API desconocida.', 404);
    }
    $page = (string)($_GET['page'] ?? ($user ? ($user['role'] === 'user' ? 'portal' : 'dashboard') : 'home'));
    if ($page === 'web_access_qr') {
        header('Content-Type: image/png');
        header('Content-Disposition: inline; filename="SIREC7D-acceso-web.png"');
        echo Concilio\WebAccess::qr(Concilio\WebAccess::url($_SERVER));
        exit;
    }
    if ($page === 'mobile') {
        header('Location: /concilioapp/www/');
        exit;
    }
    if($page==='badge_style'){
        Kernel::require($user!==null,'Inicia sesión.',401);$event=$controller->events->edition((int)($_GET['edition']??0));$slot=($_GET['slot']??'')==='badge_layout_staff'?'badge_layout_staff':'badge_layout';header('Content-Type: text/css');echo Concilio\BadgeLayouts::css(Concilio\BadgeLayouts::layout($event['settings'],$slot));exit;
    }
    if ($page === 'payment_receipt') {
        Kernel::require($user !== null, 'Inicia sesión.', 401);
        $bytes = Concilio\PaymentReceipt::download($k, $user, (int)($_GET['id'] ?? 0), (int)($_GET['payment_id'] ?? 0));
        header('Content-Type: application/pdf');
        $filename=Concilio\PaymentReceipt::filename($k,(int)($_GET['id']??0),(int)($_GET['payment_id']??0));
        header('Content-Disposition: attachment; filename="'.$filename.'"; filename*=UTF-8\'\''.rawurlencode($filename));
        echo $bytes;
        exit;
    }
    if ($page === 'member_signature') {
        Kernel::require($user !== null,'Inicia sesión.',401);
        Kernel::require(empty($user['must_reset']),'Cambia tu contraseña antes de continuar.',403);
        $member = (new Concilio\MemberDocuments($k))->member($user,(int)($_GET['id']??0));
        $path = Concilio\MemberCredential::signaturePath($member['firma_credencial']??null);
        Kernel::require($path !== null,'Firma no encontrada.',404);
        header('Content-Type: '.(new finfo(FILEINFO_MIME_TYPE))->file($path));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
    if ($page === 'member_credential') {
        Kernel::require($user !== null, 'Inicia sesión.',401);
        $id = (int)($_GET['id']??0);
        $bytes = Concilio\MemberCredential::issue($k,$user,$id);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="credencial-miembro-'.$id.'.pdf"');
        echo $bytes;
        exit;
    }
    if (in_array($page, ['report_pdf','report_csv'], true)) {
        Kernel::require($user !== null, 'Inicia sesión.', 401);
        $report = (new Concilio\Reports($k))->data($user, (int)($_GET['edition'] ?? 0), $_GET);
        if ($page === 'report_pdf') {
            $bytes = (new Concilio\ReportPdf($report))->bytes();
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="sirec7d-reporte.pdf"');
            echo $bytes;
        } else {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="sirec7d-reporte.csv"');
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            foreach (array_merge([$report['heads']], $report['rows']) as $row) {
                fputcsv($stream, array_map(static fn ($value) => preg_match('/^[=+@\-\t\r]/', (string)$value) ? "'".$value : $value, $row), ',', '"', '');
            }fclose($stream);
        }
        exit;
    }
    if ($page === 'seatstyle') {
        Kernel::require($user !== null, 'Inicia sesión.', 401);
        $ed = (int)($_GET['edition'] ?? 0);
        Kernel::require($user['role'] === 'user' || Auth::can($user, 'seats') || Auth::can($user, 'registrations'), 'Sin permiso para consultar el plano.', 403);
        $plan = Concilio\SeatPlan::reference();
        $seats = $k->all('SELECT * FROM seats WHERE edition_id=? AND visible=1', [$ed]);
        header('Content-Type: text/css');
        foreach ($seats as $seat) {
            $point = $plan['seats'][(int)$seat['label']] ?? null;
            $x = (int)$seat['x'];
            $y = (int)$seat['y'];
            if ($seat['table_label'] === 'Legado' && $point) {
                $x = $point['column'];
                $y = $point['row'];
            }
            if ($x < 1 || $y < 1) {
                $x = 1 + (int)$seat['id'] % 32;
                $y = 1 + intdiv((int)$seat['id'] % 430, 32) * 3;
            }
            echo '.seat-id-'.(int)$seat['id'].'{grid-area:'.$y.'/'.$x.'/'.($y + 1).'/'.($x + 1).'}';
        }
        foreach (Concilio\Layout::tables($k, $ed) as $table) {
            if (!$table['is_active']) {
                continue;
            }$row = (int)$table['fila'];
            $column = (int)$table['columna'];
            $width = (int)$table['ancho'];
            echo '.table-id-'.(int)$table['table_number'].'{grid-area:'.$row.'/'.$column.'/'.($row + (int)$table['alto']).'/'.($column + $width).'}';
        }
        $settings = $controller->events->edition($ed)['settings'];
        foreach (Concilio\Layout::ranges($settings) as $grade => $range) {
            if (preg_match('/^#[A-Fa-f0-9]{6}$/', $range['color'])) {
                echo '.auditorium{--seat-'.$grade.':'.$range['color'].'}';
            }
        }
        if (!empty($settings['background_image']) && preg_match('/^[a-f0-9]{48}\.(png|jpg|webp)$/', $settings['background_image'])) {
            $size = getimagesize(Concilio\Storage::path($settings['background_image']));
            $height = max(600, min(2200, (int)round(900 * $size[1] / $size[0])));
            echo '.auditorium{height:'.$height.'px;background-image:url("?page=file&name='.$settings['background_image'].'")}';
        }
        exit;
    }
    if ($page === 'theme') {
        header('Content-Type: text/css');
        $e = $k->one('SELECT settings FROM editions WHERE id=?', [(int)($_GET['edition'] ?? 0)]);
        $s = json_decode($e['settings'] ?? '{}', true);
        $a = $s['primary_color'] ?? '#142134';
        $b = $s['secondary_color'] ?? '#425774';
        if (preg_match('/^#[0-9a-f]{6}$/i', $a) && preg_match('/^#[0-9a-f]{6}$/i', $b)) {
            echo ':root{--primary:'.$a.';--secondary:'.$b.'}';
        }exit;
    }
    if ($page === 'qr') {
        Kernel::require($user !== null, 'Inicia sesión.', 401);
        $r = !empty($_GET['member']) ? (new Concilio\Revisions($k))->memberCard($user, (int)$_GET['member']) : $controller->registry->accessible($user, (int)($_GET['id'] ?? 0));
        $qr = file_get_contents(Concilio\Badges::ensure($r['com']));
        header('Content-Type: image/png');
        echo $qr;
        exit;
    }
    if ($page === 'church_file') {
        Kernel::require($user !== null && !$user['must_reset'], 'Inicia sesión con una cuenta autorizada.',401);
        Auth::demand($user,'members');
        $directory = new Concilio\PastoralDirectory($k);
        $doc = $directory->rows('SELECT * FROM documentos_iglesia WHERE id=? AND activo=1',[(int)($_GET['id']??0)])[0]??null;
        Kernel::require($doc !== null,'Documento inexistente.',404);
        $directory->church($user,(int)$doc['iglesia_id']);
        $path = Concilio\Storage::path($doc['archivo']);
        Kernel::require(is_file($path),'Archivo inexistente.',404);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="documento-iglesia.pdf"');
        readfile($path);
        exit;
    }
    if ($page === 'file') {
        $name = basename((string)($_GET['name'] ?? ''));
        Kernel::require((bool)preg_match('/^[a-f0-9]{48}\.(jpg|png|webp|pdf)$/', $name), 'Archivo no válido.', 404);
        $public = false;
        foreach ($k->all('SELECT settings FROM editions') as $e) {
            $s = json_decode($e['settings'], true);
            if($user&&in_array($name,array_column($s['badge_assets']??[],'file'),true)){$public=true;break;}
            if (in_array($name, [$s['logo'] ?? null,$s['institution_logo'] ?? null,$s['background_image'] ?? null], true)) {
                $public = true;
            }
        }
        if(!$public&&isset($_GET['screen_edition'],$_GET['screen_token']))$public=(new Concilio\ScreenDisplay($k))->imageAllowed((int)$_GET['screen_edition'],(string)$_GET['screen_token'],$name);
        if (!$public && isset($_GET['election'],$_GET['token'])) {
            $state = $controller->elections->state((int)$_GET['election'], null, (string)$_GET['token']);
            $public = in_array($name, array_column(array_merge($state['round']['candidates'] ?? [], $state['elected'] ?? []), 'photo'), true);
        }
        if (!$public) {
            Kernel::require($user !== null, 'Inicia sesión.', 401);
            $p = $k->one('SELECT id,district FROM persons WHERE photo=?', [$name]);
            $payment = $k->one('SELECT registration_id FROM payments WHERE receipt=? AND fecha_eliminacion IS NULL', [$name]);
            $doc = $k->one('SELECT registration_id FROM registration_documents WHERE filename=? AND fecha_eliminacion IS NULL', [$name]);
            $memberDoc=$k->one('SELECT miembro_id FROM documentos_miembro WHERE archivo=? AND fecha_eliminacion IS NULL',[$name]);
            $minute=$k->one('SELECT id FROM minutas_concilio WHERE archivo=? AND retirado_el IS NULL',[$name]);
            if ($payment || $doc) {
                Kernel::require($user['role'] === 'user' || Auth::can($user, 'registrations') || Auth::can($user, 'payments'), 'No tienes permiso para documentos de inscripción.', 403);
                $controller->registry->accessible($user, (int)($payment['registration_id'] ?? $doc['registration_id']));
            } elseif ($minute) {
                Auth::demand($user, 'registrations');
                Kernel::require($user['district'] === null && in_array($user['role'], ['admin','superadmin'], true), 'Minuta restringida a administración nacional.', 403);
            } elseif ($memberDoc) {
                (new Concilio\MemberDocuments($k))->member($user,(int)$memberDoc['member_id']);
            } elseif ($p) {
                if ($user['role'] === 'user' && (int)$user['person_id'] !== (int)$p['id']) {
                    Kernel::require($k->one("SELECT c.id FROM candidates c JOIN members m ON m.id=c.member_id JOIN elections e ON e.id=c.election_id WHERE m.person_id=? AND e.status IN ('active','closed')", [$p['id']]) !== null, 'Archivo no autorizado.', 403);
                } elseif ($user['district'] !== null) {
                    Kernel::require((int)$user['district'] === (int)$p['district'], 'Archivo fuera de distrito.', 403);
                }
            } else {
                $historical = $k->one("SELECT r.id FROM rounds r JOIN elections e ON e.id=r.election_id WHERE e.status IN ('active','closed') AND JSON_SEARCH(r.candidates_snapshot,'one',?,NULL,'$[*].photo') IS NOT NULL LIMIT 1", [$name]);
                Kernel::require($historical !== null, 'Archivo no autorizado.', 403);
            }
        }
        $path = \Concilio\Storage::path($name);
        Kernel::require(is_file($path), 'Archivo no encontrado.', 404);
        header('Content-Type: '.(new finfo(FILEINFO_MIME_TYPE))->file($path));
        header('Content-Disposition: inline; filename="'.$name.'"');
        if (str_ends_with($name, '.pdf')) {
            header("Content-Security-Policy: sandbox; default-src 'none'");
        }
        readfile($path);
        exit;
    }
    if ($page === 'verify' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $_SESSION['verification_token'] = (string)($_GET['token'] ?? '');
    }
    if($page==='reset_access'&&isset($_GET['token'])){
        $_SESSION['access_recovery_token']=(string)$_GET['token'];header('Location: ?page=reset_access');exit;
    }
    if (!in_array($page, ['home','login','signup','screen','projection','presentations','verify','recover_access','reset_access'], true) && !$user) {
        header('Location: ?page=login');
        exit;
    }
    (new View($controller, $user))->render($page);
} catch (Throwable $e) {
    $status = $e instanceof Problem ? $e->status : 500;
    http_response_code($status);
    $message = $e instanceof Problem ? $e->getMessage() : ($e instanceof PDOException && $e->getCode() === '23000' ? 'El registro ya existe o tiene información vinculada.' : 'No se pudo completar la operación. Consulta el registro del servidor.');
    if (!$e instanceof Problem) {
        error_log((string)$e);
    }
    if (isset($_GET['api'])) {
        header('Content-Type: application/json');
        echo Kernel::json(['error' => $message]);
    } elseif (($data['action'] ?? '') === 'login') {
        $_SESSION['login_error'] = $message;
        $_SESSION['login_username'] = mb_substr((string)($data['username'] ?? ''), 0, 200);
        (new View($controller, null))->render('login');
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($user||in_array($data['action']??'',['recover_request','recover_complete'],true)) && !empty($data['return_page'])) {
        $_SESSION['form_error'] = $message;
        $_SESSION['failed_values'] = array_diff_key($data, array_flip(['password','password_first','password_second','password_confirm','temporary_password','current','operator_password','smtp_password','csrf']));
        $_GET['id'] = $data['id'] ?? 0;
        $_GET['page'] = (string)$data['return_page'];
        $_GET['edition'] = $data['edition'] ?? 0;
        if (($data['action']??'')==='member') {
            if (!empty($data['id'])) $_GET['edit'] = $data['id'];
            else $_GET['new'] = 1;
        }
        if (($data['action']??'')==='church_save' && empty($data['id'])) $_GET['add'] = 1;
        try {
            (new View($controller, $user))->render((string)$data['return_page']);
        } catch (Throwable $secondary) {
            (new View($controller, $user))->error($message);
        }
    } else {
        (new View($controller, $user))->error($message);
    }
}
