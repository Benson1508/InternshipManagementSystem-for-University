ALTER TABLE internship_period_schedules
    ADD COLUMN started_notifications_sent_at DATETIME NULL DEFAULT NULL AFTER reminder_sent_at;
