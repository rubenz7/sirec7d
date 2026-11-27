USE concilioid7;
CREATE TABLE recuperaciones_acceso (
 huella CHAR(64) PRIMARY KEY,cuenta_id BIGINT UNSIGNED NOT NULL,edicion_id BIGINT UNSIGNED NOT NULL,
 correo_destino VARCHAR(254) NOT NULL,version_cuenta INT NOT NULL,vence_el DATETIME NOT NULL,
 consumido_el DATETIME NULL,creado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(cuenta_id) REFERENCES cuentas(id),FOREIGN KEY(edicion_id) REFERENCES ediciones(id),INDEX cuenta(cuenta_id,vence_el)
) ENGINE=InnoDB;
INSERT INTO migraciones(version) VALUES('020');
