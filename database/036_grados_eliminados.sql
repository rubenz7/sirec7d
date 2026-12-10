USE concilioid7;
ALTER TABLE grados_ministeriales ADD eliminado_el DATETIME NULL;
INSERT INTO migraciones(version) VALUES('036');
