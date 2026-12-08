USE concilioid7;

CREATE TEMPORARY TABLE mapa_distritos (anterior SMALLINT UNSIGNED PRIMARY KEY, nuevo SMALLINT UNSIGNED NOT NULL);
INSERT INTO mapa_distritos VALUES
 (1,1),(2,1),(3,3),(4,3),(5,3),(6,2),(7,2),(8,4),(9,5),
 (10,5),(11,4),(12,6),(13,6),(14,4),(15,7),(16,7),(17,4);

-- Detiene la migración antes del primer ALTER si hay una ronda abierta.
CREATE TEMPORARY TABLE control_distritos (rondas_abiertas INT CHECK (rondas_abiertas = 0));
INSERT INTO control_distritos SELECT COUNT(*) FROM rondas WHERE estado='open';
DROP TEMPORARY TABLE control_distritos;

ALTER TABLE sectores_directorio
 ADD COLUMN distrito_origen SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 ADD UNIQUE INDEX sector_distrito_origen (distrito,distrito_origen,sector);

ALTER TABLE sectores_directorio
 DROP INDEX sector_distrito;

CREATE TEMPORARY TABLE descripciones_distritos
 SELECT m.nuevo, GROUP_CONCAT(d.descripcion ORDER BY m.anterior SEPARATOR ' / ') AS descripcion
 FROM mapa_distritos m JOIN distritos_directorio d ON d.numero=m.anterior GROUP BY m.nuevo;

START TRANSACTION;

-- La fusión de Access volvió a introducir los 17 distritos en el directorio.
-- Las inscripciones y cuentas que ya estaban agrupadas conservaron su alcance.
SET @agrupados = (EXISTS(SELECT 1 FROM auditoria WHERE accion='districts.seven_migration')
 OR EXISTS(SELECT 1 FROM importaciones_historicas));
SET @fusion_access = (SELECT MAX(fecha_creacion) FROM auditoria WHERE accion='directory.access_import');
SET @limite_distritos = COALESCE(@fusion_access, '9999-12-31');

UPDATE personas p JOIN mapa_distritos m ON m.anterior=p.distrito
 LEFT JOIN miembros f ON f.persona_id=p.id
 LEFT JOIN datos_pastorales dp ON dp.miembro_id=f.id
 SET p.distrito=m.nuevo
 WHERE m.anterior<>m.nuevo AND (
   NOT @agrupados OR p.distrito>7 OR p.fecha_creacion>@limite_distritos
   OR JSON_UNQUOTE(JSON_EXTRACT(dp.datos_origen, '$.Distrito')) REGEXP '^([1-9]|1[0-7])$'
 );

UPDATE inscripciones i JOIN mapa_distritos m ON m.anterior=i.distrito
 SET i.distrito=m.nuevo
 WHERE m.anterior<>m.nuevo AND (NOT @agrupados OR i.distrito>7 OR i.fecha_creacion>@limite_distritos);

UPDATE cuentas c JOIN mapa_distritos m ON m.anterior=c.distrito
 SET c.distrito=m.nuevo, c.version_sesion=c.version_sesion+1
 WHERE m.anterior<>m.nuevo AND (NOT @agrupados OR c.distrito>7 OR c.fecha_creacion>@limite_distritos);

UPDATE elecciones e JOIN mapa_distritos m
 ON JSON_UNQUOTE(JSON_EXTRACT(e.reglas,'$.district'))=CAST(m.anterior AS CHAR)
 SET e.reglas=JSON_SET(e.reglas,'$.district',m.nuevo)
 WHERE e.estado IN ('draft','active') AND m.anterior<>m.nuevo
 AND (NOT @agrupados OR m.anterior>7 OR e.fecha_creacion>@limite_distritos);

UPDATE iglesias i JOIN mapa_distritos m ON m.anterior=i.distrito SET i.distrito=m.nuevo;
UPDATE sectores_directorio s JOIN mapa_distritos m ON m.anterior=s.distrito
 SET s.distrito_origen=m.anterior, s.distrito=m.nuevo;

UPDATE distritos_directorio d JOIN descripciones_distritos n ON n.nuevo=d.numero
 SET d.descripcion=LEFT(n.descripcion,190);
DELETE FROM distritos_directorio WHERE numero>7;

INSERT INTO migraciones(version) VALUES('034');
COMMIT;
DROP TEMPORARY TABLE descripciones_distritos, mapa_distritos;
