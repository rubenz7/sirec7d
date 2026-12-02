USE concilioid7;

CREATE TABLE grados_ministeriales (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 clave VARCHAR(40) NOT NULL UNIQUE,
 nombre VARCHAR(100) NOT NULL UNIQUE,
 abreviatura VARCHAR(20) NOT NULL,
 activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
INSERT INTO grados_ministeriales(clave,nombre,abreviatura) VALUES
 ('ministro','Ministro','MIN.'),('diacono','Diácono','DIAC.'),
 ('obrero','Obrero Iniciado','O.I.'),('misionero','Misionero','MISIONERO');

CREATE TABLE distritos_directorio (
 numero SMALLINT UNSIGNED PRIMARY KEY,
 descripcion VARCHAR(190) NOT NULL,
 activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE sectores_directorio (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 distrito SMALLINT UNSIGNED NOT NULL,
 sector VARCHAR(80) NOT NULL,
 ciudades TEXT NULL,
 UNIQUE KEY sector_distrito(distrito,sector),
 FOREIGN KEY(distrito) REFERENCES distritos_directorio(numero)
) ENGINE=InnoDB;

CREATE TABLE iglesias (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 numero_iglesia VARCHAR(60) NOT NULL UNIQUE,
 nombre VARCHAR(190) NOT NULL,
 distrito SMALLINT UNSIGNED NULL,
 sector_id BIGINT UNSIGNED NULL,
 direccion VARCHAR(400) NULL,
 colonia VARCHAR(190) NULL,
 localidad VARCHAR(190) NULL,
 estado VARCHAR(120) NULL,
 codigo_postal VARCHAR(20) NULL,
 telefono VARCHAR(60) NULL,
 es_mision TINYINT(1) NOT NULL DEFAULT 0,
 latitud DECIMAL(10,7) NULL,
 longitud DECIMAL(10,7) NULL,
 observaciones TEXT NULL,
 activo TINYINT(1) NOT NULL DEFAULT 1,
 FOREIGN KEY(distrito) REFERENCES distritos_directorio(numero),
 FOREIGN KEY(sector_id) REFERENCES sectores_directorio(id)
) ENGINE=InnoDB;

CREATE TABLE experiencia_pastoral (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 miembro_id BIGINT UNSIGNED NOT NULL,
 iglesia_id BIGINT UNSIGNED NULL,
 congregacion_original VARCHAR(255) NULL,
 numero_origen INT NULL,
 fecha_desde DATE NULL,
 fecha_hasta DATE NULL,
 motivo_salida TEXT NULL,
 requiere_revision TINYINT(1) NOT NULL DEFAULT 0,
 FOREIGN KEY(miembro_id) REFERENCES miembros(id),
 FOREIGN KEY(iglesia_id) REFERENCES iglesias(id)
) ENGINE=InnoDB;

CREATE TABLE conflictos_migracion_directorio (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 origen VARCHAR(80) NOT NULL,
 clave_origen VARCHAR(100) NOT NULL,
 tipo VARCHAR(80) NOT NULL,
 detalle JSON NOT NULL,
 resuelto_el DATETIME NULL,
 creado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY conflicto_estado(resuelto_el,tipo)
) ENGINE=InnoDB;

INSERT INTO migraciones(version) VALUES('029');
