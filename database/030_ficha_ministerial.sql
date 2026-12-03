USE concilioid7;
ALTER TABLE fichas_miembro ADD oficiante_misionero VARCHAR(200) NULL, ALTER bautizado SET DEFAULT TRUE;
INSERT INTO fichas_miembro(miembro_id,bautizado) SELECT id,1 FROM miembros
ON DUPLICATE KEY UPDATE bautizado=1;
INSERT INTO migraciones(version) VALUES('030');
