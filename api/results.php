<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/middleware/verify_token.php';
require_once dirname(__DIR__) . '/includes/internship_marks.php';

$user = requireApiUser();
if (!internshipMarksSchemaReady()) {
    apiJson(['success' => false, 'message' => 'Import the internship marks SQL files in database/ before using marks.'], 503);
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    apiJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$studentId = filter_var($_GET['student_id'] ?? null, FILTER_VALIDATE_INT);
if (!$studentId || $studentId <= 0) {
    apiJson(['success' => false, 'message' => 'A valid student_id is required.'], 422);
}

$student = dbFetchOne(
    "SELECT student_id, user_id, full_name, student_number,
            registration_number, course, faculty_id, results_published,
            COALESCE(
                NULLIF(course, ''),
                (SELECT i.title FROM internships i
                 WHERE i.student_id = students.student_id AND i.is_deleted = 0
                 ORDER BY i.internship_id DESC LIMIT 1),
                'Internship'
            ) AS result_code
     FROM students WHERE student_id = ?",
    [(int)$studentId]
);
if (!$student) {
    apiJson(['success' => false, 'message' => 'Student not found.'], 404);
}

if (($user['role'] ?? '') === 'student') {
    if ((int)$student['user_id'] !== (int)$user['sub']) {
        apiJson(['success' => false, 'message' => 'You may only view your own results.'], 403);
    }
    if ((int)$student['results_published'] !== 1) {
        apiJson(['success' => false, 'message' => 'Results have not been published.'], 403);
    }
} elseif (!empty($user['is_admin'])) {
    if (($user['admin_scope'] ?? null) === 'faculty'
        && (int)$student['faculty_id'] !== (int)($user['faculty_id'] ?? 0)) {
        apiJson(['success' => false, 'message' => 'Student is outside your faculty scope.'], 403);
    }
} else {
    apiJson(['success' => false, 'message' => 'Administrator or student access required.'], 403);
}

$marks = dbFetchOne(
    'SELECT coursework_mark, presentation_mark, final_mark
     FROM internship_mark_results WHERE student_id = ?',
    [(int)$studentId]
);

apiJson([
    'success' => true,
    'published' => (int)$student['results_published'] === 1,
    'student' => [
        'student_id' => (int)$student['student_id'],
        'name' => $student['full_name'],
        'registration_number' => $student['registration_number'] ?: $student['student_number'],
        'code' => $student['result_code'],
    ],
    'marks' => [
        'coursework' => $marks['coursework_mark'] ?? null,
        'presentation' => $marks['presentation_mark'] ?? null,
        'final' => $marks['final_mark'] ?? null,
    ],
]);
