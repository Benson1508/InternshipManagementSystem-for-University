<?php

if (!function_exists('internshipPeriodScheduleTableExists')) {
    function internshipPeriodScheduleTableExists() {
        static $exists = null;
        if ($exists === null) {
            $exists = (bool)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name = 'internship_period_schedules'"
            );
        }
        return $exists;
    }
}

if (!function_exists('internshipPeriodStartColumnsExist')) {
    function internshipPeriodStartColumnsExist() {
        static $exists = null;
        if ($exists === null) {
            $exists = (int)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE()
                   AND table_name = 'internship_period_schedules'
                   AND column_name IN ('started_at', 'started_by')"
            ) === 2;
        }
        return $exists;
    }
}

if (!function_exists('getCurrentInternshipPeriod')) {
    function getCurrentInternshipPeriod() {
        if (!internshipPeriodScheduleTableExists()) {
            return null;
        }

        $startFields = internshipPeriodStartColumnsExist()
            ? 'started_at, started_by'
            : 'NULL AS started_at, NULL AS started_by';
        return dbFetchOne(
            "SELECT schedule_id, start_date, end_date, created_at, {$startFields}
             FROM internship_period_schedules
             WHERE is_current = 1
             ORDER BY schedule_id DESC
             LIMIT 1"
        ) ?: null;
    }
}
