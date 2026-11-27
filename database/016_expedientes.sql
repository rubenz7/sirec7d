USE concilioid7;
ALTER TABLE documentos_inscripcion ADD fecha_eliminacion DATETIME NULL,ADD eliminado_por BIGINT UNSIGNED NULL,ADD FOREIGN KEY(eliminado_por) REFERENCES cuentas(id);
UPDATE documentos_inscripcion d JOIN (SELECT inscripcion_id,tipo,MAX(id) mantener FROM (SELECT id,inscripcion_id,tipo FROM documentos_inscripcion) anteriores GROUP BY inscripcion_id,tipo HAVING COUNT(*)>1) u ON u.inscripcion_id=d.inscripcion_id AND u.tipo=d.tipo SET d.fecha_eliminacion=UTC_TIMESTAMP() WHERE d.id<>u.mantener;
ALTER TABLE documentos_inscripcion ADD tipo_activo VARCHAR(30) GENERATED ALWAYS AS (IF(fecha_eliminacion IS NULL,tipo,NULL)) STORED,ADD UNIQUE KEY documento_vigente(inscripcion_id,tipo_activo);
ALTER TABLE mesas_evento ADD alto INT NOT NULL DEFAULT 1,ADD forma VARCHAR(20) NOT NULL DEFAULT 'rectangular';
INSERT INTO migraciones(version) VALUES('016');
