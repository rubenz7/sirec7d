<?php

// Corrección documentada de la normalización inicial de fechas locales del archivo 2025.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$import = $k->one("SELECT * FROM legacy_imports WHERE source_db='concilioserver' ORDER BY id LIMIT 1");
if (!$import) {
    exit("No existe importación.\n");
}
if ($k->one("SELECT id FROM audit_log WHERE action='legacy.import' AND entity=? AND JSON_EXTRACT(payload,'$.timezone_normalized')=TRUE", ['import:'.$import['id']])) {
    exit("La importación ya normalizó UTC desde origen.\n");
}
if ($k->one("SELECT version FROM schema_migrations WHERE version='legacy-utc-2025'")) {
    exit("Normalización UTC ya aplicada.\n");
}
$edition = (int)$import['edition_id'];
$event = (new Concilio\Events($k))->edition($edition);
Concilio\Kernel::require(substr($event['starts_on'], 0, 4) === '2025', 'Esta reparación aplica sólo al archivo 2025 inspeccionado.');
$pdo = new PDO('mysql:host=127.0.0.1;dbname=concilioid7;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$spanish = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='personas'")->fetchColumn();
$physical = static fn (string $sql): string => $spanish ? Concilio\Schema::sql($sql) : $sql;
$pdo->beginTransaction();
try {
    foreach (['attendance','meal_claims','payments'] as $table) {
        $q = $pdo->prepare($physical("UPDATE `$table` t JOIN registrations r ON r.id=t.registration_id SET t.created_at=DATE_ADD(t.created_at,INTERVAL 6 HOUR) WHERE r.edition_id=?"));
        $q->execute([$edition]);
    }
    $q = $pdo->prepare($physical('UPDATE registrations SET created_at=DATE_ADD(created_at,INTERVAL 6 HOUR) WHERE edition_id=?'));
    $q->execute([$edition]);
    $q = $pdo->prepare($physical('UPDATE meal_services SET starts_at=DATE_ADD(starts_at,INTERVAL 6 HOUR),ends_at=DATE_ADD(ends_at,INTERVAL 6 HOUR) WHERE edition_id=?'));
    $q->execute([$edition]);
    $pdo->exec($physical("INSERT INTO schema_migrations(version) VALUES('legacy-utc-2025')"));
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}
$k->audit(null, 'legacy.timezone', 'import:'.$import['id'], ['source_timezone' => 'America/Mexico_City','source_offset' => '-06:00','target' => 'UTC','original_values_preserved' => true]);
echo "Horarios operativos 2025 normalizados de México a UTC; archivo original intacto.\n";
