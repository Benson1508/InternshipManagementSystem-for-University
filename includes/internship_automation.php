<?php
// Complete active internships whose end date has arrived.
function completeDueInternships() {
    $statement = dbExecute(
        "UPDATE internships
         SET status = 'completed'
         WHERE is_deleted = 0
           AND status IN ('pending', 'in_progress')
           AND end_date IS NOT NULL
           AND end_date <> '0000-00-00'
           AND end_date <= CURDATE()"
    );

    return $statement->rowCount();
}