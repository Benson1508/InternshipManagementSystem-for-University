ALTER TABLE internship_placements
    ADD COLUMN resubmission_allowed TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
