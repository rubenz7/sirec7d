USE concilioid7;
ALTER TABLE cuentas ADD fecha_eliminacion DATETIME NULL;
CREATE TABLE documentos_miembro (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,miembro_id BIGINT UNSIGNED NOT NULL,nombre VARCHAR(190) NOT NULL,archivo VARCHAR(100) NOT NULL,nombre_original VARCHAR(240) NOT NULL,subido_por BIGINT UNSIGNED NOT NULL,fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,fecha_eliminacion DATETIME NULL,eliminado_por BIGINT UNSIGNED NULL,
 FOREIGN KEY(miembro_id) REFERENCES miembros(id),FOREIGN KEY(subido_por) REFERENCES cuentas(id),FOREIGN KEY(eliminado_por) REFERENCES cuentas(id),INDEX documentos_por_miembro(miembro_id,fecha_eliminacion)
) ENGINE=InnoDB;
INSERT INTO migraciones(version) VALUES('018');
