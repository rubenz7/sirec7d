<?php

declare(strict_types=1);

use Concilio\{Kernel, LegacyEncoding};

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$args = getopt('', ['base:', 'aplicar']);
$database = $args['base'] ?? '';
if (!preg_match('/^concilioid7(?:_test_[0-9]+)?$/D',$database)) {
    throw new RuntimeException('Indica --base. Sin --aplicar únicamente se muestran los conteos.');
}
$config = require dirname(__DIR__).'/config/local.php';
$config['dsn'] = "mysql:host=127.0.0.1;dbname=$database;charset=utf8mb4";
$config['db_user'] = getenv('CONCILIO_MIGRATION_USER') ?: 'root';
$config['db_password'] = getenv('CONCILIO_MIGRATION_PASSWORD') ?: '';
$k = new Kernel($config);
$apply = isset($args['aplicar']);

$fields = [
    'personas'=>['id',['nombres','apellidos','nombre_pais']],
    'fichas_miembro'=>['miembro_id',['apellido_paterno','apellido_materno','lugar_bautismo','lugar_nacimiento','estado_civil','nombre_esposa',
        'direccion_actual','colonia','ciudad','estado','sector','oficiante_obrero','oficiante_diacono','oficiante_ministro',
        'oficiante_misionero','estatus','nombre_iglesia','iglesia_asiste','grado_estudios','ocupacion','profesion','tipo_discapacidad',
        'frecuencia_diezmo','observaciones']],
];
$report = $k->tx(function () use ($k,$apply,$fields) {
    $report = [];
    foreach ($fields as $table=>[$id,$columns]) {
        $report[$table] = ['registros'=>0,'campos'=>[]];
        $rows = $k->db->query('SELECT '.$id.','.implode(',',$columns)." FROM $table".($apply ? ' FOR UPDATE' : ''))->fetchAll();
        foreach ($rows as $row) {
            $changes = [];
            foreach ($columns as $column) {
                $original = $row[$column];
                if ($original === null) continue;
                $decoded = LegacyEncoding::repair($original);
                if ($decoded===$original) continue;
                $changes[$column] = $decoded;
                $report[$table]['campos'][$column] = ($report[$table]['campos'][$column]??0)+1;
            }
            if (!$changes) continue;
            $report[$table]['registros']++;
            if ($apply) {
                $columnsToSet = implode(',',array_map(static fn($column)=>$column.'=?',array_keys($changes)));
                $k->db->prepare("UPDATE $table SET $columnsToSet WHERE $id=?")->execute([...array_values($changes),$row[$id]]);
            }
        }
    }
    $report['revision_sicoip'] = 0;
    $reviews = $k->db->query("SELECT id,detalle FROM conflictos_migracion_directorio WHERE origen='SICOIP'".($apply ? ' FOR UPDATE' : ''))->fetchAll();
    foreach ($reviews as $review) {
        $data = json_decode($review['detalle'],true,flags:JSON_THROW_ON_ERROR);
        $decoded = $data;
        foreach (['nombre','apellidos'] as $column) {
            if (is_string($data[$column]??null)) $decoded[$column] = LegacyEncoding::repair($data[$column]);
        }
        if ($decoded===$data) continue;
        $report['revision_sicoip']++;
        if ($apply) $k->run('UPDATE conflictos_migracion_directorio SET detalle=? WHERE id=?',[Kernel::json($decoded),$review['id']]);
    }
    if ($apply && ($report['personas']['registros'] || $report['fichas_miembro']['registros'] || $report['revision_sicoip'])) {
        $k->audit(null,'directory.encoding_repair','directory',$report);
    }
    return $report;
});
echo Kernel::json(['base'=>$database,'aplicada'=>$apply,'resultado'=>$report]).PHP_EOL;
