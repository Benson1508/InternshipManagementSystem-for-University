ALTER TABLE evaluations
    ADD COLUMN assessment_responses_json LONGTEXT NULL AFTER assessment_scores,
    ADD COLUMN assessment_total_score DECIMAL(6,2) NULL AFTER assessment_responses_json;

ALTER TABLE university_supervisor_evaluations
    ADD COLUMN form_responses_json LONGTEXT NULL AFTER form_template_id,
    ADD COLUMN form_total_score DECIMAL(6,2) NULL AFTER form_responses_json;

ALTER TABLE internship_mark_evaluations
    ADD COLUMN criteria_scores_json LONGTEXT NULL AFTER form_template_id;
