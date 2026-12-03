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
    $memberHeadings = [];
    foreach (['churches'=>$church,'grades'=>0,'directory_review'=>0,'member_view'=>$id,'pastoral_credential'=>$id,'members'=>$id] as $page=>$target) {
        $_GET = ['page'=>$page,'id'=>$target];
        if ($page==='members') $_GET['edit'] = $id;
        ob_start();
        try {
            (new View(new Controller($k),$admin))->render($page);
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        ensure(strlen($html)>400,"Vista $page");
        if (in_array($page,['member_view','members'],true)) {
            preg_match_all('~<h[23](?: [^>]*)?>(Identificación|Datos personales, familiares y contacto|Bautismo y nombramientos ministeriales|Servicio ministerial e iglesias|Estudios, ocupación y datos adicionales)</h[23]>~',$html,$sections);
            $memberHeadings[$page] = $sections[1];
            ensure(!str_contains($html,'Apellido paterno') && !str_contains($html,'Apellido materno') && str_contains($html,'Apellidos'),'Apellidos en un único campo');
        }
        if ($page==='member_view') {
            ensure(str_contains($html,'&lt;dato de prueba&gt;'),'Escape de contenido del historial');
            ensure(!str_contains($html,'name="action" value="pastoral_save"') && !str_contains($html,'name="action" value="pastoral_experience"'),'El expediente es de consulta');
        }
        if ($page==='pastoral_credential') ensure(str_contains($html,'28/02/2026'),'Vigencia con entrega en día bisiesto');
    }
    ensure(count($memberHeadings['member_view'])===5 && $memberHeadings['member_view']===$memberHeadings['members'],'Mismos grupos y orden en Ver y Editar');
    ensure(Concilio\AccessMemberFields::date('29/02/00')==='2000-02-29' &&
        Concilio\AccessMemberFields::date('01/11/97')==='1997-11-01' &&
        Concilio\AccessMemberFields::date('00/00/00')===null,'Fechas de Access con validación de calendario');
    ensure(Concilio\AccessMemberFields::experienceDates(['Desde'=>'01/04/06','Hasta'=>'01/01/01'])===['2006-04-01',null],
        'Se conserva el inicio cuando la salida de relleno es anterior');
    ensure(Concilio\AccessMemberFields::memberDate('08/02/52')==='1952-02-08'
        && Concilio\AccessMemberFields::memberDate('08/09/90')==='1990-09-08'
        && Concilio\AccessMemberFields::memberDate('01/01/01')===null,'Fechas ministeriales con año abreviado y valor de relleno');
    $revisions = new Concilio\Revisions($k);
    $inactive = $revisions->directory($admin,['q'=>'BANJ5202080511']);
    ensure($inactive['total']===1 && (int)$inactive['rows'][0]['active']===0,'La búsqueda por COM incluye a miembros inactivos');
    ensure($revisions->directory($admin,['q'=>'BANJ5202080511','member_status'=>'active'])['total']===0,'El filtro de activos sigue excluyendo bajas');
} finally {
    $k->db->rollBack();
}
