USE concilioid7;
ALTER TABLE cuentas ADD nombre_completo VARCHAR(240) NULL,ADD direccion VARCHAR(400) NULL,ADD telefono VARCHAR(40) NULL,ADD correo VARCHAR(190) NULL,ADD cargo VARCHAR(150) NULL;
ALTER TABLE pagos ADD fecha_eliminacion DATETIME NULL,ADD eliminado_por BIGINT UNSIGNED NULL,ADD metodo_pago ENUM('deposito','efectivo') NOT NULL DEFAULT 'deposito',ADD version_estado INT UNSIGNED NOT NULL DEFAULT 0,ADD pago_origen_id BIGINT UNSIGNED NULL,ADD FOREIGN KEY(eliminado_por) REFERENCES cuentas(id),ADD FOREIGN KEY(pago_origen_id) REFERENCES pagos(id);
ALTER TABLE validaciones_inscripcion ADD version_revision INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE documentos_inscripcion MODIFY tipo VARCHAR(80) NOT NULL,MODIFY tipo_activo VARCHAR(80) GENERATED ALWAYS AS (IF(fecha_eliminacion IS NULL,tipo,NULL)) STORED,ADD nombre_original VARCHAR(240) NULL;
ALTER TABLE ediciones ADD edicion_origen_id BIGINT UNSIGNED NULL UNIQUE,ADD FOREIGN KEY(edicion_origen_id) REFERENCES ediciones(id);
ALTER TABLE inscripciones ADD inscripcion_origen_id BIGINT UNSIGNED NULL,ADD FOREIGN KEY(inscripcion_origen_id) REFERENCES inscripciones(id);
CREATE TABLE correos_evento (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clave VARCHAR(190) NOT NULL UNIQUE,edicion_id BIGINT UNSIGNED NOT NULL,inscripcion_id BIGINT UNSIGNED NOT NULL,pago_id BIGINT UNSIGNED NULL,evento VARCHAR(40) NOT NULL,destinatario VARCHAR(190) NOT NULL,asunto VARCHAR(190) NOT NULL,mensaje_html MEDIUMTEXT NOT NULL,datos JSON NOT NULL,logo VARCHAR(100) NULL,adjunto VARCHAR(100) NULL,nombre_adjunto VARCHAR(180) NULL,estado ENUM('pending','sent','failed','cancelled') NOT NULL DEFAULT 'pending',intentos INT UNSIGNED NOT NULL DEFAULT 0,ultimo_error VARCHAR(400) NULL,creado_por BIGINT UNSIGNED NULL,fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,enviado_el DATETIME NULL,
 FOREIGN KEY(edicion_id) REFERENCES ediciones(id),FOREIGN KEY(inscripcion_id) REFERENCES inscripciones(id),FOREIGN KEY(pago_id) REFERENCES pagos(id),FOREIGN KEY(creado_por) REFERENCES cuentas(id),INDEX cola_correo(estado,intentos)
) ENGINE=InnoDB;
INSERT INTO migraciones(version) VALUES('017');
