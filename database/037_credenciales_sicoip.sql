USE concilioid7;
ALTER TABLE miembros ADD firma_credencial VARCHAR(100) NULL;
CREATE TABLE migracion_sicoip (
 id_origen INT PRIMARY KEY,
 miembro_id BIGINT UNSIGNED NULL,
 estado ENUM('vinculado','importado','revision') NOT NULL,
 datos_origen JSON NOT NULL,
 huella_origen CHAR(64) NOT NULL,
 fecha_importacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (miembro_id) REFERENCES miembros(id)
) ENGINE=InnoDB;
INSERT INTO migraciones(version) VALUES('037');
