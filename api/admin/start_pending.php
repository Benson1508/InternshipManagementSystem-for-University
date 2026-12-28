<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/internship_cycles.php';
require_once dirname(__DIR__, 2) . '/includes/internship_start_notification.php';

$admin = requireApiUser();
if (empty($admin['is_admin'])) {
    apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);
}

$facultyId = ($admin['admin_scope'] ?? null) === 'faculty'
    ? (int)($admin['faculty_id'] ?? 0)
    : null;
$cycleSchemaReady = isInternshipCycleSchemaReady();
$where = "i.status = 'pending' AND i.is_deleted = 0";
$params = [];
if ($facultyId !== null) {
    $where .= ' AND s.faculty_id = ?';
    $params[] = $facultyId;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $pendingCount = (int)dbFetchValue(
        "SELECT COUNT(*) FROM internships i
         JOIN students s ON s.student_id = i.student_id
         WHERE {$where}",
        $params
    );
    $unassignedCount = $pendingCount > 0
        ? (int)dbFetchValue(
            "SELECT COUNT(*) FROM internships i
             JOIN students s ON s.student_id = i.student_id
             WHERE {$where}
               AND NOT EXISTS (
                   SELECT 1 FROM supervisor_assignments sa
                   WHERE sa.internship_id = i.internship_id AND sa.status = 'active'
               )",
            $params
        )
        : 0;
    $cycles = $cycleSchemaReady
        ? dbFetchAll(
            'SELECT cycle_id, title, academic_year, target_year_of_study, start_date, end_date
             FROM upcoming_internship_cycles
             ORDER BY academic_year DESC, target_year_of_study'
        )
        : [];
    apiJson([
        'success' => true,
        'pending_count' => $pendingCount,
        'unassigned_count' => $unassignedCount,
        'cycles' => $cycles,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiJson(['success' => false, 'message' => 'GET or POST is required.'], 405);
}

$body = apiRequestBody();
$values = [];
foreach (['internship_start', 'internship_end', 'p1_start', 'p1_end', 'p2_start', 'p2_end'] as $field) {
    $value = trim((string)($body[$field] ?? ''));
    if (!validateDate($value)) {
        apiJson(['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' must be a valid date.'], 422);
    }
    if (!validateDateNotInPast($value)) {
        apiJson(['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' must be today or later.'], 422);
    }
    $values[$field] = $value;
}

if (strtotime($values['internship_end']) <= strtotime($values['internship_start'])) {
    apiJson(['success' => false, 'message' => 'Internship end date must be after its start date.'], 422);
}
foreach ([1, 2] as $periodNumber) {
    $periodStart = $values['p' . $periodNumber . '_start'];
    $periodEnd = $values['p' . $periodNumber . '_end'];
    if (strtotime($periodEnd) < strtotime($periodStart)) {
        apiJson(['success' => false, 'message' => 'Supervision period ' . $periodNumber . ' end date must be on or after its start date.'], 422);
    }
    if (
        strtotime($periodStart) < strtotime($values['internship_start'])
        || strtotime($periodEnd) > strtotime($values['internship_end'])
    ) {
        apiJson(['success' => false, 'message' => 'Supervision periods must fall within the internship dates.'], 422);
    }
}

$cycleId = max(0, (int)($body['cycle_id'] ?? 0));
$selectedCycle = null;
if ($cycleId > 0) {
    if (!$cycleSchemaReady) {
        apiJson(['success' => false, 'message' => 'The internship cycle database update is not installed.'], 422);
    }
    $selectedCycle = dbFetchOne(
        'SELECT cycle_id, title, academic_year, target_year_of_study
         FROM upcoming_internship_cycles WHERE cycle_id = ?',
        [$cycleId]
    );
    if (!$selectedCycle) {
        apiJson(['success' => false, 'message' => 'Select a valid internship cycle.'], 422);
    }
    $where .= ' AND i.academic_year = ?';
    $params[] = $selectedCycle['academic_year'];
}

$started = [];
$unassignedCount = 0;
$transactionStarted = false;
try {
    dbBeginTransaction();
    $transactionStarted = true;
    $pendingInternships = dbFetchAll(
        "SELECT i.internship_id, i.title, s.student_id, s.user_id, s.full_name,
                u.email AS student_email, e.company_name
         FROM internships i
         JOIN students s ON s.student_id = i.student_id
         JOIN users u ON u.user_id = s.user_id
         JOIN employers e ON e.employer_id = i.employer_id
         WHERE {$where}
         ORDER BY i.internship_id
         FOR UPDATE",
        $params
    );
    $hasStatusLog = (int)dbFetchValue(
        "SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = 'internship_status_log'"
    ) > 0;

    foreach ($pendingInternships as $internship) {
        $internshipId = (int)$internship['internship_id'];
        if ($selectedCycle) {
            $update = dbExecute(
                "UPDATE internships
                 SET start_date = ?, end_date = ?, status = 'in_progress',
                     upcoming_cycle_id = ?, year_of_study = ?
                 WHERE internship_id = ? AND status = 'pending' AND is_deleted = 0",
                [
                    $values['internship_start'],
                    $values['internship_end'],
                    (int)$selectedCycle['cycle_id'],
                    (int)$selectedCycle['target_year_of_study'],
                    $internshipId,
                ]
            );
        } else {
            $update = dbExecute(
                "UPDATE internships
                 SET start_date = ?, end_date = ?, status = 'in_progress'
                 WHERE internship_id = ? AND status = 'pending' AND is_deleted = 0",
                [$values['internship_start'], $values['internship_end'], $internshipId]
            );
        }
        if ($update->rowCount() !== 1) {
            continue;
        }

        if ($hasStatusLog) {
            dbInsert('internship_status_log', [
                'internship_id' => $internshipId,
                'old_status' => 'pending',
                'new_status' => 'in_progress',
                'changed_by' => (int)$admin['sub'],
                'changed_at' => date('Y-m-d H:i:s'),
            ]);
        }

        $assignment = dbFetchOne(
            "SELECT assignment_id FROM supervisor_assignments
             WHERE internship_id = ? AND status = 'active'
             ORDER BY assignment_id LIMIT 1 FOR UPDATE",
            [$internshipId]
        );
        if ($assignment) {
            $assignmentId = (int)$assignment['assignment_id'];
            $existingPeriods = dbFetchAll(
                'SELECT period_id, period_number, status FROM supervision_periods
                 WHERE assignment_id = ? FOR UPDATE',
                [$assignmentId]
            );
            $periodsByNumber = [];
            foreach ($existingPeriods as $period) {
                $periodsByNumber[(int)$period['period_number']] = $period;
            }
            foreach ([1, 2] as $periodNumber) {
                $periodData = [
                    'period_label' => $periodNumber === 1 ? 'First Supervision' : 'Second Supervision',
                    'start_date' => $values['p' . $periodNumber . '_start'],
                    'expected_end_date' => $values['p' . $periodNumber . '_end'],
                ];
                $existingPeriod = $periodsByNumber[$periodNumber] ?? null;
                if ($existingPeriod && $existingPeriod['status'] === 'done') {
                    continue;
                }
                if ($existingPeriod) {
                    dbUpdate($periodData + ['expired_notified_at' => null], 'period_id = ?', [(int)$existingPeriod['period_id']]);
                } else {
                    dbInsert('supervision_periods', $periodData + [
                        'assignment_id' => $assignmentId,
                        'period_number' => $periodNumber,
                        'status' => 'pending',
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }
        } else {
            $unassignedCount++;
        }

        logAction(
            (int)$admin['sub'],
            'changed_internship_status',
            'internship',
            $internshipId,
            'Status changed from Pending to In Progress for ' . $internship['full_name']
        );
        $started[] = $internship;
    }

    if (!dbCommit()) {
        throw new RuntimeException('Could not commit the internship start transaction.');
    }
    $transactionStarted = false;
} catch (Throwable $e) {
    if ($transactionStarted) {
        dbRollback();
    }
    error_log('Mobile bulk internship start failed: ' . $e->getMessage());
    apiJson(['success' => false, 'message' => 'An error occurred while starting pending internships. No changes were saved.'], 500);
}

$dashboardNotificationFailures = 0;
$emailQueueFailures = 0;
foreach ($started as $internship) {
    $delivery = notifyStudentInternshipStarted(
        (int)$internship['internship_id'],
        (int)$internship['user_id'],
        (string)$internship['student_email'],
        (string)$internship['full_name'],
        (string)$internship['title'],
        (string)$internship['company_name']
    );
    if (!$delivery['dashboard']) {
        $dashboardNotificationFailures++;
    }
    if (!$delivery['email_queued']) {
        $emailQueueFailures++;
    }
}

$message = count($started) . ' internship' . (count($started) === 1 ? '' : 's') . ' started successfully.';
if (!$started) {
    $message = 'There are no pending internships to start in your scope.';
}
if ($selectedCycle && $started) {
    $message .= ' Records were filed under ' . $selectedCycle['academic_year']
        . ' (Year ' . (int)$selectedCycle['target_year_of_study'] . ').';
}
if ($unassignedCount > 0) {
    $message .= ' ' . $unassignedCount . ' started without supervision periods because no active supervisor was assigned.';
}
if ($dashboardNotificationFailures > 0) {
    $message .= ' ' . $dashboardNotificationFailures . ' dashboard notification' .
        ($dashboardNotificationFailures === 1 ? ' could' : 's could') . ' not be saved.';
}
if ($emailQueueFailures > 0) {
    $message .= ' ' . $emailQueueFailures . ' student email' .
        ($emailQueueFailures === 1 ? ' could' : 's could') . ' not be queued.';
}

apiJson([
    'success' => true,
    'message' => $message,
    'started_count' => count($started),
    'unassigned_count' => $unassignedCount,
    'notification_failures' => $dashboardNotificationFailures + $emailQueueFailures,
    'dashboard_notification_failures' => $dashboardNotificationFailures,
    'email_queue_failures' => $emailQueueFailures,
]);
