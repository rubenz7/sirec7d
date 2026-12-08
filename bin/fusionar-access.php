<?php
declare(strict_types=1);

use Concilio\{AccessIdentity, AccessMemberFields, Districts, Kernel, PlaceholderEmail};

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$args = getopt('', ['archivo:', 'base:', 'aplicar', 'fotos:']);
$db = $args['base'] ?? '';
$file = $args['archivo'] ?? '';
if (!preg_match('/^concilioid7(?:_test_[0-9]+)?$/D', $db) || !is_file($file)) {
    throw new RuntimeException('Indica --archivo y --base. Sin --aplicar la operación se revierte.');
}
$bytes = file_get_contents($file);
$data = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
$hash = hash('sha256', $bytes);
$config = require dirname(__DIR__).'/config/local.php';
$config['dsn'] = "mysql:host=127.0.0.1;dbname=$db;charset=utf8mb4";
$config['db_user'] = getenv('CONCILIO_MIGRATION_USER') ?: 'root';
$config['db_password'] = getenv('CONCILIO_MIGRATION_PASSWORD') ?: '';
$kernel = new Kernel($config);
$pdo = $kernel->db;

function run(PDO $pdo, string $sql, array $params = []): PDOStatement
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement;
}
function save(PDO $pdo, string $table, array $data, bool $update = false): int
{
    $columns = array_keys($data);
    $quoted = array_map(static fn ($c) => "`$c`", $columns);
    $sql = "INSERT INTO `$table` (".implode(',', $quoted).') VALUES ('.implode(',', array_fill(0, count($data), '?')).')';
    if ($update) $sql .= ' ON DUPLICATE KEY UPDATE '.implode(',', array_map(static fn ($c) => "$c=VALUES($c)", array_slice($quoted, 1)));
    run($pdo, $sql, array_values($data));
    return (int)$pdo->lastInsertId();
}
function value(mixed $s, int $limit = 10000): ?string
{
    $s = trim((string)$s);
    return $s === '' ? null : mb_substr($s, 0, $limit);
}
function fecha(mixed $s): ?string
{
    return AccessMemberFields::date($s);
}
function distrito(mixed $s): ?int
{
    $s = trim((string)$s);
    return ctype_digit($s) && (int)$s >= 1 && (int)$s <= 17 ? (int)$s : null;
}
function recoverPhoto(string $dir, string $com): ?string
{
    $file = $dir.'/'.hash('sha256',$com).'.ole';
    if (!is_file($file)) return null;
    $bytes = file_get_contents($file);
    $start = strpos($bytes,"\xFF\xD8\xFF");
    while ($start !== false) {
        $end = strpos($bytes,"\xFF\xD9",$start+3);
        if ($end === false) break;
        $jpeg = substr($bytes,$start,$end+2-$start);
        $size = @getimagesizefromstring($jpeg);
        if ($size && $size[0]*$size[1]<=24000000 && $size[2]===IMAGETYPE_JPEG) {
            $img = @imagecreatefromstring($jpeg);
            if ($img !== false) {
                ob_start();
                imagejpeg($img,null,90);
                return ob_get_clean();
            }
        }
        $start = strpos($bytes,"\xFF\xD8\xFF",$start+3);
    }
    return null;
}

if (!(int)$pdo->query("SELECT GET_LOCK('sirec_fusion_access', 0)")->fetchColumn()) throw new RuntimeException('Hay una fusión en curso.');
try {
$report = $kernel->tx(function () use ($pdo,$kernel,$data,$hash,$args) {
    if (!$pdo->query("SELECT version FROM migraciones WHERE version='034'")->fetchColumn()) throw new RuntimeException('Aplica la migración de siete distritos antes de importar.');
    if ($pdo->query('SELECT COUNT(*) FROM importaciones_directorio')->fetchColumn()) throw new RuntimeException('El directorio ya recibió una importación.');
    if ($pdo->query("SELECT COUNT(*) FROM rondas WHERE estado='open'")->fetchColumn()) throw new RuntimeException('Cierra las rondas antes de fusionar el padrón.');
    $report = [];
    $count = static function(string $key) use (&$report): void { $report[$key] = ($report[$key] ?? 0) + 1; };
    $review = static function(string $table, string $key, string $type, array $detail) use ($pdo,$count): void {
        $count('revision_'.$type);
        save($pdo,'conflictos_migracion_directorio',['origen'=>$table,'clave_origen'=>mb_substr($key,0,100),'tipo'=>$type,'detalle'=>Kernel::json($detail)]);
    };
    $descriptions = [];
    foreach ($data['Distritos'] as $row) {
        $original = distrito($row['Distrito']);
        $label = value($row['Estado'],190);
        if ($original && $label) $descriptions[Districts::LEGACY_MAP[$original]][$original] = $label;
    }
    foreach ($descriptions as $district=>$labels) {
        ksort($labels);
        save($pdo,'distritos_directorio',['numero'=>$district,'descripcion'=>value(implode(' / ',$labels),190)],true);
    }
    $sectors = [];
    foreach ($data['Sectores'] as $i=>$row) {
        $district = distrito($row['Distrito']);
        $sector = value($row['Sector'],80);
        if (!$district || !$sector) { $review('Sectores',(string)$i,'sector_incompleto',$row); continue; }
        $sectors[$district][$sector] = save($pdo,'sectores_directorio',[
            'distrito'=>Districts::LEGACY_MAP[$district],'distrito_origen'=>$district,
            'sector'=>$sector,'ciudades'=>value($row['Cuidades'])]);
        $count('sectores');
    }
    $status = [];
    foreach ($data['Status'] as $row) {
        $label = value($row['Status'],80);
        $status[AccessIdentity::name($label,'')] = [(int)$row['Numero'],$label];
        save($pdo,'estatus_ministeriales',['numero'=>(int)$row['Numero'],'nombre'=>$label],true);
    }
    $status['ENRECESO'] = $status['RECESO'];
    $churches = $churchNames = [];
    $legal = ['Nacionalizacion','Prop_Asociacion_Religiosa','Propiedad_Privada','Otro','Especificar','Superficie','Superficie_Construida','Colinda_Norte','Colinda_Sur','Colinda_Oriente','Colinda_Poniente','Fecha_Permiso_Culto','Fecha_Registro_Pastor'];
    foreach ($data['Iglesias'] as $i=>$row) {
        $number = value($row['No_Iglesia'],60);
        if (!$number) { $review('Iglesias',(string)$i,'iglesia_sin_numero',$row); continue; }
        $name = value($row['Nombre_Iglesia'],190);
        $district = distrito($row['Distrito']);
        $sector = value($row['Sector'],80);
        if (!$district || !$name || ($sector && !isset($sectors[$district][$sector]))) $review('Iglesias',$number,'iglesia_incompleta',$row);
        $id = save($pdo,'iglesias',[
            'numero_iglesia'=>$number,'nombre'=>$name ?? 'Iglesia '.$number,'distrito'=>Districts::LEGACY_MAP[$district] ?? null,'sector_id'=>$sectors[$district][$sector] ?? null,
            'direccion'=>value($row['Direccion'],400),'colonia'=>value($row['Colonia'],190),'localidad'=>value($row['Localidad'],190),
            'estado'=>value($row['Estado'],120),'codigo_postal'=>value($row['CP'],20),'telefono'=>value($row['Telefono'],60),
            'observaciones'=>value($row['Observaciones']),'es_mision'=>(int)(bool)$row['Mision'],
            'datos_juridicos'=>Kernel::json(array_intersect_key($row,array_flip($legal)))]);
        $churches[$number] = $id;
        if ($name) $churchNames[AccessIdentity::name($name,'')][] = $id;
        $count('iglesias');
    }
    $current = $currentSequences = $accessSequences = $emailCounts = $matched = $ids = [];
    $query = 'SELECT m.id,m.com,m.persona_id,m.consecutivo,m.grado,m.es_pastor,m.eliminado_definitivo_el,p.nombres,p.apellidos,p.distrito,p.correo,p.telefono,p.fotografia FROM miembros m JOIN personas p ON p.id=m.persona_id';
    foreach ($pdo->query($query) as $row) {
        $current[AccessIdentity::key($row['com'])] = $row;
        if ($row['consecutivo']) $currentSequences[(int)$row['consecutivo']][] = AccessIdentity::key($row['com']);
    }
    foreach ($data['Pastores'] as $row) {
        if ((int)$row['consec'] > 0) $accessSequences[(int)$row['consec']] = ($accessSequences[(int)$row['consec']] ?? 0) + 1;
        $email = mb_strtolower(trim((string)$row['mail']));
        if ($email !== '') $emailCounts[$email] = ($emailCounts[$email] ?? 0) + 1;
    }
    $grades = ['MIN'=>'ministro','DIAC'=>'diacono','OI'=>'obrero','OBRERO'=>'obrero','MISIONERO'=>'misionero'];
    $profileMap = ['F_Nacimiento'=>['fecha_nacimiento',0],'Lugar_Nacimiento'=>['lugar_nacimiento',200],
        'Lugar_Bautismo'=>['lugar_bautismo',200],'F_Bautismo'=>['fecha_bautismo',0],'Dom_Particular'=>['direccion_actual',250],
        'Colonia'=>['colonia',150],'Localidad'=>['ciudad',150],'Estado'=>['estado',100],'CP'=>['codigo_postal',12],
        'Nombre_Esposa'=>['nombre_esposa',200],'Profesion'=>['profesion',150],'Observaciones'=>['observaciones',10000],
        'fecha_fin'=>['fecha_fallecimiento',0],'No_Iglesia'=>['numero_iglesia',30],'Iglesia'=>['nombre_iglesia',200]];
    foreach (['Min'=>'ministro','Diac'=>'diacono','Obrero'=>'obrero','Oi'=>'obrero'] as $suffix=>$gradeName) {
        $profileMap['F_Nombramiento_'.$suffix] = ['fecha_'.$gradeName,0];
        $profileMap['Oficiante_'.$suffix] = ['oficiante_'.$gradeName,200];
        $profileMap['No_Certificado_'.$suffix] = ['certificado_'.$gradeName,100];
    }
    foreach ($data['Pastores'] as $i=>$row) {
        $com = AccessIdentity::key($row['No_Pastor']);
        $old = $current[$com] ?? null;
        $matched[$com] = true;
        $classification = AccessIdentity::classify($row,$old);
        if (in_array($classification,['sin_com','nombre_revisar','clave_distinta'],true) || mb_strlen($com)>60 || !empty($old['eliminado_definitivo_el'])) {
            $review('Pastores',$com ?: (string)$i,$classification === 'coincidencia' ? 'miembro_eliminado' : $classification,['access'=>$row,'sirec'=>$old]);
            continue;
        }
        $name = value($row['Nombre_Pastor'],100) ?? $old['nombres'] ?? '';
        $surname = value($row['Apellidos_Pastor'],140) ?? $old['apellidos'] ?? '';
        if ($name === '' && $surname === '') { $review('Pastores',$com,'sin_nombre',$row); continue; }
        $district = distrito($row['Distrito']);
        if (!$district) $review('Pastores',$com,'distrito_access_invalido',['origen'=>$row['Distrito'],'sirec'=>$old['distrito']??null]);
        $email = value($row['mail'],190);
        if ($email && (!filter_var($email,FILTER_VALIDATE_EMAIL) || ($emailCounts[mb_strtolower($email)] ?? 0)>1)) $review('Pastores',$com,'correo_revisar',['correo'=>$email]);
        $sequence = (int)$row['consec'];
        $usableSequence = $sequence > 0 && ($accessSequences[$sequence] ?? 0) === 1 && !array_diff($currentSequences[$sequence] ?? [],[$com]);
        if ($sequence > 0 && !$usableSequence) $review('Pastores',$com,'consecutivo_revisar',['consecutivo'=>$sequence]);
        $grade = $grades[AccessIdentity::name($row['Categ_Ministerial'],'')] ?? null;
        if (!$grade) $review('Pastores',$com,'grado_revisar',['origen'=>$row['Categ_Ministerial']]);
        $statusEntry = $status[AccessIdentity::name($row['Status'],'')] ?? null;
        $person = ['nombres'=>$name,'apellidos'=>$surname,'distrito'=>Districts::LEGACY_MAP[$district] ?? $old['distrito'] ?? null,
            'correo'=>$email ?? $old['correo'] ?? null,'telefono'=>value($row['Telefono'],40) ?? $old['telefono'] ?? null];
        $person['correo_provisional'] = (int)PlaceholderEmail::matches((string)$person['correo']);
        $pastor = (int)($row['Asignado'] ?? $old['es_pastor'] ?? false);
        $member = ['grado'=>$grade ?? $old['grado'] ?? 'pendiente','es_pastor'=>$pastor,
            'consecutivo'=>$usableSequence ? $sequence : ($old['consecutivo'] ?? null)];
        if ($usableSequence) $member['consecutivo_origen'] = $sequence;
        $person['consecutivo_miembro'] = $member['consecutivo'];
        if (isset($args['fotos']) && is_file($args['fotos'].'/'.hash('sha256',$com).'.ole')) {
            $photo = recoverPhoto($args['fotos'],$com);
            if ($photo===null) $review('Pastores',$com,'foto_por_verificar',[]);
            else {
                $count('fotos_recuperadas');
                if (isset($args['aplicar'])) {
                    $namePhoto = bin2hex(random_bytes(24)).'.jpg';
                    $path = Concilio\Storage::directory('fotografias').'/'.$namePhoto;
                    $kernel->onRollback(static fn()=>is_file($path) && unlink($path));
                    if (file_put_contents($path,$photo)!==strlen($photo)) throw new RuntimeException('No se pudo guardar una foto de Access.');
                    $person['fotografia'] = $namePhoto;
                }
            }
        }
        if ($old) {
            if (array_intersect_key($old,$person) != array_intersect_key($person,$old) || array_intersect_key($old,$member) != array_intersect_key($member,$old)) {
                $review('Pastores',$com,'valores_anteriores',['sirec'=>$old]);
            }
            // La clave y los ID que usan inscripciones y cuentas conservan su identidad.
            save($pdo,'personas',['id'=>$old['persona_id']]+$person,true);
            save($pdo,'miembros',['id'=>$old['id'],'persona_id'=>$old['persona_id'],'com'=>$old['com']]+$member,true);
            $id = (int)$old['id'];
            $count('actualizados');
        } else {
            $pid = save($pdo,'personas',$person+['pais'=>'MX','nombre_pais'=>'México','tipo_persona'=>'miembro']);
            $active = !$row['finado'] && !in_array($statusEntry[1]??'',['BAJA','Destituido'],true);
            $id = save($pdo,'miembros',['persona_id'=>$pid,'com'=>$com,'activo'=>(int)$active]+$member);
            $count('nuevos');
        }
        $ids[$com] = $id;
        $profile = ['miembro_id'=>$id];
        foreach ($profileMap as $source=>[$target,$limit]) {
            if (in_array($target,['fecha_nacimiento','fecha_bautismo','fecha_diacono','fecha_ministro'],true)) continue;
            $v = $limit ? value($row[$source],$limit) : fecha($row[$source]);
            if ($v !== null) $profile[$target] = $v;
        }
        if (!empty($profile['fecha_bautismo'])) $profile['bautizado'] = 1;
        $profile += AccessMemberFields::mapped($row);
        foreach (['fecha_bautismo','fecha_diacono','fecha_ministro'] as $event) {
            if (isset($profile['fecha_nacimiento'],$profile[$event]) && $profile[$event]<$profile['fecha_nacimiento']) unset($profile[$event]);
        }
        if (!empty($profile['fecha_bautismo'])) $profile['bautizado'] = 1;
        if ($row['finado'] !== null) $profile['finado'] = (int)(bool)$row['finado'];
        if ($statusEntry) $profile['estatus'] = $statusEntry[1] === 'Medio Tiempo' ? 'Medio tiempo' : ($statusEntry[1] === 'Activo NO Pastor' ? 'Activo NO pastor' : $statusEntry[1]);
        $before = run($pdo,'SELECT * FROM fichas_miembro WHERE miembro_id=?',[$id])->fetch();
        if ($before && count($profile)>1) $review('Pastores',$com,'ficha_anterior',$before);
        if (count($profile)>1) save($pdo,'fichas_miembro',$profile,true);
        $churchNumber = value($row['No_Iglesia'],60);
        if ($churchNumber && !isset($churches[$churchNumber])) $review('Pastores',$com,'iglesia_no_encontrada',['numero'=>$churchNumber]);
        save($pdo,'datos_pastorales',['miembro_id'=>$id,'iglesia_id'=>$churches[$churchNumber]??null,'estatus_id'=>$statusEntry[0]??null,
            'consecutivo'=>$usableSequence ? $sequence : null,'entrega_credencial'=>AccessMemberFields::memberDate($row['F_Entrega_Cred']),
            'impresion_credencial'=>AccessMemberFields::memberDate($row['F_Impresion_Cred']),'primera_dedicacion'=>fecha($row['F_Primera_Ded']),
            'folio_2013'=>value($row['Folio_2013'],100),'datos_origen'=>Kernel::json(array_diff_key($row,array_flip(['Nombre_Com','Categ_Ministerial2','Dom14','Lun15','Mar16','Mie17','Jue18','Vie19','Sab20'])))]);
    }
    foreach (array_diff_key($current,$matched) as $com=>$old) $review('SIREC',(string)$com,'distrito_por_confirmar',['distrito'=>$old['distrito']]);
    foreach ($data['Iglesias'] as $row) {
        $number = value($row['No_Iglesia'],60);
        $com = AccessIdentity::key($row['No_Pastor']);
        if (!$number || $com==='') continue;
        if (isset($ids[$com])) run($pdo,'UPDATE iglesias SET pastor_id=? WHERE id=?',[$ids[$com],$churches[$number]]);
        else $review('Iglesias',$number,'pastor_no_vinculado',['com'=>$com]);
    }
    foreach ($data['ExperienciaPastoral'] as $i=>$row) {
        $com = AccessIdentity::key($row['No_Pastor']);
        if (!isset($ids[$com])) { $review('ExperienciaPastoral',(string)$i,'pastor_no_vinculado',$row); continue; }
        $name = value($row['Congregacion'],255);
        $matches = $churchNames[AccessIdentity::name($name,'')] ?? [];
        if (count($matches)!==1) $review('ExperienciaPastoral',(string)$i,'congregacion_por_verificar',$row);
        [$from,$until] = AccessMemberFields::experienceDates($row);
        save($pdo,'experiencia_pastoral',['miembro_id'=>$ids[$com],'iglesia_id'=>count($matches)===1 ? $matches[0] : null,'congregacion_original'=>$name,
            'numero_origen'=>$row['Numero'],'fecha_desde'=>$from,'fecha_hasta'=>$until,
            'motivo_salida'=>value($row['Motivo']),'requiere_revision'=>(int)(count($matches)!==1)]);
        $count('experiencias');
    }
    foreach (['D'=>'diacono','M'=>'ministro','O'=>'obrero','P'=>'pastor'] as $suffix=>$type) {
        foreach ($data['Nombramiento_'.$suffix] as $row) {
            $com = AccessIdentity::key($row['No_Pastor']);
            $folio = value($row['Folio'],100);
            if (!isset($ids[$com]) || !$folio) { $review('Nombramiento_'.$suffix,(string)$row['Id'],'nombramiento_por_verificar',$row); continue; }
            save($pdo,'nombramientos_pastorales',['miembro_id'=>$ids[$com],'tipo'=>$type,'folio'=>$folio,'id_origen'=>(string)$row['Id']]);
            $count('nombramientos');
        }
    }
    $max = (int)$pdo->query('SELECT COALESCE(MAX(consecutivo),0) FROM miembros WHERE consecutivo BETWEEN 1 AND 9999')->fetchColumn();
    run($pdo,"UPDATE consecutivos SET numero=GREATEST(numero,?) WHERE nombre='com'",[$max]);
    save($pdo,'consecutivos',['nombre'=>'pastor','numero'=>max(array_keys($accessSequences) ?: [0])]);
    save($pdo,'importaciones_directorio',['huella'=>$hash,'resultado'=>Kernel::json($report)]);
    $kernel->audit(null,'directory.access_import','directory',['sha256'=>$hash,'conteos'=>$report]);
    if (!isset($args['aplicar'])) {
        // Kernel::tx debe recibir una excepción para revertir la simulación.
        throw new LogicException(Kernel::json($report), 1234);
    }
    return $report;
});
} catch (LogicException $e) {
    if ($e->getCode() !== 1234) throw $e;
    $report = json_decode($e->getMessage(), true, 512, JSON_THROW_ON_ERROR);
}
echo Kernel::json(['base'=>$db,'aplicada'=>isset($args['aplicar']),'resultado'=>$report]).PHP_EOL;
