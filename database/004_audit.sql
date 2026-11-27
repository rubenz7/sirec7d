USE concilioid7;
ALTER TABLE audit_log ADD COLUMN payload_bytes MEDIUMTEXT NULL AFTER payload;
INSERT INTO schema_migrations(version) VALUES('004');
