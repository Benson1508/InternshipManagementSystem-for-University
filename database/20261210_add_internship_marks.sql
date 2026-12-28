-- The existing `evaluations` table stores legacy employer assessments.
-- Keep it intact and store the three-score marks workflow separately.
ALTER TABLE students
    ADD COLUMN results_published TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS internship_mark_evaluations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    evaluator_id BIGINT UNSIGNED NOT NULL,
    stage ENUM('coursework', 'presentation') NOT NULL,
    evaluator_role ENUM('uni_supervisor', 'employer', 'panel_lecturer') NOT NULL,
    score DECIMAL(5,2) NOT NULL,
    max_score INT NOT NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    locked TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_internship_mark_student_evaluator_stage (student_id, evaluator_id, stage),
    KEY idx_internship_mark_stage_student (stage, student_id),
    KEY idx_internship_mark_evaluator (evaluator_id, submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS presentation_sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    status ENUM('pending', 'active', 'closed') NOT NULL DEFAULT 'pending',
    active_slot TINYINT GENERATED ALWAYS AS (
        CASE WHEN status = 'active' THEN 1 ELSE NULL END
    ) STORED,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_presentation_sessions_single_active (active_slot),
    KEY idx_presentation_sessions_status_created (status, created_at),
    KEY idx_presentation_sessions_student (student_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE OR REPLACE VIEW internship_mark_results AS
SELECT completed.student_id,
       completed.coursework_mark,
       completed.presentation_mark,
       CASE
           WHEN completed.coursework_mark IS NOT NULL
            AND completed.presentation_mark IS NOT NULL
           THEN completed.coursework_mark + completed.presentation_mark
           ELSE NULL
       END AS final_mark
FROM (
    SELECT stage_marks.student_id,
           MAX(CASE WHEN stage_marks.stage = 'coursework'
                    THEN stage_marks.rounded_average END) AS coursework_mark,
           MAX(CASE WHEN stage_marks.stage = 'presentation'
                    THEN stage_marks.rounded_average END) AS presentation_mark
    FROM (
        SELECT student_id,
               stage,
               ROUND(AVG(score), 0) AS rounded_average
        FROM internship_mark_evaluations
        WHERE locked = 1
        GROUP BY student_id, stage
        HAVING COUNT(*) = 3
    ) AS stage_marks
    GROUP BY stage_marks.student_id
) AS completed;
