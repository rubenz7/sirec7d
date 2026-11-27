USE concilioid7;
ALTER TABLE personas ADD correo_provisional TINYINT(1) NOT NULL DEFAULT 0;
UPDATE personas SET correo_provisional=1 WHERE correo REGEXP '^correo[0-9]{5,}@ejemplo[.]com$';
INSERT IGNORE INTO consecutivos(nombre,numero) VALUES('correo_generico',0);
CREATE TABLE pantallas_edicion (
 edicion_id BIGINT UNSIGNED PRIMARY KEY,eleccion_id BIGINT UNSIGNED NULL,ronda_id BIGINT UNSIGNED NULL,candidatura_id BIGINT UNSIGNED NULL,
 modo ENUM('logo','candidatos','candidato','participacion','resultados') NOT NULL DEFAULT 'logo',
 token_publico CHAR(48) NOT NULL UNIQUE,revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
 actualizado_por BIGINT UNSIGNED NULL,actualizado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(edicion_id) REFERENCES ediciones(id),FOREIGN KEY(eleccion_id) REFERENCES elecciones(id),FOREIGN KEY(ronda_id) REFERENCES rondas(id),FOREIGN KEY(candidatura_id) REFERENCES candidaturas(id),FOREIGN KEY(actualizado_por) REFERENCES cuentas(id)
) ENGINE=InnoDB;
INSERT INTO migraciones(version) VALUES('021');
