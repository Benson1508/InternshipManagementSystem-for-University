ALTER TABLE employers
    ADD COLUMN latitude DECIMAL(10,7) NULL AFTER address,
    ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude,
    ADD COLUMN allowed_radius_m SMALLINT UNSIGNED NOT NULL DEFAULT 200 AFTER longitude;

ALTER TABLE internship_period_schedules
    ADD COLUMN check_in_start TIME NOT NULL DEFAULT '07:00:00',
    ADD COLUMN check_in_end TIME NOT NULL DEFAULT '10:00:00',
    ADD COLUMN check_out_start TIME NOT NULL DEFAULT '16:00:00',
    ADD COLUMN check_out_end TIME NOT NULL DEFAULT '19:00:00',
    ADD COLUMN minimum_attendance_percentage DECIMAL(5,2) NOT NULL DEFAULT 75.00;

CREATE TABLE IF NOT EXISTS attendance_public_holidays (
    holiday_date DATE NOT NULL,
    holiday_name VARCHAR(120) NOT NULL,
    created_by INT(11) NOT NULL,
    updated_by INT(11) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (holiday_date),
    KEY idx_attendance_holidays_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS internship_attendance (
    attendance_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id INT(11) NOT NULL,
    internship_id INT(11) NOT NULL,
    employer_id INT(11) NOT NULL,
    attendance_date DATE NOT NULL,
    check_in_at DATETIME NULL,
    check_in_latitude DECIMAL(10,7) NULL,
    check_in_longitude DECIMAL(10,7) NULL,
    check_in_accuracy_m DECIMAL(8,2) NULL,
    check_in_distance_m DECIMAL(10,2) NULL,
    check_out_at DATETIME NULL,
    check_out_latitude DECIMAL(10,7) NULL,
    check_out_longitude DECIMAL(10,7) NULL,
    check_out_accuracy_m DECIMAL(8,2) NULL,
    check_out_distance_m DECIMAL(10,2) NULL,
    allowed_radius_m SMALLINT UNSIGNED NULL,
    status ENUM('needs_review', 'full_day', 'half_day', 'absent', 'excused') NOT NULL DEFAULT 'absent',
    review_note TEXT NULL,
    reviewed_by INT(11) NULL,
    reviewed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (attendance_id),
    UNIQUE KEY uq_internship_attendance_student_day (student_id, attendance_date),
    KEY idx_internship_attendance_internship_date (internship_id, attendance_date),
    KEY idx_internship_attendance_employer_date (employer_id, attendance_date),
    KEY idx_internship_attendance_status_date (status, attendance_date),
    CONSTRAINT fk_internship_attendance_student
        FOREIGN KEY (student_id) REFERENCES students (student_id),
    CONSTRAINT fk_internship_attendance_internship
        FOREIGN KEY (internship_id) REFERENCES internships (internship_id),
    CONSTRAINT fk_internship_attendance_employer
        FOREIGN KEY (employer_id) REFERENCES employers (employer_id),
    CONSTRAINT fk_internship_attendance_reviewer
        FOREIGN KEY (reviewed_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
