<?php

declare(strict_types=1);

use Concilio\{AccessIdentity, AccessMemberFields, Districts, Kernel, LegacyEncoding, PastoralDirectory, Storage};

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$options = getopt('', ['archivo:', 'base:', 'fotos:', 'aplicar']);
$database = $options['base'] ?? '';
$file = $options['archivo'] ?? '';
$photos = isset($options['fotos']) ? realpath($options['fotos']) : null;
if (!preg_match('/^concilioid7(?:_test_[0-9]+)?$/D',$database) || !is_file($file)) {
    throw new RuntimeException('Indica --base y --archivo. Añade --aplicar para guardar las resoluciones.');
}
Kernel::require($photos===null || ($photos && is_dir($photos)),'La carpeta de fotos exportadas no existe.');
$bytes = file_get_contents($file);
$source = json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
$fingerprint = hash('sha256',$bytes);
$config = require dirname(__DIR__).'/config/local.php';
$config['dsn'] = "mysql:host=127.0.0.1;dbname=$database;charset=utf8mb4";
$config['db_user'] = getenv('CONCILIO_MIGRATION_USER') ?: 'root';
$config['db_password'] = getenv('CONCILIO_MIGRATION_PASSWORD') ?: '';
$k = new Kernel($config);
Kernel::require((bool)$k->one('SELECT huella FROM importaciones_directorio WHERE huella=?',[$fingerprint]),
    'El archivo debe ser el mismo que se utilizó para fusionar el directorio.');

function sourceName(?string $value): string
{
    return AccessIdentity::name(LegacyEncoding::repair((string)$value),null);
}

function sameName(?array $member,?string $names,?string $surnames): bool
{
    return $member && sourceName($names)!=='' && sourceName($surnames)!==''
        && sourceName($member['nombres'])===sourceName($names)
        && sourceName($member['apellidos'])===sourceName($surnames);
}

function only(array $rows): ?array
{
    return count($rows)===1 ? reset($rows) : null;
}

function indexRows(array $rows,string $key,callable $normalize): array
{
    $result = [];
    foreach ($rows as $row) {
        $value = $normalize($row[$key]??null);
        if ($value !== '') $result[$value][] = $row;
    }
    return $result;
}

function experienceKey(array $row): string
{
    return Kernel::json([(int)$row['miembro_id'],$row['numero_origen']===null?null:(int)$row['numero_origen'],
        trim((string)$row['congregacion_original']),trim((string)$row['motivo_salida'])]);
}

function accessPortrait(string $directory,string $com): ?\GdImage
{
    $path = $directory.'/'.hash('sha256',$com).'.ole';
    if (!is_file($path) || filesize($path)>8000000) return null;
    $bytes = file_get_contents($path);
    if ($bytes===false) return null;
    $start = strpos($bytes,"\xFF\xD8\xFF");
    if ($start===false) return null;
    $jpeg = substr($bytes,$start);
    $size = @getimagesizefromstring($jpeg);
    if (!$size || $size[2]!==IMAGETYPE_JPEG || $size[0]<90 || $size[1]<90 || $size[0]*$size[1]>24000000) return null;
    $image = @imagecreatefromstring($jpeg);
    return $image ?: null;
}

$apply = isset($options['aplicar']);
Kernel::require((bool)$k->db->query("SELECT GET_LOCK('sirec_fusion_access',0)")->fetchColumn(),'Hay una fusión en curso.');
try {
    $report = $k->tx(function () use ($k,$source,$fingerprint,$apply,$photos,$database) {
        $members = array_column($k->db->query('SELECT m.id,m.com,m.consecutivo,m.persona_id,p.nombres,p.apellidos,p.distrito,p.fotografia,
            d.iglesia_id FROM miembros m JOIN personas p ON p.id=m.persona_id
            LEFT JOIN datos_pastorales d ON d.miembro_id=m.id
            WHERE m.activo=1 AND m.eliminado_definitivo_el IS NULL AND p.tipo_persona=\'miembro\'')->fetchAll(),null,'com');
        $pastors = indexRows($source['Pastores'],'No_Pastor',AccessIdentity::key(...));
        $sourceSequences = indexRows($source['Pastores'],'consec',static fn ($n)=>trim((string)$n));
        $sourceChurches = indexRows($source['Iglesias'],'No_Iglesia',static fn ($n)=>trim((string)$n));
        $sourceChurchNames = indexRows($source['Iglesias'],'Nombre_Iglesia',sourceName(...));
        $churches = $k->db->query('SELECT i.* FROM iglesias i WHERE i.activo=1 AND i.eliminado_definitivo_el IS NULL'
            .PastoralDirectory::outsideTrash())->fetchAll();
        $churchNames = indexRows($churches,'nombre',sourceName(...));
        $findChurch = static function (?array $origin) use ($churchNames): ?array {
            if (!$origin) return null;
            $candidates = $churchNames[sourceName($origin['Nombre_Iglesia'])]??[];
            $district = Districts::LEGACY_MAP[(int)$origin['Distrito']]??null;
            $locality = sourceName($origin['Localidad']);
            return only(array_filter($candidates,static fn ($current)=>
                ($district===null || $district===(int)$current['distrito']) &&
                ($locality==='' || $locality===sourceName($current['localidad'])) &&
                ($district!==null || $locality!=='' || trim((string)$origin['No_Iglesia'])===$current['numero_iglesia'])));
        };
        $experiences = [];
        foreach ($k->db->query('SELECT * FROM experiencia_pastoral') as $row) $experiences[experienceKey($row)][] = $row;
        $photoOrigins = indexRows($k->db->query("SELECT x.miembro_id,m.com,p.fotografia,s.keymb,s.fotomb,s.namemb,s.lastmb
            FROM migracion_sicoip x JOIN sicoip.membresia s ON s.idmb=x.id_origen
            JOIN miembros m ON m.id=x.miembro_id JOIN personas p ON p.id=m.persona_id
            WHERE x.estado IN ('vinculado','importado') AND p.fotografia IS NOT NULL")->fetchAll(),
            'com',AccessIdentity::key(...));
        $hasVerifiedPhoto = static function (string $com,array $member) use ($photoOrigins): bool {
            $row = only($photoOrigins[$com]??[]);
            if (!$row || AccessIdentity::key($row['keymb'])!==$com || !sameName($member,$row['namemb'],$row['lastmb'])) return false;
            $filename = trim((string)$row['fotomb']);
            if ($filename==='' || basename(str_replace('\\','/',$filename))!==$filename) return false;
            $original = dirname(__DIR__,2).'/sicoip/fotos/'.$filename;
            $current = Storage::path($row['fotografia']);
            return is_file($original) && is_file($current) && hash_file('sha256',$original)===hash_file('sha256',$current);
        };
        $appointments = ['Nombramiento_D'=>'diacono','Nombramiento_M'=>'ministro','Nombramiento_P'=>'pastor'];
        $appointmentRows = [];
        foreach ($appointments as $table=>$type) $appointmentRows[$table] = indexRows($source[$table],'Id',static fn ($id)=>(string)$id);
        $report = ['revisadas'=>0,'resueltas'=>[],'pendientes'=>[]];
        $closures = [];
        $query = "SELECT * FROM conflictos_migracion_directorio WHERE resuelto_el IS NULL AND origen<>'SICOIP' AND "
            .PastoralDirectory::IMPORT_ISSUES.' ORDER BY id'.($apply?' FOR UPDATE':'');
        foreach ($k->db->query($query)->fetchAll() as $issue) {
            $report['revisadas']++;
            $detail = json_decode($issue['detalle'],true,512,JSON_THROW_ON_ERROR);
            $type = $issue['tipo'];
            $origin = $issue['origen'];
            $key = $issue['clave_origen'];
            $com = AccessIdentity::key($detail['No_Pastor']??$detail['com']??$key);
            $member = $members[$com]??null;
            $pastor = only($pastors[$com]??[]);
            $verified = $pastor && sameName($member,$pastor['Nombre_Pastor'],$pastor['Apellidos_Pastor']);
            $resolution = null;
            if (isset($appointments[$origin])) {
                $appointment = only($appointmentRows[$origin][$key]??[]);
                if ($appointment && AccessIdentity::key($appointment['No_Pastor'])===AccessIdentity::key($detail['No_Pastor'])
                    && trim((string)$appointment['Folio'])===trim((string)$detail['Folio'])) {
                    $folio = trim((string)$appointment['Folio']);
                    if ($folio==='' && AccessIdentity::key($appointment['No_Pastor'])==='') {
                        $resolution = 'fila_vacia_en_access';
                    } elseif ($verified && $folio!=='' && mb_strlen($folio)<=100) {
                        $saved = $k->one('SELECT miembro_id,folio FROM nombramientos_pastorales WHERE tipo=? AND id_origen=?',[$appointments[$origin],$key]);
                        if (!$saved || ((int)$saved['member_id']===(int)$member['id'] && $saved['folio']===$folio)) {
                            if (!$saved && $apply) $k->run('INSERT INTO nombramientos_pastorales(miembro_id,tipo,folio,id_origen) VALUES(?,?,?,?)',
                                [$member['id'],$appointments[$origin],$folio,$key]);
                            $resolution = $saved ? 'nombramiento_ya_vinculado' : 'nombramiento_vinculado';
                        }
                    }
                }
            } elseif ($origin==='Iglesias' && $type==='iglesia_sin_numero') {
                $entry = $source[$origin][$key]??null;
                if ($entry && !array_diff_assoc($entry,$detail)
                    && !array_filter($entry,static fn ($value)=>!in_array(trim((string)$value),['','0'],true))) {
                    $resolution = 'fila_vacia_en_access';
                }
            } elseif ($origin==='Iglesias' && $type==='pastor_no_vinculado') {
                $churchOrigin = only($sourceChurches[$key]??[]);
                $church = $findChurch($churchOrigin);
                if ($church && AccessIdentity::key($churchOrigin['No_Pastor'])===$com
                    && ($verified || sameName($member,$churchOrigin['Nombre_Pastor'],$churchOrigin['Apellidos_Pastor']))
                    && (empty($church['pastor_id']) || (int)$church['pastor_id']===(int)$member['id'])) {
                    if (!$apply || $church['pastor_id'] || $k->run('UPDATE iglesias SET pastor_id=? WHERE id=? AND pastor_id IS NULL',[$member['id'],$church['id']])) {
                        $resolution = 'pastor_verificado_en_access';
                    }
                }
            } elseif ($origin==='ExperienciaPastoral' && $verified) {
                $entry = $source[$origin][$key]??null;
                if ($entry && !array_diff_assoc($entry,$detail)) {
                    $match = only($sourceChurchNames[sourceName($entry['Congregacion'])]??[]);
                    $church = $findChurch($match);
                    $values = ['miembro_id'=>$member['id'],'numero_origen'=>$entry['Numero'],
                        'congregacion_original'=>$entry['Congregacion'],'motivo_salida'=>$entry['Motivo']];
                    $matches = $experiences[experienceKey($values)]??[];
                    $existing = only($matches);
                    if ($church && $existing && $existing['id'] && (!$existing['iglesia_id'] || (int)$existing['iglesia_id']===(int)$church['id'])) {
                        if ($apply) $k->run('UPDATE experiencia_pastoral SET iglesia_id=?,requiere_revision=0 WHERE id=?',
                            [$church['id'],$existing['id']]);
                        $resolution = 'congregacion_verificada_en_access';
                    } elseif ($church && !$matches && $type==='pastor_no_vinculado') {
                        [$from,$until] = AccessMemberFields::experienceDates($entry);
                        if (!$from || !$until || $from<=$until) {
                            if ($apply) $k->run('INSERT INTO experiencia_pastoral(miembro_id,iglesia_id,congregacion_original,numero_origen,fecha_desde,fecha_hasta,motivo_salida)
                                VALUES(?,?,?,?,?,?,?)',[$member['id'],$church['id'],$entry['Congregacion'],$entry['Numero'],$from,$until,$entry['Motivo']]);
                            $experiences[experienceKey($values)] = [['id'=>null,'iglesia_id'=>$church['id']]];
                            $resolution = 'experiencia_vinculada';
                        }
                    }
                }
            } elseif ($verified) {
                $seq = (int)($detail['consecutivo']??0);
                $district = Districts::LEGACY_MAP[(int)$pastor['Distrito']]??null;
                $church = $type==='iglesia_no_encontrada' ? $findChurch(only($sourceChurches[trim((string)$pastor['No_Iglesia'])]??[])) : null;
                $resolution = match (true) {
                    $type==='nombre_revisar' => 'com_y_nombre_coinciden',
                    $type==='foto_por_verificar' && $hasVerifiedPhoto($com,$member) => 'foto_vigente_verificada_con_sicoip',
                    $type==='distrito_por_confirmar' && $district && $district===(int)$member['distrito'] => 'distrito_coincide',
                    $type==='consecutivo_revisar' && $seq>0 && $seq===(int)$pastor['consec'] && $seq===(int)$member['consecutivo']
                        && count($sourceSequences[$seq]??[])===1
                        && (int)$k->one('SELECT COUNT(*) n FROM miembros WHERE consecutivo=?',[$seq])['n']===1 => 'consecutivo_unico_y_coincidente',
                    $church && (int)$member['iglesia_id']===(int)$church['id'] => 'iglesia_ya_vinculada',
                    default => null,
                };
                if (!$resolution && $type==='foto_por_verificar' && $photos && !$member['fotografia']) {
                    $portrait = accessPortrait($photos,$com);
                    if ($portrait) {
                        if ($apply) {
                            $person = $k->one('SELECT fotografia AS foto_actual FROM personas WHERE id=? FOR UPDATE',[$member['persona_id']]);
                            if (!$person || $person['foto_actual']) {
                                $report['pendientes'][$origin.'/'.$type] = ($report['pendientes'][$origin.'/'.$type]??0)+1;
                                continue;
                            }
                            $directory = $database==='concilioid7' ? Storage::directory('fotografias')
                                : dirname(__DIR__).'/storage/sicoip-tests/'.$database.'/uploads/fotografias';
                            if (!is_dir($directory)) mkdir($directory,0700,true);
                            $name = bin2hex(random_bytes(24)).'.jpg';
                            $path = $directory.'/'.$name;
                            $k->onRollback(static fn()=>is_file($path) && unlink($path));
                            Kernel::require(imagejpeg($portrait,$path,90) && is_file($path) && filesize($path)>0,'No se pudo guardar la fotografía de Access.');
                            $k->run('UPDATE personas SET fotografia=? WHERE id=?',[$name,$member['persona_id']]);
                        }
                        $resolution = 'foto_recuperada_de_access';
                    }
                }
            }
            $bucket = $resolution ? 'resueltas' : 'pendientes';
            $label = $origin.'/'.$type;
            $report[$bucket][$label] = ($report[$bucket][$label]??0)+1;
            if (!$resolution) continue;
            $closures[(int)$issue['id']] = $resolution;
            if ($apply) $k->run("UPDATE conflictos_migracion_directorio SET resuelto_el=UTC_TIMESTAMP(),
                detalle=JSON_SET(IF(JSON_TYPE(detalle)='OBJECT',detalle,JSON_OBJECT('datos_originales',detalle)),'$.resolucion_verificada',?) WHERE id=?",
                [$resolution,$issue['id']]);
        }
        if ($apply && $closures) $k->audit(null,'directory.access_review','directory',['fuente_sha256'=>$fingerprint,'resoluciones'=>$closures]);
        ksort($report['resueltas']);
        ksort($report['pendientes']);
        return $report;
    });
    echo Kernel::json(['base'=>$database,'aplicada'=>$apply,'resultado'=>$report]).PHP_EOL;
} finally {
    $k->db->query("SELECT RELEASE_LOCK('sirec_fusion_access')");
}
