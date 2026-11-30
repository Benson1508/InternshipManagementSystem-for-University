<?php
// admin/users/ajax_toggle_status.php - Update a user account's status.

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

header('Content-Type: application/json; charset=utf-8');

function respondWithJson($statusCode, $payload) {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respondWithJson(405, ['success' => false, 'message' => 'POST is required.']);
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    respondWithJson(403, ['success' => false, 'message' => 'Security validation failed. Please refresh and try again.']);
}

$userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
$status = $_POST['status'] ?? '';

if (!$userId || !in_array($status, ['active', 'disabled'], true)) {
    respondWithJson(422, ['success' => false, 'message' => 'Invalid user or status.']);
}

$user = dbFetchOne(
    'SELECT user_id, role, admin_scope, faculty_id FROM users WHERE user_id = ? AND is_deleted = 0',
    [$userId]
);

if (!$user) {
    respondWithJson(404, ['success' => false, 'message' => 'User not found.']);
}

$actorId = (int)$_SESSION['user_id'];
if ($status === 'disabled' && $userId === $actorId) {
    respondWithJson(422, ['success' => false, 'message' => 'You cannot disable your own account.']);
}

if ($status === 'disabled' && $user['role'] === 'admin' && $user['admin_scope'] === 'main') {
    $remainingMainAdmins = (int)dbFetchValue(
        "SELECT COUNT(*) FROM users
         WHERE role = 'admin' AND admin_scope = 'main'
           AND is_deleted = 0 AND status = 'active' AND user_id != ?",
        [$userId]
    );
    if ($remainingMainAdmins < 1) {
        respondWithJson(422, ['success' => false, 'message' => 'Cannot disable the last active main administrator.']);
    }
}

$facultyScope = getFacultyScope();
if ($facultyScope !== null) {
    $inScope = ($user['role'] === 'admin'
            && $user['admin_scope'] === 'faculty'
            && (int)$user['faculty_id'] === (int)$facultyScope)
        || ($user['role'] === 'student'
            && dbFetchOne(
                'SELECT student_id FROM students WHERE user_id = ? AND faculty_id = ?',
                [$userId, $facultyScope]
            ));

    if (!$inScope) {
        respondWithJson(403, ['success' => false, 'message' => 'User is outside your faculty scope.']);
    }
}

try {
    dbBeginTransaction();
    dbUpdate('users', ['status' => $status], 'user_id = ?', [$userId]);
    logAction($actorId, 'changed_user_status', 'user', $userId, 'Set user status to ' . $status);
    dbCommit();
    respondWithJson(200, ['success' => true, 'message' => 'User status updated.']);
} catch (Throwable $e) {
    dbRollback();
    error_log('Error toggling user status: ' . $e->getMessage());
    respondWithJson(500, ['success' => false, 'message' => 'An error occurred while updating the user status.']);
}
