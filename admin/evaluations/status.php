<?php
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/internship_marks.php';

header('Content-Type: application/json; charset=utf-8');
if (!internshipMarksSchemaReady()) {
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'message' => 'Import the internship marks SQL files in database/ before using marks.',
    ]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$facultyScope = getFacultyScope();
$requestedStudentId = $_GET['student_id'] ?? null;
if ($requestedStudentId !== null && $requestedStudentId !== '') {
    $studentId = filter_var($requestedStudentId, FILTER_VALIDATE_INT);
    if (!$studentId || $studentId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'A valid student_id is required.']);
        exit;
    }

    if ($facultyScope !== null) {
        $inFaculty = dbFetchValue(
            'SELECT COUNT(*) FROM students WHERE student_id = ? AND faculty_id = ?',
            [(int)$studentId, (int)$facultyScope]
        );
        if (!(int)$inFaculty) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Student is outside your faculty scope.']);
            exit;
        }
    }

    $sessionScopeSql = $facultyScope === null ? '' : ' AND ps.faculty_id = ?';
    $sessionParams = $facultyScope === null
        ? [(int)$studentId]
        : [(int)$studentId, (int)$facultyScope];
    $session = dbFetchOne(
        "SELECT ps.student_id,
                (SELECT COUNT(*) FROM internship_mark_evaluations ev
                 WHERE ev.student_id = ps.student_id
                   AND ev.stage = 'presentation'
                   AND ev.evaluator_role = 'panel_lecturer'
                   AND ev.locked = 1) AS submitted
         FROM presentation_sessions ps
         WHERE ps.student_id = ? AND ps.status = 'active'{$sessionScopeSql}
         ORDER BY ps.id DESC LIMIT 1",
        $sessionParams
    );

    echo json_encode([
        'success' => true,
        'active' => (bool)$session,
        'student_id' => (int)$studentId,
        'submitted' => $session ? (int)$session['submitted'] : 0,
        'total' => 3,
    ]);
    exit;
}

$sessionScopeSql = $facultyScope === null ? '' : ' AND ps.faculty_id = ?';
$sessionParams = $facultyScope === null ? [] : [(int)$facultyScope];
$sessions = dbFetchAll(
    "SELECT ps.student_id, s.full_name,
            (SELECT COUNT(*) FROM internship_mark_evaluations ev
             WHERE ev.student_id = ps.student_id
               AND ev.stage = 'presentation'
               AND ev.evaluator_role = 'panel_lecturer'
               AND ev.locked = 1) AS submitted
     FROM presentation_sessions ps
     JOIN students s ON s.student_id = ps.student_id
     WHERE ps.status = 'active'{$sessionScopeSql}
     ORDER BY s.full_name",
    $sessionParams
);

foreach ($sessions as &$session) {
    $session['student_id'] = (int)$session['student_id'];
    $session['submitted'] = (int)$session['submitted'];
    $session['total'] = 3;
}
unset($session);

echo json_encode(['success' => true, 'sessions' => $sessions]);
