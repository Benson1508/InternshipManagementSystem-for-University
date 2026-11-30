<?php
// admin/supervisors/toggle_supervisor_status.php
// POST-only endpoint: flip a university supervisor between active and inactive.
// Does NOT touch the users row — login status is managed separately.

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// Only POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setFlash('error', 'Invalid request.');
    redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
    exit;
}

if (!validateCsrf()) {
    setFlash('error', 'Security validation failed. Please try again.');
    redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
    exit;
}

$supervisorId = isset($_POST['supervisor_id']) ? (int)$_POST['supervisor_id'] : 0;

if ($supervisorId <= 0) {
    setFlash('error', 'Invalid supervisor.');
    redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
    exit;
}

// Load current state
$supervisor = dbFetchOne(
    "SELECT supervisor_id, full_name, title, status
     FROM university_supervisors
     WHERE supervisor_id = ?",
    [$supervisorId]
);

if (!$supervisor) {
    setFlash('error', 'Supervisor not found.');
    redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
    exit;
}

$currentStatus = $supervisor['status'] === 'active' ? 'active' : 'inactive';
$newStatus     = $currentStatus === 'active' ? 'inactive' : 'active';

// Optional: block deactivation if they have pending supervision periods?
// We *don't* block it. Existing assignments stay, they simply can't be
// newly assigned. If you want to block it later, uncomment the block below.
//
// $pending = dbFetchValue(
//     "SELECT COUNT(*) FROM supervision_periods sp
//      JOIN supervisor_assignments sa ON sp.assignment_id = sa.assignment_id
//      WHERE sa.supervisor_id = ? AND sp.status = 'pending'",
//     [$supervisorId]
// );
// if ($newStatus === 'inactive' && (int)$pending > 0) {
//     setFlash('warning', 'This supervisor has pending supervisions. Confirm or reassign them before deactivating.');
//     redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
//     exit;
// }

try {
    dbBeginTransaction();

    dbUpdate(
        'university_supervisors',
        ['status' => $newStatus],
        'supervisor_id = ?',
        [$supervisorId]
    );

    $displayName = trim(($supervisor['title'] ?? '') . ' ' . ($supervisor['full_name'] ?? ''));

    logAction(
        $_SESSION['user_id'],
        $newStatus === 'active' ? 'activated_supervisor' : 'deactivated_supervisor',
        'supervisor',
        $supervisorId,
        "Set supervisor {$displayName} to {$newStatus}"
    );

    dbCommit();

    setFlash(
        'success',
        $displayName . ' is now ' . $newStatus . '.'
    );

} catch (Throwable $e) {
    dbRollback();
    error_log('Error toggling supervisor status: ' . $e->getMessage());
    setFlash('error', 'An error occurred while updating the status.');
}

redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
exit;