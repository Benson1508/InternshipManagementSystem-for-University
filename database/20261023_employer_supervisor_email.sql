ALTER TABLE employers
    ADD COLUMN IF NOT EXISTS industrial_supervisor_email VARCHAR(150) NULL AFTER contact_email;
