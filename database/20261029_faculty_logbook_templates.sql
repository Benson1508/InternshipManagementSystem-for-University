CREATE TABLE IF NOT EXISTS faculty_logbook_templates (
    faculty_id BIGINT UNSIGNED NOT NULL,
    template_json LONGTEXT NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (faculty_id),
    KEY idx_faculty_logbook_templates_updated_by (updated_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
