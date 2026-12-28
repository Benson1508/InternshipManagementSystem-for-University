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
$searchTerm = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
$studentId = null;
if (isset($_GET['student_id']) && $_GET['student_id'] !== '') {
    $studentId = filter_var($_GET['student_id'], FILTER_VALIDATE_INT);
    if (!$studentId || $studentId <= 0) {
        http_response_code(422);
        exit('A valid student_id is required.');
    }
}

$conditions = [
    "ev.stage = 'presentation'",
    "ev.evaluator_role = 'panel_lecturer'",
];
$params = [];
if ($facultyScope !== null) {
    $conditions[] = 's.faculty_id = ?';
    $params[] = (int)$facultyScope;
}
if ($searchTerm !== '') {
    $conditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ?)';
    $searchPattern = '%' . $searchTerm . '%';
    array_push($params, $searchPattern, $searchPattern, $searchPattern);
}
if ($studentId !== null) {
    $conditions[] = 's.student_id = ?';
    $params[] = (int)$studentId;
}

$rows = dbFetchAll(
    "SELECT s.student_id, s.full_name, s.registration_number, s.student_number,
            f.faculty_name, i.academic_year, ev.score, stage_average.average_mark
     FROM internship_mark_evaluations ev
     JOIN students s ON s.student_id = ev.student_id
     LEFT JOIN faculties f ON f.faculty_id = s.faculty_id
     LEFT JOIN internships i ON i.internship_id = (
         SELECT i2.internship_id
         FROM internships i2
         WHERE i2.student_id = s.student_id AND i2.is_deleted = 0
         ORDER BY i2.internship_id DESC LIMIT 1
     )
     LEFT JOIN (
         SELECT student_id, ROUND(AVG(score), 0) AS average_mark
         FROM internship_mark_evaluations
         WHERE stage = 'presentation'
           AND evaluator_role = 'panel_lecturer'
           AND locked = 1
         GROUP BY student_id
         HAVING COUNT(*) = 3
     ) stage_average ON stage_average.student_id = s.student_id
     WHERE " . implode(' AND ', $conditions) . "
     ORDER BY s.full_name, ev.submitted_at, ev.id",
    $params
);

$scoreSheets = [];
foreach ($rows as $row) {
    $key = (int)$row['student_id'];
    if (!isset($scoreSheets[$key])) {
        $scoreSheets[$key] = [
            'full_name' => $row['full_name'],
            'registration_number' => $row['registration_number'] ?: $row['student_number'],
            'faculty_name' => $row['faculty_name'] ?: '',
            'academic_year' => $row['academic_year'] ?: '',
            'scores' => [],
            'average_mark' => $row['average_mark'],
        ];
    }
    $scoreSheets[$key]['scores'][] = number_format((float)$row['score'], 2, '.', '');
}

$safeText = static function ($value) {
    $text = (string)$value;
    return preg_match('/^[\s]*[=+\-@]/', $text) ? "'" . $text : $text;
};

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="presentation-marks-' . date('Y-m-d') . '.csv"');
echo "\xEF\xBB\xBF";
$output = fopen('php://output', 'w');
fputcsv($output, [
    'Student',
    'Registration number',
    'Faculty',
    'Academic year',
    'Lecturer 1 total (/60)',
    'Lecturer 2 total (/60)',
    'Lecturer 3 total (/60)',
    'Average (/60)',
]);

foreach ($scoreSheets as $sheet) {
    $scores = [];
    for ($index = 0; $index < 3; $index++) {
        $scores[] = $sheet['scores'][$index] ?? '';
    }
    fputcsv($output, array_merge(
        [
            $safeText($sheet['full_name']),
            $safeText($sheet['registration_number']),
            $safeText($sheet['faculty_name']),
            $safeText($sheet['academic_year']),
        ],
        $scores,
        [$sheet['average_mark'] === null ? '' : number_format((float)$sheet['average_mark'], 0)]
    ));
}
fclose($output);
