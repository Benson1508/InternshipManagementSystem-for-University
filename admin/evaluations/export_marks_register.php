<?php
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/university_evaluations.php';

if (!universityEvaluationTableExists()) {
    setFlash('warning', 'University supervisor evaluations are not enabled yet. Import database/20261029_university_supervisor_evaluations.sql, then reload this page.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}

$facultyScope = getFacultyScope();
$facultyFilter = null;
if (isMainAdmin() && isset($_GET['faculty']) && is_scalar($_GET['faculty'])) {
    $requestedFaculty = filter_var((string)$_GET['faculty'], FILTER_VALIDATE_INT);
    $facultyFilter = $requestedFaculty && $requestedFaculty > 0 ? (int)$requestedFaculty : null;
}
$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$rows = getUniversityEvaluationMarksRegisterRows($facultyScope, $facultyFilter, $search);

function marksRegisterCsvCell($value) {
    $value = (string)($value ?? '');
    if (preg_match('/^[\x00-\x20]*[=+\-@]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

logAction(
    (int)$_SESSION['user_id'],
    'exported_combined_marks_register',
    'university_supervisor_evaluations',
    count($rows),
    'Downloaded live marks register with ' . count($rows) . ' student/internship rows'
);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="student_combined_marks_register_' . date('Ymd_His') . '.csv"');
header('X-Content-Type-Options: nosniff');

$output = fopen('php://output', 'w');
if ($output === false) {
    throw new RuntimeException('Unable to open the CSV output stream.');
}
fwrite($output, "\xEF\xBB\xBF");

$headers = [
    'Full Name',
    'Registration number',
    '1st supervision',
    '2nd supervision',
    'Employer marks',
    'Combined average'
];
fputcsv($output, array_map('marksRegisterCsvCell', $headers));

foreach ($rows as $row) {
    fputcsv($output, [
        marksRegisterCsvCell($row['student_name']),
        marksRegisterCsvCell($row['registration_number'] ?: $row['student_number']),
        $row['first_supervision_score_out_of_40'] !== null ? $row['first_supervision_score_out_of_40'] : '',
        $row['second_supervision_score_out_of_40'] !== null ? $row['second_supervision_score_out_of_40'] : '',
        $row['employer_score_out_of_40'] !== null ? $row['employer_score_out_of_40'] : '',
        $row['combined_average_out_of_40'] !== null ? $row['combined_average_out_of_40'] : ''
    ]);
}

fclose($output);
exit;
