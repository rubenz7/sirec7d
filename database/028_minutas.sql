USE concilioid7;
CREATE TABLE minutas_concilio (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 edicion_id BIGINT UNSIGNED NOT NULL,
 fecha DATE NOT NULL,
 archivo VARCHAR(100) NOT NULL,
 sha256 CHAR(64) NOT NULL,
 nombre_original VARCHAR(255) NOT NULL,
 creado_por BIGINT UNSIGNED NOT NULL,
 creado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 retirado_el DATETIME NULL,
 retirado_por BIGINT UNSIGNED NULL,
 autorizado_por_1 BIGINT UNSIGNED NULL,
 autorizado_por_2 BIGINT UNSIGNED NULL,
 fecha_vigente DATE GENERATED ALWAYS AS (CASE WHEN retirado_el IS NULL THEN fecha ELSE NULL END) STORED,
 UNIQUE KEY minuta_vigente (edicion_id,fecha_vigente),
 CONSTRAINT minuta_edicion_fk FOREIGN KEY (edicion_id) REFERENCES ediciones(id),
 CONSTRAINT minuta_autor_fk FOREIGN KEY (creado_por) REFERENCES cuentas(id),
 CONSTRAINT minuta_retiro_fk FOREIGN KEY (retirado_por) REFERENCES cuentas(id),
 CONSTRAINT minuta_aprobador1_fk FOREIGN KEY (autorizado_por_1) REFERENCES cuentas(id),
 CONSTRAINT minuta_aprobador2_fk FOREIGN KEY (autorizado_por_2) REFERENCES cuentas(id)
) ENGINE=InnoDB;
INSERT INTO migraciones(version) VALUES('028');
