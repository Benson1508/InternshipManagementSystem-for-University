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

if (($user['role'] ?? '') === 'student') {
    $ownsStudent = dbFetchValue(
        'SELECT COUNT(*) FROM students WHERE student_id = ? AND user_id = ?',
        [(int)$studentId, (int)$user['sub']]
    );
    if (!(int)$ownsStudent) {
        apiJson(['success' => false, 'message' => 'You may only view your own presentation status.'], 403);
    }
} elseif (!empty($user['is_admin'])) {
    if (($user['admin_scope'] ?? null) === 'faculty') {
        $inFaculty = dbFetchValue(
            'SELECT COUNT(*) FROM students WHERE student_id = ? AND faculty_id = ?',
            [(int)$studentId, (int)($user['faculty_id'] ?? 0)]
        );
        if (!(int)$inFaculty) {
            apiJson(['success' => false, 'message' => 'Student is outside your faculty scope.'], 403);
        }
    }
} elseif (($user['role'] ?? '') !== 'supervisor') {
    apiJson(['success' => false, 'message' => 'Student, lecturer, or administrator access required.'], 403);
} else {
    $lecturer = dbFetchValue(
        "SELECT COUNT(*) FROM university_supervisors
         WHERE user_id = ? AND status = 'active'",
        [(int)$user['sub']]
    );
    if (!(int)$lecturer) {
        apiJson(['success' => false, 'message' => 'An active lecturer profile is required.'], 403);
    }
}

$session = dbFetchOne(
    "SELECT ps.id, ps.student_id, ps.status,
            (SELECT COUNT(*) FROM internship_mark_evaluations ev
             WHERE ev.student_id = ps.student_id
               AND ev.stage = 'presentation'
               AND ev.evaluator_role = 'panel_lecturer'
               AND ev.locked = 1) AS submitted
     FROM presentation_sessions ps
     WHERE ps.student_id = ? AND ps.status = 'active'
     ORDER BY ps.id DESC LIMIT 1",
    [(int)$studentId]
);

apiJson([
    'success' => true,
    'student_id' => (int)$studentId,
    'active' => (bool)$session,
    'submitted' => $session ? (int)$session['submitted'] : 0,
    'total' => 3,
]);
