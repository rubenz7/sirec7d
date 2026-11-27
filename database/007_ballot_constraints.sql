USE concilioid7;
ALTER TABLE ballots ADD CONSTRAINT uq_ballot_voter UNIQUE(round_id,voter_id);
ALTER TABLE ballots ADD CONSTRAINT fk_ballot_snapshot_voter FOREIGN KEY(round_id,voter_id) REFERENCES round_voters(round_id,account_id);
INSERT INTO schema_migrations(version) VALUES('007');
