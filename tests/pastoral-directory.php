<?php
declare(strict_types=1);
use Concilio\{Controller,Kernel,PastoralDirectory,Problem,View};
require dirname(__DIR__).'/vendor/autoload.php';
$db = $argv[1] ?? '';
if (!preg_match('/^concilioid7_test_[0-9]+$/D',$db)) throw new RuntimeException('Indica una base de ensayo con una importación aplicada.');
$config = require dirname(__DIR__).'/config/local.php';
$config['dsn'] = "mysql:host=127.0.0.1;dbname=$db;charset=utf8mb4";
$config['db_user'] = 'root';
$config['db_password'] = '';
$k = new Kernel($config);
$service = new PastoralDirectory($k);
$admin = $k->one("SELECT * FROM accounts WHERE role='superadmin' AND active=1 LIMIT 1");
if (!$admin) throw new RuntimeException('Falta una cuenta para el ensayo.');
$_SESSION = ['csrf'=>'test'];
$k->db->beginTransaction();
function ensure(bool $ok,string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo "OK $name\n";
}
try {
    $suffix = bin2hex(random_bytes(4));
    $grade = 'prueba_'.$suffix;
    $service->save($admin,'grade_save',['grade_key'=>$grade,'nombre'=>"Grado $suffix",'abreviatura'=>'PR.']);
    ensure(isset($service->grades()[$grade]),'Alta de un grado');
    $service->save($admin,'grade_toggle',['grade_key'=>$grade]);
    ensure(!isset($service->grades()[$grade]) && isset($service->grades(true)[$grade]),'Archivo de grado conserva referencias');
    $church = $service->save($admin,'church_save',['numero_iglesia'=>$suffix,'nombre'=>'Templo de prueba','church_district'=>17,'latitud'=>'19.5','longitud'=>'-99.1']);
    ensure((int)$service->church($admin,$church)['distrito']===17,'Alta de iglesia y distrito 17');
    $districtAdmin = array_replace($admin,['role'=>'admin','district'=>16,'capabilities'=>'["members"]']);
    try {
        $service->church($districtAdmin,$church);
        throw new RuntimeException('Rechazo de acceso fuera del distrito');
    } catch (Problem $e) {
        ensure(true,'Rechazo de acceso fuera del distrito');
    }
    $id = (int)$service->rows('SELECT miembro_id FROM datos_pastorales p JOIN miembros m ON m.id=p.miembro_id WHERE m.es_pastor=1 LIMIT 1')[0]['miembro_id'];
    $service->saveProfile($admin,$id,['pastoral_church'=>$church,'entrega_credencial'=>'2024-02-29']);
    $service->saveExperience($admin,$id,['experience_church'=>$church,'date_from'=>'2020-02-29','exit_reason'=>'<dato de prueba>']);
    foreach (['churches'=>$church,'grades'=>0,'directory_review'=>0,'member_view'=>$id,'pastoral_credential'=>$id] as $page=>$target) {
        $_GET = ['page'=>$page,'id'=>$target];
        ob_start();
        try {
            (new View(new Controller($k),$admin))->render($page);
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        ensure(strlen($html)>400,"Vista $page");
        if ($page==='member_view') ensure(str_contains($html,'&lt;dato de prueba&gt;'),'Escape de contenido del historial');
        if ($page==='pastoral_credential') ensure(str_contains($html,'28/02/2026'),'Vigencia con entrega en día bisiesto');
    }
} finally {
    $k->db->rollBack();
}
