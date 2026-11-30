ALTER TABLE internship_period_schedules
    ADD COLUMN started_at DATETIME NULL DEFAULT NULL AFTER is_current,
    ADD COLUMN started_by INT NULL DEFAULT NULL AFTER started_at;
