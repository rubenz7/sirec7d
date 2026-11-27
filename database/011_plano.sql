USE concilioid7;
CREATE TABLE posiciones_mesa (
 edicion_id BIGINT UNSIGNED NOT NULL,mesa VARCHAR(40) NOT NULL,desplazamiento_x INT NOT NULL DEFAULT 0,desplazamiento_y INT NOT NULL DEFAULT 0,
 PRIMARY KEY(edicion_id,mesa),FOREIGN KEY(edicion_id) REFERENCES ediciones(id)
) ENGINE=InnoDB;
UPDATE personas SET tipo_persona='invitado' WHERE pais<>'MX' AND distrito>=91;
INSERT INTO migraciones(version) VALUES('011');
