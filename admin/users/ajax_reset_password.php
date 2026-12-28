<?php
// admin/users/ajax_reset_password.php - Reset a user's password for an administrator.

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/password_helper.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

header('Content-Type: application/json; charset=utf-8');

function resetPasswordRespond($statusCode, $payload) {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    resetPasswordRespond(405, ['success' => false, 'message' => 'POST is required.']);
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    resetPasswordRespond(403, ['success' => false, 'message' => 'Security validation failed. Please refresh and try again.']);
}

$userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
if (!$userId || $userId < 1) {
    resetPasswordRespond(422, ['success' => false, 'message' => 'Invalid user ID.']);
}

$user = dbFetchOne(
    'SELECT user_id, role, admin_scope, faculty_id, status FROM users WHERE user_id = ? AND is_deleted = 0',
    [$userId]
);
if (!$user) {
    resetPasswordRespond(404, ['success' => false, 'message' => 'User not found.']);
}

$employerId = null;
if (array_key_exists('employer_id', $_POST)) {
    $employerId = filter_var($_POST['employer_id'], FILTER_VALIDATE_INT);
    if (!$employerId || $employerId < 1 || $user['role'] !== 'employer') {
        resetPasswordRespond(422, ['success' => false, 'message' => 'Invalid employer account.']);
    }

    $employerExists = dbFetchValue(
        'SELECT COUNT(*) FROM employers WHERE employer_id = ? AND user_id = ?',
        [$employerId, $userId]
    );
    if (!$employerExists) {
        resetPasswordRespond(404, ['success' => false, 'message' => 'Employer account not found.']);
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
        resetPasswordRespond(403, ['success' => false, 'message' => 'User is outside your faculty scope.']);
    }
}

if ($user['status'] !== 'active') {
    resetPasswordRespond(409, ['success' => false, 'message' => 'Only active accounts can have their password reset.']);
}

try {
    dbBeginTransaction();
    $reset = resetUserPassword((int)$userId, (int)$_SESSION['user_id']);
    if (!$reset) {
        dbRollback();
        resetPasswordRespond(409, ['success' => false, 'message' => 'The password could not be reset. Confirm the account is active and try again.']);
    }
    if (!dbCommit()) {
        throw new RuntimeException('Failed to commit password reset.');
    }

    resetPasswordRespond(200, [
        'success' => true,
        'password' => $reset['new_password'],
        'message' => 'Password reset successfully.',
    ]);
} catch (Throwable $e) {
    if (db()->getConnection()->inTransaction()) {
        dbRollback();
    }
    error_log('Administrator password reset failed: ' . $e->getMessage());
    resetPasswordRespond(500, ['success' => false, 'message' => 'An error occurred while resetting the password.']);
}
