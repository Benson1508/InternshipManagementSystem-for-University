ALTER TABLE presentation_sessions
    DROP INDEX uq_presentation_sessions_active_faculty,
    DROP COLUMN active_faculty_slot,
    ADD COLUMN active_student_slot BIGINT UNSIGNED GENERATED ALWAYS AS (
        CASE WHEN status = 'active' THEN student_id ELSE NULL END
    ) STORED,
    ADD UNIQUE KEY uq_presentation_sessions_active_student (active_student_slot);
