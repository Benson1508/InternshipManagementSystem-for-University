ALTER TABLE supervision_periods
    ADD COLUMN expired_notified_at DATETIME NULL DEFAULT NULL;
