<?php
// admin/employers/ajax_delete_employer.php - Permanently delete an employer and linked data.

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

header('Content-Type: application/json; charset=utf-8');

function deleteEmployerRespond($statusCode, $payload) {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function employerDeleteTableExists($tableName) {
    return (bool)dbFetchValue(
        'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
        [$tableName]
    );
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    deleteEmployerRespond(405, ['success' => false, 'message' => 'POST is required.']);
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    deleteEmployerRespond(403, ['success' => false, 'message' => 'Security validation failed. Please refresh and try again.']);
}

$userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
if (!$userId || $userId < 1) {
    deleteEmployerRespond(422, ['success' => false, 'message' => 'Invalid user ID.']);
}

$employer = dbFetchOne(
    "SELECT e.employer_id, e.company_name, u.user_id
     FROM employers e
     JOIN users u ON u.user_id = e.user_id
     WHERE u.user_id = ? AND u.role = 'employer'",
    [$userId]
);
if (!$employer) {
    deleteEmployerRespond(404, ['success' => false, 'message' => 'Employer not found.']);
}

$actorId = (int)$_SESSION['user_id'];
if ((int)$userId === $actorId) {
    deleteEmployerRespond(422, ['success' => false, 'message' => 'You cannot delete your own account.']);
}

$employerId = (int)$employer['employer_id'];

try {
    dbBeginTransaction();

    // Applications reference opportunities without cascading deletes.
    dbExecute(
        'DELETE FROM applications
         WHERE opportunity_id IN (
             SELECT opportunity_id FROM internship_opportunities
             WHERE employer_id = ? OR posted_by = ?
         )',
        [$employerId, $userId]
    );

    // These tables reference both the employer and internship without cascade rules.
    if (employerDeleteTableExists('attendance_correction_requests')) {
        dbExecute('DELETE FROM attendance_correction_requests WHERE employer_id = ?', [$employerId]);
    }
    if (employerDeleteTableExists('internship_attendance')) {
        dbExecute('DELETE FROM internship_attendance WHERE employer_id = ?', [$employerId]);
    }

    // Remove internships before opportunities; dependent internship records cascade.
    dbExecute('DELETE FROM internships WHERE employer_id = ?', [$employerId]);
    dbExecute(
        'DELETE FROM internship_opportunities WHERE employer_id = ? OR posted_by = ?',
        [$employerId, $userId]
    );
    dbExecute('DELETE FROM evaluations WHERE employer_id = ?', [$employerId]);

    logAction(
        $actorId,
        'deleted_employer',
        'employer',
        $employerId,
        'Permanently deleted employer and linked records: ' . $employer['company_name']
    );

    $deletedEmployer = dbExecute('DELETE FROM employers WHERE employer_id = ?', [$employerId]);
    if ($deletedEmployer->rowCount() !== 1) {
        throw new RuntimeException('Employer record was not deleted.');
    }
    $deletedUser = dbExecute("DELETE FROM users WHERE user_id = ? AND role = 'employer'", [$userId]);
    if ($deletedUser->rowCount() !== 1) {
        throw new RuntimeException('Employer user account was not deleted.');
    }

    if (!dbCommit()) {
        throw new RuntimeException('Failed to commit employer deletion.');
    }
} catch (Throwable $e) {
    if (db()->getConnection()->inTransaction()) {
        dbRollback();
    }
    error_log('Error permanently deleting employer: ' . $e->getMessage());
    deleteEmployerRespond(500, ['success' => false, 'message' => 'An error occurred while permanently deleting the employer.']);
}

deleteEmployerRespond(200, [
    'success' => true,
    'message' => 'Employer and all linked records were permanently deleted.',
]);
