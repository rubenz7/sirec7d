USE concilioid7;
CREATE TABLE member_qualifications (member_id BIGINT UNSIGNED NOT NULL, kind ENUM('overseer','associate') NOT NULL, evidence VARCHAR(500) NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE, approved_by BIGINT UNSIGNED NOT NULL, PRIMARY KEY(member_id,kind), FOREIGN KEY(member_id) REFERENCES members(id), FOREIGN KEY(approved_by) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO schema_migrations(version) VALUES('005');
