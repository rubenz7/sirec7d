USE concilioid7;
ALTER TABLE personas ADD INDEX idx_personas_correo (correo);
INSERT INTO migraciones(version) VALUES('023');
