ALTER TABLE university_supervisor_evaluations
    ADD COLUMN supervision_number TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER supervisor_id,
    DROP INDEX uq_university_supervisor_evaluations_assignment,
    ADD UNIQUE KEY uq_university_supervisor_evaluations_assignment_round (internship_id, supervisor_id, supervision_number);
