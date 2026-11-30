<?php
// Shared checks for the optional annual internship cycle schema.

if (!function_exists('isInternshipCycleSchemaReady')) {
    function isInternshipCycleSchemaReady() {
        $cycleTableExists = (int)dbFetchValue(
            "SELECT COUNT(*)
             FROM information_schema.tables
             WHERE table_schema = DATABASE()
               AND table_name = 'upcoming_internship_cycles'"
        ) > 0;

        if (!$cycleTableExists) {
            return false;
        }

        $cycleColumnsExist = (int)dbFetchValue(
            "SELECT COUNT(*)
             FROM information_schema.columns
             WHERE table_schema = DATABASE()
               AND table_name = 'internships'
               AND column_name IN ('upcoming_cycle_id', 'year_of_study')"
        ) === 2;

        return $cycleColumnsExist;
    }
}
