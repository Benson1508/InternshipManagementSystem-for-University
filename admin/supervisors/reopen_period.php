<?php
// admin/supervisors/reopen_period.php
// Admin reopens a supervision period that a supervisor already confirmed.
// Clears completed_at / completed_by / supervisor_comment and flips status
// back to 'pending'. Writes a supervision_log row and (optionally) notifies
// the supervisor.

$pageTitle = 'Reopen Supervision Period';

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';

// Only POST is meaningful here.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setFlash('error', 'Invalid request.');
    redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
    exit;
}

if (!validateCsrf()) {
    setFlash('error', 'Security validation failed. Please try again.');
    redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
    exit;
}

$periodId     = isset($_POST['period_id'])     ? (int)$_POST['period_id']     : 0;
$assignmentId = isset($_POST['assignment_id']) ? (int)$_POST['assignment_id'] : 0;

if ($periodId <= 0 || $assignmentId <= 0) {
    setFlash('error', 'Invalid request.');
    redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
    exit;
}

// Load the period + its assignment + supervisor + student for scoping and notification.
$period = dbFetchOne(
    "SELECT sp.*,
            sa.assignment_id, sa.status AS assignment_status,
            us.user_id AS supervisor_user_id,
            us.full_name AS supervisor_name, us.title AS supervisor_title,
            s.faculty_id AS student_faculty_id,
            s.full_name AS student_name
     FROM supervision_periods sp
     JOIN supervisor_assignments sa ON sp.assignment_id = sa.assignment_id
     JOIN university_supervisors us ON sa.supervisor_id = us.supervisor_id
     JOIN internships i              ON sa.internship_id = i.internship_id
     JOIN students s                 ON i.student_id    = s.student_id
     WHERE sp.period_id = ? AND sp.assignment_id = ?",
    [$periodId, $assignmentId]
);

if (!$period) {
    setFlash('error', 'Supervision period not found.');
    redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
    exit;
}

// Faculty scoping
$facultyScope = getFacultyScope();
if ($facultyScope !== null && (int)$period['student_faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to modify this period.');
    redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
    exit;
}

// Only reopen if it's currently done
if ($period['status'] !== 'done') {
    setFlash('warning', 'This period is not currently confirmed, so there is nothing to reopen.');
    redirect(BASE_URL . '/admin/supervisors/view_assignment.php?id=' . $assignmentId);
    exit;
}

try {
    dbBeginTransaction();

    // 1. Flip the period back to pending and clear the confirmation fields.
    dbUpdate(
        'supervision_periods',
        [
            'status'             => 'pending',
            'completed_at'       => null,
            'completed_by'       => null,
            'supervisor_comment' => null,
        ],
        'period_id = ?',
        [$periodId]
    );

    // 2. If the assignment had been auto-completed when all periods were done,
    //    reactivate it so the supervisor's dashboard shows it as work-in-progress again.
    if (($period['assignment_status'] ?? '') === 'completed') {
        dbUpdate(
            'supervisor_assignments',
            ['status' => 'active'],
            'assignment_id = ?',
            [$assignmentId]
        );
    }

    // 3. Audit trail (best-effort — table may not exist in some deployments)
    try {
        dbInsert('supervision_log', [
            'period_id'     => $periodId,
            'assignment_id' => $assignmentId,
            'action'        => 'reopened',
            'actor_id'      => $_SESSION['user_id'],
            'note'          => 'Reopened by admin',
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        error_log('supervision_log insert failed (admin reopen): ' . $e->getMessage());
    }

    // 4. General audit log
    if (function_exists('logAction')) {
        logAction(
            $_SESSION['user_id'],
            'reopened_supervision',
            'supervision_period',
            $periodId,
            "Admin reopened {$period['period_label']} for {$period['student_name']}"
        );
    }

    dbCommit();

    // 5. Notify the supervisor so they know the period is pending again.
    try {
        if (!empty($period['supervisor_user_id']) && function_exists('notifySupervisorReopened')) {
            notifySupervisorReopened(
                (int)$period['supervisor_user_id'],
                $period['student_name'],
                $period['period_label']
            );
        }
    } catch (Throwable $e) {
        error_log('notifySupervisorReopened failed: ' . $e->getMessage());
    }

    setFlash('success', 'Supervision period reopened. The supervisor will see it as pending again.');
} catch (Throwable $e) {
    dbRollback();
    error_log('Error reopening period: ' . $e->getMessage());
    setFlash('error', 'An error occurred while reopening the period.');
}

redirect(BASE_URL . '/admin/supervisors/view_assignment.php?id=' . $assignmentId);
exit;