<?php
declare(strict_types=1);
use Concilio\{Controller,EventReaders,Kernel,PastoralDirectory,Problem,TrashBin,View};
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
    $k->run("INSERT INTO iglesias(numero_iglesia,nombre,distrito) VALUES('17970','Secuencia histórica de prueba',4),('04971','Número reservado por legado',3)");
    ensure($service->nextChurchNumber(4)==='04972','Numeración usa distrito asignado y omite un código histórico ocupado');
    $number = $service->nextChurchNumber(7);
    $church = $service->save($admin,'church_save',['nombre'=>'Templo de prueba','church_district'=>7,'church_sector'=>$suffix,'latitud'=>'19.5','longitud'=>'-99.1']);
    ensure($service->church($admin,$church)['numero_iglesia']===$number,'Numeración por prefijo sin cambiar códigos existentes');
    ensure($service->churchListing($admin,['q'=>$number,'district'=>7,'has_pastor'=>'no'])['total']===1,'Búsqueda de iglesia por número y filtros');
    $regional = array_replace($admin,['role'=>'admin','district'=>6,'capabilities'=>'["members"]']);
    ensure($service->churchListing($regional,['q'=>$number])['total']===0,'El buscador respeta el distrito del administrador');
    ensure((int)$service->church($admin,$church)['distrito']===7,'Alta de iglesia y distrito 7');
    $pastor = $k->one("SELECT m.com FROM members m JOIN persons p ON p.id=m.person_id WHERE m.active=1 AND p.tipo_persona='miembro' AND p.district=7 AND m.com REGEXP '^[A-Za-z0-9-]+$' ORDER BY m.id LIMIT 1");
    ensure($service->findPastors($admin,$pastor['com'])[0]['com']===$pastor['com'],'El buscador de pastor encuentra la COM activa');
    ensure($service->findPastors($regional,$pastor['com'])===[],'La búsqueda de pastor respeta el alcance distrital');
    $service->save($admin,'church_save',['id'=>$church,'nombre'=>'Templo de prueba','church_district'=>7,'legal_Croquis'=>'Croquis de prueba','observaciones'=>'Nota de prueba','pastor_com'=>$pastor['com']]);
    $record = $service->church($admin,$church);
    ensure($record['observaciones']==='Nota de prueba' && (int)$record['pastor_id']>0 && json_decode($record['datos_juridicos'],true)['Croquis']==='Croquis de prueba','Guardado único actualiza pastor, datos jurídicos y observaciones');
    $service->save($admin,'church_save',['id'=>$church,'nombre'=>'Templo de prueba','church_district'=>7]);
    ensure(json_decode($service->church($admin,$church)['datos_juridicos'],true)['Croquis']==='Croquis de prueba','Guardar el expediente conserva los datos jurídicos');
    $service->save($admin,'grade_delete',['grade_key'=>$grade,'confirmed'=>'1']);
    ensure(!isset($service->grades()[$grade]) && $k->one('SELECT eliminado_el FROM grados_ministeriales WHERE clave=?',[$grade])['eliminado_el']!==null,'El grado eliminado desaparece de nuevas asignaciones');
    $service->save($admin,'grade_delete',['grade_key'=>'ministro','confirmed'=>'1']);
    ensure(!isset($service->grades()['ministro']) && isset($service->grades(true)['ministro']),'Eliminar un grado en uso conserva sus referencias históricas');
    ensure($service->findChurches($admin,$number)[0]['nombre']==='Templo de prueba','Búsqueda de iglesia por número');
    try {
        $service->save($admin,'church_toggle',['id'=>$church,'church_active'=>'0']);
        throw new RuntimeException('El archivo omitió su confirmación');
    } catch (Problem $error) {
        ensure((int)$service->church($admin,$church)['activo']===1,'El archivo exige confirmación');
    }
    $service->save($admin,'church_toggle',['id'=>$church,'church_active'=>'0','confirmed'=>'1']);
    ensure($service->findChurches($admin,$number)===[],'La iglesia archivada sale del buscador de asignaciones');
    $service->save($admin,'church_toggle',['id'=>$church,'church_active'=>'1','confirmed'=>'1']);
    $service->save($admin,'church_trash',['id'=>$church,'confirmed'=>'1']);
    $trash = new TrashBin($k);
    $item = array_values(array_filter($trash->listing($admin),static fn($entry)=>$entry['kind']==='iglesia' && (int)$entry['objeto_id']===$church))[0];
    ensure($service->findChurches($admin,$number)===[],'Enviar iglesia a papelera la retira del directorio');
    $trash->restore($admin,(int)$item['id']);
    ensure((bool)$service->church($admin,$church)['activo'],'Restaurar iglesia repone su estado anterior');
    $edition = $k->one('SELECT id FROM editions ORDER BY id DESC LIMIT 1');
    $readerEvent = ['id'=>(int)$edition['id'],'settings'=>[]];
    $breakfast = new DateTimeImmutable('2030-01-02 07:45:00');
    $serviceId = EventReaders::resolve($k,$admin,$readerEvent,'staff',$breakfast);
    ensure(EventReaders::resolve($k,$admin,$readerEvent,'staff',$breakfast)===$serviceId,'Reintento conserva el mismo desayuno del día');
    ensure(EventReaders::resolve($k,$admin,$readerEvent,'staff',$breakfast->modify('+1 day'))!==$serviceId,'Dos fechas generan servicios distintos');
    ensure(EventReaders::resolve($k,$admin,$readerEvent,'staff',$breakfast->setTime(14,0))!==$serviceId,'Desayuno y comida son servicios independientes');
    try {
        EventReaders::resolve($k,$admin,$readerEvent,'staff',$breakfast->setTime(10,0));
        throw new RuntimeException('Se aceptó un desayuno fuera de horario');
    } catch (Problem) {
        ensure(true,'El lector restringe el horario local');
    }
    ensure((int)$service->church($admin,$church)['activo']===1,'Reactivación de iglesia');
    $districtAdmin = array_replace($admin,['role'=>'admin','district'=>6,'capabilities'=>'["members"]']);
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
    ensure(count($revisions->directory($admin,['page_size'=>200])['rows'])===200,'Paginación de 200 miembros');
    (new Controller($k))->action('member',$admin,[
        'first_name'=>'Persona','last_name'=>'Ensayo '.$suffix,'fecha_nacimiento'=>'29-02-1980',
        'grade'=>'ninguno','pastor'=>'1','active'=>'1','country'=>'MX','district'=>'7',
        'estado_civil'=>'Sin especificar','direccion_actual'=>'Domicilio de ensayo','colonia'=>'Colonia',
        'ciudad'=>'Localidad','estado'=>'Estado','sector'=>'1','estatus'=>'Encargado',
        'grado_estudios'=>'Licenciatura (pasante)','numero_iglesia'=>$number,'nombre_iglesia'=>'Debe tomarse del catálogo',
        'impresion_credencial'=>'10-11-2026','entrega_credencial'=>'12-11-2026',
    ]);
    $saved = $service->rows('SELECT m.grado,m.consecutivo,f.fecha_nacimiento,f.nombre_iglesia,d.impresion_credencial,d.entrega_credencial
        FROM miembros m JOIN personas p ON p.id=m.persona_id JOIN fichas_miembro f ON f.miembro_id=m.id
        JOIN datos_pastorales d ON d.miembro_id=m.id WHERE p.apellidos=?',['Ensayo '.$suffix])[0];
    ensure($saved['grado']==='ninguno' && $saved['fecha_nacimiento']==='1980-02-29' && (int)$saved['consecutivo']>0,'Alta guarda fecha y asigna COM y consecutivo');
    ensure($saved['nombre_iglesia']==='Templo de prueba' && $saved['impresion_credencial']==='2026-11-10' && $saved['entrega_credencial']==='2026-11-12','Alta vincula la iglesia y guarda ambas fechas de credencial');
} finally {
    $k->db->rollBack();
}
