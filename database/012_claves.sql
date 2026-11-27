USE concilioid7;
UPDATE personas p SET p.tipo_persona='invitado' WHERE p.pais<>'MX' AND EXISTS(SELECT 1 FROM inscripciones i WHERE i.persona_id=p.id);
UPDATE consecutivos SET numero=GREATEST(numero,(SELECT COALESCE(MAX(CAST(SUBSTRING(com,11) AS UNSIGNED)),0) FROM miembros WHERE com REGEXP '^[A-Z]{4}[0-9]{7,12}$')) WHERE nombre='com';
UPDATE personas p JOIN (SELECT id,ROW_NUMBER() OVER(ORDER BY id) numero_staff FROM personas WHERE tipo_persona='personal') orden ON orden.id=p.id SET p.clave_personal=CONCAT('STAFF',LPAD(orden.numero_staff,4,'0'));
UPDATE consecutivos SET numero=(SELECT COUNT(*) FROM personas WHERE tipo_persona='personal') WHERE nombre='staff';
INSERT INTO migraciones(version) VALUES('012');
