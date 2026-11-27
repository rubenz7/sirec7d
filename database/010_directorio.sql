USE concilioid7;
ALTER TABLE miembros MODIFY grado ENUM('obrero','diacono','ministro','misionero') NOT NULL;
ALTER TABLE inscripciones MODIFY grado ENUM('obrero','diacono','ministro','misionero') NOT NULL;
ALTER TABLE personas ADD clave_personal VARCHAR(20) NULL UNIQUE, ADD tipo_persona ENUM('miembro','invitado','personal') NOT NULL DEFAULT 'miembro';
UPDATE personas p LEFT JOIN miembros m ON m.persona_id=p.id SET p.tipo_persona='personal',p.clave_personal=CONCAT('STAFF',LPAD(p.id,4,'0')) WHERE m.id IS NULL;
CREATE TABLE consecutivos (nombre VARCHAR(30) PRIMARY KEY, numero BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB;
INSERT INTO consecutivos VALUES('com',(SELECT COALESCE(MAX(id),0) FROM miembros)),('staff',(SELECT COALESCE(MAX(id),0) FROM personas));
CREATE TABLE fichas_miembro (
 miembro_id BIGINT UNSIGNED PRIMARY KEY,
 apellido_paterno VARCHAR(100) NULL,apellido_materno VARCHAR(100) NULL,fecha_nacimiento DATE NULL,
 bautizado BOOLEAN NOT NULL DEFAULT FALSE,fecha_bautismo DATE NULL,lugar_bautismo VARCHAR(200) NULL,certificado_bautismo VARCHAR(100) NULL,lugar_nacimiento VARCHAR(200) NULL,
 estado_civil VARCHAR(20) NULL,nombre_esposa VARCHAR(200) NULL,direccion_actual VARCHAR(250) NULL,colonia VARCHAR(150) NULL,ciudad VARCHAR(150) NULL,estado VARCHAR(100) NULL,codigo_postal VARCHAR(12) NULL,sector VARCHAR(50) NULL,
 fecha_obrero DATE NULL,oficiante_obrero VARCHAR(200) NULL,certificado_obrero VARCHAR(100) NULL,
 fecha_diacono DATE NULL,oficiante_diacono VARCHAR(200) NULL,certificado_diacono VARCHAR(100) NULL,
 fecha_ministro DATE NULL,oficiante_ministro VARCHAR(200) NULL,certificado_ministro VARCHAR(100) NULL,
 fecha_misionero DATE NULL,certificado_misionero VARCHAR(100) NULL,
 estatus VARCHAR(30) NULL,finado BOOLEAN NOT NULL DEFAULT FALSE,fecha_fallecimiento DATE NULL,
 numero_iglesia VARCHAR(30) NULL,nombre_iglesia VARCHAR(200) NULL,iglesia_asiste VARCHAR(200) NULL,
 grado_estudios VARCHAR(30) NULL,ocupacion VARCHAR(150) NULL,profesion VARCHAR(150) NULL,
 discapacidad BOOLEAN NOT NULL DEFAULT FALSE,tipo_discapacidad VARCHAR(200) NULL,diezma BOOLEAN NOT NULL DEFAULT FALSE,frecuencia_diezmo VARCHAR(20) NULL,
 observaciones TEXT NULL,numero_imss VARCHAR(20) NULL,
 FOREIGN KEY(miembro_id) REFERENCES miembros(id)
) ENGINE=InnoDB;
ALTER TABLE asientos ADD grado_permitido ENUM('obrero','diacono','ministro','misionero') NULL;
INSERT INTO migraciones(version) VALUES('010');
