<?php

declare(strict_types=1);

namespace Concilio;

/** Physical Spanish schema; stable domain/API keys keep historical snapshots verifiable. */
final class Schema
{
    public const NAMES = [
        'schema_migrations' => 'migraciones','persons' => 'personas','members' => 'miembros','accounts' => 'cuentas',
        'login_attempts' => 'intentos_acceso','editions' => 'ediciones','registrations' => 'inscripciones','payments' => 'pagos',
        'seats' => 'asientos','seat_assignments' => 'asignaciones_asiento','attendance' => 'asistencias',
        'meal_services' => 'servicios_comida','meal_claims' => 'consumos_comida','positions' => 'cargos','elections' => 'elecciones',
        'candidates' => 'candidaturas','rounds' => 'rondas','round_voters' => 'padron_ronda','ballots' => 'votos',
        'vote_receipts' => 'comprobantes_voto','archive_approvals' => 'autorizaciones_archivo','audit_head' => 'cabecera_auditoria',
        'audit_log' => 'auditoria','mail_outbox' => 'correos_pendientes','legacy_imports' => 'importaciones_historicas',
        'legacy_records' => 'registros_historicos','legacy_links' => 'vinculos_historicos','account_tokens' => 'tokens_cuenta',
        'notifications' => 'notificaciones','election_awards' => 'candidaturas_electas','registration_documents' => 'documentos_inscripcion',
        'member_qualifications' => 'acreditaciones_miembro','registration_reviews' => 'validaciones_inscripcion',
        'first_name' => 'nombres','last_name' => 'apellidos','country' => 'pais','country_name' => 'nombre_pais','district' => 'distrito',
        'phone' => 'telefono','email' => 'correo','photo' => 'fotografia','created_at' => 'fecha_creacion','person_id' => 'persona_id',
        'grade' => 'grado','pastor' => 'es_pastor','active' => 'activo','username' => 'usuario','password_hash' => 'contrasena_hash',
        'role' => 'rol','capabilities' => 'permisos','must_reset' => 'requiere_cambio_contrasena','identity' => 'identidad',
        'failures' => 'intentos_fallidos','blocked_until' => 'bloqueado_hasta','updated_at' => 'fecha_actualizacion',
        'title' => 'titulo','slogan' => 'lema','kind' => 'tipo','starts_on' => 'fecha_inicio','ends_on' => 'fecha_fin',
        'registration_start' => 'inicio_registro','registration_end' => 'fin_registro','registration_enabled' => 'registro_habilitado',
        'self_registration' => 'registro_individual','cost_cents' => 'costo_centavos','max_payments' => 'maximo_pagos',
        'settings' => 'ajustes','created_by' => 'creado_por','edition_id' => 'edicion_id','participant_type' => 'tipo_participante',
        'status' => 'estado','courtesy' => 'cortesia','qr_token' => 'token_qr','snapshot' => 'fotografia_datos',
        'registration_id' => 'inscripcion_id','amount_cents' => 'importe_centavos','reference' => 'referencia','receipt' => 'comprobante',
        'idempotency_key' => 'clave_idempotencia','confirmed_by' => 'confirmado_por','table_label' => 'mesa','label' => 'etiqueta',
        'disabled' => 'bloqueado','x' => 'posicion_x','y' => 'posicion_y','seat_id' => 'asiento_id','assigned_by' => 'asignado_por',
        'attended_on' => 'fecha_asistencia','scanned_by' => 'escaneado_por','audience' => 'destinatarios',
        'starts_at' => 'hora_inicio','ends_at' => 'hora_fin','service_id' => 'servicio_id','description' => 'descripcion',
        'position_id' => 'cargo_id','method' => 'metodo','rules' => 'reglas','public_token' => 'token_publico',
        'public_enabled' => 'proyeccion_habilitada','election_id' => 'eleccion_id','member_id' => 'miembro_id','bio' => 'resena',
        'number' => 'numero','rules_snapshot' => 'reglas_congeladas','candidates_snapshot' => 'candidaturas_congeladas',
        'opened_at' => 'fecha_apertura','closes_at' => 'fecha_limite','closed_at' => 'fecha_cierre','close_reason' => 'motivo_cierre',
        'snapshot_hash' => 'huella_padron','result' => 'resultado','round_id' => 'ronda_id','account_id' => 'cuenta_id',
        'voted_at' => 'fecha_voto','voter_id' => 'votante_id','selections' => 'selecciones','request_hash' => 'huella_solicitud',
        'request_key' => 'clave_solicitud','payload_hash' => 'huella_datos','requested_by' => 'solicitado_por',
        'approved_by' => 'aprobado_por','reason' => 'motivo','approved_at' => 'fecha_aprobacion','last_hash' => 'ultima_huella',
        'actor_id' => 'responsable_id','action' => 'accion','entity' => 'entidad','payload' => 'datos','payload_bytes' => 'datos_originales',
        'previous_hash' => 'huella_anterior','entry_hash' => 'huella_registro','recipient' => 'destinatario','subject' => 'asunto',
        'body' => 'contenido','attempts' => 'intentos','last_error' => 'ultimo_error','source_db' => 'base_origen','manifest' => 'manifiesto',
        'import_id' => 'importacion_id','source_table' => 'tabla_origen','source_id' => 'id_origen','target_id' => 'id_destino',
        'token_hash' => 'huella_token','expires_at' => 'fecha_expiracion','consumed_at' => 'fecha_consumo',
        'candidate_id' => 'candidatura_id','filename' => 'archivo','approved' => 'aprobado','uploaded_by' => 'subido_por',
        'evidence' => 'evidencia','area' => 'area','reviewer_id' => 'revisor_id','reviewed_at' => 'fecha_revision',
        'session_version' => 'version_sesion','applied_at' => 'fecha_aplicacion',
    ];

    public static function sql(string $sql): string
    {
        return preg_replace_callback('/\x27(?:\x27\x27|\\\\.|[^\x27])*\x27|"(?:""|\\\\.|[^"])*"|`([^`]+)`|\b[A-Za-z_][A-Za-z_0-9]*\b/s', static function (array $m): string {
            if ($m[0][0] === "'" || $m[0][0] === '"') {
                return $m[0];
            }
            if ($m[0][0] === '`') {
                return '`'.(self::NAMES[$m[1]] ?? $m[1]).'`';
            }
            return self::NAMES[$m[0]] ?? $m[0];
        }, $sql);
    }

    public static function row(array $row): array
    {
        static $reverse;
        $reverse ??= array_flip(self::NAMES);
        $result = [];
        foreach ($row as $key => $value) {
            $result[$reverse[$key] ?? $key] = $value;
        }
        return $result;
    }
}
