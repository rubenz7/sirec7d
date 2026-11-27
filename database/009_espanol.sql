USE concilioid7;
ALTER TABLE `editions` DROP CHECK `editions_chk_1`;
ALTER TABLE `editions` DROP CHECK `editions_chk_2`;
ALTER TABLE `editions` DROP CHECK `editions_chk_3`;
ALTER TABLE `payments` DROP CHECK `payments_chk_1`;
ALTER TABLE `meal_services` DROP CHECK `meal_services_chk_1`;
ALTER TABLE `archive_approvals` DROP CHECK `archive_approvals_chk_1`;
ALTER TABLE `account_tokens` RENAME COLUMN `token_hash` TO `huella_token`;
ALTER TABLE `account_tokens` RENAME COLUMN `account_id` TO `cuenta_id`;
ALTER TABLE `account_tokens` RENAME COLUMN `expires_at` TO `fecha_expiracion`;
ALTER TABLE `account_tokens` RENAME COLUMN `consumed_at` TO `fecha_consumo`;
ALTER TABLE `accounts` RENAME COLUMN `person_id` TO `persona_id`;
ALTER TABLE `accounts` RENAME COLUMN `username` TO `usuario`;
ALTER TABLE `accounts` RENAME COLUMN `password_hash` TO `contrasena_hash`;
ALTER TABLE `accounts` RENAME COLUMN `role` TO `rol`;
ALTER TABLE `accounts` RENAME COLUMN `district` TO `distrito`;
ALTER TABLE `accounts` RENAME COLUMN `capabilities` TO `permisos`;
ALTER TABLE `accounts` RENAME COLUMN `active` TO `activo`;
ALTER TABLE `accounts` RENAME COLUMN `must_reset` TO `requiere_cambio_contrasena`;
ALTER TABLE `accounts` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `accounts` RENAME COLUMN `session_version` TO `version_sesion`;
ALTER TABLE `archive_approvals` RENAME COLUMN `election_id` TO `eleccion_id`;
ALTER TABLE `archive_approvals` RENAME COLUMN `requested_by` TO `solicitado_por`;
ALTER TABLE `archive_approvals` RENAME COLUMN `approved_by` TO `aprobado_por`;
ALTER TABLE `archive_approvals` RENAME COLUMN `reason` TO `motivo`;
ALTER TABLE `archive_approvals` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `archive_approvals` RENAME COLUMN `approved_at` TO `fecha_aprobacion`;
ALTER TABLE `attendance` RENAME COLUMN `registration_id` TO `inscripcion_id`;
ALTER TABLE `attendance` RENAME COLUMN `attended_on` TO `fecha_asistencia`;
ALTER TABLE `attendance` RENAME COLUMN `scanned_by` TO `escaneado_por`;
ALTER TABLE `attendance` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `audit_head` RENAME COLUMN `last_hash` TO `ultima_huella`;
ALTER TABLE `audit_log` RENAME COLUMN `actor_id` TO `responsable_id`;
ALTER TABLE `audit_log` RENAME COLUMN `action` TO `accion`;
ALTER TABLE `audit_log` RENAME COLUMN `entity` TO `entidad`;
ALTER TABLE `audit_log` RENAME COLUMN `payload` TO `datos`;
ALTER TABLE `audit_log` RENAME COLUMN `payload_bytes` TO `datos_originales`;
ALTER TABLE `audit_log` RENAME COLUMN `previous_hash` TO `huella_anterior`;
ALTER TABLE `audit_log` RENAME COLUMN `entry_hash` TO `huella_registro`;
ALTER TABLE `audit_log` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `ballots` RENAME COLUMN `round_id` TO `ronda_id`;
ALTER TABLE `ballots` RENAME COLUMN `voter_id` TO `votante_id`;
ALTER TABLE `ballots` RENAME COLUMN `kind` TO `tipo`;
ALTER TABLE `ballots` RENAME COLUMN `selections` TO `selecciones`;
ALTER TABLE `ballots` RENAME COLUMN `request_hash` TO `huella_solicitud`;
ALTER TABLE `ballots` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `candidates` RENAME COLUMN `election_id` TO `eleccion_id`;
ALTER TABLE `candidates` RENAME COLUMN `member_id` TO `miembro_id`;
ALTER TABLE `candidates` RENAME COLUMN `bio` TO `resena`;
ALTER TABLE `candidates` RENAME COLUMN `active` TO `activo`;
ALTER TABLE `editions` RENAME COLUMN `title` TO `titulo`;
ALTER TABLE `editions` RENAME COLUMN `slogan` TO `lema`;
ALTER TABLE `editions` RENAME COLUMN `kind` TO `tipo`;
ALTER TABLE `editions` RENAME COLUMN `starts_on` TO `fecha_inicio`;
ALTER TABLE `editions` RENAME COLUMN `ends_on` TO `fecha_fin`;
ALTER TABLE `editions` RENAME COLUMN `registration_start` TO `inicio_registro`;
ALTER TABLE `editions` RENAME COLUMN `registration_end` TO `fin_registro`;
ALTER TABLE `editions` RENAME COLUMN `registration_enabled` TO `registro_habilitado`;
ALTER TABLE `editions` RENAME COLUMN `self_registration` TO `registro_individual`;
ALTER TABLE `editions` RENAME COLUMN `cost_cents` TO `costo_centavos`;
ALTER TABLE `editions` RENAME COLUMN `max_payments` TO `maximo_pagos`;
ALTER TABLE `editions` RENAME COLUMN `settings` TO `ajustes`;
ALTER TABLE `editions` RENAME COLUMN `created_by` TO `creado_por`;
ALTER TABLE `editions` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `election_awards` RENAME COLUMN `election_id` TO `eleccion_id`;
ALTER TABLE `election_awards` RENAME COLUMN `candidate_id` TO `candidatura_id`;
ALTER TABLE `election_awards` RENAME COLUMN `round_id` TO `ronda_id`;
ALTER TABLE `election_awards` RENAME COLUMN `snapshot` TO `fotografia_datos`;
ALTER TABLE `elections` RENAME COLUMN `edition_id` TO `edicion_id`;
ALTER TABLE `elections` RENAME COLUMN `position_id` TO `cargo_id`;
ALTER TABLE `elections` RENAME COLUMN `title` TO `titulo`;
ALTER TABLE `elections` RENAME COLUMN `method` TO `metodo`;
ALTER TABLE `elections` RENAME COLUMN `rules` TO `reglas`;
ALTER TABLE `elections` RENAME COLUMN `status` TO `estado`;
ALTER TABLE `elections` RENAME COLUMN `public_token` TO `token_publico`;
ALTER TABLE `elections` RENAME COLUMN `public_enabled` TO `proyeccion_habilitada`;
ALTER TABLE `elections` RENAME COLUMN `created_by` TO `creado_por`;
ALTER TABLE `elections` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `legacy_imports` RENAME COLUMN `source_db` TO `base_origen`;
ALTER TABLE `legacy_imports` RENAME COLUMN `edition_id` TO `edicion_id`;
ALTER TABLE `legacy_imports` RENAME COLUMN `manifest` TO `manifiesto`;
ALTER TABLE `legacy_imports` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `legacy_links` RENAME COLUMN `import_id` TO `importacion_id`;
ALTER TABLE `legacy_links` RENAME COLUMN `source_table` TO `tabla_origen`;
ALTER TABLE `legacy_links` RENAME COLUMN `source_id` TO `id_origen`;
ALTER TABLE `legacy_links` RENAME COLUMN `target_id` TO `id_destino`;
ALTER TABLE `legacy_records` RENAME COLUMN `import_id` TO `importacion_id`;
ALTER TABLE `legacy_records` RENAME COLUMN `source_table` TO `tabla_origen`;
ALTER TABLE `legacy_records` RENAME COLUMN `source_id` TO `id_origen`;
ALTER TABLE `legacy_records` RENAME COLUMN `payload` TO `datos`;
ALTER TABLE `legacy_records` RENAME COLUMN `payload_hash` TO `huella_datos`;
ALTER TABLE `login_attempts` RENAME COLUMN `identity` TO `identidad`;
ALTER TABLE `login_attempts` RENAME COLUMN `failures` TO `intentos_fallidos`;
ALTER TABLE `login_attempts` RENAME COLUMN `blocked_until` TO `bloqueado_hasta`;
ALTER TABLE `login_attempts` RENAME COLUMN `updated_at` TO `fecha_actualizacion`;
ALTER TABLE `mail_outbox` RENAME COLUMN `registration_id` TO `inscripcion_id`;
ALTER TABLE `mail_outbox` RENAME COLUMN `recipient` TO `destinatario`;
ALTER TABLE `mail_outbox` RENAME COLUMN `subject` TO `asunto`;
ALTER TABLE `mail_outbox` RENAME COLUMN `body` TO `contenido`;
ALTER TABLE `mail_outbox` RENAME COLUMN `status` TO `estado`;
ALTER TABLE `mail_outbox` RENAME COLUMN `attempts` TO `intentos`;
ALTER TABLE `mail_outbox` RENAME COLUMN `last_error` TO `ultimo_error`;
ALTER TABLE `mail_outbox` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `meal_claims` RENAME COLUMN `service_id` TO `servicio_id`;
ALTER TABLE `meal_claims` RENAME COLUMN `registration_id` TO `inscripcion_id`;
ALTER TABLE `meal_claims` RENAME COLUMN `edition_id` TO `edicion_id`;
ALTER TABLE `meal_claims` RENAME COLUMN `scanned_by` TO `escaneado_por`;
ALTER TABLE `meal_claims` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `meal_services` RENAME COLUMN `edition_id` TO `edicion_id`;
ALTER TABLE `meal_services` RENAME COLUMN `title` TO `titulo`;
ALTER TABLE `meal_services` RENAME COLUMN `audience` TO `destinatarios`;
ALTER TABLE `meal_services` RENAME COLUMN `starts_at` TO `hora_inicio`;
ALTER TABLE `meal_services` RENAME COLUMN `ends_at` TO `hora_fin`;
ALTER TABLE `member_qualifications` RENAME COLUMN `member_id` TO `miembro_id`;
ALTER TABLE `member_qualifications` RENAME COLUMN `kind` TO `tipo`;
ALTER TABLE `member_qualifications` RENAME COLUMN `evidence` TO `evidencia`;
ALTER TABLE `member_qualifications` RENAME COLUMN `active` TO `activo`;
ALTER TABLE `member_qualifications` RENAME COLUMN `approved_by` TO `aprobado_por`;
ALTER TABLE `members` RENAME COLUMN `person_id` TO `persona_id`;
ALTER TABLE `members` RENAME COLUMN `grade` TO `grado`;
ALTER TABLE `members` RENAME COLUMN `pastor` TO `es_pastor`;
ALTER TABLE `members` RENAME COLUMN `active` TO `activo`;
ALTER TABLE `notifications` RENAME COLUMN `edition_id` TO `edicion_id`;
ALTER TABLE `notifications` RENAME COLUMN `recipient` TO `destinatario`;
ALTER TABLE `notifications` RENAME COLUMN `subject` TO `asunto`;
ALTER TABLE `notifications` RENAME COLUMN `body` TO `contenido`;
ALTER TABLE `notifications` RENAME COLUMN `status` TO `estado`;
ALTER TABLE `notifications` RENAME COLUMN `attempts` TO `intentos`;
ALTER TABLE `notifications` RENAME COLUMN `last_error` TO `ultimo_error`;
ALTER TABLE `payments` RENAME COLUMN `registration_id` TO `inscripcion_id`;
ALTER TABLE `payments` RENAME COLUMN `amount_cents` TO `importe_centavos`;
ALTER TABLE `payments` RENAME COLUMN `reference` TO `referencia`;
ALTER TABLE `payments` RENAME COLUMN `status` TO `estado`;
ALTER TABLE `payments` RENAME COLUMN `receipt` TO `comprobante`;
ALTER TABLE `payments` RENAME COLUMN `idempotency_key` TO `clave_idempotencia`;
ALTER TABLE `payments` RENAME COLUMN `created_by` TO `creado_por`;
ALTER TABLE `payments` RENAME COLUMN `confirmed_by` TO `confirmado_por`;
ALTER TABLE `payments` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `persons` RENAME COLUMN `first_name` TO `nombres`;
ALTER TABLE `persons` RENAME COLUMN `last_name` TO `apellidos`;
ALTER TABLE `persons` RENAME COLUMN `country` TO `pais`;
ALTER TABLE `persons` RENAME COLUMN `country_name` TO `nombre_pais`;
ALTER TABLE `persons` RENAME COLUMN `district` TO `distrito`;
ALTER TABLE `persons` RENAME COLUMN `phone` TO `telefono`;
ALTER TABLE `persons` RENAME COLUMN `email` TO `correo`;
ALTER TABLE `persons` RENAME COLUMN `photo` TO `fotografia`;
ALTER TABLE `persons` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `positions` RENAME COLUMN `title` TO `titulo`;
ALTER TABLE `positions` RENAME COLUMN `description` TO `descripcion`;
ALTER TABLE `positions` RENAME COLUMN `active` TO `activo`;
ALTER TABLE `registration_documents` RENAME COLUMN `registration_id` TO `inscripcion_id`;
ALTER TABLE `registration_documents` RENAME COLUMN `kind` TO `tipo`;
ALTER TABLE `registration_documents` RENAME COLUMN `filename` TO `archivo`;
ALTER TABLE `registration_documents` RENAME COLUMN `approved` TO `aprobado`;
ALTER TABLE `registration_documents` RENAME COLUMN `uploaded_by` TO `subido_por`;
ALTER TABLE `registration_documents` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `registration_reviews` RENAME COLUMN `registration_id` TO `inscripcion_id`;
ALTER TABLE `registration_reviews` RENAME COLUMN `approved` TO `aprobado`;
ALTER TABLE `registration_reviews` RENAME COLUMN `reviewer_id` TO `revisor_id`;
ALTER TABLE `registration_reviews` RENAME COLUMN `evidence` TO `evidencia`;
ALTER TABLE `registration_reviews` RENAME COLUMN `reviewed_at` TO `fecha_revision`;
ALTER TABLE `registrations` RENAME COLUMN `edition_id` TO `edicion_id`;
ALTER TABLE `registrations` RENAME COLUMN `person_id` TO `persona_id`;
ALTER TABLE `registrations` RENAME COLUMN `participant_type` TO `tipo_participante`;
ALTER TABLE `registrations` RENAME COLUMN `status` TO `estado`;
ALTER TABLE `registrations` RENAME COLUMN `grade` TO `grado`;
ALTER TABLE `registrations` RENAME COLUMN `district` TO `distrito`;
ALTER TABLE `registrations` RENAME COLUMN `country` TO `pais`;
ALTER TABLE `registrations` RENAME COLUMN `courtesy` TO `cortesia`;
ALTER TABLE `registrations` RENAME COLUMN `cost_cents` TO `costo_centavos`;
ALTER TABLE `registrations` RENAME COLUMN `qr_token` TO `token_qr`;
ALTER TABLE `registrations` RENAME COLUMN `snapshot` TO `fotografia_datos`;
ALTER TABLE `registrations` RENAME COLUMN `created_by` TO `creado_por`;
ALTER TABLE `registrations` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `round_voters` RENAME COLUMN `round_id` TO `ronda_id`;
ALTER TABLE `round_voters` RENAME COLUMN `account_id` TO `cuenta_id`;
ALTER TABLE `round_voters` RENAME COLUMN `registration_id` TO `inscripcion_id`;
ALTER TABLE `round_voters` RENAME COLUMN `snapshot` TO `fotografia_datos`;
ALTER TABLE `round_voters` RENAME COLUMN `voted_at` TO `fecha_voto`;
ALTER TABLE `rounds` RENAME COLUMN `election_id` TO `eleccion_id`;
ALTER TABLE `rounds` RENAME COLUMN `number` TO `numero`;
ALTER TABLE `rounds` RENAME COLUMN `status` TO `estado`;
ALTER TABLE `rounds` RENAME COLUMN `rules_snapshot` TO `reglas_congeladas`;
ALTER TABLE `rounds` RENAME COLUMN `candidates_snapshot` TO `candidaturas_congeladas`;
ALTER TABLE `rounds` RENAME COLUMN `opened_at` TO `fecha_apertura`;
ALTER TABLE `rounds` RENAME COLUMN `closes_at` TO `fecha_limite`;
ALTER TABLE `rounds` RENAME COLUMN `closed_at` TO `fecha_cierre`;
ALTER TABLE `rounds` RENAME COLUMN `close_reason` TO `motivo_cierre`;
ALTER TABLE `rounds` RENAME COLUMN `snapshot_hash` TO `huella_padron`;
ALTER TABLE `rounds` RENAME COLUMN `result` TO `resultado`;
ALTER TABLE `schema_migrations` RENAME COLUMN `applied_at` TO `fecha_aplicacion`;
ALTER TABLE `seat_assignments` RENAME COLUMN `seat_id` TO `asiento_id`;
ALTER TABLE `seat_assignments` RENAME COLUMN `edition_id` TO `edicion_id`;
ALTER TABLE `seat_assignments` RENAME COLUMN `registration_id` TO `inscripcion_id`;
ALTER TABLE `seat_assignments` RENAME COLUMN `created_at` TO `fecha_creacion`;
ALTER TABLE `seats` RENAME COLUMN `edition_id` TO `edicion_id`;
ALTER TABLE `seats` RENAME COLUMN `table_label` TO `mesa`;
ALTER TABLE `seats` RENAME COLUMN `label` TO `etiqueta`;
ALTER TABLE `seats` RENAME COLUMN `x` TO `posicion_x`;
ALTER TABLE `seats` RENAME COLUMN `y` TO `posicion_y`;
ALTER TABLE `seats` RENAME COLUMN `disabled` TO `bloqueado`;
ALTER TABLE `vote_receipts` RENAME COLUMN `round_id` TO `ronda_id`;
ALTER TABLE `vote_receipts` RENAME COLUMN `account_id` TO `cuenta_id`;
ALTER TABLE `vote_receipts` RENAME COLUMN `request_key` TO `clave_solicitud`;
ALTER TABLE `vote_receipts` RENAME COLUMN `payload_hash` TO `huella_datos`;
ALTER TABLE `vote_receipts` RENAME COLUMN `receipt` TO `comprobante`;
RENAME TABLE `account_tokens` TO `tokens_cuenta`,
`accounts` TO `cuentas`,
`archive_approvals` TO `autorizaciones_archivo`,
`attendance` TO `asistencias`,
`audit_head` TO `cabecera_auditoria`,
`audit_log` TO `auditoria`,
`ballots` TO `votos`,
`candidates` TO `candidaturas`,
`editions` TO `ediciones`,
`election_awards` TO `candidaturas_electas`,
`elections` TO `elecciones`,
`legacy_imports` TO `importaciones_historicas`,
`legacy_links` TO `vinculos_historicos`,
`legacy_records` TO `registros_historicos`,
`login_attempts` TO `intentos_acceso`,
`mail_outbox` TO `correos_pendientes`,
`meal_claims` TO `consumos_comida`,
`meal_services` TO `servicios_comida`,
`member_qualifications` TO `acreditaciones_miembro`,
`members` TO `miembros`,
`notifications` TO `notificaciones`,
`payments` TO `pagos`,
`persons` TO `personas`,
`positions` TO `cargos`,
`registration_documents` TO `documentos_inscripcion`,
`registration_reviews` TO `validaciones_inscripcion`,
`registrations` TO `inscripciones`,
`round_voters` TO `padron_ronda`,
`rounds` TO `rondas`,
`schema_migrations` TO `migraciones`,
`seat_assignments` TO `asignaciones_asiento`,
`seats` TO `asientos`,
`vote_receipts` TO `comprobantes_voto`;
ALTER TABLE `ediciones` ADD CHECK ((`fecha_fin` >= `fecha_inicio`));
ALTER TABLE `ediciones` ADD CHECK ((`fin_registro` >= `inicio_registro`));
ALTER TABLE `ediciones` ADD CHECK ((`maximo_pagos` between 1 and 100));
ALTER TABLE `pagos` ADD CHECK ((`importe_centavos` > 0));
ALTER TABLE `servicios_comida` ADD CHECK ((`hora_fin` > `hora_inicio`));
ALTER TABLE `autorizaciones_archivo` ADD CHECK (((`aprobado_por` is null) or (`solicitado_por` <> `aprobado_por`)));
INSERT INTO migraciones(version) VALUES('009');
