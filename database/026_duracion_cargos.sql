USE concilioid7;
ALTER TABLE cargos ADD COLUMN duracion_meses SMALLINT UNSIGNED NULL;
INSERT INTO migraciones(version) VALUES('026');
