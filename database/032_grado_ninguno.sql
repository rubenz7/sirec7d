USE concilioid7;
INSERT INTO grados_ministeriales(clave,nombre,abreviatura) VALUES('ninguno','Ninguno','N/A')
ON DUPLICATE KEY UPDATE activo=1;
INSERT INTO migraciones(version) VALUES('032');
