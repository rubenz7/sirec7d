USE concilioid7;
ALTER TABLE pantallas_edicion MODIFY modo ENUM('logo','candidatos','candidato','participacion','resultados','acceso') NOT NULL DEFAULT 'logo';
INSERT INTO migraciones(version) VALUES('024');
