USE concilioid7;
CREATE TABLE codigos_acceso (
 huella_sesion CHAR(64) PRIMARY KEY,
 cuenta_id BIGINT UNSIGNED NOT NULL,
 edicion_id BIGINT UNSIGNED NOT NULL,
 correo_destino VARCHAR(190) NOT NULL,
 version_cuenta INT UNSIGNED NOT NULL,
 huella_codigo CHAR(64) NOT NULL,
 vence_el DATETIME NOT NULL,
 intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
 consumido_el DATETIME NULL,
 creado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_codigo_cuenta (cuenta_id,vence_el),
 FOREIGN KEY (cuenta_id) REFERENCES cuentas(id),
 FOREIGN KEY (edicion_id) REFERENCES ediciones(id)
) ENGINE=InnoDB;
INSERT INTO migraciones(version) VALUES('022');
