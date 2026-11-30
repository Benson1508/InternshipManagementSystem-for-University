ALTER TABLE evaluations
    ADD COLUMN assessment_scores LONGTEXT NULL AFTER score_professionalism,
    ADD COLUMN supervisor_signature VARCHAR(255) NULL AFTER supervisor_title;
