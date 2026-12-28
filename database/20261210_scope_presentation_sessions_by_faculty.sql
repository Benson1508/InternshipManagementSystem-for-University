ALTER TABLE presentation_sessions
    ADD COLUMN faculty_id BIGINT UNSIGNED NULL AFTER student_id;

UPDATE presentation_sessions ps
JOIN students s ON s.student_id = ps.student_id
SET ps.faculty_id = s.faculty_id;

ALTER TABLE presentation_sessions
    DROP INDEX uq_presentation_sessions_single_active,
    DROP COLUMN active_slot,
    ADD COLUMN active_faculty_slot BIGINT UNSIGNED GENERATED ALWAYS AS (
        CASE WHEN status = 'active' THEN faculty_id ELSE NULL END
    ) STORED,
    ADD UNIQUE KEY uq_presentation_sessions_active_faculty (active_faculty_slot);
