ALTER TABLE internship_mark_evaluations
    ADD COLUMN score_organization_format DECIMAL(5,2) NULL,
    ADD COLUMN score_chapter_one DECIMAL(5,2) NULL,
    ADD COLUMN score_chapter_two DECIMAL(5,2) NULL,
    ADD COLUMN score_chapter_three DECIMAL(5,2) NULL,
    ADD COLUMN score_chapter_four DECIMAL(5,2) NULL,
    ADD COLUMN score_references DECIMAL(5,2) NULL,
    ADD COLUMN score_appendices DECIMAL(5,2) NULL,
    ADD COLUMN score_presentation_skills DECIMAL(5,2) NULL;
