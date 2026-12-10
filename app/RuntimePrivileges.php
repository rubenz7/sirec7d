<?php

declare(strict_types=1);

namespace Concilio;

final class RuntimePrivileges
{
    public static function apply(\PDO $admin, string $database = 'concilioid7'): void
    {
        Kernel::require((bool)preg_match('/^concilioid7(?:_test_[0-9]+)?$/', $database), 'Base de privilegios inválida.');
        $tables = $admin->query("SHOW TABLES FROM `$database`")->fetchAll(\PDO::FETCH_COLUMN);
        $granted = $admin->query("SELECT Table_name FROM mysql.tables_priv WHERE Db='$database' AND User='concilio_runtime' AND Host='localhost' UNION SELECT Table_name FROM mysql.columns_priv WHERE Db='$database' AND User='concilio_runtime' AND Host='localhost'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($granted as $table) {
            if (!in_array($table, $tables, true) && preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
                $admin->exec("REVOKE ALL PRIVILEGES ON `$database`.`$table` FROM 'concilio_runtime'@'localhost'");
            }
        }
        foreach ($tables as $table) {
            $reverse = array_flip(Schema::NAMES);
            $logical = $reverse[$table] ?? $table;
            $privilege = match($logical) {
                'audit_log','ballots','vote_receipts','election_awards','legacy_imports','legacy_records','legacy_links','solicitudes_inscripcion','historial_edicion' => 'SELECT,INSERT',
                'audit_head' => 'SELECT,UPDATE(last_hash)',
                'rounds' => 'SELECT,INSERT,UPDATE(status,result,closed_at,close_reason)',
                'round_voters' => 'SELECT,INSERT,UPDATE(voted_at)',
                'payments' => 'SELECT,INSERT,UPDATE(status,confirmed_by,receipt,fecha_eliminacion,eliminado_por,version_estado)',
                'correos_evento' => 'SELECT,INSERT,UPDATE(estado,intentos,ultimo_error,enviado_el)',
                'registration_documents' => 'SELECT,INSERT,UPDATE(approved,fecha_eliminacion,eliminado_por)',
                'documentos_miembro' => 'SELECT,INSERT,UPDATE(fecha_eliminacion,eliminado_por)',
                'minutas_concilio' => 'SELECT,INSERT,UPDATE(retirado_el,retirado_por,autorizado_por_1,autorizado_por_2)',
                'papelera' => 'SELECT,INSERT,UPDATE(estado,resuelto_el,resuelto_por)',
                'recuperaciones_acceso' => 'SELECT,INSERT,UPDATE(consumido_el)',
                'codigos_acceso' => 'SELECT,INSERT,UPDATE(intentos,consumido_el)',
                'pantallas_edicion' => 'SELECT,INSERT,UPDATE(eleccion_id,ronda_id,candidatura_id,modo,revision,actualizado_por,actualizado_el)',
                'account_tokens' => 'SELECT,INSERT,UPDATE(consumed_at)',
                'archive_approvals' => 'SELECT,INSERT,UPDATE(approved_by,approved_at)',
                'schema_migrations' => 'SELECT',
                'importaciones_directorio' => 'SELECT',
                'migracion_sicoip' => 'SELECT',
                'conflictos_migracion_directorio' => 'SELECT,UPDATE(resuelto_el)',
                default => 'SELECT,INSERT,UPDATE,DELETE'
            };
            if ($logical !== $table) {
                $privilege = Schema::sql($privilege);
            }
            try {
                $admin->exec("REVOKE ALL PRIVILEGES ON `$database`.`$table` FROM 'concilio_runtime'@'localhost'");
            } catch (\PDOException $e) {
                if (!in_array($e->errorInfo[1] ?? 0, [1141,1147], true)) {
                    throw $e;
                }
            }
            $admin->exec("GRANT $privilege ON `$database`.`$table` TO 'concilio_runtime'@'localhost'");
        }
    }
}
