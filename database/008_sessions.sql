USE concilioid7;
ALTER TABLE accounts ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1;
INSERT INTO schema_migrations(version) VALUES('008');
