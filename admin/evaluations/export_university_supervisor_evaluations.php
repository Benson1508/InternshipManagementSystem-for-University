<?php
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/university_evaluations.php';
require_once dirname(__DIR__, 2) . '/includes/evaluation_form_templates.php';

if (!universityEvaluationTableExists()) {
    setFlash('warning', 'University supervisor evaluations are not enabled yet. Import database/20261029_university_supervisor_evaluations.sql, then reload this page.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}

$facultyScope = getFacultyScope();
$isMainAdmin = isMainAdmin();
$where = $isMainAdmin
    ? "WHERE ue.status = 'approved'"
    : "WHERE ue.faculty_id = ? AND ue.status <> 'draft'";
$params = $isMainAdmin ? [] : [(int)$facultyScope];

$evaluations = dbFetchAll(
    "SELECT ue.*, s.full_name AS student_name, s.student_number,
            s.registration_number, s.phone AS student_phone, s.course,
            f.faculty_name, i.title AS internship_title, i.location,
            e.company_name, us.full_name AS supervisor_name,
            us.title AS supervisor_title, us.phone AS supervisor_phone,
            us.email AS supervisor_email, reviewer.email AS reviewer_email
     FROM university_supervisor_evaluations ue
     JOIN students s ON s.student_id = ue.student_id
     JOIN faculties f ON f.faculty_id = ue.faculty_id
     JOIN internships i ON i.internship_id = ue.internship_id
     JOIN employers e ON e.employer_id = i.employer_id
     JOIN university_supervisors us ON us.supervisor_id = ue.supervisor_id
     LEFT JOIN users reviewer ON reviewer.user_id = ue.reviewed_by
     $where
     ORDER BY ue.submitted_at DESC",
    $params
);

function universityEvaluationCsvCell($value) {
    $value = (string)($value ?? '');
    if (preg_match('/^[\x00-\x20]*[=+\-@]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

logAction(
    (int)$_SESSION['user_id'],
    'exported_university_supervisor_evaluations',
    'university_supervisor_evaluations',
    count($evaluations),
    'Downloaded ' . count($evaluations) . ' university supervisor evaluations as CSV'
);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="university_supervisor_evaluations_' . date('Ymd_His') . '.csv"');
header('X-Content-Type-Options: nosniff');

$output = fopen('php://output', 'w');
if ($output === false) {
    throw new RuntimeException('Unable to open the CSV output stream.');
}
fwrite($output, "\xEF\xBB\xBF");

$headers = [
    'Evaluation ID', 'Status', 'Student Name', 'Student Number',
    'Registration Number', 'Student Phone', 'Course', 'Faculty',
    'Internship', 'Employer', 'Location', 'Supervision Round', 'University Supervisor',
    'Supervisor Phone', 'Supervisor Email'
];
foreach (universityEvaluationCriteria() as $criterion) {
    $headers[] = $criterion['label'] . ' Score';
    $headers[] = $criterion['label'] . ' Remarks';
}
array_push(
    $headers,
    'Total Score (out of 40)',
    'Score Sheet Threshold Status',
    'General Remarks',
    'Submitted At',
    'Reviewed By',
    'Reviewed At',
    'Faculty Feedback',
    'Form Template ID',
    'Section Scores (JSON)'
);
fputcsv($output, array_map('universityEvaluationCsvCell', $headers));

foreach ($evaluations as $evaluation) {
    $formRevision = evaluationFormGetById(
        'university_supervisor',
        $evaluation['form_template_id'] ?? null
    );
    $responses = !empty($evaluation['form_responses_json'])
        ? json_decode((string)$evaluation['form_responses_json'], true, 512, JSON_THROW_ON_ERROR)
        : [];
    if (!is_array($responses)) {
        throw new RuntimeException('A saved evaluation response is invalid.');
    }
    $sectionScores = [];
    foreach (universityEvaluationCriteria($formRevision['template']) as $criterion) {
        $id = $criterion['id'];
        $response = $responses[$id] ?? [];
        $legacy = null;
        foreach (universityEvaluationCriteria() as $legacyCriterion) {
            if ($legacyCriterion['key'] === $id) {
                $legacy = $legacyCriterion;
                break;
            }
        }
        $sectionScores[] = [
            'section' => $criterion['label'],
            'maximum' => $criterion['max_marks'] ?? $criterion['maximum'] ?? null,
            'score' => is_array($response) && array_key_exists('score', $response)
                ? $response['score']
                : ($legacy ? ($evaluation[$legacy['score_column']] ?? null) : null),
            'remarks' => is_array($response) && array_key_exists('remark', $response)
                ? $response['remark']
                : ($legacy ? ($evaluation[$legacy['remark_column']] ?? null) : null),
        ];
    }
    $row = [
        (int)$evaluation['evaluation_id'],
        universityEvaluationCsvCell($evaluation['status']),
        universityEvaluationCsvCell($evaluation['student_name']),
        universityEvaluationCsvCell($evaluation['student_number']),
        universityEvaluationCsvCell($evaluation['registration_number']),
        universityEvaluationCsvCell($evaluation['student_phone']),
        universityEvaluationCsvCell($evaluation['course']),
        universityEvaluationCsvCell($evaluation['faculty_name']),
        universityEvaluationCsvCell($evaluation['internship_title']),
        universityEvaluationCsvCell($evaluation['company_name']),
        universityEvaluationCsvCell($evaluation['location']),
        (int)$evaluation['supervision_number'] === 1 ? 'First' : 'Second',
        universityEvaluationCsvCell(trim(($evaluation['supervisor_title'] ?? '') . ' ' . $evaluation['supervisor_name'])),
        universityEvaluationCsvCell($evaluation['supervisor_phone']),
        universityEvaluationCsvCell($evaluation['supervisor_email'])
    ];
    foreach (universityEvaluationCriteria() as $criterion) {
        $row[] = (int)$evaluation[$criterion['score_column']];
        $row[] = universityEvaluationCsvCell($evaluation[$criterion['remark_column']]);
    }
    array_push(
        $row,
        universityEvaluationTotal($evaluation),
        universityEvaluationScoreOutcome($evaluation),
        universityEvaluationCsvCell($evaluation['general_remarks']),
        universityEvaluationCsvCell($evaluation['submitted_at']),
        universityEvaluationCsvCell($evaluation['reviewer_email']),
        universityEvaluationCsvCell($evaluation['reviewed_at']),
        universityEvaluationCsvCell($evaluation['review_reason']),
        (int)($evaluation['form_template_id'] ?? 0),
        universityEvaluationCsvCell(json_encode($sectionScores, JSON_THROW_ON_ERROR))
    );
    fputcsv($output, $row);
}

fclose($output);
exit;
