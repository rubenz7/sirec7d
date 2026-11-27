<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
$adminDb = new PDO('mysql:host=127.0.0.1;dbname=concilioid7;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$testUsername = 'verificacion_http_'.bin2hex(random_bytes(6));
$password = bin2hex(random_bytes(20));
$insert = $adminDb->prepare("INSERT INTO cuentas(usuario,contrasena_hash,rol,permisos) VALUES(?,?,'superadmin','[]')");
$insert->execute([$testUsername,password_hash($password, PASSWORD_DEFAULT)]);
$testAccount = (int)$adminDb->lastInsertId();
$base = getenv('SIREC_TEST_BASE') ?: 'http://localhost/concilio/public/index.php';
$cookie = $root.'/storage/http-test-cookies.txt';
$results = [];
function fetchPage(string $url, ?array $data = null): array
{
    global $cookie;
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true,CURLOPT_COOKIEJAR => $cookie,CURLOPT_COOKIEFILE => $cookie,CURLOPT_FOLLOWLOCATION => false,CURLOPT_TIMEOUT => 30]);
    if ($data !== null) {
        curl_setopt($c, CURLOPT_POST, true);
        curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($data));
    }$body = curl_exec($c);
    $status = curl_getinfo($c, CURLINFO_HTTP_CODE);
    if ($body === false) {
        throw new RuntimeException(curl_error($c));
    }curl_close($c);
    return [$status,$body];
}
function test(bool $ok, string $label): void
{
    global $results;
    if (!$ok) {
        throw new RuntimeException('FAIL '.$label);
    }$results[] = $label;
    echo 'OK '.$label."\n";
}
try {
    [$status,$body] = fetchPage($base);
    test($status === 200 && str_contains($body, 'login-card') && !str_contains($body, 'Próximos encuentros'), 'Página principal muestra sólo acceso SIREC 7D');
    [$status,$body] = fetchPage($base.'?api=session');
    $s = json_decode($body, true);
    test($status === 200 && isset($s['csrf']), 'API de sesión');
    [$status,$body] = fetchPage($base, ['action' => 'login','username' => 'cuenta_inexistente_'.bin2hex(random_bytes(4)),'password' => 'incorrecta','csrf' => $s['csrf']]);
    test($status === 401 && str_contains($body, 'Usuario o contraseña incorrectos.') && str_contains($body, 'name="password"') && str_contains($body, 'data-password-toggle'), 'Error de acceso conserva formulario y opción de mostrar contraseña');
    [$status] = fetchPage($base.'?api=login', ['action' => 'login','username' => $testUsername,'password' => $password]);
    test($status === 403, 'CSRF obligatorio en acceso');
    [$status,$body] = fetchPage($base.'?api=login', ['action' => 'login','username' => $testUsername,'password' => $password,'csrf' => $s['csrf']]);
    test($status === 200, 'Inicio de sesión con hash y renovación de sesión');
    [, $sessionBody] = fetchPage($base.'?api=session');
    $s = json_decode($sessionBody, true);
    [$status,$body] = fetchPage($base, ['action' => 'personnel','return_page' => 'personnel','edition' => 1,'area_personal_id' => 0,'first_name' => 'Conservar formulario','last_name' => 'Prueba','csrf' => $s['csrf']]);
    test($status === 422 && str_contains($body, 'Selecciona un área') && str_contains($body, 'value="Conservar formulario"') && str_contains($body, 'Agregar personal'), 'Error conserva formulario y datos en la misma pantalla');
    foreach (['dashboard','settings','members','users','registrations','seats','scanner','positions','elections','audit','portal','account','reports','personnel','guests','areas','quorum','trash','presentations','mobile_access'] as $p) {
        [$status,$body] = fetchPage($base.'?page='.$p.'&edition=1');
        test($status === 200 && str_contains($body, '</html>') && !str_contains($body, 'Fatal error') && !str_contains($body, 'Warning:') && !str_contains($body,'No se pudo completar la operación'), 'Vista '.$p);
        if (in_array($p, ['settings','registrations','members','personnel','elections','quorum','account','dashboard','seats','users','guests','audit','areas','trash'], true)) {
            if (!is_dir($root.'/storage/qa')) {
                mkdir($root.'/storage/qa', 0700, true);
            }file_put_contents($root.'/storage/qa/'.$p.'.html', $body);
        }
    }
    [$status,$body]=fetchPage($base.'?page=presentation&id=1&edition=1');test($status===200&&str_contains($body,'id="presentation-console"')&&!str_contains($body,'id="audience-screen"'),'Control administrativo usa una pantalla separada del público');
    [$status,$body]=fetchPage($base.'?api=screen_console&id=1');$consoleData=json_decode($body,true);test($status===200&&isset($consoleData['viewer_url'],$consoleData['display']['revision']),'API de control entrega enlace público independiente');
    $viewerUrl=$consoleData['viewer_url'];$viewerQuery=parse_url($viewerUrl,PHP_URL_QUERY);parse_str($viewerQuery,$viewerParams);
    [$status,$body]=fetchPage($base.'?'.$viewerQuery);test($status===200&&str_contains($body,'id="audience-screen"')&&!str_contains($body,'<button')&&!str_contains($body,'sidebar'),'Pantalla de conciliares no incluye botones ni navegación administrativa');
    [$status,$body]=fetchPage($base.'?api=screen&edition='.$viewerParams['edition'].'&token='.$viewerParams['token']);$viewerData=json_decode($body,true);test($status===200&&isset($viewerData['mode'],$viewerData['edition']),'Pantalla consulta estado autorizado en tiempo real');
    [$status]=fetchPage($base.'?api=screen&edition='.$viewerParams['edition'].'&token=incorrecto');test($status===403,'Estado público rechaza tokens incorrectos');
    foreach(['personnel','guests','areas'] as$kind){
        [$status,$body]=fetchPage($base.'?api=catalog&kind='.$kind.'&edition=1&q=zz_no_coincidencia_2026');
        $catalog=json_decode($body,true);
        test($status===200&&isset($catalog['html'],$catalog['total'],$catalog['pages'])&&$catalog['total']===0,'Catálogo AJAX autenticado: '.$kind);
    }
    [$status,$body] = fetchPage($base.'?api=members&q=AR');
    $matches = json_decode($body, true);
    test($status === 200 && count($matches) > 0 && isset($matches[0]['com'],$matches[0]['grade'],$matches[0]['district']), 'Consulta Ajax entrega COM, nombre, grado y distrito');
    [$status,$body] = fetchPage($base.'?api=directory&q=AR&list_page=1');
    $directory = json_decode($body, true);
    test($status === 200 && count($directory['rows']) <= 25 && $directory['total'] > 0, 'Directorio Ajax pagina en el servidor');
    [$status,$body] = fetchPage($base.'?api=quorum&edition=1&date=2023-07-31');
    $quorum = json_decode($body, true);
    test($status === 200 && isset($quorum['attended'],$quorum['expected'],$quorum['signal']), 'Consulta de quórum en tiempo real');
    $staff = $adminDb->query("SELECT id FROM inscripciones WHERE tipo_participante='staff' LIMIT 1")->fetchColumn();
    [$status,$body] = fetchPage($base.'?page=registration&id='.$staff);
    test($status === 200 && str_contains($body, 'Expediente de personal') && !str_contains($body, 'Documentos de inscripción') && !str_contains($body, 'Reemplazar QR') && !str_contains($body, 'Mesas y asientos</h2>'), 'Expediente de personal excluye controles de conciliares');
    [$status,$body] = fetchPage($base.'?page=report_pdf&edition=1&report=attendance&period=range&date=&date_from=2023-07-31&date_to=2023-08-01');
    test($status === 200 && str_starts_with($body, '%PDF-'), 'PDF de asistencia por período con campo de día vacío');
    [$status,$body] = fetchPage($base.'?page=report_pdf&edition=1&report=payments');
    test($status === 200 && str_starts_with($body, '%PDF-'), 'Descarga autenticada de reporte PDF');
    [$status,$body] = fetchPage($base.'?page=report_csv&edition=1&report=attendance&date=2023-07-31');
    test($status === 200 && str_starts_with($body, "\xEF\xBB\xBF"), 'Exportación CSV de reporte diario');
    [$status,$body] = fetchPage($base.'?page=registration&id=1');
    test($status === 200 && str_contains($body, 'Documentos de inscripción'), 'Expediente integrado');
    file_put_contents($root.'/storage/qa/registration.html',$body);
    $memberId=(int)$adminDb->query('SELECT id FROM miembros ORDER BY id LIMIT 1')->fetchColumn();
    [$status,$memberBody]=fetchPage($base.'?page=member_view&id='.$memberId);
    test($status===200&&str_contains($memberBody,'member-readonly')&&!str_contains($memberBody,'name="first_name"'),'Consulta de miembro muestra expediente sin campos editables');
    file_put_contents($root.'/storage/qa/member_view.html',$memberBody);
    test(str_contains($body,'data-record-id="1"')&&str_contains($body,'id="photo-dialog"')&&str_contains($body,'id="payment-dialog"'),'Expediente integra fotografía, pagos y vista previa de mensajes');
    [$status,$body]=fetchPage($base.'?api=registrations&edition=1&page_size=25&list_page=1');$list=json_decode($body,true);
    test($status===200&&$list['total']>0&&substr_count($list['html'],'data-registration-edit=')<=25,'Inscripciones Ajax pagina en servidor');
    [$status,$body]=fetchPage($base.'?api=badge_preview&edition=1&id=1');$preview=json_decode($body,true);
    test($status===200&&$preview['registration_id']==1&&isset($preview['values']['com'],$preview['images']['qr']),'Diseñador obtiene vista previa con datos reales autorizados');
    [$status,$body] = fetchPage($base.'?page=qr&id=1');
    test($status === 200 && str_starts_with($body, "\x89PNG"), 'Generación real de QR PNG');
    require_once $root.'/vendor/autoload.php';
    $decoded = (new \chillerlan\QRCode\QRCode())->readFromBlob($body);
    $key = $adminDb->query('SELECT COALESCE(m.com,p.clave_personal) FROM inscripciones i JOIN personas p ON p.id=i.persona_id LEFT JOIN miembros m ON m.persona_id=p.id WHERE i.id=1')->fetchColumn();
    test((string)$decoded === $key, 'PNG decodificado contiene la clave COM y no un token aleatorio');
    [$status,$body]=fetchPage($base.'?page=web_access_qr');
    test($status===200&&str_starts_with($body,"\x89PNG"),'QR de acceso web disponible como PNG');
    $webQr=(string)(new \chillerlan\QRCode\QRCode())->readFromBlob($body);
    test(str_ends_with($webQr,'/concilioapp/www/')&&!str_contains($webQr,'localhost')&&!str_contains($webQr,'password'),'QR abre el cliente web desde el teléfono sin credenciales');

    $payment = $adminDb->query('SELECT id,inscripcion_id FROM pagos ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    [$status,$body] = fetchPage($base.'?page=payment_receipt&id='.$payment['inscripcion_id'].'&payment_id='.$payment['id']);
    test($status === 200 && str_starts_with($body, '%PDF-') && str_contains($body, '/MediaBox [0 0 396.00 612.00]'), 'Recibo descargable de pago en media carta');
    foreach (['config/local.php','storage/import-report.json','bin/install.php','database/001_schema.sql','tests/http.php','vendor/composer/installed.json','node_modules/@fortawesome/fontawesome-free/package.json'] as $path) {
        [$status] = fetchPage('http://localhost/concilio/'.$path);
        test(in_array($status, [403,404], true), 'Directorio privado protegido: '.$path);
    }
    [$status,$body] = fetchPage('http://localhost/concilioapp/www/');
    test($status === 200 && str_contains($body, 'mobile-login'), 'Cliente móvil disponible');
    [$status,$body] = fetchPage($base.'?api=session');
    $s = json_decode($body, true);
    fetchPage($base.'?api=logout', ['action' => 'logout','csrf' => $s['csrf']]);
    [$status,$body]=fetchPage($base.'?'.$viewerQuery);test($status===200&&str_contains($body,'id="audience-screen"'),'Conciliares abren la pantalla sin sesión administrativa');
    [$status]=fetchPage($base.'?api=screen_console&id=1');test($status===401,'API de control no está disponible anónimamente');
    [$status,$body]=fetchPage($base.'?page=recover_access');test($status===200&&str_contains($body,'name="com"')&&str_contains($body,'name="email"'),'Recuperación de conciliar accesible sin sesión');
    [, $sessionBody]=fetchPage($base.'?api=session');$recoverySession=json_decode($sessionBody,true);
    [$status]=fetchPage($base.'?api=code_verify',['action'=>'code_verify','code'=>'123456']);test($status===403,'Código de acceso exige CSRF');
    [$status,$body]=fetchPage($base.'?api=code_verify',['action'=>'code_verify','code'=>'123456','csrf'=>$recoverySession['csrf']]);test($status===403&&str_contains($body,'inválido'),'Código sin solicitud previa es rechazado');

    [$status,$body]=fetchPage($base.'?api=recover_request',['action'=>'recover_request','com'=>'NO-EXISTE-PRUEBA','email'=>'sin@example.invalid','csrf'=>$recoverySession['csrf']]);test($status===200&&str_contains($body,'Si los datos coinciden'),'Solicitud de recuperación no revela existencia de la cuenta');
    [$status,$body]=fetchPage($base.'?page=recover_access');test($status===200&&str_contains($body,'Si los datos coinciden'),'Recuperación muestra confirmación en su propio formulario');
    [$status,$body]=fetchPage($base,['action'=>'recover_complete','return_page'=>'reset_access','password'=>'Personal-no-valida-2026!','password_confirm'=>'Personal-no-valida-2026!','csrf'=>$recoverySession['csrf']]);test($status===422&&str_contains($body,'name="password_confirm"')&&str_contains($body,'Enlace vencido'),'Enlace inválido conserva formulario de nueva contraseña');
    [$status,$body]=fetchPage($base.'?page=presentation&id=1');test($status===302,'Presentación administrativa requiere sesión');
    [$status,$body]=fetchPage($base);test($status===200&&str_contains($body,'login-card')&&!str_contains($body,'Registro guardado correctamente'),'Cerrar sesión regresa al login sin mensaje de guardado');
    file_put_contents($root.'/storage/http-report.json', json_encode(['passed' => count($results),'checks' => $results,'at' => gmdate('c')], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    echo 'PASS '.count($results)." comprobaciones HTTP\n";
} finally {
    $deactivate = $adminDb->prepare("UPDATE cuentas SET activo=0,rol='user',permisos='[]',version_sesion=version_sesion+1 WHERE id=?");
    $deactivate->execute([$testAccount]);
    if (is_file($cookie)) {
        unlink($cookie);
    }
}
