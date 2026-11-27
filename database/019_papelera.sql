USE concilioid7;
ALTER TABLE miembros ADD eliminado_definitivo_el DATETIME NULL;
ALTER TABLE inscripciones ADD eliminado_definitivo_el DATETIME NULL;
ALTER TABLE areas_personal ADD fecha_eliminacion DATETIME NULL;
CREATE TABLE papelera (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tipo ENUM('miembro','inscripcion') NOT NULL,objeto_id BIGINT UNSIGNED NOT NULL,edicion_id BIGINT UNSIGNED NULL,datos JSON NOT NULL,responsable_id BIGINT UNSIGNED NULL,eliminado_el DATETIME NOT NULL,vence_el DATETIME NOT NULL,estado ENUM('pendiente','restaurado','definitivo') NOT NULL DEFAULT 'pendiente',resuelto_el DATETIME NULL,resuelto_por BIGINT UNSIGNED NULL,
 clave_activa VARCHAR(100) GENERATED ALWAYS AS (IF(estado='pendiente',CONCAT(tipo,':',objeto_id),NULL)) STORED UNIQUE,
 FOREIGN KEY(edicion_id) REFERENCES ediciones(id),FOREIGN KEY(responsable_id) REFERENCES cuentas(id),FOREIGN KEY(resuelto_por) REFERENCES cuentas(id),INDEX vencimiento(estado,vence_el)
) ENGINE=InnoDB;
INSERT INTO papelera(tipo,objeto_id,datos,responsable_id,eliminado_el,vence_el)
 SELECT 'miembro',m.id,JSON_OBJECT('active',1),a.responsable_id,a.fecha_creacion,DATE_ADD(a.fecha_creacion,INTERVAL 30 DAY) FROM miembros m JOIN (SELECT CAST(SUBSTRING_INDEX(entidad,':',-1) AS UNSIGNED) mid,MAX(id) aid FROM auditoria WHERE accion='member.archive' GROUP BY mid) h ON h.mid=m.id JOIN auditoria a ON a.id=h.aid WHERE m.activo=0;
INSERT INTO papelera(tipo,objeto_id,edicion_id,datos,responsable_id,eliminado_el,vence_el)
 SELECT 'inscripcion',r.id,r.edicion_id,JSON_OBJECT('status','pending'),a.responsable_id,a.fecha_creacion,DATE_ADD(a.fecha_creacion,INTERVAL 30 DAY) FROM inscripciones r JOIN (SELECT CAST(SUBSTRING_INDEX(entidad,':',-1) AS UNSIGNED) rid,MAX(id) aid FROM auditoria WHERE accion='registration.status' AND JSON_UNQUOTE(JSON_EXTRACT(datos,'$.status'))='cancelled' GROUP BY rid) h ON h.rid=r.id JOIN auditoria a ON a.id=h.aid WHERE r.estado='cancelled';
INSERT INTO migraciones(version) VALUES('019');
