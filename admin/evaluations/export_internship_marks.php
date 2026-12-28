<?php
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/internship_marks.php';

if (!internshipMarksSchemaReady()) {
    setFlash('error', 'Internship marks are not initialized. Import the internship marks SQL files in database/ and reload this page.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}

$facultyScope = getFacultyScope();
$facultyFilterSql = $facultyScope === null ? '' : ' WHERE s.faculty_id = ?';
$rows = dbFetchAll(
    "SELECT s.full_name, s.registration_number, s.student_number,
            COALESCE(
                NULLIF(s.course, ''),
                (SELECT i.title FROM internships i
                 WHERE i.student_id = s.student_id AND i.is_deleted = 0
                 ORDER BY i.internship_id DESC LIMIT 1),
                'Internship'
            ) AS result_code,
            marks.coursework_mark, marks.presentation_mark, marks.final_mark,
            s.results_published
     FROM students s
     LEFT JOIN internship_mark_results marks ON marks.student_id = s.student_id
     $facultyFilterSql
     ORDER BY s.full_name",
    $facultyScope === null ? [] : [(int)$facultyScope]
);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="internship-marks.csv"');
$output = fopen('php://output', 'w');
fputcsv($output, ['Student', 'Registration number', 'CODE', 'Cw. M', 'Ex. M', 'FM', 'Results published']);

foreach ($rows as $row) {
    $safeText = static function ($value) {
        $text = (string)$value;
        return preg_match('/^[=+\-@]/', $text) ? "'" . $text : $text;
    };
    fputcsv($output, [
        $safeText($row['full_name']),
        $safeText($row['registration_number'] ?: $row['student_number']),
        $safeText($row['result_code']),
        $row['coursework_mark'] === null ? '' : (int)$row['coursework_mark'],
        $row['presentation_mark'] === null ? '' : (int)$row['presentation_mark'],
        $row['final_mark'] === null ? '' : (int)$row['final_mark'],
        (int)$row['results_published'] === 1 ? 'Published' : 'Hidden',
    ]);
}
fclose($output);
