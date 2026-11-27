USE concilioid7;
ALTER TABLE inscripciones ADD COLUMN voto_prohibido TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN motivo_voto_prohibido VARCHAR(500) NULL;
INSERT INTO migraciones(version) VALUES('025');
