ALTER TABLE internship_attendance
    ADD COLUMN review_decision ENUM('not_required', 'pending', 'approved', 'rejected')
        NOT NULL DEFAULT 'not_required' AFTER status;

UPDATE internship_attendance
SET review_decision = 'pending'
WHERE status = 'needs_review';

CREATE TABLE IF NOT EXISTS attendance_correction_requests (
    request_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    attendance_id BIGINT UNSIGNED NULL,
    student_id INT(11) NOT NULL,
    internship_id INT(11) NOT NULL,
    employer_id INT(11) NOT NULL,
    attendance_date DATE NOT NULL,
    request_type ENUM('time_correction', 'excused') NOT NULL,
    requested_check_in_time TIME NULL,
    requested_check_out_time TIME NULL,
    request_note TEXT NOT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    review_note TEXT NULL,
    reviewed_by INT(11) NULL,
    reviewed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (request_id),
    KEY idx_attendance_correction_student_date (student_id, attendance_date),
    KEY idx_attendance_correction_status_date (status, attendance_date),
    KEY idx_attendance_correction_internship_date (internship_id, attendance_date),
    CONSTRAINT fk_attendance_correction_attendance
        FOREIGN KEY (attendance_id) REFERENCES internship_attendance (attendance_id)
        ON DELETE SET NULL,
    CONSTRAINT fk_attendance_correction_student
        FOREIGN KEY (student_id) REFERENCES students (student_id),
    CONSTRAINT fk_attendance_correction_internship
        FOREIGN KEY (internship_id) REFERENCES internships (internship_id),
    CONSTRAINT fk_attendance_correction_employer
        FOREIGN KEY (employer_id) REFERENCES employers (employer_id),
    CONSTRAINT fk_attendance_correction_reviewer
        FOREIGN KEY (reviewed_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
