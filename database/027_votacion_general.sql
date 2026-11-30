USE concilioid7;
ALTER TABLE elecciones MODIFY cargo_id BIGINT UNSIGNED NULL;
INSERT INTO migraciones(version) VALUES('027');
