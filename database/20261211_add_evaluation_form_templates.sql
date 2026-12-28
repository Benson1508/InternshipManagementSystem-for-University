CREATE TABLE IF NOT EXISTS evaluation_form_templates (
    form_template_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    form_type ENUM('employer', 'university_supervisor', 'presentation') NOT NULL,
    scope_faculty_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    version INT UNSIGNED NOT NULL,
    template_json LONGTEXT NOT NULL,
    published_by BIGINT UNSIGNED NOT NULL,
    published_at DATETIME NOT NULL,
    PRIMARY KEY (form_template_id),
    UNIQUE KEY uq_evaluation_form_template_scope_version (form_type, scope_faculty_id, version),
    KEY idx_evaluation_form_template_published (form_type, scope_faculty_id, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE evaluations
    ADD COLUMN form_template_id BIGINT UNSIGNED NULL AFTER assessment_scores;

ALTER TABLE university_supervisor_evaluations
    ADD COLUMN form_template_id BIGINT UNSIGNED NULL AFTER supervision_number;

ALTER TABLE internship_mark_evaluations
    ADD COLUMN form_template_id BIGINT UNSIGNED NULL AFTER max_score;
