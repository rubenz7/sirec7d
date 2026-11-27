USE concilioid7;
ALTER TABLE asientos ADD bloqueo_fuera_rango BOOLEAN NOT NULL DEFAULT FALSE;
INSERT INTO migraciones(version) VALUES('014');
