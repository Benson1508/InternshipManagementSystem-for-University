ALTER TABLE internship_period_schedules
    ADD COLUMN reminder_sent_at DATETIME NULL DEFAULT NULL AFTER started_by;

CREATE TABLE communications_announcements (
    announcement_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(180) NOT NULL,
    message MEDIUMTEXT NOT NULL,
    audience ENUM('students', 'supervisors', 'all') NOT NULL,
    faculty_id INT NULL,
    created_by INT NOT NULL,
    recipient_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (announcement_id),
    KEY idx_communications_scope (audience, faculty_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
