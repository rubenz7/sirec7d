USE concilioid7;
CREATE TABLE registration_reviews (registration_id BIGINT UNSIGNED NOT NULL, area ENUM('secretariat','treasury') NOT NULL, approved BOOLEAN NOT NULL, reviewer_id BIGINT UNSIGNED NOT NULL, evidence VARCHAR(500) NOT NULL, reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(registration_id,area), FOREIGN KEY(registration_id) REFERENCES registrations(id), FOREIGN KEY(reviewer_id) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO schema_migrations(version) VALUES('006');
