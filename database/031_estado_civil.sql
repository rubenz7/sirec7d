USE concilioid7;
UPDATE fichas_miembro SET estado_civil='Sin especificar' WHERE estado_civil='No casado';
INSERT INTO migraciones(version) VALUES('031');
