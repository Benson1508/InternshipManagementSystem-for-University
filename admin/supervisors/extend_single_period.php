<?php
// admin/supervisors/extend_single_period.php
// Extends one expired supervision period for an authorized admin.

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';

$periodId = filter_var($_POST['period_id'] ?? null, FILTER_VALIDATE_INT);
$assignmentId = filter_var($_POST['assignment_id'] ?? null, FILTER_VALIDATE_INT);
$newEndDate = is_string($_POST['new_end_date'] ?? null)
    ? trim($_POST['new_end_date'])
    : '';
$redirectUrl = BASE_URL . '/admin/supervisors/view_assignment.php?id=' . (int)$assignmentId;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$periodId || !$assignmentId) {
    setFlash('error', 'A valid supervision period is required.');
    redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
    exit;
}

if (!validateCsrf()) {
    setFlash('error', 'Security validation failed. Please try again.');
    redirect($redirectUrl);
    exit;
}

$parsedDate = DateTime::createFromFormat('!Y-m-d', $newEndDate);
$dateErrors = DateTime::getLastErrors();
$isValidDate = $parsedDate
    && $parsedDate->format('Y-m-d') === $newEndDate
    && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0));
$today = date('Y-m-d');
if (!$isValidDate || $newEndDate < $today) {
    setFlash('error', 'Choose a valid new end date that is today or later.');
    redirect($redirectUrl);
    exit;
}

$facultyScope = getFacultyScope();
$facultyCondition = $facultyScope !== null ? ' AND s.faculty_id = ?' : '';
$params = [$periodId, $assignmentId];
if ($facultyScope !== null) {
    $params[] = (int)$facultyScope;
}

try {
    dbBeginTransaction();
    $period = dbFetchOne(
        "SELECT sp.period_id, sp.assignment_id, sp.period_label, sp.status,
                sp.expected_end_date, sa.status AS assignment_status,
                s.full_name AS student_name,
                us.user_id AS supervisor_user_id
         FROM supervision_periods sp
         JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
         JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id
         JOIN internships i ON i.internship_id = sa.internship_id
         JOIN students s ON s.student_id = i.student_id
         WHERE sp.period_id = ?
           AND sa.assignment_id = ?
           AND sa.status IN ('active', 'completed')
           AND i.is_deleted = 0
           $facultyCondition
         FOR UPDATE",
        $params
    );

    if (!$period || !in_array($period['status'], ['pending', 'inactive'], true)
        || $period['expected_end_date'] >= $today
        || $newEndDate <= $period['expected_end_date']) {
        dbRollback();
        setFlash('error', 'Only an expired supervision period can be extended, and its new end date must be later.');
        redirect($redirectUrl);
        exit;
    }

    if (!dbUpdate(
        'supervision_periods',
        [
            'status' => 'pending',
            'expected_end_date' => $newEndDate,
            'expired_notified_at' => null,
        ],
        'period_id = ?',
        [$periodId]
    )) {
        throw new RuntimeException('Failed to extend the supervision period.');
    }

    if ($period['assignment_status'] === 'completed') {
        dbUpdate(
            'supervisor_assignments',
            ['status' => 'active'],
            'assignment_id = ?',
            [$assignmentId]
        );
    }

    dbInsert('supervision_log', [
        'period_id' => $periodId,
        'assignment_id' => $assignmentId,
        'action' => 'extended',
        'actor_id' => $_SESSION['user_id'],
        'note' => sprintf(
            'Admin extended %s from %s to %s.',
            $period['period_label'],
            $period['expected_end_date'],
            $newEndDate
        ),
        'created_at' => date('Y-m-d H:i:s'),
    ]);

    logAction(
        $_SESSION['user_id'],
        'extended_supervision_period',
        'supervision_period',
        $periodId,
        sprintf(
            'Extended %s for %s to %s',
            $period['period_label'],
            $period['student_name'],
            $newEndDate
        )
    );

    dbCommit();
    try {
        $notificationSent = createNotification(
            (int)$period['supervisor_user_id'],
            sprintf(
                'An administrator extended %s until %s. You can now confirm this supervision.',
                $period['period_label'],
                formatDate($newEndDate, 'd M Y')
            ),
            BASE_URL . '/supervisor/my_students.php?filter=pending',
            'success'
        );
    } catch (Throwable $notificationError) {
        error_log('Could not notify supervisor after extending period ' . $periodId . ': ' . $notificationError->getMessage());
        $notificationSent = false;
    }
    if (!$notificationSent) {
        setFlash('warning', $period['period_label'] . ' was extended, but the supervisor could not be notified.');
    } else {
        setFlash('success', $period['period_label'] . ' extended to ' . formatDate($newEndDate, 'd M Y') . '.');
    }
} catch (Throwable $error) {
    if (db()->getConnection()->inTransaction()) {
        dbRollback();
    }
    error_log('Error extending supervision period: ' . $error->getMessage());
    setFlash('error', 'An error occurred while extending the supervision period.');
}

redirect($redirectUrl);
exit;
