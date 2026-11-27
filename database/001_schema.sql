CREATE DATABASE IF NOT EXISTS concilioid7 CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE concilioid7;
CREATE TABLE schema_migrations (version VARCHAR(30) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE persons (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(140) NOT NULL,
 country CHAR(2) NOT NULL DEFAULT 'MX', country_name VARCHAR(100) NOT NULL DEFAULT 'México', district SMALLINT UNSIGNED NULL,
 phone VARCHAR(40) NULL, email VARCHAR(190) NULL, photo VARCHAR(100) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE members (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, person_id BIGINT UNSIGNED NOT NULL UNIQUE, com VARCHAR(60) NOT NULL UNIQUE,
 grade ENUM('obrero','diacono','ministro') NOT NULL, pastor BOOLEAN NOT NULL DEFAULT FALSE, active BOOLEAN NOT NULL DEFAULT TRUE,
 FOREIGN KEY(person_id) REFERENCES persons(id)
) ENGINE=InnoDB;
CREATE TABLE accounts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, person_id BIGINT UNSIGNED NULL UNIQUE, username VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL, role ENUM('superadmin','admin','user') NOT NULL, district SMALLINT UNSIGNED NULL,
 capabilities JSON NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE, must_reset BOOLEAN NOT NULL DEFAULT FALSE,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(person_id) REFERENCES persons(id)
) ENGINE=InnoDB;
CREATE TABLE login_attempts (identity CHAR(64) PRIMARY KEY, failures INT NOT NULL DEFAULT 0, blocked_until DATETIME NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE editions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NOT NULL, slogan VARCHAR(255) NOT NULL DEFAULT '',
 kind ENUM('ordinario','extraordinario') NOT NULL, starts_on DATE NOT NULL, ends_on DATE NOT NULL,
 registration_start DATETIME NOT NULL, registration_end DATETIME NOT NULL, registration_enabled BOOLEAN NOT NULL DEFAULT FALSE,
 self_registration BOOLEAN NOT NULL DEFAULT FALSE, cost_cents INT UNSIGNED NOT NULL DEFAULT 0, max_payments SMALLINT UNSIGNED NOT NULL DEFAULT 3,
 settings JSON NOT NULL, created_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(created_by) REFERENCES accounts(id), CHECK(ends_on >= starts_on), CHECK(registration_end >= registration_start), CHECK(max_payments BETWEEN 1 AND 100)
) ENGINE=InnoDB;
CREATE TABLE registrations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, edition_id BIGINT UNSIGNED NOT NULL, person_id BIGINT UNSIGNED NOT NULL,
 participant_type ENUM('conciliar','staff') NOT NULL DEFAULT 'conciliar', status ENUM('pending','approved','cancelled') NOT NULL DEFAULT 'pending',
 grade ENUM('obrero','diacono','ministro') NOT NULL, district SMALLINT UNSIGNED NULL, country CHAR(2) NOT NULL,
 courtesy BOOLEAN NOT NULL DEFAULT FALSE, cost_cents INT UNSIGNED NOT NULL, qr_token VARCHAR(64) NULL UNIQUE,
 snapshot JSON NOT NULL, created_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(edition_id, person_id), UNIQUE(id, edition_id), FOREIGN KEY(edition_id) REFERENCES editions(id), FOREIGN KEY(person_id) REFERENCES persons(id), FOREIGN KEY(created_by) REFERENCES accounts(id)
) ENGINE=InnoDB;
CREATE TABLE payments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, registration_id BIGINT UNSIGNED NOT NULL, amount_cents INT UNSIGNED NOT NULL,
 reference VARCHAR(120) NOT NULL, status ENUM('pending','confirmed','rejected') NOT NULL DEFAULT 'pending', receipt VARCHAR(100) NULL,
 idempotency_key VARCHAR(80) NOT NULL, created_by BIGINT UNSIGNED NOT NULL, confirmed_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(registration_id,idempotency_key),
 FOREIGN KEY(registration_id) REFERENCES registrations(id), FOREIGN KEY(created_by) REFERENCES accounts(id), FOREIGN KEY(confirmed_by) REFERENCES accounts(id), CHECK(amount_cents > 0)
) ENGINE=InnoDB;
CREATE TABLE seats (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, edition_id BIGINT UNSIGNED NOT NULL, table_label VARCHAR(40) NOT NULL,
 label VARCHAR(40) NOT NULL, x INT NOT NULL DEFAULT 0, y INT NOT NULL DEFAULT 0, disabled BOOLEAN NOT NULL DEFAULT FALSE,
 UNIQUE(edition_id,table_label,label), UNIQUE(id,edition_id), FOREIGN KEY(edition_id) REFERENCES editions(id)
) ENGINE=InnoDB;
CREATE TABLE seat_assignments (
 seat_id BIGINT UNSIGNED PRIMARY KEY, edition_id BIGINT UNSIGNED NOT NULL, registration_id BIGINT UNSIGNED NOT NULL UNIQUE,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(seat_id,edition_id) REFERENCES seats(id,edition_id), FOREIGN KEY(registration_id,edition_id) REFERENCES registrations(id,edition_id)
) ENGINE=InnoDB;
CREATE TABLE attendance (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, registration_id BIGINT UNSIGNED NOT NULL, attended_on DATE NOT NULL,
 scanned_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(registration_id,attended_on), FOREIGN KEY(registration_id) REFERENCES registrations(id), FOREIGN KEY(scanned_by) REFERENCES accounts(id)
) ENGINE=InnoDB;
CREATE TABLE meal_services (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, edition_id BIGINT UNSIGNED NOT NULL, title VARCHAR(100) NOT NULL,
 audience ENUM('conciliar','staff') NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL,
 UNIQUE(id,edition_id), FOREIGN KEY(edition_id) REFERENCES editions(id), CHECK(ends_at > starts_at)
) ENGINE=InnoDB;
CREATE TABLE meal_claims (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, service_id BIGINT UNSIGNED NOT NULL, registration_id BIGINT UNSIGNED NOT NULL,
 edition_id BIGINT UNSIGNED NOT NULL, scanned_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(service_id,registration_id), FOREIGN KEY(service_id,edition_id) REFERENCES meal_services(id,edition_id),
 FOREIGN KEY(registration_id,edition_id) REFERENCES registrations(id,edition_id), FOREIGN KEY(scanned_by) REFERENCES accounts(id)
) ENGINE=InnoDB;
CREATE TABLE positions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NOT NULL UNIQUE, description TEXT NULL, active BOOLEAN NOT NULL DEFAULT TRUE) ENGINE=InnoDB;
CREATE TABLE elections (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, edition_id BIGINT UNSIGNED NOT NULL, position_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(190) NOT NULL, method ENUM('majority','plurality','ratification') NOT NULL, rules JSON NOT NULL,
 status ENUM('draft','active','closed','archived') NOT NULL DEFAULT 'draft', public_token CHAR(48) NOT NULL UNIQUE,
 public_enabled BOOLEAN NOT NULL DEFAULT FALSE, created_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(edition_id) REFERENCES editions(id), FOREIGN KEY(position_id) REFERENCES positions(id), FOREIGN KEY(created_by) REFERENCES accounts(id)
) ENGINE=InnoDB;
CREATE TABLE candidates (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, election_id BIGINT UNSIGNED NOT NULL, member_id BIGINT UNSIGNED NOT NULL,
 bio TEXT NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE, UNIQUE(election_id,member_id), FOREIGN KEY(election_id) REFERENCES elections(id), FOREIGN KEY(member_id) REFERENCES members(id)
) ENGINE=InnoDB;
CREATE TABLE rounds (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, election_id BIGINT UNSIGNED NOT NULL, number INT UNSIGNED NOT NULL,
 status ENUM('open','closed','void') NOT NULL DEFAULT 'open', rules_snapshot JSON NOT NULL, candidates_snapshot JSON NOT NULL,
 opened_at DATETIME NOT NULL, closes_at DATETIME NOT NULL, closed_at DATETIME NULL, close_reason VARCHAR(100) NULL,
 snapshot_hash CHAR(64) NOT NULL, result JSON NULL, UNIQUE(election_id,number), FOREIGN KEY(election_id) REFERENCES elections(id)
) ENGINE=InnoDB;
CREATE TABLE round_voters (
 round_id BIGINT UNSIGNED NOT NULL, account_id BIGINT UNSIGNED NOT NULL, registration_id BIGINT UNSIGNED NOT NULL,
 snapshot JSON NOT NULL, voted_at DATETIME NULL, PRIMARY KEY(round_id,account_id), UNIQUE(round_id,registration_id),
 FOREIGN KEY(round_id) REFERENCES rounds(id), FOREIGN KEY(account_id) REFERENCES accounts(id), FOREIGN KEY(registration_id) REFERENCES registrations(id)
) ENGINE=InnoDB;
CREATE TABLE ballots (
 id CHAR(48) PRIMARY KEY, round_id BIGINT UNSIGNED NOT NULL, voter_id BIGINT UNSIGNED NULL,
 kind ENUM('valid','null','abstain','yes','no') NOT NULL, selections JSON NOT NULL, request_hash CHAR(64) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(round_id) REFERENCES rounds(id), FOREIGN KEY(voter_id) REFERENCES accounts(id)
) ENGINE=InnoDB;
CREATE TABLE vote_receipts (
 round_id BIGINT UNSIGNED NOT NULL, account_id BIGINT UNSIGNED NOT NULL, request_key VARCHAR(80) NOT NULL,
 payload_hash CHAR(64) NOT NULL, receipt CHAR(64) NOT NULL, PRIMARY KEY(round_id,account_id), UNIQUE(round_id,request_key),
 FOREIGN KEY(round_id,account_id) REFERENCES round_voters(round_id,account_id)
) ENGINE=InnoDB;
CREATE TABLE archive_approvals (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, election_id BIGINT UNSIGNED NOT NULL, requested_by BIGINT UNSIGNED NOT NULL,
 approved_by BIGINT UNSIGNED NULL, reason VARCHAR(500) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, approved_at DATETIME NULL,
 FOREIGN KEY(election_id) REFERENCES elections(id), FOREIGN KEY(requested_by) REFERENCES accounts(id), FOREIGN KEY(approved_by) REFERENCES accounts(id), CHECK(approved_by IS NULL OR requested_by <> approved_by)
) ENGINE=InnoDB;
CREATE TABLE audit_head (id INT PRIMARY KEY, last_hash CHAR(64) NOT NULL) ENGINE=InnoDB;
INSERT INTO audit_head VALUES(1,REPEAT('0',64));
CREATE TABLE audit_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, actor_id BIGINT UNSIGNED NULL, action VARCHAR(100) NOT NULL,
 entity VARCHAR(100) NOT NULL, payload JSON NOT NULL, previous_hash CHAR(64) NOT NULL, entry_hash CHAR(64) NOT NULL,
 created_at DATETIME(6) NOT NULL, FOREIGN KEY(actor_id) REFERENCES accounts(id)
) ENGINE=InnoDB;
CREATE TABLE mail_outbox (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, registration_id BIGINT UNSIGNED NOT NULL UNIQUE, recipient VARCHAR(190) NOT NULL,
 subject VARCHAR(190) NOT NULL, body TEXT NOT NULL, status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending', attempts INT NOT NULL DEFAULT 0,
 last_error VARCHAR(255) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(registration_id) REFERENCES registrations(id)
) ENGINE=InnoDB;
CREATE TABLE legacy_imports (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, source_db VARCHAR(64) NOT NULL, edition_id BIGINT UNSIGNED NOT NULL, manifest JSON NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(source_db,edition_id), FOREIGN KEY(edition_id) REFERENCES editions(id)) ENGINE=InnoDB;
CREATE TABLE legacy_records (import_id BIGINT UNSIGNED NOT NULL, source_table VARCHAR(64) NOT NULL, source_id VARCHAR(80) NOT NULL, payload JSON NOT NULL, payload_hash CHAR(64) NOT NULL, PRIMARY KEY(import_id,source_table,source_id), FOREIGN KEY(import_id) REFERENCES legacy_imports(id)) ENGINE=InnoDB;
CREATE TABLE legacy_links (import_id BIGINT UNSIGNED NOT NULL, source_table VARCHAR(64) NOT NULL, source_id VARCHAR(80) NOT NULL, target_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY(import_id,source_table,source_id), FOREIGN KEY(import_id) REFERENCES legacy_imports(id)) ENGINE=InnoDB;
INSERT INTO schema_migrations(version) VALUES('001');
