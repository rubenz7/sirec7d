USE concilioid7;

CREATE TABLE grados_ministeriales (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 clave VARCHAR(40) NOT NULL UNIQUE,
 nombre VARCHAR(100) NOT NULL UNIQUE,
 abreviatura VARCHAR(20) NOT NULL,
 activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
INSERT INTO grados_ministeriales(clave,nombre,abreviatura,activo) VALUES
 ('ministro','Ministro','MIN.',1),('diacono','Diácono','DIAC.',1),
 ('obrero','Obrero Iniciado','O.I.',1),('misionero','Misionero','MISIONERO',1),
 ('pendiente','Grado por verificar','—',0);

ALTER TABLE miembros MODIFY grado VARCHAR(40) NOT NULL, ADD FOREIGN KEY(grado) REFERENCES grados_ministeriales(clave);
ALTER TABLE inscripciones MODIFY grado VARCHAR(40) NOT NULL, ADD FOREIGN KEY(grado) REFERENCES grados_ministeriales(clave);
ALTER TABLE asientos MODIFY grado_permitido VARCHAR(40) NULL, ADD FOREIGN KEY(grado_permitido) REFERENCES grados_ministeriales(clave);

CREATE TABLE distritos_directorio (
 numero SMALLINT UNSIGNED PRIMARY KEY,
 descripcion VARCHAR(190) NOT NULL,
 activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE estatus_ministeriales (
 numero SMALLINT UNSIGNED PRIMARY KEY,
 nombre VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;
INSERT INTO distritos_directorio(numero,descripcion) VALUES
 (1,'Distrito 1'),(2,'Distrito 2'),(3,'Distrito 3'),(4,'Distrito 4'),(5,'Distrito 5'),(6,'Distrito 6'),
 (7,'Distrito 7'),(8,'Distrito 8'),(9,'Distrito 9'),(10,'Distrito 10'),(11,'Distrito 11'),(12,'Distrito 12'),
 (13,'Distrito 13'),(14,'Distrito 14'),(15,'Distrito 15'),(16,'Distrito 16'),(17,'Distrito 17');
INSERT INTO estatus_ministeriales(numero,nombre) VALUES
 (1,'Dedicado'),(2,'Medio Tiempo'),(3,'Voluntario'),(4,'Encargado'),(5,'Activo NO Pastor'),(6,'Pensionado'),
 (7,'Permiso'),(8,'Receso'),(9,'Suspendido'),(10,'Destituido'),(11,'Misionero'),(12,'BAJA');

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
 pastor_id BIGINT UNSIGNED NULL,
 datos_juridicos JSON NOT NULL DEFAULT ('{}'),
 FOREIGN KEY(pastor_id) REFERENCES miembros(id),
 FOREIGN KEY(distrito) REFERENCES distritos_directorio(numero),
 FOREIGN KEY(sector_id) REFERENCES sectores_directorio(id)
) ENGINE=InnoDB;

CREATE TABLE documentos_iglesia (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 iglesia_id BIGINT UNSIGNED NOT NULL,
 nombre VARCHAR(190) NOT NULL,
 archivo VARCHAR(100) NOT NULL UNIQUE,
 activo TINYINT(1) NOT NULL DEFAULT 1,
 FOREIGN KEY(iglesia_id) REFERENCES iglesias(id)
) ENGINE=InnoDB;

CREATE TABLE datos_pastorales (
 miembro_id BIGINT UNSIGNED PRIMARY KEY,
 iglesia_id BIGINT UNSIGNED NULL,
 estatus_id SMALLINT UNSIGNED NULL,
 consecutivo BIGINT UNSIGNED NULL UNIQUE,
 entrega_credencial DATE NULL,
 impresion_credencial DATE NULL,
 primera_dedicacion DATE NULL,
 folio_2013 VARCHAR(100) NULL,
 datos_origen JSON NULL,
 FOREIGN KEY(miembro_id) REFERENCES miembros(id),
 FOREIGN KEY(iglesia_id) REFERENCES iglesias(id),
 FOREIGN KEY(estatus_id) REFERENCES estatus_ministeriales(numero)
) ENGINE=InnoDB;

CREATE TABLE nombramientos_pastorales (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 miembro_id BIGINT UNSIGNED NOT NULL,
 tipo ENUM('diacono','ministro','obrero','pastor') NOT NULL,
 folio VARCHAR(100) NOT NULL,
 id_origen VARCHAR(60) NOT NULL,
 UNIQUE KEY nombramiento_origen(tipo,id_origen),
 FOREIGN KEY(miembro_id) REFERENCES miembros(id)
) ENGINE=InnoDB;

CREATE TABLE importaciones_directorio (
 huella CHAR(64) PRIMARY KEY,
 resultado JSON NOT NULL,
 importado_el DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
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
