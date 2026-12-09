USE concilioid7;
ALTER TABLE iglesias ADD eliminado_definitivo_el DATETIME NULL;
ALTER TABLE papelera MODIFY tipo ENUM('miembro','inscripcion','iglesia') NOT NULL;
INSERT INTO migraciones(version) VALUES('035');
