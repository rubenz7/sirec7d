USE concilioid7;
ALTER TABLE miembros DROP INDEX consecutivo,MODIFY consecutivo BIGINT UNSIGNED NULL;
INSERT INTO migraciones(version) VALUES('015');
