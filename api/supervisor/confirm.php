<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/supervision_automation.php';

$token = requireApiUser();
if (($token['role'] ?? '') !== 'supervisor') {
    apiJson(['success' => false, 'message' => 'Supervisor access required.'], 403);
}
$userId = (int)$token['sub'];
$supervisor = dbFetchOne(
    'SELECT supervisor_id, full_name, title FROM university_supervisors WHERE user_id = ?',
    [$userId]
);
if (!$supervisor) {
    apiJson(['success' => false, 'message' => 'Supervisor profile not found.'], 404);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $periodId = (int)($_GET['period_id'] ?? 0);
    if ($periodId <= 0) {
        apiJson(['success' => false, 'message' => 'A valid period_id is required.'], 422);
    }
    $period = dbFetchOne(
        "SELECT sp.period_id, sp.period_number, sp.period_label, sp.start_date,
                sp.expected_end_date, sp.status, sp.completed_at, sp.supervisor_comment,
                sa.status AS assignment_status,
                i.internship_id, i.title AS internship_title, i.start_date AS internship_start,
                i.end_date AS internship_end, i.location AS internship_location,
                s.full_name AS student_name, s.student_number, s.course,
                e.company_name
         FROM supervision_periods sp
         JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
         JOIN internships i ON i.internship_id = sa.internship_id
         JOIN students s ON s.student_id = i.student_id
         JOIN employers e ON e.employer_id = i.employer_id
         WHERE sp.period_id = ? AND sa.supervisor_id = ?",
        [$periodId, (int)$supervisor['supervisor_id']]
    );
    if (!$period) {
        apiJson(['success' => false, 'message' => 'Supervision period not found or not assigned to you.'], 404);
    }
    $period['is_expired'] = $period['status'] === 'inactive'
        || isSupervisionPeriodExpired($period['expected_end_date']);
    $period['has_started'] = hasSupervisionPeriodStarted($period['start_date']);
    apiJson(['success' => true, 'period' => $period]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiJson(['success' => false, 'message' => 'GET or POST is required.'], 405);
}

$body = apiRequestBody();
$periodId = (int)($body['period_id'] ?? 0);
$action = (string)($body['action'] ?? '');
$comment = trim((string)($body['supervisor_comment'] ?? ''));
if ($periodId <= 0 || !in_array($action, ['confirm', 'reopen'], true)) {
    apiJson(['success' => false, 'message' => 'A valid period and action are required.'], 422);
}
if ($action === 'confirm' && mb_strlen($comment) > 2000) {
    apiJson(['success' => false, 'message' => 'Comment must be 2000 characters or fewer.'], 422);
}

$period = dbFetchOne(
    "SELECT sp.period_id, sp.assignment_id, sp.period_label, sp.start_date, sp.expected_end_date, sp.status,
            sa.assigned_by, sa.status AS assignment_status,
            s.full_name AS student_name
     FROM supervision_periods sp
     JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
     JOIN internships i ON i.internship_id = sa.internship_id
     JOIN students s ON s.student_id = i.student_id
     WHERE sp.period_id = ? AND sa.supervisor_id = ?",
    [$periodId, (int)$supervisor['supervisor_id']]
);
if (!$period) {
    apiJson(['success' => false, 'message' => 'Supervision period not found or not assigned to you.'], 404);
}

$isDone = $period['status'] === 'done';
if ($action === 'confirm' && $period['status'] === 'inactive') {
    apiJson([
        'success' => false,
        'message' => 'This supervision period is inactive. Only an administrator can extend it.',
    ], 409);
}
if ($action === 'confirm' && isSupervisionPeriodExpired($period['expected_end_date'])) {
    apiJson([
        'success' => false,
        'message' => 'The confirmation period has ended. Please contact an administrator if this supervision still needs to be recorded.',
    ], 409);
}
if (($action === 'confirm' && $isDone) || ($action === 'reopen' && !$isDone)) {
    apiJson([
        'success' => false,
        'message' => $action === 'confirm'
            ? 'This supervision has already been confirmed.'
            : 'This supervision is not currently completed.',
    ], 409);
}
if ($action === 'confirm' && !hasSupervisionPeriodStarted($period['start_date'])) {
    apiJson([
        'success' => false,
        'message' => 'This supervision period is scheduled to start on ' . formatDate($period['start_date'], 'd M Y') . '. You can confirm it on or after that date.',
    ], 409);
}

try {
    dbBeginTransaction();
    $period = dbFetchOne(
        "SELECT sp.period_id, sp.assignment_id, sp.period_label, sp.start_date, sp.expected_end_date, sp.status,
                sa.assigned_by, sa.status AS assignment_status,
                s.full_name AS student_name
         FROM supervision_periods sp
         JOIN supervisor_assignments sa ON sa.assignment_id = sp.assignment_id
         JOIN internships i ON i.internship_id = sa.internship_id
         JOIN students s ON s.student_id = i.student_id
         WHERE sp.period_id = ? AND sa.supervisor_id = ?
         FOR UPDATE",
        [$periodId, (int)$supervisor['supervisor_id']]
    );
    $failureMessage = null;
    if (!$period) {
        $failureMessage = 'This supervision has already changed. Refresh and try again.';
    } elseif ($action === 'confirm' && $period['status'] === 'inactive') {
        $failureMessage = 'This supervision period is inactive. Only an administrator can extend it.';
    } elseif ($action === 'confirm' && $period['status'] !== 'pending') {
        $failureMessage = 'This supervision has already changed. Refresh and try again.';
    } elseif ($action === 'confirm' && isSupervisionPeriodExpired($period['expected_end_date'])) {
        $failureMessage = 'The confirmation period has ended. Please contact an administrator.';
    } elseif ($action === 'confirm' && !hasSupervisionPeriodStarted($period['start_date'])) {
        $failureMessage = 'This supervision period is scheduled to start on ' . formatDate($period['start_date'], 'd M Y') . '. You can confirm it on or after that date.';
    } elseif ($action === 'reopen' && $period['status'] !== 'done') {
        $failureMessage = 'This supervision is not currently completed.';
    }
    if ($failureMessage !== null) {
        dbRollback();
        apiJson([
            'success' => false,
            'message' => $failureMessage,
        ], 409);
    }

    if ($action === 'confirm') {
        dbUpdate('supervision_periods', [
            'status' => 'done',
            'completed_at' => date('Y-m-d H:i:s'),
            'completed_by' => $userId,
            'supervisor_comment' => $comment !== '' ? $comment : null,
        ], 'period_id = ?', [$periodId]);

        try {
            dbInsert('supervision_log', [
                'period_id' => $periodId,
                'assignment_id' => (int)$period['assignment_id'],
                'action' => 'confirmed',
                'actor_id' => $userId,
                'note' => $comment !== '' ? $comment : null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $error) {
            error_log('supervision_log insert failed (mobile confirm): ' . $error->getMessage());
        }

        logAction($userId, 'confirmed_supervision', 'supervision_period', $periodId,
            "{$period['period_label']} confirmed for {$period['student_name']}");
        $stillPending = (int)(dbFetchValue(
            "SELECT COUNT(*) FROM supervision_periods WHERE assignment_id = ? AND status IN ('pending', 'inactive')",
            [(int)$period['assignment_id']]
        ) ?: 0);
        if ($stillPending === 0) {
            dbUpdate('supervisor_assignments', ['status' => 'completed'],
                'assignment_id = ?', [(int)$period['assignment_id']]);
        }
    } else {
        dbUpdate('supervision_periods', [
            'status' => 'pending',
            'completed_at' => null,
            'completed_by' => null,
            'supervisor_comment' => null,
        ], 'period_id = ?', [$periodId]);

        try {
            dbInsert('supervision_log', [
                'period_id' => $periodId,
                'assignment_id' => (int)$period['assignment_id'],
                'action' => 'reopened',
                'actor_id' => $userId,
                'note' => null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $error) {
            error_log('supervision_log insert failed (mobile reopen): ' . $error->getMessage());
        }

        if ($period['assignment_status'] === 'completed') {
            dbUpdate('supervisor_assignments', ['status' => 'active'],
                'assignment_id = ?', [(int)$period['assignment_id']]);
        }
        logAction($userId, 'reopened_supervision', 'supervision_period', $periodId,
            "{$period['period_label']} reopened for {$period['student_name']}");
    }
    dbCommit();
} catch (Throwable $error) {
    dbRollback();
    error_log('Mobile supervisor period update failed: ' . $error->getMessage());
    apiJson(['success' => false, 'message' => 'The supervision could not be updated. Please try again.'], 500);
}

if ($action === 'confirm') {
    try {
        $adminUserId = (int)($period['assigned_by'] ?? 0);
        if ($adminUserId > 0) {
            notifySupervisionConfirmed(
                $adminUserId,
                trim(($supervisor['title'] ?? '') . ' ' . ($supervisor['full_name'] ?? 'Supervisor')),
                $period['student_name'],
                $period['period_label']
            );
        }
    } catch (Throwable $error) {
        error_log('Mobile supervision confirmation notification failed: ' . $error->getMessage());
    }
}

apiJson([
    'success' => true,
    'message' => $action === 'confirm'
        ? 'Supervision confirmed successfully.'
        : 'Supervision reopened successfully.',
]);
