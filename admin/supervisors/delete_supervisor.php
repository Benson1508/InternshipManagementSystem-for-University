<?php
define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !validateCsrf()) {
    setFlash('error', 'Invalid or expired request. Please try again.');
    redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
    exit;
}

$supervisorId = (int)($_POST['supervisor_id'] ?? 0);
$facultyScope = getFacultyScope();
$supervisor = dbFetchOne(
    'SELECT us.supervisor_id, us.user_id, us.faculty_id, us.full_name, us.title, u.email
     FROM university_supervisors us
     JOIN users u ON u.user_id = us.user_id
     WHERE us.supervisor_id = ? AND u.is_deleted = 0',
    [$supervisorId]
);

if (!$supervisor || $supervisorId <= 0) {
    setFlash('error', 'Supervisor not found.');
    redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
    exit;
}
if ($facultyScope !== null && (int)$supervisor['faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to delete this supervisor.');
    redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
    exit;
}

try {
    $deletedSupervisor = permanentlyDeleteSupervisor($supervisorId, (int)$_SESSION['user_id']);
    setFlash('success', trim(($deletedSupervisor['title'] ? $deletedSupervisor['title'] . ' ' : '') . $deletedSupervisor['full_name']) . ' and related supervision history were permanently deleted.');
} catch (Throwable $e) {
    error_log('Supervisor deletion failed: ' . $e->getMessage());
    setFlash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Could not delete this supervisor. Please try again.');
}

redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
exit;