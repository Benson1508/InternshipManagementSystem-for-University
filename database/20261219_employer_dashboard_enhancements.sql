ALTER TABLE employers
    ADD COLUMN IF NOT EXISTS company_description TEXT NULL AFTER address,
    ADD COLUMN IF NOT EXISTS profile_verification_status
        ENUM('unverified', 'pending', 'verified', 'rejected') NOT NULL DEFAULT 'unverified'
        AFTER company_description,
    ADD COLUMN IF NOT EXISTS profile_reviewed_by INT(11) NULL AFTER profile_verification_status,
    ADD COLUMN IF NOT EXISTS profile_reviewed_at DATETIME NULL AFTER profile_reviewed_by,
    ADD COLUMN IF NOT EXISTS profile_review_reason TEXT NULL AFTER profile_reviewed_at,
    ADD INDEX IF NOT EXISTS idx_employers_profile_verification (profile_verification_status);

ALTER TABLE evaluations
    ADD COLUMN IF NOT EXISTS rejection_reason TEXT NULL AFTER approved_at;
