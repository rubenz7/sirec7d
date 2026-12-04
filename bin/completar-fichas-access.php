<?php
declare(strict_types=1);
use Concilio\{AccessIdentity,AccessMemberFields,Kernel};
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$opts = getopt('', ['archivo:','base:','aplicar']);
$db = $opts['base']??'';
if (!preg_match('/^concilioid7(?:_test_[0-9]+)?$/D',$db) || !is_file($opts['archivo']??'')) {
    throw new RuntimeException('Indica --base y --archivo. Añade --aplicar para confirmar.');
}
$bytes = file_get_contents($opts['archivo']);
$source = json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
$config = require dirname(__DIR__).'/config/local.php';
$config['dsn'] = "mysql:host=127.0.0.1;dbname=$db;charset=utf8mb4";
$config['db_user'] = getenv('CONCILIO_MIGRATION_USER') ?: 'root';
$config['db_password'] = getenv('CONCILIO_MIGRATION_PASSWORD') ?: '';
$k = new Kernel($config);
$pdo = $k->db;
$fingerprint = $pdo->prepare('SELECT 1 FROM importaciones_directorio WHERE huella=?');
$fingerprint->execute([hash('sha256',$bytes)]);
if (!$fingerprint->fetchColumn()) throw new RuntimeException('La fuente no coincide con la empleada en la fusión de este directorio.');
$summary = ['fichas_completadas'=>0,'fechas_de_miembros'=>[],'fechas_recuperadas'=>0,'asignaciones_actualizadas'=>0,'estudios_actualizados'=>0,'estudios_sin_clasificar'=>0,'fechas_credencial'=>['impresion_credencial'=>0,'entrega_credencial'=>0],'fechas_sin_resolver'=>0];
$pdo->beginTransaction();
try {
    $profiles = $pdo->query('SELECT d.datos_origen,d.impresion_credencial,d.entrega_credencial,f.* FROM datos_pastorales d JOIN fichas_miembro f ON f.miembro_id=d.miembro_id WHERE d.datos_origen IS NOT NULL FOR UPDATE');
    foreach ($profiles->fetchAll() as $row) {
        $original = json_decode($row['datos_origen'],true,512,JSON_THROW_ON_ERROR);
        $mapped = AccessMemberFields::mapped($original);
        if (trim((string)($original['Escolaridad']??''))!=='' && !isset($mapped['grado_estudios']) && empty($row['grado_estudios'])) $summary['estudios_sin_clasificar']++;
        $updates = array_filter($mapped,static fn($key)=>empty($row[$key]),ARRAY_FILTER_USE_KEY);
        foreach (['impresion_credencial'=>'F_Impresion_Cred','entrega_credencial'=>'F_Entrega_Cred'] as $field=>$sourceField) {
            $date = AccessMemberFields::memberDate($original[$sourceField]??null);
            if ($date && !$row[$field]) {
                $pdo->prepare("UPDATE datos_pastorales SET $field=? WHERE miembro_id=?")->execute([$date,$row['miembro_id']]);
                $summary['fechas_credencial'][$field]++;
            }
        }
        if ($row['grado_estudios']==='Carrera técnica' && ($mapped['grado_estudios']??null)==='Carrera Técnica') $updates['grado_estudios']='Carrera Técnica';
        if (isset($updates['grado_estudios'])) $summary['estudios_actualizados']++;
        $birth = $row['fecha_nacimiento'] ?? $updates['fecha_nacimiento'] ?? null;
        foreach (['fecha_bautismo','fecha_diacono','fecha_ministro'] as $event) {
            if ($birth && isset($updates[$event]) && $updates[$event]<$birth) unset($updates[$event]);
        }
        if (!$updates) continue;
        foreach (['fecha_nacimiento','fecha_bautismo','fecha_diacono','fecha_ministro'] as $field) {
            if (isset($updates[$field])) $summary['fechas_de_miembros'][$field] = ($summary['fechas_de_miembros'][$field]??0)+1;
        }
        $assign = implode(',',array_map(static fn($field)=>"`$field`=?",array_keys($updates)));
        $pdo->prepare("UPDATE fichas_miembro SET $assign WHERE miembro_id=?")->execute([...array_values($updates),$row['miembro_id']]);
        $summary['fichas_completadas']++;
    }
    $key = static fn($com,$number,$name,$reason)=>Kernel::json([AccessIdentity::key($com),(int)$number,trim((string)$name),trim((string)$reason)]);
    $originals = [];
    foreach ($source['ExperienciaPastoral'] as $line) {
        $originals[$key($line['No_Pastor'],$line['Numero'],$line['Congregacion'],$line['Motivo'])][] = $line;
    }
    $links = $pdo->query('SELECT e.*,m.com FROM experiencia_pastoral e JOIN miembros m ON m.id=e.miembro_id JOIN datos_pastorales d ON d.miembro_id=m.id WHERE d.datos_origen IS NOT NULL FOR UPDATE');
    $save = $pdo->prepare('UPDATE experiencia_pastoral SET fecha_desde=?,fecha_hasta=? WHERE id=?');
    foreach ($links->fetchAll() as $row) {
        $matches = $originals[$key($row['com'],$row['numero_origen'],$row['congregacion_original'],$row['motivo_salida'])]??[];
        if (count($matches)!==1) { $summary['fechas_sin_resolver']++; continue; }
        [$accessFrom,$accessUntil] = AccessMemberFields::experienceDates($matches[0]);
        $from = $row['fecha_desde'] ?? $accessFrom;
        $until = $row['fecha_hasta'] ?? $accessUntil;
        if ($from && $until && $from>$until) { $summary['fechas_sin_resolver']++; continue; }
        if (!$from || !$until) $summary['fechas_sin_resolver']++;
        if ($from===$row['fecha_desde'] && $until===$row['fecha_hasta']) continue;
        $save->execute([$from,$until,$row['id']]);
        $summary['asignaciones_actualizadas']++;
        $summary['fechas_recuperadas'] += (int)($from && !$row['fecha_desde'])+(int)($until && !$row['fecha_hasta']);
    }
    if (isset($opts['aplicar'])) {
        if ($summary['fichas_completadas'] || $summary['asignaciones_actualizadas'] || array_sum($summary['fechas_credencial'])) {
            $k->audit(null,'directory.access_profile_completion','directory',$summary);
        }
        $pdo->commit();
    } else $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
echo Kernel::json($summary).PHP_EOL;
