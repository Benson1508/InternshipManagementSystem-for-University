<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') apiJson(['success' => false, 'message' => 'Student access required.'], 403);
$student = dbFetchOne('SELECT student_id, faculty_id FROM students WHERE user_id = ?', [(int)$user['sub']]);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$studentId = (int)$student['student_id'];
$internships = dbFetchAll(
    "SELECT i.internship_id, i.title, i.start_date, i.end_date, e.company_name
     FROM internships i JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.student_id = ? AND i.status IN ('in_progress','active','approved') AND i.is_deleted = 0
     ORDER BY i.start_date",
    [$studentId]
);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = apiRequestBody();
    $internshipId = (int)($body['internship_id'] ?? 0);
    $weekNumber = (int)($body['week_number'] ?? 0);
    $recordDate = trim((string)($body['record_date'] ?? date('Y-m-d')));
    $payload = $body['payload'] ?? null;
    if ($internshipId <= 0 || $weekNumber < 1 || $weekNumber > 60 || !validateDate($recordDate) || !is_array($payload)) {
        apiJson(['success' => false, 'message' => 'Provide an internship, valid week, date, and logbook answers.'], 422);
    }
    if (!dbFetchOne("SELECT internship_id FROM internships WHERE internship_id = ? AND student_id = ? AND status IN ('in_progress','active','approved') AND is_deleted = 0", [$internshipId, $studentId])) {
        apiJson(['success' => false, 'message' => 'Select one of your active internships.'], 422);
    }
    $existing = dbFetchOne(
        'SELECT draft_id FROM student_logbook_drafts WHERE student_id = ? AND internship_id = ? AND week_number = ?',
        [$studentId, $internshipId, $weekNumber]
    );
    $values = [
        'student_id' => $studentId,
        'internship_id' => $internshipId,
        'week_number' => $weekNumber,
        'record_date' => $recordDate,
        'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'updated_at' => date('Y-m-d H:i:s'),
    ];
    if ($existing) {
        dbUpdate('student_logbook_drafts', $values, 'draft_id = ?', [(int)$existing['draft_id']]);
    } else {
        dbInsert('student_logbook_drafts', $values);
    }
    apiJson(['success' => true, 'message' => 'Logbook draft saved.']);
}

$drafts = dbFetchAll(
    'SELECT draft_id, internship_id, week_number, record_date, payload, updated_at
     FROM student_logbook_drafts WHERE student_id = ? ORDER BY week_number DESC, updated_at DESC',
    [$studentId]
);
foreach ($drafts as &$draft) {
    $decoded = json_decode((string)$draft['payload'], true);
    $draft['payload'] = is_array($decoded) ? $decoded : [];
}
unset($draft);
apiJson(['success' => true, 'internships' => $internships, 'drafts' => $drafts]);
