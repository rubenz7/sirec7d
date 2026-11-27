USE concilioid7;
CREATE TABLE account_tokens (token_hash CHAR(64) PRIMARY KEY, account_id BIGINT UNSIGNED NOT NULL, expires_at DATETIME NOT NULL, consumed_at DATETIME NULL, FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;
CREATE TABLE notifications (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, edition_id BIGINT UNSIGNED NOT NULL, recipient VARCHAR(190) NOT NULL, subject VARCHAR(190) NOT NULL, body TEXT NOT NULL, status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending', attempts INT NOT NULL DEFAULT 0, last_error VARCHAR(255) NULL, FOREIGN KEY(edition_id) REFERENCES editions(id)) ENGINE=InnoDB;
INSERT INTO schema_migrations(version) VALUES('002');
