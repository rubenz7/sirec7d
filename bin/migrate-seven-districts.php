<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__).'/vendor/autoload.php';
use Concilio\Kernel;
use Concilio\Districts;

$config = require dirname(__DIR__).'/config/local.php';
// Credenciales y base alternativas sólo para ejecución administrativa o pruebas.
if (getenv('SIREC_MIGRATION_DSN')) { $config['dsn'] = getenv('SIREC_MIGRATION_DSN'); }
if (getenv('SIREC_MIGRATION_USER')) { $config['db_user'] = getenv('SIREC_MIGRATION_USER'); $config['db_password'] = getenv('SIREC_MIGRATION_PASSWORD') ?: ''; }
$k = new Kernel($config);
$apply = in_array('--apply', $argv, true);
$map = Districts::LEGACY_MAP;
$k->tx(function () use ($k, $map, $apply) {
    // La apertura de rondas también bloquea las elecciones antes de modificar su estado.
    $k->db->query('SELECT id FROM elecciones ORDER BY id FOR UPDATE')->fetchAll();
    Kernel::require(!$k->db->query("SELECT id FROM rondas WHERE estado='open' LIMIT 1")->fetch(), 'Cierra todas las rondas antes de migrar.');
    Kernel::require(!$k->db->query("SELECT version FROM migraciones WHERE version='034'")->fetchColumn(), 'La base ya utiliza el catálogo de siete distritos.');
    Kernel::require(!$k->one("SELECT id FROM audit_log WHERE action='districts.seven_migration' LIMIT 1"), 'Esta migración ya fue aplicada.');
    $before = [];
    foreach (['personas','inscripciones','cuentas'] as $table) {
        $columns = $table === 'personas' ? 'id,distrito,tipo_persona,pais,nombre_pais' : 'id,distrito';
        $before[$table] = $k->db->query("SELECT $columns FROM $table WHERE distrito IS NOT NULL ORDER BY id FOR UPDATE")->fetchAll();
        foreach ($before[$table] as $row) {
            $old = (int)$row['distrito'];
            Kernel::require(isset($map[$old]) || ($table !== 'cuentas' && in_array($old, [98,99], true)), "Distrito no contemplado en $table: $old.");
        }
    }
    $rules = $k->db->query('SELECT id,reglas FROM elecciones ORDER BY id FOR UPDATE')->fetchAll();
    $changes = [];
    foreach ($rules as $row) {
        $r = json_decode($row['reglas'], true, flags: JSON_THROW_ON_ERROR);
        if (($r['district'] ?? null) !== null) {
            $old = (int)$r['district'];
            Kernel::require(isset($map[$old]), "Distrito electoral no contemplado: $old.");
            $changes[] = ['id'=>$row['id'],'anterior'=>$old,'nuevo'=>$map[$old]];
        }
    }
    $counts = array_map('count', $before);
    $guests = array_values(array_filter($before['personas'], fn($row) => in_array((int)$row['distrito'], [98,99], true)));
    if (!$apply) { echo Kernel::json(['modo'=>'simulacion','registros'=>$counts,'invitados_historicos'=>count($guests),'reglas'=>$changes])."\n"; return; }
    $case = 'CASE distrito '.implode(' ', array_map(fn($old,$new) => 'WHEN '.$old.' THEN '.$new, array_keys($map), array_values($map))).' ELSE distrito END';
    // Para preservar la nacionalidad cuando no hay datos confiables se usa ZZ: país por confirmar.
    $k->db->exec("UPDATE personas SET tipo_persona='invitado', pais='ZZ', nombre_pais='País por confirmar', distrito=NULL WHERE distrito IN (98,99)");
    $k->db->exec("UPDATE inscripciones SET pais='ZZ', distrito=NULL WHERE distrito IN (98,99)");
    foreach (['personas','inscripciones','cuentas'] as $table) {
        $k->db->exec("UPDATE $table SET distrito=$case WHERE distrito BETWEEN 1 AND 17");
    }
    $stmt = $k->db->prepare('UPDATE elecciones SET reglas=? WHERE id=?');
    foreach ($rules as $row) {
        $r = json_decode($row['reglas'], true, flags: JSON_THROW_ON_ERROR);
        if (($r['district'] ?? null) !== null) { $r['district'] = $map[(int)$r['district']]; $stmt->execute([Kernel::json($r),$row['id']]); }
    }
    $k->audit(null, 'districts.seven_migration', 'system:districts', ['equivalencia'=>$map,'antes'=>$before,'reglas'=>$changes,'invitados'=>count($guests),'nota'=>'Se conservan sin cambios las fotografías y reglas congeladas de las rondas.']);
    echo Kernel::json(['modo'=>'aplicada','registros'=>$counts,'invitados_historicos'=>count($guests),'reglas'=>count($changes)])."\n";
});
