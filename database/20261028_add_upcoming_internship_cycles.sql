CREATE TABLE upcoming_internship_cycles (
    cycle_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    academic_year VARCHAR(20) NOT NULL,
    target_year_of_study TINYINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    requirements TEXT NULL,
    additional_information TEXT NULL,
    email_sent_count INT UNSIGNED NOT NULL DEFAULT 0,
    email_failed_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (cycle_id),
    UNIQUE KEY uq_upcoming_cycle_year_study (academic_year, target_year_of_study),
    KEY idx_upcoming_cycle_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE internships
    ADD COLUMN upcoming_cycle_id INT UNSIGNED NULL AFTER academic_year,
    ADD COLUMN year_of_study TINYINT UNSIGNED NULL AFTER upcoming_cycle_id,
    ADD KEY idx_internships_upcoming_cycle (upcoming_cycle_id);
