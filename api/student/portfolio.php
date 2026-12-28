<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';

$user = requireApiUser();
if (($user['role'] ?? '') !== 'student') {
    apiJson(['success' => false, 'message' => 'Student access required.'], 403);
}
$student = dbFetchOne(
    'SELECT s.student_id, s.full_name, s.student_number, s.course, s.resume_path,
            s.skills, s.profile_photo, f.faculty_name
     FROM students s JOIN faculties f ON s.faculty_id = f.faculty_id
     WHERE s.user_id = ?',
    [(int)$user['sub']]
);
if (!$student) apiJson(['success' => false, 'message' => 'Student profile not found.'], 404);
$student['course'] = trim((string)($student['course'] ?? ''));
$student['skills'] = trim((string)($student['skills'] ?? ''));
$student['full_name'] = trim((string)($student['full_name'] ?? 'Student'));
$studentId = (int)$student['student_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = apiRequestBody();
    $type = trim((string)($body['entry_type'] ?? 'achievement'));
    $title = trim((string)($body['title'] ?? ''));
    $description = trim((string)($body['description'] ?? ''));
    $occurredOn = trim((string)($body['occurred_on'] ?? ''));
    $allowedTypes = ['achievement', 'project', 'skill', 'certificate', 'reflection'];
    if (!in_array($type, $allowedTypes, true) || mb_strlen($title) < 3 || mb_strlen($description) < 5) {
        apiJson(['success' => false, 'message' => 'Select a type and enter a title and description.'], 422);
    }
    if ($occurredOn !== '' && !validateDate($occurredOn)) {
        apiJson(['success' => false, 'message' => 'Enter a valid date.'], 422);
    }
    $entryId = dbInsert('student_portfolio_entries', [
        'student_id' => $studentId,
        'entry_type' => $type,
        'title' => $title,
        'description' => $description,
        'occurred_on' => $occurredOn ?: null,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    apiJson(['success' => true, 'message' => 'Portfolio entry added.', 'entry_id' => (int)$entryId], 201);
}

$entries = dbFetchAll(
    'SELECT entry_id, entry_type, title, description, evidence_path, occurred_on, created_at
     FROM student_portfolio_entries
     WHERE student_id = ?
     ORDER BY COALESCE(occurred_on, DATE(created_at)) DESC, created_at DESC',
    [$studentId]
);
$internships = dbFetchAll(
    "SELECT i.internship_id, i.title, i.start_date, i.end_date, i.status, e.company_name
     FROM internships i JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.student_id = ? AND i.is_deleted = 0
     ORDER BY i.start_date DESC",
    [$studentId]
);
$completedCount = count(array_filter($internships, static fn($i) => ($i['status'] ?? '') === 'completed'));
apiJson([
    'success' => true,
    'student' => $student,
    'entries' => $entries,
    'internships' => $internships,
    'completed_count' => $completedCount,
]);
