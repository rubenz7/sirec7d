<?php

declare(strict_types=1);

use Concilio\{AccessIdentity, Districts, Kernel, LegacyEncoding, MemberCredential, Storage};

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$options = getopt('', ['base:', 'origen:', 'aplicar']);
$database = $options['base'] ?? '';
$origin = realpath($options['origen'] ?? dirname(__DIR__,2).'/sicoip');
if (!preg_match('/^concilioid7(?:_test_[0-9]+)?$/D',$database) || !$origin || !is_dir($origin.'/fotos')) {
    throw new RuntimeException('Indica --base y la carpeta --origen de SICOIP. Sin --aplicar sólo se clasifica.');
}
$config = require dirname(__DIR__).'/config/local.php';
$config['dsn'] = "mysql:host=127.0.0.1;dbname=$database;charset=utf8mb4";
$config['db_user'] = getenv('CONCILIO_MIGRATION_USER') ?: 'root';
$config['db_password'] = getenv('CONCILIO_MIGRATION_PASSWORD') ?: '';
$k = new Kernel($config);
$rows = $k->db->query('SELECT * FROM sicoip.membresia ORDER BY idmb')->fetchAll();

function sicoipText(mixed $value,int $length): ?string
{
    $value = mb_substr(trim(LegacyEncoding::repair((string)$value)),0,$length);
    return $value === '' ? null : $value;
}

function sicoipIdentity(?string $first,?string $last): string
{
    return AccessIdentity::name(LegacyEncoding::repair((string)$first),LegacyEncoding::repair((string)$last));
}

function sicoipMedia(Kernel $k,string $directory,?string $reference,int $member,string $category,bool $apply,?string $sandbox): ?string
{
    if (!$reference || basename(str_replace('\\','/',$reference)) !== $reference) return null;
    $file = realpath($directory.'/'.$reference);
    $root = realpath($directory);
    if (!$file || !$root || dirname($file)!==$root || !is_file($file)) return null;
    $type = @getimagesize($file)[2] ?? null;
    $extension = match($type) { IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',default=>null };
    if (!$extension) return null;
    $hash = hash_file('sha256',$file);
    Kernel::require($hash !== false,'No se pudo verificar la imagen de origen.');
    $name = substr(hash('sha256',"sicoip:$category:$member:$hash"),0,48).'.'.$extension;
    if (!$apply) return $name;
    $targetDirectory = $sandbox ? $sandbox.'/uploads/'.$category : Storage::directory($category);
    if (!is_dir($targetDirectory)) mkdir($targetDirectory,0700,true);
    $target = $targetDirectory.'/'.$name;
    if (is_file($target)) {
        Kernel::require(hash_file('sha256',$target)===$hash,'La imagen de destino difiere del contenido esperado.');
        return $name;
    }
    $k->onRollback(static function () use ($target) { if (is_file($target)) unlink($target); });
    Kernel::require(copy($file,$target) && hash_file('sha256',$target)===$hash,'No se pudo copiar y verificar la imagen.');
    return $name;
}

$apply = isset($options['aplicar']);
$sandbox = $database === 'concilioid7' ? null : dirname(__DIR__).'/storage/sicoip-tests/'.$database;
$templateFolder = $sandbox ? $sandbox.'/plantillas' : MemberCredential::backgroundDirectory();
$templates = [];
foreach (MemberCredential::TEMPLATES as $design) {
    foreach (['Frente','Atras'] as $side) {
        $name = $side.'_'.$design.'.jpg';
        $path = $origin.'/admin/fpdf/images/'.$name;
        Kernel::require((@getimagesize($path)[2]??null)===IMAGETYPE_JPEG,'No se encontró la plantilla válida '.$name.'.');
        $templates[$name] = $path;
    }
}
Kernel::require((bool)$k->db->query("SELECT GET_LOCK('sirec_importar_sicoip',0)")->fetchColumn(),'Ya hay una importación de SICOIP en curso.');
try {
    $report = $k->tx(function () use ($k,$rows,$origin,$apply,$sandbox,$templates,$templateFolder) {
        if ($apply && !is_dir($templateFolder)) mkdir($templateFolder,0700,true);
        foreach ($apply ? $templates : [] as $name=>$source) {
            $target = $templateFolder.'/'.$name;
            if (is_file($target)) {
                Kernel::require(hash_file('sha256',$target)===hash_file('sha256',$source),'La plantilla de destino ya existe con distinto contenido.');
                continue;
            }
            $k->onRollback(static function () use ($target) { if (is_file($target)) unlink($target); });
            Kernel::require(copy($source,$target) && hash_file('sha256',$target)===hash_file('sha256',$source),'No se pudo verificar la plantilla '.$name.'.');
        }
        $members = $names = $sourceKeys = [];
        foreach ($k->db->query('SELECT m.*,p.nombres,p.apellidos,p.fotografia,p.distrito,p.tipo_persona FROM miembros m JOIN personas p ON p.id=m.persona_id') as $member) {
            $members[AccessIdentity::key($member['com'])] = $member;
            $names[sicoipIdentity($member['nombres'],$member['apellidos'])] = true;
        }
        foreach ($rows as $row) {
            $com = AccessIdentity::key($row['keymb']);
            if ($com!=='') $sourceKeys[$com] = ($sourceKeys[$com]??0)+1;
        }
        $seen = $k->db->query('SELECT id_origen,huella_origen FROM migracion_sicoip')->fetchAll(PDO::FETCH_KEY_PAIR);
        $report = ['origen'=>count($rows),'vinculados'=>0,'altas'=>0,'revision'=>0,'ya_procesados'=>0,'fotos'=>0,'fotos_sustituidas'=>0,'firmas'=>0,'archivos_ausentes'=>0,
            'motivos'=>[]];
        $grades = ['Ministro'=>'ministro','Diacono'=>'diacono','Obrero'=>'obrero','Ninguno'=>'ninguno'];
        foreach ($rows as $row) {
            $sourceId = (int)$row['idmb'];
            $payload = Kernel::json($row);
            $hash = hash('sha256',$payload);
            if (isset($seen[$sourceId])) {
                Kernel::require($seen[$sourceId]===$hash,'SICOIP cambió después de importar. Revisa el registro de origen '.$sourceId.'.');
                $report['ya_procesados']++;
                continue;
            }
            $com = AccessIdentity::key($row['keymb']);
            $name = sicoipIdentity($row['namemb'],$row['lastmb']);
            $member = $members[$com]??null;
            $district = Districts::LEGACY_MAP[(int)$row['distrito']]??null;
            $grade = $grades[$row['rangomb']]??null;
            $issue = match(true) {
                $com==='' => 'sicoip_sin_com',
                $sourceKeys[$com]>1 => 'sicoip_com_duplicada',
                $name==='' || !preg_match('/^[A-Z0-9-]{5,60}$/D',$com) => 'sicoip_identidad_incompleta',
                $member && $name!==sicoipIdentity($member['nombres'],$member['apellidos']) => 'sicoip_nombre_distinto',
                $member && ($member['eliminado_definitivo_el'] || !$member['activo'] || $member['tipo_persona']!=='miembro') => 'sicoip_miembro_inactivo',
                !$member && isset($names[$name]) => 'sicoip_nombre_con_otra_com',
                !$member && (!$district || !$grade || $grade==='ninguno') => 'sicoip_datos_por_confirmar',
                default => null,
            };
            $memberId = $member['id']??null;
            if ($issue) {
                $report['revision']++;
                $report['motivos'][$issue] = ($report['motivos'][$issue]??0)+1;
                if ($apply) {
                    $k->run('INSERT INTO conflictos_migracion_directorio(origen,clave_origen,tipo,detalle) VALUES(?,?,?,?)',
                        ['SICOIP',(string)$sourceId,$issue,Kernel::json(['com'=>$com,'nombre'=>sicoipText($row['namemb'],100),'apellidos'=>sicoipText($row['lastmb'],140),'distrito_origen'=>$row['distrito']])]);
                }
                $state = 'revision';
                $memberId = null;
            } else {
                $state = $member ? 'vinculado' : 'importado';
                $report[$member ? 'vinculados' : 'altas']++;
                if ($apply && !$member) {
                    $k->run("INSERT INTO personas(nombres,apellidos,distrito,pais,nombre_pais) VALUES(?,?,?,'MX','México')",
                        [sicoipText($row['namemb'],100),sicoipText($row['lastmb'],140),$district]);
                    $person = $k->id();
                    $k->run('INSERT INTO miembros(persona_id,com,grado,es_pastor) VALUES(?,?,?,?)',[$person,$com,$grade,(int)($row['cargomb']==='Pastor')]);
                    $memberId = $k->id();
                } else {
                    $person = $member['persona_id']??null;
                }
                $mediaKey = (int)($memberId??$sourceId);
                $photo = sicoipMedia($k,$origin.'/fotos',trim((string)$row['fotomb']),$mediaKey,'fotografias',$apply,$sandbox);
                $signature = sicoipMedia($k,$origin.'/fotos/firmas',trim((string)$row['firmamb']),$mediaKey,'firmas/miembros',$apply,$sandbox);
                $report['fotos'] += (int)($photo!==null);
                $report['fotos_sustituidas'] += (int)($photo && !empty($member['fotografia']) && $member['fotografia']!==$photo);
                $report['firmas'] += (int)($signature!==null);
                $report['archivos_ausentes'] += (int)(!empty($row['fotomb']) && !$photo)+(int)(!empty($row['firmamb']) && !$signature);
                if ($apply) {
                    $email = sicoipText($row['emailmb'],190);
                    if (!filter_var($email,FILTER_VALIDATE_EMAIL)) $email = null;
                    $k->run("UPDATE personas SET fotografia=COALESCE(?,fotografia),correo=COALESCE(NULLIF(correo,''),?),telefono=COALESCE(NULLIF(telefono,''),?),distrito=COALESCE(distrito,?) WHERE id=?",
                        [$photo,$email,sicoipText($row['phonemb'],40),$district,$person]);
                    if ($signature) $k->run('UPDATE miembros SET firma_credencial=? WHERE id=?',[$signature,$memberId]);
                    $fields = ['direccion_actual'=>['addressmb',250],'colonia'=>['colonymb',150],'ciudad'=>['citymb',150],
                        'estado'=>['statemb',100],'sector'=>['numsecmb',50],'estatus'=>['tipomb',30]];
                    $keys = array_keys($fields);
                    $values = array_map(static fn(array $f)=>sicoipText($row[$f[0]],$f[1]),$fields);
                    $updates = implode(',',array_map(static fn(string $field)=>"$field=COALESCE(NULLIF($field,''),VALUES($field))",$keys));
                    $k->run('INSERT INTO fichas_miembro(miembro_id,'.implode(',',$keys).') VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE '.$updates,
                        [$memberId,...array_values($values)]);
                }
            }
            if ($apply) $k->run('INSERT INTO migracion_sicoip(id_origen,miembro_id,estado,datos_origen,huella_origen) VALUES(?,?,?,?,?)',
                [$sourceId,$memberId,$state,$payload,$hash]);
        }
        if ($apply && $report['origen']!==$report['ya_procesados']) $k->audit(null,'directory.sicoip_import','directory',$report);
        return $report;
    });
    echo Kernel::json(['base'=>$database,'aplicada'=>$apply,'resultado'=>$report]).PHP_EOL;
} finally {
    $k->db->query("SELECT RELEASE_LOCK('sirec_importar_sicoip')");
}
