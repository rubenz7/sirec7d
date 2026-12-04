USE concilioid7;
UPDATE consecutivos
SET numero=(SELECT COALESCE(MAX(consecutivo),0) FROM miembros WHERE consecutivo BETWEEN 1 AND 9999)
WHERE nombre='com' AND numero>9999
  AND EXISTS (SELECT 1 FROM miembros WHERE consecutivo>9999);
INSERT INTO migraciones(version) VALUES('033');
