<?php
$pageTitle = 'Allow Placement Resubmission';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if (!validateCsrf()) {
    setFlash('error', 'Security validation failed. Please try again.');
    redirect(BASE_URL . '/admin/placements/list_placements.php?status=approved');
}

$placementId = (int)($_POST['placement_id'] ?? 0);
if ($placementId <= 0) {
    setFlash('error', 'Invalid placement ID.');
    redirect(BASE_URL . '/admin/placements/list_placements.php?status=approved');
}

$placement = dbFetchOne(
    "SELECT p.placement_id, p.student_id, p.faculty_id, p.status,
            p.resubmission_allowed, s.full_name, s.student_number
     FROM internship_placements p
     JOIN students s ON s.student_id = p.student_id
     WHERE p.placement_id = ?
       AND p.placement_id = (
           SELECT MAX(latest.placement_id)
           FROM internship_placements latest
           WHERE latest.student_id = p.student_id AND latest.status = 'approved'
       )",
    [$placementId]
);

if (!$placement) {
    setFlash('error', 'Placement not found.');
    redirect(BASE_URL . '/admin/placements/list_placements.php?status=approved');
}

$facultyScope = getFacultyScope();
if ($facultyScope !== null && (int)$placement['faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to change this placement.');
    redirect(BASE_URL . '/admin/placements/list_placements.php?status=approved');
}

if ($placement['status'] !== 'approved') {
    setFlash('error', 'Only approved placements can be reopened for resubmission.');
    redirect(BASE_URL . '/admin/placements/list_placements.php?status=approved');
}

if ((int)$placement['resubmission_allowed'] === 1) {
    setFlash('warning', 'A resubmission is already allowed for this placement.');
    redirect(BASE_URL . '/admin/placements/list_placements.php?status=approved');
}

$updated = dbUpdate(
    'internship_placements',
    ['resubmission_allowed' => 1],
    'placement_id = ? AND status = ? AND resubmission_allowed = ?',
    [$placementId, 'approved', 0]
);

if (!$updated || !dbFetchOne(
    'SELECT placement_id FROM internship_placements WHERE placement_id = ? AND status = ? AND resubmission_allowed = ?',
    [$placementId, 'approved', 1]
)) {
    setFlash('error', 'The resubmission permission could not be granted. Refresh the list and try again.');
    redirect(BASE_URL . '/admin/placements/list_placements.php?status=approved');
}

logAction(
    (int)$_SESSION['user_id'],
    'allowed_placement_resubmission',
    'placement',
    $placementId,
    "Allowed one acceptance-letter resubmission for {$placement['full_name']} ({$placement['student_number']})"
);

setFlash('success', 'One-time acceptance-letter resubmission allowed for ' . $placement['full_name'] . '.');
redirect(BASE_URL . '/admin/placements/list_placements.php?status=approved');
